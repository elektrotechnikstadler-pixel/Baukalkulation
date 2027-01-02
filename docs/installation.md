# Planning Dashboard – Installationsanleitung

## Voraussetzungen

- **Docker** + **Docker Compose** (v3.8+)
- Mindestens **512 MB RAM** und **1 GB Speicherplatz**
- Freigegebene Ports (Standard: 8081 für App, 3002 für WhatsApp-Bridge)

---

## Modul-Matrix (Build-Auswahl für kleine NAS)

Über Build- und Laufzeit-Flags kann die Installation auf kleinen NAS-Systemen verschlankt werden. Die `.env.example` als Vorlage für eigene `.env` nutzen.| Feature | Standard | Build-Flag | Laufzeit-Flag | Image-Kosten | RAM-Kosten | Empfehlung |
|---|---|---|---|---|---|---|
| **Kern** (PHP, SQLite, Apache, ZUGFeRD, dompdf) | immer aktiv | — | — | ~150 MB | ~80 MB idle | — |
| **OCR** (Tesseract + poppler, Dokumente-Volltext) | aktiv | `ENABLE_OCR=true/false` | folgt Build | +200 MB | +200 MB Peak | auf NAS < 4 GB RAM: `false` |
| **WhatsApp-Bridge** (Benachrichtigungen) | inaktiv | — (eigener Container) | `docker compose --profile whatsapp up` | +500 MB (eigener Container) | +400–500 MB dauerhaft | nur auf Geräten ≥ 4 GB RAM |
| **HiCAD-Materialbibliothek** (Roh-IPT-Dateien) | nicht im Image | `.dockerignore` | — | ersetzt durch CSV | 0 | CSV-Übersicht reicht für Katalog |
| **DIN EN 1090** (Schweißnachweis) | aktiv, runtime-toggle | — | Einstellungen → `modul_din1090` | minimal | minimal | per App-Einstellung steuern |

Alle Umgebungsvariablen mit Standard, Pflicht und Sicherheitswirkung: [Konfiguration](konfiguration.md).
Beim Start prüft `php bin/console config:check` sie; bei einem Fehler (z. B. ungültiger `BK_SECRET_KEY`)
startet der Container nicht und nennt die Variable im Log (`docker logs <APP_NAME>`), ohne ihren Wert auszugeben.

### Module nachträglich aktivieren/deaktivieren

1. `.env` anpassen (z. B. `ENABLE_OCR=true`).
2. `docker compose up -d --build` neu starten.
3. Daten (SQLite, Uploads) bleiben in Volumes erhalten.

**Backups sind modulunabhängig.** Eine DB-Sicherung lässt sich in jeden Build wieder einspielen. Daten aus einem nicht installierten Modul bleiben in der DB, sind aber erst nach dem Aktivieren des Moduls sichtbar.

### Minimal-Konfiguration starten

```bash
docker compose -f docker-compose.minimal.yml up -d --build
```

### Interaktive Installation (empfohlen)

Wer nicht selbst `.env` bearbeiten möchte, kann das geführte Skript nutzen:

```bash
# Linux / NAS
chmod +x install.sh
./install.sh
```

```powershell
# Windows
powershell -ExecutionPolicy Bypass -File .\install.ps1
```

Das Skript fragt Ports, OCR und WhatsApp ab, schreibt `.env` und startet anschließend `docker compose up -d --build`. Bei einem erneuten Aufruf werden die bestehenden `.env`-Werte als Vorgaben übernommen — so eignet es sich auch zum Ändern einzelner Flags.

---

## 1. Dateien auf den Server kopieren

Das Repository von GitHub holen (`git clone` und den gewünschten Release-Tag `vX.Y.Z` auschecken,
oder das Quellarchiv des GitHub-Release entpacken) – z.B. nach `/opt/baukalkulation/`.
`tests/`, `docs/` und `.github/` werden zur Laufzeit nicht benötigt. Updates kommen ebenfalls aus
den GitHub-Releases (siehe Abschnitt Update). Aufbau:

```
├── public/                      ← einziger Webroot (DocumentRoot)
│   ├── api.php, din1090_api.php ← API-Einstiegspunkte
│   ├── index.html, login.html, mobile.html, mobile_light.html, wochenplan_display.html
│   ├── script.min.js, style.css, sw.js, manifest.json
│   ├── logo_es.png              ← Firmenlogo für PDFs/Rechnungen (kundenspezifisch!)
│   ├── icons/, lib/
│   └── modules/<modul>/         ← Browser-Dateien der Module (JS/CSS)
├── src/                         ← PHP-Code (nicht per HTTP erreichbar)
├── modules/<modul>/             ← Modul-Backend (PHP, module.json)
├── data/                        ← Datenbank, Uploads, Backups (Volume)
├── Datanorm/                    ← optional: Großhändler-Kataloge
├── cron_*.php, migrate.php      ← CLI-Skripte (Cron / Container-Start)
├── VERSION                      ← App-Version (einzige Quelle)
├── composer.json, composer.lock
├── docker-compose.yml, Dockerfile.app, docker-entrypoint.sh
└── .env                         ← kundenspezifisch (siehe 2.1)
```

> **Ohne Docker** (z.B. Synology Web Station): Der Webserver muss auf `public/` zeigen,
> **nicht** auf die Projektwurzel. Zeigt er versehentlich auf die Wurzel, leitet die
> dortige `.htaccess` intern nach `public/` um; `src/` und `data/` bleiben gesperrt.

**Nicht benötigt** für die Installation:
- `tests/`, `docs/`, `.github/` (Entwicklung)
- `vendor/` Ordner (wird beim Docker-Build automatisch erstellt)

---

## 2. Kundenspezifische Anpassungen

### 2.1 `.env` Datei anlegen

Eine `.env`-Datei im Installationsverzeichnis anlegen (Vorlage: `.env.example`). Die `docker-compose.yml` liest alle Werte aus dieser Datei — sie selbst wird **nicht** pro Kunde geändert.

Folgende drei Werte **müssen** für jede Installation auf demselben Host eindeutig sein:

```env
# Eindeutiger Projektname – verhindert Network/Volume-Kollisionen zwischen Instanzen
COMPOSE_PROJECT_NAME=baukalkulation-es

# Eindeutiger Container-Name
APP_NAME=baukalkulation-es-app

# Eindeutiger Host-Port
APP_PORT=8082
```

> ⚠️ **Wenn alle drei Werte nicht eindeutig sind**, kommt es beim Start einer zweiten Instanz zu Port-Konflikten, Container-Namenskollisionen oder – schlimmer – zu gemeinsam genutzten Docker-Networks zwischen unabhängigen Instanzen.

