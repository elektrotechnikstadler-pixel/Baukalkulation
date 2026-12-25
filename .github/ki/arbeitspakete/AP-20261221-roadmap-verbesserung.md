# AP-20261221-roadmap-verbesserung: Fahrplan Sicherheit, Performance, Struktur (AP-01 … AP-27)

| Feld | Wert |
|---|---|
| Status | geplant (Fahrplan; jedes Teilpaket braucht eigene Freigabe G1) |
| Typ | Sicherheit · Refactoring · Doku |
| Testläufe rot | 0 |
| Review-Runden | 0 |
| Commit | – |

## 0. Einordnung (Leitstand, 2026-12-21)

**Verbindlichkeit:** Dieser Fahrplan wird für die Weiterentwicklung berücksichtigt. Er wird **nicht
am Stück** umgesetzt: Jedes Teilpaket AP-01 … AP-27 bekommt bei Start ein eigenes AP-Dokument nach
`_vorlage.md` (Name `AP-JJJJMMTT-roadmap-apNN-kurzname.md`), mit Ist-Abgleich, Plan und Freigabe G1.
Reihenfolge laut Abschnitt „Sinnvolle Reihenfolge“; Sicherheitspakete AP-01 … AP-04 zuerst.

**Vorrang:** Bei Widersprüchen gelten `AGENTS.md`, `.github/ki/erkenntnisse.md` und bereits
freigegebene APs, bis der Nutzer ausdrücklich anders entscheidet.

**Entscheidung Nutzer (2026-12-25):** „die bisherigen Regeln beibehalten, arbeitsplan so abspeichern“ –
die Spalte „Entschieden“ gilt verbindlich; der Fahrplan bleibt als Text unverändert gespeichert.
Bekannte Widersprüche:

| Stelle im Fahrplan | Geltende Regel | Entschieden (bisherige Regel gilt) |
|---|---|---|
| AP-12 „Klicktests in Push- und Pull-Request-CI“, „Keine Browser-Suite nur manuell“ | AGENTS.md: Klicktests nur auf ausdrückliche Aufforderung; `ci.yml` Job `clicktest` nur bei `workflow_dispatch` | Klicktests bleiben manuell (nur auf ausdrückliche Aufforderung); AP-12 entfällt in der CI-Form |
| AP-09 „Vue-Komponenten“, Bereiche „vollständig migrieren“ | AP-20261221-vite-umstieg (E-109): schrittweise, Bereich nur bei ohnehin nötiger Änderung oder freigegebener Stufe; kein Framework-Wechsel ohne Freigabe (Vue bisher nur `SessionBadge.vue`) | AP-09/AP-10/AP-22 laufen **als Stufen des Vite-AP** (V2–V4), nicht parallel; Vue/Framework nur mit Freigabe |
| Repository-Regel „Frontend-Änderungen mit Vite- und Playwright-Tests prüfen“ | Testregeln Vite-AP 2.5: `tests/js` immer, Kapitel-Klicktests nur auf Anforderung | Testregeln des Vite-AP gelten (`tests/js` immer, Klicktests nur auf Anforderung) |
| AP-08 „ZeiterfassungActions aufteilen“ | Nur mit eigener Freigabe; große Refactorings nie nebenbei (Ausführungsvorgabe 4) | Erst nach AP-07, mit eigener Freigabe |

**Ist-Abgleich (Stichprobe 2026-12-21, vor Start je Teilpaket vollständig wiederholen):**

| AP | Ist-Zustand | Einschätzung |
|---|---|---|
| AP-01 | `AuthActions::login`: IP-Limit 5 Versuche/60 s; Konto nach **3 Fehlversuchen dauerhaft** gesperrt (`isLocked`, Entsperren nur durch Admin); Meldung verrät Restversuche/Kontostatus; IP nur `REMOTE_ADDR`-basiert | **relevant** – fremde Konten lassen sich gezielt sperren |
| AP-02 | `public/api.php`: nur Origin-Prüfung + SameSite=Lax; fehlender Origin-Header wird durchgelassen; private Netze untereinander erlaubt; Ausnahme `oci_hook` | **relevant** |
| AP-03 | `oci_hook` ohne Signatur (CSRF-Ausnahme) | relevant, nach AP-02 |
| AP-04 | Upload-Prüfungen je Handler einzeln | relevant |
| AP-05 | Sicherheitsheader in `api.php` vorhanden (nosniff, X-Frame-Options, Referrer-Policy, HSTS bei HTTPS); kein CSP, keine Request-ID | teilweise erledigt |
| AP-06 | `job_status`/Zeitplaner vorhanden (Systemjobs) | teilweise erledigt |
| AP-09/10 | Vite 6 + `src/frontend/` vorhanden, Legacy `script.js` aktiv | siehe Vite-AP |
| AP-12 | Playwright-Kapitel-Klicktests vorhanden, nur manuell | siehe Widerspruch oben |
| AP-14 | README-Badge enthält noch `OWNER/REPO` | relevant, klein |
| AP-15/16 | siehe Abschnitt „Backup-Restore und Monitoring“ im Fahrplan; Bestand: AP-20261012-datensicherung-nas, AP-20261001-update | Ergänzung |
| AP-18 | Updater mit Sicherung + Healthprüfung vorhanden (AP-20261001-update) | teilweise erledigt |

