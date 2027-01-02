# AP-20261225-januar-roadmap-und-email: Gemeinsames Arbeitspaket Januar 2027 – Fahrplan (AP-01 … AP-27) und Zusatzmodul E-Mail (EM-1 … EM-8)

| Feld | Wert |
|---|---|
| Status | geplant (Bau und Abnahmetest ab Januar 2027; jedes Teilpaket braucht eigene Freigabe G1) |
| Typ | Sicherheit · Refactoring · Modul · Doku |
| Testläufe rot | – |
| Review-Runden | – |
| Commit | – |

## 1. Auftrag

> Nutzer (2026-12-25): Das E-Mail-Arbeitspaket und den Fahrplan „Verbesserung Baukalkulation“
> (AP-01 … AP-27) zu **einem** gemeinsamen, sinnvollen Arbeitspaket für Januar 2027 zusammenführen:
> gemeinsame Gesamtreihenfolge nach Abhängigkeit und Priorität, Wochenplan Januar 2027, Gesamtaufwand,
> Release-Aufteilung, Überschneidungen auflösen (`src/Auth.php`, `public/script.js`, Migrationen, Lizenz,
> Vite-Umstieg), doppelte Punkte zusammenführen, eindeutige Nummerierung (Fahrplan `AP-xx` bleibt,
> E-Mail-Aufgaben als `EM-x.y`), Definition of Done, Risiken, offene Punkte außerhalb des Arbeitspakets.
> Keine Inhalte der Originale verlieren. Dieses AP ist **nur Planung** – es entsteht kein Code.

**Herkunft (beide Ursprungsdateien sind durch dieses AP ersetzt und per `git rm` entfernt; Verlauf in Git):**

| Ursprung | Commit | Verbleib in diesem AP |
|---|---|---|
| `AP-20261221-roadmap-verbesserung.md` (Fahrplan AP-01 … AP-27, 527 Zeilen) | `1e1d94b` (origin/main) | vollständig in **Anhang A** (2.14); Überschriften um drei Ebenen eingerückt, Text unverändert |
| `AP-20261219-email-modul.md` (Zusatzmodul E-Mail, Phasen 1–8, 421 Zeilen) | `95e6abb` (zuvor `fc12498`) | vollständig in **Anhang B** (2.15), mit eindeutiger Nummerierung (siehe 2.1) und dem Abgleich mit der Vite-Leitlinie (siehe 2.2) |

Bestehende Verweise auf die Ursprungsdateien (`AGENTS.md`, `.github/ki/erkenntnisse.md` E-110, `CHANGELOG.md`,
`AP-20261221-vite-umstieg.md`) zeigen jetzt auf dieses AP.

## 2. Plan

**Freigabe G1:** ☐ durch Nutzer am … (Gesamtplan 2.3 – 2.13). Fahrplan-Teilpakete (AP-xx) und E-Mail-Releases
(EM-Release A … E) werden zusätzlich je einzeln freigegeben (Fahrplan-Vorgabe: je Teilpaket eigenes AP-Dokument
`AP-JJJJMMTT-roadmap-apNN-kurzname.md` mit Ist-Abgleich).

### 2.1 Nummerierung und Begriffe

| Bereich | Schreibweise | Beispiel |
|---|---|---|
| Fahrplan-Teilpakete | unverändert `AP-01 … AP-27` | `AP-02` CSRF-Token |
| E-Mail-Aufgaben | `EM-<Phase>.<Nr>` (Originalnummer + Präfix) | `EM-1.2` Rechte und Schalter |
| E-Mail-Phasen / -Releases | `EM-Phase 1 … 8`, `EM-Release A … E` | `EM-Release A` = Lesen und Zuordnen |
| E-Mail-Abschnitte des Originals (frühere 2.1 … 2.16) | `EM-S.1 … EM-S.16` | `EM-S.6` Teilaufgaben |
| E-Mail-Entscheidungen / Fragen / offene Punkte | `EM-E1 … EM-E8`, `EM-F1 … EM-F6`, `EM-O1 … EM-O14` | `EM-O8` Azure-Registrierung |
| Vite-Stufen | `V0 … V5` laut `AP-20261221-vite-umstieg.md` | `V1` Ladeweg |
| Gesamtplan | Konflikte `K1 …`, Wellen `W0 …`, Gesamt-Releases `R1 …`, Entscheidungen `G-1 …` | `K1` Frontend |
| Erkenntnisse | `E-nnn` unverändert (`.github/ki/erkenntnisse.md`) | `E-109` |

### 2.2 Frontend nach Vite-Leitlinie (Pflichtabschnitt der Vorlage; Abgleich mit AP-20261221-vite-umstieg 2.4a, E-109)

Das E-Mail-Frontend ist laut Vite-AP der **erste neue Frontend-Bereich nach der Leitlinie** (Commit `d42227b`). Der
ursprüngliche E-Mail-Plan sah `public/modules/email/email.js|.css` mit `?v=`-Cache-Busting vor. Das gilt nicht mehr:

| Punkt | Entscheidung für Anhang B |
|---|---|
| Ort | `modules/email/frontend/` als **ES-Module** (Einstieg z. B. `index.js`, `email.css`, Hilfsmodule); Modul hat ein `module.json`, deshalb Variante `modules/<name>/frontend/` aus Vite-AP 2.4a |
| Build | eigener Entry in `vite.config.js`; Laden per dynamischem `import()` aus `public/script.js` (nur beim Öffnen des Mail-Bereichs); **keine neuen Funktionen in `script.js`/`mobile.html`**; Brücke zu `onclick`-Aufrufen nur über eine explizite `window`-Liste |
| Cache-Busting | Hash-Dateinamen + `manifest.json` (Vite-Stufe **V1**); `?v=`/`sw.js` `CACHE_VERSION` nur für noch nicht umgezogene Altdateien. V1 ist daher **Vorbedingung** für die Frontend-Aufgaben EM-1.8, EM-2.14 ff. (Wochenplan 2.7); V0 (Altlasten, Test „referenzierte `dist/`-Dateien existieren“) wird im selben Zug miterledigt, falls nicht vorher umgesetzt |
| Altstellen | vorhandene Mail-Dialoge im Frontend (Fundstellen per grep `send_rechnung`, `send_angebot`, `send_vde`, `send_din1090`) wandern in dasselbe Modul, **sobald EM-Phase 3 (EM-3.9) sie ändert**; solange EM-3.9 (optionale Protokollierung der Systemmails) nicht gebaut ist, bleiben sie unverändert (Begründung: kein Eingriff in die Versandlogik) |
| Mobil | `mobile.html` ist nicht Teil des E-Mail-Moduls (Abgrenzung EM-S.1); kein gemeinsamer Teil nach `src/frontend/shared/` nötig |
| Tests | Logik (Adressprüfung, Vorlagen/Platzhalter, Anhangsliste, Filter/Sortierung) als `tests/js/email-*.test.mjs` per `import`, Fälle als Daten; Backend PHPUnit SQLite + PostgreSQL mit Fake-IMAP/-SMTP (E-034, E-037); Klicktest `tests/e2e/email.spec.mjs` + Kapitel in `anleitung-abdeckung.json` **nur auf ausdrückliche Aufforderung** (AGENTS.md; Vite-AP 2.5 Nr. 5: Freigabe eines Umzugsschritts gilt als Aufforderung für die genannten Kapitel) |
| Anleitung | neues Kapitel in `public/bedienungsanleitung.html` (E-081) |

Die Aufgaben EM-1.8, EM-2.14, EM-2.15, EM-3.7, EM-3.8, EM-4.4, EM-4.5, EM-5.9 und EM-7.6 in Anhang B sind entsprechend
angepasst (Dateien `modules/email/frontend/**`, `vite.config.js`; Anpassung dort mit „Abgleich Vite“ gekennzeichnet).
`AP-09` (Legacy/Vite konsolidieren), `AP-10` (Lazy Loading) und `AP-22` (Barrierefreiheit) laufen laut Fahrplan-
Einordnung als Stufen des Vite-AP; das E-Mail-Modul liefert dafür den ersten Referenzbereich.

### 2.3 Überschneidungen und Konflikte – Auflösung

| Nr | Stelle | Konflikt / Überschneidung | Auflösung |
|---|---|---|---|
| K1 | Frontend-Struktur | E-Mail-Plan: `public/modules/email/` + `?v=`; Vite-AP/E-109: neuer Code als ES-Modul | siehe 2.2: `modules/email/frontend/`, V0/V1 vorher; `script.js` nur dynamischer `import()` |
| K2 | `AP-12` (Klicktests in CI) ↔ E-Mail-Klicktests | Fahrplan: Klicktests automatisch in Push-/PR-CI; AGENTS.md: nur auf Aufforderung | AGENTS.md gilt (Fahrplan-Einordnung); E-Mail-Klicktest nur auf Anforderung; `AP-12` vor Start mit Nutzer klären (G-4) |
| K3 | `AP-02` CSRF-Token ↔ E-Mail-API | alle POST-Aktionen zentral geschützt; Modul-API läuft hinter `public/api.php`; **Ausnahme-Kandidat:** `oauth_callback` (EM-7.2) ist ein Browser-Redirect von Microsoft (GET) | `AP-02` zuerst. Das E-Mail-Frontend nutzt ausschließlich die zentrale API-Aufruffunktion (Token wird automatisch gesendet). `oauth_start` bleibt POST mit CSRF-Token; `oauth_callback` wird in der Ausnahmeliste von `AP-02` ausdrücklich geführt und ist durch serverseitig gespeicherten `state` + PKCE gebunden (nur Token-Speicherung, sonst keine Änderung; E-015 dokumentierte Ausnahme) |
| K4 | `AP-04` (zentrale Upload-/Dateivalidierung) ↔ EM-2.10, EM-2.11, EM-3.3, EM-4.6 | doppelte Prüfung (Größe, MIME, Dateiname, Pfad, Quoten) | `AP-04` liefert die gemeinsame Komponente (Größe, MIME/Inhalt, Dateiname, Pfadauflösung nur in erlaubten Datenverzeichnissen, Besitz-/Modul-/Rollenprüfung, Quoten, Temp-Bereinigung). `AnhangSpeicher` (EM-2.10) und `ProjektDokumente` (EM-4.6) sind dünne Adapter darauf; Reihenfolge: `AP-04` vor EM-2.10. Anhangs-Download (EM-2.11) nutzt die zentrale Download-Prüfung; fachliche Limits (Anhang 25 MB, Nachricht 50 MB, Lexware 5 MB) bleiben modulspezifisch |
| K5 | `AP-05` (Fehlermodell, Request-ID, Audit, Header) ↔ E-Mail-Fehlercodes/Audit | E-Mail definiert feste Fehlercodes (E-014) und eigenes Audit | bis `AP-05` fertig: Modulmuster (`lexoffice`). Danach Umstellung der E-Mail-Aktionen auf Request-Kontext/Antwortform (Anschlussaufgabe, ≤ 0,5 T, vor `EM-Release B`); Request-ID zusätzlich in `email_ki_protokoll` und Job-Protokoll (`AP-17`) |
| K6 | `AP-06` (Langläufer aus dem Request) ↔ EM-2.5/EM-2.6 | beide führen Jobs mit Status/Wiederholung ein | E-Mail-Abruf ist bereits als eigener Prozess `bin/console email:abruf` (Muster `NasJob`, EM-E1) geplant und wird **erster Nutzer/Referenz** von `AP-06`; Status nutzt `JobProtokoll`/`Ueberwachung::JOBS`. `AP-06` darf `JobProtokoll` nur additiv ändern; Rechnungs-PDF-Textprüfung (EM-5.4) bleibt synchron, solange innerhalb der Limits |
| K7 | `AP-07` (Dispatcher in Controller) ↔ Modul-Routen | Aufteilung von `public/api.php` darf Modul-Routen nicht ändern | Modul-Dispatch (`ModuleLoader`, `modul_*` → 403, dann `requirePerm`) bleibt Kompatibilitätsebene; E-Mail-Routen sind Teil der Route-Kompatibilitätstests von `AP-07`; keine E-Mail-Logik in `api.php` |
| K8 | `src/Auth.php` / `public/script.js` (Rechte, Einstellungen, Geheimnisse) | gleichzeitige Änderungen: `AP-01` (Login/Sperre), `AP-03` (Secrets/Webhooks), EM-1.2 (Rechte `canEmail*`, `modul_email`), EM-7.1 (`ms_oauth_*` in `SECRET_SETTINGS`), EM-8.2 (KI-Schalter) | Reihenfolge `AP-01` → `AP-02` → EM-1.2 → `AP-03` → EM-7.1 → EM-8.x; **je Aufgabe ein eigener Commit**, jede Änderung an `script.js` danach `npm.cmd run minify`; Rechte-Block (Rollenblöcke, Beschriftung, Gruppe „E-Mail“) und `SECRET_SETTINGS`-Liste sind getrennte Stellen → kleine Diffs, vor jeder Aufgabe `git fetch` + Rebase |
| K9 | Migrationen / Backup-Fixture | neue Phinx-Migrationen aus `AP-01` (z. B. Sperrfrist), `AP-04` (Quoten), `AP-06` (Jobs), `AP-11` (Indizes), `AP-20`, EM-1.3 (E-Mail-Tabellen); Backup-Fixture EM-1.4 (E-022: Version vorübergehend anheben) | je Aufgabe eigene Migration (nur neu, `legacy_baseline`/`LegacySchema.php` nie ändern), Zeitstempel in Bau-Reihenfolge; die **Backup-Fixture** wird **je Welle nach der letzten Migration** neu erzeugt (EM-1.4 in W1), alte Fixtures bleiben importierbar (Abwärtskompatibilität) |
| K10 | Lizenz / Tier | `email` braucht Lizenzeintrag; `AP-24`/`AP-20` berühren Lizenz/Release | nur eine Stelle: EM-1.1 (`module.json` `tier` `professional`, `license.example.json`); im Professional-Paket inkludiert; Lizenz-Tests laufen gesammelt mit `AP-07` |
| K11 | `Dockerfile.app` / Crontab / Composer | neue Crontab-Zeile (EM-2.6), `webklex/php-imap` (EM-2.1), ggf. `league/oauth2-client` (EM-7.1) ↔ `AP-18` (Update/Rollback), `AP-24` (SBOM, Lockfile) | neue Abhängigkeiten werden in `composer.lock` und der späteren SBOM (`AP-24`) erfasst; Image-Änderung im Release-Hinweis (`AP-18`, EM-O11) |
| K12 | `NasAbgleich`, Backup, `data/email/` | `AP-15`/`AP-19`/`AP-27` ↔ EM-F3/EM-F4 | Entscheidung EM-F3/EM-F4 vor EM-Release A; `data/email/` in Restore-Probe (`AP-15`) ausdrücklich ausnehmen oder einbeziehen (Doku) |
| K13 | Mail-Versand | Vite-AP: Mail-Dialoge in ein Modul; E-Mail-Modul: Systemmails unverändert (EM-3.9 optional) | siehe 2.2 „Altstellen“; kein Umbau ohne EM-3.9 |

### 2.4 Doppelte Punkte – zusammengeführt

