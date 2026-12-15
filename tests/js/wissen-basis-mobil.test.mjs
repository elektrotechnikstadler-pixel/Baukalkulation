import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const lesen = p => readFile(new URL('../../' + p, import.meta.url), 'utf8');
const BEREICHE = ['mathematik', 'physik', 'metallbau', 'elektrotechnik'];

test('Grundlagenwissen: je Bereich gültige, eindeutige Einträge', async () => {
  const ids = new Set();
  for (const b of BEREICHE) {
    const j = JSON.parse(await lesen(`modules/wissen/basiswissen/${b}.json`));
    assert.equal(j.bereich, b);
    assert.ok(j.titel && j.icon, `${b}: titel/icon fehlt`);
    assert.ok(j.eintraege.length >= 10, `${b}: zu wenige Einträge`);
    for (const e of j.eintraege) {
      assert.match(e.id, new RegExp(`^${b}-\\d{2}$`), `${b}: ungültige id ${e.id}`);
      assert.ok(!ids.has(e.id), `doppelte id ${e.id}`);
      ids.add(e.id);
      assert.ok(e.titel.trim() && e.inhalt.trim() && e.kategorie.trim(), `${e.id}: Pflichtfeld leer`);
      assert.ok(Array.isArray(e.schlagwoerter) && e.schlagwoerter.length > 0, `${e.id}: Schlagwörter fehlen`);
      assert.ok(e.schlagwoerter.every(s => s === s.toLowerCase()), `${e.id}: Schlagwörter kleinschreiben`);
    }
  }
});

test('Mobil: Wissen-Button lädt das Modul und wird beim Ansichtswechsel ausgeblendet', async () => {
  const html = await lesen('public/mobile.html');
  assert.match(html, /id="btnWissenMobile"[^>]*onclick="closeOverflowMenu\(\);showWissenMobile\(\)"/);
  assert.match(html, /s\.modul_wissen === true && \(typeof canDo !== 'function' \|\| canDo\('canReadWissen'\)\)/);
  assert.match(html, /function showWissenMobile\((opts)?\)[\s\S]*?window\.showWissen\((opts)?\)/);
  assert.match(html, /function hideMobileModuleBar\(\)[\s\S]*?window\.hideWissen\?\.\(\)[\s\S]*?showList\(\)/);
  assert.match(html, /function showView\(id\)[\s\S]*?getElementById\('wissenView'\)\?\.classList\.add\('hidden'\)/);
  const script = await lesen('public/script.js');
  assert.match(script, /id: 'btnWissenMobile'/, 'Button fehlt in der mobilen Button-Reihenfolge');
});

test('Mobile-Light: kleiner Wissen-Button nur mit Modul und Leserecht, Suche nur lesend', async () => {
  const html = await lesen('public/mobile_light.html');
  assert.match(html, /<button id="lightWissenBtn" class="light-wissen-btn hidden" onclick="openLightWissen\(\)"/);
  assert.match(html, /appSettings\.modul_wissen === true && canDo\('canReadWissen'\)/);
  assert.match(html, /initLightWissen\(\);/);
  const laden = html.slice(html.indexOf('async function lightWissenLaden'), html.indexOf('// ── Init'));
  assert.match(laden, /module=wissen&sub=list/);
  assert.doesNotMatch(laden, /sub=(save|delete|upload)/, 'Mobile-Light darf nichts ändern');
  assert.match(laden, /basisAus: lwBasisAus\(\)/, 'ausgeblendete Grundlagen-Bereiche werden übernommen');
});
