<?php

namespace Tests\Unit;

use App\Support\Mountain;
use PHPUnit\Framework\TestCase;

/** Vigila las trampas de la montaña que ya costaron errores en otras animaciones del proyecto. */
class MountainAssetsTest extends TestCase
{
    private function view(): string
    {
        return file_get_contents(dirname(__DIR__, 2).'/resources/views/components/mountain.blade.php');
    }

    private function script(): string
    {
        $js = file_get_contents(dirname(__DIR__, 2).'/resources/js/app.js');
        $start = strpos($js, "Alpine.data('mountain'");
        $end = strpos($js, "Alpine.data('attentionList'");
        $this->assertNotFalse($start);

        return substr($js, $start, $end - $start);
    }

    public function test_nodes_that_javascript_positions_never_carry_a_css_animation(): void
    {
        foreach (explode("\n", $this->view()) as $line) {
            if (preg_match('/data-mtn-(climber|flip|fog|sun|flag|camp)\b/', $line)) {
                preg_match('/\bclass="([^"]*)"/', $line, $class);
                $this->assertDoesNotMatchRegularExpression('/\bmtn-(leg|flag|drift|cheerfig|cap|cf)\b/', $class[1] ?? '', 'Una animación CSS con transform reemplaza al atributo transform: JavaScript y CSS no comparten nodo.');
            }
        }
    }

    public function test_the_view_uses_tokens_and_classes_not_inline_styles(): void
    {
        $this->assertStringNotContainsString('style=', $this->view());
    }

    public function test_the_script_leaves_reduced_motion_alone_and_returns_to_exactly_what_the_server_drew(): void
    {
        $script = $this->script();

        $this->assertStringContainsString('prefers-reduced-motion: reduce', $script, 'requestAnimationFrame no lo cubre la regla global de CSS.');
        $this->assertStringContainsString("root.setAttribute('data-ready', '')", $script);
        foreach (['final.climber', 'final.flip', 'final.fog', 'final.dash', 'final.pct', 'final.term', 'final.note', 'final.pose'] as $restored) {
            $this->assertStringContainsString($restored, $script, "Debe restaurar {$restored} al terminar.");
        }
        $this->assertStringContainsString('cancelAnimationFrame', $script, 'Al salir de la página no debe quedar un cuadro pendiente.');
    }

    public function test_the_celebration_nodes_animated_by_css_carry_no_transform_attribute(): void
    {
        foreach (explode("\n", $this->view()) as $line) {
            if (preg_match('/class="[^"]*\bmtn-(cheerfig|cap|cf)\b/', $line)) {
                $this->assertStringNotContainsString('transform=', $line, 'Una animación CSS con transform reemplaza al atributo transform del mismo nodo.');
            }
        }
    }

    public function test_the_celebration_always_ends_where_it_started_and_never_uses_the_alert_colour(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

        // El gorro da vueltas completas: si no, al quitar data-celebrate saltaría de posición.
        $this->assertSame(1, preg_match('/@keyframes mtn-cap-toss \{.*?100% \{ transform: translate\(0, 0\) rotate\((\d+)deg\); \}/s', $css, $cap));
        $this->assertSame(0, ((int) $cap[1]) % 360);

        // El confeti usa las tres corrientes (círculo azul, rombo ámbar, cuadrado violeta) y nunca el rojo, que es la alerta.
        $view = $this->view();
        foreach (['--trz-hilo', '--trz-hito', '--trz-brote'] as $token) {
            $this->assertStringContainsString($token, $view);
        }
        $this->assertStringNotContainsString('--trz-alerta', $view);

        // Cada pieza trae su propio rumbo: tantas reglas :nth-child como piezas.
        $this->assertSame(1, preg_match("/@foreach\(\[((?:'[cds]',? ?)+)\] as \\\$shape\)/", $view, $pieces));
        $this->assertSame((int) (substr_count($pieces[1], "'") / 2), preg_match_all('/\.mtn-cf:nth-child\(\d+\)/', $css));

        // Con «reducir movimiento» nada de esto se anima, y en el script la fiesta es una sola vez por sesión.
        $this->assertMatchesRegularExpression('/prefers-reduced-motion: reduce\)\s*\{[^}]*\.mtn-cheerfig, \.mtn-cap, \.mtn-cf, \.mtn-halo, \.mtn-camp-glow \{ animation: none; \}/s', $css);
        $script = $this->script();
        $this->assertStringContainsString("sessionStorage.getItem('trz-cima')", $script);
        $this->assertStringContainsString("root.removeAttribute('data-celebrate')", $script, 'Al terminar se quita la fiesta y queda el estado del servidor.');
    }

