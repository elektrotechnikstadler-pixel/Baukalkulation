// ============================================================
// mobile.spec.mjs – Anleitung „Start“, „Zeiterfassung“, „Wochenplanung“, „Termine“
// auf dem Smartphone (mobile.html / mobile_light.html)
// ============================================================

import { test, expect, loginUi, anleitung, adminApi } from './fixtures.mjs';

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.metadata.ui !== 'mobile', 'Smartphone-Oberfläche');
});

const FEIERTAGE_FEST = ['01-01', '01-06', '05-01', '08-15', '10-03', '11-01', '12-24', '12-25', '12-26', '12-31'];

/** n-ter zurückliegender Werktag (Mo–Fr, ohne feste Feiertage) als YYYY-MM-DD. */
function werktagZurueck(n) {
    const d = new Date();
    let gefunden = 0;
    for (;;) {
        d.setDate(d.getDate() - 1);
        const iso = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
        const tag = d.getDay();
        if (tag === 0 || tag === 6 || FEIERTAGE_FEST.includes(iso.slice(5))) continue;
        if (++gefunden === n) return iso;
    }
}

// Nur der laufende Monat ist aufgeklappt – am Monatsanfang liegt der gewählte Werktag im Vormonat.
async function monatAufklappen(page, chevronId) {
    const chevron = page.locator(`#${chevronId}`);
    await expect(chevron).toBeVisible();
    if ((await chevron.textContent())?.trim() === '▸') await chevron.click();
}

async function baustelleWaehlen(page, name) {
    const suche = page.getByPlaceholder('🔍 Name, Projekt-Nr. oder Kunde…');
    await suche.fill(name);
    await page.getByText(name).last().click();
    await expect(suche).toBeHidden();
}

async function mehr(page, eintrag) {
    await page.getByRole('button', { name: '⋯ Mehr' }).click();
    await expect(page.getByText('Weitere Funktionen')).toBeVisible();
    await page.getByRole('button', { name: eintrag, exact: true }).click();
}

test('Start: Baustellen suchen und Stunden erfassen', anleitung('#start', '#zeiterfassung', '#ze-erfassen'), async ({ page, seed }) => {
    await loginUi(page, seed.monteur);
    await expect(page).toHaveURL(/mobile\.html/);
    for (const tab of ['Stunden', 'Erfassung', 'Neu']) {
        await expect(page.getByRole('button', { name: tab, exact: true })).toBeVisible();
    }
    const suche = page.getByPlaceholder('Baustelle suchen…');
    await expect(page.getByText(seed.projekt.name).first()).toBeVisible();
    await suche.fill('xyz-kein-treffer');
    await expect(page.getByText(seed.projekt.name)).toHaveCount(0);
    await suche.fill('');

    await page.getByRole('button', { name: 'Stunden', exact: true }).click();
    await expect(page.getByText(`Stunden – ${seed.monteur.username}`)).toBeVisible();
    await page.getByRole('button', { name: '+', exact: true }).click();
    const sheet = page.locator('#stundenerfassungSheet');
    await expect(sheet.getByText('Stunden erfassen')).toBeVisible();
    for (const typ of ['Arbeitsstunden', 'Urlaubstag', 'Gleitzeit', 'Abwesend', 'Krankheitstag', 'Sonstiger Fehlgrund']) {
        await expect(sheet.locator('#seTyp option', { hasText: typ })).toHaveCount(1);
    }

    const bemerkung = `Klicktest mobil ${Date.now()}`;
    const datum = werktagZurueck(1);
    await sheet.locator('#seDatum').fill(datum);
    await sheet.locator('#seStunden').fill('6.5');
    await sheet.locator('#seBaustelleBtn').click();
    await baustelleWaehlen(page, seed.projekt.name);
    await expect(sheet.locator('#seBaustelleBtnText')).toContainText(seed.projekt.name);
    await sheet.locator('#seBemerkung').fill(bemerkung);
    await sheet.getByRole('button', { name: '✓ Speichern' }).click();
    await expect(sheet).toBeHidden();
    await monatAufklappen(page, `seMonthChevron-${datum.slice(0, 7)}`);
    await expect(page.getByText(bemerkung)).toBeVisible();

    await page.getByPlaceholder('Einträge durchsuchen…').fill('xyz-kein-treffer');
    await expect(page.getByText(bemerkung)).toHaveCount(0);
});

