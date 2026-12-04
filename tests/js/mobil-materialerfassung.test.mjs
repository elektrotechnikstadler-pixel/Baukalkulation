import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const html = await readFile(new URL('../../public/mobile.html', import.meta.url), 'utf8');

function funktion(name) {
  const start = html.indexOf(`async function ${name}(`);
  assert.ok(start >= 0, `${name} fehlt in mobile.html`);
  let tiefe = 0;
  for (let i = html.indexOf('{', start); i < html.length; i++) {
    if (html[i] === '{') tiefe++;
    else if (html[i] === '}' && --tiefe === 0) return html.slice(start, i + 1);
  }
  throw new Error(`${name}: Ende nicht gefunden`);
}

const quelle = funktion('saveSchnellerfassung');

function zeile(werte) {
  const felder = { '.se-mat-bez': werte.bez, '.se-mat-anz': werte.anz, '.se-mat-einh': werte.einh, '.se-mat-ek': werte.ek, '.se-mat-auf': werte.auf };
  return { querySelector: sel => (sel in felder && felder[sel] !== undefined ? { value: felder[sel] } : null) };
}

function speichern(baustelle, zeilen) {
  const ctx = {
    appData: { baustellen: [baustelle] },
    _seActiveTab: 'material',
    currentKuerzel: 'AB',
    gespeichert: 0,
    toasts: [],
    document: {
      getElementById: id => (id === 'snBaustelle' ? { value: String(baustelle.id) } : null),
      querySelectorAll: sel => (sel === '#seMatPositionen .se-mat-row' ? zeilen.map(zeile) : []),
    },
    getVisibleBaustellen: () => [baustelle],
    saveData() { ctx.gespeichert++; },
    closeSheet() {},
    showToast(t) { ctx.toasts.push(t); },
  };
  vm.createContext(ctx);
  vm.runInContext(`${quelle}\nsaveSchnellerfassung();`, ctx);
  return ctx;
}

test('Mobil-Erfassung: Komma-Mengen werden als Dezimalzahl übernommen', () => {
  const b = { id: 7, name: 'Test', material: [] };
  const ctx = speichern(b, [
    { bez: 'Kabel NYM 3x1,5', anz: '2,5', einh: 'm', ek: '1.20', auf: '15' },
    { bez: 'Dose', anz: '4', einh: '', ek: '', auf: '' },
    { bez: 'Leer-Menge', anz: '', ek: '3' },
  ]);
  assert.equal(ctx.gespeichert, 1);
  assert.deepEqual(b.material.map(m => [m.bezeichnung, m.anzahl, m.einheit, m.ek, m.aufschlag]), [
    ['Kabel NYM 3x1,5', 2.5, 'm', 1.2, 15],
    ['Dose', 4, 'Stk.', 0, 0],
    ['Leer-Menge', 1, 'Stk.', 3, 0],
  ]);
  assert.ok(b.material.every(m => m.erstelltVon === 'AB' && m.kategorieId === 0));
});

test('Mobil-Erfassung: Material-IDs bleiben eindeutig und nutzen nextMatId der Projektansicht', () => {
  const b = { id: 3, material: [{ id: 1 }, { id: 5 }], nextMatId: 4, nextMaterialId: 2 };
  speichern(b, [{ bez: 'A', anz: '1' }, { bez: 'B', anz: '1' }]);
  assert.deepEqual(b.material.map(m => m.id), [1, 5, 6, 7]);
  assert.equal(b.nextMatId, 8);

  const c = { id: 4, material: [{ id: 2 }], nextMatId: 10 };
  speichern(c, [{ bez: 'C', anz: '1' }]);
  assert.deepEqual(c.material.map(m => m.id), [2, 10], 'höherer Zähler wird nicht zurückgesetzt');
  assert.equal(c.nextMatId, 11);
});

test('Mobil-Erfassung: ohne Bezeichnung wird nichts gespeichert', () => {
  const b = { id: 9, material: [] };
  const ctx = speichern(b, [{ bez: '  ', anz: '3' }]);
  assert.equal(ctx.gespeichert, 0);
  assert.equal(b.material.length, 0);
  assert.match(ctx.toasts[0], /Bezeichnung/);
});
