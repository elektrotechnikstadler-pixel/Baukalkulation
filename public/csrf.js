// csrf.js – CSRF-Token für schreibende API-Anfragen (AP-02)
//
// Der Server legt das Token der Session im lesbaren Cookie `bk_csrf` ab. Dieses Skript ergänzt jede
// nicht lesende fetch-Anfrage an api.php/din1090_api.php (gleicher Ursprung) um die Kopfzeile
// `X-CSRF-Token`. Bewusst ein klassisches Skript, das als erstes geladen wird: fetch muss gepatcht
// sein, bevor andere Skripte (inline oder klassisch) ihre ersten Anfragen senden. Umzug nach
// src/frontend/shared erst mit dem Vite-Ladepfad für alle Seiten (AP-20261221-vite-umstieg, V1/V3).
(function (root) {
  'use strict';

  const COOKIE = 'bk_csrf';
  const KOPF = 'X-CSRF-Token';
  const LESEND = ['GET', 'HEAD', 'OPTIONS'];
  const ZIELE = /(^|\/)(api|din1090_api)\.php$/;

  function tokenAusCookie(cookieText) {
    const teile = String(cookieText || '').split(';');
    for (const teil of teile) {
      const i = teil.indexOf('=');
      if (i < 0) continue;
      if (teil.slice(0, i).trim() === COOKIE) {
        try { return decodeURIComponent(teil.slice(i + 1).trim()); } catch (e) { return ''; }
      }
    }
    return '';
  }

  // Nur eigene API-Endpunkte und nur schreibende Methoden – nie ein Token an fremde Server.
  function braucheToken(url, methode, basis) {
    if (LESEND.includes(String(methode || 'GET').toUpperCase())) return false;
    let u;
    try { u = new URL(String(url), basis); } catch (e) { return false; }
    const b = new URL(basis);
    return u.origin === b.origin && ZIELE.test(u.pathname);
  }

  function mitToken(headers, token) {
    const h = new Headers(headers || {});
    if (token && !h.has(KOPF)) h.set(KOPF, token);
    return h;
  }

  const api = { COOKIE, KOPF, tokenAusCookie, braucheToken, mitToken };
  root.bkCsrf = api;

  if (typeof root.fetch !== 'function' || root.fetch.__bkCsrf) return;
  const original = root.fetch.bind(root);
  const basis = () => (root.location && root.location.href) || 'http://localhost/';
  const token = () => tokenAusCookie(root.document ? root.document.cookie : '');

  function gepatcht(input, init) {
    const istRequest = typeof Request !== 'undefined' && input instanceof Request;
    const url = istRequest ? input.url : input;
    const methode = (init && init.method) || (istRequest ? input.method : 'GET');
    if (!braucheToken(url, methode, basis())) return original(input, init);

    // Body vorab sichern: ein Request-Objekt ist nach dem ersten Senden verbraucht.
    const kopie = istRequest ? input.clone() : null;
    const senden = t => {
      const quelle = (init && init.headers) || (istRequest ? input.headers : undefined);
      return original(istRequest ? kopie.clone() : input, Object.assign({}, init, { headers: mitToken(quelle, t) }));
    };
    const vorher = token();
    return senden(vorher).then(async res => {
      if (res.status !== 403) return res;
      // Einmal wiederholen, wenn der Server inzwischen ein neues Token gesetzt hat (z. B. neue Session).
      let csrf = false;
      try { csrf = !!(await res.clone().json()).csrf; } catch (e) { /* keine JSON-Antwort */ }
      const neu = token();
      return csrf && neu && neu !== vorher ? senden(neu) : res;
    });
  }
  gepatcht.__bkCsrf = true;
  root.fetch = gepatcht;
})(typeof window !== 'undefined' ? window : globalThis);
