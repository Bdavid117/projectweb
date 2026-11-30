<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Student;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** RF-40 y RNF-07: la bitácora muestra qué cambió, quién lo hizo y cuándo, y permite ver el historial de un registro. */
class AuditLogScreenTest extends TestCase
{
    use RefreshDatabase;

    private function log(User $author, object $model, string $action, array $old = [], array $new = [], ?string $when = null): AuditLog
    {
        $entry = AuditLog::create([
            'user_id' => $author->id,
            'auditable_type' => $model->getMorphClass(),
            'auditable_id' => $model->getKey(),
            'accion' => $action,
            'valores_anteriores' => $old,
            'valores_nuevos' => $new,
            'ip' => '127.0.0.1',
        ]);

        if ($when) {
            $entry->forceFill(['created_at' => Carbon::parse($when)])->save();
        }

        return $entry;
    }

    public function test_it_lists_what_changed_who_did_it_and_when(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->signInSeeded(Role::Coordinacion);
        $student = Student::firstOrFail();
        $this->log($admin, $student, 'perfil.actualizado', ['telefono' => null, 'ciudad' => 'Pereira'], ['telefono' => '3001112233', 'ciudad' => 'Manizales'], '2026-11-20 10:30:00');

        $this->get('/admin/bitacora')->assertOk()
            ->assertSee('20/11/2026 10:30')
            ->assertSee($admin->name)
            ->assertSee('Estudiante #'.$student->id)
            ->assertSee('Perfil actualizado')
            ->assertSee('Teléfono')
            ->assertSee('3001112233')
            ->assertSee('Pereira')
            ->assertSee('Manizales');
    }

    public function test_user_management_actions_show_up_in_the_trail(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        $this->post('/admin/usuarios', ['name' => 'Marta Jiménez', 'email' => 'marta@unal.edu.co', 'role' => 'profesor', 'password' => 'clave-segura-1']);

        $this->get('/admin/bitacora')->assertOk()->assertSee('Usuario creado')->assertSee('marta@unal.edu.co')->assertDontSee('clave-segura-1');
    }

    public function test_it_filters_the_history_of_one_record(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->signInSeeded(Role::Coordinacion);
        $one = User::where('email', 'profesor@unal.edu.co')->firstOrFail();
        $two = User::where('email', 'profesor2@unal.edu.co')->firstOrFail();
        $this->log($admin, $one, 'usuario_actualizado', ['role' => 'profesor'], ['role' => 'coordinacion']);
        $this->log($admin, $two, 'usuario_actualizado', ['name' => 'Nombre viejo UNICO2'], ['name' => 'Nombre nuevo UNICO2']);

        $this->get('/admin/bitacora?tipo=usuario&registro='.$one->id)->assertOk()
            ->assertSee('Usuario #'.$one->id)
            ->assertDontSee('UNICO2');
        $this->get('/admin/bitacora?tipo=usuario&registro='.$two->id)->assertOk()->assertSee('UNICO2');
    }

    public function test_it_filters_by_record_type(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->signInSeeded(Role::Coordinacion);
        $this->log($admin, $admin, 'usuario_actualizado', [], ['name' => 'CAMBIO-DE-USUARIO']);
        $this->log($admin, Student::firstOrFail(), 'perfil.actualizado', [], ['ciudad' => 'CAMBIO-DE-ESTUDIANTE']);

        $this->get('/admin/bitacora?tipo=estudiante')->assertSee('CAMBIO-DE-ESTUDIANTE')->assertDontSee('CAMBIO-DE-USUARIO');
        $this->get('/admin/bitacora?tipo=usuario')->assertSee('CAMBIO-DE-USUARIO')->assertDontSee('CAMBIO-DE-ESTUDIANTE');
    }

    public function test_it_filters_by_author_and_by_date_range(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->signInSeeded(Role::Coordinacion);
        $other = User::where('email', 'profesor@unal.edu.co')->firstOrFail();
        $student = Student::firstOrFail();
        $this->log($admin, $student, 'perfil.actualizado', [], ['ciudad' => 'DE-ADMIN'], '2026-11-10 09:00:00');
        $this->log($other, $student, 'perfil.actualizado', [], ['ciudad' => 'DE-OTRO'], '2026-11-25 09:00:00');

        $this->get('/admin/bitacora?autor='.$other->id)->assertSee('DE-OTRO')->assertDontSee('DE-ADMIN');
        $this->get('/admin/bitacora?desde=2026-11-20')->assertSee('DE-OTRO')->assertDontSee('DE-ADMIN');
        $this->get('/admin/bitacora?hasta=2026-11-15')->assertSee('DE-ADMIN')->assertDontSee('DE-OTRO');
        $this->get('/admin/bitacora?desde=2026-11-10&hasta=2026-11-10')->assertSee('DE-ADMIN')->assertDontSee('DE-OTRO');
    }

    public function test_values_are_escaped_and_long_values_are_cut(): void
    {
        $this->seed(DatabaseSeeder::class);
        $admin = $this->signInSeeded(Role::Coordinacion);
        $this->log($admin, Student::firstOrFail(), 'perfil.actualizado', [], ['ciudad' => '<script>alert(1)</script>', 'direccion' => str_repeat('x', 400)]);

        $response = $this->get('/admin/bitacora')->assertOk();
        $response->assertDontSee('<script>alert(1)</script>', false)->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
        $response->assertDontSee(str_repeat('x', 400));
    }

    public function test_the_request_state_trail_is_still_available(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/bitacora?origen=solicitudes')->assertOk()->assertSee('Solicitud #');
    }

    public function test_odd_filters_do_not_break_the_screen(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);

        $this->get('/admin/bitacora?tipo[]=x&registro[]=1&autor[]=2&desde[]=a&hasta[]=b&origen[]=c')->assertOk();
        $this->get('/admin/bitacora?tipo=inexistente&registro=-3&autor=abc&desde=ayer&hasta=31-31-2026')->assertOk();
        $this->get('/admin/bitacora?registro=99999999999999999999999')->assertOk();
    }

    public function test_an_empty_trail_says_so(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        AuditLog::query()->delete();

        $this->get('/admin/bitacora')->assertOk()->assertSee('Aún no hay cambios registrados');
    }

    public function test_the_user_form_links_to_that_account_history(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->signInSeeded(Role::Coordinacion);
        $target = User::where('email', 'profesor@unal.edu.co')->firstOrFail();

        $this->get("/admin/usuarios/{$target->id}/editar")->assertOk()
            ->assertSee('Ver historial de cambios')
            ->assertSee('/admin/bitacora?tipo=usuario&amp;registro='.$target->id, false);
    }
}
