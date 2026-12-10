<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Experience;
use App\Models\Internship;
use App\Models\Thesis;
use App\Models\Tutorship;
use App\Models\User;
use App\Support\Mountain;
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

    public function test_what_comes_next_lists_real_facts_that_lead_to_their_screens_and_never_a_semester_calendar(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante)->student;

        $next = StudentDashboard::for($student)['journey']['next'];
        $titles = array_column($next, 'title');

        $this->assertContains('Práctica', $titles);
        $this->assertContains('Trabajo de grado', $titles);
        $this->assertContains('Lo que falta del plan', $titles);
        $this->assertLessThanOrEqual(5, count($next));

        foreach ($next as $item) {
            $this->assertNotSame('', $item['href']);
            $this->assertStringStartsWith('/', $item['href'], 'Enlaces relativos: nunca se arma una URL con el host de la petición.');
        }

        $html = $this->get('/panel')->assertOk()->getContent();
        $main = $this->main('/panel')->getContent();
        $this->assertStringContainsString('Lo que sigue', $html);
        $this->assertStringContainsString('Le falta el ', $html);
        $this->assertStringContainsString('Su paso habitual: unos ', $html);
        $this->assertDoesNotMatchRegularExpression('/semestres? (restantes|que faltan)|atrasad|a este ritmo|terminar[ií]a|graduar[aá] en/iu', $main, 'No hay un calendario ni una estimación de cuándo terminaría.');
    }

    public function test_what_comes_next_counts_down_the_end_of_the_practice_and_the_open_requests(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante)->student;
        $this->travelTo(now()->setDate(2026, 12, 9)->startOfDay());

        Internship::where('student_id', $student->id)->update(['fecha_fin' => '2026-12-15']);
        $practice = collect(StudentDashboard::for($student->fresh())['journey']['next'])->firstWhere('title', 'Práctica');
        $this->assertSame('Termina el 15/12/2026 (en 6 días)', $practice['detail']);

        Internship::where('student_id', $student->id)->update(['fecha_fin' => '2026-12-10']);
        $this->assertSame('Termina el 10/12/2026 (mañana)', collect(StudentDashboard::for($student->fresh())['journey']['next'])->firstWhere('title', 'Práctica')['detail']);

        Internship::where('student_id', $student->id)->update(['fecha_fin' => '2026-12-09']);
        $this->assertSame('Termina el 09/12/2026 (hoy)', collect(StudentDashboard::for($student->fresh())['journey']['next'])->firstWhere('title', 'Práctica')['detail'], 'Su último día sigue en curso.');

        Internship::where('student_id', $student->id)->update(['fecha_fin' => '2026-12-01']);
        $this->assertNotContains('Práctica', array_column(StudentDashboard::for($student->fresh())['journey']['next'], 'title'), 'Una práctica que ya terminó no es «lo que sigue».');

        $request = $student->requests()->whereIn('estado', ['radicada', 'en_revision'])->first();
        $this->assertSame('/solicitudes/'.$request->id, StudentDashboard::for($student->fresh())['journey']['next'][0]['href']);
    }

    public function test_with_nothing_pending_and_the_plan_complete_what_comes_next_says_so_without_inventing_steps(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante)->student;

        $student->requests()->delete();
        Internship::where('student_id', $student->id)->delete();
        Thesis::where('student_id', $student->id)->delete();
        Experience::where('student_id', $student->id)->where('validada', false)->delete();
        AcademicRecord::where('student_id', $student->id)->get()->each->update(['porcentaje_avance' => 100]);

        $next = StudentDashboard::for($student->fresh())['journey']['next'];
        $this->assertSame(['Plan de estudios completo'], array_column($next, 'title'));
        $this->assertStringNotContainsString('Le falta', $next[0]['detail']);

        AcademicRecord::where('student_id', $student->id)->delete();
        $this->assertSame([], StudentDashboard::for($student->fresh())['journey']['next']);
        $this->get('/panel')->assertOk()->assertSee('Por ahora no tiene nada pendiente.');
    }

    /** @param  list<int>  $advances */
    private function recordsFor(int $studentId, array $advances): void
    {
        AcademicRecord::where('student_id', $studentId)->delete();
        $terms = AcademicTerm::orderBy('fecha_inicio')->limit(count($advances))->get();

        foreach ($advances as $i => $advance) {
            AcademicRecord::create(['student_id' => $studentId, 'term_id' => $terms[$i]->id, 'papa' => 3.5, 'porcentaje_avance' => $advance, 'creditos_cursados' => (int) round($advance * 1.6), 'numero_matricula' => $i + 1]);
        }
    }

    public function test_a_student_who_advances_four_points_per_period_is_not_told_to_go_step_by_step_nor_to_leap(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante)->student;
        // 14 periodos de a 4 puntos: con un plan de 10 semestres cada uno saldría «paso a paso»; para esta persona es su paso.
        $this->recordsFor($student->id, array_map(fn ($i) => 4 * $i, range(1, 14)));

        $history = StudentDashboard::for($student->fresh())['journey']['history'];
        $paces = array_column(Mountain::build($history)['stops'], 'pace');

        $this->assertSame('travel', $paces[0]);
        $this->assertSame(['steady'], array_values(array_unique(array_slice($paces, 1))));

        $html = $this->get('/panel')->assertOk()->getContent();
        $this->assertStringNotContainsString('paso a paso', $html);
        $this->assertStringNotContainsString('un gran salto', $html);
        $this->assertStringContainsString('Su paso habitual: unos 4 puntos por periodo con avance', $html);
        $this->assertStringContainsString('Le falta el 44 % para la cima', $html);
    }

    public function test_the_same_student_changing_rhythm_is_measured_against_their_own_median_and_not_a_plan(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante)->student;
        $this->recordsFor($student->id, [10, 14, 18, 22, 26, 50]);

        $paces = array_column(Mountain::build(StudentDashboard::for($student->fresh())['journey']['history'])['stops'], 'pace');
        $this->assertSame(['travel', 'steady', 'steady', 'steady', 'steady', 'leap'], $paces, 'De a 4 es lo de siempre; 24 de golpe sí es un salto para esta persona.');
    }

    public function test_the_student_side_never_reads_the_plan_length(): void
    {
        $files = [
            'app/Support/Mountain.php', 'app/Support/Achievements.php', 'app/Support/StudentDashboard.php',
            'resources/views/components/journey.blade.php', 'resources/views/components/mountain.blade.php',
            'resources/views/components/next-steps.blade.php', 'resources/views/panel/student.blade.php',
        ];

        foreach ($files as $file) {
            $source = file_get_contents(base_path($file));
            $code = implode("\n", array_filter(explode("\n", $source), fn ($line) => ! preg_match('/^\s*(\*|\/\/|\/\*|\{\{--)/', $line)));
            $this->assertStringNotContainsString('plan_semesters', $code, "{$file} no debe suponer cuántos semestres dura el plan: cada persona se mide contra su propio paso.");
        }
    }

    public function test_the_flags_are_drawn_with_their_stream_shape_and_listed_with_words(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante)->student;
        $this->recordsFor($student->id, [10, 30, 45, 58]);

        $html = $this->get('/panel')->assertOk()->getContent();

        $this->assertStringContainsString('data-mtn-flag="cuarto"', $html);
        $this->assertStringContainsString('data-mtn-flag="mitad"', $html);
        $this->assertStringContainsString('data-mtn-flag="experiencia"', $html, 'El estudiante demo tiene experiencias validadas.');
        $this->assertStringContainsString('Logros en el camino', $html);
        $this->assertStringContainsString('Primer cuarto del plan · 2019-2', $html);
        $this->assertStringContainsString('Primera experiencia validada', $html);
        $this->assertStringContainsString('Logros en el camino: ', $html, 'El resumen para lectores de pantalla también los nombra.');
    }

    public function test_the_first_validated_experience_sits_at_the_height_the_student_had_when_it_started(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante)->student;
        $this->recordsFor($student->id, [10, 30, 45, 58]);
        Experience::where('student_id', $student->id)->update(['validada' => false]);
        $this->assertNotContains('experiencia', array_column(StudentDashboard::for($student->fresh())['journey']['flags'], 'key'), 'Sin ninguna validada no hay logro.');

        $terms = AcademicTerm::orderBy('fecha_inicio')->limit(4)->get();
        $experience = Experience::where('student_id', $student->id)->first();
        $experience->update(['validada' => true, 'fecha_inicio' => $terms[2]->fecha_inicio->copy()->addDays(10)]);

        $flag = collect(StudentDashboard::for($student->fresh())['journey']['flags'])->firstWhere('key', 'experiencia');
        $this->assertSame(45, $flag['p'], 'Empezó durante el tercer periodo: llevaba el 45 %.');

        $experience->update(['fecha_inicio' => $terms[0]->fecha_inicio->copy()->subYear()]);
        $this->assertSame(10, collect(StudentDashboard::for($student->fresh())['journey']['flags'])->firstWhere('key', 'experiencia')['p'], 'Antes de su primer registro: a la altura del primero.');
    }

    public function test_tutoring_never_becomes_an_achievement_because_students_do_not_see_that_activity(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante)->student;
        $before = StudentDashboard::for($student->fresh())['journey'];

        $tutor = User::where('role', Role::Profesor->value)->first();
        foreach (range(1, 4) as $i) {
            Tutorship::create(['student_id' => $student->id, 'tutor_id' => $tutor->id, 'fecha' => now()->subDays($i * 20)->toDateString(), 'motivo' => 'Revisión de avance', 'observaciones' => 'Nota privada del tutor '.$i]);
        }

        $after = StudentDashboard::for($student->fresh())['journey'];
        $this->assertSame($before['flags'], $after['flags']);
        $this->assertSame($before['next'], $after['next']);

        $html = $this->get('/panel')->assertOk()->getContent();
        $this->assertStringNotContainsString('Nota privada del tutor', $html);
        $this->assertDoesNotMatchRegularExpression('/data-mtn-flag="[^"]*tutor/i', $html);
    }

    public function test_the_sky_and_the_sun_follow_the_percentage_the_sentence_announces(): void
    {
        $this->seed(DatabaseSeeder::class);
        $student = $this->signInSeeded(Role::Estudiante)->student;

        foreach ([[[5], 'alba'], [[10, 30], 'manana'], [[10, 60], 'dia'], [[10, 80], 'oro'], [[10, 100], 'oro']] as [$advances, $band]) {
            $this->recordsFor($student->id, $advances);
            $html = $this->get('/panel')->assertOk()->getContent();
            $last = end($advances);

            $this->assertStringContainsString('data-sky="'.$band.'"', $html, "Con {$last} % el cielo es «{$band}».");
            $sun = Mountain::sun($last);
            $this->assertStringContainsString('data-mtn-sun class="mtn-live" transform="translate('.$sun['x'].' '.$sun['y'].')"', $html);
        }

        AcademicRecord::where('student_id', $student->id)->delete();
        $this->get('/panel')->assertOk()->assertSee('data-sky="alba"', false);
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
