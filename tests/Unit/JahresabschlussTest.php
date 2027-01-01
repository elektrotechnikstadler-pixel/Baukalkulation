<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Zeiterfassung\Jahresabschluss;
use PHPUnit\Framework\TestCase;

final class JahresabschlussTest extends TestCase
{
    private const ZEILE = [
        'entryId' => 7, 'datum' => '2025-03-04', 'typ' => 'arbeit', 'baustelleId' => 12, 'stunden' => 8.0,
        'bemerkung' => 'Verteilung', 'von' => '07:00', 'bis' => '15:30', 'pause' => 0.5, 'stundenKatId' => null,
        'clientUuid' => 'u-1', 'tagesanteil' => 1.0,
    ];

    public function testSperreGiltBisEinschliesslichAbschlussjahr(): void
    {
        self::assertTrue(Jahresabschluss::imAbgeschlossenenJahr('2025-12-31', 2025));
        self::assertTrue(Jahresabschluss::imAbgeschlossenenJahr('2019-01-01', 2025));
        self::assertFalse(Jahresabschluss::imAbgeschlossenenJahr('2026-01-01', 2025));
        self::assertFalse(Jahresabschluss::imAbgeschlossenenJahr('2020-05-05', 0), 'ohne Abschluss ist nichts gesperrt');
        self::assertFalse(Jahresabschluss::imAbgeschlossenenJahr('', 2025), 'ungültiges Datum sperrt nicht');
    }

    public function testClientFormatOhneWertaenderungGiltAlsUnveraendert(): void
    {
        $e = Jahresabschluss::eintragAusZeile(self::ZEILE);
        self::assertTrue(Jahresabschluss::unveraendert(self::ZEILE, $e));

        $e['baustelleId'] = '12';
        $e['bemerkung'] = ' Verteilung ';
        $e['stunden'] = 8.004;
        self::assertTrue(Jahresabschluss::unveraendert(self::ZEILE, $e), 'Typ-, Leerzeichen- und Rundungsunterschiede');
    }

    public function testInhaltlicheAenderungWirdErkannt(): void
    {
        $e = Jahresabschluss::eintragAusZeile(self::ZEILE);
        foreach (['datum' => '2025-03-05', 'baustelleId' => 13, 'stunden' => 7.5, 'pause' => 1.0, 'bis' => '16:00'] as $feld => $wert) {
            self::assertFalse(Jahresabschluss::unveraendert(self::ZEILE, [$feld => $wert] + $e), $feld);
        }
    }

    public function testGutschriftVonUrlaubWirdNichtVerglichenHalberTagAber(): void
    {
        $zeile = ['typ' => 'urlaub', 'baustelleId' => null, 'von' => null, 'bis' => null, 'pause' => 0, 'stunden' => 8.0, 'tagesanteil' => 1.0] + self::ZEILE;
        $e = Jahresabschluss::eintragAusZeile($zeile);

        self::assertTrue(Jahresabschluss::unveraendert($zeile, ['stunden' => 7.0] + $e), 'Soll-Gutschrift darf abweichen');
        self::assertFalse(Jahresabschluss::unveraendert($zeile, ['tagesanteil' => 0.5] + $e), 'halber statt ganzer Tag');
    }
}
