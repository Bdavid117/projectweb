<?php

namespace Tests\Feature;

use App\Enums\Role;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite as FoundationVite;
use Illuminate\Support\Facades\Facade;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    private function assertSecurityHeaders(TestResponse $response): void
    {
        $response->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Cross-Origin-Opener-Policy', 'same-origin');

        $this->assertStringContainsString('camera=()', $response->headers->get('Permissions-Policy'));

        $csp = $response->headers->get('Content-Security-Policy');
        foreach (["default-src 'self'", "object-src 'none'", "frame-ancestors 'none'", "base-uri 'self'", "form-action 'self'"] as $directive) {
            $this->assertStringContainsString($directive, $csp);
        }
        // Sin 'unsafe-inline' en scripts: el script del tema entra por nonce.
        $this->assertDoesNotMatchRegularExpression("/script-src[^;]*'unsafe-inline'/", $csp);
    }

    public function test_guest_pages_app_pages_and_error_pages_send_the_headers(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertSecurityHeaders($this->get('/login')->assertOk());
        $this->assertSecurityHeaders($this->get('/ruta-que-no-existe')->assertNotFound());

        $this->signInSeeded(Role::Coordinacion);
        $this->assertSecurityHeaders($this->get('/panel')->assertOk());
        $this->assertSecurityHeaders($this->get('/admin/usuarios')->assertOk());
    }

    public function test_the_inline_theme_script_carries_the_nonce_of_the_policy(): void
    {
        $response = $this->get('/login')->assertOk();

        preg_match("/'nonce-([^']+)'/", $response->headers->get('Content-Security-Policy'), $match);
        $this->assertNotEmpty($match[1] ?? null);
        $response->assertSee('<script nonce="'.$match[1].'">', false);

        // Un nonce por petición.
        $other = $this->get('/login')->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString($match[1], $other);
    }

    public function test_hsts_is_only_sent_over_https(): void
    {
        $this->get('/login')->assertHeaderMissing('Strict-Transport-Security');
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }

    public function test_the_vite_dev_server_is_allowed_only_while_it_runs(): void
    {
        $this->assertStringNotContainsString('5173', $this->get('/login')->headers->get('Content-Security-Policy'));

        $hot = tempnam(sys_get_temp_dir(), 'hot');
        file_put_contents($hot, 'http://[::1]:5173');
        // El Vite falso de TestCase (withoutVite) ignora useHotFile: aquí hace falta uno real, que con `hot` no lee el manifiesto.
        Facade::clearResolvedInstance(FoundationVite::class);
        $this->app->instance(FoundationVite::class, (new FoundationVite)->useHotFile($hot));

        try {
            $csp = $this->get('/login')->headers->get('Content-Security-Policy');
            $this->assertMatchesRegularExpression('#script-src [^;]*http://\[::1\]:5173#', $csp);
            $this->assertMatchesRegularExpression('#connect-src [^;]*ws://\[::1\]:5173#', $csp);
        } finally {
            @unlink($hot);
        }
    }
}
