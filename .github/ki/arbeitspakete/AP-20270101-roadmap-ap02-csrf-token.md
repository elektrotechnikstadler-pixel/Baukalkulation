# AP-20270101-roadmap-ap02-csrf-token: CSRF-Schutz mit serverseitigem Token ergänzen (Fahrplan AP-02)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Sicherheit |
| Testläufe rot | 1 |
| Review-Runden | 1 |
| Commit | – |

## 1. Auftrag

> Nutzer (2027-01-01): „CI Problem fixen, dann weiter mit AP02, gerne mehrere AP nacheinander erledigen vor
> Gesamtlauf“ – zweiter Punkt der Welle W0 aus `AP-20261225-januar-roadmap-und-email`, Fahrplan **AP-02** (Anhang A):
> den bisher nur auf Origin- und SameSite-Prüfung beruhenden Schutz durch ein aktives CSRF-Token ergänzen.

Abhängigkeiten laut Fahrplan: keine. Konfliktpunkt K3: `oauth_callback` (E-Mail-Modul) kommt später auf die
Ausnahmeliste.

## 2. Plan

### 2.1 Ist-Abgleich (2027-01-01)

| Punkt Fahrplan | Ist | Bewertung |
|---|---|---|
| 1 Token je Session | keins; Session-Cookie `HttpOnly`, `SameSite=Lax`; `api.php`/`din1090_api.php` prüfen `Origin` nur, **wenn** vorhanden (private Netze untereinander erlaubt) | fehlt |
| 2 zentrale Prüfung aller POSTs | nur Origin; `session_write_close()` für alle Aktionen außer `check/setup/login/logout` früh in `api.php` | fehlt |
| 3 Login als Ausnahme | – | – |
| 4 Webhooks kennzeichnen | `oci_hook` (Lieferanten-Rückgabe per Browser-POST, Nonce in `?t=`) | Ausnahme mit Begründung, Härtung AP-03 |
| 5 Aufrufer umstellen | `fetch` in `script.js` (285×), `mobile.html` (72×), `mobile_light.html` (12×), `login.html` (4×), Module unter `public/modules/*`, `src/frontend/core/api.js`; kein XHR/`sendBeacon`; **ein** Formular-POST (`script.js::downloadAuditLog`, im Review gefunden) | fetch automatisch; Formular → fetch |
| Logout | `POST` in `script.js`/`mobile.html`, **GET** in `mobile_light.html`; Handler ohne `requirePost` (`PostPflichtTest::GET_AUSNAHME`) | per GET von fremden Seiten auslösbar |
| Offline | `sw.js` leitet Anfragen unverändert weiter; Warteschlange `mobile.html` spielt über `fetch` der Seite ab | Token kommt beim Abspielen aus dem aktuellen Cookie |

### 2.2 Ziel & Abgrenzung

- Neu `src/Services/CsrfSchutz.php` (Synchronizer-Token): `bin2hex(random_bytes(32))` in `$_SESSION['csrf_token']`,
  erzeugt beim ersten Bedarf, **erneuert bei Anmeldung und Ersteinrichtung**, gelöscht beim Abmelden.
- Übergabe an den Browser über das lesbare Cookie `bk_csrf` (`SameSite=Strict`, `Secure` wie die Session); der
  Server setzt es bei jeder Antwort neu, wenn es fehlt oder abweicht (auch bestehende Sessions vor dem Update).
- Prüfung in `api.php` und `din1090_api.php` nach Sessionstart/Inaktivitätsprüfung und **vor**
  `session_write_close()`: angemeldet + Methode nicht `GET/HEAD/OPTIONS` → Kopfzeile `X-CSRF-Token` muss per
  `hash_equals` dem Session-Token entsprechen (nicht dem Cookie). Sonst 403
  `{error: 'Sicherheitstoken fehlt oder ist abgelaufen – bitte die Seite neu laden.', csrf: true}` und `[CSRF]` im
  PHP-Fehlerlog. Nicht angemeldet → die Handler antworten wie bisher (401).
