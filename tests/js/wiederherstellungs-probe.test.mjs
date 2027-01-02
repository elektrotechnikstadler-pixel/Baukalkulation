import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

// AP-15: Kurzbericht der Wiederherstellungs-Probe im Laufprotokoll.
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

const ctx = { esc: (s) => String(s), uebFormatZeitpunkt: (s) => s, UEB_JOB_LABEL: { probe_wiederherstellung: 'Wiederherstellungs-Probe' } };
vm.createContext(ctx);
vm.runInContext(['uebProbeBericht', 'uebLaufIdText', 'uebLaufZeile'].map(n => funktion(app, n)).join('\n'), ctx);

test('Bericht nennt Ziel, Tabellen, Zeilen und Benutzer', () => {
  const text = ctx.uebProbeBericht({ sicherungTag: '2027-01-01', ziel: 'pgsql', tabellenGeprueft: 42, zeilenGeprueft: 12345, benutzerGeprueft: 3 });
  assert.equal(text, 'Sicherung 2027-01-01 in PostgreSQL wiederhergestellt: 42 Tabellen, 12.345 Zeilen, 3 Benutzer geprüft');
  assert.equal(ctx.uebProbeBericht({ sicherungTag: '2027-01-01', tabellen: 5 }), '', 'alte Läufe ohne Restore-Kennzahlen');
});

test('Laufzeile zeigt Bericht nur bei erfolgreicher Probe', () => {
  const k = { sicherungTag: '2027-01-01', ziel: 'sqlite', tabellenGeprueft: 1, zeilenGeprueft: 2, benutzerGeprueft: 1 };
  assert.match(ctx.uebLaufZeile({ job: 'probe_wiederherstellung', status: 'erfolg', ausloeser: 'planer', kennzahlen: k }), /in SQLite wiederhergestellt/);
  assert.match(ctx.uebLaufZeile({ job: 'probe_wiederherstellung', status: 'fehler', meldung: 'Abweichung', kennzahlen: k }), /Abweichung/);
  assert.match(ctx.uebLaufZeile({ job: 'sicherung', status: 'erfolg', ausloeser: 'planer', kennzahlen: k }), /planer/);
});
