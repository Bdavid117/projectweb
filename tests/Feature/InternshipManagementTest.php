<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Internship;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** RF-21 (alta), acceso del asesor (sin ficha si no hay vínculo de tutoría), RF-23 (seguimientos) y RF-24 (apreciaciones). */
class InternshipManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function adviser(): User
    {
        return User::where('email', 'profesor@unal.edu.co')->firstOrFail();
    }

    /**
     * Un estudiante sin práctica y sin vínculo de tutoría con NINGÚN profesor. Con orden explícito: sin él PostgreSQL devuelve
     * «el primero» según el orden físico de las filas, que cambia con las escrituras de otras pruebas; y si fuera tutorado de
     * Carlos Pineda (profesor2@, que sí tiene tutorados), su nombre saldría en las alertas de la campana de ese profesor.
     */
    private function unlinkedStudent(): Student
    {
        return Student::whereDoesntHave('internships')
            ->whereDoesntHave('tutorAssignments')
            ->orderBy('id')
            ->firstOrFail();
    }

    private function internshipFor(Student $student, User $adviser): Internship
    {
        return Internship::create([
            'student_id' => $student->id,
            'company_id' => Company::firstOrFail()->id,
            'term_id' => AcademicTerm::current()->id,
            'asesor_id' => $adviser->id,
            'fecha_inicio' => '2026-08-01',
        ]);
    }

    private function validInternship(array $overrides = []): array
    {
        return $overrides + [
            'company_id' => Company::firstOrFail()->id,
            'term_id' => AcademicTerm::current()->id,
            'asesor_id' => $this->adviser()->id,
            'fecha_inicio' => '2026-08-01',
            'fecha_fin' => '2026-12-15',
        ];
    }

    // --- RF-21: alta -----------------------------------------------------------------------------------------------

    public function test_coordination_registers_an_internship_with_a_catalog_company_and_it_is_audited(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->unlinkedStudent();

        $this->get("/estudiantes/{$student->id}")->assertSee('Registrar práctica');
        $this->get("/estudiantes/{$student->id}/practica/crear")->assertOk()->assertSee('Softlogic S.A.S.');

        $response = $this->post("/estudiantes/{$student->id}/practica", $this->validInternship());

        $internship = Internship::where('student_id', $student->id)->firstOrFail();
        $response->assertRedirect("/practicas/{$internship->id}");
        $this->assertSame(AcademicTerm::current()->id, $internship->term_id);
        $this->assertSame($this->adviser()->id, $internship->asesor_id);
        $this->assertTrue(AuditLog::where('accion', 'practica_registrada')->where('auditable_id', $internship->id)->exists());
    }

    public function test_coordination_can_add_a_new_company_to_the_catalog_while_registering(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->unlinkedStudent();

        $this->post("/estudiantes/{$student->id}/practica", $this->validInternship([
            'company_id' => '',
            'empresa_nombre' => 'Agrotech Caldas',
            'empresa_nit' => '901555222-3',
            'empresa_sector' => 'Agroindustria',
            'empresa_tamano' => 'Pequeña',
            'empresa_ciudad' => 'Manizales',
        ]))->assertRedirect();

        $company = Company::where('nombre', 'Agrotech Caldas')->firstOrFail();
        $this->assertSame(['Agroindustria', 'Pequeña'], [$company->sector, $company->tamano]);
        $this->assertSame($company->id, Internship::where('student_id', $student->id)->value('company_id'));
        $this->assertTrue(AuditLog::where('accion', 'empresa_registrada')->where('auditable_id', $company->id)->exists());
    }

    public function test_registration_validation_is_in_spanish(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->unlinkedStudent();
        $url = "/estudiantes/{$student->id}/practica";

        $this->from("{$url}/crear")->post($url, ['company_id' => '', 'fecha_inicio' => '2026-08-01', 'fecha_fin' => '2026-07-01'])
            ->assertSessionHasErrors([
                'empresa_nombre' => 'Seleccione una empresa del catálogo o escriba el nombre de la nueva.',
                'empresa_sector' => 'Indique el sector de la empresa nueva.',
                'empresa_tamano' => 'Indique el tamaño de la empresa nueva.',
                'term_id' => 'Seleccione el periodo académico de la práctica.',
                'asesor_id' => 'Seleccione el profesor asesor.',
                'fecha_fin' => 'La fecha de fin no puede ser anterior a la de inicio.',
            ]);

        // El asesor debe ser un profesor, no cualquier usuario.
        $this->post($url, $this->validInternship(['asesor_id' => User::where('role', Role::Estudiante->value)->value('id')]))
            ->assertSessionHasErrors(['asesor_id' => 'El asesor debe ser un profesor del programa.']);
        // Un NIT repetido no duplica la empresa: hay que elegirla del catálogo.
        $this->post($url, $this->validInternship(['company_id' => '', 'empresa_nombre' => 'Copia', 'empresa_nit' => '900123456-1', 'empresa_sector' => 'X', 'empresa_tamano' => 'Grande']))
            ->assertSessionHasErrors(['empresa_nit' => 'Ya hay una empresa con ese NIT en el catálogo: selecciónela de la lista.']);

        $this->assertFalse(Internship::where('student_id', $student->id)->exists());
    }

    public function test_only_coordination_registers_internships(): void
    {
        $student = $this->unlinkedStudent();

        foreach ([fn () => $this->signInSeededTutor(), fn () => $this->signInSeeded(Role::Estudiante)] as $signIn) {
            $signIn();
            $this->get("/estudiantes/{$student->id}/practica/crear")->assertForbidden();
            $this->post("/estudiantes/{$student->id}/practica", $this->validInternship())->assertForbidden();
        }

        $this->assertFalse(Internship::where('student_id', $student->id)->exists());
    }

    // --- Acceso del asesor -----------------------------------------------------------------------------------------

    public function test_an_adviser_without_tutoring_link_sees_the_internship_but_not_the_profile(): void
    {
        $student = $this->unlinkedStudent();
        $internship = $this->internshipFor($student, $this->adviser());
        $this->actingAs($this->adviser());

        $this->get('/mis-practicas')->assertOk()->assertSee($student->user->name);
        $this->get("/practicas/{$internship->id}")->assertOk()
            ->assertSee('Práctica de '.$student->user->name)
            ->assertSee('Mis prácticas')
            ->assertDontSee("/estudiantes/{$student->id}\"", false);
        $this->get("/estudiantes/{$student->id}")->assertForbidden();
    }

    public function test_other_professors_and_students_cannot_open_an_internship(): void
    {
        $internship = $this->internshipFor($this->unlinkedStudent(), $this->adviser());

        $this->signInSeededTutor();
        $this->get("/practicas/{$internship->id}")->assertForbidden();
        $this->get('/mis-practicas')->assertOk()->assertDontSee($internship->student->user->name);

        $this->signInSeeded(Role::Estudiante);
        $this->get("/practicas/{$internship->id}")->assertForbidden();
        $this->get('/mis-practicas')->assertForbidden();

        $this->signInSeeded(Role::Coordinacion);
        $this->get("/practicas/{$internship->id}")->assertOk();
    }

    // --- RF-23: seguimientos ---------------------------------------------------------------------------------------

    public function test_the_adviser_registers_follow_ups_and_they_accumulate_with_date_and_observation(): void
    {
        Carbon::setTestNow('2026-11-20 10:00');
        $internship = $this->internshipFor($this->unlinkedStudent(), $this->adviser());
        $this->actingAs($this->adviser());

        $this->get("/practicas/{$internship->id}")->assertSee('Registrar seguimiento');
        foreach ([['2026-09-10', 'Primera visita a la empresa, buen arranque.'], ['2026-10-15', 'Segunda visita: avanza en el módulo de reportes.']] as [$fecha, $observacion]) {
            $this->post("/practicas/{$internship->id}/seguimientos", ['fecha' => $fecha, 'observacion' => $observacion])
                ->assertRedirect("/practicas/{$internship->id}");
        }

        $followUps = $internship->followUps()->orderBy('fecha')->get();
        $this->assertCount(2, $followUps);
        $this->assertSame(['2026-09-10', '2026-10-15'], $followUps->map(fn ($f) => $f->fecha->format('Y-m-d'))->all());
        $this->assertSame($this->adviser()->id, $followUps->first()->autor_id);
        $this->assertSame(2, AuditLog::where('accion', 'seguimiento_practica_registrado')->count());
        $this->get("/practicas/{$internship->id}")->assertSeeInOrder(['Segunda visita', 'Primera visita']);
    }

    public function test_follow_up_validation_is_in_spanish(): void
    {
        Carbon::setTestNow('2026-11-20 10:00');
        $internship = $this->internshipFor($this->unlinkedStudent(), $this->adviser());
        $this->actingAs($this->adviser());
        $url = "/practicas/{$internship->id}/seguimientos";

        $this->from("/practicas/{$internship->id}")->post($url, ['fecha' => '', 'observacion' => 'corta'])
            ->assertSessionHasErrors(['fecha' => 'Indique la fecha del seguimiento.', 'observacion' => 'Describa el seguimiento (mínimo 10 caracteres).']);
        $this->post($url, ['fecha' => '2026-12-01', 'observacion' => 'Observación de prueba válida.'])
            ->assertSessionHasErrors(['fecha' => 'La fecha no puede ser posterior a hoy.']);
        $this->post($url, ['fecha' => '2026-07-01', 'observacion' => 'Observación de prueba válida.'])
            ->assertSessionHasErrors(['fecha' => 'La fecha no puede ser anterior al inicio de la práctica.']);

        $this->assertSame(0, $internship->followUps()->count());
    }

    public function test_only_the_adviser_registers_follow_ups(): void
    {
        $internship = $this->internshipFor($this->unlinkedStudent(), $this->adviser());
        $payload = ['fecha' => '2026-09-10', 'observacion' => 'Observación que no debería guardarse.'];

        $this->signInSeededTutor();
        $this->post("/practicas/{$internship->id}/seguimientos", $payload)->assertForbidden();

        // Coordinación ve la práctica y registra apreciaciones, pero los seguimientos son del asesor (RF-23).
        $this->signInSeeded(Role::Coordinacion);
        $this->get("/practicas/{$internship->id}")->assertOk()->assertDontSee('Registrar seguimiento');
        $this->post("/practicas/{$internship->id}/seguimientos", $payload)->assertForbidden();

        $this->assertSame(0, $internship->followUps()->count());
    }

    public function test_the_author_edits_or_deletes_a_follow_up_only_within_the_window(): void
    {
        Carbon::setTestNow('2026-11-20 10:00');
        $internship = $this->internshipFor($this->unlinkedStudent(), $this->adviser());
        $followUp = $internship->followUps()->create(['fecha' => '2026-11-19', 'observacion' => 'Observación original del asesor.', 'autor_id' => $this->adviser()->id]);
        $this->actingAs($this->adviser());

        $this->get("/practicas/{$internship->id}")->assertSee("/seguimientos/{$followUp->id}/editar", false);
        $this->get("/seguimientos/{$followUp->id}/editar")->assertOk();
        $this->put("/seguimientos/{$followUp->id}", ['fecha' => '2026-11-18', 'observacion' => 'Observación corregida del asesor.'])
            ->assertRedirect("/practicas/{$internship->id}");
        $this->assertSame('Observación corregida del asesor.', $followUp->fresh()->observacion);
        $this->assertTrue(AuditLog::where('accion', 'seguimiento_practica_actualizado')->exists());

        Carbon::setTestNow(now()->addHours(config('program.tutorship_edit_hours'))->addMinute());
        $this->get("/practicas/{$internship->id}")->assertDontSee("/seguimientos/{$followUp->id}/editar", false);
        $this->get("/seguimientos/{$followUp->id}/editar")->assertForbidden();
        $this->put("/seguimientos/{$followUp->id}", ['fecha' => '2026-11-18', 'observacion' => 'Cambio fuera de la ventana.'])->assertForbidden();
        $this->delete("/seguimientos/{$followUp->id}")->assertForbidden();
        $this->assertSame('Observación corregida del asesor.', $followUp->fresh()->observacion);
    }

    public function test_a_follow_up_can_be_deleted_by_its_author_and_not_by_others(): void
    {
        Carbon::setTestNow('2026-11-20 10:00');
        $internship = $this->internshipFor($this->unlinkedStudent(), $this->adviser());
        $followUp = $internship->followUps()->create(['fecha' => '2026-11-19', 'observacion' => 'Observación del asesor.', 'autor_id' => $this->adviser()->id]);

        $this->signInSeededTutor();
        $this->delete("/seguimientos/{$followUp->id}")->assertForbidden();

        // Si Coordinación cambia de asesor, el anterior ya no corrige sus seguimientos aunque siga en la ventana.
        $internship->update(['asesor_id' => User::where('email', 'profesor2@unal.edu.co')->value('id')]);
        $this->actingAs($this->adviser());
        $this->delete("/seguimientos/{$followUp->id}")->assertForbidden();

        $internship->update(['asesor_id' => $this->adviser()->id]);
        $this->delete("/seguimientos/{$followUp->id}")->assertRedirect("/practicas/{$internship->id}");
        $this->assertSoftDeleted($followUp);
        $this->assertTrue(AuditLog::where('accion', 'seguimiento_practica_eliminado')->exists());
    }

    // --- RF-24: apreciaciones --------------------------------------------------------------------------------------

    public function test_the_two_appraisals_are_independent_and_each_keeps_its_date(): void
    {
        Carbon::setTestNow('2026-12-20 10:00');
        $internship = $this->internshipFor($this->unlinkedStudent(), $this->adviser());

        $this->actingAs($this->adviser());
        $this->put("/practicas/{$internship->id}/apreciaciones/asesor", ['apreciacion_asesor' => 'Cumplió los objetivos de la práctica.', 'apreciacion_asesor_fecha' => '2026-12-16'])
            ->assertRedirect("/practicas/{$internship->id}");

        $internship->refresh();
        $this->assertSame('Cumplió los objetivos de la práctica.', $internship->apreciacion_asesor);
        $this->assertSame('2026-12-16', $internship->apreciacion_asesor_fecha->format('Y-m-d'));
        $this->assertNull($internship->apreciacion_jefe);
        $this->assertNull($internship->apreciacion_jefe_fecha);

        // Coordinación transcribe la del jefe otro día; la del asesor no cambia.
        $this->signInSeeded(Role::Coordinacion);
        $this->put("/practicas/{$internship->id}/apreciaciones/jefe", ['apreciacion_jefe' => 'Excelente desempeño y compromiso.', 'apreciacion_jefe_fecha' => '2026-12-18'])
            ->assertRedirect();

        $internship->refresh();
        $this->assertSame('2026-12-18', $internship->apreciacion_jefe_fecha->format('Y-m-d'));
        $this->assertSame('2026-12-16', $internship->apreciacion_asesor_fecha->format('Y-m-d'));
        $this->assertSame('Cumplió los objetivos de la práctica.', $internship->apreciacion_asesor);
        $this->assertSame(2, AuditLog::where('accion', 'apreciacion_practica_registrada')->count());
    }

    public function test_appraisal_validation_and_permissions(): void
    {
        Carbon::setTestNow('2026-12-20 10:00');
        $internship = $this->internshipFor($this->unlinkedStudent(), $this->adviser());
        $url = "/practicas/{$internship->id}/apreciaciones/jefe";

        $this->actingAs($this->adviser());
        $this->from("/practicas/{$internship->id}")->put($url, ['apreciacion_jefe' => '', 'apreciacion_jefe_fecha' => '2026-12-31'])
            ->assertSessionHasErrors(['apreciacion_jefe' => 'Escriba la apreciación.', 'apreciacion_jefe_fecha' => 'La fecha no puede ser posterior a hoy.']);
        $this->put("/practicas/{$internship->id}/apreciaciones/otra", ['apreciacion_otra' => 'Texto de prueba válido.'])->assertNotFound();

        $payload = ['apreciacion_jefe' => 'Apreciación que no debería guardarse.', 'apreciacion_jefe_fecha' => '2026-12-18'];
        $this->signInSeededTutor();
        $this->put($url, $payload)->assertForbidden();
        $this->signInSeeded(Role::Estudiante);
        $this->put($url, $payload)->assertForbidden();

        $this->assertNull($internship->fresh()->apreciacion_jefe);
    }

    // --- Visualización y aislamiento -------------------------------------------------------------------------------

    public function test_the_student_sees_follow_ups_and_dated_appraisals_on_their_internship_page(): void
    {
        $juan = Student::where('codigo', '2020123')->firstOrFail();
        $juan->internships()->firstOrFail()->update(['apreciacion_asesor' => 'Muy buen desempeño en el proyecto.', 'apreciacion_asesor_fecha' => '2026-11-10']);

        $this->signInSeeded(Role::Estudiante);
        $this->get('/practica')->assertOk()
            ->assertSee('Seguimientos del asesor')
            ->assertSee('Primera visita: el estudiante se integró al equipo')
            ->assertSee('Muy buen desempeño en el proyecto.')
            ->assertSee('10/11/2026')
            ->assertSee('2026-2')
            ->assertDontSee('Registrar seguimiento');
    }

    public function test_the_profile_shows_follow_ups_and_appraisals_with_a_link_only_for_who_can_open_the_internship(): void
    {
        $juan = Student::where('codigo', '2020123')->firstOrFail();
        $internship = $juan->internships()->firstOrFail();

        $this->signInSeeded(Role::Coordinacion);
        $this->get("/estudiantes/{$juan->id}")->assertOk()
            ->assertSee('Seguimientos del asesor')
            ->assertSee('Primera visita: el estudiante se integró al equipo')
            ->assertSee('Apreciación del jefe')
            ->assertSee("/practicas/{$internship->id}", false);

        // Un profesor con vínculo de tutoría que no es el asesor ve los seguimientos en la ficha, pero no abre la práctica.
        $internship->update(['asesor_id' => $this->adviser()->id]);
        $this->signInSeededTutor();
        $this->get("/estudiantes/{$juan->id}")->assertOk()
            ->assertSee('Primera visita: el estudiante se integró al equipo')
            ->assertDontSee("/practicas/{$internship->id}", false);
        $this->get("/practicas/{$internship->id}")->assertForbidden();
    }

    public function test_follow_ups_and_appraisals_do_not_leak_between_students(): void
    {
        Carbon::setTestNow('2026-11-20 10:00');
        $other = $this->unlinkedStudent();
        $internship = $this->internshipFor($other, $this->adviser());
        $internship->followUps()->create(['fecha' => '2026-11-01', 'observacion' => 'Observación privada de otra práctica.', 'autor_id' => $this->adviser()->id]);
        $internship->update(['apreciacion_jefe' => 'Apreciación de otra práctica.', 'apreciacion_jefe_fecha' => '2026-11-02']);

        // Juan (estudiante@) solo ve su propia práctica.
        $this->signInSeeded(Role::Estudiante);
        $this->get('/practica')->assertOk()
            ->assertDontSee('Observación privada de otra práctica.')
            ->assertDontSee('Apreciación de otra práctica.');

        // El asesor de Juan no ve la práctica de otro estudiante ni puede escribirle seguimientos.
        $this->signInSeededTutor();
        $this->get('/mis-practicas')->assertDontSee($other->user->name);
        $this->post("/practicas/{$internship->id}/seguimientos", ['fecha' => '2026-11-10', 'observacion' => 'Intento desde otra práctica.'])->assertForbidden();
        $this->assertSame(1, $internship->followUps()->count());
    }
}
