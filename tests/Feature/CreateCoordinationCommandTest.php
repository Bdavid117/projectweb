<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** La primera cuenta de una instalación nueva: en producción no se siembra la demostración, así que nadie podría entrar sin este comando. */
class CreateCoordinationCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_an_active_coordination_account_whose_password_works_and_is_hashed(): void
    {
        $this->artisan('coordinacion:crear', ['correo' => 'Coordinacion.Nueva@unal.edu.co', '--nombre' => 'Laura Gómez Pardo', '--password' => 'una-clave-segura'])
            ->expectsOutputToContain('Cuenta de Coordinación creada')
            ->assertExitCode(0);

        $user = User::where('email', 'coordinacion.nueva@unal.edu.co')->firstOrFail();
        $this->assertSame(Role::Coordinacion, $user->role);
        $this->assertTrue($user->active);
        $this->assertSame('Laura Gómez Pardo', $user->name);
        $this->assertTrue(Hash::check('una-clave-segura', $user->password));
        $this->assertNotSame('una-clave-segura', $user->password);

        $this->post('/login', ['email' => 'coordinacion.nueva@unal.edu.co', 'password' => 'una-clave-segura'])->assertRedirect('/panel');
    }

    public function test_the_trail_records_the_creation_without_any_password(): void
    {
        $this->artisan('coordinacion:crear', ['correo' => 'a@unal.edu.co', '--nombre' => 'Ana Ruiz', '--password' => 'una-clave-segura'])->assertExitCode(0);

        $log = AuditLog::where('accion', 'usuario_creado')->firstOrFail();
        $this->assertNull($log->user_id, 'La crea el sistema desde la consola, no una persona con sesión.');
        $this->assertSame('coordinacion', $log->valores_nuevos['role']);
        $this->assertStringNotContainsString('una-clave-segura', json_encode(AuditLog::all()->toArray()));
        $this->assertArrayNotHasKey('password', $log->valores_nuevos);
    }

    public function test_without_a_password_option_it_asks_for_it_twice_without_echoing_it(): void
    {
        $this->artisan('coordinacion:crear', ['correo' => 'a@unal.edu.co', '--nombre' => 'Ana Ruiz'])
            ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'una-clave-segura')
            ->expectsQuestion('Confirme la contraseña', 'una-clave-segura')
            ->assertExitCode(0);

        $this->assertTrue(Hash::check('una-clave-segura', User::firstOrFail()->password));
    }

    public function test_a_mismatched_confirmation_creates_nothing(): void
    {
        $this->artisan('coordinacion:crear', ['correo' => 'a@unal.edu.co', '--nombre' => 'Ana Ruiz'])
            ->expectsQuestion('Contraseña (mínimo 8 caracteres)', 'una-clave-segura')
            ->expectsQuestion('Confirme la contraseña', 'otra-distinta-1')
            ->expectsOutputToContain('no coinciden')
            ->assertExitCode(1);

        $this->assertSame(0, User::count());
    }

    public function test_it_can_generate_a_password_and_shows_it_once(): void
    {
        $this->artisan('coordinacion:crear', ['correo' => 'a@unal.edu.co', '--nombre' => 'Ana Ruiz', '--generar' => true])
            ->expectsOutputToContain('Contraseña generada')
            ->assertExitCode(0);

        $this->assertSame(1, User::count());
        $this->assertTrue(User::firstOrFail()->active);
    }

    public function test_it_refuses_bad_input_and_creates_nothing(): void
    {
        User::factory()->create(['email' => 'repetido@unal.edu.co']);
        $before = User::count();

        $this->artisan('coordinacion:crear', ['correo' => 'no-es-un-correo', '--nombre' => 'Ana', '--password' => 'una-clave-segura'])->expectsOutputToContain('correo válido')->assertExitCode(1);
        $this->artisan('coordinacion:crear', ['correo' => 'repetido@unal.edu.co', '--nombre' => 'Ana', '--password' => 'una-clave-segura'])->expectsOutputToContain('Ya existe una cuenta')->assertExitCode(1);
        $this->artisan('coordinacion:crear', ['correo' => 'a@unal.edu.co', '--nombre' => 'Ana', '--password' => 'corta'])->expectsOutputToContain('al menos 8 caracteres')->assertExitCode(1);
        $this->artisan('coordinacion:crear', ['correo' => 'a@unal.edu.co', '--nombre' => '   ', '--password' => 'una-clave-segura'])->expectsOutputToContain('nombre')->assertExitCode(1);

        $this->assertSame($before, User::count());
    }

    public function test_non_interactively_it_fails_clearly_instead_of_hanging_when_a_password_is_missing(): void
    {
        $this->artisan('coordinacion:crear', ['correo' => 'a@unal.edu.co', '--nombre' => 'Ana Ruiz', '--no-interaction' => true])
            ->expectsOutputToContain('--password o --generar')
            ->assertExitCode(1);

        $this->assertSame(0, User::count());
    }
}