> ⚠️ **Autoheal bei mehreren Instanzen auf einem Host:** Zusätzlich müssen
> `AUTOHEAL_NAME` **und** `AUTOHEAL_LABEL` je Instanz eindeutig sein. Ohne
> eindeutiges `AUTOHEAL_LABEL` würde der Autoheal der einen Instanz auch die App
> der anderen Instanz neu starten, da Autoheal alle Container mit demselben Label
> hostweit überwacht.
>
> ```env
> # Instanz 1
> AUTOHEAL_NAME=erp1-autoheal
> AUTOHEAL_LABEL=autoheal_erp1
>
> # Instanz 2
> AUTOHEAL_NAME=erp2-autoheal
> AUTOHEAL_LABEL=autoheal_erp2
> ```
>
> Alternativ: nur **einen** gemeinsamen Autoheal pro Host betreiben und ihn in
> der zweiten Instanz weglassen (z. B. nur den App-Service starten:
> `docker compose up -d app`).


> **Hinweis `install.sh`:** Das Installationsskript erstellt `.env` als `root`. Danach unbedingt:
> ```bash
> sudo chown $(whoami):$(whoami) .env
> ```

### 2.2 Firmenlogo ersetzen

Die Datei `public/logo_es.png` mit dem Firmenlogo des Kunden überschreiben. Dieses Logo wird verwendet für:
- PDF-Rechnungen und Angebote
- Berichte / Reports
- Mobile Exports

### 2.3 Datanorm-Kataloge (optional)

Eigene Datanorm-Dateien des Großhändlers in den `Datanorm/` Ordner legen:
- `datanorm.001` – Artikeldaten
- `datanorm.wrg` – Warengruppen
- `datpreis.001` – Preisdaten

---

## 3. Installation starten

```bash
cd /opt/baukalkulation/
docker-compose up -d --build
```

Beim ersten Start passiert automatisch:
1. PHP 8.2-Apache Image wird gebaut
2. Composer-Dependencies werden installiert (dompdf, zugferd)
3. SQLite-Datenbank wird erstellt
4. Standard-Admin-Benutzer wird angelegt

### 3.1 Verzeichnis-Berechtigungen setzen

Nach dem ersten Start müssen die Berechtigungen für `data/` explizit gesetzt werden — Docker erstellt neue Verzeichnisse sonst als `root`:

```bash
# Eigentümer auf www-data setzen
sudo chown -R www-data:www-data data

# Verzeichnisse mit SGID-Bit (neue Unterordner erben Gruppe automatisch)
sudo find data -type d -exec chmod 2775 {} \;

# Dateien lesbar/schreibbar für www-data und Gruppe
sudo find data -type f -exec chmod 0664 {} \;

# ACL: www-data und aktueller User bekommen dauerhaft rwX (gilt auch für neue Dateien)
sudo setfacl -R  -m u:$(whoami):rwX -m u:www-data:rwX data
sudo setfacl -dR -m u:$(whoami):rwX -m u:www-data:rwX data
```

**`audit_pepper.txt` besonders schützen** (wird beim ersten Start automatisch erstellt):

```bash
sudo chmod 0600 data/audit_pepper.txt
sudo chown www-data:www-data data/audit_pepper.txt
```

> Falls `audit_pepper.txt` fehlt (z.B. weil `data/` beim ersten Start nicht beschreibbar war), manuell erzeugen:
> ```bash
> docker compose exec app php -r "
>   \$p='/var/www/html/data/audit_pepper.txt';
>   if(!file_exists(\$p)){file_put_contents(\$p,bin2hex(random_bytes(32)));chmod(\$p,0600);echo 'erstellt';}
>   else echo 'vorhanden';
> "
> ```

### Erster Login

- **URL:** `http://SERVER-IP:8081`
- Beim ersten Aufruf wird der erste Administrator angelegt (Benutzername + Passwort frei wählbar).
- Zusätzlich entsteht das Support-Konto **`Systemadmin`**. Sein Startpasswort ist je Installation
  individuell: aus `BK_SYSTEMADMIN_PASSWORD` in der `.env` (min. 12 Zeichen) oder – wenn leer –
  zufällig erzeugt:

  ```bash
  docker exec baukalkulation-KÜRZEL-app cat /var/www/html/data/systemadmin-passwort.txt
  ```

  Bei der ersten Anmeldung muss es geändert werden. Vergessen / gesperrt:

  ```bash
  docker exec -it baukalkulation-KÜRZEL-app php bin/console user:reset-password Systemadmin
  ```

  **Notzugang:** `Systemadmin` kann über die App nicht gelöscht, angelegt oder verändert werden
  und wird bei jedem Start/API-Aufruf automatisch neu angelegt, falls er fehlt (z. B. nach einem
  Backup-Import ohne dieses Konto). Er kann nur durch Fehlanmeldungen vorübergehend gesperrt werden – das
  `user:reset-password`-Kommando entsperrt ihn sofort und setzt das Passwort neu. Damit besteht immer ein
  Zugang, solange Zugriff auf den Container besteht. Vorbehalt: Wer direkt auf die Datenbank
  zugreift, kann das Konto trotzdem entfernen.

### Betriebsmetriken für Prometheus/Grafana (optional)

- Mit `BK_METRICS_TOKEN` (mindestens 32 Zeichen, z. B. `openssl rand -hex 32`) in der `.env` liefert
  `GET /api.php?action=metrics` Metriken im Prometheus-Textformat. Ohne Token (Standard) ist der Endpunkt
  abgeschaltet (404) und es werden keine Zähler erfasst. Der Abruf ist unabhängig von der Anmeldung und verlangt
  `Authorization: Bearer <Token>`; ohne oder mit falschem Token antwortet er mit 401. Er sollte nur aus dem internen
  Netz erreichbar sein (im Reverse-Proxy auf die Prometheus-Adresse beschränken).
- Enthalten: Anfragen und Laufzeit je API-Gruppe (`bk_http_anfragen_total`, `bk_http_anfrage_dauer_seconds`),
  Anmeldungen (`bk_anmeldungen_total`: Erfolg, Fehlschlag, gesperrtes Konto, IP-Begrenzung, ausgelöste Sperre),
  aktive Sitzungen, Datenbank (Größe, offene Migrationen, Verbindungen bei PostgreSQL, langsame Abfragen ab
  `BK_METRIK_LANGSAM_MS`, Standard 500 ms), Jobs (letzter Lauf/Erfolg, Störung, Dauer, Läufe je Status),
  Hintergrundwarteschlange, Festplatte, Datenverzeichnis und Alter der neuesten Sicherung.
  Labels enthalten nur feste Werte (API-Gruppe, Statusklasse, Jobname, Auftragsstatus) – keine Benutzer- oder
  Kundendaten, Secrets oder Pfade.
- Zähler liegen in der Datenbank (serverlokal, nicht in der Sicherung) und überstehen Neustarts. Langzeitverläufe
  speichert Prometheus (`--storage.tsdb.retention.time`).
- Beispiele für Prometheus, Alarmregeln und ein Grafana-Dashboard: `docs/monitoring/`.

### Login-Schutz und Reverse-Proxy