| Thema | Fahrplan | E-Mail | Zusammenführung |
|---|---|---|---|
| Datenschutz / Aufbewahrung / Löschkonzept | `AP-25` | EM-O1, EM-O2, EM-F5 | **ein** Konzept: Teil „Mail“ (Aufbewahrung lokaler Kopien, Mitarbeiterhinweis private Konten, Löschkonzept) wird als Dokumentationsaufgabe **vor EM-Release A** vorgezogen (Wochenplan W3); der Rest von `AP-25` folgt später und übernimmt das Ergebnis |
| Doku / Betriebsabläufe | `AP-14` | EM-6.6, EM-O11, EM-O12 | EM-6.6 liefert Modulteil (CHANGELOG, `docs/`, Bedienungsanleitung); `AP-14` übernimmt Querschnitt (Update-, Restore-, Secret-Rotation) und verweist darauf |
| Langläufer/Jobs | `AP-06` | EM-2.5, EM-2.6, EM-5.10 | siehe K6 |
| Fehler-/Audit-/Request-Modell | `AP-05`, `AP-17` | EM-1.7 (Fehlercodes), EM-1.6/EM-5.7 (Audit) | siehe K5; Correlation-ID ab `AP-17` in E-Mail-Job-Protokoll |
| Browser-Qualität / Klicktests | `AP-12` | EM-6.7, Klicktest `email.spec.mjs` | siehe K2 |
| Restore-Proben | `AP-15` | EM-6.5, EM-1.4 | E-Mail-Tabellen und „Passwort neu eingeben“ (EM-O4) fließen in die Restore-Probe ein |
| Lasttests / NAS | `AP-26`, `AP-27` | EM-O3, EM-O5 (NAS unkritisch) | E-Mail-Abruf, PDF-Text (EM-5.4) und externe API als Szenarien in `AP-26`; NAS-Sperren für `email_abruf.lock` in `AP-27` |
| Konfigurationsvalidierung | `AP-23` | neue Einstellungen (`ms_oauth_*`, Trockenlauf, KI-Limits) | neue Einstellungen werden in die Variablen-Dokumentation von `AP-23` aufgenommen |
| Webhooks/Secrets | `AP-03` | `SecretBox`-Spalten (EM-E2), Token (EM-7.3) | Secret-Handling einheitlich (nie in Logs/API, `*_gesetzt`); `oauth_callback` nicht als Webhook behandeln (K3) |
| Metriken | `AP-16` | Job `email_sync`, Abruffehler | Metriken ohne Mailadressen/Pfade als Labels (Fahrplan-Kriterium) |
| Frontend-Umbau | `AP-09`, `AP-10`, `AP-22` | EM-Frontend | siehe 2.2: Vite-Stufen, kein Parallelaufbau |

### 2.5 Gesamtreihenfolge (nach Abhängigkeit und Priorität)

Grundsatz: Sicherheit zuerst (Fahrplan), Frontend-Voraussetzungen (V0/V1) vor dem ersten E-Mail-Frontend, Daten- und
Rechtefundament des Moduls vor Funktionen, riskante Funktionen (Versand, Upload, KI) spät.

| Welle | Zeitraum (Plan) | Inhalt (Reihenfolge) | Begründung / Abhängigkeit |
|---|---|---|---|
| W0 | Januar, Woche 1 | `AP-01` ✅ (2027-01-01, `AP-20270101-roadmap-ap01-login-sperren`), `AP-02` ✅ (2027-01-01, `AP-20270101-roadmap-ap02-csrf-token`), `V0` | Sicherheit; `AP-02` vor allem neuen API-Frontend; V0 klein |
| W1 | Januar, Woche 2 | `AP-04` ✅ (2027-01-01, `AP-20270101-roadmap-ap04-upload-pruefung`; Quoten je Benutzer offen), `V1`, EM-1.1 → EM-1.3 | `AP-04` vor EM-2.10; V1 vor EM-1.8; Migrationsfundament |
| W2 | Januar, Woche 3–4 (Rest Februar) | EM-1.4 → EM-1.9, EM-2.x, EM-4.x, EM-6.x (Teil A), Mail-Teil `AP-25` (EM-O1/EM-O2) | **EM-Release A** (Lesen und Zuordnen); Datenschutz-Hinweis vor Freigabe |
| W3 | Februar | `AP-03` ✅ (2027-01-01, vorgezogen, `AP-20270101-roadmap-ap03-oci-haertung`; HMAC nur für künftige Server-Webhooks), `AP-05` ✅ (2027-01-01, `AP-20270101-roadmap-ap05-request-fehler-audit`), `AP-06` ✅ (2027-01-01, `AP-20270101-roadmap-ap06-hintergrundauftraege`), **EM-Release C** (EM-5.x), Anschluss K5 | `AP-03` nach `AP-02`; `AP-05` nach `AP-02`; Rechnung/Upload braucht Trockenlauf EM-5.12 |
| W4 | Februar/März | **EM-Release B** (EM-3.x), **EM-Release D** (EM-7.x), `AP-07` ✅ (2027-01-01, vorgezogen, `AP-20270101-roadmap-ap07-api-dispatcher`), `AP-17` ✅ (2027-01-02, vorgezogen, `AP-20270102-roadmap-ap17-correlation-ids`) | D braucht Azure-Registrierung (EM-O8) und A/B; `AP-07` nach `AP-05`; `AP-17` nach `AP-05` |
| W5 | März – April | `AP-08` ✅ (2027-01-01, vorgezogen, `AP-20270101-roadmap-ap08-klassen-aufteilen`), `AP-09` + `AP-10` als Vite V2–V4, `AP-11`, `AP-12` (nach Klärung G-4), `AP-13`, `AP-14` | Fahrplan Reihenfolge 3 und 4 |
| W6 | Mai – Juli | `AP-15` ✅ (2027-01-02, vorgezogen, `AP-20270102-roadmap-ap15-restore-proben`), `AP-16` ✅ (2027-01-02, `AP-20270102-roadmap-ap16-betriebsmetriken`), `AP-18` ✅ (2027-01-02, `AP-20270102-roadmap-ap18-update-rueckfall`), `AP-19` ✅ (2027-01-02, `AP-20270102-roadmap-ap19-db-wartung`), `AP-23` ✅ (2027-01-02, `AP-20270102-roadmap-ap23-konfig-pruefung`), `AP-24` ✅ (2027-01-02, `AP-20270102-roadmap-ap24-release-pruefung`), `AP-21` (nach `AP-05`, `AP-07`), `AP-20` (nach `AP-07`), `AP-22` (nach `AP-09`, `AP-12`), `AP-25` (Rest), `AP-26` (nach `AP-11`), `AP-27` (nach `AP-06`) | Fahrplan Reihenfolge 6 und 7 |
| W7 | nach `AP-25` und EM-O13 | **EM-Release E** (EM-Phase 8, Gemini, optional) | erst nach Datenschutz-/Tarifprüfung |

### 2.6 Aufwand gesamt

Aufwand in Arbeitstagen (T). Die Schätzungen der Fahrplan-Teilpakete sind **neu geschätzt** (der Fahrplan nennt keine
Aufwände) und vor Start des jeweiligen Teilpakets im eigenen AP zu bestätigen. E-Mail: Einzelsumme laut Anhang B und
Richtwert (eingespieltes Vorgehen, E-091).

| Block | Inhalt | Schätzung (T) |
|---|---|---|
| Sicherheit | `AP-01` 1,5 · `AP-02` 2 · `AP-03` 1,5 · `AP-04` 2,5 | 7,5 |
| API und Langläufer | `AP-05` 2,5 · `AP-06` 3 | 5,5 |
| Struktur Backend | `AP-07` 4 · `AP-08` 5 | 9 |
| Frontend/Performance/Browser | `AP-10` 1,5 · `AP-11` 3 · `AP-12` 2 (nach Klärung) | 6,5 |
| Qualität/Doku | `AP-13` 1,5 · `AP-14` 1 | 2,5 |
| Betrieb | `AP-15` 2,5 · `AP-16` 3 | 5,5 |
| Ergänzend | `AP-17` 2 · `AP-18` 2 · `AP-19` 2 · `AP-20` 2 · `AP-21` 3 · `AP-22` 3 · `AP-23` 1,5 · `AP-24` 2 · `AP-25` 2 · `AP-26` 3 · `AP-27` 3 | 25,5 |
| **Fahrplan gesamt** | `AP-01` … `AP-27` ohne `AP-09` | **ca. 62** |
| Vite | `V0` 0,5 · `V1` 2 (Vorbedingung E-Mail-Frontend); `AP-09` = `V2` … `V5` separat zu schätzen | 2,5 (+ `AP-09`) |
| E-Mail Release A | EM-Phase 1 (4,25) + 2 (7,5) + 4 (3) | Einzelsumme 14,75 · Richtwert 5,5 – 7,5 |
| E-Mail Release C | EM-Phase 5 | 5,75 · Richtwert 2 – 3 |
| E-Mail Release B | EM-Phase 3 | 4,5 · Richtwert 2 – 3 |
| E-Mail Absicherung | EM-Phase 6 (anteilig je Release) | 3,5 · Richtwert 2 |
| E-Mail Release D | EM-Phase 7 Microsoft-OAuth | 3,5 · Richtwert 2 – 3 |
| E-Mail Release E | EM-Phase 8 Gemini (später) | 3,75 · Richtwert 3 – 4 |
| **E-Mail gesamt** | EM-Phase 1 – 8 | **ca. 35,75** (Richtwert 17 – 22) |
| **Alles zusammen** | Fahrplan + Vite V0/V1 + E-Mail (ohne `AP-09`/`V2` … `V5`) | **ca. 100 T** (Richtwert ca. 83) |

Bei ca. 19 Arbeitstagen im Januar 2027 (siehe 2.7) und ca. 20 Arbeitstagen je Folgemonat entspricht das **grob fünf
Monaten** (Januar bis Mai/Juni 2027). Das Gesamtpaket passt **nicht** in den Januar; der Januar liefert die
Sicherheits-Grundlage und das Fundament des E-Mail-Moduls (siehe 2.7 und Entscheidung G-1).

### 2.7 Wochenplan Januar 2027

Annahmen: 1 Entwickler mit KI-Rollen laut `docs/ki-architektur.md`; 6.1. (Heilige Drei Könige) ist in Bayern/Baden-
Württemberg Feiertag → Woche 1 hat 4 Arbeitstage, **19 Arbeitstage** im Januar. E-Mail wird mit dem konservativen
Obergrenzen-Aufwand (Einzelsumme) geplant; mit Richtwert-Tempo rückt `EM-Release A` in den Januar. Jede Welle endet mit
gezielten PHPUnit-Läufen + `npm.cmd run test:js`; PostgreSQL-Gesamtlauf vor jedem Release (E-092).

| Woche | Termine | Arbeitspakete | Aufwand (T) | Ergebnis / Abnahme |
|---|---|---|---|---|
| 1 | 4. – 8.1. (4 AT) | Teilpaket-APs mit Ist-Abgleich und G1 für `AP-01`, `AP-02`; `AP-01` Login/Kontosperre (1,5); `AP-02` CSRF-Token inkl. Ausnahmeliste (2); `V0` Fundament (0,5) | 4,0 | Sicherheitsrelease **R1** (nach Woche 2 zusammen mit `AP-04`) vorbereitet; Ausnahmeliste für `oauth_callback` eingetragen (K3) |
| 2 | 11. – 15.1. (5 AT) | `AP-04` zentrale Upload-Validierung (2,5); `V1` Ladeweg Hash/Manifest (Start, 1,5); EM-1.1 Manifest/Lizenz, EM-1.2 Rechte, EM-1.3 Migration (1,25) | 5,25 | **R1 Sicherheit 1** (`AP-01`, `AP-02`, `AP-04`); Migration und Rechte des Moduls (Modul aus, Rechte vergebbar) |
| 3 | 18. – 22.1. (5 AT) | `V1` Abschluss (0,5); EM-1.4 Backup-Fixture (nach letzter Migration), EM-1.5 `EmailKonten`, EM-1.6 Konto-API, EM-1.9 Provider-Presets, EM-1.7 `konto_testen`, EM-1.8 Einstellungs-UI (3,0); EM-2.1, EM-2.2 IMAP-Kern + Fake-IMAP (1,0); Mail-Teil `AP-25` (EM-O1, EM-O2: Aufbewahrung, Mitarbeiterhinweis, 0,5) | 5,0 | EM-Phase 1 vollständig; Konto per Preset anlegen und testen (Fake) |
| 4 | 25. – 29.1. (5 AT) | EM-2.3 – EM-2.7 Ordner, Header-Abruf, Command, Job/Cron, „Jetzt abrufen“ (2,5); EM-2.9, EM-2.10 HTML-Bereinigung, Anhangsspeicher (1,0); EM-2.8, EM-2.11 Nachricht laden, Anhang ausliefern (1,0); Puffer/Review (0,5) | 5,0 | Abruf + Anhänge auf Fake-IMAP lauffähig; Backend von `EM-Release A` zu ca. 70 % |
| Februar (KW 5 – 7) | 1. – 12.2. | EM-2.12 – EM-2.15 (2,0), EM-Phase 4 (3,0), EM-6.1, EM-6.2 (Eingang), EM-6.4 (Eingang), EM-6.5, EM-6.6 (Teil A), EM-6.7 (Teil A: Abnahmetest mit Testpostfach) (≈ 3,5) | ≈ 8,5 | **`EM-Release A`** (Lesen und Zuordnen), R2; bei Richtwert-Tempo bereits Ende Januar |

Summe Januar: ca. 19,25 T bei 19 AT (±0,25 T Überbuchung; Puffer in Woche 4). **Nicht im Januar:** `AP-03`,
`AP-05`, `AP-06`, `EM-Release C`/`B`/`D` (Februar/März, siehe 2.5). Wenn der Nutzer `EM-Release C`/`B`/`D` im Januar
haben will, braucht es zusätzliche Kapazität oder den Verzicht auf `AP-04`/`V1` im Januar (Entscheidung G-1).

### 2.8 Release-Aufteilung (gesamt)

| Gesamt-Release | Inhalt | Ziel | Voraussetzung |
|---|---|---|---|
| **R1 Sicherheit 1** | `AP-01`, `AP-02`, `AP-04` | Mitte Januar | je Teilpaket G1; Tests positiv + negativ je Sicherheitsänderung |
| **R2 = EM-Release A** | EM-Phase 1 + 2 + 4: Konten, Abruf, Lesen, Anhänge, Zuordnung | Ende Januar bis Mitte Februar | R1, V0/V1, EM-O1/EM-O2, EM-F3/EM-F4 entschieden |
| **R3 Sicherheit 2 und API** | `AP-03`, `AP-05`, `AP-06` | Februar | `AP-02` |
| **R4 = EM-Release C** | EM-Phase 5: Rechnungserkennung, Trockenlauf, Lexware-Upload mit Bestätigung | Februar | R2; EM-5.11 (Lexware-Doku) vorher |
| **R5 = EM-Release B** | EM-Phase 3: Schreiben, Antworten, Weiterleiten, Mail an Kunde | Februar/März | R2; K5 (Anschluss `AP-05`) |
| **R6 = EM-Release D** | EM-Phase 7: Microsoft-OAuth | März | R2/R5 (IMAP/SMTP), EM-O8 Azure-Registrierung |
| **R7 Struktur** | `AP-07`, `AP-08`, `AP-17` | März/April | `AP-05` |
| **R8 Frontend/Performance** | `AP-09`/`AP-10` (Vite V2 … V4), `AP-11`, `AP-12`, `AP-13`, `AP-14` | April – Mai | Vite-AP-Freigaben |
| **R9 Betrieb/Qualität** | `AP-15` … `AP-16`, `AP-18` … `AP-27` (je nach Priorität) | Mai – Juli | Reihenfolge 2.5 |
| **R10 = EM-Release E** | EM-Phase 8: KI-Postfachpflege (Gemini), optional | nach `AP-25`, EM-O13 | Datenschutz/Tarif geklärt |

Jedes Release: Version + Tag, vorher PHPUnit SQLite + PostgreSQL und `test:js` komplett (E-092); Release per
`git push origin main` + `git push origin vX.Y.Z` (nur auf ausdrückliche Anweisung, Repo-Regel).

### 2.9 Risiken (gesamt)

