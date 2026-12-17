// ============================================================
// projekte.spec.mjs – Anleitung Kap. „Projekte (Baustellen)“ (Desktop/Tablet)
// ============================================================

import { test, expect, loginUi, anleitung, seitenleiste, seitenleisteOeffnen, seitenleisteSchliessen, projektOeffnen } from './fixtures.mjs';

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.metadata.ui === 'mobile', 'Desktop-Oberfläche; Smartphone siehe mobile.spec.mjs');
});

const abschnitt = (page, name) =>
    page.getByRole('navigation', { name: 'Projektabschnitte' }).getByRole('button', { name, exact: true }).click();

test('Neues Projekt mit gefilterter Kundenauswahl anlegen',
    anleitung('#projekte', '#proj-anlegen', '#proj-auswahlfilter'), async ({ page, seed }) => {
        await loginUi(page, seed.admin);
        await seitenleisteOeffnen(page);
        await page.getByRole('navigation', { name: 'Hauptnavigation' }).getByRole('button', { name: '+ Neu', exact: true }).click();
        await expect(page.getByRole('heading', { name: 'Neues Projekt anlegen' })).toBeVisible();

        const name = `Klicktest Neubau ${Date.now()}`;
        await page.getByPlaceholder('z.B. Einfamilienhaus Müller').fill(name);
        const auswahl = page.locator('#newBaustelleKunde');
        await page.getByPlaceholder('Kunde suchen...').fill('xyz-kein-kunde');
        await expect(auswahl.locator('option')).toHaveCount(1);
        await page.getByPlaceholder('Kunde suchen...').fill(seed.kunde.firma);
        await expect(auswahl.locator('option', { hasText: seed.kunde.firma })).toHaveCount(1);
        await auswahl.selectOption({ label: seed.kunde.firma });
        await page.getByRole('button', { name: 'Erstellen', exact: true }).click();

        await expect(page.locator('main').getByRole('heading', { level: 2 }).filter({ hasText: name })).toBeVisible();
        await expect(page.locator('main').getByRole('heading', { level: 2 })).toContainText(/P\d{2}-\d{4}/);
        await seitenleisteOeffnen(page);
        await expect(page.getByRole('list', { name: 'Baustellen' })).toContainText(name);
        await seitenleisteSchliessen(page);
    });

test('Material: Kategorie und Zeile hinzufügen', anleitung('#proj-material'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await projektOeffnen(page, seed.projekt.name);
    await abschnitt(page, 'Material');

    page.once('dialog', (d) => d.accept('Verteilung'));
    await page.getByRole('button', { name: 'Kategorie hinzufügen' }).click();
    await expect(page.locator('main')).toContainText('Verteilung');

    const vorher = await page.locator('main input[placeholder]').count();
    await page.getByRole('button', { name: '+ Zeile hinzufügen' }).first().click();
    await expect.poll(() => page.locator('main input[placeholder]').count()).toBeGreaterThan(vorher);
});

test('Arbeitszeit, Pauschalen und Abschläge erfassen',
    anleitung('#proj-arbeitszeit', '#proj-pauschalen'), async ({ page, seed }) => {
        await loginUi(page, seed.admin);
        await projektOeffnen(page, seed.projekt.name);

        await abschnitt(page, 'Arbeitszeit');
        const eingaben = () => page.locator('main input, main select').count();
        let vorher = await eingaben();
        await page.locator('main').getByRole('button', { name: '+ Zeile hinzufügen' }).last().click();
        await expect.poll(eingaben).toBeGreaterThan(vorher);

        // Pauschalen-Katalog braucht mindestens einen Eintrag
        await seitenleiste(page, 'Pauschalen verwalten');
        const katalog = page.locator('#pauschalenModal');
        await katalog.getByRole('button', { name: '+ Pauschale hinzufügen' }).click();
        const neu = katalog.locator('#pauschalenMgmtBody tr').last();
        await neu.locator('input[type="text"], input:not([type])').first().fill('Anfahrt Klicktest');
        await neu.locator('input[type="number"]').first().fill('45');
        await katalog.getByRole('button', { name: '✓ Speichern' }).click();
        await expect(katalog).toBeHidden();
        await projektOeffnen(page, seed.projekt.name);

        await abschnitt(page, 'Pauschalen');
        vorher = await eingaben();
        await page.locator('main').getByRole('button', { name: '+ Pauschale hinzufügen' }).click();
        await expect.poll(eingaben).toBeGreaterThan(vorher);
        await expect(page.locator('#pauschalenBody')).toContainText('Anfahrt Klicktest');

        await abschnitt(page, 'Abschläge');
        vorher = await eingaben();
        await page.getByRole('button', { name: '+ Abschlag hinzufügen' }).click();
        await expect.poll(eingaben).toBeGreaterThan(vorher);
    });

test('Dateien & Fotos: Kategorien sichtbar', anleitung('#proj-dateien'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await projektOeffnen(page, seed.projekt.name);
    await abschnitt(page, 'Dateien & Fotos');
    for (const kat of ['Fotos', 'Protokolle', 'Sonstiges']) {
        await expect(page.locator('main').getByRole('button', { name: new RegExp(`^${kat} \\(\\d+\\)$`) })).toBeVisible();
    }
});

test('Unterprojekt, Bautagebuch und fehlendes Material', anleitung('#proj-unterprojekte'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await projektOeffnen(page, seed.projekt.name);
    await abschnitt(page, 'Bautagebuch');
    await abschnitt(page, 'Fehlendes Material');

    await seitenleisteOeffnen(page);
    const eintrag = page.getByRole('list', { name: 'Baustellen' }).getByRole('listitem').filter({ hasText: seed.projekt.name }).first();
    await eintrag.getByRole('button', { name: 'Unterprojekt hinzufügen' }).click();
    await seitenleisteSchliessen(page);
    await expect(page.locator('main').getByRole('heading', { level: 2 })).toContainText(/Unterprojekt/);
    await expect(page.locator('main').getByRole('heading', { level: 2 })).toContainText(/P\d{2}-\d{4}\.\d+/);
});

test('Angebot im Projekt anlegen', anleitung('#projekt-angebote'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await projektOeffnen(page, seed.projekt.name);
    page.once('dialog', (d) => d.accept('Angebot Klicktest'));
    await page.locator('main').getByRole('button', { name: 'Neues Angebot', exact: true }).click();
    await expect(page.locator('main')).toContainText(/A\d{2}-\d{4}/);
    await expect(page.locator('main').getByRole('heading', { level: 2 })).toContainText(/A\d{2}-\d{4}[\s\S]*Entwurf/);
    await expect(page.getByRole('textbox', { name: 'Bezeichnung des Angebots' })).toHaveValue('Angebot Klicktest');
    await expect(page.locator('main').getByRole('heading', { name: 'Positionen', level: 3 })).toBeVisible();
});

test('Gesamtübersicht filtern', anleitung('#proj-gesamtuebersicht'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await seitenleiste(page, 'Gesamtübersicht');
    await expect(page.getByRole('heading', { name: 'Gesamtübersicht Baustellen' })).toBeVisible();
    const ansicht = page.locator('#uebersichtView');
    const zeile = ansicht.getByRole('row').filter({ hasText: seed.projekt.name });
    await expect(zeile).toHaveCount(1);
    await ansicht.getByPlaceholder('Filtern...').fill('xyz-kein-projekt');
    await expect(zeile).toHaveCount(0);
    await ansicht.getByPlaceholder('Filtern...').fill(seed.kunde.firma);
    await expect(zeile).toHaveCount(1);
});
