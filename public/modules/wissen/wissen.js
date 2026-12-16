// MODULE_VERSION: 6
// ============================================================
// Wissenssammlung – Frontend (v3.0.42)
// ============================================================
// Notizen, Dokumente und Links ablegen (allgemein oder kunden-/
// projektbezogen), über Filterleiste + KI-Suche finden, im Netz
// recherchieren und Treffer direkt übernehmen. Schnellnotizen und
// Projektdateien werden als „Andere Quellen“ mitdurchsucht.
// Grundlagenwissen (Mathe, Physik, Metallbau, Elektrotechnik) ist
// mitgeliefert und je Bereich ausblendbar; Einträge können für
// Rollen, Gruppen, Benutzer oder Rechte freigegeben werden.
// ============================================================

(function () {
  'use strict';

  const state = {
    eintraege: [], schlagwoerter: [], kategorien: [], gesamt: 0, extern: null,
    q: '', typ: '', kundeId: '', baustelleId: '', tag: '', kategorie: '', nurAllgemein: false,
    ki: false, kiBegriffe: [], timer: null, laeuft: 0,
    basisBereiche: [], basisAnzahl: 0, basisAus: lsLesen('bk_wissenBasisAus'),
    filterOffen: (() => { try { return localStorage.getItem('bk_wissenFilterOffen') === '1'; } catch (e) { return false; } })(),
  };
  let freigabeOptionen = null;
  let kundenCache = null;

  function lsLesen(k) {
    try { const v = JSON.parse(localStorage.getItem(k) || '[]'); return Array.isArray(v) ? v : []; } catch (e) { return []; }
  }

  const TYP_INFO = {
    basis: { icon: '📘', label: 'Grundlagen' },
    notiz: { icon: '📝', label: 'Notiz' },
    datei: { icon: '📄', label: 'Dokument' },
    link:  { icon: '🔗', label: 'Link' },
  };

  // ── Helpers ─────────────────────────────────────────────────
  function esc(s) {
    if (s === null || s === undefined) return '';
    return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#039;');
  }
  function notify(msg) {
    if (typeof window.showNotification === 'function') window.showNotification(msg);
    else if (typeof window.showToast === 'function') window.showToast(msg);
  }
  const RECHT_VERBEN = { Read: 'lesen', Write: 'schreiben', Manage: 'verwalten', See: 'sehen', Edit: 'bearbeiten', Fixate: 'fixieren' };
  function rechtLabel(k) {
    const bekannt = window.PERM_LABELS?.[k];
    if (bekannt) return bekannt;
    const rest = String(k).replace(/^can/, '');
    const m = rest.match(/^(Read|Write|Manage|See|Edit|Fixate)(.+)$/);
    const teile = s => s.replace(/([a-zäöü])([A-Z])/g, '$1 $2');
    return m ? `${teile(m[2])} ${RECHT_VERBEN[m[1]]}` : teile(rest);
  }
  function freigabeText(f) {
    if (!f || f.modus === 'alle') return '';
    if (f.modus === 'privat') return '🔒 Nur ich';
    const teile = [].concat(
      (f.rollen || []).map(r => r === 'master' ? 'Master' : 'Normal-User'),
      (f.gruppenNamen || f.gruppen || []).map(g => 'Gruppe ' + g),
      f.benutzer || [],
      (f.rechte || []).map(rechtLabel));
    return '👥 ' + (teile.length > 2 ? teile.slice(0, 2).join(', ') + ' …' : teile.join(', '));
  }
  function darf(p) { return typeof canDo !== 'function' || canDo(p); }
  function datum(s) {
    if (!s) return '';
    const d = new Date(String(s).replace(' ', 'T'));
    return isNaN(d) ? String(s) : d.toLocaleDateString('de-DE');
  }
  function groesse(b) {
    if (!b) return '';
    if (b < 1024) return b + ' B';
    if (b < 1048576) return (b / 1024).toFixed(0) + ' KB';
    return (b / 1048576).toFixed(1).replace('.', ',') + ' MB';
  }
  function markieren(text, woerter) {
    let safe = esc(text);
    (woerter || []).filter(w => w && w.length > 1).forEach(w => {
      const r = new RegExp('(' + esc(w).replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + ')', 'gi');
      safe = safe.replace(r, '<mark>$1</mark>');
    });
    return safe;
  }
  function suchwoerter() {
    return state.ki && state.kiBegriffe.length ? state.kiBegriffe : state.q.toLowerCase().split(/\s+/).filter(Boolean);
  }
  function kunden() {
    const global = (typeof kundenData !== 'undefined' ? kundenData : []) || [];
    const kd = global.length ? global : (kundenCache || []);
    return kd.map(k => ({ id: k.id, name: (k.firma || '').trim() || `${k.vorname || ''} ${k.nachname || ''}`.trim() || '(unbekannt)' }))
      .sort((a, b) => a.name.localeCompare(b.name, 'de'));
  }
  function baustellen(kundeId) {
    const bd = (typeof appData !== 'undefined' ? appData.baustellen : []) || [];
    return bd.filter(b => !kundeId || String(b.kundeId || '') === String(kundeId))
      .map(b => ({ id: b.id, name: b.name || '', archiviert: !!b.archiviert }))
      .sort((a, b) => (a.archiviert - b.archiviert) || a.name.localeCompare(b.name, 'de'));
  }
  // Kunden nachladen, falls die App sie (noch) nicht geladen hat – sonst wäre die Kunde/Projekt-Suche leer.
  async function kundenSicherstellen() {
    if (kunden().length || kundenCache) return;
    kundenCache = [];
    try {
      const r = await fetch('api.php?action=load_kunden');
      const j = await r.json();
      if (j && j.ok) kundenCache = j.kunden || [];
    } catch (e) { /* offline: Suche zeigt nur Projekte */ }
  }
  function kundeName(id) {
    const k = kunden().find(x => String(x.id) === String(id));
    if (k) return k.name;
    const e = state.eintraege.find(x => String(x.kundeId) === String(id) && x.kundeName);
    return e ? e.kundeName : '#' + id;
  }
  function projektInfo(id) {
    const bd = (typeof appData !== 'undefined' ? appData.baustellen : []) || [];
    const b = bd.find(x => String(x.id) === String(id));
    if (b) return { name: b.name || '', kunde: b.kundeId ? kundeName(b.kundeId) : '' };
    const e = state.eintraege.find(x => String(x.baustelleId) === String(id) && x.baustelleName);
    return { name: e ? e.baustelleName : '#' + id, kunde: e && e.kundeName ? e.kundeName : '' };
  }
  // Treffer für „Kunde oder Projekt“: Kunden nach Name, Projekte nach Projekt- oder Kundenname
  function kpTreffer(q) {
    const w = String(q || '').toLowerCase().split(/\s+/).filter(Boolean);
    const passt = text => w.every(x => text.toLowerCase().includes(x));
    const kd = kunden();
    const kName = {};
    kd.forEach(k => { kName[String(k.id)] = k.name; });
    const ks = kd.filter(k => passt(k.name)).map(k => ({ art: 'kunde', id: k.id, name: k.name, info: '' }));
    const ps = baustellen('').map(b => {
      const roh = ((typeof appData !== 'undefined' ? appData.baustellen : []) || []).find(x => x.id === b.id) || {};
      const kn = roh.kundeId ? (kName[String(roh.kundeId)] || '') : '';
      return { art: 'projekt', id: b.id, name: b.name, info: kn + (b.archiviert ? (kn ? ' · ' : '') + 'archiviert' : ''), such: b.name + ' ' + kn + ' ' + (roh.projektNr || '') };
    }).filter(p => passt(p.such));
    return ks.slice(0, 8).concat(ps.slice(0, 12));
  }
  function setzeZuordnung(art, id) {
    state.kundeId = art === 'kunde' ? String(id) : '';
    state.baustelleId = art === 'projekt' ? String(id) : '';
    if (id) {
      state.nurAllgemein = false;
      const cb = document.getElementById('wiAllgemein');
      if (cb) cb.checked = false;
    }
    const kp = document.getElementById('wiKp');
    if (kp) kp.value = '';
    document.getElementById('wiKpListe')?.classList.add('hidden');
    laden();
  }
  function kpListeZeigen() {
    const inp = document.getElementById('wiKp');
    const box = document.getElementById('wiKpListe');
    if (!inp || !box) return;
    const q = inp.value.trim();
    if (!q) { box.classList.add('hidden'); box.innerHTML = ''; return; }
    const t = kpTreffer(q);
    box.innerHTML = t.length ? t.map((x, i) => `
      <button type="button" class="wi-kp-item${i === 0 ? ' aktiv' : ''}" data-kp-art="${x.art}" data-kp-id="${esc(x.id)}" role="option">
        <span>${x.art === 'kunde' ? '👤' : '🏗'} ${esc(x.name)}</span>${x.info ? `<small>${esc(x.info)}</small>` : ''}
      </button>`).join('') : '<div class="wi-kp-leer">Kein Kunde/Projekt gefunden</div>';
    box.classList.remove('hidden');
  }
  function aktivZeigen() {
    const box = document.getElementById('wiAktiv');
    if (!box) return;
    let html = '';
    if (state.kundeId) {
      html = `<span class="wi-aktiv-chip wi-badge-kunde">👤 ${esc(kundeName(state.kundeId))}
        <button type="button" data-wi="filter-weg" title="Kunden-Filter entfernen" aria-label="Kunden-Filter entfernen">✕</button></span>`;
    } else if (state.baustelleId) {
      const p = projektInfo(state.baustelleId);
      html = `<span class="wi-aktiv-chip wi-badge-projekt">🏗 ${esc(p.name)}${p.kunde ? ` <small>· ${esc(p.kunde)}</small>` : ''}
        <button type="button" data-wi="filter-weg" title="Projekt-Filter entfernen" aria-label="Projekt-Filter entfernen">✕</button></span>`;
    }
    box.innerHTML = html;
    box.classList.toggle('hidden', !html);
  }
  function optionen(liste, selected, leer, fallbackName) {
    // Aktuelle Zuordnung behalten, auch wenn sie nicht in der Liste steht (archiviertes Projekt, Kunden nicht geladen)
    if (selected && fallbackName !== undefined && !liste.some(o => String(o.id) === String(selected))) {
      liste = [{ id: selected, name: fallbackName || ('#' + selected) }].concat(liste);
    }
    return `<option value="">${esc(leer)}</option>` + liste.map(o =>
      `<option value="${esc(o.id)}"${String(o.id) === String(selected) ? ' selected' : ''}>${esc(o.name)}${o.archiviert ? ' (archiviert)' : ''}</option>`).join('');
  }

  async function api(sub, body) {
    const r = await fetch('api.php?action=module&module=wissen&sub=' + encodeURIComponent(sub), {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}),
    });
    let j;
    try { j = await r.json(); } catch (e) { j = { error: 'Antwort nicht lesbar.' }; }
    if (!r.ok || j.error) throw new Error(j.error || ('HTTP ' + r.status));
    return j;
  }
  function dateiUrl(id, download) {
    return 'api.php?action=module&module=wissen&sub=datei&id=' + encodeURIComponent(id) + (download ? '&download=1' : '');
  }

  function hideAllOtherViews() {
    ['emptyState','baustelleDetail','materialKatalogView','stundenKatalogView',
      'offenesMaterialView','whatsappView','schnellnotizenView','kundenstammView',
      'dienstleisterView','allgemeinSettingsView','rechnungenView','auswertungView',
      'uebersichtView','din1090View','aufmassView','lagerView','vde0100View','dashboardView',
    ].forEach(id => document.getElementById(id)?.classList.add('hidden'));
  }

  // ── Ansicht ─────────────────────────────────────────────────
  function showWissen(opts) {
    const view = document.getElementById('wissenView');
    if (!view) return;
    document.querySelectorAll('.sidebar-overview-btn').forEach(b => b.classList.remove('active'));
    document.getElementById('btnWissen')?.classList.add('active');
    if (typeof selectedId !== 'undefined') { try { selectedId = null; } catch (e) { /* const in Tests */ } }
    if (typeof window.renderSidebar === 'function') window.renderSidebar();
    hideAllOtherViews();
    view.classList.remove('hidden');

    if (typeof appSettings !== 'undefined' && appSettings.modul_wissen !== true) {
      view.innerHTML = '<div class="wi-leer">Modul Wissenssammlung ist deaktiviert.</div>';
      return;
    }
    if (!darf('canReadWissen')) {
      view.innerHTML = '<div class="wi-leer">Keine Berechtigung für die Wissenssammlung.</div>';
      return;
    }
    if (opts && typeof opts === 'object') {
      state.baustelleId = opts.baustelleId ? String(opts.baustelleId) : '';
      state.kundeId = opts.kundeId ? String(opts.kundeId) : '';
      state.nurAllgemein = false;
    }
    renderShell(view);
    laden();
    kundenSicherstellen().then(aktivZeigen);
  }
  function hideWissen() { document.getElementById('wissenView')?.classList.add('hidden'); }

  function renderShell(view) {
    const schreiben = darf('canWriteWissen');
    view.innerHTML = `
      <div class="wi-wrap">
        <div class="wi-head">
          <h2>📚 Wissenssammlung</h2>
          <div class="wi-head-actions">
            ${schreiben ? `
            <button class="btn btn-primary btn-sm" data-wi="neu-notiz">📝 Notiz</button>
            <button class="btn btn-primary btn-sm" data-wi="neu-datei">📄 Dokument</button>
            <button class="btn btn-primary btn-sm" data-wi="neu-link">🔗 Link</button>` : ''}
            <button class="btn btn-sm" data-wi="web">🌐 Im Netz suchen</button>
          </div>
        </div>
        <div class="wi-filter">
          <div class="wi-suche">
            <input type="search" id="wiQ" class="form-control" placeholder="Suchen in Titel, Text, Schlagwörtern, Dokumentinhalt …" value="${esc(state.q)}" autocomplete="off">
            <label class="wi-ki-toggle" title="Die KI ergänzt Synonyme und Fachbegriffe (z. B. „FI“ → RCD, Fehlerstromschutzschalter)">
              <input type="checkbox" id="wiKi"${state.ki ? ' checked' : ''}> ✨ KI-Suche
            </label>
            <button class="btn btn-sm wi-mehr-btn" data-wi="mehr-filter" aria-expanded="false" title="Kunde, Projekt, Kategorie, Schlagwörter">⚙️ Filter <span class="wi-filter-zahl hidden" id="wiFilterZahl"></span></button>
          </div>
          <div class="wi-chips" id="wiTypen">
            ${[['', 'Alle'], ['notiz', '📝 Notizen'], ['datei', '📄 Dokumente'], ['link', '🔗 Links'], ['basis', '📘 Grundlagen'], ['extern', '🔎 Andere Quellen']]
              .map(([v, l]) => `<button class="wi-chip${state.typ === v ? ' active' : ''}" data-typ="${v}">${l}</button>`).join('')}
          </div>
          <div class="wi-chips wi-basis-bereiche hidden" id="wiBasis" title="Grundlagen-Bereiche ein-/ausblenden (gilt nur für dich)"></div>
          <div class="wi-aktiv hidden" id="wiAktiv"></div>
          <div class="wi-mehr hidden" id="wiMehr">
          <div class="wi-selects">
            <div class="wi-kp">
              <input type="search" id="wiKp" class="form-control" placeholder="👤 Kunde oder 🏗 Projekt suchen …" autocomplete="off" aria-label="Nach Kunde oder Projekt filtern">
              <div class="wi-kp-liste hidden" id="wiKpListe" role="listbox"></div>
            </div>
            <select id="wiKategorie" class="form-control"><option value="">Alle Kategorien</option></select>
            <label class="wi-check"><input type="checkbox" id="wiAllgemein"${state.nurAllgemein ? ' checked' : ''}> nur allgemeines Wissen</label>
            <button class="btn btn-sm" data-wi="reset" title="Filter zurücksetzen">✕ Filter</button>
          </div>
          <div class="wi-tags" id="wiTags"></div>
          </div>
        </div>
        <div id="wiKiInfo" class="wi-ki-info hidden"></div>
        <div id="wiWeb" class="wi-web hidden"></div>
        <div id="wiStatus" class="wi-status"></div>
        <div id="wiListe" class="wi-grid"></div>
        <div id="wiExtern"></div>
      </div>`;

    const q = view.querySelector('#wiQ');
    q.addEventListener('input', () => {
      state.q = q.value.trim();
      clearTimeout(state.timer);
      state.timer = setTimeout(laden, state.ki ? 700 : 250);
    });
    q.addEventListener('keydown', e => { if (e.key === 'Enter') { clearTimeout(state.timer); laden(); } });
    q.focus();
    view.querySelector('#wiKi').addEventListener('change', e => { state.ki = e.target.checked; laden(); });
    view.querySelector('#wiTypen').addEventListener('click', e => {
      const b = e.target.closest('[data-typ]');
      if (!b) return;
      state.typ = b.dataset.typ;
      view.querySelectorAll('#wiTypen .wi-chip').forEach(c => c.classList.toggle('active', c === b));
      laden();
    });
    const kp = view.querySelector('#wiKp');
    const kpListe = view.querySelector('#wiKpListe');
    kp.addEventListener('input', kpListeZeigen);
    kp.addEventListener('focus', kpListeZeigen);
    kp.addEventListener('blur', () => setTimeout(() => kpListe.classList.add('hidden'), 150));
    kp.addEventListener('keydown', e => {
      const items = [...kpListe.querySelectorAll('.wi-kp-item')];
      const i = items.findIndex(x => x.classList.contains('aktiv'));
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        e.preventDefault();
        if (!items.length) return;
        const n = (i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        items.forEach((x, k) => x.classList.toggle('aktiv', k === n));
        items[n].scrollIntoView({ block: 'nearest' });
      } else if (e.key === 'Enter') {
        e.preventDefault();
        const x = items[i >= 0 ? i : 0];
        if (x) setzeZuordnung(x.dataset.kpArt, x.dataset.kpId);
      } else if (e.key === 'Escape') {
        kpListe.classList.add('hidden');
      }
    });
    // mousedown statt click: sonst schließt der blur die Liste vor der Auswahl
    kpListe.addEventListener('mousedown', e => {
      const x = e.target.closest('.wi-kp-item');
      if (!x) return;
      e.preventDefault();
      setzeZuordnung(x.dataset.kpArt, x.dataset.kpId);
    });
    view.querySelector('#wiKategorie').addEventListener('change', e => { state.kategorie = e.target.value; laden(); });
    view.querySelector('#wiAllgemein').addEventListener('change', e => {
      state.nurAllgemein = e.target.checked;
      if (state.nurAllgemein) {
        state.kundeId = ''; state.baustelleId = '';
      }
      laden();
    });
    view.querySelector('#wiBasis').addEventListener('click', e => {
      const b = e.target.closest('[data-bereich]');
      if (!b) return;
      const k = b.dataset.bereich;
      state.basisAus = state.basisAus.includes(k) ? state.basisAus.filter(x => x !== k) : state.basisAus.concat(k);
      try { localStorage.setItem('bk_wissenBasisAus', JSON.stringify(state.basisAus)); } catch (err) { /* privat */ }
      laden();
    });
    view.querySelector('#wiTags').addEventListener('click', e => {
      const t = e.target.closest('[data-tag]');
      if (!t) return;
      state.tag = state.tag === t.dataset.tag ? '' : t.dataset.tag;
      laden();
    });
    view.addEventListener('click', aktion);
    filterAufklappen(state.filterOffen);
  }

  function aktiveFilter() {
    return [state.kundeId, state.baustelleId, state.kategorie, state.tag, state.nurAllgemein].filter(Boolean).length;
  }
  function filterAufklappen(offen) {
    state.filterOffen = !!offen;
    try { localStorage.setItem('bk_wissenFilterOffen', state.filterOffen ? '1' : ''); } catch (err) { /* privat */ }
    document.getElementById('wiMehr')?.classList.toggle('hidden', !state.filterOffen);
    const b = document.querySelector('[data-wi="mehr-filter"]');
    if (b) { b.setAttribute('aria-expanded', String(state.filterOffen)); b.classList.toggle('active', state.filterOffen); }
  }

  // ── Laden / Suchen ──────────────────────────────────────────
  async function laden() {
    const lauf = ++state.laeuft;
    const status = document.getElementById('wiStatus');
    const filter = {
      typ: state.typ === 'extern' ? 'extern' : state.typ, kundeId: state.kundeId || null, baustelleId: state.baustelleId || null,
      tag: state.tag, kategorie: state.kategorie, nurAllgemein: state.nurAllgemein, basisAus: state.basisAus,
    };
    const kiAktiv = state.ki && state.q !== '' && state.typ !== 'extern';
    if (status) status.textContent = kiAktiv ? '✨ KI sucht passende Begriffe …' : 'Lädt …';
    try {
      const [res, ext] = await Promise.all([
        kiAktiv ? api('ki_suche', Object.assign({ q: state.q }, filter))
                : api('list', Object.assign({ q: state.q }, filter)),
        state.q !== '' && (state.typ === '' || state.typ === 'extern')
          ? api('list', { q: state.q, typ: 'extern', extern: true }).then(r => r.extern || null).catch(() => null)
          : Promise.resolve(null),
      ]);
      if (lauf !== state.laeuft) return;
      state.eintraege = res.eintraege || [];
      state.schlagwoerter = res.schlagwoerter || [];
      state.kategorien = res.kategorien || [];
      state.gesamt = res.gesamt || 0;
      state.basisAnzahl = res.basisAnzahl || 0;
      if (typeof res.mailAktiv === 'boolean') state.mailAktiv = res.mailAktiv;
      if (res.basisBereiche) state.basisBereiche = res.basisBereiche;
      state.kiBegriffe = kiAktiv ? (res.begriffe || []) : [];
      state.extern = ext;
      render();
    } catch (e) {
      if (lauf !== state.laeuft) return;
      if (status) status.innerHTML = `<span class="wi-fehler">${esc(e.message)}</span>`;
      if (kiAktiv) {
        // Fallback: normale Suche, damit die Ansicht nutzbar bleibt
        state.ki = false;
        const cb = document.getElementById('wiKi');
        if (cb) cb.checked = false;
        notify('KI-Suche nicht möglich: ' + e.message + ' – normale Suche aktiv.');
        laden();
      }
    }
  }

  function render() {
    const fz = document.getElementById('wiFilterZahl');
    if (fz) { const n = aktiveFilter(); fz.textContent = n; fz.classList.toggle('hidden', !n); }
    aktivZeigen();
    const kat = document.getElementById('wiKategorie');
    if (kat) {
      if (state.kategorie && !state.kategorien.includes(state.kategorie)) state.kategorien.push(state.kategorie);
      kat.innerHTML = '<option value="">Alle Kategorien</option>' + state.kategorien.map(k =>
        `<option${k === state.kategorie ? ' selected' : ''}>${esc(k)}</option>`).join('');
      kat.style.display = state.kategorien.length ? '' : 'none';
    }
    const tags = document.getElementById('wiTags');
    if (tags) {
      const liste = state.schlagwoerter.slice();
      if (state.tag && !liste.some(t => t.wort === state.tag)) liste.unshift({ wort: state.tag, anzahl: 0 });
      tags.innerHTML = liste.length ? '<span class="wi-tags-label">Schlagwörter:</span>' + liste.map(t =>
        `<button class="wi-tag${t.wort === state.tag ? ' active' : ''}" data-tag="${esc(t.wort)}">#${esc(t.wort)}${t.anzahl ? ` <small>${t.anzahl}</small>` : ''}</button>`).join('') : '';
    }
    const bb = document.getElementById('wiBasis');
    if (bb) {
      const zeigen = state.basisBereiche.length > 0 && (state.typ === 'basis' || state.eintraege.some(e => e.typ === 'basis'));
      bb.classList.toggle('hidden', !zeigen);
      bb.innerHTML = zeigen ? '<span class="wi-tags-label">Grundlagen:</span>' + state.basisBereiche.map(b =>
        `<button class="wi-chip wi-chip-klein${state.basisAus.includes(b.bereich) ? ' aus' : ' active'}" data-bereich="${esc(b.bereich)}" title="${state.basisAus.includes(b.bereich) ? 'Einblenden' : 'Ausblenden'}">${esc(b.icon)} ${esc(b.titel)}</button>`).join('') : '';
    }
    document.querySelector('#wiTypen [data-typ="basis"]')?.classList.toggle('hidden', !state.basisBereiche.length);
    const ki = document.getElementById('wiKiInfo');
    if (ki) {
      ki.classList.toggle('hidden', !state.kiBegriffe.length);
      ki.innerHTML = state.kiBegriffe.length ? '✨ KI sucht auch nach: ' + state.kiBegriffe.map(b => `<span class="wi-tag">${esc(b)}</span>`).join(' ') : '';
    }
    const status = document.getElementById('wiStatus');
    const liste = document.getElementById('wiListe');
    if (state.typ === 'extern') {
      if (status) status.textContent = state.q ? '' : 'Suchbegriff eingeben, um Schnellnotizen und Projektdateien zu durchsuchen.';
      if (liste) liste.innerHTML = '';
    } else {
      if (status) status.textContent = state.gesamt === 0 ? '' : `${state.gesamt} ${state.gesamt === 1 ? 'Eintrag' : 'Einträge'}`
        + (state.gesamt > state.eintraege.length ? ` (die ersten ${state.eintraege.length} angezeigt)` : '');
      if (status && state.basisAnzahl > 0 && state.typ === '') {
        status.innerHTML = esc(status.textContent) + `${status.textContent ? ' · ' : ''}<a href="#" data-wi="basis-zeigen">📘 ${state.basisAnzahl} Grundlagen-Einträge</a> <small>(werden bei einer Suche mit angezeigt)</small>`;
      }
      if (liste) liste.innerHTML = state.eintraege.length ? state.eintraege.map(karte).join('') : leerHinweis();
    }
    renderExtern();
  }

  function leerHinweis() {
    if (state.typ === 'basis' && !state.q) {
      return `<div class="wi-leer">${state.basisBereiche.length ? 'Alle Grundlagen-Bereiche sind ausgeblendet – oben wieder einblenden.' : 'Grundlagenwissen ist in den Einstellungen deaktiviert.'}</div>`;
    }
    const gefiltert = state.q || state.typ || state.kundeId || state.baustelleId || state.tag || state.kategorie || state.nurAllgemein;
    if (gefiltert) {
      return `<div class="wi-leer">Keine Treffer.${state.q && !state.ki ? ' Tipp: <a href="#" data-wi="ki-an">✨ KI-Suche</a> findet auch Synonyme – oder <a href="#" data-wi="web">🌐 im Netz suchen</a>.' : ''}</div>`;
    }
    return `<div class="wi-leer"><div style="font-size:2.2rem">📚</div>
      Noch kein Wissen abgelegt.<br>Lege Notizen, Dokumente (PDF, Bilder, …) oder Links an –
      allgemein oder zu einem Kunden/Projekt. Dateien lassen sich auch einfach hierher ziehen.</div>`;
  }

  function karte(e) {
    const t = TYP_INFO[e.typ] || TYP_INFO.notiz;
    const w = suchwoerter();
    const bild = e.typ === 'datei' && /^image\/(png|jpe?g|gif|webp)$/.test(e.mime);
    let vorschau = '';
    if (e.auszug) vorschau = markieren(e.auszug, w);
    else if (e.inhalt) vorschau = markieren(e.inhalt.length > 220 ? e.inhalt.slice(0, 220) + '…' : e.inhalt, w);
    const zuordnung = [
      e.kundeName ? `<button type="button" class="wi-badge wi-badge-kunde wi-badge-filter" data-wi="filter-kunde" data-id="${esc(e.kundeId)}" title="Nach diesem Kunden filtern">👤 ${esc(e.kundeName)}</button>` : '',
      e.baustelleName ? `<button type="button" class="wi-badge wi-badge-projekt wi-badge-filter" data-wi="filter-projekt" data-id="${esc(e.baustelleId)}" title="Nach diesem Projekt filtern">🏗 ${esc(e.baustelleName)}</button>` : '',
      e.typ === 'basis' ? `<span class="wi-badge wi-badge-basis" title="Mitgeliefertes Grundlagenwissen">${esc(e.bereichIcon || '📘')} Grundlagen · ${esc(e.bereichTitel || '')}</span>`
        : !e.kundeId && !e.baustelleId ? '<span class="wi-badge">🌍 Allgemein</span>' : '',
      freigabeText(e.freigabe) ? `<span class="wi-badge wi-badge-frei" title="Sichtbarkeit eingeschränkt">${esc(freigabeText(e.freigabe))}</span>` : '',
      e.kategorie ? `<span class="wi-badge wi-badge-kat">${esc(e.kategorie)}</span>` : '',
    ].join('');
    return `
      <div class="wi-card${e.typ === 'basis' ? ' wi-card-basis' : ''}" data-id="${esc(e.id)}">
        <div class="wi-card-head">
          <span class="wi-typ" title="${t.label}">${t.icon}</span>
          <a href="#" class="wi-titel" data-wi="oeffnen" data-id="${esc(e.id)}">${markieren(e.titel, w)}</a>
        </div>
        ${bild ? `<img class="wi-thumb" loading="lazy" src="${dateiUrl(e.id)}" alt="" data-wi="oeffnen" data-id="${e.id}">` : ''}
        ${e.typ === 'link' ? `<div class="wi-url"><a href="${esc(e.url)}" target="_blank" rel="noopener noreferrer">${esc(e.url)}</a></div>` : ''}
        ${e.typ === 'datei' ? `<div class="wi-datei">${esc(e.dateiOriginal)} · ${groesse(e.groesse)}</div>` : ''}
        ${vorschau ? `<div class="wi-text">${vorschau}</div>` : ''}
        <div class="wi-badges">${zuordnung}</div>
        ${e.schlagwoerter.length ? `<div class="wi-card-tags">${e.schlagwoerter.map(s => `<button class="wi-tag" data-tag="${esc(s)}">#${markieren(s, w)}</button>`).join('')}</div>` : ''}
        <div class="wi-card-foot">
          <span>${e.typ === 'basis' ? 'Mitgeliefert – Angaben ohne Gewähr' : `${esc(e.erstelltVon)} · ${datum(e.geaendertAm || e.erstelltAm)}`}</span>
          <span class="wi-card-actions">
            <button class="wi-icon-btn" data-wi="teilen" data-id="${esc(e.id)}" title="Teilen (WhatsApp, E-Mail …)" aria-label="Teilen">📤</button>
            ${e.typ === 'datei' ? `<a class="wi-icon-btn" href="${dateiUrl(e.id, true)}" title="Herunterladen">⬇</a>` : ''}
            ${e.typ === 'link' ? `<a class="wi-icon-btn" href="${esc(e.url)}" target="_blank" rel="noopener noreferrer" title="Öffnen">↗</a>` : ''}
            ${e.darfBearbeiten ? `<button class="wi-icon-btn" data-wi="bearbeiten" data-id="${e.id}" title="Bearbeiten">✏️</button>
            <button class="wi-icon-btn" data-wi="loeschen" data-id="${e.id}" title="Löschen">🗑</button>` : ''}
          </span>
        </div>
      </div>`;
  }

  function renderExtern() {
    const box = document.getElementById('wiExtern');
    if (!box) return;
    const ex = state.extern;
    if (!ex || (!ex.schnellnotizen.length && !ex.projektdateien.length)) {
      box.innerHTML = state.typ === 'extern' && state.q ? '<div class="wi-leer">Keine Treffer in Schnellnotizen oder Projektdateien.</div>' : '';
      return;
    }
    const w = suchwoerter();
    const schreiben = darf('canWriteWissen');
    box.innerHTML = `
      <h3 class="wi-extern-titel">🔎 Gefunden in anderen Quellen</h3>
      ${ex.schnellnotizen.length ? `<div class="wi-extern-gruppe"><h4>📌 Schnellnotizen (${ex.schnellnotizen.length})</h4>
        ${ex.schnellnotizen.map(n => `
          <div class="wi-extern-zeile">
            <div><div class="wi-text">${markieren(n.text, w)}</div>
              <small>${esc(n.ersteller)} · ${esc(n.datum)}${n.baustelleName ? ' · 🏗 ' + esc(n.baustelleName) : ''}${n.archiviert ? ' · archiviert' : ''}</small></div>
            ${schreiben ? `<button class="btn btn-sm" data-wi="sn-uebernehmen" data-id="${n.id}">📚 Übernehmen</button>` : ''}
          </div>`).join('')}</div>` : ''}
      ${ex.projektdateien.length ? `<div class="wi-extern-gruppe"><h4>📁 Projektdateien (${ex.projektdateien.length})</h4>
        ${ex.projektdateien.map(d => `
          <div class="wi-extern-zeile">
            <div>📄 <a href="api.php?action=download_file&baustelleId=${encodeURIComponent(d.baustelleId)}&fileName=${encodeURIComponent(d.fileName)}&category=${encodeURIComponent(d.kategorie)}" target="_blank" rel="noopener">${markieren(d.fileName, w)}</a>
              <small> · 🏗 ${esc(d.baustelleName)} · ${esc(d.kategorie)}</small></div>
            <button class="btn btn-sm" data-wi="projekt-oeffnen" data-id="${d.baustelleId}">Projekt öffnen</button>
          </div>`).join('')}</div>` : ''}`;
  }

  // ── Aktionen ────────────────────────────────────────────────
  async function aktion(ev) {
    const t = ev.target.closest('[data-wi], .wi-card [data-tag]');
    if (!t) return;
    if (t.dataset.tag !== undefined && !t.dataset.wi) {
      state.tag = t.dataset.tag;
      laden();
      return;
    }
    const a = t.dataset.wi;
    const idRoh = t.dataset.id || '';
    const id = parseInt(idRoh || '0', 10);
    const finden = () => state.eintraege.find(e => String(e.id) === idRoh);
    if (t.tagName === 'A' && a) ev.preventDefault();
    try {
      if (a === 'neu-notiz') dialog({ typ: 'notiz' });
      else if (a === 'neu-link') dialog({ typ: 'link' });
      else if (a === 'neu-datei') dialog({ typ: 'datei' });
      else if (a === 'bearbeiten') dialog(finden());
      else if (a === 'oeffnen') oeffnen(finden());
      else if (a === 'teilen') teilen(finden());
      else if (a === 'loeschen') loeschen(finden());
      else if (a === 'basis-zeigen') {
        state.typ = 'basis';
        document.querySelectorAll('#wiTypen .wi-chip').forEach(c => c.classList.toggle('active', c.dataset.typ === 'basis'));
        laden();
      }
      else if (a === 'web') webPanel();
      else if (a === 'mehr-filter') filterAufklappen(!state.filterOffen);
      else if (a === 'filter-kunde') setzeZuordnung('kunde', idRoh);
      else if (a === 'filter-projekt') setzeZuordnung('projekt', idRoh);
      else if (a === 'filter-weg') setzeZuordnung('', '');
      else if (a === 'ki-an') { state.ki = true; document.getElementById('wiKi').checked = true; laden(); }
      else if (a === 'reset') {
        Object.assign(state, { q: '', typ: '', kundeId: '', baustelleId: '', tag: '', kategorie: '', nurAllgemein: false });
        renderShell(document.getElementById('wissenView'));
        laden();
      } else if (a === 'sn-uebernehmen') {
        t.disabled = true;
        await api('schnellnotiz_uebernehmen', { id });
        notify('Schnellnotiz in die Wissenssammlung übernommen.');
        laden();
      } else if (a === 'projekt-oeffnen' && typeof window.selectBaustelle === 'function') {
        window.selectBaustelle(id);
      }
    } catch (e) {
      t.disabled = false;
      notify(e.message);
    }
  }

  function oeffnen(e) {
    if (!e) return;
    if (e.typ === 'link') { window.open(e.url, '_blank', 'noopener'); return; }
    if (e.typ === 'datei') {
      // iOS-App: window.open ist dort blockiert → gemeinsamer Helfer (datei-teilen.js)
      if (typeof window.bkDateiOeffnen === 'function') window.bkDateiOeffnen({ url: dateiUrl(e.id), download: dateiUrl(e.id, true), name: e.dateiOriginal || e.titel, mime: e.mime });
      else window.open(dateiUrl(e.id), '_blank', 'noopener');
      return;
    }
    const basis = e.typ === 'basis';
    const ov = overlay(`
      <h3 style="margin-top:0">${basis ? esc(e.bereichIcon || '📘') : '📝'} ${esc(e.titel)}</h3>
      <div class="wi-badges" style="margin-bottom:8px">
        ${basis ? `<span class="wi-badge wi-badge-basis">Grundlagen · ${esc(e.bereichTitel || '')}</span>` : ''}
        ${freigabeText(e.freigabe) ? `<span class="wi-badge wi-badge-frei">${esc(freigabeText(e.freigabe))}</span>` : ''}
        ${e.kundeName ? `<span class="wi-badge wi-badge-kunde">👤 ${esc(e.kundeName)}</span>` : ''}
        ${e.baustelleName ? `<span class="wi-badge wi-badge-projekt">🏗 ${esc(e.baustelleName)}</span>` : ''}
        ${e.kategorie ? `<span class="wi-badge wi-badge-kat">${esc(e.kategorie)}</span>` : ''}
        ${e.schlagwoerter.map(s => `<span class="wi-tag">#${esc(s)}</span>`).join('')}
      </div>
      <div class="wi-notiz-voll${basis ? ' wi-notiz-basis' : ''}">${esc(e.inhalt)}</div>
      ${e.url ? `<p><a href="${esc(e.url)}" target="_blank" rel="noopener noreferrer">${esc(e.url)}</a></p>` : ''}
      <div class="wi-dialog-foot">
        <small>${basis ? 'Mitgeliefertes Grundlagenwissen – Herstellerangaben und aktuelle Normen haben Vorrang.' : `${esc(e.erstelltVon)} · ${datum(e.erstelltAm)}`}</small>
        <span><button class="btn" data-x="teilen" title="Als PDF teilen (WhatsApp, E-Mail …)">📤 Teilen</button>
        ${e.darfBearbeiten ? '<button class="btn" data-x="edit">✏️ Bearbeiten</button>' : ''}
        ${basis && darf('canWriteWissen') ? '<button class="btn" data-x="kopie" title="Als eigene Notiz speichern und ergänzen">📝 Als eigene Notiz</button>' : ''}
        <button class="btn btn-primary" data-x="close">Schließen</button></span>
      </div>`, 640);
    ov.querySelector('[data-x="close"]').onclick = () => ov.remove();
    const ed = ov.querySelector('[data-x="edit"]');
    if (ed) ed.onclick = () => { ov.remove(); dialog(e); };
    ov.querySelector('[data-x="teilen"]').onclick = () => teilen(e);
    const kp = ov.querySelector('[data-x="kopie"]');
    if (kp) kp.onclick = () => {
      ov.remove();
      dialog({ typ: 'notiz', titel: e.titel, inhalt: e.inhalt, kategorie: e.kategorie || e.bereichTitel, schlagwoerter: e.schlagwoerter });
    };
  }

  // ── Teilen ──────────────────────────────────────────────────
  // Dokumente werden als Originaldatei, Notizen/Grundlagen als PDF geteilt (System-Teilen-Dialog:
  // WhatsApp, Mail …). Ohne Web-Share (z. B. Firefox/Linux): E-Mail über den App-SMTP oder Download.
  function pdfUrl(id, download) {
    return 'api.php?action=module&module=wissen&sub=pdf&id=' + encodeURIComponent(id) + (download ? '&download=1' : '');
  }
  function teilQuelle(e) {
    if (e.typ === 'link') return null;
    if (e.typ === 'datei') return { url: dateiUrl(e.id), download: dateiUrl(e.id, true), name: e.dateiOriginal || e.titel, mime: e.mime || 'application/octet-stream' };
    const name = (String(e.titel || 'Wissen').replace(/[\\/:*?"<>|\x00-\x1f]+/g, ' ').trim().slice(0, 120) || 'Wissen') + '.pdf';
    return { url: pdfUrl(e.id), download: pdfUrl(e.id, true), name, mime: 'application/pdf' };
  }
  function kannDateiTeilen(name, mime) {
    try {
      return typeof navigator.share === 'function' && typeof navigator.canShare === 'function'
        && navigator.canShare({ files: [new File([''], name, { type: mime })] });
    } catch (err) { return false; }
  }
  function kundenEmail(e) {
    if (!e.kundeId) return '';
    const global = (typeof kundenData !== 'undefined' ? kundenData : []) || [];
    const k = (global.length ? global : (kundenCache || [])).find(x => String(x.id) === String(e.kundeId));
    return (k && (k.email || k.mail)) || '';
  }

  function teilen(e) {
    if (!e) return;
    const q = teilQuelle(e);
    const nativ = q ? kannDateiTeilen(q.name, q.mime) : typeof navigator.share === 'function';
    const mail = state.mailAktiv !== false;
    const ov = overlay(`
      <h3 style="margin-top:0">📤 Teilen</h3>
      <div class="wi-teilen-was"><strong>${(TYP_INFO[e.typ] || TYP_INFO.notiz).icon} ${esc(e.titel)}</strong>
        <small>${q ? (e.typ === 'datei' ? esc(q.name) : `wird als PDF geteilt: ${esc(q.name)}`) : esc(e.url)}</small></div>
      <div class="wi-teilen-wege">
        ${nativ ? `<button class="btn btn-primary" data-x="nativ"${q ? ' disabled' : ''}>📱 Teilen … <small>(WhatsApp, Mail, …)</small></button>` : ''}
        ${mail ? '<button class="btn" data-x="mail">✉️ Per E-Mail aus der App</button>' : ''}
        ${q ? '<button class="btn" data-x="laden">⬇ Herunterladen</button>' : '<button class="btn" data-x="kopieren">📋 Link kopieren</button>'}
        ${!q ? `<a class="btn" href="https://wa.me/?text=${encodeURIComponent(e.titel + '\n' + e.url)}" target="_blank" rel="noopener noreferrer">💬 WhatsApp</a>` : ''}
      </div>
      <div class="wi-teilen-info" data-x="info">${nativ && q ? 'Wird vorbereitet …' : !nativ && q ? 'Direktes Teilen an Apps unterstützt dieser Browser nicht – bitte per E-Mail senden oder herunterladen und anhängen.' : ''}</div>
      <form class="wi-form wi-teilen-mail hidden" data-x="mailform">
        <label>An<input class="form-control" type="email" data-x="an" required placeholder="name@beispiel.de" value="${esc(kundenEmail(e))}"></label>
        <label>Betreff<input class="form-control" data-x="betreff" maxlength="200" value="${esc(e.titel)}"></label>
        <label>Nachricht <small>(optional)</small><textarea class="form-control" data-x="nachricht" rows="3"></textarea></label>
        <div class="wi-dialog-foot"><span></span><button class="btn btn-primary" type="submit" data-x="senden">✉️ Senden</button></div>
      </form>
      <div class="wi-dialog-foot"><span></span><button class="btn" data-x="close">Schließen</button></div>`, 480);
    ov.classList.add('wi-teilen');
    const $ = k => ov.querySelector(`[data-x="${k}"]`);
    const info = t => { $('info').textContent = t; };
    $('close').onclick = () => ov.remove();
    let datei = null;
    // Datei vorab laden: navigator.share() braucht eine frische Nutzeraktion (iOS) – ein
    // fetch zwischen Klick und share() würde dort scheitern.
    if (nativ && q) {
      // bkDateiVorladen (datei-teilen.js): Zeitlimit + Fortschritt, sonst hing „Wird vorbereitet …“ endlos.
      const vorladen = typeof window.bkDateiVorladen === 'function'
        ? window.bkDateiVorladen(q.url, q.name, q.mime, {
          fortschritt: (n, g) => { if (!datei) info('Wird vorbereitet … ' + window.bkDateiFortschritt(n, g)); },
        })
        : fetch(q.url, { credentials: 'same-origin' }).then(async r => {
          if (!r.ok) { const j = await r.json().catch(() => ({})); throw new Error(j.error || ('HTTP ' + r.status)); }
          return new File([await r.blob()], q.name, { type: q.mime });
        });
      vorladen
        .then(f => {
          if (!navigator.canShare({ files: [f] })) throw new Error('Diese Datei kann hier nicht direkt geteilt werden.');
          datei = f;
          $('nativ').disabled = false;
          info('');
        })
        .catch(err => { info(err.message + ' – bitte per E-Mail senden oder herunterladen.'); $('nativ')?.remove(); });
    }
    if ($('nativ')) $('nativ').onclick = async () => {
      try {
        await navigator.share(q ? { files: [datei], title: e.titel } : { title: e.titel, text: e.titel, url: e.url });
        ov.remove();
      } catch (err) {
        if (err && err.name === 'AbortError') return;
        info('Teilen fehlgeschlagen: ' + err.message);
      }
    };
    if ($('laden')) $('laden').onclick = () => {
      const a = document.createElement('a');
      a.href = q.download; a.download = q.name;
      document.body.appendChild(a); a.click(); a.remove();
    };
    if ($('kopieren')) $('kopieren').onclick = async () => {
      try { await navigator.clipboard.writeText(e.url); info('Link kopiert.'); } catch (err) { info(e.url); }
    };
    if ($('mail')) $('mail').onclick = async () => {
      $('mailform').classList.remove('hidden');
      await kundenSicherstellen();
      if (!$('an').value) $('an').value = kundenEmail(e);
      $('an').focus();
    };
    $('mailform').onsubmit = async ev => {
      ev.preventDefault();
      const btn = $('senden');
      btn.disabled = true;
      info('Wird gesendet …');
      try {
        await api('teilen_mail', { id: e.id, an: $('an').value.trim(), betreff: $('betreff').value.trim(), nachricht: $('nachricht').value });
        notify('E-Mail gesendet.');
        ov.remove();
      } catch (err) {
        info(err.message);
        btn.disabled = false;
      }
    };
  }

  function loeschen(e) {
    if (!e) return;
    const run = async () => {
      try {
        await api('delete', { id: e.id });
        notify('Eintrag gelöscht.');
        laden();
      } catch (err) { notify(err.message); }
    };
    if (typeof window.confirmDelete === 'function') window.confirmDelete(`„${e.titel}“ wirklich löschen?`, run);
    else if (confirm(`„${e.titel}“ wirklich löschen?`)) run();
  }

  function overlay(html, breite) {
    const ov = document.createElement('div');
    ov.className = 'modal-overlay wi-overlay';
    ov.innerHTML = `<div class="modal wi-modal" style="max-width:${breite || 620}px">${html}</div>`;
    ov.addEventListener('mousedown', e => { if (e.target === ov) ov.remove(); });
    document.body.appendChild(ov);
    return ov;
  }

  // ── Anlegen / Bearbeiten ────────────────────────────────────
  function dialog(e) {
    if (!e) return;
    const neu = !e.id;
    const typ = e.typ;
    const t = TYP_INFO[typ];
    const vorKunde = neu ? String(e.kundeId || state.kundeId || '') : (e.kundeId || '');
    const vorBau = neu ? String(e.baustelleId || state.baustelleId || '') : (e.baustelleId || '');
    const ov = overlay(`
      <h3 style="margin-top:0">${t.icon} ${t.label} ${neu ? 'anlegen' : 'bearbeiten'}</h3>
      <div class="wi-form">
        ${typ === 'datei' && neu ? `
        <div class="wi-drop" data-x="drop">
          <input type="file" data-x="file" multiple hidden>
          <div>📎 Dateien hierher ziehen oder <a href="#" data-x="pick">auswählen</a></div>
          <small>PDF, Bilder, Office-Dokumente … (max. 20 MB je Datei)</small>
          <div data-x="files" class="wi-drop-files"></div>
        </div>` : ''}
        ${typ === 'link' ? `<label>Adresse (URL)<input class="form-control" data-x="url" type="url" placeholder="https://…" value="${esc(e.url || '')}"></label>` : ''}
        <label>Titel${typ === 'datei' && neu ? ' <small>(leer = Dateiname)</small>' : ''}<input class="form-control" data-x="titel" maxlength="200" value="${esc(e.titel || '')}"></label>
        <label>${typ === 'notiz' ? 'Notiz' : 'Beschreibung / Notiz'}<textarea class="form-control" data-x="inhalt" rows="${typ === 'notiz' ? 8 : 3}">${esc(e.inhalt || '')}</textarea></label>
        <div class="wi-form-row">
          <label>Kunde<select class="form-control" data-x="kunde" data-bk-filter="🔍 Kunde suchen …">${optionen(kunden(), vorKunde, '– allgemein –', e.kundeName || '')}</select></label>
          <label>Projekt<select class="form-control" data-x="bau" data-bk-filter="🔍 Projekt suchen …">${optionen(baustellen(vorKunde), vorBau, '– kein Projekt –', e.baustelleName ? e.baustelleName + ' (archiviert)' : '')}</select></label>
        </div>
        <div class="wi-form-row">
          <label>Kategorie<input class="form-control" data-x="kategorie" list="wiKatListe" maxlength="60" value="${esc(e.kategorie || '')}" placeholder="z. B. Messtechnik">
            <datalist id="wiKatListe">${state.kategorien.map(k => `<option value="${esc(k)}">`).join('')}</datalist></label>
          <label>Schlagwörter <small>(mit Komma trennen)</small><input class="form-control" data-x="tags" value="${esc((e.schlagwoerter || []).join(', '))}" placeholder="z. B. rcd, prüfung"></label>
        </div>
        <button class="btn btn-sm" data-x="ki">✨ Schlagwörter per KI vorschlagen</button>
        <label>Sichtbar für
          <select class="form-control" data-x="frei">
            <option value="alle">👥 Alle mit Zugriff auf die Wissenssammlung</option>
            <option value="privat">🔒 Nur mich</option>
            <option value="auswahl">🎯 Ausgewählte Rollen, Gruppen, Benutzer oder Rechte …</option>
          </select></label>
        <div class="wi-frei hidden" data-x="freiAuswahl"></div>
      </div>
      <div class="wi-dialog-foot">
        <small data-x="info"></small>
        <span><button class="btn" data-x="cancel">Abbrechen</button>
        <button class="btn btn-primary" data-x="save">Speichern</button></span>
      </div>`);
    const $ = s => ov.querySelector(`[data-x="${s}"]`);
    let dateien = [];
    $('cancel').onclick = () => ov.remove();
    const frei = Object.assign({ modus: 'alle', rollen: [], gruppen: [], benutzer: [], rechte: [] }, e.freigabe || {});
    $('frei').value = frei.modus;
    const freiZeigen = async () => {
      const box = $('freiAuswahl');
      box.classList.toggle('hidden', $('frei').value !== 'auswahl');
      if ($('frei').value !== 'auswahl' || box.dataset.geladen) return;
      box.textContent = 'Lädt …';
      try {
        freigabeOptionen = freigabeOptionen || await api('freigabe_optionen', {});
        const o = freigabeOptionen;
        const gruppe = (titel, art, liste) => liste.length ? `<fieldset><legend>${titel}</legend>${liste.map(([v, l]) =>
          `<label class="wi-check"><input type="checkbox" data-frei="${art}" value="${esc(v)}"${frei[art].map(String).includes(String(v)) ? ' checked' : ''}> ${esc(l)}</label>`).join('')}</fieldset>` : '';
        box.innerHTML = '<small>Sichtbar, wenn mindestens eine Auswahl zutrifft (du und Admins sehen den Eintrag immer).</small>'
          + gruppe('Rollen', 'rollen', o.rollen.map(r => [r, r === 'master' ? 'Master' : 'Normal-User']))
          + gruppe('Gruppen', 'gruppen', o.gruppen.map(g => [g.id, g.name]))
          + gruppe('Benutzer', 'benutzer', o.benutzer.map(b => [b, b]))
          + gruppe('Mit Recht', 'rechte', o.rechte.map(r => [r, rechtLabel(r)]));
        box.dataset.geladen = '1';
      } catch (err) { box.textContent = err.message; }
    };
    $('frei').onchange = freiZeigen;
    if (frei.modus === 'auswahl') freiZeigen();
    const freigabeLesen = () => {
      const modus = $('frei').value;
      if (modus !== 'auswahl') return { modus };
      const box = $('freiAuswahl');
      if (!box.dataset.geladen) return frei;
      const werte = art => Array.from(box.querySelectorAll(`[data-frei="${art}"]:checked`)).map(c => art === 'gruppen' ? +c.value : c.value);
      return { modus, rollen: werte('rollen'), gruppen: werte('gruppen'), benutzer: werte('benutzer'), rechte: werte('rechte') };
    };
    $('kunde').onchange = () => { $('bau').innerHTML = optionen(baustellen($('kunde').value), '', '– kein Projekt –'); };
    $('bau').addEventListener('change', () => {
      const b = ((typeof appData !== 'undefined' ? appData.baustellen : []) || []).find(x => String(x.id) === $('bau').value);
      if (b && b.kundeId && !$('kunde').value) {
        $('kunde').value = String(b.kundeId);
        const v = $('bau').value;
        $('bau').innerHTML = optionen(baustellen(b.kundeId), v, '– kein Projekt –');
      }
    });
    if (typ === 'datei' && neu) {
      const drop = $('drop');
      const zeigen = () => {
        $('files').innerHTML = dateien.map(f => `<div>📄 ${esc(f.name)} <small>${groesse(f.size)}</small></div>`).join('');
        if (dateien.length === 1 && !$('titel').value) $('titel').placeholder = dateien[0].name.replace(/\.[^.]+$/, '');
      };
      $('pick').onclick = ev => { ev.preventDefault(); $('file').click(); };
      $('file').onchange = () => { dateien = Array.from($('file').files); zeigen(); };
      drop.addEventListener('dragover', ev => { ev.preventDefault(); drop.classList.add('over'); });
      drop.addEventListener('dragleave', () => drop.classList.remove('over'));
      drop.addEventListener('drop', ev => { ev.preventDefault(); drop.classList.remove('over'); dateien = Array.from(ev.dataTransfer.files || []); zeigen(); });
      if (e._dateien) { dateien = e._dateien; zeigen(); }
    }
    $('ki').onclick = async () => {
      const btn = $('ki');
      btn.disabled = true; btn.textContent = '✨ KI denkt nach …';
      try {
        const titel = $('titel').value.trim() || (dateien[0] ? dateien[0].name : '') || ($('url') ? $('url').value : '');
        const r = await api('ki_schlagwoerter', { id: e.id || 0, titel, inhalt: $('inhalt').value });
        const vorhanden = $('tags').value.split(',').map(s => s.trim().toLowerCase()).filter(Boolean);
        r.schlagwoerter.forEach(s => { if (!vorhanden.includes(s)) vorhanden.push(s); });
        $('tags').value = vorhanden.join(', ');
        if (r.kategorie && !$('kategorie').value) $('kategorie').value = r.kategorie;
      } catch (err) { notify(err.message); }
      btn.disabled = false; btn.textContent = '✨ Schlagwörter per KI vorschlagen';
    };
    $('save').onclick = async () => {
      const btn = $('save');
      const daten = {
        typ, titel: $('titel').value.trim(), inhalt: $('inhalt').value,
        kategorie: $('kategorie').value.trim(), schlagwoerter: $('tags').value,
        kundeId: $('kunde').value || null, baustelleId: $('bau').value || null, freigabe: freigabeLesen(),
      };
      if ($('url')) daten.url = $('url').value.trim();
      btn.disabled = true;
      try {
        if (typ === 'datei' && neu) {
          if (!dateien.length) throw new Error('Bitte eine Datei auswählen.');
          for (let i = 0; i < dateien.length; i++) {
            const f = dateien[i];
            if (f.size > 20 * 1024 * 1024) throw new Error(`${f.name}: Datei zu groß (max. 20 MB).`);
            $('info').textContent = `Lade hoch ${i + 1}/${dateien.length}: ${f.name} …`;
            const data = await base64(f);
            await api('upload', Object.assign({}, daten, { dateiName: f.name, data, titel: dateien.length === 1 ? daten.titel : '' }));
          }
          notify(dateien.length === 1 ? 'Dokument abgelegt.' : `${dateien.length} Dokumente abgelegt.`);
        } else {
          if (!neu) daten.id = e.id;
          await api('save', daten);
          notify('Gespeichert.');
        }
        ov.remove();
        if (document.getElementById('wiListe')) laden();
        if (typeof e._nachher === 'function') e._nachher();
      } catch (err) {
        $('info').textContent = '';
        btn.disabled = false;
        notify(err.message);
      }
    };
    setTimeout(() => ($('url') || $('titel')).focus(), 30);
  }

  function base64(file) {
    return new Promise((resolve, reject) => {
      const r = new FileReader();
      r.onload = () => resolve(String(r.result).replace(/^data:[^,]*,/, ''));
      r.onerror = () => reject(new Error('Datei konnte nicht gelesen werden.'));
      r.readAsDataURL(file);
    });
  }

  // ── Web-Recherche ───────────────────────────────────────────
  function webPanel() {
    const box = document.getElementById('wiWeb');
    if (!box) return;
    if (!box.classList.contains('hidden') && box.dataset.offen) { box.classList.add('hidden'); box.dataset.offen = ''; return; }
    box.dataset.offen = '1';
    box.classList.remove('hidden');
    box.innerHTML = `
      <div class="wi-web-head">
        <strong>🌐 Im Netz suchen</strong> <small>KI-Recherche mit Google-Suche – Treffer direkt in die Wissenssammlung übernehmen</small>
        <button class="wi-icon-btn" data-w="zu" title="Schließen" style="margin-left:auto">✕</button>
      </div>
      <div class="wi-suche">
        <input type="search" class="form-control" data-w="q" placeholder="z. B. Datenblatt Hager CDA440D oder Montageanleitung …" value="${esc(state.q)}">
        <button class="btn btn-primary" data-w="los">Suchen</button>
      </div>
      <div data-w="erg"></div>`;
    const q = box.querySelector('[data-w="q"]');
    const erg = box.querySelector('[data-w="erg"]');
    box.querySelector('[data-w="zu"]').onclick = () => { box.classList.add('hidden'); box.dataset.offen = ''; };
    const suchen = async () => {
      if (!q.value.trim()) return;
      erg.innerHTML = '<div class="wi-status">🌐 Suche läuft – das kann einige Sekunden dauern …</div>';
      try {
        const r = await api('web_suche', { q: q.value.trim() });
        const schreiben = darf('canWriteWissen');
        erg.innerHTML = (r.zusammenfassung ? `<div class="wi-web-zf">${esc(r.zusammenfassung)}</div>` : '')
          + (r.treffer.length ? r.treffer.map((t, i) => `
            <div class="wi-extern-zeile">
              <div><span class="wi-badge">${t.typ === 'pdf' ? '📄 PDF' : t.typ === 'bild' ? '🖼 Bild' : t.typ === 'video' ? '🎬 Video' : '🌐 Webseite'}</span>
                <a href="${esc(t.url)}" target="_blank" rel="noopener noreferrer"><strong>${esc(t.titel)}</strong></a>
                ${t.beschreibung ? `<div><small>${esc(t.beschreibung)}</small></div>` : ''}
                <div class="wi-url"><small>${esc(t.url)}</small></div></div>
              ${schreiben ? `<span class="wi-web-btns">
                <button class="btn btn-sm" data-w="link" data-i="${i}">🔗 Als Link</button>
                <button class="btn btn-sm btn-primary" data-w="dok" data-i="${i}" title="Dokument herunterladen und ablegen (PDF, Bilder, Office)">📥 Dokument übernehmen</button>
              </span>` : ''}
            </div>`).join('') : '<div class="wi-leer">Keine Quellen gefunden.</div>');
        erg.querySelectorAll('[data-w="link"],[data-w="dok"]').forEach(b => {
          b.onclick = async () => {
            const t = r.treffer[+b.dataset.i];
            const alt = b.textContent;
            b.disabled = true; b.textContent = '…';
            try {
              const res = await api('web_uebernehmen', {
                url: t.url, modus: b.dataset.w === 'dok' ? 'dokument' : 'link', titel: t.titel, inhalt: t.beschreibung,
                schlagwoerter: q.value.trim().toLowerCase().split(/\s+/).filter(w => w.length > 2).slice(0, 5).join(','),
                kundeId: state.kundeId || null, baustelleId: state.baustelleId || null,
              });
              b.textContent = '✓ Abgelegt';
              notify(res.hinweis || (res.typ === 'datei' ? 'Dokument in die Wissenssammlung übernommen.' : 'Link gespeichert.'));
              laden();
            } catch (err) {
              b.disabled = false; b.textContent = alt;
              notify(err.message);
            }
          };
        });
      } catch (err) {
        erg.innerHTML = `<div class="wi-fehler">${esc(err.message)}</div>`;
      }
    };
    box.querySelector('[data-w="los"]').onclick = suchen;
    q.addEventListener('keydown', e => { if (e.key === 'Enter') suchen(); });
    q.focus();
    if (q.value.trim()) suchen();
  }

  // ── Globale Drag&Drop-Ablage auf die Ansicht ────────────────
  document.addEventListener('drop', ev => {
    const view = document.getElementById('wissenView');
    if (!view || view.classList.contains('hidden') || !view.contains(ev.target) || ev.target.closest('.wi-drop')) return;
    if (!ev.dataTransfer || !ev.dataTransfer.files.length || !darf('canWriteWissen')) return;
    ev.preventDefault();
    dialog({ typ: 'datei', _dateien: Array.from(ev.dataTransfer.files) });
  });
  document.addEventListener('dragover', ev => {
    const view = document.getElementById('wissenView');
    if (view && !view.classList.contains('hidden') && view.contains(ev.target)) ev.preventDefault();
  });

  // ── Verknüpfte Einträge im Kundenstamm / Projekt ────────────
  // ziel = { kundeId } oder { baustelleId, kundeId? }. Im Projekt erscheinen die Einträge des
  // Projekts und die allgemeinen Einträge seines Kunden (ohne die anderer Projekte).
  function verknuepfteFiltern(eintraege, ziel) {
    const bid = ziel.baustelleId ? String(ziel.baustelleId) : '';
    if (!bid) return eintraege;
    return eintraege.filter(e => String(e.baustelleId || '') === bid || (ziel.kundeId && !e.baustelleId));
  }
  async function verknuepfte(el, ziel, opts) {
    if (!el || !ziel || (!ziel.kundeId && !ziel.baustelleId)) return;
    opts = opts || {};
    el.innerHTML = '';
    let liste;
    try {
      const filter = ziel.kundeId ? { kundeId: ziel.kundeId } : { baustelleId: ziel.baustelleId };
      const res = await api('list', filter);
      if (typeof res.mailAktiv === 'boolean') state.mailAktiv = res.mailAktiv;
      liste = verknuepfteFiltern(res.eintraege || [], ziel);
    } catch (err) { return; /* ohne Leserecht/offline: Abschnitt bleibt leer */ }
    const schreiben = darf('canWriteWissen');
    const zeile = (e, i) => {
      const info = [(TYP_INFO[e.typ] || TYP_INFO.notiz).label, e.kategorie,
        !ziel.baustelleId && e.baustelleName ? '🏗 ' + e.baustelleName : '',
        ziel.baustelleId && !e.baustelleId ? '👤 Kunde' : '', datum(e.geaendertAm || e.erstelltAm)].filter(Boolean).join(' · ');
      return `<div class="wi-vk-zeile">
        <button type="button" class="wi-vk-titel" data-vk="oeffnen" data-i="${i}">${(TYP_INFO[e.typ] || TYP_INFO.notiz).icon} ${esc(e.titel)}<small>${esc(info)}</small></button>
        <button type="button" class="wi-icon-btn" data-vk="teilen" data-i="${i}" title="Teilen (WhatsApp, E-Mail …)" aria-label="Teilen">📤</button>
      </div>`;
    };
    el.innerHTML = `<div class="wi-vk">
      <div class="wi-vk-kopf"><h4>📚 Wissenssammlung (${liste.length})</h4>
        <span>${schreiben ? '<button type="button" class="btn btn-sm" data-vk="neu">+ Dokument</button>' : ''}
        <button type="button" class="btn btn-sm" data-vk="alle">Alle anzeigen →</button></span></div>
      ${liste.length ? liste.slice(0, 50).map(zeile).join('') : `<p class="wi-vk-leer">Keine verknüpften Notizen, Dokumente oder Links.</p>`}
    </div>`;
    el.onclick = ev => {
      const t = ev.target.closest('[data-vk]');
      if (!t) return;
      const e = liste[+t.dataset.i];
      const art = t.dataset.vk;
      if (art === 'oeffnen') oeffnen(e);
      else if (art === 'teilen') teilen(e);
      else if (art === 'neu') {
        kundenSicherstellen().then(() => dialog({ typ: 'datei', kundeId: ziel.kundeId || '', baustelleId: ziel.baustelleId || '',
          _nachher: () => verknuepfte(el, ziel, opts) }));
      } else if (art === 'alle') {
        if (typeof opts.onAlle === 'function') opts.onAlle();
        else showWissen(ziel.baustelleId ? { baustelleId: ziel.baustelleId } : { kundeId: ziel.kundeId });
      }
    };
  }

  window.showWissen = showWissen;
  window.hideWissen = hideWissen;
  window.wissenModul = { show: showWissen, fuerProjekt: id => showWissen({ baustelleId: id }), kpTreffer, teilen, teilQuelle, verknuepfte, verknuepfteFiltern };
})();