test('Mobile Light: Stunden eintragen', anleitung('#ze-erfassen'), async ({ page, seed, bkApp }) => {
    const api = await adminApi(bkApp);
    await api.post('save_user_profile', { username: seed.monteur.username, mobileLightOnly: true });
    try {
        await loginUi(page, seed.monteur);
        await expect(page).toHaveURL(/mobile_light\.html/);
        await expect(page.getByText(`⏱ Stundenerfassung ${seed.monteur.username}`)).toBeVisible();
        await page.getByRole('button', { name: 'Stunden eintragen' }).click();
        await expect(page.getByText('Neuer Eintrag')).toBeVisible();

        const bemerkung = `Klicktest light ${Date.now()}`;
        const datum = werktagZurueck(2);
        await page.locator('#fDatum').fill(datum);
        await page.locator('#fStunden').fill('7');
        await page.locator('#fBsBtn').click();
        await baustelleWaehlen(page, seed.projekt.name);
        await expect(page.locator('#fBsBtnText')).toContainText(seed.projekt.name);
        await page.locator('#fBemerkung').fill(bemerkung);
        await page.getByRole('button', { name: 'Speichern', exact: true }).click();
        await expect(page.getByText('Gespeichert!')).toBeVisible();
        await monatAufklappen(page, `lightMonthChevron-${datum.slice(0, 7)}`);
        await expect(page.getByText(bemerkung)).toBeVisible();
        await expect(page.locator('#fBemerkung')).toHaveValue('');
    } finally {
        await api.post('save_user_profile', { username: seed.monteur.username, mobileLightOnly: false });
    }
});

test('Zeitübersicht und Stundenauswertung mit Gleitzeitbuchung', anleitung('#ze-gleitzeit', '#ze-auswertung'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await mehr(page, 'Zeiten');
    await expect(page.getByText('Zeitübersicht', { exact: true })).toBeVisible();
    for (const k of ['📊 Übersicht', '👷 Monteur', '📅 Tag']) await expect(page.getByRole('button', { name: k })).toBeVisible();
    await expect(page.getByText(seed.monteur.username).first()).toBeVisible();
    await page.getByRole('button', { name: '‹ Zurück' }).click();

    await mehr(page, 'Auswertung');
    await expect(page.getByText('Stundenauswertung', { exact: true })).toBeVisible();
    await page.getByRole('combobox').first().selectOption({ label: seed.monteur.username });
    const karte = page.locator('div').filter({ has: page.locator('strong').getByText(seed.monteur.username, { exact: true }) })
        .filter({ has: page.getByRole('button', { name: 'Gleitzeitkonto buchen' }) }).last();
    const saldo = karte.getByText('Gleitzeitkonto', { exact: true }).locator('xpath=following-sibling::*[1]');
    await expect(saldo).toHaveText(/-?\d+\.\d{2} h/);
    const saldoLesen = async () => parseFloat(await saldo.innerText());
    const saldoVorher = await saldoLesen();

    const antworten = ['2', 'Klicktest Korrektur'];
    page.on('dialog', (d) => d.accept(antworten.shift()));
    await karte.getByRole('button', { name: 'Gleitzeitkonto buchen' }).click();
    await expect(page.getByText('✓ Buchung gespeichert')).toBeVisible();
    await expect.poll(saldoLesen).toBeCloseTo(saldoVorher + 2, 2);
});

test('Wochenplanung und Termine', anleitung('#wochenplanung', '#termine'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await mehr(page, 'Woche');
    await expect(page.getByText('Wochenplanung', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Heute' })).toBeVisible();
    await expect(page.getByRole('combobox').first().locator('option', { hasText: /^KW 1 / })).toHaveCount(1);
    await page.getByRole('button', { name: '‹ Zurück' }).click();

    await mehr(page, 'Termine');
    await expect(page.getByText('Terminplanung', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: '+ Neuer Termin' }).click();
    const titel = `Klicktest Termin ${Date.now()}`;
    const form = page.locator('div').filter({ has: page.getByText('Neuer Termin', { exact: true }) })
        .filter({ has: page.getByRole('button', { name: 'Speichern', exact: true }) }).last();
    await form.getByRole('textbox').first().fill(titel);
    await form.getByRole('checkbox', { name: seed.monteur.username }).check();
    await form.getByRole('button', { name: 'Speichern', exact: true }).click();
    await expect(page.getByText(titel)).toBeVisible();
    await page.getByPlaceholder('🔍 Suche…').fill('xyz-kein-treffer');
    await expect(page.getByText(titel)).toHaveCount(0);
});
