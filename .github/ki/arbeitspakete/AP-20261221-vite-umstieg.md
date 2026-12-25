# AP-20261221-vite-umstieg: Schrittweiser Umstieg des Frontends auf Vite (ES-Module)

| Feld | Wert |
|---|---|
| Status | geplant (Leitlinie gilt ab sofort für jede Frontend-Änderung) |
| Typ | Refactoring |
| Testläufe rot | 0 |
| Review-Runden | 0 |
| Commit | – |

## 1. Auftrag

„Bitte den schrittweisen Umstieg [auf Vite] für spätere Entwicklung berücksichtigen, auch in Bezug auf alle
Tests wie beschrieben.“ (Nutzer, 2026-12-21)

Vorausgegangen: Anfrage „Vite-Frontend mit vite-plugin-pwa als offlinefähige PWA“. Ergebnis der Prüfung:
Vite ist nur im Companion-Modus aktiv; eine Komplettumstellung auf einen Schlag ist zu riskant, ein
**schrittweiser** Umstieg aber langfristig sinnvoll. Die PWA-Umstellung (Workbox) wurde auf später
verschoben (Stufe V5).

## 2. Plan

### 2.1 Ist-Stand (Fakten, Stand 2026-12-21, v3.0.52)

| Punkt | Stand | Beleg |
|---|---|---|
| Haupt-Laufzeit Desktop | `public/script.js`, 26.055 Zeilen, globale Funktionen/Variablen, `onclick`-Attribute; ausgeliefert als `script.min.js` (Terser) | `wc -l`, `package.json` `minify` |
| Mobil | `public/mobile.html` (9.001 Zeilen) und `public/mobile_light.html` (1.358 Zeilen) mit Inline-Script, **ohne** Vite | `wc -l` |
| Eigenständige Helfer | 16 Dateien `public/*.js` (z. B. `sollzeit.js`, `select-filter.js`, `angebote.js`), klassische Scripte mit `?v=` | `ls public/*.js` |
| Vite | v6, `vite.config.js` mit Entries `core` + 15 Modul-/Feature-Wrappern, Ausgabe `public/dist/` (gitignored) | `vite.config.js` |
| Einbindung | nur `index.html` lädt `dist/core.js?v=100` (Companion-Modus: befüllt nur einen ES-Store, `script.js` bleibt primär) | `public/index.html:1012`, `src/frontend/core/init.js` |
| Build | CI-Job „Frontend“ (`npm run build`), `make clicktest`/`scripts/clicktest.ps1` bauen vorher, Docker Stage 1 baut | `.github/workflows/ci.yml`, `Makefile:69`, `Dockerfile.app` |
| Altlasten | `.vue`/`.ts`-Dateien und Vitest-Specs unter `src/frontend/` – `vue`, `vitest`, `typescript` sind **nicht** in `package.json`, die Specs laufen nie | `src/frontend/__tests__/`, `package.json` |
| Tests Frontend | `tests/js/*.test.mjs` (`node:test`, teils statisch gegen `public/*.js`/`sw.js`), Klicktests `tests/e2e/` (9 Projekte, Abdeckung aller 67 Anleitungs-Sprungmarken über `anleitung-abdeckung.json`) | `tests/js/`, `tests/e2e/` |
| Cache-Busting | manuell `?v=` in HTML + `sw.js` `PRECACHE_URLS`, `CACHE_VERSION`; `scripts/check-versions.mjs` | `docs/entwicklung.md` „Versionen und Cache-Busting“ |

### 2.2 Ziel & Abgrenzung

Ziel: Frontend-Code wandert **schrittweise** aus `script.js`, `mobile*.html` und `public/*.js` in
ES-Module unter `src/frontend/` (bzw. `modules/<name>/frontend/`), gebaut mit Vite. Jeder Schritt ist
einzeln auslieferbar, das Laufzeitverhalten bleibt gleich, das PHP-Backend bleibt unverändert.

Leitlinie („Strangler“): Ein Bereich wird umgezogen, **wenn er ohnehin fachlich geändert wird** oder als
eigener, freigegebener Schritt dieses APs – nie als Nebenbei-Umbau in einem fremden AP.

Nicht Teil:
- Komplettumstellung in einem Schritt; Wechsel auf ein UI-Framework (Vue/React) ohne eigene Freigabe.
- Fachliche Änderungen, Backend, Datenbank.
- Zusammenführen von Desktop und Mobil zu einer Oberfläche.

