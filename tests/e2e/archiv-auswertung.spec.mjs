// ============================================================
// archiv-auswertung.spec.mjs – Anleitung „Archiv“, „Dashboard“, „Auswertung“ (Desktop/Tablet)
// ============================================================

import { test, expect, loginUi, anleitung, seitenleiste, seitenleisteOeffnen, seitenleisteSchliessen, einstellungenSetzen, projektOeffnen } from './fixtures.mjs';

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.metadata.ui === 'mobile', 'Desktop-Oberfläche');
});

test('Projekt archivieren und im Archiv finden', anleitung('#archiv'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await projektOeffnen(page, seed.projekt.name);
    await seitenleisteOeffnen(page);
    await page.getByPlaceholder('Projekt suchen…').fill(seed.projekt.name);
    const eintrag = page.getByRole('list', { name: 'Baustellen' }).getByRole('listitem').filter({ hasText: seed.projekt.name }).first();
    page.once('dialog', (d) => d.accept());
    await eintrag.getByRole('button', { name: 'Archivieren' }).click();
    await expect(page.getByRole('list', { name: 'Baustellen' })).not.toContainText(seed.projekt.name);
    await page.getByPlaceholder('Projekt suchen…').fill('');

    await seitenleiste(page, 'Archiv', { schliessen: false });
    const archiv = page.locator('#archivModal');
    await expect(archiv.getByRole('heading', { name: 'Archivierte Baustellen' })).toBeVisible();
    await expect(archiv.locator('#archivList')).toContainText(seed.projekt.name);
    await archiv.getByPlaceholder('Suche nach Name, Projekt-Nr. oder Archivierer…').fill('xyz-nichts');
    await expect(archiv.locator('#archivList')).not.toContainText(seed.projekt.name);
    for (const knopf of ['Komplettes Archiv herunterladen', 'Archiv hochladen', 'Verwaiste Stunden reparieren', 'Archiv leeren']) {
        await expect(archiv.getByRole('button', { name: knopf })).toBeVisible();
    }
    await archiv.getByRole('button', { name: 'Schließen' }).click();
    await expect(archiv).toBeHidden();
    await seitenleisteSchliessen(page);
});

test('Dashboard und Schnellnotizen', anleitung('#dashboard', '#db-schnellnotizen'), async ({ page, seed, bkApp }) => {
    await einstellungenSetzen(bkApp, { modul_dashboard: true });
    try {
        await loginUi(page, seed.admin);
        await seitenleiste(page, '📋 Dashboard');
        await expect(page.locator('#dashboardView')).toBeVisible();
        await expect(page.locator('#dashboardView')).toContainText(/Aufgaben/);
        await expect(page.locator('#dashboardView')).toContainText(/Termine/);

        const text = `Klicktest-Notiz ${Date.now()}`;
        await page.getByRole('button', { name: '📝 Schnellnotiz' }).click();
        const dialog = page.locator('#schnellnotizDesktopOverlay');
        await dialog.getByPlaceholder('Notiz eingeben...').fill(text);
        await dialog.getByRole('button', { name: 'Speichern' }).click();
        await expect(dialog).toBeHidden();

        await seitenleisteOeffnen(page);
        await page.getByRole('navigation', { name: 'Hauptnavigation' }).getByRole('button', { name: /^Schnellnotizen/ }).click();
        await seitenleisteSchliessen(page);
        await expect(page.getByRole('heading', { name: 'Schnellnotizen', level: 2 })).toBeVisible();
        await expect(page.locator('#schnellnotizenList')).toContainText(text);
    } finally {
        await einstellungenSetzen(bkApp, { modul_dashboard: false });
    }
});

test('Auswertung: Projektauswahl, Aktiv vs. Archiv', anleitung('#auswertung', '#aw-projektauswahl', '#aw-archiv'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await seitenleiste(page, 'Auswertung');
    const ansicht = page.locator('#auswertungView');
    await expect(ansicht.getByRole('heading', { name: 'Auswertung' }).first()).toBeVisible();
    await expect(ansicht.getByRole('checkbox', { name: 'Aktive Projekte' })).toBeChecked();
    await expect(ansicht.getByRole('checkbox', { name: 'Archivierte Projekte' })).toBeVisible();

    await ansicht.getByRole('button', { name: /^Projektauswahl für Auswertung/ }).click();
    await expect(ansicht.getByRole('button', { name: 'Keine', exact: true })).toBeVisible();
    await ansicht.getByRole('button', { name: 'Keine', exact: true }).click();
    await expect(ansicht.getByRole('button', { name: /^Projektauswahl für Auswertung — 0\/\d+ aktiv/ })).toBeVisible();
    await ansicht.getByRole('button', { name: 'Alle', exact: true }).click();
    await expect(ansicht.getByRole('button', { name: /^Projektauswahl für Auswertung — (\d+)\/\1 aktiv/ })).toBeVisible();

    await ansicht.getByRole('button', { name: 'Mitarbeiter' }).click();
    await ansicht.getByRole('button', { name: 'Kaufmännisch' }).click();
});
