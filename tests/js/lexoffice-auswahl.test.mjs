import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const js = await readFile(new URL('../../public/modules/lexoffice/lexoffice.js', import.meta.url), 'utf8');

function lade() {
  const ctx = {};
  ctx.window = ctx;
  vm.createContext(ctx);
  vm.runInContext(js, ctx, { filename: 'lexoffice.js' });
  return ctx.lexofficeIntern;
}

const POS = [
  { art: 'material', id: '1', kategorie: 'Kabel' },
  { art: 'material', id: '2', kategorie: 'Kabel' },
  { art: 'material', id: '3', kategorie: '' },
  { art: 'arbeitszeit', id: '1', kategorie: 'Geselle' },
  { art: 'pauschale', id: '1', kategorie: '' },
];

// Minimales DOM: Checkboxen mit dataset, Karte mit querySelector(All) für die genutzten Selektoren
function karte() {
  const box = ds => ({ dataset: ds, checked: true, indeterminate: false });
  const pos = POS.map(p => box({ pos: `${p.art}:${p.id}`, gruppe: p.art, kat: `${p.art}|${p.kategorie}` }));
  const gruppen = ['material', 'arbeitszeit', 'pauschale'].map(a => box({ gruppeAlle: a }));
  const kats = ['material|Kabel', 'material|'].map(k => box({ katAlle: k }));
  const knoepfe = [{ dataset: { lexAlle: '1' } }, { dataset: { lexAlle: '0' } }];
  const zahl = { textContent: '' };
  const k = {
    pos, gruppen, kats, knoepfe, zahl,
    querySelectorAll: sel => ({ 'input[data-pos]': pos, 'input[data-gruppe-alle]': gruppen, 'input[data-kat-alle]': kats, '[data-lex-alle]': knoepfe })[sel] || [],
    querySelector: sel => (sel === '.lex-pos-zahl' ? zahl : null),
  };
  k.klick = (el, wert) => { el.checked = wert; k.onchange({ target: el }); };
  return k;
}
const an = k => k.pos.filter(c => c.checked).map(c => c.dataset.pos);

test('Lexware-Auswahl: Positionen werden nach Art und Kategorie gruppiert', () => {
  const html = lade().positionenGruppiert(POS, p => `<tr data-p="${p.art}:${p.id}"></tr>`);
  const reihenfolge = [...html.matchAll(/data-(gruppe-alle|kat-alle|p)="([^"]*)"/g)].map(m => m[1][0] + ':' + m[2]);
  assert.deepEqual(reihenfolge, [
    'g:material', 'k:material|Kabel', 'p:material:1', 'p:material:2', 'k:material|', 'p:material:3',
    'g:arbeitszeit', 'k:arbeitszeit|Geselle', 'p:arbeitszeit:1',
    'g:pauschale', 'p:pauschale:1',
  ], 'Pauschalen ohne Kategorie bekommen keine eigene Kategoriezeile');
  assert.match(html, /Ohne Kategorie <small>\(1\)<\/small>/);
  assert.match(html, /<strong>Material<\/strong> <small>\(3\)<\/small>/);
});

test('Lexware-Auswahl: alle abwählen/auswählen und Zähler', () => {
  const k = karte();
  lade().auswahlSteuerung(k);
  assert.equal(k.zahl.textContent, '5 von 5 ausgewählt');
  k.knoepfe[1].onclick();
  assert.deepEqual(an(k), []);
  assert.ok(k.gruppen.every(g => !g.checked && !g.indeterminate));
  assert.equal(k.zahl.textContent, '0 von 5 ausgewählt');
  k.knoepfe[0].onclick();
  assert.equal(an(k).length, 5);
  assert.ok(k.gruppen.every(g => g.checked));
});

test('Lexware-Auswahl: Oberkategorie und Kategorie an-/abwählen, Teilauswahl sichtbar', () => {
  const k = karte();
  lade().auswahlSteuerung(k);
  k.klick(k.gruppen[0], false);
  assert.deepEqual(an(k), ['arbeitszeit:1', 'pauschale:1']);
  assert.ok(k.kats.every(c => !c.checked), 'Kategorien der Oberkategorie folgen');

  k.klick(k.kats[0], true);
  assert.deepEqual(an(k), ['material:1', 'material:2', 'arbeitszeit:1', 'pauschale:1']);
  assert.equal(k.gruppen[0].checked, false);
  assert.equal(k.gruppen[0].indeterminate, true, 'Material teilweise gewählt');

  k.klick(k.pos[1], false);
  assert.equal(k.kats[0].indeterminate, true);
  k.klick(k.gruppen[1], false);
  assert.deepEqual(an(k), ['material:1', 'pauschale:1']);
  assert.equal(k.zahl.textContent, '2 von 5 ausgewählt');
});