**Bezug zu bestehenden APs:** AP-20261221-vite-umstieg (AP-09, AP-10, AP-22),
AP-20261119-testabdeckung-klicktests (AP-12), AP-20261001-update (AP-18, AP-24),
AP-20261012-datensicherung-nas (AP-15, AP-19, AP-27), AP-20260929-sicherheit (AP-01 … AP-05).

**Freigabe G1 (Fahrplan als Leitlinie):** ☑ durch Nutzer am 2026-12-21 („als Arbeitspaket aufnehmen
und für Weiterentwicklung berücksichtigen“). Teilpakete: ☐ jeweils einzeln.

---

## Fahrplan (vom Nutzer übernommen, Originaltext)

# Arbeitspakete zur Verbesserung von Baukalkulation

Stand: Analyse des Repositories `elektrotechnikstadler-pixel/baukalkulation`  
Ziel: Sicherheit zuerst, anschließend Performance und Struktur schrittweise verbessern, ohne einen großen Neustart durchzuführen.

## Nutzung als Arbeitsauftrag für GitHub Copilot

Diese Datei ist der verbindliche Fahrplan. Sie ersetzt keine vollständige Testspezifikation und muss beim Arbeiten am Repository mit den vorhandenen Projektanweisungen kombiniert werden.

### Ausführungsvorgabe

1. Immer nur ein Arbeitspaket bearbeiten.
2. Die Abhängigkeiten des Arbeitspakets vor Beginn prüfen; nicht abgeschlossene Abhängigkeiten melden und nicht still überspringen.
3. Zuerst den aktuellen Ist-Zustand im Repository gegenprüfen. Manche Punkte können bereits teilweise umgesetzt sein.
4. Die Änderungen auf das Arbeitspaket begrenzen. Keine zusätzlichen Refactorings, Formatierungen oder Produktänderungen.
5. Bestehende Muster aus Backend, Frontend, Tests, Migrationen und CI wiederverwenden.
6. Keine Secrets, Kundendaten oder echte Sicherungen in Tests oder Commits einfügen.
7. SQLite und PostgreSQL berücksichtigen, wenn Datenbanklogik betroffen ist.
8. Bestehende öffentliche API-Routen solange unverändert lassen, bis eine separate Kompatibilitätsprüfung vorgesehen ist.
9. Vor der Änderung den kleinsten relevanten Testumfang bestimmen und diesen nach der Änderung ausführen.
10. Am Ende Status, geänderte Dateien, ausgeführte Prüfungen und bekannte Einschränkungen konkret nennen.

### Repository-Regeln

- Produktivcode liegt unter `src/`, zusätzliche Module unter `modules/`.
- HTTP-erreichbarer Code liegt unter `public/`. Laufzeitdaten gehören nicht in das Repository.
- PHP-Zielversionen sind PHP 8.2, 8.3 und 8.4.
- Datenbanklogik muss mit SQLite und PostgreSQL kompatibel sein.
- Neue PHP-Codeänderungen müssen mit PHPStan und PHP-CS-Fixer geprüft werden.
- Neue Frontend-Codeänderungen müssen mit den vorhandenen Node-, Vite- und Playwright-Tests geprüft werden.
- Neue Datenbankschemas benötigen Migration sowie Backup- beziehungsweise Import-Fixtures.
- Jede sicherheitsrelevante Änderung benötigt mindestens einen positiven und einen negativen API-Test.

### Abschlussprüfung eines Arbeitspakets

Ein Arbeitspaket gilt erst nach allen folgenden Punkten als abgeschlossen:

- [ ] Ziel und Abhängigkeiten wurden geprüft.
- [ ] Relevante Fachlogik wurde implementiert.
- [ ] Keine neue Funktion verletzt eine bestehende Route oder Datenbankkompatibilität.
- [ ] Die Akzeptanzkriterien aus diesem Dokument sind durch Code und Tests abgedeckt.
- [ ] Kleinster relevanter Testbefehl wurde ausgeführt.
- [ ] PHPStan beziehungsweise PHP-CS-Fixer wurden bei PHP-Änderungen ausgeführt.
- [ ] Frontend-Build oder relevante Frontendtests wurden bei Frontend-Änderungen ausgeführt.
- [ ] Die Änderung wurde nicht durch Tests mit bloßen Implementierungsdetails verdeckt.
- [ ] Offene Risiken oder nicht automationsfähige Teile wurden ausdrücklich genannt.

### Empfohlener Startprompt

```text
Arbeite ausschließlich das genannte Arbeitspaket aus BAUKALKULATION_ARBEITSPAKETE.md ab.

1. Lies vor jeder Änderung die Projektanweisungen und prüfe den aktuellen Ist-Zustand.
2. Gib vor der Umsetzung kurz Ziel, betroffene Dateien und Abhängigkeiten an.
3. Setze nur das gewählte Arbeitspaket um.
4. Verwende bestehende Muster und füge fokussierte Tests hinzu.
5. Führe den kleinsten relevanten Testumfang aus.
6. Nenne am Ende geänderte Dateien, Prüfungen und offene Punkte.
```

(Im Repository liegt der Fahrplan als `.github/ki/arbeitspakete/AP-20261221-roadmap-verbesserung.md`.)

## Priorität Hoch

### AP-01: Login und Kontosperren absichern

**Ziel**

Brute-Force-Schutz und Schutz vor missbräuchlicher Kontosperrung verbessern.

**Arbeitsschritte**

