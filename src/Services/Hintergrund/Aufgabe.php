<?php

declare(strict_types=1);

namespace App\Services\Hintergrund;

/**
 * AP-06: Eine im Hintergrund ausführbare Aufgabe. Läuft im eigenen Prozess (`bin/console hintergrund:ausfuehren`),
 * nie im Web-Request. Fehler als AufgabeFehler (feste deutsche Meldung, optional wiederholbar); alles andere gilt als
 * interner Fehler (Meldung nur ins Log).
 */
interface Aufgabe
{
    /** Hartes Zeitlimit des Kindprozesses in Sekunden. */
    public function zeitlimitSekunden(): int;

    /** Versuche insgesamt (1 = keine automatische Wiederholung). */
    public function maxVersuche(): int;

    /**
     * @param array<string,mixed> $payload
     * @return array<string,mixed> Ergebnis für den Auftraggeber (JSON, keine Secrets)
     * @throws AufgabeFehler
     */
    public function ausfuehren(\PDO $db, array $payload, Fortschritt $fortschritt): array;
}