| Risiko | Auswirkung | Gegenmaßnahme |
|---|---|---|
| Gesamtumfang (ca. 100 T) übersteigt Kapazität; E-Mail-Wunsch „Bau im Januar“ | Termin rutscht | Wellenplan 2.5, Januar-Soll 2.7, Entscheidung G-1; Neuschätzung nach R2 |
| Gleichzeitige Änderungen an `src/Auth.php`, `public/script.js`, `api.php`, Migrationen | Merge-Konflikte, Regressionen | K8/K9: eigene Commits, Rebase vor jeder Aufgabe, `minify` danach, Fixture je Welle |
| Sicherheitsänderungen (`AP-02` CSRF) brechen bestehende Browser-/Offline-Aufrufe (Feldgeräte, Altversionen) | Nutzer ausgesperrt | Rückwärtskompatible Einführung, positive/negative API-Tests, Test `test:js`, Clients der Vorversion (E-088) |
| `AP-01` Sperrfrist ändert Verhalten gesperrter Konten | Support-Aufwand | Migration/Umstellung dokumentieren, Admin-Entsperren erhalten |
| Vite-Stufe V1 (Service Worker, Offline) verzögert E-Mail-Frontend | EM-Release A verschiebt sich | V1 früh (W1/W2), Offline-Test laut Vite-AP 2.5 Nr. 6; Backend-Aufgaben laufen parallel |
| Datenschutz/Aufbewahrung (private Postfächer) | rechtliches Risiko | EM-O1/EM-O2 vor R2; ein gemeinsames Konzept mit `AP-25` |
| Fehlkennung von Rechnungen, ungewollter Beleg im Produktivmandanten (**kein Lexware-Testmandant**) | falscher Beleg | Trockenlauf Standard, Sicherheitsabfrage, Bestätigung, Duplikat-Hash, Tests nur gegen Mock |
| Microsoft-OAuth (Registrierung, Token, Richtlinien) | Outlook/Hotmail nicht nutzbar | eigene Phase 7, EM-O8 früh, Konto-Status „Neu anmelden“ |
| KI-Phase: Datenabfluss, Fehlklassifikation, Prompt-Injection, Kosten | Datenschutzverstoß | Opt-in, minimale Daten, bezahlter Tarif, nur Verschieben, Limits, Protokoll |
| Provider-Eigenheiten (GMX/web.de, t-online, Gmail) | Verbindungsfehler | Presets mit Hinweisen, feste Fehlercodes, Abnahmetest mit Testpostfach |
| Restore-Proben und Backup ohne Anhänge/Schlüssel (`SecretBox` nicht im Backup) | Datenverlust bei Restore | EM-F3/EM-F4, `AP-15`, Doku (EM-O4) |
| Weitere Risiken je Teil | – | siehe Anhang B (EM-S.11) und `AP-xx`-Abschnitte in Anhang A |

### 2.10 Abnahmekriterien (gesamt)

1. Jedes Fahrplan-Teilpaket erfüllt seine Akzeptanzkriterien aus Anhang A (Abschnitt „Akzeptanzkriterien“ je `AP-xx`) und die dortige Abschlussprüfung.
2. Die E-Mail-Releases erfüllen die Abnahmekriterien 1 – 12 aus Anhang B (EM-S.12) und die Testmatrix (EM-S.13).
3. Die Wellen 2.5 sind in der angegebenen Reihenfolge abgeschlossen; Abhängigkeiten wurden vor Start geprüft und nicht still übersprungen.
4. Das E-Mail-Frontend folgt 2.2 (ES-Module, keine neuen Funktionen in `script.js`); `npm run build`, `npm run test:js`, `node scripts/check-versions.mjs --strict` grün.
5. Alle Konflikte K1 – K13 sind umgesetzt wie in 2.3 beschrieben (Nachweis im jeweiligen Teilpaket-AP).

### 2.11 Definition of Done (gesamt)

- Je Teilpaket: eigenes AP-Dokument nach `_vorlage.md` mit Ist-Abgleich und Freigabe G1; Ziel, Abhängigkeiten, Akzeptanzkriterien, Tests und Abschlussprüfung aus Anhang A bzw. Anhang B (EM-S.15) erfüllt.
- Tests: jede Änderung ergänzt Tests zu ihren Akzeptanzkriterien (Fälle als Daten); gezielte PHPUnit-Läufe + `npm.cmd run test:js` vor jedem Commit; vor jedem Release PHPUnit (SQLite + PostgreSQL) und `test:js` komplett (E-092); jede sicherheitsrelevante Änderung mit mindestens einem positiven und einem negativen API-Test; PHPStan ohne neue Baseline-Einträge, PHP-CS-Fixer für `tests/`.
- Datenbank: Schema nur per neuer Phinx-Migration (SQLite **und** PostgreSQL); neue Backup-Fixture je Welle; alte Fixtures importierbar; `legacy_baseline`/`LegacySchema.php` unverändert.
- Abwärtskompatibilität im CHANGELOG nennen: alte Sicherungen, Altdaten, Clients der Vorversion (API additiv, E-088), alte Import-Dateien, Projekt-JSON (neue Felder optional).
- Frontend: nach Vite-Leitlinie (2.2); Cache-Busting/Versionen konsistent; `public/bedienungsanleitung.html` bei sichtbarer Änderung im selben Paket (E-081); Klicktests nur auf ausdrückliche Aufforderung.
- Keine Secrets, Kundendaten oder Inhalte aus `data/` in Code, Tests, Doku; **nur synthetische Testdaten** (kein echtes Postfach, keine echten Mails/IBANs); Testpostfach-Zugangsdaten nur lokal.
- Review durch eine andere Modellfamilie als der Entwickler (E-089); Lernpunkte in `.github/ki/erkenntnisse.md`.
- Commits nach Conventional Commits mit expliziten Pfaden; kein Push/PR/Force-Push ohne ausdrückliche Anweisung; Release = `git push origin main` + Tag.

### 2.12 Offene Punkte außerhalb des Arbeitspakets (gesamt)

**Aktueller Kenntnisstand (E-Mail, 2026-12-25):** Anbieter des Betriebs: Gmail, Outlook, Hotmail, t-online, Strato,
GMX, web.de (Provider-Presets EM-1.9). Testpostfach **vorhanden** (nur lokal, nie im Repo). Lexware-Zugang
vorhanden, aber **kein Lexware-Testmandant** (Tests nur gegen Mock; echter Upload nur manuell mit Bestätigung im
Produktivmandanten; Trockenlauf und Sicherheitsabfrage EM-5.12). Lizenz: im **Professional-Paket inkludiert**.
Rechte: über bestehende Rollen und einzeln anpassbar (EM-1.2). **EM-Phase 7 Microsoft-OAuth** im Januar/Februar mit
eingeplant (Outlook/Hotmail/M365 erlauben kein Passwort mehr). **EM-Phase 8 Gemini** optional später. NAS-Ressourcen
unkritisch.

| Nr | Thema | Stand | Status |
|---|---|---|---|
| G-O1 | **Datenschutz / Aufbewahrung / Löschkonzept** (Mails, Logs, Backups; `AP-25`, EM-O1, EM-F5) | Konzept fehlt; Mail-Teil als Vorabdokument in W2 | **offen**, vor R2 |
| G-O2 | **Mitarbeiterhinweis bei privaten Postfächern** (EM-O2) | schriftlicher Hinweis/ggf. Betriebsvereinbarung | **offen**, vor R2 |
| G-O3 | **Azure-App-Registrierung für Microsoft-OAuth** (EM-O8, EM-7.1) | Client-ID, Redirect-URI, Berechtigungen, ggf. Admin-Zustimmung | **offen**, vor R6 |
| G-O4 | **Gemini-Tarif / DSGVO-Prüfung** (EM-O13) | bezahlter Tarif, Auftragsverarbeitung, Mitarbeiterinformation | **offen**, vor R10 |
| G-O5 | Backup-Entscheidungen EM-F3/EM-F4 (Textkörper, `data/email/` im NAS-Abgleich) | Empfehlung liegt vor | **offen**, vor R2 |
| G-O6 | `AP-12` Klicktests in CI ↔ AGENTS.md (K2) | Nutzer 2026-12-25: „bisherige Regeln beibehalten“ – Klicktests bleiben manuell (Anhang A, Abschnitt 0) | **geklärt** |
| G-O7 | Vite-Fragen (Vite-AP 2.10: TypeScript oder JSDoc, Altlasten `.vue`/`.ts`, Start V0+V1 mit E-Mail) | Vorschlag: JSDoc, Altlasten entfernen, V0+V1 im Januar zusammen mit E-Mail | **offen**, vor `V0` |
| G-O8 | Anbieterdaten (Server/Ports/Basic-Auth-Lage) und Lexware-Files-API gegen aktuelle Quellen prüfen (EM-5.11, EM-S.7) | Angaben stammen aus Wissensstand/sekundären Quellen | **offen**, vor EM-1.9/EM-5.6 |
| G-O9 | Lizenz-/Tier-Zuordnung (EM-O9), Testpostfach (EM-O6), NAS/PHP (EM-O5), Lexware-Key/Plan (EM-O7), Zeitplan (EM-O14) | siehe Kenntnisstand | **geklärt** |
| G-O10 | Rechtekonzept Details (wer sieht gemeinsame Konten, Vertretung; EM-O10, EM-F2) | Grundsatz geklärt | Details beim Bau |
| G-O11 | Update-/Release-Prozess (neue Abhängigkeit, Crontab-Zeile, Image; EM-O11; `AP-18`, `AP-24`) | Hinweise in 6.6 | in EM-6.6 |
| G-O12 | **Summen-Parität Desktop ↔ Mobil** (E-111): `mobile.html` rechnet offene Beträge mit eigener `calcTotals`; bezahlte Lexware-Beträge fehlten dort bis v3.0.55. Bei jeder Änderung an Projekt-/Abschlagssummen (EM-5 Lexware-Upload, `AP-08`, Vite-Stufe V3) Mobil mitziehen bzw. gemeinsame Rechenfunktion nach `src/frontend/shared/` | Regel in `frontend.instructions.md` | bei jeder Summen-Änderung |

Die vollständige, ursprüngliche Liste (EM-O1 … EM-O14 mit Befunden zu Dockerfile, Backup, NAS-Abgleich) steht
unverändert in Anhang B am Ende.

### 2.13 Entscheidungen zur Freigabe G1 (gesamt)

| Nr | Entscheidung | Empfehlung | Antwort |
|---|---|---|---|
| G-1 | Kapazität Januar: Soll-Plan 2.7 (R1 + Fundament + `EM-Release A` Ende Januar/Mitte Februar) oder mehr (C/B/D im Januar nur bei zusätzlicher Kapazität bzw. ohne `AP-04`/`V1`) | Soll-Plan 2.7 | ☐ |
| G-2 | Frontend: `modules/email/frontend/` als Vite-ES-Modul mit V0/V1 vorher (2.2) | wie beschrieben | ☐ |
| G-3 | Ausnahme `oauth_callback` (GET, `state` + PKCE) in `AP-02` (K3) | wie beschrieben | ☐ |
| G-4 | `AP-12` mit AGENTS.md vereinbaren (K2) | Klicktests manuell, ggf. kleine Teilmenge automatisch | ☐ |
| G-5 | Aufwandsschätzungen der Fahrplan-Teilpakete (2.6) als Planungswert akzeptieren | ja, Neuschätzung je Teilpaket | ☐ |
| G-6 | EM-E1 … EM-E8 und EM-F1 … EM-F6 aus Anhang B (EM-S.3, EM-S.16) | wie empfohlen | ☐ |

### 2.14 Anhang A – Fahrplan Sicherheit, Performance, Struktur (AP-01 … AP-27), vollständiger Originaltext

##### 0. Einordnung (Leitstand, 2026-12-21)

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
| AP-14 | README-Badge enthält noch `OWNER/REPO` | relevant, klein – Badge ✅ 2027-01-02 (mit AP-23) |
| AP-15/16 | siehe Abschnitt „Backup-Restore und Monitoring“ im Fahrplan; Bestand: AP-20261012-datensicherung-nas, AP-20261001-update | Ergänzung |
| AP-18 | Updater mit Sicherung + Healthprüfung vorhanden (AP-20261001-update) | ✅ 2027-01-02 (Verlauf, Schnellrückfall, Schemafall) |
| AP-19 | Zeitplaner mit Sicherung/Probe/Überwachung vorhanden (AP-20261012-datensicherung-nas, AP-15) | ✅ 2027-01-02 (Job `db_wartung`, `db:wartung`) |
| AP-24 | Release-Pipeline mit Buildx-Provenance/SBOM-Attestierung; Updater zieht per Tag, kein Manifest, keine Signatur, kein Schwachstellenscan (Image 3.0.56: 11 kritische behebbare Debian-Lücken) | ✅ 2027-01-02 (Manifest + Digest im Updater, grype, cosign, SBOM-Artefakte, `apt-get upgrade`, PHP 8.3.38, rclone-Binary; erste Release 3.0.59) |
| AP-17 | Request-ID in Antwort, Fehlerlog und Audit seit AP-05; Hintergrundaufträge speichern sie (AP-06); Jobs, Zeitplaner und Konsole ohne ID, Logs Freitext | ✅ 2027-01-02 (ID bis Joblauf, `Logeintrag`, `BK_LOG_FORMAT`) |

**Bezug zu bestehenden APs:** AP-20261221-vite-umstieg (AP-09, AP-10, AP-22),
AP-20261119-testabdeckung-klicktests (AP-12), AP-20261001-update (AP-18, AP-24),
AP-20261012-datensicherung-nas (AP-15, AP-19, AP-27), AP-20260929-sicherheit (AP-01 … AP-05).

**Freigabe G1 (Fahrplan als Leitlinie):** ☑ durch Nutzer am 2026-12-21 („als Arbeitspaket aufnehmen
und für Weiterentwicklung berücksichtigen“). Teilpakete: ☐ jeweils einzeln.

---

##### Fahrplan (vom Nutzer übernommen, Originaltext)

#### Arbeitspakete zur Verbesserung von Baukalkulation

Stand: Analyse des Repositories `elektrotechnikstadler-pixel/baukalkulation`
Ziel: Sicherheit zuerst, anschließend Performance und Struktur schrittweise verbessern, ohne einen großen Neustart durchzuführen.

##### Nutzung als Arbeitsauftrag für GitHub Copilot

Diese Datei ist der verbindliche Fahrplan. Sie ersetzt keine vollständige Testspezifikation und muss beim Arbeiten am Repository mit den vorhandenen Projektanweisungen kombiniert werden.

###### Ausführungsvorgabe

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

###### Repository-Regeln

- Produktivcode liegt unter `src/`, zusätzliche Module unter `modules/`.
- HTTP-erreichbarer Code liegt unter `public/`. Laufzeitdaten gehören nicht in das Repository.
- PHP-Zielversionen sind PHP 8.2, 8.3 und 8.4.
- Datenbanklogik muss mit SQLite und PostgreSQL kompatibel sein.
- Neue PHP-Codeänderungen müssen mit PHPStan und PHP-CS-Fixer geprüft werden.
- Neue Frontend-Codeänderungen müssen mit den vorhandenen Node-, Vite- und Playwright-Tests geprüft werden.
- Neue Datenbankschemas benötigen Migration sowie Backup- beziehungsweise Import-Fixtures.
- Jede sicherheitsrelevante Änderung benötigt mindestens einen positiven und einen negativen API-Test.

###### Abschlussprüfung eines Arbeitspakets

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

###### Empfohlener Startprompt

```text
Arbeite ausschließlich das genannte Arbeitspaket aus BAUKALKULATION_ARBEITSPAKETE.md ab.

1. Lies vor jeder Änderung die Projektanweisungen und prüfe den aktuellen Ist-Zustand.
2. Gib vor der Umsetzung kurz Ziel, betroffene Dateien und Abhängigkeiten an.
3. Setze nur das gewählte Arbeitspaket um.
4. Verwende bestehende Muster und füge fokussierte Tests hinzu.
5. Führe den kleinsten relevanten Testumfang aus.
6. Nenne am Ende geänderte Dateien, Prüfungen und offene Punkte.
```

(Im Repository liegt der Fahrplan jetzt als Anhang A in `.github/ki/arbeitspakete/AP-20261225-januar-roadmap-und-email.md`.)

##### Priorität Hoch

###### AP-01: Login und Kontosperren absichern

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

###### AP-02: CSRF-Schutz mit serverseitigem Token ergänzen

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

###### AP-03: Webhooks und externe Integrationen härten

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

###### AP-04: Uploads und Dateizugriffe zentral validieren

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

##### Priorität Mittel bis Hoch

###### AP-05: Zentrales Request-, Fehler- und Audit-Modell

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

###### AP-06: Langläufer aus dem Web-Request entfernen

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

###### AP-07: API-Dispatcher in fachliche Controller aufteilen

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

###### AP-08: Große Backend-Klassen modularisieren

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

##### Priorität Mittel

###### AP-09: Legacy-Scripts und Vite-Frontend konsolidieren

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

###### AP-10: PDF-, Excel- und PDF.js-Abhängigkeiten lazy laden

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

