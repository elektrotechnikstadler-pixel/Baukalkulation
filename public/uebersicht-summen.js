// ============================================================
// Gesamtübersicht - Summenberechnung: reine Helferfunktion
// (AP-20261101-gesamtuebersicht-filter). Kein DOM-Zugriff - testbar
// per node:test (Muster public/verwaltung-nav.js).
// ============================================================
(function (global) {
  // Liefert die Kennzahlen (Summen + Anzahl) für die aktuell sichtbaren
  // Zeilen der Gesamtübersicht. rows = Objekte {id, parentId, isSub,
  // excluded, ms, as, ps, abs, g, gewinn} (Oberprojekte bereits mit den
  // aggregierten Werten ihrer Unterprojekte). sichtbareIds = Set/Array
  // der sichtbaren Zeilen-IDs; null/undefined bedeutet: alle sichtbar.
  // Regel: sichtbare, nicht ausgeschlossene Oberprojekte/eigenständige
  // Baustellen zählen immer; sichtbare, nicht ausgeschlossene
  // Unterprojekte zählen nur, wenn ihr Oberprojekt NICHT sichtbar ist
  // (keine Doppelzählung). `anzahl` zählt alle sichtbaren Zeilen,
  // auch ausgeschlossene.
  function bkUebersichtSummen(rows, sichtbareIds) {
    const liste = Array.isArray(rows) ? rows : [];
    const alleSichtbar = sichtbareIds === null || sichtbareIds === undefined;

    // IDs einmal vorab als String-Set normalisieren: sichtbareIds kann
    // Zahlen (DOM-Reste) oder Strings (dataset.id) enthalten, row.parentId
    // kommt ungecastet aus appData. String(id)-Vergleich verhindert, dass
    // ein String-parentId als "nicht sichtbar" durchrutscht (Doppelzählung).
    let sichtbarSet = null;
    if (!alleSichtbar) {
      sichtbarSet = new Set();
      if (Array.isArray(sichtbareIds)) {
        sichtbareIds.forEach(id => sichtbarSet.add(String(id)));
      } else if (sichtbareIds && typeof sichtbareIds.forEach === 'function') {
        // Set-Erkennung per Duck-Typing statt `instanceof Set`: in Tests
        // (node:vm) laufen Set-Instanzen aus einem anderen Realm, dort
        // schlägt `instanceof` fehl, `.forEach()` funktioniert realm-sicher.
        sichtbareIds.forEach(id => sichtbarSet.add(String(id)));
      }
    }

    function istSichtbar(id) {
      if (alleSichtbar) return true;
      if (id === null || id === undefined) return false;
      return sichtbarSet.has(String(id));
    }

    let anzahl = 0;
    let totalMat = 0, totalAz = 0, totalP = 0, totalAbschlag = 0, totalGewinn = 0;

    liste.forEach(row => {
      if (!istSichtbar(row.id)) return;
      anzahl += 1;
      if (row.excluded) return;
      if (row.isSub && istSichtbar(row.parentId)) return;
      totalMat      += row.ms || 0;
      totalAz       += row.as || 0;
      totalP        += row.ps || 0;
      totalAbschlag += row.abs || 0;
      totalGewinn   += row.gewinn || 0;
    });

    const grand = totalMat + totalAz + totalP;
    const grandOffen = grand - totalAbschlag;

    return { anzahl, totalMat, totalAz, totalP, totalAbschlag, totalGewinn, grand, grandOffen };
  }

  // Anzeigename eines Kunden: Firma, sonst „Vorname Nachname“
  // (AP-20261119 B4/B5).
  function bkKundeAnzeigeName(kunde) {
    if (!kunde) return '';
    const firma = String(kunde.firma || '').trim();
    if (firma) return firma;
    const person = [kunde.vorname, kunde.nachname]
      .map(t => String(t || '').trim()).filter(Boolean).join(' ');
    if (person) return person;
    return String(kunde.name || '').trim();
  }

  // Index String(kundeId) → Anzeigename. String(id)-Normalisierung (E-096):
  // kundeId kann als Zahl oder String am Projekt hängen.
  function bkKundenNamenIndex(kunden) {
    const index = {};
    (Array.isArray(kunden) ? kunden : []).forEach(k => {
      if (k && k.id !== null && k.id !== undefined && k.id !== '') {
        index[String(k.id)] = bkKundeAnzeigeName(k);
      }
    });
    return index;
  }

  // Kundenname zu einer kundeId; '' wenn kein/unbekannter Kunde.
  function bkKundeNameFuerId(kunden, kundeId) {
    if (kundeId === null || kundeId === undefined || kundeId === '') return '';
    const k = (Array.isArray(kunden) ? kunden : [])
      .find(x => x && String(x.id) === String(kundeId));
    return bkKundeAnzeigeName(k);
  }

  // Tokenweise Suche: jeder Suchbegriff (durch Leerzeichen getrennt) muss
  // irgendwo in den übergebenen Feldern vorkommen (Groß/Klein egal).
  function bkSucheTokenTreffer(q, felder) {
    const tokens = String(q || '').toLowerCase().split(/\s+/).filter(Boolean);
    if (!tokens.length) return true;
    const heuhaufen = (Array.isArray(felder) ? felder : [felder])
      .map(f => (f === null || f === undefined) ? '' : String(f))
      .join(' ').toLowerCase();
    return tokens.every(t => heuhaufen.includes(t));
  }

  global.bkUebersichtSummen = bkUebersichtSummen;
  global.bkKundeAnzeigeName = bkKundeAnzeigeName;
  global.bkKundenNamenIndex = bkKundenNamenIndex;
  global.bkKundeNameFuerId = bkKundeNameFuerId;
  global.bkSucheTokenTreffer = bkSucheTokenTreffer;
})(window);
