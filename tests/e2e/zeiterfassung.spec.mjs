// ============================================================
// zeiterfassung.spec.mjs – Anleitung „Zeiterfassung (Stunden)“ (Desktop/Tablet)
// ============================================================

import { test, expect, loginUi, anleitung, kopfmenue, verwaltungBereich } from './fixtures.mjs';

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.metadata.ui === 'mobile', 'Desktop-Oberfläche');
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

async function stundenerfassungOeffnen(page) {
    await kopfmenue(page, 'Zeitverwaltung', 'Stundenerfassung');
    const modal = page.locator('#stundenerfassungModal');
    await expect(modal.getByRole('heading', { name: /^Stundenerfassung/ })).toBeVisible();
    return modal;
}

function eintragZeile(modal, datum) {
    return modal.locator('table tbody tr').filter({ has: modal.page().getByRole('cell', { name: datum, exact: true }) });
}

test('Arbeitszeit mit Baustelle erfassen, suchen und im Stundenabgleich sehen',
    anleitung('#zeiterfassung', '#ze-erfassen', '#ze-kategorien', '#ze-projekte', '#ze-pruefungen'),
    async ({ page, seed }) => {
        await loginUi(page, seed.admin);
        const modal = await stundenerfassungOeffnen(page);
        await expect(modal).toContainText('Hinweise zur Zeiterfassung');
        for (const typ of ['Arbeit', 'Urlaub', 'Gleitzeit', 'Abwesend', 'Krank', 'Sonstiger Fehlgrund']) {
            await expect(modal.locator('#seDesktopTyp option', { hasText: typ })).toHaveCount(1);
        }

        const datum = werktagZurueck(1);
        const bemerkung = `Klicktest Arbeit ${Date.now()}`;
        await modal.locator('#seDesktopDatum').fill(datum);
        await modal.locator('#seDesktopStunden').fill('7.5');
        await modal.getByPlaceholder('Baustelle, Projekt-Nr. oder Kunde…').fill(seed.projekt.name);
        await modal.locator('#seDesktopBaustelleDropdown').getByText(seed.projekt.name).first().click();
        await modal.locator('#seDesktopBemerkung').fill(bemerkung);
        await modal.getByRole('button', { name: '+ Erfassen' }).click();

        const zeile = eintragZeile(modal, datum).filter({ hasText: bemerkung });
        await expect(zeile).toContainText('7.50 h');
        await expect(zeile).toContainText(seed.projekt.name);

        await modal.getByPlaceholder('Einträge durchsuchen…').fill('xyz-kein-treffer');
        await expect(zeile).toHaveCount(0);
        await modal.getByPlaceholder('Einträge durchsuchen…').fill(bemerkung);
        await expect(zeile).toHaveCount(1);
        await modal.getByRole('button', { name: 'Schließen' }).click();
        await expect(modal).toBeHidden();

        await kopfmenue(page, 'Zeitverwaltung', 'Stundenabgleich');
        const abgleich = page.locator('.modal-overlay:visible').filter({ has: page.getByRole('heading', { name: 'Stundenabgleich' }) });
        await expect(abgleich.getByRole('row').filter({ hasText: seed.projekt.name }).first()).toContainText('7.50');
        await abgleich.getByRole('button', { name: 'Schließen' }).click();
        await expect(abgleich).toBeHidden();
    });