###### AP-11: Datenbankabfragen und Listen performanceoptimieren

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

###### AP-12: Playwright und Browser-Qualitätsgates erweitern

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

##### Priorität Niedrig

###### AP-13: CI-Qualitätsmetriken verschärfen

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

###### AP-14: Dokumentation und Betriebsabläufe aktualisieren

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

##### Sinnvolle Reihenfolge

1. **AP-01 bis AP-04:** Sicherheitsrisiken reduzieren.
2. **AP-05 und AP-06:** API-Verhalten und Langläufer stabilisieren.
3. **AP-07 und AP-08:** Dispatcher und große Klassen aufteilen.
4. **AP-09 bis AP-12:** Frontend, Performance und Browserqualität verbessern.
5. **AP-13 und AP-14:** Qualitätsgates und Dokumentation abschließen.
6. **AP-15 bis AP-16:** Restore-Proben und externe Betriebsmetriken ergänzen.
7. **AP-17 bis AP-27:** Beobachtbarkeit, Releases, Datenbankbetrieb, Barrierefreiheit, Datenschutz und Betriebsprofile erweitern.

##### Backup-Restore und Monitoring als bestehende Betriebsfunktionen

Die folgenden Bereiche sind bereits in wesentlichen Teilen umgesetzt und sollten daher nicht als vollständig fehlend eingeordnet werden.

###### Bereits vorhandene Backup- und Restore-Funktionen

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

###### Bereits vorhandene Monitoring-Funktionen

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

##### Priorität Mittel

###### AP-15: Automatisierte Restore-Proben für SQLite und PostgreSQL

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

###### AP-16: Externe Betriebsmetriken und Monitoring-Export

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

##### Ergänzende Arbeitspakete

###### AP-17: Strukturierte Fehlerauswertung und Correlation-IDs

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

###### AP-18: Update-Rollbacks und Reproduzierbarkeit absichern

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

###### AP-19: Datenbankwartung automatisieren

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

###### AP-20: Mandantentrennung prüfen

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

###### AP-21: API-Vertrag und Degradation stabilisieren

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

###### AP-22: Barrierefreiheit systematisch verbessern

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

###### AP-23: Konfiguration am Start vollständig validieren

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

###### AP-24: Releases reproduzierbar und überprüfbar machen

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

###### AP-25: Datenschutzprozesse konkretisieren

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

###### AP-26: Realistische Lasttests einführen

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

###### AP-27: Cloud- und NAS-Betrieb gezielt differenzieren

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

### 2.15 Anhang B – Zusatzmodul E-Mail (EM-1 … EM-8), vollständiger Originaltext mit eindeutiger Nummerierung

> **Hinweis zur Übernahme:** Aufgaben `1.1 … 8.10` heißen jetzt `EM-1.1 … EM-8.10`; Abschnitte `2.1 … 2.16` des
> Originals heißen `EM-S.1 … EM-S.16`; Phasen/Releases/Entscheidungen/Fragen/offene Punkte tragen das Präfix `EM-`.
> Inhaltliche Änderung nur beim Frontend (Abgleich Vite, siehe 2.2; in den betroffenen Zeilen mit „Abgleich Vite“
> markiert). Alle übrigen Inhalte sind unverändert.

#### EM-S.0 Auftrag (Abschnitt 1 des Originals)

> Neues Zusatzmodul „E-Mail“: Postfächer per IMAP/SMTP anbinden (mehrere Konten, privat oder gemeinsam),
> Mails im Programm lesen, schreiben und Projekten zuordnen, Rechnungen in Anhängen erkennen und
> (optional) nach Lexware Office hochladen. Dieses AP ist **nur Planung** – es entsteht kein Code.

Feststehende Entscheidungen (vom Nutzer bestätigt):

- **IMAP-Bibliothek:** `webklex/php-imap` (reines PHP, keine Docker-Änderung). Versand weiter über PHPMailer/`MailService`.
- **Konten:** mehrere, je Konto eigene Zugangsdaten und Signatur; Konto **privat** (pro Nutzer) oder **gemeinsam** (Firmenpostfach).
- **Anmeldung:** IMAP/SMTP mit App-Passwort (per `SecretBox` verschlüsselt, nie in Logs/API-Antworten, Muster `*_gesetzt`). **Microsoft-OAuth2 (Outlook.com/Hotmail/Microsoft 365) ist EM-Phase 7 und wird im Januar mit eingeplant**; Google-OAuth optional später.
- **Anbieter des Betriebs:** Gmail, Outlook, Hotmail, t-online, Strato, GMX, web.de → Provider-Presets (siehe EM-S.6, Aufgabe EM-1.9).
- **Schema:** Phinx-Migration wie `lexoffice`, läuft auf SQLite **und** PostgreSQL, ist in Backup/Restore enthalten.
- **Rechnungsupload zu Lexware:** Standard = Vorschlag mit Bestätigung. Auto-Upload optional pro Konto, Standard aus, nur bei hoher Erkennungssicherheit, im Audit-Log nachvollziehbar. **Es gibt keinen Lexware-Testmandanten**: Tests nur gegen Mock; echter Upload nur manuell mit Bestätigung im Produktivmandanten → Dry-Run-Modus und Sicherheitsabfrage (EM-5.12).
- **Erstabruf:** nur letzte 30 Tage und nur Header; Inhalt/Anhänge erst beim Öffnen bzw. bei Bedarf.
- **Lizenz:** im Professional-Paket inkludiert (`tier` `professional`, kein Sonderkauf). NAS-Ressourcen sind unkritisch.
- **EM-Phase 8 (später, optional, eigenes Release):** KI-Postfachpflege mit Gemini (Opt-in pro Konto).
- **Datenschutz:** ausschließlich synthetische Testdaten (keine echten Postfächer, Mails, Kundendaten, Zugangsdaten) in Fixtures, Tests, Doku und Beispielen. Das vorhandene Testpostfach wird nur für den manuellen Abnahmetest genutzt, seine Zugangsdaten stehen nie im Repo.

#### EM-S Plan (Abschnitt 2 des Originals)

Freigabe G1: ☐ durch Nutzer am …

##### EM-S.1 Ziel & Abgrenzung

**Ziel:** Modul `modules/email/` (`feature_flag` `email`, `tier` `professional`, Schalter `modul_email` Standard **aus**, Rechte `canEmail`, `canEmailSenden`, `canEmailAdmin`).

**Nicht Teil des APs:** POP3, Google-OAuth (optional später), Kalender-/Kontaktsync, Ersatz der bestehenden Systemmails (Rechnung, Angebot, VDE, Stundenmail), E-Mail-Verschlüsselung (S/MIME/PGP), mobile Ansicht (`mobile.html`).

**Zeitplan:** Bauphase im Januar 2027, danach Abnahmetest mit dem Testpostfach (Aufgabe EM-6.7). EM-Phase 8 ist ein späteres eigenes Release.

##### EM-S.2 Repo-Befunde, auf denen der Plan aufbaut

| Thema | Befund | Folge für den Plan |
|---|---|---|
| Modulaufbau | `modules/lexoffice/` ist Vorlage: `module.json`, `backend/Module.php` (`dispatch` prüft zuerst `modul_*` → 403, dann `requirePerm`; schreibende Aktionen nur POST, E-015). `ModuleLoader::migrateAll` ruft `Module::migrate($db)`; Modulname `[a-z][a-z0-9_]*` | `email` folgt demselben Muster |
| Rechteliste | `src/Auth.php`: Rechte stehen je Rollenblock (admin/master/normal, ca. Z. 326–430; Beispiel `canLexoffice` Z. 348 true, Z. 423 false); Default `modul_<name> => false` in `getSettings` (ca. Z. 153–161). `public/script.js`: Beschriftung (`canLexoffice: '…'` ca. Z. 15115) und Gruppierung der Einzelrechte (ca. Z. 15186: `{ title: 'Rechnungen & Angebote', keys: [...] }`); Schalter-Checkbox in den Einstellungen (ca. Z. 11602, `lexofficeModulSchalten` ca. Z. 13152) | Rechte werden **an denselben Stellen** ergänzt, damit sie sowohl über die Rolle als auch einzeln je Benutzer vergeben werden können (Aufgabe EM-1.2); neue Gruppe „E-Mail“ in der Rechteliste |
| Geheimnisse | `Auth::SECRET_SETTINGS` (smtp_pass, gemini_api_key, lexoffice_api_key, wochenplan_display_token), `publicSettings` liefert `*_gesetzt`; `SecretBox` (libsodium), Schlüssel in `DATA_DIR/secret.key` bzw. `BK_SECRET_KEY` | Kontopasswörter und OAuth-Token in **verschlüsselten Spalten** (nicht in `settings`); E-010 (leer ändert nie, Löschen nur per `*_loeschen`) |
| Versand | `MailService::send(cfg, to, toName, subject, html, ?bytes, ?name, mime)`: 1 Empfänger, 1 Anhang, nur HTML, kein CC/BCC/Reply-To/In-Reply-To, keine Roh-Nachricht | für EM-Phase 3 **rückwärtskompatibel** erweitern; bestehende Aufrufer (`EmailActions`, `SystemJobActions`, `MitarbeiterStundenMail`, `MeldungsZustellung`) bleiben unverändert |
| Jobs | `Planer::lauf` (Cron jede Minute); `NasJob` als Muster „eigener Prozess + Sperre `DATA_DIR/run/*.lock` + eigene Crontab-Zeile (`Dockerfile.app`)“; `Ueberwachung::JOBS` (Z. 17); Fehlercodes zusätzlich in `MeldungsZustellung::FEHLER_TEXTE` | IMAP-Abruf als eigener Console-Befehl `email:abruf` (Entscheidung EM-E1) |
| Lexware-Client | `LexofficeClient` (nur JSON, Drossel 0,55 s, 429-Retry, feste Fehlermeldungen E-014, `ausEinstellungen()` mit `BK_LEXOFFICE_FAKE_DIR` → `FakeTransport`); `LexofficeTransport::senden(methode, pfad, header, ?body)` mit festen JSON-Headern | `postDatei()` braucht Multipart: Transport additiv erweitern |
| Betriebsart | `RechnungsModus::inLexware($settings)` = `modul_lexoffice` **und** `rechnung_erzeugung = lexware`; Lizenz `LicenseService::isModuleAllowed('lexoffice')` | Upload nur bei allen drei Bedingungen |
| Gemini | Einstellung `gemini_api_key` (in `SECRET_SETTINGS`, Default `''` in `Auth::getSettings`); `src/Handlers/AiActions.php` (Z. 37 liest den Schlüssel, Z. 108 baut die URL `generativelanguage.googleapis.com/v1beta/models/…`); `src/Services/GeminiModelle.php` (Modellwahl, `URL`-Konstante) | EM-Phase 8 nutzt dieselbe Einstellung und denselben Aufrufweg; Aufruf in einen kleinen Service (`GeminiClient`) mit injizierbarem Transport extrahieren, bestehendes Verhalten unverändert |
| Abhängigkeiten | `composer.json` enthält bereits `horstoeko/zugferd`, `smalot/pdfparser`, `phpmailer/phpmailer`, `dompdf`, `phinx` | neu: `webklex/php-imap`; für EM-Phase 7 ggf. `league/oauth2-client` (+ `thenetworg/oauth2-azure` oder eigener schlanker Token-Aufruf per cURL) – Entscheidung in EM-7.1 |
| Projektdokumente | `FileActions::uploadFile()`/`saveGeneratedFile()`; Ablage `UPLOADS_DIR/<Projektname>/<Kategorie>/`; **keine wiederverwendbare Service-Funktion** | Extraktion in `ProjektDokumente` (EM-4.6) |
| Backup | `BackupWriter` sichert nur `baukalkulation.json`, DB und `manifest` – **keine Dateien aus `data/`**; `Importer` kopiert alle Tabellen außer `SKIP_TABLES`; `SecretBox`-Schlüssel nicht im Backup | `email_*`-Tabellen sind im DB-Backup; Anhänge nicht; Passwörter/Token nach Restore auf anderer Instanz nicht entschlüsselbar |
| NAS-Abgleich | `NasAbgleich::FILTER_REGELN` = Positivliste; `data/email` nicht enthalten | bewusste Entscheidung nötig (EM-F4, E-026) |
| Frontend | **Abgleich Vite (2.2):** `modules/email/frontend/` als ES-Modul; Originalplan war `public/modules/<name>/` mit `?v=` in `index.html`; `sw.js` `CACHE_VERSION`; `node scripts/check-versions.mjs --strict`; `script.min.js` nie direkt ändern | E-106/E-107 beachten |
| Tests | `tests/Api/` (`ApiTestCase`), Lexoffice-Fixtures `tests/fixtures/lexoffice/fake/<schlüssel>/<METHODE>_<pfad>.json`, Fake-SMTP `tests/fixtures/smtp/fake-smtp.php`, Prüflauf `node scripts/pruefen.mjs` | Fake-IMAP, Fake-OAuth, Gemini-Mock nach demselben Muster; Fälle als Daten (E-037/E-100) |

##### EM-S.3 Entscheidungen (zur Freigabe G1)

| Nr | Entscheidung | Empfehlung | Begründung |
|---|---|---|---|
| EM-E1 | Abruf als Planer-Schritt oder eigener Prozess | **eigener Prozess** `bin/console email:abruf` + eigene Crontab-Zeile (alle 5 Min) + Sperre `DATA_DIR/run/email_abruf.lock` | IMAP kann lange dauern; Planer bewusst nicht erweitern (Muster `NasJob`) |
| EM-E2 | Passwörter und OAuth-Token | verschlüsselte Spalten `passwortEnc`, `oauthTokenEnc` (`enc:v1:…` via `SecretBox`) | mehrere Konten passen nicht in `settings` |
| EM-E3 | Anhänge | `DATA_DIR/email/<kontoId>/<nachrichtId>/<anhangId>.bin` (Dateiname = ID, Originalname nur in DB) | kein Webroot, keine Pfadinjektion |
| EM-E4 | Nachrichtentexte | nur Header sofort; Text/HTML beim Öffnen, in DB gecacht; Backup-Ausnahme siehe EM-F3 | Backup-Größe |
| EM-E5 | Zugriff | privates Konto nur für den Besitzer (Admin verwaltet/löscht, liest aber nicht); gemeinsames Konto für Nutzer mit `canEmail` und Konto-Freigabe | Mehrbenutzer-Rechtekonzept |
| EM-E6 | Rechte | Rechte in den bestehenden Rollenblöcken **und** einzeln je Benutzer vergebbar (Rechteliste in `public/script.js`) | Vorgabe Nutzer |
| EM-E7 | Datenmodell für KI vorbereiten | bereits in EM-Phase 1/2 Felder für Kategorie, KI-Vorschlag und KI-Status anlegen (siehe EM-S.5), aber in EM-Phase 1–7 ungenutzt | spätere Migration entfällt, Backup/Alt-Import bleiben kompatibel |
| EM-E8 | Lexware-Upload ohne Testmandant | **Dry-Run** (Standard bei erster Aktivierung) + Sicherheitsabfrage vor jedem echten Upload; Auto-Upload erst nach schriftlicher Aktivierung | Upload erzeugt im Produktivmandanten einen echten Beleg |

##### EM-S.4 Architektur

```text
modules/email/
  module.json                    feature_flag email, tier professional, permissions admin/master/normal
  backend/Module.php             dispatch(): modul_email → Recht → Aktion (POST für Schreibendes)
  backend/EmailKonten.php        Konto-CRUD, Passwort/Token-Handling, Zugriff privat/gemeinsam
  backend/ProviderPresets.php    Presets je Anbieter (Daten in providers.json)
  backend/ImapDienst.php         Verbindung, Ordner, UID/UIDVALIDITY, Header/Inhalt/Anhang, Flags, APPEND
  backend/EmailSync.php          inkrementeller Abgleich je Konto/Ordner (Claim, Budget)
  backend/EmailAbrufJob.php      Job-Hülle (Status, Fehlercodes, Protokoll)
  backend/HtmlBereiniger.php     HTML-Sanitizing ohne externe Ressourcen
  backend/AnhangSpeicher.php     Ablage/Auslieferung, Pfad-/Dateinamenprüfung, Hash
  backend/Zuordnung.php          Vorschläge und Regeltabelle (Phase 4)
  backend/RechnungsErkennung.php Erkennung + Zuverlässigkeit (Phase 5)
  backend/RechnungsUpload.php    Status je Anhang, Dry-Run, Upload nach Lexware (Phase 5)
  backend/MicrosoftOAuth.php     Autorisierung, Token, Refresh (Phase 7)
  backend/KiPostfach.php         Kategorisieren/Vorschläge via Gemini (Phase 8)
  license.example.json           Modulliste
migrations/2027MMDD…_create_email_tables.php
src/Console/Command/EmailAbrufCommand.php
src/Services/GeminiClient.php    (Phase 8, aus AiActions extrahiert)
modules/email/frontend/** (ES-Module, Vite-Entry; Abgleich Vite, siehe 2.2)
```

