<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\StoreThesisRequest;
use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\Thesis;
use App\Models\User;
use App\Services\ThesisWorkflow;
use App\Support\Audit;
use App\Support\Navigation;
use App\Support\StudentProfile;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Lado del personal del trabajo de grado: alta por Coordinación (RF-18). El lado del estudiante es ThesisController.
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

        return redirect()->route('students.show', $student)->with('status', 'Trabajo de grado registrado correctamente.');
    }

    private function hasActiveThesis(Student $student): bool
    {
        return $student->theses()->where('estado', '!=', 'cancelado')->exists();
    }
}