test('Urlaub (halber Tag) und Krankheit über einen Zeitraum erfassen', anleitung('#ze-urlaub', '#ze-krank'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    const modal = await stundenerfassungOeffnen(page);

    const urlaubTag = werktagZurueck(2);
    await modal.locator('#seDesktopDatum').fill(urlaubTag);
    await modal.locator('#seDesktopTyp').selectOption({ label: 'Urlaub' });
    await expect(modal.locator('#seDesktopBaustelleWrap')).toBeHidden();
    await modal.getByLabel('Halber Tag').check();
    await modal.getByRole('button', { name: '+ Erfassen' }).click();
    await expect(eintragZeile(modal, urlaubTag)).toContainText(/Urlaub/);

    const krankBis = werktagZurueck(3);
    const krankVon = werktagZurueck(4);
    await modal.locator('#seDesktopTyp').selectOption({ label: 'Krank' });
    await expect(modal.locator('#seDesktopDatumBisWrap')).toBeVisible();
    await modal.locator('#seDesktopDatum').fill(krankVon);
    await modal.locator('#seDesktopDatumBis').fill(krankBis);
    await modal.getByRole('button', { name: '+ Erfassen' }).click();
    await expect(eintragZeile(modal, krankVon)).toContainText(/Krank/);
    await expect(eintragZeile(modal, krankBis)).toContainText(/Krank/);
    await modal.getByRole('button', { name: 'Schließen' }).click();
});

test('Sollzeit und Urlaubsanspruch in den Mitarbeiterdaten', anleitung('#ze-sollzeit', '#ze-urlaub'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await verwaltungBereich(page, 'Benutzer');
    const datenOeffnen = async () => {
        const zeile = page.locator('main').locator('div, tr, li')
            .filter({ hasText: seed.monteur.username })
            .filter({ has: page.getByRole('button', { name: 'Daten', exact: true }) }).last();
        await zeile.getByRole('button', { name: 'Daten', exact: true }).click();
        const dialog = page.locator('.modal-overlay:visible, .kunde-form-overlay:visible')
            .filter({ has: page.getByRole('heading', { name: `Mitarbeiterdaten - ${seed.monteur.username}` }) });
        await expect(dialog).toBeVisible();
        return dialog;
    };

    let dialog = await datenOeffnen();
    for (const tag of ['Mo', 'Di', 'Mi', 'Do', 'Fr']) await expect(dialog.getByRole('checkbox', { name: tag, exact: true })).toBeChecked();
    const urlaub = dialog.locator('#upUrlaub');
    await expect(urlaub).toHaveValue('30');
    await urlaub.fill('28');
    await dialog.getByRole('button', { name: 'Speichern' }).click();
    await expect(dialog).toBeHidden();

    try {
        await kopfmenue(page, 'Zeitverwaltung', 'Stundenauswertung');
        const auswertung = page.locator('.modal-overlay:visible').filter({ has: page.getByRole('heading', { name: 'Stundenauswertung' }) });
        await expect(auswertung).toContainText(/Urlaub: 0\/28/);
        await auswertung.getByRole('button', { name: 'Schließen' }).click();
    } finally {
        await verwaltungBereich(page, 'Benutzer');
        dialog = await datenOeffnen();
        await dialog.locator('#upUrlaub').fill('30');
        await dialog.getByRole('button', { name: 'Speichern' }).click();
        await expect(dialog).toBeHidden();
    }
});

