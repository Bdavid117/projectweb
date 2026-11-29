<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Student;
use App\Models\User;

class StudentPolicy
{
    /** Misma regla que Student::visibleTo(): Coordinación, el propio estudiante o el profesor con vínculo vigente. */
    public function view(User $user, Student $student): bool
    {
        return Student::query()->visibleTo($user)->whereKey($student->id)->exists();
    }

    /** Perfil psicosocial y de salud (RNF-05, RNF-07): solo Coordinación, ni el tutor ni el propio estudiante. */
    public function viewHealth(User $user, Student $student): bool
    {
        return $user->role === Role::Coordinacion;
    }
}
