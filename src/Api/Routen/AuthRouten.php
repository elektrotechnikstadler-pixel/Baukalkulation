<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\AuthActions;

/** Anmeldung, Ersteinrichtung, Passwort. */
final class AuthRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'check'           => Route::oeffentlich(AuthActions::class, 'check'),
            'setup'           => Route::oeffentlich(AuthActions::class, 'setup'),
            'login'           => Route::oeffentlich(AuthActions::class, 'login'),
            'logout'          => Route::oeffentlich(AuthActions::class, 'logout'),
            'change_password' => Route::angemeldet(AuthActions::class, 'changePassword'),
        ];
    }
}
