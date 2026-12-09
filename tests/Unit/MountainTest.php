<?php

namespace Tests\Unit;

use App\Support\Mountain;
use PHPUnit\Framework\TestCase;

class MountainTest extends TestCase
{
    public function test_the_trail_only_climbs_so_each_percentage_has_a_single_point(): void
    {
        preg_match_all('/(?:M|L)(\d+) (\d+)/', Mountain::trailPath(), $m);
        $ys = array_map('intval', $m[2]);

        $this->assertGreaterThan(5, count($ys));
        $this->assertSame(Mountain::BASE_Y, $ys[0], 'El sendero parte de la base.');
        $this->assertSame(Mountain::SUMMIT_Y, end($ys), 'Y termina en la cima.');

        for ($i = 1; $i < count($ys); $i++) {
            $this->assertLessThan($ys[$i - 1], $ys[$i], 'La ordenada debe bajar en cada tramo: el sendero nunca retrocede.');
        }
    }

    public function test_zero_is_the_base_camp_and_one_hundred_is_the_summit(): void
    {
        $base = Mountain::pointAt(0);
        $summit = Mountain::pointAt(100);

        $this->assertSame(190.0, $base['x']);
        $this->assertSame((float) Mountain::BASE_Y, $base['y']);
        $this->assertSame(312.0, $summit['x']);
        $this->assertSame((float) Mountain::SUMMIT_Y, $summit['y']);
    }

    public function test_values_outside_the_range_are_clamped_to_the_ends(): void
    {
        $this->assertSame(Mountain::pointAt(0), Mountain::pointAt(-15));
        $this->assertSame(Mountain::pointAt(100), Mountain::pointAt(180));
    }

    public function test_a_percentage_lands_on_the_trail_between_its_neighbouring_points(): void
    {
        $point = Mountain::pointAt(50);

        $this->assertEqualsWithDelta(Mountain::altitude(50), $point['y'], 0.1);
        $this->assertGreaterThan(180, $point['x']);
        $this->assertLessThan(360, $point['x']);
        $this->assertLessThan(Mountain::pointAt(40)['y'], Mountain::pointAt(60)['y'], 'Más avance, más arriba (ordenada menor).');
    }

    public function test_the_walked_fraction_grows_with_the_advance_from_zero_to_the_whole_trail(): void
    {
        $this->assertSame(0.0, Mountain::lengthFraction(0));
        $this->assertSame(1.0, Mountain::lengthFraction(100));

        $previous = -1.0;
        foreach (range(0, 100, 5) as $p) {
            $this->assertGreaterThan($previous, Mountain::lengthFraction($p), "Con {$p} % ya debería haberse recorrido más que antes.");
            $previous = Mountain::lengthFraction($p);
        }

        $this->assertSame(Mountain::lengthFraction(58), Mountain::build([['period' => '2026-1', 'advance' => 58]])['fraction']);
    }

    public function test_the_fog_follows_the_climber_a_little_above_the_feet_and_is_gone_before_the_summit(): void
    {
        $this->assertSame(round(Mountain::pointAt(30)['y'] - Mountain::FOG_LEAD, 1), Mountain::fogY(30));
        $this->assertGreaterThan(Mountain::FOG_CEILING, Mountain::fogY(0), 'Con 0 % la niebla cubre todo el tramo de en medio.');
        $this->assertLessThan(Mountain::FOG_CEILING, Mountain::fogY(100), 'Con 100 % la niebla ya salió de la montaña.');
    }

    public function test_the_fog_edge_is_a_closed_path_with_one_lobe_per_chunk_and_its_lowest_point_at_zero(): void
    {
        foreach ([0, 1] as $layer) {
            $path = Mountain::fogPath($layer);

            $this->assertStringStartsWith('M-90 -430 H650 V-14', $path);
            $this->assertStringEndsWith('Z', $path);
            $this->assertGreaterThan(8, substr_count($path, 'Q'));
        }

        $this->assertNotSame(Mountain::fogPath(0), Mountain::fogPath(1), 'Las capas no deben repetirse.');
    }

