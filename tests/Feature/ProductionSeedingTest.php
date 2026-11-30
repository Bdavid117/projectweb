<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ExperienceType;
use App\Models\RequestType;
use App\Models\School;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * El README manda a correr `migrate --seed`. En producción eso no puede dejar cuentas con contraseña conocida ni datos de muestra:
 * se siembran solo los catálogos reales y la primera cuenta de Coordinación se crea con `php artisan coordinacion:crear`.
 */
class ProductionSeedingTest extends TestCase
{
    use RefreshDatabase;

    private function inProduction(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
    }

    /** `db:seed` en producción pide confirmación; con --force es como se corre de verdad desde un despliegue. */
    private function seedDatabase(): void
    {
        $this->artisan('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true])->assertExitCode(0);
    }

    public function test_seeding_in_production_creates_the_real_catalogs_but_no_accounts_and_no_sample_data(): void
    {
        $this->inProduction();

        $this->seedDatabase();

        $this->assertSame(0, User::count(), 'Ninguna cuenta: la demostración trae contraseñas conocidas.');
        $this->assertGreaterThan(0, RequestType::count());
        $this->assertGreaterThan(0, ExperienceType::count());
        $this->assertDatabaseHas('academic_terms', ['codigo' => '2026-2']);
        $this->assertSame(0, School::count(), 'Los colegios de ejemplo son de la demostración.');
        $this->assertSame(0, Company::count(), 'La empresa de ejemplo es de la demostración.');
    }

    public function test_the_demo_seeder_refuses_to_run_in_production_even_when_called_directly(): void
    {
        $this->inProduction();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('contraseña conocida');

        try {
            $this->app->make(DemoSeeder::class)->run();
        } finally {
            $this->assertSame(0, User::count());
        }
    }

    public function test_seeding_outside_production_still_brings_the_demo_so_the_app_and_the_tests_work(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'coordinacion@unal.edu.co']);
        $this->assertDatabaseHas('schools', ['nombre' => 'Colegio Los Ángeles']);
        $this->assertDatabaseHas('companies', ['nombre' => 'Softlogic S.A.S.']);
    }

    public function test_seeding_twice_in_production_does_not_duplicate_anything(): void
    {
        $this->inProduction();

        $this->seedDatabase();
        $types = RequestType::count();
        $this->seedDatabase();

        $this->assertSame($types, RequestType::count());
        $this->assertSame(0, User::count());
    }
}
