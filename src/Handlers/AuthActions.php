<?php
namespace App\Handlers;

use App\Auth;
use App\Core\ModuleLoader;
use App\Services\AuditService;
use App\Services\ClientIp;
use App\Services\Jobs\Watchdog;
use App\Services\LicenseService;
use App\Services\CsrfSchutz;
use App\Services\LoginSchutz;
use App\Services\Metriken\MetrikErfassung;

class AuthActions
{
    /** bcrypt-Hash eines Zufallswerts – nur für gleiche Laufzeit bei unbekannten Namen. */
    private const DUMMY_HASH = '$2y$10$91VPI3.0Sd2iX/TitFGX6.wGIXx4PQAubJIXw6NqTfrcWvZdzYHGG'; // nosemgrep: generic.secrets.security.detected-bcrypt-hash.detected-bcrypt-hash

    public function __construct(private \PDO $db, private array $body) {}

    private static function dauerText(int $sekunden): string
    {
        $min = (int)ceil($sekunden / 60);
        return $min <= 1 ? '1 Minute' : $min . ' Minuten';
    }

    private static function sperrText(int $restSekunden): string
    {
        return 'Zu viele fehlgeschlagene Anmeldeversuche. Bitte in ' . self::dauerText(max(1, $restSekunden))
            . ' erneut versuchen oder an den Administrator wenden.';
    }

    /** check – Session-Status + Benutzerinfo + Settings */
    public function check(): void
    {
        $perms    = [];
        $role     = null;
        $visibility = 'all';
        $kuerzel  = null;
        $isSubunternehmer = false;
        $dienstleisterId  = null;
        $stundenKategorie = '';
        $mustChange = false;
        $loggedIn   = !empty($_SESSION['authenticated']);

        if ($loggedIn) {
            $user = $this->db->prepare("SELECT * FROM users WHERE username = ?");
            $user->execute([$_SESSION['username']]);
            $u = $user->fetch();
            if ($u) {
                $role = $u['role'] ?? 'normal';
                $_SESSION['role'] = $role;
                $vb = $u['visibleBaustellen'] ?? 'all';
                $visibility = ($vb === 'all') ? 'all' : (json_decode($vb, true) ?? 'all');
                // Sichtbarkeit auf Ober-/Unterprojekte ausdehnen, damit
                // Berechtigungen, die für das Oberprojekt gelten, auch
                // für dessen Unterprojekte gelten (und umgekehrt für die
                // Navigation).
                if (is_array($visibility)) {
                    $visibility = Auth::expandVisibleBaustellenIds($this->db, $visibility);
                }
                $kuerzel          = $u['kuerzel'] ?? null;
                $isSubunternehmer = (bool)($u['isSubunternehmer'] ?? 0);
                $dienstleisterId  = $u['dienstleisterId'] ? (int)$u['dienstleisterId'] : null;
                $stundenKategorie = $u['stundenKategorie'] ?? '';
                $mustChange       = (bool)($u['mustChangePassword'] ?? 0);
            }
            $perms = Auth::getCurrentUserPerms($this->db);
            // Per-user mobileLightOnly übersteuert Rollen-Berechtigung
            if ($u && !empty($u['mobileLightOnly'])) {
                $perms['mobileLightOnly'] = true;
            }
        }

        $userCount = (int)$this->db->query("SELECT COUNT(*) FROM users")->fetchColumn();

        $license = LicenseService::getPublicInfo();
        if (!$loggedIn) {
            $license['customer'] = null;
            $license['expires']  = null;
        }

        // Healthcheck-Watchdog (T3, R8, AP-20261012-datensicherung-nas): erkennt einen
        // stehenden Planer auch ohne Admin-Aufruf. Komplett fehlertolerant und gedrosselt –
        // die Antwort von check() bleibt in jedem Fall unverändert (E-013, E-088).
        try {
            Watchdog::vielleichtPruefen($this->db, new \DateTimeImmutable());
        } catch (\Throwable $e) {
            error_log('[AuthActions] Watchdog fehlgeschlagen: ' . $e->getMessage());
        }

        jsonOut([
            'loggedIn'           => $loggedIn,
            'version'            => APP_VERSION,
            'username'           => $_SESSION['username'] ?? null,
            'role'               => $role,
            'kuerzel'            => $kuerzel,
            'permissions'        => $perms,
            'visibility'         => $visibility,
            'needSetup'          => $userCount === 0,
            'mustChangePassword' => $mustChange,
            'isSubunternehmer'   => $isSubunternehmer,
            'dienstleisterId'    => $dienstleisterId,
            'stundenKategorie'   => $stundenKategorie,
            'settings'           => $loggedIn ? Auth::publicSettings(Auth::loadSettings($this->db)) : new \stdClass(),
            'modules'            => $loggedIn
                                        ? (new ModuleLoader($this->db))->listForFrontend()
                                        : [],
            'license'            => $license,
        ]);
    }

