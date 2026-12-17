// ============================================================
// module.spec.mjs – Anleitung „Zusatzmodule“: Aktivierung, Lexware Office, Wissenssammlung, VDE 0100
// (Desktop/Tablet). Lexware Office läuft gegen die Aufzeichnungen in tests/fixtures/lexoffice/fake
// (Schlüssel „fake-ok“) – die echte API wird nie aufgerufen.
// ============================================================

import {
    test, expect, loginUi, anleitung, adminApi, einstellungenSetzen, seitenleiste, seitenleisteOeffnen,
    seitenleisteSchliessen, verwaltungBereich, projektOeffnen, serverfehlerErwarten,
} from './fixtures.mjs';

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.metadata.ui === 'mobile', 'Desktop-Oberfläche');
});

const LEX = 'module&module=lexoffice&sub=';

async function lexwareZuruecksetzen(bkApp) {
    const api = await adminApi(bkApp);
    await api.post('save_settings', { modul_lexoffice: true }).catch(() => {});
    await api.post(`${LEX}modus_setzen`, { modus: 'baukalkulation' }).catch(() => {});
    await api.post('save_settings', { modul_lexoffice: false, lexoffice_api_key: '' }).catch(() => {});
}

test('Module in der Verwaltung ein- und ausschalten', anleitung('#module', '#mod-uebersicht'), async ({ page, seed, bkApp }) => {
    await loginUi(page, seed.admin);
    await verwaltungBereich(page, 'Module');
    const main = page.locator('main');
    await expect(main.getByRole('heading', { name: 'Module ein-/ausschalten' })).toBeVisible();
    for (const modul of ['DIN EN 1090', 'Lagerbestand / Lagerhaltung', 'Aufmaß', 'VDE 0100 Prüfprotokolle', 'Wissenssammlung (Notizen, Dokumente, Links)', 'Lexware Office (Schnittstelle)']) {
        await expect(main.getByRole('checkbox', { name: modul, exact: true })).toHaveCount(1);
    }
    await expect(main.getByRole('checkbox', { name: 'Stundenauswertung', exact: true })).toHaveCount(1);

    const vde = main.getByRole('checkbox', { name: 'VDE 0100 Prüfprotokolle' });
    await expect(vde).not.toBeChecked();
    try {
        await vde.check();
        await page.reload();
        await expect(page.locator('body')).toHaveAttribute('data-app-bereit', '1');
        await seitenleisteOeffnen(page);
        await expect(page.getByRole('navigation', { name: 'Hauptnavigation' }).getByRole('button', { name: /VDE 0100/ })).toBeVisible();
        await seitenleisteSchliessen(page);
    } finally {
        await einstellungenSetzen(bkApp, { modul_vde0100: false });
    }
});

