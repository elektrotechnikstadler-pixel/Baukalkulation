<?php

declare(strict_types=1);

namespace App\Services;

/**
 * AP-05: Einheitliches Fehlermodell der API.
 *
 * Fehlerform: `{"error": "<lesbare Meldung>", "requestId": "<id>", …optionale Felder wie fehlerCode}` mit passendem
 * HTTP-Status (jsonOut() ergänzt requestId). Interne Details (SQL, Pfade, Stacktraces, PHP-Fehler) gehen nur ins
 * Fehlerlog – mit Request-ID –, nie an den Client.
 */
final class Fehlerausgabe
{
    /** Technische Ausnahmen: deren Text ist nie für Anwender bestimmt. */
    public static function istIntern(\Throwable $e): bool
    {
        return $e instanceof \PDOException
            || $e instanceof \Error
            || $e instanceof \ErrorException
            || $e instanceof \JsonException;
    }

    /**
     * Meldung für die Antwort: fachliche Meldungen (z. B. RuntimeException mit deutschem Text) bleiben lesbar,
     * Pfade werden entfernt; technische Ausnahmen werden durch $ersatz + Fehler-ID ersetzt. Loggt immer.
     */
    public static function oeffentlich(\Throwable $e, string $ersatz): string
    {
        self::protokollieren($e, RequestKontext::aktion() ?: 'api');
        if (self::istIntern($e)) {
            $id = RequestKontext::id();
            return $ersatz . ($id !== '' ? " (Fehler-ID {$id})" : '');
        }
        return self::bereinigen($e->getMessage());
    }

    /** Entfernt absolute Pfade (Installations-, Daten-, Temp-Verzeichnis, *.php-Dateien) aus einer Meldung. */
    public static function bereinigen(string $meldung): string
    {
        $wurzeln = array_filter([
            defined('DATA_DIR') ? rtrim((string)constant('DATA_DIR'), '/\\') : '',
            defined('APP_ROOT') ? rtrim((string)constant('APP_ROOT'), '/\\') : '',
            rtrim(sys_get_temp_dir(), '/\\'),
        ]);
        foreach ($wurzeln as $w) {
            $meldung = str_replace([$w . '/', $w . '\\', $w], '…/', $meldung);
        }
        return (string)preg_replace('~(?:[A-Za-z]:)?(?:[/\\\\][\w.\-]+)+\.php(?::\d+)?~u', '…', $meldung);
    }

    public static function protokollieren(\Throwable $e, string $quelle): void
    {
        $id = RequestKontext::id();
        error_log(sprintf(
            '[%s]%s %s: %s in %s:%d',
            $quelle,
            $id !== '' ? "[req {$id}]" : '',
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
        ));
    }

    /** Globaler Exception-Handler für api.php/din1090_api.php (auch Module). */
    public static function behandeln(\Throwable $e, string $quelle): never
    {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
        }
        $antwort = ['error' => 'Interner Serverfehler. Bitte Administrator kontaktieren.'];
        $status = 500;
        // AP-04: abgelehnte Uploads sind Anwenderfehler mit lesbarer Meldung.
        if ($e instanceof UploadFehler) {
            $status = $e->status;
            $antwort = ['error' => $e->getMessage()];
        } else {
            self::protokollieren($e, $quelle);
        }
        if (RequestKontext::id() !== '') {
            $antwort['requestId'] = RequestKontext::id();
        }
        http_response_code($status);
        echo json_encode($antwort, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
