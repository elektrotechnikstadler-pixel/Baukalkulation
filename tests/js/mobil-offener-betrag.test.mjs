import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const html = await readFile(new URL('../../public/mobile.html', import.meta.url), 'utf8');

function funktion(name) {
  const start = html.search(new RegExp(`(async )?function ${name}\\(`));
  assert.ok(start >= 0, `${name} fehlt in mobile.html`);
  let tiefe = 0;
  for (let i = html.indexOf('{', html.indexOf(')', start)); i < html.length; i++) {
    if (html[i] === '{') tiefe++;
    else if (html[i] === '}' && --tiefe === 0) return html.slice(start, i + 1);
  }
  throw new Error(`${name}: Ende nicht gefunden`);
}

function rechnen(b, { modul = true, preise = true, summen = {} } = {}) {
  const ctx = {
    appData: { pauschalen: [] },
    appSettings: { modul_lexoffice: modul },
    canDo: r => r === 'canSeePrices' && preise,
    lexSummenMobile: summen,
    matVk: r => r.vk,
  };
  vm.createContext(ctx);
  vm.runInContext(`${funktion('azBetrag')}\n${funktion('lexBezahltMobile')}\n${funktion('calcTotals')}\nergebnis = calcTotals(b);`, Object.assign(ctx, { b }));
  return ctx.ergebnis;
}

const PROJEKT = { id: 5, material: [{ vk: 100, anzahl: 10 }], arbeitszeit: [], pauschalen: [], abschlaege: [{ betrag: 200 }] };

test('Mobil: bezahlte Lexware-Rechnungen mindern den offenen Betrag (wie Desktop)', () => {
  const t = rechnen(PROJEKT, { summen: { 5: 300.5, 9: 999 } });
  assert.equal(t.lexSum, 300.5);
  assert.equal(t.absSum, 500.5);
  assert.equal(t.offen, 499.5);
});

test('Mobil: ohne Lexware-Modul oder ohne Preisrecht kein Abzug', () => {
  assert.equal(rechnen(PROJEKT, { modul: false, summen: { 5: 300 } }).offen, 800);
  assert.equal(rechnen(PROJEKT, { preise: false, summen: { 5: 300 } }).offen, 800);
  assert.equal(rechnen(PROJEKT, { summen: {} }).offen, 800);
});
