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
 * Alta, edición y baja de los catálogos (periodos, tipos de solicitud y de experiencia, colegios y empresas). Solo Coordinación
 * (middleware `role`). Un registro que ya se usa no se borra: las claves foráneas son restrictivas y aquí se explica en lugar de fallar.
 */
class CatalogController extends Controller
{
    public function create(Request $request, string $catalogo): View
    {
        return $this->form($request, $this->definition($catalogo), $catalogo, null);
    }

    public function store(Request $request, string $catalogo): RedirectResponse
    {
        $definition = $this->definition($catalogo);
        $data = $this->validated($request, $definition, null);

        $record = $definition['model']::create($data);
        Audit::log($request, $record, 'catalogo_creado', [], $data);

        return redirect()->route('catalogos.index')->with('status', ucfirst($definition['singular']).' creado correctamente.');
    }

    public function edit(Request $request, string $catalogo, int $registro): View
    {
        $definition = $this->definition($catalogo);

        return $this->form($request, $definition, $catalogo, $this->record($definition, $registro));
    }

    public function update(Request $request, string $catalogo, int $registro): RedirectResponse
    {
        $definition = $this->definition($catalogo);
        $record = $this->record($definition, $registro);

        Audit::update($request, $record, $this->validated($request, $definition, $record), 'catalogo_actualizado');

        return redirect()->route('catalogos.index')->with('status', ucfirst($definition['singular']).' actualizado correctamente.');
    }

    public function destroy(Request $request, string $catalogo, int $registro): RedirectResponse
    {
        $definition = $this->definition($catalogo);
        $record = $this->record($definition, $registro);
        $name = $definition['label']($record);
        $old = $record->only(array_column($definition['fields'], 'name'));

        try {
            DB::transaction(fn () => $record->delete());
        } catch (QueryException $e) {
            // 23503: una clave foránea restrictiva lo impide, es decir, el registro ya se usa en otra parte.
            if ($e->getCode() === '23503') {
                return redirect()->route('catalogos.index')->with('error', "No se puede eliminar «{$name}» porque ya se usa en otros registros.");
            }

            throw $e;
        }

        Audit::log($request, $record, 'catalogo_eliminado', $old);

        return redirect()->route('catalogos.index')->with('status', ucfirst($definition['singular']).' eliminado.');
    }

    /** @return array<string, mixed> */
    private function definition(string $key): array
    {
        return Catalogs::find($key) ?? abort(404);
    }

    private function record(array $definition, int $id): Model
    {
        return $definition['model']::findOrFail($id);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, array $definition, ?Model $record): array
    {
        $rules = $messages = $attributes = [];

        foreach ($definition['fields'] as $field) {
            $rules[$field['name']] = ($field['rules'])($record);
            $attributes[$field['name']] = $field['attribute'];

            foreach ($field['messages'] ?? [] as $rule => $message) {
                $messages["{$field['name']}.{$rule}"] = $message;
            }
        }

        return $request->validate($rules, $messages + [
            'required' => 'Complete :attribute.',
            'unique' => 'Ya existe un registro con :attribute indicado.',
            'max' => ':attribute no puede superar :max caracteres.',
            'date' => ':attribute no es una fecha válida.',
            'in' => 'Seleccione una opción de la lista en :attribute.',
            'string' => ':attribute no es válido.',
            'regex' => ':attribute no tiene un formato válido.',
        ], $attributes);
    }

    private function form(Request $request, array $definition, string $catalogo, ?Model $record): View
    {
        $user = $request->user();

        $fields = array_map(function (array $field) {
            $field['options'] = isset($field['options']) ? ($field['options'])() : null;

            return $field;
        }, $definition['fields']);

        return view('admin.catalogos.form', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'catalogos'),
            'definition' => $definition,
            'fields' => $fields,
            'record' => $record,
            'action' => $record ? route('catalogos.update', [$catalogo, $record]) : route('catalogos.store', $catalogo),
            'title' => $record ? 'Editar '.$definition['singular'] : $definition['new'],
        ]);
    }
}
