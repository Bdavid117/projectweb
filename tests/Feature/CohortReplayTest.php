<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\Student;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El recorrido por los periodos del mapa de cohortes: lo que el servidor pinta para que el script lo reproduzca. */
class CohortReplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_map_offers_the_period_walk_with_each_dots_series_and_each_rows_expected_line(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $html = $this->main('/panel')->getContent();

        $this->assertStringContainsString('aria-label="Recorrido por los periodos"', $html);
        $this->assertMatchesRegularExpression('/<input type="range" min="0" max="\d+" step="1"/', $html, 'El deslizador recorre los periodos (también sin reproducción automática).');
        $this->assertMatchesRegularExpression('/<span class="sr-only">Periodo que se muestra en el mapa<\/span>/', $html, 'El deslizador tiene nombre accesible.');
        $this->assertMatchesRegularExpression('/data-hist="[\d,]*"/', $html);
        $this->assertMatchesRegularExpression('/data-e-by="[\d,]+"/', $html);
        $this->assertMatchesRegularExpression('/aria-valuetext="2026-2, hoy"/', $html, 'El deslizador anuncia el periodo con texto, no con un número de posición.');
    }

    public function test_without_two_periods_with_data_the_control_does_not_appear(): void
    {
        $this->seed(DatabaseSeeder::class);
        AcademicRecord::whereHas('term', fn ($q) => $q->where('codigo', '!=', '2026-2'))->delete();
        $this->signInSeeded(Role::Coordinacion);

        $html = $this->main('/panel')->getContent();

        $this->assertStringContainsString('data-dot', $html, 'El mapa sigue ahí.');
        $this->assertStringNotContainsString('Recorrido por los periodos', $html);
        $this->assertStringNotContainsString('data-hist=', $html);
        $this->assertStringNotContainsString('data-e-by=', $html);
    }

    public function test_a_dot_at_either_end_of_the_map_is_nudged_inward_by_a_variable_not_by_its_percentage(): void
    {
        $this->seed(DatabaseSeeder::class);
        $record = fn (string $code) => AcademicRecord::where('student_id', Student::where('codigo', $code)->value('id'))->whereHas('term', fn ($q) => $q->where('codigo', '2026-2'));
        $record('2020123')->update(['porcentaje_avance' => 100]);
        $record('2021045')->update(['porcentaje_avance' => 0]);
        $this->signInSeeded(Role::Coordinacion);

        $html = $this->main('/panel')->getContent();

        $this->assertMatchesRegularExpression('/data-pct="100"[^>]*style="--px: 100; --edge: 1;/s', $html, 'En el 100 % se corre hacia adentro.');
        $this->assertMatchesRegularExpression('/data-pct="0"[^>]*style="--px: 0; --edge: -1;/s', $html, 'En el 0 % también: el marco lo cortaba por la mitad.');
        $this->assertMatchesRegularExpression('/data-pct="31"[^>]*style="--px: 31; --edge: 0;/s', $html, 'En medio del mapa no se corre.');
    }
}
