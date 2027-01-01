<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\DashboardActions;
use App\Handlers\GruppenActions;
use App\Handlers\PlanActions;
use App\Handlers\TerminActions;

/** Wochenplanung, Schnellnotizen, Termine, Dashboard, Gruppen. */
final class PlanungRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'save_wochenplanung'           => Route::angemeldet(PlanActions::class, 'saveWochenplanung'),
            'load_wochenplanung'           => Route::angemeldet(PlanActions::class, 'loadWochenplanung'),
            'load_wochenplanung_display'   => Route::oeffentlich(PlanActions::class, 'loadWochenplanungDisplay'),
            'get_wochenplan_display_token' => Route::admin(PlanActions::class, 'getWochenplanDisplayToken'),
            'get_wochenplan_cal_token'     => Route::angemeldet(PlanActions::class, 'getCalToken'),
            'export_wochenplan_ical'       => Route::oeffentlich(PlanActions::class, 'exportIcal'),
            'load_schnellnotizen'          => Route::angemeldet(PlanActions::class, 'loadSchnellnotizen'),
            'save_schnellnotiz'            => Route::angemeldet(PlanActions::class, 'saveSchnellnotiz'),
            'update_schnellnotiz'          => Route::angemeldet(PlanActions::class, 'updateSchnellnotiz'),
            'archive_schnellnotiz'         => Route::angemeldet(PlanActions::class, 'archiveSchnellnotiz'),
            'archive_all_schnellnotizen'   => Route::angemeldet(PlanActions::class, 'archiveAllSchnellnotizen'),
            'delete_schnellnotiz'          => Route::angemeldet(PlanActions::class, 'deleteSchnellnotiz'),
            'load_termine'                 => Route::angemeldet(TerminActions::class, 'loadTermine'),
            'save_termin'                  => Route::angemeldet(TerminActions::class, 'saveTermin'),
            'delete_termin'                => Route::angemeldet(TerminActions::class, 'deleteTermin'),
            'load_dashboard'               => Route::angemeldet(DashboardActions::class, 'load'),
            'save_dashboard_item'          => Route::angemeldet(DashboardActions::class, 'saveItem'),
            'delete_dashboard_item'        => Route::angemeldet(DashboardActions::class, 'deleteItem'),
            'update_dashboard_item_status' => Route::angemeldet(DashboardActions::class, 'updateStatus'),
            'update_dashboard_sort'        => Route::angemeldet(DashboardActions::class, 'updateSort'),
            'load_gruppen'                 => Route::angemeldet(GruppenActions::class, 'load'),
            'load_gruppen_for_user'        => Route::angemeldet(GruppenActions::class, 'loadForUser'),
            'save_gruppe'                  => Route::angemeldet(GruppenActions::class, 'save'),
            'delete_gruppe'                => Route::angemeldet(GruppenActions::class, 'delete'),
        ];
    }
}