    /** setup – Erstbenutzer anlegen */
    public function setup(): void
    {
        Auth::requirePost();
        $cnt = (int)$this->db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        if ($cnt > 0) jsonOut(['error' => 'Setup bereits abgeschlossen. Loggen Sie sich ein.'], 403);

        $username = trim($this->body['username'] ?? '');
        $password = $this->body['password'] ?? '';
        if (mb_strlen($username) < 3) jsonOut(['error' => 'Benutzername mindestens 3 Zeichen.'], 400);
        if (mb_strlen($password) < 6) jsonOut(['error' => 'Passwort mindestens 6 Zeichen.'], 400);

        $this->db->prepare(
            "INSERT INTO users (username, password, role, visibleBaustellen) VALUES (?, ?, 'admin', 'all')"
        )->execute([$username, password_hash($password, PASSWORD_BCRYPT)]);

        AuditService::log('setup', 'Erstbenutzer erstellt: ' . $username);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['authenticated'] = true;
        $_SESSION['username']      = $username;
        $_SESSION['role']          = 'admin';
        $_SESSION['_login_time']   = time();
        CsrfSchutz::cookieSetzen(CsrfSchutz::erneuern(), CsrfSchutz::istHttps($_SERVER));
        jsonOut(['ok' => true]);
    }

