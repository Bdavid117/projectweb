// Pruebas E2E en navegadores reales (#29). Requieren la base de desarrollo sembrada (php artisan migrate:fresh --seed) y el
// build de Vite (npm run build). Si no hay un servidor en E2E_BASE_URL, se levanta `php artisan serve` en el puerto 8123.
import { defineConfig, devices } from '@playwright/test';

const baseURL = process.env.E2E_BASE_URL ?? 'http://127.0.0.1:8123';

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: true,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? 'github' : 'list',
    use: {
        baseURL,
        locale: 'es-CO',
        trace: 'retain-on-failure',
    },
    // Chromium, Firefox y WebKit: la animación por hover usa adoptedStyleSheets (Firefox 101+, Safari 16.4+).
    // WebKit en Windows/Linux se acerca a Safari, pero no lo reemplaza: la prueba definitiva es un Safari real.
    // La sesión la abre una vez el proyecto `setup` (auth.setup.js) y la reutilizan los demás.
    projects: [
        { name: 'setup', testMatch: /.*\.setup\.js/ },
        ...[
            ['chromium', devices['Desktop Chrome']],
            ['firefox', devices['Desktop Firefox']],
            ['webkit', devices['Desktop Safari']],
        ].map(([name, device]) => ({
            name,
            use: { ...device, storageState: 'playwright/.auth/coordinacion.json' /* por defecto; cada spec puede usar otra sesión */ },
            dependencies: ['setup'],
        })),
    ],
    webServer: {
        command: 'php artisan serve --port=8123',
        url: `${baseURL}/login`,
        reuseExistingServer: true,
        timeout: 60_000,
    },
});
