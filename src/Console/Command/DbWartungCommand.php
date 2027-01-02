<?php
namespace App\Console\Command;

use App\Database;
use App\Services\Jobs\DbWartung;
use App\Services\Jobs\JobProtokoll;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/** Manueller Lauf der Datenbankwartung (AP-19), protokolliert als Job "db_wartung" (Auslöser "konsole"). */
#[AsCommand(name: 'db:wartung', description: 'Datenbank prüfen und pflegen (SQLite: quick_check/VACUUM, PostgreSQL: ANALYZE)')]
final class DbWartungCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('vacuum', null, InputOption::VALUE_NONE, 'SQLite: VACUUM unabhängig vom freien Anteil ausführen (vorher Sicherung anlegen)')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Ergebnis als JSON ausgeben');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $db = Database::connect();
        $protokoll = new JobProtokoll($db);
        $laufId = $protokoll->start('db_wartung', 'konsole');
        $json = (bool)$input->getOption('json');

        try {
            // Ohne --vacuum nur prüfen: ein VACUUM braucht eine frische Sicherung, die hier nicht geprüft wird.
            $erzwingen = (bool)$input->getOption('vacuum');
            $kennzahlen = DbWartung::ausfuehren($db, $erzwingen, $erzwingen);
        } catch (\Throwable $e) {
            $code = isset(DbWartung::FEHLER_TEXTE[$e->getMessage()]) ? $e->getMessage() : DbWartung::FEHLER_ALLGEMEIN;
            $protokoll->fehler($laufId, $code, DbWartung::FEHLER_TEXTE[$code]);
            if ($json) {
                $output->writeln((string)json_encode(['ok' => false, 'fehlerCode' => $code], JSON_UNESCAPED_UNICODE));
            } else {
                $output->writeln('<error>' . DbWartung::FEHLER_TEXTE[$code] . " ({$code})</error>");
            }
            return Command::FAILURE;
        }

        $protokoll->erfolg($laufId, $kennzahlen);
        if ($json) {
            $output->writeln((string)json_encode(['ok' => true] + $kennzahlen, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            return Command::SUCCESS;
        }
        foreach ($kennzahlen as $name => $wert) {
            $output->writeln(sprintf('%-26s %s', $name, (string)$wert));
        }
        return Command::SUCCESS;
    }
}
