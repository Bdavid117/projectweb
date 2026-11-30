<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Experience;
use App\Models\ExperienceType;
use App\Models\TutorAssignment;
use App\Models\Tutorship;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** RNF-07 y RNF-19: crear, modificar o eliminar datos del estudiante deja usuario, fecha y valores anterior y nuevo; lo histórico se borra lógicamente. */
class DataChangeAuditTest extends TestCase
{
    use RefreshDatabase;

    private function experiencePayload(array $overrides = []): array
    {
        return $overrides + [
            'experience_type_id' => ExperienceType::where('categoria', 'Deporte y cultura')->firstOrFail()->id,
            'nombre' => 'Semillero de auditoría',
            'fecha_inicio' => '2026-02-01',
        ];
    }

    public function test_an_experience_is_audited_when_registered_edited_and_deleted_and_is_kept_logically(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->signInSeeded(Role::Estudiante);

        $this->post('/experiencias', $this->experiencePayload())->assertRedirect('/experiencias');
        $experience = Experience::where('nombre', 'Semillero de auditoría')->firstOrFail();

        $created = AuditLog::where('accion', 'experiencia_registrada')->firstOrFail();
        $this->assertSame($user->id, $created->user_id);
        $this->assertSame($experience->id, $created->auditable_id);
        $this->assertSame('Semillero de auditoría', $created->valores_nuevos['nombre']);

        $this->put("/experiencias/{$experience->id}", $this->experiencePayload(['nombre' => 'Nombre corregido']))->assertRedirect('/experiencias');
        $edited = AuditLog::where('accion', 'experiencia_actualizada')->firstOrFail();
        $this->assertSame('Semillero de auditoría', $edited->valores_anteriores['nombre']);
        $this->assertSame('Nombre corregido', $edited->valores_nuevos['nombre']);

        $this->delete("/experiencias/{$experience->id}")->assertRedirect('/experiencias');
        $this->assertSoftDeleted($experience);
        $deleted = AuditLog::where('accion', 'experiencia_eliminada')->firstOrFail();
        $this->assertSame('Nombre corregido', $deleted->valores_anteriores['nombre']);
        $this->assertSame($user->id, $deleted->user_id);

        // Ya no aparece en la lista del estudiante, pero la fila y su historial siguen en la base.
        $this->get('/experiencias')->assertDontSee('Nombre corregido');
    }

    public function test_an_unchanged_edit_leaves_no_trail(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Estudiante);
        $this->post('/experiencias', $this->experiencePayload());
        $experience = Experience::where('nombre', 'Semillero de auditoría')->firstOrFail();

        $this->put("/experiencias/{$experience->id}", $this->experiencePayload())->assertRedirect('/experiencias');

        $this->assertSame(0, AuditLog::where('accion', 'experiencia_actualizada')->count());
    }

    public function test_validating_and_rejecting_an_experience_are_audited_with_the_coordinator(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Estudiante);
        $this->post('/experiencias', $this->experiencePayload(['nombre' => 'Para validar']));
        $this->post('/experiencias', $this->experiencePayload(['nombre' => 'Para rechazar']));
        $toValidate = Experience::where('nombre', 'Para validar')->firstOrFail();
        $toReject = Experience::where('nombre', 'Para rechazar')->firstOrFail();

        $coordinator = $this->signInSeeded(Role::Coordinacion);
        $this->post("/experiencias/{$toValidate->id}/validacion")->assertRedirect('/experiencias');
        $this->post("/experiencias/{$toReject->id}/rechazo", ['motivo' => 'Falta el soporte de la participación.'])->assertRedirect('/experiencias');

        $validated = AuditLog::where('accion', 'experiencia_validada')->firstOrFail();
        $this->assertSame($coordinator->id, $validated->user_id);
        $this->assertFalse($validated->valores_anteriores['validada']);
        $this->assertTrue($validated->valores_nuevos['validada']);

        $rejected = AuditLog::where('accion', 'experiencia_rechazada')->firstOrFail();
        $this->assertSame($coordinator->id, $rejected->user_id);
        $this->assertSame('Falta el soporte de la participación.', $rejected->valores_nuevos['motivo_rechazo']);
    }

    public function test_a_tutorship_is_audited_when_registered_edited_and_deleted(): void
    {
        $this->seed(DatabaseSeeder::class);
        $tutor = $this->signInSeededTutor();
        $studentId = TutorAssignment::inCurrentTerm()->where('tutor_id', $tutor->id)->firstOrFail()->student_id;
        $payload = [
            'fecha' => now()->toDateString(),
            'motivo' => 'Revisión de avance',
            'observaciones' => 'El estudiante lleva al día su carga académica y quedó de entregar el borrador.',
            'compromisos' => 'Entregar el borrador.',
        ];

        $this->post("/estudiantes/{$studentId}/tutorias", $payload)->assertRedirect("/estudiantes/{$studentId}");
        $tutorship = Tutorship::where('student_id', $studentId)->latest('id')->firstOrFail();
        $created = AuditLog::where('accion', 'tutoria_registrada')->firstOrFail();
        $this->assertSame($tutor->id, $created->user_id);
        $this->assertSame($tutorship->id, $created->auditable_id);

        $this->put("/tutorias/{$tutorship->id}", ['motivo' => 'Otro'] + $payload)->assertRedirect("/estudiantes/{$studentId}");
        $edited = AuditLog::where('accion', 'tutoria_actualizada')->firstOrFail();
        $this->assertSame('Revisión de avance', $edited->valores_anteriores['motivo']);
        $this->assertSame('Otro', $edited->valores_nuevos['motivo']);

        $this->delete("/tutorias/{$tutorship->id}")->assertRedirect("/estudiantes/{$studentId}");
        $this->assertSoftDeleted($tutorship);
        $this->assertSame(1, AuditLog::where('accion', 'tutoria_eliminada')->where('user_id', $tutor->id)->count());
    }

    public function test_the_trail_screen_shows_these_changes_with_readable_dates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Estudiante);
        $this->post('/experiencias', $this->experiencePayload(['fecha_inicio' => '2026-02-01']));
        $experience = Experience::where('nombre', 'Semillero de auditoría')->firstOrFail();
        $this->put("/experiencias/{$experience->id}", $this->experiencePayload(['fecha_inicio' => '2026-03-15']));

        $this->signInSeeded(Role::Coordinacion);
        $this->get('/admin/bitacora?tipo=experiencia&registro='.$experience->id)->assertOk()
            ->assertSee('Experiencia actualizada')
            ->assertSee('01/02/2026')
            ->assertSee('15/03/2026');
    }
}