Datenfluss Eingang: Cron → `email:abruf` → je Konto `ImapDienst` → Header in `email_nachrichten` → Frontend lädt Liste → Öffnen lädt Inhalt nach → Anhang per authentifizierter API.

##### EM-S.5 Datenmodell (SQLite-Syntax, DDL wie `20261127000000_create_lexoffice_tables.php`)

| Tabelle | Wichtige Spalten |
|---|---|
| `email_konten` | `id`, `name`, `typ` (`privat`/`gemeinsam`), `besitzer`, `adresse`, `anzeigeName`, `provider` (`gmail`/`outlook`/`hotmail`/`tonline`/`strato`/`gmx`/`webde`/`sonstige`), `authArt` (`passwort`/`oauth_microsoft`, später `oauth_google`), `imapHost`, `imapPort`, `imapSicherheit`, `smtpHost`, `smtpPort`, `smtpSicherheit`, `benutzername`, `passwortEnc`, `oauthTokenEnc`, `oauthAblauf`, `signatur`, `autoUploadLexware` (0/1, Standard 0), `kiAktiv` (0/1, Standard 0, EM-Phase 8), `aktiv`, `letzterAbruf`, `letzterFehler` (fester Code), `erstelltAm` |
| `email_ordner` | `id`, `kontoId`, `pfad`, `anzeigeName`, `rolle`, `uidValidity`, `letzteUid`, `favorit`, `abrufen` |
| `email_nachrichten` | `id`, `kontoId`, `ordnerId`, `uid`, `messageId`, `betreff`, `absender`, `absenderName`, `empfaenger`, `datum`, `gelesen`, `markiert`, `hatAnhang`, `groesse`, `vorschau`, `textGeladen`, `bodyText`, `bodyHtml`, `projektId`, `zuordnungQuelle` (`manuell`/`vorschlag`/`regel`/`ki`), `geloeschtAm`, **KI-Vorbereitung (EM-Phase 1/2 anlegen, bis EM-Phase 8 ungenutzt):** `kategorie` (z. B. `wichtig`/`rechnung`/`newsletter`/`werbung`/`sonstige`), `kiStatus` (`keiner`/`vorgeschlagen`/`bestaetigt`/`abgelehnt`/`fehler`), `kiVorschlag` (Text/JSON-String, kein `JSON_*`-SQL), `kiVerarbeitetAm` |
| `email_anhaenge` | `id`, `nachrichtId`, `dateiname`, `mime`, `groesse`, `hash`, `speicherPfad`, `rechnungStatus` (`offen`/`vorgeschlagen`/`hochgeladen`/`fehler`/`ignoriert`), `rechnungSicherheit` (`hoch`/`mittel`/`niedrig`), `lexwareDateiId`, `lexwareBelegId`, `lexwareFehler`, `uploadClaim`, `trockenlaufAm` |
| `email_zuordnung_regeln` | `id`, `typ`, `muster`, `projektId`, `kundeId`, `aktiv`, `erstelltVon` |
| `email_ki_protokoll` (EM-Phase 8, mit EM-Phase 1 anlegen, damit nur eine Migration) | `id`, `kontoId`, `nachrichtId`, `zeit`, `art`, `tokensEin`, `tokensAus`, `ergebnis` (fester Code) – keine Mailinhalte |

Hinweise: eindeutiger Index `(ordnerId, uid)`; camelCase; keine SQLite-Sonderfunktionen (kein `COLLATE NOCASE`, `INSERT OR REPLACE`, `JSON_*`, `GROUP_CONCAT`); `PgsqlDialect::translate` beachten; `legacy_baseline`/`LegacySchema.php` nicht anfassen.

##### EM-S.6 Teilaufgaben

Aufwand je Aufgabe ≤ 0,5 Arbeitstag (T). **U** = PHPUnit-Unit, **A** = PHPUnit-API (SQLite + PostgreSQL), **J** = `npm.cmd run test:js`.

###### EM-Phase 1 – Gerüst und Konten (1–1,5 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| EM-1.1 | Manifest und Lizenz | `module.json` gültig (name `email`, tier `professional`, feature_flag `email`, `module_class` `App\Modules\Email\Module`); `license.example.json` führt `email` in `modules`; nur mit Lizenz nutzbar (Professional-Paket inkludiert) | `modules/email/module.json`, `license.example.json` | – | A: ohne Lizenz nicht erreichbar | 0,25 |
| EM-1.2 | Rechte und Schalter (Rechtevergabe) | `canEmail`, `canEmailSenden`, `canEmailAdmin` in **allen drei Rollenblöcken** in `src/Auth.php` (Vorschlag: admin alle `true`; master `canEmail`+`canEmailSenden`; normal alle `false`); `modul_email` Default `false` in `getSettings`; in `public/script.js`: Beschriftungen (neben `canLexoffice`), neue Gruppe „E-Mail“ in der Einzelrechte-Liste, Schalter in den Einstellungen; einzeln je Benutzer überschreibbar wie die bestehenden Rechte; danach `npm.cmd run minify` | `src/Auth.php`, `public/script.js`, `public/script.min.js` (generiert) | EM-1.1 | A: Recht fehlt → 403; Schalter aus → 403; Einzelrecht überschreibt Rolle | 0,5 |
| EM-1.3 | Migration Tabellen | alle Tabellen laut EM-S.5 inkl. KI-Vorbereitungsfeldern und `email_ki_protokoll`; idempotent; SQLite und PostgreSQL | `migrations/2027…_create_email_tables.php` | EM-1.1 | A: Tabellen/Spalten vorhanden (beide DB) | 0,5 |
| EM-1.4 | Backup/Restore-Entscheidung und Fixture | `build-backup-fixture.php` erzeugt neue Fixture (E-022: Version vorübergehend anheben); alte Fixtures in `tests/fixtures/backups/` bleiben importierbar; Entscheidung EM-F3 umgesetzt (Textkörper ggf. nicht sichern); Restore ohne Passwörter lauffähig | `tests/bin/build-backup-fixture.php`, `tests/fixtures/backups/`, ggf. `src/Backup/Importer.php` | EM-1.3 | A: Import alter und neuer Fixture | 0,5 |
| EM-1.5 | `EmailKonten` (CRUD, Geheimnisse) | anlegen/ändern/löschen/listen; Passwort per `SecretBox`; leer ändert nie, Löschen nur per `passwort_loeschen` (E-010); Antwort nur `passwortGesetzt`; nicht entschlüsselbar → „Passwort neu eingeben“, kein Absturz; Zugriff privat/gemeinsam am gespeicherten Datensatz (E-099) | `modules/email/backend/EmailKonten.php` | EM-1.3 | U: Verschlüsselung/Zugriffsfälle als Daten; A: kein Klartext in DB/Antwort/Audit | 0,5 |
| EM-1.6 | API-Aktionen Konten | `konten_liste`, `konto_speichern`, `konto_loeschen` (POST; `canEmailAdmin` bzw. Besitzer bei privat); Audit ohne Passwort; Löschen entfernt Nachrichten und Anhangsdateien | `modules/email/backend/Module.php` | EM-1.2, EM-1.5 | A: Recht, GET abgelehnt, Besitzer | 0,5 |
| EM-1.7 | Aktion `konto_testen` | testet IMAP- und SMTP-Login; feste Fehlercodes (`auth`, `verbindung`, `tls`, `host`, `imap_deaktiviert`, `oauth_noetig`) mit festen Texten (E-014); Timeout ≤ 15 s; bedingtes Schreiben von `letzterFehler` (E-003); injizierbare Verbindung (E-034) | `Module.php`, `ImapDienst.php`, `MailService.php` (Verbindungstest additiv) | EM-1.5, EM-2.1 | A: Gut-/Fehlerfälle über Fake | 0,5 |
| EM-1.8 | Einstellungs-UI Konten | Konto anlegen/bearbeiten/löschen, Typ, Signatur, Auto-Upload (nur sichtbar wenn EM-5.1 erfüllt), „Verbindung testen“; Passwortfeld nie vorbefüllt; escaped/`textContent`; Abgleich Vite: Hash-Build statt `?v=` | `modules/email/frontend/**` (ES-Module), `vite.config.js` (Entry), `public/script.js` (nur dynamischer `import()`) | EM-1.6, EM-1.7, EM-1.9 | J: Formularvalidierung | 0,5 |
| EM-1.9 | Provider-Presets | `providers.json` (Daten, nicht Code) mit IMAP/SMTP-Server, Port, Sicherheit und Hinweistext je Anbieter; Auswahl füllt das Formular, Felder bleiben änderbar; Anbieter, die nur OAuth erlauben (Outlook/Hotmail/M365), sind als „Microsoft-Anmeldung“ markiert und bis EM-Phase 7 mit Hinweis deaktiviert; Hinweise siehe Tabelle EM-S.7 | `modules/email/backend/ProviderPresets.php`, `modules/email/providers.json`, `modules/email/frontend/**` | EM-1.5 | U: Presets vollständig/gültig (Falllisten); J: Preset-Anwendung | 0,5 |

###### EM-Phase 2 – Sync und Eingang (3–4 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| EM-2.1 | Abhängigkeit und `ImapDienst`-Kern | `composer require webklex/php-imap`; Anforderungen (`iconv`, `openssl`, `mbstring`, `libxml`) gegen `Dockerfile.app` geprüft und festgehalten; `composer.lock` aktualisiert; Verbindung per Interface injizierbar; Anmeldeart (`authArt`) gekapselt, damit EM-Phase 7 nur einen weiteren Fall ergänzt | `composer.json`, `composer.lock`, `ImapDienst.php` | EM-1.1 | U: Verbindung über Fake | 0,5 |
| EM-2.2 | Fake-IMAP-Fixture | `tests/fixtures/imap/` mit synthetischen Postfächern als Daten (Ordner, Nachrichten mit/ohne Anhang, UIDVALIDITY-Wechsel, Umlaute, kaputte Header); `BK_EMAIL_FAKE_DIR` | `tests/fixtures/imap/**`, `modules/email/backend/FakeImap.php` | EM-2.1 | U: Fixture lesbar | 0,5 |
| EM-2.3 | Ordner abgleichen | Ordnerliste, Rollen (Inbox/Gesendet/Entwürfe/Papierkorb/Spam), neue Ordner anlegen, entfernte inaktiv; Auswahl „abrufen“ je Konto | `ImapDienst.php`, `EmailSync.php` | EM-2.1, EM-1.3 | U: Ordnerfälle als Daten | 0,5 |
| EM-2.4 | Inkrementeller Header-Abruf | nur Header; Erstabruf nur letzte 30 Tage; danach `UID > letzteUid`; UIDVALIDITY-Wechsel → Ordner neu; Dubletten verhindert; Budget je Lauf | `EmailSync.php` | EM-2.2, EM-2.3 | U: Fixture-Fälle | 0,5 |
| EM-2.5 | Abruf-Command und Sperre | `bin/console email:abruf`; Sperre `DATA_DIR/run/email_abruf.lock` mit begrenzter Wartezeit, „gesperrt“ nie als Erfolg (E-021); Claim je Konto vor IMAP-Aufruf (E-003); Fehler je Konto isoliert; Protokollfehler nie im selben try (E-022) | `src/Console/Command/EmailAbrufCommand.php`, `EmailAbrufJob.php`, `bin/console` | EM-2.4 | A/U: parallele Läufe, Konto-Fehler isoliert | 0,5 |
| EM-2.6 | Job-Status, Überwachung, Cron | `JobProtokoll` nur bei Zustandswechsel; Fehlercodes in `MeldungsZustellung::FEHLER_TEXTE`; `email_sync` in `Ueberwachung::JOBS`; Crontab-Zeile alle 5 Min in `Dockerfile.app`; nur aktiv bei `modul_email` | `Ueberwachung.php`, `MeldungsZustellung.php`, `Dockerfile.app` | EM-2.5 | U: Zustandswechsel/Ausbleiben | 0,5 |
| EM-2.7 | Aktion „Jetzt abrufen“ | `jetzt_abrufen` (POST, `canEmail`, nur zugängliche Konten); gleiche Sperre/Claim; Rate-Limit je Konto (≥ 30 s) | `Module.php`, `EmailSync.php` | EM-2.5 | A: Recht, Sperre, Limit | 0,5 |
| EM-2.8 | Nachricht laden | `nachricht_laden` holt Text/HTML + Anhangsliste beim ersten Öffnen und cached; Größenlimit (Text 10 MB, Rest abgeschnitten mit Hinweis) | `Module.php`, `ImapDienst.php` | EM-2.4 | A: Zugriff nur auf zugängliche Konten (E-099) | 0,5 |
| EM-2.9 | HTML-Bereinigung | Whitelist-Tags/-Attribute; entfernt `script`, `iframe`, `object`, `form`, Event-Handler, `javascript:`-/`data:`-URLs; externe Bilder/CSS/Hintergründe blockiert; Links `rel="noopener noreferrer"`; Textfallback bei Parserfehler | `HtmlBereiniger.php` | – | U: Angriffsliste als Daten (`tests/fixtures/email/html-angriffe.json`) | 0,5 |
| EM-2.10 | Anhangsspeicher | Ablage `DATA_DIR/email/<kontoId>/<nachrichtId>/<anhangId>.bin`; Originalname nur bereinigt in DB; SHA-256; Limits (Anhang 25 MB, je Nachricht 50 MB); Pfad nur aus IDs | `AnhangSpeicher.php` | EM-1.3 | U: Pfadfälle (`../`, Nullbyte, Unicode, zu lang) | 0,5 |
| EM-2.11 | Anhang ausliefern | `anhang_laden`: authentifiziert, Rechteprüfung am Datensatz, `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`, Streaming; `data/` außerhalb des Webroots | `Module.php`, `AnhangSpeicher.php` | EM-2.8, EM-2.10 | A: ohne Login/Recht 401/403, fremdes Konto 403, Header | 0,5 |
| EM-2.12 | Gelesen/Markiert | `nachricht_flag` (POST): lokal und per IMAP `STORE`; bei Fehler lokal bleibt, Wiederholung im nächsten Lauf; Sammelaktion | `Module.php`, `ImapDienst.php`, `EmailSync.php` | EM-2.4 | A/U: Fake-IMAP prüft Flag | 0,5 |
| EM-2.13 | Listen-API, Suche, Filter | `nachrichten_liste` (Cursor): Filter Ungelesen, Markiert, Mit Anhang, Ordner, Konto; Suche Betreff/Absender/Vorschau (Prepared Statement, escaped `LIKE`); Favoritenordner | `Module.php` | EM-2.4 | A: Filterkombinationen als Falllisten, beide DB | 0,5 |
| EM-2.14 | Frontend dreispaltig | Ordner/Liste/Lesebereich, Kontenwechsel, Favoritenleiste, Jetzt-abrufen-Button; Navigationspunkt nur bei `modul_email` + `canEmail` + Lizenz | `modules/email/frontend/**`, `public/script.js` (nur dynamischer `import()`) | EM-1.8, EM-2.13 | J: Sortierung/Datum/Filter | 0,5 |
| EM-2.15 | Frontend Lesebereich | bereinigtes HTML in sandboxed `iframe` (`sandbox=""`, `srcdoc`), Textfallback, Anhangsliste, Markieren/Gelesen per Klick | `modules/email/frontend/**` | EM-2.9, EM-2.11, EM-2.14 | J: Escape-Hilfen; Klicktest nur auf ausdrückliche Aufforderung | 0,5 |

