<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\AcademicTerm;
use App\Models\Alert;
use App\Models\Internship;
use App\Models\Intervention;
use App\Models\Student;
use App\Models\Thesis;
use App\Models\Tutorship;
use App\Models\User;
use App\Support\AlertLabels;
use App\Support\Labels;
use App\Support\Navigation;
use App\Support\StudentProfile;
use App\Support\StudentRoster;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $term = AcademicTerm::current();
        $filters = StudentRoster::filters($request);

        $students = StudentRoster::query($user, $filters, $term)
            ->paginate(config('program.page_size'))
            ->withQueryString();

        return view('students.index', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'estudiantes'),
            'students' => $students->through(fn (Student $student) => $this->row($student)),
            'filters' => $filters,
            'exportParams' => array_filter($filters, fn ($value) => $value !== '' && $value !== 0),
            'cohortOptions' => Student::query()->visibleTo($user)->distinct()->orderBy('cohorte')->pluck('cohorte', 'cohorte'),
            'statusOptions' => ['activo' => 'Activo', 'en_riesgo' => 'En riesgo', 'intercambio' => 'Intercambio', 'egresado' => 'Egresado'],
            'canFilterByTutor' => $user->role === Role::Coordinacion,
            'scopedToTutor' => $user->role === Role::Profesor,
            'hasFilters' => collect($filters)->contains(fn ($value) => $value !== '' && $value !== 0),
            'tutorOptions' => User::where('role', Role::Profesor->value)->whereHas('tutorAssignments')->orderBy('name')->pluck('name', 'id'),
            'activeCount' => Student::query()->visibleTo($user)->where('estado', 'activo')->count(),
        ]);
    }

    private function row(Student $student): array
    {
        $record = $student->academicRecords->first();
        [$status, $tone] = Labels::studentStatus($student->estado);
        $papa = $record ? (float) $record->papa : null;

        return [
            'id' => $student->id,
            'code' => $student->codigo,
            'name' => $student->user->name,
            'cohort' => $student->cohorte,
            'papa' => $papa === null ? '—' : Labels::decimal($papa),
            'papaLow' => $papa !== null && $papa < config('program.papa_alert'),
            'advance' => $record ? (int) round((float) $record->porcentaje_avance) : 0,
            'status' => $status,
            'tone' => $tone,
        ];
    }

    public function show(Request $request, Student $student): View
    {
        $this->authorize('view', $student);

        $user = $request->user();

        return view('students.show', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'estudiantes'),
            'canRegisterTutorship' => $user->can('create', [Tutorship::class, $student]),
            'canRegisterIntervention' => $user->can('create', [Intervention::class, $student]),
            'canRegisterInternship' => $user->can('create', Internship::class),
            'canRegisterThesis' => $user->can('create', Thesis::class) && ! $student->theses()->where('estado', '!=', 'cancelado')->exists(),
            'canEditAdmission' => $user->role === Role::Coordinacion,
            'canViewHealth' => $user->can('viewHealth', $student),
            'canSync' => $user->role === Role::Coordinacion,
            'lastSync' => rescue(fn () => ($at = $student->academicRecords()->max('sincronizado_en'))
                ? \Illuminate\Support\Carbon::parse($at)->format('d/m/Y H:i') : null, null, false),
            // Alertas tempranas del estudiante (RF-37): se atienden aquí mismo o registrando una intervención (#47).
            'alerts' => $student->alerts()->latest('fecha_deteccion')->latest('id')->limit(10)->get()
                ->map(fn (Alert $a) => [
                    'id' => $a->id,
                    'type' => AlertLabels::label($a->tipo),
                    'detail' => $a->detalle,
                    'date' => Labels::date($a->fecha_deteccion),
                    'attended' => $a->atendida,
                    'canAttend' => ! $a->atendida && $user->can('attend', $a),
                ])->all(),
            ...StudentProfile::build($student, $user),
        ]);
    }
}