- Nach **5 Fehlversuchen** für einen Benutzernamen ist die Anmeldung für **15 Minuten** gesperrt
  (Verwaltung → Benutzer → „Entsperren“ hebt die Sperre sofort auf). Unabhängig davon sperrt eine
  IP-Adresse nach **10 Fehlversuchen in 60 Sekunden** kurz. Anpassbar in der `.env`:
  `BK_LOGIN_KONTO_MAX`, `BK_LOGIN_KONTO_SPERRE` (Minuten), `BK_LOGIN_IP_MAX`, `BK_LOGIN_IP_FENSTER` (Sekunden).
- **Cloudflare-Tunnel / Reverse-Proxy:** Ohne weitere Einstellung sieht die App nur die IP des Proxys –
  das IP-Limit gilt dann für alle Nutzer gemeinsam. Tragen Sie den Proxy in `BK_TRUSTED_PROXIES` ein
  (IP oder Netz, mehrere mit Komma), z. B. das Docker-Netz des `cloudflared`-Containers:

  ```bash
  docker inspect -f '{{range .NetworkSettings.Networks}}{{.IPAddress}}/{{.IPPrefixLen}}{{end}}' baukalkulation-KÜRZEL-cloudflared
  # → z. B. 172.18.0.3/16  →  BK_TRUSTED_PROXIES=172.18.0.0/16
  ```

  Nur eintragen, wenn Clients die App **ausschließlich** über den Proxy erreichen – sonst könnten
  Geräte im selben Netz eine falsche IP vorgeben.
- **CSRF-Token:** Jede schreibende Anfrage angemeldeter Nutzer muss das Sicherheitstoken der Sitzung
  mitsenden (Kopfzeile `X-CSRF-Token`, der Browser erledigt das automatisch). Nach einem Update einmal
  die Seite neu laden. Eigene Skripte gegen `api.php` lesen das Token aus dem Cookie `bk_csrf`.
  Notfalls (ältere Geräte) `BK_CSRF_PRUEFUNG=melden` setzen: dann wird nur protokolliert
  (`[CSRF]` im PHP-Fehlerlog) statt abgewiesen.
- **Datei-Uploads:** Alle Uploads werden zentral geprüft (Größe, Endung, tatsächlicher Inhalt). Abgewiesen
  werden ausführbare Dateien (auch als Zwischenendung wie `bild.php.jpg`), `.htaccess` und Dateien, deren Inhalt
  nicht zur Endung passt (z. B. Text als `.pdf`). Optional begrenzt `BK_UPLOAD_KONTINGENT_MB` den Gesamtspeicher
  für Projektdateien und Wissenssammlung (leer = unbegrenzt).
- **OCI-Punchout (Großhändler):** Die Rückgabe des Lieferanten wird nur mit dem einmaligen Sitzungs-Token
  angenommen, das beim Start des Punchouts erzeugt wurde: nur nach gestartetem Punchout, nur einmal und nur
  innerhalb von `BK_OCI_HOOK_FENSTER` Minuten (Standard 60). Ungültige Tokens zählen zum IP-Limit des Logins
  (`BK_LOGIN_IP_*`, Antwort 429) und landen im Audit-Log (`oci_hook_abgewiesen`). Lieferanten-Passwörter werden
  verschlüsselt gespeichert (Schlüssel `secret.key`/`BK_SECRET_KEY`); nach dem Einspielen einer Sicherung einer
  anderen Installation müssen sie in der Verwaltung neu eingegeben werden.
- **Request-ID / Fehlersuche:** Jede API-Antwort enthält die Kopfzeile `X-Request-ID`, Fehlerantworten zusätzlich
  `requestId` (in der Oberfläche als „Fehler-ID“). Mit dieser ID findet man den Eintrag im PHP-Fehlerlog
  (`[req <id>]`) und im Audit-Log (Spalte „Request-ID“). Ein Reverse-Proxy darf eine eigene `X-Request-ID`
  mitgeben (8–64 Zeichen `A-Z a-z 0-9 . _ -`), sie wird dann durchgereicht.
- **Durchgehende Verfolgung (AP-17):** Die ID der anfordernden Anfrage läuft weiter in Hintergrundaufträge, manuell
  angeforderte Jobs (Sicherung, Probe, NAS) und deren Einträge im Jobprotokoll (`job_laeufe.requestId`, in der
  Überwachung als „ID …“) sowie in deren Audit-Einträge. Zeitplaner- und Konsolenläufe bekommen je Lauf eine eigene ID.
- **Logformat:** Logzeilen sind strukturiert, z. B.
  `[planer][req 3f2a…] sicherung_fehlgeschlagen stufe=fehler job=sicherung klasse=RuntimeException meldung="…" ort=src/…:42`.
  Mit `BK_LOG_FORMAT=json` schreibt die App je Zeile ein JSON-Objekt (`zeit`, `stufe`, `quelle`, `ereignis`,
  `requestId`, `aktion`, Felder) – geeignet für Loki/Promtail, Fluent Bit oder den Docker-Logtreiber; Suche z. B.
  `{container="baukalkulation"} | json | requestId="3f2a…"`. Passwörter, Tokens, Schlüssel, Cookies, E-Mail-Adressen,
  IBANs und lange Zufallswerte werden vor dem Schreiben maskiert, Pfade relativ zur Installation ausgegeben. Ziel bleibt
  PHPs `error_log` (Docker: stderr) – das bisherige Verhalten gilt als Rückfall.

---

## 4. Überprüfung

```bash
# Container-Status prüfen
docker-compose ps

# Logs anzeigen
docker-compose logs -f app

# Health-Check
curl http://localhost:8081/api.php?action=check
```

Erwartete Antwort: `{"loggedIn":false}` (bei nicht eingeloggtem Zustand)

---

## 5. Cronjobs einrichten (optional)

Für automatische Erinnerungen per WhatsApp:

```bash
# Material-Erinnerungen (täglich 7:00)
0 7 * * * docker exec baukalkulation-KÜRZEL-app php /var/www/html/cron_material_erinnerung.php
```

Die Stunden-Erinnerung läuft bei Docker-Installationen bereits automatisch im App-Container
(Crontab in `Dockerfile.app`, Takt 15 Minuten; wegen Tagessperre höchstens einmal täglich).
Ohne `--datum` prüft sie den Vortag; Sonntage, Feiertage und Tage ohne Soll werden übersprungen.

Nur bei Installation ohne Docker sollte die Stunden-Erinnerung täglich eingeplant werden:

```bash
# Stunden-Erinnerungen ohne Docker (prüft den Vortag)
0 7 * * * php /pfad/zur/app/bin/console zeit:erinnerung
```

Der Stunden-Erinnerungsbefehl kann bei Bedarf manuell mit Datum und erzwungener erneuter Prüfung gestartet werden:

```bash
docker compose exec -u www-data app php bin/console zeit:erinnerung [--datum=JJJJ-MM-TT] [--force]
```

`cron_stunden_erinnerung.php` bleibt als Weiterleitung vorhanden; neue Cron-Einträge sollten den Console-Befehl
verwenden.

