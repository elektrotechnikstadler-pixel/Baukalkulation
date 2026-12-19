# AP-20261219-email-modul: Zusatzmodul „E-Mail“ (IMAP/SMTP, Projektzuordnung, Lexware-Rechnungsupload, Microsoft-OAuth, KI-Pflege)

| Feld | Wert |
|---|---|
| Status | geplant (Bau und Abnahmetest: Januar 2027) |
| Typ | Modul |
| Testläufe rot | – |
| Review-Runden | – |
| Commit | – |

## 1 Auftrag

> Neues Zusatzmodul „E-Mail“: Postfächer per IMAP/SMTP anbinden (mehrere Konten, privat oder gemeinsam),
> Mails im Programm lesen, schreiben und Projekten zuordnen, Rechnungen in Anhängen erkennen und
> (optional) nach Lexware Office hochladen. Dieses AP ist **nur Planung** – es entsteht kein Code.

Feststehende Entscheidungen (vom Nutzer bestätigt):

- **IMAP-Bibliothek:** `webklex/php-imap` (reines PHP, keine Docker-Änderung). Versand weiter über PHPMailer/`MailService`.
- **Konten:** mehrere, je Konto eigene Zugangsdaten und Signatur; Konto **privat** (pro Nutzer) oder **gemeinsam** (Firmenpostfach).
- **Anmeldung:** IMAP/SMTP mit App-Passwort (per `SecretBox` verschlüsselt, nie in Logs/API-Antworten, Muster `*_gesetzt`). **Microsoft-OAuth2 (Outlook.com/Hotmail/Microsoft 365) ist Phase 7 und wird im Januar mit eingeplant**; Google-OAuth optional später.
- **Anbieter des Betriebs:** Gmail, Outlook, Hotmail, t-online, Strato, GMX, web.de → Provider-Presets (siehe 2.6, Aufgabe 1.9).
- **Schema:** Phinx-Migration wie `lexoffice`, läuft auf SQLite **und** PostgreSQL, ist in Backup/Restore enthalten.
- **Rechnungsupload zu Lexware:** Standard = Vorschlag mit Bestätigung. Auto-Upload optional pro Konto, Standard aus, nur bei hoher Erkennungssicherheit, im Audit-Log nachvollziehbar. **Es gibt keinen Lexware-Testmandanten**: Tests nur gegen Mock; echter Upload nur manuell mit Bestätigung im Produktivmandanten → Dry-Run-Modus und Sicherheitsabfrage (5.12).
- **Erstabruf:** nur letzte 30 Tage und nur Header; Inhalt/Anhänge erst beim Öffnen bzw. bei Bedarf.
- **Lizenz:** im Professional-Paket inkludiert (`tier` `professional`, kein Sonderkauf). NAS-Ressourcen sind unkritisch.
- **Phase 8 (später, optional, eigenes Release):** KI-Postfachpflege mit Gemini (Opt-in pro Konto).
- **Datenschutz:** ausschließlich synthetische Testdaten (keine echten Postfächer, Mails, Kundendaten, Zugangsdaten) in Fixtures, Tests, Doku und Beispielen. Das vorhandene Testpostfach wird nur für den manuellen Abnahmetest genutzt, seine Zugangsdaten stehen nie im Repo.

## 2 Plan

Freigabe G1: ☐ durch Nutzer am …

### 2.1 Ziel & Abgrenzung

**Ziel:** Modul `modules/email/` (`feature_flag` `email`, `tier` `professional`, Schalter `modul_email` Standard **aus**, Rechte `canEmail`, `canEmailSenden`, `canEmailAdmin`).

**Nicht Teil des APs:** POP3, Google-OAuth (optional später), Kalender-/Kontaktsync, Ersatz der bestehenden Systemmails (Rechnung, Angebot, VDE, Stundenmail), E-Mail-Verschlüsselung (S/MIME/PGP), mobile Ansicht (`mobile.html`).

**Zeitplan:** Bauphase im Januar 2027, danach Abnahmetest mit dem Testpostfach (Aufgabe 6.7). Phase 8 ist ein späteres eigenes Release.

### 2.2 Repo-Befunde, auf denen der Plan aufbaut

| Thema | Befund | Folge für den Plan |
|---|---|---|
| Modulaufbau | `modules/lexoffice/` ist Vorlage: `module.json`, `backend/Module.php` (`dispatch` prüft zuerst `modul_*` → 403, dann `requirePerm`; schreibende Aktionen nur POST, E-015). `ModuleLoader::migrateAll` ruft `Module::migrate($db)`; Modulname `[a-z][a-z0-9_]*` | `email` folgt demselben Muster |
| Rechteliste | `src/Auth.php`: Rechte stehen je Rollenblock (admin/master/normal, ca. Z. 326–430; Beispiel `canLexoffice` Z. 348 true, Z. 423 false); Default `modul_<name> => false` in `getSettings` (ca. Z. 153–161). `public/script.js`: Beschriftung (`canLexoffice: '…'` ca. Z. 15115) und Gruppierung der Einzelrechte (ca. Z. 15186: `{ title: 'Rechnungen & Angebote', keys: [...] }`); Schalter-Checkbox in den Einstellungen (ca. Z. 11602, `lexofficeModulSchalten` ca. Z. 13152) | Rechte werden **an denselben Stellen** ergänzt, damit sie sowohl über die Rolle als auch einzeln je Benutzer vergeben werden können (Aufgabe 1.2); neue Gruppe „E-Mail“ in der Rechteliste |
| Geheimnisse | `Auth::SECRET_SETTINGS` (smtp_pass, gemini_api_key, lexoffice_api_key, wochenplan_display_token), `publicSettings` liefert `*_gesetzt`; `SecretBox` (libsodium), Schlüssel in `DATA_DIR/secret.key` bzw. `BK_SECRET_KEY` | Kontopasswörter und OAuth-Token in **verschlüsselten Spalten** (nicht in `settings`); E-010 (leer ändert nie, Löschen nur per `*_loeschen`) |
| Versand | `MailService::send(cfg, to, toName, subject, html, ?bytes, ?name, mime)`: 1 Empfänger, 1 Anhang, nur HTML, kein CC/BCC/Reply-To/In-Reply-To, keine Roh-Nachricht | für Phase 3 **rückwärtskompatibel** erweitern; bestehende Aufrufer (`EmailActions`, `SystemJobActions`, `MitarbeiterStundenMail`, `MeldungsZustellung`) bleiben unverändert |
| Jobs | `Planer::lauf` (Cron jede Minute); `NasJob` als Muster „eigener Prozess + Sperre `DATA_DIR/run/*.lock` + eigene Crontab-Zeile (`Dockerfile.app`)“; `Ueberwachung::JOBS` (Z. 17); Fehlercodes zusätzlich in `MeldungsZustellung::FEHLER_TEXTE` | IMAP-Abruf als eigener Console-Befehl `email:abruf` (Entscheidung E1) |
| Lexware-Client | `LexofficeClient` (nur JSON, Drossel 0,55 s, 429-Retry, feste Fehlermeldungen E-014, `ausEinstellungen()` mit `BK_LEXOFFICE_FAKE_DIR` → `FakeTransport`); `LexofficeTransport::senden(methode, pfad, header, ?body)` mit festen JSON-Headern | `postDatei()` braucht Multipart: Transport additiv erweitern |
| Betriebsart | `RechnungsModus::inLexware($settings)` = `modul_lexoffice` **und** `rechnung_erzeugung = lexware`; Lizenz `LicenseService::isModuleAllowed('lexoffice')` | Upload nur bei allen drei Bedingungen |
| Gemini | Einstellung `gemini_api_key` (in `SECRET_SETTINGS`, Default `''` in `Auth::getSettings`); `src/Handlers/AiActions.php` (Z. 37 liest den Schlüssel, Z. 108 baut die URL `generativelanguage.googleapis.com/v1beta/models/…`); `src/Services/GeminiModelle.php` (Modellwahl, `URL`-Konstante) | Phase 8 nutzt dieselbe Einstellung und denselben Aufrufweg; Aufruf in einen kleinen Service (`GeminiClient`) mit injizierbarem Transport extrahieren, bestehendes Verhalten unverändert |
| Abhängigkeiten | `composer.json` enthält bereits `horstoeko/zugferd`, `smalot/pdfparser`, `phpmailer/phpmailer`, `dompdf`, `phinx` | neu: `webklex/php-imap`; für Phase 7 ggf. `league/oauth2-client` (+ `thenetworg/oauth2-azure` oder eigener schlanker Token-Aufruf per cURL) – Entscheidung in 7.1 |
| Projektdokumente | `FileActions::uploadFile()`/`saveGeneratedFile()`; Ablage `UPLOADS_DIR/<Projektname>/<Kategorie>/`; **keine wiederverwendbare Service-Funktion** | Extraktion in `ProjektDokumente` (4.6) |
| Backup | `BackupWriter` sichert nur `baukalkulation.json`, DB und `manifest` – **keine Dateien aus `data/`**; `Importer` kopiert alle Tabellen außer `SKIP_TABLES`; `SecretBox`-Schlüssel nicht im Backup | `email_*`-Tabellen sind im DB-Backup; Anhänge nicht; Passwörter/Token nach Restore auf anderer Instanz nicht entschlüsselbar |
| NAS-Abgleich | `NasAbgleich::FILTER_REGELN` = Positivliste; `data/email` nicht enthalten | bewusste Entscheidung nötig (F4, E-026) |
| Frontend | `public/modules/<name>/`; `?v=` in `index.html`; `sw.js` `CACHE_VERSION`; `node scripts/check-versions.mjs --strict`; `script.min.js` nie direkt ändern | E-106/E-107 beachten |
| Tests | `tests/Api/` (`ApiTestCase`), Lexoffice-Fixtures `tests/fixtures/lexoffice/fake/<schlüssel>/<METHODE>_<pfad>.json`, Fake-SMTP `tests/fixtures/smtp/fake-smtp.php`, Prüflauf `node scripts/pruefen.mjs` | Fake-IMAP, Fake-OAuth, Gemini-Mock nach demselben Muster; Fälle als Daten (E-037/E-100) |

