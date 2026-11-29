<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\HealthProfile;
use App\Models\Student;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** #25: perfil psicosocial y de salud, solo Coordinación y con auditoría de cada consulta (RNF-05, RNF-07). */
class HealthProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function juan(): Student
    {
        return Student::where('codigo', '2020123')->firstOrFail();
    }

    public function test_coordination_reads_the_profile_and_each_query_is_audited(): void
    {
        $coordinator = $this->signInSeeded(Role::Coordinacion);
        $profile = HealthProfile::create(['student_id' => $this->juan()->id, 'resultado_salud_mental' => 'Ansiedad leve en evaluaciones']);

        $this->get('/estudiantes/'.$this->juan()->id.'/perfil-salud')
            ->assertOk()
            ->assertSee('Perfil psicosocial y de salud')
            ->assertSee('Ansiedad leve en evaluaciones');
        $this->get('/estudiantes/'.$this->juan()->id.'/perfil-salud')->assertOk();

        $this->assertSame(2, AuditLog::where([
            'accion' => 'perfil.salud_consultado',
            'user_id' => $coordinator->id,
            'auditable_type' => HealthProfile::class,
            'auditable_id' => $profile->id,
        ])->count());
    }

    public function test_querying_a_student_without_profile_is_audited_on_the_student(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->juan();
        $student->healthProfile()->delete();

        $this->get('/estudiantes/'.$student->id.'/perfil-salud')->assertOk()->assertSee('Sin perfil psicosocial y de salud.');

        $this->assertDatabaseHas('audit_logs', [
            'accion' => 'perfil.salud_consultado',
            'auditable_type' => Student::class,
            'auditable_id' => $student->id,
        ]);
    }

    public function test_opening_the_edit_form_also_counts_as_a_query(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/estudiantes/'.$this->juan()->id.'/perfil-salud/editar')->assertOk()->assertSee('Guardar perfil');

        $this->assertSame(1, AuditLog::where('accion', 'perfil.salud_consultado')->count());
    }

    public function test_professor_and_student_cannot_see_or_change_it_and_leave_no_trace(): void
    {
        $student = $this->juan();
        HealthProfile::updateOrCreate(['student_id' => $student->id], ['observaciones' => 'Dato reservado']);

        // Ni siquiera su tutor vigente (Carlos Pineda) ni el propio estudiante.
        foreach (['tutor', 'estudiante'] as $who) {
            $who === 'tutor' ? $this->signInSeededTutor() : $this->signInSeeded(Role::Estudiante);

            $this->get('/estudiantes/'.$student->id.'/perfil-salud')->assertForbidden();
            $this->get('/estudiantes/'.$student->id.'/perfil-salud/editar')->assertForbidden();
            $this->put('/estudiantes/'.$student->id.'/perfil-salud', ['observaciones' => 'Cambio'])->assertForbidden();
        }

        $this->assertSame('Dato reservado', $student->healthProfile()->value('observaciones'));
        $this->assertSame(0, AuditLog::where('accion', 'like', 'perfil.salud%')->count());
    }

    public function test_coordination_registers_the_profile_and_the_log_keeps_fields_not_content(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->juan();
        $student->healthProfile()->delete();

        $this->put('/estudiantes/'.$student->id.'/perfil-salud', [
            'resultado_oso' => '  Riesgo bajo  ',
            'resultado_salud_mental' => '',
            'observaciones' => 'Seguimiento con bienestar',
        ])->assertRedirect('/estudiantes/'.$student->id.'/perfil-salud')->assertSessionHasNoErrors();

        $profile = $student->healthProfile()->firstOrFail();
        $this->assertSame('Riesgo bajo', $profile->resultado_oso);
        $this->assertNull($profile->resultado_salud_mental);

        $log = AuditLog::where('accion', 'perfil.salud_actualizado')->sole();
        $this->assertSame(['(reservado)', '(reservado)'], array_values($log->valores_nuevos));
        $this->assertArrayHasKey('resultado_oso', $log->valores_nuevos);
        $this->assertStringNotContainsString('Riesgo bajo', json_encode($log->valores_nuevos));
        $this->assertStringNotContainsString('bienestar', json_encode($log->valores_anteriores));
    }

    public function test_saving_without_changes_writes_nothing(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->juan();
        HealthProfile::updateOrCreate(['student_id' => $student->id], [
            'resultado_oso' => 'Riesgo bajo', 'resultado_salud_mental' => null, 'resultado_salud_fisica' => null, 'observaciones' => null,
        ]);

        $this->put('/estudiantes/'.$student->id.'/perfil-salud', ['resultado_oso' => 'Riesgo bajo'])->assertSessionHasNoErrors();

        $this->assertSame(0, AuditLog::where('accion', 'perfil.salud_actualizado')->count());
    }

    public function test_fields_are_limited_in_length(): void
    {
        $this->signInSeeded(Role::Coordinacion);

        $this->put('/estudiantes/'.$this->juan()->id.'/perfil-salud', ['observaciones' => str_repeat('x', 5001)])
            ->assertSessionHasErrors('observaciones');
    }

    public function test_the_student_file_links_to_the_profile_only_for_coordination(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $this->get('/estudiantes/'.$this->juan()->id)->assertOk()->assertSee('Consultar perfil psicosocial y de salud');

        // Abrir la ficha no es consultar el perfil: no deja rastro.
        $this->assertSame(0, AuditLog::where('accion', 'perfil.salud_consultado')->count());

        $this->signInSeededTutor();
        $this->get('/estudiantes/'.$this->juan()->id)->assertOk()->assertDontSee('Consultar perfil psicosocial y de salud');
    }
}
