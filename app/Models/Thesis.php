<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Thesis extends Model
{
    /** Modalidades de trabajo de grado (Acuerdo 026 de 2012, UNAL). Se conserva la clave `pasantia`, que ya existía. */
    public const MODALIDADES = [
        'trabajo_investigativo' => 'Trabajo investigativo (monografía)',
        'proyecto_investigacion' => 'Participación en proyecto de investigación',
        'pasantia' => 'Pasantía',
        'asignaturas_posgrado' => 'Asignaturas de posgrado',
    ];

    /** Estados y su insignia [texto, tono]. `en_desarrollo` es el estado inicial al aprobarse la propuesta (RF-18). */
    public const ESTADOS = [
        'en_desarrollo' => ['En desarrollo', 'warning'],
        'en_evaluacion' => ['En evaluación', 'info'],
        'finalizado' => ['Finalizado', 'success'],
        'cancelado' => ['Cancelado', 'danger'],
    ];

    public const ESTADO_INICIAL = 'en_desarrollo';

    /** Estados en los que el trabajo sigue en curso (indicadores, panel y «Mi panel»). */
    public const EN_CURSO = ['en_desarrollo', 'en_evaluacion'];

    /** RF-20: transiciones permitidas. `finalizado` y `cancelado` son finales. */
    public const TRANSICIONES = [
        'en_desarrollo' => ['en_evaluacion', 'cancelado'],
        'en_evaluacion' => ['finalizado', 'en_desarrollo', 'cancelado'],
        'finalizado' => [],
        'cancelado' => [],
    ];

    /** Transiciones que también puede hacer el director; el resto (finalizar, cancelar) es solo de Coordinación. */
    public const TRANSICIONES_DIRECTOR = [
        'en_desarrollo' => ['en_evaluacion'],
        'en_evaluacion' => ['en_desarrollo'],
    ];

    protected $fillable = ['student_id', 'modalidad', 'estado', 'titulo', 'director_id', 'codirector_id', 'term_id', 'repositorio_url'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function director(): BelongsTo
    {
        return $this->belongsTo(User::class, 'director_id');
    }

    public function codirector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'codirector_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'term_id');
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(ThesisStatusHistory::class);
    }

    /** @return array{0: string, 1: string} [texto, tono] de la insignia de estado */
    public static function statusBadge(?string $estado): array
    {
        return self::ESTADOS[$estado] ?? [ucfirst(str_replace('_', ' ', (string) $estado)), 'info'];
    }

    public static function modalityLabel(string $modalidad): string
    {
        return self::MODALIDADES[$modalidad] ?? ucfirst(str_replace('_', ' ', $modalidad));
    }

    /** @return list<string> */
    public function allowedTransitions(): array
    {
        return self::TRANSICIONES[$this->estado] ?? [];
    }

    public function isActive(): bool
    {
        return $this->estado !== 'cancelado';
    }
}
