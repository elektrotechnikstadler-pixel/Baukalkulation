<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\DataActions;

/** Hauptdaten (Baustellen, Kataloge) und Wiederherstellungspunkte. */
final class DatenRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'load'                  => Route::angemeldet(DataActions::class, 'load'),
            'save'                  => Route::angemeldet(DataActions::class, 'save'),
            'project_heartbeat'     => Route::angemeldet(DataActions::class, 'projectHeartbeat'),
            'project_presence'      => Route::angemeldet(DataActions::class, 'projectPresence'),
            'backups'               => Route::leitung(DataActions::class, 'listBackups'),
            'restore'               => Route::leitung(DataActions::class, 'restore'),
            'backup_create'         => Route::leitung(DataActions::class, 'backupCreate'),
            'backup_download'       => Route::leitung(DataActions::class, 'backupDownload'),
            'backup_upload'         => Route::leitung(DataActions::class, 'backupUpload'),
            'backup_upload_replace' => Route::leitung(DataActions::class, 'backupUploadReplace'),
        ];
    }
}
