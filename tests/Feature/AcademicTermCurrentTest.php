<?php

namespace Tests\Feature;

use App\Models\AcademicRecord;
use App\Models\AcademicTerm;
use Carbon\Carbon;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesStudents;
use Tests\TestCase;

/**
 * «Periodo actual» de la aplicación. Sin registros académicos (instalación nueva) no puede ser el último periodo del catálogo, que
 * puede estar años en el futuro: tiene que ser el que cubre hoy.
 */
class AcademicTermCurrentTest extends TestCase
{
    use CreatesStudents;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_without_records_the_current_term_is_the_one_covering_today_not_the_latest_in_the_catalog(): void
    {
        Carbon::setTestNow('2026-11-29');
        $this->seed(CatalogSeeder::class);

        $this->assertSame('2026-2', AcademicTerm::current()->codigo);
    }

    public function test_between_terms_it_is_the_last_one_that_started(): void
    {
        Carbon::setTestNow('2026-12-20');
        $this->seed(CatalogSeeder::class);

        $this->assertSame('2026-2', AcademicTerm::current()->codigo);
    }

    public function test_with_records_it_is_still_the_latest_term_that_has_them(): void
    {
        Carbon::setTestNow('2026-11-29');
        $this->seed(CatalogSeeder::class);
        $student = $this->makeStudent('4040123');
        AcademicRecord::create(['student_id' => $student->id, 'term_id' => AcademicTerm::where('codigo', '2026-1')->value('id'), 'papa' => 3.5, 'creditos_cursados' => 50, 'porcentaje_avance' => 31]);

        $this->assertSame('2026-1', AcademicTerm::current()->codigo);
    }

    public function test_with_only_future_terms_it_falls_back_to_the_earliest_upcoming_instead_of_nothing(): void
    {
        Carbon::setTestNow('2018-01-01');
        $this->seed(CatalogSeeder::class);

        $this->assertNotNull(AcademicTerm::current());
    }

    public function test_the_catalog_brings_enough_terms_for_a_new_install_to_run_for_years(): void
    {
        $this->seed(CatalogSeeder::class);

        $this->assertDatabaseHas('academic_terms', ['codigo' => '2027-1']);
        $this->assertDatabaseHas('academic_terms', ['codigo' => '2030-2']);
        $this->assertSame(24, AcademicTerm::count(), '2019-1 a 2030-2');
    }
}
