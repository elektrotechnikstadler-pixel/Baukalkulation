<?php
// ============================================================
// Baukalkulation – REST API (SQLite + Framework)
// ============================================================
// Entry-Point: Initialisiert Session, DB und Schutzprüfungen und
// übergibt an App\Api\Dispatcher (Routen je Fachgruppe in src/Api/Routen/).
// ============================================================

// ── Anwendungs-Version (SemVer) – einzige Quelle: Datei VERSION ───────────────────────
if (!defined('APP_VERSION')) {
    $_vf = dirname(__DIR__) . '/VERSION';
    define('APP_VERSION', is_file($_vf) ? trim((string)file_get_contents($_vf)) : '0.0.0');
}

// ── Deprecation-Warnungen unterdrücken (PHP 8.4 + Dompdf) ───
error_reporting(E_ALL & ~E_DEPRECATED);

// ── Globaler Error-Handler (JSON statt HTML) ─────────────────
set_error_handler(function ($severity, $message, $file, $line) {
    if ($severity & E_DEPRECATED) return true; // Deprecations ignorieren
    if ($severity & E_WARNING && str_contains($message, 'session_regenerate_id')) return true;
    throw new \ErrorException($message, 0, $severity, $file, $line);
});
set_exception_handler(function (\Throwable $e) {
    // AP-05: einheitliche Fehlerform {error, requestId}, Details nur ins Log.
    \App\Services\Fehlerausgabe::behandeln($e, 'Baukalkulation');
});

// ── Composer Autoloader ──────────────────────────────────────
// Webroot ist public/, Code und Daten liegen eine Ebene darüber.
define('APP_ROOT', dirname(__DIR__));
if (!file_exists(APP_ROOT . '/vendor/autoload.php')) {
    http_response_code(500);
    echo json_encode(['error' => 'vendor/ fehlt. Bitte "composer install" ausführen.']);
    exit;
}
require_once APP_ROOT . '/vendor/autoload.php';

use App\Database;
use App\Auth;

// ── Session Setup ────────────────────────────────────────────
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
// Session-GC-Lifetime auf 30 Tage setzen (Runtime-Fix, greift auch ohne Image-Rebuild).
// Verhindert, dass PHP die Session-Datei nach dem Default von 1440s (~24 Min) löscht.
// Die tatsächliche Abmeldung steuert unsere eigene _last_activity-Logik weiter unten.
ini_set('session.gc_maxlifetime', 2592000);
ini_set('session.cookie_lifetime', 2592000);
session_set_cookie_params([
    // Cookie-Lebensdauer großzügig (30 Tage). Die tatsächliche automatische
    // Abmeldung steuert die serverseitige Inaktivitätsprüfung weiter unten
    // (konfigurierbar in den Admin-Einstellungen), sobald die DB verfügbar ist.
    'lifetime' => 2592000,
    'path'     => '/',
    'secure'   => $isHttps,
    'httponly'  => true,
    'samesite' => 'Lax',
]);
// Der Metrik-Abruf (AP-16) kommt ohne Cookie; keine Sitzungsdatei pro Scrape anlegen.
if (($_GET['action'] ?? '') !== 'metrics') {
    session_start();
} else {
    $_SESSION = [];
}

// Automatische Abmeldung: Die Inaktivitätsprüfung erfolgt weiter unten nach dem
// DB-Connect, da der Timeout (Minuten) aus den Admin-Einstellungen gelesen wird.

header('Content-Type: application/json; charset=utf-8');
// AP-05: Sicherheits-Header zentral, Request-ID für Antwort, Log und Audit.
\App\Services\SicherheitsHeader::senden($isHttps);
\App\Services\RequestKontext::starten($_SERVER, is_string($_GET['action'] ?? null) ? $_GET['action'] : '');

// ── CSRF-Schutz, Stufe 1: Origin-Header bei POST-Requests prüfen ──
// SameSite=Lax (Session-Cookie) und Origin-Prüfung; Stufe 2 (Token je Session) folgt nach dem
// Sessionstart weiter unten (CsrfSchutz, AP-02).
// Ausnahme: oci_hook empfängt legitime Cross-Origin-POSTs vom Lieferanten-Browser.
$_csrfExemptActions = ['oci_hook'];
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SERVER['HTTP_ORIGIN'])
    && !in_array($_GET['action'] ?? '', $_csrfExemptActions, true)) {
    $serverHost = preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? '');
    $originHost = parse_url($_SERVER['HTTP_ORIGIN'], PHP_URL_HOST) ?? '';
    // Nur blockieren wenn beide gesetzt UND unterschiedlich sind
    // Lokale/private IPs und gleichen Hostnamen durchlassen
    if ($originHost !== '' && $serverHost !== '' && $originHost !== $serverHost) {
        // Prüfen ob beides private/lokale Adressen sind (VPN-Szenario)
        $isPrivateOrigin = preg_match('/^(localhost|127\.|10\.|172\.(1[6-9]|2\d|3[01])\.|192\.168\.)/', $originHost);
        $isPrivateServer = preg_match('/^(localhost|127\.|10\.|172\.(1[6-9]|2\d|3[01])\.|192\.168\.)/', $serverHost);
        if (!$isPrivateOrigin || !$isPrivateServer) {
            jsonOut(['error' => 'Cross-Origin-Anfrage abgelehnt.'], 403);
        }
    }
}

