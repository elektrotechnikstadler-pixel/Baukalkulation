<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\EmailActions;

/** E-Mail-Versand von Belegen und Prüfprotokollen. */
final class EmailRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'send_vde'      => Route::angemeldet(EmailActions::class, 'sendVde'),
            'send_rechnung' => Route::angemeldet(EmailActions::class, 'sendRechnung'),
            'send_angebot'  => Route::angemeldet(EmailActions::class, 'sendAngebot'),
            'send_din1090'  => Route::angemeldet(EmailActions::class, 'sendDin1090'),
            'test_smtp'     => Route::leitung(EmailActions::class, 'testSmtp'),
        ];
    }
}
