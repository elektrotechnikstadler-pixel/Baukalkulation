<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Dispatcher;
use App\Services\Metriken\MetrikErfassung;
use App\Services\Metriken\MetrikSpeicher;
use App\Services\Metriken\MetrikZugriff;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MetrikenTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('BK_METRICS_TOKEN');
    }

    /** @return array<string,array{0:string,1:string}> */
    public static function gruppen(): array
    {
        return [
            'login' => ['login', 'auth'],
            'hintergrund' => ['hintergrund_status', 'hintergrund'],
            'modul' => ['module', 'modul'],
            'unbekannt' => ['gibt_es_nicht', 'unbekannt'],
            'ohne Eingabe' => ['', 'unbekannt'],
        ];
    }

    #[DataProvider('gruppen')]
    public function testGruppeEinerAktion(string $aktion, string $erwartet): void
    {
        self::assertSame($erwartet, Dispatcher::gruppe($aktion));
    }

    #[DataProvider('klassen')]
    public function testLaufzeitUndStatusKlassen(float $ms, int $status, string $le, string $klasse): void
    {
        self::assertSame($le, MetrikErfassung::laufzeitKlasse($ms));
        self::assertSame($klasse, MetrikErfassung::statusKlasse($status));
    }

    /** @return array<string,array{0:float,1:int,2:string,3:string}> */
    public static function klassen(): array
    {
        return [
            'schnell' => [3.0, 200, '0.05', '2xx'],
            'grenze' => [50.0, 404, '0.05', '4xx'],
            'mittel' => [260.0, 500, '0.5', '5xx'],
            'sehr langsam' => [20000.0, 302, '+Inf', '3xx'],
            'ungültig' => [1.0, 0, '0.05', 'andere'],
        ];
    }

    public function testTokenMussLangGenugSein(): void
    {
        self::assertFalse(MetrikZugriff::aktiv());
        putenv('BK_METRICS_TOKEN=kurz');
        self::assertFalse(MetrikZugriff::aktiv());
        $token = str_repeat('t', MetrikZugriff::MIN_LAENGE);
        putenv('BK_METRICS_TOKEN=' . $token);
        self::assertTrue(MetrikZugriff::aktiv());
        self::assertTrue(MetrikZugriff::erlaubt(['HTTP_AUTHORIZATION' => 'Bearer ' . $token]));
        self::assertFalse(MetrikZugriff::erlaubt(['HTTP_AUTHORIZATION' => 'Bearer ' . $token . 'x']));
        self::assertFalse(MetrikZugriff::erlaubt(['HTTP_AUTHORIZATION' => 'Basic ' . $token]));
        self::assertFalse(MetrikZugriff::erlaubt([]));
    }

    public function testZaehlerSummierenUndZwischenwertWirdGecacht(): void
    {
        $db = new \PDO('sqlite::memory:', options: [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION, \PDO::ATTR_DEFAULT_FETCH_MODE => \PDO::FETCH_ASSOC]);
        $db->exec('CREATE TABLE metrik_zaehler (schluessel TEXT NOT NULL PRIMARY KEY, name TEXT NOT NULL DEFAULT \'\', labels TEXT NOT NULL DEFAULT \'\', wert INTEGER NOT NULL DEFAULT 0, aktualisiertAm INTEGER NOT NULL DEFAULT 0)');
        $db->exec('CREATE TABLE metrik_zwischenwerte (name TEXT NOT NULL PRIMARY KEY, wert INTEGER NOT NULL DEFAULT 0, gemessenAm INTEGER NOT NULL DEFAULT 0)');
        $speicher = new MetrikSpeicher($db);

        $speicher->erhoehen([['x', ['gruppe' => 'a"b'], 2], ['y', [], 1]], 100);
        $speicher->erhoehen([['x', ['gruppe' => 'a"b'], 3]], 101);

        self::assertSame([
            ['name' => 'x', 'labels' => 'gruppe="a\\"b"', 'wert' => 5],
            ['name' => 'y', 'labels' => '', 'wert' => 1],
        ], $speicher->alle());

        $messungen = 0;
        $messen = function () use (&$messungen): int {
            return 40 + ++$messungen;
        };
        self::assertSame(41, $speicher->zwischenwert('v', 60, 1000, $messen));
        self::assertSame(41, $speicher->zwischenwert('v', 60, 1059, $messen));
        self::assertSame(42, $speicher->zwischenwert('v', 60, 1061, $messen));
    }
}
