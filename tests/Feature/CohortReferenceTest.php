<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\TutorAssignment;
use App\Models\User;
use App\Support\ProgramMetrics;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * La referencia del mapa del personal: lo TÍPICO de cada cohorte (la mediana de quienes siguen activos), no un avance «esperado» a partir de cuántos
 * semestres dura el plan. Hay quien termina en diez semestres y quien tarda bastantes más: cada cohorte se compara con sí misma.
 */
class CohortReferenceTest extends TestCase
{
    use RefreshDatabase;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-10-12 10:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * Un estudiante de la cohorte `$cohort` con un registro por cada periodo dado (código => avance).
     *
     * @param  array<string, int>  $records
     */
    private function enroll(string $cohort, array $records, string $estado = 'activo'): Student
    {
        $n = ++$this->sequence;
        $user = User::factory()->create(['role' => Role::Estudiante]);
        $student = Student::create([
            'user_id' => $user->id, 'codigo' => sprintf('%s%03d', substr($cohort, 0, 4), 900 + $n), 'documento' => '9'.$n.str_pad((string) $n, 8, '0'),
            'cohorte' => $cohort, 'estado' => $estado, 'fecha_ingreso' => substr($cohort, 0, 4).'-02-03',
        ]);

        foreach ($records as $term => $advance) {
            AcademicRecord::create(['student_id' => $student->id, 'term_id' => AcademicTerm::where('codigo', $term)->value('id'), 'papa' => '3.50', 'porcentaje_avance' => $advance]);
        }

        return $student;
    }

    /** La cohorte 2024 del ejemplo: seis activos, un egresado y uno de intercambio. Mediana de los activos: (50 + 60) / 2 = 55. */
    private function cohort2024(): array
    {
        $students = [];
        foreach ([20, 40, 50, 60, 70, 90] as $pct) {
            $students[$pct] = $this->enroll('2024-1', ['2026-2' => $pct]);
        }
        $students['egresado'] = $this->enroll('2024-1', ['2026-2' => 100], 'egresado');
        $students['intercambio'] = $this->enroll('2024-1', ['2026-2' => 10], 'intercambio');

        return $students;
    }

    private function row(array $map, string $year): array
    {
        return collect($map['rows'])->firstWhere('label', $year);
    }

    public function test_the_typical_progress_is_the_median_of_the_active_students_of_the_cohort_and_ignores_the_graduates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $students = $this->cohort2024();

        $row = $this->row((new ProgramMetrics)->panel()['cohortMap'], '2024');

