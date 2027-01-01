<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\UserActions;

/** Benutzerverwaltung und eigenes Profil. */
final class BenutzerRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'add_user'                   => Route::admin(UserActions::class, 'addUser'),
            'delete_user'                => Route::admin(UserActions::class, 'deleteUser'),
            'list_users'                 => Route::admin(UserActions::class, 'listUsers'),
            'list_users_basic'           => Route::angemeldet(UserActions::class, 'listUsersBasic'),
            'set_role'                   => Route::admin(UserActions::class, 'setRole'),
            'set_kuerzel'                => Route::admin(UserActions::class, 'setKuerzel'),
            'set_personalnummer'         => Route::admin(UserActions::class, 'setPersonalnummer'),
            'set_visibility'             => Route::admin(UserActions::class, 'setVisibility'),
            'set_show_in_zeitverwaltung' => Route::admin(UserActions::class, 'setShowInZeitverwaltung'),
            'set_show_in_wochenplanung'  => Route::admin(UserActions::class, 'setShowInWochenplanung'),
            'admin_reset_password'       => Route::admin(UserActions::class, 'adminResetPassword'),
            'unlock_user'                => Route::admin(UserActions::class, 'unlockUser'),
            'set_subunternehmer'         => Route::admin(UserActions::class, 'setSubunternehmer'),
            'set_stunden_kategorie'      => Route::admin(UserActions::class, 'setStundenKategorie'),
            'set_theme'                  => Route::angemeldet(UserActions::class, 'setTheme'),
            'get_user_profile'           => Route::admin(UserActions::class, 'getUserProfile'),
            'save_user_profile'          => Route::admin(UserActions::class, 'saveUserProfile'),
        ];
    }
}