1. IP- und kontobasierte Limitierung getrennt behandeln.
2. Verifizierte Client-IP hinter Reverse Proxies oder Cloudflare korrekt bestimmen.
3. Sperrfrist statt dauerhafter Kontosperre einführen.
4. Fehlversuche ohne Preisgabe von Kontostatus behandeln.
5. Erfolgreiche Anmeldung sowie Sperren in der Audit-Logik erfassen.
6. Konfigurierbare Schwellenwerte für IP- und Kontolimit ergänzen.

**Akzeptanzkriterien**

- Eine hohe Zahl fehlgeschlagener Versuche sperrt nicht dauerhaft und nicht unbemerkt ein fremdes Konto.
- Das Login bleibt hinter Proxies zuverlässig begrenzbar.
- Tests decken lokale IP, Proxy-IP, Kontosperre und Ablauf der Sperre ab.

**Abhängigkeit:** Keine

---

### AP-02: CSRF-Schutz mit serverseitigem Token ergänzen

**Ziel**

Den ausschließlich auf Origin- und SameSite-Prüfung beruhenden Schutz durch ein aktives CSRF-Token ergänzen.

**Arbeitsschritte**

1. CSRF-Token pro Session erzeugen und in sicheren Formularen beziehungsweise API-Aufrufen bereitstellen.
2. Alle zustandsändernden POST-Aktionen zentral prüfen.
3. Login-Ablauf als sichere Ausnahme behandeln.
4. Webhooks separat kennzeichnen und nicht pauschal vom Schutz ausnehmen.
5. Bestehende API- und Browser-Aufrufe auf das neue Token umstellen.

**Akzeptanzkriterien**

- Ohne gültiges CSRF-Token werden POST-Änderungen abgelehnt.
- Logout, Passwortwechsel und andere sensible Aktionen sind geschützt.
- Bestehende Browser-Interaktionen funktionieren weiterhin.

**Abhängigkeit:** Keine

---

### AP-03: Webhooks und externe Integrationen härten

**Ziel**

OCI-Hook und externe Anbieter gegen Manipulation, Replay und missbräuchliche Wiederholungen absichern.

**Arbeitsschritte**

1. HMAC-Signaturen oder vergleichbare Shared-Secrets für Webhooks einführen.
2. Zeitstempel und Replay-Schutz ergänzen.
3. Konfigurierbare Zugriffslisten beziehungsweise Rate-Limits je Anbieter ergänzen.
4. Secrets getrennt von normalen Einstellungen verwalten.
5. Fehler-, Retry- und Audit-Verhalten dokumentieren.

**Akzeptanzkriterien**

- Ohne gültige Signatur wird ein Webhook abgewiesen.
- Wiederholte Nachrichten werden nicht doppelt verarbeitet.
- Alte Nachrichten außerhalb des erlaubten Zeitfensters werden abgewiesen.

**Abhängigkeit:** AP-02

---

### AP-04: Uploads und Dateizugriffe zentral validieren

**Ziel**

Die wiederholt implementierte Upload- und Download-Logik einheitlich und strenger absichern.

**Arbeitsschritte**

1. Gemeinsame Upload-Komponente für Größe, MIME-Type, Dateiinhalt und Dateiname erstellen.
2. Dateizugriffe ausschließlich über erlaubte Datenverzeichnisse auflösen.
3. Downloads mit Besitz-, Modul- und Rollenprüfung absichern.
4. Speicherlimits und Quoten pro Benutzer oder Mandant einführen.
5. Temporäre Dateien immer sicher bereinigen.

**Akzeptanzkriterien**

- Pfadüberläufe, Mismatch von Dateiendung und Inhalt sowie unbefugte Downloads werden verhindert.
- Alle Upload-Endpunkte verwenden dieselbe zentrale Validierung.
- Große oder beschädigte Dateien führen nicht zu Speicherproblemen.

**Abhängigkeit:** Keine

---

## Priorität Mittel bis Hoch

### AP-05: Zentrales Request-, Fehler- und Audit-Modell

**Ziel**

Einheitliche Antwort-, Fehler-, Berechtigungs- und Sicherheitslogik für alle API-Routen schaffen.

**Arbeitsschritte**

1. HTTP-Status, JSON-Antworten und Validierungsfehler standardisieren.
2. Gemeinsamen Request-Kontext mit Request-ID und Benutzerdaten einführen.
3. Fehlerdetailausgaben aus Produktivantworten entfernen.
4. Sensible Aktionen mit zentralem Audit-Logging erfassen.
5. Security-, HTTP- und CSP-Header zentral ergänzen.

**Akzeptanzkriterien**

- Alle API-Aktionen liefern konsistente Fehlerformen und korrekte Statuscodes.
- Produktivfehler enthalten keine internen Pfade oder Stack-Details.
- Audit-Einträge lassen sich über Request-ID nachvollziehen.

**Abhängigkeit:** AP-02

---

### AP-06: Langläufer aus dem Web-Request entfernen

**Ziel**

Reaktionszeit und Stabilität für OCR, PDF, E-Mail, Synchronisation und Updates verbessern.

**Arbeitsschritte**

1. Geeignete Aktionen als Jobs beziehungsweise Background-Tasks markieren.
2. Auftragstatus, Fehler und Wiederholungsversuch persistieren.
3. Zeitlimits und Ressourcenlimits für externe Prozesse definieren.
4. Job-Ausführung in isolierte Prozesse oder eine Warteschlange verschieben.
5. Benutzeroberfläche auf Fortschritt und Ergebnisstatus umstellen.

