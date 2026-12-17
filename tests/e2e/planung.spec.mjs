// ============================================================
// planung.spec.mjs – Anleitung „Wochenplanung“ und „Termine & Kalender“ (Desktop/Tablet)
// ============================================================

import { test, expect, loginUi, anleitung, kopfmenue, verwaltungBereich } from './fixtures.mjs';

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.metadata.ui === 'mobile', 'Desktop-Oberfläche');
});

test('Wochenplanung: Ansichten wechseln und Kalender abonnieren', anleitung('#wochenplanung', '#wp-abo'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await kopfmenue(page, 'Zeitverwaltung', 'Wochenplanung');
    const wp = page.locator('#wochenplanungModal');
    await expect(wp.getByRole('heading', { name: 'Wochenplanung' })).toBeVisible();
    await expect(wp.locator('#wpContent')).toContainText(seed.monteur.username);
    for (const ansicht of ['🕐 Tag', '📆 Jahr', '📅 Woche']) {
        await wp.getByRole('button', { name: ansicht, exact: true }).click();
        await expect(wp.locator('#wpContent')).toContainText(seed.monteur.username);
    }
    await wp.getByRole('button', { name: 'Heute' }).click();

    await wp.getByRole('button', { name: '📅 Kalender abonnieren' }).click();
    const abo = page.locator('#wpCalShareOverlay');
    await expect(abo.getByRole('heading', { name: 'Kalender abonnieren' })).toBeVisible();
    await expect(abo).toContainText('Wochenplanung, Termine und Stundenerfassung');
    await expect(abo.locator('#wpCalUrl')).toHaveValue(/^https?:\/\/.+/);
    await expect(abo.getByRole('link', { name: /\.ics Datei herunterladen/ })).toBeVisible();
    await abo.getByRole('button', { name: '×' }).click();
    await expect(abo).toBeHidden();

    await wp.getByRole('button', { name: 'Schließen' }).click();
    await expect(wp).toBeHidden();
});

test('Anzeige-Link für Bildschirme erzeugen und ohne Anmeldung öffnen', anleitung('#wp-anzeige'), async ({ page, seed, browser }) => {
    await loginUi(page, seed.admin);
    await verwaltungBereich(page, 'Zeiterfassung');
    const main = page.locator('main');
    await expect(main.getByRole('heading', { name: 'Wochenplan Screenansicht' })).toBeVisible();
    page.once('dialog', (d) => d.accept());
    await main.getByRole('button', { name: 'Anzeige-Link erzeugen/erneuern' }).click();
    const link = main.locator('#wpDisplayLinkInput');
    await expect(link).toHaveValue(/wochenplan_display\.html\?token=.+/);
    const url = await link.inputValue();

    const fremd = await browser.newContext();
    try {
        const anzeige = await fremd.newPage();
        await anzeige.goto(url);
        await expect(anzeige.getByRole('heading', { name: '📅 Wochenplanung' })).toBeVisible();
        await expect(anzeige.locator('body')).toContainText(seed.monteur.username);
    } finally {
        await fremd.close();
    }
});

test('Termin anlegen, filtern und in der Liste finden', anleitung('#termine'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await kopfmenue(page, 'Zeitverwaltung', 'Terminplanung');
    const termine = page.locator('#termineOverlay');
    await expect(termine.getByRole('heading', { name: 'Terminplanung' })).toBeVisible();

    const titel = `Klicktest Termin ${Date.now()}`;
    const morgen = new Date(Date.now() + 86400000);
    const datum = `${morgen.getFullYear()}-${String(morgen.getMonth() + 1).padStart(2, '0')}-${String(morgen.getDate()).padStart(2, '0')}`;
    await termine.getByRole('button', { name: '+ Neuer Termin' }).click();
    const form = page.locator('#terminFormOverlay');
    await expect(form.getByRole('heading', { name: 'Neuer Termin' })).toBeVisible();
    await form.locator('#tfTitel').fill(titel);
    await form.locator('#tfDatum').fill(datum);
    await form.getByLabel('Ganztags').check();
    await expect(form.locator('#tfZeitRow')).toBeHidden();
    await form.locator('#tfOrt').fill('Klicktest-Ort');
    await form.getByRole('button', { name: 'Speichern' }).click();
    await expect(form).toBeHidden();

    const inhalt = termine.locator('#termineContent');
    await expect(inhalt).toContainText(titel);
    const suche = inhalt.getByPlaceholder('🔍 Suche…');
    await suche.fill('xyz-kein-termin');
    await expect(inhalt).not.toContainText(titel);
    await suche.fill('Klicktest Termin');
    await expect(inhalt).toContainText(titel);
    await termine.getByRole('button', { name: '×' }).click();
    await expect(termine).toBeHidden();
});