    public function test_the_fog_is_clipped_by_a_cloud_edge_so_the_summit_rises_above_it(): void
    {
        $path = Mountain::fogCeilingPath();

        $this->assertStringEndsWith('Z', $path);
        $this->assertGreaterThan(6, substr_count($path, 'Q'), 'Un borde de nubes, no una recta.');
        preg_match_all('/Q-?\d+ (-?\d+)/', $path, $m);
        foreach ($m[1] as $controlY) {
            $this->assertLessThan(Mountain::FOG_CEILING, (int) $controlY, 'Los lóbulos se curvan hacia arriba del techo de la niebla.');
        }
    }

    public function test_each_period_gets_its_own_pace_against_the_rhythm_the_plan_expects(): void
    {
        // Con 10 puntos esperados por periodo: menos de 5 es a pulso; hasta 12,5 es paso firme; hasta 25, buen ritmo; más, un salto.
        $cases = [
            [0, 'rest'], [-5, 'setback'],
            [1, 'slow'], [4, 'slow'], [5, 'steady'], [10, 'steady'], [12, 'steady'],
            [13, 'fast'], [24, 'fast'], [25, 'leap'], [40, 'leap'],
        ];
        foreach ($cases as [$change, $pace]) {
            $this->assertSame($pace, Mountain::pace($change, false, 10.0), "{$change} puntos deberían ser «{$pace}».");
        }
    }

    public function test_the_first_record_is_not_taken_for_the_effort_of_a_single_period(): void
    {
        $this->assertSame('travel', Mountain::pace(58, true, 10.0), 'Lo acumulado hasta el primer registro no es un salto de un periodo.');
        $this->assertSame('steady', Mountain::pace(8, true, 10.0), 'Si el primer registro es corto, sí es un periodo normal.');
        $this->assertSame('rest', Mountain::pace(0, true, 10.0));
    }

    public function test_the_expected_rhythm_comes_from_the_plan_length(): void
    {
        $history = [['period' => '2025-1', 'advance' => 10], ['period' => '2025-2', 'advance' => 24]];

        $this->assertSame('fast', Mountain::build($history, 10.0)['stops'][1]['pace'], '14 puntos con un plan de 10 periodos: buen ritmo.');
        $this->assertSame('steady', Mountain::build($history, 20.0)['stops'][1]['pace'], 'El mismo avance en un plan más largo es lo esperado.');
    }

    public function test_every_stop_is_told_in_words_with_its_own_note(): void
    {
        $m = Mountain::build([
            ['period' => '2023-1', 'advance' => 3],
            ['period' => '2023-2', 'advance' => 4],
            ['period' => '2024-1', 'advance' => 4],
            ['period' => '2024-2', 'advance' => 16],
            ['period' => '2025-1', 'advance' => 46],
            ['period' => '2025-2', 'advance' => 40],
        ]);

        $this->assertSame(
            ['+3 puntos, paso a paso', '+1 punto, paso a paso', 'Sin avance este periodo', '+12 puntos', '+30 puntos, un gran salto', 'El avance bajó 6 puntos'],
            array_column($m['stops'], 'note'),
        );
        $this->assertSame('El avance bajó 6 puntos', $m['note'], 'La nota final es la del último periodo.');
        $this->assertSame('', Mountain::build([['period' => '2026-1', 'advance' => 58]])['note'], 'Con un solo registro no hay un periodo anterior con que contar el avance.');
    }

    public function test_the_final_position_is_exactly_the_last_known_percentage(): void
    {
        $m = Mountain::build([
            ['period' => '2024-1', 'advance' => 10],
            ['period' => '2024-2', 'advance' => 10],
            ['period' => '2025-1', 'advance' => 40],
            ['period' => '2025-2', 'advance' => null],
            ['period' => '2026-1', 'advance' => 58],
        ]);

        $this->assertSame(58, $m['percent']);
        $this->assertSame('2026-1', $m['term']);
        $this->assertSame(Mountain::pointAt(58), $m['point']);
        $this->assertSame(Mountain::fogY(58), $m['fogY']);
    }

