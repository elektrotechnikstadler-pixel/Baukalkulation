# Lernprotokoll

Rohbefunde und Kennzahlen. Jeder gelernte Punkt wird als Eintrag in [erkenntnisse.md](erkenntnisse.md)
festgehalten. Tritt eine **Ursache zum zweiten Mal** auf, wird die Erkenntnis zusätzlich als Regel in die
passende `.md`-Datei übernommen (siehe `.github/instructions/ki-dateien.instructions.md`).

## Kennzahlen

| Zeitraum | Arbeitspakete | Ø Review-Runden | Erster Testlauf grün | Eskalationen | Zeilen Ebene 0–1 |
|---|---|---|---|---|---|
| – | 0 | – | – | 0 | – |

## Einträge

Kategorien: SQL · Sicherheit · Backup · Migration · Tests · Frontend · Struktur · Planung · Werkzeuge

| Datum | AP | Kategorie | Befund | Ursache | Anzahl | Erkenntnis (E-Nr) |
|---|---|---|---|---|---|---|
| 2026-09-29 | sicherheit | Sicherheit | Logo-Pfad aus Einstellung ungeprüft gelesen | Einstellungswert als Dateipfad | 1 | E-012 |
| 2026-09-29 | sicherheit | Sicherheit | `check` gab Einstellungen an Anonyme | fehlender Filter für nicht angemeldete Aufrufer | 1 | E-013 |
| 2026-09-29 | sicherheit | Tests | Folgetest sah alte Daten | `resetData()` verschluckt Fehler | 1 | E-031 |
| 2026-09-29 | sicherheit | Werkzeuge | Tester-Subagent ohne Rückgabe bei Gesamtlauf | langer synchroner Lauf | 1 | E-032 |
| 2026-09-29 | sicherheit | Werkzeuge | PG-Testskript lief trotz belegtem Port weiter (rechtzeitig abgebrochen) | fehlende Abbruchprüfung | 1 | E-064 |
| 2026-09-29 | sicherheit | Planung | Testdatei nicht im AP dokumentiert | – | 1 | E-070 |
| 2026-09-29 | kupferpreis | Planung | Tester legte Produktivcode an, Lauf brach ohne Bericht ab | Rollengrenze nur per Anweisung | 1 | E-071 |
| 2026-09-29 | kupferpreis | Werkzeuge | Tester/Entwickler ohne Rückgabe | lange Terminal-Läufe im Subagenten | 2 | E-032 |
| 2026-09-29 | kupferpreis | SQL | Fehlschlag konnte manuellen Wert überschreiben (Major) | Read-Modify-Write ohne Bedingung | 1 | E-003 |
| 2026-09-29 | kupferpreis | Sicherheit | Exception-Text in `fetchError`; `force` per GET | – | 1 | E-014, E-015 |
| 2026-09-29 | kupferpreis | Tests | Plausibilitätstest ersetzte alle Zeilen | – | 1 | E-033 |
| 2026-09-29 | kupferpreis | Werkzeuge | PostgreSQL-Lauf nicht möglich (Docker-Dienst beendet) | Umgebung | 1 | E-064 |
| 2026-10-01 | projektansicht | Werkzeuge | Tester-Lauf ohne Rückgabe (nur Generator angelegt) | zu großer Teilauftrag | 3 | E-032, E-072 |
| 2026-10-01 | projektansicht | Planung | Tester meldete Löschung, Reviewer schrieb nicht ins AP | Subagent-Angaben ungeprüft | 1 | E-072 |
| 2026-10-01 | projektansicht | Tests | Erkennung aus Stichprobe (Major) | fehlende Randfall-Tests | 1 | E-035 |
| 2026-10-01 | projektansicht | Frontend | Filtersumme/Zuklappzustand nach Inline-Änderung veraltet | – | 1 | – |
| 2026-10-01 | update S1 | Sicherheit | Update-Knopf sendete immer `force` (Major) | UI-Pfad nicht abgenommen | 1 | E-016 |
| 2026-10-01 | update S1 | Planung | Docker-Anleitung aktualisierte die App nicht (Major) | `build:` statt `image:` übersehen | 1 | – |
| 2026-10-01 | update S1 | Werkzeuge | CLI als root erzeugt root-eigene Cache-Datei | `exec` ohne `-u www-data` | 1 | E-065 |
| 2026-10-01 | update S1 | Tests | Zusatzmethode ungetestet | – | 1 | E-074 |
| 2026-10-01 | update S1 | Werkzeuge | Custom Agent „Tester“ nicht gefunden | Registry | 1 | E-066 |
| 2026-10-01 | update S2 | Sicherheit | Fremder Registry-Namensraum als Standard-Image (Blocker) | Platzhalter `local` | 1 | E-017 |
| 2026-10-01 | update S2 | Sicherheit | Symlink-Angriffe auf root-Sidecar (2× Major) | gemeinsames Austauschverzeichnis | 2 | E-018 |
| 2026-10-01 | update S2 | Planung | Polling nach Container-Tausch ohne Session, din1090_api ohne Wartung | Neustart/Einstiegspunkte nicht geplant | 1 | E-075 |
| 2026-10-01 | update S2 | Werkzeuge | Entwickler-Lauf ohne Bericht, Testdateien im Projektwurzelverzeichnis | großer Auftrag | 4 | E-032, E-072 |
| 2026-10-01 | release 3.0.8 | Struktur | `install.sh` nach `git clone` nicht ausführbar | Commit unter Windows mit Modus 100644 | 1 | E-078 |
| 2026-10-01 | release 3.0.8 | Struktur | 2. Instanz: Updater-Container-Name kollidiert | Installer setzte `UPDATER_NAME` nicht | 1 | E-079 |
| 2026-10-04 | sollzeit-wochentage | Planung | Architekt meldete „Hoch“-Befund (getDay-Versatz), widerlegt durch Leitstand | Subagent-Befund ungeprüft | 2 | E-072 |
| 2026-10-04 | sollzeit-wochentage | Planung | Monats-Mail: Feiertag doppelt als Ist (Major) | Soll und Ist aus unterschiedlicher Logik | 1 | E-080 |
| 2026-10-04 | sollzeit-wochentage | Tests | API-Test zu strikt auf JSON-Typ von 0 (1 roter Lauf) | – | 1 | – |
| 2026-10-04 | anleitung-zeiterfassung | Planung | Anleitung beschrieb ZE003 als Speicher-Blocker (Major) | nur Katalog statt aktivem Pfad geprüft | 1 | E-081 |
| 2026-10-04 | anleitung-zeiterfassung | Werkzeuge | PG-Testskript brach unter PowerShell 5.1 ab (`Stop` + stderr von docker) | NativeCommandError | 1 | E-082 |
| 2026-10-07 | zeiterfassung-abgleich | Planung | Stunden-Erinnerung seit DB-Umstellung wirkungslos, Anleitung beschrieb sie als aktiv (Hoch) | Cron-Einstiegspunkte bei Datenquellen-Umstellung nicht geprüft | 1 | E-083 |
| 2026-10-07 | zeiterfassung-abgleich | Frontend | Monats-Mail ohne betriebliche Feiertage; Wochenplanung ohne Wochentags-Soll (3.0.11) | duplizierte Feiertags-/Soll-Logik | 2 | E-041 → Instructions |
| 2026-10-07 | zeiterfassung-abgleich | Planung | 5 Explore-Befunde „Hoch/Mittel“ widerlegt (betriebliche Feiertage, Legacy-Typen, Cron-Typen) | Subagent-Befund ungeprüft | 3 | E-072 |
| 2026-10-07 | zeiterfassung-abgleich | Planung | Ungeplanter Benutzerfilter in der Erinnerung (Major) | Vertragsabweichung nicht gemeldet | 1 | E-084 |
| 2026-10-07 | zeiterfassung-abgleich | Planung | Übernommene Doku-Cronzeit passte nicht zur Vortagslogik (Major) | Doku-Aussage nicht gegen aktiven Pfad geprüft | 2 | E-081 |
| 2026-10-07 | zeiterfassung-abgleich | Tests | PHP↔JS-Parität ungetestet | fehlende JS-Testumgebung | 1 | E-036 |
| 2026-10-11 | projektbuchung-abgleich | Planung | 8 Schreibpfade ohne gemeinsamen Abgleich Zeiterfassung ↔ Projekt (Admin, „Jetzt importieren“, Mobil-Löschen, Reparatur, Verschieben; Hoch) | Schreib-/Einstiegspunkte nicht inventarisiert | 2 | E-086 → Instructions |
| 2026-10-11 | projektbuchung-abgleich | Frontend | Revision ohne zugehörige Daten übernommen (`dataRev`, `zeitRev`; 2× Major im Review) | blinde Übernahme serverseitiger Revisionen | 2 | E-085 → Instructions |
| 2026-10-11 | projektbuchung-abgleich | Tests | Testaufbau: Projekt-Speichern ohne `baseRev` → 409 | – | 1 | – |
| 2026-10-11 | projektbuchung-abgleich | Werkzeuge | Docker Desktop zwischen Läufen beendet, PG-Lauf neu gestartet | Umgebung | 1 | E-082 |
| 2026-10-11 | projektbuchung-abgleich (3.0.16) | Werkzeuge | Quelldatei doppelt UTF-8-kodiert veröffentlicht (Major) | PowerShell 5.1 `Get-Content -Raw` + `WriteAllText` beim Rot-Nachweis | 1 | E-087 |
| 2026-10-11 | projektbuchung-abgleich (3.0.16) | Planung | Datenverlust-Nachprüfung: Standardkategorie preiste Altbuchungen um, Handpreis überschrieben, Verschieben mit Doppelbuchungs-Risiko (3× Major) | Kategorie-/Preis-Folge und Zwei-Request-Verschieben nicht gegen Handänderungen und Teilfehler geplant | 1 | – (über E-086 abgedeckt) |
| 2026-10-12 | projektbuchung-abgleich (3.0.17) | Planung | Update laufender Installation: alte Clients überschrieben serverseitig geänderte Buchungen (Major) | Kompatibilität mit Clients der Vorversion nicht geprüft | 1 | E-088 |
| 2026-10-16 | datensicherung-nas T2 (3.0.20) | Backup | Planer wertete belegte Sicherungssperre (`gesperrt`) als Erfolg, Tageslauf `ok` ohne Sicherung (Blocker, Leitstand + Review, 1 roter Test) | Rückgabewert „nicht ausgeführt“ wie Erfolg behandelt | 1 | E-021 |
| 2026-10-16 | datensicherung-nas T2 (3.0.20) | Backup | Protokollfehler nach erfolgreichem Mailversand → `exit(1)`, keine Sperrdatei → doppelter Versand möglich (Major) | Nebenwirkung (Protokoll) im kritischen Pfad | 1 | E-022 |
| 2026-10-16 | datensicherung-nas T2 (3.0.20) | Planung | Laufende manuelle Aufträge ohne Abbruch-Erkennung (Major) | Crash-Recovery nur für `wartend` geplant | 1 | E-075 verwandt |
| 2026-11-01 | datensicherung-nas T3 | Backup | Outbox: erst senden, dann bedingt markieren → Doppelzustellung durch Planer und Watchdog möglich (Major R1/1, vom Leitstand unabhängig gefunden) | Claim vor langsamem Aufruf fehlte | 1 | E-003 (Erweiterung Kandidat) |
| 2026-11-01 | datensicherung-nas T3 | Planung | Zeitbudget nur je Eintrag statt je Empfänger; Watchdog im Healthcheck bis ≫ 5 s (Major R2/N1) | Budget an der äußeren statt an der innersten Schleife | 1 | – (Kandidat) |
| 2026-11-01 | datensicherung-nas T3 | Planung | Dauerbanner durch nie mehr versuchte Einträge > 7 Tage (Major R1/2) | UI-Hinweis aus nicht behebbarem Zustand abgeleitet | 1 | – (Kandidat) |
| 2026-11-01 | datensicherung-nas T3 | Werkzeuge | Leitstand-Hilfsskript per `Set-Content -Encoding ASCII` → `?` statt Umlauten im AP (vor dem Commit korrigiert) | PowerShell-5.1-Kodierung | 2 | E-087 → AGENTS.md |
| 2026-11-01 | datensicherung-nas T4 | Tests | `proc_close()` liefert auf PHP < 8.3 nach `proc_get_status()` den Wert −1 → jeder rclone-Aufruf „fehlgeschlagen“ (Major); lokal (Windows) und im 8.3-Image unsichtbar, im Container `php:8.2-cli` reproduziert | Prozess-Code nur auf der Entwicklungsplattform getestet | 1 | E-067 |
| 2026-11-01 | datensicherung-nas 3.0.23 | Tests | CI nach Release rot: NAS-Test legte Ordner neben dem Repository an, auf dem Runner unter `/home` (gesperrt); lokal und Docker unter `/app` grün → Folge-Patch 3.0.24 nach Rückfrage (Schleifenbremse) | Testpfad-Annahme nur auf der Entwicklungsplattform geprüft | 2 | E-067 → tests.instructions.md |
| 2026-11-01 | datensicherung-nas T4 | Sicherheit | Ausgelagerter Pfad als Vorfahr von `data/` bzw. Systempfad → Geheimnisse auf die NAS (Major) | admin-steuerbarer Quellpfad ohne Vorfahren-Sperre | 1 | E-026 |
| 2026-11-01 | datensicherung-nas T4 | Planung | Leitstand-Vorgabe `**/secret.key` griff in rclone nicht im Wurzelordner (Major) | Filtersemantik nicht gegen echtes Werkzeug geprüft | 1 | E-026 |
| 2026-11-01 | datensicherung-nas T4 | Planung | Manueller Lauf überschrieb/setzte den Tageslauf → automatischer Lauf entfiel (Major, 2 Runden) | Zustandsfelder auch aus Nicht-Tageslauf-Pfaden geschrieben | 2 | E-027 → php-backend.instructions.md |
| 2026-11-01 | B1 gesamtuebersicht-filter | Frontend | Unterprojekte bei String-`parentId` doppelt summiert (Major, Runde 1) | typstrenger ID-Vergleich DOM ↔ Daten | 1 | E-096 |
| 2026-11-01 | B1 stundenerfassung-bearbeiten | Planung | Plan nahm an, der Desktop könne gar nicht bearbeiten; die Stundenauswertung konnte es schon, nur die eigene Erfassung nicht – vor der Umsetzung mit dem Nutzer geklärt | Architekt-Befund nicht an der Fundstelle geprüft | 3 | E-072 |
| 2026-11-01 | B1 | Werkzeuge | Entwickler-Abbruch (402) mit halbfertigem Stand; GPT-5.5 nicht verfügbar; Modell-Selbstauskunft widersprüchlich; Reviewer schrieb Runde 1 nicht ins AP | Umgebung / Subagent-Zuverlässigkeit | 1 | E-097, E-072 |
| 2026-11-19 | testabdeckung-klicktests B0 | Sicherheit | `@mkdir()` im neuen Coverage-Prepend (Blocker, Runde 1) | `@`-Operator trotz Regel neu eingeführt | 1 | E-063 |
| 2026-11-19 | testabdeckung-klicktests B0 | Werkzeuge | Makefile-`test-cov` prüfte Coverage-Treiber nur isoliert, übergab das Flag nicht an den eigentlichen PHPUnit-Lauf → leere Coverage trotz grünem Check (Blocker, 2 Runden: Runde 2 Check fehlte ganz, Runde 3 Flag fehlte am Hauptaufruf) | Windows-`.ps1` und Linux-`Makefile`-Äquivalent nicht 1:1 abgeglichen | 1 | E-098 |
| 2026-11-19 | sammel-aenderungen B1 | Tests | Statische CSS-/HTML-Strukturtests koppeln an exakte Werte (45 %, 160px) und Deklarationsreihenfolge – brüchig bei kosmetischem Tuning (Hinweis Reviewer) | Testaussage an Implementierungsdetails statt an Struktur ausgerichtet | 1 | – (Kandidat) |
| 2026-11-19 | sammel-aenderungen B1 | Frontend | Eingeklappter Sidebar-Bereich behielt `flex:1`/`min-height` → Leerraum unter dem Toggle (Minor, Korrekturrunde 2) | Collapse-Zustand bei neuer Flex-/min-height-Konstruktion nicht mit abgenommen | 1 | – (Kandidat) |
| 2026-11-19 | sammel-aenderungen B2a | Sicherheit | Formular-IDOR `renderBelegPdf` und `generate_zugferd` ohne Sichtbarkeitsprüfung (2× Major R1); Typwechsel Angebot↔Rechnung per `save_rechnung` (Minor R2, vorbestehend) | Objektrechte am Request statt am gespeicherten Datensatz geprüft; nur die in der Nutzerfrage genannten Zugriffswege bedacht | 2 | E-099 |
| 2026-11-19 | sammel-aenderungen B2a | Sicherheit | Korrektur ersetzte in `kannSchnellnotizSehen()` einen Freigabezweig per `return false` → zugewiesene Notizen nicht mehr bearbeitbar (Minor R2, Regression) | Zusatzbedingung in eine „A oder B oder C“-Kette als Ersatz statt als weitere Bedingung eingefügt | 1 | – (Kandidat) |
| 2026-11-19 | sammel-aenderungen B2a | Werkzeuge | Commit-Nachricht über PowerShell-Here-String → `node -` gepiped: Umlaute als `?` committet (vor Push per `--amend` korrigiert) | PowerShell 5.1 kodiert Pipes zu nativen Programmen als ASCII | 3 | E-087 (bereits AGENTS.md; gilt auch für Pipes an `node -`) |
| 2026-11-26 | lexoffice-schnittstelle (Planung) | Planung | Nutzervorgabe: künftig alles tokensparend; Tests und Prüfläufe sollen keine Tokens mehr verbrauchen | Prüfläufe/Tests wurden von Subagenten gestartet, Logs gelesen und Tests einzeln angepasst; kein einzelner Prüfaufruf mit Kurzausgabe | 1 | E-037, E-100 |
| 2026-12-01 | sammel-aenderungen B2b | Sicherheit | `mustChangePassword`-Sperre in `api.php` liegt hinter dem `action=module`-Zweig → DIN mit Pflicht-Passwortwechsel über den Modul-Weg erreichbar (Minor, vorbestehend; → B2c) | globale Sperre nicht für jeden Dispatch-Zweig geplant | 2 | E-075 (erweitert) |
| 2026-12-01 | sammel-aenderungen B2b | Werkzeuge | Entwickler-Aufruf durch Sitzungsunterbrechung abgebrochen; übrig gebliebener Testcontainer `bk-pg-test` blockierte Port 55432; `powershell -File … -PhpUnitArgs 'a','b'` übergab das Array als einen String | Umgebung; `-File` bindet Arrays nicht | 1 | E-097 (Rest selbst ergänzt) |
| 2026-12-01 | sammel-aenderungen B2c | Tests | Klassifizierungs-Wächter prüfte nur Vollständigkeit der Routenliste, nicht ob „schreibend“ wirklich 405 liefert; `≠ 405`-Positivtests leerten die Lückenliste auch bei 500 (Minor + Hinweis, vor Commit behoben; fand dabei 500 in `save_dashboard_item`) | Wächter gegen Liste statt gegen Verhalten | 1 | – (Kandidat) |
| 2026-11-26 | lexoffice-schnittstelle (Planung) | Planung | Rechnungen ohne Leistungsdatum (Pflichtangabe § 14 UStG) erst bei Schnittstellenplanung bemerkt | Pflichtfelder externer Zielsysteme nicht gegen das eigene Datenmodell geprüft | 1 | – (Kandidat) |
| 2026-11-26 | lexoffice-schnittstelle (Planung) | Planung | Nutzerwunsch „Abschläge nach Lexware übertragen“: Abschlags- und Schlussrechnungen sind per API nur lesbar – vor dem Plan an der Doku geprüft, Lösung über Angebot + Rückspiegel | Schreibbarkeit je Objekt einer Fremd-API nicht selbstverständlich | 1 | E-095 (bestätigt: Fakten externer Werkzeuge vor dem Vertrag prüfen) |
| 2026-11-26 | lexoffice-schnittstelle (Planung) | Werkzeuge | Node-Hilfsskript per Here-String-Pipe mit Umlaut im Regex → Syntaxfehler, nichts geschrieben; mit ASCII-Escapes wiederholt | PowerShell 5.1 kodiert Pipes an `node -` als ASCII | 4 | E-087 (Hilfsskripte nur ASCII bzw. `\u`-Escapes) |
| 2026-11-26 | lexoffice-schnittstelle B1 | Sicherheit | Profil der Verbindungsprüfung blieb nach Schlüsselwechsel stehen → `modus_setzen` mit ungeprüftem Schlüssel möglich (Major R1) | abhängige Einstellung beim Ändern ihrer Grundlage nicht zurückgesetzt | 1 | – (Kandidat) |
| 2026-11-26 | lexoffice-schnittstelle B1 | Backup | `verbindung_testen` schrieb nach dem langsamen Aufruf den Gesamtstand der Einstellungen bzw. das Profil eines inzwischen ersetzten Schlüssels zurück (Minor R1 + Hinweis R2) | ungeprüftes Schreiben nach langsamem externem Aufruf | 2 | E-003 → php-backend.instructions.md |
| 2026-11-26 | lexoffice-schnittstelle B0 | Tests | `pruefen.mjs` wertete nur den Logtext aus – „OK, but there were issues!“ mit Exit 1 wäre GRÜN gewesen (Minor R1) | Exit-Code des Werkzeugs nicht ausgewertet | 1 | – (Kandidat) |
| 2026-11-26 | lexoffice-schnittstelle B1 | Werkzeuge | Docker Desktop lief nicht, PG-Lauf zunächst rot; gestartet, nur PG-Teil wiederholt | Umgebung | 1 | E-092 |
| 2026-11-27 | lexoffice-schnittstelle B2 | Backup | Claim nur im Anlege-Pfad: manuelles Verknüpfen ohne Claim, Abschluss als unbedingter UPSERT, `uebertragen` wurde neu beansprucht → Dublette bei Parallelität möglich (2× Major R1, Claim-Pfade ungetestet) | nicht alle Schreibpfade derselben Tabelle über denselben Claim geführt; Timeout-Pfad ohne Aufzeichnung | 3 | E-003 (erweitert) |
| 2026-11-27 | lexoffice-schnittstelle B2 | Tests | Testfehler: Kunde im Filter-Callback nach dem Laden angelegt | Seiteneffekt in Assertion | 1 | – |
| 2026-11-27 | lexoffice-schnittstelle B2 | Werkzeuge | Docker Desktop erneut beendet zwischen Sitzungen | Umgebung | 2 | E-092 (Kandidat: `pruefen.mjs --pgsql` startet Docker selbst) |
| 2026-11-27 | lexoffice-schnittstelle B4 | Tests | „Eine Rechenquelle“ nur für den Einzelpreis, nicht für die Rundung → Export und Lexware wichen um Cent ab; Fallliste nur mit glatten Werten (Major R1) | gemeinsame Rundungsfunktion fehlte; keine krummen Werte in Falllisten | 1 | E-086 (Ergänzung Kandidat) |
| 2026-11-27 | lexoffice-schnittstelle B4 | Tests | Negative Mengen (Gutschriften) still verworfen (Major R1) | Fallliste ohne negative Mengen | 1 | – (Kandidat: Falllisten immer mit krummen, negativen und Nullwerten) |
| 2026-11-27 | lexoffice-schnittstelle B4 | Tests | Testerwartung 403 statt 404 (Admin sieht alle Projekte) | Rechte-Annahme im Test | 1 | – |
| 2026-11-27 | lexoffice-schnittstelle B5 | Tests | Bezahlte Lexware-Beträge nur in `recalc()` eingerechnet – Übersicht, Exporte und Auswertung lasen `b.abschlaege` direkt (3× Major R1) | abgeleitete Summe ohne zentrale Lesefunktion; Leser nicht per Suche vollständig erfasst | 2 | E-086 (bestätigt: alle Leser einer Summe über eine Funktion) |
| 2026-11-27 | lexoffice-schnittstelle B5 | Backup | 404 gab jeden Beleg frei (auch fertiggestellte) → Doppelabrechnung möglich; nach Korrektur löste der zweite Abgleich am bereits gelöschten Entwurf einen Fehler aus | Freigabe nicht an den bisherigen Status gebunden; Endzustand erneut abgefragt | 1 | – (Kandidat: Statusübergänge nur aus erlaubtem Vorzustand, Endzustände nicht neu abfragen) |
| 2026-11-27 | lexoffice-schnittstelle B6 | Tests | Planer-Job ohne Ausbleiben-Alarm fing nur Fachfehler – andere Ausnahmen hätten die Ampel grün gelassen (Minor R1) | Job-Fehlerpfad nicht auf `\Throwable` ausgelegt | 1 | – (Kandidat: Planer-Jobs ohne Frist halten jede Ausnahme im Jobstatus fest; E-022 regelt nur die Schritt-Trennung) |
| 2026-11-27 | lexoffice-schnittstelle B6 | Planung | „Nur offene Datensätze abfragen“ schloss bezahlte Belege ohne Zahlungsdatum aus → Datum nie nachgeholt; Aktivität an geprüftes Profil gekoppelt → Job pausierte still nach Schlüsselwechsel (Minor R1) | Endzustand-Filter ohne Ausnahme für nachzuladende Felder; Abschalten statt Melden | 1 | – (Kandidat: Endzustand-Regel nennt nachzuladende Felder; Hintergrundjobs melden statt still zu pausieren) |
| 2026-11-27 | lexoffice-schnittstelle B6 | Tests | Testdaten auf „2000-01-01“ zurückdatiert → Planer räumte die Meldung als zu alt auf, Test rot | Aufräumregeln anderer Planer-Schritte beim Zurückdatieren nicht bedacht | 1 | – |
| 2026-12-01 | lexoffice-schnittstelle (Nachtrag) | Planung | Fehlerantworten für Angebote/Rechnungen nicht ausgewertet: Lexware nutzt je Endpunkt ein anderes Fehlerformat (`IssueList` vs. `details`); Aufzeichnung war im falschen Format angelegt und hat das verdeckt | Fehlerformat der Fremd-API nur für einen Endpunkt geprüft; Aufzeichnung nicht aus der Doku je Endpunkt abgeleitet | 1 | E-095 (bestätigt: Fakten externer Werkzeuge je Endpunkt prüfen; Aufzeichnungen aus der Doku) |
| 2026-12-01 | lexoffice-schnittstelle (Nachtrag) | Backup | Hinweistext „in Lexware wurde nichts angelegt / erneut übertragen“ auch nach Zeitüberschreitung nach dem Versand (Major R1) – hätte zum Doppelbeleg verleitet | Oberflächentexte nicht am Versandzustand ausgerichtet | 1 | E-022 (Kandidat Ergänzung: Texte nach evtl. erfolgtem externem Schreiben behaupten nie „nichts angelegt“) |
| 2026-12-01 | lexoffice-schnittstelle (Nachtrag) | Sicherheit | Sprungknopf „Kunde bearbeiten“ nur mit Leserecht bzw. ohne Prüffunktion angezeigt (Minor R1) | Recht der Zielaktion nicht geprüft | 1 | – (Kandidat: Sprungknöpfe prüfen das Schreibrecht des Ziels; ohne Prüffunktion kein Knopf) |
| 2026-12-01 | lexoffice-schnittstelle (Nachtrag) | Werkzeuge | Parallele uncommittete Arbeit (AP-20261119) im selben Arbeitsverzeichnis machte den gezielten Lauf rot (EndpunktInventar) und mischte sich in index.html/sw.js | gemeinsames Arbeitsverzeichnis | 2 | – (bewährt: eigener `GIT_INDEX_FILE` + `commit-tree`, Prüflauf im Worktree mit Junction auf `vendor`) |
| 2026-12-01 | sammel-aenderungen B2d | Sicherheit/Backup | Anzeige-Token per `save_settings` lösch-/setzbar (Major R1); vorbestehend: mobiler Gleitzeit-Pfad löschte `smtp_pass`/API-Keys (Datenverlust, in Korrekturrunde 2 behoben) | „leer = löschen“ für Geheimnisse; Client sendet alle Einstellungen | 2 | E-010 (erweitert) |
| 2026-12-01 | sammel-aenderungen B2d | Planung | Server-Zeitfenster der Wochenplan-Anzeige deckte das Blättern im Client nicht ab → leere Wochen bei „Verbunden“ (Major R1) | Fenster nicht aus allen Navigationswegen der Oberfläche abgeleitet | 1 | – (Kandidat) |
| 2026-12-01 | sammel-aenderungen B2d | Werkzeuge | Entwickler brauchte ~3,5 h (391 Aufrufe) für ein breites Bündel mit 3 Teilfunktionen + 2 Korrekturrunden; Schätzung 20–40 Min. deutlich verfehlt | Bündel zu breit geschnitten; jede Testrunde 3–8 Min. | 1 | – (Kandidat: Bündel mit > 2 Teilfunktionen weiter schneiden) |
| 2026-12-01 | lexoffice-schnittstelle (v3.0.31–3.0.33) | Planung | Rundung der Einzelpreise auf 2 Stellen auf Verdacht ausgeliefert – Ablehnung blieb; Ursache (Kontakt ohne Rechnungsadresse) erst über das neue Server-Log gefunden | Fix ohne konkrete Fehlermeldung der Fremd-API | 1 | E-102 |
| 2026-12-01 | lexoffice-schnittstelle (v3.0.31) | Werkzeuge | Release-Lauf hing auf `action_required` → Version vom Updater nicht erkannt | Freigabe des Workflow-Laufs nicht geprüft | 2 | E-103 |
| 2026-12-01 | lexoffice-schnittstelle (v3.0.33) | Werkzeuge | Testmüll `tests\tmp\nas-tests-data/…` (Linux-Lauf, Backslash-Pfad) versehentlich committet; `.gitignore` ergänzt, Tag verschoben | `git add -A` ohne Blick auf `git status` | 1 | – (Kandidat) |
| 2026-12-01 | lexoffice-schnittstelle (v3.0.34) | Werkzeuge | `script.js` geändert, `script.min.js` beim Release fast nicht neu gebaut | Build-Schritt nicht im Release-Ablauf verankert | 1 | E-103 |
| 2026-12-01 | lexoffice-schnittstelle (v3.0.35) | Planung | Bezahlte Lexware-Belege brutto von der Netto-Projektsumme abgezogen (vom Nutzer bemerkt); interne Rechnungen ebenso (unverändert, offen) | Steuerbasis der verrechneten Summen nicht festgelegt/geprüft | 1 | E-101 |
| 2026-12-01 | sammel-aenderungen B3–B6, B8 | Planung | Vier Bündel parallel durch Subagenten in einem Arbeitsverzeichnis (gezielte Edits, keine Konflikte); ohne eigene Review-Runde (§5) direkt released | Nutzerwunsch Release am selben Tag | 1 | – (Kandidat: Review nachholen) |
| 2026-12-01 | sammel-aenderungen Review (nachgeholt) | Migration | Umstellung einer Summe auf ein anderes Feld (`brutto` → `netto`) ohne Korrektur gespiegelter Altdaten im Endzustand – Doppelabzug bis zum manuellen Abgleich (Major) | Rechenregel geändert, Bestandsdaten nicht nachgezogen | 1 | – (Kandidat: Regeländerung an gespeicherten Werten immer mit Migration/Neuabgleich) |
| 2026-12-02 | v3.0.41 | Frontend | JS-SyntaxError in `aufmass.js`/`lager.js` beim Nutzer, Dateien im Repo fehlerfrei – Fehlerzeile = Dateiende | abgeschnittene Übertragung wurde vom Service Worker ungeprüft cache-first gespeichert (Folge von E-106: gzip-Antworten gelten ohne Längenprüfung als vollständig) | 2 | E-107 |
