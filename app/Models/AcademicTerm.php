<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademicTerm extends Model
{
    protected $fillable = ['codigo', 'fecha_inicio', 'fecha_fin'];

    protected $casts = ['fecha_inicio' => 'date', 'fecha_fin' => 'date'];

    public function academicRecords(): HasMany
    {
        return $this->hasMany(AcademicRecord::class, 'term_id');
    }

    /**
     * El periodo que muestra la aplicación: el último que tiene registros académicos. Sin registros (instalación nueva) no puede ser
     * el último del catálogo, que puede estar años en el futuro: es el que ya empezó más recientemente (el que cubre hoy); solo si
     * todos están por venir, el más próximo.
     */
    public static function current(): ?self
    {
        return static::query()->whereHas('academicRecords')->orderByDesc('fecha_inicio')->first()
            ?? static::query()->whereDate('fecha_inicio', '<=', today())->orderByDesc('fecha_inicio')->first()
            ?? static::query()->orderBy('fecha_inicio')->first();
    }
}