    public function test_a_flat_period_is_a_pause_and_a_jump_is_a_long_leg(): void
    {
        $m = Mountain::build([
            ['period' => '2024-1', 'advance' => 10],
            ['period' => '2024-2', 'advance' => 10],
            ['period' => '2025-1', 'advance' => 40],
        ]);

        $this->assertSame([10, 0, 30], array_column($m['stops'], 'change'));
        $this->assertSame(Mountain::pointAt(10)['y'], $m['stops'][1]['y'], 'Un periodo sin avance se queda en el mismo punto.');
    }

    public function test_an_unknown_advance_is_skipped_and_not_counted_as_zero(): void
    {
        $m = Mountain::build([
            ['period' => '2025-1', 'advance' => 30],
            ['period' => '2025-2', 'advance' => null],
        ]);

        $this->assertCount(1, $m['stops']);
        $this->assertSame(30, $m['percent']);
        $this->assertSame('2025-1', $m['term'], 'La etiqueta es la del último periodo con dato, no la de uno desconocido.');
    }

    public function test_when_the_advance_drops_the_figure_goes_down_instead_of_hiding_it_behind_a_maximum(): void
    {
        $m = Mountain::build([
            ['period' => '2025-1', 'advance' => 70],
            ['period' => '2025-2', 'advance' => 62],
        ]);

        $this->assertSame(62, $m['percent']);
        $this->assertSame(-8, $m['stops'][1]['change']);
        $this->assertGreaterThan($m['stops'][0]['y'], $m['stops'][1]['y'], 'Más abajo en la montaña (ordenada mayor).');
        $this->assertStringContainsString('bajó 8 puntos', $m['summary']);
    }

    public function test_without_records_the_summit_is_visible_but_there_is_no_climber_or_percentage(): void
    {
        $m = Mountain::build([]);

        $this->assertNull($m['percent']);
        $this->assertNull($m['term']);
        $this->assertSame([], $m['stops']);
        $this->assertStringContainsString('la cima del plan se ve', $m['summary']);
        $this->assertSame(Mountain::fogY(0), $m['fogY']);
    }

    public function test_the_summary_says_in_words_what_the_drawing_shows(): void
    {
        $m = Mountain::build([
            ['period' => '2025-2', 'advance' => 41],
            ['period' => '2026-1', 'advance' => 41],
        ]);

        $this->assertStringContainsString('Su avance es del 41 % del plan, según el periodo 2026-1.', $m['summary']);
        $this->assertStringContainsString('En ese periodo no hubo avance.', $m['summary']);
        $this->assertStringContainsString('Hay 2 periodos con registro.', $m['summary']);
    }

    public function test_out_of_range_advances_are_clamped(): void
    {
        $m = Mountain::build([['period' => '2026-1', 'advance' => 130]]);

        $this->assertSame(100, $m['percent']);
        $this->assertSame(Mountain::pointAt(100), $m['point']);
    }

