<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** #46: recuperación de contraseña con enlace de un solo uso. */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_login_links_to_the_recovery_screen(): void
    {
        $this->get('/login')->assertSee(route('password.request'), false);
        $this->get('/olvide-contrasena')->assertOk()->assertSee('Recuperar contraseña');
    }

    public function test_an_active_account_receives_the_link_and_the_answer_is_generic(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'ana@unal.edu.co']);

        $this->from('/olvide-contrasena')->post('/olvide-contrasena', ['email' => ' ANA@unal.edu.co '])
            ->assertRedirect('/olvide-contrasena')
            ->assertSessionHas('status', \App\Http\Controllers\PasswordResetController::GENERIC_STATUS);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function ($notification) use ($user) {
            $mail = $notification->toMail($user);

            return str_contains($mail->subject, 'Restablecer contraseña') && str_contains($mail->actionUrl, '/restablecer-contrasena/');
        });
    }

    public function test_unknown_and_inactive_accounts_get_the_same_answer_without_mail(): void
    {
        Notification::fake();
        $inactive = User::factory()->create(['email' => 'inactiva@unal.edu.co', 'active' => false]);

        foreach (['nadie@unal.edu.co', 'inactiva@unal.edu.co'] as $email) {
            $this->from('/olvide-contrasena')->post('/olvide-contrasena', ['email' => $email])
                ->assertSessionHas('status', \App\Http\Controllers\PasswordResetController::GENERIC_STATUS);
        }

        Notification::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $inactive->email]);
    }

    public function test_the_password_is_reset_with_a_valid_token_only_once(): void
    {
        $user = User::factory()->create(['email' => 'ana@unal.edu.co']);
        $token = Password::broker()->createToken($user);

        $this->get("/restablecer-contrasena/{$token}?email=ana@unal.edu.co")->assertOk()->assertSee('Crear una contraseña nueva');

        $this->post('/restablecer-contrasena', [
            'token' => $token, 'email' => 'ana@unal.edu.co', 'password' => 'NuevaClave1', 'password_confirmation' => 'NuevaClave1',
        ])->assertRedirect(route('login.show'))->assertSessionHas('status');

        $this->assertTrue(Hash::check('NuevaClave1', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', ['accion' => 'auth.contrasena_restablecida', 'auditable_id' => $user->id]);

        // El mismo enlace ya no sirve.
        $this->from("/restablecer-contrasena/{$token}")->post('/restablecer-contrasena', [
            'token' => $token, 'email' => 'ana@unal.edu.co', 'password' => 'OtraClave2', 'password_confirmation' => 'OtraClave2',
        ])->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('NuevaClave1', $user->fresh()->password));

        $this->post('/login', ['email' => 'ana@unal.edu.co', 'password' => 'NuevaClave1'])->assertRedirect(route('panel.index'));
    }

    public function test_an_expired_token_is_rejected(): void
    {
        $user = User::factory()->create(['email' => 'ana@unal.edu.co']);
        $token = Password::broker()->createToken($user);

        $this->travel(config('auth.passwords.users.expire') + 1)->minutes();

        $this->post('/restablecer-contrasena', [
            'token' => $token, 'email' => 'ana@unal.edu.co', 'password' => 'NuevaClave1', 'password_confirmation' => 'NuevaClave1',
        ])->assertSessionHasErrors('email');
        $this->assertFalse(Hash::check('NuevaClave1', $user->fresh()->password));
    }

    public function test_the_new_password_follows_the_rules(): void
    {
        $user = User::factory()->create(['email' => 'ana@unal.edu.co']);
        $token = Password::broker()->createToken($user);

        $this->post('/restablecer-contrasena', [
            'token' => $token, 'email' => 'ana@unal.edu.co', 'password' => 'corta', 'password_confirmation' => 'otra',
        ])->assertSessionHasErrors('password');
    }

    public function test_requests_are_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/olvide-contrasena', ['email' => 'nadie@unal.edu.co']);
        }

        $this->post('/olvide-contrasena', ['email' => 'nadie@unal.edu.co'])->assertStatus(429);
    }
}
