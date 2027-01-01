<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Database;
use App\Services\Hintergrund\Arbeiter;
use App\Services\Hintergrund\Warteschlange;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * AP-06: Arbeitet fällige Hintergrundaufträge ab. Jede Minute per Cron und direkt nach dem Einreihen
 * (Arbeiter::anstossen). Eigene Sperre (LOCK_NB): ist sie belegt, endet der Befehl sofort – der laufende Arbeiter
 * übernimmt neue Aufträge. Nach dem Freigeben wird noch einmal geprüft, damit kein Auftrag bis zum Cron liegen bleibt.
 */
#[AsCommand(name: 'hintergrund:abarbeiten', description: 'Fällige Hintergrundaufträge ausführen (AP-06)')]
final class HintergrundAbarbeitenCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption('max-sekunden', null, InputOption::VALUE_REQUIRED, 'Höchstdauer für neue Aufträge', '55');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $runDir = rtrim(DATA_DIR, '/\\') . '/run';
        if (!is_dir($runDir) && !mkdir($runDir, 0750, true) && !is_dir($runDir)) {
            $output->writeln('<error>Sperrverzeichnis konnte nicht erstellt werden.</error>');
            return Command::FAILURE;
        }
        $db = Database::connect();
        $schlange = Warteschlange::standard($db);
        $gesamt = 0;
        $maxSek = max(1, (int)$input->getOption('max-sekunden'));
        $ende = time() + $maxSek;
        do {
            $lock = fopen($runDir . '/hintergrund.lock', 'c');
            if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
                $output->writeln('Hintergrund-Arbeiter läuft bereits – übersprungen.');
                return Command::SUCCESS;
            }
            try {
                $gesamt += (new Arbeiter($schlange))->abarbeiten(max(1, $ende - time()));
                if (random_int(1, 20) === 1) {
                    $schlange->aufraeumen();
                }
            } finally {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        } while (time() < $ende && $schlange->anzahlFaellig() > 0);
        $output->writeln($gesamt . ' Hintergrundauftrag/-aufträge ausgeführt.');
        return Command::SUCCESS;
    }
}
