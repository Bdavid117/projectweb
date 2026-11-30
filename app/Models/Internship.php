<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Internship extends Model
{
    /** RF-24: las dos apreciaciones finales; cada una se guarda con su fecha en `<campo>_fecha`. */
    public const APRECIACIONES = [
        'jefe' => 'Apreciación del jefe',
        'asesor' => 'Apreciación del asesor',
    ];

    protected $fillable = [
        'student_id', 'company_id', 'term_id', 'jefe_nombre', 'jefe_cargo', 'asesor_id', 'fecha_inicio', 'fecha_fin', 'actividades',
        'apreciacion_jefe', 'apreciacion_jefe_fecha', 'apreciacion_asesor', 'apreciacion_asesor_fecha',
    ];

    protected $casts = [
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
        'apreciacion_jefe_fecha' => 'date',
        'apreciacion_asesor_fecha' => 'date',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class, 'term_id');
    }

    public function asesor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asesor_id');
    }

    public function followUps(): HasMany
    {
        return $this->hasMany(InternshipFollowUp::class);
    }

    /** Terminó antes de hoy: durante su último día todavía está en curso (así la cuenta también la métrica del programa, `fecha_fin >= hoy`). */
    public function isFinished(): bool
    {
        return $this->fecha_fin !== null && $this->fecha_fin->lt(today());
    }
}
