// ============================================================
// anleitung.spec.mjs – Bedienungsanleitung: Wächter + Filter/Inhaltsverzeichnis
// ============================================================
// 1. Wächter (nur chromium-desktop): Jeder Anker der Bedienungsanleitung
//    (section id + h3 id) ist in tests/e2e/anleitung-abdeckung.json einer
//    vorhandenen Spec zugeordnet, und diese Spec nennt den Anker in einer
//    Test-Annotation (anleitung('#anker')). Neue Kapitel ohne Klicktest → rot.
// 2. Die Anleitung selbst: Volltextfilter, Themen-Chips, Inhaltsverzeichnis,
//    Sprung auf ausgefilterte Anker, Version aus der Installation.
// ============================================================

import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { test, expect, loginUi } from './fixtures.mjs';

const HIER = path.dirname(fileURLToPath(import.meta.url));
const ROOT = path.resolve(HIER, '..', '..');
const VERSION = fs.readFileSync(path.join(ROOT, 'VERSION'), 'utf8').trim();

function ankerDerAnleitung() {
    const html = fs.readFileSync(path.join(ROOT, 'public', 'bedienungsanleitung.html'), 'utf8');
    return [...html.matchAll(/<(?:section|h3) id="([^"]+)"/g)].map((m) => `#${m[1]}`);
}

