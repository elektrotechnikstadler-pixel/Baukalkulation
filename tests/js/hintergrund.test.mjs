import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const quelle = await readFile(new URL('../../public/hintergrund.js', import.meta.url), 'utf8');

function umgebung(antworten) {
  const aufrufe = [];
  const ctx = {
    Response, setTimeout,
    fetch: async (url, init) => {
      aufrufe.push({ url: String(url), init });
      const a = antworten.shift();
      if (a instanceof Error) throw a;
      return a ?? new Response('{}', { status: 500 });
    },
  };
  ctx.window = ctx;
  vm.createContext(ctx);
  vm.runInContext(quelle, ctx);
  return { ctx, aufrufe };
}

const json = (body, status = 200) => new Response(JSON.stringify(body), { status });
const auftrag = (status, extra = {}) => json({ ok: true, auftrag: { id: 'a1', status, versuche: 0, maxVersuche: 3, ...extra } });

test('starten + abwarten liefert das Ergebnis und meldet Zwischenstände', async () => {
  const { ctx, aufrufe } = umgebung([
    json({ ok: true, auftragId: 'a1' }, 202),
    auftrag('wartend'),
    new TypeError('Netzwerk weg'),
    auftrag('laufend', { fortschrittText: 'KI analysiert' }),
    auftrag('fertig', { ergebnis: { ok: true, items: [1, 2] } }),
  ]);
  const stati = [];
  const erg = await ctx.bkHintergrund.ausfuehren('ai_scan_material', { hintergrund: true }, { pauseMs: 1, onStatus: a => stati.push(ctx.bkHintergrund.statusText(a)) });

  assert.deepEqual([...erg.items], [1, 2]);
  assert.deepEqual(stati, ['In Warteschlange …', 'KI analysiert', 'fertig']);
  assert.equal(aufrufe[0].init.method, 'POST');
  assert.match(aufrufe[1].url, /action=hintergrund_status&id=a1$/);
});

test('Fehlschlag wirft mit Meldung und Teilergebnis', async () => {
  const { ctx } = umgebung([auftrag('fehlgeschlagen', { meldung: 'SMTP fehlt', ergebnis: { output: 'log' } })]);
  await assert.rejects(ctx.bkHintergrund.abwarten('a1', { pauseMs: 1 }), e => e.message === 'SMTP fehlt' && e.ergebnis.output === 'log');
});

test('Serverfehler beim Start und ältere Server ohne Auftrag', async () => {
  const { ctx } = umgebung([json({ error: 'Zu viele' }, 429), json({ ok: true, items: [] })]);
  await assert.rejects(ctx.bkHintergrund.starten('x', {}), /Zu viele/);
  const direkt = await ctx.bkHintergrund.ausfuehren('ai_scan_material', {});
  assert.equal(direkt.ok, true);
});

test('wiederholte Netzfehler brechen ab', async () => {
  const { ctx } = umgebung(Array.from({ length: 7 }, () => new TypeError('offline')));
  await assert.rejects(ctx.bkHintergrund.abwarten('a1', { pauseMs: 1 }), /offline/);
});
