<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AdmissionProfile;
use App\Models\AuditLog;
use App\Models\School;
use App\Models\Student;
use App\Models\TutorAssignment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** RF-09 y RF-11: perfil de ingreso (colegio del catálogo, Saber 11, admisión) y hobby; lo edita el estudiante y Coordinación. */
class AdmissionProfileTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'school_id' => School::where('nombre', 'Colegio Los Ángeles')->firstOrFail()->id,
            'puntaje_saber11' => '312.5',
            'puntaje_admision' => '71.2',
            'hobby_formal' => 'Ajedrez federado',
        ];
    }

    private function ownStudent(): Student
    {
        return $this->signInSeeded(Role::Estudiante)->student;
    }

    public function test_the_student_sees_the_form_with_the_school_catalog_and_the_saved_values(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->ownStudent();
        AdmissionProfile::updateOrCreate(['student_id' => $student->id], $this->payload());

        $this->get('/perfil')->assertOk()
            ->assertSee('Perfil de ingreso')
            ->assertSee('Colegio Nacional de Manizales')
            ->assertSee('Colegio Los Ángeles')
            ->assertSee('value="312,5"', false)
            ->assertSee('value="71,2"', false)
            ->assertSee('Ajedrez federado');
    }

    public function test_the_student_registers_and_then_edits_their_profile_and_every_change_is_audited(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->ownStudent();
        AdmissionProfile::where('student_id', $student->id)->delete();

        $this->put('/perfil/ingreso', $this->payload())->assertRedirect('/perfil');

        $profile = AdmissionProfile::where('student_id', $student->id)->firstOrFail();
        $this->assertSame('Colegio Los Ángeles', $profile->school->nombre);
        $this->assertEquals(312.5, (float) $profile->puntaje_saber11);
        $this->assertEquals(71.2, (float) $profile->puntaje_admision);
        $this->assertSame('Ajedrez federado', $profile->hobby_formal);
        $this->assertSame(1, AuditLog::where('accion', 'perfil_ingreso_registrado')->count());

        $this->put('/perfil/ingreso', $this->payload(['puntaje_saber11' => '350', 'hobby_formal' => 'Natación']))->assertRedirect('/perfil');
        $log = AuditLog::where('accion', 'perfil_ingreso_actualizado')->firstOrFail();
        $this->assertSame($student->user_id, $log->user_id);
        $this->assertEquals(312.5, (float) $log->valores_anteriores['puntaje_saber11']);
        $this->assertEquals(350, (float) $log->valores_nuevos['puntaje_saber11']);
        $this->assertSame('Natación', $log->valores_nuevos['hobby_formal']);
        $this->assertArrayNotHasKey('puntaje_admision', $log->valores_nuevos);
    }

    public function test_an_identical_save_leaves_no_trail(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->ownStudent();
        AdmissionProfile::updateOrCreate(['student_id' => $student->id], $this->payload());

        $this->put('/perfil/ingreso', $this->payload())->assertRedirect('/perfil');

        $this->assertSame(0, AuditLog::whereIn('accion', ['perfil_ingreso_registrado', 'perfil_ingreso_actualizado'])->count());
    }

    public function test_scores_validate_their_range_and_the_school_must_come_from_the_catalog(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->ownStudent();
        AdmissionProfile::where('student_id', $student->id)->delete();

        $this->from('/perfil')->put('/perfil/ingreso', $this->payload(['puntaje_saber11' => '501']))->assertSessionHasErrors(['puntaje_saber11' => 'El puntaje Saber 11 debe estar entre 0 y 500.']);
        $this->from('/perfil')->put('/perfil/ingreso', $this->payload(['puntaje_saber11' => '-1']))->assertSessionHasErrors('puntaje_saber11');
        $this->from('/perfil')->put('/perfil/ingreso', $this->payload(['puntaje_admision' => '100.5']))->assertSessionHasErrors(['puntaje_admision' => 'El puntaje de admisión debe estar entre 0 y 100.']);
        $this->from('/perfil')->put('/perfil/ingreso', $this->payload(['puntaje_admision' => 'alto']))->assertSessionHasErrors('puntaje_admision');
        $this->from('/perfil')->put('/perfil/ingreso', $this->payload(['school_id' => '999999']))->assertSessionHasErrors(['school_id' => 'Seleccione un colegio del catálogo.']);
        $this->from('/perfil')->put('/perfil/ingreso', $this->payload(['hobby_formal' => str_repeat('a', 121)]))->assertSessionHasErrors('hobby_formal');
        $this->from('/perfil')->put('/perfil/ingreso', $this->payload(['school_id' => ['1'], 'puntaje_saber11' => ['1']]))->assertSessionHasErrors(['school_id', 'puntaje_saber11']);

        $this->assertDatabaseMissing('admission_profiles', ['student_id' => $student->id]);
    }

    public function test_the_limits_themselves_are_valid_and_a_comma_decimal_is_accepted(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->ownStudent();

        $this->put('/perfil/ingreso', $this->payload(['puntaje_saber11' => '0', 'puntaje_admision' => '100']))->assertSessionHasNoErrors();
        $this->put('/perfil/ingreso', $this->payload(['puntaje_saber11' => '500', 'puntaje_admision' => '0']))->assertSessionHasNoErrors();
        $this->put('/perfil/ingreso', $this->payload(['puntaje_saber11' => '340,5', 'puntaje_admision' => '78,4']))->assertSessionHasNoErrors();

        $profile = AdmissionProfile::where('student_id', $student->id)->firstOrFail();
        $this->assertEquals(340.5, (float) $profile->puntaje_saber11);
        $this->assertEquals(78.4, (float) $profile->puntaje_admision);
    }

    public function test_every_field_is_optional_and_the_hobby_can_be_cleared(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->ownStudent();
        AdmissionProfile::updateOrCreate(['student_id' => $student->id], $this->payload());

        $this->put('/perfil/ingreso', ['school_id' => '', 'puntaje_saber11' => '', 'puntaje_admision' => '', 'hobby_formal' => ''])->assertRedirect('/perfil');

        $profile = AdmissionProfile::where('student_id', $student->id)->firstOrFail();
        $this->assertNull($profile->school_id);
        $this->assertNull($profile->puntaje_saber11);
        $this->assertNull($profile->hobby_formal);
    }

    public function test_saving_everything_empty_when_there_is_no_profile_creates_nothing(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->ownStudent();
        AdmissionProfile::where('student_id', $student->id)->delete();

        $this->put('/perfil/ingreso', ['school_id' => '', 'puntaje_saber11' => '', 'puntaje_admision' => '', 'hobby_formal' => ''])->assertRedirect('/perfil');

        $this->assertDatabaseMissing('admission_profiles', ['student_id' => $student->id]);
        $this->assertSame(0, AuditLog::where('accion', 'perfil_ingreso_registrado')->count());
    }

    public function test_only_students_use_their_own_endpoint(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->signInSeeded(Role::Profesor);
        $this->put('/perfil/ingreso', $this->payload())->assertForbidden();
        $this->signInSeeded(Role::Coordinacion);
        $this->put('/perfil/ingreso', $this->payload())->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => Role::Estudiante]));
        $this->put('/perfil/ingreso', $this->payload())->assertForbidden();
    }

    public function test_coordinacion_edits_any_students_profile_and_is_the_audited_author(): void
    {
        $this->seed(DatabaseSeeder::class);
        $coordinator = $this->signInSeeded(Role::Coordinacion);
        $student = Student::where('user_id', User::where('email', 'estudiante@unal.edu.co')->value('id'))->firstOrFail();
        AdmissionProfile::where('student_id', $student->id)->delete();

        $this->get("/estudiantes/{$student->id}/perfil-ingreso")->assertOk()->assertSee('Perfil de ingreso')->assertSee($student->user->name);
        $this->put("/estudiantes/{$student->id}/perfil-ingreso", $this->payload())->assertRedirect("/estudiantes/{$student->id}");

        $this->assertSame('Ajedrez federado', AdmissionProfile::where('student_id', $student->id)->value('hobby_formal'));
        $log = AuditLog::where('accion', 'perfil_ingreso_registrado')->firstOrFail();
        $this->assertSame($coordinator->id, $log->user_id);
        $this->assertSame($student->id, AdmissionProfile::findOrFail($log->auditable_id)->student_id);
    }

    public function test_professors_and_students_cannot_use_the_coordination_screens(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = Student::firstOrFail();

        foreach ([Role::Estudiante, Role::Profesor] as $role) {
            $this->signInSeeded($role);
            $this->get("/estudiantes/{$student->id}/perfil-ingreso")->assertForbidden();
            $this->put("/estudiantes/{$student->id}/perfil-ingreso", $this->payload())->assertForbidden();
        }

        $this->signInSeededTutor();
        $this->get("/estudiantes/{$student->id}/perfil-ingreso")->assertForbidden();
    }

    public function test_an_unknown_student_is_a_404(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/estudiantes/999999/perfil-ingreso')->assertNotFound();
        $this->get('/estudiantes/99999999999999999999/perfil-ingreso')->assertNotFound();
    }

    public function test_the_ficha_shows_the_profile_to_coordinacion_with_an_edit_link_and_to_a_linked_professor_without_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $tutor = $this->signInSeededTutor();
        $student = TutorAssignment::inCurrentTerm()->where('tutor_id', $tutor->id)->firstOrFail()->student;
        AdmissionProfile::updateOrCreate(['student_id' => $student->id], $this->payload());

        $this->main("/estudiantes/{$student->id}")
            ->assertSee('Perfil de ingreso')
            ->assertSee('Colegio Los Ángeles')
            ->assertSee('Privado')
            ->assertSee('312,5')
            ->assertSee('Ajedrez federado')
            ->assertDontSee("/estudiantes/{$student->id}/perfil-ingreso", false);

        $this->signInSeeded(Role::Coordinacion);
        $this->main("/estudiantes/{$student->id}")->assertSee('Colegio Los Ángeles')->assertSee("/estudiantes/{$student->id}/perfil-ingreso", false);
    }

    public function test_the_ficha_says_when_there_is_no_profile(): void
    {
        $this->seed(DatabaseSeeder::class);
        AdmissionProfile::query()->delete();
        $this->signInSeeded(Role::Coordinacion);
        $student = Student::firstOrFail();

        $this->main("/estudiantes/{$student->id}")->assertSee('Perfil de ingreso')->assertSee('Aún sin registrar');
    }

    public function test_the_trail_names_the_record_as_an_admission_profile(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->ownStudent();
        $this->put('/perfil/ingreso', $this->payload(['hobby_formal' => 'Ajedrez federado']));
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/bitacora?tipo=perfil-ingreso')->assertOk()->assertSee('Perfil de ingreso #')->assertSee('Ajedrez federado');
    }
}
