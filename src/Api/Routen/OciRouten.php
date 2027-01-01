<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\OciActions;

/** OCI-Punchout (Lieferanten, Start, Rückgabe). */
final class OciRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'oci_list_lieferanten' => Route::angemeldet(OciActions::class, 'listLieferanten'),
            'oci_save_lieferant'   => Route::leitung(OciActions::class, 'saveLieferant'),
            'oci_delete_lieferant' => Route::leitung(OciActions::class, 'deleteLieferant'),
            'oci_prepare'          => Route::angemeldet(OciActions::class, 'prepare'),
            'oci_start'            => Route::oeffentlich(OciActions::class, 'start'),
            'oci_hook'             => Route::oeffentlich(OciActions::class, 'hook'),
        ];
    }
}