test('Zeiterfassungs-Einstellungen: Feiertage, Erfassungstypen, Gleitzeit, Jahreswechsel',
    anleitung('#ze-feiertage', '#ze-gleitzeit', '#ze-jahreswechsel', '#ze-kategorien'),
    async ({ page, seed }) => {
        await loginUi(page, seed.admin);
        await verwaltungBereich(page, 'Zeiterfassung');
        const main = page.locator('main');
        await expect(main.getByRole('heading', { name: 'Gesetzliche Feiertage Bayern' + ' ' + new Date().getFullYear() })).toBeVisible();
        await expect(main.getByRole('checkbox', { name: /Gleitzeitkonto aktivieren/ })).toBeChecked();
        await expect(main.getByRole('checkbox', { name: /§ 16 ArbZG/ })).toBeVisible();

        const jahr = new Date().getFullYear();
        const feiertag = `Klicktest Betriebsfeier ${Date.now()}`;
        await main.locator('#neuFeiertag_datum').fill(`${jahr}-07-17`);
        await main.locator('#neuFeiertag_name').fill(feiertag);
        await main.getByRole('button', { name: '+ Hinzufügen' }).click();
        const ftZeile = main.locator('#feiertageSection div').filter({ hasText: feiertag }).last();
        await expect(ftZeile).toContainText(`${jahr}-07-17`);
        await ftZeile.getByTitle('Entfernen').click();
        await expect(main.locator('#feiertageSection')).not.toContainText(feiertag);

        const typ = `berufsschule${Date.now() % 100000}`;
        await main.getByPlaceholder('Typ-Name, z.B. Berufsschule').fill(typ);
        await main.getByRole('button', { name: 'Hinzufügen', exact: true }).click();
        const typZeile = main.locator('#seCustomTypenList > div').filter({ hasText: new RegExp(typ, 'i') });
        await expect(typZeile).toHaveCount(1);
        const modal = await stundenerfassungOeffnen(page);
        await expect(modal.locator('#seDesktopTyp option', { hasText: new RegExp(typ, 'i') })).toHaveCount(1);
        await modal.getByRole('button', { name: 'Schließen' }).click();
        await verwaltungBereich(page, 'Zeiterfassung');
        page.once('dialog', (d) => d.accept());
        await main.locator('#seCustomTypenList > div').filter({ hasText: new RegExp(typ, 'i') }).getByRole('button', { name: 'Entfernen' }).click();
        await expect(main.locator('#seCustomTypenList')).not.toContainText(new RegExp(typ, 'i'));

        await main.getByRole('button', { name: '🗓️ Jahreswechsel-Assistent öffnen' }).click();
        const jw = page.locator('#jahreswechselModal');
        await expect(jw).toBeVisible();
        await expect(jw.locator('#jwModalBody')).toContainText(seed.monteur.username);
        await expect(jw.locator('#jwModalBody')).toContainText(/Gleitzeit/);
        await jw.getByRole('button', { name: /Abbrechen|Schließen|✕/ }).first().click();
        await expect(jw).toBeHidden();
    });

test('Zeitübersicht und Stundenauswertung für berechtigte Personen', anleitung('#ze-verwaltung', '#ze-auswertung', '#ze-gleitzeit'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await kopfmenue(page, 'Zeitverwaltung', 'Zeitübersicht');
    const uebersicht = page.locator('.modal-overlay:visible').filter({ has: page.getByRole('heading', { name: 'Zeitübersicht Mitarbeiter' }) });
    await expect(uebersicht.getByRole('row').filter({ hasText: seed.monteur.username }).first()).toBeVisible();
    const monat = await uebersicht.locator('strong').first().textContent();
    await uebersicht.getByRole('button', { name: '‹ Vormonat' }).click();
    await expect(uebersicht.locator('strong').first()).not.toHaveText(monat);
    await uebersicht.getByRole('button', { name: 'Nächster ›' }).click();
    await expect(uebersicht.locator('strong').first()).toHaveText(monat);
    for (const ansicht of ['👷 Je Monteur', '📅 Je Tag', '📊 Übersicht']) {
        await uebersicht.getByRole('button', { name: ansicht }).click();
        await expect(uebersicht).toContainText(seed.monteur.username);
    }
    await expect(uebersicht.getByRole('button', { name: /PDF Export/ })).toBeVisible();
    await uebersicht.getByRole('button', { name: 'Schließen' }).click();
    await expect(uebersicht).toBeHidden();

    await kopfmenue(page, 'Zeitverwaltung', 'Stundenauswertung');
    const auswertung = page.locator('.modal-overlay:visible').filter({ has: page.getByRole('heading', { name: 'Stundenauswertung' }) });
    await expect(auswertung.locator('strong', { hasText: seed.monteur.username }).first()).toBeVisible();
    await expect(auswertung).toContainText(/Gleitzeit: [-+]?\d/);
    await expect(auswertung.getByRole('button', { name: '📄 PDF Export' })).toBeVisible();
    await auswertung.getByRole('combobox').first().selectOption({ label: seed.monteur.username });
    await expect(auswertung.locator('strong', { hasText: seed.monteur.username }).first()).toBeVisible();
    await expect(auswertung.getByRole('button', { name: 'Nachtragen' })).toBeVisible();
    await auswertung.getByRole('button', { name: 'Schließen' }).click();
    await expect(auswertung).toBeHidden();
});
