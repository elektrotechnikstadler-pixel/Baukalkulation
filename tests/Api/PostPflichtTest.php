<?php

declare(strict_types=1);

namespace Tests\Api;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ApiResponse;

/**
 * B2c (AP-20261119-sammel-aenderungen, POST-Pflicht für Schreibaktionen): M6, M7, M8
 * (Modul-Teil lager/aufmass/vde0100), L5, L12.
 *
 * (a) Klassifizierungs-Wächter: jede Route aus `public/api.php` steht in genau einer der
 *     drei Listen unten – eine neue, nicht eingeordnete Route lässt den Test rot werden.
 * (b) L5-Gruppe vollständig + eine repräsentative Schreibaktion je Handler: GET → 405
 *     (`Allow: POST`), POST bleibt funktionsfähig (nicht 405).
 * (c) M6 (`clear_archive`/`repair_archiv_projekte`): Vorschau per GET bleibt 200,
 *     `confirm=1` nur noch per POST.
 * (d) Modul-Schreib-subs (lager/aufmass/vde0100): je ein Beispiel per GET → 405.
 * (e) Korrekturrunde 1 (E-094): Verhaltensprüfung statt nur Einordnung – GET mit
 *     Admin auf JEDE Aktion aus SCHREIBEND (nicht nur L5/repräsentativ) sowie auf
 *     jeden Modul-Schreib-sub aus den `dispatch`-Zweigen → 405. Eine Admin-Session
 *     je Testmethode (kein Re-Setup je Aktion).
 * (f) Korrekturrunde 1 (E-094): `get_wochenplan_cal_token` – GET mit `users` (auch
 *     als Nicht-Array) → 405, gespeicherter Filter bleibt unverändert.
 *
 * mustChangePassword über den Modul-Weg: siehe `Din1090EinstiegTest::testMustChangePasswordIst403`
 * (dort um den Modul-Weg ergänzt, E-075 2. Auftreten) – nicht hier dupliziert.
 */
final class PostPflichtTest extends ApiTestCase
{
    /**
     * Zustandsändernde `public/api.php`-Aktionen: `Auth::requirePost()` greift (405 ohne POST).
     * Reihenfolge/Gruppierung wie im Arbeitspaket (L5 zuerst, dann Rest je Handler-Datei).
     */
    private const SCHREIBEND = [
        // L5 (vorher per GET auslösbar – Major)
        'trigger_erinnerung', 'trigger_material_erinnerung', 'trigger_backup_email',
        'trigger_stundenauswertung_email', 'auto_import_stunden', 'archive_all_schnellnotizen',
        'datanorm_clear', 'datanorm_reindex', 'metallprofile_auto_update', 'hicad_import',
        'backup_create',
        // M6 (Vorschau per GET bleibt, confirm=1 nur POST – siehe GET_AUSNAHME-Kommentar unten)
        'repair_archiv_projekte', 'clear_archive',
        // AuthActions
        'setup', 'login', 'change_password', 'logout', // logout seit AP-02 nur POST
        // UserActions
        'add_user', 'delete_user', 'set_role', 'set_kuerzel', 'set_personalnummer',
        'set_visibility', 'set_show_in_zeitverwaltung', 'set_show_in_wochenplanung',
        'admin_reset_password', 'unlock_user', 'set_subunternehmer', 'set_stunden_kategorie',
        'set_theme', 'save_user_profile',
        // DataActions
        'save', 'project_heartbeat', 'restore', 'backup_upload', 'backup_upload_replace',
        // SystemJobActions
        'system_einstellungen_speichern', 'job_anfordern', 'ueberwachung_testmail',
        'nas_verbindung_testen', 'secret_key_anzeigen',
        // HintergrundActions (AP-06)
        'hintergrund_neustart', 'hintergrund_abbrechen',
        // EmailActions
        'send_vde', 'send_rechnung', 'send_angebot', 'send_din1090', 'test_smtp',
        // BaustelleActions
        'archive_baustelle', 'upload_archive_json', 'upload_archive_all', 'reimport_baustelle',
        'delete_archive', 'mark_ordered', 'archive_offenes_material', 'toggle_auswertung_flag',
        'save_sub_sort_order', 'move_position',
        // ZeiterfassungActions
        'save_zeiterfassung', 'repair_booking', 'repair_bookings_bulk', 'set_sollstunden',
        'set_sollstunden_tag', 'set_soll_tage_woche', 'set_urlaubstage',
        'save_gleitzeitkonto_buchung', 'admin_edit_zeiterfassung', 'admin_delete_zeiterfassung',
        'admin_add_zeiterfassung', 'save_wochenpruefung', 'save_tagespruefung',
        'zeiterfassung_wiederherstellen',
        // PlanActions
        'save_wochenplanung', 'save_schnellnotiz', 'update_schnellnotiz', 'archive_schnellnotiz',
        'delete_schnellnotiz',
        // TerminActions
        'save_termin', 'delete_termin',
        // DashboardActions
        'save_dashboard_item', 'delete_dashboard_item', 'update_dashboard_item_status',
        'update_dashboard_sort',
        // GruppenActions
        'save_gruppe', 'delete_gruppe',
        // CrudActions
        'save_kunde', 'delete_kunde', 'dsgvo_delete_kunde', 'add_dienstleister',
        'edit_dienstleister', 'delete_dienstleister', 'save_rechnung', 'delete_rechnung',
        // FileActions
        'upload_file', 'delete_file', 'rename_file', 'move_file', 'save_generated_file',
        'save_tagebuch_export', 'save_weekly_export', 'save_tagesbericht',
        // AdminActions
        'set_permissions', 'save_settings', 'upload_logo', 'save_storage_paths', 'update_start',
        // Erinnerungen (AdminActions)
        'save_erinnerung_settings', 'ma_stundenmail_senden',
        // CatalogActions
        'datanorm_upload', 'metallzuschlag_set', 'ai_scan_material', 'ai_list_models',
        // OciActions
        'oci_save_lieferant', 'oci_delete_lieferant',
    ];

