# AP-20270101-roadmap-ap05-request-fehler-audit: Fehlermodell, Request-ID, Audit, Header (Fahrplan AP-05)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Sicherheit / API |
| Testläufe rot | 1 (AuthTest verglich ganze Fehler-JSONs, Endpunkt-Inventar) |
| Review-Runden | 1 |
| Commit | – |

## 1. Auftrag

> Nutzer (2027-01-01): „Ap04 fertig? Dann ap05 umsetzen“ – Fahrplan **AP-05** (Anhang A, Welle W3; Abhängigkeit
> AP-02 erfüllt): HTTP-Status/JSON-Fehler vereinheitlichen, Request-Kontext mit Request-ID, keine Fehlerdetails in
> Produktionsantworten, zentrales Audit sensibler Aktionen, zentrale Sicherheits-/CSP-Header.

Konfliktpunkte: K5 (E-Mail-Fehlercodes übernehmen das Modell später, Anschlussaufgabe), K9 (neue Migration, kein
Eingriff in `LegacySchema`).

## 2. Plan

### 2.1 Ist-Abgleich (2027-01-01)

| Stelle | Ist | Bewertung |
|---|---|---|
| Fehlerform | überwiegend `{error}` mit Status; HiCAD-Import und Wochen-/Tagesprüfung `ok:false` mit 200 | uneinheitlich |
| Ausnahme-Texte | `getMessage()` beliebiger Throwables an den Client (Archiv leeren/reparieren, Sicherung, Wiederherstellung, HiCAD, SMTP-Test) | Leck (SQL, Pfade) |
| `trigger_backup_email` | Hinweis enthält `__DIR__` | Pfad-Leck |
| Globaler Handler | je Einstiegspunkt eigener Code, keine Korrelation | vereinheitlichen |
| Audit | HMAC-Kette, keine Zuordnung zur Anfrage; sensible Aktionen nur, wenn der Handler selbst protokolliert | Lücke bei 403 |
| Header | `.htaccess` (Apache) mit CSP; PHP nur nosniff/XFO/Referrer/HSTS | ohne Apache lückenhaft |

### 2.2 Umsetzung

- `App\Services\RequestKontext`: Request-ID (übernimmt gültige `X-Request-ID` eines Proxys, sonst 16 Hex-Zeichen),
  Aktion, Benutzer; Kopfzeile `X-Request-ID` in jeder Antwort.
- `jsonOut()`: Fehler (≥ 400 mit `error`) erhalten `requestId`; JSON mit `Content-Security-Policy: default-src 'none'`.
- `App\Services\Fehlerausgabe`: `oeffentlich($e, 'Ersatz')` – technische Ausnahmen (PDO, PHP-`Error`,
  `ErrorException`, JSON) → „Ersatz (Fehler-ID …)“, sonst Meldung ohne Pfade; loggt immer mit `[req <id>]`.
  `behandeln()` ist der gemeinsame Exception-Handler von `api.php` und `din1090_api.php`.
- `App\Services\SicherheitsHeader`: nosniff, XFO, Referrer-, Permissions-, Cross-Domain-Policy, HSTS – in PHP.
- Audit: Migration `20270101000100` (`audit_log.request_id` + Index); Hash-Kette bezieht die ID nur ein, wenn
  gesetzt (ältere Einträge prüfen unverändert); Text-Log `| req=…`; Audit-Download mit Spalte „Request-ID“.
- `App\Services\ApiAudit`: Liste sensibler Aktionen; schreibt am Anfrageende `api_aufruf` („Aktion → HTTP n (IP)“),
  wenn abgewiesen (≥ 400) oder ohne eigenen Audit-Eintrag des Handlers.
- Status: HiCAD-Import 404/422/500, Wochen-/Tagesprüfung 400; Leck-Stellen über `Fehlerausgabe::oeffentlich`.
- `.htaccess`-CSP um `object-src 'none'; base-uri 'self'` ergänzt. Keine globale strikte CSP/`form-action` in PHP,
  weil `api.php` auch HTML (OCI-Startformular zum Lieferanten) und Downloads ausliefert.

## 3. Tests

- `tests/Api/RequestFehlerAuditTest.php`: Request-ID in Kopfzeile und Fehler-JSON, Proxy-ID übernommen/ungültige
  verworfen, CSP/Header auf JSON, 400 statt 200 bei Prüfungen, abgewiesenes `delete_user` mit Request-ID im Audit,
  kein Doppel-Eintrag wenn der Handler protokolliert, Audit-CSV mit Request-ID, HMAC-Kette gültig.
- `tests/Unit/FehlerausgabeTest.php`: Ersatztext mit Fehler-ID, Pfade entfernt.
- Angepasst: `AuthTest` (Vergleich ohne `requestId`), `endpunkt-luecken.json` (3 Endpunkte jetzt getestet).

## 4. Offen

- K5: E-Mail-Aktionen auf Request-Kontext/Fehlerform umstellen (Anschlussaufgabe vor EM-Release B).
- Frontend zeigt `requestId` noch nicht gesondert an (steht bei technischen Fehlern bereits im Text als Fehler-ID).
