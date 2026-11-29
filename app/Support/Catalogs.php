<?php

namespace App\Support;

use App\Models\AcademicTerm;
use App\Models\Company;
use App\Models\ExperienceType;
use App\Models\RequestType;
use App\Models\School;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Listas maestras que administra Coordinación en /admin/catalogos (#37). Cada catálogo declara su modelo, cómo se
 * lista, qué campos tiene el formulario y con qué reglas valida el servidor; el controlador es uno solo para todos.
 */
class Catalogs
{
    public const CARACTER = ['publico' => 'Público', 'privado' => 'Privado'];

    public const TAMANO = ['Micro' => 'Micro', 'Pequeña' => 'Pequeña', 'Mediana' => 'Mediana', 'Grande' => 'Grande'];

    /** @return list<string> */
    public static function slugs(): array
    {
        return array_keys(self::definitions());
    }

    public static function exists(string $slug): bool
    {
        return array_key_exists($slug, self::definitions());
    }

    public static function get(string $slug): array
    {
        abort_unless(self::exists($slug), 404);

        return self::definitions()[$slug] + ['slug' => $slug];
    }

    /** @return class-string<Model> */
    public static function model(string $slug): string
    {
        return self::get($slug)['model'];
    }

    /** Reglas del servidor para crear o editar ($record) un registro del catálogo. */
    public static function rules(string $slug, ?Model $record): array
    {
        $ignore = $record?->getKey();

        return match ($slug) {
            'periodos' => [
                'codigo' => ['required', 'string', 'regex:/^\d{4}-[12]$/', Rule::unique('academic_terms', 'codigo')->ignore($ignore)],
                'fecha_inicio' => ['required', 'date'],
                'fecha_fin' => ['required', 'date', 'after:fecha_inicio'],
            ],
            'tipos-solicitud' => [
                'nombre' => ['required', 'string', 'max:255', Rule::unique('request_types', 'nombre')->ignore($ignore)],
                'descripcion' => ['nullable', 'string', 'max:1000'],
            ],
            'tipos-experiencia' => [
                'nombre' => ['required', 'string', 'max:255', Rule::unique('experience_types', 'nombre')->ignore($ignore)],
                'categoria' => ['required', 'string', Rule::in(array_keys(ExperienceFields::all()))],
            ],
            'colegios' => [
                'nombre' => ['required', 'string', 'max:255', Rule::unique('schools', 'nombre')->where(fn ($q) => $q->where('municipio', request()->input('municipio')))->ignore($ignore)],
                'caracter' => ['required', 'string', Rule::in(array_keys(self::CARACTER))],
                'municipio' => ['nullable', 'string', 'max:255'],
            ],
            'empresas' => [
                'nombre' => ['required', 'string', 'max:255'],
                'nit' => ['nullable', 'string', 'max:20', 'regex:/^\d{6,12}(-\d)?$/', Rule::unique('companies', 'nit')->ignore($ignore)],
                'sector' => ['nullable', 'string', 'max:255'],
                'tamano' => ['nullable', 'string', Rule::in(array_keys(self::TAMANO))],
                'ciudad' => ['nullable', 'string', 'max:255'],
            ],
        };
    }

    public static function messages(): array
    {
        return [
            'codigo.required' => 'Indique el código del periodo.',
            'codigo.regex' => 'El código debe tener la forma AAAA-1 o AAAA-2 (por ejemplo 2027-1).',
            'codigo.unique' => 'Ya existe un periodo con ese código.',
            'fecha_inicio.required' => 'Indique la fecha de inicio.',
            'fecha_inicio.date' => 'La fecha de inicio no es válida.',
            'fecha_fin.required' => 'Indique la fecha de fin.',
            'fecha_fin.date' => 'La fecha de fin no es válida.',
            'fecha_fin.after' => 'La fecha de fin debe ser posterior a la de inicio.',
            'nombre.required' => 'Indique el nombre.',
            'nombre.max' => 'El nombre no puede superar los :max caracteres.',
            'nombre.unique' => 'Ya existe un registro con ese nombre.',
            'descripcion.max' => 'La descripción no puede superar los :max caracteres.',
            'categoria.required' => 'Seleccione la categoría.',
            'categoria.in' => 'La categoría seleccionada no es válida.',
            'caracter.required' => 'Seleccione el carácter del colegio.',
            'caracter.in' => 'El carácter debe ser público o privado.',
            'municipio.max' => 'El municipio no puede superar los :max caracteres.',
            'nit.regex' => 'El NIT debe tener entre 6 y 12 dígitos y, opcionalmente, el dígito de verificación (ej. 900123456-1).',
            'nit.unique' => 'Ya existe una empresa con ese NIT.',
            'nit.max' => 'El NIT no puede superar los :max caracteres.',
            'sector.max' => 'El sector no puede superar los :max caracteres.',
            'tamano.in' => 'El tamaño seleccionado no es válido.',
            'ciudad.max' => 'La ciudad no puede superar los :max caracteres.',
        ];
    }

    /** Catálogos con sus registros, listos para la pantalla. */
    public static function listing(): array
    {
        return collect(self::slugs())->map(function (string $slug) {
            $catalog = self::get($slug);
            $records = ($catalog['query'])()->get();

            return [
                'slug' => $slug,
                'title' => $catalog['title'],
                'singular' => $catalog['singular'],
                'columns' => $catalog['columns'],
                'rows' => $records->map(fn (Model $record) => [
                    'id' => $record->getKey(),
                    'label' => ($catalog['label'])($record),
                    'cells' => ($catalog['row'])($record),
                ])->all(),
            ];
        })->all();
    }

    private static function definitions(): array
    {
        return [
            'periodos' => [
                'title' => 'Periodos académicos',
                'singular' => 'periodo académico',
                'model' => AcademicTerm::class,
                'query' => fn () => AcademicTerm::orderByDesc('fecha_inicio'),
                'columns' => ['Código', 'Inicio', 'Fin'],
                'row' => fn (AcademicTerm $t) => [$t->codigo, Labels::date($t->fecha_inicio), Labels::date($t->fecha_fin)],
                'label' => fn (AcademicTerm $t) => $t->codigo,
                'fields' => [
                    ['name' => 'codigo', 'label' => 'Código *', 'type' => 'text', 'placeholder' => 'Ej. 2027-1'],
                    ['name' => 'fecha_inicio', 'label' => 'Fecha de inicio *', 'type' => 'date'],
                    ['name' => 'fecha_fin', 'label' => 'Fecha de fin *', 'type' => 'date'],
                ],
            ],
            'tipos-solicitud' => [
                'title' => 'Tipos de solicitud',
                'singular' => 'tipo de solicitud',
                'model' => RequestType::class,
                'query' => fn () => RequestType::orderBy('nombre'),
                'columns' => ['Nombre', 'Descripción'],
                'row' => fn (RequestType $t) => [$t->nombre, $t->descripcion ?? '—'],
                'label' => fn (RequestType $t) => $t->nombre,
                'fields' => [
                    ['name' => 'nombre', 'label' => 'Nombre *', 'type' => 'text'],
                    ['name' => 'descripcion', 'label' => 'Descripción', 'type' => 'textarea'],
                ],
            ],
            'tipos-experiencia' => [
                'title' => 'Tipos de experiencia',
                'singular' => 'tipo de experiencia',
                'model' => ExperienceType::class,
                'query' => fn () => ExperienceType::orderBy('categoria')->orderBy('nombre'),
                'columns' => ['Nombre', 'Categoría'],
                'row' => fn (ExperienceType $t) => [$t->nombre, $t->categoria],
                'label' => fn (ExperienceType $t) => $t->nombre,
                'fields' => [
                    ['name' => 'nombre', 'label' => 'Nombre *', 'type' => 'text'],
                    ['name' => 'categoria', 'label' => 'Categoría *', 'type' => 'select', 'options' => array_combine(array_keys(ExperienceFields::all()), array_keys(ExperienceFields::all()))],
                ],
            ],
            'colegios' => [
                'title' => 'Colegios',
                'singular' => 'colegio',
                'model' => School::class,
                'query' => fn () => School::orderBy('nombre'),
                'columns' => ['Nombre', 'Carácter', 'Municipio'],
                'row' => fn (School $s) => [$s->nombre, self::CARACTER[$s->caracter] ?? ucfirst($s->caracter), $s->municipio ?? '—'],
                'label' => fn (School $s) => $s->nombre,
                'fields' => [
                    ['name' => 'nombre', 'label' => 'Nombre *', 'type' => 'text'],
                    ['name' => 'caracter', 'label' => 'Carácter *', 'type' => 'select', 'options' => self::CARACTER],
                    ['name' => 'municipio', 'label' => 'Municipio', 'type' => 'text'],
                ],
            ],
            'empresas' => [
                'title' => 'Empresas',
                'singular' => 'empresa',
                'model' => Company::class,
                'query' => fn () => Company::orderBy('nombre'),
                'columns' => ['Nombre', 'NIT', 'Sector', 'Ciudad'],
                'row' => fn (Company $c) => [$c->nombre, $c->nit ?? '—', $c->sector ?? '—', $c->ciudad ?? '—'],
                'label' => fn (Company $c) => $c->nombre,
                'fields' => [
                    ['name' => 'nombre', 'label' => 'Nombre *', 'type' => 'text'],
                    ['name' => 'nit', 'label' => 'NIT', 'type' => 'text', 'placeholder' => 'Ej. 900123456-1'],
                    ['name' => 'sector', 'label' => 'Sector', 'type' => 'text'],
                    ['name' => 'tamano', 'label' => 'Tamaño', 'type' => 'select', 'options' => self::TAMANO],
                    ['name' => 'ciudad', 'label' => 'Ciudad', 'type' => 'text'],
                ],
            ],
        ];
    }
}
