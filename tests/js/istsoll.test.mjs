import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const faelle = JSON.parse(await readFile(new URL('../fixtures/sollzeit/istsoll.json', import.meta.url), 'utf8')).faelle;
const script = await readFile(new URL('../../public/sollzeit.js', import.meta.url), 'utf8');
const context = {};
context.window = context;
vm.createContext(context);
vm.runInContext(script, context, { filename: 'public/sollzeit.js' });
const { bkIstSollPruefung, bkIstSollUebersicht, bkIstSollKarteHtml } = context;
const plain = v => JSON.parse(JSON.stringify(v));

const user = { sollstundenTag: 8, arbeitstage: '1,2,3,4,5' };

for (const fall of faelle) {
  test(`bkIstSollPruefung (wie PHP IstSollPruefung): ${fall.name}`, () => {
    const r = plain(bkIstSollPruefung(fall.entries, fall.mitarbeiter, fall.von, fall.bis));
    assert.equal(r.soll, fall.expected.soll);
    assert.equal(r.ist, fall.expected.ist);
    assert.equal(r.diff, fall.expected.diff);
    assert.deepEqual(r.fehlend, fall.expected.fehlend);
    assert.deepEqual(r.abweichung, fall.expected.abweichung);
  });
}

test('bkIstSollPruefung ignoriert virtuelle Feiertage und Einträge anderer Benutzer', () => {
  const u = { ...user, username: 'anna' };
  const r = bkIstSollPruefung([
    { datum: '2025-03-04', typ: 'arbeit', stunden: 8, username: 'bernd' },
    { datum: '2025-03-04', typ: 'feiertag', stunden: 8, _virtual: true },
  ], u, '2025-03-04', '2025-03-04');
  assert.deepEqual(plain(r.fehlend), ['2025-03-04']);
  assert.equal(r.ist, 0);
});

test('bkIstSollUebersicht zählt heute erst mit, sobald gebucht wurde', () => {
  const entries = [
    { datum: '2025-04-14', typ: 'arbeit', stunden: 8 },
    { datum: '2025-04-15', typ: 'arbeit', stunden: 8 },
  ];
  const ohneHeute = bkIstSollUebersicht(entries, user, { heute: '2025-04-16' });
  assert.equal(ohneHeute.bis, '2025-04-15');
  assert.equal(ohneHeute.woche.von, '2025-04-14');
  assert.equal(ohneHeute.woche.diff, 0);
  assert.equal(ohneHeute.monat.von, '2025-04-01');
  assert.equal(ohneHeute.monat.fehlend.length, 9, '01.–11.04. ohne Buchung (9 Werktage)');

  const mitHeute = bkIstSollUebersicht([...entries, { datum: '2025-04-16', typ: 'arbeit', stunden: 7 }], user, { heute: '2025-04-16' });
  assert.equal(mitHeute.bis, '2025-04-16');
  assert.equal(mitHeute.woche.soll, 24);
  assert.equal(mitHeute.woche.diff, -1);
});

test('bkIstSollUebersicht: Montag ohne Buchung ergibt leere Woche (kein Fehlalarm)', () => {
  const r = bkIstSollUebersicht([], user, { heute: '2025-04-14' });
  assert.equal(r.woche.soll, 0);
  assert.deepEqual(plain(r.woche.fehlend), []);
});

test('bkIstSollKarteHtml: Mehrstunden (Ist > Soll) sind grün und kein Befund', () => {
  const html = bkIstSollKarteHtml(bkIstSollUebersicht([
    { datum: '2025-09-01', typ: 'arbeit', stunden: 8 },
    { datum: '2025-09-02', typ: 'arbeit', stunden: 8.5 },
  ], user, { heute: '2025-09-03' }));
  assert.match(html, /✓ Ist ≥ Soll/);
  assert.doesNotMatch(html, /prüfen|#FF3B30|Tage anzeigen/);
  assert.match(html, /\+0,50 h/);
});

test('bkIstSollKarteHtml zeigt OK bzw. die zu prüfenden Tage', () => {
  const ok = bkIstSollKarteHtml(bkIstSollUebersicht([{ datum: '2025-09-01', typ: 'arbeit', stunden: 8 }], user, { heute: '2025-09-01' }));
  assert.match(ok, /✓ Ist ≥ Soll/);
  assert.match(ok, /bis heute/);
  assert.doesNotMatch(ok, /Tage anzeigen/);

  const nok = bkIstSollKarteHtml(bkIstSollUebersicht([
    { datum: '2025-03-31', typ: 'arbeit', stunden: 8 },
    { datum: '2025-04-01', typ: 'arbeit', stunden: 8 },
    { datum: '2025-04-03', typ: 'arbeit', stunden: 6.5 },
  ], user, { heute: '2025-04-04' }));
  assert.match(nok, /⚠ 2 Tag\(e\) prüfen/);
  assert.match(nok, /bis gestern/);
  assert.match(nok, /Mi 02\.04\. – keine Buchung/);
  assert.match(nok, /Do 03\.04\. – Ist 6,50 h \/ Soll 8,00 h \(−1,50 h\)/);
  assert.match(nok, /Woche[\s\S]*−9,50 h/);
});
