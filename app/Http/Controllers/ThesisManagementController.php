<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\ChangeThesisStatusRequest;
use App\Http\Requests\StoreThesisRequest;
use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\Thesis;
use App\Models\User;
use App\Services\ThesisWorkflow;
use App\Support\Audit;
use App\Support\Navigation;
use App\Support\StudentProfile;
use App\Support\ThesisDetail;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Lado del personal del trabajo de grado: alta por Coordinación (RF-18) y la pantalla del trabajo con su traza para el
 * director, el codirector y Coordinación. El lado del estudiante es ThesisController.
 */
class ThesisManagementController extends Controller
{
    public function __construct(private readonly ThesisWorkflow $workflow)
    {
    }

    public function create(Request $request, Student $student): View|RedirectResponse
    {
        $this->authorize('create', Thesis::class);

        if ($this->hasActiveThesis($student)) {
            return redirect()->route('students.show', $student)->with('status', 'El estudiante ya tiene un trabajo de grado vigente.');
        }

        $user = $request->user();

        return view('theses.create', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'estudiantes'),
            'student' => StudentProfile::header($student),
            'modalities' => Thesis::MODALIDADES,
            'terms' => AcademicTerm::orderByDesc('fecha_inicio')->pluck('codigo', 'id'),
            'currentTermId' => AcademicTerm::current()?->id,
            'teachers' => User::where('role', Role::Profesor->value)->orderBy('name')->pluck('name', 'id'),
            'initialStatus' => Thesis::statusBadge(Thesis::ESTADO_INICIAL)[0],
        ]);
    }

    public function store(StoreThesisRequest $request, Student $student): RedirectResponse
    {
        try {
            $thesis = $this->workflow->register($student, $request->validated(), $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['modalidad' => $e->getMessage()]);
        }

        Audit::log($request, $thesis, 'trabajo_grado_registrado', [], $thesis->only(['modalidad', 'estado', 'term_id', 'director_id', 'codirector_id', 'titulo']));

        return redirect()->route('theses.manage', $thesis)->with('status', 'Trabajo de grado registrado correctamente.');
    }

    /** «Mis trabajos de grado»: los que el profesor dirige o codirige, tenga o no vínculo de tutoría con el estudiante. */
    public function index(Request $request): View
    {
        $user = $request->user();

        $theses = Thesis::where(fn ($q) => $q->where('director_id', $user->id)->orWhere('codirector_id', $user->id))
            ->with(['student.user', 'director', 'codirector', 'term'])
            ->orderByRaw("estado in ('finalizado', 'cancelado')")->latest('id')->get()
            ->map(fn (Thesis $thesis) => ThesisDetail::summary($thesis) + [
                'student' => $thesis->student->user?->name ?? $thesis->student->codigo,
                'code' => $thesis->student->codigo,
                'role' => $thesis->director_id === $user->id ? 'Director' : 'Codirector',
            ]);

        return view('theses.index', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'mis-trabajos-grado'),
            'theses' => $theses,
        ]);
    }

    public function show(Request $request, Thesis $trabajo): View
    {
        $this->authorize('view', $trabajo);

        $user = $request->user();
        $student = $trabajo->student;
        $canSeeProfile = $user->can('view', $student);

        return view('theses.show', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, $user->role === Role::Profesor ? 'mis-trabajos-grado' : 'estudiantes'),
            'student' => StudentProfile::header($student),
            'back' => $canSeeProfile ? route('students.show', $student) : route('theses.index'),
            'backLabel' => $canSeeProfile ? ($student->user?->name ?? $student->codigo) : 'Mis trabajos de grado',
            'thesis' => ThesisDetail::summary($trabajo),
            'history' => ThesisDetail::history($trabajo),
            'canChangeStatus' => $user->can('changeStatus', $trabajo),
            'nextStatuses' => collect($this->workflow->transitionsFor($user, $trabajo))
                ->mapWithKeys(fn (string $estado) => [$estado => Thesis::statusBadge($estado)[0]])->all(),
            'isFinal' => $trabajo->allowedTransitions() === [],
        ]);
    }

    /** RF-20: cambia el estado; la traza guarda el anterior, el nuevo, el autor y la fecha. */
    public function changeStatus(ChangeThesisStatusRequest $request, Thesis $trabajo): RedirectResponse
    {
        $from = $trabajo->estado;
        $to = $request->validated()['estado'];

        try {
            $this->workflow->transition($trabajo, $to, $request->user());
        } catch (DomainException $e) {
            return back()->withErrors(['estado' => $e->getMessage()]);
        }

        Audit::log($request, $trabajo, 'trabajo_grado_estado_cambiado', ['estado' => $from], ['estado' => $to]);

        return redirect()->route('theses.manage', $trabajo)->with('status', 'Estado actualizado a «'.Thesis::statusBadge($to)[0].'».');
    }

    private function hasActiveThesis(Student $student): bool
    {
        return $student->theses()->where('estado', '!=', 'cancelado')->exists();
    }
}
