<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Fehlerausgabe;
use App\Services\RequestKontext;
use PHPUnit\Framework\TestCase;

/** AP-05: Keine internen Pfade oder technischen Fehlertexte in API-Antworten. */
final class FehlerausgabeTest extends TestCase
{
    private string $altesLog = '';

    protected function setUp(): void
    {
        $this->altesLog = (string) ini_get('error_log');
        ini_set('error_log', '/dev/null');
        RequestKontext::starten(['HTTP_X_REQUEST_ID' => 'unit-test-0001'], 'backup_create');
    }

    protected function tearDown(): void
    {
        ini_set('error_log', $this->altesLog);
        RequestKontext::zuruecksetzen();
    }

    public function testTechnischeAusnahmenWerdenDurchErsatzMitFehlerIdErsetzt(): void
    {
        $pdo = new \PDOException('SQLSTATE[HY000]: no such table: geheim_tabelle');
        self::assertSame('Datenbankfehler (Fehler-ID unit-test-0001)', Fehlerausgabe::oeffentlich($pdo, 'Datenbankfehler'));

        $typ = new \TypeError('Argument #1 must be of type string, null given');
        self::assertSame('interner Fehler (Fehler-ID unit-test-0001)', Fehlerausgabe::oeffentlich($typ, 'interner Fehler'));
    }

    public function testFachlicheMeldungBleibtLesbarPfadeWerdenEntfernt(): void
    {
        $tmp = rtrim(sys_get_temp_dir(), '/\\');
        $e = new \RuntimeException("Verzeichnis {$tmp}/bk-backup/2026 nicht beschreibbar (/srv/app/src/Services/BackupWriter.php:42)");
        $text = Fehlerausgabe::oeffentlich($e, 'x');
        self::assertStringStartsWith('Verzeichnis ', $text);
        self::assertStringContainsString('nicht beschreibbar', $text);
        self::assertStringNotContainsString($tmp, $text);
        self::assertStringNotContainsString('BackupWriter.php', $text);
    }
}
