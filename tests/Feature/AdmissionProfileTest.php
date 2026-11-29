<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AdmissionProfile;
use App\Models\School;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** #53: perfil de ingreso del estudiante (RF-09, RF-11). */
class AdmissionProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'school_id' => School::where('nombre', 'Colegio Los Ángeles')->value('id'),
            'puntaje_saber11' => '355,5',
            'puntaje_admision' => '81.25',
            'hobby_formal' => 'Ajedrez federado',
        ];
    }

    public function test_student_sees_and_updates_own_admission_profile_with_audit(): void
    {
        $user = $this->signInSeeded(Role::Estudiante);

        $this->get('/perfil')->assertOk()->assertSee('Perfil de ingreso')->assertSee('Colegio Nacional de Manizales');

        $this->put('/perfil/ingreso', $this->payload())->assertRedirect()->assertSessionHasNoErrors();

        $profile = $user->student->admissionProfile()->first();
        $this->assertSame('355.50', $profile->puntaje_saber11);
        $this->assertSame('81.25', $profile->puntaje_admision);
        $this->assertSame('Ajedrez federado', $profile->hobby_formal);
        $this->assertDatabaseHas('audit_logs', ['accion' => 'perfil.ingreso_actualizado', 'auditable_id' => $profile->id]);
    }

    public function test_saving_without_changes_does_not_write_the_audit_log(): void
    {
        $this->signInSeeded(Role::Estudiante);
        $this->put('/perfil/ingreso', $this->payload());
        $count = \App\Models\AuditLog::where('accion', 'perfil.ingreso_actualizado')->count();

        $this->put('/perfil/ingreso', $this->payload(['puntaje_saber11' => '355.50']))->assertSessionHasNoErrors();

        $this->assertSame($count, \App\Models\AuditLog::where('accion', 'perfil.ingreso_actualizado')->count());
    }

    public function test_scores_and_school_are_validated_on_the_server(): void
    {
        $user = $this->signInSeeded(Role::Estudiante);
        $before = $user->student->admissionProfile()->first()->toArray();

        $this->put('/perfil/ingreso', $this->payload([
            'school_id' => 999999,
            'puntaje_saber11' => '501',
            'puntaje_admision' => '-1',
            'hobby_formal' => str_repeat('x', 256),
        ]))->assertSessionHasErrors(['school_id', 'puntaje_saber11', 'puntaje_admision', 'hobby_formal']);

        $this->put('/perfil/ingreso', $this->payload(['puntaje_saber11' => 'abc', 'puntaje_admision' => '50.123']))
            ->assertSessionHasErrors(['puntaje_saber11', 'puntaje_admision']);

        $this->assertSame($before, $user->student->admissionProfile()->first()->toArray());
    }

    public function test_a_student_without_profile_creates_it(): void
    {
        $student = Student::doesntHave('admissionProfile')->with('user')->firstOrFail();
        $this->actingAs($student->user);

        $this->put('/perfil/ingreso', $this->payload(['hobby_formal' => '']))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('admission_profiles', ['student_id' => $student->id, 'hobby_formal' => null]);
    }

    public function test_coordinacion_edits_any_student_from_the_file(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $student = User::where('email', 'estudiante@unal.edu.co')->firstOrFail()->student;

        $this->get("/estudiantes/{$student->id}")->assertOk()->assertSee('Perfil de ingreso')->assertSee('Editar perfil de ingreso');
        $this->get("/estudiantes/{$student->id}/perfil-ingreso/editar")->assertOk();

        $this->put("/estudiantes/{$student->id}/perfil-ingreso", $this->payload(['puntaje_admision' => '90']))
            ->assertRedirect("/estudiantes/{$student->id}")->assertSessionHasNoErrors();

        $this->assertSame('90.00', AdmissionProfile::where('student_id', $student->id)->value('puntaje_admision'));
    }

    public function test_professor_with_link_sees_the_profile_but_cannot_edit_it(): void
    {
        $tutor = $this->signInSeededTutor();
        $student = Student::visibleTo($tutor)->whereHas('admissionProfile')->firstOrFail();

        $this->get("/estudiantes/{$student->id}")->assertOk()->assertSee('Perfil de ingreso')->assertDontSee('Editar perfil de ingreso');
        $this->get("/estudiantes/{$student->id}/perfil-ingreso/editar")->assertForbidden();
        $this->put("/estudiantes/{$student->id}/perfil-ingreso", $this->payload())->assertForbidden();
    }

    public function test_a_student_cannot_edit_another_students_profile(): void
    {
        $this->signInSeeded(Role::Estudiante);
        $other = Student::whereHas('user', fn ($q) => $q->where('email', '!=', 'estudiante@unal.edu.co'))->firstOrFail();

        $this->put("/estudiantes/{$other->id}/perfil-ingreso", $this->payload())->assertForbidden();
        $this->assertDatabaseMissing('admission_profiles', ['student_id' => $other->id, 'hobby_formal' => 'Ajedrez federado']);
    }

    public function test_other_roles_cannot_use_the_student_endpoint(): void
    {
        $this->signInSeeded(Role::Profesor);
        $this->put('/perfil/ingreso', $this->payload())->assertForbidden();
    }
}
