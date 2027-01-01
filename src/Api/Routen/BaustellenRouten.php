<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\BaustelleActions;

/** Baustellen: Archiv, Positionen, Auswertung. */
final class BaustellenRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'archive_baustelle'        => Route::leitung(BaustelleActions::class, 'archive'),
            'list_archive'             => Route::leitung(BaustelleActions::class, 'listArchive'),
            'search_archive'           => Route::leitung(BaustelleActions::class, 'searchArchive'),
            'view_archive'             => Route::leitung(BaustelleActions::class, 'viewArchive'),
            'download_archive_excel'   => Route::leitung(BaustelleActions::class, 'downloadArchiveExcel'),
            'download_archive_json'    => Route::leitung(BaustelleActions::class, 'downloadArchiveJson'),
            'download_archive_all'     => Route::leitung(BaustelleActions::class, 'downloadArchiveAll'),
            'upload_archive_json'      => Route::leitung(BaustelleActions::class, 'uploadArchiveJson'),
            'upload_archive_all'       => Route::leitung(BaustelleActions::class, 'uploadArchiveAll'),
            'reimport_baustelle'       => Route::leitung(BaustelleActions::class, 'reimport'),
            'repair_archiv_projekte'   => Route::leitung(BaustelleActions::class, 'repairArchivProjekte'),
            'delete_archive'           => Route::admin(BaustelleActions::class, 'deleteArchive'),
            'clear_archive'            => Route::admin(BaustelleActions::class, 'clearArchive'),
            'mark_ordered'             => Route::angemeldet(BaustelleActions::class, 'markOrdered'),
            'archive_offenes_material' => Route::leitung(BaustelleActions::class, 'archiveOffenesMaterial'),
            'load_auswertung_archives' => Route::angemeldet(BaustelleActions::class, 'loadAuswertungArchives'),
            'toggle_auswertung_flag'   => Route::angemeldet(BaustelleActions::class, 'toggleAuswertungFlag'),
            'save_sub_sort_order'      => Route::mitarbeiter(BaustelleActions::class, 'saveSubSortOrder'),
            'move_position'            => Route::mitarbeiter(BaustelleActions::class, 'movePosition'),
        ];
    }
}
