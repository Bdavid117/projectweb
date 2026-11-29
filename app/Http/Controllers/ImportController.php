<?php

namespace App\Http\Controllers;

use App\Models\ImportBatch;
use App\Services\Import\SpreadsheetImporter;
use App\Support\Audit;
use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Carga masiva desde Excel (#27), solo Coordinación. Dos pasos: se sube el archivo y se ve fila por fila qué entra y qué
 * no; al confirmar se guardan las filas válidas y queda el lote en `import_batches` con quién lo cargó y sus errores.
 * Entre un paso y otro el archivo espera en el disco local (fuera de public/) y se borra al confirmar o al reemplazarlo.
 */
class ImportController extends Controller
{
    private const DIR = 'cargas';

    public function __construct(private SpreadsheetImporter $importer)
    {
    }

    public function create(Request $request): View
    {
        return view('admin.cargas.create', $this->shell($request) + [
            'types' => SpreadsheetImporter::types(),
            'selected' => $request->query('tipo'),
        ]);
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $data = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(SpreadsheetImporter::types()))],
            'archivo' => ['required', 'file', 'max:'.config('program.attachment_max_kb'), function ($attribute, $value, $fail) {
                if (Str::lower($value->getClientOriginalExtension()) !== 'xlsx') {
                    $fail('El archivo debe ser un libro de Excel (.xlsx).');
                }
            }],
        ], [
            'tipo.required' => 'Elija qué va a cargar.',
            'tipo.in' => 'Elija un tipo de carga de la lista.',
            'archivo.required' => 'Seleccione el archivo de Excel.',
            'archivo.file' => 'No se pudo cargar el archivo; verifique que no supere 5 MB.',
            'archivo.uploaded' => 'No se pudo cargar el archivo; verifique que no supere 5 MB.',
            'archivo.max' => 'El archivo puede pesar máximo 5 MB.',
        ]);

        $type = SpreadsheetImporter::type($data['tipo']);
        $this->discardPending($request);

        $token = (string) Str::uuid();
        $path = $request->file('archivo')->storeAs(self::DIR, $token.'.xlsx', 'local');
        $analysis = $this->importer->analyze($type, Storage::disk('local')->path($path));

        if ($analysis['fatal'] !== null) {
            Storage::disk('local')->delete($path);

            return back()->withInput()->withErrors(['archivo' => $analysis['fatal']]);
        }

        $request->session()->put('carga', [
            'token' => $token,
            'tipo' => $type->key(),
            'archivo' => Str::limit($request->file('archivo')->getClientOriginalName(), 200, ''),
        ]);

        return view('admin.cargas.preview', $this->shell($request) + [
            'type' => $type,
            'analysis' => $analysis,
            'fileName' => $request->session()->get('carga.archivo'),
            'token' => $token,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $pending = $request->session()->get('carga');
        $path = $pending ? self::DIR.'/'.$pending['token'].'.xlsx' : null;

        if (! $pending || ! hash_equals($pending['token'], (string) $request->input('token')) || ! Storage::disk('local')->exists($path)) {
            return redirect()->route('cargas.create')->withErrors(['archivo' => 'La carga ya no está disponible. Vuelva a subir el archivo.']);
        }

        $type = SpreadsheetImporter::type($pending['tipo']);
        // Se valida de nuevo: entre la vista previa y la confirmación pudo cambiar la base de datos.
        $analysis = $this->importer->analyze($type, Storage::disk('local')->path($path));

        if ($analysis['fatal'] !== null || $analysis['ok'] === 0) {
            $this->discardPending($request);

            return redirect()->route('cargas.create')->withErrors(['archivo' => $analysis['fatal'] ?? 'Ninguna fila es válida; corrija el archivo y vuelva a subirlo.']);
        }

        $batch = DB::transaction(function () use ($request, $type, $analysis, $pending) {
            $this->importer->persist($type, $analysis, $request);

            $batch = ImportBatch::create([
                'tipo' => $type->key(),
                'archivo' => $pending['archivo'],
                'user_id' => $request->user()->id,
                'filas_ok' => $analysis['ok'],
                'filas_error' => $analysis['failed'],
                'log' => SpreadsheetImporter::log($analysis),
            ]);
            Audit::log($request, $batch, 'carga.procesada', [], [
                'tipo' => $type->key(), 'archivo' => $pending['archivo'], 'filas_ok' => $analysis['ok'], 'filas_error' => $analysis['failed'],
            ]);

            return $batch;
        });

        $this->discardPending($request);

        $message = "Se cargaron {$batch->filas_ok} ".($batch->filas_ok === 1 ? 'fila' : 'filas').' de '.$type->label().'.';
        if ($batch->filas_error > 0) {
            $message .= " {$batch->filas_error} con errores quedaron por fuera; el detalle está en el historial.";
        }

        return redirect()->route('cargas.index')->with('status', $message);
    }

    public function template(string $tipo): StreamedResponse
    {
        $type = SpreadsheetImporter::type($tipo);
        abort_if($type === null, 404);

        $writer = SpreadsheetImporter::writer($this->importer->template($type));

        return response()->streamDownload(fn () => $writer->save('php://output'), 'plantilla-'.$type->key().'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function discardPending(Request $request): void
    {
        if ($token = $request->session()->pull('carga.token')) {
            Storage::disk('local')->delete(self::DIR.'/'.$token.'.xlsx');
        }
        $request->session()->forget('carga');
    }

    private function shell(Request $request): array
    {
        $user = $request->user();

        return [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'cargas'),
        ];
    }
}
