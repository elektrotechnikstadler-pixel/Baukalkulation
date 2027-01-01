<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * AP-08: PHP-Dateien im Backend bleiben unter GRENZE Zeilen. Bestehende große Dateien dürfen nicht
 * weiter wachsen; neue Fachlogik gehört in einen Service unter src/Services/<Fach>/.
 */
final class KlassenGroesseTest extends TestCase
{
    private const GRENZE = 1000;

    /** Altbestand: Datei => erlaubte Höchstzahl an Zeilen (nur senken, nie erhöhen). */
    private const ALTBESTAND = [
        'src/Handlers/BaustelleActions.php' => 1146,
        'src/Handlers/CatalogActions.php'   => 1204,
        'modules/wissen/backend/Module.php' => 1212,
    ];

    public function testBackendDateienWachsenNichtUeberDieGrenze(): void
    {
        $root = dirname(__DIR__, 2);
        $verstoesse = [];
        foreach (['src', 'modules', 'public'] as $ordner) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $ordner, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $datei) {
                $rel = str_replace('\\', '/', substr($datei->getPathname(), strlen($root) + 1));
                if ($datei->getExtension() !== 'php' || str_contains($rel, '/vendor/')) {
                    continue;
                }
                $zeilen = count(file($datei->getPathname()) ?: []);
                $max = self::ALTBESTAND[$rel] ?? self::GRENZE;
                if ($zeilen > $max) {
                    $verstoesse[] = "$rel: $zeilen Zeilen (erlaubt $max)";
                }
            }
        }
        self::assertSame([], $verstoesse, 'Logik in einen Service unter src/Services/<Fach>/ auslagern (docs/entwicklung.md).');
    }
}