    public function test_the_script_declares_what_the_duration_needs_before_computing_it(): void
    {
        // Un `const` usado antes de su línea lanza ReferenceError al iniciar y la montaña no arranca; la suite no ejecuta JavaScript.
        $script = $this->script();
        $duration = strpos($script, 'const duration');
        $this->assertNotFalse($duration);

        foreach (['const summit', 'const seen', 'const hold', 'const party', 'const walk', 'const scale'] as $declaration) {
            $position = strpos($script, $declaration);
            $this->assertNotFalse($position, "Falta {$declaration}.");
            $this->assertLessThan($duration, $position, "{$declaration} debe declararse antes de calcular la duración.");
        }
    }

    public function test_the_css_swaps_the_walking_figure_for_the_cheering_one_on_the_summit(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

        $this->assertStringContainsString('.mtn-cheerfig { display: none; }', $css);
        $this->assertStringContainsString('[data-pose="cheer"] .mtn-lean { display: none; }', $css);
        $this->assertStringContainsString('[data-pose="cheer"] .mtn-cheerfig { display: inline; }', $css);
    }

    public function test_every_pace_the_server_can_return_has_its_own_motion_and_posture(): void
    {
        $script = $this->script();
        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');
        $paces = ['rest', 'setback', 'travel', 'slow', 'steady', 'fast', 'leap'];

        // Los ritmos que Mountain::pace() puede devolver: ninguno puede quedarse sin su movimiento.
        $returned = [];
        foreach ([[0, false], [-4, false], [60, true], [2, false], [10, false], [18, false], [40, false]] as [$change, $first]) {
            $returned[] = Mountain::pace($change, $first, 10.0);
        }
        $this->assertEqualsCanonicalizing($paces, array_unique($returned));

        foreach ($paces as $pace) {
            $this->assertMatchesRegularExpression('/\b'.$pace.':\s*\(/', $script, "El script no define cómo se mueve «{$pace}».");
        }
        foreach (['slow', 'fast', 'leap', 'setback', 'travel'] as $pace) {
            $this->assertStringContainsString('[data-pace="'.$pace.'"]', $css, "El CSS no define la cadencia de «{$pace}».");
        }
        foreach (['slow', 'steady', 'fast', 'leap'] as $pace) {
            $this->assertStringContainsString('[data-pace="'.$pace.'"] .mtn-lean', $css, "El CSS no define la postura de «{$pace}».");
        }
    }

    public function test_slow_work_takes_more_time_per_point_than_a_big_leap(): void
    {
        // Lo que cuesta se ve más lento: la duración de un avance a pulso no puede ser menor que la de uno rápido.
        $script = $this->script();
        preg_match('/slow: \(g\) => \(\{ move: (\d+) \+ (\d+) \* g/', $script, $slow);
        preg_match('/fast: \(g\) => \(\{ move: (\d+) \+ (\d+) \* g/', $script, $fast);
        preg_match('/leap: \(g\) => \(\{ lead: \d+, move: (\d+) \+ (\d+) \* g/', $script, $leap);

        $duration = fn (array $m, int $g) => (int) $m[1] + (int) $m[2] * $g;
        $this->assertGreaterThan($duration($fast, 14), $duration($slow, 3));
        $this->assertGreaterThan($duration($leap, 30), $duration($slow, 3));
    }

    public function test_the_css_hides_the_moving_parts_only_while_a_script_prepares_them_and_has_a_failsafe(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

        $this->assertMatchesRegularExpression('/@media \(scripting: enabled\)\s*\{\s*\.mtn\[data-intro\]:not\(\[data-ready\]\) \.mtn-live/', $css);
        $this->assertStringContainsString('mtn-failsafe', $css, 'Si el script falla, el estado final debe verse de todos modos.');
        $this->assertMatchesRegularExpression('/prefers-reduced-motion: reduce\)\s*\{\s*\.mtn-flag, \.mtn-drift/', $css);
    }

    public function test_printing_settles_the_mountain_into_the_state_the_server_drew_and_cleans_up_after_itself(): void
    {
        $script = $this->script();

        $this->assertMatchesRegularExpression('/const settle = \(\) => \{.*?cancelAnimationFrame\(this\.frame\).*?this\.observer\.disconnect\(\).*?finish\(\);\s*\};/s', $script, 'Imprimir detiene la animación y la espera de «verse», y restaura lo del servidor.');
        $this->assertStringContainsString("window.addEventListener('beforeprint', settle)", $script);
        $this->assertStringContainsString("window.matchMedia('print')", $script, 'Los navegadores sin beforeprint lo notan por el cambio de medio.');
        $this->assertStringContainsString("window.removeEventListener('beforeprint', settle)", $script, 'Al destruir el componente se quita el oyente.');
        $this->assertGreaterThan(strpos($script, 'const finish = () => {'), strpos($script, "window.addEventListener('beforeprint', settle)"), 'finish se declara antes de usarse (si no, el script se cae al iniciar).');
    }

