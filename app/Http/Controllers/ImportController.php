<?php

namespace App\Http\Controllers;

use App\Models\ImportBatch;
use App\Services\Import\ImportFileException;
use App\Services\Import\ImportRunner;
use App\Services\Import\ImportType;
use App\Services\Import\ImportTypes;
use App\Support\Navigation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Font;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * RF-05 y RF-12: cargas masivas desde Excel. Solo Coordinación (middleware `role`). El archivo no se guarda: se procesa en la
 * petición y queda el lote con sus conteos y el motivo de cada fila rechazada; todo en la bitácora.
 */
class ImportController extends Controller
{
    public function store(Request $request, ImportRunner $runner): RedirectResponse
    {
        $request->validate([
            'tipo' => ['required', 'string', Rule::in(array_keys(ImportTypes::options()))],
            'archivo' => ['required', 'file', 'max:'.config('program.import_max_kb'), function (string $attribute, mixed $file, \Closure $fail) {
                if (! $file instanceof UploadedFile || strtolower($file->getClientOriginalExtension()) !== 'xlsx' || ! IOFactory::createReader('Xlsx')->canRead($file->getRealPath())) {
                    $fail('El archivo debe ser un libro de Excel con extensión .xlsx.');
                }
            }],
        ], [
            'tipo.required' => 'Seleccione qué va a cargar.',
            'tipo.in' => 'Seleccione un tipo de carga de la lista.',
            'tipo.string' => 'Seleccione un tipo de carga de la lista.',
            'archivo.required' => 'Seleccione el archivo de Excel que va a cargar.',
            'archivo.file' => 'Seleccione el archivo de Excel que va a cargar.',
            'archivo.max' => 'El archivo no puede superar '.round(config('program.import_max_kb') / 1024).' MB.',
            'archivo.uploaded' => 'No se pudo subir el archivo. Revise que no supere el tamaño permitido e inténtelo de nuevo.',
        ]);

        // Hasta 2000 filas pueden tardar más que el límite de una petición normal.
        if (function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        $type = ImportTypes::make($request->string('tipo')->toString());
        /** @var UploadedFile $file */
        $file = $request->file('archivo');

        try {
            $batch = $runner->run($type, $file->getRealPath(), $file->getClientOriginalName(), $request->user(), $request);
        } catch (ImportFileException $e) {
            return back()->withInput($request->only('tipo'))->withErrors(['archivo' => $e->getMessage()]);
        }

        return redirect()->route('cargas.show', $batch)->with('status', implode(' ', [sprintf(
            'Carga procesada: %d insertadas, %d actualizadas y %d rechazadas%s.',
            $batch->filas_insertadas, $batch->filas_actualizadas, $batch->filas_error,
            $batch->skipped() > 0 ? sprintf(' (%d omitidas por ser de otro plan)', $batch->skipped()) : '',
        ), ...$batch->notes()]));
    }

    public function show(Request $request, ImportBatch $carga): View
    {
        $user = $request->user();

        return view('admin.cargas.show', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'cargas'),
            'batch' => $carga->load('user'),
            'typeLabel' => ImportTypes::label($carga->tipo),
            'rejections' => $carga->rejections(),
            'notes' => $carga->notes(),
            'truncated' => $carga->rejectionsTruncated(),
        ]);
    }

    /** Plantilla .xlsx con los encabezados esperados, una fila de ejemplo y una hoja de instrucciones. */
    public function template(string $tipo): StreamedResponse
    {
        $type = ImportTypes::make($tipo) ?? abort(404);

        return response()->streamDownload(function () use ($type) {
            $book = $this->workbook($type);
            IOFactory::createWriter($book, 'Xlsx')->save('php://output');
            $book->disconnectWorksheets();
        }, 'plantilla-'.$type->key().'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private function workbook(ImportType $type): Spreadsheet
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Datos');
        $column = 1;

        foreach (array_filter($type->columns(), fn (array $definition) => ! ($definition['extra'] ?? false)) as $name => $definition) {
            $sheet->setCellValue([$column, 1], $name);
            $sheet->setCellValueExplicit([$column, 2], $definition['example'], DataType::TYPE_STRING);
            // Texto, para que Excel no convierta «2026-1» en una fecha ni recorte los ceros del documento.
            $sheet->getStyle([$column, 2, $column, 500])->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $sheet->getColumnDimensionByColumn($column)->setAutoSize(true);
            $column++;
        }
        $sheet->getStyle([1, 1, $column - 1, 1])->getFont()->setBold(true);
        $sheet->freezePane('A2');

        $help = $book->createSheet()->setTitle('Instrucciones');
        $help->fromArray(['Columna', 'Obligatoria', 'Descripción'], null, 'A1');
        $row = 2;
        foreach (array_filter($type->columns(), fn (array $definition) => ! ($definition['extra'] ?? false)) as $name => $definition) {
            $help->fromArray([$name, $definition['required'] ? 'Sí' : 'No', $definition['help']], null, 'A'.$row++);
        }
        $help->setCellValue('A'.($row + 1), 'La fila 2 de la hoja «Datos» es un EJEMPLO con datos inventados: bórrela o reemplácela con los datos reales. Si se sube sin cambios, se rechaza.');
        $help->getStyle('A'.($row + 1))->getFont()->setBold(true);
        $help->getStyle('A1:C1')->getFont()->setBold(true)->setUnderline(Font::UNDERLINE_NONE);
        foreach (['A', 'B', 'C'] as $letter) {
            $help->getColumnDimension($letter)->setAutoSize(true);
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }
}
