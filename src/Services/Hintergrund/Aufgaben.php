<?php

declare(strict_types=1);

namespace App\Services\Hintergrund;

use App\Services\Hintergrund\Aufgaben\KiBelegScanAufgabe;
use App\Services\Hintergrund\Aufgaben\MaStundenmailAufgabe;
use App\Services\Hintergrund\Aufgaben\SkriptAufgabe;
use App\Services\Hintergrund\Aufgaben\TestAufgabe;

/** AP-06: Register der Auftragstypen. */
final class Aufgaben
{
    private const BEZEICHNUNG = [
        'ki_beleg_scan'           => 'KI-Belegerkennung',
        'zeit_erinnerung'         => 'Stunden-Erinnerung',
        'material_erinnerung'     => 'Material-Erinnerung',
        'backup_email'            => 'Backup per E-Mail',
        'stundenauswertung_email' => 'Stundenauswertung per E-Mail',
        'ma_stundenmail'          => 'Mitarbeiter-Stundenmail',
        'test'                    => 'Testauftrag',
    ];

    public static function fuer(string $typ): ?Aufgabe
    {
        $root = defined('APP_ROOT') ? (string)APP_ROOT : dirname(__DIR__, 3);
        return match ($typ) {
            'ki_beleg_scan'           => new KiBelegScanAufgabe(),
            'zeit_erinnerung'         => new SkriptAufgabe([$root . '/bin/console', 'zeit:erinnerung', '--force'], 300),
            'material_erinnerung'     => new SkriptAufgabe([$root . '/cron_material_erinnerung.php'], 300),
            'backup_email'            => new SkriptAufgabe([$root . '/cron_backup_email.php', '--force'], 900),
            'stundenauswertung_email' => new SkriptAufgabe([$root . '/cron_stundenauswertung_email.php', '--force'], 600),
            'ma_stundenmail'          => new MaStundenmailAufgabe(),
            'test'                    => getenv('BK_HINTERGRUND_TESTAUFGABEN') === '1' ? new TestAufgabe() : null,
            default                   => null,
        };
    }

    public static function bezeichnung(string $typ): string
    {
        return self::BEZEICHNUNG[$typ] ?? $typ;
    }
}
