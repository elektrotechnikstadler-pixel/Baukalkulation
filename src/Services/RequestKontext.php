<?php

declare(strict_types=1);

namespace App\Services;

/**
 * AP-05: Kontext der laufenden HTTP-Anfrage – Request-ID, Aktion, Benutzer.
 * Die Request-ID steht in der Antwort (Kopfzeile `X-Request-ID`, bei Fehlern auch im JSON), im PHP-Fehlerlog
 * und im Audit-Log; damit lässt sich eine Fehlermeldung des Nutzers einem Logeintrag zuordnen.
 * CLI/Cron starten keinen Kontext (id() liefert dann '').
 */
final class RequestKontext
{
    private static ?string $id = null;
    private static string $aktion = '';

    /** Übernimmt eine gültige `X-Request-ID` eines vorgeschalteten Proxys, sonst neue zufällige ID. */
    public static function starten(array $server, string $aktion): string
    {
        $vorgabe = (string)($server['HTTP_X_REQUEST_ID'] ?? '');
        self::$id = preg_match('/^[A-Za-z0-9._-]{8,64}$/D', $vorgabe) ? $vorgabe : bin2hex(random_bytes(8));
        self::$aktion = preg_match('/^[a-z0-9_]{1,64}$/D', $aktion) ? $aktion : '';
        if (!headers_sent()) {
            header('X-Request-ID: ' . self::$id);
        }
        return self::$id;
    }

    public static function id(): string
    {
        return self::$id ?? '';
    }

    public static function aktion(): string
    {
        return self::$aktion;
    }

    /** @return array{username:string, role:string} */
    public static function benutzer(): array
    {
        return [
            'username' => (string)($_SESSION['username'] ?? ''),
            'role'     => (string)($_SESSION['role'] ?? ''),
        ];
    }

    /** Nur für Tests. */
    public static function zuruecksetzen(): void
    {
        self::$id = null;
        self::$aktion = '';
    }
}
