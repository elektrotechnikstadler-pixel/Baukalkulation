/*
 * Angebote im Projekt (reine Datenlogik, testbar) – global `bkAngebot`.
 * Ein Angebot hat einen Abschnitt; jede Position kann Material und Lohn enthalten:
 *   Material-VK = EK × (1 + Aufschlag %), Lohn = Std/Einheit × Stundensatz, EP = Material-VK + Lohn (je 4 Stellen),
 *   Gesamt = Menge (4 Stellen) × EP auf Cent – wie ProjektPositionen::angebotPosition()/zeilenbetrag() in PHP.
 * Gemeinsame Fallliste mit PHPUnit: tests/fixtures/angebot/faelle.json.
 */
(function (global) {
  'use strict';

  // Kaufmännisch runden wie PHP round() (toPrecision fängt 1.005-Darstellungsfehler ab).
  const rund = (x, n) => {
    const f = 10 ** n;
    const v = Number(x) || 0;
    return Math.sign(v) * Math.round(Number((Math.abs(v) * f).toPrecision(15))) / f;
  };
  const zahl = x => Number(x) || 0;

  function position(p) {
    if (!p || p.typ === 'titel') return { matVk: 0, lohn: 0, ep: 0, gesamt: 0, stunden: 0, ekGesamt: 0 };
    const menge = zahl(p.menge);
    const matVk = rund(zahl(p.ek) * (1 + zahl(p.aufschlag) / 100), 4);
    const lohn = rund(zahl(p.lohnStd) * zahl(p.stundensatz), 4);
    const ep = rund(matVk + lohn, 4);
    return {
      matVk, lohn, ep,
      gesamt: rund(rund(menge, 4) * ep, 2),
      stunden: rund(menge * zahl(p.lohnStd), 4),
      ekGesamt: rund(menge * zahl(p.ek), 2),
    };
  }

  function summen(a) {
    const s = { material: 0, lohn: 0, netto: 0, stunden: 0, ek: 0, positionen: 0 };
    ((a && a.positionen) || []).forEach(p => {
      if (!p || p.typ === 'titel') return;
      const r = position(p);
      s.lohn += rund(rund(zahl(p.menge), 4) * r.lohn, 2);
      s.netto += r.gesamt;
      s.stunden += r.stunden;
      s.ek += r.ekGesamt;
      s.positionen++;
    });
    ['lohn', 'netto', 'ek'].forEach(k => { s[k] = rund(s[k], 2); });
    s.stunden = rund(s.stunden, 4);
    // Lohnanteil je Zeile auf Cent; Material = Netto − Lohn, damit beide Anteile genau die Nettosumme ergeben.
    s.material = rund(s.netto - s.lohn, 2);
    return s;
  }

  /** Nächste Angebotsnummer A{yy}-NNNN über alle Projekte (wie P{yy}-NNNN). */
  function naechsteNr(baustellen, jahr) {
    const yy = String(jahr || new Date().getFullYear()).slice(-2);
    const rx = new RegExp('^A' + yy + '-(\\d{4})$');
    let max = 0;
    (baustellen || []).forEach(b => (b.angebote || []).forEach(a => {
      const m = rx.exec(String(a.nr || ''));
      if (m) max = Math.max(max, parseInt(m[1], 10));
    }));
    return 'A' + yy + '-' + String(max + 1).padStart(4, '0');
  }

  function neu(projekt, baustellen, von, heute) {
    if (!Array.isArray(projekt.angebote)) projekt.angebote = [];
    const maxId = projekt.angebote.reduce((m, a) => Math.max(m, zahl(a.id)), 0);
    const id = Math.max(zahl(projekt.nextAngebotId) || 1, maxId + 1);
    projekt.nextAngebotId = id + 1;
    const a = {
      id, nr: naechsteNr(baustellen, heute ? String(heute).slice(0, 4) : undefined), name: '',
      status: 'entwurf', erstelltAm: heute || new Date().toISOString().slice(0, 10), erstelltVon: von || '',
      positionen: [], nextPosId: 1,
    };
    projekt.angebote.push(a);
    return a;
  }

  function positionHinzu(a, werte) {
    if (!Array.isArray(a.positionen)) a.positionen = [];
    const maxId = a.positionen.reduce((m, p) => Math.max(m, zahl(p.id)), 0);
    const id = Math.max(zahl(a.nextPosId) || 1, maxId + 1);
    a.nextPosId = id + 1;
    const p = Object.assign({ id, typ: 'position', bezeichnung: '', langtext: '', menge: 1, einheit: 'Stk', ek: 0, aufschlag: 0, lohnStd: 0, stundensatz: 0 }, werte || {}, { id });
    a.positionen.push(p);
    return p;
  }

  const bearbeitbar = a => !!a && a.status !== 'angenommen' && !a.projektId;

  /**
   * Angenommenes Angebot → Inhalt des neuen Unterprojekts. Material landet in der Kategorie „Angebot Nr“
   * (Material-EK × Menge, Aufschlag bleibt). Lohn wird nur auf Wunsch als Arbeitszeit übernommen –
   * sonst zählt er doppelt, sobald die Zeiterfassung echte Stunden bucht. `ausAngebot.soll` hält die Kalkulation fest
   * (Schlüssel matVk/azEin/summe – PriceFilter blendet sie für Nutzer ohne Preisrecht aus).
   */
  function inProjekt(a, sub, opt) {
    const o = opt || {};
    const heute = o.heute || new Date().toISOString().slice(0, 10);
    const kuerzel = o.kuerzel || '';
    if (!Array.isArray(sub.material)) sub.material = [];
    if (!Array.isArray(sub.arbeitszeit)) sub.arbeitszeit = [];
    if (!Array.isArray(sub.matKategorien)) sub.matKategorien = [];
    const id = (feld, liste) => {
      const max = liste.reduce((m, x) => Math.max(m, zahl(x.id)), 0);
      const n = Math.max(zahl(sub[feld]) || 1, max + 1);
      sub[feld] = n + 1;
      return n;
    };
    const kat = { id: id('nextMatKatId', sub.matKategorien), name: 'Angebot ' + (a.nr || '') };
    let titel = '';
    let material = 0;
    let arbeitszeit = 0;
    (a.positionen || []).forEach(p => {
      if (p.typ === 'titel') { titel = String(p.bezeichnung || '').trim(); return; }
      const menge = zahl(p.menge);
      const bez = String(p.bezeichnung || '').trim() || 'Position';
      if (zahl(p.ek) !== 0 || zahl(p.lohnStd) === 0) {
        sub.material.push({
          id: id('nextMatId', sub.material), bezeichnung: bez, anzahl: menge, einheit: p.einheit || 'Stk',
          ek: zahl(p.ek), aufschlag: zahl(p.aufschlag), rabatt: 0, kategorieId: kat.id,
          erstelltVon: kuerzel, datum: heute, ausAngebot: a.nr || true,
        });
        material++;
      }
      if (o.arbeitszeit && zahl(p.lohnStd) !== 0) {
        sub.arbeitszeit.push({
          id: id('nextAzId', sub.arbeitszeit), beschreibung: (titel ? titel + ' – ' : '') + bez, datum: heute,
          stunden: rund(menge * zahl(p.lohnStd), 4), stundenpreis: zahl(p.stundensatz), fixkosten: 0,
          stundenKatId: p.stundenKatId || undefined, erstelltVon: kuerzel, ausAngebot: a.nr || true,
        });
        arbeitszeit++;
      }
    });
    if (material) sub.matKategorien.push(kat);
    const s = summen(a);
    sub.ausAngebot = { parentId: o.parentId || sub.parentId || null, angebotId: a.id, nr: a.nr || '', lexId: a.lexId || '',
      soll: { matVk: s.material, azEin: s.lohn, stunden: s.stunden, summe: s.netto } };
    return { material, arbeitszeit, kategorieId: material ? kat.id : null };
  }

  global.bkAngebot = { position, summen, naechsteNr, neu, positionHinzu, bearbeitbar, inProjekt, rund };
})(typeof window !== 'undefined' ? window : globalThis);