Die zeitgesteuerte Serversicherung läuft bei Docker-Installationen automatisch im App-Container
(Crontab in `Dockerfile.app`, Takt 1 Minute; der Befehl prüft selbst, ob ein Lauf fällig ist, und
sperrt sich gegen Überlappung). Nur bei Installation ohne Docker muss der Planer eingeplant werden:

```bash
# Zeitplaner (Serversicherung, Laufprotokoll) ohne Docker
* * * * * php /pfad/zur/app/bin/console system:planer
```

### Hintergrundaufträge

KI-Belegerkennung, „… jetzt senden“ (Erinnerungen, Backup-Mail, Stundenauswertung) und die
Mitarbeiter-Stundenmail laufen als Hintergrundauftrag. Die App stößt beim Einreihen sofort einen
Arbeiterprozess an; zusätzlich arbeitet eine Cron-Zeile liegengebliebene und wiederholte Aufträge ab
(bei Docker in `Dockerfile.app` enthalten). Ohne Docker – als Webserver-Benutzer einplanen:

```bash
* * * * * php /pfad/zur/app/bin/console hintergrund:abarbeiten
```

Optionale Umgebungsvariablen: `BK_HINTERGRUND_PARALLEL` (gleichzeitige Aufträge, Standard 2, höchstens 8),
`BK_HINTERGRUND_SPEICHER_MB` (Speicherlimit je Auftrag, Standard 256), `BK_HINTERGRUND_WARTEZEIT_SEK`
(Basis der Wartezeit vor Wiederholung, Standard 30), `BK_HINTERGRUND_SOFORT=0` (nur per Cron abarbeiten,
z. B. wenn der Webserver keine Prozesse starten darf), `BK_PHP_BINARY` (PHP-CLI, falls nicht automatisch
gefunden).

Die Uhrzeit und Aufbewahrung der Serversicherung selbst stellt man in der App unter
„Verwaltung → Allgemein → Datensicherung & NAS“ ein (nur Administratoren).

### NAS-Abgleich per rclone

Der NAS-Abgleich (SMB/CIFS, im Userspace per `rclone`, ohne Mount/Root) läuft als **eigener**
Prozess, nicht als Planer-Schritt – ein erster Abgleich kann Stunden dauern und darf die
Serversicherung, Überwachung und Zustellung von Systemmeldungen nicht blockieren. Bei
Docker-Installationen läuft er automatisch im App-Container (eigene Crontab-Zeile in
`Dockerfile.app`, Takt 1 Minute, eigene Sperre gegen Überlappung). Nur bei Installation ohne
Docker muss er zusätzlich zum Zeitplaner eingeplant werden:

```bash
# NAS-Abgleich ohne Docker (prüft selbst, ob ein Lauf fällig ist) – als Webserver-Benutzer
# eingeplant (z. B. www-data), sonst gehören neu angelegte Dateien in data/ nicht mehr dem
# Webserver-Benutzer (E-065), z. B. per: sudo crontab -u www-data -e
* * * * * php /pfad/zur/app/bin/console nas:abgleich
```

Host, Freigabe, Pfad, Benutzer, Passwort, optionale Domäne und eine optionale
Bandbreitenbegrenzung stellt man unter „Verwaltung → Allgemein → Datensicherung & NAS“ ein
(nur Administratoren); „Verbindung testen“ prüft vorab das Schreibrecht im Zielpfad. Übertragen
werden ausschließlich die Dateien der Sicherung sowie ausgelagerte Ordner laut
`paths_config.json` (Uploads, Bautagebuch, Datanorm, Archiv, Exporte) – die Live-Datenbank
(`database.sqlite`) wird nie übertragen – die Tagessicherungen in `backups/` enthalten jedoch
einen Datenbank-Snapshot. `secret.key` und weitere interne Dateien werden ebenfalls nie
übertragen. Ordner innerhalb von `data/`, die nicht auf dieser Positivliste stehen, werden
grundsätzlich **nicht** mit übertragen. **Auf der NAS wird nie gelöscht**, es wird nur
hinzugefügt bzw. aktualisiert (lokal entfernte Dateien bleiben dort bestehen, altes Aufräumen ist
ein eigener, manueller Schritt auf der NAS selbst).

**Gesperrte ausgelagerte Pfade:** Zeigt ein in `paths_config.json` konfigurierter ausgelagerter
Ordner (Uploads, Bautagebuch, Datanorm, Archiv, Exporte, Backups) auf einen Systempfad (u. a.
`/etc`, `/proc`, `/sys`, `/dev`, `/root`, `/boot`, `/usr`, `/bin`, `/sbin`, `/lib`, `/lib64`,
`/var/lib`, `/run`, `/tmp`, `/var/tmp`, `/var/log`, `/var/backups`, `/var/spool`, `/var/mail`,
`/var/cache`, `/home` bzw. deren Unterordner), auf einen übergeordneten Ordner von `data/` bzw.
des App-Verzeichnisses (z. B. `/var/www`) oder auf einen Ordner innerhalb des App-Verzeichnisses,
der nicht innerhalb von `data/` liegt (z. B. `src`, `vendor`), wird dieser Pfad aus
Sicherheitsgründen übersprungen (kein Export dieses Pfads) und in der NAS-Karte als Warnzeile
„N ausgelagerte(r) Speicherpfad(e) wurde(n) aus Sicherheitsgründen nicht übertragen.“ angezeigt.
In diesem Fall `paths_config.json` korrigieren. Ordner **innerhalb** von `data/` gelten nicht als
ausgelagert: Sie werden ohne Warnzeile nur über die Positivliste der Hauptkopie behandelt.

**Image-Größe:** `rclone` (offizielles statisches Binary, Version im `Dockerfile.app` gepinnt) liegt im Image (≈ 60–70 MB zusätzlich), unabhängig
von `ENABLE_OCR` – betrifft also auch den minimal-Build (`docker-compose.minimal.yml`).

**Übergang vom bisherigen Host-Cronjob:** Den bisherigen, außerhalb der App eingerichteten
Cronjob (`rsync` über eine am Host eingehängte SMB-Freigabe) erst abschalten, wenn der
App-Abgleich mindestens drei Tage in Folge ohne Fehler gelaufen ist (Status in der App prüfen).

**Schlüssel separat aufbewahren:** `secret.key` wird bewusst nicht auf die NAS übertragen. Über
„Schlüssel anzeigen“ im selben Bereich (erneute Passwortabfrage in einem Dialog) lässt er sich
separat sichern (z. B. Passwort-Tresor). Nach einer Wiederherstellung mit einem anderen `secret.key` (z. B.
nach einem Umzug auf eine andere Instanz) wird ein nicht mehr entschlüsselbares NAS-Passwort
automatisch geleert; die App weist dann darauf hin, es neu einzugeben – ein Export des
Schlüssels selbst ist dafür **nicht** Teil der Sicherung und muss ggf. separat übertragen werden.

### Überwachung & Systemmeldungen