**Akzeptanzkriterien**

- Ein langsamer OCR-, PDF- oder API-Auftrag blockiert keinen normalen HTTP-Request.
- Ein fehlgeschlagener Job kann erneut gestartet werden.
- Job-Ausführung lässt sich beobachten und begrenzen.

**Abhängigkeit:** Keine

---

### AP-07: API-Dispatcher in fachliche Controller aufteilen

**Ziel**

Die große Routing-Tabelle und den gemischten Dispatcher in wartbare Komponenten trennen.

**Arbeitsschritte**

1. Erste fachliche Schnittstellen für Auth, Benutzer, Einstellungen und Dateien extrahieren.
2. Routing nach Ressource oder Modul organisieren.
3. Alle Controller über einen gemeinsamen Dispatcher aufrufen.
4. Je Ressource gemeinsame Berechtigungsprüfung einführen.
5. Bestehende Route-Namen zunächst unverändert als Kompatibilitätsebene erhalten.

**Akzeptanzkriterien**

- `public/api.php` enthält keine vollständige Liste fachlicher Implementierungsdetails mehr.
- Jede Fachgruppe besitzt klare Controller- und Service-Grenzen.
- Bestehende Clients bleiben durch die Route-Kompatibilität funktionsfähig.

**Abhängigkeit:** AP-05

---

### AP-08: Große Backend-Klassen modularisieren

**Ziel**

Dateien mit mehreren fachlichen Verantwortlichkeiten aufteilen und Wiederholungen reduzieren.

**Arbeitsschritte**

1. `ZeiterfassungActions` in Validierung, Berechnung und Datenzugriff trennen.
2. Das VDE-0100-Modul in Protokoll-, Gebäude-, Mess- und PDF-Bereiche aufteilen.
3. Gemeinsame Datenzugriffskomponenten für PDO und SQL-Dialekte ergänzen.
4. Einen klaren Service-/Repository-Rahmen für neue Logik festlegen.
5. Kritische Methoden zusätzlich unit-testen.

**Akzeptanzkriterien**

- Keine neue Fachlogik wächst direkt in Dateien über 1.000 Zeilen.
- Domänenrelevante Berechnungen liegen in separaten Services.
- Bestehende PHPUnit-Suites bleiben grün.

**Abhängigkeit:** AP-07

---

## Priorität Mittel

### AP-09: Legacy-Scripts und Vite-Frontend konsolidieren

**Ziel**

Die parallelen JavaScript-/TypeScript-Strukturen reduzieren und Initiallast senken.

**Arbeitsschritte**

1. Eine Übergangsgrenze zwischen Legacy-DOM-Code und Vue-Komponenten festlegen.
2. Erste häufig genutzte Bereiche wie Kunden, Zeiterfassung oder Rechnungen vollständig migrieren.
3. Modul-Einstiege klar benennen und doppelte Dateien entfernen.
4. Globale Variablen und DOM-Event-Flächen schrittweise durch einheitliche APIs ersetzen.
5. Jede Migration mit Browser- und JavaScript-Tests absichern.

**Akzeptanzkriterien**

- Keine neuen Fachmodule werden als parallelen Legacy-Code ohne dokumentierte Migrationsentscheidung umgesetzt.
- Nach dem Umbau eines Bereichs gibt es nur einen aktiven Implementierungspfad.
- Die Frontend-Tests decken Migriert und Legacy nicht doppelt ab.

**Abhängigkeit:** Keine

---

### AP-10: PDF-, Excel- und PDF.js-Abhängigkeiten lazy laden

**Ziel**

Große Bibliotheken erst laden, wenn die jeweilige Funktion benötigt wird.

**Arbeitsschritte**

1. PDF-Vorschau, Excel-Export und pdf.js in getrennte Importpfade verschieben.
2. Bibliotheken aus dem initialen Seitenstart entfernen.
3. Ladezustände und Fehlerbehandlung ergänzen.
4. Bundle-Größe und Netzwerkfälle messen.

**Akzeptanzkriterien**

- XLSX, PDF.js und html2pdf sind nicht in jeder normalen Startseite enthalten.
- Initiales JavaScript-Bundle und initiale Requests sind messbar kleiner.
- Fehler beim Laden einer optionalen Bibliothek werden verständlich angezeigt.

**Abhängigkeit:** AP-09

---

### AP-11: Datenbankabfragen und Listen performanceoptimieren

**Ziel**

Große Projekt-, Zeiterfassungs- und Modullisten schneller und skalierbarer machen.

**Arbeitsschritte**

1. Relevante Abfragen auf N+1-Probleme und fehlende Indizes prüfen.
2. Serverseitige Pagination für große Listen einführen.
3. Filter- und Sortierparameter auf den Datenzugriff begrenzen.
4. Dashboard- und Auswertungsdaten selektiv cachen.
5. SQLite- und PostgreSQL-Abfragen mit realistischen Lastdaten testen.

**Akzeptanzkriterien**

- Große Listen werden paginiert geladen.
- Häufige Abfragen besitzen passende Indizes.
- Messbare Laufzeiten werden in Tests oder Benchmark-Protokollen festgehalten.

**Abhängigkeit:** Keine

---

