<?php

declare(strict_types=1);

namespace App\Api\Routen;

use App\Api\Route;
use App\Api\RoutenGruppe;
use App\Handlers\SollzeitActions;
use App\Handlers\ZeitBuchungsabgleichActions;
use App\Handlers\ZeiterfassungActions;
use App\Handlers\ZeitPapierkorbActions;
use App\Handlers\ZeitPruefungActions;

/** Zeiterfassung, Sollzeiten, Gleitzeit, Prüfungen. */
final class ZeiterfassungRouten implements RoutenGruppe
{
    public static function routen(): array
    {
        return [
            'save_zeiterfassung'             => Route::angemeldet(ZeiterfassungActions::class, 'save'),
            'load_zeiterfassung'             => Route::angemeldet(ZeiterfassungActions::class, 'load'),
            'load_all_zeiterfassung'         => Route::angemeldet(ZeiterfassungActions::class, 'loadAll'),
            'reconcile_bookings'             => Route::leitung(ZeitBuchungsabgleichActions::class, 'reconcileBookings'),
            'diagnose_fehlbuchungen'         => Route::leitung(ZeitBuchungsabgleichActions::class, 'diagnoseFehlbuchungen'),
            'get_zeiterfassung_historie'     => Route::angemeldet(ZeiterfassungActions::class, 'getHistorie'),
            'repair_booking'                 => Route::leitung(ZeitBuchungsabgleichActions::class, 'repairBooking'),
            'repair_bookings_bulk'           => Route::leitung(ZeitBuchungsabgleichActions::class, 'repairBookingsBulk'),
            'set_sollstunden'                => Route::leitung(SollzeitActions::class, 'setSollstunden'),
            'get_sollstunden'                => Route::leitung(SollzeitActions::class, 'getSollstunden'),
            'set_sollstunden_tag'            => Route::leitung(SollzeitActions::class, 'setSollstundenTag'),
            'set_soll_tage_woche'            => Route::leitung(SollzeitActions::class, 'setSollTageWoche'),
            'set_urlaubstage'                => Route::leitung(SollzeitActions::class, 'setUrlaubstage'),
            'get_sollstunden_extended'       => Route::leitung(SollzeitActions::class, 'getSollstundenExtended'),
            'auto_import_stunden'            => Route::admin(ZeiterfassungActions::class, 'autoImport'),
            'get_user_sollstunden'           => Route::angemeldet(SollzeitActions::class, 'getUserSollstunden'),
            'get_gleitzeitkonto_buchungen'   => Route::angemeldet(SollzeitActions::class, 'getGleitzeitBuchungen'),
            'save_gleitzeitkonto_buchung'    => Route::angemeldet(SollzeitActions::class, 'saveGleitzeitBuchung'),
            'get_jahreswechsel_data'         => Route::leitung(ZeiterfassungActions::class, 'getJahreswechselData'),
            'admin_edit_zeiterfassung'       => Route::angemeldet(ZeiterfassungActions::class, 'adminEditEntry'),
            'admin_delete_zeiterfassung'     => Route::angemeldet(ZeiterfassungActions::class, 'adminDeleteEntry'),
            'admin_add_zeiterfassung'        => Route::angemeldet(ZeiterfassungActions::class, 'adminAddEntry'),
            'zeiterfassung_papierkorb'       => Route::angemeldet(ZeitPapierkorbActions::class, 'papierkorbListe'),
            'zeiterfassung_wiederherstellen' => Route::angemeldet(ZeitPapierkorbActions::class, 'papierkorbWiederherstellen'),
            'load_wochenpruefung'            => Route::angemeldet(ZeitPruefungActions::class, 'loadWochenpruefung'),
            'save_wochenpruefung'            => Route::angemeldet(ZeitPruefungActions::class, 'saveWochenpruefung'),
            'load_tagespruefung'             => Route::angemeldet(ZeitPruefungActions::class, 'loadTagespruefung'),
            'save_tagespruefung'             => Route::angemeldet(ZeitPruefungActions::class, 'saveTagespruefung'),
        ];
    }
}