- Ausnahmen (`CsrfSchutz::AUSNAHMEN`, kommentiert): `login`, `setup` (noch keine Session; Origin-Prüfung bleibt),
  `oci_hook` (Webhook, Einmal-Nonce; AP-03). `oauth_callback` folgt mit dem E-Mail-Modul (K3).
- `logout` nur noch per POST (`Auth::requirePost`), damit geschützt; `mobile_light.html` auf POST umgestellt.
- Origin-Prüfung bleibt unverändert als erste Stufe.
- Übergangsschalter `BK_CSRF_PRUEFUNG=melden` (nur protokollieren) für ältere Geräte/Skripte.
- Nicht Teil: Härtung Webhooks/Secrets (AP-03), Upload-Prüfung (AP-04).

### 2.3 Frontend nach Vite-Leitlinie

`public/csrf.js` ist bewusst ein **klassisches Skript**, als erstes im `<head>` von `index.html`, `mobile.html`,
`mobile_light.html`, `login.html`: `window.fetch` muss gepatcht sein, bevor Inline- und klassische Skripte ihre
ersten Anfragen senden. Ein ES-Modul unter `src/frontend/shared/` läuft verzögert (`defer`) und käme zu spät; der
Vite-Ladepfad für alle Seiten (V1) existiert noch nicht. Umzug nach `src/frontend/shared` mit V1/V3
(`AP-20261221-vite-umstieg`). Die reinen Hilfsfunktionen (`tokenAusCookie`, `braucheToken`, `mitToken`) liegen unter
`window.bkCsrf` und sind per `node:vm` getestet. `sw.js`: Precache + `CACHE_VERSION` v307.

### 2.4 Berücksichtigte Erkenntnisse

E-015 (nur POST), E-088 (API additiv/alte Clients → Schalter `melden`, Cookie wird nachgeliefert), E-090/E-092
(Tests dauerhaft), E-109 (Vite-Leitlinie, Begründung oben), E-110 (eigenes Teil-AP).

### 2.5 Risiken

| Risiko | Gegenmaßnahme |
|---|---|
| Nach dem Update noch geöffnete alte Seiten (PWA-Cache) senden kein Token → Speichern scheitert | klare Meldung „bitte die Seite neu laden“, `CACHE_VERSION` erhöht, CHANGELOG-Hinweis, Schalter `melden` |
| Token ändert sich bei erneuter Anmeldung in anderem Tab | `csrf.js` wiederholt bei 403 `csrf` einmal mit dem neuen Cookie-Token |
| Eigene Skripte/Integrationen gegen `api.php` | Doku (`docs/installation.md`): Token aus Cookie `bk_csrf` senden; Schalter `melden` |
| Token an fremde Server | `csrf.js` ergänzt nur gleiche Herkunft und nur `api.php`/`din1090_api.php` |

### 2.6 Abnahmekriterien

1. Ohne oder mit falschem Token werden schreibende Anfragen angemeldeter Nutzer mit 403 abgelehnt (inkl. Module und `din1090_api.php`).
2. Logout und Passwortwechsel sind geschützt; Logout nur per POST.
3. Anmeldung/Ersteinrichtung funktionieren ohne Token; das Token wird dabei erneuert; ein Token einer anderen Session gilt nicht.
4. Bestehende Browser-Interaktionen funktionieren weiter (Desktop, Mobil, Mobile Light, Login inkl. Pflicht-Passwortwechsel).
5. Bestehende Sessions ohne Cookie erhalten das Token beim nächsten Aufruf.

**Freigabe G1:** ☑ durch Nutzer am 2027-01-01 („weiter mit AP02“); Ausnahmen, Cookie-Transport und Schalter
`BK_CSRF_PRUEFUNG` wie in 2.2 als Annahme des Leitstands (Autopilot).

## 3. Umsetzung

