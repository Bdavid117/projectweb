<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

/** RF-04: recuperar la contraseña con un enlace enviado por correo, de un solo uso y que caduca a los 60 minutos. */
class PasswordRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private const GENERIC = 'Si el correo está registrado, le enviamos un enlace para restablecer su contraseña.';

    private function user(): User
    {
        return User::where('email', 'profesor@unal.edu.co')->firstOrFail();
    }

    private function resetPayload(string $token, string $email, array $overrides = []): array
    {
        return $overrides + ['token' => $token, 'email' => $email, 'password' => 'nueva-clave-segura', 'password_confirmation' => 'nueva-clave-segura'];
    }

    public function test_the_login_links_to_the_recovery_form_and_the_form_opens_for_guests(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->get('/login')->assertOk()->assertSee('/olvide-mi-contrasena', false)->assertSee('¿Olvidó su contraseña?');
        $this->get('/olvide-mi-contrasena')->assertOk()->assertSee('Recuperar contraseña')->assertSee('Correo institucional');
    }

    public function test_a_signed_in_user_is_sent_to_their_panel(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->actingAs($this->user());

        $this->get('/olvide-mi-contrasena')->assertRedirect('/panel');
    }

    public function test_a_registered_email_receives_the_link_and_the_answer_is_generic(): void
    {
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $user = $this->user();

        $this->post('/olvide-mi-contrasena', ['email' => 'PROFESOR@unal.edu.co '])
            ->assertRedirect('/olvide-mi-contrasena')
            ->assertSessionHas('status', self::GENERIC);

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
            $mail = $notification->toMail($user);

            return str_contains($mail->actionUrl, '/restablecer-contrasena/')
                && str_contains($mail->actionUrl, urlencode($user->email))
                && str_contains(implode(' ', $mail->outroLines), '60 minutos')
                && str_contains(implode(' ', $mail->outroLines), 'una vez');
        });
        $this->assertTrue(AuditLog::where('accion', 'contrasena_recuperacion_solicitada')->where('auditable_id', $user->id)->exists());
    }

    /** Quien envía la petición controla `Host` (y `X-Forwarded-Host` tras un proxy): el enlace con el token jamás puede salir de ahí. */
    public function test_the_reset_link_is_built_from_app_url_never_from_the_request_host(): void
    {
        $this->seed(DatabaseSeeder::class);
        config(['app.url' => 'https://trayectoria.example']);
        Notification::fake();
        $user = $this->user();

        $this->post('http://evil.example/olvide-mi-contrasena', ['email' => $user->email])->assertRedirect();

        Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, 'https://trayectoria.example/restablecer-contrasena/')
                && ! str_contains($url, 'evil.example')
                && str_contains($url, urlencode($user->email));
        });
    }

    /** Un correo inexistente respondía en ~20 ms y uno real en ~210 ms (el hash del token): el tiempo delataba qué cuentas existen. */
    public function test_the_answer_takes_the_same_minimum_time_whether_the_account_exists_or_not(): void
    {
        $this->seed(DatabaseSeeder::class);
        config(['program.recovery_min_ms' => 300]);
        Notification::fake();

        foreach (['nadie@unal.edu.co', $this->user()->email] as $email) {
            $start = hrtime(true);
            $this->post('/olvide-mi-contrasena', ['email' => $email])->assertRedirect('/olvide-mi-contrasena');

            $this->assertGreaterThanOrEqual(290, (hrtime(true) - $start) / 1e6, "{$email}: respondió más rápido que el mínimo.");
        }
    }

    public function test_the_mail_is_sent_when_the_app_finishes_answering_not_while_it_answers(): void
    {
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $user = $this->user();

        $user->sendPasswordResetNotification('un-token');

        Notification::assertNothingSent(); // la respuesta no espera al servidor de correo (su tardanza delataría qué cuentas existen)
        $this->app->terminate();
        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_an_unknown_or_inactive_email_gets_the_same_answer_and_no_mail(): void
    {
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $inactive = $this->user();
        $inactive->forceFill(['active' => false])->save();

        $this->post('/olvide-mi-contrasena', ['email' => 'nadie@unal.edu.co'])->assertRedirect('/olvide-mi-contrasena')->assertSessionHas('status', self::GENERIC);
        $this->post('/olvide-mi-contrasena', ['email' => $inactive->email])->assertRedirect('/olvide-mi-contrasena')->assertSessionHas('status', self::GENERIC);

        Notification::assertNothingSent();
        $this->assertSame(0, AuditLog::where('accion', 'contrasena_recuperacion_solicitada')->count());
    }

    public function test_the_email_must_look_like_one_and_odd_input_does_not_break_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        Notification::fake();

        $this->from('/olvide-mi-contrasena')->post('/olvide-mi-contrasena', ['email' => ''])->assertSessionHasErrors(['email' => 'Escriba su correo institucional.']);
        $this->from('/olvide-mi-contrasena')->post('/olvide-mi-contrasena', ['email' => 'no-es-correo'])->assertSessionHasErrors(['email' => 'Escriba un correo válido, por ejemplo nombre@unal.edu.co.']);
        $this->from('/olvide-mi-contrasena')->post('/olvide-mi-contrasena', ['email' => ['a@b.co']])->assertSessionHasErrors('email');

        Notification::assertNothingSent();
    }

    public function test_requests_are_rate_limited_per_address_and_per_account(): void
    {
        $this->seed(DatabaseSeeder::class);
        Notification::fake();
        $user = $this->user();

        // Un mismo usuario no recibe un segundo correo antes de 60 segundos, pero ve la misma respuesta.
        $this->post('/olvide-mi-contrasena', ['email' => $user->email])->assertSessionHas('status', self::GENERIC);
        $this->post('/olvide-mi-contrasena', ['email' => $user->email])->assertSessionHas('status', self::GENERIC);
        Notification::assertSentToTimes($user, ResetPasswordNotification::class, 1);

        for ($i = 0; $i < 3; $i++) {
            $this->post('/olvide-mi-contrasena', ['email' => "otro{$i}@unal.edu.co"]);
        }
        $this->post('/olvide-mi-contrasena', ['email' => 'otro9@unal.edu.co'])->assertStatus(429);
    }

    public function test_the_link_resets_the_password_once_and_the_user_can_log_in_with_it(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->user();
        $oldRemember = $user->remember_token;
        $token = Password::createToken($user);

        $this->get("/restablecer-contrasena/{$token}?email=".urlencode($user->email))->assertOk()->assertSee('Nueva contraseña')->assertSee($user->email);
        $this->post('/restablecer-contrasena', $this->resetPayload($token, $user->email))
            ->assertRedirect('/login')
            ->assertSessionHas('status', 'Su contraseña quedó restablecida. Ingrese con la nueva.');

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('nueva-clave-segura', $fresh->password));
        $this->assertFalse(Hash::check('password', $fresh->password));
        $this->assertNotSame($oldRemember, $fresh->remember_token);
        $this->assertTrue(AuditLog::where('accion', 'contrasena_restablecida')->where('user_id', $user->id)->exists());
        $this->assertStringNotContainsString('nueva-clave-segura', json_encode(AuditLog::all()->toArray()));

        $this->post('/login', ['email' => $user->email, 'password' => 'nueva-clave-segura'])->assertRedirect('/panel');
    }

    public function test_a_used_link_does_not_work_a_second_time(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->user();
        $token = Password::createToken($user);

        $this->post('/restablecer-contrasena', $this->resetPayload($token, $user->email))->assertRedirect('/login');
        $this->from("/restablecer-contrasena/{$token}")
            ->post('/restablecer-contrasena', $this->resetPayload($token, $user->email, ['password' => 'otra-clave-distinta', 'password_confirmation' => 'otra-clave-distinta']))
            ->assertSessionHasErrors(['email' => 'El enlace no es válido o ya caducó. Solicite uno nuevo.']);

        $this->assertTrue(Hash::check('nueva-clave-segura', $user->fresh()->password));
    }

    public function test_the_link_expires_after_sixty_minutes(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->user();
        $token = Password::createToken($user);

        Carbon::setTestNow(now()->addMinutes(61));
        $this->from('/x')->post('/restablecer-contrasena', $this->resetPayload($token, $user->email))
            ->assertSessionHasErrors(['email' => 'El enlace no es válido o ya caducó. Solicite uno nuevo.']);
        $this->assertTrue(Hash::check('password', $user->fresh()->password));

        Carbon::setTestNow();
        $token = Password::createToken($user);
        Carbon::setTestNow(now()->addMinutes(59));
        $this->post('/restablecer-contrasena', $this->resetPayload($token, $user->email))->assertRedirect('/login');
        Carbon::setTestNow();
    }

    public function test_a_wrong_token_or_another_email_is_rejected_without_revealing_which(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->user();
        $other = User::where('email', 'profesor2@unal.edu.co')->firstOrFail();
        $token = Password::createToken($user);

        $this->from('/x')->post('/restablecer-contrasena', $this->resetPayload('token-inventado', $user->email))
            ->assertSessionHasErrors(['email' => 'El enlace no es válido o ya caducó. Solicite uno nuevo.']);
        $this->from('/x')->post('/restablecer-contrasena', $this->resetPayload($token, $other->email))
            ->assertSessionHasErrors(['email' => 'El enlace no es válido o ya caducó. Solicite uno nuevo.']);
        $this->from('/x')->post('/restablecer-contrasena', $this->resetPayload($token, 'nadie@unal.edu.co'))
            ->assertSessionHasErrors(['email' => 'El enlace no es válido o ya caducó. Solicite uno nuevo.']);

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
        $this->assertTrue(Hash::check('password', $other->fresh()->password));
    }

    public function test_the_new_password_is_validated_and_a_failed_attempt_keeps_the_link_alive(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->user();
        $token = Password::createToken($user);

        $this->from('/x')->post('/restablecer-contrasena', $this->resetPayload($token, $user->email, ['password' => 'corta', 'password_confirmation' => 'corta']))
            ->assertSessionHasErrors(['password' => 'La contraseña debe tener al menos 8 caracteres.']);
        $this->from('/x')->post('/restablecer-contrasena', $this->resetPayload($token, $user->email, ['password_confirmation' => 'distinta-clave']))
            ->assertSessionHasErrors(['password' => 'Las contraseñas no coinciden.']);
        $this->from('/x')->post('/restablecer-contrasena', ['token' => $token, 'email' => $user->email])
            ->assertSessionHasErrors('password');
        $this->from('/x')->post('/restablecer-contrasena', $this->resetPayload($token, $user->email, ['password' => ['a'], 'token' => ['b']]))
            ->assertSessionHasErrors();

        $this->post('/restablecer-contrasena', $this->resetPayload($token, $user->email))->assertRedirect('/login');
    }

    public function test_an_inactive_account_cannot_reset_its_way_back_in(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->user();
        $token = Password::createToken($user);
        $user->forceFill(['active' => false])->save();

        $this->from('/x')->post('/restablecer-contrasena', $this->resetPayload($token, $user->email))
            ->assertSessionHasErrors(['email' => 'El enlace no es válido o ya caducó. Solicite uno nuevo.']);
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    }

    public function test_the_mail_is_in_spanish(): void
    {
        $this->seed(DatabaseSeeder::class);
        $user = $this->user();
        $mail = (new ResetPasswordNotification('abc'))->toMail($user);

        $this->assertSame('Restablezca su contraseña · Trayectoria Estudiantil', $mail->subject);
        $this->assertSame('Restablecer contraseña', $mail->actionText);
        $this->assertStringContainsString('/restablecer-contrasena/abc', $mail->actionUrl);

        $html = (string) $mail->render();
        $this->assertStringContainsString('Todos los derechos reservados', $html);
        $this->assertStringNotContainsString('All rights reserved', $html);
        $this->assertStringNotContainsString('trouble clicking', $html);
    }
}
