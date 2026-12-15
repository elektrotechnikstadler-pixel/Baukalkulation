/* Seitenumbrüche für html2pdf-Exporte (Desktop, Mobil, Module).
 *
 * html2pdf rastert den Inhalt zu einem Bild und schneidet es in A4-Seiten. Eigene
 * Umbruch-Logik ('avoid-all'/'css') wiederholt keine Tabellenköpfe, lässt
 * Überschriften allein am Seitenende stehen und rechnet mit einer leicht anderen
 * Seitenhöhe als beim Zerschneiden (Versatz ≈ 0,5 px je Seite).
 *
 * bkPdfVorbereiten(element, opt) setzt deshalb die Umbrüche vorab selbst:
 *  - Abstandhalter bis exakt zur Schnittkante der jeweiligen Seite,
 *  - lange Tabellen werden geteilt, der Tabellenkopf (thead) wird wiederholt,
 *  - Überschriften bleiben beim folgenden Inhalt, Summenzeilen (tfoot) bei der
 *    letzten Zeile, Zeilen und kleine Blöcke werden nicht zerschnitten,
 *  - vorhandenes page-break-before/after:always wird beachtet.
 * Rückgabe: die html2pdf-Optionen, mit pagebreak-Modus, der nichts mehr verschiebt.
 */