test.describe('Bedienungsanleitung', () => {
    test('Wächter: jeder Anker ist einem Klicktest zugeordnet', async ({}, testInfo) => {
        test.skip(testInfo.project.name !== 'chromium-desktop', 'Dateiprüfung – einmal je Lauf genügt');
        const anker = ankerDerAnleitung();
        const zuordnung = JSON.parse(fs.readFileSync(path.join(HIER, 'anleitung-abdeckung.json'), 'utf8'));
        delete zuordnung.$kommentar;

        expect(new Set(anker).size, 'Anker doppelt vergeben').toBe(anker.length);
        expect(anker.filter((a) => !(a in zuordnung)), 'Anker ohne Klicktest-Zuordnung').toEqual([]);
        expect(Object.keys(zuordnung).filter((a) => !anker.includes(a)), 'Zuordnung für nicht (mehr) vorhandenen Anker').toEqual([]);

        const fehler = [];
        for (const [a, dateien] of Object.entries(zuordnung)) {
            if (!Array.isArray(dateien) || dateien.length === 0) { fehler.push(`${a}: keine Spec`); continue; }
            for (const datei of dateien) {
                const voll = path.join(HIER, datei);
                if (!fs.existsSync(voll)) { fehler.push(`${a}: ${datei} fehlt`); continue; }
                if (!fs.readFileSync(voll, 'utf8').includes(`'${a}'`)) fehler.push(`${a}: ${datei} nennt den Anker in keinem Test`);
            }
        }
        expect(fehler).toEqual([]);
    });

    test('Volltextfilter, Themen-Chips und Inhaltsverzeichnis', async ({ page }) => {
        await page.goto('/bedienungsanleitung.html');
        await expect(page.locator('[data-app-version]').first()).toHaveText(VERSION);

        const inhalt = page.getByRole('navigation', { name: 'Inhaltsverzeichnis' });
        if (!(await inhalt.getByRole('link', { name: 'NAS-Abgleich' }).isVisible())) {
            await inhalt.getByText('Inhalt', { exact: true }).click(); // auf dem Smartphone eingeklappt
        }
        await expect(inhalt.getByRole('link', { name: /^\d+\. Zusatzmodule$/ })).toBeVisible();
        await expect(inhalt.getByRole('link', { name: 'NAS-Abgleich' })).toBeVisible();

        const suche = page.getByRole('searchbox', { name: 'Anleitung durchsuchen' });
        const status = page.locator('#filterStatus');
        await suche.fill('Gleitzeitkonto');
        await expect(status).toHaveText(/\d+ Abschnitte? in \d+ Kapiteln?/);
        await expect(page.getByRole('heading', { name: 'Gleitzeitkonto', exact: true })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'NAS-Abgleich' })).toBeHidden();
        await expect(inhalt.getByRole('link', { name: 'NAS-Abgleich' })).toBeHidden();
        await expect(page.locator('mark.treffer').first()).toBeVisible();
        await expect(page).toHaveURL(/\?q=Gleitzeitkonto/);

        // Umlaut-tolerant: „ueberwachung“ findet „Überwachung“
        await suche.fill('ueberwachung ampel');
        await expect(page.getByRole('heading', { name: 'Bereich „Überwachung“ und Ampel je Job' })).toBeVisible();

        await suche.fill('xyzkeintreffer');
        await expect(page.getByText('Keine Treffer für diese Suche.')).toBeVisible();
        await page.getByRole('button', { name: 'Filter zurücksetzen' }).click();
        await expect(suche).toHaveValue('');
        await expect(page.getByRole('heading', { name: 'NAS-Abgleich' })).toBeAttached();
        await expect(page.getByRole('heading', { name: 'NAS-Abgleich' })).not.toBeHidden();

        const chips = page.getByRole('group', { name: 'Themenbereich' });
        await chips.getByRole('button', { name: 'Zusatzmodule' }).click();
        await expect(chips.getByRole('button', { name: 'Zusatzmodule' })).toHaveAttribute('aria-pressed', 'true');
        await expect(page.getByRole('heading', { name: 'VDE 0100 – Prüfprotokolle' })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'Gleitzeitkonto', exact: true })).toBeHidden();
        await suche.fill('Lexware');
        await expect(page.getByRole('heading', { name: 'Lexware Office – Einrichtung' })).toBeVisible();
        await expect(page.getByRole('heading', { name: 'VDE 0100 – Prüfprotokolle' })).toBeHidden();
        await suche.press('Escape');
        await expect(suche).toHaveValue('');
        await expect(chips.getByRole('button', { name: 'Alle' })).toHaveAttribute('aria-pressed', 'true');

        // Querverweis in ein ausgefiltertes Kapitel hebt den Filter auf
        await suche.fill('Arbeitszeit-Positionen');
        await expect(page.getByRole('heading', { name: 'Gleitzeitkonto', exact: true })).toBeHidden();
        await page.locator('main').getByRole('link', { name: 'Zeiterfassung', exact: true }).click();
        await expect(suche).toHaveValue('');
        await expect(page.getByRole('heading', { name: /^\d+\. Zeiterfassung \(Stunden\)$/ })).toBeInViewport();
    });

    test('Suchbegriff aus der Adresse wird übernommen', async ({ page }) => {
        await page.goto('/bedienungsanleitung.html?q=Urlaub&teil=zeit');
        await expect(page.getByRole('searchbox', { name: 'Anleitung durchsuchen' })).toHaveValue('Urlaub');
        await expect(page.getByRole('group', { name: 'Themenbereich' }).getByRole('button', { name: 'Zeit & Planung' }))
            .toHaveAttribute('aria-pressed', 'true');
        await expect(page.getByRole('heading', { name: 'Urlaub', exact: true })).toBeVisible();
        await expect(page.getByRole('heading', { name: /^\d+\. Projekte \(Baustellen\)$/ })).toBeHidden();
    });

    test('Anleitung öffnet aus der Fußzeile der App', async ({ page, seed }, testInfo) => {
        test.skip(testInfo.project.metadata.ui === 'mobile', 'Fußzeilen-Knopf gibt es nur am Desktop');
        await loginUi(page, seed.admin);
        const popup = page.waitForEvent('popup');
        await page.getByRole('button', { name: '📖 Bedienungsanleitung' }).click();
        const anleitungsSeite = await popup;
        await expect(anleitungsSeite).toHaveURL(/bedienungsanleitung\.html/);
        await expect(anleitungsSeite.getByRole('heading', { name: /Bedienungsanleitung/ })).toBeVisible();
        await anleitungsSeite.close();
    });
});
