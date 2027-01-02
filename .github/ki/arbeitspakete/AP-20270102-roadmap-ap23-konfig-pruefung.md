# AP-20270102-roadmap-ap23-konfig-pruefung: Konfiguration am Start vollständig validieren (Fahrplan AP-23)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Betrieb / Backend |
| Testläufe rot | 0 |
| Review-Runden | 0 |
| Commit | `0442f3f` |

## 1. Auftrag

> Nutzer (2027-01-02), Plan „Wichtig und sinnvoll“: „AP-23 Konfiguration beim Start prüfen – Fehler zeigen sich sofort
> statt im Betrieb“, dazu „AP-14 README-Badge – Kleinigkeit, schnell erledigt“; freigegeben mit „Ja, AP-23 + Badge
> starten, danach AP-18, AP-19“.

## 2. Ist-Abgleich

- 34 Umgebungsvariablen werden verstreut per `getenv()` gelesen (`src/`, `modules/`, Cron-Skripte); ungültige Zahlen
  fallen still auf den Standard zurück, `BK_SECRET_KEY`/`BK_SYSTEMADMIN_PASSWORD`/`BK_DB_PASSWORD_FILE` scheitern
  erst bei der ersten Nutzung (verschlüsselte Einstellung, Erstanmeldung, DB-Verbindung).
- Keine zentrale Liste; `.env.example` nennt nur einen Teil, `docs/installation.md` einzelne Variablen.
- README-Badge: `OWNER/REPO`.

## 3. Umsetzung

| Schritt (AP-23) | Umsetzung |
|---|---|
| 1 Pflicht/Typen/Abhängigkeiten | `App\Services\KonfigPruefung::VARIABLEN` (Typ, Bereich, Auswahl, Mindestlänge); Abhängigkeiten: `pgsql` → Passwort oder Passwortdatei, Host/Name/Benutzer |
| 2 Secret-Dateien, Treiber, Pfade | Passwortdatei lesbar (Fehler) und nicht für alle lesbar (Warnung); `secret.key` ohne `BK_SECRET_KEY` nicht für alle lesbar; PDO-Treiber, `sodium`, `mbstring` geladen; Datenverzeichnis beschreibbar/anlegbar |
| 3 Startmeldung | `bin/console config:check` (`--json`), Exit 1 bei Fehlern; `docker-entrypoint.sh` ruft es vor `db:migrate` auf (`set -e` → Start endet mit Meldung) |
| 4 Variablen-Doku | `docs/konfiguration.md` (Standard, Pflicht, Prüfung, Sicherheitswirkung; App + Compose/Updater), MkDocs-Navigation, Verweise in README und `docs/installation.md`, Bedienungsanleitung Kap. 16 |
| AP-14 Schritt 1 | README-Badge auf `elektrotechnikstadler-pixel/Baukalkulation` |

Einstufung (Abwärtskompatibilität): **Fehler** nur, wo die App ohnehin scheitern würde; still ignorierte Werte bleiben
**Warnung**, damit bestehende Instanzen nach dem Update weiter starten. Meldungen enthalten nie Werte.

## 4. Tests

- `tests/Unit/KonfigPruefungTest.php`: Fallliste (21 Konfigurationen → erwartete Befunde), keine Werte in Meldungen,
  Dateirechte (Passwortdatei, `secret.key`), Datenverzeichnis, fehlende Erweiterung, **Wächter**: jede per
  `getenv('BK_…'|'APP_…')` gelesene Variable steht in `VARIABLEN`; alle Variablen aus `VARIABLEN`, `.env.example` und
  `docker-compose*.yml` stehen in `docs/konfiguration.md`.
- Handprobe im Container mit allen Erweiterungen: Standardumgebung → Exit 0; `pgsql` ohne Angaben → nur Warnungen.

## 5. Offen

- Keine Anzeige der Warnungen in der Web-Oberfläche (nur Container-Log und CLI); denkbar als Systemhinweis.
- Installationen ohne Docker rufen `config:check` nicht automatisch auf (Doku nennt den Befehl).