### 2.3 Zielarchitektur

- **Sprache:** reines JavaScript als ES-Module mit JSDoc-Typen (kein Build-Schritt außer Vite). TypeScript nur
  nach Freigabe (offene Frage 1).
- **Ablage:** `src/frontend/shared/` (gemeinsame Helfer Desktop + Mobil), `src/frontend/desktop/<bereich>/`,
  `src/frontend/mobile/<bereich>/`, Modul-Frontends in `modules/<name>/frontend/`.
- **Brücke zum Altcode:** Module exportieren benannt; solange HTML `onclick="foo()"` nutzt, hängt ein
  Entry die benötigten Funktionen explizit an `window` (eine Liste je Entry, kein `Object.assign(window, alles)`).
  Neuer Code nutzt `addEventListener`/Delegation statt `onclick`-Attributen.
- **Zustand:** gemeinsamer Store (`src/frontend/core/store.js`) wird schrittweise zur Quelle; bis dahin bleiben
  `appData`, `appDataRev`, `appDataBaseline` in `script.js` führend (E-085 gilt unverändert).
- **Laden:** je Seite ein Entry (`desktop`, `mobile`, `mobile-light`), Feature-Code per dynamischem `import()`.
- **Cache-Busting:** für Vite-Bundles künftig Hash-Dateinamen + `manifest.json` (Stufe V1); `?v=` bleibt nur für
  noch nicht umgezogene Altdateien.

### 2.4 Stufen

| Stufe | Inhalt | Aufwand | Risiko |
|---|---|---|---|
| **V0 – Fundament** | Altlasten klären (`.vue`/`.ts`/Vitest-Specs entfernen oder lauffähig machen, offene Frage 2); `npm run build` wird Pflichtteil von `test:js`-Vorlauf und Klicktests (bei `make clicktest` bereits so); Test, dass jede in HTML/`sw.js` referenzierte `dist/`-Datei nach dem Build existiert; Bundle-Größen-Budget im Build ausgeben | S | gering |
| **V1 – Ladeweg** | Vite-Bundles mit Hash-Namen; `sw.js` precacht `dist/` über das Vite-`manifest.json` (Liste beim Build erzeugt); `check-versions` prüft Vite-Bundles über das Manifest statt `?v=`; `dist/core.js` lädt auch in `mobile.html`/`mobile_light.html` | M | mittel (Service Worker, Offline) |
| **V2 – Abgegrenzte Bereiche** | Zuerst eigenständige `public/*.js` (`select-filter`, `positionen-verschieben`, `datei-anzeige`, `datei-teilen`, `pdf-umbruch`, `angebote`, `angebot-kalkulation`, …), danach Hilfsfunktionen aus `script.js` (`esc`, `fmt`, Datumsfunktionen), Aufmaß, Termine, Dashboard | M | gering–mittel |
| **V3 – Mobil** | Inline-Script aus `mobile_light.html`, dann `mobile.html` in Module; gemeinsame Helfer (≥ 40 gleichnamige Funktionen) nach `src/frontend/shared/` | M–L | mittel (Offline-Queues, Feldgeräte) |
| **V4 – Kern Desktop** | Projekte/Kalkulation, Zeiterfassung, Speichern/Konflikt/Auto-Merge, Offline-Sync, Lexware | L | hoch |
| **V5 – Abschluss** | `script.js`/`script.min.js`/Terser entfallen; Service Worker per `vite-plugin-pwa` (`strategies: 'injectManifest'`, `registerType: 'autoUpdate'`) mit Workbox-Precache; Offline-Queues auf eine gemeinsame Queue (IndexedDB, ggf. Workbox Background Sync) mit Erhalt der Konfliktlogik (`baseRev`, `baseZeitRev`, 409-Merge); Offline-/Sync-Status-Banner auf allen Seiten | M | mittel–hoch |

Jede Stufe bzw. jeder Bereich innerhalb einer Stufe ist ein eigener Commit (bei V2–V4 ein eigenes AP je
Bereich mit Verweis auf dieses AP).

### 2.4a Erster Anwendungsfall: Mail-Integration (geplant Januar 2027)

Die Mail-Integration ist der erste neue Frontend-Bereich nach dieser Leitlinie (Vorgabe Nutzer 2026-12-21).
Ihr AP enthält einen Abschnitt „Frontend nach Vite-Leitlinie“ mit:

