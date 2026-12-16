import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const lesen = p => readFile(new URL('../../' + p, import.meta.url), 'utf8');
const js = await lesen('public/positionen-verschieben.js');
const V = (() => { const ctx = {}; vm.createContext(ctx); vm.runInContext(js, ctx); return ctx.bkVerschieben; })();

const projekt = (id, extra = {}) => ({ id, material: [], arbeitszeit: [], pauschalen: [], matKategorien: [], nextMatId: 1, nextAzId: 1, nextPauschaleEntryId: 1, nextMatKatId: 1, ...extra });
const sichtbar = b => [...V.ohneKategorie(b), ...b.matKategorien.flatMap(k => b.material.filter(r => r.kategorieId === k.id))];

test('Material aus einer Kategorie bleibt im Ziel sichtbar (gleichnamige Kategorie wird angelegt)', () => {
  const src = projekt(1, { matKategorien: [{ id: 5, name: 'Verteiler' }], material: [{ id: 3, bezeichnung: 'LS 16A', kategorieId: 5 }] });
  const dest = projekt(2, { matKategorien: [{ id: 5, name: 'Beleuchtung' }], material: [{ id: 1, bezeichnung: 'Alt', kategorieId: null }], nextMatId: 2, nextMatKatId: 6 });
  const item = V.position(src, dest, 'material', 3);
  assert.equal(src.material.length, 0);
  assert.equal(item.id, 2);
  const kat = dest.matKategorien.find(k => k.name === 'Verteiler');
  assert.ok(kat, 'Kategorie im Ziel angelegt');
  assert.equal(kat.id, 6);
  assert.equal(item.kategorieId, 6, 'nicht die fremde ID 5 (= Beleuchtung im Ziel)');
  assert.ok(sichtbar(dest).includes(item));
});

test('Vorhandene gleichnamige Kategorie im Ziel wird genutzt (ohne Groß-/Kleinschreibung)', () => {
  const src = projekt(1, { matKategorien: [{ id: 1, name: 'Kabel' }], material: [{ id: 1, kategorieId: 1 }] });
  const dest = projekt(2, { matKategorien: [{ id: 9, name: ' kabel ' }], nextMatKatId: 10 });
  V.position(src, dest, 'material', 1);
  assert.equal(dest.matKategorien.length, 1);
  assert.equal(dest.material[0].kategorieId, 9);
});

test('Arbeitszeit und Pauschalen verschieben mit neuer, eindeutiger ID', () => {
  const src = projekt(1, { arbeitszeit: [{ id: 4, beschreibung: 'Montage' }], pauschalen: [{ entryId: 7, id: 2, anzahl: 3 }] });
  const dest = projekt(2, { arbeitszeit: [{ id: 1 }], pauschalen: [{ entryId: 1, id: 2 }, { entryId: 2, id: 1 }], nextPauschaleEntryId: 1 });
  assert.equal(V.position(src, dest, 'arbeitszeit', 4).id, 2);
  const p = V.position(src, dest, 'pauschale', 7);
  assert.equal(p.entryId, 3, 'nextPauschaleEntryId veraltet → trotzdem keine Doppel-ID');
  assert.equal(p.anzahl, 3);
  assert.equal(dest.nextPauschaleEntryId, 4);
  assert.deepEqual([src.arbeitszeit.length, src.pauschalen.length], [0, 0]);
  assert.equal(V.position(src, dest, 'pauschale', 99), null);
  assert.equal(V.position(src, src, 'material', 1), null);
});

test('Ganze Kategorie wird mit allen Positionen in Reihenfolge verschoben', () => {
  const src = projekt(1, {
    matKategorien: [{ id: 1, name: 'UV' }, { id: 2, name: 'Rest' }],
    material: [{ id: 1, bezeichnung: 'A', kategorieId: 1 }, { id: 2, bezeichnung: 'X', kategorieId: 2 }, { id: 3, bezeichnung: 'B', kategorieId: 1 }],
  });
  const dest = projekt(2, { matKategorien: [{ id: 1, name: 'Sonstiges' }], material: [{ id: 1, bezeichnung: 'Z', kategorieId: 1 }], nextMatId: 2, nextMatKatId: 2 });
  assert.deepEqual({ ...V.kategorie(src, dest, 1) }, { name: 'UV', anzahl: 2 });
  assert.deepEqual(src.matKategorien.map(k => k.name), ['Rest']);
  assert.deepEqual(src.material.map(r => r.bezeichnung), ['X']);
  const uv = dest.matKategorien.find(k => k.name === 'UV');
  assert.deepEqual(dest.material.filter(r => r.kategorieId === uv.id).map(r => r.bezeichnung), ['A', 'B']);
  assert.equal(new Set(dest.material.map(r => r.id)).size, dest.material.length, 'IDs eindeutig');
  assert.equal(V.kategorie(src, dest, 42), null);
});

test('Verwaiste Kategorie-ID erscheint unter „Ohne Kategorie“ statt zu verschwinden', () => {
  const b = projekt(1, { matKategorien: [{ id: 1, name: 'K' }], material: [{ id: 1, kategorieId: 1 }, { id: 2, kategorieId: 8 }, { id: 3, kategorieId: null }] });
  assert.deepEqual(V.ohneKategorie(b).map(r => r.id), [2, 3]);
});

test('Oberfläche: Kategorie-Button, ziehbare Kategorien und Pauschalen', async () => {
  const s = await lesen('public/script.js');
  assert.match(s, /<button class="btn btn-secondary btn-sm" onclick="addMatKategorie\(\)"/);
  assert.doesNotMatch(s, /label: 'Kategorie hinzufügen'/, 'nicht mehr im Drei-Punkte-Menü');
  assert.match(s, /category: 'matKategorie', katId: catId/);
  assert.match(s, /category: 'pauschale', itemId: entry\.entryId/);
  assert.match(s, /bkVerschieben\.position\(src, dest, key, drag\.itemId\)/);
});
