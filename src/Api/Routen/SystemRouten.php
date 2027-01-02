<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\MetrikActions;
use App\Handlers\SystemJobActions;
use App\Handlers\UeberActions;

/** Serversicherung, Planer, Überwachung, Über-Dialog. */
final class SystemRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'metrics'                        => Route::oeffentlich(MetrikActions::class, 'export'),
            'system_jobs_status'             => Route::admin(SystemJobActions::class, 'status'),
            'system_einstellungen_speichern' => Route::admin(SystemJobActions::class, 'einstellungenSpeichern'),
            'job_anfordern'                  => Route::admin(SystemJobActions::class, 'auftragAnfordern'),
            'job_auftrag_status'             => Route::admin(SystemJobActions::class, 'auftragStatus'),
            'system_hinweise'                => Route::admin(SystemJobActions::class, 'hinweise'),
            'ueber'                          => Route::angemeldet(UeberActions::class, 'ueber'),
            'ueberwachung_testmail'          => Route::admin(SystemJobActions::class, 'testmail'),
            'nas_verbindung_testen'          => Route::admin(SystemJobActions::class, 'nasVerbindungTesten'),
            'secret_key_anzeigen'            => Route::admin(SystemJobActions::class, 'secretKeyAnzeigen'),
        ];
    }
}
