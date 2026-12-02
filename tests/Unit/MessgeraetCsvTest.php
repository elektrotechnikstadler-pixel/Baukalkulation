<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Modules\Vde0100\MessgeraetCsv;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../modules/vde0100/backend/MessgeraetCsv.php';

final class MessgeraetCsvTest extends TestCase
{
    public function testParseErkenntHerstellerSpaltenUndTrennzeichen(): void
    {
        $csv = "\xEF\xBB\xBFObjekt\tUV\tCircuit\tR ISO (MΩ)\tZ (L-PE) (Ω)\tZ (L-N)\tR (PE)\tI ΔN\tt IΔN\tResult\tNotiz\r\n"
            . "Haus\tUV1\tF1\t>999\t0,42\t0.3\t1.234,5\t21\t18\tPASS\tx\r\n";
        $p = MessgeraetCsv::parse($csv);

        $this->assertSame(['gebaeude', 'verteiler', 'stromkreis', 'riso', 'zs', 'zi', 're', 'rcd_id', 'rcd_tt', 'status'], $p['spalten']);
        $this->assertSame(['Notiz'], $p['unbekannt']);
        $this->assertSame('F1', $p['zeilen'][0]['stromkreis']);
        $this->assertSame('0,42', $p['zeilen'][0]['zs']);
    }

    public function testNackteIdSpalteIstKeinAusloesestrom(): void
    {
        $p = MessgeraetCsv::parse("ID;Stromkreis;Zs;Ia (mA)\n1;Licht;0,5;21");
        $this->assertSame(['stromkreis', 'zs', 'rcd_id'], $p['spalten']);
        $this->assertSame(['ID'], $p['unbekannt']);
        $this->assertSame('21', $p['zeilen'][0]['rcd_id']);
    }

    public function testParseWindows1252(): void
    {
        $p = MessgeraetCsv::parse(mb_convert_encoding("Gebäude;Stromkreis;Zs\nHaus;Küche;1", 'Windows-1252', 'UTF-8'));
        $this->assertSame('Küche', $p['zeilen'][0]['stromkreis']);
        $this->assertContains('gebaeude', $p['spalten']);
    }

    public function testMesswert(): void
    {
        $this->assertSame(0.42, MessgeraetCsv::messwert('0,42'));
        $this->assertSame(0.3, MessgeraetCsv::messwert('0.3'));
        $this->assertSame(1234.5, MessgeraetCsv::messwert('1.234,5'));
        $this->assertSame(999.0, MessgeraetCsv::messwert('>999'));
        $this->assertNull(MessgeraetCsv::messwert('OL'));
        $this->assertNull(MessgeraetCsv::messwert('---'));
        $this->assertNull(MessgeraetCsv::messwert(''));
    }

    public function testBewertung(): void
    {
        $this->assertSame('ok', MessgeraetCsv::bewertung('i.O.'));
        $this->assertSame('ok', MessgeraetCsv::bewertung('PASS'));
        $this->assertSame('fehler', MessgeraetCsv::bewertung('n.i.O.'));
        $this->assertSame('fehler', MessgeraetCsv::bewertung('FAIL'));
        $this->assertSame('ausstehend', MessgeraetCsv::bewertung('offen'));
        $this->assertSame('', MessgeraetCsv::bewertung('?'));
    }

    public function testExportLaesstSichWiederEinlesen(): void
    {
        $baum = [[
            'bezeichnung' => 'Haus',
            'verteiler' => [[
                'bezeichnung' => '=UV EG',
                'rcd' => [[
                    'id' => 3, 'bezeichnung' => 'FI1', 'messung_rcd_id' => 21.0, 'messung_rcd_tt' => 18.5,
                    'sicherungen' => [['id' => 7, 'bezeichnung' => 'Küche', 'messung_zs' => 0.42, 'pruefstatus' => 'ok']],
                ]],
                'sicherungenDirekt' => [['id' => 8, 'bezeichnung' => 'Herd']],
            ]],
        ]];

        foreach (['standard', 'metrel', 'gossen'] as $format) {
            $csv = MessgeraetCsv::export($baum, $format);
            $this->assertStringStartsWith("\xEF\xBB\xBF", $csv, $format);
            $this->assertStringContainsString("'=UV EG", $csv, "$format: Formel-Injection geschützt");

            $p = MessgeraetCsv::parse($csv);
            $this->assertSame([], $p['unbekannt'], $format);
            $kueche = array_values(array_filter($p['zeilen'], fn($z) => ($z['stromkreis'] ?? '') === 'Küche'))[0];
            $this->assertSame('7', $kueche['bkid'], $format);
            $this->assertSame(0.42, MessgeraetCsv::messwert($kueche['zs']), $format);
            $this->assertContains('Herd', array_column($p['zeilen'], 'stromkreis'), $format);
        }
    }

    public function testEtcIdsJeEbeneEindeutigUndLeereEbenenAlsZeile(): void
    {
        $sk = static fn(int $id, string $bez): array => ['id' => $id, 'bezeichnung' => $bez, 'leiterquerschnitt' => '1.5'];
        $csv = MessgeraetCsv::exportEtc(['protokollId' => 1, 'titel' => 'T', 'projektnummer' => 'P-7', 'kunde' => 'Muster GmbH'], [[
            'id' => 1, 'bezeichnung' => 'Haus', 'verteiler' => [
                ['id' => 1, 'bezeichnung' => 'UV1', 'rcd' => [['id' => 1, 'bezeichnung' => 'FI', 'sicherungen' => []]],
                    'sicherungenDirekt' => [$sk(1, 'F1'), $sk(2, 'F1'), $sk(3, '')]],
                ['id' => 2, 'bezeichnung' => 'UV2', 'rcd' => [], 'sicherungenDirekt' => [$sk(4, 'F1')]],
                ['id' => 3, 'bezeichnung' => 'UV1', 'rcd' => [], 'sicherungenDirekt' => []],
            ],
        ]]);
        $z = array_map(
            static fn(string $l): array => str_getcsv($l, ';', '"', ''),
            array_slice(array_values(array_filter(explode("\r\n", $csv))), 1),
        );
        $this->assertSame(['Muster GmbH', 'Muster GmbH', 'P-7 Haus', 'Haus'], array_slice($z[0], 0, 4));
        $this->assertSame(['FI', ''], [$z[0][6], $z[0][12]]);
        $this->assertSame(['F1', 'F1 (2)', 'Stromkreis 3', 'F1'], [$z[1][12], $z[2][12], $z[3][12], $z[4][12]]);
        $this->assertSame('1,5', $z[1][16]);
        // leerer, gleichnamiger Verteiler bleibt als eigene Zeile erhalten
        $this->assertSame(['UV1 (2)', 'UV1', ''], [$z[5][4], $z[5][5], $z[5][12]]);
        $this->assertCount(6, $z);
    }
}
