<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ProjektPositionen;
use PHPUnit\Framework\TestCase;

/** Parität PHP ↔ JS (public/kalkulation-summen.js) über die gemeinsame Fallliste – AP-20261119 B3, E-036. */
final class KalkulationParityTest extends TestCase
{
    public function testMaterialpositionAusGemeinsamerFallliste(): void
    {
        foreach ($this->fallliste()['matPosition'] as $fall) {
            $ga = (float) $fall['globalAufschlag'];
            self::assertSame(
                $this->gerundet($fall['expected']),
                $this->gerundet(ProjektPositionen::materialPosition($fall['position'], $ga)),
                $fall['name'],
            );
            self::assertSame(
                round((float) $fall['expected']['vk'], 2),
                round(ProjektPositionen::materialVk($fall['position'], $ga), 2),
                $fall['name'],
            );
        }
    }

    public function testProjektsummenAusGemeinsamerFallliste(): void
    {
        foreach ($this->fallliste()['projektSummen'] as $fall) {
            self::assertSame(
                $this->gerundet($fall['expected']),
                $this->gerundet(ProjektPositionen::summen($fall['projekt'])),
                $fall['name'],
            );
        }
    }

    public function testUnproduktiveArbeitszeitFehltInAbrechenbarenPositionen(): void
    {
        $positionen = ProjektPositionen::aus([
            'materialAufschlagGlobal' => 10,
            'material' => [['id' => 1, 'ek' => 100, 'anzahl' => 1, 'aufschlag' => 20, 'ohneGlobalAufschlag' => true]],
            'arbeitszeit' => [
                ['id' => 1, 'beschreibung' => 'Montage', 'stunden' => 8, 'stundenpreis' => 60],
                ['id' => 2, 'beschreibung' => 'Nacharbeit', 'stunden' => 2, 'stundenpreis' => 60, 'unproduktiv' => true],
            ],
        ], []);

        $az = array_values(array_filter($positionen, static fn($p) => $p['art'] === 'arbeitszeit'));
        self::assertSame(['1'], array_column($az, 'id'));
        $mat = array_values(array_filter($positionen, static fn($p) => $p['art'] === 'material'));
        self::assertSame(120.0, round($mat[0]['ep'], 2));
    }

    /** @param array<string,mixed> $werte @return array<string,float> */
    private function gerundet(array $werte): array
    {
        $out = [];
        ksort($werte);
        foreach ($werte as $k => $v) {
            $out[$k] = round((float) $v, 2) + 0.0;
            if ($out[$k] == 0.0) {
                $out[$k] = 0.0;
            }
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private function fallliste(): array
    {
        $json = json_decode(
            (string) file_get_contents(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'kalkulation' . DIRECTORY_SEPARATOR . 'faelle.json'),
            true,
        );
        self::assertIsArray($json);
        return $json;
    }
}
