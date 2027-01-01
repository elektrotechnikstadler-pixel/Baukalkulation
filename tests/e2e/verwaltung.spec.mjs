// ============================================================
// verwaltung.spec.mjs – Anleitung „Einstellungen & Rechte“, „Datensicherung & NAS“,
// „Überwachung & Systemmeldungen“, „Datensicherheit“, „Über“ (Desktop/Tablet)
// ============================================================

import fs from 'node:fs';
import { test, expect, loginUi, anleitung, kopfmenue, verwaltungBereich } from './fixtures.mjs';

test.beforeEach(({}, testInfo) => {
    test.skip(testInfo.project.metadata.ui === 'mobile', 'Desktop-Oberfläche');
});

const BEREICHE = ['Firma & Branding', 'Benutzer', 'Module', 'Anmeldung & Startseiten', 'Kunden- & Personalnummern',
    'Baustellen & Bereiche', 'Zeiterfassung', 'E-Mail (SMTP)', 'Schnittstellen (KI, OCI, Lexware)',
    'Datensicherung & NAS', 'Überwachung & Systemmeldungen', 'System & Update'];

test('Benutzer anlegen, Rechte pro Rolle und Baustellen-Sichtbarkeit',
    anleitung('#einstellungen', '#einst-benutzer', '#einst-sichtbarkeit'),
    async ({ page, seed }) => {
        await loginUi(page, seed.admin);
        await kopfmenue(page, 'Verwaltung', 'Benutzerverwaltung');
        const main = page.locator('main');
        await expect(main.getByRole('heading', { name: 'Benutzerverwaltung' })).toBeVisible();

        const neu = `kt${Date.now().toString(36)}`;
        await main.getByPlaceholder('Benutzername (min. 3)').fill(neu);
        await main.getByPlaceholder('Passwort (min. 6)').fill('Klicktest-Start-1');
        await main.getByPlaceholder('Kürzel (2 Buchst.)').fill('KT');
        await main.getByRole('button', { name: '+ Anlegen' }).click();
        const sichtNeu = page.locator('#visibilityEditor > *').filter({ hasText: neu });
        await expect(sichtNeu).toHaveCount(1);

        await expect(main.getByRole('heading', { name: 'Berechtigungen pro Rolle' })).toBeVisible();
        await expect(main.getByRole('heading', { name: 'Master-User' })).toBeVisible();
        await expect(main.getByRole('heading', { name: 'Normal-User' })).toBeVisible();

        // Sichtbarkeit: Monteur alle Baustellen entziehen, Suche prüfen und wieder freigeben
        const sicht = page.locator('#visibilityEditor > *').filter({ hasText: seed.monteur.username });
        await expect(sicht).toContainText('Alle Baustellen');
        await sicht.locator('.bs-md-display').click();
        await sicht.getByPlaceholder('Suchen…').fill(seed.projekt.name);
        await expect(sicht.getByRole('checkbox', { name: seed.projekt.name })).toBeChecked();
        await sicht.getByRole('button', { name: 'Keine', exact: true }).click();
        await expect(sicht.getByRole('checkbox', { name: seed.projekt.name })).not.toBeChecked();
        await expect(sicht.locator('.bs-md-summary')).toHaveText('Keine ausgewählt');
        await page.reload();
        await expect(page.locator('body')).toHaveAttribute('data-app-bereit', '1');
        await kopfmenue(page, 'Verwaltung', 'Benutzerverwaltung');
        await expect(sicht.locator('.bs-md-summary')).toHaveText('Keine ausgewählt');
        await sicht.locator('.bs-md-display').click();
        await sicht.getByRole('button', { name: 'Alle', exact: true }).click();
        await expect(sicht.locator('.bs-md-summary')).toHaveText('Alle Baustellen');

        // Angelegten Benutzer wieder löschen
        await main.locator('div').filter({ hasText: neu }).filter({ has: page.getByRole('button', { name: 'Löschen' }) }).last()
            .getByRole('button', { name: 'Löschen' }).click();
        const bestaetigen = page.getByRole('dialog').filter({ hasText: `Benutzer "${neu}" wirklich löschen?` });
        await bestaetigen.getByPlaceholder('LÖSCHEN').fill('LÖSCHEN');
        await bestaetigen.getByRole('button', { name: 'Löschen' }).click();
        await expect(sichtNeu).toHaveCount(0);
    });

test('Monteur sieht keine Verwaltungs-Menüs', anleitung('#einst-benutzer'), async ({ page, seed }) => {
    await loginUi(page, seed.monteur);
    const banner = page.getByRole('banner');
    await expect(page.getByRole('button', { name: 'Zeitverwaltung ▾', exact: true })).toBeVisible();
    for (const eintrag of ['Benutzerverwaltung', 'Allgemein', 'Speicherpfade', 'Update & Systeminfo']) {
        await expect(banner.getByRole('button', { name: eintrag, exact: true })).toHaveCount(0);
    }
});

