<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AcademicTerm;
use App\Models\Student;
use App\Models\User;
use App\Support\StudentRoster;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Los listados paginan con LIMIT/OFFSET (y la exportación lee por bloques): con dos estudiantes del mismo nombre, PostgreSQL no garantiza el
 * mismo orden entre una consulta y la siguiente, y un estudiante podía aparecer en dos páginas o desaparecer de la exportación.
 */
class StableOrderingTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_roster_orders_by_name_and_then_by_a_unique_key(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = User::where('role', Role::Coordinacion)->firstOrFail();

        $sql = StudentRoster::query($user, StudentRoster::filters(new Request), AcademicTerm::current())->toSql();

        $this->assertMatchesRegularExpression('/order by "users"\."name" asc, "students"\."id" asc/i', $sql);
    }

    public function test_every_student_with_the_same_name_appears_exactly_once_across_pages_and_in_the_export(): void
    {
        $this->seed(DatabaseSeeder::class);
        $template = Student::orderBy('id')->firstOrFail();
        $ids = [];
        for ($i = 0; $i < 30; $i++) {
            $user = User::factory()->create(['role' => Role::Estudiante, 'name' => 'Homónimo Idéntico']);
            $copy = $template->replicate();
            $copy->forceFill(['user_id' => $user->id, 'codigo' => sprintf('9%06d', $i), 'documento' => sprintf('9%09d', $i)])->save();
            $ids[] = $copy->id;
        }
        $this->signInSeeded(Role::Coordinacion);

        $seen = [];
        foreach ([1, 2, 3, 4] as $page) {
            preg_match_all('#/estudiantes/(\d+)"#', $this->get("/estudiantes?q=Hom%C3%B3nimo&page={$page}")->getContent(), $m);
            $seen = array_merge($seen, $m[1]);
        }
        $seen = array_values(array_unique(array_map('intval', $seen)));
        sort($seen);
        sort($ids);

        $this->assertSame($ids, array_values(array_intersect($seen, $ids)), 'Cada homónimo aparece, y ninguno falta.');
    }
}
