// ============================================================
// Kalkulation - Rechenregeln Material/Arbeitszeit: reine Helfer
// (AP-20261119 B3). Kein DOM-Zugriff - testbar per node:test.
// PHP-Gegenstück: App\Services\ProjektPositionen (materialVk,
// arbeitszeitZaehlt, summen); gemeinsame Fallliste
// tests/fixtures/kalkulation/faelle.json (E-036).
// ============================================================
(function (global) {
  function zahl(v) {
    const n = parseFloat(v);
    return Number.isFinite(n) ? n : 0;
  }

  // VK-Einzelpreis einer Materialposition.
  // vkDirekt: gespeicherter ek ist bereits der VK – kein Positions-/Globalaufschlag.
  // ohneGlobalAufschlag: nur der globale Projektaufschlag entfällt, der Positionsaufschlag bleibt.
  // Rabatt (%) reduziert den VK in jedem Fall.
  function bkMatVk(r, globalAufschlag) {
    const ek = zahl(r?.ek);
    const rabattFaktor = 1 - zahl(r?.rabatt) / 100;
    if (r?.vkDirekt) return ek * rabattFaktor;
    const ga = r?.ohneGlobalAufschlag ? 0 : zahl(globalAufschlag);
    return ek * (1 + zahl(r?.aufschlag) / 100) * (1 + ga / 100) * rabattFaktor;
  }

  // Aufschlüsselung je Position (Beträge je Zeile, also × Anzahl):
  //   ekGesamt  = EK × Anzahl
  //   gesamt    = VK × Anzahl
  //   aufschlag = (VK vor Rabatt − EK) × Anzahl  (Positions- + ggf. Globalaufschlag; vkDirekt → 0)
  //   marge     = gesamt − ekGesamt = aufschlag − Rabattbetrag (deckungsgleich mit dem Material-Gewinn)
  function bkMatPosition(r, globalAufschlag) {
    const anzahl = zahl(r?.anzahl);
    const ek = zahl(r?.ek);
    const vk = bkMatVk(r, globalAufschlag);
    const vkOhneRabatt = r?.vkDirekt ? ek : bkMatVk({ ...r, rabatt: 0 }, globalAufschlag);
    const ekGesamt = ek * anzahl;
    const gesamt = vk * anzahl;
    return {
      vk,
      gesamt,
      ekGesamt,
      aufschlag: (vkOhneRabatt - ek) * anzahl,
      marge: gesamt - ekGesamt,
    };
  }

  // Marge in % vom Verkaufspreis (Handelsspanne): marge / VK-Gesamt × 100; ohne Umsatz → null.
  // Ergänzt „Aufschlag €“ (Bezug EK), damit beide Spalten nicht dieselbe Zahl zeigen.
  function bkMargeProzent(marge, gesamt) {
    const vk = zahl(gesamt);
    return vk > 0 ? zahl(marge) / vk * 100 : null;
  }

  // Unproduktive Arbeitszeit zählt weder in Stunden noch in Beträgen (F3).
  function bkAzZaehlt(r) {
    return !!r && !r.unproduktiv;
  }

  function bkAzStunden(r) {
    return bkAzZaehlt(r) ? zahl(r.stunden) : 0;
  }

  function bkAzBetrag(r) {
    return bkAzZaehlt(r) ? zahl(r.stunden) * zahl(r.stundenpreis) : 0;
  }

  function bkAzFixkosten(r) {
    return bkAzZaehlt(r) ? zahl(r.stunden) * zahl(r.fixkosten) : 0;
  }

  // Projektsummen Material + Arbeitszeit (ohne Pauschalen – die hängen am Katalog).
  function bkKalkulationSummen(projekt) {
    const s = {
      matVk: 0, matEk: 0, matAufschlag: 0, matMarge: 0,
      azStunden: 0, azEin: 0, azFk: 0, azUnprodStunden: 0,
    };
    const ga = projekt?.materialAufschlagGlobal;
    (Array.isArray(projekt?.material) ? projekt.material : []).forEach(r => {
      if (!r || typeof r !== 'object') return;
      const p = bkMatPosition(r, ga);
      s.matVk += p.gesamt;
      s.matEk += p.ekGesamt;
      s.matAufschlag += p.aufschlag;
      s.matMarge += p.marge;
    });
    (Array.isArray(projekt?.arbeitszeit) ? projekt.arbeitszeit : []).forEach(r => {
      if (!r || typeof r !== 'object') return;
      if (!bkAzZaehlt(r)) { s.azUnprodStunden += zahl(r.stunden); return; }
      s.azStunden += bkAzStunden(r);
      s.azEin += bkAzBetrag(r);
      s.azFk += bkAzFixkosten(r);
    });
    return s;
  }

  global.bkMatVk = bkMatVk;
  global.bkMatPosition = bkMatPosition;
  global.bkMargeProzent = bkMargeProzent;
  global.bkAzZaehlt = bkAzZaehlt;
  global.bkAzStunden = bkAzStunden;
  global.bkAzBetrag = bkAzBetrag;
  global.bkAzFixkosten = bkAzFixkosten;
  global.bkKalkulationSummen = bkKalkulationSummen;
})(window);
