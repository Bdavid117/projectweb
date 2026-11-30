<?php

namespace App\Http\Controllers;

use App\Http\Requests\HealthProfileRequest;
use App\Models\Student;
use App\Support\Audit;
use App\Support\Navigation;
use App\Support\StudentProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * RF-10 y RNF-05: perfil psicosocial y de salud. Solo Coordinación (middleware `role` y FormRequest). Cada lectura de un
 * perfil guardado queda auditada; la bitácora conserva los NOMBRES de los campos que cambiaron, nunca su contenido.
 * La pantalla se sirve con `no-store` para que el navegador no la guarde.
 */
class HealthProfileController extends Controller
{
    public function show(Request $request, Student $student): Response
    {
        $profile = $student->healthProfile()->first();
        $user = $request->user();

        if ($profile !== null) {
            Audit::log($request, $profile, 'perfil_salud_consultado');
        }

        return response()->view('health.edit', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'estudiantes'),
            'student' => StudentProfile::header($student),
            'profile' => $profile,
            'maxLength' => HealthProfileRequest::MAX,
        ])->header('Cache-Control', 'no-store, private');
    }

    public function update(HealthProfileRequest $request, Student $student): RedirectResponse
    {
        $data = $request->validated();
        $profile = $student->healthProfile()->first();

        if ($profile === null) {
            $filled = array_filter($data, fn ($value) => $value !== null && $value !== '');

            if ($filled === []) {
                return redirect()->route('health.show', $student)->with('status', 'No había datos nuevos que guardar.');
            }

            $profile = $student->healthProfile()->create($filled);
            Audit::log($request, $profile, 'perfil_salud_registrado', [], array_map(fn () => 'registrado', $filled));
        } else {
            $profile->fill($data);
            $changed = array_keys($profile->getDirty());

            if ($changed !== []) {
                $profile->save();
                Audit::log($request, $profile, 'perfil_salud_actualizado', [], array_fill_keys($changed, 'modificado'));
            }
        }

        return redirect()->route('health.show', $student)->with('status', 'Perfil psicosocial y de salud guardado.');
    }
}
