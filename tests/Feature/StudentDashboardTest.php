<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\Internship;
use App\Models\Thesis;
use App\Support\StudentDashboard;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StudentDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_panel_shows_their_own_data_not_the_program_panel(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->signInSeeded(Role::Estudiante);

        $this->get('/panel')->assertOk()
            ->assertSee('Mi panel')
            ->assertSee($user->student->codigo)
            ->assertSee('Mi recorrido')
            ->assertSee('Lleva el')
            ->assertDontSee('estudiantes activos');
    }

    public function test_the_mountain_stops_at_the_same_percentage_the_sentence_announces(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Estudiante);

        $html = $this->get('/panel')->assertOk()->getContent();

        $this->assertSame(1, preg_match('/Lleva el (\d+) % del plan/', $html, $sentence), 'La frase del panel anuncia el avance.');
        $this->assertSame(1, preg_match('/Su avance es del (\d+) % del plan/', $html, $mountain), 'La montaña lo cuenta con palabras.');
        $this->assertSame(1, preg_match('/<span data-mtn-pct>(\d+)<\/span>/', $html, $figure), 'Y con la cifra que acompaña al dibujo.');
        $this->assertSame($sentence[1], $mountain[1]);
        $this->assertSame($sentence[1], $figure[1]);
    }

    public function test_with_the_plan_complete_the_mountain_celebrates_and_the_milestone_list_agrees(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->signInSeeded(Role::Estudiante);

        // Con los datos de demostración todavía le falta camino: ni gorro ni «plan completo».
        $before = $this->get('/panel')->assertOk()->getContent();
        $this->assertStringNotContainsString('data-pose="cheer"', $before);
        $this->assertStringContainsString('Meta del plan', $before);

        $latest = AcademicRecord::where('student_id', $user->student->id)->with('term')->get()
            ->sortBy(fn ($record) => $record->term->fecha_inicio)->last();
        $latest->update(['porcentaje_avance' => 100]);

        $after = $this->get('/panel')->assertOk()->getContent();
        $this->assertStringContainsString('data-pose="cheer"', $after);
        $this->assertStringContainsString('Llegó a la cima: completó el plan de estudios.', $after);
        $this->assertStringContainsString('Plan de estudios completo', $after, 'El diploma no puede contradecir a la lista: «Grado» deja de ser una meta lejana.');
        $this->assertStringNotContainsString('(pendiente)', $this->between($after, 'Grado', 'Plan de estudios completo'));
    }

    public function test_the_practice_and_the_thesis_camp_where_the_student_was_when_they_started(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante)->student;

        // Datos de demostración: ambos se registraron en 2026-2, cuyo registro dice 72 %.
        $camps = StudentDashboard::for($student)['journey']['camps'];
        $this->assertSame([['key' => 'practica', 'state' => 'current', 'p' => 72], ['key' => 'trabajo', 'state' => 'current', 'p' => 72]], $camps);

        $html = $this->get('/panel')->assertOk()->getContent();
        $this->assertStringContainsString('data-mtn-camp="practica"', $html);
        $this->assertStringContainsString('data-mtn-camp="trabajo"', $html);
        $this->assertStringContainsString('Práctica · en curso', $html);
        $this->assertStringContainsString('Trabajo de grado · en curso', $html);
        $this->assertStringContainsString('Su práctica sigue en curso; un campamento marca el 72 % del plan', $html);

        // Sin periodo, la práctica se ubica por su fecha de inicio: el último registro con dato de entonces, no el de hoy.
        Internship::where('student_id', $student->id)->update(['term_id' => null]);
        $start = Internship::where('student_id', $student->id)->first()->fecha_inicio;
        $before = AcademicRecord::where('student_id', $student->id)->with('term')->get()
            ->filter(fn ($record) => $record->term->fecha_inicio->lte($start))->sortBy(fn ($record) => $record->term->fecha_inicio)->last();
        $this->assertSame((int) round((float) $before->porcentaje_avance), StudentDashboard::for($student->fresh())['journey']['camps'][0]['p']);
        $this->assertNotSame(72, StudentDashboard::for($student->fresh())['journey']['camps'][0]['p'], 'No es el de hoy: es el último con dato antes de empezar.');
    }

    public function test_a_milestone_that_is_missing_or_cancelled_has_no_camp_and_a_finished_one_keeps_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante)->student;

        Thesis::where('student_id', $student->id)->update(['estado' => 'cancelado']);
        Internship::where('student_id', $student->id)->update(['fecha_fin' => '2026-08-30']);
        $camps = StudentDashboard::for($student->fresh())['journey']['camps'];
        $this->assertSame([['key' => 'practica', 'state' => 'done', 'p' => 72]], $camps, 'El trabajo cancelado no se marca; la práctica terminada sí, como concluida.');
        $this->assertStringContainsString('Práctica · concluida', $this->get('/panel')->assertOk()->getContent());

        Internship::where('student_id', $student->id)->delete();
        $this->assertSame([], StudentDashboard::for($student->fresh())['journey']['camps']);
        $this->assertStringNotContainsString('data-mtn-camp', $this->get('/panel')->assertOk()->getContent());
    }

    private function between(string $html, string $from, string $to): string
    {
        $start = strrpos($html, $from, (int) strpos($html, $to) - strlen($html));

        return $start === false ? '' : substr($html, $start, strpos($html, $to) - $start);
    }

    public function test_staff_still_see_the_program_panel(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/panel')->assertOk()->assertSee('estudiantes activos')->assertDontSee('Mi panel');
    }
}
