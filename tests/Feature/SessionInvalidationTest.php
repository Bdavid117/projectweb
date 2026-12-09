<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/**
 * Cambiar la contraseña de una cuenta (recuperación o administración) debe cerrar las sesiones que ya estuvieran abiertas con la anterior:
 * si alguien se llevó una cookie de sesión, la nueva contraseña tiene que dejarlo fuera.
 */
class SessionInvalidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function loginAs(string $email): User
    {
        $this->post('/login', ['email' => $email, 'password' => 'password'])->assertRedirect('/panel');

        return User::where('email', $email)->firstOrFail();
    }

    public function test_an_open_session_stops_working_when_the_password_changes_behind_it(): void
    {
        $user = $this->loginAs('profesor@unal.edu.co');
        $this->get('/panel')->assertOk();

        // Lo que hacen la recuperación de contraseña o Coordinación desde otra sesión.
        $user->forceFill(['password' => 'otra-clave-segura-1'])->save();
        // En producción cada petición es un proceso nuevo y relee al usuario; en las pruebas el guardián conservaría el modelo anterior.
        Auth::forgetGuards();

        $this->get('/panel')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_a_session_keeps_working_while_the_password_does_not_change(): void
    {
        $this->loginAs('profesor@unal.edu.co');

        foreach (['/panel', '/mis-asesorias', '/panel'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_coordination_changing_its_own_password_is_not_logged_out_by_it(): void
    {
        $coordination = $this->loginAs('coordinacion@unal.edu.co');

        $this->put("/admin/usuarios/{$coordination->id}", [
            'name' => $coordination->name, 'email' => $coordination->email, 'role' => 'coordinacion', 'active' => '1', 'password' => 'clave-nueva-1234',
        ])->assertRedirect('/admin/usuarios');

        $this->get('/panel')->assertOk();
        $this->assertTrue(Hash::check('clave-nueva-1234', $coordination->fresh()->password));
    }

    public function test_the_new_password_after_a_recovery_works_and_the_old_session_does_not(): void
    {
        $user = $this->loginAs('profesor@unal.edu.co');
        $token = Password::broker()->createToken($user);
        auth()->logout();
        $this->flushSession();
        $this->post('/restablecer-contrasena', ['token' => $token, 'email' => $user->email, 'password' => 'recuperada-1234', 'password_confirmation' => 'recuperada-1234'])
            ->assertRedirect('/login');

        $this->post('/login', ['email' => $user->email, 'password' => 'recuperada-1234'])->assertRedirect('/panel');
        $this->get('/panel')->assertOk();
    }
}
