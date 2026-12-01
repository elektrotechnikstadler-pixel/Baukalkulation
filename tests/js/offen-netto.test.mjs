import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

// E-101: Bezahlte Rechnungen mindern den offenen Betrag in derselben Steuerbasis wie die Projektsumme (netto).
const app = await readFile(new URL('../../public/script.js', import.meta.url), 'utf8');
const lex = await readFile(new URL('../../public/modules/lexoffice/lexoffice.js', import.meta.url), 'utf8');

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

test('rechnungNetto/-Brutto: Rabatt und MwSt', () => {
  const ctx = { appSettings: { firma_mwst_satz: '19' } };
  vm.createContext(ctx);
  vm.runInContext(['_firmaMwstSatz', 'rechnungNetto', 'rechnungBrutto'].map(n => funktion(app, n)).join('\n'), ctx);
  const re = { positionen: [{ menge: 2, einzelpreis: 50, rabatt: 10 }, { menge: 1, einzelpreis: 99, posTyp: 'titel' }] };
  assert.equal(ctx.rechnungNetto(re), 90);
  assert.equal(Math.round(ctx.rechnungBrutto(re) * 100) / 100, 107.1);
});

test('recalc zieht bezahlte interne Rechnungen netto ab', () => {
  const recalc = funktion(app, 'recalc');
  const block = recalc.slice(recalc.indexOf("r.status === 'bezahlt'"), recalc.indexOf('const offenBetrag'));
  assert.match(block, /abschlagSum \+= rechnungNetto\(re\)/);
  assert.doesNotMatch(block, /rechnungBrutto/);
});

test('Abschlagstabelle zeigt Lexware- und interne Rechnungen netto (brutto nur als Zusatz)', () => {
  assert.match(funktion(lex, 'lexofficeAbschlagZeilen'), /\$\{geld\(x\.netto\)\}[\s\S]*brutto \$\{geld\(x\.brutto\)\}/);
  assert.match(app, /\$\{fmt\(netto\)\}\s*<br><span[^>]*>brutto \$\{fmt\(brutto\)\}/);
});
