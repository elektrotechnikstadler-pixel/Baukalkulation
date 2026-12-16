// ============================================================
// Angebote im Projekt (A{yy}-NNNN) – Oberfläche (Desktop)
// Daten: Projekt → angebote[] (Kalkulation/Überführung: public/angebot-kalkulation.js, global bkAngebot).
// Ein Abschnitt; jede Position kann Material (EK + Aufschlag) und Lohn (Std/Einheit × Stundensatz) enthalten.
// „Angenommen“ überführt das Angebot in ein neues Unterprojekt; wurde es an Lexware übertragen,
// kommt die Annahme aus Lexware (Abgleich, Status „angenommen“).
// ============================================================
(function (global) {
  'use strict';
  const h = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const zahl = v => { const n = parseFloat(String(v == null ? '' : v).replace(',', '.')); return isFinite(n) ? n : 0; };
  const geld = v => (typeof fmt === 'function' ? fmt(v) : (Number(v) || 0).toFixed(2) + ' €');
  const heute = () => new Date().toISOString().slice(0, 10);
  const STATUS = { entwurf: ['Entwurf', '#ECEFF1', '#455A64'], uebertragen: ['an Lexware übertragen', '#E3F2FD', '#1565C0'],
    angenommen: ['angenommen', '#E8F5E9', '#2E7D32'], abgelehnt: ['abgelehnt', '#FFEBEE', '#C62828'] };
  const badge = (text, bg, fg) => `<span class="lex-badge" style="background:${bg};color:${fg};margin-left:6px">${h(text)}</span>`;
  const statusBadge = a => { const [t, bg, fg] = STATUS[a.status] || STATUS.entwurf; return badge(t, bg, fg); };
  const lex = () => (typeof lexofficeAngebot !== 'undefined' && lexofficeAngebot.aktiv() ? lexofficeAngebot : null);

  /** Angebote sehen/bearbeiten: Preisrecht nötig (Kalkulation), Bearbeiten zusätzlich Materialrecht. */
  const darfSehen = () => typeof canDo === 'function' && canDo('canSeePrices');
  const darfBearbeiten = () => darfSehen() && canDo('canEditMaterial');

  function finden(projektId, angebotId) {
    const b = (appData.baustellen || []).find(x => x.id === projektId);
    const a = b && (b.angebote || []).find(x => String(x.id) === String(angebotId));
    return { b, a };
  }

  function speichern() { if (typeof saveData === 'function') saveData(); }

  function neu(projektId) {
    const b = (appData.baustellen || []).find(x => x.id === projektId);
    if (!b || b.parentId || !darfBearbeiten()) return;
    const a = bkAngebot.neu(b, appData.baustellen, typeof currentKuerzel !== 'undefined' ? currentKuerzel : '', heute());
    const name = prompt('Bezeichnung des Angebots (' + a.nr + '):', b.name || '');
    if (name === null) { b.angebote.pop(); b.nextAngebotId = a.id; return; }
    a.name = name.trim();
    speichern();
    oeffnen(b.id, a.id);
  }

  function oeffnen(projektId, angebotId) {
    _angebotOffen = { projektId, angebotId };
    if (selectedId !== projektId) { selectBaustelle(projektId, { angebot: _angebotOffen }); return; }
    renderSidebar();
    renderDetail();
  }

  function schliessen() {
    _angebotOffen = null;
    renderSidebar();
    renderDetail();
  }

  // ── Sidebar: Angebote unter dem aufgeklappten Projekt ───────────────
  function sidebar(ul, b) {
    if (!darfSehen() || b.parentId) return;
    (b.angebote || []).forEach(a => {
      const li = document.createElement('li');
      const aktiv = _angebotOffen && _angebotOffen.projektId === b.id && String(_angebotOffen.angebotId) === String(a.id);
      li.className = 'baustelle-item sub-projekt angebot-item' + (aktiv ? ' active' : '');
      li.innerHTML = `<span class="baustelle-name" style="display:flex;align-items:center;gap:4px">
        <span class="angebot-nr">${h(a.nr)}</span> <span>${h(a.name || 'Angebot')}</span>${a.status === 'angenommen' ? ' ✓' : ''}</span>`;
      li.querySelector('.baustelle-name').onclick = () => oeffnen(b.id, a.id);
      ul.appendChild(li);
    });
  }

  // ── Projektkopf: Liste der Angebote bzw. Herkunft des Unterprojekts ──
  function kopf(b) {
    if (!darfSehen()) return '';
    if (b.ausAngebot) {
      const z = b.ausAngebot;
      const s = z.soll || {};
      belegeNachholen(b);
      return `<div class="angebot-kopf">${ico('clipboard')} Aus Angebot
        <a href="#" onclick="event.preventDefault();bkAngebotOeffnen(${Number(z.parentId) || 0}, ${Number(z.angebotId) || 0})">${h(z.nr)}</a>
        · Soll: ${geld(s.summe)} netto (Material ${geld(s.matVk)}, Lohn ${geld(s.azEin)}, ${(Number(s.stunden) || 0).toLocaleString('de-DE')} h)</div>`;
    }
    if (b.parentId) return '';
    const liste = (b.angebote || []).map(a => `<button class="btn btn-ghost btn-sm angebot-chip" onclick="bkAngebotOeffnen(${b.id}, ${Number(a.id) || 0})">
      <strong>${h(a.nr)}</strong> ${h(a.name || '')}${statusBadge(a)}</button>`).join('');
    return `<div class="angebot-kopf"><span style="font-size:.78rem;font-weight:600;color:var(--text-light)">Angebote:</span> ${liste || '<span style="font-size:.78rem;color:var(--text-muted)">keine</span>'}
      ${darfBearbeiten() ? `<button class="btn btn-secondary btn-sm" onclick="bkAngebotNeu(${b.id})">${ico('plus')} Neues Angebot</button>` : ''}</div>`;
  }

  // ── Detailansicht ───────────────────────────────────────────
  function ansicht(el, b, angebotId) {
    const a = (b.angebote || []).find(x => String(x.id) === String(angebotId));
    if (!a || !darfSehen()) { _angebotOffen = null; return false; }
    const edit = darfBearbeiten() && bkAngebot.bearbeitbar(a);
    const s = bkAngebot.summen(a);
    const L = lex();
    const lexStatus = L && a.lexId ? L.status(b.id, a.lexId) : null;
    const lexBeleg = L && a.lexId ? L.beleg(b.id, a.lexId) : null;
    const katalog = appData.stundenKatalog || [];
    const zahlFeld = (p, f, step, breite) => edit
      ? `<input type="number" step="${step}" class="cell-input text-right" style="width:${breite}px" data-pos="${p.id}" data-f="${f}" value="${h(p[f] ?? '')}">`
      : h(Number(p[f] || 0).toLocaleString('de-DE'));
    let nr = 0;
    const zeilen = (a.positionen || []).map((p, i) => {
      const auf = edit ? `<button class="icon-btn" data-akt="hoch" data-pos="${p.id}" title="nach oben" ${i ? '' : 'disabled'}>▲</button>
        <button class="icon-btn" data-akt="runter" data-pos="${p.id}" title="nach unten">▼</button>
        <button class="icon-btn danger" data-akt="loeschen" data-pos="${p.id}" title="Löschen">${ico('trash')}</button>` : '';
      if (p.typ === 'titel') {
        return `<tr class="angebot-titel"><td></td><td colspan="10">${edit ? `<input class="cell-input" style="width:100%;font-weight:700" data-pos="${p.id}" data-f="bezeichnung" value="${h(p.bezeichnung)}" placeholder="Überschrift">` : `<strong>${h(p.bezeichnung)}</strong>`}</td><td style="white-space:nowrap">${auf}</td></tr>`;
      }
      const r = bkAngebot.position(p);
      nr++;
      const satz = edit
        ? `<select class="cell-input" style="width:120px" data-pos="${p.id}" data-f="stundenKatId"><option value="">frei</option>${katalog.map(k => `<option value="${k.id}" ${String(k.id) === String(p.stundenKatId || '') ? 'selected' : ''}>${h(k.kategorie || 'Kategorie ' + k.id)}</option>`).join('')}</select>
          ${zahlFeld(p, 'stundensatz', '0.01', 70)}`
        : geld(p.stundensatz);
      return `<tr>
        <td>${nr}</td>
        <td>${edit ? `<input class="cell-input" style="width:100%" data-pos="${p.id}" data-f="bezeichnung" value="${h(p.bezeichnung)}" placeholder="Bezeichnung">
            <textarea class="cell-input" rows="1" style="width:100%;font-size:.75rem" data-pos="${p.id}" data-f="langtext" placeholder="Langtext (optional)">${h(p.langtext)}</textarea>`
          : `${h(p.bezeichnung)}${p.langtext ? `<div style="font-size:.75rem;color:var(--text-muted);white-space:pre-line">${h(p.langtext)}</div>` : ''}`}</td>
        <td class="text-right">${zahlFeld(p, 'menge', '0.01', 70)}</td>
        <td>${edit ? `<input class="cell-input" style="width:56px" data-pos="${p.id}" data-f="einheit" value="${h(p.einheit)}">` : h(p.einheit)}</td>
        <td class="text-right">${zahlFeld(p, 'ek', '0.01', 80)}</td>
        <td class="text-right">${zahlFeld(p, 'aufschlag', '1', 56)}</td>
        <td class="text-right">${geld(r.matVk)}</td>
        <td class="text-right">${zahlFeld(p, 'lohnStd', '0.05', 60)}</td>
        <td style="white-space:nowrap">${satz}</td>
        <td class="text-right">${geld(r.ep)}</td>
        <td class="text-right"><strong>${geld(r.gesamt)}</strong></td>
        <td style="white-space:nowrap">${auf}</td></tr>`;
    }).join('');

    const lexZeile = !a.lexId ? '' : `<div class="angebot-lex">🧾 Lexware Office: ${lexBeleg && lexBeleg.nummer ? h(lexBeleg.nummer) + ' · ' : ''}
      ${L ? (lexStatus ? h(L.statusText(lexStatus)) : '<em>Status unbekannt</em>') : '<em>Lexware-Betrieb nicht aktiv</em>'}
      ${L ? '<button class="btn btn-secondary btn-sm" data-akt="abgleich">Mit Lexware abgleichen</button>' : ''}
      ${lexBeleg && lexBeleg.link ? `<a class="btn btn-secondary btn-sm" href="${h(lexBeleg.link)}" target="_blank" rel="noopener">In Lexware öffnen</a>` : ''}</div>`;
    const ziel = a.projektId ? (appData.baustellen || []).find(x => x.id === a.projektId) : null;
    const annehmenText = a.lexId && L ? (lexStatus === 'accepted' ? 'Angenommen (Lexware) → Projekt anlegen' : 'Als angenommen übernehmen') : 'Angenommen → Projekt anlegen';

    el.innerHTML = `
      <div class="baustelle-header">
        <button class="btn btn-ghost btn-sm" data-akt="zurueck">← ${h(b.projektNr || '')} ${h(b.name)}</button>
        <h2><span class="angebot-nr" style="font-size:.82rem;margin-right:8px">${h(a.nr)}</span>
          ${edit ? `<input class="cell-input" style="font-size:1.1rem;font-weight:700;width:min(480px,100%)" data-f="name" value="${h(a.name)}" placeholder="Bezeichnung des Angebots">` : h(a.name || 'Angebot')}
          ${statusBadge(a)}</h2>
        <div style="font-size:.78rem;color:var(--text-muted)">erstellt ${h(a.erstelltAm || '')}${a.erstelltVon ? ' von ' + h(a.erstelltVon) : ''}
          ${ziel ? ` · überführt in <a href="#" data-akt="ziel">${h(ziel.projektNr || '')} ${h(ziel.name)}</a>` : ''}</div>
        ${lexZeile}
        <div class="header-badges">
          <div class="total-badge">Netto: <strong>${geld(s.netto)}</strong></div>
          ${L && !a.lexId && edit ? `<button class="btn btn-secondary btn-sm" data-akt="lexware">${ico('upload')} An Lexware übertragen</button>` : ''}
          ${edit && canDo('canCreateBaustelle') ? `<button class="btn btn-primary btn-sm" data-akt="annehmen">${ico('check')} ${h(annehmenText)}</button>` : ''}
          ${edit && a.status !== 'abgelehnt' ? `<button class="btn btn-ghost btn-sm" data-akt="ablehnen">Abgelehnt</button>` : ''}
          ${darfBearbeiten() && !a.projektId ? `<button class="btn btn-ghost btn-sm danger" data-akt="angebotLoeschen">${ico('trash')} Löschen</button>` : ''}
        </div>
      </div>
      <div class="section-card">
        <div class="section-header"><h3>${ico('clipboard')} Positionen</h3>
          ${edit ? `<div style="display:flex;gap:6px;flex-wrap:wrap">
            <button class="btn btn-primary btn-sm" data-akt="position">${ico('plus')} Position</button>
            <button class="btn btn-secondary btn-sm" data-akt="titel">${ico('plus')} Überschrift</button>
            <button class="btn btn-secondary btn-sm" data-akt="katalog">${ico('box')} Material aus Katalog</button>
            ${(appData.pauschalen || []).length ? `<select class="cell-input" data-akt="pauschale" style="width:auto"><option value="">+ Pauschale…</option>${appData.pauschalen.map(p => `<option value="${p.id}">${h(p.name)}</option>`).join('')}</select>` : ''}
          </div>` : ''}</div>
        <div class="table-wrap"><table class="data-table angebot-tabelle">
          <thead><tr><th>Pos</th><th style="min-width:220px">Bezeichnung</th><th class="text-right">Menge</th><th>Einh.</th>
            <th class="text-right">Mat. EK</th><th class="text-right">Aufschl. %</th><th class="text-right">Mat. VK</th>
            <th class="text-right">Std/Einh.</th><th>Stundensatz</th><th class="text-right">EP</th><th class="text-right">GP</th><th></th></tr></thead>
          <tbody>${zeilen || '<tr><td colspan="12" style="text-align:center;color:var(--text-muted);padding:16px">Noch keine Positionen.</td></tr>'}</tbody>
          <tfoot><tr><td colspan="10" class="text-right">Material ${geld(s.material)} · Lohn ${geld(s.lohn)} (${s.stunden.toLocaleString('de-DE')} h) · EK Material ${geld(s.ek)}</td>
            <td class="text-right"><strong>${geld(s.netto)}</strong></td><td></td></tr></tfoot>
        </table></div>
      </div>`;
    binden(el, b, a);
    return true;
  }

  function neuZeichnen() { renderDetail(); }

  function binden(el, b, a) {
    const pos = id => (a.positionen || []).find(p => String(p.id) === String(id));
    el.querySelectorAll('[data-f]').forEach(inp => {
      inp.addEventListener('change', () => {
        const f = inp.dataset.f;
        const ziel = inp.dataset.pos ? pos(inp.dataset.pos) : a;
        if (!ziel) return;
        if (['menge', 'ek', 'aufschlag', 'lohnStd', 'stundensatz'].includes(f)) ziel[f] = zahl(inp.value);
        else if (f === 'stundenKatId') {
          const k = (appData.stundenKatalog || []).find(x => String(x.id) === inp.value);
          ziel.stundenKatId = k ? k.id : undefined;
          if (k && k.preis != null) ziel.stundensatz = zahl(k.preis);
        } else ziel[f] = inp.value;
        speichern();
        neuZeichnen();
      });
    });
    el.querySelectorAll('[data-akt]').forEach(btn => {
      const ev = btn.tagName === 'SELECT' ? 'change' : 'click';
      btn.addEventListener(ev, e => { e.preventDefault(); aktion(btn.dataset.akt, b, a, btn); });
    });
  }

  function standardSatz() {
    const k = (appData.stundenKatalog || []).find(x => x.preis != null && zahl(x.preis) > 0);
    return k ? { stundenKatId: k.id, stundensatz: zahl(k.preis) } : { stundensatz: 0 };
  }

  async function aktion(akt, b, a, btn) {
    const p = btn.dataset.pos ? (a.positionen || []).find(x => String(x.id) === btn.dataset.pos) : null;
    const liste = a.positionen || (a.positionen = []);
    switch (akt) {
      case 'zurueck': return schliessen();
      case 'ziel': _angebotOffen = null; return selectBaustelle(a.projektId);
      case 'position': bkAngebot.positionHinzu(a, standardSatz()); break;
      case 'titel': bkAngebot.positionHinzu(a, { typ: 'titel', bezeichnung: '' }); break;
      case 'pauschale': {
        const pa = (appData.pauschalen || []).find(x => String(x.id) === btn.value);
        if (!pa) return;
        bkAngebot.positionHinzu(a, { bezeichnung: pa.name, einheit: 'psch', ek: zahl(pa.preis), aufschlag: 0 });
        break;
      }
      case 'katalog':
        if (typeof openKatalogPickerModal !== 'function') return;
        return openKatalogPickerModal(items => {
          const satz = standardSatz();
          items.forEach(it => bkAngebot.positionHinzu(a, { bezeichnung: it.bezeichnung, menge: it.anzahl, einheit: it.einheit, ek: it.ek, aufschlag: it.aufschlag, ...satz, lohnStd: 0 }));
          speichern();
          neuZeichnen();
        });
      case 'hoch': case 'runter': {
        const i = liste.indexOf(p);
        const j = akt === 'hoch' ? i - 1 : i + 1;
        if (i < 0 || j < 0 || j >= liste.length) return;
        [liste[i], liste[j]] = [liste[j], liste[i]];
        break;
      }
      case 'loeschen':
        if (!p || !confirm('Position „' + (p.bezeichnung || 'ohne Bezeichnung') + '“ löschen?')) return;
        liste.splice(liste.indexOf(p), 1);
        break;
      case 'ablehnen':
        if (!confirm('Angebot ' + a.nr + ' als abgelehnt markieren?')) return;
        a.status = 'abgelehnt';
        break;
      case 'angebotLoeschen':
        if (!confirm('Angebot ' + a.nr + ' löschen?' + (a.lexId ? '\n\nDer Beleg in Lexware Office bleibt erhalten.' : ''))) return;
        b.angebote = (b.angebote || []).filter(x => x !== a);
        speichern();
        return schliessen();
      case 'lexware': return lexwareSenden(b, a, btn, false);
      case 'abgleich': {
        btn.disabled = true;
        const r = await lexofficeAngebot.abgleichen(b.id);
        if (!r.ok) alert(r.j.error || 'Abgleich fehlgeschlagen.');
        return neuZeichnen();
      }
      case 'annehmen': return annehmen(b, a);
      default: return;
    }
    speichern();
    neuZeichnen();
  }

  async function lexwareSenden(b, a, btn, trotzdem) {
    if (!b.kundeId) { alert('Dem Projekt ist kein Kunde zugeordnet.'); return; }
    if (!bkAngebot.summen(a).positionen) { alert('Das Angebot hat noch keine Positionen.'); return; }
    if (!trotzdem && !confirm('Angebot ' + a.nr + ' als Angebotsentwurf an Lexware Office übertragen?')) return;
    btn.disabled = true;
    // Der Server liest das gespeicherte Angebot – erst speichern, dann senden.
    await speichernUndWarten();
    const r = await lexofficeAngebot.senden(b.id, a.id, trotzdem);
    btn.disabled = false;
    if (!r.ok) {
      if (r.j.fehlerCode === 'unklar_beleg' && confirm(r.j.error + '\n\nTrotzdem jetzt senden?')) return lexwareSenden(b, a, btn, true);
      const hinweise = (r.j.hinweise || []).map(x => '• ' + (x.text || x.titel || '')).join('\n');
      alert((r.j.error || 'Übertragung fehlgeschlagen.') + (hinweise ? '\n\n' + hinweise : ''));
      return;
    }
    a.lexId = r.j.lexId;
    a.status = 'uebertragen';
    a.uebertragenAm = heute();
    speichern();
    showNotification('Angebot ' + a.nr + ' in Lexware Office angelegt – dort prüfen und fertigstellen.');
    neuZeichnen();
  }

  /** Wartet, bis keine Speicherung mehr läuft und der Stand gesichert ist (max. ~10 s). */
  async function speichernUndWarten() {
    speichern();
    for (let i = 0; i < 40; i++) {
      await new Promise(res => setTimeout(res, 250));
      const laeuft = typeof _saveInProgress !== 'undefined' && _saveInProgress;
      const offen = typeof syncPending !== 'undefined' && syncPending;
      if (!laeuft && !offen) return true;
    }
    return false;
  }

  function annehmenDialog(a, lexHinweis) {
    return new Promise(res => {
      const ov = document.createElement('div');
      ov.className = 'modal-overlay';
      ov.style.zIndex = '9999';
      const s = bkAngebot.summen(a);
      ov.innerHTML = `<div class="modal" style="max-width:520px">
        <h3 style="margin-top:0">Angebot ${h(a.nr)} angenommen</h3>
        ${lexHinweis ? `<p class="lex-warn">${h(lexHinweis)}</p>` : ''}
        <p>Es wird ein neues Unterprojekt angelegt. Das Material (${geld(s.material)}) wird in die Kategorie „Angebot ${h(a.nr)}“ übernommen,
          die Kalkulation (Netto ${geld(s.netto)}, ${s.stunden.toLocaleString('de-DE')} h) bleibt als Soll am Projekt sichtbar.</p>
        <label style="display:flex;gap:6px;align-items:flex-start;font-size:.85rem"><input type="checkbox" data-az>
          <span>Lohn als Arbeitszeit übernehmen (${s.stunden.toLocaleString('de-DE')} h, ${geld(s.lohn)})<br>
          <span style="color:var(--text-muted);font-size:.75rem">Nur wenn die Stunden nicht über die Zeiterfassung gebucht werden – sonst zählen sie doppelt.</span></span></label>
        <div class="kunde-form-actions" style="margin-top:14px"><button class="btn btn-ghost btn-sm" data-nein>Abbrechen</button>
          <button class="btn btn-primary btn-sm" data-ja>Projekt anlegen</button></div></div>`;
      const fertig = v => { ov.remove(); res(v); };
      ov.querySelector('[data-nein]').onclick = () => fertig(null);
      ov.querySelector('[data-ja]').onclick = () => fertig({ arbeitszeit: ov.querySelector('[data-az]').checked });
      document.body.appendChild(ov);
    });
  }

  async function annehmen(b, a) {
    if (!bkAngebot.bearbeitbar(a)) return;
    if (!bkAngebot.summen(a).positionen) { alert('Das Angebot hat noch keine Positionen.'); return; }
    let hinweis = '';
    const L = lex();
    if (a.lexId && L) {
      let st = L.status(b.id, a.lexId);
      if (st !== 'accepted') {
        await L.abgleichen(b.id);
        st = L.status(b.id, a.lexId);
      }
      if (st !== 'accepted') hinweis = 'In Lexware Office ist das Angebot noch nicht angenommen (Status: ' + L.statusText(st) + '). Trotzdem übernehmen?';
    }
    const wahl = await annehmenDialog(a, hinweis);
    if (!wahl) return;
    const sub = unterprojektAnlegen(b, a.name || ('Angebot ' + a.nr));
    if (!sub) return;
    bkAngebot.inProjekt(a, sub, { heute: heute(), kuerzel: typeof currentKuerzel !== 'undefined' ? currentKuerzel : '', arbeitszeit: wahl.arbeitszeit, parentId: b.id });
    a.status = 'angenommen';
    a.projektId = sub.id;
    a.angenommenAm = heute();
    _angebotOffen = null;
    speichern();
    renderSidebar();
    selectBaustelle(sub.id);
    showNotification('Angebot ' + a.nr + ' angenommen – Unterprojekt ' + (sub.projektNr || '') + ' angelegt.');
    if (a.lexId && L) belegeZuordnen(b.id, a, sub);
  }

  // Lexware-Angebot samt Folgebelegen dem neuen Unterprojekt zuordnen – der Server prüft den gespeicherten
  // Stand, deshalb nach dem Speichern und bei 409 mit Wartezeit erneut.
  const zuordnungLaeuft = new Set();
  async function belegeZuordnen(parentId, a, sub) {
    const L = lex();
    if (!L || zuordnungLaeuft.has(sub.id)) return;
    zuordnungLaeuft.add(sub.id);
    try {
      for (let versuch = 0; versuch < 6; versuch++) {
        await speichernUndWarten();
        const r = await L.zuordnen(parentId, a.id, sub.id);
        if (r.ok) {
          if (sub.ausAngebot) sub.ausAngebot.belegeZugeordnet = true;
          speichern();
          if (selectedId === sub.id && typeof renderAbschlagRows === 'function') renderAbschlagRows();
          return;
        }
        if (r.j.fehlerCode !== 'angebot_nicht_ueberfuehrt') return;
        await new Promise(res => setTimeout(res, 1500 * (versuch + 1)));
      }
    } finally {
      zuordnungLaeuft.delete(sub.id);
    }
  }

  /** Unterbrochene Zuordnung (offline, Seite geschlossen) beim nächsten Öffnen des Unterprojekts nachholen. */
  function belegeNachholen(sub) {
    const z = sub.ausAngebot;
    if (!z || !z.lexId || z.belegeZugeordnet || !lex()) return;
    const { a } = finden(Number(z.parentId), z.angebotId);
    if (a && a.projektId === sub.id) setTimeout(() => belegeZuordnen(Number(z.parentId), a, sub), 0);
  }

  function unterprojektAnlegen(parent, name) {
    if (typeof bkUnterprojektAnlegen !== 'function') return null;
    return bkUnterprojektAnlegen(parent, name);
  }

  global.bkAngebotNeu = neu;
  global.bkAngebotOeffnen = oeffnen;
  global.bkAngebotSchliessen = schliessen;
  global.bkAngebotAnsicht = ansicht;
  global.bkAngebotSidebar = sidebar;
  global.bkAngebotKopf = kopf;
})(window);