###### EM-Phase 3 – Ausgang (2–3 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| EM-3.1 | `MailService` erweitern | neue Methode (z. B. `sendeNachricht`): mehrere Empfänger, CC/BCC, mehrere Anhänge, Text + HTML, `Reply-To`, `In-Reply-To`/`References`, eigene Message-ID; Rückgabe der Roh-MIME für APPEND; **bestehende `send()` unverändert** | `src/Services/MailService.php` | – | U: MIME, Umlaute, Header-Injektion | 0,5 |
| EM-3.2 | SMTP aus Konto | Zugangsdaten und Absender aus `email_konten`; keine Vermischung mit Systemeinstellungen; Anmeldeart gekapselt (EM-Phase 7: OAuth); feste Fehler (E-014) | `EmailKonten.php`, `MailService.php` | EM-1.5, EM-3.1 | A: Versand gegen `fake-smtp.php` | 0,5 |
| EM-3.3 | Entwürfe | `entwurf_speichern` (POST): lokal und optional per IMAP APPEND; Anhänge; Entwurf löschen | `Module.php`, `AnhangSpeicher.php` | EM-2.10, EM-3.1 | A: Speichern/Laden/Löschen, Besitzer | 0,5 |
| EM-3.4 | Senden | `senden` (POST, `canEmailSenden`): Adress-/Größenprüfung; Senden-Claim vor SMTP (kein Doppelversand, E-003/E-022) | `Module.php` | EM-3.2, EM-3.3 | A: Fake-SMTP empfängt genau eine Nachricht; Doppelklick → eine | 0,5 |
| EM-3.5 | Ablage in „Gesendet“ | IMAP APPEND (Roh-MIME aus EM-3.1); APPEND-Fehler = Warnung, nicht Versandfehler; lokale Kopie | `ImapDienst.php`, `EmailSync.php` | EM-3.4, EM-2.2 | U/A: Fake-IMAP erhält Nachricht | 0,5 |
| EM-3.6 | Antworten/Weiterleiten | Präfix, bereinigtes Zitat, „Allen antworten“, `In-Reply-To`/`References`, Anhänge bei Weiterleiten, Signatur | `Module.php` | EM-3.4 | U: Fälle als Daten | 0,5 |
| EM-3.7 | Frontend Verfassen | Dialog mit Empfängerprüfung, Anhängen, Entwurf, Signatur, Absenderkonto, Doppelklick-Sperre | `modules/email/frontend/**` | EM-3.4, EM-3.6 | J: Adressprüfung, Präfix | 0,5 |
| EM-3.8 | „Mail an Kunde“ | Button in Projekt und Kunde: Verfassen mit Kunden-Mail vorbelegt; nach Senden `projektId` gesetzt; nur mit `canEmailSenden` und aktivem Modul | `public/script.js` (nur Einhängepunkt/`import()`), `modules/email/frontend/**`, `Module.php` | EM-3.7, EM-4.1 | A: Zuordnung nach Versand; J: Sichtbarkeit | 0,5 |
| EM-3.9 | Protokollierung der Systemmails (optional, Schalter pro Konto) | Rechnung/Angebot/VDE-Mails aus `EmailActions` werden bei aktivem Schalter zusätzlich protokolliert; kein Eingriff in die Versandlogik, Protokollfehler nie im Versand-try (E-022) | `src/Handlers/EmailActions.php` (nur Hook), `Module.php` | EM-3.4 | A: Systemmail unverändert | 0,5 |

###### EM-Phase 4 – Projektzuordnung (1,5–2 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| EM-4.1 | Manuelle Zuordnung | `zuordnen`/`zuordnung_loeschen` (POST); `Auth::canSeeBaustelle` am gespeicherten Projekt (E-099); Sammelzuordnung; Audit | `Module.php` | EM-2.13 | A: Projekt ohne Zugriff abgelehnt | 0,5 |
| EM-4.2 | Vorschlagslogik | `Zuordnung::vorschlagen`: Kunde über Absender, Projektnummer im Betreff, frühere Zuordnungen, Regeltabelle; nur sichtbare Projekte; Quelle/Gewicht | `Zuordnung.php` | EM-4.1 | U: Fälle als Daten (`tests/fixtures/email/zuordnung.json`) | 0,5 |
| EM-4.3 | Regeltabelle | `regel_speichern`/`regel_loeschen` (`canEmailAdmin`); Typen Absender/Domain/Betreff; Regeln nur als Vorschlag; UI-Liste | `Module.php`, `modules/email/frontend/**` | EM-4.2 | A: CRUD, Rechte | 0,5 |
| EM-4.4 | UI Zuordnung | Dropdown Projekt, Vorschlags-Chips, Drag&Drop Mail → Projekt, Projekt-Badge in der Liste | `modules/email/frontend/**`, `public/script.js` | EM-4.1, EM-4.2 | J: Drag-Daten/Sortierung | 0,5 |
| EM-4.5 | Reiter „E-Mails“ im Projekt | zugeordnete Mails, Zähler, lädt erst beim Öffnen; nur bei aktivem Modul und `canEmail` | `public/script.js` (nur Einhängepunkt/`import()`), `modules/email/frontend/**`, `Module.php` | EM-4.1 | A: nur zugängliche Mails | 0,5 |
| EM-4.6 | Anhang als Projektdokument | Vorher geprüft: keine Service-Funktion vorhanden → `ProjektDokumente::ablegen(...)` aus `FileActions` extrahieren (Bereinigung, gesperrte Endungen, 20 MB, `canWrite<Kategorie>`, `classifyDocument`); `FileActions` nutzt sie (Verhalten unverändert, E-086); Aktion `anhang_in_projekt` (POST) | `src/Services/ProjektDokumente.php`, `FileActions.php`, `Module.php` | EM-4.1, EM-2.10 | A: bestehende Datei-Tests unverändert + neue Fälle | 0,5 |

###### EM-Phase 5 – Rechnungserkennung und Lexware-Upload (2–3 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| EM-5.1 | Sichtbarkeitsregel | `RechnungsUpload::verfuegbar($settings)`: `LicenseService::isModuleAllowed('lexoffice')` **und** `modul_lexoffice` **und** `RechnungsModus::inLexware($settings)`; sonst Aktionen 403, UI unsichtbar; neues Antwortfeld additiv (E-088) | `RechnungsUpload.php`, `Module.php` | EM-1.6 | A: je Bedingung einzeln fehlend | 0,5 |
| EM-5.2 | Erkennung Grundstufe | PDF/JPG/PNG-Anhang + Schlüsselwörter (Rechnung, Invoice, Gutschrift, Rechnungsnr.) in Betreff/Dateiname/Text; `niedrig`/`mittel`; Wortlisten als Daten | `RechnungsErkennung.php` | EM-2.10 | U: Fälle als Daten (`tests/fixtures/email/rechnung-erkennung.json`) | 0,5 |
| EM-5.3 | ZUGFeRD/XRechnung | eingebettetes XML bzw. reine XML mit `horstoeko/zugferd` (hinter `feature_enabled('zugferd')`); Treffer ⇒ `hoch`; Fehler ⇒ Rückfall | `RechnungsErkennung.php` | EM-5.2 | U: synthetische PDF/XML (selbst erzeugt) | 0,5 |
| EM-5.4 | Textprüfung PDF | `smalot/pdfparser` (hinter `feature_enabled('pdfparser')`): Rechnungsnummer, Betrag, IBAN (Prüfsumme); Limits wie `FileActions::extractText` (PDF ≤ 20 MB, Zeitlimit) | `RechnungsErkennung.php` | EM-5.2 | U: synthetische PDFs (dompdf), kaputt/verschlüsselt | 0,5 |
| EM-5.5 | Zuverlässigkeit und Duplikate | `hoch` = strukturiert **oder** (Rechnungsnr. + Betrag + IBAN); `mittel` = Rechnungsnr. oder Betrag + Schlüsselwort; sonst `niedrig`; SHA-256-Duplikat ⇒ `ignoriert` mit Hinweis | `RechnungsErkennung.php`, `RechnungsUpload.php` | EM-5.3, EM-5.4 | U: Falllisten inkl. Randfälle | 0,5 |
| EM-5.6 | `LexofficeClient::postDatei()` | additiv: Multipart `POST /v1/files` (`file`, `type=voucher`); PDF/JPG/PNG (laut Recherche zusätzlich XML) ≤ 5 MB, Prüfung vor dem Senden; Drossel/429-Retry; feste Fehler (E-014); Datei-ID und ggf. Beleg-ID; Transport additiv um Content-Type-Override; `FakeTransport` zeichnet Multipart als Metadaten auf | `LexofficeClient.php`, `LexofficeTransport.php` | – | U/A: Mock (401, 413, 415, 429, 503, Timeout) | 0,5 |
| EM-5.7 | Upload mit Claim | `rechnung_hochladen` (POST, EM-5.1 erfüllt): Claim `UPDATE … WHERE id=? AND rechnungStatus IN (…) AND uploadClaim IS NULL` vor dem API-Aufruf, `rowCount()` prüfen (E-003); bedingter Abschluss; nach Timeout `fehler` mit Hinweis „unklar, in Lexware prüfen“, kein Auto-Retry; IDs gespeichert; Audit | `RechnungsUpload.php`, `Module.php` | EM-5.1, EM-5.6, EM-5.12 | A: parallele Uploads → einer; Timeout aufgezeichnet | 0,5 |
| EM-5.8 | Status und Aktionen | Zustände `offen`/`vorgeschlagen`/`hochgeladen`/`fehler`/`ignoriert`; `rechnung_ignorieren`; nur gültige Übergänge; Erkennung nur nach Herunterladen des Anhangs | `RechnungsUpload.php`, `Module.php` | EM-5.5 | A: Übergangstabelle als Fallliste | 0,5 |
| EM-5.9 | UI Badge und Sammelliste | Badge „Rechnung erkannt (hoch/mittel/niedrig)“; Sammelliste „Erkannte Rechnungen“ mit Bestätigen/Ignorieren; nur bei EM-5.1; Duplikat-Hinweis | `modules/email/frontend/**` | EM-5.8 | J: Status/Filter | 0,5 |
| EM-5.10 | Optionaler Auto-Upload | `autoUploadLexware` (Standard 0); nur `hoch` und EM-5.1; nur wenn Dry-Run **aus** und Auto-Upload ausdrücklich bestätigt (EM-5.12); eigenes Budget im Abruf; Audit je Upload (`auto`, Hash, Konto, Ergebnis); max. 3 Versuche | `EmailAbrufJob.php`, `RechnungsUpload.php` | EM-5.7, EM-5.12 | A: Standard aus; hoch ⇒ Upload, mittel ⇒ Vorschlag; Audit | 0,5 |
| EM-5.11 | Lexware-API-Doku abgleichen | vor Bau `https://developers.lexware.io/docs/` (Files) lesen; Ergebnis in EM-S.10 nachtragen; Abweichungen an EM-5.6 | dieses AP | – | – | 0,25 |
| EM-5.12 | Dry-Run und Sicherheitsabfrage | **Kein Lexware-Testmandant:** Einstellung „Upload-Trockenlauf“ (Standard **an**): Erkennung, Validierung (Format, Größe, Hash, Duplikat) und Aufbau der Anfrage laufen vollständig, der API-Aufruf unterbleibt; Ergebnis im Status (`trockenlaufAm`) und Audit; echter Upload erst nach Ausschalten durch `canEmailAdmin` mit ausdrücklicher Bestätigung; **jeder manuelle Upload fragt vorher** (Dateiname, Größe, Hash, erkannter Betrag/Rechnungsnr., Hinweis „erzeugt einen Beleg im Produktivmandanten, nicht automatisch löschbar“); Auto-Upload zusätzlich eigene Bestätigung | `RechnungsUpload.php`, `Module.php`, `modules/email/frontend/**` | EM-5.6 | A: Trockenlauf ruft Transport nie auf (Mock zählt Aufrufe); ohne Bestätigung kein Upload; U: Anfrageaufbau | 0,5 |

###### EM-Phase 6 – Absicherung und Abnahme (2 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| EM-6.1 | API-Tests Konten/Rechte | Modul aus ⇒ 403; ohne `canEmail`/`canEmailSenden`/`canEmailAdmin` abgelehnt (Rolle und Einzelrecht); privates Konto fremd ⇒ 403; GET auf Schreibaktion ⇒ 405 (nach Rechteprüfung, E-015); Passwort nie in Antwort/DB/Audit | `tests/Api/EmailKontenTest.php` | EM-1.6 | A beide DB | 0,5 |
| EM-6.2 | API-Tests Eingang/Ausgang | Sync (Fake-IMAP), Öffnen, Anhang-Download, Flags, Senden (Fake-SMTP), Gesendet-Ablage, Zuordnung | `tests/Api/EmailNachrichtenTest.php`, `EmailSendenTest.php` | EM-2.12, EM-3.5, EM-4.1 | A beide DB | 0,5 |
| EM-6.3 | Lexware-Upload-Tests (nur Mock) | `FakeTransport`-Fixtures `tests/fixtures/lexoffice/fake/fake-datei-*/`: Gutfall, 401, 413, 429, 503, Timeout, Doppel-Upload, Trockenlauf | `tests/Api/EmailRechnungUploadTest.php`, Fixtures | EM-5.12 | A | 0,5 |
| EM-6.4 | Sicherheitstests | HTML-Angriffe, Pfad-/Dateinamen, Größenlimits, Header-Injektion, keine Secrets in Logs, IDOR auf Nachricht/Anhang/Konto | `tests/Unit/Email/*`, `tests/Api/EmailSicherheitTest.php` | EM-2.9, EM-2.10, EM-3.1 | U + A | 0,5 |
| EM-6.5 | Backup/Restore-Test | Export/Import mit E-Mail-Tabellen auf SQLite und PostgreSQL; alte Fixtures importierbar; nach Restore „Passwort neu eingeben“; fehlende Anhänge ⇒ „nicht mehr verfügbar“ | `tests/Api/BackupEmailTest.php` | EM-1.4, EM-2.10 | A | 0,5 |
| EM-6.6 | Doku und Release | `CHANGELOG.md` (inkl. Abwärtskompatibilität: alte Sicherungen, Altdaten, Clients der Vorversion E-088, Importdateien, Projekt-JSON), `docs/` (Modulmatrix, Cron-Zeile, Provider-Hinweise), `public/bedienungsanleitung.html` (E-081) | `CHANGELOG.md`, `docs/*`, `public/bedienungsanleitung.html` | alle | `node scripts/pruefen.mjs --voll` | 0,5 |
| EM-6.7 | Abnahmetest mit Testpostfach | Checkliste im Januar 2027 nach dem Bau: Konto per Preset anlegen, Verbindung testen, Abruf (30 Tage), Lesen/Anhang, Zuordnung, Senden/Gesendet, Rechnungserkennung im **Trockenlauf**; Zugangsdaten nur lokal, nicht im Repo; Ergebnisprotokoll im AP (Abschnitt 4) | dieses AP | Release-Stand | manuell (Klicktests nur auf ausdrückliche Aufforderung) | 0,5 |

###### EM-Phase 7 – Microsoft-OAuth (2–3 T, EM-Release D)