### AP-12: Playwright und Browser-Qualitätsgates erweitern

**Ziel**

Kritische Workflows regelmäßig vor Produktivbereitstellung prüfen.

**Arbeitsschritte**

1. Kritische Tests für Anmeldung, Berechtigungen, Upload, Zeiterfassung und Rechnungen festlegen.
2. Klicktests in Push- und Pull-Request-CI aufnehmen.
3. Desktop- und Mobile-Szenarien getrennt priorisieren.
4. Screenshots und Fehlertraces bei Fehlschlägen aufbewahren.
5. Flaky Tests mit klaren Bedingungen stabilisieren.

**Akzeptanzkriterien**

- Die definierten kritischen Browserpfade laufen automatisch in CI.
- Playwright-fehlgeschlagene Tests liefern reproduzierbare Screenshots und Traces.
- Keine Browser-Suite wird nur manuell ausgeführt.

**Abhängigkeit:** Keine

---

## Priorität Niedrig

### AP-13: CI-Qualitätsmetriken verschärfen

**Ziel**

Statische Analyse, Security-Tests und Testabdeckung mit verbindlichen Schwellen absichern.

**Arbeitsschritte**

1. PHPStan- und PHP-CS-Fixer-Fehler weiterhin als Pflichtprüfung erhalten.
2. Eine realistische Coverage-Mindestgrenze für neue Codebereiche festlegen.
3. Dependency-Audits auch mit täglichen oder wöchentlichen Zeitplandurchläufen prüfen.
4. Kritische Findings als blockierende CI-Ausgaben behandeln.
5. Security- und Test-Trends in Releases berücksichtigen.

**Akzeptanzkriterien**

- Neue Änderungen können keine bestehenden Pflichtchecks umgehen.
- Coverage sinkt nicht ohne begründete Ausnahme.
- Dependency- und Secret-Findings sind sichtbar.

**Abhängigkeit:** AP-12

---

### AP-14: Dokumentation und Betriebsabläufe aktualisieren

**Ziel**

Entwicklungs-, Betriebs- und Migrationsabläufe klar und konsistent dokumentieren.

**Arbeitsschritte**

1. README-Badge mit dem tatsächlichen Repository-Namen korrigieren.
2. Entwicklungsskripte und Migrationen in der Dokumentation vereinheitlichen.
3. Backup-, Restore-, Update- und Secret-Rotation dokumentieren.
4. Modulentwicklungsleitfaden nach jeder Moduländerung aktualisieren.
5. Architekturentscheidung für zukünftige Fachmodule festhalten.

**Akzeptanzkriterien**

- Neue Entwickler können Installation, Tests und Build aus der Dokumentation ausführen.
- Betriebsabläufe für Update und Wiederherstellung sind eindeutig beschrieben.
- Platzhalter oder veraltete Badge- beziehungsweise Pfadangaben sind entfernt.

**Abhängigkeit:** Keine

---

## Sinnvolle Reihenfolge

1. **AP-01 bis AP-04:** Sicherheitsrisiken reduzieren.
2. **AP-05 und AP-06:** API-Verhalten und Langläufer stabilisieren.
3. **AP-07 und AP-08:** Dispatcher und große Klassen aufteilen.
4. **AP-09 bis AP-12:** Frontend, Performance und Browserqualität verbessern.
5. **AP-13 und AP-14:** Qualitätsgates und Dokumentation abschließen.
6. **AP-15 bis AP-16:** Restore-Proben und externe Betriebsmetriken ergänzen.
7. **AP-17 bis AP-27:** Beobachtbarkeit, Releases, Datenbankbetrieb, Barrierefreiheit, Datenschutz und Betriebsprofile erweitern.

## Backup-Restore und Monitoring als bestehende Betriebsfunktionen

Die folgenden Bereiche sind bereits in wesentlichen Teilen umgesetzt und sollten daher nicht als vollständig fehlend eingeordnet werden.

### Bereits vorhandene Backup- und Restore-Funktionen

- Manuelle Sicherungen, Sicherungslisten, Downloads, Uploads und Restore sind vorhanden.
- API-Tests prüfen Sicherungsinhalt, Restore in eine neue Installation und Zurücksetzen auf einen früheren Sicherungsstand.
- Alte Backup-Fixtures bleiben importierbar und werden in automatisierten Tests geprüft.
- Die monatliche Wiederherstellungs-Probe kopiert die neueste SQLite-Tagessicherung in ein temporäres Verzeichnis.
- Die SQLite-Probe führt `PRAGMA integrity_check` aus und prüft, ob Anwendungstabellen vorhanden sind.
- Fehlgeschlagene und ausbleibende Sicherungs- beziehungsweise Restore-Prozesse werden protokolliert und überwacht.
- PostgreSQL erhält über den Compose-Service `db-backup` einen nächtlichen `pg_dump`.
- Sicherungen werden vor Upgrades erstellt; der Updater wechselt erst nach erfolgreicher Sicherung und Healthprüfung zur neuen Version.

**Verbleibende Ergänzung**

- PostgreSQL-Dumps regelmäßig in eine isolierte Testdatenbank wiederherstellen.
- Nach einem PostgreSQL-Restore Tabellen, zentrale Datensätze und Berechtigungen automatisch vergleichen.
- Für SQLite und PostgreSQL einen reproduzierbaren Restore-Bericht mit Datum, Dauer, Datenbanktreiber und Ergebnis erzeugen.
- Fehlgeschlagene Restore-Proben mit denselben Fehler- und Entwarnungsmechanismen wie andere Systemjobs behandeln.

