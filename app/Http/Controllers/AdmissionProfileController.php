<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdmissionProfileRequest;
use App\Models\School;
use App\Models\Student;
use App\Support\Audit;
use App\Support\Navigation;
use App\Support\StudentProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * RF-09 y RF-11: perfil de ingreso (colegio del catálogo, Saber 11, admisión) y hobby. El estudiante edita el suyo desde
 * «Mi perfil»; Coordinación el de cualquier estudiante desde la ficha. Cada alta o cambio queda en la bitácora.
 */
class AdmissionProfileController extends Controller
{
    /** El estudiante guarda su propio perfil de ingreso. */
    public function update(AdmissionProfileRequest $request): RedirectResponse
    {
        $message = $this->save($request, $request->user()->student);

        return redirect()->route('profile.show')->with('status', $message);
    }

    /** Coordinación abre el formulario del perfil de ingreso de un estudiante. */
    public function edit(Request $request, Student $student): View
    {
        $user = $request->user();

        return view('admission.edit', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'estudiantes'),
            'student' => StudentProfile::header($student),
            'profile' => $student->admissionProfile,
            'schools' => $this->schools(),
        ]);
    }

    public function updateForStudent(AdmissionProfileRequest $request, Student $student): RedirectResponse
    {
        $message = $this->save($request, $student);

        return redirect()->route('students.show', $student)->with('status', $message);
    }

    /** @return Collection<int, School> */
    public static function schools()
    {
        return School::orderBy('nombre')->get();
    }

    private function save(AdmissionProfileRequest $request, Student $student): string
    {
        $data = $request->validated();
        // Consulta directa y no la relación: una relación ya cargada podría estar desfasada y llevar a insertar un segundo perfil.
        $profile = $student->admissionProfile()->first();

        if ($profile === null) {
            $filled = array_filter($data, fn ($value) => $value !== null);

            if ($filled === []) {
                return 'No había datos nuevos que guardar.';
            }

            $profile = $student->admissionProfile()->create($filled);
            Audit::log($request, $profile, 'perfil_ingreso_registrado', [], $filled);

            return 'Perfil de ingreso guardado.';
        }

        Audit::update($request, $profile, $data, 'perfil_ingreso_actualizado');

        return 'Perfil de ingreso guardado.';
    }
}
