# AP-20270102-roadmap-ap17-correlation-ids: Strukturierte Fehlerauswertung und Correlation-IDs (Fahrplan AP-17)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Backend / Logging |
| Testläufe rot | 3 (Maskierung eigener Auftrags-IDs, Test-Schema `NasJobTest`, JS-Extraktion) |
| Review-Runden | 0 |
| Commit | siehe `git log -- src/Services/Logeintrag.php` |

## 1. Auftrag

> Nutzer (2027-01-02): „nächstes AP?“ → Empfehlung AP-17 → „weiter wie vorgeschlagen“.

## 2. Ist-Abgleich

| Schritt | Vorher |
|---|---|
| 1 ID je API-Aufruf | erledigt mit AP-05 (`RequestKontext`, `X-Request-ID`, Proxy-ID übernommen) |
| 2 ID in Header/Logs/Audit/Jobstatus | Header, Fehlerlog (`[req …]`) und `audit_log.request_id` vorhanden; Hintergrundaufträge speichern die ID (AP-06), führen sie aber nicht im Kontext aus; `job_auftraege`/`job_laeufe`, Zeitplaner und Konsole ohne ID |
| 3 strukturierte Logs | Freitext per `error_log`, teils mit absoluten Pfaden |
| 4 keine Benutzerdaten/Secrets | nur `Fehlerausgabe::bereinigen` (Pfade) |
| 5 Export | keiner |

## 3. Umsetzung

| Schritt | Umsetzung |
|---|---|
| 1 | `RequestKontext::fortsetzen()` (gespeicherte ID weiterführen, sonst neue) und `mit()` (ID für einen Schritt, danach wiederhergestellt); Konsole (`Kernel::doRunCommand`) startet je Befehl eine ID |
| 2 | Migration `20270102000100`: `requestId` in `job_auftraege` und `job_laeufe`; `job_anfordern` speichert die ID, der Zeitplaner führt manuelle Sicherung/Probe und NAS unter der Auftrags-ID aus; `JobProtokoll::start` schreibt die aktuelle ID; `hintergrund:ausfuehren` setzt die Auftrags-ID; Audit übernimmt die ID automatisch; Überwachung zeigt „ID …“ je Lauf |
| 3 | `App\Services\Logeintrag` (`fehler/warnung/info/ausnahme`), Text `[quelle][req id] ereignis stufe=… k=v` oder JSON (`BK_LOG_FORMAT`); umgestellt: `Fehlerausgabe::protokollieren`, `Planer`, `NasJob`, `HintergrundAusfuehrenCommand` |
| 4 | Maskierung nach Feldnamen (Passwort, Token, Schlüssel, Cookie, Session, E-Mail, IBAN, Telefon) und im Freitext (Bearer, `key=wert`, URL-Zugangsdaten, E-Mail, IBAN, lange Zufallswerte); Kennungsfelder (`auftrag`, `lauf`, `id`) ausgenommen; Steuerzeichen entwertet, Länge begrenzt, Ort relativ |
| 5 | nur Doku: JSON-Zeilen über Docker-Logtreiber/Promtail nach Loki (`docs/installation.md`); kein eigener Exporter |

## 4. Tests

- `tests/Unit/LogeintragTest.php`: Text/JSON, Maskierung (Datenprovider), Log-Injektion, Ort relativ, `mit`/`fortsetzen`.
- `tests/Api/CorrelationIdTest.php`: `job_anfordern` → Zeitplaner → `job_laeufe.requestId` = Header-ID = Audit; Hintergrundauftrag läuft mit der Anfrage-ID; interner Fehler als strukturierte Logzeile ohne absoluten Pfad (SQLite + PostgreSQL).
- `tests/js/db-wartung.test.mjs`: Anzeige der ID im Laufprotokoll.
- Angepasst (Begründung: neue Spalte bzw. neue Hilfsfunktion): Test-Schema in `tests/Unit/NasJobTest.php`, Extraktion in `tests/js/wiederherstellungs-probe.test.mjs`.

## 5. Offen

- Weitere `error_log`-Stellen (Module, E-Mail, Lexware) schrittweise auf `Logeintrag` umstellen; `email_ki_protokoll` mit ID (K5).
- Kein aktiver Export (Sentry o. ä.); bei Bedarf eigenes AP.