### Bereits vorhandene Monitoring-Funktionen

- Docker-Healthchecks prüfen den laufenden Anwendungscontainer.
- PostgreSQL besitzt einen eigenen Datenbank-Healthcheck.
- Docker-Autoheal kann einen als `unhealthy` markierten Container automatisch neu starten.
- Der Zeitplaner überwacht Sicherung, Wiederherstellungs-Probe, Speicherplatz, Backup-Mail, NAS, Lexware und den Planer selbst.
- Herzschläge erkennen stehende oder hängende Läufe.
- Die Überwachung erzeugt Fehler-, Ausbleiben- und Entwarnungsmeldungen.
- Die Jobstatusansicht enthält Lauf-, Erfolgs-, Fehler-, Störungs- und Wiederholungsinformationen.
- Die Systeminfo zeigt unter anderem Datenbanktreiber, Schema-Stand, PHP-Umgebung, letzte Sicherung und Datenverzeichnisgröße.
- Container- und Speicherpfade sowie NAS-Betrieb werden durch Begrenzungen und Log-Rotation berücksichtigt.

**Verbleibende Ergänzung**

- Keine dauerhaften Prometheus- oder Grafana-Metriken.
- Kein zentraler, authentifizierter Metrik-Endpunkt für externe Monitoring-Systeme.
- Keine verteilte Zeitreihe für API-Laufzeiten je Endpunkt.
- Keine verteilte Zeitreihe für Login-, Fehlversuchs-, Sperr- und Session-Statistiken.
- Keine dauerhaften Metriken für CPU, Arbeitsspeicher, DB-Verbindungen, Warteschlangen oder Festplattenwachstum.

## Priorität Mittel

### AP-15: Automatisierte Restore-Proben für SQLite und PostgreSQL

**Ziel**

Nicht nur Sicherungsdateien erzeugen, sondern ihre tatsächliche Wiederherstellbarkeit regelmäßig nachweisen.

**Arbeitsschritte**

1. Bestehende SQLite-Integritätsprobe um einen echten, isolierten Import erweitern.
2. PostgreSQL-Dumps in eine temporäre Datenbank oder einen temporären Container wiederherstellen.
3. Nach dem Restore zentrale Tabellen, Zeilenanzahlen, Sequenzen und Berechtigungen vergleichen.
4. Einen monatlichen oder wöchentlichen Restore-Bericht erzeugen.
5. Restore-Erfolg und Restore-Fehler in `job_status` und die Systemüberwachung einbinden.
6. Für PostgreSQL einen Restore-Test in CI mit einer echten Testdatenbank ergänzen.

**Akzeptanzkriterien**

- SQLite- und PostgreSQL-Restore werden unter realen Sicherungsständen getestet.
- Ein beschädigtes, unvollständiges oder nicht importierbares Backup erzeugt einen eindeutigen Fehler.
- Nach dem Restore stimmen zentrale Datenbestände und Berechtigungen mit der Prüfungsvorgabe überein.
- Fehler werden in der Jobansicht und optional per Systemmeldung sichtbar.

**Abhängigkeit:** Keine

---

### AP-16: Externe Betriebsmetriken und Monitoring-Export

**Ziel**

Die vorhandene interne Überwachung um externe, langfristige und grafisch auswertbare Metriken ergänzen.

**Arbeitsschritte**

1. Einen geschützten Metrik-Endpunkt oder einen kontrollierten Prometheus-Exporter einführen.
2. Laufzeit und Status pro API-Gruppe erfassen.
3. Login-Erfolg, Fehlversuche, Sperren und aktive Sessions als Zähler erfassen.
4. Datenbankverbindungen, langsame Abfragen, Jobwarteschlangen und Jobdauer erfassen.
5. Festplattenbelegung, Datenwachstum und Backupalter exportieren.
6. Eine optionale Beispielkonfiguration für Prometheus und Grafana bereitstellen.

**Akzeptanzkriterien**

- Der Metrik-Endpunkt ist vom Anmeldestatus getrennt und nur intern beziehungsweise authentifiziert erreichbar.
- Die wichtigsten Jobs, HTTP-Gruppen und Datenbankzustände liefern stabile Zeitreihen.
- Systemmetriken werden über einen längeren Zeitraum auswertbar gespeichert.
- Keine Secrets, Benutzerdaten oder absoluten Dateipfade erscheinen in Metriknamen oder Labels.

**Abhängigkeit:** Keine

## Ergänzende Arbeitspakete

### AP-17: Strukturierte Fehlerauswertung und Correlation-IDs

**Ziel**

Fehler über HTTP, Jobs, Datenbank und externe Dienste durchgehend nachvollziehbar machen.

**Arbeitsschritte**

1. Einen eindeutigen Request-/Correlation-ID-Wert pro API-Aufruf erzeugen.
2. Die ID in Antwortheader, Logs, Audit-Einträge und Jobstatus übernehmen.
3. Neue Logs als strukturierte Schlüssel/Wert- oder JSON-Einträge ausgeben.
4. Benutzerdaten und Secrets in Logs vermeiden.
5. Optional einen sicheren Export zu Log- oder Fehleranalyse-Systemen ergänzen.

**Akzeptanzkriterien**

