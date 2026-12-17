// ============================================================
// kataloge-kunden.spec.mjs – Anleitung „Kataloge“ und „Kunden & Rechnungen“ (Desktop/Tablet)
// ============================================================

import { test, expect, loginUi, anleitung, seitenleiste } from './fixtures.mjs';

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.metadata.ui === 'mobile', 'Desktop-Oberfläche');
});

test('Material-, Stunden- und Pauschalen-Katalog pflegen', anleitung('#kataloge'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    const main = page.locator('main');

    await seitenleiste(page, 'Material-Katalog');
    await expect(page.getByRole('heading', { name: 'Material-Katalog' })).toBeVisible();
    let vorher = await main.locator('input').count();
    await page.getByRole('button', { name: '+ Neue Position' }).click();
    await expect.poll(() => main.locator('input').count()).toBeGreaterThan(vorher);

    await seitenleiste(page, 'Stunden-Katalog');
    await expect(page.getByRole('heading', { name: 'Stunden-Katalog' })).toBeVisible();
    vorher = await main.locator('input').count();
    await page.getByRole('button', { name: '+ Neue Kategorie' }).click();
    await expect.poll(() => main.locator('input').count()).toBeGreaterThan(vorher);

    await seitenleiste(page, 'Pauschalen verwalten');
    const dialog = page.locator('#pauschalenModal');
    await expect(dialog.getByRole('heading', { name: 'Pauschalen verwalten' })).toBeVisible();
    await dialog.getByRole('button', { name: '+ Pauschale hinzufügen' }).click();
    await dialog.getByPlaceholder('Bezeichnung').last().fill('Entsorgung Klicktest');
    await dialog.getByRole('button', { name: '✓ Speichern' }).click();
    await expect(dialog).toBeHidden();
    await seitenleiste(page, 'Pauschalen verwalten');
    await expect(dialog.getByPlaceholder('Bezeichnung').last()).toHaveValue('Entsorgung Klicktest');
    await dialog.getByRole('button', { name: 'Schließen' }).click();
});

test('Kunde anlegen, suchen und Detailansicht öffnen; Rechnungen', anleitung('#kunden'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await seitenleiste(page, 'Kundenstamm');
    await expect(page.getByRole('heading', { name: 'Kundenstamm' })).toBeVisible();

    const firma = `Klicktest GmbH ${Date.now()}`;
    await page.getByRole('button', { name: '+ Neuer Kunde' }).click();
    await page.locator('#kfFirma').fill(firma);
    await page.locator('#kundeFormOverlay').getByRole('button', { name: 'Speichern' }).click();
    await expect(page.locator('#kundeFormOverlay')).toBeHidden();

    const suche = page.getByPlaceholder('Kunde suchen…');
    await suche.fill(firma);
    const zeile = page.locator('main').getByRole('row').filter({ hasText: firma });
    await expect(zeile).toHaveCount(1);
    await suche.fill(seed.kunde.firma);
    await expect(zeile).toHaveCount(0);

    // Klick auf die Kundenzeile öffnet die Detailansicht mit den Projekten des Kunden
    await page.locator('main').getByRole('row').filter({ hasText: seed.kunde.firma }).getByRole('cell').first().click();
    const detail = page.locator('#kundeFormOverlay');
    await expect(detail.locator('#kfFirma')).toHaveValue(seed.kunde.firma);
    await expect(detail).toContainText(seed.projekt.name);
    await detail.getByRole('button', { name: 'Abbrechen' }).click();

    await seitenleiste(page, 'Rechnungen & Angebote');
    await expect(page.getByRole('heading', { name: 'Rechnungen & Angebote' })).toBeVisible();
});
