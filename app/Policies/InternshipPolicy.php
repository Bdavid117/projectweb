<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Internship;
use App\Models\User;

/**
 * Práctica empresarial (RF-21, RF-23, RF-24). El asesor accede solo a la práctica que asesora, no a la ficha del
 * estudiante: la ficha sigue exigiendo el vínculo de tutoría que el estudiante aceptó (PR #52).
 */
class InternshipPolicy
{
    /** RF-21: solo Coordinación registra la práctica. */
    public function create(User $user): bool
    {
        return $user->role === Role::Coordinacion;
    }

    /** Ver la práctica con sus seguimientos: Coordinación o el profesor asesor de esa práctica. */
    public function view(User $user, Internship $internship): bool
    {
        return $user->role === Role::Coordinacion || $this->isAdviser($user, $internship);
    }

    /** RF-23: los seguimientos periódicos los registra el asesor. */
    public function followUp(User $user, Internship $internship): bool
    {
        return $this->isAdviser($user, $internship);
    }

    /** RF-24: las apreciaciones finales las registran el asesor y Coordinación. */
    public function appraise(User $user, Internship $internship): bool
    {
        return $this->view($user, $internship);
    }

    private function isAdviser(User $user, Internship $internship): bool
    {
        return $user->role === Role::Profesor && $internship->asesor_id === $user->id;
    }
}
