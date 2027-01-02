import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

// AP-19: Kurzbericht der Datenbankwartung im Laufprotokoll und Baseline-Text.
const app = await readFile(new URL('../../public/script.js', import.meta.url), 'utf8');

function funktion(quelle, name) {
  const start = quelle.indexOf(`function ${name}(`);
  assert.ok(start >= 0, `${name} fehlt`);
  let tiefe = 0;
  for (let i = quelle.indexOf('{', start); i < quelle.length; i++) {
    if (quelle[i] === '{') tiefe++;
    if (quelle[i] === '}' && --tiefe === 0) return quelle.slice(start, i + 1);
  }
  throw new Error(`${name} nicht abgeschlossen`);
}

const ctx = { esc: (s) => String(s), uebFormatZeitpunkt: (s) => s, UEB_JOB_LABEL: { db_wartung: 'Datenbankwartung' } };
vm.createContext(ctx);
vm.runInContext(['uebProbeBericht', 'uebWartungBericht', 'uebLaufZeile', 'uebLaufIdText', 'uebUebersprungenText'].map(n => funktion(app, n)).join('\n'), ctx);

test('SQLite-Bericht nennt Größe, freien Anteil und VACUUM-Ergebnis', () => {
  assert.equal(ctx.uebWartungBericht({ treiber: 'sqlite', groesseKb: 2048, freiAnteilProzent: 3, vacuum: 'nein' }),
    'SQLite geprüft: 2 MB, 3 % frei, kein VACUUM nötig');
  assert.equal(ctx.uebWartungBericht({ treiber: 'sqlite', groesseKb: 3072, freiAnteilProzent: 40, vacuum: 'ausgefuehrt', groesseNachherKb: 1536 }),
    'SQLite geprüft: 3 MB, 40 % frei, VACUUM → 1,5 MB');
  assert.match(ctx.uebWartungBericht({ treiber: 'sqlite', groesseKb: 1024, freiAnteilProzent: 25, vacuum: 'uebersprungen_gesperrt' }), /ausgelassen \(gesperrt\)/);
});

test('PostgreSQL-Bericht nennt Tabellen, tote Zeilen und ungenutzte Indizes', () => {
  assert.equal(ctx.uebWartungBericht({ treiber: 'pgsql', groesseKb: 10240, tabellen: 40, toteZeilenAnteilProzent: 2, ungenutzteIndizes: 1 }),
    'PostgreSQL analysiert: 10 MB, 40 Tabellen, 2 % tote Zeilen, 1 ungenutzte Indizes');
  assert.equal(ctx.uebWartungBericht({}), '', 'Läufe ohne Kennzahlen');
});

test('Laufzeile zeigt den Wartungsbericht nur bei Erfolg', () => {
  const k = { treiber: 'sqlite', groesseKb: 1024, freiAnteilProzent: 0, vacuum: 'nein' };
  assert.match(ctx.uebLaufZeile({ job: 'db_wartung', status: 'erfolg', ausloeser: 'planer', kennzahlen: k }), /SQLite geprüft/);
  assert.match(ctx.uebLaufZeile({ job: 'db_wartung', status: 'fehler', meldung: 'Integritätsfehler', kennzahlen: k }), /Integritätsfehler/);
});

test('Baseline-Text unterscheidet Wartung und Probe', () => {
  assert.equal(ctx.uebUebersprungenText('db_wartung'), 'Wartung ab morgen');
  assert.equal(ctx.uebUebersprungenText('probe_wiederherstellung'), 'Probe ab nächstem Monat');
});

// AP-17: Laufzeile nennt die Request-/Correlation-ID, wenn vorhanden (Altläufe ohne ID unverändert).
test('Laufzeile zeigt die Anfrage-ID nur, wenn der Lauf eine hat', () => {
  const lauf = { job: 'sicherung', status: 'fehler', meldung: 'Tagessicherung fehlgeschlagen.' };
  assert.match(ctx.uebLaufZeile({ ...lauf, requestId: '0123456789abcdef' }), /ID 0123456789abcdef/);
  assert.doesNotMatch(ctx.uebLaufZeile(lauf), /ID /);
});
