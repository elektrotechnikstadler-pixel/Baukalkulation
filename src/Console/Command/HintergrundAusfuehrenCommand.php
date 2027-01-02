<?php

declare(strict_types=1);

namespace App\Console\Command;

use App\Database;
use App\Services\Hintergrund\AufgabeFehler;
use App\Services\Hintergrund\Aufgaben;
use App\Services\Hintergrund\Fortschritt;
use App\Services\Hintergrund\Warteschlange;
use App\Services\Logeintrag;
use App\Services\RequestKontext;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/** AP-06: Führt genau einen (vom Arbeiter übernommenen) Auftrag aus – intern, vom Arbeiter als Kindprozess gestartet. */
#[AsCommand(name: 'hintergrund:ausfuehren', description: 'Einen Hintergrundauftrag ausführen (intern, AP-06)', hidden: true)]
final class HintergrundAusfuehrenCommand extends Command
{
    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Auftrags-ID');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $id = (string)$input->getArgument('id');
        $db = Database::connect();
        $schlange = Warteschlange::standard($db);
        $row = $schlange->laden($id);
        if ($row === null || $row['status'] !== 'laufend') {
            $output->writeln('<error>Auftrag nicht gefunden oder nicht laufend.</error>');
            return Command::FAILURE;
        }
        // AP-17: Log, Audit und Jobläufe des Auftrags tragen die Request-ID der anlegenden Anfrage.
        RequestKontext::fortsetzen((string)($row['requestId'] ?? ''), 'hintergrund_' . (string)$row['typ']);
        $aufgabe = Aufgaben::fuer((string)$row['typ']);
        if ($aufgabe === null) {
            $schlange->fehler($id, 'unbekannt', 'Unbekannter Auftragstyp.', false);
            return Command::FAILURE;
        }
        try {
            $ergebnis = $aufgabe->ausfuehren($db, $schlange->payload($id), new Fortschritt($db, $id));
            $schlange->erfolg($id, $ergebnis);
            return Command::SUCCESS;
        } catch (AufgabeFehler $e) {
            if ($e->fehlerCode === 'abgebrochen') {
                $schlange->alsAbgebrochen($id);
            } else {
                $schlange->fehler($id, $e->fehlerCode, $e->getMessage(), $e->wiederholbar, $e->ergebnis);
            }
        } catch (\Throwable $e) {
            // Details nur ins Log (E-014); Anwender sehen eine feste Meldung.
            Logeintrag::ausnahme('hintergrund', 'auftrag_fehlgeschlagen', $e, ['typ' => (string)$row['typ'], 'auftrag' => $id]);
            $schlange->fehler($id, 'intern', 'Interner Fehler im Hintergrundauftrag.', false);
        }
        return Command::FAILURE;
    }
}
