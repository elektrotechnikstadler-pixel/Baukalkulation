// ============================================================
// grundlagen.spec.mjs – Anleitung Teil A: Anmeldung, Oberfläche, Suche (Desktop/Tablet)
// ============================================================

import { test, expect, loginUi, anleitung, seitenleisteOeffnen, seitenleisteSchliessen, kopfmenue } from './fixtures.mjs';

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.metadata.ui === 'mobile', 'Desktop-Oberfläche; Smartphone siehe mobile.spec.mjs');
});

test('Anmelden, Startansicht und Abmelden', anleitung('#start'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await expect(page).toHaveURL(/index\.html/);
    // Ohne eingestellte Startseite öffnet das erste Projekt
    await expect(page.locator('main').getByRole('heading', { level: 2 }).filter({ hasText: /P\d{2}-\d{4}/ })).toBeVisible();
    await kopfmenue(page, 'Verwaltung', 'Abmelden');
    await expect(page).toHaveURL(/login/);
    await expect(page.getByRole('textbox', { name: 'Passwort' })).toBeVisible();
});

test('Oberfläche: Seitenleiste, Kopfzeilen-Menüs, Dark Mode', anleitung('#oberflaeche'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    const leiste = page.getByRole('button', { name: 'Seitenleiste ein-/ausblenden' });
    if (await leiste.isVisible()) {
        // Tablet (<= 1024 px): Seitenleiste startet eingeklappt und lässt sich ein-/ausblenden
        await expect(page.locator('body')).toHaveClass(/sidebar-collapsed/);
        await leiste.click();
        await expect(page.getByRole('navigation', { name: 'Hauptnavigation' })).toBeInViewport();
        await seitenleisteSchliessen(page); // Tipp neben die Leiste schließt sie
        await expect(page.locator('body')).toHaveClass(/sidebar-collapsed/);
    } else {
        await expect(page.getByRole('navigation', { name: 'Hauptnavigation' })).toBeInViewport();
    }

    await page.getByRole('button', { name: 'Zeitverwaltung ▾', exact: true }).click();
    await expect(page.getByRole('banner').getByRole('button', { name: 'Stundenerfassung', exact: true })).toBeVisible();
    await page.keyboard.press('Escape');

    const dunkel = () => page.evaluate(() => document.body.classList.contains('dark-theme'));
    const verwaltung = page.getByRole('button', { name: 'Verwaltung ▾', exact: true });
    await verwaltung.click();
    await page.getByRole('banner').getByRole('button', { name: /Dark Mode$/ }).click();
    await expect.poll(dunkel).toBe(true);
    await verwaltung.click();
    await page.getByRole('banner').getByRole('button', { name: /Light Mode$/ }).click();
    await expect.poll(dunkel).toBe(false);
});

test('Globale Suche findet das Projekt', anleitung('#suche'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await page.getByRole('button', { name: '🔍 Suche' }).click();
    const dialog = page.locator('#globalSearchModal');
    await expect(dialog).toBeVisible();
    await dialog.getByPlaceholder('Suchbegriff eingeben…').fill(seed.projekt.name);
    await expect(dialog.locator('#globalSearchResults')).toContainText(seed.projekt.name);
    await dialog.getByRole('button', { name: '✕' }).click();
    await expect(dialog).toBeHidden();

    // Projektsuche in der Seitenleiste filtert die Liste
    await seitenleisteOeffnen(page);
    await page.getByRole('textbox', { name: 'Projekt suchen' }).fill(seed.projekt.name);
    await expect(page.getByRole('list', { name: 'Baustellen' })).toContainText(seed.projekt.name);
    await page.getByRole('textbox', { name: 'Projekt suchen' }).fill('xyz-kein-projekt');
    await expect(page.getByRole('list', { name: 'Baustellen' })).not.toContainText(seed.projekt.name);
});