        $this->assertSame(55, $row['typical'], 'Mediana de 20, 40, 50, 60, 70 y 90; el egresado en el 100 % y quien está de intercambio no cuentan.');
        $this->assertSame(6, $row['peers']);
        $this->assertSame(8, count($row['dots']));
        $this->assertSame(55, collect($row['dots'])->firstWhere('id', $students[50]->id)['typical']);
        $this->assertNull(collect($row['dots'])->firstWhere('id', $students['egresado']->id)['typical'], 'Quien ya egresó no se mide contra su cohorte.');
    }

    public function test_only_who_is_far_below_the_typical_of_their_cohort_is_flagged_and_never_a_graduate_or_an_exchange_student(): void
    {
        $this->seed(DatabaseSeeder::class);
        $students = $this->cohort2024();

        $map = (new ProgramMetrics)->panel()['cohortMap'];
        $dots = collect($this->row($map, '2024')['dots'])->keyBy('id');

        $this->assertTrue($dots[$students[20]->id]['below'], '20 está 35 puntos por debajo de 55.');
        $this->assertContains('bajo-cohorte', $dots[$students[20]->id]['tags']);
        $this->assertFalse($dots[$students[40]->id]['below'], '40 está justo en el margen de 15 puntos: no se señala.');
        $this->assertFalse($dots[$students[90]->id]['below']);
        $this->assertFalse($dots[$students['intercambio']->id]['below'], 'Quien está de intercambio no se mide contra su cohorte, aunque vaya en el 10 %.');
        $this->assertSame(1, collect($map['filters'])->firstWhere('key', 'bajo-cohorte')['count']);
        $this->assertNull(collect($map['filters'])->firstWhere('key', 'rezagado'), 'Ya no hay «rezagados»: nadie va atrasado por tardar más que el plan.');
    }

    public function test_a_cohort_with_too_few_active_students_has_no_reference_and_nobody_is_flagged(): void
    {
        $this->seed(DatabaseSeeder::class);
        foreach ([5, 30, 80, 95] as $pct) {
            $this->enroll('2025-1', ['2026-2' => $pct]);
        }

        $map = (new ProgramMetrics)->panel()['cohortMap'];
        $row = $this->row($map, '2025');

        $this->assertNull($row['typical'], 'La mediana de cuatro personas no es «lo típico» de nadie (el mínimo es 5).');
        $this->assertSame([], array_filter($row['typicalAt'], fn ($v) => $v !== null));
        $this->assertSame(0, collect($row['dots'])->filter(fn ($d) => $d['below'])->count());
        $this->assertNull(collect($row['dots'])->first()['typical']);
    }

    public function test_the_reference_never_depends_on_how_long_the_plan_is_supposed_to_last(): void
    {
        $this->seed(DatabaseSeeder::class);
        // Una cohorte de hace ocho años, todavía en el 40 %: con «10 semestres» se esperaría el 100 % y todos saldrían atrasados.
        foreach ([36, 38, 40, 42, 44] as $pct) {
            $this->enroll('2018-1', ['2026-2' => $pct]);
        }

        $map = (new ProgramMetrics)->panel()['cohortMap'];
        $row = $this->row($map, '2018');

        $this->assertSame(40, $row['typical'], 'Lo típico es lo que su cohorte lleva, no lo que el calendario del plan supondría.');
        $this->assertSame(0, collect($row['dots'])->filter(fn ($d) => $d['below'])->count(), 'Nadie sale señalado por tardar más de diez semestres.');

        foreach (['app', 'resources', 'config'] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($dir), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (in_array($file->getExtension(), ['php', 'js'], true) && ! str_contains($file->getPathname(), 'Mountain.php')) {
                    $this->assertStringNotContainsString('plan_semesters', (string) file_get_contents($file->getPathname()), $file->getPathname().' no debe suponer cuántos semestres dura el plan.');
                }
            }
        }
        $this->assertNull(config('program.plan_semesters'));
    }

    public function test_the_reference_is_also_given_for_each_period_and_ends_in_today(): void
    {
        $this->seed(DatabaseSeeder::class);
        // Seis activos con registro en 2025-2 (mediana 35) y 2026-2 (mediana 55); solo dos tenían registro en 2025-1.
        $before = [10, 20, 30, 40, 50, 60];
        $now = [20, 40, 50, 60, 70, 90];
        foreach ($now as $i => $pct) {
            $this->enroll('2024-1', ($i < 2 ? ['2025-1' => 5] : []) + ['2025-2' => $before[$i], '2026-2' => $pct]);
        }

        $map = (new ProgramMetrics)->panel()['cohortMap'];
        $row = $this->row($map, '2024');
        $at = fn (string $code) => array_search($code, $map['periods'], true);

        $this->assertCount(count($map['periods']), $row['typicalAt']);
        $this->assertSame($row['typical'], end($row['typicalAt']), 'En el periodo de hoy coincide con la línea que pinta el servidor.');
        $this->assertSame(55, $row['typical']);
        $this->assertSame(35, $row['typicalAt'][$at('2025-2')]);
        $this->assertNull($row['typicalAt'][$at('2025-1')], 'Con solo dos estudiantes con registro ese periodo no hay referencia: no se inventa una.');
        $this->assertNull($row['typicalAt'][$at('2025-1') - 1] ?? null, 'Antes de que nadie tuviera registro tampoco.');
    }

    public function test_a_professor_never_gets_the_reference_of_students_they_do_not_see(): void
    {
        $this->seed(DatabaseSeeder::class);
        $students = $this->cohort2024();
        $tutor = $this->signInSeededTutor();
        $term = AcademicTerm::current();
        foreach ([20, 40, 50] as $pct) {
            TutorAssignment::create(['student_id' => $students[$pct]->id, 'tutor_id' => $tutor->id, 'term_id' => $term->id]);
        }

        $theirs = $this->row((new ProgramMetrics)->panel($tutor)['cohortMap'], '2024');
        $all = $this->row((new ProgramMetrics)->panel()['cohortMap'], '2024');

        $this->assertCount(3, $theirs['dots']);
        $this->assertNull($theirs['typical'], 'Con tres tutorados de la cohorte no hay referencia: la mediana de la cohorte entera es de gente que no ve.');
        $this->assertSame(55, $all['typical']);
        $this->assertSame(0, collect($theirs['dots'])->filter(fn ($d) => $d['below'])->count());
    }

    public function test_the_panel_draws_the_typical_line_only_where_there_is_a_reference_and_says_what_it_is(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->cohort2024();
        $this->signInSeeded(Role::Coordinacion);

        $html = $this->get('/panel')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'class="cohort-typical"'), 'Una raya solo por cada cohorte con referencia.');
        $this->assertStringContainsString('--typ: 55;', $html);
        $this->assertStringContainsString('Avance típico de la cohorte 2024: 55 % (mediana de 6 estudiantes activos)', $html);
        $this->assertStringContainsString('Avance típico de la cohorte (mediana de quienes siguen activos)', $html, 'La leyenda dice qué es la raya.');
        $this->assertSame(6, substr_count($html, 'data-typical="55"'), 'Los seis activos llevan la referencia; el egresado y el de intercambio no.');
        $this->assertSame(1, substr_count($html, ' data-below'));
        $this->assertStringContainsString('Por debajo de su cohorte', $html);
        $this->assertStringNotContainsString('Rezagados', $html);
        $this->assertStringNotContainsString('Avance esperado', $html);
        $this->assertStringNotContainsString('Se esperaría', $html);
    }

    public function test_the_panel_has_no_legend_nor_line_when_no_cohort_has_enough_students(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $html = $this->get('/panel')->assertOk()->getContent();

        $this->assertStringNotContainsString('class="cohort-typical"', $html);
        $this->assertStringNotContainsString('Avance típico de la cohorte (mediana', $html);
        $this->assertStringNotContainsString('data-typ-by=', $html);
    }

    public function test_the_replay_gives_an_empty_value_when_a_period_has_no_reference_so_the_line_fades_instead_of_jumping_to_zero(): void
    {
        $this->seed(DatabaseSeeder::class);
        foreach ([20, 40, 50, 60, 70, 90] as $i => $pct) {
            $this->enroll('2024-1', ($i < 2 ? ['2025-1' => 5] : []) + ['2025-2' => 10 + $i * 10, '2026-2' => $pct]);
        }
        $this->signInSeeded(Role::Coordinacion);

        $html = $this->get('/panel')->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-typ-by="(?:\d*,)+\d+"/', $html);
        preg_match('/data-typ-by="([^"]*)"/', $html, $found);
        $values = explode(',', $found[1]);
        $this->assertContains('', $values, 'Un periodo sin referencia viaja vacío (null), no como 0.');
        $this->assertSame('55', end($values));

        $script = (string) file_get_contents(base_path('resources/js/app.js'));
        $this->assertStringContainsString("(v) => (v === '' ? null : Number(v))", $script, 'El script lee el valor vacío como «sin referencia».');
        $this->assertStringContainsString("toggleAttribute('data-away', value === null", $script);
    }

    public function test_the_kind_filter_by_cohort_comes_from_the_address(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->cohort2024();
        $this->signInSeeded(Role::Coordinacion);

        $html = $this->get('/panel?tipo=bajo-cohorte')->assertOk()->getContent();
        $this->assertStringContainsString('data-filter="bajo-cohorte"', $html);

        $old = $this->get('/panel?tipo=rezagado')->assertOk()->getContent();
        $this->assertStringContainsString('data-filter="todos"', $old, 'Una dirección guardada con el tipo anterior se ignora, no rompe.');
    }
}