Derselbe Zeitplaner (`system:planer`) prüft zusätzlich eine monatliche Wiederherstellungs-Probe,
den freien Speicherplatz und den Zustand aller Jobs (Serversicherung, NAS-Abgleich,
Wiederherstellungs-Probe, Speicherplatz, Backup-E-Mail, Zeitplaner selbst – der NAS-Abgleich
meldet seinen eigenen Zustand über denselben Mechanismus, auch wenn er als eigener Prozess
läuft). Bei einem Fehlschlag, einem Ausbleiben oder einer
Entwarnung erhalten die unter „Verwaltung → Allgemein → Überwachung“ eingestellten Empfänger
(Standard: alle Administratoren mit hinterlegter E-Mail-Adresse) eine Mail; höchstens eine Fehler-Mail
je Job und Tag.

Steht der Container/Zeitplaner, obwohl Apache noch antwortet (z. B. Cron im Container
abgestürzt), erkennt ein in `check()` eingebauter Healthcheck-Watchdog den fehlenden Herzschlag
(länger als 15 Minuten) spätestens beim nächsten App-Aufruf und löst selbst eine Ausbleiben-Mail aus
– unabhängig davon, ob sich ein Administrator einloggt. Zusätzlich erscheint für Administratoren ein
roter Hinweisbalken.

**Wiederherstellungs-Probe:** Die neueste Tagessicherung wird monatlich (ab 04:00 Uhr, manuell über „Probe jetzt
starten“) vollständig in eine leere Testdatenbank eingespielt – bei SQLite als Temp-Datei, bei PostgreSQL als
temporäres Schema `bk_probe_…` in derselben Datenbank (der Datenbankbenutzer braucht dafür nur das übliche
`CREATE`-Recht auf die eigene Datenbank). Anschließend vergleicht die Probe Zeilenanzahlen, Zähler, Benutzer und
Rollenrechte mit der Sicherung und entfernt die Testdatenbank wieder; die Live-Daten werden nicht verändert.
Fehlercodes: `PROBE_KEINE_SICHERUNG`, `PROBE_DEFEKT` (Archiv/Prüfsumme/Integrität), `PROBE_IMPORT_FEHLER`
(Einspielen fehlgeschlagen, z. B. Sicherung einer neueren Version) und `PROBE_ABWEICHUNG` (Daten oder Rechte
weichen ab; betroffene Tabellen stehen im Server-Log). Nicht Teil der Probe sind hochgeladene Dateien und
`secret.key`.

**Datenbankwartung (`db_wartung`):** Täglich nach der Serversicherung (gleiche Uhrzeit, frühestens wenn die Sicherung
des Tages abgeschlossen ist) prüft der Zeitplaner die Datenbank. SQLite: `PRAGMA quick_check`; ab 20 % freiem Anteil
`VACUUM` – nur wenn die Sicherung des Tages erfolgreich war und mindestens das Doppelte der Dateigröße frei ist;
danach `PRAGMA optimize`. PostgreSQL: `ANALYZE` (höchstens 5 Minuten), Kennzahlen zu Größe, toten Zeilen,
ungenutzten Indizes und den größten Tabellen. Beide melden Schemaversion und offene Migrationen. Die Wartung nimmt
dieselbe Sperre wie die Sicherung (`run/sicherung.lock`) und pausiert während eines Updates; ist die Datenbank belegt
(z. B. laufende Wiederherstellung), wird `VACUUM` übersprungen statt zu warten. Fehlercodes: `DB_INTEGRITAET`
(sofortige Meldung), `DB_WARTUNG_GESPERRT`, `DB_WARTUNG_FEHLER`. Bei einer neuen Installation beginnt die Wartung am
Folgetag. Manuell: `php bin/console db:wartung [--vacuum] [--json]` (ohne `--vacuum` kein `VACUUM`). Migrationen
werden vor dem Produktivlauf durch die Wiederherstellungs-Probe (Import einer echten Sicherung mit Migration) und die
CI (frische Datenbank, SQLite und PostgreSQL) geprüft.

**Wichtig:** Ein vollständiger Ausfall des gesamten Containers bzw. Hosts (kein Prozess läuft mehr,
auch kein Apache) kann von der App selbst nicht mehr erkannt werden, da dann auch kein Healthcheck-
Aufruf mehr ankommt. Richten Sie dafür zusätzlich eine externe Überwachung ein, z. B.:

```bash
# Externer Healthcheck (z. B. Uptime Kuma, Cron auf einem anderen Host, Monitoring-SaaS):
# regelmäßig (alle paar Minuten) HTTP-GET auf den Healthcheck-Endpunkt, Alarm bei Fehlschlag/Timeout.
curl -fsS http://SERVER-IP:8081/api.php?action=check
```

Details zur Einrichtung einer solchen externen Überwachung (Auswahl, Konfiguration) folgen in einem
späteren Ausbauschritt; bis dahin ist ein einfacher externer Healthcheck wie oben empfohlen.

Zusätzlich schreibt der NAS-Abgleich nach jedem Lauf eine Statusdatei
`_baukalkulation_status.json` (Zeitpunkt, Ergebnis, Version, Kennzahlen) direkt auf die
NAS-Freigabe. Eine NAS-seitige Überwachung (z. B. Synology-Aufgabenplaner, Uptime Kuma mit
Zugriff auf die Freigabe) kann unabhängig vom App-Container das Alter dieser Datei prüfen und so
auch einen kompletten Ausfall des Containers bzw. Hosts erkennen, bei dem der NAS-Abgleich seit
Längerem nicht mehr gelaufen ist.

---

## 6. WhatsApp-Bridge einrichten (optional)

Siehe `WHATSAPP_SETUP.md` (liegt dem WhatsApp-Bridge-Paket bei) für die vollständige Anleitung.

Kurzfassung:
1. `whatsapp_config.php` mit API-Token und Bridge-URL konfigurieren
2. Container starten: `docker-compose up -d whatsapp-bridge`
3. QR-Code scannen: `http://SERVER-IP:3002/api/qr`
4. Mit WhatsApp auf dem Firmenhandy scannen

---

## 7. Backup & Wartung

### Automatische Backups

Die App erstellt täglich automatische Backups im `data/backups/` Verzeichnis (max. 7 Stück).
Jede Sicherung (Format 2) enthält `database.sqlite` (konsistenter Snapshot), `baukalkulation.json`
und `manifest.json` mit App-Version, Schema-Version und SHA-256-Prüfsummen.

### Backup per E-Mail

Einstellungen → Erinnerungen → „Backup per E-Mail". Mit einem **ZIP-Passwort** (min. 10 Zeichen)
wird das Archiv AES-256-verschlüsselt (öffnen mit 7-Zip/WinZip). Das Passwort wird verschlüsselt
gespeichert (Schlüssel `data/secret.key` bzw. Env `BK_SECRET_KEY`) und nie an den Browser
ausgeliefert. Übersteigt das ZIP das eingestellte Limit (Standard 20 MB), kommt nur eine Hinweis-Mail.

> `data/secret.key` gehört zur Installation und ist **nicht** Teil der Sicherungen. Geht er verloren,
> muss das Backup-Passwort neu gesetzt werden.

