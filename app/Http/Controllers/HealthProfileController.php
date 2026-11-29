<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateHealthProfileRequest;
use App\Models\HealthProfile;
use App\Models\Student;
use App\Support\Audit;
use App\Support\Labels;
use App\Support\Navigation;
use App\Support\StudentProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Perfil psicosocial y de salud (#25 · RNF-05, RNF-07). Solo Coordinación lo consulta y cada consulta queda en la
 * bitácora, también la que abre el formulario de edición. La bitácora guarda qué campos cambiaron, nunca su contenido.
 */
class HealthProfileController extends Controller
{
    public const LABELS = [
        'resultado_oso' => 'Resultado de la valoración OSO',
        'resultado_salud_mental' => 'Salud mental',
        'resultado_salud_fisica' => 'Salud física',
        'observaciones' => 'Observaciones',
    ];

    public function show(Request $request, Student $student): View
    {
        $this->authorize('viewHealth', $student);

        $profile = $student->healthProfile;
        $this->logQuery($request, $student, $profile);

        return view('health-profile.show', $this->viewData($request, $student, $profile) + [
            'fields' => collect(self::LABELS)->map(fn (string $label, string $field) => [
                'label' => $label,
                'value' => $profile?->{$field},
            ])->values()->all(),
            'updatedAt' => $profile ? Labels::date($profile->updated_at) : null,
        ]);
    }

    public function edit(Request $request, Student $student): View
    {
        $this->authorize('viewHealth', $student);

        $profile = $student->healthProfile;
        $this->logQuery($request, $student, $profile);

        return view('health-profile.edit', $this->viewData($request, $student, $profile) + ['labels' => self::LABELS]);
    }

    public function update(UpdateHealthProfileRequest $request, Student $student): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $student, $data) {
            $profile = HealthProfile::firstOrNew(['student_id' => $student->id]);
            $profile->fill($data);
            // En un perfil nuevo, los campos vacíos no son un cambio; student_id no es parte del contenido.
            $changed = array_keys(array_filter(
                array_intersect_key($profile->getDirty(), array_flip(UpdateHealthProfileRequest::FIELDS)),
                fn ($value) => $profile->exists || $value !== null,
            ));

            if ($changed === []) {
                return;
            }

            $profile->save();
            // Solo los nombres de los campos: el contenido es reservado y no debe copiarse a la bitácora.
            Audit::log($request, $profile, 'perfil.salud_actualizado', [], array_fill_keys($changed, '(reservado)'));
        });

        return redirect()->route('health-profile.show', $student)->with('status', 'Perfil psicosocial y de salud actualizado.');
    }

    private function logQuery(Request $request, Student $student, ?HealthProfile $profile): void
    {
        Audit::log($request, $profile ?? $student, 'perfil.salud_consultado');
    }

    private function viewData(Request $request, Student $student, ?HealthProfile $profile): array
    {
        $user = $request->user();

        return [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'estudiantes'),
            'student' => StudentProfile::header($student),
            'studentModel' => $student,
            'profile' => $profile,
        ];
    }
}
