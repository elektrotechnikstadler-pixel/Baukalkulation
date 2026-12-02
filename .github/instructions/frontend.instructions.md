---
description: "Use when editing browser code: public/script.js, index.html, service worker, module JS/CSS, cache busting, app version."
applyTo: "**/public/**/*.js, **/public/**/*.html, **/public/**/*.css"
---
# Frontend

- Nach Änderung an `public/script.js`: `npm.cmd run minify`, `?v=` in `index.html` und `sw.js`
  sowie `CACHE_VERSION` in `sw.js` erhöhen; `node scripts/check-versions.mjs --strict` muss grün sein.
- Version nur in `VERSION` ändern, dann `npm.cmd run version:sync`.
- Modul-JS/CSS liegen in `public/modules/<name>/`, Backend in `modules/<name>/`.
- `script.min.js` ist generiert – nie direkt bearbeiten.
- Service Worker (`public/sw.js`): Seiten network-first; JS/CSS nur nach Inhaltsprüfung
  (`inhaltVollstaendig`) cachen – nie allein auf `Content-Length` (gzip) verlassen (E-106, E-107).
- Das Vue/TS-Frontend unter `src/frontend/` ist inaktiv; dort nichts Neues anlegen.
- Nutzerdaten per `textContent` bzw. escaped einfügen, nie ungeprüft per `innerHTML`.
- Zeiterfassung: Soll/Ist, Feiertage, Gleitzeit, Urlaubsanspruch nur über `public/sollzeit.js` (PHP-Gegenstück synchron, Fallliste `tests/fixtures/sollzeit/faelle.json`, `npm.cmd run test:js`) – E-041.
- Antwortet der Server mit `dataRev`, nie nur `appDataRev` setzen: Projektstand nur ohne ungespeicherte lokale Änderungen neu laden (Muster `_projektstandNachZeitAbgleich`), sonst Revision alt lassen (409 → Auto-Merge) – E-085.