    public function test_only_a_last_known_advance_of_100_is_the_summit(): void
    {
        $this->assertFalse(Mountain::build([['period' => '2026-1', 'advance' => 99]])['summit']);
        $this->assertFalse(Mountain::build([])['summit']);

        $summit = Mountain::build([['period' => '2025-2', 'advance' => 90], ['period' => '2026-1', 'advance' => 100]]);
        $this->assertTrue($summit['summit']);
        $this->assertSame(Mountain::SUMMIT_NOTE, $summit['note']);
        $this->assertStringContainsString('Llegó a la cima: completó el plan de estudios.', $summit['summary']);

        // Un solo registro ya en 100 también es la cima (la nota no puede quedar vacía como en un recorrido de una parada).
        $this->assertSame(Mountain::SUMMIT_NOTE, Mountain::build([['period' => '2026-1', 'advance' => 100]])['note']);

        // Un avance desconocido no cuenta: el último conocido sigue siendo 100. Si luego bajó, ya no está en la cima.
        $this->assertTrue(Mountain::build([['period' => '2025-2', 'advance' => 100], ['period' => '2026-1', 'advance' => null]])['summit']);
        $dropped = Mountain::build([['period' => '2025-2', 'advance' => 100], ['period' => '2026-1', 'advance' => 96]]);
        $this->assertFalse($dropped['summit']);
        $this->assertStringNotContainsString('Llegó a la cima', $dropped['summary']);
    }

    public function test_the_view_box_leaves_sky_above_the_summit_without_moving_anything_else(): void
    {
        $this->assertSame('0 -'.Mountain::SKY.' '.Mountain::WIDTH.' '.(Mountain::HEIGHT + Mountain::SKY), Mountain::viewBox());
        // Aire suficiente para el gorro en alto y su lanzamiento (unas 55 unidades sobre la cima) sin recortarse.
        $this->assertGreaterThanOrEqual(40, Mountain::SKY);
        $this->assertEquals(Mountain::SUMMIT_Y, Mountain::pointAt(100)['y'], 'Las ordenadas del sendero no cambian: solo se corre el origen del viewBox.');
    }

    public function test_the_ridge_is_defined_once_and_the_edges_agree_with_it(): void
    {
        $this->assertSame('M0 400 V350 L60 326 L112 290 L168 236 L214 190 L248 150 L276 112 L296 84 L312 62 L326 76 L344 96 L366 118 L392 150 L428 186 L470 222 L520 262 L560 290 V400 Z', Mountain::ridgePath());
        $this->assertEqualsWithDelta(214.0, Mountain::edgeX('left', 190), 0.01);
        $this->assertEqualsWithDelta(560.0, Mountain::edgeX('right', 300), 0.01, 'Por debajo de la ladera el pie llega al borde del lienzo.');
        $this->assertEqualsWithDelta(312.0, Mountain::edgeX('right', 20), 0.01, 'Por encima de la cima solo queda la cima.');
        $this->assertEqualsWithDelta(312.0, Mountain::edgeX('left', 20), 0.01);
        $this->assertEqualsWithDelta(335.0, Mountain::edgeX('right', 86), 0.5, 'Entre dos vértices se interpola.');
    }

    public function test_camps_sit_beside_the_trail_on_their_preferred_side_at_the_height_the_student_had(): void
    {
        $camps = Mountain::placeCamps([
            ['key' => 'practica', 'state' => 'current', 'p' => 58],
            ['key' => 'trabajo', 'state' => 'done', 'p' => 58],
        ], 58);

        $trail = Mountain::pointAt(58);
        $this->assertCount(2, $camps);
        $this->assertSame(['practica', 'trabajo'], array_column($camps, 'key'));
        $this->assertSame(['Práctica', 'Trabajo de grado'], array_column($camps, 'label'));
        $this->assertSame(['en curso', 'concluido'], array_column($camps, 'status'));
        $this->assertLessThan($trail['x'], $camps[0]['x'], 'La práctica, a la izquierda del sendero.');
        $this->assertGreaterThan($trail['x'], $camps[1]['x'], 'El trabajo de grado, a la derecha.');
        $this->assertEqualsWithDelta($trail['y'], $camps[0]['y'], 0.01, 'A la altura que llevaba el estudiante.');
        $this->assertEqualsWithDelta($trail['y'], $camps[1]['y'], 0.01);
    }

