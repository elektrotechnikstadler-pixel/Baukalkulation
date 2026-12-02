<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Handlers\UeberActions;
use PHPUnit\Framework\TestCase;

final class UeberLizenzenTest extends TestCase
{
    /** Die fest hinterlegten Browser-Bibliotheken müssen zu den ausgelieferten Dateien passen. */
    public function testJsBibliothekenExistierenUndVersionStimmt(): void
    {
        foreach (UeberActions::JS_BIBLIOTHEKEN as $b) {
            $pfad = dirname(__DIR__, 2) . '/public/' . $b['datei'];
            $this->assertFileExists($pfad, $b['name']);
            if ($b['version'] !== '') {
                $this->assertStringContainsString($b['version'], (string) file_get_contents($pfad), $b['name']);
            }
        }
        $libs = array_map('basename', glob(dirname(__DIR__, 2) . '/public/lib/*.js') ?: []);
        $erfasst = array_map(static fn(array $b): string => basename($b['datei']), UeberActions::JS_BIBLIOTHEKEN);
        $this->assertSame([], array_values(array_diff($libs, $erfasst)), 'Neue Bibliothek in public/lib → in UeberActions::JS_BIBLIOTHEKEN eintragen');
    }

    public function testPhpPaketeFiltertDevUndFehlendeDatei(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'inst');
        file_put_contents($tmp, json_encode([
            'packages' => [
                ['name' => 'b/prod', 'version' => 'v1.2.0', 'license' => ['MIT'], 'source' => ['url' => 'https://github.com/b/prod.git']],
                ['name' => 'a/dev', 'version' => '9.0.0', 'license' => ['BSD-3-Clause']],
            ],
            'dev-package-names' => ['a/dev'],
        ]));
        try {
            $l = UeberActions::phpPakete($tmp);
        } finally {
            unlink($tmp);
        }
        $this->assertCount(1, $l);
        $this->assertSame(['b/prod', '1.2.0', 'MIT', 'https://github.com/b/prod'], [$l[0]['name'], $l[0]['version'], $l[0]['lizenz'], $l[0]['url']]);
        $this->assertSame([], UeberActions::phpPakete('/gibt/es/nicht.json'));
    }
}
