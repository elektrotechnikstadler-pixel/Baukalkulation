# Konfiguration (Umgebungsvariablen)

Alle Variablen, die die App liest. Beim Container-Start prüft `php bin/console config:check` sie (AP-23):

- **Fehler** – die App würde später sicher scheitern → der Start bricht mit einer Meldung im Container-Log ab.
- **Warnung** – der Wert wird ignoriert (Standard gilt) oder schwächt die Sicherheit → der Start läuft weiter.

Die Prüfung gibt nie den Wert einer Variable aus. Manuell: `docker exec <APP_NAME> php bin/console config:check`
(oder `--json`). Werte nie in Tickets oder Logs kopieren; Beispielwerte in `.env.example` sind leer.

## Anwendung

| Variable | Standard | Pflicht | Prüfung beim Start | Sicherheitswirkung | Bedeutung |
|---|---|---|---|---|---|
| `BK_DATA_DIR` | `<App>/data` | nein | Verzeichnis beschreibbar bzw. anlegbar (Fehler) | enthält alle Daten und `secret.key` | Datenverzeichnis |
| `BK_DB_DRIVER` | `sqlite` | nein | `sqlite` oder `pgsql`, passende PDO-Erweiterung (Fehler) | – | Datenbanktreiber |
| `BK_DB_HOST` | `localhost` | bei `pgsql` empfohlen | Warnung, wenn leer | – | PostgreSQL-Host |
| `BK_DB_PORT` | `5432` | nein | 1–65535 (Warnung) | – | PostgreSQL-Port |
| `BK_DB_NAME` | `baukalkulation` | bei `pgsql` empfohlen | Warnung, wenn leer | – | PostgreSQL-Datenbank |
| `BK_DB_USER` | `baukalkulation` | bei `pgsql` empfohlen | Warnung, wenn leer | – | PostgreSQL-Benutzer |
| `BK_DB_PASSWORD` | – | bei `pgsql` eine der beiden | Warnung, wenn beide oder keine gesetzt | **Geheimnis** – besser `_FILE` | PostgreSQL-Passwort |
| `BK_DB_PASSWORD_FILE` | – | bei `pgsql` eine der beiden | lesbar (Fehler), nicht für alle lesbar (Warnung) | **Geheimnis** (Docker-Secret) | Datei mit dem PostgreSQL-Passwort, hat Vorrang |
| `BK_SECRET_KEY` | `data/secret.key` (wird erzeugt) | nein | 32 Byte base64 (Fehler); ohne Variable: `secret.key` nicht für alle lesbar (Warnung) | **Geheimnis** – verschlüsselt gespeicherte Zugangsdaten | Schlüssel für verschlüsselte Einstellungen |
| `BK_SYSTEMADMIN_PASSWORD` | zufällig, in `data/systemadmin-passwort.txt` | nein | mindestens 12 Zeichen (Fehler) | **Geheimnis** | Startpasswort des Support-Kontos |
| `BK_BACKUP_PASSWORD` | – | nein | mindestens 12 Zeichen (Warnung) | **Geheimnis** | Passwort für `backup:create`/`backup:import` (CLI) |
| `BK_TRUSTED_PROXIES` | leer = keine | hinter Proxy/Tunnel | IPs/CIDR, Komma-getrennt (Warnung) | zu weit gefasst → gefälschte Client-IP umgeht Login-Sperre | vertrauenswürdige Reverse-Proxys |
| `BK_LOGIN_IP_MAX` | `10` | nein | ganze Zahl ≥ 1 (Warnung) | Login-Schutz | Fehlversuche je IP im Fenster |
| `BK_LOGIN_IP_FENSTER` | `60` (s) | nein | ganze Zahl ≥ 1 (Warnung) | Login-Schutz | Zeitfenster je IP |
| `BK_LOGIN_KONTO_MAX` | `5` | nein | ganze Zahl ≥ 1 (Warnung) | Login-Schutz | Fehlversuche je Benutzer |
| `BK_LOGIN_KONTO_SPERRE` | `15` (min) | nein | ganze Zahl ≥ 1 (Warnung) | Login-Schutz | Sperrfrist je Benutzer |
| `BK_CSRF_PRUEFUNG` | leer = prüfen und abweisen | nein | leer oder `melden`; `melden` immer Warnung | `melden` schwächt den CSRF-Schutz | Übergang für ältere Clients |
| `BK_UPLOAD_KONTINGENT_MB` | `0` = unbegrenzt | nein | ganze Zahl ≥ 0 (Warnung) | schützt vor vollem Datenträger | Gesamtkontingent Dateien |
| `BK_OCI_HOOK_FENSTER` | `60` (min) | nein | ganze Zahl ≥ 1 (Warnung) | OCI-Rückgabe-Fenster | Punchout-Zeitfenster |
| `BK_HINTERGRUND_PARALLEL` | `2` | nein | 1–8 (Warnung) | – | gleichzeitige Hintergrundaufträge |
| `BK_HINTERGRUND_SPEICHER_MB` | `256` | nein | 64–4096 (Warnung) | – | Speicherlimit je Auftrag |
| `BK_HINTERGRUND_WARTEZEIT_SEK` | `30` | nein | ganze Zahl ≥ 0 (Warnung) | – | Basis-Wartezeit für Wiederholungen |
| `BK_HINTERGRUND_SOFORT` | `1` | nein | `0` oder `1` (Warnung) | – | `0` = Aufträge nur per Cron starten |
| `BK_METRICS_TOKEN` | leer = Metriken aus | nein | mindestens 32 Zeichen (Warnung) | **Geheimnis** – Zugriff auf Betriebsmetriken | Bearer-Token für `?action=metrics` |
| `BK_METRIK_LANGSAM_MS` | `500` | nein | ganze Zahl ≥ 1 (Warnung) | – | Schwelle „langsame Abfrage“ |
| `BK_LOG_FORMAT` | `text` | nein | `text` oder `json` (Warnung) | – | Format der strukturierten Logzeilen (AP-17) |
| `BK_UPDATE_REPO` | leer = Updateprüfung aus | für Updates | `owner/name` (Warnung) | bestimmt die Update-Quelle | GitHub-Repository |
| `BK_RCLONE_BIN` | `rclone` | nein | ausführbar (Warnung) | – | rclone für den NAS-Abgleich |
| `BK_PHP_BINARY` | erkannt | nein | ausführbar (Warnung) | – | PHP-CLI für Hintergrundaufträge |
| `APP_ENABLE_OCR` | `true` | nein | `true`/`false` (Warnung) | – | OCR-Funktionen anzeigen (aus `ENABLE_OCR`) |
| `APP_ENABLE_WHATSAPP` | `false` | nein | `true`/`false` (Warnung) | – | WhatsApp-Funktionen anzeigen (aus `ENABLE_WHATSAPP`) |

