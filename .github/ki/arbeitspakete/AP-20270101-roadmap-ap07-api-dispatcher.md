# AP-20270101-roadmap-ap07-api-dispatcher: API-Dispatcher in Fachgruppen aufteilen (Fahrplan AP-07)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Struktur / Backend |
| Testläufe rot | 0 (Klassifizierung vorab korrigiert: 7 Routen prüfen erst `requireAuth`, später Rolle) |
| Review-Runden | 1 |
| Commit | – |

## 1. Auftrag

> Nutzer (2027-01-01): „Ap07 umfang und aufwand?“ → „07 umsetzen“ – Fahrplan **AP-07** (Welle W4, vorgezogen;
> Abhängigkeit AP-05 erfüllt): Routing-Tabelle und Dispatcher aus `public/api.php` in wartbare Komponenten
> trennen, gemeinsame Berechtigungsprüfung je Ressource, Aktionsnamen als Kompatibilitätsebene.

Konfliktpunkt K7: Modul-Dispatch (`ModuleLoader`, `module`, `list_modules`) bleibt unverändert in `api.php`.

## 2. Umsetzung

- `App\Api\Route`: Handler-Klasse, Methode, Zugriffsstufe (`oeffentlich`, `angemeldet`, `mitarbeiter`,
  `leitung` = admin/master, `admin`); `zugriffPruefen()` nutzt `Auth::requireAuth`/`requireRole`.
- `App\Api\RoutenGruppe` + 15 Gruppen in `src/Api/Routen/` (Auth, Benutzer, Daten, System, E-Mail, Baustellen,
  Zeiterfassung, Planung, Stammdaten, Dateien, Einstellungen, Katalog, Hintergrund, Export, OCI).
- `App\Api\Dispatcher`: führt Gruppen zusammen (doppelte Aktion → Fehler), unbekannte Aktion 400 wie bisher,
  `ApiAudit::beobachten` vor der Zugriffsprüfung (abgewiesene Aufrufe bleiben im Audit, AP-05), dann Handler.
- `public/api.php` 478 → 234 Zeilen: nur noch Start (Sitzung, DB, CSRF, Wartung, Passwortwechsel-Sperre,
  `features`, Modul-Weg) und `Dispatcher::ausfuehren()`.
- Handler-Prüfungen bleiben unverändert (doppelte Absicherung; feinere Rechte, POST-Pflicht im Handler).

Zugriffsstufen wurden per Reflection aus der **ersten** Prüfung jeder Handler-Methode abgeleitet
(87 angemeldet, 50 admin, 44 leitung, 2 mitarbeiter, 9 öffentlich). Fallstrick: 7 Methoden prüfen zuerst
`requireAuth` und erst in einem Zweig die Rolle – sie sind `angemeldet`, nicht `leitung`.

## 3. Tests

- `tests/Api/RoutenZugriffTest.php`: jede geschützte Route ohne Anmeldung → 401, Admin-Routen als Meister → 403,
  Admin-/Leitungs-Routen als Mitarbeiter → 403, unbekannte Aktion → 400.
  **Vorher/Nachher:** zuerst mit abgeschalteter zentraler Prüfung (nur Handler) grün, dann mit zentraler Prüfung.
- `tests/Unit/ApiRoutenTest.php`: jede Route zeigt auf eine öffentliche Methode; Liste der öffentlichen Routen
  fest; `api.php` enthält keine Handler-Tabelle mehr.
- `PostPflichtTest`, `EndpunktInventarTest` lesen die Routen aus `Dispatcher::routen()`.

## 4. Offen

- POST-Pflicht bleibt im Handler (zentral würde die Statusreihenfolge 401 → 403 → 405 bei Routen mit
  Objekt-/Rechteprüfung vor `requirePost` ändern).
- AP-08 (große Handler-Klassen aufteilen) baut auf den Gruppen auf.
