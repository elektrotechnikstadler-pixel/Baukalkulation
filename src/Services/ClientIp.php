<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Ermittelt die Client-IP. Kopfzeilen (CF-Connecting-IP, X-Forwarded-For) zählen nur, wenn die
 * Anfrage direkt von einem vertrauenswürdigen Proxy kommt (BK_TRUSTED_PROXIES, Komma-Liste mit
 * IPs oder CIDR-Netzen). Ohne Konfiguration gilt ausschließlich REMOTE_ADDR.
 */
final class ClientIp
{
    /** @return list<string> */
    public static function vertrauenswuerdigeProxys(): array
    {
        $roh = (string)(getenv('BK_TRUSTED_PROXIES') ?: '');
        return array_values(array_filter(array_map('trim', explode(',', $roh)), fn(string $e): bool => $e !== ''));
    }

    /**
     * @param array<string,mixed> $server
     * @param list<string>        $proxys
     */
    public static function ermitteln(array $server, ?array $proxys = null): string
    {
        $proxys ??= self::vertrauenswuerdigeProxys();
        $remote = self::gueltig((string)($server['REMOTE_ADDR'] ?? ''));
        if ($remote === null) {
            return 'unknown';
        }
        if (!self::vertraut($remote, $proxys)) {
            return $remote;
        }

        $cf = self::gueltig((string)($server['HTTP_CF_CONNECTING_IP'] ?? ''));
        if ($cf !== null) {
            return $cf;
        }

        // Von rechts: der erste Eintrag, der nicht selbst ein vertrauenswürdiger Proxy ist.
        $kette = array_reverse(explode(',', (string)($server['HTTP_X_FORWARDED_FOR'] ?? '')));
        foreach ($kette as $eintrag) {
            $ip = self::gueltig(trim($eintrag));
            if ($ip === null) {
                break;
            }
            if (!self::vertraut($ip, $proxys)) {
                return $ip;
            }
        }
        return $remote;
    }

    /** @param list<string> $proxys */
    public static function vertraut(string $ip, array $proxys): bool
    {
        foreach ($proxys as $netz) {
            if (self::imNetz($ip, $netz)) {
                return true;
            }
        }
        return false;
    }

    public static function imNetz(string $ip, string $netz): bool
    {
        [$basis, $praefix] = array_pad(explode('/', $netz, 2), 2, null);
        // inet_pton warnt bei ungültiger Eingabe (globaler Error-Handler wirft) – daher vorher prüfen.
        if (filter_var($ip, FILTER_VALIDATE_IP) === false || filter_var($basis, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $ipBin    = (string)inet_pton($ip);
        $basisBin = (string)inet_pton((string)$basis);
        if (strlen($ipBin) !== strlen($basisBin)) {
            return false;
        }
        $bits = strlen($ipBin) * 8;
        if ($praefix === null) {
            $laenge = $bits;
        } elseif (ctype_digit($praefix) && (int)$praefix <= $bits) {
            $laenge = (int)$praefix;
        } else {
            return false;
        }
        $ganz = intdiv($laenge, 8);
        if (substr($ipBin, 0, $ganz) !== substr($basisBin, 0, $ganz)) {
            return false;
        }
        $rest = $laenge % 8;
        if ($rest === 0) {
            return true;
        }
        $maske = (0xFF << (8 - $rest)) & 0xFF;
        return (ord($ipBin[$ganz]) & $maske) === (ord($basisBin[$ganz]) & $maske);
    }

    private static function gueltig(string $ip): ?string
    {
        if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return null;
        }
        return $ip;
    }
}
