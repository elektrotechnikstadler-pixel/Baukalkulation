<?php

declare(strict_types=1);

namespace App\Services;

/** Abgelehnter Upload; die Meldung ist für Anwender bestimmt (AP-04). */
final class UploadFehler extends \RuntimeException
{
    public function __construct(string $meldung, public readonly int $status = 400)
    {
        parent::__construct($meldung);
    }
}
