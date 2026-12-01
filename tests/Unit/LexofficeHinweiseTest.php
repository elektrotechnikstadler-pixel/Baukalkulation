<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Lexoffice\LexofficeClient;
use App\Modules\Lexoffice\LexofficeFehler;
use App\Modules\Lexoffice\LexofficeHinweise;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/modules/lexoffice/backend/LexofficeTransport.php';
require_once dirname(__DIR__, 2) . '/modules/lexoffice/backend/LexofficeClient.php';
require_once dirname(__DIR__, 2) . '/modules/lexoffice/backend/LexofficeHinweise.php';

/** Fallliste tests/fixtures/lexoffice/hinweise.json: Lexware-Ablehnung → Anpassungsvorschlag (E-037). */
final class LexofficeHinweiseTest extends TestCase
{
    private static function liste(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/lexoffice/hinweise.json'), true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return iterable<string, array{array<string,mixed>, array<string,mixed>}> */
    public static function faelle(): iterable
    {
        $liste = self::liste();
        foreach ($liste['faelle'] as $fall) {
            yield $fall['name'] => [$fall, array_merge($liste['kontext'], $fall['kontext'] ?? [])];
        }
    }

    #[DataProvider('faelle')]
    public function testHinweise(array $fall, array $kontext): void
    {
        $probleme = LexofficeClient::probleme((string) json_encode($fall['antwort']));
        $hinweise = LexofficeHinweise::erklaeren(new LexofficeFehler($fall['code'], 406, '', $probleme, $fall['bereich']), $kontext);

        $this->assertCount(count($fall['erwartet']), $hinweise, json_encode($hinweise, JSON_UNESCAPED_UNICODE) ?: '');
        foreach ($fall['erwartet'] as $i => $e) {
            $this->assertStringContainsString($e[0], $hinweise[$i]['titel']);
            $this->assertSame($e[1], $hinweise[$i]['ziel']);
            $this->assertSame($e[2] ?? null, $hinweise[$i]['zielId'] ?? null);
            $this->assertNotSame('', $hinweise[$i]['vorschlag']);
        }
    }

    public function testFreitexteVonLexwareWerdenNieUebernommen(): void
    {
        $probleme = LexofficeClient::probleme((string) json_encode(['details' => [
            ['violation' => 'NOT<b>NULL', 'field' => 'name"<script>', 'message' => 'Max Mustermann darf nicht leer sein'],
            ['violation' => 'NOTNULL', 'field' => 'Max Mustermann wohnt hier'],
        ]]));
        $this->assertSame([['feld' => 'namescript', 'art' => 'NOTbNULL'], ['feld' => 'MaxMustermannwohnthier', 'art' => 'NOTNULL']], $probleme);
        $this->assertSame([], LexofficeClient::probleme('kein json'));
    }

    public function testAblehnungOhneFeldNenntStatusUndFehlerIdNurDiesUndLogtLexwareText(): void
    {
        $body = (string) json_encode(['status' => 406, 'traceId' => 'ab12-<x>', 'message' => 'Kontakt hat keine Rechnungsadresse']);
        $this->assertSame('ab12-x', LexofficeClient::traceId($body));
        $this->assertSame('Kontakt hat keine Rechnungsadresse', LexofficeClient::meldungstexte($body));
        $this->assertSame('Schlüssel: foo', LexofficeClient::meldungstexte('{"foo":{"bar":1}}'));

        $e = new LexofficeFehler('fehler', 406, '', [], 'beleg', 'ab12-x');
        $vorschlag = LexofficeHinweise::erklaeren($e, ['lineItems' => [], 'netto' => 10.0, 'taxType' => 'net'])[0]['vorschlag'];
        $this->assertStringContainsString('HTTP 406, Fehler-ID ab12-x', $vorschlag);
        $this->assertStringNotContainsString('Rechnungsadresse', $vorschlag);
    }
}
