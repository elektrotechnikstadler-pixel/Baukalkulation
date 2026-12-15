import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const lesen = p => readFile(new URL('../../' + p, import.meta.url), 'utf8');
const helfer = await lesen('public/datei-teilen.js');
const mobile = await lesen('public/mobile.html');
const wissen = await lesen('public/modules/wissen/wissen.js');
const desktop = await lesen('public/script.js');

function lade(env = {}) {
  const log = { open: [], klick: [] };
  const ctx = {
    navigator: env.navigator || { userAgent: 'Mozilla/5.0 (X11; Linux x86_64)' },
    matchMedia: () => ({ matches: !!env.standalone }),
    open: (u) => log.open.push(u),
    document: {
      head: { appendChild() {} },
      body: { appendChild: el => { if (el.tagName === 'A') log.klick.push([el.href, el.download]); } },
      createElement: tag => ({ tagName: tag.toUpperCase(), click() {}, remove() {}, set textContent(v) {} }),
    },
  };
  ctx.window = ctx;
  vm.createContext(ctx);
  vm.runInContext(helfer, ctx, { filename: 'datei-teilen.js' });
  return { ctx, log };
}

test('Mime-Typ: Server-Angabe hat Vorrang, sonst nach Dateiendung', () => {
  const { ctx } = lade();
  assert.equal(ctx.bkDateiMime('Plan.PDF'), 'application/pdf');
  assert.equal(ctx.bkDateiMime('foto.jpeg', 'application/octet-stream'), 'image/jpeg');
  assert.equal(ctx.bkDateiMime('x.bin', 'image/png; charset=binary'), 'image/png');
  assert.equal(ctx.bkDateiMime('unbekannt.xyz'), 'application/octet-stream');
});

test('Öffnen-Modus: iOS-App ohne window.open – Bilder/PDF in App-Ansicht, Rest als Download', () => {
  const { ctx } = lade();
  const m = o => ctx.bkDateiOeffnenModus(o);
  assert.equal(m({ name: 'a.pdf', standalone: true, ios: true }), 'pdf');
  assert.equal(m({ name: 'a.docx', standalone: true, ios: true }), 'laden');
  assert.equal(m({ name: 'a.jpg', standalone: true, ios: true }), 'bild');
  assert.equal(m({ name: 'a.heic', standalone: true, ios: true }), 'bild');
  // Browser bzw. Android-App: neuer Tab (dort funktioniert window.open mit Anmeldung)
  assert.equal(m({ name: 'a.pdf', standalone: false, ios: true }), 'tab');
  assert.equal(m({ name: 'a.pdf', standalone: true, ios: false }), 'tab');
  assert.equal(m({ name: 'a.heic', standalone: true, ios: false }), 'tab');
  assert.equal(m({ name: 'a.png' }), 'bild');
});

