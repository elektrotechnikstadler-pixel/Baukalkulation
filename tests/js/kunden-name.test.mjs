import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

// AP-20261119 B4/B5: Kundenname-Auflösung und tokenweise Suche
// (Helfer in public/uebersicht-summen.js).
const script = await readFile(new URL('../../public/uebersicht-summen.js', import.meta.url), 'utf8');
const ctx = {};
ctx.window = ctx;
ctx.globalThis = ctx;
vm.createContext(ctx);
vm.runInContext(script, ctx, { filename: 'public/uebersicht-summen.js' });

const kunden = [
  { id: 1, firma: 'Meier Bau GmbH', vorname: 'Hans', nachname: 'Meier' },
  { id: '2', firma: '', vorname: 'Anna', nachname: 'Schulz' },
  { id: 3, firma: '  ', vorname: '', nachname: 'Krause' },
];

test('Anzeigename: Firma vor Vorname/Nachname', () => {
  assert.equal(ctx.bkKundeAnzeigeName(kunden[0]), 'Meier Bau GmbH');
  assert.equal(ctx.bkKundeAnzeigeName(kunden[1]), 'Anna Schulz');
  assert.equal(ctx.bkKundeAnzeigeName(kunden[2]), 'Krause');
  assert.equal(ctx.bkKundeAnzeigeName(null), '');
});

test('kundeId wird per String(id) normalisiert (E-096)', () => {
  assert.equal(ctx.bkKundeNameFuerId(kunden, '1'), 'Meier Bau GmbH');
  assert.equal(ctx.bkKundeNameFuerId(kunden, 2), 'Anna Schulz');
  const idx = ctx.bkKundenNamenIndex(kunden);
  assert.equal(idx[String(1)], 'Meier Bau GmbH');
  assert.equal(idx[String(2)], 'Anna Schulz');
});

test('ohne oder mit unbekanntem Kunden: leerer Name', () => {
  assert.equal(ctx.bkKundeNameFuerId(kunden, null), '');
  assert.equal(ctx.bkKundeNameFuerId(kunden, ''), '');
  assert.equal(ctx.bkKundeNameFuerId(kunden, 99), '');
  assert.equal(ctx.bkKundeNameFuerId(undefined, 1), '');
});

test('tokenweise Suche trifft Kundenname über mehrere Felder', () => {
  const felder = ['Dachsanierung', 'P-2026-01', 'Meier Bau GmbH'];
  assert.equal(ctx.bkSucheTokenTreffer('meier dach', felder), true);
  assert.equal(ctx.bkSucheTokenTreffer('  ', felder), true);
  assert.equal(ctx.bkSucheTokenTreffer('schulz', felder), false);
  assert.equal(ctx.bkSucheTokenTreffer('2026 MEIER', felder), true);
});

test('Summen bleiben mit zusätzlichem Feld kunde unverändert', () => {
  const basis = [
    { id: 'P1', parentId: null, isSub: false, excluded: false, ms: 100, as: 50, ps: 10, abs: 20, g: 160, gewinn: 30 },
    { id: 'S1', parentId: 'P1', isSub: true, excluded: false, ms: 40, as: 10, ps: 5, abs: 3, g: 55, gewinn: 8 },
  ];
  const mitKunde = basis.map((r, i) => ({ ...r, kunde: i ? '' : 'Meier Bau GmbH' }));
  assert.deepEqual({ ...ctx.bkUebersichtSummen(mitKunde, null) }, { ...ctx.bkUebersichtSummen(basis, null) });
  assert.deepEqual({ ...ctx.bkUebersichtSummen(mitKunde, ['S1']) }, { ...ctx.bkUebersichtSummen(basis, ['S1']) });
});
