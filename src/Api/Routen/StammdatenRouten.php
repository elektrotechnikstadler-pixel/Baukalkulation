<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\CrudActions;

/** Kunden, Dienstleister, Rechnungen und Angebote. */
final class StammdatenRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'load_kunden'          => Route::angemeldet(CrudActions::class, 'loadKunden'),
            'load_kunden_namen'    => Route::angemeldet(CrudActions::class, 'loadKundenNamen'),
            'save_kunde'           => Route::angemeldet(CrudActions::class, 'saveKunde'),
            'delete_kunde'         => Route::angemeldet(CrudActions::class, 'deleteKunde'),
            'export_kunde'         => Route::angemeldet(CrudActions::class, 'exportKunde'),
            'dsgvo_delete_kunde'   => Route::admin(CrudActions::class, 'dsgvoDeleteKunde'),
            'list_dienstleister'   => Route::angemeldet(CrudActions::class, 'listDienstleister'),
            'add_dienstleister'    => Route::admin(CrudActions::class, 'addDienstleister'),
            'edit_dienstleister'   => Route::admin(CrudActions::class, 'editDienstleister'),
            'delete_dienstleister' => Route::admin(CrudActions::class, 'deleteDienstleister'),
            'list_rechnungen'      => Route::angemeldet(CrudActions::class, 'listRechnungen'),
            'save_rechnung'        => Route::angemeldet(CrudActions::class, 'saveRechnung'),
            'delete_rechnung'      => Route::angemeldet(CrudActions::class, 'deleteRechnung'),
        ];
    }
}
