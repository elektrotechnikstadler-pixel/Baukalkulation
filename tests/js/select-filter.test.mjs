import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const js = await readFile(new URL('../../public/select-filter.js', import.meta.url), 'utf8');

// Minimaler DOM-Nachbau: nur das, was select-filter.js benutzt.
class El {
  constructor(tag) { this.tagName = tag; this.children = []; this.dataset = {}; this.style = { cssText: '' }; this.listeners = {}; this.attrs = {}; this.value = ''; this.textContent = ''; }
  get firstChild() { return this.children[0] || null; }
  get options() { return this.children; }
  appendChild(c) { this.children.push(c); c.parentNode = this; return c; }
  removeChild(c) { this.children = this.children.filter(x => x !== c); return c; }
  insertBefore(n, ref) { this.children.splice(this.children.indexOf(ref), 0, n); n.parentNode = this; return n; }
  setAttribute(k, v) { this.attrs[k] = v; }
  addEventListener(t, f) { this.listeners[t] = f; }
  cloneNode() { const c = new El(this.tagName); c.value = this.value; c.textContent = this.textContent; c.dataset = { ...this.dataset }; return c; }
}
class Select extends El {
  constructor() { super('select'); this._v = ''; }
  get value() { return this._v; }
  set value(v) { this._v = this.children && this.children.some(o => o.value === v) ? v : (this.children?.[0]?.value ?? ''); }
}

function aufbauen(liste, gewaehlt = '') {
  const ctx = {};
  vm.createContext(ctx);
  vm.runInContext(js, ctx);
  const doc = { createElement: t => new El(t) };
  const wrap = new El('label');
  const sel = new Select();
  sel.ownerDocument = doc;
  sel.className = 'form-control';
  sel.style.cssText = 'max-width:200px';
  sel.dataset.bkFilter = '🔍 Kunde suchen …';
  liste.forEach(([v, t, nr]) => { const o = new El('option'); o.value = v; o.textContent = t; if (nr) o.dataset.nr = nr; sel.appendChild(o); });
  wrap.appendChild(sel);
  sel.value = gewaehlt;
  const input = ctx.bkSelectFilter(sel);
  const tippen = q => { input.value = q; input.listeners.input(); return sel.options.map(o => o.value); };
  return { ctx, sel, input, wrap, tippen };
}

const KUNDEN = [['', '– allgemein –'], ['1', 'Müller GmbH'], ['2', 'Anna Schmidt'], ['3', 'Schmid & Söhne']];

test('Suchfeld wird vor dem Select eingefügt und übernimmt Platzhalter und Breite', () => {
  const { sel, input, wrap, ctx } = aufbauen(KUNDEN);
  assert.equal(wrap.children[0], input);
  assert.equal(wrap.children[1], sel);
  assert.equal(input.placeholder, '🔍 Kunde suchen …');
  assert.match(input.style.cssText, /max-width:200px/);
  assert.equal(ctx.bkSelectFilter(sel), null, 'kein zweites Suchfeld');
});

test('Filtert ohne Groß-/Kleinschreibung und Umlaute, leere Option bleibt', () => {
  const { tippen } = aufbauen(KUNDEN);
  assert.deepEqual(tippen('mueller'), ['']);
  assert.deepEqual(tippen('MÜLLER'), ['', '1']);
  assert.deepEqual(tippen('schmid'), ['', '2', '3']);
  assert.deepEqual(tippen('schmid sohne'), ['', '3'], 'mehrere Wörter, Umlaut ö = o');
  assert.deepEqual(tippen(''), ['', '1', '2', '3']);
});

test('Aktuelle Auswahl bleibt erhalten und sichtbar', () => {
  const { sel, tippen } = aufbauen(KUNDEN, '2');
  assert.deepEqual(tippen('müller'), ['', '1', '2']);
  assert.equal(sel.value, '2');
});

test('Projektnummer (data-nr) ist durchsuchbar, Wert 0 („Alle“) bleibt', () => {
  const { tippen } = aufbauen([['0', 'Alle Baustellen'], ['10', 'Neubau Halle', 'P-2026-07'], ['11', 'Bad']], '0');
  assert.deepEqual(tippen('2026-07'), ['0', '10']);
});

test('Ersetzt die Anwendung die Optionen, gilt die neue Liste', () => {
  const { sel, tippen } = aufbauen(KUNDEN);
  sel.children = [];
  [['', '– kein Projekt –'], ['20', 'Halle Nord'], ['21', 'Halle Süd']].forEach(([v, t]) => { const o = new El('option'); o.value = v; o.textContent = t; sel.appendChild(o); });
  sel._bkFilter.merken();
  assert.deepEqual(tippen('süd'), ['', '21']);
});

test('Kunde/Projekt-Auswahlen sind mit Suchfeld markiert', async () => {
  const lesen = p => readFile(new URL('../../' + p, import.meta.url), 'utf8');
  const [wissen, script, mobile, aufmass, index, sw] = await Promise.all(['public/modules/wissen/wissen.js', 'public/script.js',
    'public/mobile.html', 'public/modules/aufmass/aufmass.js', 'public/index.html', 'public/sw.js'].map(lesen));
  assert.match(wissen, /data-x="kunde" data-bk-filter/);
  assert.match(wissen, /data-x="bau" data-bk-filter/);
  for (const id of ['saef_baustelle', 'dbfBaustelle', 'awFiltKunde']) assert.match(script, new RegExp(`id="${id}"[^>]*data-bk-filter`), id);
  assert.match(mobile, /id="mTfBaustelle" data-bk-filter/);
  assert.match(aufmass, /id="afBaustelle"[^>]*data-bk-filter/);
  for (const h of [index, mobile, sw]) assert.match(h, /select-filter\.js\?v=\d+/);
});