// ── Konstanten ───────────────────────────────────────────────
// BK_DATA_DIR erlaubt ein abweichendes Datenverzeichnis (z. B. für Tests).
define('DATA_DIR', rtrim(getenv('BK_DATA_DIR') ?: APP_ROOT . '/data', '/\\') . '/');

$_pathsCfg = file_exists(DATA_DIR . 'paths_config.json')
    ? (json_decode(file_get_contents(DATA_DIR . 'paths_config.json'), true) ?? [])
    : [];

define('BACKUP_DIR',   $_pathsCfg['backups']     ?? DATA_DIR . 'backups/');
define('ARCHIVE_DIR',  $_pathsCfg['archiv']      ?? DATA_DIR . 'archiv/');
define('EXPORT_DIR',   $_pathsCfg['exports']     ?? DATA_DIR . 'exports/');
define('TAGEBUCH_DIR', $_pathsCfg['bautagebuch'] ?? DATA_DIR . 'bautagebuch/');
define('UPLOADS_DIR',  $_pathsCfg['uploads']     ?? DATA_DIR . 'uploads/');
define('DATANORM_DIR', $_pathsCfg['datanorm']    ?? DATA_DIR . 'datanorm/');
define('BACKUP_MAX', 7);

foreach ([DATA_DIR, BACKUP_DIR, ARCHIVE_DIR, EXPORT_DIR, TAGEBUCH_DIR, UPLOADS_DIR, DATANORM_DIR] as $_d) {
    if (!is_dir($_d)) @mkdir($_d, 0750, true);
}

// ── Datenbankverbindung ──────────────────────────────────────
try {
    $db = Database::connect();
} catch (\App\Database\SchemaTooNewException $e) {
    error_log('[Baukalkulation] ' . $e->getMessage());
    jsonOut(['error' => 'Datenbank ist neuer als die App – bitte App aktualisieren.'], 503);
}

// ── Systemadmin sicherstellen ────────────────────────────────
Auth::ensureSystemadmin($db);

// Automatische Abmeldung nach konfigurierbarer Inaktivität.
// Timeout (Minuten) stammt aus den Admin-Einstellungen; Standard 8 Stunden.
// Requests mit &_idle=1 (z.B. Polling) aktualisieren _last_activity NICHT,
// damit Hintergrund-Polls den Timeout nicht permanent zurücksetzen.
if (!empty($_SESSION['authenticated'])) {
    $sessionTimeout = Auth::sessionTimeoutSeconds($db);
    $lastActivity   = $_SESSION['_last_activity'] ?? 0;
    if ($lastActivity && (time() - $lastActivity > $sessionTimeout)) {
        session_unset();
        session_destroy();
        session_start();
    } else {
        $isIdlePoll = !empty($_GET['_idle']) || !empty($_POST['_idle']);
        if (!$isIdlePoll) {
            $_SESSION['_last_activity'] = time();
        }
    }
}

// ── CSRF-Schutz, Stufe 2: Token je Session für schreibende Anfragen (AP-02) ──
// Vor session_write_close(), damit ein neu erzeugtes Token in der Session landet.
\App\Services\CsrfSchutz::durchsetzen(is_string($_GET['action'] ?? null) ? $_GET['action'] : '', $isHttps);

// ── ModuleLoader (v2.0.0) ────────────────────────────────────
// Lädt modules/<name>/module.json, führt deren Migrationen aus und
// stellt die Aktionen ?action=list_modules / ?action=module bereit.
// Bestehende Routen + din1090_api.php bleiben parallel verfügbar.
if (!defined('MODULES_DIR')) {
    define('MODULES_DIR', APP_ROOT . '/modules/');
}
try {
    $moduleLoader = new \App\Core\ModuleLoader($db);
    $moduleLoader->migrateAll();
} catch (\Throwable $e) {
    error_log('[ModuleLoader] Initialisierung fehlgeschlagen: ' . $e->getMessage());
    $moduleLoader = null;
}