Hintergrund: Outlook.com/Hotmail/Microsoft 365 erlauben Basic-Auth (Passwort) für IMAP/SMTP nicht mehr (Stand siehe EM-S.7) → OAuth2 mit XOAUTH2.

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| EM-7.1 | Vorbereitung und Entscheidung | Azure-App-Registrierung (Anwendungs-/Client-ID, Redirect-URI der Instanz, delegierte Berechtigungen `IMAP.AccessAsUser.All`, `SMTP.Send`, `offline_access`, Mandantentyp „persönliche + Organisationskonten“) beschrieben; Entscheidung Bibliothek (`league/oauth2-client` vs. schlanker cURL-Aufruf); Client-Secret bzw. öffentlicher Client (PKCE) festgelegt; Einstellungen `ms_oauth_client_id`/`ms_oauth_client_secret` (letzteres in `SECRET_SETTINGS`) | dieses AP, `src/Auth.php` | Offene Punkte EM-O8 | – | 0,5 |
| EM-7.2 | Autorisierungsfluss | Aktionen `oauth_start` (POST, erzeugt `state` + PKCE, Redirect-URL) und `oauth_callback` (prüft `state` am Server, tauscht Code gegen Token); Redirect nur auf feste URL der Instanz; Fehler fest (E-014); Audit ohne Token | `MicrosoftOAuth.php`, `Module.php` | EM-7.1, EM-1.5 | A: ungültiger `state` abgelehnt; Fake-Token-Endpunkt | 0,5 |
| EM-7.3 | Token-Speicher und Refresh | Access-/Refresh-Token verschlüsselt in `oauthTokenEnc`, Ablauf in `oauthAblauf`; Refresh vor Ablauf unter Claim (kein paralleles Refresh, E-003); Widerruf/Fehler ⇒ Konto „Neu anmelden“; Token nie in API/Log | `MicrosoftOAuth.php`, `EmailKonten.php` | EM-7.2 | U: Ablauf-/Refresh-Fälle als Daten; A: kein Token in Antworten | 0,5 |
| EM-7.4 | IMAP mit XOAUTH2 | `ImapDienst` nutzt Access-Token (webklex-OAuth `authentication = oauth`); Test über Fake-IMAP mit XOAUTH2-Prüfung | `ImapDienst.php` | EM-7.3, EM-2.1 | U/A: Fake-IMAP akzeptiert nur gültiges Token | 0,5 |
| EM-7.5 | SMTP mit XOAUTH2 | PHPMailer-OAuth (`PHPMailer\PHPMailer\OAuth` mit eigenem Token-Provider); `MailService` additiv um `authArt` erweitert; bestehender Passwortpfad unverändert | `MailService.php`, `EmailKonten.php` | EM-7.3, EM-3.2 | U/A: Fake-SMTP prüft `AUTH XOAUTH2` | 0,5 |
| EM-7.6 | UI und Presets | „Mit Microsoft anmelden“ im Konto-Formular, Status (verbunden/abgelaufen), Trennen; Presets Outlook/Hotmail/M365 auf OAuth umgestellt, Hinweistexte | `modules/email/frontend/**`, `providers.json` | EM-7.2, EM-1.9 | J: Statusdarstellung | 0,5 |
| EM-7.7 | Absicherung und Doku | Tests für Rechte/IDOR (Token anderer Konten), Doku der Azure-Registrierung in `docs/` und Bedienungsanleitung; Abnahmetest mit einem Microsoft-Testkonto | `tests/Api/EmailOAuthTest.php`, `docs/*`, Anleitung | EM-7.6 | A beide DB | 0,5 |

Optional später (nicht in diesem AP): Google-OAuth nach demselben Muster (`authArt = oauth_google`), nur bei Bedarf, da Gmail mit App-Passwort + 2FA weiter funktioniert.

###### EM-Phase 8 – KI-Postfachpflege mit Gemini (3–4 T, später, optional, EM-Release E)

Standardmäßig aus, Opt-in pro Konto (`kiAktiv`). Nutzt `gemini_api_key` (`Auth::SECRET_SETTINGS`) und den bestehenden Aufrufweg aus `src/Handlers/AiActions.php` / `src/Services/GeminiModelle.php`.

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| EM-8.1 | `GeminiClient` extrahieren | Aufruf aus `AiActions` in `src/Services/GeminiClient.php` mit injizierbarem Transport (E-034); `AiActions` nutzt ihn, Verhalten unverändert; feste Fehler, Schlüssel nie in Logs | `src/Services/GeminiClient.php`, `AiActions.php` | – | U: Mock-Transport; bestehende KI-Tests grün | 0,5 |
| EM-8.2 | Opt-in, Schalter, Limits | `kiAktiv` je Konto (Standard 0), globaler Schalter; Mengenlimit (Mails/Tag) und Kostenlimit (Tokens/Tag) je Instanz; bei Überschreitung Stopp mit Meldung; kein Schlüssel ⇒ Funktion unsichtbar | `Module.php`, `KiPostfach.php`, `modules/email/frontend/**` | EM-8.1, EM-1.3 | A: Standard aus; Limit greift | 0,5 |
| EM-8.3 | Datensparsame Eingabe | an die API nur Absender, Betreff und Textauszug (z. B. ≤ 1.000 Zeichen, bereinigt), **nie Anhänge**, nie Anschrift/Signatur wo erkennbar; Prompt-Vorlage als Daten; Prompt-Injection-Schutz (Mailtext nur als Daten, Ausgabe strikt als festes Schema validiert) | `KiPostfach.php` | EM-8.1 | U: Eingabeaufbereitung, Schema-Validierung, Injektionsfälle | 0,5 |
| EM-8.4 | Kategorisieren | `kategorie` je Mail (`wichtig`/`rechnung`/`newsletter`/`werbung`/`sonstige`); nur als Vorschlag (`kiStatus = vorgeschlagen`); Newsletter/Werbung-Erkennung auch über `List-Unsubscribe` ohne KI | `KiPostfach.php`, `EmailSync.php` | EM-8.3 | U/A: Gemini-Mock, synthetische Mails | 0,5 |
| EM-8.5 | Zuordnungs- und Ordnervorschläge | Vorschlag Projekt (nur sichtbare) und Zielordner; zusätzlich Quelle `ki` in `zuordnungQuelle` erst nach Bestätigung | `KiPostfach.php`, `Zuordnung.php` | EM-8.4, EM-4.2 | U: Fälle als Daten | 0,5 |
| EM-8.6 | Zusammenfassung | Kurzfassung auf Knopfdruck im Lesebereich (nicht automatisch), nicht gespeichert oder nur kurz gecacht | `KiPostfach.php`, `modules/email/frontend/**` | EM-8.3 | U/A: Mock | 0,25 |
| EM-8.7 | Aufräumvorschläge | Liste „Vorschläge“ (z. B. Newsletter älter als X, Werbung): Bestätigen ⇒ **Verschieben** in Papierkorb/Ordner, **nie endgültiges Löschen**; „Rückgängig“ stellt per IMAP-Move zurück (Ursprungsordner gemerkt); Sammelbestätigung mit Anzahl | `KiPostfach.php`, `ImapDienst.php`, `modules/email/frontend/**` | EM-8.4, EM-2.12 | A: kein Löschen möglich, Rückgängig stellt her | 0,5 |
| EM-8.8 | Protokoll und Audit | jede KI-Anfrage in `email_ki_protokoll` (Zeit, Konto, Art, Tokens, Ergebnis – **keine Inhalte**) und Audit-Log (Opt-in/-out, Bestätigungen, Aufräumaktionen) | `KiPostfach.php` | EM-8.2 | A: Protokoll vorhanden, keine Inhalte | 0,25 |
| EM-8.9 | Datenschutz-Hinweis und Tarif | Hinweis im Opt-in-Dialog: Daten gehen an Google; **bezahlten API-Tarif verwenden** (beim kostenlosen Kontingent können Eingaben laut Google zur Modellverbesserung genutzt werden – Stand vor Bau prüfen); DSGVO-Prüfung (Auftragsverarbeitung, Verzeichnis, Information der Mitarbeiter) als Voraussetzung; Text in Bedienungsanleitung | `modules/email/frontend/**`, Anleitung, `docs/` | EM-8.2 | J: Dialog sichtbar; manuell | 0,25 |
| EM-8.10 | Tests und Abnahme | nur synthetische Mails und Gemini-Mock (keine echten Aufrufe in Tests); Sicherheitsfälle (Prompt-Injection, zu lange Eingabe, Limit, deaktiviertes Konto, fremdes Konto); Migration/Backup unverändert kompatibel | `tests/Api/EmailKiTest.php`, `tests/fixtures/email/ki-faelle.json` | EM-8.8 | A beide DB | 0,5 |

##### EM-S.7 Anbieterlage und Provider-Presets

Die folgenden Angaben stammen aus dem Wissensstand der Planung und **sind vor Bau gegen die Anbieterseiten zu prüfen** (Server/Ports ändern sich gelegentlich). Eine Websuche wurde in dieser Sitzung nicht wiederholt.

| Anbieter | IMAP (SSL) | SMTP | Anmeldung | Hinweis in der UI |
|---|---|---|---|---|
| Gmail | `imap.gmail.com`:993 | `smtp.gmail.com`:465 (SSL) bzw. 587 (STARTTLS) | App-Passwort (2-Faktor nötig); Passwort-Login für „weniger sichere Apps“ ist abgeschaltet | „Google-Konto → Sicherheit → 2-Faktor aktivieren → App-Passwort erstellen“; normales Passwort funktioniert nicht |
| Outlook.com / Hotmail / Live | `outlook.office365.com`:993 | `smtp-mail.outlook.com`:587 (STARTTLS) | **nur OAuth2** (Basic-Auth für Privatkonten seit 2024 abgeschaltet) | bis EM-Phase 7: „Anmeldung nicht möglich – Microsoft-Anmeldung folgt“; danach „Mit Microsoft anmelden“ |
| Microsoft 365 (Firma) | `outlook.office365.com`:993 | `smtp.office365.com`:587 | **OAuth2**; Basic-Auth für SMTP-Versand wird von Microsoft schrittweise abgeschaltet (Zeitplan prüfen) | wie Outlook; zusätzlich Admin-Zustimmung im Mandanten möglich nötig |
| t-online | `secureimap.t-online.de`:993 | `securesmtp.t-online.de`:465 (SSL) bzw. 587 | eigenes **Passwort für E-Mail-Programme** (im Kundencenter anlegen) | „Im Kundencenter ‚Passwort für E-Mail-Programme‘ erzeugen und hier verwenden“ |
| Strato | `imap.strato.de`:993 | `smtp.strato.de`:465 (SSL) bzw. 587 | Postfach-Passwort, Benutzername = vollständige Adresse | Server je nach Tarif prüfen |
| GMX | `imap.gmx.net`:993 | `mail.gmx.net`:465 (SSL) bzw. 587 | Passwort; **IMAP/POP3-Zugriff im Postfach unter Einstellungen aktivieren**, ggf. Passwort für externe Programme | „GMX: Einstellungen → E-Mail → POP3/IMAP-Zugriff aktivieren“ |
| web.de | `imap.web.de`:993 | `smtp.web.de`:587 (STARTTLS) | wie GMX | „web.de: Einstellungen → POP3/IMAP-Abruf aktivieren“ |

Abweichungen/Offene Prüfung: genaue Ports/Sicherheitsarten je Anbieter, ob Microsoft für die Firmenkonten des Betriebs inzwischen Basic-Auth für SMTP vollständig abschaltet, ob Google bei Workspace-Konten zusätzliche Admin-Freigaben verlangt. Ergebnis in EM-1.9 und EM-S.10 nachtragen.

##### EM-S.8 Empfohlene Bau-Reihenfolge

**EM-Release A (Lesen und Zuordnen):** EM-1.1 → EM-1.2 → EM-1.3 → EM-1.4 → EM-1.5 → EM-1.6 → EM-1.9 → EM-2.1 → EM-1.7 → EM-1.8 → EM-2.2 → EM-2.3 → EM-2.4 → EM-2.5 → EM-2.6 → EM-2.7 → EM-2.9 → EM-2.10 → EM-2.8 → EM-2.11 → EM-2.12 → EM-2.13 → EM-2.14 → EM-2.15 → EM-4.1 → EM-4.2 → EM-4.3 → EM-4.4 → EM-4.5 → EM-4.6 → EM-6.1 → EM-6.2 (Eingang) → EM-6.4 (Eingang) → EM-6.5 → EM-6.6 (Teil A) → EM-6.7 (Teil A)

**EM-Release C (Rechnung/Lexware, Standard Trockenlauf):** EM-5.11 → EM-5.1 → EM-5.2 → EM-5.3 → EM-5.4 → EM-5.5 → EM-5.6 → EM-5.12 → EM-5.7 → EM-5.8 → EM-5.9 → EM-5.10 → EM-6.3 → EM-6.4 (Teil Lexware) → EM-6.6 (Teil C) → EM-6.7 (Teil C: Trockenlauf; echter Upload nur manuell mit Bestätigung)

**EM-Release B (Ausgang):** EM-3.1 → EM-3.2 → EM-3.3 → EM-3.4 → EM-3.5 → EM-3.6 → EM-3.7 → EM-3.8 → EM-3.9 → EM-6.2 (Senden) → EM-6.4 (Ausgang) → EM-6.6 (Teil B) → EM-6.7 (Teil B)

**EM-Release D (Microsoft-OAuth, im Januar mit einplanen):** EM-7.1 → EM-7.2 → EM-7.3 → EM-7.4 → EM-7.5 → EM-7.6 → EM-7.7. Voraussetzungen: EM-Release A (IMAP) und B (SMTP) stehen; Azure-App-Registrierung vorhanden (Offener Punkt EM-O8). Soll Outlook/Hotmail früh nutzbar sein, kann D nach A (nur IMAP) vorgezogen und SMTP (EM-7.5) nach B ergänzt werden.

**EM-Release E (KI/Gemini, später, optional):** EM-8.1 → EM-8.2 → EM-8.3 → EM-8.4 → EM-8.5 → EM-8.6 → EM-8.7 → EM-8.8 → EM-8.9 → EM-8.10. Voraussetzung: EM-Release A (EM-Release C für Rechnungs-Kategorie, EM-Release B nicht nötig).

Parallelisierbar: EM-2.9/EM-2.10, EM-5.2–EM-5.4, EM-3.1, EM-8.1 (jederzeit).

##### EM-S.9 Aufwand und Release-Aufteilung

| Phase | Inhalt | Richtwert | Summe der Einzelaufgaben |
|---|---|---|---|
| P1 | Gerüst und Konten | 1–1,5 T | ca. 4,25 |
| P2 | Sync und Eingang | 3–4 T | ca. 7,5 |
| P3 | Ausgang | 2–3 T | ca. 4,5 |
| P4 | Projektzuordnung | 1,5–2 T | ca. 3 |
| P5 | Rechnungserkennung + Lexware (inkl. Trockenlauf) | 2–3 T | ca. 5,75 |
| P6 | Absicherung und Abnahmetest | 2 T | ca. 3,5 |
| **P1–P6 (Releases A, C, B)** | | **ca. 12–15 T** | ca. 28,5 |
| P7 | Microsoft-OAuth (EM-Release D) | 2–3 T | ca. 3,5 |
| P8 | KI-Postfachpflege Gemini (EM-Release E, später) | 3–4 T | ca. 3,75 |

Die Summe der Einzelaufgaben übersteigt die Richtwerte; die Richtwerte gelten für eingespieltes Vorgehen (Bündelung nach gemeinsamen Dateien, E-091). Im Januar die Einzelschätzungen als Obergrenze nutzen und nach EM-Release A neu schätzen. Januar-Plan: Bau A, C, B, D; Abnahmetest mit Testpostfach (EM-6.7) nach jedem Release; EM-Phase 8 nicht im Januar.

| Release | Phasen | Inhalt für Nutzer |
|---|---|---|
| **A** | 1 + 2 + 4 (+ Teile 6) | Postfächer lesen, suchen, Projekten zuordnen |
| **C** | 5 (+ Teile 6) | Rechnungen erkennen, Trockenlauf, Upload nach Lexware mit Bestätigung |
| **B** | 3 (+ Teile 6) | Schreiben, Antworten, Weiterleiten, Mail an Kunde |
| **D** | 7 | Outlook/Hotmail/Microsoft 365 per OAuth |
| **E** (später) | 8 | KI-Postfachpflege mit Gemini (Opt-in) |

Empfohlene Reihenfolge **A, C, B, D, später E** (Rechnungsübernahme bringt früh Nutzen; Versand hat das höchste Missbrauchsrisiko; D schaltet die Microsoft-Anbieter frei). Jedes Release: Version + Tag, vorher PHPUnit SQLite + PostgreSQL und `test:js` komplett (E-092).

##### EM-S.10 Lexware-API – Abgleich (Stand 2026-12-19)

Die Seite `developers.lexware.io/docs/` konnte bei der Planung nicht direkt abgerufen werden. Ergebnis einer Websuche (sekundäre Quellen); **vor Bau in EM-5.11 gegen die offizielle Doku bestätigen**:

