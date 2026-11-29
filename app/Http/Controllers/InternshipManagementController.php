<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Http\Requests\StoreInternshipRequest;
use App\Models\AcademicTerm;
use App\Models\Company;
use App\Models\Internship;
use App\Models\Student;
use App\Models\User;
use App\Support\Audit;
use App\Support\Navigation;
use App\Support\StudentProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Lado del personal de la práctica empresarial: alta por Coordinación (RF-21). El lado del estudiante es InternshipController. */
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

        return redirect()->route('students.show', $student)->with('status', 'Práctica registrada correctamente.');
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
