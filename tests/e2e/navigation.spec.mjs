// ============================================================
// navigation.spec.mjs – Hauptbereiche öffnen ohne Fehler (B6 Smoke-Spec)
// ============================================================
// Stellt sicher, dass sich die zentralen Navigationspunkte je Oberfläche
// öffnen lassen, ohne dass die Auto-Prüfung aus fixtures.mjs anschlägt
// (kein JS-Fehler, kein console.error, keine API-Antwort >= 500, kein
// horizontaler Überlauf). Die vollständige, anleitungsbasierte Abdeckung
// jedes Bereichs steht in den Kapitel-Specs (Zuordnung: tests/e2e/anleitung-abdeckung.json).
// ============================================================

import { test, expect } from './fixtures.mjs';
import { loginUi, seitenleisteOeffnen } from './fixtures.mjs';

test.describe('Navigation', () => {
    test('Hauptbereiche öffnen ohne Fehler', async ({ page, seed }, testInfo) => {
        const ui = testInfo.project.metadata.ui;
        await loginUi(page, seed.admin);

        if (ui === 'mobile') {
            await expect(page).toHaveURL(/mobile\.html/);
            await page.getByRole('button', { name: 'Stunden', exact: false }).first().click();
            await page.getByRole('button', { name: '‹ Zurück' }).click();
            await page.getByRole('button', { name: 'Schnell', exact: false }).first().click();
        } else {
            await expect(page).toHaveURL(/index\.html/);
            for (const name of ['Gesamtübersicht', 'Kundenstamm', 'Material-Katalog', 'Stunden-Katalog']) {
                await seitenleisteOeffnen(page);
                await page.getByRole('button', { name }).click();
            }
        }
    });
});
