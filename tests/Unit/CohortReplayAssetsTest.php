<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Vigila las reglas del recorrido por los periodos del mapa que, rotas, no las ve ninguna prueba de PHP (no ejecutan el script). */
class CohortReplayAssetsTest extends TestCase
{
    private function read(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 2).'/'.$path);
    }

    private function script(): string
    {
        $js = $this->read('resources/js/app.js');
        $start = strpos($js, "Alpine.data('cohortMap'");
        $end = strpos($js, "Alpine.data('mountain'");
        $this->assertNotFalse($start);
        $this->assertGreaterThan($start, $end);

        return substr($js, $start, $end - $start);
    }

    private function replaySection(): string
    {
        $script = $this->script();
        $start = strpos($script, '// ---------- Recorrido por los periodos');
        $end = strpos($script, '// ---------- Selección con recuadro');
        $this->assertNotFalse($start);

        return substr($script, $start, $end - $start);
    }

    public function test_the_walk_only_moves_the_position_variables_and_never_touches_the_model_of_the_map(): void
    {
        $section = $this->replaySection();

        foreach (["'--px'", "'--edge'", "'--typ'"] as $variable) {
            $this->assertStringContainsString("setProperty($variable", $section);
        }
        $code = preg_replace('#^\s*//.*$#m', '', $section);
        $this->assertDoesNotMatchRegularExpression('/\.pct\s*=[^=]|dataset\.pct|data-pct|\.tags\b|\.prev\b/', $code, 'La tabla, el CSV, la búsqueda, el resumen y las burbujas leen item.pct y las etiquetas: siguen viendo hoy.');
        $this->assertMatchesRegularExpression('/at === last \? item\.pct : item\.hist\[at\]/', $section, 'En el último periodo se restaura el avance de hoy tal como lo pintó el servidor.');
        $this->assertMatchesRegularExpression("/at === last \? bar\.now : bar\.by\[at\]/", $section, 'Lo mismo con la línea de avance esperado.');
    }

    public function test_anything_that_leans_on_todays_positions_first_settles_the_walk(): void
    {
        $script = $this->script();

        foreach (['apply() {', 'fit(list = items.filter((item) => item.on)) {', 'async locate(result) {', 'toggleSelecting() {'] as $method) {
            $at = strpos($script, $method);
            $this->assertNotFalse($at, $method);
            $this->assertStringContainsString('this.calm(true);', substr($script, $at, 400), "$method deja el mapa como lo pintó el servidor antes de usar las posiciones.");
        }
        $this->assertMatchesRegularExpression('/boxDrag = \{[^}]*\};/s', $script);
        $this->assertMatchesRegularExpression('/this\.calm\(true\);\s*boxDrag = \{/s', $script, 'El recuadro con Mayús también.');
        $this->assertStringContainsString("window.addEventListener('beforeprint', printHandler)", $script, 'Imprimir muestra hoy, no un periodo a medias.');
        $this->assertStringContainsString("window.removeEventListener('beforeprint', printHandler)", $script, 'Al destruir el componente se quita el oyente.');
        $this->assertMatchesRegularExpression("/\\\$watch\('view', \(\) => \{ if \(this\.view !== 'mapa'\) this\.calm\(true\); \}\)/", $script);
        $this->assertMatchesRegularExpression('/destroy\(\) \{\s*this\.pause\(\);\s*clearTimeout\(replayDone\);/', $script, 'Destruir el componente detiene el reloj.');
    }

    public function test_cards_and_bubbles_stay_out_of_a_past_period(): void
    {
        $script = $this->script();

        $this->assertMatchesRegularExpression('/dot\.hasAttribute\(\'data-dim\'\) \|\| this\.stage < this\.last\(\)\) return;/', $script, 'La tarjeta habla de hoy: no se abre mientras se ve otro periodo.');
        $this->assertMatchesRegularExpression('/this\.k < this\.max - 0\.001 && this\.stage >= this\.last\(\);/', $script, 'Las burbujas se agrupan por el avance de hoy: no hay mientras se ve otro periodo.');
    }

    public function test_the_stage_line_uses_the_same_summit_rule_as_the_server(): void
    {
        $section = $this->replaySection();

        $this->assertMatchesRegularExpression('/i\.hist\[at\] >= 100 && at > 0 && i\.hist\[at - 1\] != null && i\.hist\[at - 1\] < 100/', $section, '≥ 100 % y el periodo anterior por debajo; el primer registro en 100 no cuenta.');
        $this->assertStringContainsString('i.on && i.hist[at] != null', $section, 'La frase cuenta a quienes el filtro deja ver.');
    }

    public function test_position_variables_are_registered_so_they_can_be_animated_and_reduced_motion_turns_it_off(): void
    {
        $css = $this->read('resources/css/app.css');

        foreach (['--px', '--typ', '--edge'] as $variable) {
            $this->assertStringContainsString("@property $variable { syntax: \"<number>\"; inherits: false;", $css);
        }
        $this->assertMatchesRegularExpression('/\.cohort-map\[data-replay\] \.cohort-dot,\s*\.cohort-map\[data-replay\] \.cohort-typical \{\s*transition: --px 700ms/', $css);
        $this->assertMatchesRegularExpression('/@media \(prefers-reduced-motion: reduce\) \{\s*\.cohort-map\[data-replay\] \.cohort-dot,\s*\.cohort-map\[data-replay\] \.cohort-typical \{ transition: none; \}/', $css);
        $this->assertStringContainsString('.cohort-map[data-replay] .cohort-trail { display: none; }', $css, 'Los rastros comparan con el periodo anterior de HOY: no se dibujan en otro periodo.');
        $this->assertMatchesRegularExpression('/\.cohort-dot\[data-away\],\s*\.cohort-typical\[data-away\] \{ opacity: 0; pointer-events: none; \}/', $css, 'Quien aún no tenía registro, y la raya de una cohorte sin referencia ese periodo, se desvanecen.');
        $this->assertDoesNotMatchRegularExpression('/\.cohort-dot\[data-pct="100"\]/', $css, 'El corrimiento del borde va por --edge (el modelo), no por un selector del porcentaje.');
        $this->assertStringContainsString('margin-left: calc(-11px - var(--edge, 0) * 7px)', $css);
        $this->assertStringContainsString('.cohort-range::-webkit-slider-runnable-track', $css, 'El deslizador usa los tokens (el nativo con accent-color deja la pista en blanco en el tema oscuro).');
        $this->assertStringContainsString('.cohort-range::-moz-range-progress', $css, 'Y también en Firefox.');
    }

    public function test_the_marks_that_only_hold_for_today_are_not_drawn_while_another_period_is_shown(): void
    {
        $css = $this->read('resources/css/app.css');

        $this->assertMatchesRegularExpression('/\.cohort-map\[data-replay\] \.cohort-dot::before \{[^}]*border: 0; outline: 0;/', $css, 'Sin aro de alerta ni punto hueco.');
        $this->assertStringContainsString('.cohort-map[data-replay] .cohort-dot[data-summit]::before { box-shadow: none; }', $css, 'Sin la diana de la cima de hoy.');
    }

    public function test_the_control_never_autoplays_with_reduced_motion_and_names_its_parts(): void
    {
        $view = $this->read('resources/views/components/cohort-map.blade.php');

        $this->assertStringContainsString('@if(count($periods) >= 2)', $view, 'Con menos de dos periodos no hay nada que recorrer.');
        $this->assertMatchesRegularExpression('/<button type="button" x-show="!reduced" @click="togglePlay\(\)"/', $view, 'Con «reducir movimiento» no hay reproducción automática: queda el deslizador.');
        $this->assertStringContainsString('<x-ui-icon name="history"', $view, 'Un icono ya registrado (el doble registro de los iconos animados).');
        $this->assertMatchesRegularExpression('/min-h-11/', $view);
        $this->assertStringContainsString(':aria-valuetext="stageText()"', $view);
        $this->assertStringContainsString('class="cohort-range h-11', $view, 'La zona táctil del deslizador es de 44 px.');
        $this->assertMatchesRegularExpression('/<p class="min-h-\[3\.75rem\][^"]*sm:min-h-10"/', $view, 'La frase del periodo ocupa siempre su sitio: si apareciera al reproducir empujaría el mapa hacia abajo.');
        $this->assertStringContainsString('sm:w-60 sm:justify-center', $view, 'El botón cambia de texto (Reproducir / Pausar / Seguir) sin cambiar de ancho: el deslizador no se estira ni se encoge.');
    }
}
