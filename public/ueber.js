// „Über“-Dialog: Version, Copyright und Lizenzen (Daten aus api.php?action=ueber)
(function () {
  'use strict';

  function h(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c]);
  }

  function schliessen() {
    document.getElementById('ueberModal')?.remove();
  }

  async function openUeber() {
    schliessen();
    let j;
    try {
      const r = await fetch('api.php?action=ueber', { credentials: 'same-origin' });
      j = await r.json();
      if (!r.ok || j.error) throw new Error(j.error || ('HTTP ' + r.status));
    } catch (e) {
      alert('Informationen konnten nicht geladen werden: ' + e.message);
      return;
    }
    const zeilen = (j.komponenten || []).map(k => `
      <tr>
        <td>${k.url ? `<a href="${h(k.url)}" target="_blank" rel="noopener noreferrer">${h(k.name)}</a>` : h(k.name)}</td>
        <td>${h(k.version)}</td>
        <td>${h(k.lizenz)}</td>
        <td>${h(k.art)}</td>
      </tr>`).join('');
    const html = `
      <div id="ueberModal" class="modal-overlay" onclick="if(event.target===this)window.closeUeber()">
        <div class="modal-box" style="max-width:820px;width:96vw;">
          <div class="modal-header">
            <h2>ℹ️ Über Baukalkulation</h2>
            <button class="close-btn" onclick="window.closeUeber()">✕</button>
          </div>
          <div class="modal-body" style="max-height:70vh;overflow-y:auto;font-size:0.9rem;">
            <p><strong>Version ${h(j.version)}</strong></p>
            <h3 style="margin:12px 0 4px;">Copyright</h3>
            <p>${h(j.copyright)}</p>
            <h3 style="margin:12px 0 4px;">Lizenz</h3>
            <p>${h(j.lizenz)}</p>
            <h3 style="margin:12px 0 4px;">Verwendete Open-Source-Komponenten</h3>
            <p style="color:var(--grey-600,#666);font-size:0.82rem;">
              Diese Komponenten werden unverändert unter ihren jeweiligen Lizenzen mitgeliefert. Lizenztexte und
              Quellcode sind über die verlinkten Projektseiten bzw. im Ordner <code>vendor/</code> der Installation
              erhältlich. Für LGPL-lizenzierte Bibliotheken gilt: Sie können gegen eine geänderte Fassung ausgetauscht werden.
            </p>
            <table class="data-table" style="width:100%;font-size:0.82rem;">
              <thead><tr><th>Komponente</th><th>Version</th><th>Lizenz</th><th>Einsatz</th></tr></thead>
              <tbody>${zeilen}</tbody>
            </table>
          </div>
          <div class="modal-footer">
            <button class="btn btn-secondary" onclick="window.closeUeber()">Schließen</button>
          </div>
        </div>
      </div>`;
    document.body.insertAdjacentHTML('beforeend', html);
  }

  window.openUeber = openUeber;
  window.closeUeber = schliessen;
})();