- `src/Services/CsrfSchutz.php` (neu); Aufruf `CsrfSchutz::durchsetzen()` in `public/api.php` (nach
  Inaktivitätsprüfung) und `public/din1090_api.php`.
- `src/Handlers/AuthActions.php`: Token erneuern bei `login`/`setup`, `logout` nur POST und Cookie löschen.
- `public/csrf.js` (neu), eingebunden in 4 Seiten; `public/mobile_light.html` Logout per POST; `public/sw.js`.
- `public/script.js::downloadAuditLog`: `fetch` + Blob statt verstecktem Formular (Formulare können keine
  Kopfzeile senden); `npm run minify`, `script.min.js?v=286`.
- Tests-Hilfen: `tests/Support/ApiClient.php` sendet das Token automatisch (`csrfSenden`), `tests/e2e/fixtures.mjs`
  (`ApiSeeder`: mehrere Cookies, Token).
- Doku: `.env.example`, `docker-compose.yml`, `docs/installation.md`, `CHANGELOG.md`.

## 4. Tests

| Abnahmekriterium | Test (Datei::Methode) | SQLite | PostgreSQL | JS |
|---|---|---|---|---|
| 1 ohne/falsches Token 403 | `tests/Api/CsrfTest::testSchreibendeAnfrageOhneTokenIst403`, `::testFalschesTokenIst403`, `::testModulwegPrueftDasToken`, `::testDin1090ApiPhpPrueftDasTokenEbenfalls`; `tests/Unit/CsrfSchutzTest` (12 Fälle) | ✅ | ☐ Gesamtlauf | – |
| 2 Logout/Passwortwechsel | `CsrfTest::testAbmeldungNurPerPostMitToken`, `::testPasswortwechselNurMitToken`; `PostPflichtTest` (`logout` jetzt SCHREIBEND) | ✅ | ☐ | – |
| 3 Anmeldung, Erneuerung, fremde Session | `CsrfTest::testLesendeAnfragenUndAnmeldungBrauchenKeinToken`, `::testAnmeldungErneuertDasToken`, `::testCookieVonFremderSessionHilftNicht` | ✅ | ☐ | – |
| 4 Browser | `tests/js/csrf.test.mjs` (7), Klicktests `anmeldung`, `grundlagen`, `mobile` (3 Browser) grün | – | – | ✅ |
| 4 Audit-Log-Download (Formular → fetch) | `CsrfTest::testAuditLogDownloadPerPostMitToken`; Klicktest `verwaltung.spec::System-Protokoll als CSV herunterladen` (6 Projekte) | ✅ | ☐ | ✅ |
| 5 Cookie nachliefern | `CsrfTest::testFehlendesCookieWirdBeimNaechstenAufrufNachgeliefert` | ✅ | ☐ | – |

Rot (1): Klicktests Mobil/Mobile Light – **unabhängig von AP-02** (auch ohne Änderung rot): am Monatsanfang liegt
der Test-Werktag im eingeklappten Vormonat; Test klappt den Monat jetzt auf (eigener Commit, Lernprotokoll).

## 5. Review

Runde 1 (Code-Review-Agent): **Audit-Log-Download (`downloadAuditLog`) per Formular-POST** hätte nach AP-02 immer 403
erhalten (Formulare senden keine Kopfzeilen, `csrf.js` patcht nur `fetch`) → auf `fetch` + Blob umgestellt, API- und
Klicktest ergänzt, Endpunkt-Lücke `download_audit_log` geschlossen. Sonst keine Befunde (Umgehungen, Session-Reihenfolge,
Login-Passwortwechsel, Offline-Warteschlange, Service Worker, Module geprüft).

## 6. Lernpunkte

- Bei Einführung einer Kopfzeilen-Pflicht auch Formular-POSTs (`form.submit()`) suchen, nicht nur `fetch`/XHR.
- Neue Tests ohne Passwort-Literale in `'password' => '…'` (Gitleaks `generic-api-key`), `gitleaks detect` vor dem Push.
