# AP-20270102-roadmap-ap19-db-wartung: Datenbankwartung automatisieren (Fahrplan AP-19)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Betrieb / Jobs |
| Testläufe rot | 1 (cs-fixer: fehlendes Komma) |
| Review-Runden | 0 |
| Commit | `4f3a966` |

## 1. Auftrag

> Nutzer (2027-01-02): „AP-19, automatische DB-Wartung. Sie passt zu AP-15 und ist für den Dauerbetrieb wichtig.“ –
> freigegeben mit „Ja, AP-23 + Badge starten, danach AP-18, AP-19“.

## 2. Ist-Abgleich

| Schritt | Vorher |
|---|---|
| 1 SQLite VACUUM/Integrität | nur `quick_check` in Sicherung und Probe; nie `VACUUM`, Datei wächst nach Löschungen |
| 2 PostgreSQL ANALYZE/Indizes | nur Autovacuum; keine Kennzahlen |
| 3 Migrationen gegen Backup/frische DB | abgedeckt: Wiederherstellungs-Probe (AP-15) importiert echte Sicherung mit Migration; CI migriert frische DB (SQLite + PostgreSQL) |
| 4 Jobs protokollieren/begrenzen | Jobprotokoll (`job_laeufe`) und Zeitplaner vorhanden |
| 5 Überwachung | Überwachung mit Ampel und Meldungen vorhanden |

## 3. Umsetzung

| Schritt | Umsetzung |
|---|---|
| 1 | `App\Services\Jobs\DbWartung`: `quick_check`, Freianteil aus `page_count`/`freelist_count`, `VACUUM` ab 20 % nur nach erfolgreicher Tagessicherung und bei freiem Platz ≥ 2× Dateigröße; `busy_timeout` 5 s, belegt → `uebersprungen_gesperrt`; `PRAGMA optimize` |
| 2 | `ANALYZE` mit `statement_timeout` 300 s; Kennzahlen aus `pg_stat_user_tables`/`pg_stat_user_indexes` im aktuellen Schema (Größe, tote Zeilen, ungenutzte Indizes, größte Tabellen – nur Tabellennamen) |
| 3 | Schemaversion + offene Migrationen in den Kennzahlen; Rest über AP-15-Probe und CI |
| 4 | Job `db_wartung` im `Planer` (Schritt 4b) nach abgeschlossener Tagessicherung, Sperre `run/sicherung.lock` (nicht blockierend) und Update-Marker; Wiederholungen wie Sicherung, `DB_INTEGRITAET` sofort endgültig; `db:wartung [--vacuum] [--json]` (Auslöser „konsole“) |
| 5 | Überwachung: Ausbleiben-Frist = Sicherungsfrist + 24 h, Fehlerereignis → `meldungen_outbox`; Oberfläche „Datenbankwartung“ mit Bericht und „Wartung ab morgen“ (Baseline) |

## 4. Tests

- `tests/Unit/DbWartungTest.php`: VACUUM-Schwelle reproduzierbar, Sperre, beschädigte Datei → `DB_INTEGRITAET`.
- `tests/Api/DbWartungTest.php`: Konsole (SQLite + PostgreSQL), Sperre/Update-Marker, Planer-Baseline → Lauf nach Sicherung → kein zweiter Lauf, endgültiger Fehler → Meldung.
- `tests/js/db-wartung.test.mjs`: Bericht- und Baseline-Texte.

## 5. Offen

- Kein `VACUUM`/`REINDEX` bei PostgreSQL (Autovacuum genügt; Sperren vermeiden).
- Wiederherstellung (`RestoreService`) nimmt `sicherung.lock` nicht; Schutz über SQLite-Sperre (Überspringen statt Warten).
