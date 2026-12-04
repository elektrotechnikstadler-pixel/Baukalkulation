import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const lesen = p => readFile(new URL('../../' + p, import.meta.url), 'utf8');
const js = await lesen('public/modules/wissen/wissen.js');
const light = await lesen('public/mobile_light.html');

function ladeWissen() {
  const ctx = {
    kundenData: [], appData: { baustellen: [] }, localStorage: { getItem: () => null, setItem() {} },
    document: { addEventListener() {}, getElementById: () => null, querySelector: () => null, querySelectorAll: () => [] },
  };
  ctx.window = ctx;
  vm.createContext(ctx);
  vm.runInContext(js, ctx, { filename: 'wissen.js' });
  return ctx.wissenModul;
}

test('Teilen: Dokument als Originaldatei, Notiz/Grundlagen als PDF, Link ohne Datei', () => {
  const w = ladeWissen();
  const d = w.teilQuelle({ typ: 'datei', id: 7, titel: 'Plan', dateiOriginal: 'plan.pdf', mime: 'application/pdf' });
  assert.equal(d.name, 'plan.pdf');
  assert.match(d.url, /sub=datei&id=7$/);
  assert.match(d.download, /sub=datei&id=7&download=1$/);
  const n = w.teilQuelle({ typ: 'notiz', id: 3, titel: 'Zähler: a/b <x>' });
  assert.equal(n.mime, 'application/pdf');
  assert.equal(n.name, 'Zähler  a b  x.pdf');
  assert.match(n.url, /sub=pdf&id=3$/);
  assert.match(w.teilQuelle({ typ: 'basis', id: 'basis:ohm', titel: 'Ohmsches Gesetz' }).url, /sub=pdf&id=basis%3Aohm$/);
  assert.equal(w.teilQuelle({ typ: 'link', id: 4, url: 'https://x.de' }), null);
});

test('Teilen: Button an jeder Karte und im Notiz-Dialog', () => {
  assert.match(js, /data-wi="teilen" data-id="\$\{esc\(e\.id\)\}"/);
  assert.match(js, /else if \(a === 'teilen'\) teilen\(finden\(\)\);/);
  assert.match(js, /data-x="teilen"[^>]*>📤 Teilen</);
});

// lightWissenTeilen aus mobile_light.html in einer VM ausführen
function ladeLight({ canShare = true, shareFehler = [] } = {}) {
  const m = light.match(/async function lightWissenTeilen\(btn, e\) \{[\s\S]*?\n\}\n/);
  assert.ok(m, 'lightWissenTeilen gefunden');
  const log = { fetch: [], share: [], open: [], toast: [] };
  const ctx = {
    File: class { constructor(teile, name, o) { this.name = name; this.type = o.type; } },
    fetch: async url => { log.fetch.push(url); return { ok: true, blob: async () => 'BLOB' }; },
    navigator: {
      canShare: () => canShare,
      share: async d => { log.share.push(d); const f = shareFehler.shift(); if (f) throw Object.assign(new Error(f), { name: f }); },
    },
    window: { open: (u) => log.open.push(u) },
    toast: (msg, typ) => log.toast.push([msg, typ]),
  };
  vm.createContext(ctx);
  vm.runInContext(m[0] + '\nthis.lightWissenTeilen = lightWissenTeilen;', ctx);
  return { teilen: ctx.lightWissenTeilen, log };
}

test('Mobile-Light: Notiz wird als PDF geteilt', async () => {
  const { teilen, log } = ladeLight();
  const btn = { textContent: '📤 Teilen' };
  await teilen(btn, { typ: 'notiz', id: 5, titel: 'Drehmoment' });
  assert.deepEqual(log.fetch, ['api.php?action=module&module=wissen&sub=pdf&id=5']);
  assert.equal(log.share[0].files[0].name, 'Drehmoment.pdf');
  assert.equal(log.share[0].files[0].type, 'application/pdf');
  assert.equal(btn.textContent, '📤 Teilen');
});

test('Mobile-Light: iOS verweigert share() nach dem Laden → zweiter Tipp teilt ohne neues Laden', async () => {
  const { teilen, log } = ladeLight({ shareFehler: ['NotAllowedError'] });
  const btn = { textContent: '📤 Teilen' };
  const e = { typ: 'datei', id: 9, titel: 'Foto', dateiOriginal: 'foto.jpg', mime: 'image/jpeg' };
  await teilen(btn, e);
  assert.equal(btn.textContent, '📤 Jetzt teilen');
  await teilen(btn, e);
  assert.equal(log.fetch.length, 1);
  assert.equal(log.share.length, 2);
  assert.equal(log.share[1].files[0].name, 'foto.jpg');
  assert.deepEqual(log.toast, []);
});

test('Mobile-Light: ohne Datei-Teilen → Download, Fehler über toast()', async () => {
  const ohne = ladeLight({ canShare: false });
  await ohne.teilen({}, { typ: 'datei', id: 2, titel: 'x', dateiOriginal: 'x.pdf' });
  assert.deepEqual(ohne.log.open, ['api.php?action=module&module=wissen&sub=datei&id=2&download=1']);
  const fehler = ladeLight({ shareFehler: ['TypeError'] });
  await fehler.teilen({}, { typ: 'notiz', id: 1, titel: 'n' });
  assert.equal(fehler.log.toast.length, 1);
  assert.equal(fehler.log.toast[0][1], 'error');
  // Lernprotokoll: nur Funktionen aufrufen, die in mobile_light.html existieren
  assert.match(light, /\nfunction toast\(msg, type\)/);
  assert.doesNotMatch(light, /showToast\(/);
});
