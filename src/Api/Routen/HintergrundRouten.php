<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\HintergrundActions;

/** Hintergrundaufträge (AP-06). */
final class HintergrundRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'hintergrund_status'    => Route::angemeldet(HintergrundActions::class, 'status'),
            'hintergrund_liste'     => Route::admin(HintergrundActions::class, 'liste'),
            'hintergrund_neustart'  => Route::angemeldet(HintergrundActions::class, 'neustart'),
            'hintergrund_abbrechen' => Route::angemeldet(HintergrundActions::class, 'abbrechen'),
        ];
    }
}
