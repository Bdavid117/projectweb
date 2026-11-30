<?php

namespace Tests\Feature;

use Dotenv\Dotenv;
use Tests\TestCase;

/**
 * Los valores por defecto de producción de la configuración, probados con el archivo REAL evaluado bajo cada entorno (no leyendo su
 * texto): una variable ausente, vacía, `true` o `false`.
 */
class ProductionConfigTest extends TestCase
{
    /** Evalúa un archivo de config/ con las variables de entorno indicadas (null = sin definir) y lo restaura al terminar. */
    private function config(string $file, array $env): array
    {
        $keys = array_unique([...array_keys($env), 'APP_ENV']);
        $saved = [];
        foreach ($keys as $key) {
            $saved[$key] = [$_ENV[$key] ?? null, $_SERVER[$key] ?? null];
        }

        try {
            foreach ($env + ['APP_ENV' => 'local'] as $key => $value) {
                unset($_ENV[$key], $_SERVER[$key]);
                if ($value !== null) {
                    $_ENV[$key] = $_SERVER[$key] = $value;
                }
            }

            return require config_path($file);
        } finally {
            foreach ($saved as $key => [$envValue, $serverValue]) {
                $envValue === null ? $this->forget($_ENV, $key) : $_ENV[$key] = $envValue;
                $serverValue === null ? $this->forget($_SERVER, $key) : $_SERVER[$key] = $serverValue;
            }
        }
    }

    private function forget(array &$bag, string $key): void
    {
        unset($bag[$key]);
    }

    public function test_the_session_cookie_is_secure_in_production_unless_explicitly_turned_off(): void
    {
        $this->assertTrue($this->config('session.php', ['APP_ENV' => 'production'])['secure']);
        $this->assertTrue($this->config('session.php', ['APP_ENV' => 'production', 'SESSION_SECURE_COOKIE' => ''])['secure'], 'Vacía = sin definir.');
        $this->assertTrue($this->config('session.php', ['APP_ENV' => 'production', 'SESSION_SECURE_COOKIE' => 'true'])['secure']);
        $this->assertFalse($this->config('session.php', ['APP_ENV' => 'production', 'SESSION_SECURE_COOKIE' => 'false'])['secure']);
    }

    public function test_the_session_cookie_is_not_forced_secure_locally_so_http_development_keeps_working(): void
    {
        $this->assertFalse($this->config('session.php', ['APP_ENV' => 'local'])['secure']);
        $this->assertTrue($this->config('session.php', ['APP_ENV' => 'local', 'SESSION_SECURE_COOKIE' => 'true'])['secure']);
    }

    public function test_https_is_forced_in_production_unless_explicitly_turned_off_even_with_an_empty_variable(): void
    {
        $this->assertTrue($this->config('app.php', ['APP_ENV' => 'production'])['force_https']);
        $this->assertTrue($this->config('app.php', ['APP_ENV' => 'production', 'FORCE_HTTPS' => ''])['force_https']);
        $this->assertFalse($this->config('app.php', ['APP_ENV' => 'production', 'FORCE_HTTPS' => 'false'])['force_https']);
        $this->assertFalse($this->config('app.php', ['APP_ENV' => 'local'])['force_https']);
        $this->assertTrue($this->config('app.php', ['APP_ENV' => 'local', 'FORCE_HTTPS' => 'true'])['force_https']);
    }

    public function test_trusted_proxies_accept_a_star_or_a_comma_list_and_are_empty_by_default(): void
    {
        $this->assertNull($this->config('app.php', [])['trusted_proxies']);
        $this->assertNull($this->config('app.php', ['TRUSTED_PROXIES' => ''])['trusted_proxies']);
        $this->assertSame('*', $this->config('app.php', ['TRUSTED_PROXIES' => '*'])['trusted_proxies']);
        $this->assertSame(['10.0.0.1', '10.0.0.2'], $this->config('app.php', ['TRUSTED_PROXIES' => '10.0.0.1, 10.0.0.2'])['trusted_proxies']);
    }

    public function test_the_example_env_is_a_valid_dotenv_file_without_repeated_keys(): void
    {
        $text = file_get_contents(base_path('.env.example'));

        // El mismo lector que usa Laravel al arrancar: una línea inválida rompe TODOS los comandos tras `cp .env.example .env`.
        $values = Dotenv::parse($text);
        $this->assertArrayHasKey('APP_KEY', $values);
        $this->assertArrayHasKey('INSTITUTIONAL_API_URL', $values);

        preg_match_all('/^([A-Z][A-Z0-9_]*)=/m', $text, $found);
        $repeated = array_keys(array_filter(array_count_values($found[1]), fn ($count) => $count > 1));
        $this->assertSame([], $repeated, 'Claves repetidas en .env.example: '.implode(', ', $repeated));
    }

    public function test_the_example_env_does_not_leave_the_production_switches_empty_and_active(): void
    {
        $example = file_get_contents(base_path('.env.example'));
        $this->assertMatchesRegularExpression('/^#FORCE_HTTPS=/m', $example);
        $this->assertDoesNotMatchRegularExpression('/^FORCE_HTTPS=/m', $example, 'Una variable vacía activa en el ejemplo anula el valor por defecto.');
        $this->assertDoesNotMatchRegularExpression('/^SESSION_SECURE_COOKIE=\s*$/m', $example);
    }
}
