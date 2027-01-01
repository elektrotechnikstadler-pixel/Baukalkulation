<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\ZeiterfassungActions;

/** Zeiterfassung, Sollzeiten, Gleitzeit, Prüfungen. */
final class ZeiterfassungRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'save_zeiterfassung'             => Route::angemeldet(ZeiterfassungActions::class, 'save'),
            'load_zeiterfassung'             => Route::angemeldet(ZeiterfassungActions::class, 'load'),
            'load_all_zeiterfassung'         => Route::angemeldet(ZeiterfassungActions::class, 'loadAll'),
            'reconcile_bookings'             => Route::leitung(ZeiterfassungActions::class, 'reconcileBookings'),
            'diagnose_fehlbuchungen'         => Route::leitung(ZeiterfassungActions::class, 'diagnoseFehlbuchungen'),
            'get_zeiterfassung_historie'     => Route::angemeldet(ZeiterfassungActions::class, 'getHistorie'),
            'repair_booking'                 => Route::leitung(ZeiterfassungActions::class, 'repairBooking'),
            'repair_bookings_bulk'           => Route::leitung(ZeiterfassungActions::class, 'repairBookingsBulk'),
            'set_sollstunden'                => Route::leitung(ZeiterfassungActions::class, 'setSollstunden'),
            'get_sollstunden'                => Route::leitung(ZeiterfassungActions::class, 'getSollstunden'),
            'set_sollstunden_tag'            => Route::leitung(ZeiterfassungActions::class, 'setSollstundenTag'),
            'set_soll_tage_woche'            => Route::leitung(ZeiterfassungActions::class, 'setSollTageWoche'),
            'set_urlaubstage'                => Route::leitung(ZeiterfassungActions::class, 'setUrlaubstage'),
            'get_sollstunden_extended'       => Route::leitung(ZeiterfassungActions::class, 'getSollstundenExtended'),
            'auto_import_stunden'            => Route::admin(ZeiterfassungActions::class, 'autoImport'),
            'get_user_sollstunden'           => Route::angemeldet(ZeiterfassungActions::class, 'getUserSollstunden'),
            'get_gleitzeitkonto_buchungen'   => Route::angemeldet(ZeiterfassungActions::class, 'getGleitzeitBuchungen'),
            'save_gleitzeitkonto_buchung'    => Route::angemeldet(ZeiterfassungActions::class, 'saveGleitzeitBuchung'),
            'get_jahreswechsel_data'         => Route::leitung(ZeiterfassungActions::class, 'getJahreswechselData'),
            'admin_edit_zeiterfassung'       => Route::angemeldet(ZeiterfassungActions::class, 'adminEditEntry'),
            'admin_delete_zeiterfassung'     => Route::angemeldet(ZeiterfassungActions::class, 'adminDeleteEntry'),
            'admin_add_zeiterfassung'        => Route::angemeldet(ZeiterfassungActions::class, 'adminAddEntry'),
            'zeiterfassung_papierkorb'       => Route::angemeldet(ZeiterfassungActions::class, 'papierkorbListe'),
            'zeiterfassung_wiederherstellen' => Route::angemeldet(ZeiterfassungActions::class, 'papierkorbWiederherstellen'),
            'load_wochenpruefung'            => Route::angemeldet(ZeiterfassungActions::class, 'loadWochenpruefung'),
            'save_wochenpruefung'            => Route::angemeldet(ZeiterfassungActions::class, 'saveWochenpruefung'),
            'load_tagespruefung'             => Route::angemeldet(ZeiterfassungActions::class, 'loadTagespruefung'),
            'save_tagespruefung'             => Route::angemeldet(ZeiterfassungActions::class, 'saveTagespruefung'),
        ];
    }
}
