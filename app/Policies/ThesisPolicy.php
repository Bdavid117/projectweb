<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Thesis;
use App\Models\User;

/**
 * Trabajo de grado (RF-18, RF-20). El director y el codirector acceden solo al trabajo que dirigen, no a la ficha del
 * estudiante: la ficha sigue exigiendo el vínculo de tutoría que el estudiante aceptó (PR #52).
 */
class ThesisPolicy
{
    /** RF-18: solo Coordinación registra el trabajo de grado al aprobarse la propuesta. */
    public function create(User $user): bool
    {
        return $user->role === Role::Coordinacion;
    }

    /** Ver el trabajo con su traza de estados: Coordinación, el director o el codirector. */
    public function view(User $user, Thesis $thesis): bool
    {
        return $user->role === Role::Coordinacion
            || ($user->role === Role::Profesor && in_array($user->id, [$thesis->director_id, $thesis->codirector_id], true));
    }

    /**
     * RF-20: cambian el estado Coordinación y el director. Qué transición puede hacer cada uno lo decide ThesisWorkflow
     * (el director solo mueve entre desarrollo y evaluación).
     */
    public function changeStatus(User $user, Thesis $thesis): bool
    {
        return $user->role === Role::Coordinacion
            || ($user->role === Role::Profesor && $thesis->director_id === $user->id);
    }
}