Außerdem Fehler, wenn die PHP-Erweiterungen `sodium` oder `mbstring` fehlen.

### Nur für Tests (im Betrieb: Warnung)

| Variable | Bedeutung |
|---|---|
| `BK_GEMINI_FAKE_DIR` | Gemini-Antworten aus Aufzeichnungen statt echter API |
| `BK_GEMINI_FAKE_VERZOEGERUNG_MS` | künstliche Verzögerung der Gemini-Attrappe |
| `BK_LEXOFFICE_FAKE_DIR` | Lexware-Antworten aus Aufzeichnungen |
| `BK_HINTERGRUND_TESTAUFGABEN` | Testaufgabe in der Hintergrund-Warteschlange |

## Docker Compose und Updater

Diese Variablen liest nur Docker Compose bzw. der Updater-Sidecar (`.env`), nicht die App; `config:check` prüft sie nicht.

| Variable | Standard | Bedeutung |
|---|---|---|
| `COMPOSE_PROJECT_NAME`, `APP_NAME`, `AUTOHEAL_NAME`, `AUTOHEAL_LABEL`, `UPDATER_NAME`, `WA_NAME` | siehe `.env.example` | je Instanz eindeutige Namen |
| `APP_PORT`, `WA_PORT` | `8081`, `3002` | Host-Ports |
| `APP_MEM_LIMIT`, `APP_CPUS`, `PG_MEM_LIMIT` | `1g`, `1.5`, `512m` | Ressourcengrenzen |
| `TZ` | `Europe/Berlin` | Zeitzone |
| `DATA_DIR`, `UPLOADS_DIR` | `./data`, `./data/uploads` | Host-Pfade der Volumes |
| `ENABLE_OCR`, `ENABLE_WHATSAPP` | `true`, `false` | Build-/Laufzeit-Flags (→ `APP_ENABLE_*`) |
| `WA_API_TOKEN` | – | **Geheimnis** der WhatsApp-Bridge |
| `CF_TUNNEL_TOKEN` | Pflicht mit `docker-compose.cloudflare.yml` | **Geheimnis** des Cloudflare-Tunnels |
| `BK_COMPOSE_DIR` | von `install.sh` gesetzt | Projektpfad für den Updater |
| `APP_IMAGE_TAG`, `APP_IMAGE_VARIANT` | `local`, leer | Image-Version/-Variante (Updater pflegt den Tag) |
| `BK_UPDATER_DRY_RUN` | `0` | Updater nur simulieren |
| `PG_DATA_DIR`, `PG_BACKUP_DIR`, `PG_CONTAINER_NAME`, `PG_BACKUP_CONTAINER_NAME` | siehe `.env.example` | PostgreSQL-Variante |
| `BK_DB_PASSWORD_HOST_FILE` | `./secrets/db_password.txt` | Host-Datei des PostgreSQL-Secrets |
| `POSTGRES_DB`, `POSTGRES_USER` | aus `BK_DB_NAME`/`BK_DB_USER` | PostgreSQL-Container |
