<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\AppraiseInternshipRequest;
use App\Http\Requests\StoreInternshipRequest;
use App\Models\AcademicTerm;
use App\Models\Company;
use App\Models\Internship;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use App\Support\InternshipDetail;
use App\Support\Navigation;
use App\Support\StudentProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Lado del personal de la práctica empresarial: alta por Coordinación (RF-21) y la pantalla de la práctica para el asesor y
 * Coordinación. El lado del estudiante es InternshipController.
 */
class InternshipManagementController extends Controller
{
    public function create(Request $request, Student $student): View
    {
        $this->authorize('create', Internship::class);

        $user = $request->user();

        return view('internships.create', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'estudiantes'),
            'student' => StudentProfile::header($student),
            'companies' => Company::orderBy('nombre')->get(['id', 'nombre', 'sector', 'tamano']),
            'terms' => AcademicTerm::orderByDesc('fecha_inicio')->pluck('codigo', 'id'),
            'currentTermId' => AcademicTerm::current()?->id,
            'advisers' => User::where('role', Role::Profesor->value)->orderBy('name')->pluck('name', 'id'),
            'sizes' => config('program.company_sizes'),
        ]);
    }

    public function store(StoreInternshipRequest $request, Student $student): RedirectResponse
    {
        $data = $request->validated();

        $internship = DB::transaction(function () use ($request, $student, $data) {
            $company = ($data['company_id'] ?? null) ? Company::findOrFail($data['company_id']) : $this->newCompany($request, $data);

            $internship = $student->internships()->create([
                'company_id' => $company->id,
                'term_id' => $data['term_id'],
                'asesor_id' => $data['asesor_id'],
                'fecha_inicio' => $data['fecha_inicio'],
                'fecha_fin' => $data['fecha_fin'] ?? null,
                'jefe_nombre' => $data['jefe_nombre'] ?? null,
                'jefe_cargo' => $data['jefe_cargo'] ?? null,
            ]);

            Audit::log($request, $internship, 'practica_registrada', [], $internship->only(['company_id', 'term_id', 'asesor_id', 'fecha_inicio', 'fecha_fin']));

            return $internship;
        });

        return redirect()->route('internships.manage', $internship)->with('status', 'Práctica registrada correctamente.');
    }

    /** «Mis prácticas»: las prácticas que asesora el profesor, tenga o no vínculo de tutoría con el estudiante. */
    public function index(Request $request): View
    {
        $user = $request->user();

        $internships = Internship::where('asesor_id', $user->id)
            ->with(['student.user', 'company', 'term'])->withCount('followUps')
            ->orderByRaw('fecha_fin is not null')->latest('fecha_inicio')->get()
            ->map(fn (Internship $internship) => InternshipDetail::summary($internship) + [
                'student' => $internship->student->user?->name ?? $internship->student->codigo,
                'code' => $internship->student->codigo,
                'followUpCount' => $internship->follow_ups_count,
            ]);

        return view('internships.index', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, 'mis-practicas'),
            'internships' => $internships,
        ]);
    }

    /** Práctica con sus seguimientos y apreciaciones, para el asesor y Coordinación. */
    public function show(Request $request, Internship $practica): View
    {
        $this->authorize('view', $practica);

        $user = $request->user();
        $student = $practica->student;
        $canSeeProfile = $user->can('view', $student);

        return view('internships.show', [
            'user' => $user->viewData(),
            'navGroups' => Navigation::forRole($user->role, $user->role === Role::Profesor ? 'mis-practicas' : 'estudiantes'),
            'student' => StudentProfile::header($student),
            'back' => $canSeeProfile ? route('students.show', $student) : route('internships.index'),
            'backLabel' => $canSeeProfile ? ($student->user?->name ?? $student->codigo) : 'Mis prácticas',
            'internship' => InternshipDetail::summary($practica),
            'followUps' => InternshipDetail::followUps($practica, $user),
            'canFollowUp' => $user->can('followUp', $practica),
            'canAppraise' => $user->can('appraise', $practica),
            'hours' => config('program.tutorship_edit_hours'),
            'appraisals' => InternshipDetail::appraisals($practica),
        ]);
    }

    /** RF-24: guarda una apreciación con su fecha; la otra no se toca. */
    public function appraise(AppraiseInternshipRequest $request, Internship $practica): RedirectResponse
    {
        Audit::update($request, $practica, $request->validated(), 'apreciacion_practica_registrada');

        $label = Internship::APRECIACIONES[$request->route('tipo')];

        return redirect()->route('internships.manage', $practica)->with('status', $label.' guardada correctamente.');
    }

    private function newCompany(Request $request, array $data): Company
    {
        $company = Company::create([
            'nombre' => $data['empresa_nombre'],
            'nit' => $data['empresa_nit'] ?? null,
            'sector' => $data['empresa_sector'],
            'tamano' => $data['empresa_tamano'],
            'ciudad' => $data['empresa_ciudad'] ?? null,
        ]);

        Audit::log($request, $company, 'empresa_registrada', [], $company->only(['nombre', 'nit', 'sector', 'tamano', 'ciudad']));

        return $company;
    }
}