- **Neuer Code nur als ES-Modul:** `src/frontend/modules/mail/` (bzw. `modules/mail/frontend/`, falls die
  Integration ein eigenes Modul mit `module.json` wird), eigener Entry in `vite.config.js`, Laden per
  dynamischem `import()` aus `script.js`; keine neuen Funktionen in `script.js`/`mobile.html`. Die Brücke zu
  bestehenden `onclick`-Aufrufen läuft nur über eine explizite `window`-Liste.
- **Berührte Altstellen umziehen:** Die vorhandenen Mail-Dialoge im Frontend (Versand von Rechnung, Angebot,
  VDE, DIN 1090, Wissen, Stundenauswertung; Fundstellen per grep `send_rechnung|send_angebot|send_vde|send_din1090`)
  wandern in dasselbe Modul, wenn die Integration sie ändert. Andernfalls begründet das AP, warum sie bleiben.
- **V0 als Vorbedingung:** Klärung der Altlasten (offene Frage 2) und der Test „referenzierte `dist/`-Dateien
  existieren“ werden im Mail-AP mit erledigt, falls V0 bis dahin nicht umgesetzt ist.
- **Mobil:** Braucht die Integration Funktionen in `mobile.html`, kommt der gemeinsame Teil nach
  `src/frontend/shared/` und wird dort per `<script type="module">` geladen. Dazu gehört der Ladeweg aus V1
  für Mobil; Offline-Fähigkeit gilt nur, wenn `sw.js` das Bundle precacht (2.5 Nr. 6).
- **Tests nach 2.5:**
  - Modul-Logik (Adressprüfung, Vorlagen/Platzhalter, Anhangsliste) als `tests/js/mail-*.test.mjs` per
    `import`, Fälle als Daten.
  - Backend wie gewohnt PHPUnit SQLite + PostgreSQL. SMTP/IMAP nur über einen injizierbaren Fake-Transport,
    nie echte Postfächer und keine echten Adressen in Fixtures (E-034, E-037).
  - Neuer Klicktest `tests/e2e/mail.spec.mjs` plus Kapitel in `anleitung-abdeckung.json`, gegen frischen
    Build in allen 9 Projekten.
- **Anleitung:** neues Kapitel in `public/bedienungsanleitung.html` (E-081).

### 2.5 Tests – Regeln für jeden Umzugsschritt

1. **Vorher charakterisieren:** Bevor ein Bereich umzieht, muss sein Verhalten abgedeckt sein:
   - Logik ohne DOM: `node:test` in `tests/js/` (keine neuen Pakete, E-036/E-037), Fälle als Daten.
   - Bedienung: die Klicktests des Kapitels (`tests/e2e/<kapitel>.spec.mjs`, Zuordnung über
     `anleitung-abdeckung.json`). Fehlt Abdeckung, zuerst Test ergänzen, dann umziehen.
2. **Gleiche Tests vorher und nachher grün** – Tests werden beim Umzug nicht abgeschwächt. Statische Tests,
   die heute Quelltext aus `public/*.js`, `public/sw.js` oder `index.html` lesen, werden auf die neue Quelle
   (`src/frontend/…` bzw. das gebaute Bundle) umgestellt; jede Umstellung mit Begründung in diesem bzw. dem
   Bereichs-AP (E-090).
3. **Unit-Tests direkt gegen die Module:** ES-Module unter `src/frontend/` werden in `tests/js/*.test.mjs` per
   `import` geprüft (kein `node:vm`-Laden mehr nötig). DOM-abhängige Teile prüfen die Klicktests.
4. **Gebautes Ergebnis testen:** Klicktests laufen immer gegen den frischen Vite-Build (`make clicktest` /
   `scripts/clicktest.ps1` bauen vorher). Zusätzlich prüft ein `tests/js`-Test, dass alle referenzierten
   `dist/`-Dateien existieren.
5. **Umfang je Schritt:** `npm run test:js`, `npm run build`, `node scripts/check-versions.mjs --strict`,
   Klicktests des betroffenen Kapitels in allen 9 Projekten; am Stufenende der volle Klicktest-Lauf
   (alle Kapitel, Anleitungs-Abdeckung grün). PHPUnit nur, wenn API-Verträge berührt werden (sollen sie nicht).
   Klicktests laufen weiterhin nur auf ausdrückliche Aufforderung (AGENTS.md) – die Freigabe eines
   Umzugsschritts gilt als diese Aufforderung für die genannten Kapitel.
