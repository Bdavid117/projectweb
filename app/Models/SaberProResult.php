<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SaberProResult extends Model
{
    protected $fillable = ['student_id', 'fecha_presentacion', 'puntaje_global', 'resultados_json'];

    /** Saber Pro puntúa de 0 a 300, el global y cada módulo. */
    public const MAX_SCORE = 300;

    /** Módulos que acepta la carga (RF-12), con su nombre para pantalla. */
    public const MODULES = [
        'razonamiento_cuantitativo' => 'Razonamiento cuantitativo',
        'lectura_critica' => 'Lectura crítica',
        'competencias_ciudadanas' => 'Competencias ciudadanas',
        'comunicacion_escrita' => 'Comunicación escrita',
        'ingles' => 'Inglés',
    ];

    protected $casts = ['fecha_presentacion' => 'date', 'puntaje_global' => 'decimal:2', 'resultados_json' => 'array'];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
