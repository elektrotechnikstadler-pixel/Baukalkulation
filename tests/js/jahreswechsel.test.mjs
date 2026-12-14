import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

// Jahreswechsel-Assistent: Quell-Jahr-Vorschlag und Übernahme betrieblicher Feiertage.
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

const ctx = {};
vm.createContext(ctx);
vm.runInContext(['_jwStandardQuelljahr', '_jwFeiertagZielDatum', '_jwFeiertageZusammenfuehren', '_awJahresAuswahl'].map(n => funktion(app, n)).join('\n'), ctx);

test('Quell-Jahr: im Januar das abgelaufene Jahr, im Dezember das laufende', () => {
  assert.equal(ctx._jwStandardQuelljahr(new Date(2027, 0, 8)), 2026);
  assert.equal(ctx._jwStandardQuelljahr(new Date(2026, 11, 20)), 2026);
});

test('Feiertag-Zieldatum: 29.02. wird in Nicht-Schaltjahren zum 28.02.', () => {
  assert.equal(ctx._jwFeiertagZielDatum('2026-12-24', 2027), '2027-12-24');
  assert.equal(ctx._jwFeiertagZielDatum('2028-02-29', 2029), '2029-02-28');
  assert.equal(ctx._jwFeiertagZielDatum('2027-02-28', 2028), '2028-02-28');
});

test('Feiertage zusammenführen: bereits gepflegte Ziel-Jahr-Einträge bleiben erhalten', () => {
  const bestehend = [
    { name: 'Betriebsausflug', datum: '2026-07-10' },
    { name: 'Brückentag', datum: '2027-05-07' },
    { name: 'Heiligabend alt', datum: '2027-12-24' },
  ];
  const neu = [{ name: 'Heiligabend', datum: '2027-12-24' }];
  assert.deepEqual(JSON.parse(JSON.stringify(ctx._jwFeiertageZusammenfuehren(bestehend, neu))), [
    { name: 'Betriebsausflug', datum: '2026-07-10' },
    { name: 'Brückentag', datum: '2027-05-07' },
    { name: 'Heiligabend', datum: '2027-12-24' },
  ]);
});

test('Auswertung-Jahresauswahl: Vorjahr bleibt nach dem Jahreswechsel wählbar, auch ohne Archiv', () => {
  const zeit = {
    monteur: { entries: [{ datum: '2026-11-03' }, { datum: '2026-12-22' }, { datum: '' }] },
    azubi: { entries: [{ datum: '2025-09-01' }, { datum: '9999-01-01' }] },
  };
  assert.deepEqual([...ctx._awJahresAuswahl([], zeit, 2027)], [2025, 2026, 2027]);
  assert.deepEqual([...ctx._awJahresAuswahl([{ archivedAt: '2024-05-02T10:00:00' }, {}], {}, 2027)], [2024, 2027]);
  assert.deepEqual([...ctx._awJahresAuswahl(undefined, undefined, 2027)], [2027]);
});
