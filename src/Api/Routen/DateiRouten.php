<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\FileActions;

/** Projektdateien und erzeugte Dokumente. */
final class DateiRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'upload_file'          => Route::angemeldet(FileActions::class, 'uploadFile'),
            'list_files'           => Route::angemeldet(FileActions::class, 'listFiles'),
            'download_file'        => Route::angemeldet(FileActions::class, 'downloadFile'),
            'delete_file'          => Route::angemeldet(FileActions::class, 'deleteFile'),
            'rename_file'          => Route::angemeldet(FileActions::class, 'renameFile'),
            'move_file'            => Route::angemeldet(FileActions::class, 'moveFile'),
            'save_generated_file'  => Route::angemeldet(FileActions::class, 'saveGeneratedFile'),
            'save_tagebuch_export' => Route::angemeldet(FileActions::class, 'saveTagesbuchExport'),
            'save_weekly_export'   => Route::angemeldet(FileActions::class, 'saveWeeklyExport'),
            'save_tagesbericht'    => Route::angemeldet(FileActions::class, 'saveTagesbericht'),
        ];
    }
}
