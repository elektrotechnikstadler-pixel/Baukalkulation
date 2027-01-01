<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Hintergrund\ExternerProzess;
use PHPUnit\Framework\TestCase;

/** AP-06: Externe Prozesse mit hartem Zeitlimit, begrenzter Ausgabe und Abbruch – ohne Shell. */
final class ExternerProzessTest extends TestCase
{
    public function testZeitlimitBeendetDenProzess(): void
    {
        $t0 = microtime(true);
        $r = ExternerProzess::ausfuehren([PHP_BINARY, '-r', 'echo "start"; sleep(30);'], 1);

        self::assertTrue($r['zeitUeberschritten']);
        self::assertSame(-1, $r['code']);
        self::assertLessThan(6, microtime(true) - $t0);
    }

    public function testAusgabeWirdBegrenztUndExitCodeGemeldet(): void
    {
        $r = ExternerProzess::ausfuehren([PHP_BINARY, '-r', 'echo str_repeat("x", 500000); fwrite(STDERR, "warnung"); exit(3);'], 10, 1000);

        self::assertSame(3, $r['code']);
        self::assertSame(1000, strlen($r['ausgabe']));
        self::assertTrue($r['gekuerzt']);
        self::assertSame('warnung', $r['fehler']);
    }

    public function testArgumenteWerdenNichtVonEinerShellAusgewertet(): void
    {
        $r = ExternerProzess::ausfuehren([PHP_BINARY, '-r', 'echo $argv[1];', '$(echo boese); `id`'], 10);

        self::assertSame(0, $r['code']);
        self::assertSame('$(echo boese); `id`', $r['ausgabe']);
    }

    public function testAbbruchBeendetDenProzess(): void
    {
        $r = ExternerProzess::ausfuehren([PHP_BINARY, '-r', 'sleep(30);'], 20, abbrechen: static fn(): bool => true);

        self::assertTrue($r['abgebrochen']);
        self::assertFalse($r['zeitUeberschritten']);
    }

    public function testFehlendesProgrammLiefertLeerenText(): void
    {
        self::assertSame('', ExternerProzess::text(['bk-gibt-es-nicht-' . bin2hex(random_bytes(3))], 5));
    }
}
