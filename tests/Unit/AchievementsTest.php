<?php

namespace Tests\Unit;

use App\Support\Achievements;
use PHPUnit\Framework\TestCase;

class AchievementsTest extends TestCase
{
    /** @param  list<int|null>  $advances */
    private function points(array $advances, array $papas = []): array
    {
        return array_map(fn ($advance, $i) => ['period' => '2020-'.($i + 1), 'advance' => $advance, 'papa' => $papas[$i] ?? null], $advances, array_keys($advances));
    }

    private function keys(array $flags): array
    {
        return array_column($flags, 'key');
    }

    public function test_nobody_has_achievements_before_they_have_something_to_show(): void
    {
        $this->assertSame([], Achievements::evaluate([]));
        $this->assertSame([], Achievements::evaluate($this->points([8, 12])));
    }

    public function test_the_milestones_are_earned_at_the_first_period_that_reaches_them_and_sit_at_their_exact_height(): void
    {
        $flags = array_values(array_filter(
            Achievements::evaluate($this->points([10, 24, 31, 49, 52, 80])),
            fn (array $flag) => in_array($flag['key'], ['cuarto', 'mitad', 'tres_cuartos'], true),
        ));

        $this->assertSame(['cuarto', 'mitad', 'tres_cuartos'], $this->keys($flags));
        $this->assertSame([25, 50, 75], array_column($flags, 'p'));
        $this->assertSame(['2020-3', '2020-5', '2020-6'], array_column($flags, 'period'));
        $this->assertSame(['Primer cuarto del plan', 'Mitad del plan', 'Tres cuartos del plan'], array_column($flags, 'label'));
    }

    public function test_a_first_record_that_already_carries_a_lot_earns_the_milestones_it_brings(): void
    {
        $flags = Achievements::evaluate($this->points([58]));

        $this->assertSame(['cuarto', 'mitad'], $this->keys($flags));
        $this->assertSame(['2020-1', '2020-1'], array_column($flags, 'period'));
    }

    public function test_an_achievement_is_not_lost_when_the_advance_drops_later(): void
    {
        $this->assertSame(['cuarto', 'mitad'], $this->keys(Achievements::evaluate($this->points([30, 55, 40]))));
    }

    public function test_the_milestones_do_not_depend_on_how_many_periods_it_took(): void
    {
        $fast = Achievements::evaluate($this->points([30, 60, 90]));
        $slow = Achievements::evaluate($this->points(array_map(fn ($i) => 3 * $i, range(1, 30))));

        $this->assertSame(['cuarto', 'mitad', 'tres_cuartos'], array_values(array_intersect($this->keys($fast), ['cuarto', 'mitad', 'tres_cuartos'])));
        $this->assertSame(['cuarto', 'mitad', 'tres_cuartos'], array_values(array_intersect($this->keys($slow), ['cuarto', 'mitad', 'tres_cuartos'])), 'Quien tarda 30 periodos gana los mismos hitos.');
    }

    public function test_the_papa_rising_two_periods_in_a_row_is_earned_when_the_second_rise_happens(): void
    {
        $flags = Achievements::evaluate($this->points([10, 20, 30, 40], ['3.50', '3.60', '3.55', '3.70']));
        $this->assertNotContains('papa_alza', $this->keys($flags), 'Sube, baja y sube: no son dos seguidas.');

        $flags = Achievements::evaluate($this->points([10, 20, 30, 40], ['3.50', '3.60', '3.70', '3.20']));
        $papa = collect($flags)->firstWhere('key', 'papa_alza');

        $this->assertNotNull($papa);
        $this->assertSame('2020-3', $papa['period']);
        $this->assertSame(30, $papa['p'], 'A la altura que llevaba cuando se completó.');
        $this->assertSame('PAPA al alza, dos periodos seguidos', $papa['label']);
    }

