/*
 * Positionen zwischen Projekten/Unterprojekten verschieben (reine Datenlogik, testbar).
 * Material behält seine Kategorie: Im Ziel wird die gleichnamige Kategorie genutzt oder angelegt –
 * die Kategorie-ID des Quellprojekts gilt im Ziel nicht (sonst unsichtbare Position).
 */
(function (global) {
  'use strict';

  const naechsteId = (b, feld, liste, idFeld) => {
    const max = (liste || []).reduce((m, x) => Math.max(m, Number(x[idFeld]) || 0), 0);
    const id = Math.max(Number(b[feld]) || 1, max + 1);
    b[feld] = id + 1;
    return id;
  };

  function zielKategorie(dest, name) {
    if (!name) return null;
    if (!Array.isArray(dest.matKategorien)) dest.matKategorien = [];
    const n = String(name).trim().toLowerCase();
    let kat = dest.matKategorien.find(k => String(k.name || '').trim().toLowerCase() === n);
    if (!kat) {
      kat = { id: naechsteId(dest, 'nextMatKatId', dest.matKategorien, 'id'), name: String(name).trim() };
      dest.matKategorien.push(kat);
    }
    return kat.id;
  }

  function quellKategorieName(src, katId) {
    if (!katId) return '';
    const kat = (src.matKategorien || []).find(k => k.id === katId);
    return kat ? kat.name : '';
  }

  // Material ohne (gültige) Kategorie – verwaiste Kategorie-IDs zählen als „Ohne Kategorie“.
  function ohneKategorie(b) {
    const ids = new Set((b.matKategorien || []).map(k => k.id));
    return (b.material || []).filter(r => !r.kategorieId || !ids.has(r.kategorieId));
  }

  const ART = {
    material:    { liste: 'material',    idFeld: 'id',      next: 'nextMatId' },
    arbeitszeit: { liste: 'arbeitszeit', idFeld: 'id',      next: 'nextAzId' },
    pauschale:   { liste: 'pauschalen',  idFeld: 'entryId', next: 'nextPauschaleEntryId' },
  };

  function einfuegen(src, dest, art, item) {
    const a = ART[art];
    if (!Array.isArray(dest[a.liste])) dest[a.liste] = [];
    if (art === 'material') item.kategorieId = zielKategorie(dest, quellKategorieName(src, item.kategorieId));
    item[a.idFeld] = naechsteId(dest, a.next, dest[a.liste], a.idFeld);
    dest[a.liste].unshift(item);
  }

  function position(src, dest, art, id) {
    const a = ART[art];
    if (!a || !src || !dest || src === dest) return null;
    const liste = src[a.liste] || [];
    const idx = liste.findIndex(x => x[a.idFeld] === id);
    if (idx < 0) return null;
    const [item] = liste.splice(idx, 1);
    einfuegen(src, dest, art, item);
    return item;
  }

  function kategorie(src, dest, katId) {
    if (!src || !dest || src === dest) return null;
    const kat = (src.matKategorien || []).find(k => k.id === katId);
    if (!kat) return null;
    const items = (src.material || []).filter(r => r.kategorieId === katId);
    src.material = (src.material || []).filter(r => r.kategorieId !== katId);
    src.matKategorien = src.matKategorien.filter(k => k.id !== katId);
    zielKategorie(dest, kat.name);
    // Reihenfolge innerhalb der Kategorie beibehalten (einfuegen() setzt jeweils nach vorn).
    items.slice().reverse().forEach(item => {
      if (!Array.isArray(dest.material)) dest.material = [];
      item.kategorieId = zielKategorie(dest, kat.name);
      item.id = naechsteId(dest, 'nextMatId', dest.material, 'id');
      dest.material.unshift(item);
    });
    return { name: kat.name, anzahl: items.length };
  }

  global.bkVerschieben = { position, kategorie, ohneKategorie, zielKategorie };
})(typeof window !== 'undefined' ? window : globalThis);
