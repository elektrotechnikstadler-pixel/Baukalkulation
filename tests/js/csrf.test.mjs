import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const quelle = await readFile(new URL('../../public/csrf.js', import.meta.url), 'utf8');

function umgebung(cookie, antworten) {
  const aufrufe = [];
  const ctx = {
    URL, Headers, Request, Response,
    location: { href: 'https://bk.example/index.html' },
    document: { cookie },
    fetch: async (input, init) => {
      aufrufe.push({ url: String(input.url ?? input), headers: new Headers(init?.headers), init });
      return antworten.shift() ?? new Response('{}', { status: 200 });
    },
  };
  ctx.window = ctx;
  vm.createContext(ctx);
  vm.runInContext(quelle, ctx);
  return { ctx, aufrufe };
}

test('Token aus dem Cookie lesen', () => {
  const { ctx } = umgebung('', []);
  assert.equal(ctx.bkCsrf.tokenAusCookie('a=1; bk_csrf=abc123; b=2'), 'abc123');
  assert.equal(ctx.bkCsrf.tokenAusCookie('xbk_csrf=nein'), '');
  assert.equal(ctx.bkCsrf.tokenAusCookie(''), '');
});

test('Token nur für eigene API-Endpunkte und schreibende Methoden', () => {
  const { ctx } = umgebung('', []);
  const b = 'https://bk.example/index.html';
  assert.equal(ctx.bkCsrf.braucheToken('api.php?action=save', 'POST', b), true);
  assert.equal(ctx.bkCsrf.braucheToken('/din1090_api.php', 'delete', b), true);
  assert.equal(ctx.bkCsrf.braucheToken('api.php?action=load', 'GET', b), false);
  assert.equal(ctx.bkCsrf.braucheToken('api.php?action=load', undefined, b), false);
  assert.equal(ctx.bkCsrf.braucheToken('https://fremd.example/api.php', 'POST', b), false);
  assert.equal(ctx.bkCsrf.braucheToken('sw.js', 'POST', b), false);
  assert.equal(ctx.bkCsrf.braucheToken('myapi.php', 'POST', b), false);
});

test('fetch ergänzt die Kopfzeile, behält eigene Kopfzeilen', async () => {
  const { ctx, aufrufe } = umgebung('bk_csrf=t1', []);
  await ctx.fetch('api.php?action=save', { method: 'POST', headers: { 'Content-Type': 'application/json' } });
  await ctx.fetch('api.php?action=load');
  assert.equal(aufrufe[0].headers.get('X-CSRF-Token'), 't1');
  assert.equal(aufrufe[0].headers.get('Content-Type'), 'application/json');
  assert.equal(aufrufe[1].headers.get('X-CSRF-Token'), null);
});

test('Request-Objekt wird ebenfalls ergänzt', async () => {
  const { ctx, aufrufe } = umgebung('bk_csrf=t1', []);
  await ctx.fetch(new Request('https://bk.example/api.php?action=save', { method: 'POST', body: '{}' }));
  assert.equal(aufrufe[0].headers.get('X-CSRF-Token'), 't1');
});

test('403 mit csrf: einmal wiederholen, wenn der Server ein neues Token gesetzt hat', async () => {
  const antworten = [new Response('{"csrf":true}', { status: 403 })];
  const { ctx, aufrufe } = umgebung('bk_csrf=alt', antworten);
  const orig = antworten[0];
  // Server setzt mit der 403-Antwort ein neues Cookie.
  Object.defineProperty(orig, 'status', { get() { ctx.document.cookie = 'bk_csrf=neu'; return 403; } });
  const res = await ctx.fetch('api.php?action=save', { method: 'POST', body: '{}' });
  assert.equal(res.status, 200);
  assert.deepEqual(aufrufe.map(a => a.headers.get('X-CSRF-Token')), ['alt', 'neu']);
});

test('403 ohne neues Token: keine Wiederholung', async () => {
  const { ctx, aufrufe } = umgebung('bk_csrf=t1', [new Response('{"csrf":true}', { status: 403 })]);
  const res = await ctx.fetch('api.php?action=save', { method: 'POST' });
  assert.equal(res.status, 403);
  assert.equal(aufrufe.length, 1);
});

test('Doppeltes Laden patcht fetch nicht zweimal', async () => {
  const { ctx, aufrufe } = umgebung('bk_csrf=t1', []);
  vm.runInContext(quelle, ctx);
  await ctx.fetch('api.php?action=save', { method: 'POST' });
  assert.equal(aufrufe.length, 1);
  assert.equal(aufrufe[0].headers.get('X-CSRF-Token'), 't1');
});