test('Verwaltung → Allgemein: Bereiche, Suche und KI-Modell', anleitung('#einst-allgemein', '#einst-ki'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await verwaltungBereich(page, 'Firma & Branding');
    const main = page.locator('main');
    const nav = main.getByRole('navigation').filter({ has: page.getByRole('button', { name: 'Firma & Branding' }) });
    if (await nav.isVisible()) {
        for (const b of BEREICHE) await expect(nav.getByRole('button', { name: b, exact: true })).toBeVisible();
    }

    const suche = main.getByPlaceholder('Suchen… (z.B. SMTP, Personalnummer)');
    await suche.fill('SMTP');
    await expect(main.getByRole('heading', { name: '✉ E-Mail / SMTP' })).toBeVisible();
    await expect(main.getByPlaceholder('z.B. smtp.gmail.com')).toBeVisible();
    await suche.fill('');

    await verwaltungBereich(page, 'Schnittstellen (KI, OCI, Lexware)');
    await expect(main.getByRole('heading', { name: 'Gemini-Modell' })).toBeVisible();
    await expect(main.getByRole('heading', { name: 'Google Gemini API-Key' })).toBeVisible();
    await expect(main.getByPlaceholder('Oder Modell-ID manuell eingeben…')).toBeVisible();
    await main.getByRole('button', { name: 'Modelle laden' }).click();
    // Ohne gespeicherten Key (bzw. ohne Internet) erscheint eine Meldung statt einer Liste
    await expect(page.locator('#settGeminiModelleStatus')).not.toHaveText(/^$|werden geladen/);
});

test('System-Protokoll als CSV herunterladen (CSRF-Token per fetch)', anleitung('#datensicherheit'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await verwaltungBereich(page, 'System & Update');
    const download = page.waitForEvent('download');
    await page.locator('main').getByRole('button', { name: '⬇ CSV herunterladen (Excel)' }).click();
    const datei = await download;
    expect(datei.suggestedFilename()).toMatch(/^audit_log_.*\.csv$/);
    expect(fs.readFileSync(await datei.path(), 'utf8')).toContain('login');
});

test('Datensicherung & NAS: Zeitplan, NAS-Abgleich und Schlüssel', anleitung('#sicherung', '#sich-automatisch', '#sich-nas', '#sich-schluessel'),
    async ({ page, seed }) => {
        await loginUi(page, seed.admin);
        await verwaltungBereich(page, 'Datensicherung & NAS');
        const main = page.locator('main');
        await expect(main.getByText('Aufbewahrung (Tage)')).toBeVisible();
        await expect(main.getByRole('button', { name: '▶ Tageslauf jetzt ausführen' })).toBeVisible();
        await expect(main.getByText('Zeitplaner läuft nicht – automatische Sicherung inaktiv.')).toBeVisible();

        await expect(main.getByRole('heading', { name: '☁️ NAS-Abgleich' })).toBeVisible();
        await expect(main.getByRole('checkbox', { name: 'NAS-Abgleich aktivieren' })).toBeVisible();
        for (const k of ['💾 Speichern', '🔌 Verbindung testen', '▶ Jetzt abgleichen']) {
            await expect(main.getByRole('button', { name: k }).first()).toBeVisible();
        }

        await expect(main.getByRole('heading', { name: 'Schlüssel separat aufbewahren' })).toBeVisible();
        await main.getByRole('button', { name: '🔑 Schlüssel anzeigen' }).click();
        const dlg = page.locator('#secretKeyPasswortModal');
        await expect(dlg.getByRole('heading', { name: '🔑 Schlüssel anzeigen' })).toBeVisible();
        await dlg.locator('#secretKeyPasswortEingabe').fill('falsches-Passwort-1');
        await dlg.getByRole('button', { name: 'Bestätigen' }).click();
        await expect(dlg.locator('#secretKeyPasswortFehler')).not.toBeEmpty();
        await dlg.locator('#secretKeyPasswortEingabe').fill(seed.admin.password);
        await dlg.getByRole('button', { name: 'Bestätigen' }).click();
        await expect(dlg).toBeHidden();
        await expect(page.locator('#secretKeyStatus')).toContainText(/Schlüssel/);
    });