test('Lexware Office einrichten: Schlüssel, Verbindung, Kunden, Betriebsart', anleitung('#lexware', '#lexware-kunden', '#lexware-abgleich'), async ({ page, seed, bkApp }) => {
    await einstellungenSetzen(bkApp, { modul_lexoffice: true });
    try {
        await loginUi(page, seed.admin);
        await verwaltungBereich(page, 'Schnittstellen (KI, OCI, Lexware)');
        const main = page.locator('main');
        await expect(main.getByRole('heading', { name: '🧾 Lexware Office (ehem. lexoffice)' })).toBeVisible();
        await expect(main.locator('#lexofficeErgebnis')).toHaveText('Schlüssel fehlt.');
        await expect(main.getByRole('button', { name: 'Verbindung testen' })).toBeDisabled();

        await main.locator('#settLexofficeKey').fill('fake-ok');
        await main.locator('#settLexofficeKey').press('Tab');
        await expect(main.getByRole('button', { name: 'Verbindung testen' })).toBeEnabled();
        await main.getByRole('button', { name: 'Verbindung testen' }).click();
        await expect(main.locator('#lexofficeErgebnis')).toContainText('✓ Verbunden mit Musterbau Test GmbH');

        await verwaltungBereich(page, 'Schnittstellen (KI, OCI, Lexware)');
        await main.getByRole('button', { name: 'Kunden abgleichen…' }).click();
        const abgleich = page.locator('.kunde-form-overlay').filter({ has: page.getByRole('heading', { name: 'Kunden mit Lexware Office abgleichen' }) });
        await expect(abgleich).toContainText(seed.kunde.firma);
        await abgleich.getByRole('button', { name: 'Schließen' }).click();
        await expect(abgleich).toBeHidden();

        page.once('dialog', (d) => d.accept());
        await main.getByRole('radio', { name: /^Lexware Office/ }).check();
        await expect(main).toContainText('Belege offener Projekte werden stündlich automatisch mit Lexware Office abgeglichen');

        await seitenleiste(page, 'Kundenstamm');
        await page.getByRole('button', { name: '+ Neuer Kunde' }).click();
        const form = page.locator('#kundeFormOverlay');
        await expect(form.locator('#kfLand')).toHaveValue('DE');
        await expect(form.getByText('USt-IdNr.')).toBeVisible();
        await expect(form.getByText('Leitweg-ID (öffentliche Auftraggeber)')).toBeVisible();
        await form.getByRole('button', { name: 'Abbrechen' }).click();
    } finally {
        await lexwareZuruecksetzen(bkApp);
    }
});

test('Lexware Office: Projekt übertragen, Ablehnung mit Anpassungsvorschlag, Belege abgleichen',
    anleitung('#lexware-projekt', '#lexware-fehler', '#lexware-belege'),
    async ({ page, seed, bkApp }) => {
        const api = await adminApi(bkApp);
        await api.post('save_settings', { modul_lexoffice: true, lexoffice_api_key: 'fake-ok' });
        await api.post(`${LEX}verbindung_testen`, {});
        await api.post(`${LEX}modus_setzen`, { modus: 'lexware' });
        const { data } = await api.post('load');
        const projekt = data.baustellen.find((b) => b.id === seed.projekt.id);
        projekt.material = [{ id: 1, bezeichnung: 'NYM-J 3x1,5', anzahl: 100, einheit: 'm', ek: 0.88, aufschlag: 25 }];
        await api.post('save', { data, baseRev: data.rev ?? null });
        try {
            serverfehlerErwarten(page, /sub=projekt_senden/);
            await loginUi(page, seed.admin);
            await projektOeffnen(page, seed.projekt.name);

            await page.getByRole('button', { name: 'Weitere Aktionen' }).first().click();
            await page.getByRole('button', { name: 'An Lexware übertragen' }).click();
            const dialog = page.locator('#lexProjektOverlay');
            await expect(dialog.getByRole('heading', { name: `An Lexware Office übertragen – ${seed.projekt.name}` })).toBeVisible();
            const pos = dialog.locator('input[data-pos]');
            await expect(dialog.getByRole('row').filter({ hasText: 'NYM-J 3x1,5' })).toHaveCount(1);
            await dialog.getByRole('button', { name: 'Alle abwählen' }).click();
            await expect(pos.first()).not.toBeChecked();
            await dialog.getByRole('button', { name: 'Alle auswählen' }).click();
            await expect(pos.first()).toBeChecked();
            await dialog.getByRole('radio', { name: 'Rechnungsentwurf' }).check();
            await dialog.getByRole('button', { name: 'Vorschau' }).click();
            await expect(dialog.getByRole('heading', { name: /^Vorschau: Teilrechnung \(Entwurf\)/ })).toBeVisible();

            await dialog.getByRole('button', { name: 'Übertragen' }).click();
            await expect(dialog).toContainText('Was ist anzupassen?');
            await expect(dialog).toContainText('Lexware Office hat die Anfrage abgelehnt.');
            await expect(dialog).toContainText('in Lexware Office wurde nichts angelegt');
            await expect(dialog.getByRole('button', { name: 'Kunde bearbeiten' })).toBeVisible();
            await dialog.getByRole('button', { name: 'Zurück' }).click();
            await expect(dialog.getByRole('button', { name: 'Vorschau' })).toBeVisible();
            await dialog.getByRole('button', { name: 'Abbrechen' }).click();
            await expect(dialog).toBeHidden();

            const lexZeile = page.locator('main').getByRole('row').filter({ hasText: 'Lexware Office' }).filter({ has: page.getByRole('button', { name: 'Mit Lexware abgleichen' }) });
            await expect(lexZeile.getByRole('button', { name: 'Abschlag in Lexware erstellen' })).toBeVisible();
            await lexZeile.getByRole('button', { name: 'Mit Lexware abgleichen' }).click();
            await expect(page.getByText(/Lexware-Abgleich: \d+ Belege geprüft/)).toBeVisible();
        } finally {
            await lexwareZuruecksetzen(bkApp);
        }
    });

