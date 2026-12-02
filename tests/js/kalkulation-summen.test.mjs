import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const script = await readFile(new URL('../../public/kalkulation-summen.js', import.meta.url), 'utf8');
const faelle = JSON.parse(await readFile(new URL('../fixtures/kalkulation/faelle.json', import.meta.url), 'utf8'));

function lade() {
  const context = {};
  context.window = context;
  vm.createContext(context);
  vm.runInContext(script, context, { filename: 'public/kalkulation-summen.js' });
  return context;
}

const r2 = v => Math.round(v * 100) / 100 + 0;

function gerundet(obj) {
  const out = {};
  Object.keys(obj).forEach(k => { out[k] = r2(obj[k]); });
  return out;
}

test('Materialposition: VK, Aufschlag € und Marge € laut gemeinsamer Fallliste', () => {
  const k = lade();
  for (const fall of faelle.matPosition) {
    const p = k.bkMatPosition(fall.position, fall.globalAufschlag);
    assert.deepEqual(gerundet({ ...p }), gerundet(fall.expected), fall.name);
    assert.equal(r2(k.bkMatVk(fall.position, fall.globalAufschlag)), r2(fall.expected.vk), fall.name);
  }
});

test('Projektsummen: unproduktive Arbeitszeit zählt weder in Stunden noch in Beträgen', () => {
  const k = lade();
  for (const fall of faelle.projektSummen) {
    assert.deepEqual(gerundet({ ...k.bkKalkulationSummen(fall.projekt) }), gerundet(fall.expected), fall.name);
  }
});

test('Einzelhelfer Arbeitszeit', () => {
  const k = lade();
  const unp = { stunden: 2, stundenpreis: 60, fixkosten: 30, unproduktiv: true };
  const prod = { stunden: 2, stundenpreis: 60, fixkosten: 30 };
  assert.equal(k.bkAzZaehlt(unp), false);
  assert.equal(k.bkAzBetrag(unp) + k.bkAzStunden(unp) + k.bkAzFixkosten(unp), 0);
  assert.equal(k.bkAzBetrag(prod), 120);
  assert.equal(k.bkAzStunden(prod), 2);
  assert.equal(k.bkAzFixkosten(prod), 60);
  assert.equal(k.bkAzZaehlt(null), false);
});

test('Statisch: index lädt kalkulation-summen.js vor script.min.js, sw.js precacht dieselbe Version', async () => {
  const indexHtml = await readFile(new URL('../../public/index.html', import.meta.url), 'utf8');
  const swScript = await readFile(new URL('../../public/sw.js', import.meta.url), 'utf8');
  const kalkMatch = /<script\s+src=["']kalkulation-summen\.js\?v=([^"']+)["']><\/script>/.exec(indexHtml);
  const minMatch = /<script\s+src=["']script\.min\.js\?v=([^"']+)["']><\/script>/.exec(indexHtml);
  assert.ok(kalkMatch, 'index.html muss kalkulation-summen.js laden');
  assert.ok(minMatch && kalkMatch.index < minMatch.index, 'kalkulation-summen.js muss vor script.min.js eingebunden sein');
  const swMatch = /['"]\.\/kalkulation-summen\.js\?v=([^'"]+)['"]/.exec(swScript);
  assert.ok(swMatch, 'sw.js muss kalkulation-summen.js im Precache enthalten');
  assert.equal(swMatch[1], kalkMatch[1]);
});

test('Marge in % vom Verkaufspreis unterscheidet sich vom Aufschlag in €', () => {
  const k = lade();
  const pos = k.bkMatPosition({ anzahl: 2, ek: 100, aufschlag: 25 }, 0);
  assert.equal(r2(pos.aufschlag), 50);
  assert.equal(r2(k.bkMargeProzent(pos.marge, pos.gesamt)), 20);
  assert.equal(k.bkMargeProzent(0, 0), null);
  assert.equal(k.bkMargeProzent(5, '0'), null);
});

test('Statisch (F1): Spalten Aufschlag €/Marge € nur intern und preis-sensibel', async () => {
  const src = await readFile(new URL('../../public/script.js', import.meta.url), 'utf8');
  const zellen = src.match(/<t[dh][^>]*col-marge[^>]*>/g) || [];
  assert.ok(zellen.length >= 6, 'Kopf, Zeile und Summenzeile mit col-marge erwartet');
  zellen.forEach(z => assert.match(z, /price-sensitive/, z));
});

test('Übersichts-PDF: Kundenansicht ohne unproduktive Arbeitszeit (F3)', async () => {
  const src = await readFile(new URL('../../public/script.js', import.meta.url), 'utf8');
  const start = src.indexOf('function doUebersichtPDFExport');
  assert.ok(start >= 0);
  assert.match(src.slice(start, start + 6000), /const azRows = \(isKunde \? b\.arbeitszeit\.filter\(bkAzZaehlt\) : b\.arbeitszeit\)/);
});
