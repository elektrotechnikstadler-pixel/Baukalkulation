# AP-20270102-roadmap-ap18-update-rueckfall: Update-Rollbacks und Reproduzierbarkeit absichern (Fahrplan AP-18)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Betrieb / Updater |
| Testläufe rot | 4 (Test-Stub: bereinigte Umgebung von `compose`, Gesundheitsstatus im Schema-Szenario; CI ohne root: `eigene_datei` löschte vorbereiteten Verlauf) |
| Review-Runden | 0 |
| Commit | `92d4038` |

## 1. Auftrag

> Nutzer (2027-01-02): „AP-18, Update-Rollbacks. Ein Updater mit Sicherung existiert schon, es geht also nur um die
> Absicherung.“ – freigegeben mit „Ja, AP-23 + Badge starten, danach AP-18, AP-19“.

## 2. Ist-Abgleich (Updater aus AP-20261001-update)

| Schritt | Vorher |
|---|---|
| 1 Benannte Sicherung | ja, aber nur Zielversion im Namen (`pre-update-<ziel>`); Sicherungsname im Status nur als Muster `*_pre-update-…` |
| 2 Zentrales Protokoll | nur `update.log` (Freitext, rotiert) und `status.json` (nur letzter Lauf); keine Image-IDs |
| 3 Erfolg erst nach Health + Version | ja (`wait_healthy`) |
| 4 Rückfall auf vorheriges Image + `.env` | ja (`rueckfall`), aber **ungetestet**; Abbruch-/Neustartschleifen wurden erst nach 7 min erkannt |
| 5 Schema-Rollback | **Lücke:** Hat die neue Version migriert, bricht die bisherige Version (seit `db:migrate` „neuer als der Code“ + `set -e`) beim Start ab; Rückfall scheiterte nach 7 min mit irreführendem Hinweis („`backup:import` einspielen“ – ohne laufenden Container nicht möglich; der Import setzt das Schema auch nicht zurück) |

## 3. Umsetzung

| Schritt | Umsetzung |
|---|---|
| 1 | Sicherungsname `pre-update-<alt>-auf-<ziel>`; Ordnername und Schemaversion aus der Ausgabe von `backup:create` (nur geprüfte Zeichen) |
| 2 | `data/update/verlauf.jsonl`: je abgeschlossenem Lauf Zeitpunkt, ID, Versionen, Image-Namen/-IDs alt/neu, Sicherung, Schema vorher, Ergebnis, Meldung; letzte 50, atomar ersetzt, root-eigen wie `status.json` |
| 3 | unverändert; `wait_healthy` bricht zusätzlich sofort ab bei beendetem Container oder Neustartschleife |
| 4 | `tests/Unit/UpdaterRueckfallTest.php`: bindet `updater.sh` per `.` ein (Einstieg nur noch, wenn als `updater.sh` gestartet), `docker` als Stub; Szenarien Erfolg, ungesund → Rückfall (`.env` zurück, Wartung aus), Schemawechsel, Verlaufsbegrenzung |
| 5 | Schemawechsel erkannt (`docker logs` der bisherigen Version: „ist neuer als der Code“) → Status „manuell“ mit Sicherungsname; `docs/installation.md` „Rückfall nach Schemawechsel“ (SQLite/PostgreSQL); jede Migration gilt als nicht automatisch rücksetzbar |

## 4. Tests

- `UpdaterRueckfallTest` (4 Fälle, Linux mit `sh`, `jq`, `timeout`; unter Windows übersprungen).
- ShellCheck `--shell=sh updater/updater.sh` sauber (CI-Job „Updater-Sidecar“).

## 5. Offen

- Verlauf nicht in der Web-Oberfläche (nur Datei); `UpdateAuftrag::STATUS_FELDER` unverändert.
- Kein automatischer Schema-Rückbau (bewusst: Datenverlustrisiko); Release-Hinweis „mit Migration ja/nein“
  könnte künftig vor dem Update angezeigt werden.
