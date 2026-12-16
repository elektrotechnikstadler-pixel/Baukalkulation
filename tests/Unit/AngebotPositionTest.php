<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Lexoffice\LexofficeBeleg;
use App\Services\ProjektPositionen;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/modules/lexoffice/backend/LexofficeBeleg.php';

/** Angebote im Projekt: gleiche Kalkulation wie public/angebot-kalkulation.js (Fallliste tests/fixtures/angebot/faelle.json). */
final class AngebotPositionTest extends TestCase
{
    /** @return iterable<string, array{array<string,mixed>, array<string,float>}> */
    public static function faelle(): iterable
    {
        $liste = json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/angebot/faelle.json'), true, 512, JSON_THROW_ON_ERROR);
        foreach ($liste['positionen'] as $f) {
            yield $f['name'] => [$f['p'], $f['soll']];
        }
    }

    #[DataProvider('faelle')]
    public function testKalkulationWieImBrowser(array $p, array $soll): void
    {
        $ist = ProjektPositionen::angebotPosition($p);
        foreach ($soll as $k => $wert) {
            $this->assertEqualsWithDelta((float) $wert, $ist[$k], 0.00001, $k);
        }
    }

    public function testLexwareBelegEinAbschnittMitTextzeilenUndLangtext(): void
    {
        $angebot = ['positionen' => [
            ['id' => 1, 'typ' => 'titel', 'bezeichnung' => 'Küche', 'langtext' => 'EG'],
            ['id' => 2, 'bezeichnung' => 'Steckdose', 'langtext' => 'inkl. Montage', 'menge' => 4, 'einheit' => 'Stk', 'ek' => 5, 'aufschlag' => 30, 'lohnStd' => 0.5, 'stundensatz' => 60],
            ['id' => 3, 'bezeichnung' => '', 'menge' => 0, 'ek' => 9],
        ]];
        $auswahl = LexofficeBeleg::auswahl(['belegart' => 'angebot', 'ueberschriften' => false, 'nurOffene' => false]);
        $beleg = LexofficeBeleg::bilden(ProjektPositionen::ausAngebot($angebot), $auswahl, ['kleinunternehmer' => false, 'steuersatz' => 19.0]);

        $this->assertSame(['type' => 'text', 'name' => 'Küche', 'description' => 'EG'], $beleg['lineItems'][0]);
        $this->assertSame('custom', $beleg['lineItems'][1]['type']);
        $this->assertSame('Steckdose', $beleg['lineItems'][1]['name']);
        $this->assertSame('inkl. Montage', $beleg['lineItems'][1]['description']);
        $this->assertSame(4.0, $beleg['lineItems'][1]['quantity']);
        $this->assertSame(36.5, $beleg['lineItems'][1]['unitPrice']['netAmount']);
        $this->assertCount(2, $beleg['lineItems'], 'Menge 0 entfällt');
        $this->assertSame(['netto' => 146.0, 'steuer' => 27.74, 'brutto' => 173.74], $beleg['summen']);
    }
}