### Manuelle Sicherung / Wiederherstellung per Kommandozeile

```bash
# Sicherung anlegen (optional zusätzlich als verschlüsseltes ZIP)
docker exec baukalkulation-KÜRZEL-app php bin/console backup:create --name="vor-update" \
    --zip=/var/www/html/data/exports/backup.zip --password='…'

# Sicherung einspielen – ZIP (alle Formate), Sicherungsordner oder alte JSON-Tagessicherung.
# Vorher wird automatisch eine Sicherheitskopie des aktuellen Standes angelegt.
docker exec -it baukalkulation-KÜRZEL-app php bin/console backup:import /pfad/zur/sicherung.zip [--mode=replace]

# Schema-Stand prüfen
docker exec baukalkulation-KÜRZEL-app php bin/console db:status
```

Sicherungen aus **älteren** App-Versionen werden beim Einspielen automatisch auf den aktuellen
Schema-Stand gehoben. Sicherungen aus **neueren** Versionen werden abgelehnt.

### Daten-Volume sichern

```bash
# Daten-Volume sichern
docker cp baukalkulation-KÜRZEL-app:/var/www/html/data ./backup_data_$(date +%Y%m%d)

# Uploads sichern
docker cp baukalkulation-KÜRZEL-app:/var/www/html/data/uploads ./backup_uploads_$(date +%Y%m%d)
```

### Aktualisieren

**Update-Fenster:** Verwaltung → „Update & Systeminfo“ (nur Administratoren) zeigt Version,
Schema-Stand, Datenbank, PHP, letzte Sicherung, Lizenz und Module. „Auf Updates prüfen“ fragt die
neueste Release-Version auf GitHub ab und zeigt bei einem Update Datum, Änderungen und die
passenden Befehle. Ohne Klick findet kein Abruf statt.

Update-Quelle einmalig in der `.env` eintragen (Format `owner/name`, nur über `.env` änderbar)
und den Container neu starten:

```env
BK_UPDATE_REPO=owner/baukalkulation
```

Fehlt der Wert oder ist er ungültig, zeigt das Fenster einen Einrichtungshinweis. Dasselbe per
Kommandozeile: `docker compose exec -u www-data app php bin/console app:info` und
`docker compose exec -u www-data app php bin/console app:check-update`
(Exit 0 aktuell, 2 Update verfügbar, 1 Fehler/nicht eingerichtet). Befehle im Container immer
als `www-data` ausführen (`-u www-data`), sonst entstehen in `data/` Dateien, die der Webserver
nicht mehr schreiben kann.

Die Prüfung ist gedrosselt: Ein erfolgreiches Ergebnis gilt 6 Stunden („Auf Updates prüfen“ im
Update-Fenster: 5 Minuten), nach einem Fehlschlag wird frühestens nach 30 Minuten erneut abgefragt.

#### Automatisches Update (Updater, nur Linux-Docker-Hosts)

Mit `docker-compose.yml` läuft neben der App der Dienst `updater`. Er hat als einziger Zugriff
auf den Docker-Socket (die App nicht) und nimmt aus dem Update-Fenster nur eine Versionsnummer
entgegen. Ist er aktiv und eine neuere Release-Version verfügbar, zeigt das Fenster
„Zielversion“ und „Update starten“. Nicht unterstützt: Windows/Docker Desktop (Pfad mit
Laufwerksbuchstaben), `docker-compose.minimal.yml` (ohne Updater) und klassischer Betrieb – dort
zeigt das Fenster einen Hinweis und die manuelle Anleitung.

Einrichtung in der `.env` (legt `install.sh` an; danach `docker compose up -d`):

```env
# GitHub-Repository in Kleinbuchstaben (Docker-Image-Namen sind immer klein)
BK_UPDATE_REPO=owner/baukalkulation
# Installierte Version; pflegt der Updater selbst (vorher Kopie .env.bak-update)
APP_IMAGE_TAG=3.0.2
# Image-Variante passend zu ENABLE_OCR: leer = mit OCR, -noocr bei ENABLE_OCR=false
APP_IMAGE_VARIANT=
# Absoluter Pfad des Projektordners (Ordner mit docker-compose.yml und .env)
BK_COMPOSE_DIR=/opt/baukalkulation
```

Voraussetzungen: Das Paket `ghcr.io/<owner>/<name>` muss auf GitHub **öffentlich** sein (der
Updater meldet sich nicht an); Images werden nur für `linux/amd64` gebaut.
`APP_IMAGE_VARIANT` muss zu `ENABLE_OCR` passen, sonst fehlt nach dem Update OCR bzw. das Image
ist unnötig groß.

Austauschverzeichnis `data/update/`: gehört `root` und wird nur vom Updater beschrieben (Status,
Protokoll `update.log`, Update-Verlauf `verlauf.jsonl`, Wartungsmarker); die App legt ausschließlich `data/update/anforderung/request.json`
ab. Anforderungen, die älter als 10 Minuten sind (z. B. weil der Updater gestoppt war), verwirft
der Updater mit „Anforderung abgelaufen“.

Ablauf nach „Update starten“ (Phasen im Fenster, Abfrage alle 3 Sekunden):

1. **Prüfen** – Version muss eine veröffentlichte, stabile Release-Version und neuer als die installierte sein.
2. **Laden** – das Image-Digest der Variante aus `release-manifest.json` der Release lesen und genau dieses
   Image ziehen (`docker pull ghcr.io/<repo>@sha256:…`, danach Tag `<version>[-noocr]`); die App läuft
   unverändert weiter. Fehlt das Manifest oder passt es nicht (Version, Image, Digest-Format), bricht das Update
   mit „Release ohne gültige Image-Prüfsumme“ ab – ein unbekanntes Image wird nie automatisch installiert.
3. **Sichern** – Wartungsmodus an (Speichern für alle Benutzer gesperrt, Meldung „Wartung – Update
   läuft“, Lesen bleibt möglich), Sicherung `JJJJ-MM-TT_HH-MM_pre-update-<alt>-auf-<ziel>` in
   `data/backups/` (Punkte als `-`, z. B. `pre-update-3-0-2-auf-3-0-3`; bis 3.0.56
   `pre-update-<ziel>`). Scheitert sie, bricht das Update ab und die alte Version läuft weiter.
4. **Ersetzen** – `APP_IMAGE_TAG` in `.env` setzen, App-Container neu erzeugen (kurz nicht erreichbar).
5. **Gesundheitsprüfung** – Container gesund und gemeldete Version = Zielversion (inkl. Migration,
   bis 7 Minuten; bricht der Container ab oder startet er wiederholt neu, gilt die Prüfung sofort als
   gescheitert). Erst dann „Erfolg“; Wartungsmodus aus, das Fenster lädt die Seite neu. Da die Anmeldung beim
   Container-Tausch verloren geht, verfolgt das Fenster ab dann die Version über den anonymen
   Statusaufruf und lädt bei Erreichen der Zielversion neu (danach neu anmelden).

