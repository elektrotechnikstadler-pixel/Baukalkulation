// ============================================================
// Datei öffnen / teilen / herunterladen (Desktop + Mobil)
// ============================================================
// In der iOS-Homescreen-App (PWA) ist window.open blockiert bzw. öffnet
// Safari ohne Anmeldung – Dateien ließen sich dort z. T. nicht aufrufen.
// Darum: Bilder und PDFs in einer App-eigenen Ansicht, alles andere im
// neuen Tab bzw. (PWA) als Download – immer synchron im Fingertipp.
// Teilen (WhatsApp, Mail …) läuft wie in der Wissenssammlung über den
// System-Teilen-Dialog; die Datei wird beim Öffnen des Dialogs vorab
// geladen, weil iOS share() nur direkt in der Nutzeraktion erlaubt.
// Reine Helfer (bkDateiMime, bkDateiOeffnenModus) sind per node:test testbar.
// ============================================================
(function (global) {
  'use strict';

  const MIMES = {
    pdf: 'application/pdf', jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', gif: 'image/gif',
    webp: 'image/webp', bmp: 'image/bmp', heic: 'image/heic', heif: 'image/heif', svg: 'image/svg+xml',
    txt: 'text/plain', csv: 'text/csv', zip: 'application/zip', json: 'application/json', xml: 'application/xml',
    doc: 'application/msword', xls: 'application/vnd.ms-excel',
    docx: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    xlsx: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    pptx: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    mp4: 'video/mp4', mov: 'video/quicktime', mp3: 'audio/mpeg', m4a: 'audio/mp4',
  };
  const BILD_INLINE = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/bmp'];

  function bkDateiMime(name, mime) {
    const m = String(mime || '').toLowerCase().split(';')[0].trim();
    if (m && m !== 'application/octet-stream') return m;
    const ext = String(name || '').toLowerCase().split('.').pop();
    return MIMES[ext] || 'application/octet-stream';
  }

  // 'bild'  → App-eigene Bildansicht (überall)
  // 'pdf'   → App-eigene PDF-Ansicht (nur iOS-PWA, dort gibt es keinen Tab)
  // 'laden' → Download per <a download> (iOS-PWA, sonstige Dateitypen)
  // 'tab'   → window.open im neuen Tab (Browser, Android-App)
  function bkDateiOeffnenModus(o) {
    const mime = bkDateiMime(o && o.name, o && o.mime);
    const ios = !!(o && o.ios);
    if (BILD_INLINE.includes(mime) || (ios && (mime === 'image/heic' || mime === 'image/heif'))) return 'bild';
    if (o && o.standalone && ios) return mime === 'application/pdf' ? 'pdf' : 'laden';
    return 'tab';
  }

  function umgebung() {
    const nav = global.navigator || {};
    let standalone = !!nav.standalone;
    try { standalone = standalone || global.matchMedia('(display-mode: standalone)').matches; } catch (e) { /* alt */ }
    const ua = String(nav.userAgent || '');
    const ios = /iPad|iPhone|iPod/.test(ua) || (nav.platform === 'MacIntel' && nav.maxTouchPoints > 1);
    return { standalone, ios };
  }

  function esc(s) {
    return String(s == null ? '' : s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }

  let styleDa = false;
  function style() {
    if (styleDa) return;
    styleDa = true;
    const s = document.createElement('style');
    s.textContent = `
.bk-dt-ov{position:fixed;inset:0;z-index:10050;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.45)}
.bk-dt-box{width:94%;max-width:440px;max-height:90vh;overflow-y:auto;box-sizing:border-box;padding:18px;background:var(--surface,#fff);color:var(--text,#1d1d1f);border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,.3)}
.bk-dt-box h3{margin:0 0 4px;font-size:1rem;word-break:break-word}
.bk-dt-box small{color:var(--text-secondary,#888)}
.bk-dt-wege{display:flex;flex-direction:column;gap:8px;margin:14px 0 8px}
.bk-dt-wege button{padding:11px 14px;border-radius:10px;border:1px solid var(--border,#d0d0d0);background:var(--surface,#fff);color:inherit;font-size:.92rem;font-weight:600;text-align:left;cursor:pointer}
.bk-dt-wege button.prim{background:var(--blue,var(--primary,#00B4D8));border-color:transparent;color:#fff}
.bk-dt-wege button.gefahr{color:var(--danger,#c62828)}
.bk-dt-wege button:disabled{opacity:.55;cursor:default}
.bk-dt-info{min-height:1em;font-size:.8rem;color:var(--text-secondary,#888)}
.bk-dt-zu{width:100%;margin-top:6px;padding:10px;border-radius:10px;border:none;background:var(--grey-100,#eee);color:inherit;font-weight:600;cursor:pointer}
.bk-dt-viewer{position:fixed;inset:0;z-index:10060;display:flex;flex-direction:column;background:#111}
.bk-dt-viewer-kopf{display:flex;align-items:center;gap:8px;padding:calc(env(safe-area-inset-top,0px) + 8px) 10px 8px;color:#fff;background:#000}
.bk-dt-viewer-kopf span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:.9rem}
.bk-dt-viewer-kopf button{padding:7px 12px;border-radius:8px;border:none;background:#333;color:#fff;font-weight:600;cursor:pointer}
.bk-dt-viewer-inhalt{flex:1;min-height:0;overflow:auto;-webkit-overflow-scrolling:touch;display:flex;align-items:center;justify-content:center}
.bk-dt-viewer-inhalt img{max-width:100%;max-height:100%;object-fit:contain}
.bk-dt-viewer-inhalt iframe{width:100%;height:100%;border:0;background:#fff}
@media (max-width:600px){.bk-dt-ov{align-items:flex-end}.bk-dt-box{width:100%;max-width:none;border-radius:14px 14px 0 0;padding-bottom:calc(18px + env(safe-area-inset-bottom,0px))}}`;
    document.head.appendChild(s);
  }

  function ladeLink(href, name) {
    const a = document.createElement('a');
    a.href = href; a.download = name || 'datei';
    document.body.appendChild(a); a.click(); a.remove();
  }

  function ansicht(modus, url, name) {
    style();
    const v = document.createElement('div');
    v.className = 'bk-dt-viewer';
    v.innerHTML = `<div class="bk-dt-viewer-kopf"><span>${esc(name)}</span><button type="button" data-x="zu">✕ Schließen</button></div>
      <div class="bk-dt-viewer-inhalt">${modus === 'bild' ? `<img alt="${esc(name)}" src="${esc(url)}">` : `<iframe title="${esc(name)}" src="${esc(url)}"></iframe>`}</div>`;
    v.querySelector('[data-x="zu"]').onclick = () => v.remove();
    document.body.appendChild(v);
    return v;
  }

  // Öffnet die Datei passend zur Umgebung – synchron, also im Fingertipp aufrufen.
  function bkDateiOeffnen(o) {
    const modus = bkDateiOeffnenModus(Object.assign({}, umgebung(), o));
    if (modus === 'bild' || modus === 'pdf') return ansicht(modus, o.url, o.name);
    if (modus === 'laden') return ladeLink(o.download || o.url, o.name);
    global.open(o.url, '_blank', 'noopener');
  }

  function kannTeilen(name, mime) {
    try {
      const n = global.navigator;
      return typeof n.share === 'function' && typeof n.canShare === 'function'
        && n.canShare({ files: [new File([''], name, { type: mime })] });
    } catch (e) { return false; }
  }

  // "1,2 von 8,4 MB" bzw. "1,2 MB" (Größe unbekannt)
  function bkDateiFortschritt(n, gesamt) {
    const mb = x => (x / 1048576).toFixed(1).replace('.', ',');
    return gesamt > 0 ? `${mb(Math.min(n, gesamt))} von ${mb(gesamt)} MB` : `${mb(n)} MB`;
  }

  // Lädt eine Datei für navigator.share() vor.
  // - bricht ab, wenn stillstandMs lang keine Daten kommen (sonst hing „wird vorbereitet“ endlos),
  // - endet, sobald die angekündigte Content-Length erreicht ist – auch wenn ein Proxy die
  //   Verbindung danach offen hält,
  // - meldet den Fortschritt (große Fotos/PDFs über langsame Mobil- oder Remote-Verbindungen).
  async function bkDateiVorladen(url, name, mime, opt) {
    opt = opt || {};
    const ctrl = typeof AbortController === 'function' ? new AbortController() : null;
    let uhr = null, zeitAus = false, stopp, leserOffen = null;
    // Zeitlimit greift auch, wenn ein Stream den Abbruch ignoriert
    const zeitlimit = new Promise((_, nein) => { stopp = nein; });
    zeitlimit.catch(() => {});
    const wach = () => {
      clearTimeout(uhr);
      uhr = setTimeout(() => {
        zeitAus = true;
        if (ctrl) ctrl.abort();
        stopp(new Error('Zeitüberschreitung'));
      }, opt.stillstandMs || 30000);
    };
    const mitLimit = p => Promise.race([p, zeitlimit]);
    wach();
    try {
      const r = await mitLimit(global.fetch(url, { credentials: 'same-origin', signal: ctrl ? ctrl.signal : undefined }));
      if (!r.ok) {
        const j = await r.json().catch(() => ({}));
        throw new Error(j.error || ('HTTP ' + r.status));
      }
      const h = k => (r.headers && r.headers.get(k)) || '';
      const gesamt = h('Content-Encoding') ? 0 : (parseInt(h('Content-Length'), 10) || 0);
      let blob;
      if (r.body && typeof r.body.getReader === 'function') {
        const leser = leserOffen = r.body.getReader();
        const teile = [];
        let n = 0;
        for (;;) {
          const { done, value } = await mitLimit(leser.read());
          if (done) break;
          teile.push(value);
          n += value.length;
          wach();
          if (opt.fortschritt) opt.fortschritt(n, gesamt);
          if (gesamt && n >= gesamt) { leser.cancel().catch(() => {}); break; }
        }
        blob = new Blob(teile);
      } else {
        blob = await mitLimit(r.blob());
      }
      return new File([blob], name, { type: bkDateiMime(name, mime || h('Content-Type') || blob.type) });
    } catch (e) {
      if (zeitAus) {
        if (leserOffen) leserOffen.cancel().catch(() => {});
        throw new Error('Zeitüberschreitung beim Laden der Datei');
      }
      throw e;
    } finally {
      clearTimeout(uhr);
    }
  }

  // Aktionsblatt: Öffnen · Teilen … · Herunterladen (+ optionale Zusatzaktionen).
  // o = { url, download?, name, mime?, info?, aktionen?: [{ label, onClick, gefahr? }] }
  function bkDateiAktionen(o) {
    style();
    const name = o.name || 'datei';
    const mime = bkDateiMime(name, o.mime);
    const teilbar = kannTeilen(name, mime);
    const ov = document.createElement('div');
    ov.className = 'bk-dt-ov';
    ov.innerHTML = `<div class="bk-dt-box" role="dialog" aria-label="Datei">
      <h3>${esc(name)}</h3>${o.info ? `<small>${esc(o.info)}</small>` : ''}
      <div class="bk-dt-wege">
        <button type="button" class="prim" data-x="oeffnen">👁 Öffnen</button>
        ${teilbar ? '<button type="button" data-x="teilen">📤 Teilen … <small>(WhatsApp, Mail, …)</small></button>' : ''}
        <button type="button" data-x="laden">⬇ Herunterladen</button>
        ${(o.aktionen || []).map((a, i) => `<button type="button" data-akt="${i}"${a.gefahr ? ' class="gefahr"' : ''}>${esc(a.label)}</button>`).join('')}
      </div>
      <div class="bk-dt-info" data-x="info">${teilbar ? 'Teilen wird vorbereitet …' : ''}</div>
      <button type="button" class="bk-dt-zu" data-x="zu">Schließen</button></div>`;
    const $ = k => ov.querySelector(`[data-x="${k}"]`);
    const info = t => { $('info').textContent = t; };
    const zu = () => ov.remove();
    ov.addEventListener('click', e => { if (e.target === ov) zu(); });
    $('zu').onclick = zu;
    $('oeffnen').onclick = () => { zu(); bkDateiOeffnen({ url: o.url, download: o.download, name, mime }); };
    let datei = null;
    $('laden').onclick = () => {
      if (datei) {
        const u = URL.createObjectURL(datei);
        ladeLink(u, name);
        setTimeout(() => URL.revokeObjectURL(u), 4000);
      } else ladeLink(o.download || o.url, name);
    };
    ov.querySelectorAll('[data-akt]').forEach(b => {
      b.onclick = () => { zu(); o.aktionen[+b.dataset.akt].onClick(); };
    });
    if (teilbar) {
      const knopf = $('teilen');
      let laeuft = null, wartet = false;
      const laden = () => {
        datei = null;
        knopf.innerHTML = '📤 Teilen … <small>(WhatsApp, Mail, …)</small>';
        info('Teilen wird vorbereitet …');
        laeuft = bkDateiVorladen(o.url, name, o.mime, {
          fortschritt: (n, gesamt) => { if (ov.isConnected && !datei) info('Teilen wird vorbereitet … ' + bkDateiFortschritt(n, gesamt)); },
        }).then(f => {
          if (!global.navigator.canShare({ files: [f] })) throw new Error('Diese Datei kann hier nicht direkt geteilt werden.');
          datei = f;
          if (!ov.isConnected) return;
          info(wartet ? 'Datei bereit – bitte nochmals auf „Teilen“ tippen.' : '');
          wartet = false;
        }).catch(err => {
          if (!ov.isConnected) return;
          laeuft = null;
          info((err && err.message || 'Fehler') + ' – bitte erneut versuchen oder herunterladen.');
          knopf.textContent = '🔄 Teilen erneut versuchen';
        });
      };
      laden();
      knopf.disabled = false;
      knopf.onclick = async () => {
        if (!datei) {
          // Noch nicht geladen: weiter laden; iOS erlaubt share() danach nur mit erneutem Tipp.
          if (!laeuft) laden();
          wartet = true;
          info('Datei wird noch geladen – danach erneut auf „Teilen“ tippen …');
          return;
        }
        try {
          await global.navigator.share({ files: [datei], title: name });
          zu();
        } catch (err) {
          if (err && err.name === 'AbortError') return;
          info('Teilen fehlgeschlagen: ' + (err && err.message || ''));
        }
      };
    }
    document.body.appendChild(ov);
    return ov;
  }

  global.bkDateiMime = bkDateiMime;
  global.bkDateiOeffnenModus = bkDateiOeffnenModus;
  global.bkDateiOeffnen = bkDateiOeffnen;
  global.bkDateiAktionen = bkDateiAktionen;
  global.bkDateiVorladen = bkDateiVorladen;
  global.bkDateiFortschritt = bkDateiFortschritt;
})(window);
