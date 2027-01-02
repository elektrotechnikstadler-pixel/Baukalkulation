<?php

declare(strict_types=1);

namespace Tests\Api;

/** AP-23: `config:check` läuft mit der Testumgebung, meldet Testschalter als Warnung und gibt nie Werte aus. */
final class ConfigCheckTest extends ApiTestCase
{
    public function testConfigCheckMeldetTestschalterOhneWerte(): void
    {
        [$code, $out] = $this->server->runCli('bin/console', ['config:check', '--json']);
        $daten = json_decode($out, true);
        $this->assertIsArray($daten, $out);

        $fehler = array_values(array_filter($daten['befunde'], static fn(array $b): bool => $b['stufe'] === 'fehler'));
        $this->assertSame($fehler === [] ? 0 : 1, $code, $out);
        $this->assertSame($fehler === [], $daten['ok']);
        if (extension_loaded('sodium') && extension_loaded('mbstring')) {
            $this->assertSame([], $fehler, $out);
        }

        $variablen = array_column($daten['befunde'], 'variable');
        $this->assertContains('BK_HINTERGRUND_TESTAUFGABEN', $variablen);
        $this->assertStringNotContainsString(\Tests\Support\TestServer::METRIK_TOKEN, $out);
    }
}