    /**
     * Dokumentierte GET-Ausnahmen (idempotent/lesend ODER nur im Flag-Fall schreibend,
     * siehe Kommentar je Eintrag) – Ausgangspunkt M7/AP-20261119-sammel-aenderungen.
     */
    private const GET_AUSNAHME = [
        'project_presence',         // script.js:1681 – reiner Read
        'oci_prepare', 'oci_start', 'oci_hook', // Punchout-Flow (Browser-Navigation/Lieferanten-POST)
        'metallzuschlag_auto_fetch', // nur mit force schreibend (dann Auth::requirePost())
        'update_check',              // nur mit force schreibend (dann Auth::requirePost())
        'get_wochenplan_cal_token',   // nur mit `users` schreibend (dann Auth::requirePost())
        // GET: Admin-Leseabruf des bestehenden Anzeige-Links ohne ihn zu erneuern;
        // nur mit POST wird ein neues Token erzeugt/das alte ersetzt (dann Auth::requirePost()).
        'get_wochenplan_display_token',
        'metallprofile_catalog', 'list_files', 'load_kunden', 'datanorm_status',
        'backup_download', 'download_archive_excel', 'download_archive_json',
        'download_archive_all',
        'export_wochenplan_ical',    // anonymer Kalender-Feed (Token statt Session)
    ];

    /** Rein lesende Aktionen (nie zustandsändernd) – GET bleibt uneingeschränkt erlaubt. */
    private const LESEND = [
        'check', 'list_users', 'list_users_basic', 'get_user_profile', 'load', 'backups',
        'system_jobs_status', 'job_auftrag_status', 'system_hinweise', 'ueber', 'list_archive',
        'search_archive', 'view_archive', 'load_auswertung_archives', 'load_zeiterfassung',
        'load_all_zeiterfassung', 'zeiterfassung_papierkorb', 'reconcile_bookings', 'diagnose_fehlbuchungen',
        'get_zeiterfassung_historie', 'get_sollstunden', 'get_sollstunden_extended',
        'get_user_sollstunden', 'get_gleitzeitkonto_buchungen', 'get_jahreswechsel_data',
        'load_wochenpruefung', 'load_tagespruefung', 'load_wochenplanung',
        'load_wochenplanung_display', 'load_schnellnotizen', 'load_termine', 'load_dashboard',
        'load_gruppen', 'load_gruppen_for_user', 'export_kunde', 'list_dienstleister',
        'list_rechnungen', 'download_file', 'get_permissions', 'load_settings', 'get_logo',
        'get_storage_paths', 'browse_directory', 'download_audit_log', 'system_info',
        'update_status', 'erinnerung_log', 'load_erinnerung_settings', 'ma_stundenmail_vorschau', 'datanorm_search',
        'metallzuschlag_get', 'hicad_list', 'material_top_used', 'export_inform_csv',
        'subunternehmer_report', 'generate_zugferd', 'render_beleg_pdf', 'oci_list_lieferanten',
        'load_kunden_namen', 'hintergrund_status', 'hintergrund_liste',
    ];

