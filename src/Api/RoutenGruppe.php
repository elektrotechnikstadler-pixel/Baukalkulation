<?php

declare(strict_types=1);

namespace App\Api;

/** Routen einer Fachgruppe (Ressource); Aktionsname => Route. */
interface RoutenGruppe
{
    /** @return array<string, Route> */
    public static function routen(): array;
}
