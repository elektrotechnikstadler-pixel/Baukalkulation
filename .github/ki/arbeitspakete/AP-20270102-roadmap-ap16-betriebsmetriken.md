# AP-20270102-roadmap-ap16-betriebsmetriken: Externe Betriebsmetriken und Monitoring-Export (Fahrplan AP-16)

| Feld | Wert |
|---|---|
| Status | abgeschlossen (SQLite + PostgreSQL 17 Gesamtlauf und CI grün) |
| Typ | Betrieb / Backend |
| Testläufe rot | 2 |
| Review-Runden | 1 (Befund: 5xx-Zähler bei offener Transaktion – behoben) |
| Commit | 93d32b3 (+ Korrektur-Commit) |

## 1. Auftrag und Auswahl

> Nutzer (2027-01-02): nächstes offenes Arbeitspaket der Roadmap umsetzen; AP-15 ist erledigt, AP-16 „Externe
> Betriebsmetriken und Monitoring-Export“ folgt (Welle W6, keine Abhängigkeit). Vorab: `Migrator::manager()` prüfen.

Vorab-Prüfung AP-15: `Migrator::manager()` setzt `schema` nur bei gesetztem `$pgSchema` (nur Wiederherstellungs-Probe);
Live-Migrationen bleiben bei Phinx-Standard `public`. Kein Fehler im Code; Test `tests/Unit/MigratorSchemaTest.php`
hält das fest (PDO-Stub mit Treiber `pgsql`).

## 2. Umsetzung

| Schritt (AP-16) | Umsetzung |
|---|---|
| 1 Endpunkt | `?action=metrics` (`MetrikActions`, Route `oeffentlich`): nur GET, Bearer-Token aus `BK_METRICS_TOKEN` (≥ 32 Zeichen, `hash_equals`); ohne Token 404 und keine Erfassung; falsch 401 + `WWW-Authenticate`; kein `session_start()` für diese Aktion |
| 2 Laufzeit/Status je Gruppe | `MetrikErfassung::anfrageBeobachten()` in `api.php`; Gruppe über `Dispatcher::gruppe()` (feste Menge aus den Routen-Klassen, `modul`, `system`, `unbekannt`), Statusklasse `2xx…`, Histogramm (50 ms … 10 s) |
| 3 Anmeldungen | `AuthActions::login`: `erfolg`, `fehlschlag`, `konto_gesperrt`, `ip_begrenzt`, `sperre_ausgeloest`; aktive Sitzungen = Sitzungsdateien mit Änderung in 15 min (nur Dateihandler) |
| 4 DB/Jobs/Queue | DB-Größe (SQLite-Datei / `pg_database_size`), offene Migrationen, `pg_stat_activity` (PostgreSQL), langsame Abfragen (Statement-Klassen messen `execute()`, Schwelle `BK_METRIK_LANGSAM_MS`, Standard 500), je Job Letzter Lauf/Erfolg/Störung/Dauer/Läufe je Status, Hintergrundaufträge je Status und Alter des ältesten wartenden |
| 5 System | Festplatte frei/gesamt, Datenverzeichnis-Größe (stündlich zwischengespeichert), Backupalter |
| 6 Beispiele | `docs/monitoring/` (Prometheus, Alarmregeln, Grafana-Dashboard), `docs/installation.md` |

Speicherung: Migration `20270102000000_create_metrik_tabellen` (`metrik_zaehler`, `metrik_zwischenwerte`), serverlokal
(`Importer::SKIP_TABLES`); Schreiben gesammelt im Shutdown in einer Transaktion (`ON CONFLICT … excluded`, SQLite + PostgreSQL),
Fehler nur im Log. Langzeitverlauf speichert Prometheus.

Sicherheit/Datenschutz: Metriknamen und Label-Werte nur aus festen Mengen bzw. bereinigt (`[A-Za-z0-9_.-]`); keine
Benutzernamen, Kundendaten, Secrets, Pfade. Test prüft das gegen Datenverzeichnis, Benutzername, Passwort, Token.

## 3. Tests

- `tests/Api/MetrikenTest.php`: 401/405, Textformat und Pflichtserien, keine Pfade/Benutzerdaten, Zähler für Anmeldung und
  Gruppe (+1 nach Fehlversuch/Erfolg), Histogramm-Konsistenz, Jobs/Warteschlange.
- `tests/Unit/MetrikenTest.php`: Gruppenzuordnung, Klassengrenzen, Token-Regeln, Zähler summieren, Zwischenwert-Cache.
- `tests/Unit/ApiRoutenTest.php`: `metrics` in der Liste öffentlicher Routen (Handler prüft Token).
- `tests/Unit/MigratorSchemaTest.php` (Vorab-Prüfung).
- `TestServer` setzt `BK_METRICS_TOKEN`, damit die ganze API-Suite mit aktiver Erfassung läuft.

## 4. Offen

- Gesamtläufe SQLite und PostgreSQL liefen im Docker-Container grün (bis auf `NasAbgleichTest::…DataDirVorfahr…`, das im
  Container auch ohne AP-16 rot ist); CI auf `93d32b3` grün.
- Backup-Fixture nicht neu erzeugt (`tests/bin/build-backup-fixture.php` braucht Sodium); neue Tabellen sind serverlokal
  und werden vom Import übersprungen.
- Kein eigenes Admin-Formular für das Token (nur `.env`); Brute-Force-Schutz beruht auf ≥ 32 Zeichen Token.
