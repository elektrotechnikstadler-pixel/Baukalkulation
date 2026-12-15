<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Feiertage;
use App\Services\IstSollPruefung;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class IstSollPruefungTest extends TestCase
{
    /** @return array<string,array{0:array<string,mixed>}> */
    public static function faelle(): array
    {
        $json = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/sollzeit/istsoll.json'), true);
        $out = [];
        foreach ($json['faelle'] as $fall) {
            $out[$fall['name']] = [$fall];
        }
        return $out;
    }

    /** @param array<string,mixed> $fall */
    #[DataProvider('faelle')]
    public function testGemeinsameFaelle(array $fall): void
    {
        $feiertage = Feiertage::fuerJahr((int) substr($fall['von'], 0, 4)) + Feiertage::fuerJahr((int) substr($fall['bis'], 0, 4));

        $r = IstSollPruefung::zeitraum($fall['mitarbeiter'], $fall['entries'], $fall['von'], $fall['bis'], $feiertage);

        $e = $fall['expected'];
        self::assertEqualsWithDelta($e['soll'], $r['soll'], 0.001);
        self::assertEqualsWithDelta($e['ist'], $r['ist'], 0.001);
        self::assertEqualsWithDelta($e['diff'], $r['diff'], 0.001);
        self::assertSame($e['fehlend'], $r['fehlend']);
        self::assertCount(count($e['abweichung']), $r['abweichung']);
        foreach ($e['abweichung'] as $i => $a) {
            self::assertSame($a['datum'], $r['abweichung'][$i]['datum']);
            self::assertEqualsWithDelta($a['diff'], $r['abweichung'][$i]['diff'], 0.001);
            self::assertEqualsWithDelta($a['ist'], $r['abweichung'][$i]['ist'], 0.001);
        }
    }

    public function testBetrieblicherFeiertagZaehltAlsGebucht(): void
    {
        $user = ['sollstundenTag' => 8, 'arbeitstage' => '1,2,3,4,5'];
        $feiertage = Feiertage::fuerJahr(2025, [['datum' => '2025-03-04', 'name' => 'Betriebsausflug']]);

        $r = IstSollPruefung::zeitraum($user, [], '2025-03-04', '2025-03-04', $feiertage);

        self::assertSame([], $r['fehlend']);
        self::assertEqualsWithDelta(0.0, $r['diff'], 0.001);
    }

    public function testCustomTypIstGleichSollErgibtKeineAbweichung(): void
    {
        $user = ['sollstundenTag' => 8, 'arbeitstage' => '1,2,3,4,5'];
        $custom = [['value' => 'schulung', 'isArbeit' => true, 'istGleichSoll' => true]];

        $r = IstSollPruefung::zeitraum($user, [['datum' => '2025-03-04', 'typ' => 'schulung', 'stunden' => 0]], '2025-03-04', '2025-03-04', [], $custom);

        self::assertSame([], $r['abweichung']);
        self::assertEqualsWithDelta(8.0, $r['ist'], 0.001);
    }
}
