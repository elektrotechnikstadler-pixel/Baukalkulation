import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const lesen = p => readFile(new URL('../../' + p, import.meta.url), 'utf8');
const js = await lesen('public/modules/wissen/wissen.js');

function lade(kundenData, baustellen) {
  const ctx = {
    kundenData, appData: { baustellen }, localStorage: { getItem: () => null, setItem() {} },
    document: { addEventListener() {}, getElementById: () => null, querySelector: () => null, querySelectorAll: () => [] },
  };
  ctx.window = ctx;
  vm.createContext(ctx);
  vm.runInContext(js, ctx, { filename: 'wissen.js' });
  return ctx.wissenModul;
}

const KUNDEN = [
  { id: 1, firma: 'Müller GmbH' },
  { id: 2, firma: '', vorname: 'Anna', nachname: 'Schmidt' },
];
const PROJEKTE = [
  { id: 10, name: 'Neubau Halle', kundeId: 1, projektNr: 'P-2026-07' },
  { id: 11, name: 'Sanierung Bad', kundeId: 2 },
  { id: 12, name: 'Altbau Müllerstraße', archiviert: true },
];
const kurz = t => Array.from(t, x => `${x.art}:${x.id}`);

test('Kunde/Projekt-Filter: Kundenname findet Kunde und dessen Projekte', () => {
  const w = lade(KUNDEN, PROJEKTE);
  assert.deepEqual(kurz(w.kpTreffer('müller')), ['kunde:1', 'projekt:10', 'projekt:12']);
  assert.deepEqual(kurz(w.kpTreffer('schmidt')), ['kunde:2', 'projekt:11']);
  const p = w.kpTreffer('schmidt')[1];
  assert.equal(p.info, 'Anna Schmidt', 'Projekt zeigt den Kunden');
});

test('Kunde/Projekt-Filter: Projektname, Projektnummer und mehrere Wörter', () => {
  const w = lade(KUNDEN, PROJEKTE);
  assert.deepEqual(kurz(w.kpTreffer('halle')), ['projekt:10']);
  assert.deepEqual(kurz(w.kpTreffer('p-2026')), ['projekt:10']);
  assert.deepEqual(kurz(w.kpTreffer('müller neubau')), ['projekt:10']);
  assert.match(w.kpTreffer('altbau')[0].info, /archiviert/);
  assert.equal(w.kpTreffer('gibtsnicht').length, 0);
});

test('Kunde/Projekt-Filter: ohne geladene Kunden bleiben Projekte suchbar', () => {
  const w = lade([], PROJEKTE);
  assert.deepEqual(kurz(w.kpTreffer('bad')), ['projekt:11']);
});

test('Kunde/Projekt-Filter: Suchfeld statt Auswahllisten, Badges filtern, aktiver Filter sichtbar', () => {
  assert.match(js, /id="wiKp"[^>]*placeholder="👤 Kunde oder 🏗 Projekt suchen …"/);
  assert.doesNotMatch(js, /id="wiKunde"|id="wiBaustelle"/);
  assert.match(js, /data-wi="filter-kunde" data-id="\$\{esc\(e\.kundeId\)\}"/);
  assert.match(js, /data-wi="filter-projekt" data-id="\$\{esc\(e\.baustelleId\)\}"/);
  // Chip liegt außerhalb des einklappbaren Bereichs
  assert.ok(js.indexOf('id="wiAktiv"') < js.indexOf('id="wiMehr"'));
});
