<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Support\Mountain;
use App\Support\Navigation;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

class SharedComponentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_button_renders_variant_classes_and_label(): void
    {
        $html = Blade::render('<x-button variant="primary">Ingresar</x-button>');

        $this->assertStringContainsString('bg-[var(--trz-hilo)]', $html);
        $this->assertStringContainsString('Ingresar', $html);
    }

    public function test_button_with_icon_and_href_renders_anchor(): void
    {
        $html = Blade::render('<x-button variant="subtle" icon="download" href="/x">Exportar</x-button>');

        $this->assertStringContainsString('<a', $html);
        $this->assertStringContainsString('href="/x"', $html);
        $this->assertStringContainsString('Exportar', $html);
    }

    public function test_status_badge_maps_tone_to_literal_classes(): void
    {
        $html = Blade::render('<x-status-badge text="En riesgo" tone="danger" />');

        $this->assertStringContainsString('bg-[var(--trz-alerta-fondo)]', $html);
        $this->assertStringContainsString('text-[var(--trz-alerta)]', $html);
        $this->assertStringContainsString('En riesgo', $html);
    }

    public function test_form_field_select_renders_slot_options(): void
    {
        $html = Blade::render(
            '<x-form-field label="Tipo" name="tipo" type="select"><option>Cancelación</option></x-form-field>'
        );

        $this->assertStringContainsString('<select', $html);
        $this->assertStringContainsString('Cancelación', $html);
    }

    public function test_the_nav_list_marks_only_the_current_item_with_aria_current(): void
    {
        $html = Blade::render('<x-nav.list :groups="$groups" />', ['groups' => Navigation::coordinator('estudiantes')]);

        $this->assertSame(1, substr_count(explode('Administración', $html)[0], 'aria-current="page"'));
        $this->assertMatchesRegularExpression('/<a href="\/estudiantes"[^>]*aria-current="page"/', $html);
        $this->assertDoesNotMatchRegularExpression('/<a href="\/panel"[^>]*aria-current/', $html);
    }

    public function test_the_nav_list_can_skip_what_the_tab_bar_already_shows(): void
    {
        $html = Blade::render('<x-nav.list :groups="$groups" skip-tabs />', ['groups' => Navigation::coordinator('panel')]);

        $this->assertStringNotContainsString('href="/panel"', $html);
        $this->assertStringNotContainsString('href="/estudiantes"', $html);
        $this->assertStringContainsString('href="/indicadores"', $html);
        $this->assertStringContainsString('Usuarios y roles', $html);
    }

    public function test_dots_draw_one_shape_per_unit_and_are_hidden_from_assistive_tech(): void
    {
        $circles = Blade::render('<x-dots :count="3" />');
        $diamonds = Blade::render('<x-dots :count="2" shape="diamond" />');
        $alert = Blade::render('<x-dots :count="1" tone="alerta" />');

        $this->assertSame(3, substr_count($circles, 'rounded-full bg-[var(--trz-hilo)]'));
        $this->assertSame(2, substr_count($diamonds, 'rotate-45'));
        $this->assertStringContainsString('bg-[var(--trz-alerta)]', $alert);
        $this->assertStringContainsString('aria-hidden="true"', $circles);
    }

    public function test_stream_marks_differ_by_shape_not_only_by_color(): void
    {
        $this->assertStringContainsString('rounded-full', Blade::render('<x-stream-mark kind="academico" />'));
        $this->assertStringContainsString('rotate-45', Blade::render('<x-stream-mark kind="experiencia" />'));
        $this->assertStringContainsString('rounded-[3px]', Blade::render('<x-stream-mark kind="acompanamiento" />'));
        $this->assertStringContainsString('border-[3px]', Blade::render('<x-stream-mark kind="alerta" />'));
    }

    public function test_the_thread_marks_pending_steps_for_screen_readers(): void
    {
        $html = Blade::render('<x-thread :steps="$steps" />', ['steps' => [
            ['title' => 'Radicada', 'detail' => 'Hoy', 'done' => true],
            ['title' => 'Con decisión', 'detail' => 'Pendiente', 'done' => false],
        ]]);

        $this->assertStringContainsString('Radicada', $html);
        $this->assertStringContainsString('aria-label="Con decisión (pendiente)"', $html);
        $this->assertStringNotContainsString('aria-label="Radicada (pendiente)"', $html);
    }

    /** @return list<array<string, string>> */
    private function journeySteps(): array
    {
        return [
            ['key' => 'ingreso', 'title' => 'Ingreso', 'detail' => 'Cohorte 2020-1', 'state' => 'done'],
            ['key' => 'practica', 'title' => 'Práctica', 'detail' => 'Sin registrar', 'state' => 'pending'],
            ['key' => 'trabajo', 'title' => 'Trabajo de grado', 'detail' => 'Sin registrar', 'state' => 'current'],
            ['key' => 'grado', 'title' => 'Grado', 'detail' => 'Meta del plan', 'state' => 'pending'],
        ];
    }

    public function test_the_journey_climbs_a_mountain_to_the_last_known_advance_and_lists_the_milestones(): void
    {
        $history = [
            ['period' => '2024-1', 'advance' => 12],
            ['period' => '2024-2', 'advance' => 12],
            ['period' => '2025-1', 'advance' => 45],
            ['period' => '2025-2', 'advance' => 72],
        ];

        $html = Blade::render('<x-journey :steps="$steps" :history="$history" />', ['steps' => $this->journeySteps(), 'history' => $history]);

        $this->assertStringContainsString('data-mtn-climber', $html);
        $this->assertStringContainsString('Su avance es del 72 % del plan, según el periodo 2025-2.', $html);
        $this->assertStringContainsString('<span data-mtn-pct>72</span>', $html);
        $this->assertSame(3, substr_count($html, 'data-mtn-stop='), 'Cuatro periodos, tres marcas: el periodo plano no suma otra.');
        $this->assertStringContainsString('data-mtn-fog', $html, 'La niebla va aunque falte poco para la cima: el script la anima.');
        foreach (['Ingreso', 'Práctica', 'Trabajo de grado', 'Grado', 'Cohorte 2020-1'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
    }

    public function test_reaching_the_summit_cheers_with_cap_and_diploma_and_only_then(): void
    {
        $steps = $this->journeySteps();
        $top = Blade::render('<x-journey :steps="$steps" :history="$history" />', ['steps' => $steps, 'history' => [
            ['period' => '2025-2', 'advance' => 88],
            ['period' => '2026-1', 'advance' => 100],
        ]]);

        $this->assertStringContainsString('data-pose="cheer"', $top, 'El servidor pinta el estado final: de frente, con el gorro en alto.');
        $this->assertStringContainsString('mtn-cheerfig', $top);
        $this->assertStringContainsString('mtn-cap', $top);
        $this->assertSame(14, substr_count($top, 'mtn-cf '), 'El confeti existe en el HTML aunque solo se vea al celebrar.');
        $this->assertStringContainsString('¡Cima alcanzada! Plan de estudios completo', $top);
        $this->assertStringContainsString('Llegó a la cima: completó el plan de estudios.', $top);

        $below = Blade::render('<x-journey :steps="$steps" :history="$history" />', ['steps' => $steps, 'history' => [
            ['period' => '2026-1', 'advance' => 99],
        ]]);

        $this->assertStringNotContainsString('data-pose', $below);
        $this->assertStringNotContainsString('mtn-cheerfig', $below);
        $this->assertStringNotContainsString('mtn-cf ', $below);
        $this->assertStringNotContainsString('Cima alcanzada', $below);
    }

    public function test_the_journey_without_records_shows_the_summit_but_no_climber(): void
    {
        $html = Blade::render('<x-journey :steps="$steps" :history="[]" />', ['steps' => $this->journeySteps()]);

        $this->assertStringContainsString('Sin registros académicos todavía', $html);
        $this->assertStringContainsString('la cima del plan se ve', $html);
        $this->assertStringContainsString('mtn-flag', $html, 'La cima, con su bandera, siempre se ve.');
        $this->assertStringNotContainsString('data-mtn-climber', $html);
        $this->assertStringNotContainsString('data-mtn-pct', $html);
    }

    public function test_camps_go_over_the_fog_with_the_shape_of_their_stream_and_a_legend_instead_of_text(): void
    {
        $history = [['period' => '2025-2', 'advance' => 43], ['period' => '2026-2', 'advance' => 72]];
        $camps = [['key' => 'practica', 'state' => 'current', 'p' => 43], ['key' => 'trabajo', 'state' => 'done', 'p' => 43]];
        $html = Blade::render('<x-mountain :view="$view" />', ['view' => Mountain::build($history, 10, $camps)]);

        $this->assertGreaterThan(strpos($html, 'data-mtn-fog'), strpos($html, 'data-mtn-camp="practica"'), 'Los campamentos van encima de la niebla: si no, esta les tapa el banderín.');
        $this->assertLessThan(strpos($html, 'data-mtn-climber'), strpos($html, 'data-mtn-camp="trabajo"'), 'Y debajo de la figura.');
        $this->assertSame(2, substr_count($html, 'data-y='), 'Cada campamento dice su altura: el script lo destapa cuando la figura llega.');
        $this->assertSame(1, substr_count($html, 'mtn-camp-glow'), 'Solo el que sigue en curso lleva resplandor.');
        $this->assertStringContainsString('M0 -25.5 L5 -30 L10 -25.5 L5 -21 Z', $html, 'La práctica lleva el banderín en rombo (experiencias).');
        $this->assertStringContainsString('Práctica · en curso', $html);
        $this->assertStringContainsString('Trabajo de grado · concluido', $html);
        $this->assertDoesNotMatchRegularExpression('/<text/', $html, 'El dibujo no lleva texto: a 360 px no se lee.');
        $this->assertStringNotContainsString('data-mtn-camp', Blade::render('<x-mountain :view="$view" />', ['view' => Mountain::build($history)]));
    }

    public function test_a_summit_with_camps_keeps_the_celebration_and_the_camps_below_it(): void
    {
        $view = Mountain::build([['period' => '2025-2', 'advance' => 58], ['period' => '2026-2', 'advance' => 100]], 10, [
            ['key' => 'practica', 'state' => 'done', 'p' => 58], ['key' => 'trabajo', 'state' => 'done', 'p' => 58],
        ]);
        $html = Blade::render('<x-mountain :view="$view" />', ['view' => $view]);

        $this->assertStringContainsString('data-pose="cheer"', $html);
        $this->assertSame(2, substr_count($html, 'data-mtn-camp='));
        foreach ($view['camps'] as $camp) {
            $this->assertGreaterThan(Mountain::pointAt(100)['y'], $camp['y'], 'Los campamentos quedan por debajo de la cima y de quien celebra.');
        }
    }

    public function test_two_mountains_on_one_page_do_not_share_the_fog_clip_id(): void
    {
        $view = Mountain::build([['period' => '2026-1', 'advance' => 30]]);
        $first = Blade::render('<x-mountain :view="$view" />', ['view' => $view]);
        $second = Blade::render('<x-mountain :view="$view" />', ['view' => $view]);

        preg_match('/clipPath id="([^"]+)"/', $first, $a);
        preg_match('/clipPath id="([^"]+)"/', $second, $b);
        $this->assertNotSame($a[1], $b[1]);
    }

    public function test_the_cohort_map_labels_every_dot_and_prints_the_reading(): void
    {
        $html = Blade::render('<x-cohort-map :rows="$rows" reading="Las cohortes 2019 y 2020 concentran 2 de las 3 alertas abiertas." />', ['rows' => [
            ['label' => '2019', 'dots' => [['pct' => 88, 'alert' => false, 'label' => 'Ana · 88 % del plan']]],
            ['label' => '2020', 'dots' => [['pct' => 40, 'alert' => true, 'label' => 'Luis · 40 % del plan, con una alerta abierta']]],
        ]]);

        $this->assertStringContainsString('2019', $html);
        $this->assertStringContainsString('Ana · 88 % del plan', $html);
        $this->assertStringContainsString('con una alerta abierta', $html);
        $this->assertStringContainsString('Las cohortes 2019 y 2020 concentran 2 de las 3 alertas abiertas.', $html);
        $this->assertStringContainsString('Con alerta abierta', $html, 'La leyenda explica el anillo.');
        $this->assertStringNotContainsString('Estudiante activo', $html, 'El mapa incluye a todos los que tienen registro en el periodo, no solo a los activos.');
    }

    public function test_confirm_uses_a_native_dialog_with_the_real_action_and_cancel_first(): void
    {
        $html = Blade::render('<x-confirm title="¿Retirar el acceso?" text="Perderá el acceso." confirm="Sí, retirar" action="/mi-tutor/7" />');

        $this->assertStringContainsString('<dialog', $html);
        $this->assertStringContainsString('action="/mi-tutor/7"', $html);
        $this->assertStringContainsString('name="_method" value="DELETE"', $html);
        $this->assertStringContainsString('¿Retirar el acceso?', $html);
        $this->assertStringContainsString('Sí, retirar', $html);
        $this->assertLessThan(strpos($html, 'Sí, retirar'), strpos($html, 'Cancelar'), 'Cancelar va primero y recibe el foco inicial.');
        $this->assertStringContainsString('autofocus', $html);
        $this->assertStringNotContainsString('confirm(', $html, 'Ya no se usa el confirm() del navegador.');
    }

    public function test_the_theme_toggle_offers_auto_light_and_dark_as_a_radio_group(): void
    {
        $html = Blade::render('<x-theme-toggle />');

        $this->assertStringContainsString('role="radiogroup"', $html);
        $this->assertSame(3, substr_count($html, 'role="radio"'));
        foreach (['Automático', 'Claro', 'Oscuro'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
    }

    public function test_the_theme_toggle_stacks_icon_over_label_with_one_weight_so_it_fits_in_a_third(): void
    {
        $html = Blade::render('<x-theme-toggle />');

        // «Automático» en semibold y con el icono al lado pasaba de 100 px dentro de una celda de ~80 px del menú de usuario.
        $this->assertStringContainsString('flex-col', $html);
        $this->assertStringNotContainsString('font-semibold', $html, 'Otro grosor en la opción activa cambia su ancho.');
        $this->assertStringContainsString('ring-inset', $html, 'La opción activa se distingue por forma, no solo por color.');
    }

    public function test_back_and_arrow_links_are_44px_touch_targets_on_phones_without_moving_the_layout(): void
    {
        $back = Blade::render('<x-back-link href="/solicitudes">Solicitudes</x-back-link>');
        $arrow = Blade::render('<x-link-arrow href="/estudiantes">Ver todos</x-link-arrow>');

        foreach ([$back, $arrow] as $html) {
            $this->assertStringContainsString('max-md:min-h-11', $html);
            $this->assertStringContainsString('max-md:-my-2.5', $html, 'El margen negativo compensa el alto añadido.');
        }
        $this->assertStringContainsString('href="/solicitudes"', $back);
        $this->assertStringContainsString('Solicitudes', $back);
    }

    public function test_the_sheets_that_cover_the_page_stop_it_from_scrolling_behind_them(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Estudiante);

        $html = $this->get('/panel')->getContent();

        // Una vez la hoja «Más» (móvil) y otra el cajón de navegación (tablet).
        $this->assertSame(2, substr_count($html, "classList.toggle('overflow-hidden'"));
    }

    public function test_empty_state_says_what_is_missing_and_offers_a_way_to_start(): void
    {
        $html = Blade::render('<x-empty-state kind="tesis" title="No hay trabajo de grado" text="Aún no se ha registrado."><x-slot:body><a href="/x">Empezar</a></x-slot:body></x-empty-state>');

        $this->assertStringContainsString('No hay trabajo de grado', $html);
        $this->assertStringContainsString('Aún no se ha registrado.', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html, 'La ilustración es decorativa.');
    }

    public function test_page_header_renders_one_h1_with_optional_back_link(): void
    {
        $html = Blade::render('<x-page-header title="Solicitud" subtitle="Detalle" back="/solicitudes" back-label="Volver" />');

        $this->assertSame(1, substr_count($html, '<h1'));
        $this->assertStringContainsString('href="/solicitudes"', $html);
        $this->assertStringContainsString('Volver', $html);
        $this->assertStringContainsString('Detalle', $html);
    }

    public function test_every_screen_has_a_skip_link_a_main_landmark_and_the_tab_bar(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Estudiante);

        $html = $this->get('/panel')->getContent();

        $this->assertStringContainsString('<a href="#contenido"', $html);
        $this->assertStringContainsString('<main id="contenido"', $html);
        $this->assertStringContainsString('aria-label="Navegación principal"', $html);
        $this->assertStringContainsString('role="radiogroup"', $html, 'El selector de tema está en el menú de usuario.');
        $this->assertStringContainsString("localStorage.getItem('tema')", $html, 'El tema guardado se aplica antes de pintar.');
        $this->assertStringContainsString('<html lang="es"', $html);
    }

    public function test_navigation_coordinator_marks_current_item_active(): void
    {
        $groups = Navigation::coordinator('estudiantes');

        $general = collect($groups[0]['items']);
        $this->assertTrue($general->firstWhere('key', 'estudiantes')['active']);
        $this->assertFalse($general->firstWhere('key', 'panel')['active']);
    }
}
