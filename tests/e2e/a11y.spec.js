// Auditoría automática de accesibilidad (WCAG 2.1 A y AA, contraste incluido) con axe-core sobre las pantallas nuevas,
// en tema claro y oscuro. No reemplaza una prueba con lector de pantalla: cubre lo que se puede verificar por reglas.
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { sessionFile } from './sessions.js';

// Ids de la base sembrada (php artisan migrate:fresh --seed): Juan es el estudiante 2; el 1 no tiene trabajo de grado.
const SCREENS = {
    coordinacion: [
        // La pantalla de inicio: el mapa de cohortes con su recorrido por los periodos.
        '/panel',
        '/estudiantes/2',
        '/practicas/1',
        '/trabajos-de-grado/1',
        '/estudiantes/1/practica/crear',
        '/estudiantes/1/trabajo-de-grado/crear',
        // Administración: usuarios y roles, bitácora, cargas desde Excel, sincronizaciones y catálogos.
        '/admin/usuarios',
        '/admin/usuarios/crear',
        '/admin/usuarios/1/editar',
        '/admin/bitacora',
        '/admin/cargas',
        '/admin/sincronizaciones',
        '/admin/catalogos',
        '/admin/catalogos/colegios/crear',
        '/admin/catalogos/colegios/1/editar',
        // Perfil de ingreso y perfil psicosocial y de salud (solo Coordinación).
        '/estudiantes/2/perfil-ingreso',
        '/estudiantes/2/perfil-salud',
    ],
    asesor: ['/mis-practicas', '/practicas/1'],
    directora: ['/mis-trabajos-de-grado', '/trabajos-de-grado/1'],
    estudiante: ['/panel', '/practica', '/trabajo-de-grado', '/perfil'],
    // Sin sesión: el inicio de sesión y la recuperación de contraseña.
    invitado: ['/login', '/olvide-mi-contrasena', '/restablecer-contrasena/token-de-prueba?email=nadie%40unal.edu.co'],
};

/** Una línea por nodo infractor, para que el fallo diga qué arreglar sin abrir el informe. */
const describe = (violations) => violations.flatMap((violation) => violation.nodes.map((node) =>
    `${violation.id} (${violation.impact}): ${node.target.join(' ')} — ${node.failureSummary.split('\n').slice(1).join(' ').trim()}`));

// Las reglas no dependen del motor del navegador: basta Chromium.
test.skip(({ browserName }) => browserName !== 'chromium', 'axe se ejecuta solo en Chromium');

for (const [role, urls] of Object.entries(SCREENS)) {
    test.describe(`accesibilidad · ${role}`, () => {
        test.use({ storageState: role === 'invitado' ? { cookies: [], origins: [] } : sessionFile(role) });

        for (const theme of ['light', 'dark']) {
            for (const url of urls) {
                test(`${url} en tema ${theme === 'light' ? 'claro' : 'oscuro'}`, async ({ page }) => {
                    await page.addInitScript((value) => localStorage.setItem('tema', value), theme);
                    const response = await page.goto(url);
                    expect(response.status(), url).toBe(200);

                    const results = await new AxeBuilder({ page })
                        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
                        .analyze();

                    expect(describe(results.violations)).toEqual([]);
                });
            }
        }
    });
}
