<?php

namespace App\Policies;

use App\Models\InternshipFollowUp;
use App\Models\User;

/**
 * RF-23: los seguimientos se acumulan. Como las tutorías, su autor puede corregirlos o borrarlos durante
 * `program.tutorship_edit_hours` horas, y solo mientras siga siendo el asesor de la práctica.
 */
class InternshipFollowUpPolicy
{
    public function update(User $user, InternshipFollowUp $followUp): bool
    {
        return $user->id === $followUp->autor_id
            && $followUp->internship->asesor_id === $user->id
            && $followUp->created_at->gt(now()->subHours(config('program.tutorship_edit_hours')));
    }

    public function delete(User $user, InternshipFollowUp $followUp): bool
    {
        return $this->update($user, $followUp);
    }
}
