import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import vm from 'node:vm';

const lesen = p => readFile(new URL('../../' + p, import.meta.url), 'utf8');
const ctx = vm.createContext({});
vm.runInContext(await lesen('public/angebot-kalkulation.js'), ctx);
const { bkAngebot } = ctx;
const faelle = JSON.parse(await lesen('tests/fixtures/angebot/faelle.json'));
const plain = x => JSON.parse(JSON.stringify(x));

for (const f of faelle.positionen) {
  test('Kalkulation: ' + f.name, () => {
    assert.deepEqual(plain(bkAngebot.position(f.p)), f.soll);
  });
}

test('Summen: Material + Lohn = Netto, Textzeilen zählen nicht', () => {
  const s = bkAngebot.summen({ positionen: faelle.positionen.map(f => f.p) });
  const netto = faelle.positionen.reduce((n, f) => n + f.soll.gesamt, 0);
  assert.equal(s.netto, Math.round(netto * 100) / 100);
  assert.equal(Math.round((s.material + s.lohn) * 100) / 100, s.netto);
  assert.equal(s.lohn, 14.5 * 10 + 187.05);
  assert.equal(s.positionen, 5);
  assert.equal(s.stunden, 5.5);
});

test('Nummer A{yy}-NNNN fortlaufend über alle Projekte, pro Jahr neu', () => {
  const baustellen = [
    { angebote: [{ nr: 'A26-0003' }, { nr: 'A25-0099' }] },
    { angebote: [{ nr: 'A26-0011' }, { nr: 'X26-0500' }] },
    { },
  ];
  assert.equal(bkAngebot.naechsteNr(baustellen, 2026), 'A26-0012');
  assert.equal(bkAngebot.naechsteNr(baustellen, 2027), 'A27-0001');
});

test('Neues Angebot und Positionen: IDs bleiben eindeutig (auch nach fremdem Merge)', () => {
  const p = { id: 1, angebote: [{ id: 4, nr: 'A26-0001', positionen: [] }], nextAngebotId: 2 };
  const a = bkAngebot.neu(p, [p], 'MS', '2026-03-01');
  assert.equal(a.id, 5);
  assert.equal(a.nr, 'A26-0002');
  assert.equal(a.status, 'entwurf');
  a.positionen.push({ id: 7, typ: 'position' });
  assert.equal(bkAngebot.positionHinzu(a, { bezeichnung: 'Steckdose', id: 1 }).id, 8);
  assert.ok(bkAngebot.bearbeitbar(a));
  assert.ok(!bkAngebot.bearbeitbar({ ...a, status: 'angenommen' }));
  assert.ok(!bkAngebot.bearbeitbar({ ...a, projektId: 9 }));
});

test('Überführung ins Unterprojekt: Material in Kategorie „Angebot Nr“, Lohn nur auf Wunsch, Soll festgehalten', () => {
  const a = { id: 1, nr: 'A26-0007', lexId: 'lx-1', positionen: [
    { id: 1, typ: 'titel', bezeichnung: 'Küche' },
    { id: 2, bezeichnung: 'Steckdose', menge: 4, einheit: 'Stk', ek: 5, aufschlag: 30, lohnStd: 0.5, stundensatz: 60, stundenKatId: 3 },
    { id: 3, bezeichnung: 'Anfahrt', menge: 1, einheit: 'psch', lohnStd: 1, stundensatz: 60 },
    { id: 4, bezeichnung: 'Kleinmaterial', menge: 1, einheit: 'psch', ek: 20 },
  ] };
  const sub = { id: 9, parentId: 1, material: [{ id: 3 }], arbeitszeit: [], matKategorien: [{ id: 2, name: 'Alt' }], nextMatId: 1, nextAzId: 1, nextMatKatId: 1 };
  const ohne = bkAngebot.inProjekt(a, structuredClone(sub), { heute: '2026-03-02', kuerzel: 'MS' });
  assert.deepEqual(plain(ohne), { material: 2, arbeitszeit: 0, kategorieId: 3 });

  const r = bkAngebot.inProjekt(a, sub, { heute: '2026-03-02', kuerzel: 'MS', arbeitszeit: true });
  assert.deepEqual(plain(r), { material: 2, arbeitszeit: 2, kategorieId: 3 });
  assert.deepEqual(sub.matKategorien.map(k => k.name), ['Alt', 'Angebot A26-0007']);
  const neu = sub.material.filter(m => m.kategorieId === 3);
  assert.deepEqual(neu.map(m => [m.id, m.bezeichnung, m.anzahl, m.ek, m.aufschlag]), [[4, 'Steckdose', 4, 5, 30], [5, 'Kleinmaterial', 1, 20, 0]]);
  assert.deepEqual(sub.arbeitszeit.map(z => [z.beschreibung, z.stunden, z.stundenpreis, z.stundenKatId]), [['Küche – Steckdose', 2, 60, 3], ['Küche – Anfahrt', 1, 60, undefined]]);
  assert.deepEqual(plain(sub.ausAngebot), { parentId: 1, angebotId: 1, nr: 'A26-0007', lexId: 'lx-1', soll: { matVk: 46, azEin: 180, stunden: 3, summe: 226 } });
});