    // ── (a) Klassifizierungs-Wächter ─────────────────────────────────────────

    public function testJedeApiRouteIstGenauEinmalKlassifiziert(): void
    {
        $routen = $this->routenAusApiPhp();
        $klassen = [self::SCHREIBEND, self::GET_AUSNAHME, self::LESEND];
        $alle = array_merge(...$klassen);

        $mehrfach = array_keys(array_filter(array_count_values($alle), fn($c) => $c > 1));
        $this->assertSame([], $mehrfach, 'Route(n) in mehr als einer Liste: ' . implode(', ', $mehrfach));

        $neu = array_values(array_diff($routen, $alle));
        $this->assertSame([], $neu, 'Neue, nicht klassifizierte Route(n) in public/api.php: ' . implode(', ', $neu));

        $veraltet = array_values(array_diff($alle, $routen));
        $this->assertSame([], $veraltet, 'Klassifizierte Route(n) existieren nicht mehr in public/api.php: ' . implode(', ', $veraltet));
    }

    /** @return list<string> */
    private function routenAusApiPhp(): array
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/public/api.php');
        $marker = '$routes = [';
        $start = strpos($src, $marker) + strlen($marker);
        $end = strpos($src, "\n];", $start);
        $block = substr($src, $start, $end - $start);
        preg_match_all("/'([a-z0-9_]+)'\\s*=>\\s*\\[/", $block, $m);
        return array_values(array_unique($m[1]));
    }

    // ── (b) L5-Gruppe + repräsentative Schreibaktion je Handler ─────────────

    private function assertGetIst405MitAllowPost(string $action, array $query = []): ApiResponse
    {
        $r = $this->api->get($action, $query);
        $this->assertSame(405, $r->status, $r->describe());
        $this->assertSame('POST', $r->header('allow'), $r->describe());
        return $r;
    }

    /** @return array<string,array{0:string,1:array,2:array}> */
    public static function l5Gruppe(): array
    {
        return [
            'trigger_erinnerung'                 => ['trigger_erinnerung', [], []],
            'trigger_material_erinnerung'         => ['trigger_material_erinnerung', [], []],
            'trigger_backup_email'                => ['trigger_backup_email', [], []],
            'trigger_stundenauswertung_email'     => ['trigger_stundenauswertung_email', [], []],
            'auto_import_stunden'                 => ['auto_import_stunden', [], []],
            'archive_all_schnellnotizen'          => ['archive_all_schnellnotizen', [], []],
            'datanorm_clear'                      => ['datanorm_clear', [], []],
            'datanorm_reindex'                    => ['datanorm_reindex', [], []],
            'metallprofile_auto_update'           => ['metallprofile_auto_update', [], []],
            'hicad_import'                        => ['hicad_import', [], []],
            'backup_create'                       => ['backup_create', [], []],
        ];
    }

    #[DataProvider('l5Gruppe')]
    public function testL5GruppeGetIst405(string $action, array $body, array $query): void
    {
        $this->setupAdmin();
        $this->assertGetIst405MitAllowPost($action, $query);

        $post = $this->api->post($action, $body, $query);
        $this->assertNotSame(405, $post->status, $post->describe());
        // Korrekturrunde 1 (E-094): ein Serverfehler wäre hier ebenfalls "≠ 405"
        // und darf den Positivtest nicht grün machen.
        $this->assertLessThan(500, $post->status, $post->describe());
    }

    /** @return array<string,array{0:string,1:array,2:array}> Eine Schreibaktion je Handler-Datei. */
    public static function repraesentativeSchreibaktionJeHandler(): array
    {
        return [
            'AuthActions::changePassword'        => ['change_password', ['old' => self::ADMIN_PASS, 'new' => 'Admin-Neu-123'], []],
            'UserActions::setTheme'              => ['set_theme', ['theme' => 'dark'], []],
            'DataActions::projectHeartbeat'      => ['project_heartbeat', ['baustelleId' => 0], []],
            'SystemJobActions::auftragAnfordern'  => ['job_anfordern', ['job' => 'sicherung'], []],
            'EmailActions::sendRechnung'          => ['send_rechnung', ['rechnungId' => 999999, 'to' => 'kunde@example.com'], []],
            'BaustelleActions::archiveOffenesMaterial' => ['archive_offenes_material', ['excelBase64' => base64_encode('x')], []],
            'ZeiterfassungActions::setSollstunden' => ['set_sollstunden', ['username' => self::ADMIN_USER, 'sollstunden' => 8], []],
            'PlanActions::saveWochenplanung'      => ['save_wochenplanung', ['plan' => []], []],
            'TerminActions::saveTermin'           => ['save_termin', ['titel' => 'Test', 'datum' => '2026-01-01'], []],
            // Korrekturrunde 1 (E-094): `linkTyp` explizit mitgeben – ohne das Feld
            // greift `DashboardActions::saveItem()` auf `$this->body['linkTyp']`
            // zu, obwohl der Schlüssel fehlt (Undefined-Array-Key-Warning → 500,
            // vorbestehend, nicht Teil dieser Korrekturrunde/B2c).
            'DashboardActions::saveItem'          => ['save_dashboard_item', ['titel' => 'Test', 'linkTyp' => ''], []],
            'GruppenActions::save'                => ['save_gruppe', ['name' => 'Testgruppe'], []],
            'CrudActions::saveKunde'              => ['save_kunde', ['nachname' => 'Testkunde'], []],
            'FileActions::saveWeeklyExport'       => ['save_weekly_export', ['content' => base64_encode('x'), 'fileName' => 'test.xlsx'], []],
            'AdminActions::saveSettingsAction'    => ['save_settings', [], []],
            'CatalogActions::metallzuschlagSet'   => ['metallzuschlag_set', ['delNotierung' => 500], []],
            'AiActions::scanMaterial'             => ['ai_scan_material', ['mimeType' => 'image/jpeg', 'data' => base64_encode('x')], []],
            'OciActions::saveLieferant'           => ['oci_save_lieferant', ['name' => 'Testlieferant', 'url' => 'https://example.com/oci'], []],
        ];
    }

    #[DataProvider('repraesentativeSchreibaktionJeHandler')]
    public function testRepraesentativeSchreibaktionJeHandlerGetIst405(string $action, array $body, array $query): void
    {
        $this->setupAdmin();
        $this->assertGetIst405MitAllowPost($action, $query);

        $post = $this->api->post($action, $body, $query);
        $this->assertNotSame(405, $post->status, $post->describe());
        // Korrekturrunde 1 (E-094): ein Serverfehler wäre hier ebenfalls "≠ 405"
        // und darf den Positivtest nicht grün machen.
        $this->assertLessThan(500, $post->status, $post->describe());
    }

    // ── (c) M6: clear_archive / repair_archiv_projekte ──────────────────────

    public function testClearArchiveVorschauPerGetBleibt200UndConfirmNurPost(): void
    {
        $this->setupAdmin();

        $vorschau = $this->assertOk($this->api->get('clear_archive'));
        $this->assertTrue($vorschau['dryRun']);

        $this->assertGetIst405MitAllowPost('clear_archive', ['confirm' => 1]);

        $ausgefuehrt = $this->assertOk($this->api->post('clear_archive', [], ['confirm' => 1]));
        $this->assertFalse($ausgefuehrt['dryRun']);
    }

    public function testRepairArchivProjekteVorschauPerGetBleibt200UndConfirmNurPost(): void
    {
        $this->setupAdmin();

        $vorschau = $this->assertOk($this->api->get('repair_archiv_projekte'));
        $this->assertTrue($vorschau['dryRun']);

        $this->assertGetIst405MitAllowPost('repair_archiv_projekte', ['confirm' => 1]);

        $ausgefuehrt = $this->assertOk($this->api->post('repair_archiv_projekte', [], ['confirm' => 1]));
        $this->assertFalse($ausgefuehrt['dryRun']);
    }

    // ── (d) Modul-Schreib-subs: je ein Beispiel per GET → 405 ───────────────

    public function testLagerSchreibSubPerGetIst405(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['modul_lager' => true]));

        $r = $this->api->get('module', ['module' => 'lager', 'sub' => 'ort_save']);
        $this->assertSame(405, $r->status, $r->describe());
        $this->assertSame('POST', $r->header('allow'), $r->describe());

        $post = $this->api->module('lager', 'ort_save', ['name' => 'Testlager']);
        $this->assertNotSame(405, $post->status, $post->describe());
        $this->assertLessThan(500, $post->status, $post->describe());
    }

    public function testAufmassSchreibSubPerGetIst405(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['modul_aufmass' => true]));

        $r = $this->api->get('module', ['module' => 'aufmass', 'sub' => 'save']);
        $this->assertSame(405, $r->status, $r->describe());
        $this->assertSame('POST', $r->header('allow'), $r->describe());

        $post = $this->api->module('aufmass', 'save', []);
        $this->assertNotSame(405, $post->status, $post->describe());
        $this->assertLessThan(500, $post->status, $post->describe());
    }

    public function testVde0100SchreibSubPerGetIst405(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['modul_vde0100' => true]));

        $r = $this->api->get('module', ['module' => 'vde0100', 'sub' => 'protokoll_save']);
        $this->assertSame(405, $r->status, $r->describe());
        $this->assertSame('POST', $r->header('allow'), $r->describe());

        $post = $this->api->module('vde0100', 'protokoll_save', []);
        $this->assertNotSame(405, $post->status, $post->describe());
        $this->assertLessThan(500, $post->status, $post->describe());
    }

    // ── (e) Korrekturrunde 1 (E-094): Verhaltensprüfung über ALLE SCHREIBEND-Aktionen ──

    /**
     * Query-Überschreibungen für Aktionen, die `requirePost()` nur bedingt aufrufen
     * (M6: erst `confirm=1` löst das Schreiben aus) bzw. ein über Body/Query
     * adressiertes Objekt brauchen, um nicht schon vorher mit 404 abzubrechen
     * (`update_schnellnotiz` liest `id` bewusst auch aus `$_GET`, siehe
     * `PlanActions::updateSchnellnotiz`) – wird unten vor der Schleife mit der ID
     * einer eigens angelegten Notiz ergänzt.
     * @var array<string,array<string,mixed>>
     */
    private const SCHREIBEND_QUERY_UEBERSCHREIBUNGEN = [
        'repair_archiv_projekte' => ['confirm' => 1],
        'clear_archive'          => ['confirm' => 1],
    ];

    /**
     * (e) Korrekturrunde 1 (E-094): Der Klassifizierungs-Wächter oben prüft nur
     * die Einordnung, nicht ob `requirePost()` tatsächlich aufgerufen wird. Hier:
     * GET mit Admin (reicht für jede SCHREIBEND-Aktion – `requireRole`/`canDo`
     * lassen Admin immer durch) auf JEDE der aktuell 108 Aktionen → 405 +
     * `Allow: POST`. Fehlt `requirePost()` bei einer Aktion (neu oder entfernt),
     * wird dieser Test rot. Eine einzige Admin-Session für den gesamten Lauf.
     *
     * Eine Ausnahmeliste für Aktionen, die vor der Methodenprüfung bewusst mit
     * 400/404 abbrechen (Objekt nur über den Body adressiert), ist nicht nötig:
     * grep-Nachweis über alle `requirePost()`-Aufrufe in `src/Handlers` und den
     * Modul-`dispatch`-Zweigen zeigt, dass jeder Aufruf unmittelbar nach der
     * Rechteprüfung steht, vor jeder Body-/Parameterprüfung – bis auf
     * `update_schnellnotiz` (`PlanActions`), das `id` bewusst auch aus `$_GET`
     * liest; dafür wird unten eine echte Notiz angelegt, statt die Aktion zu
     * überspringen.
     */
    public function testAlleSchreibendenAktionenGetIst405(): void
    {
        $this->setupAdmin();
        // Für `update_schnellnotiz`: echte Notiz anlegen, damit das GET nicht
        // schon vorher mit 404 abbricht (siehe Query-Überschreibung unten).
        $notiz = $this->assertOk($this->api->post('save_schnellnotiz', ['text' => 'Testnotiz']));
        $queryUeberschreibungen = self::SCHREIBEND_QUERY_UEBERSCHREIBUNGEN + [
            'update_schnellnotiz' => ['id' => $notiz['note']['id']],
        ];

        foreach (self::SCHREIBEND as $action) {
            $query = $queryUeberschreibungen[$action] ?? [];
            $this->assertGetIst405MitAllowPost($action, $query);
        }
    }

    /** Schreib-Subs je Modul, direkt aus den `dispatch`-Zweigen (Korrekturrunde 1, E-094). */
    private const MODUL_SCHREIBEND = [
        'lager'   => ['ort_save', 'ort_delete', 'artikel_save', 'artikel_delete', 'buchung'],
        'aufmass' => ['save', 'delete', 'status', 'uebernehmen'],
        'vde0100' => [
            'protokoll_save', 'protokoll_delete', 'protokoll_fixieren', 'protokoll_kopieren',
            'protokoll_save_pruefdatum', 'gebaeude_save', 'gebaeude_delete', 'verteiler_save',
            'verteiler_delete', 'verteiler_ki_scan', 'verteiler_ki_import', 'rcd_save',
            'rcd_delete', 'sicherung_save', 'sicherung_delete', 'template_save',
            'template_delete', 'template_insert', 'messgeraet_import',
        ],
    ];

    /**
     * (e) Korrekturrunde 1 (E-094): dieselbe Verhaltensprüfung wie oben, aber für
     * alle 27 Modul-Schreib-subs aus den `dispatch`-Zweigen (statt nur je einem
     * Beispiel in (d)). Eine einzige Admin-Session, Module einmal vorab aktiviert.
     */
    public function testAlleModulSchreibSubsGetIst405(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', [
            'modul_lager' => true, 'modul_aufmass' => true, 'modul_vde0100' => true,
        ]));

        foreach (self::MODUL_SCHREIBEND as $modul => $subs) {
            foreach ($subs as $sub) {
                $r = $this->api->get('module', ['module' => $modul, 'sub' => $sub]);
                $this->assertSame(405, $r->status, "{$modul}.{$sub}: " . $r->describe());
                $this->assertSame('POST', $r->header('allow'), "{$modul}.{$sub}: " . $r->describe());
            }
        }
    }

    // ── (f) Korrekturrunde 1 (E-094): PlanActions.php:142 vs. 156 ───────────

    /**
     * `requirePost()` hing an `is_array($reqUsers)`, das Speichern (Zeile 156)
     * schon an `$reqUsers !== null` – ein GET mit Body `{"users":"x"}` (kein
     * Array) überschrieb den Filter ohne POST. Nach der Korrektur greift
     * dieselbe Bedingung (`!== null`) für beide: GET mit `users` → 405, der
     * gespeicherte Filter bleibt unverändert.
     */
    public function testGetWochenplanCalTokenMitUsersAlsStringGetIst405UndFilterUnveraendert(): void
    {
        $this->setupAdmin();
        $vorher = $this->assertOk($this->api->post('get_wochenplan_cal_token', ['users' => [self::ADMIN_USER]]));

        $r = $this->api->getRaw('get_wochenplan_cal_token', ['users' => 'x']);
        $this->assertSame(405, $r->status, $r->describe());
        $this->assertSame('POST', $r->header('allow'), $r->describe());

        $nachher = $this->assertOk($this->api->get('get_wochenplan_cal_token'));
        $this->assertSame($vorher['filterUsers'], $nachher['filterUsers'], 'Filter darf sich durch das abgelehnte GET nicht geändert haben.');
    }
}