(function (root) {
  'use strict';

  const FORMATE = { a4: [210, 297], a3: [297, 420], a5: [148, 210], letter: [215.9, 279.4] };
  const PUFFER = 2; // px Sicherheitsabstand zur Schnittkante

  // Gleiche Rechnung wie html2pdf/html2canvas: Container = Innenbreite in mm als CSS-px,
  // Canvas = aufgerundete Breite × scale, Seite = floor(Canvasbreite × Seitenverhältnis).
  function bkPdfSeitenMasse(opt) {
    opt = opt || {};
    const j = opt.jsPDF || {};
    let m = opt.margin == null ? 0 : opt.margin;
    if (typeof m === 'number') m = [m, m, m, m];
    else if (m.length === 2) m = [m[0], m[1], m[0], m[1]];
    let [w, h] = Array.isArray(j.format) ? j.format : (FORMATE[String(j.format || 'a4').toLowerCase()] || FORMATE.a4);
    const quer = String(j.orientation || 'portrait').toLowerCase().startsWith('l');
    if (quer ? h > w : w > h) [w, h] = [h, w];
    const innenB = w - m[1] - m[3];
    const innenH = h - m[0] - m[2];
    const breitePx = innenB * 96 / 25.4;
    const scale = (opt.html2canvas && opt.html2canvas.scale) || 1;
    const canvasB = Math.floor(Math.ceil(breitePx) * scale);
    const seitePx = Math.floor(canvasB * (innenH / innenB)) / scale;
    return { breitePx, seitePx };
  }

  function istUmbruch(stil, art) {
    const v = stil['break' + art] || stil['pageBreak' + art];
    return v === 'always' || v === 'page' || v === 'left' || v === 'right';
  }

  function paginieren(wurzel, seitePx) {
    const basis = () => wurzel.getBoundingClientRect().top;
    const oben = (el) => el.getBoundingClientRect().top - basis();
    const unten = (el) => el.getBoundingClientRect().bottom - basis();
    let seitenEnde = seitePx;

    // Seiten überspringen, die ein (zu hohes) Element bereits gefüllt hat
    const nachziehen = (y) => { while (y >= seitenEnde - 0.01) seitenEnde += seitePx; };

    // Abstandhalter vor el bis zur aktuellen Schnittkante
    function umbruchVor(el) {
      const platz = document.createElement('div');
      platz.className = 'bk-pdf-umbruch';
      platz.style.cssText = 'display:block;height:0;margin:0;padding:0;border:0;';
      el.parentNode.insertBefore(platz, el);
      el.style.marginTop = '0';
      el.style.breakBefore = 'auto';
      el.style.pageBreakBefore = 'auto';
      const h = Math.max(0, seitenEnde - oben(platz));
      platz.style.height = h + 'px';
      seitenEnde += seitePx;
    }

    const passt = (y) => y <= seitenEnde - PUFFER;
    const istTitel = (el) => /^H[1-6]$/.test(el.tagName) || el.hasAttribute('data-pdf-mit-naechstem');

    // Höhe, die vom Folgeelement mindestens mit auf die Seite muss
    function anfangVon(el) {
      if (!el) return null;
      if (el.tagName === 'TABLE') {
        const r = el.tBodies[0] && el.tBodies[0].rows[0];
        return r ? unten(r) : unten(el);
      }
      return Math.min(unten(el), oben(el) + 40);
    }

    function tabelle(tab) {
      for (;;) {
        if (passt(unten(tab))) return;
        const kopf = tab.tHead;
        const zeilen = [];
        Array.from(tab.tBodies).forEach(tb => zeilen.push(...tb.rows));
        const fuss = tab.tFoot ? Array.from(tab.tFoot.rows) : [];
        if (!zeilen.length) { if (oben(tab) > seitenEnde - seitePx + 1) umbruchVor(tab); return; }
        let i = zeilen.findIndex(r => !passt(unten(r)));
        if (i === -1) {
          // nur die Summenzeile passt nicht mehr → letzte Zeile mitnehmen
          if (!fuss.length || passt(unten(fuss[fuss.length - 1]))) return;
          i = zeilen.length - 1;
        }
        if (i === 0) {
          const seitenAnfang = seitenEnde - seitePx;
          if (oben(tab) <= seitenAnfang + 1) { nachziehen(unten(zeilen[0])); return; } // Zeile höher als eine Seite
          umbruchVor(tab);
          continue;
        }
        const neu = tab.cloneNode(false);
        neu.removeAttribute('id');
        if (kopf) neu.appendChild(kopf.cloneNode(true));
        const tb = document.createElement('tbody');
        zeilen.slice(i).forEach(r => tb.appendChild(r));
        neu.appendChild(tb);
        if (tab.tFoot) neu.appendChild(tab.tFoot);
        Array.from(tab.tBodies).forEach(b => { if (!b.rows.length) b.remove(); });
        tab.parentNode.insertBefore(neu, tab.nextSibling);
        umbruchVor(neu);
        tab = neu;
      }
    }

    function block(el) {
      const kinder = Array.from(el.children);
      for (let k = 0; k < kinder.length; k++) {
        const c = kinder[k];
        const stil = getComputedStyle(c);
        if (stil.display === 'none' || stil.position === 'absolute' || stil.position === 'fixed') continue;
        if (c.tagName === 'STYLE' || c.tagName === 'SCRIPT' || c.classList.contains('bk-pdf-umbruch')) continue;
        if (istUmbruch(stil, 'Before') && oben(c) > seitenEnde - seitePx + 1) umbruchVor(c);
        nachziehen(oben(c));
        if (istTitel(c)) {
          const naechstes = kinder.slice(k + 1).find(n => n.getBoundingClientRect().height > 0);
          const bis = Math.max(unten(c), anfangVon(naechstes) || 0);
          if (!passt(bis) && oben(c) > seitenEnde - seitePx + 1 && bis - oben(c) < seitePx) umbruchVor(c);
        } else if (c.tagName === 'TABLE') {
          tabelle(c);
        } else if (!passt(unten(c))) {
          const h = c.getBoundingClientRect().height;
          if (h > seitePx * 0.8 && c.children.length && stil.display !== 'flex' && stil.display !== 'grid') {
            block(c);
          } else if (h < seitePx && oben(c) > seitenEnde - seitePx + 1) {
            umbruchVor(c);
          }
        }
        nachziehen(unten(c) - 1);
        if (istUmbruch(stil, 'After')) {
          const nach = kinder.slice(k + 1).find(n => n.getBoundingClientRect().height > 0);
          if (nach) { nach.style.pageBreakBefore = 'always'; }
        }
      }
    }

    block(wurzel);
  }

  function bkPdfVorbereiten(element, opt) {
    const neu = Object.assign({}, opt, { pagebreak: { mode: ['legacy'] } });
    if (!element || typeof document === 'undefined') return neu;
    try {
      const { breitePx, seitePx } = bkPdfSeitenMasse(opt);
      const rahmen = document.createElement('div');
      rahmen.style.cssText = 'position:absolute;left:-20000px;top:0;width:' + breitePx + 'px;';
      const platzhalter = document.createComment('bk-pdf');
      const eltern = element.parentNode;
      if (eltern) eltern.replaceChild(platzhalter, element);
      rahmen.appendChild(element);
      document.body.appendChild(rahmen);
      try {
        paginieren(element, seitePx);
      } finally {
        if (eltern) platzhalter.parentNode.replaceChild(element, platzhalter);
        else rahmen.removeChild(element);
        rahmen.remove();
      }
    } catch (e) {
      console.warn('PDF-Seitenumbruch:', e);
    }
    return neu;
  }

  const api = { bkPdfVorbereiten, bkPdfSeitenMasse };
  if (typeof module !== 'undefined' && module.exports) module.exports = api;
  Object.assign(root, api);
})(typeof window !== 'undefined' ? window : globalThis);
