import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const lesen = p => readFile(new URL('../../' + p, import.meta.url), 'utf8');

// Liefert die Deklarationen aller Regeln, deren Selektorliste genau `selektor` enthält.
function regeln(css, selektor) {
  const out = [];
  for (const m of css.replace(/\/\*[\s\S]*?\*\//g, "").matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
    if (m[1].split(',').some(s => s.trim() === selektor)) out.push(m[2]);
  }
  return out;
}

const DIALOGE = [
  ['public/style.css', '.modal-box'],
  ['public/style.css', 'body.dark-theme .modal-box'],
  ['public/style.css', '.modal-overlay > .modal'],
  ['public/mobile.html', '.modal-box'],
  ['public/modules/wissen/wissen.css', '.wi-modal'],
];

test('Dialogfenster haben einen deckenden Hintergrund (nicht transparent/Glas)', async () => {
  for (const [datei, sel] of DIALOGE) {
    const r = regeln(await lesen(datei), sel);
    assert.ok(r.length, `${datei}: ${sel} fehlt`);
    const bg = r.map(b => b.match(/background(?:-color)?\s*:\s*([^;]+)/)?.[1]).filter(Boolean).pop();
    assert.ok(bg, `${datei}: ${sel} ohne Hintergrund`);
    assert.doesNotMatch(bg, /transparent|rgba\([^)]*,\s*0?\.\d+\s*\)/, `${datei}: ${sel} ist durchscheinend (${bg})`);
    assert.ok(!r.some(b => /backdrop-filter/.test(b)), `${datei}: ${sel} nutzt Weichzeichner`);
  }
});

test('Wissenssammlung: Filterleiste klebt nicht und erweiterte Filter sind einklappbar', async () => {
  const css = await lesen('public/modules/wissen/wissen.css');
  assert.doesNotMatch(regeln(css, '.wi-filter').join(''), /sticky/);
  const js = await lesen('public/modules/wissen/wissen.js');
  assert.match(js, /<div class="wi-mehr hidden" id="wiMehr">[\s\S]*id="wiKunde"[\s\S]*id="wiTags"/);
  assert.match(js, /data-wi="mehr-filter"/);
});
