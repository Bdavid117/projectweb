// Inicia sesión una sola vez y guarda la sesión: /login tiene throttle:5,1 y cada test entrando por su cuenta da 429.
import { test as setup } from '@playwright/test';

export const COORDINATION = 'playwright/.auth/coordinacion.json';

setup('sesión de Coordinación', async ({ page }) => {
    await page.goto('/login');
    await page.fill('#email', 'coordinacion@unal.edu.co');
    await page.fill('#password', 'password');
    await page.click('button[type=submit]');
    await page.waitForURL('**/panel');
    await page.context().storageState({ path: COORDINATION });
});
