<?php

declare(strict_types=1);

namespace App\Services\Hintergrund\Aufgaben;

use App\Services\Hintergrund\Aufgabe;
use App\Services\Hintergrund\AufgabeFehler;
use App\Services\Hintergrund\Fortschritt;
use App\Services\MitarbeiterStundenMail;

/**
 * Persönliche Stundenauswertung an alle/einen Mitarbeiter. Keine automatische Wiederholung: ein Teilerfolg würde
 * sonst bereits versorgte Mitarbeiter erneut anschreiben – das Ergebnis listet gesendet/übersprungen/fehler.
 */
final class MaStundenmailAufgabe implements Aufgabe
{
    public function zeitlimitSekunden(): int
    {
        return 600;
    }

    public function maxVersuche(): int
    {
        return 1;
    }

    public function ausfuehren(\PDO $db, array $payload, Fortschritt $fortschritt): array
    {
        $username = trim((string)($payload['username'] ?? ''));
        $stichtag = (string)($payload['stichtag'] ?? '');
        $liste = MitarbeiterStundenMail::empfaenger($db, $username !== '' ? $username : null);
        if ($liste === []) {
            throw new AufgabeFehler('kein_empfaenger', 'Kein passender Mitarbeiter mit Zeiterfassung gefunden.');
        }
        $fortschritt->melden(10, count($liste) . ' Mitarbeiter');
        $ergebnis = MitarbeiterStundenMail::versenden($db, $liste, $stichtag);
        return ['ok' => $ergebnis['fehler'] === [], 'stichtag' => $stichtag] + $ergebnis;
    }
}