**Update-Verlauf:** Jeder abgeschlossene Lauf (Erfolg, Rückfall, Fehler, manuell) hängt eine Zeile an
`data/update/verlauf.jsonl` an (letzte 50): Zeitpunkt, Anforderungs-ID, bisherige und Zielversion,
Image-Namen und Image-IDs (`sha256:…`) alt/neu, Image-Digest laut Release-Manifest, Name der Sicherung, Schemaversion vor dem Update,
Ergebnis und Meldung – keine Zugangsdaten. Ansehen z. B. mit `tail -n 5 data/update/verlauf.jsonl | jq .`

**Rückfall:** Startet die neue Version nicht, stellt der Updater `.env` wieder her und startet die
bisherige Version (Status „Rückfall“, vorheriges Image, vorherige `.env`). Gelingt auch das nicht,
endet der Lauf mit Status **„Manuelles Eingreifen nötig“**; `.env` steht dann bereits wieder auf dem
bisherigen `APP_IMAGE_TAG`. Ursache in `data/update/update.log` bzw. `docker logs baukalkulation-es-updater`
und `docker logs` der App prüfen.

##### Release-Artefakte, Signatur und Prüfung (AP-24)

Jede Release ab 3.0.58 enthält neben den Images:

| Datei | Inhalt |
|---|---|
| `release-manifest.json` | Version, Commit, Image-Digests (`standard`, `noocr`), SHA-256 von `composer.lock` und `package-lock.json` |
| `release-manifest.json.sigstore.json` | Signatur des Manifests (cosign, schlüssellos über die Release-Pipeline) |
| `sbom-abhaengigkeiten.cdx.json` | SBOM der Composer- und npm-Abhängigkeiten (CycloneDX) |
| `sbom-image.spdx.json` | SBOM des Standard-Images (SPDX) |
| `composer.lock`, `package-lock.json` | exakte Abhängigkeitsstände |
| `SHA256SUMS` | Prüfsummen aller Dateien |

Die Pipeline prüft beide Images vor der Veröffentlichung auf kritische Schwachstellen mit verfügbarer Korrektur
(grype) und signiert sie mit cosign; schlägt etwas fehl, entsteht keine Release und der Updater bietet die Version
nicht an. Debian-Sicherheitsupdates werden bei jedem Release-Build eingespielt (`BK_PAKETSTAND`).

Manuell prüfen (cosign ≥ 2):

```bash
IMG=ghcr.io/<owner>/<repo>            # Kleinbuchstaben
DIGEST=$(jq -r .images.standard.digest release-manifest.json)
cosign verify "$IMG@$DIGEST" \
  --certificate-identity-regexp '^https://github.com/<owner>/<repo>/\.github/workflows/release\.yml@refs/tags/v' \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com
cosign verify-blob release-manifest.json --bundle release-manifest.json.sigstore.json \
  --certificate-identity-regexp '^https://github.com/<owner>/<repo>/\.github/workflows/release\.yml@refs/tags/v' \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com
sha256sum -c SHA256SUMS
```

**Updater aktualisieren:** Der Updater wird lokal aus `updater/` gebaut und beim App-Update nicht mit ausgetauscht.
Die Digest-Prüfung gilt erst nach `git pull && docker compose up -d --build updater`. **Alte Releases** (bis
3.0.56) haben kein Manifest: Ein neu gebauter Updater installiert sie nicht automatisch; Rückfälle auf das lokal
vorhandene bisherige Image funktionieren unverändert. Diese älteren Images sind weder signiert noch geprüft –
bei Bedarf manuell aktualisieren.

##### Rückfall nach Schemawechsel

Datenbank-Migrationen werden nie automatisch zurückgerollt: Hat die neue Version das Schema bereits
umgestellt, bricht die bisherige Version beim Start mit „Datenbank-Schema … ist neuer als der Code“
ab. Der Updater erkennt das und meldet „Rückfall nicht automatisch möglich … Sicherung <Name>“.
Jede Migration gilt damit als **nicht automatisch rücksetzbar**; der Weg zurück ist die vor dem
Tausch angelegte Sicherung (Datenstand unmittelbar vor dem Update, Speichern war gesperrt):

```bash
cd /opt/baukalkulation/
docker compose stop app
# SQLite: Datenbank der neuen Version beiseitelegen
mv data/database.sqlite data/database.sqlite.nach-update
# PostgreSQL stattdessen: Schema leeren (Dienst "db", Benutzer/Datenbank aus dessen Umgebung)
#   docker compose exec db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB" -c "DROP SCHEMA public CASCADE; CREATE SCHEMA public;"'
docker compose up -d app        # bisherige Version legt ein leeres Schema an
docker compose exec -u www-data app php bin/console backup:import \
    /var/www/html/data/backups/JJJJ-MM-TT_HH-MM_pre-update-3-0-2-auf-3-0-3 --mode=replace --yes
```

Alternativ die neue Version nach Fehlerbehebung erneut starten (`APP_IMAGE_TAG=<ziel>` in `.env`,
`docker compose up -d app`) – sie passt zum bereits migrierten Schema. Die Sicherung bleibt in
beiden Fällen erhalten.

Startet die bisherige Version aus einem anderen Grund nicht, die Sicherung einspielen, sobald ein
App-Container läuft (`backup:import … --mode=replace`).

**Mehrere Instanzen auf einem Host:** je Instanz eigener Projektordner, eigenes `data/` und in der
`.env` ein eindeutiger `UPDATER_NAME` (wie `APP_NAME`), z. B. `UPDATER_NAME=baukalkulation-kuerzel-updater`
(`install.sh`/`install.ps1` setzen ihn ab 3.0.8 automatisch auf `<Projektname>-updater`).
Ein Update betrifft nur die eigene Instanz.

**Trockenlauf:** `BK_UPDATER_DRY_RUN=1` in der `.env` und `docker compose up -d updater` – der
Updater durchläuft und protokolliert alle Phasen, verändert aber nichts (kein Pull, keine
Sicherung, kein `.env`-Schreiben, kein Neustart). Zum Abschalten wieder `0` setzen.

#### Manuelles Update

Ablauf eines Updates – **Build aus Quellen** (`docker-compose.yml` mit `build:`, funktioniert immer,
auch ohne Updater):

```bash
cd /opt/baukalkulation/

# 1. Immer vorher sichern
docker compose exec -u www-data app php bin/console backup:create --name="vor-update"

# 2. Neue Quellen holen (git-Checkout) – alternativ Release-Dateien kopieren,
#    dabei den data/ Ordner und die .env NICHT überschreiben
git pull

# 3. Nur wenn BK_UPDATE_REPO gesetzt ist: APP_IMAGE_TAG in .env auf die neue Version setzen
#    (Inhalt der Datei VERSION, z. B. APP_IMAGE_TAG=3.0.2), sonst trägt der neue Build den alten Tag

# 4. Image neu bauen und Container ersetzen
docker compose up -d --build
```

