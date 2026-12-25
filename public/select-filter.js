/*
 * Suchfeld für lange Auswahllisten (Kunde, Projekt …).
 * Jedes <select data-bk-filter="Platzhalter"> bekommt automatisch ein Suchfeld davor.
 * Gefiltert wird durch Neuaufbau der Optionen (versteckte <option> funktionieren auf iOS nicht).
 * Leere Option (Wert '' oder '0') und aktuelle Auswahl bleiben immer sichtbar; ersetzt die Anwendung die Optionen,
 * wird die Liste neu übernommen.
 */
(function (global) {
  'use strict';

  const norm = s => String(s || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');

  function passt(text, q) {
    const woerter = norm(q).split(/\s+/).filter(Boolean);
    const t = norm(text);
    return woerter.every(w => t.includes(w));
  }

  function bkSelectFilter(sel, placeholder) {
    if (!sel || sel.dataset.bkFilterInit) return null;
    sel.dataset.bkFilterInit = '1';
    const doc = sel.ownerDocument;
    const input = doc.createElement('input');
    input.type = 'search';
    input.className = (sel.className || 'form-control') + ' bk-select-filter';
    input.placeholder = placeholder || sel.dataset.bkFilter || '🔍 Suchen …';
    input.autocomplete = 'off';
    input.setAttribute('aria-label', input.placeholder);
    input.style.cssText = sel.style.cssText;
    input.style.marginBottom = '4px';
    sel.parentNode.insertBefore(input, sel);

    let alle = [];
    let beobachter = null;
    const merken = () => { alle = Array.from(sel.options).map(o => o.cloneNode(true)); };
    const anwenden = () => {
      const q = input.value;
      const wert = sel.value;
      while (sel.firstChild) sel.removeChild(sel.firstChild);
      alle.forEach(o => {
        if (!q || o.value === '' || o.value === '0' || o.value === wert || passt(o.textContent + ' ' + (o.dataset.nr || ''), q)) {
          sel.appendChild(o.cloneNode(true));
        }
      });
      sel.value = wert;
      // Eigene Änderungen verwerfen – der Observer läuft asynchron, sonst Endlosschleife (Seite hängt).
      if (beobachter) beobachter.takeRecords();
    };
    merken();
    input.addEventListener('input', anwenden);
    if (global.MutationObserver) {
      beobachter = new global.MutationObserver(() => {
        merken();
        if (input.value) anwenden();
      });
      beobachter.observe(sel, { childList: true });
    }
    sel._bkFilter = { input, anwenden, merken };
    return input;
  }

  function scan(root) {
    if (!root || !root.querySelectorAll) return;
    if (root.matches && root.matches('select[data-bk-filter]')) bkSelectFilter(root);
    root.querySelectorAll('select[data-bk-filter]').forEach(s => bkSelectFilter(s));
  }

  global.bkSelectFilter = bkSelectFilter;
  global.bkSelectFilterScan = scan;
  global.bkSelectFilterPasst = passt;

  const doc = global.document;
  if (doc && global.MutationObserver) {
    const start = () => {
      scan(doc.body);
      new global.MutationObserver(ms => ms.forEach(m => m.addedNodes.forEach(scan)))
        .observe(doc.body, { childList: true, subtree: true });
    };
    if (doc.body) start(); else doc.addEventListener('DOMContentLoaded', start);
  }
})(typeof window !== 'undefined' ? window : globalThis);