- Ein Fehler lässt sich über eine ID von HTTP-Aufruf bis Job und Audit-Eintrag verfolgen.
- Produktivlogs enthalten keine Passwörter, API-Keys oder Kundendaten.
- Das bestehende `error_log`-Verhalten bleibt bis zur Migration als Fallback verfügbar.

**Abhängigkeit:** AP-05

### AP-18: Update-Rollbacks und Reproduzierbarkeit absichern

**Ziel**

Bei fehlgeschlagenen Updates einen nachvollziehbaren und getesteten Rückfall gewährleisten.

**Arbeitsschritte**

1. Vor jedem Update eine benannte Sicherung mit Ziel- und Quellversion erstellen.
2. App-Version, Zielversion, Image-ID und Zeitpunkt zentral protokollieren.
3. Ein Erfolgskennzeichen erst nach Healthcheck und Versionsabgleich setzen.
4. Einen automatischen Rollback auf das vorherige Image und die vorherige Konfiguration testen.
5. Datenbank-Rollbacks von Schemawechseln explizit dokumentieren und bei nicht rücksetzbaren Änderungen kennzeichnen.

**Akzeptanzkriterien**

- Jedes Update hinterlässt ein identifizierbares Sicherungs- und Versionsartefakt.
- Ein fehlgeschlagener Healthcheck führt nachweisbar zum Rückfall auf das vorherige Image.
- Nicht automatisierbare Datenmigrationen werden als manuelle Wiederherstellung gekennzeichnet.

**Abhängigkeit:** Keine

### AP-19: Datenbankwartung automatisieren

**Ziel**

Datenbankzustand, Indizes und Migrationen planbar warten und prüfen.

**Arbeitsschritte**

1. SQLite `VACUUM`, Integritätsprüfung und Sicherungsschnitte zu kontrollierten Wartungsfenstern planen.
2. PostgreSQL `ANALYZE`, Indexnutzung und Tabellenwachstum regelmäßig prüfen.
3. Migrationen vor dem Produktivlauf gegen ein Backup und eine frische Datenbank testen.
4. Langlaufende Wartungsaktionen als Jobs protokollieren und begrenzen.
5. Wartungsreports in die bestehende Systemüberwachung einbinden.

**Akzeptanzkriterien**

- Wartung kann nicht gleichzeitig unkontrolliert Sicherung oder Restore unterbrechen.
- SQLite- und PostgreSQL-Prüfungen liefern reproduzierbare Statuswerte.
- Fehler werden protokolliert und erzeugen Systemmeldungen.

**Abhängigkeit:** AP-15

### AP-20: Mandantentrennung prüfen

**Ziel**

Wenn mehrere eigenständige Betriebe unterstützt werden sollen, deren Daten vollständig isolieren.

**Arbeitsschritte**

1. Aktuelle Betriebs- und Datenverknüpfungen auf implizite Mandantenbeziehungen prüfen.
2. Eine Mandanten-ID oder getrennte Datenbankinstanz als Architekturentscheidung festlegen.
3. Backups, Storage, Exporte, Jobs und Berechtigungen auf Mandanten-ID oder Instanzgrenze prüfen.
4. Zentralen Zugriffsschutz gegen Querzugriffe auf Mandantendaten testen.

**Akzeptanzkriterien**

- Kein Benutzer kann Daten oder Dateien eines anderen Mandanten lesen oder ändern.
- Jobs und Sicherungen wirken nur auf den erlaubten Mandanten.
- Diese Prüfung ist bei mehreren eigenständigen Betrieben Voraussetzung vor weiterer Feature-Entwicklung.

**Abhängigkeit:** AP-07

### AP-21: API-Vertrag und Degradation stabilisieren

**Ziel**

Die 200 bestehenden Aktionen langfristig kompatibel und nachvollziehbar weiterentwickeln.

**Arbeitsschritte**

1. Jede relevante API-Aktion in einem maschinenlesbaren oder dokumentierten Vertrag erfassen.
2. Neue Fachbereiche mit versionierten oder klar benannten Ressourcen ergänzen.
3. Für veraltete Aktionen Deprecation-Header, Logs und einen dokumentierten Entfernungstermin einführen.
4. Pflichtfelder, Antwortformen und Fehlercodes konsistent validieren.

**Akzeptanzkriterien**

- Neue API-Nutzungen besitzen einen dokumentierten Vertrag.
- Veraltete Aktionen sind sichtbar gekennzeichnet und zeitlich planbar.
- Breaking Changes werden in Tests und Releasenotes blockiert beziehungsweise dokumentiert.

**Abhängigkeit:** AP-05 und AP-07

### AP-22: Barrierefreiheit systematisch verbessern

**Ziel**

Komplexe Desktop- und Mobile-Oberflächen dauerhaft keyboard- und screenreader-tauglich machen.

**Arbeitsschritte**

1. Kritische Dialoge, Navigation, Tabellen und Formularfehler auf Tastaturbedienung prüfen.
2. Fokus beim Öffnen, Wechsel und Schließen von Dialogen kontrollieren.
3. Fehlende Labels, Beschriftungen und ARIA-Zustände ergänzen.
4. Kontrast, Zoom und kleine Bildschirmdarstellungen automatisiert beziehungsweise manuell testen.
5. Erstkritische Pfade in Playwright mit A11y-Prüfungen absichern.

**Akzeptanzkriterien**

