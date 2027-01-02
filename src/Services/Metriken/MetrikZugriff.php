<?php

declare(strict_types=1);

namespace App\Services\Metriken;

/**
 * AP-16: Zugang zum Metrik-Endpunkt. Unabhängig von der Anmeldung: nur mit Bearer-Token aus `BK_METRICS_TOKEN`
 * (mindestens 32 Zeichen). Ohne Token ist der Export abgeschaltet und es werden auch keine Zähler erfasst.
 */
final class MetrikZugriff
{
    public const MIN_LAENGE = 32;

    public static function token(): string
    {
        $wert = getenv('BK_METRICS_TOKEN');
        $wert = is_string($wert) ? trim($wert) : '';
        return strlen($wert) >= self::MIN_LAENGE ? $wert : '';
    }

    public static function aktiv(): bool
    {
        return self::token() !== '';
    }

    /** @param array<string,mixed> $server */
    public static function erlaubt(array $server): bool
    {
        $token = self::token();
        $kopf = (string)($server['HTTP_AUTHORIZATION'] ?? $server['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        if ($token === '' || !preg_match('/^Bearer\s+(\S+)$/Di', $kopf, $m)) {
            return false;
        }
        return hash_equals($token, $m[1]);
    }
}