    public function test_an_equal_papa_is_not_a_rise_and_a_missing_one_is_skipped(): void
    {
        $this->assertNotContains('papa_alza', $this->keys(Achievements::evaluate($this->points([10, 20, 30], ['3.50', '3.50', '3.60']))));
        $this->assertNotContains('papa_alza', $this->keys(Achievements::evaluate($this->points([10, 20, 30], [null, null, null]))));

        $skipping = Achievements::evaluate($this->points([10, 20, 30, 40], ['3.50', null, '3.60', '3.70']));
        $this->assertContains('papa_alza', $this->keys($skipping), 'Un periodo sin PAPA se salta; no corta la racha.');
    }

    public function test_the_steady_run_counts_periods_with_advance_whatever_their_size_and_ignores_the_first_record(): void
    {
        $this->assertNotContains('constancia', $this->keys(Achievements::evaluate($this->points([5, 6, 7]))), 'El primer registro es lo acumulado: solo hay dos periodos con avance.');

        $flags = Achievements::evaluate($this->points([5, 6, 7, 8]));
        $steady = collect($flags)->firstWhere('key', 'constancia');

        $this->assertNotNull($steady, 'Avanzar de a un punto tres periodos seguidos también es constancia.');
        $this->assertSame('2020-4', $steady['period']);
        $this->assertSame(8, $steady['p']);

        $this->assertNotContains('constancia', $this->keys(Achievements::evaluate($this->points([5, 9, 9, 14, 20]))), 'Un periodo sin avance corta la racha: aquí hay 1, 0, 2.');
        $this->assertNotContains('constancia', $this->keys(Achievements::evaluate($this->points([5, 9, 12, 8, 14]))), 'Una caída también.');
    }

    public function test_each_achievement_is_earned_once_even_if_the_run_repeats(): void
    {
        $flags = Achievements::evaluate($this->points(range(2, 40, 2), array_map(fn ($i) => 3.0 + $i / 20, range(0, 19))));

        $this->assertSame(1, count(array_filter($this->keys($flags), fn ($k) => $k === 'constancia')));
        $this->assertSame(1, count(array_filter($this->keys($flags), fn ($k) => $k === 'papa_alza')));
    }

    public function test_the_first_validated_experience_is_a_diamond_flag_at_the_height_the_student_had(): void
    {
        $this->assertNotContains('experiencia', $this->keys(Achievements::evaluate($this->points([10, 20]))));

        $flags = Achievements::evaluate($this->points([10, 20]), 20);
        $experience = collect($flags)->firstWhere('key', 'experiencia');

        $this->assertSame('experiencia', $experience['stream']);
        $this->assertSame(20, $experience['p']);
        $this->assertNull($experience['period']);
        $this->assertSame('Primera experiencia validada', $experience['label']);
    }

    public function test_the_list_is_ordered_from_the_lowest_height_to_the_highest(): void
    {
        $flags = Achievements::evaluate($this->points([30, 55, 80, 90], ['3.0', '3.2', '3.4', '3.6']), 12);

        $heights = array_column($flags, 'p');
        $sorted = $heights;
        sort($sorted);

        $this->assertSame($sorted, $heights);
        $this->assertSame('experiencia', $flags[0]['key']);
    }

    public function test_every_flag_belongs_to_a_known_stream_and_none_speaks_of_tutoring_or_setbacks(): void
    {
        $flags = Achievements::evaluate($this->points([30, 55, 80, 90, 85], ['3.0', '3.2', '3.4', '3.6', '2.0']), 12);

        foreach ($flags as $flag) {
            $this->assertContains($flag['stream'], ['academico', 'experiencia']);
            $this->assertDoesNotMatchRegularExpression('/tutor|baj|retras|atras|rezag|riesgo|alerta/iu', $flag['label'], 'Solo logros positivos y que el estudiante pueda ver.');
        }

        $source = file_get_contents(__DIR__.'/../../app/Support/Achievements.php');
        $code = implode("\n", array_filter(explode("\n", $source), fn ($line) => ! preg_match('/^\s*(\*|\/\/|\/\*)/', $line)));
        $this->assertStringNotContainsString('tutorship', mb_strtolower($code), 'La actividad de tutoría no es del estudiante: no se deriva ningún logro de ella.');
    }
}
