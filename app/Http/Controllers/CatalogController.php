<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\Catalogs;
use App\Support\Navigation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Alta, edición y baja de los catálogos (#37). Las reglas viven en App\Support\Catalogs; cada cambio queda en la
 * bitácora. Un registro en uso (con solicitudes, experiencias, prácticas o historia académica) no se puede borrar.
 */
class CatalogController extends Controller
{
    public function index(Request $request): View
    {
        return view('admin.catalogos.index', [
            ...$this->shell($request),
            'catalogs' => Catalogs::listing(),
        ]);
    }

    public function create(Request $request, string $catalogo): View
    {
        return $this->form($request, $catalogo, null);
    }

    public function store(Request $request, string $catalogo): RedirectResponse
    {
        $model = Catalogs::model($catalogo);
        $data = $this->validated($request, $catalogo, null);

        $record = DB::transaction(function () use ($request, $model, $data) {
            $record = $model::create($data);
            Audit::log($request, $record, 'catalogo.creado', [], $data);

            return $record;
        });

        return redirect()->to(route('catalogos.index').'#'.$catalogo)
            ->with('status', 'Se agregó «'.(Catalogs::get($catalogo)['label'])($record).'» a '.mb_strtolower(Catalogs::get($catalogo)['title']).'.');
    }

    public function edit(Request $request, string $catalogo, int $registro): View
    {
        return $this->form($request, $catalogo, $this->find($catalogo, $registro));
    }

    public function update(Request $request, string $catalogo, int $registro): RedirectResponse
    {
        $record = $this->find($catalogo, $registro);
        $data = $this->validated($request, $catalogo, $record);

        DB::transaction(fn () => Audit::update($request, $record, $data, 'catalogo.actualizado'));

        return redirect()->to(route('catalogos.index').'#'.$catalogo)
            ->with('status', 'Se guardaron los cambios de «'.(Catalogs::get($catalogo)['label'])($record).'».');
    }

    public function destroy(Request $request, string $catalogo, int $registro): RedirectResponse
    {
        $record = $this->find($catalogo, $registro);
        $label = (Catalogs::get($catalogo)['label'])($record);

        try {
            DB::transaction(function () use ($request, $record) {
                Audit::log($request, $record, 'catalogo.eliminado', $record->attributesToArray());
                $record->delete();
            });
        } catch (QueryException $e) {
            // 23503 / 23001: violación de llave foránea (RESTRICT). El registro está referenciado y no se puede borrar.
            if (! in_array($e->getCode(), ['23503', '23001'], true)) {
                throw $e;
            }

            return redirect()->to(route('catalogos.index').'#'.$catalogo)
                ->withErrors(['catalogo' => "No se puede eliminar «{$label}»: hay registros que lo usan."]);
        }

        return redirect()->to(route('catalogos.index').'#'.$catalogo)->with('status', "Se eliminó «{$label}».");
    }

    private function validated(Request $request, string $catalogo, ?Model $record): array
    {
        $fields = array_column(Catalogs::get($catalogo)['fields'], 'name');

        // Los textos opcionales vacíos se guardan como null, no como cadena vacía.
        $request->merge(collect($request->only($fields))
            ->map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value)
            ->all());

        return $request->validate(Catalogs::rules($catalogo, $record), Catalogs::messages());
    }

    private function find(string $catalogo, int $registro): Model
    {
        return Catalogs::model($catalogo)::findOrFail($registro);
    }

    private function form(Request $request, string $catalogo, ?Model $record): View
    {
        return view('admin.catalogos.form', [
            ...$this->shell($request),
            'catalog' => Catalogs::get($catalogo),
            'record' => $record,
        ]);
    }

    /** @return array{user: array, navGroups: array} */
    private function shell(Request $request): array
    {
        $user = $request->user();

        return ['user' => $user->viewData(), 'navGroups' => Navigation::forRole($user->role, 'catalogos')];
    }
}