Ohne gesetzten `APP_IMAGE_TAG` würde ein lokaler Build unter dem bisherigen Release-Tag abgelegt;
ein späteres `docker compose pull` holt dann das echte alte Release zurück (Downgrade, App startet
wegen des neueren Schemas nicht). Ohne `BK_UPDATE_REPO` heißt das Image `<Projektname>-app:<APP_IMAGE_TAG>`
(Compose-Projektname aus `-p`, `COMPOSE_PROJECT_NAME` oder Verzeichnisname; leerer Tag = `local`) und Schritt 3 entfällt.

`docker compose pull` allein aktualisiert die App nicht (für `app` gilt der `APP_IMAGE_TAG` aus der
`.env`; ohne `BK_UPDATE_REPO` meldet es für `app` nur eine Warnung, weil das Image lokal gebaut wird).

Beim Start migriert der Container das Schema automatisch (`bin/console db:migrate`). Schlägt die
Migration fehl oder ist die Datenbank neuer als die App (Downgrade), startet der Container nicht –
die Meldung steht in `docker logs`. Zurück auf den alten Stand: alte Dateien einspielen und die
vor dem Update angelegte Sicherung (z. B. `vor-update…`) mit `bin/console backup:import` wiederherstellen.

### Datenbank: SQLite oder PostgreSQL

Standard ist **SQLite** (`data/database.sqlite`) – ideal für eine Instanz auf einem NAS.
**PostgreSQL** empfiehlt sich bei vielen gleichzeitigen Benutzern oder wenn die Datenbank
getrennt vom App-Container betrieben und gesichert werden soll. Beide Varianten werden dauerhaft
unterstützt; Sicherungen (ZIP) lassen sich in beiden Betriebsarten einspielen.

```bash
# Einmalig: Datenbank-Passwort erzeugen (Datei nie ins Repository!)
mkdir -p secrets && openssl rand -base64 32 > secrets/db_password.txt && chmod 644 secrets/db_password.txt

# Neue Installation mit PostgreSQL
docker compose -f docker-compose.yml -f docker-compose.postgres.yml up -d

# Bestehende SQLite-Installation umstellen (data/database.sqlite bleibt als Rückfallebene erhalten)
docker compose -f docker-compose.yml -f docker-compose.postgres.yml up -d db
docker compose -f docker-compose.yml -f docker-compose.postgres.yml run --rm app \
    php bin/console db:transfer to-pgsql
docker compose -f docker-compose.yml -f docker-compose.postgres.yml up -d

# Zurück zu SQLite: Daten in eine SQLite-Datei übertragen, dann ohne Overlay starten
docker compose -f docker-compose.yml -f docker-compose.postgres.yml run --rm app \
    php bin/console db:transfer to-sqlite --force
```

| Variable | Bedeutung |
|----------|-----------|
| `BK_DB_DRIVER` | `sqlite` (Standard) oder `pgsql` |
| `BK_DB_HOST`, `BK_DB_PORT` | PostgreSQL-Server (Standard-Port 5432) |
| `BK_DB_NAME`, `BK_DB_USER` | Datenbank und Benutzer |
| `BK_DB_PASSWORD_FILE` | Datei mit dem Passwort (Docker-Secret); alternativ `BK_DB_PASSWORD` |

Sicherheit und Sicherung bei PostgreSQL:

- Die Datenbank hat **keinen** nach außen veröffentlichten Port; nur der App-Container erreicht sie.
- Das Passwort kommt als Docker-Secret, nicht als Umgebungsvariable im Klartext.
- Der Dienst `db-backup` legt täglich ein `pg_dump` in `data/pg-backups/` ab (14 Tage).
  Zusätzlich erstellt die App ihre gewohnten Sicherungen (inkl. portabler `database.sqlite`).
- Datenprüfsummen (`--data-checksums`) erkennen Schäden auf dem Speichermedium.
- Beim Wechsel der PostgreSQL-Hauptversion (z. B. 17 → 18): vorher `pg_dump`, neues Volume,
  dann einspielen – das Datenverzeichnis ist nicht zwischen Hauptversionen kompatibel.

---

## 8. Ports-Übersicht (Mehrere Installationen auf einem Host)

Jede Instanz braucht **drei eindeutige Werte** in ihrer `.env`:

| Kunde | `COMPOSE_PROJECT_NAME` | `APP_NAME` | `APP_PORT` | WA-Port |
|-------|------------------------|------------|------------|---------|
| ES    | `baukalkulation-es`    | `baukalkulation-es-app` | `8082` | 3002 |
| TW    | `baukalkulation-tw`    | `baukalkulation-tw-app` | `8083` | 3003 |
| MN    | `baukalkulation-mn`    | `baukalkulation-mn-app` | `8084` | 3004 |
| NEU   | `baukalkulation-neu`   | `baukalkulation-neu-app` | `8085` | 3005 |

> **Folgen bei doppelten Werten:**
> - Gleicher `APP_PORT` → zweiter Container startet nicht (Port bereits belegt)
> - Gleicher `APP_NAME` → Docker stoppt den bestehenden Container und ersetzt ihn
> - Gleicher `COMPOSE_PROJECT_NAME` → Docker Networks und Volumes werden zwischen den Instanzen geteilt — Datenvermischung möglich!

> **`docker compose` immer aus dem richtigen Verzeichnis aufrufen.** Die `.env` wird aus dem aktuellen Arbeitsverzeichnis geladen — im falschen Ordner werden die Werte der anderen Instanz verwendet.

> **Typische Falle: Ordner heißen überall `Baukalkulation`.** Fehlt `COMPOSE_PROJECT_NAME`, nimmt
> Docker den Ordnernamen als Projektnamen – alle Mandanten landen im selben Projekt `baukalkulation`.
> Folge: Jeder Build in einem Mandantenordner erzeugt die Container der anderen Mandanten neu
> („Recreated“), und alle bauen dasselbe Image `baukalkulation-app`. Namen und Port nur in der `.env`
> setzen, **nicht** in der `docker-compose.yml` (die wird beim nächsten Update überschrieben).
> `install.sh` schlägt eindeutige Namen aus dem Mandantenordner vor und bricht bei Kollisionen ab.
>
> Bestehende, vermischte Installation trennen (Daten in `data/` bleiben erhalten):
>
> ```bash
> docker compose ls                                   # zeigt Projekte und ihre compose-Dateien
> docker compose -p baukalkulation down               # Container des gemeinsamen Projekts entfernen
> # je Mandantenordner: eindeutige Werte in .env eintragen (oder ./install.sh), dann
> docker compose up -d --build
> ```

---

## Technische Details

| Komponente | Version / Technologie |
|------------|----------------------|
| Backend    | PHP 8.2 (Apache) |
| Datenbank  | SQLite 3 |
| Frontend   | Vanilla JS SPA |
| PDF        | dompdf 2.x |
| E-Rechnung | ZUGFeRD (horstoeko/zugferd) |
| PWA        | Service Worker + Manifest |
| WhatsApp   | Node.js Bridge (Baileys) |
| Container  | Docker + Docker Compose |
