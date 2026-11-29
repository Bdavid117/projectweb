<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAdmissionProfileRequest;
use App\Models\AdmissionProfile;
use App\Models\School;
use App\Models\Student;
use App\Support\Audit;
use App\Support\Catalogs;
use App\Support\Navigation;
use App\Support\StudentProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Perfil de ingreso del estudiante (RF-09, RF-11 · #53). Cada cambio queda en la bitácora. */
class AdmissionProfileController extends Controller
{
    /** El estudiante actualiza su propio perfil de ingreso desde «Mi perfil». */
    public function updateOwn(UpdateAdmissionProfileRequest $request): RedirectResponse
    {
        $this->save($request, $request->user()->student);

        return redirect()->to(route('profile.show').'#perfil-ingreso')->with('status', 'Perfil de ingreso actualizado.');
    }

    /** Coordinación edita el perfil de ingreso de cualquier estudiante desde su ficha. */
    public function edit(Request $request, Student $student): View
    {
        $user = $request->user();

        return view('admission-profile.edit', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'estudiantes'),
            'student' => StudentProfile::header($student),
            'studentModel' => $student,
            'admission' => $student->admissionProfile,
            'schools' => self::schoolOptions(),
        ]);
    }

    public function update(UpdateAdmissionProfileRequest $request, Student $student): RedirectResponse
    {
        $this->save($request, $student);

        return redirect()->route('students.show', $student)->with('status', 'Perfil de ingreso actualizado.');
    }

    /** @return array<int, string> id => «Nombre · Público · Municipio» */
    public static function schoolOptions(): array
    {
        return School::orderBy('nombre')->get()
            ->mapWithKeys(fn (School $s) => [$s->id => collect([$s->nombre, Catalogs::CARACTER[$s->caracter] ?? null, $s->municipio])->filter()->implode(' · ')])
            ->all();
    }

    private function save(UpdateAdmissionProfileRequest $request, Student $student): void
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $student, $data) {
            $profile = AdmissionProfile::firstOrNew(['student_id' => $student->id]);

            Audit::update($request, $profile, [
                'school_id' => (int) $data['school_id'],
                'puntaje_saber11' => $data['puntaje_saber11'],
                'puntaje_admision' => $data['puntaje_admision'],
                'hobby_formal' => $data['hobby_formal'] ?? null,
            ], 'perfil.ingreso_actualizado');
        });
    }
}
