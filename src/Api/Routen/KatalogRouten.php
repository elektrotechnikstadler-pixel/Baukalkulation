<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\AiActions;
use App\Handlers\CatalogActions;

/** Datanorm, Metallzuschlag/-profile, HiCAD, KI-Belegerkennung. */
final class KatalogRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'datanorm_reindex'          => Route::leitung(CatalogActions::class, 'datanormReindex'),
            'datanorm_search'           => Route::angemeldet(CatalogActions::class, 'datanormSearch'),
            'datanorm_status'           => Route::leitung(CatalogActions::class, 'datanormStatus'),
            'datanorm_upload'           => Route::leitung(CatalogActions::class, 'datanormUpload'),
            'datanorm_clear'            => Route::leitung(CatalogActions::class, 'datanormClear'),
            'metallzuschlag_get'        => Route::angemeldet(CatalogActions::class, 'metallzuschlagGet'),
            'metallzuschlag_set'        => Route::leitung(CatalogActions::class, 'metallzuschlagSet'),
            'metallzuschlag_auto_fetch' => Route::angemeldet(CatalogActions::class, 'metallzuschlagAutoFetch'),
            'metallprofile_catalog'     => Route::angemeldet(CatalogActions::class, 'metallprofileCatalog'),
            'metallprofile_auto_update' => Route::leitung(CatalogActions::class, 'metallprofileAutoUpdate'),
            'hicad_list'                => Route::angemeldet(CatalogActions::class, 'hicadList'),
            'hicad_import'              => Route::leitung(CatalogActions::class, 'hicadImport'),
            'material_top_used'         => Route::angemeldet(CatalogActions::class, 'materialTopUsed'),
            'ai_scan_material'          => Route::angemeldet(AiActions::class, 'scanMaterial'),
            'ai_list_models'            => Route::admin(AiActions::class, 'listModels'),
        ];
    }
}