// ── Request parsen ───────────────────────────────────────────
$action = $_GET['action'] ?? '';
$body   = json_decode(file_get_contents('php://input'), true) ?? [];

// AP-16: Laufzeit/Status je API-Gruppe (nur mit konfiguriertem Metrik-Token; der Abruf selbst zählt nicht mit).
if ($action !== 'metrics') {
    \App\Services\Metriken\MetrikErfassung::anfrageBeobachten($db, \App\Api\Dispatcher::gruppe(is_string($action) ? $action : ''));
}

// ── Wartungsmodus während eines Updates (Marker vom Updater-Sidecar) ──
if (\App\Services\UpdateAuftrag::wartungSperrt(
    $_SERVER['REQUEST_METHOD'] ?? 'GET', is_string($action) ? $action : '', ['check', 'logout', 'update_status'], DATA_DIR . 'update', time()
)) {
    jsonOut(['error' => \App\Services\UpdateAuftrag::WARTUNG_MELDUNG], 503);
}

// ── Session-Lock für Nicht-Session-Aktionen früh freigeben ──
$sessionWriteActions = ['check', 'setup', 'login', 'logout'];
if (!in_array($action, $sessionWriteActions, true)) {
    session_write_close();
}

// ── Feature-Flags (für Frontend-Gating) ──────────────────────
// Liefert, welche optionalen Module im aktuellen Build aktiv sind.
// Keine Auth nötig, damit Login-Seite ggf. WhatsApp-/OCR-Hinweise anpassen kann.
if ($action === 'features') {
    jsonOut([
        'ok'       => true,
        'features' => [
            'ocr'       => feature_enabled('ocr'),
            'pdf'       => feature_enabled('pdf'),
            'pdfparser' => feature_enabled('pdfparser'),
            'zugferd'   => feature_enabled('zugferd'),
            'din1090'   => feature_enabled('din1090'),
            'whatsapp'  => feature_enabled('whatsapp'),
            'hicad_lib' => feature_enabled('hicad_lib'),
        ],
    ]);
}

// ── Modul-System (v2.0.0) ────────────────────────────────────
// list_modules: liefert dem Frontend die für den User sichtbaren
// Module inkl. Asset-Pfade. module: leitet an den ModuleLoader.
if ($action === 'list_modules') {
    Auth::requireAuth();
    if (!$moduleLoader) jsonOut(['ok' => true, 'modules' => []]);
    jsonOut(['ok' => true, 'modules' => $moduleLoader->listForFrontend()]);
}
// ── Erzwungener Passwort-Wechsel beim ersten Login ──
// Wenn der angemeldete User mustChangePassword=1 hat, sind nur
// wenige Aktionen erlaubt, bis das Passwort geändert wurde.
// Muss VOR dem action=module-Zweig greifen (E-075, 2. Auftreten: der
// ModuleLoader-Dispatch hat eigenen exit und erreichte sonst nie den
// $routes-Dispatch weiter unten, in dem diese Sperre früher allein stand).
$allowedDuringPwChange = ['check', 'logout', 'change_password', 'features'];
if (!empty($_SESSION['authenticated']) && !in_array($action, $allowedDuringPwChange, true)) {
    $stmt = $db->prepare("SELECT mustChangePassword FROM users WHERE username = ?");
    $stmt->execute([$_SESSION['username'] ?? '']);
    $mustChange = (int)$stmt->fetchColumn() === 1;
    // Offenes Statement blockiert sonst WAL-Checkpoint/VACUUM im Handler.
    unset($stmt);
    if ($mustChange) {
        jsonOut(['error' => 'Bitte zuerst das Passwort ändern.', 'mustChangePassword' => true], 403);
    }
}

if ($action === 'module') {
    if (!$moduleLoader) jsonOut(['error' => 'Modul-System nicht verfügbar.'], 500);
    $modName = $_GET['module'] ?? ($body['module'] ?? '');
    $sub     = $_GET['sub']    ?? ($body['sub']    ?? ($body['action'] ?? ''));
    if ($modName === '' || $sub === '') {
        jsonOut(['error' => "Parameter 'module' und 'sub' erforderlich."], 400);
    }
    $moduleLoader->dispatch($modName, $sub, $body);
    exit;
}

// ── Dispatch ─────────────────────────────────────────────────
// Routen je Fachgruppe in src/Api/Routen/, zentrale Zugriffsprüfung im Dispatcher (AP-07).
\App\Api\Dispatcher::ausfuehren($db, is_string($action) ? $action : '', is_array($body) ? $body : []);
