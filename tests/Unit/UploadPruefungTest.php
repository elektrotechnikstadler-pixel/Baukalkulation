<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\UploadFehler;
use App\Services\UploadPruefung;
use PHPUnit\Framework\TestCase;

final class UploadPruefungTest extends TestCase
{
    public function testDateinameEntferntPfadeUndVersteckteDateien(): void
    {
        $this->assertSame('passwd', UploadPruefung::dateiname('../../etc/passwd'));
        $this->assertSame('boot.ini', UploadPruefung::dateiname('C:\\Windows\\..\\boot.ini'));
        $this->assertSame('htaccess', UploadPruefung::dateiname('.htaccess'));
        $this->assertSame('a.b', UploadPruefung::dateiname('a..b'));
        $this->assertSame('datei', UploadPruefung::dateiname('..'));
        $this->assertSame('Müller_Plan__1_.pdf', UploadPruefung::dateiname("Müller Plan (1)\0.pdf"));
        $lang = UploadPruefung::dateiname(str_repeat('x', 300) . '.pdf');
        $this->assertLessThanOrEqual(180, mb_strlen($lang));
        $this->assertStringEndsWith('.pdf', $lang);
    }

    public function testInnerhalbErkenntTraversalUndSymlinks(): void
    {
        $basis = sys_get_temp_dir() . '/bk_ap04_unit_' . bin2hex(random_bytes(4));
        mkdir($basis . '/sub', 0777, true);
        try {
            $this->assertTrue(UploadPruefung::innerhalb($basis . '/sub/neu.pdf', $basis));
            $this->assertFalse(UploadPruefung::innerhalb($basis . '/../ausserhalb.pdf', $basis));
            $this->assertFalse(UploadPruefung::innerhalb($basis . '/fehlt/x.pdf', $basis));
            $this->assertFalse(UploadPruefung::innerhalb($basis, $basis));
            $this->assertFalse(UploadPruefung::innerhalb($basis . '2/x', $basis));
            if (function_exists('symlink') && @symlink(sys_get_temp_dir(), $basis . '/link')) {
                $this->assertFalse(UploadPruefung::innerhalb($basis . '/link/x.pdf', $basis));
            }
            $this->expectException(UploadFehler::class);
            UploadPruefung::zielPruefen($basis . '/../x', $basis);
        } finally {
            @unlink($basis . '/link');
            rmdir($basis . '/sub');
            rmdir($basis);
        }
    }

    public function testBase64PrueftGroesseVorDemDekodieren(): void
    {
        $this->assertSame('abc', UploadPruefung::base64('data:text/plain;base64,' . base64_encode('abc'), 10));
        try {
            UploadPruefung::base64(str_repeat('A', 100), 10);
            $this->fail('zu groß');
        } catch (UploadFehler $e) {
            $this->assertSame(413, $e->status);
        }
        $this->expectException(UploadFehler::class);
        UploadPruefung::base64('!!!', 10);
    }

    public function testInhaltMussZurEndungPassen(): void
    {
        $pdf = "%PDF-1.4\n%%EOF\n";
        $this->assertSame('application/pdf', UploadPruefung::inhalt($pdf, 'a.pdf', 1000)['mime']);
        $this->assertSame('text/plain', UploadPruefung::inhalt('Notiz', 'a.txt', 1000)['mime']);
        foreach ([['kein pdf', 'a.pdf'], ['<?php echo 1;', 'a.txt'], [$pdf, 'a.php'], [$pdf, 'a.phtml.pdf'], ['x', 'ohne']] as [$bin, $name]) {
            try {
                UploadPruefung::inhalt($bin, $name, 1000);
                $this->fail("$name hätte abgelehnt werden müssen");
            } catch (UploadFehler $e) {
                $this->assertSame(400, $e->status);
            }
        }
        $this->expectException(UploadFehler::class);
        UploadPruefung::inhalt($pdf, 'a.pdf', 1000, ['image/png']);
    }

    public function testTempDateienWerdenAufgeraeumt(): void
    {
        $t = UploadPruefung::tempDatei('bk../test', 'p.n g');
        $this->assertMatchesRegularExpression('/bktest_[0-9a-f]{16}\.png$/', $t);
        file_put_contents($t, 'x');
        UploadPruefung::tempAufraeumen();
        $this->assertFileDoesNotExist($t);
    }

    public function testZipPruefungBegrenztEintraegeUndEntpackteGroesse(): void
    {
        $pfad = sys_get_temp_dir() . '/bk_ap04_' . bin2hex(random_bytes(4)) . '.zip';
        $zip = new \ZipArchive();
        $zip->open($pfad, \ZipArchive::CREATE);
        $zip->addFromString('a.json', str_repeat('0', 5000));
        $zip->addFromString('b.json', '{}');
        $zip->close();
        $zip->open($pfad);
        try {
            UploadPruefung::zipPruefen($zip, 2, 10000);
            foreach ([[1, 10000], [5, 4000]] as [$anzahl, $max]) {
                try {
                    UploadPruefung::zipPruefen($zip, $anzahl, $max);
                    $this->fail('ZIP hätte abgelehnt werden müssen');
                } catch (UploadFehler) {
                    $this->addToAssertionCount(1);
                }
            }
        } finally {
            $zip->close();
            unlink($pfad);
        }
    }
}
