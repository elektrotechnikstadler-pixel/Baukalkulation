# AP-20270102-roadmap-ap15-restore-proben: Automatisierte Restore-Proben für SQLite und PostgreSQL (Fahrplan AP-15)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Betrieb / Backend |
| Testläufe rot | 1 |
| Review-Runden | 1 |
| Commit | – |

## 1. Auftrag

> Nutzer (2027-01-02): „was enthält ap 15 und welcher umfang?“ → „bitte AP15 umsetzen.“ – Fahrplan **AP-15**
> (Welle W6, vorgezogen; keine Abhängigkeit): Sicherungen nicht nur erzeugen, sondern ihre Wiederherstellbarkeit
> regelmäßig nachweisen.

## 2. Umsetzung

Ausgangslage: `WiederherstellungsProbe` (T3, `AP-20261012-datensicherung-nas`) prüfte monatlich Archiv/Prüfsummen
und `PRAGMA integrity_check` einer Kopie der `database.sqlite`. Sicherungen enthalten auch bei PostgreSQL immer
eine SQLite-Datei (`BackupWriter`); „PostgreSQL-Restore“ heißt daher: Sicherung per `Importer` in PostgreSQL
einspielen.

| Schritt (AP-15) | Umsetzung |
|---|---|
| 1 echter, isolierter Import | `WiederherstellungsProbe::pruefe()` importiert die Sicherung mit `Importer` (Modus „ersetzen“) in eine leere Zieldatenbank (`WiederherstellungsZiel`), die vorher per `Migrator` + Modul-Migrationen angelegt wird |
| 2 PostgreSQL | Ziel = Treiber des Live-Betriebs. PostgreSQL: eigene Verbindung, temporäres Schema `bk_probe_<unixzeit>_<zufall>` (kein CREATEDB nötig), `search_path` nur auf dieses Schema; `citext` als Domäne über den Erweiterungstyp. Schema wird danach gelöscht, Reste älter als 1 Tag beim nächsten Lauf |
| 3 Vergleich | `WiederherstellungsVergleich`: Zeilen je übernommener Tabelle gegen die (wie beim Import angehobene) Sicherungskopie; `pauschalen`/Kataloge gegen `baukalkulation.json`; `baustellen` = JSON + archivierte; Zähler (SQLite `sqlite_sequence`, PostgreSQL Identity-Sequenz) größer als höchste ID; Benutzer (ID, Name, Passwort-Hash, Rolle, Sichtbarkeit, Sperre, Subunternehmer) per Fingerabdruck, `permissions_config`, mindestens ein aktiver Admin |
| 4 Bericht | Kennzahlen im Laufprotokoll (`ziel`, `tabellenGeprueft`, `zeilenGeprueft`, `sequenzenGeprueft`, `benutzerGeprueft`, `dauerMs`); Jobansicht zeigt Kurzbericht, „Probe jetzt starten“ ebenso |
| 5 job_status / Überwachung | neue Codes `PROBE_IMPORT_FEHLER`, `PROBE_ABWEICHUNG` mit festen Texten (Planer, `MeldungsZustellung`); Details (Tabellennamen, Zahlen, keine Inhalte) nur per `error_log` (E-014) |
| 6 PostgreSQL in CI | Die Probe-Tests laufen im CI-Job „Tests (PostgreSQL 15/17)“ gegen die echte Testdatenbank und prüfen dort `ziel = pgsql` und dass kein Probe-Schema zurückbleibt |

Nötige Nebenänderungen:
- `Migrator::migrate()` hat den optionalen Parameter `$pgSchema`, den nur die Probe setzt; Phinx bekommt dann
  `schema = <Probe-Schema>` – sonst prüfte es fest `public.schema_migrations` und hätte im Probe-Schema „alles
  migriert“ gesehen. Live-Migrationen übergeben nichts und bleiben unverändert bei `public` (Review: ein
  `current_schema()` hätte bei vorhandenem Schema namens wie der DB-Benutzer Live-Tabellen dorthin verlagert).
- Phinx setzt beim Anlegen der Migrationstabelle `search_path` auf `<schema>,"$user",public`;
  `WiederherstellungsZiel::migrieren()` setzt ihn danach wieder ausschließlich auf das Probe-Schema und prüft
  `current_schema()`.
- `Importer::uebernimmtTabelle()` (öffentlich, statisch) – gleiche Regel für Import und Vergleich.

## 3. Tests

- `tests/Api/SystemPlanerApiTest.php`: erfolgreiche Probe liefert Restore-Kennzahlen mit passendem Ziel (SQLite
  bzw. PostgreSQL) und hinterlässt kein Probe-Schema; Live-Datenbank bleibt unverändert (Kunde nach der Sicherung,
  Benutzer, Baustellen, Revision); Sicherung mit Schema-Stand aus der Zukunft (gültige Prüfsummen) →
  `PROBE_IMPORT_FEHLER` in Auftrag und `job_status`; bestehende Fälle `PROBE_KEINE_SICHERUNG`/`PROBE_DEFEKT`.
- `tests/Unit/WiederherstellungsVergleichTest.php`: identisch → keine Abweichung (serverlokale Tabellen zählen
  nicht); fehlende Zeilen, JSON-Tabelle, zu kleiner Zähler, geänderte Rolle, geänderte Rollenrechte werden
  gemeldet, ohne Inhaltsdaten; kein aktiver Admin wird gemeldet.
- `tests/js/wiederherstellungs-probe.test.mjs`: Kurzbericht und Laufzeile.
- Rot: 1 (Testdaten nutzten eine nicht vorhandene Spalte `kunden.name`).

## 4. Offen

- `data/email/` (Mail-Modul, K12/EM-F3/EM-F4) und hochgeladene Dateien sind nicht Teil der Tagessicherung und
  damit nicht Teil der Probe; bei Umsetzung des Mail-Moduls entscheiden.
- Der Bericht liegt im Laufprotokoll (90 Tage); ein eigener Monatsbericht per Mail ist nicht umgesetzt – Fehler
  melden sich wie bisher per Systemmeldung.