    public function test_a_camp_never_ends_above_the_figure_so_the_fog_never_hides_it_while_the_figure_is_below(): void
    {
        $camps = Mountain::placeCamps([['key' => 'practica', 'state' => 'current', 'p' => 90]], 40);

        $this->assertGreaterThanOrEqual(Mountain::pointAt(40)['y'], $camps[0]['y'], 'Un avance que bajó después deja el campamento donde está la figura, no sobre ella.');
        $this->assertSame(90, $camps[0]['p'], 'La altura verdadera se conserva para decirla con palabras.');
    }

    public function test_camps_never_leave_the_mountain_nor_touch_the_figure_or_each_other_at_any_height(): void
    {
        foreach (range(0, 100, 2) as $figure) {
            foreach (range(0, 100, 4) as $a) {
                foreach (range(0, 100, 12) as $b) {
                    $camps = Mountain::placeCamps([
                        ['key' => 'practica', 'state' => 'current', 'p' => $a],
                        ['key' => 'trabajo', 'state' => 'current', 'p' => $b],
                    ], $figure);

                    $this->assertCount(2, $camps);
                    $boxes = [['f', Mountain::pointAt($figure)['x'], Mountain::pointAt($figure)['y'], Mountain::FIGURE_HALF, Mountain::FIGURE_HEIGHT]];

                    foreach ($camps as $camp) {
                        $where = "camp {$camp['key']} ({$camp['x']}, {$camp['y']}) con figura {$figure} %, práctica {$a} %, trabajo {$b} %";
                        $this->assertGreaterThanOrEqual(Mountain::edgeX('left', $camp['y']), $camp['x'] - Mountain::CAMP_HALF, "Sale por la izquierda: {$where}");
                        $this->assertLessThanOrEqual(Mountain::edgeX('right', $camp['y']), $camp['x'] + Mountain::CAMP_HALF, "Sale por la derecha: {$where}");
                        $this->assertGreaterThan(Mountain::altitude(Mountain::CAMP_MAX) - 1, $camp['y'] + 0.0, "Pasa del 84 %: {$where}");
                        $boxes[] = [$camp['key'], $camp['x'], $camp['y'], Mountain::CAMP_HALF, Mountain::CAMP_HEIGHT];
                    }

                    foreach ($boxes as $i => [$k1, $x1, $y1, $h1, $t1]) {
                        foreach (array_slice($boxes, $i + 1) as [$k2, $x2, $y2, $h2, $t2]) {
                            $overlap = abs($x1 - $x2) < $h1 + $h2 && ! ($y1 <= $y2 - $t2 || $y2 <= $y1 - $t1);
                            $this->assertFalse($overlap, "Se pisan {$k1} y {$k2} con figura {$figure} %, práctica {$a} %, trabajo {$b} %");
                        }
                    }
                }
            }
        }
    }

    public function test_the_build_carries_the_camps_and_words_them_for_whoever_cannot_see_the_drawing(): void
    {
        $history = [['period' => '2025-2', 'advance' => 43], ['period' => '2026-2', 'advance' => 58]];
        $view = Mountain::build($history, 10, [
            ['key' => 'practica', 'state' => 'done', 'p' => 43],
            ['key' => 'trabajo', 'state' => 'current', 'p' => 58],
            ['key' => 'otra-cosa', 'state' => 'current', 'p' => 10],
            ['key' => 'practica', 'state' => 'pending', 'p' => 50],
        ]);

        $this->assertSame(['practica', 'trabajo'], array_column($view['camps'], 'key'), 'Lo desconocido se descarta y un hito pendiente no lleva campamento.');
        $this->assertStringContainsString('Su práctica ya concluyó; un campamento marca el 43 % del plan, lo que llevaba al empezar.', $view['summary']);
        $this->assertStringContainsString('Su trabajo de grado sigue en curso; un campamento marca el 58 % del plan, lo que llevaba al empezar.', $view['summary']);
        $this->assertSame([], Mountain::build([], 10, [['key' => 'practica', 'state' => 'current', 'p' => 50]])['camps'], 'Sin registros no hay figura ni campamentos.');
        $this->assertSame([], Mountain::build($history)['camps']);
    }
}