    public function test_the_sun_the_flags_and_the_sky_are_moved_by_the_script_and_restored_to_what_the_server_drew(): void
    {
        $script = $this->script();

        foreach (['final.sun', 'final.sky'] as $restored) {
            $this->assertStringContainsString($restored, $script, "Debe restaurar {$restored} al terminar o al imprimir.");
        }
        $this->assertStringContainsString('[data-mtn-camp], [data-mtn-flag]', $script, 'Los banderines se destapan como los campamentos y se restauran con ellos.');
        $this->assertMatchesRegularExpression('/const finish = \(\) => \{.*?camps\.forEach\(\(camp\) => \{ camp\.el\.style\.opacity = \x27\x27; \}\);.*?final\.sun.*?final\.sky/s', $script);
        $this->assertStringContainsString("root.setAttribute('data-sky', band)", $script);
    }

    public function test_the_script_draws_the_sun_with_the_same_formula_as_the_server_and_takes_its_numbers_from_the_config(): void
    {
        $script = $this->script();
        $view = $this->view();

        $this->assertStringContainsString("'sun' => \\App\\Support\\Mountain::SUN", $view);
        $this->assertStringContainsString("'sky' => \\App\\Support\\Mountain::SKY_BANDS", $view);
        $this->assertStringContainsString('const { x0, x1, y0, y1 } = config.sun', $script);
        $this->assertStringContainsString('x0 + (x1 - x0) * share', $script, 'La abscisa es lineal con el avance (Mountain::sun).');
        $this->assertStringContainsString('y0 + (y1 - y0) * Math.sin(share * Math.PI / 2)', $script, 'La ordenada sube rápido al principio y despacio al final (Mountain::sun).');
        $this->assertStringContainsString('config.sky.reduce', $script, 'Las franjas salen de Mountain::SKY_BANDS, no de números repetidos en el script.');
    }

    public function test_every_sky_band_the_server_can_return_has_its_own_light_and_the_sun_waits_for_the_script(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/app.css');

        foreach (array_column(Mountain::SKY_BANDS, 1) as $band) {
            $this->assertMatchesRegularExpression('/\.mtn\[data-sky="'.$band.'"\] \.mtn-sky-warm \{ opacity: [0-9.]+; \}/', $css, "La franja «{$band}» necesita su luz en CSS.");
        }
        $this->assertMatchesRegularExpression('/\.mtn-sky-warm \{[^}]*transition: opacity/', $css, 'El cambio de franja se desvanece.');
        $this->assertMatchesRegularExpression('/\.mtn-live, \.mtn-lean, \.mtn-sky-warm \{ transition: none; \}/', $css, 'Con «reducir movimiento» el cielo cambia sin transición.');
        $this->assertMatchesRegularExpression('/data-mtn-sun class="mtn-live"/', $this->view(), 'Hasta que el script lo coloca al inicio, el sol no se ve (si no, saltaría de su sitio final al de partida).');
        $this->assertSame([], array_values(array_intersect(array_column(Mountain::SKY_BANDS, 1), ['noche', 'ocaso', 'atardecer', 'crepusculo', 'dusk', 'night'])), 'La cima se alcanza a plena luz: ninguna franja anochece.');
    }

    public function test_the_flags_use_the_stream_shapes_tokens_and_never_the_alert_colour(): void
    {
        $view = $this->view();
        preg_match('/@foreach\(\$view\[\x27flags\x27\] as \$flag\)\s*<g data-mtn-flag.*?@endforeach/s', $view, $flags);

        $this->assertNotEmpty($flags, 'La vista dibuja un banderín por logro.');
        $this->assertStringContainsString('class="mtn-live"', $flags[0], 'Van encima de la niebla y el script los destapa a su altura.');
        $this->assertStringContainsString('data-y=', $flags[0]);
        $this->assertStringContainsString('var(--trz-hilo)', $flags[0], 'Círculo azul = académico.');
        $this->assertStringContainsString('var(--trz-hito)', $flags[0], 'Rombo ámbar = experiencias.');
        $this->assertStringNotContainsString('trz-alerta', $flags[0]);
    }
}
