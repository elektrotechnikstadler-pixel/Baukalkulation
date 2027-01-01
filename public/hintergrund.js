// hintergrund.js – Hintergrundaufträge starten und abwarten (AP-06)
//
// Langläufer (KI-Belegerkennung, Erinnerungen, E-Mail-Versand) laufen serverseitig als Auftrag. Die Aktion liefert
// sofort {ok, auftragId}; dieses Skript fragt `hintergrund_status` mit wachsendem Abstand ab, bis der Auftrag fertig,
// fehlgeschlagen oder abgebrochen ist. Kurze Netzaussetzer (Baustelle, Mobilfunk) werden toleriert.
(function (root) {
  'use strict';

  const ENDE_FEHLER = ['fehlgeschlagen', 'abgebrochen'];
  const MAX_NETZFEHLER = 5;

  const warte = ms => new Promise(r => setTimeout(r, ms));

  async function json(res) {
    try { return await res.json(); } catch (e) { return null; }
  }

  /** Aktion per POST starten; liefert die Antwort (mit auftragId) oder wirft mit Servermeldung. */
  async function starten(action, body) {
    const res = await root.fetch('api.php?action=' + encodeURIComponent(action), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(body || {}),
    });
    const j = await json(res);
    if (!res.ok || !j || !j.ok) throw new Error((j && j.error) || ('Anfrage fehlgeschlagen (HTTP ' + res.status + ').'));
    return j;
  }

  /**
   * Wartet auf das Ende eines Auftrags. Liefert das Ergebnis bei „fertig“, sonst Error mit
   * `.auftrag` und `.ergebnis` (z. B. Skriptausgabe).
   * opts: { onStatus(auftrag), maxMs, pauseMs, abbruch: { abgebrochen: bool } }
   */
  async function abwarten(id, opts) {
    opts = opts || {};
    const bis = Date.now() + (opts.maxMs || 15 * 60 * 1000);
    let pause = opts.pauseMs || 700;
    let netzfehler = 0;
    while (Date.now() < bis) {
      if (opts.abbruch && opts.abbruch.abgebrochen) throw new Error('Abgebrochen.');
      let res;
      try {
        res = await root.fetch('api.php?action=hintergrund_status&id=' + encodeURIComponent(id), { cache: 'no-store' });
        netzfehler = 0;
      } catch (e) {
        if (++netzfehler > MAX_NETZFEHLER) throw e;
        await warte(pause);
        continue;
      }
      const j = await json(res);
      if (!res.ok || !j || !j.ok) throw new Error((j && j.error) || ('Status nicht abrufbar (HTTP ' + res.status + ').'));
      const a = j.auftrag;
      if (typeof opts.onStatus === 'function') {
        try { opts.onStatus(a); } catch (e) { /* Anzeige darf das Warten nicht abbrechen */ }
      }
      if (a.status === 'fertig') return a.ergebnis || {};
      if (ENDE_FEHLER.includes(a.status)) {
        const fehler = new Error(a.meldung || 'Der Hintergrundauftrag ist fehlgeschlagen.');
        fehler.auftrag = a;
        fehler.ergebnis = a.ergebnis || {};
        throw fehler;
      }
      await warte(pause);
      pause = Math.min(3000, Math.round(pause * 1.3));
    }
    throw new Error('Der Auftrag läuft noch. Das Ergebnis erscheint unter Admin → System → Hintergrundaufträge.');
  }

  /** Kurzer Anzeigetext zum Auftragsstand. */
  function statusText(a) {
    if (!a) return '';
    if (a.status === 'wartend') {
      return a.versuche > 0 ? 'Neuer Versuch geplant (' + (a.versuche + 1) + '/' + a.maxVersuche + ') …' : 'In Warteschlange …';
    }
    if (a.status === 'laufend') return a.fortschrittText || 'Läuft …';
    return a.status;
  }

  /** Starten und abwarten in einem Schritt. */
  async function ausfuehren(action, body, opts) {
    const start = await starten(action, body);
    if (!start.auftragId) return start; // ältere Server ohne Hintergrundaufträge antworten direkt
    return abwarten(start.auftragId, opts);
  }

  root.bkHintergrund = { starten, abwarten, ausfuehren, statusText };
})(typeof window !== 'undefined' ? window : globalThis);
