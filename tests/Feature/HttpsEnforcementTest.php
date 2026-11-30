<?php

namespace Tests\Feature;

use App\Support\Env;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** RNF-02: toda comunicación en producción va por HTTPS; el sitio redirige las peticiones HTTP a HTTPS. */
class HttpsEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_does_not_redirect_by_default_so_local_development_keeps_working(): void
    {
        $this->assertFalse(config('app.force_https'));

        $this->get('http://localhost/login')->assertOk();
    }

    public function test_when_enabled_a_plain_get_is_redirected_permanently_to_the_same_address_over_https(): void
    {
        config(['app.force_https' => true]);

        $this->get('http://localhost/login?ruta=a%20b')->assertStatus(301)->assertRedirect('https://localhost/login?ruta=a%20b');
        $this->get('http://localhost/olvide-mi-contrasena')->assertRedirect('https://localhost/olvide-mi-contrasena');
    }

    public function test_a_post_is_redirected_keeping_its_method(): void
    {
        config(['app.force_https' => true]);

        $this->post('http://localhost/login', ['email' => 'x@unal.edu.co', 'password' => 'x'])->assertStatus(308)->assertRedirect('https://localhost/login');
    }

    public function test_a_request_that_is_already_secure_is_served_and_carries_hsts(): void
    {
        $this->seed(DatabaseSeeder::class);
        config(['app.force_https' => true]);

        $response = $this->get('https://localhost/login')->assertOk();

        $this->assertStringContainsString('max-age=31536000', $response->headers->get('Strict-Transport-Security'));
    }

    public function test_a_forwarded_https_request_is_secure_only_when_the_proxy_is_trusted(): void
    {
        config(['app.force_https' => true]);

        // Sin proxy declarado la cabecera es falsificable y se ignora: se redirige.
        $this->get('http://localhost/login', ['X-Forwarded-Proto' => 'https'])->assertRedirect('https://localhost/login');

        config(['app.trusted_proxies' => '*']);
        $this->get('http://localhost/login', ['X-Forwarded-Proto' => 'https'])->assertOk();
    }

    public function test_the_host_in_the_redirect_cannot_be_hijacked_by_a_forged_header(): void
    {
        config(['app.force_https' => true]);

        $this->get('http://localhost/login', ['Host' => 'evil.example'])->assertRedirect('https://localhost/login');
    }

    /** @return iterable<string, array{0: ?string, 1: bool, 2: bool}> valor de la variable, valor por defecto y resultado esperado */
    public static function flagCases(): iterable
    {
        yield 'ausente y por defecto encendido (producción)' => [null, true, true];
        yield 'ausente y por defecto apagado (local)' => [null, false, false];
        yield 'VACÍA tal como queda al copiar .env.example, en producción' => ['', true, true];
        yield 'vacía en local' => ['', false, false];
        yield 'false explícito aunque el defecto sea encendido' => ['false', true, false];
        yield '0 explícito' => ['0', true, false];
        yield 'true explícito aunque el defecto sea apagado' => ['true', false, true];
        yield '1 explícito' => ['1', false, true];
    }

    #[DataProvider('flagCases')]
    public function test_the_env_flag_treats_an_empty_variable_as_not_set(?string $value, bool $default, bool $expected): void
    {
        $key = 'APP_TEST_FLAG';
        $previous = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null];

        try {
            unset($_ENV[$key], $_SERVER[$key]);
            if ($value !== null) {
                $_ENV[$key] = $_SERVER[$key] = $value;
            }

            $this->assertSame($expected, Env::flag($key, $default));
        } finally {
            [$env, $server] = $previous;
            $env === null ? Arr::forget($_ENV, $key) : $_ENV[$key] = $env;
            $server === null ? Arr::forget($_SERVER, $key) : $_SERVER[$key] = $server;
        }
    }
}
