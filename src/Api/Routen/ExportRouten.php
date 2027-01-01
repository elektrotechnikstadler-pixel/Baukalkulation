<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\ExportActions;

/** Exporte, ZUGFeRD, Beleg-PDF. */
final class ExportRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'export_inform_csv'     => Route::angemeldet(ExportActions::class, 'exportInformCsv'),
            'subunternehmer_report' => Route::angemeldet(ExportActions::class, 'subunternehmerReport'),
            'generate_zugferd'      => Route::angemeldet(ExportActions::class, 'generateZugferd'),
            'render_beleg_pdf'      => Route::angemeldet(ExportActions::class, 'renderBelegPdf'),
        ];
    }
}