test('Manuelle Sicherung anlegen und umkehrbar wiederherstellen', anleitung('#sich-wiederherstellen', '#datensicherheit'),
    async ({ page, seed }) => {
        await loginUi(page, seed.admin);
        await page.getByRole('button', { name: '↻ Datensicherung' }).click();
        const modal = page.locator('#backupModal');
        await expect(modal.getByRole('heading', { name: 'Datensicherung' })).toBeVisible();
        const punkte = modal.locator('#backupList .backup-item');
        await expect(modal.locator('#backupList')).not.toContainText('Lade Sicherungen');
        const vorher = await punkte.count();

        await modal.locator('#backupNameInput').fill('Klicktest');
        await modal.getByRole('button', { name: 'Jetzt sichern' }).click();
        await expect(punkte).toHaveCount(vorher + 1);

        const download = page.waitForEvent('download');
        await modal.getByRole('button', { name: '💾 Als ZIP herunterladen' }).click();
        expect((await download).suggestedFilename()).toMatch(/\.zip$/);

        const meldungen = [];
        page.on('dialog', (d) => { meldungen.push(d.message()); d.accept(); });
        await punkte.first().getByRole('button', { name: 'Wiederherstellen' }).click();
        await expect(modal).toBeHidden();
        await expect.poll(() => meldungen.join('\n')).toContain('Sicherung erfolgreich wiederhergestellt');

        // Vor dem Zurückspielen wurde der aktuelle Stand automatisch gesichert
        await page.getByRole('button', { name: '↻ Datensicherung' }).click();
        await expect(modal.locator('#backupList')).not.toContainText('Lade Sicherungen');
        expect(await punkte.count()).toBeGreaterThan(vorher + 1);
        await modal.getByRole('button', { name: 'Schließen' }).click();
        await expect(page.getByRole('list', { name: 'Baustellen' })).toContainText(seed.projekt.name);
    });

test('Überwachung: roter Hinweis, Ampel, Testmail und Probe', anleitung('#ueberwachung', '#ueb-ampel', '#ueb-probe', '#ueb-testmail', '#ueb-meldungen', '#ueb-hinweis'),
    async ({ page, seed }) => {
        await loginUi(page, seed.admin);
        const hinweis = page.getByRole('alert').filter({ hasText: 'Zeitplaner läuft nicht' });
        await expect(hinweis).toBeVisible();
        await hinweis.getByRole('button', { name: 'Überwachung öffnen' }).click();

        const main = page.locator('main');
        await expect(main.getByRole('checkbox', { name: 'Überwachung aktivieren' })).toBeVisible();
        await expect(main.getByText(/inaktiv · 🟡 noch kein Lauf · 🟢 ok · 🔴 Störung/)).toBeVisible();
        for (const job of ['Serversicherung', 'Wiederherstellungs-Probe', 'Speicherplatz', 'Backup-E-Mail', 'Zeitplaner (Cron)', 'NAS-Abgleich']) {
            await expect(main.getByRole('cell', { name: job, exact: true }).first()).toBeVisible();
        }
        await expect(main.getByRole('heading', { name: 'Systemmeldungen', exact: true })).toBeVisible();
        await expect(main.getByRole('heading', { name: 'Laufprotokoll' })).toBeVisible();

        await main.getByRole('button', { name: '✉ Testmail senden' }).click();
        await expect(main.getByText('Keine Empfänger – bitte Adressen eintragen oder Admins eine E-Mail hinterlegen.')).toBeVisible();

        // Der Auftrag wird vom Zeitplaner abgearbeitet (läuft im Test nicht) – hier zählt die Annahme.
        const auftrag = page.waitForResponse((r) => r.url().includes('action=job_anfordern'));
        await main.getByRole('button', { name: '▶ Wiederherstellungs-Probe jetzt ausführen' }).click();
        expect((await (await auftrag).json()).ok).toBe(true);
        await expect(page.locator('#uebAktionStatus')).toHaveText('Wird angefordert…');
        await expect(page.locator('#uebProbeBtn')).toBeDisabled();

        await hinweis.getByRole('button', { name: 'Hinweis schließen' }).click();
        await expect(hinweis).toBeHidden();
        await page.reload();
        await expect(page.locator('body')).toHaveAttribute('data-app-bereit', '1');
        await expect(hinweis).toBeHidden();
    });

test('Über: Version, Copyright und Lizenzen', anleitung('#ueber'), async ({ page, seed }) => {
    await loginUi(page, seed.admin);
    await page.getByRole('button', { name: 'ℹ️ Über' }).click();
    const modal = page.locator('#ueberModal');
    await expect(modal.getByRole('heading', { name: 'ℹ️ Über Baukalkulation' })).toBeVisible();
    await expect(modal).toContainText(/Version \d+\.\d+\.\d+/);
    await expect(modal).toContainText('Sebastian Stadler');
    await expect(modal.getByRole('heading', { name: 'Verwendete Open-Source-Komponenten' })).toBeVisible();
    expect(await modal.locator('tbody tr').count()).toBeGreaterThan(0);
    await modal.getByRole('button', { name: 'Schließen' }).click();
    await expect(modal).toHaveCount(0);
});
