<?php

namespace App\Support;

use App\Models\AcademicTerm;
use App\Models\Company;
use App\Models\ExperienceType;
use App\Models\RequestType;
use App\Models\School;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Catálogos editables por Coordinación: una sola definición por catálogo alimenta el listado, el formulario, la validación y la
 * bitácora. `audit` es la clave del tipo de registro en AuditTrail.
 *
 * @phpstan-type Field array{name: string, label: string, attribute: string, type: string, help?: string, options?: Closure, rules: Closure, messages?: array<string, string>}
 */
class Catalogs
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'periodos' => [
                'model' => AcademicTerm::class,
                'audit' => 'periodo',
                'title' => 'Periodos académicos',
                'singular' => 'periodo',
                'new' => 'Nuevo periodo',
                'order' => fn (Builder $query) => $query->orderByDesc('fecha_inicio'),
                'columns' => ['Código', 'Inicio', 'Fin'],
                'cells' => fn (Model $m) => [$m->codigo, Labels::date($m->fecha_inicio), Labels::date($m->fecha_fin)],
                'label' => fn (Model $m) => $m->codigo,
                'fields' => [
                    ['name' => 'codigo', 'label' => 'Código *', 'attribute' => 'el código', 'type' => 'text', 'help' => 'Año y semestre: AAAA-1 o AAAA-2.',
                        'rules' => fn (?Model $r) => ['required', 'string', 'regex:/^\d{4}-[12]$/', Rule::unique('academic_terms', 'codigo')->ignore($r?->getKey())],
                        'messages' => ['regex' => 'El código debe tener el formato AAAA-1 o AAAA-2.']],
                    ['name' => 'fecha_inicio', 'label' => 'Inicio *', 'attribute' => 'la fecha de inicio', 'type' => 'date', 'rules' => fn () => ['required', 'date']],
                    ['name' => 'fecha_fin', 'label' => 'Fin *', 'attribute' => 'la fecha de fin', 'type' => 'date', 'rules' => fn () => ['required', 'date', 'after:fecha_inicio'],
                        'messages' => ['after' => 'La fecha de fin debe ser posterior a la de inicio.']],
                ],
            ],
            'tipos-solicitud' => [
                'model' => RequestType::class,
                'audit' => 'tipo-solicitud',
                'title' => 'Tipos de solicitud',
                'singular' => 'tipo de solicitud',
                'new' => 'Nuevo tipo de solicitud',
                'order' => fn (Builder $query) => $query->orderBy('nombre'),
                'columns' => ['Nombre', 'Descripción'],
                'cells' => fn (Model $m) => [$m->nombre, $m->descripcion ?? '—'],
                'label' => fn (Model $m) => $m->nombre,
                'fields' => [
                    ['name' => 'nombre', 'label' => 'Nombre *', 'attribute' => 'el nombre', 'type' => 'text',
                        'rules' => fn (?Model $r) => ['required', 'string', 'max:255', Rule::unique('request_types', 'nombre')->ignore($r?->getKey())]],
                    ['name' => 'descripcion', 'label' => 'Descripción', 'attribute' => 'la descripción', 'type' => 'textarea', 'rules' => fn () => ['nullable', 'string', 'max:1000']],
                ],
            ],
            'tipos-experiencia' => [
                'model' => ExperienceType::class,
                'audit' => 'tipo-experiencia',
                'title' => 'Tipos de experiencia',
                'singular' => 'tipo de experiencia',
                'new' => 'Nuevo tipo de experiencia',
                'order' => fn (Builder $query) => $query->orderBy('categoria')->orderBy('nombre'),
                'columns' => ['Nombre', 'Categoría'],
                'cells' => fn (Model $m) => [$m->nombre, $m->categoria],
                'label' => fn (Model $m) => $m->nombre,
                'fields' => [
                    ['name' => 'nombre', 'label' => 'Nombre *', 'attribute' => 'el nombre', 'type' => 'text',
                        'rules' => fn (?Model $r) => ['required', 'string', 'max:255', Rule::unique('experience_types', 'nombre')->ignore($r?->getKey())]],
                    // La categoría decide qué campos pide el formulario de la experiencia (ExperienceFields).
                    ['name' => 'categoria', 'label' => 'Categoría *', 'attribute' => 'la categoría', 'type' => 'select', 'help' => 'Define qué campos pide el formulario de la experiencia.',
                        'options' => fn () => array_combine(array_keys(ExperienceFields::all()), array_keys(ExperienceFields::all())),
                        'rules' => fn () => ['required', Rule::in(array_keys(ExperienceFields::all()))]],
                ],
            ],
            'colegios' => [
                'model' => School::class,
                'audit' => 'colegio',
                'title' => 'Colegios',
                'singular' => 'colegio',
                'new' => 'Nuevo colegio',
                'order' => fn (Builder $query) => $query->orderBy('nombre'),
                'columns' => ['Nombre', 'Carácter', 'Municipio'],
                'cells' => fn (Model $m) => [$m->nombre, $m->caracterLabel(), $m->municipio ?? '—'],
                'label' => fn (Model $m) => $m->nombre,
                'fields' => [
                    ['name' => 'nombre', 'label' => 'Nombre *', 'attribute' => 'el nombre', 'type' => 'text', 'rules' => fn () => ['required', 'string', 'max:255']],
                    ['name' => 'caracter', 'label' => 'Carácter *', 'attribute' => 'el carácter', 'type' => 'select', 'options' => fn () => School::CARACTERES,
                        'rules' => fn () => ['required', Rule::in(array_keys(School::CARACTERES))]],
                    ['name' => 'municipio', 'label' => 'Municipio', 'attribute' => 'el municipio', 'type' => 'text', 'rules' => fn () => ['nullable', 'string', 'max:255']],
                ],
            ],
            'empresas' => [
                'model' => Company::class,
                'audit' => 'empresa',
                'title' => 'Empresas',
                'singular' => 'empresa',
                'new' => 'Nueva empresa',
                'order' => fn (Builder $query) => $query->orderBy('nombre'),
                'columns' => ['Nombre', 'Sector', 'Ciudad'],
                'cells' => fn (Model $m) => [$m->nombre, $m->sector ?? '—', $m->ciudad ?? '—'],
                'label' => fn (Model $m) => $m->nombre,
                'fields' => [
                    ['name' => 'nombre', 'label' => 'Nombre *', 'attribute' => 'el nombre', 'type' => 'text', 'rules' => fn () => ['required', 'string', 'max:255']],
                    ['name' => 'nit', 'label' => 'NIT', 'attribute' => 'el NIT', 'type' => 'text', 'rules' => fn (?Model $r) => ['nullable', 'string', 'max:30', Rule::unique('companies', 'nit')->ignore($r?->getKey())]],
                    ['name' => 'sector', 'label' => 'Sector', 'attribute' => 'el sector', 'type' => 'text', 'rules' => fn () => ['nullable', 'string', 'max:255']],
                    ['name' => 'tamano', 'label' => 'Tamaño', 'attribute' => 'el tamaño', 'type' => 'select', 'options' => fn () => array_combine(config('program.company_sizes'), config('program.company_sizes')),
                        'rules' => fn () => ['nullable', Rule::in(config('program.company_sizes'))]],
                    ['name' => 'ciudad', 'label' => 'Ciudad', 'attribute' => 'la ciudad', 'type' => 'text', 'rules' => fn () => ['nullable', 'string', 'max:255']],
                ],
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }
}
