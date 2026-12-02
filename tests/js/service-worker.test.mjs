import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const swQuelle = await readFile(new URL('../../public/sw.js', import.meta.url), 'utf8');

function ladeSw() {
  const listener = {};
  const ctx = {
    self: { addEventListener: (typ, fn) => { listener[typ] = fn; }, location: { origin: 'http://x' } },
    Response, Blob, URL, console,
  };
  vm.createContext(ctx);
  vm.runInContext(swQuelle, ctx);
  return { cleanForCache: vm.runInContext('cleanForCache', ctx), listener };
}

test('cleanForCache: gzip-Antwort mit komprimierter Content-Length gilt als vollständig', async () => {
  const { cleanForCache } = ladeSw();
  const body = 'x'.repeat(5000);
  const resp = new Response(body, { headers: { 'Content-Length': '120', 'Content-Encoding': 'gzip' } });
  const { complete } = await cleanForCache(resp);
  assert.equal(complete, true);
});

test('cleanForCache: unkomprimierte, abgeschnittene Antwort wird nicht gecacht', async () => {
  const { cleanForCache } = ladeSw();
  const resp = new Response('abc', { headers: { 'Content-Length': '10' } });
  const { complete } = await cleanForCache(resp);
  assert.equal(complete, false);
});

test('Precache umgeht den HTTP-Cache und Seiten werden network-first geladen', () => {
  assert.match(swQuelle, /fetch\(url, \{[^}]*cache: 'reload'/);
  assert.match(swQuelle, /mode === 'navigate'/);
});

const gzipJs = (text, ct = 'application/javascript') =>
  new Response(text, { headers: { 'Content-Type': ct, 'Content-Encoding': 'gzip', 'Content-Length': '10' } });

test('cleanForCache: abgeschnittenes JavaScript (gzip) wird nicht gecacht', async () => {
  const { cleanForCache } = ladeSw();
  const voll = 'function a() {\n  const imported = 1;\n  return foo(imported, { x: 1 });\n}\n';
  assert.equal((await cleanForCache(gzipJs(voll))).complete, true);
  assert.equal((await cleanForCache(gzipJs(voll.slice(0, 40)))).complete, false);
});

test('cleanForCache: ES-Modul gilt als vollständig', async () => {
  const { cleanForCache } = ladeSw();
  const modul = "import { x } from './x.js';\nexport const y = x + 1;\n";
  assert.equal((await cleanForCache(gzipJs(modul))).complete, true);
});

test('cleanForCache: abgeschnittenes CSS wird nicht gecacht', async () => {
  const { cleanForCache } = ladeSw();
  assert.equal((await cleanForCache(gzipJs('a { color: red; }\n', 'text/css'))).complete, true);
  assert.equal((await cleanForCache(gzipJs('a { color: red; }\nb { col', 'text/css'))).complete, false);
});
