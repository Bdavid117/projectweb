<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class School extends Model
{
    public const CARACTERES = ['publico' => 'Público', 'privado' => 'Privado'];

    protected $fillable = ['nombre', 'caracter', 'municipio'];

    public function caracterLabel(): string
    {
        return self::CARACTERES[$this->caracter] ?? ucfirst((string) $this->caracter);
    }

    public function admissionProfiles(): HasMany
    {
        return $this->hasMany(AdmissionProfile::class);
    }
}