6. **Offline/Service Worker:** Schritte, die Ladeweg, `sw.js` oder Offline-Queues berühren (V1, V3, V5),
   brauchen zusätzlich `tests/js/service-worker.test.mjs` grün und einen Offline-Klicktest
   (`context.setOffline(true)`, Speichern, wieder online, Daten auf dem Server) je betroffener Seite.
7. **Altversionen:** Clients der Vorversion laufen weiter (keine API-Änderung); nach einem Update wird kein
   veraltetes Bundle aus dem Cache geladen (Test in V1).

### 2.6 Betroffene Dateien (über alle Stufen)

`vite.config.js`, `package.json`, `src/frontend/**`, `modules/*/frontend/**`, `public/script.js`,
`public/mobile.html`, `public/mobile_light.html`, `public/index.html`, `public/*.js`, `public/sw.js`,
`scripts/check-versions.mjs`, `tests/js/**`, `tests/e2e/**`, `Makefile`, `scripts/clicktest.ps1`,
`Dockerfile.app`, `.github/workflows/ci.yml`, `docs/entwicklung.md`, `.github/instructions/frontend.instructions.md`.

### 2.7 Risiken

| Risiko | Gegenmaßnahme |
|---|---|
| Reihenfolge/globale Abhängigkeiten brechen beim Herauslösen | Brücke über explizite `window`-Liste, Kapitel-Klicktests vor/nach |
| Feldgeräte offline mit altem Bundle | V1 zuerst: Hash-Namen + Precache aus Vite-Manifest, Offline-Klicktest |
| Doppelte Logik während der Übergangszeit | Altfunktion beim Umzug sofort durch Aufruf des Moduls ersetzen, nie parallel pflegen |
| Build fehlt lokal/in Tests → Seite ohne Funktion | Test „referenzierte `dist/`-Dateien existieren“, Klicktests bauen immer vorher |
| Konfliktlogik geht beim Queue-Umbau verloren (V5) | Bestehende Tests zu `baseRev`/`baseZeitRev`/409-Merge bleiben Pflicht; Replays nie ohne Revision |

### 2.8 Berücksichtigte Erkenntnisse

E-036/E-037 (Tests als Daten, keine neuen Pakete), E-040 (`publicDir: false`), E-085 (Revisionen),
E-090 (Tests nur mit Begründung ändern), E-106/E-107 (Service Worker), E-108 (Dialoge), E-109 (diese Leitlinie).

### 2.9 Abnahmekriterien (je Umzugsschritt)

1. Umgezogener Code liegt als ES-Modul unter `src/frontend/…`/`modules/<name>/frontend/`; die alte Stelle ist entfernt.
2. `npm run build`, `npm run test:js`, `node scripts/check-versions.mjs --strict` grün.
3. Klicktests der betroffenen Kapitel in allen 9 Projekten grün; Anleitungs-Abdeckung (`anleitung.spec.mjs`) grün.
4. Keine Konsolenfehler, kein `#jsErrorBanner`, Offline-Neuladen funktioniert.
5. CHANGELOG nennt den Umzug unter „Geändert“ (ohne sichtbare Änderung für Nutzer).

### 2.10 Offene Fragen an den Nutzer

1. **TypeScript:** reines JS mit JSDoc (Vorschlag) oder TypeScript (`typescript` als devDependency, `tsc --noEmit` in der CI)?
2. **Altlasten:** `.vue`/`.ts`-Dateien und Vitest-Specs unter `src/frontend/` entfernen (Vorschlag; Git-Historie bleibt) oder mit `vue`/`vitest` lauffähig machen?
3. **Start:** V0 + V1 als nächstes eigenes AP, oder zusammen mit der Mail-Integration im Januar 2027 (Vorschlag, siehe 2.4a)?

**Freigabe G1:** ☐ durch Nutzer am … (Leitlinie 2.2 und Testregeln 2.5 gelten auf Wunsch des Nutzers bereits ab 2026-12-21)

## 3. Umsetzung

## 4. Tests

| Abnahmekriterium | Test (Datei::Methode) | SQLite | PostgreSQL | JS |
|---|---|---|---|---|

## 5. Review

## 6. Lernpunkte

> **Bezug Fahrplan (2026-12-21):** AP-09 (Legacy/Vite konsolidieren), AP-10 (PDF/Excel/pdf.js lazy laden) und AP-22 (Barrierefreiheit) aus `AP-20261225-januar-roadmap-und-email.md` werden als Stufen dieses APs umgesetzt, nicht parallel.
