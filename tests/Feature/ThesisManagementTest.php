<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicTerm;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\Thesis;
use App\Models\ThesisStatusHistory;
use App\Models\User;
use App\Services\ThesisWorkflow;
use Database\Seeders\DatabaseSeeder;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** RF-18 (alta), acceso del director sin ficha, RF-20 (cambios de estado con traza) y un solo trabajo vigente. */
class ThesisManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    /** María Londoño (profesor@): dirige el trabajo sembrado de Juan y no tiene vínculo de tutoría con él. */
    private function director(): User
    {
        return User::where('email', 'profesor@unal.edu.co')->firstOrFail();
    }

    private function coordination(): User
    {
        return User::where('email', 'coordinacion@unal.edu.co')->firstOrFail();
    }

    private function juan(): Student
    {
        return Student::where('codigo', '2020123')->firstOrFail();
    }

    private function juanThesis(): Thesis
    {
        return $this->juan()->theses()->firstOrFail();
    }

    private function studentWithoutThesis(): Student
    {
        return Student::whereDoesntHave('theses')->orderBy('id')->firstOrFail();
    }

    private function validThesis(array $overrides = []): array
    {
        return $overrides + [
            'modalidad' => 'trabajo_investigativo',
            'term_id' => AcademicTerm::current()->id,
            'director_id' => $this->director()->id,
            'titulo' => 'Analítica de deserción estudiantil',
        ];
    }

    // --- RF-18: alta -----------------------------------------------------------------------------------------------

    public function test_coordination_registers_a_thesis_with_initial_status_and_its_first_trace(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->studentWithoutThesis();

        $this->get("/estudiantes/{$student->id}")->assertSee('Registrar trabajo de grado');
        $this->get("/estudiantes/{$student->id}/trabajo-de-grado/crear")->assertOk()->assertSee('Trabajo investigativo (monografía)');

        $response = $this->post("/estudiantes/{$student->id}/trabajo-de-grado", $this->validThesis());

        $thesis = $student->theses()->firstOrFail();
        $response->assertRedirect("/trabajos-de-grado/{$thesis->id}");
        $this->assertSame(['trabajo_investigativo', 'en_desarrollo', AcademicTerm::current()->id, $this->director()->id], [$thesis->modalidad, $thesis->estado, $thesis->term_id, $thesis->director_id]);

        $trace = $thesis->statusHistory()->sole();
        $this->assertNull($trace->estado_anterior);
        $this->assertSame('en_desarrollo', $trace->estado_nuevo);
        $this->assertSame($this->coordination()->id, $trace->user_id);
        $this->assertTrue(AuditLog::where('accion', 'trabajo_grado_registrado')->where('auditable_id', $thesis->id)->exists());
    }

    public function test_registration_validation_is_in_spanish(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $student = $this->studentWithoutThesis();
        $url = "/estudiantes/{$student->id}/trabajo-de-grado";

        $this->from("{$url}/crear")->post($url, ['modalidad' => 'otra'])
            ->assertSessionHasErrors([
                'modalidad' => 'Seleccione una modalidad de la lista.',
                'term_id' => 'Seleccione el periodo académico.',
                'director_id' => 'Seleccione el director.',
            ]);
        $this->post($url, $this->validThesis(['director_id' => User::where('role', Role::Estudiante->value)->value('id')]))
            ->assertSessionHasErrors(['director_id' => 'El director debe ser un profesor del programa.']);
        $this->post($url, $this->validThesis(['codirector_id' => $this->director()->id]))
            ->assertSessionHasErrors(['codirector_id' => 'El codirector no puede ser el mismo director.']);

        $this->assertFalse($student->theses()->exists());
    }

    public function test_only_coordination_registers_theses(): void
    {
        $student = $this->studentWithoutThesis();

        foreach ([fn () => $this->actingAs($this->director()), fn () => $this->signInSeeded(Role::Estudiante)] as $signIn) {
            $signIn();
            $this->get("/estudiantes/{$student->id}/trabajo-de-grado/crear")->assertForbidden();
            $this->post("/estudiantes/{$student->id}/trabajo-de-grado", $this->validThesis())->assertForbidden();
        }

        $this->assertFalse($student->theses()->exists());
    }

    // --- Un solo trabajo vigente -----------------------------------------------------------------------------------

    public function test_a_student_with_an_active_thesis_cannot_get_a_second_one(): void
    {
        $this->signInSeeded(Role::Coordinacion);
        $juan = $this->juan();

        $this->get("/estudiantes/{$juan->id}")->assertDontSee('Registrar trabajo de grado');
        $this->get("/estudiantes/{$juan->id}/trabajo-de-grado/crear")->assertRedirect("/estudiantes/{$juan->id}");
        $this->post("/estudiantes/{$juan->id}/trabajo-de-grado", $this->validThesis())
            ->assertSessionHasErrors(['modalidad' => 'El estudiante ya tiene un trabajo de grado vigente. Cancele el actual antes de registrar otro.']);
        $this->assertSame(1, $juan->theses()->count());

        // El índice único parcial también lo impide fuera del servicio.
        $this->expectException(QueryException::class);
        Thesis::create(['student_id' => $juan->id, 'modalidad' => 'pasantia', 'estado' => 'en_desarrollo', 'term_id' => AcademicTerm::current()->id]);
    }

    public function test_after_cancelling_coordination_can_register_a_new_thesis_and_the_old_one_is_kept(): void
    {
        $old = $this->juanThesis();
        app(ThesisWorkflow::class)->transition($old, 'cancelado', $this->coordination());

        $this->signInSeeded(Role::Coordinacion);
        $this->post("/estudiantes/{$this->juan()->id}/trabajo-de-grado", $this->validThesis())->assertRedirect();

        $this->assertSame(['cancelado', 'en_desarrollo'], $this->juan()->theses()->orderBy('id')->pluck('estado')->all());
        $this->assertSame(2, $old->statusHistory()->count());
    }

    // --- Acceso del director ---------------------------------------------------------------------------------------

    public function test_a_director_without_tutoring_link_sees_the_thesis_but_not_the_profile(): void
    {
        $thesis = $this->juanThesis();
        $this->actingAs($this->director());

        $this->get('/mis-trabajos-de-grado')->assertOk()->assertSee($this->juan()->user->name)->assertSee('Director');
        $this->get("/trabajos-de-grado/{$thesis->id}")->assertOk()
            ->assertSee('Traza de estados')
            ->assertSee('Registro del trabajo de grado')
            ->assertSee('Mis trabajos de grado');
        $this->get("/estudiantes/{$this->juan()->id}")->assertForbidden();
    }

    public function test_the_codirector_sees_the_thesis_and_other_users_do_not(): void
    {
        $thesis = $this->juanThesis();
        $tutor = User::where('email', 'profesor2@unal.edu.co')->firstOrFail();

        // Carlos Pineda tiene vínculo de tutoría con Juan (ve su ficha), pero no dirige su trabajo.
        $this->actingAs($tutor);
        $this->get("/trabajos-de-grado/{$thesis->id}")->assertForbidden();
        $this->get('/mis-trabajos-de-grado')->assertOk()->assertDontSee("/trabajos-de-grado/{$thesis->id}", false);

        $thesis->update(['codirector_id' => $tutor->id]);
        $this->get("/trabajos-de-grado/{$thesis->id}")->assertOk();
        $this->get('/mis-trabajos-de-grado')->assertSee('Codirector');

        $this->signInSeeded(Role::Estudiante);
        $this->get("/trabajos-de-grado/{$thesis->id}")->assertForbidden();
        $this->get('/mis-trabajos-de-grado')->assertForbidden();
    }

    // --- RF-20: cambios de estado ----------------------------------------------------------------------------------

    public function test_each_status_change_keeps_date_author_and_previous_states(): void
    {
        $thesis = $this->juanThesis();
        $url = "/trabajos-de-grado/{$thesis->id}/estado";

        Carbon::setTestNow('2026-11-10 08:30');
        $this->actingAs($this->director());
        $this->put($url, ['estado' => 'en_evaluacion'])->assertRedirect("/trabajos-de-grado/{$thesis->id}");

        Carbon::setTestNow('2026-11-20 15:00');
        $this->signInSeeded(Role::Coordinacion);
        $this->put($url, ['estado' => 'finalizado'])->assertRedirect();

        $this->assertSame('finalizado', $thesis->fresh()->estado);
        $trace = $thesis->statusHistory()->orderBy('id')->get();
        $this->assertSame([[null, 'en_desarrollo'], ['en_desarrollo', 'en_evaluacion'], ['en_evaluacion', 'finalizado']],
            $trace->map(fn ($t) => [$t->estado_anterior, $t->estado_nuevo])->all());
        $this->assertSame([$this->director()->id, $this->coordination()->id], $trace->slice(1)->pluck('user_id')->values()->all());
        $this->assertSame(['2026-11-10 08:30', '2026-11-20 15:00'], $trace->slice(1)->map(fn ($t) => $t->fecha->format('Y-m-d H:i'))->values()->all());
        $this->assertSame(2, AuditLog::where('accion', 'trabajo_grado_estado_cambiado')->count());

        $this->get("/trabajos-de-grado/{$thesis->id}")->assertSeeInOrder(['Finalizado', 'En evaluación', 'Registro del trabajo de grado'])
            ->assertSee('Es un estado final');
    }

    public function test_invalid_transitions_are_rejected_and_leave_no_trace(): void
    {
        $thesis = $this->juanThesis();
        $url = "/trabajos-de-grado/{$thesis->id}/estado";
        $this->signInSeeded(Role::Coordinacion);

        // De en_desarrollo no se salta a finalizado.
        $this->from("/trabajos-de-grado/{$thesis->id}")->put($url, ['estado' => 'finalizado'])
            ->assertSessionHasErrors(['estado' => 'No se puede pasar de «En desarrollo» a «Finalizado».']);
        $this->put($url, ['estado' => 'en_desarrollo'])->assertSessionHasErrors('estado');
        $this->put($url, ['estado' => 'archivado'])->assertSessionHasErrors(['estado' => 'Seleccione un estado de la lista.']);

        // Un estado final no admite más cambios.
        $this->put($url, ['estado' => 'cancelado'])->assertSessionHasNoErrors();
        $this->put($url, ['estado' => 'en_desarrollo'])->assertSessionHasErrors(['estado' => 'No se puede pasar de «Cancelado» a «En desarrollo».']);

        $this->assertSame('cancelado', $thesis->fresh()->estado);
        $this->assertSame(2, $thesis->statusHistory()->count());
    }

    public function test_the_director_only_moves_between_development_and_evaluation(): void
    {
        $thesis = $this->juanThesis();
        $url = "/trabajos-de-grado/{$thesis->id}/estado";
        $this->actingAs($this->director());

        $this->get("/trabajos-de-grado/{$thesis->id}")->assertSee('Cambiar estado')->assertSee('En evaluación')->assertDontSee('value="cancelado"', false);
        $this->put($url, ['estado' => 'cancelado'])->assertSessionHasErrors(['estado' => 'Solo Coordinación puede finalizar o cancelar el trabajo de grado.']);

        $this->put($url, ['estado' => 'en_evaluacion'])->assertSessionHasNoErrors();
        $this->put($url, ['estado' => 'finalizado'])->assertSessionHasErrors(['estado' => 'Solo Coordinación puede finalizar o cancelar el trabajo de grado.']);
        $this->put($url, ['estado' => 'en_desarrollo'])->assertSessionHasNoErrors();

        $this->assertSame('en_desarrollo', $thesis->fresh()->estado);
        $this->assertSame(3, $thesis->statusHistory()->count());
    }

    public function test_the_codirector_other_professors_and_students_cannot_change_the_status(): void
    {
        $thesis = $this->juanThesis();
        $tutor = User::where('email', 'profesor2@unal.edu.co')->firstOrFail();
        $url = "/trabajos-de-grado/{$thesis->id}/estado";

        $this->actingAs($tutor);
        $this->put($url, ['estado' => 'en_evaluacion'])->assertForbidden();

        // El codirector ve el trabajo y su traza, pero no cambia el estado.
        $thesis->update(['codirector_id' => $tutor->id]);
        $this->get("/trabajos-de-grado/{$thesis->id}")->assertOk()->assertDontSee('Cambiar estado');
        $this->put($url, ['estado' => 'en_evaluacion'])->assertForbidden();

        $this->signInSeeded(Role::Estudiante);
        $this->put($url, ['estado' => 'en_evaluacion'])->assertForbidden();

        $this->assertSame('en_desarrollo', $thesis->fresh()->estado);
        $this->assertSame(1, $thesis->statusHistory()->count());
    }

    public function test_the_workflow_reads_the_locked_row_so_a_stale_copy_cannot_skip_a_state(): void
    {
        $workflow = app(ThesisWorkflow::class);
        $stale = $this->juanThesis();
        $workflow->transition($this->juanThesis(), 'cancelado', $this->coordination());

        // $stale aún dice en_desarrollo, pero el servicio valida contra la fila bloqueada (cancelado, final).
        $this->expectException(DomainException::class);
        $workflow->transition($stale, 'en_evaluacion', $this->coordination());
    }

    // --- Visualización y aislamiento -------------------------------------------------------------------------------

    public function test_the_trace_is_shown_on_the_student_page_and_on_the_profile(): void
    {
        $thesis = $this->juanThesis();
        app(ThesisWorkflow::class)->transition($thesis, 'en_evaluacion', $this->director());

        $this->signInSeeded(Role::Estudiante);
        $this->get('/trabajo-de-grado')->assertOk()
            ->assertSee('Traza de estados')
            ->assertSeeInOrder(['En evaluación', 'María Londoño', 'Registro del trabajo de grado', 'Ana Restrepo'])
            ->assertDontSee('Cambiar estado');

        $this->signInSeeded(Role::Coordinacion);
        $this->get("/estudiantes/{$this->juan()->id}")->assertOk()
            ->assertSee('Traza de estados')
            ->assertSee('desde En desarrollo')
            ->assertSee("/trabajos-de-grado/{$thesis->id}", false);

        // El tutor de Juan ve la traza en la ficha, pero no abre el trabajo (no lo dirige).
        $this->signInSeededTutor();
        $this->get("/estudiantes/{$this->juan()->id}")->assertOk()
            ->assertSee('desde En desarrollo')
            ->assertDontSee("/trabajos-de-grado/{$thesis->id}", false);
    }

    public function test_theses_and_their_traces_do_not_leak_between_students(): void
    {
        $other = $this->studentWithoutThesis();
        $otherThesis = app(ThesisWorkflow::class)->register($other, $this->validThesis(['titulo' => 'Tesis de otro estudiante']), $this->coordination());

        // Juan solo ve su propio trabajo.
        $this->signInSeeded(Role::Estudiante);
        $this->get('/trabajo-de-grado')->assertOk()->assertDontSee('Tesis de otro estudiante');
        $this->get("/trabajos-de-grado/{$otherThesis->id}")->assertForbidden();

        // Un profesor que no dirige el otro trabajo no lo abre ni lo cambia.
        $this->signInSeededTutor();
        $this->get("/trabajos-de-grado/{$otherThesis->id}")->assertForbidden();
        $this->put("/trabajos-de-grado/{$otherThesis->id}/estado", ['estado' => 'en_evaluacion'])->assertForbidden();

        $this->assertSame(1, ThesisStatusHistory::where('thesis_id', $otherThesis->id)->count());
    }
}