test('Wissenssammlung: Notiz anlegen und finden', anleitung('#wissen'), async ({ page, seed, bkApp }) => {
    await einstellungenSetzen(bkApp, { modul_wissen: true });
    try {
        await loginUi(page, seed.admin);
        await seitenleiste(page, '📚 Wissenssammlung');
        await expect(page.getByRole('heading', { name: '📚 Wissenssammlung' })).toBeVisible();

        const titel = `Klicktest Wissen ${Date.now()}`;
        await page.getByRole('button', { name: '📝 Notiz', exact: true }).click();
        const form = page.locator('.wi-form').locator('..');
        await expect(page.getByRole('heading', { name: '📝 Notiz anlegen' })).toBeVisible();
        await form.locator('[data-x="titel"]').fill(titel);
        await form.locator('[data-x="inhalt"]').fill('Isolationswiderstand mindestens 1 MΩ.');
        await form.locator('[data-x="tags"]').fill('klicktest, messung');
        await form.getByRole('button', { name: 'Speichern' }).click();
        await expect(page.getByRole('heading', { name: '📝 Notiz anlegen' })).toBeHidden();
        await expect(page.locator('main')).toContainText(titel);

        const suche = page.locator('main').getByRole('searchbox').or(page.locator('main input[type="search"]')).first();
        await suche.fill('xyz-nicht-vorhanden');
        await expect(page.locator('main')).not.toContainText(titel);
        await suche.fill('Isolationswiderstand');
        await expect(page.locator('main')).toContainText(titel);
        await expect(page.getByRole('button', { name: /⚙️ Filter/ })).toBeVisible();
    } finally {
        await einstellungenSetzen(bkApp, { modul_wissen: false });
    }
});

test('VDE 0100: Prüfprotokoll anlegen', anleitung('#vde0100'), async ({ page, seed, bkApp }) => {
    await einstellungenSetzen(bkApp, { modul_vde0100: true });
    try {
        await loginUi(page, seed.admin);
        await seitenleiste(page, '⚡ VDE 0100');
        await expect(page.getByRole('heading', { name: '⚡ VDE 0100 Prüfprotokolle' })).toBeVisible();
        await page.getByRole('button', { name: '+ Neues Protokoll' }).click();
        await expect(page.getByRole('heading', { name: 'Neues Prüfprotokoll' })).toBeVisible();
        const titel = `Klicktest Erstprüfung ${Date.now()}`;
        await page.locator('#vdeTitel').fill(titel);
        await page.getByRole('button', { name: '💾 Speichern' }).click();
        await expect(page.getByRole('heading', { name: titel })).toBeVisible();
        await expect(page.getByRole('button', { name: '+ Gebäude' })).toBeVisible();
        await expect(page.getByRole('button', { name: '🔒 Fixieren' })).toBeVisible();
        await page.getByRole('button', { name: '← Zurück' }).click();
        await expect(page.locator('main')).toContainText(titel);
    } finally {
        await einstellungenSetzen(bkApp, { modul_vde0100: false });
    }
});