test('Öffnen in der iOS-App nutzt weder window.open noch einen async fetch', () => {
  const { ctx, log } = lade({ standalone: true, navigator: { userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0)' } });
  ctx.bkDateiOeffnen({ url: 'api.php?x=1', name: 'liste.xlsx' });
  assert.deepEqual(log.open, []);
  assert.deepEqual(log.klick, [['api.php?x=1', 'liste.xlsx']]);
  const { ctx: c2, log: l2 } = lade();
  c2.bkDateiOeffnen({ url: 'api.php?x=2', name: 'liste.xlsx' });
  assert.deepEqual(l2.open, ['api.php?x=2']);
});

test('Mobil: Dateiliste ohne Dateinamen in onclick-Strings (Apostroph brach den Aufruf)', () => {
  const m = mobile.match(/async function loadDateienMobile\(\) \{[\s\S]*?\n\}\n/);
  assert.ok(m, 'loadDateienMobile gefunden');
  assert.doesNotMatch(m[0], /onclick="(mobileOpenFile|deleteFileMobile)\(/);
  assert.match(m[0], /data-mdatei="\$\{i\}"/);
  assert.match(mobile, /function mDateiKlick\(ev\)[\s\S]*?bkDateiAktionen\(/);
  assert.match(mobile, /<script src="datei-teilen\.js\?v=\d+"><\/script>/);
});

test('Wissenssammlung: verknüpfte Einträge – im Projekt eigene + allgemeine Kundeneinträge', () => {
  const ctx = {
    kundenData: [], appData: { baustellen: [] }, localStorage: { getItem: () => null, setItem() {} },
    document: { addEventListener() {}, getElementById: () => null, querySelector: () => null, querySelectorAll: () => [] },
  };
  ctx.window = ctx;
  vm.createContext(ctx);
  vm.runInContext(wissen, ctx, { filename: 'wissen.js' });
  const f = ctx.wissenModul.verknuepfteFiltern;
  const liste = [{ id: 1, baustelleId: 5 }, { id: 2, baustelleId: null }, { id: 3, baustelleId: 6 }];
  assert.deepEqual(f(liste, { baustelleId: 5, kundeId: 9 }).map(e => e.id), [1, 2]);
  assert.deepEqual(f(liste, { baustelleId: 5 }).map(e => e.id), [1]);
  assert.deepEqual(f(liste, { kundeId: 9 }).map(e => e.id), [1, 2, 3]);
  assert.match(wissen, /if \(typeof window\.bkDateiOeffnen === 'function'\) window\.bkDateiOeffnen\(/);
});

test('Kundenstamm und Projekt binden die verknüpften Wissens-Einträge ein', () => {
  assert.match(desktop, /wissenVerknuepftZeigen\(document\.getElementById\('kfWissen'\), \{ kundeId: kunde\.id \}/);
  assert.match(desktop, /wissenVerknuepftZeigen\(document\.getElementById\('baustelleWissenVerknuepft'\), \{ baustelleId: b\.id/);
  assert.match(mobile, /window\.wissenModul\.verknuepfte\(el, \{ baustelleId: b\.id/);
});

// Antwort mit Stream: liefert die Teile und bleibt danach ggf. hängen (wie ein Proxy, der die Verbindung offen hält)
function antwort(teile, { laenge, haengen = false, status = 200 } = {}) {
  let i = 0;
  return {
    ok: status < 400, status,
    headers: { get: k => (k === 'Content-Length' && laenge != null ? String(laenge) : '') },
    json: async () => ({ error: 'Datei nicht gefunden.' }),
    body: {
      getReader: () => ({
        read: () => (i < teile.length
          ? Promise.resolve({ done: false, value: new Uint8Array(teile[i++]) })
          : (haengen ? new Promise(() => {}) : Promise.resolve({ done: true }))),
        cancel: async () => {},
      }),
    },
  };
}

function ladeMitFetch(fetchFn) {
  const { ctx } = lade();
  Object.assign(ctx, { fetch: fetchFn, setTimeout, clearTimeout, AbortController, Blob, File, Uint8Array });
  return ctx;
}

test('Vorladen: endet bei erreichter Content-Length, auch wenn die Verbindung offen bleibt', async () => {
  const ctx = ladeMitFetch(async () => antwort([5, 5], { laenge: 10, haengen: true }));
  const schritte = [];
  const f = await ctx.bkDateiVorladen('x', 'Plan.pdf', null, { fortschritt: (n, g) => schritte.push([n, g]), stillstandMs: 2000 });
  assert.equal(f.size, 10);
  assert.equal(f.type, 'application/pdf');
  assert.deepEqual(schritte, [[5, 10], [10, 10]]);
});

test('Vorladen: Zeitüberschreitung statt endlosem „wird vorbereitet“', async () => {
  const ctx = ladeMitFetch(async () => antwort([3], { haengen: true }));
  await assert.rejects(ctx.bkDateiVorladen('x', 'a.jpg', null, { stillstandMs: 50 }), /Zeitüberschreitung/);
});

test('Vorladen: Serverfehler wird gemeldet', async () => {
  const ctx = ladeMitFetch(async () => antwort([], { status: 404 }));
  await assert.rejects(ctx.bkDateiVorladen('x', 'a.jpg'), /Datei nicht gefunden/);
  assert.equal(ctx.bkDateiFortschritt(1572864, 8808038), '1,5 von 8,4 MB');
  assert.equal(ctx.bkDateiFortschritt(1572864, 0), '1,5 MB');
});

test('Teilen-Knopf ist sofort bedienbar; Wissenssammlung nutzt dasselbe Vorladen', () => {
  assert.doesNotMatch(helfer, /data-x="teilen" disabled/);
  assert.match(helfer, /erneut versuchen/);
  assert.match(wissen, /window\.bkDateiVorladen\(q\.url/);
});
