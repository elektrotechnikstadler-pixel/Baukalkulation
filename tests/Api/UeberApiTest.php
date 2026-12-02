<?php

declare(strict_types=1);

namespace Tests\Api;

/** „Über“-Dialog: Version, Copyright und generierte Lizenzliste (Endpunkt `ueber`). */
final class UeberApiTest extends ApiTestCase
{
    public function testUeberLiefertVersionCopyrightUndKomponentenOhneDevPakete(): void
    {
        $this->assertContains($this->server->client()->get('ueber')->status, [401, 403]);

        $this->setupAdmin();
        $normal = $this->createActiveUser('normal-ueber', 'Normal-Ueber-1', 'normal');
        $j = $this->assertOk($normal->get('ueber'));

        $this->assertSame(trim((string) file_get_contents(dirname(__DIR__, 2) . '/VERSION')), $j['version']);
        $this->assertStringContainsString('Elektrotechnik Stadler', $j['copyright']);
        $this->assertNotSame('', $j['lizenz']);

        $namen = array_column($j['komponenten'], 'lizenz', 'name');
        $this->assertSame('LGPL-2.1', $namen['dompdf/dompdf'] ?? null);
        $this->assertArrayHasKey('PDF.js', $namen);
        $this->assertArrayNotHasKey('phpunit/phpunit', $namen, 'Entwicklungspakete gehören nicht in die Liste');
    }
}
