<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\HealthProfile;
use App\Models\Student;
use App\Models\TutorAssignment;
use App\Support\StudentDossier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** RF-10 y RNF-05: perfil psicosocial y de salud, legible solo por Coordinación y con cada lectura y cambio auditados (sin su contenido). */
class HealthProfileTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'DIAGNOSTICO-RESERVADO-12345';

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'resultado_oso' => 'Prueba psicosocial: '.self::SECRET,
            'resultado_salud_mental' => 'Tamizaje sin hallazgos relevantes.',
            'resultado_salud_fisica' => 'Examen físico dentro de lo esperado.',
            'observaciones' => 'Seguimiento semestral.',
        ];
    }

    private function student(): Student
    {
        return Student::firstOrFail();
    }

    public function test_coordinacion_registers_the_profile_and_the_trail_keeps_only_field_names(): void
    {
        $this->seed(DatabaseSeeder::class);
        $coordinator = $this->signInSeeded(Role::Coordinacion);
        $student = $this->student();

        $this->put("/estudiantes/{$student->id}/perfil-salud", $this->payload())->assertRedirect("/estudiantes/{$student->id}/perfil-salud");

        $profile = HealthProfile::where('student_id', $student->id)->firstOrFail();
        $this->assertStringContainsString(self::SECRET, $profile->resultado_oso);

        $log = AuditLog::where('accion', 'perfil_salud_registrado')->firstOrFail();
        $this->assertSame($coordinator->id, $log->user_id);
        $this->assertSame($profile->id, $log->auditable_id);
        $this->assertEqualsCanonicalizing(['resultado_oso', 'resultado_salud_mental', 'resultado_salud_fisica', 'observaciones'], array_keys($log->valores_nuevos));
        $this->assertStringNotContainsString(self::SECRET, json_encode([$log->valores_anteriores, $log->valores_nuevos]));
        $this->assertStringNotContainsString('Tamizaje', json_encode($log->valores_nuevos));
    }

    public function test_an_edit_audits_only_the_changed_fields_by_name(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->student();
        HealthProfile::create(['student_id' => $student->id] + $this->payload());

        $this->put("/estudiantes/{$student->id}/perfil-salud", $this->payload(['observaciones' => 'Nuevo texto confidencial.']))->assertRedirect();

        $log = AuditLog::where('accion', 'perfil_salud_actualizado')->firstOrFail();
        $this->assertSame(['observaciones'], array_keys($log->valores_nuevos));
        $this->assertStringNotContainsString('confidencial', json_encode([$log->valores_anteriores, $log->valores_nuevos]));
        $this->assertStringNotContainsString('Seguimiento semestral', json_encode([$log->valores_anteriores, $log->valores_nuevos]));
    }

    public function test_an_identical_save_leaves_no_trail(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->student();
        HealthProfile::create(['student_id' => $student->id] + $this->payload());

        $this->put("/estudiantes/{$student->id}/perfil-salud", $this->payload())->assertRedirect();

        $this->assertSame(0, AuditLog::whereIn('accion', ['perfil_salud_registrado', 'perfil_salud_actualizado'])->count());
    }

    public function test_every_read_of_a_stored_profile_is_audited_but_an_empty_form_is_not(): void
    {
        $this->seed(DatabaseSeeder::class);
        $coordinator = $this->signInSeeded(Role::Coordinacion);
        $student = $this->student();
        HealthProfile::where('student_id', $student->id)->delete();

        $this->get("/estudiantes/{$student->id}/perfil-salud")->assertOk()->assertSee('Perfil psicosocial y de salud');
        $this->assertSame(0, AuditLog::where('accion', 'perfil_salud_consultado')->count());

        $profile = HealthProfile::create(['student_id' => $student->id] + $this->payload());
        $response = $this->get("/estudiantes/{$student->id}/perfil-salud")->assertOk()->assertSee(self::SECRET);
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->get("/estudiantes/{$student->id}/perfil-salud")->assertOk();

        $reads = AuditLog::where('accion', 'perfil_salud_consultado')->get();
        $this->assertCount(2, $reads);
        $this->assertSame($coordinator->id, $reads->first()->user_id);
        $this->assertSame($profile->id, $reads->first()->auditable_id);
        $this->assertSame([], (array) $reads->first()->valores_nuevos);
    }

    public function test_nobody_but_coordinacion_reads_or_writes_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $tutor = $this->signInSeededTutor();
        $student = TutorAssignment::inCurrentTerm()->where('tutor_id', $tutor->id)->firstOrFail()->student;
        HealthProfile::create(['student_id' => $student->id] + $this->payload());

        $this->get("/estudiantes/{$student->id}/perfil-salud")->assertForbidden();
        $this->put("/estudiantes/{$student->id}/perfil-salud", $this->payload(['observaciones' => 'x']))->assertForbidden();

        foreach ([Role::Profesor, Role::Estudiante] as $role) {
            $this->signInSeeded($role);
            $this->get("/estudiantes/{$student->id}/perfil-salud")->assertForbidden();
            $this->put("/estudiantes/{$student->id}/perfil-salud", $this->payload())->assertForbidden();
        }

        $this->assertSame(0, AuditLog::where('accion', 'perfil_salud_consultado')->count());
        $this->assertSame('Seguimiento semestral.', $student->healthProfile()->value('observaciones'));
    }

    public function test_the_content_never_reaches_a_professors_ficha_or_the_trail_screen_or_the_export(): void
    {
        $this->seed(DatabaseSeeder::class);
        $tutor = $this->signInSeededTutor();
        $student = TutorAssignment::inCurrentTerm()->where('tutor_id', $tutor->id)->firstOrFail()->student;
        HealthProfile::create(['student_id' => $student->id] + $this->payload());

        $this->main("/estudiantes/{$student->id}")->assertDontSee(self::SECRET)->assertDontSee('Tamizaje')->assertDontSee("/estudiantes/{$student->id}/perfil-salud", false);

        $this->signInSeeded(Role::Coordinacion);
        $this->put("/estudiantes/{$student->id}/perfil-salud", $this->payload(['observaciones' => 'Cambio reservado.']));
        $this->get('/admin/bitacora')->assertOk()->assertDontSee(self::SECRET)->assertDontSee('Cambio reservado.');

        $this->assertStringNotContainsString(self::SECRET, json_encode(StudentDossier::build($student)));
    }

    public function test_the_ficha_offers_coordinacion_the_link_and_keeps_the_restriction_notice(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->student();

        $this->main("/estudiantes/{$student->id}")
            ->assertSee('Abrir perfil psicosocial y de salud')
            ->assertSee("/estudiantes/{$student->id}/perfil-salud", false)
            ->assertSee('Cada consulta queda auditada');
    }

    public function test_validation_limits_the_text_and_escapes_the_output(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->student();

        $this->from("/estudiantes/{$student->id}/perfil-salud")
            ->put("/estudiantes/{$student->id}/perfil-salud", $this->payload(['observaciones' => str_repeat('a', 5001)]))
            ->assertSessionHasErrors(['observaciones' => 'Las observaciones no pueden superar los 5000 caracteres.']);
        $this->from("/estudiantes/{$student->id}/perfil-salud")
            ->put("/estudiantes/{$student->id}/perfil-salud", $this->payload(['resultado_oso' => ['x']]))
            ->assertSessionHasErrors('resultado_oso');

        $this->put("/estudiantes/{$student->id}/perfil-salud", $this->payload(['resultado_oso' => '<script>alert(1)</script>']))->assertRedirect();
        $this->get("/estudiantes/{$student->id}/perfil-salud")->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_every_field_may_be_left_empty_and_an_unknown_student_is_404(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->student();

        $this->put("/estudiantes/{$student->id}/perfil-salud", ['resultado_oso' => '', 'resultado_salud_mental' => '', 'resultado_salud_fisica' => '', 'observaciones' => ''])->assertRedirect();
        $this->assertDatabaseMissing('health_profiles', ['student_id' => $student->id]);

        $this->get('/estudiantes/999999/perfil-salud')->assertNotFound();
        $this->get('/estudiantes/99999999999999999999/perfil-salud')->assertNotFound();
    }
}
