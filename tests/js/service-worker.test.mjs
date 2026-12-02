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