- Kritische Workflows sind vollständig per Tastatur nutzbar.
- Dialoge besitzen eindeutige Bezeichnungen, Fokusbegrenzung und Rückkehr zum Auslöser.
- Formularfehler werden textlich verbunden und nicht nur farblich dargestellt.

**Abhängigkeit:** AP-09 und AP-12

### AP-23: Konfiguration am Start vollständig validieren

**Ziel**

Fehlkonfigurationen früh erkennen und verständlich dokumentieren.

**Arbeitsschritte**

1. Alle Pflichtvariablen, Typen und gegenseitigen Abhängigkeiten beim Start prüfen.
2. Secret-Dateien, Datenbanktreiber und Datenpfade auf Lesbarkeit und Sicherheit prüfen.
3. Konfigurationsfehler als klare Startmeldung ausgeben.
4. Beispielwerte, Standardwerte, Pflichtstatus und Sicherheitswirkung in einer Variablen-Dokumentation erfassen.

**Akzeptanzkriterien**

- Der Start endet mit einer verständlichen Fehlermeldung statt eines späteren Laufzeitfehlers.
- Die Dokumentation enthält alle produktiv relevanten Variablen.
- Keine Secrets werden in Beispiel- oder Logdateien ausgegeben.

**Abhängigkeit:** Keine

### AP-24: Releases reproduzierbar und überprüfbar machen

**Ziel**

Lieferartefakte, Abhängigkeiten und Images vollständig nachvollziehbar signieren und prüfen.

**Arbeitsschritte**

1. Lockfile und Image-Digest in jedem Release festhalten.
2. Eine Software-Bill-of-Materials für Composer- und npm-Abhängigkeiten erzeugen.
3. Docker-Images mit Provenance beziehungsweise Signatur versehen.
4. Release-Images in CI auf vulnerabilitätssichere Basis prüfen.
5. Alte Images und Signaturprüfungen in der Update-Dokumentation berücksichtigen.

**Akzeptanzkriterien**

- Jedes Release besitzt eindeutige Abhängigkeiten und Image-Digests.
- SBOM und Signatur beziehungsweise Provenance sind als Releaseartefakte verfügbar.
- Ein unbekanntes oder nicht signiertes Image wird nicht automatisch aktualisiert.

**Abhängigkeit:** Keine

### AP-25: Datenschutzprozesse konkretisieren

**Ziel**

Aufbewahrung, Löschung und Auskunft über Kundendaten eindeutig beherrschbar machen.

**Arbeitsschritte**

1. Aufbewahrungsfristen für Kunden, Projekte, Logs, Backups und Archivdaten festlegen.
2. Lösch- und Anonymisierungskonzept für aktive und archivierte Datensätze dokumentieren.
3. Export-, Auskunfts- und DSGVO-Anfragen über definierte Rollen prüfen.
4. Auswirkungen von Restore und Backup auf gelöschte Daten dokumentieren.

**Akzeptanzkriterien**

- Lösch- und Exportprozesse sind für definierte Rollen reproduzierbar.
- Restore führt keine dokumentierten Löschpflichten unbemerkt zurück.
- Aufbewahrungsfristen und Verantwortlichkeiten sind für Betrieb und Dokumentation festgelegt.

**Abhängigkeit:** Keine

### AP-26: Realistische Lasttests einführen

**Ziel**

Leistung unter typischen und maximalen Betriebslasten messen und vergleichen.

**Arbeitsschritte**

1. Szenarien für Import, PDF-Erzeugung, Excel-Export, Listen und Mehrbenutzerzugriffe definieren.
2. SQLite- und PostgreSQL-Basiswerte mit realistischen Datenmengen messen.
3. PDF, OCR, E-Mail und externe API-Aufrufe separat mit Zeitlimits testen.
4. Durchsatz, Antwortzeit, Datenbankwartezeit und Speicherverbrauch erfassen.
5. Kritische Grenzwerte als wiederholbare CI- oder Wartungsprüfung festlegen.

**Akzeptanzkriterien**

- Import-, Bericht-, PDF- und Mehrbenutzerszenarien laufen automatisch oder dokumentiert reproduzierbar.
- Jede Messung nennt Datenbanktreiber, Datenmenge und Ressourcenlimits.
- Grenzwertüberschreitungen werden sichtbar und verhindern Release-Fortschritt.

**Abhängigkeit:** AP-11

### AP-27: Cloud- und NAS-Betrieb gezielt differenzieren

**Ziel**

Unterschiedliche Storage-, Lock- und Jobbedingungen im Containerbetrieb sicher abdecken.

**Arbeitsschritte**

1. Lokale SSD-, NAS-/NFS- und Cloud-Volume-Verhalten mit Sperrdateien testen.
2. Dateisperren, Schreibtimeouts und gleichzeitige Jobausführung auf NAS simulieren.
3. Storage-Fehler und langsame Dateisysteme in Jobs mit klaren Abbruchgrenzen behandeln.
4. Typische Cloud-Reverse-Proxy-Konfigurationen und Header separat testen.

**Akzeptanzkriterien**

- Doppelte Jobläufe werden über Sperren beziehungsweise atomare Zustandswechsel verhindert.
- Storage-Ausfall oder starke Latenz führt nicht zu stillen Datenverlusten.
- NAS- und Cloud-Betriebsprofile sind in Compose und Dokumentation unterscheidbar.

**Abhängigkeit:** AP-06
