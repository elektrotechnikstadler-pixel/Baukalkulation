<?php
namespace App\Console\Command;

use App\Services\KonfigPruefung;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'config:check', description: 'Umgebungsvariablen prüfen (Exit 1 bei Fehlern, Werte werden nie ausgegeben)')]
final class ConfigCheckCommand extends Command
{
    protected function configure(): void
    {
        $this->addOption('json', null, InputOption::VALUE_NONE, 'Befunde als JSON ausgeben');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $befunde = KonfigPruefung::ausUmgebung(DATA_DIR)->pruefen();
        $fehler = KonfigPruefung::hatFehler($befunde);

        if ($input->getOption('json')) {
            $output->writeln((string)json_encode(['ok' => !$fehler, 'befunde' => $befunde], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            return $fehler ? Command::FAILURE : Command::SUCCESS;
        }

        foreach ($befunde as $befund) {
            $output->writeln(sprintf('[%s] %s: %s', strtoupper($befund['stufe']), $befund['variable'], $befund['meldung']));
        }
        $output->writeln($fehler
            ? '[config] Konfiguration fehlerhaft – Start abgebrochen. Variablen: docs/konfiguration.md'
            : sprintf('[config] Konfiguration in Ordnung (%d Hinweis(e)).', count($befunde)));

        return $fehler ? Command::FAILURE : Command::SUCCESS;
    }
}