    /** login */
    public function login(): void
    {
        Auth::requirePost();
        $username = trim($this->body['username'] ?? '');
        $password = $this->body['password'] ?? '';

        // AP-01: IP- und Kontolimit getrennt (LoginSchutz), Client-IP hinter vertrauenswürdigen Proxys (ClientIp).
        $ip     = ClientIp::ermitteln($_SERVER);
        $now    = time();
        $name   = mb_substr($username, 0, 190);
        $schutz = LoginSchutz::ausUmgebung($this->db);
        $schutz->aufraeumen($now);

        if ($schutz->ipGesperrt($ip, $now)) {
            MetrikErfassung::anmeldung('ip_begrenzt');
            jsonOut(['error' => 'Zu viele Anmeldeversuche. Bitte ' . self::dauerText($schutz->ipFenster) . ' warten.'], 429);
        }
        // Während der Sperrfrist wird das Passwort nicht geprüft und nichts gezählt – gleiche Antwort
        // für bekannte und unbekannte Namen.
        $bis = $schutz->kontoGesperrtBis($name, $now);
        if ($bis !== null) {
            MetrikErfassung::anmeldung('konto_gesperrt');
            jsonOut(['error' => self::sperrText($bis - $now)], 429);
        }

        $stmt = $this->db->prepare("SELECT * FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $u = $stmt->fetch();

        // Unbekannter Name: trotzdem einen Hash prüfen, damit die Laufzeit nichts verrät.
        $passwortOk = password_verify($password, $u ? (string)$u['password'] : self::DUMMY_HASH) && $u !== false;

        if ($passwortOk) {
            // Altsperre (isLocked aus Vorversion) nur nach richtigem Passwort melden.
            if (!empty($u['isLocked'])) {
                MetrikErfassung::anmeldung('konto_gesperrt');
                AuditService::log('login_blocked', 'Konto gesperrt, Username=' . $username . ', IP=' . $ip);
                jsonOut(['error' => 'Ihr Konto ist gesperrt. Bitte wenden Sie sich an den Systemadministrator.', 'locked' => true], 403);
            }
            $schutz->zuruecksetzen($name);
            $this->db->prepare("UPDATE users SET failedLoginAttempts = 0, lastLoginAt = ? WHERE username = ?")
                     ->execute([time(), $username]);

            session_regenerate_id(true);
            $_SESSION['authenticated'] = true;
            $_SESSION['username']      = $username;
            $_SESSION['role']          = $u['role'] ?? 'normal';
            $_SESSION['kuerzel']       = $u['kuerzel'] ?? '';
            $_SESSION['_last_activity'] = time();
            // K2: Login-Zeitstempel für Session-Invalidierungs-Check
            $_SESSION['_login_time']   = time();
            CsrfSchutz::cookieSetzen(CsrfSchutz::erneuern(), CsrfSchutz::istHttps($_SERVER));
            MetrikErfassung::anmeldung('erfolg');
            AuditService::log('login', 'Erfolgreich, IP=' . $ip);
            $resp = ['ok' => true];
            if (!empty($u['mustChangePassword'])) $resp['mustChangePassword'] = true;
            jsonOut($resp);
        }

        $stand = $schutz->fehlversuch($ip, $name, $now);
        MetrikErfassung::anmeldung('fehlschlag');
        if ($stand['kontoGesperrtBis'] !== null) {
            MetrikErfassung::anmeldung('sperre_ausgeloest');
        }
        if ($u) {
            $this->db->prepare("UPDATE users SET failedLoginAttempts = failedLoginAttempts + 1 WHERE username = ?")
                     ->execute([$username]);
        }
        if ($stand['kontoGesperrtBis'] !== null) {
            AuditService::log('account_locked', 'Username=' . $name . ' nach ' . $schutz->kontoMax . ' Fehlversuchen vorübergehend gesperrt bis '
                . date('Y-m-d H:i:s', $stand['kontoGesperrtBis']) . ($u ? '' : ' (unbekannter Name)') . ', IP=' . $ip);
        }
        if ($stand['ipGesperrt']) {
            AuditService::log('login_ip_limit', 'IP=' . $ip . ' nach ' . $schutz->ipMax . ' Fehlversuchen in ' . $schutz->ipFenster . ' s begrenzt');
        }

        jsonOut(['error' => 'Ungültiger Benutzername oder Passwort.'], 401);
    }

    /** logout */
    public function logout(): void
    {
        // AP-02: nur per POST (mit CSRF-Token) – fremde Seiten sollen niemanden abmelden können.
        Auth::requirePost();
        CsrfSchutz::cookieSetzen('', CsrfSchutz::istHttps($_SERVER));
        session_unset();
        session_destroy();
        jsonOut(['ok' => true]);
    }

    /** change_password */
    public function changePassword(): void
    {
        Auth::requireAuth();
        Auth::requirePost();
        $oldPw = $this->body['old'] ?? '';
        $newPw = $this->body['new'] ?? '';
        if (mb_strlen($newPw) < 6) jsonOut(['error' => 'Neues Passwort mindestens 6 Zeichen.'], 400);

        $stmt = $this->db->prepare("SELECT password, username FROM users WHERE username = ?");
        $stmt->execute([$_SESSION['username']]);
        $u = $stmt->fetch();
        if (!$u) jsonOut(['error' => 'Benutzer nicht gefunden.'], 404);
        if (!password_verify($oldPw, $u['password'])) {
            jsonOut(['error' => 'Aktuelles Passwort falsch.'], 401);
        }

        $this->db->prepare("UPDATE users SET password = ?, mustChangePassword = 0 WHERE username = ?")
                  ->execute([password_hash($newPw, PASSWORD_BCRYPT), $_SESSION['username']]);
        AuditService::log('password_change', 'Benutzer=' . $_SESSION['username']);
        jsonOut(['ok' => true]);
    }
}
