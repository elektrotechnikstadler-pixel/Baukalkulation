<?php

declare(strict_types=1);

namespace App\Services;

/**
 * AP-02: CSRF-Token je Session zusätzlich zur Origin-Prüfung.
 *
 * Das Token liegt in der Session (Synchronizer-Token). Der Browser erhält es über das lesbare Cookie
 * `bk_csrf` und sendet es bei jeder schreibenden Anfrage als Kopfzeile `X-CSRF-Token` zurück
 * (`public/csrf.js`). Geprüft wird gegen die Session, nicht gegen das Cookie – ein untergeschobenes
 * Cookie hilft also nicht. Fremde Seiten können das Cookie nicht lesen und die Kopfzeile nicht setzen.
 */
final class CsrfSchutz
{
    public const COOKIE = 'bk_csrf';
    public const SERVER_KOPF = 'HTTP_X_CSRF_TOKEN';
    public const FEHLER = 'Sicherheitstoken fehlt oder ist abgelaufen – bitte die Seite neu laden.';

    /**
     * Ohne Token: Anmeldung und Ersteinrichtung (es gibt noch keine Session; Origin-Prüfung bleibt) sowie
     * die OCI-Rückgabe, die der Browser des Lieferanten sendet (Einmal-Nonce, Härtung in AP-03).
     */
    public const AUSNAHMEN = ['login', 'setup', 'oci_hook'];

    private const SESSION_SCHLUESSEL = 'csrf_token';
    private const COOKIE_LAUFZEIT = 2592000; // wie das Session-Cookie (30 Tage)

    /** Token der laufenden Session; wird beim ersten Bedarf erzeugt. */
    public static function token(): string
    {
        $t = $_SESSION[self::SESSION_SCHLUESSEL] ?? '';
        if (!is_string($t) || $t === '') {
            $t = self::erneuern();
        }
        return $t;
    }

    /** Neues Token (nach Anmeldung/Ersteinrichtung, zusammen mit session_regenerate_id). */
    public static function erneuern(): string
    {
        $t = bin2hex(random_bytes(32));
        $_SESSION[self::SESSION_SCHLUESSEL] = $t;
        return $t;
    }

    /**
     * @param array<string,mixed> $session
     * @param array<string,mixed> $server
     */
    public static function anfrageErlaubt(string $methode, string $action, array $session, array $server): bool
    {
        if (in_array(strtoupper($methode), ['GET', 'HEAD', 'OPTIONS'], true)
            || in_array($action, self::AUSNAHMEN, true)
            || empty($session['authenticated'])) {
            // Ohne Anmeldung gibt es nichts zu missbrauchen – die Handler verlangen die Anmeldung selbst.
            return true;
        }
        $soll = $session[self::SESSION_SCHLUESSEL] ?? '';
        $ist  = $server[self::SERVER_KOPF] ?? '';
        return is_string($soll) && $soll !== '' && is_string($ist) && hash_equals($soll, $ist);
    }

    /** BK_CSRF_PRUEFUNG=melden: nur protokollieren statt abweisen (Übergang für ältere Clients). */
    public static function nurMelden(): bool
    {
        return strtolower(trim((string)getenv('BK_CSRF_PRUEFUNG'))) === 'melden';
    }

    /**
     * Für api.php/din1090_api.php nach Sessionstart und Inaktivitätsprüfung, vor session_write_close():
     * Token sicherstellen, Cookie bei Bedarf (neu) setzen, schreibende Anfragen ohne gültiges Token abweisen.
     */
    public static function durchsetzen(string $action, bool $https): void
    {
        if (!empty($_SESSION['authenticated'])) {
            $token = self::token();
            if (($_COOKIE[self::COOKIE] ?? '') !== $token) {
                self::cookieSetzen($token, $https);
            }
        }
        $methode = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (self::anfrageErlaubt($methode, $action, $_SESSION ?? [], $_SERVER)) {
            return;
        }
        $hinweis = sprintf('[CSRF] %s ohne gültiges Token: action=%s, Benutzer=%s', $methode, $action, (string)($_SESSION['username'] ?? ''));
        if (self::nurMelden()) {
            error_log($hinweis . ' (nur gemeldet, BK_CSRF_PRUEFUNG=melden)');
            return;
        }
        error_log($hinweis);
        jsonOut(['error' => self::FEHLER, 'csrf' => true], 403);
    }

    public static function cookieSetzen(string $token, bool $https): void
    {
        if (headers_sent()) {
            return;
        }
        // Lesbar für das eigene JavaScript (httponly=false), nie an fremde Seiten (SameSite=Strict).
        setcookie(self::COOKIE, $token, [
            'expires'  => $token === '' ? time() - 3600 : time() + self::COOKIE_LAUFZEIT,
            'path'     => '/',
            'secure'   => $https,
            'httponly' => false,
            'samesite' => 'Strict',
        ]);
        $_COOKIE[self::COOKIE] = $token;
    }

    /** @param array<string,mixed> $server */
    public static function istHttps(array $server): bool
    {
        return (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off')
            || (($server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }
}