### 2.3 Entscheidungen (zur Freigabe G1)

| Nr | Entscheidung | Empfehlung | Begründung |
|---|---|---|---|
| E1 | Abruf als Planer-Schritt oder eigener Prozess | **eigener Prozess** `bin/console email:abruf` + eigene Crontab-Zeile (alle 5 Min) + Sperre `DATA_DIR/run/email_abruf.lock` | IMAP kann lange dauern; Planer bewusst nicht erweitern (Muster `NasJob`) |
| E2 | Passwörter und OAuth-Token | verschlüsselte Spalten `passwortEnc`, `oauthTokenEnc` (`enc:v1:…` via `SecretBox`) | mehrere Konten passen nicht in `settings` |
| E3 | Anhänge | `DATA_DIR/email/<kontoId>/<nachrichtId>/<anhangId>.bin` (Dateiname = ID, Originalname nur in DB) | kein Webroot, keine Pfadinjektion |
| E4 | Nachrichtentexte | nur Header sofort; Text/HTML beim Öffnen, in DB gecacht; Backup-Ausnahme siehe F3 | Backup-Größe |
| E5 | Zugriff | privates Konto nur für den Besitzer (Admin verwaltet/löscht, liest aber nicht); gemeinsames Konto für Nutzer mit `canEmail` und Konto-Freigabe | Mehrbenutzer-Rechtekonzept |
| E6 | Rechte | Rechte in den bestehenden Rollenblöcken **und** einzeln je Benutzer vergebbar (Rechteliste in `public/script.js`) | Vorgabe Nutzer |
| E7 | Datenmodell für KI vorbereiten | bereits in Phase 1/2 Felder für Kategorie, KI-Vorschlag und KI-Status anlegen (siehe 2.5), aber in Phase 1–7 ungenutzt | spätere Migration entfällt, Backup/Alt-Import bleiben kompatibel |
| E8 | Lexware-Upload ohne Testmandant | **Dry-Run** (Standard bei erster Aktivierung) + Sicherheitsabfrage vor jedem echten Upload; Auto-Upload erst nach schriftlicher Aktivierung | Upload erzeugt im Produktivmandanten einen echten Beleg |