| Punkt | Stand laut Auftrag | Stand laut Recherche | Folge |
|---|---|---|---|
| Endpoint | `POST /v1/files`, multipart, `type=voucher` | bestätigt (`file`-Teil binär, `type=voucher`) | wie geplant |
| Formate | PDF/JPG/PNG | **zusätzlich XML** (für XRechnung) | XML-Upload nur vermerken, nicht in EM-Release C |
| Größe | bis 5 MB | bestätigt | Prüfung vor dem Senden (EM-5.6) |
| Antwort | Datei-ID | **Datei-ID und Beleg-ID** (Lexware legt zur Datei einen Beleg an) | beide IDs speichern; Dry-Run und Sicherheitsabfrage wegen Beleganlage (EM-5.12) |
| Limit | 2 Anfragen/s | wie Client | Client-Drossel nutzen |
| Host | `https://api.lexware.io` | bestätigt | – |

##### EM-S.11 Risiken

| Risiko | Auswirkung | Gegenmaßnahme |
|---|---|---|
| Datenschutz/Aufbewahrung (DSGVO, private Postfächer) | Haftung, Beschwerden | Löschkonzept und Mitarbeiterhinweis vor Freigabe (EM-O1/EM-O2); privat/gemeinsam strikt trennen; Aufbewahrung je Konto einstellbar |
| Passwörter/OAuth-Token | Missbrauch bei Datenabfluss | `SecretBox`, nie in Logs/API/Audit; App-Passwort statt Hauptpasswort |
| Fehlkennung von Rechnungen / ungewollter Beleg im Produktivmandanten (kein Testmandant) | falscher Beleg in der Buchhaltung | Trockenlauf als Standard, Sicherheitsabfrage, Vorschlag mit Bestätigung, Auto-Upload nur `hoch` und ausdrücklich aktiviert, Duplikat-Hash, Audit |
| Doppelter Upload nach Timeout | doppelter Beleg | Claim vor API-Aufruf, kein Auto-Retry bei unklarem Ergebnis |
| Microsoft-OAuth (Registrierung, Token-Ablauf, Richtlinien-Änderungen) | Outlook/Hotmail-Konten nicht nutzbar | eigene EM-Phase 7, früh Azure-Registrierung klären (EM-O8), Konto-Status „Neu anmelden“ |
| Provider-Eigenheiten (GMX/web.de IMAP aus, t-online Spezialpasswort) | Verbindungsfehler | Presets + Hinweistexte + feste Fehlercodes (`imap_deaktiviert`, `auth`) |
| KI (EM-Phase 8): Datenabfluss, Fehlklassifikation, Prompt-Injection, Kosten | Datenschutzverstoß, verschobene Mails | Opt-in, minimale Daten, bezahlter Tarif, Bestätigung, nur Verschieben, Limits, Protokoll, Schema-Validierung |
| HTML-Mails (XSS, Tracking) | Schadcode | serverseitige Bereinigung + Sandbox + keine externen Ressourcen |
| Mehrbenutzer-Rechte | fremde Mails sichtbar | Rechte am gespeicherten Datensatz (E-099), IDOR-Tests |
| `webklex/php-imap` (Wartung, Server-Eigenheiten) | Abruffehler | Verbindung hinter Interface, Fehlercodes, Abnahmetest mit Testpostfach |
| Backup-Größe/Verlust von Anhängen | Datenverlust bei Restore | Entscheidungen EM-F3/EM-F4, Hinweis in der Doku |
| Abwärtskompatibilität | alte Sicherung/Clients | nur additive Tabellen/Felder, alte Fixtures importierbar, API-Felder additiv (E-088) |

##### EM-S.12 Abnahmekriterien

1. Modul ist ohne Lizenz, bei `modul_email` aus und ohne Recht nicht nutzbar; Standard nach Update: aus. Rechte sind über Rollen **und** einzeln je Benutzer vergebbar.
2. Konten (mehrere, privat/gemeinsam) lassen sich per Provider-Preset anlegen, testen, ändern, löschen; Passwörter/Token nie im Klartext in DB, Antwort, Audit oder Log.
3. Abruf alle 5 Min und per Button; Erstabruf nur 30 Tage/Header; UIDVALIDITY-Wechsel korrekt; parallele Läufe blockieren sich korrekt.
4. Mails lesbar (dreispaltig), durchsuchbar, filterbar; Gelesen/Markiert wird zurückgeschrieben; HTML bereinigt, externe Bilder blockiert.
5. Anhänge außerhalb des Webroots, nur über die authentifizierte API abrufbar.
6. Zuordnung manuell und per Vorschlag; Reiter „E-Mails“ im Projekt; Anhang als Projektdokument übernehmbar.
7. Schreiben/Antworten/Weiterleiten mit Anhängen, Entwürfen, Signatur; Versand einmalig; Kopie in „Gesendet“; „Mail an Kunde“.
8. Rechnungserkennung nur bei erfüllter Lexware-Bedingung sichtbar; Trockenlauf Standard; Upload nur nach Bestätigung und einmalig; Auto-Upload Standard aus und im Audit nachvollziehbar.
9. Backup/Restore enthält Konten und Tabellen; alte Sicherungen importierbar; nach Restore Passwörter/Token neu eingeben (dokumentiert).
10. Alles läuft auf SQLite und PostgreSQL; Tests laufen ohne KI per `node scripts/pruefen.mjs`.
11. (EM-Release D) Outlook/Hotmail/M365-Konto per Microsoft-Anmeldung nutzbar (Lesen und Senden), Token verschlüsselt und automatisch erneuert.
12. (EM-Release E) KI-Funktionen standardmäßig aus, Opt-in je Konto, nur Vorschläge, kein endgültiges Löschen, minimale Daten, Limits und Protokoll vorhanden.

##### EM-S.13 Testmatrix

| Abnahmekriterium | Test | SQLite | PostgreSQL | JS |
|---|---|---|---|---|
| 1 | `EmailKontenTest` (Modul/Recht/Lizenz/Einzelrecht) | ☐ | ☐ | – |
| 2 | `EmailKontenTest`, `EmailSicherheitTest`, `ProviderPresetsTest` | ☐ | ☐ | ☐ |
| 3 | `EmailAbrufTest` (Fake-IMAP) | ☐ | ☐ | – |
| 4 | `EmailNachrichtenTest`, `HtmlBereinigerTest` | ☐ | ☐ | ☐ |
| 5 | `EmailNachrichtenTest` (Anhang), `EmailSicherheitTest` | ☐ | ☐ | – |
| 6 | `EmailZuordnungTest`, Datei-API-Tests | ☐ | ☐ | ☐ |
| 7 | `EmailSendenTest` (Fake-SMTP/-IMAP) | ☐ | ☐ | ☐ |
| 8 | `RechnungsErkennungTest`, `EmailRechnungUploadTest` (Mock, Trockenlauf) | ☐ | ☐ | ☐ |
| 9 | `BackupEmailTest`, Backup-Fixture-Tests | ☐ | ☐ | – |
| 10 | Gesamtlauf `scripts/test-pgsql.ps1` + `phpunit` + `test:js` | ☐ | ☐ | ☐ |
| 11 | `EmailOAuthTest` (Fake-Token-Endpunkt, XOAUTH2) | ☐ | ☐ | ☐ |
| 12 | `EmailKiTest` (Gemini-Mock, synthetische Mails) | ☐ | ☐ | ☐ |

Alle Testdaten sind synthetisch (`example.org`/`example.com`, keine echten IBANs/Konten). Echte Lexware-Aufrufe gibt es in Tests nie; Abnahmetest nur manuell (EM-6.7).

##### EM-S.14 Berücksichtigte Erkenntnisse

E-003, E-010, E-014, E-015, E-018, E-021/E-022/E-027, E-026, E-034, E-036/E-037/E-100, E-081, E-083/E-086, E-087, E-088, E-089, E-090–E-095, E-099, E-106/E-107.

##### EM-S.15 Definition of Done

- Alle Teilaufgaben des jeweiligen Releases erfüllt, zugehörige Abnahmekriterien nachweislich geprüft; Abnahmetest (EM-6.7) protokolliert.
- Jede Teilaufgabe hat Tests (Fälle als Daten); `node scripts/pruefen.mjs` grün; vor Release PHPUnit SQLite + PostgreSQL und `npm.cmd run test:js` komplett grün (E-092); PHPStan ohne neue Baseline-Einträge.
- Migration auf SQLite und PostgreSQL; neue Backup-Fixture eingecheckt; alte Fixtures importierbar.
- Keine Secrets in Code, Logs, Tests, Doku; nur synthetische Testdaten.
- `CHANGELOG.md` (inkl. Abwärtskompatibilität), `docs/`, `public/bedienungsanleitung.html` aktualisiert; Build/Versionen konsistent (`npm run build`, `check-versions.mjs --strict`).
- Review durch Modellfamilie ≠ Entwickler (E-089); Befunde behoben; Lernpunkte in `.github/ki/erkenntnisse.md`.
- Release per `git push origin main` + Tag `vX.Y.Z`; Update nur aus dem GitHub-Release.

##### EM-S.16 Offene Fragen (vor Freigabe G1)

| Nr | Frage | Empfehlung | Antwort |
|---|---|---|---|
| EM-F1 | Entscheidungen EM-E1–EM-E8 aus EM-S.3 | wie empfohlen | ☐ |
| EM-F2 | Rollenstandard der Rechte (`normal` ohne, `master` mit `canEmail`/`canEmailSenden`) | wie genannt | ☐ |
| EM-F3 | Textkörper im Backup | nicht sichern, nur Konten/Zuordnungen/Metadaten | ☐ |
| EM-F4 | `data/email/` in NAS-Abgleich | ja, wenn Anhänge geschäftsrelevant | ☐ |
| EM-F5 | Aufbewahrung lokaler Mailkopien | konfigurierbar, Standard 12 Monate | ☐ |
| EM-F6 | EM-Phase 7 vor EM-Release B ziehen (nur IMAP) | ja, falls Outlook/Hotmail früh gebraucht werden | ☐ |

#### EM-S.17 Offene Punkte ausserhalb des Arbeitspakets

Status: **geklärt** = vom Nutzer entschieden, **offen** = vor/neben dem Bau zu klären.

| Nr | Thema | Befund / Entscheidung | Status |
|---|---|---|---|
| EM-O1 | **Datenschutz/Aufbewahrung** | Aufbewahrungs-, Lösch- und Verarbeitungskonzept (Verzeichnis der Verarbeitungstätigkeiten) für gespiegelte Mails; steuerrechtliche Aufbewahrung gegen Löschpflicht abwägen; Löschkonzept bei Austritt von Mitarbeitern (private Konten) | **offen**, vor EM-Release A |
| EM-O2 | **Mitarbeiterhinweis bei privaten Postfächern** | schriftlicher Hinweis: was gespeichert wird (Header, Inhalt, Anhänge auf dem Firmen-NAS), Admin liest private Inhalte nicht, Vorgehen bei Austritt; ggf. Einwilligung/Betriebsvereinbarung | **offen**, vor EM-Release A |
| EM-O3 | Speicherplatz / Backup-Größe | NAS-Ressourcen laut Nutzer **unkritisch**. Weiterhin: `BackupWriter` sichert keine Dateien aus `data/` (Anhänge nicht im Backup-ZIP), `NasAbgleich::FILTER_REGELN` enthält `data/email` nicht, DB wächst durch Nachrichtentexte → Entscheidung EM-F3/EM-F4 bleibt (technisch, kein Ressourcenproblem) | teilweise geklärt (Ressourcen); EM-F3/EM-F4 **offen** |
| EM-O4 | Restore und Passwörter/Token | `SecretBox`-Schlüssel liegt nicht in der Sicherung → nach Restore auf anderer Instanz Passwörter/Token neu eingeben; in Doku vermerken (EM-6.6) | Dokumentationsaufgabe (in EM-6.6) |
| EM-O5 | PHP-Extensions, Memory/Timeout | NAS-Ressourcen unkritisch. `Dockerfile.app`: PHP 8.3, `memory_limit` 256M, `max_execution_time` 120, keine `ext-imap` (nicht nötig); `iconv`/`openssl`/`libxml` für `webklex` in EM-2.1 prüfen | **geklärt** (Rest in EM-2.1) |
| EM-O6 | Testpostfach | Testpostfach **vorhanden**; Zugangsdaten nur lokal, nie im Repo; Nutzung im Abnahmetest EM-6.7 | **geklärt** |
| EM-O7 | Lexware-API-Key, Tarif, Sandbox | API-Key **vorhanden**, aber **kein Testmandant**: Tests nur gegen Mock; echter Upload nur manuell im Produktivmandanten mit Bestätigung; Dry-Run und Sicherheitsabfrage (EM-5.12); Tarif-Voraussetzung für Beleg-Upload in EM-5.11 mitprüfen | **geklärt** (Tarifprüfung in EM-5.11) |
| EM-O8 | Mail-Provider / OAuth | Anbieter: Gmail, Outlook, Hotmail, t-online, Strato, GMX, web.de → Presets (EM-1.9). Outlook/Hotmail/M365 brauchen OAuth → EM-Phase 7 im Januar. **Offen: Azure-App-Registrierung** (Client-ID, Redirect-URI, Berechtigungen, ggf. Admin-Zustimmung bei Firmenkonto), Entscheidung Bibliothek (EM-7.1) | Anbieter **geklärt**; Azure-Registrierung **offen**, vor EM-Release D |
| EM-O9 | Lizenz-/Tier-Zuordnung | im Professional-Paket inkludiert (`tier` `professional`, kein Sonderkauf); `email` in `license.example.json` (EM-1.1); Schalter Standard aus | **geklärt** |
| EM-O10 | Mehrbenutzer-Rechtekonzept | Rechte müssen über Rollen und einzeln anpassbar sein (EM-E6, Aufgabe EM-1.2: `src/Auth.php` Rollenblöcke + `public/script.js` Beschriftung/Gruppe/Schalter); Detailvergabe (wer sieht gemeinsame Konten, Vertretung) beim Bau festlegen (EM-F2) | Grundsatz **geklärt**, Details EM-F2 |
| EM-O11 | Update-/Release-Prozess | Updates nur aus dem GitHub-Release (kein `deploy/`-Spiegel); neue Composer-Abhängigkeit und Crontab-Zeile erfordern neues Image → Hinweise in CHANGELOG/`docs/installation.md`; je EM-Release E-092 | Prozess bekannt, Hinweise **in EM-6.6** |
| EM-O12 | Hinweistexte zu Auto-Upload | Anleitung: Auto-Upload kann falsch erkannte Dokumente hochladen; erst nach Probebetrieb im Trockenlauf aktivieren | Dokumentationsaufgabe (EM-6.6) |
| EM-O13 | **Gemini-Tarif / DSGVO-Prüfung (EM-Phase 8)** | Bezahlten API-Tarif verwenden; beim kostenlosen Kontingent können Eingaben laut Google zur Modellverbesserung genutzt werden – **aktuell prüfen**; Auftragsverarbeitung, Verzeichnis der Verarbeitungstätigkeiten, Information der Mitarbeiter/Kommunikationspartner klären | **offen**, vor EM-Release E |
| EM-O14 | Zeitplan | Bau und Abnahmetest im Januar 2027 (Releases A, C, B, D); EM-Phase 8 später | **geklärt** |

## 3. Umsetzung

<!-- Entwickler: geänderte Dateien, ausgeführte Prüfungen, Abweichungen vom Plan (je Runde und je Teilpaket) -->

(wird nach Freigabe G1 je Teilpaket gefüllt)

## 4. Tests

<!-- Tester: GRÜN/ROT, neue Tests, Ergebnis SQLite/PostgreSQL (je Runde) -->

| Abnahmekriterium | Test (Datei::Methode) | SQLite | PostgreSQL | JS |
|---|---|---|---|---|
| (E-Mail: siehe EM-S.13; Fahrplan: je Teilpaket-AP) | | | | |

Ergebnisprotokoll des Abnahmetests mit dem Testpostfach (EM-6.7): wird hier eingetragen.

## 5. Review

(wird nach der Umsetzung gefüllt)

## 6. Lernpunkte

(wird nach Abschluss gefüllt)
