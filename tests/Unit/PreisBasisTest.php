<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\GeminiModelle;
use App\Services\PreisBasis;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** B6 (AP-20261119-sammel-aenderungen): Preisbasis-Normalisierung der KI-Belegerkennung. */
final class PreisBasisTest extends TestCase
{
    /** @return array<string, array{0: float, 1: float, 2: float, 3: string, 4: mixed, 5: float, 6: float, 7: string}> */
    public static function faelle(): array
    {
        // einzelpreis, anzahl, gesamtpreis, einheit, preisBasis (KI) → ek, preisBasis, einheit
        return [
            '€/100 Stk mit Basisfeld'          => [3.45, 500, 17.25, 'Stk', 100, 0.0345, 100.0, 'Stk'],
            'Basis als Text, Einheit mit Basis' => [3.45, 500, 0, '100 Stk', '€/100 Stk', 0.0345, 100.0, 'Stk'],
            'pro 1000 (Tausenderpunkt)'        => [12.0, 2000, 0, 'Stk.', 'pro 1.000', 0.012, 1000.0, 'Stk.'],
            'Basis nur in der Einheit'         => [8.0, 300, 0, '€/100 m', null, 0.08, 100.0, 'm'],
            'Preis ohne Basis'                 => [4.99, 3, 14.97, 'm', null, 4.99, 1.0, 'm'],
            'Basis 1 explizit'                 => [4.99, 3, 0, 'Stk.', 1, 4.99, 1.0, 'Stk.'],
            'Ungültige Basis → 1'              => [4.99, 3, 0, 'Stk.', 'keine', 4.99, 1.0, 'Stk.'],
            'Basis widerspricht Gesamtpreis'   => [3.45, 5, 17.25, '100 Stk', 100, 3.45, 1.0, '100 Stk'],
            'Basis fehlt, Gesamt belegt /100'  => [3.45, 500, 17.25, 'Stk', null, 0.0345, 100.0, 'Stk'],
            'Packungseinheit ohne Kennzeichen' => [3.45, 5, 0, '100 Stk', null, 3.45, 1.0, '100 Stk'],
        ];
    }

    #[DataProvider('faelle')]
    public function testNormalisiere(float $preis, float $anzahl, float $gesamt, string $einheit, mixed $basis, float $ek, float $erwBasis, string $erwEinheit): void
    {
        $r = PreisBasis::normalisiere($preis, $anzahl, $gesamt, $einheit, $basis);
        self::assertEqualsWithDelta($ek, $r['ek'], 1e-9);
        self::assertSame($erwBasis, $r['preisBasis']);
        self::assertSame($erwEinheit, $r['einheit']);
        self::assertSame(round($preis, 2), $r['ekGedruckt']);
    }

    public function testModellListeFiltertUndBlaettert(): void
    {
        $seiten = [
            ['models' => [
                ['name' => 'models/gemini-2.5-flash', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/embedding-001', 'supportedGenerationMethods' => ['embedContent']],
            ], 'nextPageToken' => 'p2'],
            ['models' => [
                ['name' => 'models/gemini-3.5-flash', 'supportedGenerationMethods' => ['countTokens', 'generateContent']],
                ['name' => 'models/böse/../pfad', 'supportedGenerationMethods' => ['generateContent']],
            ]],
        ];
        $urls = [];
        $dienst = new GeminiModelle(static function (string $url, string $key) use (&$seiten, &$urls): array {
            $urls[] = $url;
            return ['status' => 200, 'body' => (string) json_encode(array_shift($seiten))];
        });

        self::assertSame(['gemini-2.5-flash', 'gemini-3.5-flash'], $dienst->liste('k'));
        self::assertCount(2, $urls);
        self::assertStringContainsString('pageToken=p2', $urls[1]);
        // Key nie in der URL (nur als Header) – landet so nicht in Proxy-/Server-Logs
        self::assertSame(GeminiModelle::URL . '?pageSize=1000', $urls[0]);
    }
}
