// Íconos animados (@animated-color-icons/lucide-wc 1.0.0 + la reparación de resources/js/icons.js).
// AnimatedIconsTest solo verifica que estén registrados; aquí se comprueba en el navegador que se pintan y se animan.
import { expect, test } from '@playwright/test';

const BELL = 'button[aria-label="Notificaciones"]';

/** Íconos visibles que no se pintan: sin <svg>, con trazos que no son SVG, con <title> o sin tamaño. */
function unpaintedIcons(page) {
    return page.evaluate(() => {
        const SVG = 'http://www.w3.org/2000/svg';

        return [...document.querySelectorAll('[data-animated-icon]')]
            .filter((icon) => icon.getBoundingClientRect().width > 0)
            .filter((icon) => {
                const svg = icon.shadowRoot?.querySelector('svg');
                if (!svg || svg.querySelector('title')) return true;
                const shapes = [...svg.children];
                if (shapes.length === 0 || shapes.some((shape) => shape.namespaceURI !== SVG)) return true;

                return shapes.reduce((size, shape) => size + shape.getBBox().width + shape.getBBox().height, 0) === 0;
            })
            .map((icon) => icon.localName);
    });
}

function bellState(page) {
    return page.evaluate((selector) => {
        const icon = document.querySelector(`${selector} [data-animated-icon]`);
        const running = icon.shadowRoot.getAnimations().filter((animation) => animation.playState === 'running');

        return { playing: icon.hasAttribute('playing'), running: running.length };
    }, BELL);
}

test.describe('íconos animados', () => {
    // La sesión de Coordinación viene del proyecto `setup` (auth.setup.js).
    test.beforeEach(async ({ page }) => {
        await page.goto('/panel');
    });

    test('se pintan como SVG en las pantallas principales', async ({ page }) => {
        for (const url of ['/panel', '/estudiantes', '/solicitudes', '/practicas/1', '/trabajos-de-grado/1']) {
            await page.goto(url);
            const visible = await page.locator('[data-animated-icon]:visible').count();
            expect(visible, `${url} sin íconos visibles`).toBeGreaterThan(0);
            expect(await unpaintedIcons(page), url).toEqual([]);
        }
    });

    test('se animan al pasar el puntero o el foco por su control, y se detienen al salir', async ({ page }) => {
        await page.mouse.move(5, 500);
        expect(await bellState(page)).toEqual({ playing: false, running: 0 });

        await page.hover(BELL);
        await expect.poll(() => bellState(page)).toMatchObject({ playing: true });
        expect((await bellState(page)).running).toBeGreaterThan(0);

        await page.mouse.move(5, 500);
        await expect.poll(() => bellState(page)).toEqual({ playing: false, running: 0 });

        await page.focus(BELL);
        await expect.poll(() => bellState(page)).toMatchObject({ playing: true });
    });

    test('no se animan con «reducir movimiento», ni siquiera con el puntero sobre el propio ícono', async ({ page }) => {
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.reload();

        // El centro del botón cae sobre el ícono: así se prueba también su :hover interno, no solo el atributo `playing`.
        await page.hover(BELL);
        await page.waitForTimeout(200);
        expect(await bellState(page)).toEqual({ playing: false, running: 0 });
    });

    test('la CSP no bloquea nada de la página', async ({ page }) => {
        const violations = [];
        page.on('console', (message) => {
            if (/Content Security Policy|Content-Security-Policy/i.test(message.text())) violations.push(message.text());
        });

        await page.goto('/panel');
        await page.hover(BELL);
        await page.waitForTimeout(200);
        expect(violations).toEqual([]);
    });
});
