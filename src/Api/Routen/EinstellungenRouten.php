<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\AdminActions;

/** Einstellungen, Rechte, Speicherpfade, Update, Erinnerungen. */
final class EinstellungenRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'get_permissions'                 => Route::admin(AdminActions::class, 'getPermissions'),
            'set_permissions'                 => Route::admin(AdminActions::class, 'setPermissions'),
            'load_settings'                   => Route::leitung(AdminActions::class, 'loadSettingsAction'),
            'save_settings'                   => Route::admin(AdminActions::class, 'saveSettingsAction'),
            'upload_logo'                     => Route::admin(AdminActions::class, 'uploadLogo'),
            'get_logo'                        => Route::oeffentlich(AdminActions::class, 'getLogo'),
            'get_storage_paths'               => Route::admin(AdminActions::class, 'getStoragePaths'),
            'save_storage_paths'              => Route::admin(AdminActions::class, 'saveStoragePaths'),
            'browse_directory'                => Route::admin(AdminActions::class, 'browseDirectory'),
            'download_audit_log'              => Route::leitung(AdminActions::class, 'downloadAuditLog'),
            'system_info'                     => Route::admin(AdminActions::class, 'systemInfo'),
            'update_check'                    => Route::admin(AdminActions::class, 'updateCheck'),
            'update_start'                    => Route::admin(AdminActions::class, 'updateStart'),
            'update_status'                   => Route::admin(AdminActions::class, 'updateStatus'),
            'erinnerung_log'                  => Route::leitung(AdminActions::class, 'erinnerungLog'),
            'trigger_erinnerung'              => Route::admin(AdminActions::class, 'triggerErinnerung'),
            'trigger_material_erinnerung'     => Route::admin(AdminActions::class, 'triggerMaterialErinnerung'),
            'trigger_backup_email'            => Route::admin(AdminActions::class, 'triggerBackupEmail'),
            'trigger_stundenauswertung_email' => Route::admin(AdminActions::class, 'triggerStundenauswertungEmail'),
            'load_erinnerung_settings'        => Route::leitung(AdminActions::class, 'loadErinnerungSettings'),
            'save_erinnerung_settings'        => Route::admin(AdminActions::class, 'saveErinnerungSettings'),
            'ma_stundenmail_senden'           => Route::admin(AdminActions::class, 'maStundenmailSenden'),
            'ma_stundenmail_vorschau'         => Route::leitung(AdminActions::class, 'maStundenmailVorschau'),
        ];
    }
}
