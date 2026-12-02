<?php

declare(strict_types=1);

namespace App\Handlers;

use App\Auth;

/**
 * „Über“: Version, Copyright und Lizenzen der Baukalkulation sowie aller mitgelieferten
 * Fremdkomponenten. Die PHP-Pakete werden aus `vendor/composer/installed.json` erzeugt
 * (ohne Entwicklungspakete), sodass die Liste immer zum ausgelieferten Stand passt.
 */
final class UeberActions
{
    public const COPYRIGHT = '© 2026 Sebastian Stadler – Elektrotechnik Stadler. Alle Rechte vorbehalten.';
    public const LIZENZ    = 'Proprietäre Software. Die Nutzung richtet sich nach der mit dem Rechteinhaber '
        . 'vereinbarten Lizenz.';

    /** Mitgelieferte Browser-Bibliotheken (public/lib); Versionen prüft ein Test gegen die Dateien. */
    public const JS_BIBLIOTHEKEN = [
        ['name' => 'Chart.js', 'version' => '4.4.1', 'lizenz' => 'MIT', 'url' => 'https://www.chartjs.org', 'datei' => 'lib/chart.umd.min.js'],
        ['name' => 'SheetJS (xlsx)', 'version' => '0.18.5', 'lizenz' => 'Apache-2.0', 'url' => 'https://sheetjs.com', 'datei' => 'lib/xlsx.full.min.js'],
        ['name' => 'PDF.js', 'version' => '3.11.174', 'lizenz' => 'Apache-2.0', 'url' => 'https://mozilla.github.io/pdf.js/', 'datei' => 'lib/pdfjs/pdf.min.js'],
        ['name' => 'html2pdf.js (inkl. jsPDF, html2canvas)', 'version' => '', 'lizenz' => 'MIT', 'url' => 'https://github.com/eKoopmans/html2pdf.js', 'datei' => 'lib/html2pdf.bundle.min.js'],
    ];

    /** @param array<string,mixed> $body Einheitliche Handler-Signatur (api.php); hier nicht benötigt. */
    public function __construct(\PDO $db, array $body)
    {
        unset($db, $body);
    }

    /** ueber (GET) */
    public function ueber(): void
    {
        Auth::requireAuth();
        jsonOut([
            'ok'         => true,
            'version'    => defined('APP_VERSION') ? APP_VERSION : '',
            'copyright'  => self::COPYRIGHT,
            'lizenz'     => self::LIZENZ,
            'komponenten' => array_merge(
                self::phpPakete(dirname(__DIR__, 2) . '/vendor/composer/installed.json'),
                array_map(static fn(array $b): array => [
                    'name' => $b['name'], 'version' => $b['version'], 'lizenz' => $b['lizenz'],
                    'url' => $b['url'], 'art' => 'Browser',
                ], self::JS_BIBLIOTHEKEN),
            ),
        ]);
    }

    /**
     * @return list<array{name:string, version:string, lizenz:string, url:string, art:string}>
     */
    public static function phpPakete(string $installedJson): array
    {
        $roh = is_file($installedJson) ? json_decode((string)file_get_contents($installedJson), true) : null;
        if (!is_array($roh)) return [];
        // Composer 2: {packages:[…], dev-package-names:[…]}; Composer 1: Liste
        $pakete = isset($roh['packages']) && is_array($roh['packages']) ? $roh['packages'] : $roh;
        $dev = array_flip(array_map('strval', (array)($roh['dev-package-names'] ?? [])));

        $liste = [];
        foreach ($pakete as $p) {
            if (!is_array($p) || !isset($p['name']) || isset($dev[$p['name']])) continue;
            $url = (string)($p['homepage'] ?? ($p['source']['url'] ?? ''));
            $liste[] = [
                'name'    => (string)$p['name'],
                'version' => ltrim((string)($p['version'] ?? ''), 'v'),
                'lizenz'  => implode(', ', array_map('strval', (array)($p['license'] ?? []))) ?: 'unbekannt',
                'url'     => preg_match('#^https?://#', $url) ? preg_replace('/\.git$/', '', $url) ?? $url : '',
                'art'     => 'Server (PHP)',
            ];
        }
        usort($liste, static fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
        return $liste;
    }
}
