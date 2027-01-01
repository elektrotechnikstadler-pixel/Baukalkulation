<?php

declare(strict_types=1);

namespace App\Services;

/**
 * AP-05: Sicherheits-Header der PHP-Endpunkte an einer Stelle – greifen auch ohne Apache/.htaccess
 * (nginx, `php -S`). Die CSP für JSON setzt jsonOut(); HTML/Downloads der Handler behalten die CSP
 * aus .htaccess (OCI-Startformular, PDF-Anzeige).
 */
final class SicherheitsHeader
{
    public const PERMISSIONS_POLICY = 'camera=(), microphone=(), geolocation=(), payment=()';

    public static function senden(bool $https): void
    {
        if (headers_sent()) {
            return;
        }
        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: same-origin');
        header('X-Permitted-Cross-Domain-Policies: none');
        header('Permissions-Policy: ' . self::PERMISSIONS_POLICY);
        if ($https) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }
}
