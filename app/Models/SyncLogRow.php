<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Una fila de lo que la API entregó en una corrida (documento y valores académicos como llegaron) con lo que se hizo con ella.
 * Nunca lleva el nombre que la API entrega.
 */
class SyncLogRow extends Model
{
    public $timestamps = false;

    /** Lo que se hizo con la fila, con su texto y su tono (los de x-status-badge). */
    public const RESULTS = [
        'creado' => ['Registro creado', 'success'],
        'actualizado' => ['Actualizado', 'success'],
        'sin_cambios' => ['Sin cambios', 'neutral'],
        'cerrado' => ['Periodo cerrado', 'neutral'],
        'rechazado' => ['Rechazado', 'danger'],
        'omitido' => ['Omitido', 'neutral'],
        'solo_api' => ['No está en el programa', 'warning'],
    ];

    /** Cómo se cuenta cada clase de fila en una frase: en singular y en plural. */
    public const COUNTED_AS = [
        'creado' => ['registro creado', 'registros creados'],
        'actualizado' => ['registro actualizado', 'registros actualizados'],
        'sin_cambios' => ['sin cambios', 'sin cambios'],
        'cerrado' => ['de un periodo cerrado, sin tocar', 'de un periodo cerrado, sin tocar'],
        'rechazado' => ['rechazado', 'rechazados'],
        'omitido' => ['omitido', 'omitidos'],
        'solo_api' => ['no está en el programa', 'no están en el programa'],
    ];

    protected $fillable = ['sync_log_id', 'documento', 'student_id', 'papa', 'promedio_periodo', 'cupo_creditos', 'porcentaje_avance', 'numero_matricula', 'resultado', 'mensaje'];

    public function syncLog(): BelongsTo
    {
        return $this->belongsTo(SyncLog::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