### 2.4 Architektur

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
public/modules/email/email.js / email.css
```

Datenfluss Eingang: Cron → `email:abruf` → je Konto `ImapDienst` → Header in `email_nachrichten` → Frontend lädt Liste → Öffnen lädt Inhalt nach → Anhang per authentifizierter API.

### 2.5 Datenmodell (SQLite-Syntax, DDL wie `20261127000000_create_lexoffice_tables.php`)

| Tabelle | Wichtige Spalten |
|---|---|
| `email_konten` | `id`, `name`, `typ` (`privat`/`gemeinsam`), `besitzer`, `adresse`, `anzeigeName`, `provider` (`gmail`/`outlook`/`hotmail`/`tonline`/`strato`/`gmx`/`webde`/`sonstige`), `authArt` (`passwort`/`oauth_microsoft`, später `oauth_google`), `imapHost`, `imapPort`, `imapSicherheit`, `smtpHost`, `smtpPort`, `smtpSicherheit`, `benutzername`, `passwortEnc`, `oauthTokenEnc`, `oauthAblauf`, `signatur`, `autoUploadLexware` (0/1, Standard 0), `kiAktiv` (0/1, Standard 0, Phase 8), `aktiv`, `letzterAbruf`, `letzterFehler` (fester Code), `erstelltAm` |
| `email_ordner` | `id`, `kontoId`, `pfad`, `anzeigeName`, `rolle`, `uidValidity`, `letzteUid`, `favorit`, `abrufen` |
| `email_nachrichten` | `id`, `kontoId`, `ordnerId`, `uid`, `messageId`, `betreff`, `absender`, `absenderName`, `empfaenger`, `datum`, `gelesen`, `markiert`, `hatAnhang`, `groesse`, `vorschau`, `textGeladen`, `bodyText`, `bodyHtml`, `projektId`, `zuordnungQuelle` (`manuell`/`vorschlag`/`regel`/`ki`), `geloeschtAm`, **KI-Vorbereitung (Phase 1/2 anlegen, bis Phase 8 ungenutzt):** `kategorie` (z. B. `wichtig`/`rechnung`/`newsletter`/`werbung`/`sonstige`), `kiStatus` (`keiner`/`vorgeschlagen`/`bestaetigt`/`abgelehnt`/`fehler`), `kiVorschlag` (Text/JSON-String, kein `JSON_*`-SQL), `kiVerarbeitetAm` |
| `email_anhaenge` | `id`, `nachrichtId`, `dateiname`, `mime`, `groesse`, `hash`, `speicherPfad`, `rechnungStatus` (`offen`/`vorgeschlagen`/`hochgeladen`/`fehler`/`ignoriert`), `rechnungSicherheit` (`hoch`/`mittel`/`niedrig`), `lexwareDateiId`, `lexwareBelegId`, `lexwareFehler`, `uploadClaim`, `trockenlaufAm` |
| `email_zuordnung_regeln` | `id`, `typ`, `muster`, `projektId`, `kundeId`, `aktiv`, `erstelltVon` |
| `email_ki_protokoll` (Phase 8, mit Phase 1 anlegen, damit nur eine Migration) | `id`, `kontoId`, `nachrichtId`, `zeit`, `art`, `tokensEin`, `tokensAus`, `ergebnis` (fester Code) – keine Mailinhalte |

Hinweise: eindeutiger Index `(ordnerId, uid)`; camelCase; keine SQLite-Sonderfunktionen (kein `COLLATE NOCASE`, `INSERT OR REPLACE`, `JSON_*`, `GROUP_CONCAT`); `PgsqlDialect::translate` beachten; `legacy_baseline`/`LegacySchema.php` nicht anfassen.

### 2.6 Teilaufgaben

Aufwand je Aufgabe ≤ 0,5 Arbeitstag (T). **U** = PHPUnit-Unit, **A** = PHPUnit-API (SQLite + PostgreSQL), **J** = `npm.cmd run test:js`.

#### Phase 1 – Gerüst und Konten (1–1,5 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| 1.1 | Manifest und Lizenz | `module.json` gültig (name `email`, tier `professional`, feature_flag `email`, `module_class` `App\Modules\Email\Module`); `license.example.json` führt `email` in `modules`; nur mit Lizenz nutzbar (Professional-Paket inkludiert) | `modules/email/module.json`, `license.example.json` | – | A: ohne Lizenz nicht erreichbar | 0,25 |
| 1.2 | Rechte und Schalter (Rechtevergabe) | `canEmail`, `canEmailSenden`, `canEmailAdmin` in **allen drei Rollenblöcken** in `src/Auth.php` (Vorschlag: admin alle `true`; master `canEmail`+`canEmailSenden`; normal alle `false`); `modul_email` Default `false` in `getSettings`; in `public/script.js`: Beschriftungen (neben `canLexoffice`), neue Gruppe „E-Mail“ in der Einzelrechte-Liste, Schalter in den Einstellungen; einzeln je Benutzer überschreibbar wie die bestehenden Rechte; danach `npm.cmd run minify` | `src/Auth.php`, `public/script.js`, `public/script.min.js` (generiert) | 1.1 | A: Recht fehlt → 403; Schalter aus → 403; Einzelrecht überschreibt Rolle | 0,5 |
| 1.3 | Migration Tabellen | alle Tabellen laut 2.5 inkl. KI-Vorbereitungsfeldern und `email_ki_protokoll`; idempotent; SQLite und PostgreSQL | `migrations/2027…_create_email_tables.php` | 1.1 | A: Tabellen/Spalten vorhanden (beide DB) | 0,5 |
| 1.4 | Backup/Restore-Entscheidung und Fixture | `build-backup-fixture.php` erzeugt neue Fixture (E-022: Version vorübergehend anheben); alte Fixtures in `tests/fixtures/backups/` bleiben importierbar; Entscheidung F3 umgesetzt (Textkörper ggf. nicht sichern); Restore ohne Passwörter lauffähig | `tests/bin/build-backup-fixture.php`, `tests/fixtures/backups/`, ggf. `src/Backup/Importer.php` | 1.3 | A: Import alter und neuer Fixture | 0,5 |
| 1.5 | `EmailKonten` (CRUD, Geheimnisse) | anlegen/ändern/löschen/listen; Passwort per `SecretBox`; leer ändert nie, Löschen nur per `passwort_loeschen` (E-010); Antwort nur `passwortGesetzt`; nicht entschlüsselbar → „Passwort neu eingeben“, kein Absturz; Zugriff privat/gemeinsam am gespeicherten Datensatz (E-099) | `modules/email/backend/EmailKonten.php` | 1.3 | U: Verschlüsselung/Zugriffsfälle als Daten; A: kein Klartext in DB/Antwort/Audit | 0,5 |
| 1.6 | API-Aktionen Konten | `konten_liste`, `konto_speichern`, `konto_loeschen` (POST; `canEmailAdmin` bzw. Besitzer bei privat); Audit ohne Passwort; Löschen entfernt Nachrichten und Anhangsdateien | `modules/email/backend/Module.php` | 1.2, 1.5 | A: Recht, GET abgelehnt, Besitzer | 0,5 |
| 1.7 | Aktion `konto_testen` | testet IMAP- und SMTP-Login; feste Fehlercodes (`auth`, `verbindung`, `tls`, `host`, `imap_deaktiviert`, `oauth_noetig`) mit festen Texten (E-014); Timeout ≤ 15 s; bedingtes Schreiben von `letzterFehler` (E-003); injizierbare Verbindung (E-034) | `Module.php`, `ImapDienst.php`, `MailService.php` (Verbindungstest additiv) | 1.5, 2.1 | A: Gut-/Fehlerfälle über Fake | 0,5 |
| 1.8 | Einstellungs-UI Konten | Konto anlegen/bearbeiten/löschen, Typ, Signatur, Auto-Upload (nur sichtbar wenn 5.1 erfüllt), „Verbindung testen“; Passwortfeld nie vorbefüllt; escaped/`textContent`; Cache-Busting laut `frontend.instructions.md` | `public/modules/email/email.js`, `email.css`, `public/index.html`, `public/sw.js` | 1.6, 1.7, 1.9 | J: Formularvalidierung | 0,5 |
| 1.9 | Provider-Presets | `providers.json` (Daten, nicht Code) mit IMAP/SMTP-Server, Port, Sicherheit und Hinweistext je Anbieter; Auswahl füllt das Formular, Felder bleiben änderbar; Anbieter, die nur OAuth erlauben (Outlook/Hotmail/M365), sind als „Microsoft-Anmeldung“ markiert und bis Phase 7 mit Hinweis deaktiviert; Hinweise siehe Tabelle 2.7 | `modules/email/backend/ProviderPresets.php`, `modules/email/providers.json`, `email.js` | 1.5 | U: Presets vollständig/gültig (Falllisten); J: Preset-Anwendung | 0,5 |

#### Phase 2 – Sync und Eingang (3–4 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| 2.1 | Abhängigkeit und `ImapDienst`-Kern | `composer require webklex/php-imap`; Anforderungen (`iconv`, `openssl`, `mbstring`, `libxml`) gegen `Dockerfile.app` geprüft und festgehalten; `composer.lock` aktualisiert; Verbindung per Interface injizierbar; Anmeldeart (`authArt`) gekapselt, damit Phase 7 nur einen weiteren Fall ergänzt | `composer.json`, `composer.lock`, `ImapDienst.php` | 1.1 | U: Verbindung über Fake | 0,5 |
| 2.2 | Fake-IMAP-Fixture | `tests/fixtures/imap/` mit synthetischen Postfächern als Daten (Ordner, Nachrichten mit/ohne Anhang, UIDVALIDITY-Wechsel, Umlaute, kaputte Header); `BK_EMAIL_FAKE_DIR` | `tests/fixtures/imap/**`, `modules/email/backend/FakeImap.php` | 2.1 | U: Fixture lesbar | 0,5 |
| 2.3 | Ordner abgleichen | Ordnerliste, Rollen (Inbox/Gesendet/Entwürfe/Papierkorb/Spam), neue Ordner anlegen, entfernte inaktiv; Auswahl „abrufen“ je Konto | `ImapDienst.php`, `EmailSync.php` | 2.1, 1.3 | U: Ordnerfälle als Daten | 0,5 |
| 2.4 | Inkrementeller Header-Abruf | nur Header; Erstabruf nur letzte 30 Tage; danach `UID > letzteUid`; UIDVALIDITY-Wechsel → Ordner neu; Dubletten verhindert; Budget je Lauf | `EmailSync.php` | 2.2, 2.3 | U: Fixture-Fälle | 0,5 |
| 2.5 | Abruf-Command und Sperre | `bin/console email:abruf`; Sperre `DATA_DIR/run/email_abruf.lock` mit begrenzter Wartezeit, „gesperrt“ nie als Erfolg (E-021); Claim je Konto vor IMAP-Aufruf (E-003); Fehler je Konto isoliert; Protokollfehler nie im selben try (E-022) | `src/Console/Command/EmailAbrufCommand.php`, `EmailAbrufJob.php`, `bin/console` | 2.4 | A/U: parallele Läufe, Konto-Fehler isoliert | 0,5 |
| 2.6 | Job-Status, Überwachung, Cron | `JobProtokoll` nur bei Zustandswechsel; Fehlercodes in `MeldungsZustellung::FEHLER_TEXTE`; `email_sync` in `Ueberwachung::JOBS`; Crontab-Zeile alle 5 Min in `Dockerfile.app`; nur aktiv bei `modul_email` | `Ueberwachung.php`, `MeldungsZustellung.php`, `Dockerfile.app` | 2.5 | U: Zustandswechsel/Ausbleiben | 0,5 |
| 2.7 | Aktion „Jetzt abrufen“ | `jetzt_abrufen` (POST, `canEmail`, nur zugängliche Konten); gleiche Sperre/Claim; Rate-Limit je Konto (≥ 30 s) | `Module.php`, `EmailSync.php` | 2.5 | A: Recht, Sperre, Limit | 0,5 |
| 2.8 | Nachricht laden | `nachricht_laden` holt Text/HTML + Anhangsliste beim ersten Öffnen und cached; Größenlimit (Text 10 MB, Rest abgeschnitten mit Hinweis) | `Module.php`, `ImapDienst.php` | 2.4 | A: Zugriff nur auf zugängliche Konten (E-099) | 0,5 |
| 2.9 | HTML-Bereinigung | Whitelist-Tags/-Attribute; entfernt `script`, `iframe`, `object`, `form`, Event-Handler, `javascript:`-/`data:`-URLs; externe Bilder/CSS/Hintergründe blockiert; Links `rel="noopener noreferrer"`; Textfallback bei Parserfehler | `HtmlBereiniger.php` | – | U: Angriffsliste als Daten (`tests/fixtures/email/html-angriffe.json`) | 0,5 |
| 2.10 | Anhangsspeicher | Ablage `DATA_DIR/email/<kontoId>/<nachrichtId>/<anhangId>.bin`; Originalname nur bereinigt in DB; SHA-256; Limits (Anhang 25 MB, je Nachricht 50 MB); Pfad nur aus IDs | `AnhangSpeicher.php` | 1.3 | U: Pfadfälle (`../`, Nullbyte, Unicode, zu lang) | 0,5 |
| 2.11 | Anhang ausliefern | `anhang_laden`: authentifiziert, Rechteprüfung am Datensatz, `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`, Streaming; `data/` außerhalb des Webroots | `Module.php`, `AnhangSpeicher.php` | 2.8, 2.10 | A: ohne Login/Recht 401/403, fremdes Konto 403, Header | 0,5 |
| 2.12 | Gelesen/Markiert | `nachricht_flag` (POST): lokal und per IMAP `STORE`; bei Fehler lokal bleibt, Wiederholung im nächsten Lauf; Sammelaktion | `Module.php`, `ImapDienst.php`, `EmailSync.php` | 2.4 | A/U: Fake-IMAP prüft Flag | 0,5 |
| 2.13 | Listen-API, Suche, Filter | `nachrichten_liste` (Cursor): Filter Ungelesen, Markiert, Mit Anhang, Ordner, Konto; Suche Betreff/Absender/Vorschau (Prepared Statement, escaped `LIKE`); Favoritenordner | `Module.php` | 2.4 | A: Filterkombinationen als Falllisten, beide DB | 0,5 |
| 2.14 | Frontend dreispaltig | Ordner/Liste/Lesebereich, Kontenwechsel, Favoritenleiste, Jetzt-abrufen-Button; Navigationspunkt nur bei `modul_email` + `canEmail` + Lizenz | `email.js`, `email.css`, `index.html` | 1.8, 2.13 | J: Sortierung/Datum/Filter | 0,5 |
| 2.15 | Frontend Lesebereich | bereinigtes HTML in sandboxed `iframe` (`sandbox=""`, `srcdoc`), Textfallback, Anhangsliste, Markieren/Gelesen per Klick | `email.js`, `email.css` | 2.9, 2.11, 2.14 | J: Escape-Hilfen; Klicktest nur auf ausdrückliche Aufforderung | 0,5 |

#### Phase 3 – Ausgang (2–3 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| 3.1 | `MailService` erweitern | neue Methode (z. B. `sendeNachricht`): mehrere Empfänger, CC/BCC, mehrere Anhänge, Text + HTML, `Reply-To`, `In-Reply-To`/`References`, eigene Message-ID; Rückgabe der Roh-MIME für APPEND; **bestehende `send()` unverändert** | `src/Services/MailService.php` | – | U: MIME, Umlaute, Header-Injektion | 0,5 |
| 3.2 | SMTP aus Konto | Zugangsdaten und Absender aus `email_konten`; keine Vermischung mit Systemeinstellungen; Anmeldeart gekapselt (Phase 7: OAuth); feste Fehler (E-014) | `EmailKonten.php`, `MailService.php` | 1.5, 3.1 | A: Versand gegen `fake-smtp.php` | 0,5 |
| 3.3 | Entwürfe | `entwurf_speichern` (POST): lokal und optional per IMAP APPEND; Anhänge; Entwurf löschen | `Module.php`, `AnhangSpeicher.php` | 2.10, 3.1 | A: Speichern/Laden/Löschen, Besitzer | 0,5 |
| 3.4 | Senden | `senden` (POST, `canEmailSenden`): Adress-/Größenprüfung; Senden-Claim vor SMTP (kein Doppelversand, E-003/E-022) | `Module.php` | 3.2, 3.3 | A: Fake-SMTP empfängt genau eine Nachricht; Doppelklick → eine | 0,5 |
| 3.5 | Ablage in „Gesendet“ | IMAP APPEND (Roh-MIME aus 3.1); APPEND-Fehler = Warnung, nicht Versandfehler; lokale Kopie | `ImapDienst.php`, `EmailSync.php` | 3.4, 2.2 | U/A: Fake-IMAP erhält Nachricht | 0,5 |
| 3.6 | Antworten/Weiterleiten | Präfix, bereinigtes Zitat, „Allen antworten“, `In-Reply-To`/`References`, Anhänge bei Weiterleiten, Signatur | `Module.php` | 3.4 | U: Fälle als Daten | 0,5 |
| 3.7 | Frontend Verfassen | Dialog mit Empfängerprüfung, Anhängen, Entwurf, Signatur, Absenderkonto, Doppelklick-Sperre | `email.js`, `email.css` | 3.4, 3.6 | J: Adressprüfung, Präfix | 0,5 |
| 3.8 | „Mail an Kunde“ | Button in Projekt und Kunde: Verfassen mit Kunden-Mail vorbelegt; nach Senden `projektId` gesetzt; nur mit `canEmailSenden` und aktivem Modul | `public/script.js`, `email.js`, `Module.php` | 3.7, 4.1 | A: Zuordnung nach Versand; J: Sichtbarkeit | 0,5 |
| 3.9 | Protokollierung der Systemmails (optional, Schalter pro Konto) | Rechnung/Angebot/VDE-Mails aus `EmailActions` werden bei aktivem Schalter zusätzlich protokolliert; kein Eingriff in die Versandlogik, Protokollfehler nie im Versand-try (E-022) | `src/Handlers/EmailActions.php` (nur Hook), `Module.php` | 3.4 | A: Systemmail unverändert | 0,5 |

#### Phase 4 – Projektzuordnung (1,5–2 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| 4.1 | Manuelle Zuordnung | `zuordnen`/`zuordnung_loeschen` (POST); `Auth::canSeeBaustelle` am gespeicherten Projekt (E-099); Sammelzuordnung; Audit | `Module.php` | 2.13 | A: Projekt ohne Zugriff abgelehnt | 0,5 |
| 4.2 | Vorschlagslogik | `Zuordnung::vorschlagen`: Kunde über Absender, Projektnummer im Betreff, frühere Zuordnungen, Regeltabelle; nur sichtbare Projekte; Quelle/Gewicht | `Zuordnung.php` | 4.1 | U: Fälle als Daten (`tests/fixtures/email/zuordnung.json`) | 0,5 |
| 4.3 | Regeltabelle | `regel_speichern`/`regel_loeschen` (`canEmailAdmin`); Typen Absender/Domain/Betreff; Regeln nur als Vorschlag; UI-Liste | `Module.php`, `email.js` | 4.2 | A: CRUD, Rechte | 0,5 |
| 4.4 | UI Zuordnung | Dropdown Projekt, Vorschlags-Chips, Drag&Drop Mail → Projekt, Projekt-Badge in der Liste | `email.js`, `email.css`, `public/script.js` | 4.1, 4.2 | J: Drag-Daten/Sortierung | 0,5 |
| 4.5 | Reiter „E-Mails“ im Projekt | zugeordnete Mails, Zähler, lädt erst beim Öffnen; nur bei aktivem Modul und `canEmail` | `public/script.js`, `email.js`, `Module.php` | 4.1 | A: nur zugängliche Mails | 0,5 |
| 4.6 | Anhang als Projektdokument | Vorher geprüft: keine Service-Funktion vorhanden → `ProjektDokumente::ablegen(...)` aus `FileActions` extrahieren (Bereinigung, gesperrte Endungen, 20 MB, `canWrite<Kategorie>`, `classifyDocument`); `FileActions` nutzt sie (Verhalten unverändert, E-086); Aktion `anhang_in_projekt` (POST) | `src/Services/ProjektDokumente.php`, `FileActions.php`, `Module.php` | 4.1, 2.10 | A: bestehende Datei-Tests unverändert + neue Fälle | 0,5 |

#### Phase 5 – Rechnungserkennung und Lexware-Upload (2–3 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| 5.1 | Sichtbarkeitsregel | `RechnungsUpload::verfuegbar($settings)`: `LicenseService::isModuleAllowed('lexoffice')` **und** `modul_lexoffice` **und** `RechnungsModus::inLexware($settings)`; sonst Aktionen 403, UI unsichtbar; neues Antwortfeld additiv (E-088) | `RechnungsUpload.php`, `Module.php` | 1.6 | A: je Bedingung einzeln fehlend | 0,5 |
| 5.2 | Erkennung Grundstufe | PDF/JPG/PNG-Anhang + Schlüsselwörter (Rechnung, Invoice, Gutschrift, Rechnungsnr.) in Betreff/Dateiname/Text; `niedrig`/`mittel`; Wortlisten als Daten | `RechnungsErkennung.php` | 2.10 | U: Fälle als Daten (`tests/fixtures/email/rechnung-erkennung.json`) | 0,5 |
| 5.3 | ZUGFeRD/XRechnung | eingebettetes XML bzw. reine XML mit `horstoeko/zugferd` (hinter `feature_enabled('zugferd')`); Treffer ⇒ `hoch`; Fehler ⇒ Rückfall | `RechnungsErkennung.php` | 5.2 | U: synthetische PDF/XML (selbst erzeugt) | 0,5 |
| 5.4 | Textprüfung PDF | `smalot/pdfparser` (hinter `feature_enabled('pdfparser')`): Rechnungsnummer, Betrag, IBAN (Prüfsumme); Limits wie `FileActions::extractText` (PDF ≤ 20 MB, Zeitlimit) | `RechnungsErkennung.php` | 5.2 | U: synthetische PDFs (dompdf), kaputt/verschlüsselt | 0,5 |
| 5.5 | Zuverlässigkeit und Duplikate | `hoch` = strukturiert **oder** (Rechnungsnr. + Betrag + IBAN); `mittel` = Rechnungsnr. oder Betrag + Schlüsselwort; sonst `niedrig`; SHA-256-Duplikat ⇒ `ignoriert` mit Hinweis | `RechnungsErkennung.php`, `RechnungsUpload.php` | 5.3, 5.4 | U: Falllisten inkl. Randfälle | 0,5 |
| 5.6 | `LexofficeClient::postDatei()` | additiv: Multipart `POST /v1/files` (`file`, `type=voucher`); PDF/JPG/PNG (laut Recherche zusätzlich XML) ≤ 5 MB, Prüfung vor dem Senden; Drossel/429-Retry; feste Fehler (E-014); Datei-ID und ggf. Beleg-ID; Transport additiv um Content-Type-Override; `FakeTransport` zeichnet Multipart als Metadaten auf | `LexofficeClient.php`, `LexofficeTransport.php` | – | U/A: Mock (401, 413, 415, 429, 503, Timeout) | 0,5 |
| 5.7 | Upload mit Claim | `rechnung_hochladen` (POST, 5.1 erfüllt): Claim `UPDATE … WHERE id=? AND rechnungStatus IN (…) AND uploadClaim IS NULL` vor dem API-Aufruf, `rowCount()` prüfen (E-003); bedingter Abschluss; nach Timeout `fehler` mit Hinweis „unklar, in Lexware prüfen“, kein Auto-Retry; IDs gespeichert; Audit | `RechnungsUpload.php`, `Module.php` | 5.1, 5.6, 5.12 | A: parallele Uploads → einer; Timeout aufgezeichnet | 0,5 |
| 5.8 | Status und Aktionen | Zustände `offen`/`vorgeschlagen`/`hochgeladen`/`fehler`/`ignoriert`; `rechnung_ignorieren`; nur gültige Übergänge; Erkennung nur nach Herunterladen des Anhangs | `RechnungsUpload.php`, `Module.php` | 5.5 | A: Übergangstabelle als Fallliste | 0,5 |
| 5.9 | UI Badge und Sammelliste | Badge „Rechnung erkannt (hoch/mittel/niedrig)“; Sammelliste „Erkannte Rechnungen“ mit Bestätigen/Ignorieren; nur bei 5.1; Duplikat-Hinweis | `email.js`, `email.css` | 5.8 | J: Status/Filter | 0,5 |
| 5.10 | Optionaler Auto-Upload | `autoUploadLexware` (Standard 0); nur `hoch` und 5.1; nur wenn Dry-Run **aus** und Auto-Upload ausdrücklich bestätigt (5.12); eigenes Budget im Abruf; Audit je Upload (`auto`, Hash, Konto, Ergebnis); max. 3 Versuche | `EmailAbrufJob.php`, `RechnungsUpload.php` | 5.7, 5.12 | A: Standard aus; hoch ⇒ Upload, mittel ⇒ Vorschlag; Audit | 0,5 |
| 5.11 | Lexware-API-Doku abgleichen | vor Bau `https://developers.lexware.io/docs/` (Files) lesen; Ergebnis in 2.9 nachtragen; Abweichungen an 5.6 | dieses AP | – | – | 0,25 |
| 5.12 | Dry-Run und Sicherheitsabfrage | **Kein Lexware-Testmandant:** Einstellung „Upload-Trockenlauf“ (Standard **an**): Erkennung, Validierung (Format, Größe, Hash, Duplikat) und Aufbau der Anfrage laufen vollständig, der API-Aufruf unterbleibt; Ergebnis im Status (`trockenlaufAm`) und Audit; echter Upload erst nach Ausschalten durch `canEmailAdmin` mit ausdrücklicher Bestätigung; **jeder manuelle Upload fragt vorher** (Dateiname, Größe, Hash, erkannter Betrag/Rechnungsnr., Hinweis „erzeugt einen Beleg im Produktivmandanten, nicht automatisch löschbar“); Auto-Upload zusätzlich eigene Bestätigung | `RechnungsUpload.php`, `Module.php`, `email.js` | 5.6 | A: Trockenlauf ruft Transport nie auf (Mock zählt Aufrufe); ohne Bestätigung kein Upload; U: Anfrageaufbau | 0,5 |

#### Phase 6 – Absicherung und Abnahme (2 T)

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| 6.1 | API-Tests Konten/Rechte | Modul aus ⇒ 403; ohne `canEmail`/`canEmailSenden`/`canEmailAdmin` abgelehnt (Rolle und Einzelrecht); privates Konto fremd ⇒ 403; GET auf Schreibaktion ⇒ 405 (nach Rechteprüfung, E-015); Passwort nie in Antwort/DB/Audit | `tests/Api/EmailKontenTest.php` | 1.6 | A beide DB | 0,5 |
| 6.2 | API-Tests Eingang/Ausgang | Sync (Fake-IMAP), Öffnen, Anhang-Download, Flags, Senden (Fake-SMTP), Gesendet-Ablage, Zuordnung | `tests/Api/EmailNachrichtenTest.php`, `EmailSendenTest.php` | 2.12, 3.5, 4.1 | A beide DB | 0,5 |
| 6.3 | Lexware-Upload-Tests (nur Mock) | `FakeTransport`-Fixtures `tests/fixtures/lexoffice/fake/fake-datei-*/`: Gutfall, 401, 413, 429, 503, Timeout, Doppel-Upload, Trockenlauf | `tests/Api/EmailRechnungUploadTest.php`, Fixtures | 5.12 | A | 0,5 |
| 6.4 | Sicherheitstests | HTML-Angriffe, Pfad-/Dateinamen, Größenlimits, Header-Injektion, keine Secrets in Logs, IDOR auf Nachricht/Anhang/Konto | `tests/Unit/Email/*`, `tests/Api/EmailSicherheitTest.php` | 2.9, 2.10, 3.1 | U + A | 0,5 |
| 6.5 | Backup/Restore-Test | Export/Import mit E-Mail-Tabellen auf SQLite und PostgreSQL; alte Fixtures importierbar; nach Restore „Passwort neu eingeben“; fehlende Anhänge ⇒ „nicht mehr verfügbar“ | `tests/Api/BackupEmailTest.php` | 1.4, 2.10 | A | 0,5 |
| 6.6 | Doku und Release | `CHANGELOG.md` (inkl. Abwärtskompatibilität: alte Sicherungen, Altdaten, Clients der Vorversion E-088, Importdateien, Projekt-JSON), `docs/` (Modulmatrix, Cron-Zeile, Provider-Hinweise), `public/bedienungsanleitung.html` (E-081) | `CHANGELOG.md`, `docs/*`, `public/bedienungsanleitung.html` | alle | `node scripts/pruefen.mjs --voll` | 0,5 |
| 6.7 | Abnahmetest mit Testpostfach | Checkliste im Januar 2027 nach dem Bau: Konto per Preset anlegen, Verbindung testen, Abruf (30 Tage), Lesen/Anhang, Zuordnung, Senden/Gesendet, Rechnungserkennung im **Trockenlauf**; Zugangsdaten nur lokal, nicht im Repo; Ergebnisprotokoll im AP (Abschnitt 4) | dieses AP | Release-Stand | manuell (Klicktests nur auf ausdrückliche Aufforderung) | 0,5 |

#### Phase 7 – Microsoft-OAuth (2–3 T, Release D)

Hintergrund: Outlook.com/Hotmail/Microsoft 365 erlauben Basic-Auth (Passwort) für IMAP/SMTP nicht mehr (Stand siehe 2.7) → OAuth2 mit XOAUTH2.

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| 7.1 | Vorbereitung und Entscheidung | Azure-App-Registrierung (Anwendungs-/Client-ID, Redirect-URI der Instanz, delegierte Berechtigungen `IMAP.AccessAsUser.All`, `SMTP.Send`, `offline_access`, Mandantentyp „persönliche + Organisationskonten“) beschrieben; Entscheidung Bibliothek (`league/oauth2-client` vs. schlanker cURL-Aufruf); Client-Secret bzw. öffentlicher Client (PKCE) festgelegt; Einstellungen `ms_oauth_client_id`/`ms_oauth_client_secret` (letzteres in `SECRET_SETTINGS`) | dieses AP, `src/Auth.php` | Offene Punkte O8 | – | 0,5 |
| 7.2 | Autorisierungsfluss | Aktionen `oauth_start` (POST, erzeugt `state` + PKCE, Redirect-URL) und `oauth_callback` (prüft `state` am Server, tauscht Code gegen Token); Redirect nur auf feste URL der Instanz; Fehler fest (E-014); Audit ohne Token | `MicrosoftOAuth.php`, `Module.php` | 7.1, 1.5 | A: ungültiger `state` abgelehnt; Fake-Token-Endpunkt | 0,5 |
| 7.3 | Token-Speicher und Refresh | Access-/Refresh-Token verschlüsselt in `oauthTokenEnc`, Ablauf in `oauthAblauf`; Refresh vor Ablauf unter Claim (kein paralleles Refresh, E-003); Widerruf/Fehler ⇒ Konto „Neu anmelden“; Token nie in API/Log | `MicrosoftOAuth.php`, `EmailKonten.php` | 7.2 | U: Ablauf-/Refresh-Fälle als Daten; A: kein Token in Antworten | 0,5 |
| 7.4 | IMAP mit XOAUTH2 | `ImapDienst` nutzt Access-Token (webklex-OAuth `authentication = oauth`); Test über Fake-IMAP mit XOAUTH2-Prüfung | `ImapDienst.php` | 7.3, 2.1 | U/A: Fake-IMAP akzeptiert nur gültiges Token | 0,5 |
| 7.5 | SMTP mit XOAUTH2 | PHPMailer-OAuth (`PHPMailer\PHPMailer\OAuth` mit eigenem Token-Provider); `MailService` additiv um `authArt` erweitert; bestehender Passwortpfad unverändert | `MailService.php`, `EmailKonten.php` | 7.3, 3.2 | U/A: Fake-SMTP prüft `AUTH XOAUTH2` | 0,5 |
| 7.6 | UI und Presets | „Mit Microsoft anmelden“ im Konto-Formular, Status (verbunden/abgelaufen), Trennen; Presets Outlook/Hotmail/M365 auf OAuth umgestellt, Hinweistexte | `email.js`, `providers.json` | 7.2, 1.9 | J: Statusdarstellung | 0,5 |
| 7.7 | Absicherung und Doku | Tests für Rechte/IDOR (Token anderer Konten), Doku der Azure-Registrierung in `docs/` und Bedienungsanleitung; Abnahmetest mit einem Microsoft-Testkonto | `tests/Api/EmailOAuthTest.php`, `docs/*`, Anleitung | 7.6 | A beide DB | 0,5 |

Optional später (nicht in diesem AP): Google-OAuth nach demselben Muster (`authArt = oauth_google`), nur bei Bedarf, da Gmail mit App-Passwort + 2FA weiter funktioniert.

#### Phase 8 – KI-Postfachpflege mit Gemini (3–4 T, später, optional, Release E)

Standardmäßig aus, Opt-in pro Konto (`kiAktiv`). Nutzt `gemini_api_key` (`Auth::SECRET_SETTINGS`) und den bestehenden Aufrufweg aus `src/Handlers/AiActions.php` / `src/Services/GeminiModelle.php`.

| Nr | Aufgabe | Akzeptanzkriterien | Dateien | Abhängig von | Tests | Aufw. |
|---|---|---|---|---|---|---|
| 8.1 | `GeminiClient` extrahieren | Aufruf aus `AiActions` in `src/Services/GeminiClient.php` mit injizierbarem Transport (E-034); `AiActions` nutzt ihn, Verhalten unverändert; feste Fehler, Schlüssel nie in Logs | `src/Services/GeminiClient.php`, `AiActions.php` | – | U: Mock-Transport; bestehende KI-Tests grün | 0,5 |
| 8.2 | Opt-in, Schalter, Limits | `kiAktiv` je Konto (Standard 0), globaler Schalter; Mengenlimit (Mails/Tag) und Kostenlimit (Tokens/Tag) je Instanz; bei Überschreitung Stopp mit Meldung; kein Schlüssel ⇒ Funktion unsichtbar | `Module.php`, `KiPostfach.php`, `email.js` | 8.1, 1.3 | A: Standard aus; Limit greift | 0,5 |
| 8.3 | Datensparsame Eingabe | an die API nur Absender, Betreff und Textauszug (z. B. ≤ 1.000 Zeichen, bereinigt), **nie Anhänge**, nie Anschrift/Signatur wo erkennbar; Prompt-Vorlage als Daten; Prompt-Injection-Schutz (Mailtext nur als Daten, Ausgabe strikt als festes Schema validiert) | `KiPostfach.php` | 8.1 | U: Eingabeaufbereitung, Schema-Validierung, Injektionsfälle | 0,5 |
| 8.4 | Kategorisieren | `kategorie` je Mail (`wichtig`/`rechnung`/`newsletter`/`werbung`/`sonstige`); nur als Vorschlag (`kiStatus = vorgeschlagen`); Newsletter/Werbung-Erkennung auch über `List-Unsubscribe` ohne KI | `KiPostfach.php`, `EmailSync.php` | 8.3 | U/A: Gemini-Mock, synthetische Mails | 0,5 |
| 8.5 | Zuordnungs- und Ordnervorschläge | Vorschlag Projekt (nur sichtbare) und Zielordner; zusätzlich Quelle `ki` in `zuordnungQuelle` erst nach Bestätigung | `KiPostfach.php`, `Zuordnung.php` | 8.4, 4.2 | U: Fälle als Daten | 0,5 |
| 8.6 | Zusammenfassung | Kurzfassung auf Knopfdruck im Lesebereich (nicht automatisch), nicht gespeichert oder nur kurz gecacht | `KiPostfach.php`, `email.js` | 8.3 | U/A: Mock | 0,25 |
| 8.7 | Aufräumvorschläge | Liste „Vorschläge“ (z. B. Newsletter älter als X, Werbung): Bestätigen ⇒ **Verschieben** in Papierkorb/Ordner, **nie endgültiges Löschen**; „Rückgängig“ stellt per IMAP-Move zurück (Ursprungsordner gemerkt); Sammelbestätigung mit Anzahl | `KiPostfach.php`, `ImapDienst.php`, `email.js` | 8.4, 2.12 | A: kein Löschen möglich, Rückgängig stellt her | 0,5 |
| 8.8 | Protokoll und Audit | jede KI-Anfrage in `email_ki_protokoll` (Zeit, Konto, Art, Tokens, Ergebnis – **keine Inhalte**) und Audit-Log (Opt-in/-out, Bestätigungen, Aufräumaktionen) | `KiPostfach.php` | 8.2 | A: Protokoll vorhanden, keine Inhalte | 0,25 |
| 8.9 | Datenschutz-Hinweis und Tarif | Hinweis im Opt-in-Dialog: Daten gehen an Google; **bezahlten API-Tarif verwenden** (beim kostenlosen Kontingent können Eingaben laut Google zur Modellverbesserung genutzt werden – Stand vor Bau prüfen); DSGVO-Prüfung (Auftragsverarbeitung, Verzeichnis, Information der Mitarbeiter) als Voraussetzung; Text in Bedienungsanleitung | `email.js`, Anleitung, `docs/` | 8.2 | J: Dialog sichtbar; manuell | 0,25 |
| 8.10 | Tests und Abnahme | nur synthetische Mails und Gemini-Mock (keine echten Aufrufe in Tests); Sicherheitsfälle (Prompt-Injection, zu lange Eingabe, Limit, deaktiviertes Konto, fremdes Konto); Migration/Backup unverändert kompatibel | `tests/Api/EmailKiTest.php`, `tests/fixtures/email/ki-faelle.json` | 8.8 | A beide DB | 0,5 |

### 2.7 Anbieterlage und Provider-Presets

Die folgenden Angaben stammen aus dem Wissensstand der Planung und **sind vor Bau gegen die Anbieterseiten zu prüfen** (Server/Ports ändern sich gelegentlich). Eine Websuche wurde in dieser Sitzung nicht wiederholt.

| Anbieter | IMAP (SSL) | SMTP | Anmeldung | Hinweis in der UI |
|---|---|---|---|---|
| Gmail | `imap.gmail.com`:993 | `smtp.gmail.com`:465 (SSL) bzw. 587 (STARTTLS) | App-Passwort (2-Faktor nötig); Passwort-Login für „weniger sichere Apps“ ist abgeschaltet | „Google-Konto → Sicherheit → 2-Faktor aktivieren → App-Passwort erstellen“; normales Passwort funktioniert nicht |
| Outlook.com / Hotmail / Live | `outlook.office365.com`:993 | `smtp-mail.outlook.com`:587 (STARTTLS) | **nur OAuth2** (Basic-Auth für Privatkonten seit 2024 abgeschaltet) | bis Phase 7: „Anmeldung nicht möglich – Microsoft-Anmeldung folgt“; danach „Mit Microsoft anmelden“ |
| Microsoft 365 (Firma) | `outlook.office365.com`:993 | `smtp.office365.com`:587 | **OAuth2**; Basic-Auth für SMTP-Versand wird von Microsoft schrittweise abgeschaltet (Zeitplan prüfen) | wie Outlook; zusätzlich Admin-Zustimmung im Mandanten möglich nötig |
| t-online | `secureimap.t-online.de`:993 | `securesmtp.t-online.de`:465 (SSL) bzw. 587 | eigenes **Passwort für E-Mail-Programme** (im Kundencenter anlegen) | „Im Kundencenter ‚Passwort für E-Mail-Programme‘ erzeugen und hier verwenden“ |
| Strato | `imap.strato.de`:993 | `smtp.strato.de`:465 (SSL) bzw. 587 | Postfach-Passwort, Benutzername = vollständige Adresse | Server je nach Tarif prüfen |
| GMX | `imap.gmx.net`:993 | `mail.gmx.net`:465 (SSL) bzw. 587 | Passwort; **IMAP/POP3-Zugriff im Postfach unter Einstellungen aktivieren**, ggf. Passwort für externe Programme | „GMX: Einstellungen → E-Mail → POP3/IMAP-Zugriff aktivieren“ |
| web.de | `imap.web.de`:993 | `smtp.web.de`:587 (STARTTLS) | wie GMX | „web.de: Einstellungen → POP3/IMAP-Abruf aktivieren“ |

Abweichungen/Offene Prüfung: genaue Ports/Sicherheitsarten je Anbieter, ob Microsoft für die Firmenkonten des Betriebs inzwischen Basic-Auth für SMTP vollständig abschaltet, ob Google bei Workspace-Konten zusätzliche Admin-Freigaben verlangt. Ergebnis in 1.9 und 2.9 nachtragen.

### 2.8 Empfohlene Bau-Reihenfolge

**Release A (Lesen und Zuordnen):** 1.1 → 1.2 → 1.3 → 1.4 → 1.5 → 1.6 → 1.9 → 2.1 → 1.7 → 1.8 → 2.2 → 2.3 → 2.4 → 2.5 → 2.6 → 2.7 → 2.9 → 2.10 → 2.8 → 2.11 → 2.12 → 2.13 → 2.14 → 2.15 → 4.1 → 4.2 → 4.3 → 4.4 → 4.5 → 4.6 → 6.1 → 6.2 (Eingang) → 6.4 (Eingang) → 6.5 → 6.6 (Teil A) → 6.7 (Teil A)

**Release C (Rechnung/Lexware, Standard Trockenlauf):** 5.11 → 5.1 → 5.2 → 5.3 → 5.4 → 5.5 → 5.6 → 5.12 → 5.7 → 5.8 → 5.9 → 5.10 → 6.3 → 6.4 (Teil Lexware) → 6.6 (Teil C) → 6.7 (Teil C: Trockenlauf; echter Upload nur manuell mit Bestätigung)

**Release B (Ausgang):** 3.1 → 3.2 → 3.3 → 3.4 → 3.5 → 3.6 → 3.7 → 3.8 → 3.9 → 6.2 (Senden) → 6.4 (Ausgang) → 6.6 (Teil B) → 6.7 (Teil B)

**Release D (Microsoft-OAuth, im Januar mit einplanen):** 7.1 → 7.2 → 7.3 → 7.4 → 7.5 → 7.6 → 7.7. Voraussetzungen: Release A (IMAP) und B (SMTP) stehen; Azure-App-Registrierung vorhanden (Offener Punkt O8). Soll Outlook/Hotmail früh nutzbar sein, kann D nach A (nur IMAP) vorgezogen und SMTP (7.5) nach B ergänzt werden.

**Release E (KI/Gemini, später, optional):** 8.1 → 8.2 → 8.3 → 8.4 → 8.5 → 8.6 → 8.7 → 8.8 → 8.9 → 8.10. Voraussetzung: Release A (Release C für Rechnungs-Kategorie, Release B nicht nötig).

Parallelisierbar: 2.9/2.10, 5.2–5.4, 3.1, 8.1 (jederzeit).

### 2.9 Aufwand und Release-Aufteilung

| Phase | Inhalt | Richtwert | Summe der Einzelaufgaben |
|---|---|---|---|
| P1 | Gerüst und Konten | 1–1,5 T | ca. 4,25 |
| P2 | Sync und Eingang | 3–4 T | ca. 7,5 |
| P3 | Ausgang | 2–3 T | ca. 4,5 |
| P4 | Projektzuordnung | 1,5–2 T | ca. 3 |
| P5 | Rechnungserkennung + Lexware (inkl. Trockenlauf) | 2–3 T | ca. 5,75 |
| P6 | Absicherung und Abnahmetest | 2 T | ca. 3,5 |
| **P1–P6 (Releases A, C, B)** | | **ca. 12–15 T** | ca. 28,5 |
| P7 | Microsoft-OAuth (Release D) | 2–3 T | ca. 3,5 |
| P8 | KI-Postfachpflege Gemini (Release E, später) | 3–4 T | ca. 3,75 |

Die Summe der Einzelaufgaben übersteigt die Richtwerte; die Richtwerte gelten für eingespieltes Vorgehen (Bündelung nach gemeinsamen Dateien, E-091). Im Januar die Einzelschätzungen als Obergrenze nutzen und nach Release A neu schätzen. Januar-Plan: Bau A, C, B, D; Abnahmetest mit Testpostfach (6.7) nach jedem Release; Phase 8 nicht im Januar.

| Release | Phasen | Inhalt für Nutzer |
|---|---|---|
| **A** | 1 + 2 + 4 (+ Teile 6) | Postfächer lesen, suchen, Projekten zuordnen |
| **C** | 5 (+ Teile 6) | Rechnungen erkennen, Trockenlauf, Upload nach Lexware mit Bestätigung |
| **B** | 3 (+ Teile 6) | Schreiben, Antworten, Weiterleiten, Mail an Kunde |
| **D** | 7 | Outlook/Hotmail/Microsoft 365 per OAuth |
| **E** (später) | 8 | KI-Postfachpflege mit Gemini (Opt-in) |

Empfohlene Reihenfolge **A, C, B, D, später E** (Rechnungsübernahme bringt früh Nutzen; Versand hat das höchste Missbrauchsrisiko; D schaltet die Microsoft-Anbieter frei). Jedes Release: Version + Tag, vorher PHPUnit SQLite + PostgreSQL und `test:js` komplett (E-092).

### 2.10 Lexware-API – Abgleich (Stand 2026-12-19)

Die Seite `developers.lexware.io/docs/` konnte bei der Planung nicht direkt abgerufen werden. Ergebnis einer Websuche (sekundäre Quellen); **vor Bau in 5.11 gegen die offizielle Doku bestätigen**:

| Punkt | Stand laut Auftrag | Stand laut Recherche | Folge |
|---|---|---|---|
| Endpoint | `POST /v1/files`, multipart, `type=voucher` | bestätigt (`file`-Teil binär, `type=voucher`) | wie geplant |
| Formate | PDF/JPG/PNG | **zusätzlich XML** (für XRechnung) | XML-Upload nur vermerken, nicht in Release C |
| Größe | bis 5 MB | bestätigt | Prüfung vor dem Senden (5.6) |
| Antwort | Datei-ID | **Datei-ID und Beleg-ID** (Lexware legt zur Datei einen Beleg an) | beide IDs speichern; Dry-Run und Sicherheitsabfrage wegen Beleganlage (5.12) |
| Limit | 2 Anfragen/s | wie Client | Client-Drossel nutzen |
| Host | `https://api.lexware.io` | bestätigt | – |

### 2.11 Risiken

| Risiko | Auswirkung | Gegenmaßnahme |
|---|---|---|
| Datenschutz/Aufbewahrung (DSGVO, private Postfächer) | Haftung, Beschwerden | Löschkonzept und Mitarbeiterhinweis vor Freigabe (O1/O2); privat/gemeinsam strikt trennen; Aufbewahrung je Konto einstellbar |
| Passwörter/OAuth-Token | Missbrauch bei Datenabfluss | `SecretBox`, nie in Logs/API/Audit; App-Passwort statt Hauptpasswort |
| Fehlkennung von Rechnungen / ungewollter Beleg im Produktivmandanten (kein Testmandant) | falscher Beleg in der Buchhaltung | Trockenlauf als Standard, Sicherheitsabfrage, Vorschlag mit Bestätigung, Auto-Upload nur `hoch` und ausdrücklich aktiviert, Duplikat-Hash, Audit |
| Doppelter Upload nach Timeout | doppelter Beleg | Claim vor API-Aufruf, kein Auto-Retry bei unklarem Ergebnis |
| Microsoft-OAuth (Registrierung, Token-Ablauf, Richtlinien-Änderungen) | Outlook/Hotmail-Konten nicht nutzbar | eigene Phase 7, früh Azure-Registrierung klären (O8), Konto-Status „Neu anmelden“ |
| Provider-Eigenheiten (GMX/web.de IMAP aus, t-online Spezialpasswort) | Verbindungsfehler | Presets + Hinweistexte + feste Fehlercodes (`imap_deaktiviert`, `auth`) |
| KI (Phase 8): Datenabfluss, Fehlklassifikation, Prompt-Injection, Kosten | Datenschutzverstoß, verschobene Mails | Opt-in, minimale Daten, bezahlter Tarif, Bestätigung, nur Verschieben, Limits, Protokoll, Schema-Validierung |
| HTML-Mails (XSS, Tracking) | Schadcode | serverseitige Bereinigung + Sandbox + keine externen Ressourcen |
| Mehrbenutzer-Rechte | fremde Mails sichtbar | Rechte am gespeicherten Datensatz (E-099), IDOR-Tests |
| `webklex/php-imap` (Wartung, Server-Eigenheiten) | Abruffehler | Verbindung hinter Interface, Fehlercodes, Abnahmetest mit Testpostfach |
| Backup-Größe/Verlust von Anhängen | Datenverlust bei Restore | Entscheidungen F3/F4, Hinweis in der Doku |
| Abwärtskompatibilität | alte Sicherung/Clients | nur additive Tabellen/Felder, alte Fixtures importierbar, API-Felder additiv (E-088) |

### 2.12 Abnahmekriterien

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
11. (Release D) Outlook/Hotmail/M365-Konto per Microsoft-Anmeldung nutzbar (Lesen und Senden), Token verschlüsselt und automatisch erneuert.
12. (Release E) KI-Funktionen standardmäßig aus, Opt-in je Konto, nur Vorschläge, kein endgültiges Löschen, minimale Daten, Limits und Protokoll vorhanden.

### 2.13 Testmatrix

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

Alle Testdaten sind synthetisch (`example.org`/`example.com`, keine echten IBANs/Konten). Echte Lexware-Aufrufe gibt es in Tests nie; Abnahmetest nur manuell (6.7).

### 2.14 Berücksichtigte Erkenntnisse

E-003, E-010, E-014, E-015, E-018, E-021/E-022/E-027, E-026, E-034, E-036/E-037/E-100, E-081, E-083/E-086, E-087, E-088, E-089, E-090–E-095, E-099, E-106/E-107.

### 2.15 Definition of Done

- Alle Teilaufgaben des jeweiligen Releases erfüllt, zugehörige Abnahmekriterien nachweislich geprüft; Abnahmetest (6.7) protokolliert.
- Jede Teilaufgabe hat Tests (Fälle als Daten); `node scripts/pruefen.mjs` grün; vor Release PHPUnit SQLite + PostgreSQL und `npm.cmd run test:js` komplett grün (E-092); PHPStan ohne neue Baseline-Einträge.
- Migration auf SQLite und PostgreSQL; neue Backup-Fixture eingecheckt; alte Fixtures importierbar.
- Keine Secrets in Code, Logs, Tests, Doku; nur synthetische Testdaten.
- `CHANGELOG.md` (inkl. Abwärtskompatibilität), `docs/`, `public/bedienungsanleitung.html` aktualisiert; Cache-Busting/Versionen konsistent (`check-versions.mjs --strict`).
- Review durch Modellfamilie ≠ Entwickler (E-089); Befunde behoben; Lernpunkte in `.github/ki/erkenntnisse.md`.
- Release per `git push origin main` + Tag `vX.Y.Z`; Update nur aus dem GitHub-Release.

### 2.16 Offene Fragen (vor Freigabe G1)

| Nr | Frage | Empfehlung | Antwort |
|---|---|---|---|
| F1 | Entscheidungen E1–E8 aus 2.3 | wie empfohlen | ☐ |
| F2 | Rollenstandard der Rechte (`normal` ohne, `master` mit `canEmail`/`canEmailSenden`) | wie genannt | ☐ |
| F3 | Textkörper im Backup | nicht sichern, nur Konten/Zuordnungen/Metadaten | ☐ |
| F4 | `data/email/` in NAS-Abgleich | ja, wenn Anhänge geschäftsrelevant | ☐ |
| F5 | Aufbewahrung lokaler Mailkopien | konfigurierbar, Standard 12 Monate | ☐ |
| F6 | Phase 7 vor Release B ziehen (nur IMAP) | ja, falls Outlook/Hotmail früh gebraucht werden | ☐ |

## Offene Punkte ausserhalb des Arbeitspakets

Status: **geklärt** = vom Nutzer entschieden, **offen** = vor/neben dem Bau zu klären.

| Nr | Thema | Befund / Entscheidung | Status |
|---|---|---|---|
| O1 | **Datenschutz/Aufbewahrung** | Aufbewahrungs-, Lösch- und Verarbeitungskonzept (Verzeichnis der Verarbeitungstätigkeiten) für gespiegelte Mails; steuerrechtliche Aufbewahrung gegen Löschpflicht abwägen; Löschkonzept bei Austritt von Mitarbeitern (private Konten) | **offen**, vor Release A |
| O2 | **Mitarbeiterhinweis bei privaten Postfächern** | schriftlicher Hinweis: was gespeichert wird (Header, Inhalt, Anhänge auf dem Firmen-NAS), Admin liest private Inhalte nicht, Vorgehen bei Austritt; ggf. Einwilligung/Betriebsvereinbarung | **offen**, vor Release A |
| O3 | Speicherplatz / Backup-Größe | NAS-Ressourcen laut Nutzer **unkritisch**. Weiterhin: `BackupWriter` sichert keine Dateien aus `data/` (Anhänge nicht im Backup-ZIP), `NasAbgleich::FILTER_REGELN` enthält `data/email` nicht, DB wächst durch Nachrichtentexte → Entscheidung F3/F4 bleibt (technisch, kein Ressourcenproblem) | teilweise geklärt (Ressourcen); F3/F4 **offen** |
| O4 | Restore und Passwörter/Token | `SecretBox`-Schlüssel liegt nicht in der Sicherung → nach Restore auf anderer Instanz Passwörter/Token neu eingeben; in Doku vermerken (6.6) | Dokumentationsaufgabe (in 6.6) |
| O5 | PHP-Extensions, Memory/Timeout | NAS-Ressourcen unkritisch. `Dockerfile.app`: PHP 8.3, `memory_limit` 256M, `max_execution_time` 120, keine `ext-imap` (nicht nötig); `iconv`/`openssl`/`libxml` für `webklex` in 2.1 prüfen | **geklärt** (Rest in 2.1) |
| O6 | Testpostfach | Testpostfach **vorhanden**; Zugangsdaten nur lokal, nie im Repo; Nutzung im Abnahmetest 6.7 | **geklärt** |
| O7 | Lexware-API-Key, Tarif, Sandbox | API-Key **vorhanden**, aber **kein Testmandant**: Tests nur gegen Mock; echter Upload nur manuell im Produktivmandanten mit Bestätigung; Dry-Run und Sicherheitsabfrage (5.12); Tarif-Voraussetzung für Beleg-Upload in 5.11 mitprüfen | **geklärt** (Tarifprüfung in 5.11) |
| O8 | Mail-Provider / OAuth | Anbieter: Gmail, Outlook, Hotmail, t-online, Strato, GMX, web.de → Presets (1.9). Outlook/Hotmail/M365 brauchen OAuth → Phase 7 im Januar. **Offen: Azure-App-Registrierung** (Client-ID, Redirect-URI, Berechtigungen, ggf. Admin-Zustimmung bei Firmenkonto), Entscheidung Bibliothek (7.1) | Anbieter **geklärt**; Azure-Registrierung **offen**, vor Release D |
| O9 | Lizenz-/Tier-Zuordnung | im Professional-Paket inkludiert (`tier` `professional`, kein Sonderkauf); `email` in `license.example.json` (1.1); Schalter Standard aus | **geklärt** |
| O10 | Mehrbenutzer-Rechtekonzept | Rechte müssen über Rollen und einzeln anpassbar sein (E6, Aufgabe 1.2: `src/Auth.php` Rollenblöcke + `public/script.js` Beschriftung/Gruppe/Schalter); Detailvergabe (wer sieht gemeinsame Konten, Vertretung) beim Bau festlegen (F2) | Grundsatz **geklärt**, Details F2 |
| O11 | Update-/Release-Prozess | Updates nur aus dem GitHub-Release (kein `deploy/`-Spiegel); neue Composer-Abhängigkeit und Crontab-Zeile erfordern neues Image → Hinweise in CHANGELOG/`docs/installation.md`; je Release E-092 | Prozess bekannt, Hinweise **in 6.6** |
| O12 | Hinweistexte zu Auto-Upload | Anleitung: Auto-Upload kann falsch erkannte Dokumente hochladen; erst nach Probebetrieb im Trockenlauf aktivieren | Dokumentationsaufgabe (6.6) |
| O13 | **Gemini-Tarif / DSGVO-Prüfung (Phase 8)** | Bezahlten API-Tarif verwenden; beim kostenlosen Kontingent können Eingaben laut Google zur Modellverbesserung genutzt werden – **aktuell prüfen**; Auftragsverarbeitung, Verzeichnis der Verarbeitungstätigkeiten, Information der Mitarbeiter/Kommunikationspartner klären | **offen**, vor Release E |
| O14 | Zeitplan | Bau und Abnahmetest im Januar 2027 (Releases A, C, B, D); Phase 8 später | **geklärt** |

## 3 Umsetzung

(wird nach Freigabe G1 gefüllt)

## 4 Tests

| Abnahmekriterium | Test | SQLite | PostgreSQL | JS |
|---|---|---|---|---|
| (siehe 2.13) | | | | |

## 5 Review

(wird nach der Umsetzung gefüllt)

## 6 Lernpunkte

(wird nach Abschluss gefüllt)
