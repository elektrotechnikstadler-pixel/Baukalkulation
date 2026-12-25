# Baukalkulation – Regeln für KI-Agenten

PHP-8.2-Backend (`src/`, Namespace `App\`), Module in `modules/<name>/`, Webroot `public/`,
Datenbank SQLite **und** PostgreSQL. Details: [docs/entwicklung.md](docs/entwicklung.md).
Rollen und Ablauf: [docs/ki-architektur.md](docs/ki-architektur.md).
Aufbau und Struktur nach Vorlage `../copier-astral-main/template/` – Abbildung in `.github/instructions/struktur.instructions.md`.

## Befehle

- Tests: `php vendor/bin/phpunit` (lange Läufe asynchron) · nur Unit: `--testsuite unit` · PostgreSQL: `make test-pgsql`, Windows `scripts/test-pgsql.ps1`
- Prüfen tokenfrei: nur `node scripts/pruefen.mjs --php <php> [--filter X] [--pgsql] [--stan] [--voll]` (bzw. `make pruefen`) – nur die Kurzausgabe lesen, Volllogs nie; neue Testfälle als Daten (Falllisten/Aufzeichnungen), externe APIs nur per Fake (E-037, E-100)
- Klicktests (Playwright, `tests/e2e/`): **nur auf ausdrückliche Aufforderung** – nie automatisch, nicht per `pre-commit`, kein CI-Pflichtjob. `make clicktest` bzw. Windows `scripts/clicktest.ps1 -Php <pfad\php.exe>`.
- Analyse: `php vendor/bin/phpstan analyse --memory-limit=2G` – keine neuen Baseline-Einträge
- Format: `php vendor/bin/php-cs-fixer check --diff` (prüft vorerst nur `tests/`)
- Windows: `php` fehlt in neuen Terminals oft im PATH → absoluten WinGet-Pfad nutzen; npm als `npm.cmd`
- Windows: Dateien (auch Hilfsskripte mit Umlauten) nur per Edit-/Create-Werkzeug oder Node `fs` mit `'utf8'` schreiben – nie PowerShell 5.1 `Set-Content`/`Out-File`/`Get-Content` (E-087)

## Unverhandelbar

- Jede Änderung läuft auf SQLite und PostgreSQL (SQL-Regeln in docs/entwicklung.md); vor jedem Release lokal beide Gesamtläufe grün, PostgreSQL nicht an die CI abgeben (E-092).
- Tests sind dauerhaft: jedes AP ergänzt Tests zu seinen Abnahmekriterien; vor jedem Commit gezielte PHPUnit-Läufe + `npm.cmd run test:js`, vor jedem Release PHPUnit (SQLite + PostgreSQL) und `test:js` komplett; Tests nur mit Begründung im AP ändern oder löschen (E-090, E-092).
- Token sparen: APs einer Serie nach gemeinsamen Dateien bündeln, Subagenten Fundstellen + `E-Nr`-Auszug mitgeben, `script.js`/`mobile.html` nur per grep + Zeilenbereich lesen (E-091).
- Rollen laufen mit dem Modell aus ihrer `.agent.md`; Reviewer und Tester nie dieselbe Modellfamilie wie der Entwickler (E-089).
- Frontend schrittweise auf Vite umstellen (AP-20261221-vite-umstieg, E-109): einen Bereich nur umziehen, wenn er ohnehin geändert wird oder als freigegebener Schritt – als ES-Modul unter `src/frontend/`, alte Stelle entfernen, kein Big-Bang; vorher Verhalten per `tests/js` + Kapitel-Klicktests absichern, dieselben Tests vorher/nachher grün, Klicktests gegen frischen `npm run build`.
- Weiterentwicklung nach Fahrplan `AP-20261225-januar-roadmap-und-email` (E-110): je Teilpaket AP-01 … AP-27 eigenes AP-Dokument mit Ist-Abgleich und Freigabe, Sicherheit zuerst; bei Widerspruch gelten diese Regeln bis zur Entscheidung des Nutzers.
- Jede für Nutzer sichtbare Änderung ergänzt `public/bedienungsanleitung.html` im selben Arbeitspaket (E-081).
- Alte Sicherungen (`tests/fixtures/backups/`) bleiben importierbar.
- Abwärtskompatibilität bei jeder Änderung berücksichtigen und vor jedem Release prüfen: alte Sicherungen (Import migriert sie), gespeicherte Altdaten (bei geänderter Rechenregel per Migration/Neuabgleich nachziehen), Clients der Vorversion (API-Felder nur additiv, E-088), alte Import-Dateien (z. B. Excel ohne neue Spalten), Projekt-JSON (neue Felder optional); Ergebnis im CHANGELOG nennen.
- Schema nur per neuer Phinx-Migration; `legacy_baseline` und `LegacySchema.php` nie ändern.
- Keine Secrets, Kundendaten oder Inhalte aus `data/` in Code, Tests oder `.md`-Dateien.
- Kein `@`-Unterdrücken – der globale Error-Handler wirft trotzdem.
- Kein `deploy/`-Spiegel mehr: Instanzen holen Updates nur aus dem GitHub-Release (`deploy/` weder erzeugen noch bearbeiten).
- Privilegierte Dienste (Updater mit Docker-Socket) schreiben nie in Verzeichnisse, die die App austauschen kann (E-018).
- Commits nach Conventional Commits mit expliziten Pfaden (`git commit -- <pfade>`, auch bei `--amend`).
- Release = `git push origin main` + `git push origin vX.Y.Z`; sonst kein Push, kein Force-Push, kein History-Rewrite ohne Rückfrage.

## Zusammenarbeit

Arbeitspakete: `.github/ki/arbeitspakete/` · Lernprotokoll: `.github/ki/lernprotokoll.md`
· **Alle gelernten Punkte:** `.github/ki/erkenntnisse.md` – vor Arbeitsbeginn die betroffenen Kategorien lesen.
