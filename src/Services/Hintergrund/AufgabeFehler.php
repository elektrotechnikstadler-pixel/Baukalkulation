<?php

declare(strict_types=1);

namespace App\Services\Hintergrund;

/** AP-06: Erwarteter Fehlschlag einer Aufgabe – Meldung ist für Anwender bestimmt (kein Pfad/SQL/Secret). */
final class AufgabeFehler extends \RuntimeException
{
    /** @param array<string,mixed> $ergebnis optionales Teilergebnis (z. B. Ausgabe eines Skripts) */
    public function __construct(
        public readonly string $fehlerCode,
        string $meldung,
        public readonly bool $wiederholbar = false,
        public readonly array $ergebnis = [],
    ) {
        parent::__construct($meldung);
    }
}
