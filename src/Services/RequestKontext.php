<?php

declare(strict_types=1);

namespace App\Services;

/**
 * AP-05: Kontext der laufenden HTTP-Anfrage – Request-ID, Aktion, Benutzer.
 * Die Request-ID steht in der Antwort (Kopfzeile `X-Request-ID`, bei Fehlern auch im JSON), im PHP-Fehlerlog
 * und im Audit-Log; damit lässt sich eine Fehlermeldung des Nutzers einem Logeintrag zuordnen.
 * CLI/Cron starten keinen Kontext (id() liefert dann ''); Jobs setzen ihn per fortsetzen()/mit() (AP-17), damit
 * Joblauf, Audit und Log dieselbe ID wie der auslösende Aufruf bzw. Zeitplaner-Lauf tragen.
 */
final class RequestKontext
{
    private static ?string $id = null;
    private static string $aktion = '';

    /** Übernimmt eine gültige `X-Request-ID` eines vorgeschalteten Proxys, sonst neue zufällige ID. */
    public static function starten(array $server, string $aktion): string
    {
        $vorgabe = (string)($server['HTTP_X_REQUEST_ID'] ?? '');
        self::$id = self::gueltig($vorgabe) ? $vorgabe : self::neueId();
        self::$aktion = self::aktionPruefen($aktion);
        if (!headers_sent()) {
            header('X-Request-ID: ' . self::$id);
        }
        return self::$id;
    }

    /**
     * AP-17: Kontext ohne HTTP (Zeitplaner, NAS-Job, Hintergrundprozess) – übernimmt eine gültige ID (z. B. aus dem
     * Auftrag der auslösenden Anfrage), sonst neue ID. Keine Kopfzeile.
     */
    public static function fortsetzen(string $id, string $aktion): string
    {
        self::$id = self::gueltig($id) ? $id : self::neueId();
        self::$aktion = self::aktionPruefen($aktion);
        return self::$id;
    }

    /**
     * AP-17: Führt $fn mit der ID $id aus (z. B. manueller Auftrag innerhalb eines Zeitplaner-Laufs) und stellt danach
     * den vorherigen Kontext wieder her. Leere/ungültige ID: der aktuelle Kontext gilt weiter.
     * @template T
     * @param callable(): T $fn
     * @return T
     */
    public static function mit(string $id, callable $fn): mixed
    {
        if (!self::gueltig($id)) {
            return $fn();
        }
        $vorher = self::$id;
        self::$id = $id;
        try {
            return $fn();
        } finally {
            self::$id = $vorher;
        }
    }

    public static function gueltig(string $id): bool
    {
        return preg_match('/^[A-Za-z0-9._-]{8,64}$/D', $id) === 1;
    }

    private static function neueId(): string
    {
        return bin2hex(random_bytes(8));
    }

    private static function aktionPruefen(string $aktion): string
    {
        return preg_match('/^[a-z0-9_]{1,64}$/D', $aktion) ? $aktion : '';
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
