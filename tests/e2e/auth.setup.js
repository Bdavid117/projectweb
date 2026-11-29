// Inicia sesión una sola vez por rol y guarda la sesión: /login tiene throttle:5,1 y cada test entrando por su cuenta da 429.
import { test as setup } from '@playwright/test';
import { SESSIONS, sessionFile } from './sessions.js';

// En serie y sin pedir el build (JS, CSS, fuentes): solo hace falta la cookie, y `php artisan serve` atiende una petición
// a la vez en Windows, así que varias sesiones cargando páginas completas en paralelo agotan el tiempo.
setup.describe.configure({ mode: 'serial' });

for (const [role, email] of Object.entries(SESSIONS)) {
    setup(`sesión de ${role}`, async ({ page }) => {
        await page.route('**/build/**', (route) => route.abort());
        await page.goto('/login', { waitUntil: 'commit' });
        await page.fill('#email', email);
        await page.fill('#password', 'password');
        await page.click('button[type=submit]', { noWaitAfter: true });
        await page.waitForURL('**/panel', { waitUntil: 'commit' });
        await page.context().storageState({ path: sessionFile(role) });
    });
}
