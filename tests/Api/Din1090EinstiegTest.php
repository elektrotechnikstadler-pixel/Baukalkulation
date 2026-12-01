<?php

declare(strict_types=1);

namespace Tests\Api;

use Tests\Support\ApiClient;
use Tests\Support\ApiResponse;

/**
 * B2b (AP-20261119-sammel-aenderungen, DIN-1090-Einstieg härten): M5, M8 (DIN-Teil), L16.
 *
 * Beide Einstiege – `public/din1090_api.php` direkt und
 * `api.php?action=module&module=din1090&sub=…` (`modules/din1090/backend/Module.php`) –
 * laufen über denselben `Din1090Actions::dispatch()` und werden deshalb, wo sinnvoll,
 * parallel geprüft (Nachweis "beide Einstiege gleich gehärtet").
 */
final class Din1090EinstiegTest extends ApiTestCase
{
    /** Setzt einzelne Permission-Keys für eine Rolle (Admin-Session $this->api). */
    private function grantPermission(string $role, array $overrides): void
    {
        $perms = $this->assertOk($this->api->get('get_permissions'))['permissions'];
        foreach ($overrides as $key => $val) {
            $perms[$role][$key] = $val;
        }
        $this->assertOk($this->api->post('set_permissions', ['permissions' => $perms]));
    }

    private function assertDin1090Ok(ApiResponse $r): array
    {
        $this->assertSame(200, $r->status, $r->describe() . $this->server->errorLogTail());
        $json = $r->json();
        $this->assertTrue($json['ok'] ?? false, $r->describe());
        return $json;
    }

    private function saveProject(ApiClient $client, string $bezeichnung = 'Testprojekt'): int
    {
        // baustelleId mitsenden: Din1090Actions::saveProject() bindet ein fehlendes
        // Feld als '' (leerer String), was auf PostgreSQL an der bigint-Spalte
        // scheitert (Befund außerhalb des Plans, s. §3) – hier bewusst umgangen.
        $json = $this->assertDin1090Ok($client->din1090('save_project', ['bezeichnung' => $bezeichnung, 'baustelleId' => 1]));
        return (int) $json['id'];
    }

    // ── M5: anonym → 401 (beide Einstiege) ───────────────────────────────

    public function testAnonymIst401UeberDin1090ApiPhp(): void
    {
        $this->setupAdmin();
        $anon = $this->server->client();

        $r = $anon->din1090('list_projects');
        $this->assertSame(401, $r->status, $r->describe());
    }

    public function testAnonymIst401UeberModulWeg(): void
    {
        $this->setupAdmin();
        $anon = $this->server->client();

        $r = $anon->module('din1090', 'list_projects');
        $this->assertSame(401, $r->status, $r->describe());
    }

    // ── M5: Rollenwechsel invalidiert die laufende Session → 401, nicht
    // stillschweigend mit Default-Rolle "normal" weiter (L6-Kernbefund) ──

    public function testRollenwechselInvalidiertSessionUndLiefert401(): void
    {
        $this->setupAdmin();
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');
        // Vorher ok (canReadDin1090 Default true für 'normal') – belegt, dass die
        // Session bis hierhin gültig war und nicht etwa aus anderem Grund scheitert.
        $this->assertDin1090Ok($monteur->din1090('list_projects'));

        sleep(1); // sessionInvalidatedAt hat Sekundenauflösung, muss > _login_time liegen.
        $this->assertOk($this->api->post('set_role', ['username' => 'monteur', 'role' => 'master']));

        $r = $monteur->din1090('list_projects');
        $this->assertSame(
            401,
            $r->status,
            $r->describe() . ' – Session darf nach Rollenänderung nicht mit Default-Rolle "normal" weiterlaufen (L6)',
        );
    }

    // ── Tester-Hinweis B2b (Leitstand-Entscheidung 2026-12-01), Umsetzung B2d:
    // abgelaufene Session (Inaktivität) → 401, nicht stillschweigend mit leerer
    // Session weiterlaufen. Timeout-Minimum ist 5 Minuten (Auth::sessionTimeoutSeconds())
    // – statt real zu warten wird `_last_activity` in der Session-Datei direkt
    // zurückdatiert (kein Sleep nötig). ──

    public function testAbgelaufeneSessionIst401(): void
    {
        $sessionsDir = $this->sessionsDir();
        $vorher = glob($sessionsDir . DIRECTORY_SEPARATOR . 'sess_*') ?: [];

        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['session_timeout_minutes' => 5]));
        $this->assertDin1090Ok($this->api->din1090('list_projects')); // Session noch gültig, aktualisiert _last_activity

        // Die neu entstandene Session-Datei dieses Tests eindeutig per Existenz-Diff
        // bestimmen (filemtime() hat nur Sekundenauflösung – bei mehreren Tests im
        // selben Lauf reicht das nicht zum eindeutigen Zuordnen).
        $danach = glob($sessionsDir . DIRECTORY_SEPARATOR . 'sess_*') ?: [];
        $neu    = array_values(array_diff($danach, $vorher));
        $this->assertCount(1, $neu, 'Es muss genau eine neue Session-Datei für diesen Test entstehen.');

        $this->ageLastActivity($neu[0], 400); // > 5 Minuten (300 s) zurückdatieren, ohne zu warten

        $r = $this->api->din1090('list_projects');
        $this->assertSame(401, $r->status, $r->describe());
    }

    private function sessionsDir(): string
    {
        return dirname(rtrim($this->server->dataPath(), DIRECTORY_SEPARATOR)) . DIRECTORY_SEPARATOR . 'sessions';
    }

    /** Datiert `_last_activity` einer PHP-Session-Datei zurück
     *  (session.serialize_handler=php: `key|i:<unix-ts>;`), ohne real zu warten. */
    private function ageLastActivity(string $datei, int $sekunden): void
    {
        $inhalt  = (string) file_get_contents($datei);
        $neu  = preg_replace_callback(
            '/_last_activity\|i:(\d+);/',
            fn($m) => '_last_activity|i:' . max(0, (int) $m[1] - $sekunden) . ';',
            $inhalt,
            1,
        );
        $this->assertNotNull($neu, 'Session-Datei enthielt kein `_last_activity`.');
        $this->assertNotSame($inhalt, $neu, 'Session-Datei enthielt kein `_last_activity` zum Zurückdatieren.');
        file_put_contents($datei, $neu);
    }

    // ── M5: mustChangePassword → 403 (identisch mit api.php) ─────────────

    public function testMustChangePasswordIst403(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('add_user', ['username' => 'neuling', 'password' => 'Start-Pass-1', 'role' => 'normal']));
        $client = $this->server->client();
        $this->assertOk($client->post('login', ['username' => 'neuling', 'password' => 'Start-Pass-1']));

        $r = $client->din1090('list_projects');
        $this->assertSame(403, $r->status, $r->describe());
        $this->assertTrue($r->json()['mustChangePassword'] ?? false, $r->describe());

        // B2c (E-075, 2. Auftreten): dieselbe Sperre muss auch über
        // action=module&module=din1090 greifen (ModuleLoader-Dispatch lag vorher
        // VOR der mustChangePassword-Prüfung in api.php).
        $rModul = $client->module('din1090', 'list_projects');
        $this->assertSame(403, $rModul->status, $rModul->describe());
        $this->assertTrue($rModul->json()['mustChangePassword'] ?? false, $rModul->describe());
    }

    // ── M5: Lizenz-Gate (wie ModuleLoader::userHasAccess()); feature_enabled('din1090')
    // selbst ist in dieser Testumgebung nicht abschaltbar (is_file()-Prüfung auf die
    // stets vorhandene Moduldatei) – analog zur bereits in B2a akzeptierten Lücke bei
    // M2/send_din1090 (require_feature ebenfalls ungetestet für den Flag-aus-Fall) ──

    public function testOhneDin1090LizenzIst403(): void
    {
        $this->setupAdmin();
        file_put_contents($this->server->dataPath('license.json'), json_encode([
            'tier'    => 'professional',
            'modules' => ['lager'], // din1090 bewusst nicht enthalten
        ]));

        $r = $this->api->din1090('list_projects');
        $this->assertSame(403, $r->status, $r->describe());
    }

    // ── M8/L16: ohne canReadDin1090 → HTTP 403 (vorher 200 mit ok:false) ──

    public function testOhneCanReadDin1090Ist403UeberDin1090ApiPhp(): void
    {
        $this->setupAdmin();
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $this->grantPermission('normal', ['canReadDin1090' => false]);

        $r = $monteur->din1090('list_projects');
        $this->assertSame(403, $r->status, $r->describe());
        $this->assertFalse($r->json()['ok'] ?? true, $r->describe());
    }

    public function testOhneCanReadDin1090Ist403UeberModulWeg(): void
    {
        $this->setupAdmin();
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $this->grantPermission('normal', ['canReadDin1090' => false]);

        $r = $monteur->module('din1090', 'list_projects');
        $this->assertSame(403, $r->status, $r->describe());
        $this->assertFalse($r->json()['ok'] ?? true, $r->describe());
    }

    // ── M8/L16: Schreib-sub ohne canWriteDin1090 → 403 (beide Einstiege) ──

    public function testOhneCanWriteDin1090BeiSchreibSubIst403UeberDin1090ApiPhp(): void
    {
        $this->setupAdmin();
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');
        // canReadDin1090 Default true, canWriteDin1090 Default false für 'normal'.

        $r = $monteur->din1090('save_project', ['bezeichnung' => 'Fremdversuch']);
        $this->assertSame(403, $r->status, $r->describe());
        $this->assertFalse($r->json()['ok'] ?? true, $r->describe());
    }

    public function testOhneCanWriteDin1090BeiSchreibSubIst403UeberModulWeg(): void
    {
        $this->setupAdmin();
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');

        $r = $monteur->module('din1090', 'save_project', ['bezeichnung' => 'Fremdversuch']);
        $this->assertSame(403, $r->status, $r->describe());
        $this->assertFalse($r->json()['ok'] ?? true, $r->describe());
    }

    // ── M8/L6: Schreib-sub per GET mit Recht → 405 statt Ausführung,
    // Datensatz bleibt tatsächlich erhalten (GET-Merge wäre sonst wirksam) ──

    public function testSchreibSubPerGetMitRechtIst405UndProjektBleibtErhalten(): void
    {
        $this->setupAdmin();
        $id = $this->saveProject($this->api, 'Nicht löschbar per GET');

        $r = $this->api->skript('GET', 'din1090_api.php', ['sub' => 'delete_project', 'id' => $id]);
        $this->assertSame(405, $r->status, $r->describe());
        $this->assertSame('POST', $r->header('allow'), $r->describe());

        $check = $this->assertDin1090Ok($this->api->din1090('get_project', ['id' => $id]));
        $this->assertNotNull($check['data'], 'Projekt darf nach dem abgelehnten GET nicht gelöscht worden sein.');
        $this->assertSame($id, (int) $check['data']['id']);
    }

    public function testLeseSubPerGetBleibt200(): void
    {
        $this->setupAdmin();
        $this->saveProject($this->api);

        $r = $this->api->skript('GET', 'din1090_api.php', ['sub' => 'list_projects']);
        $this->assertSame(200, $r->status, $r->describe());
    }

    // ── Tester-Hinweis B2b, Umsetzung B2d: Positivtest zum GET-405-Test oben –
    // `delete_project` löscht per POST tatsächlich (Gegenprobe, dass die 405-
    // Ablehnung oben nicht etwa generell nichts löscht). ──

    public function testDeleteProjectPerPostLoeschtTatsaechlich(): void
    {
        $this->setupAdmin();
        $id = $this->saveProject($this->api, 'Per POST löschbar');

        $this->assertDin1090Ok($this->api->din1090('delete_project', ['id' => $id]));

        $check = $this->assertDin1090Ok($this->api->din1090('get_project', ['id' => $id]));
        $this->assertNull($check['data'], 'Projekt muss nach `delete_project` per POST gelöscht sein.');
    }

    // ── Positivfälle ──────────────────────────────────────────────────

    public function testNormalMitDefaultrechtenBehaeltLesezugriff(): void
    {
        $this->setupAdmin();
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');

        $this->assertDin1090Ok($monteur->din1090('list_projects'));
    }

    public function testSchreiberKannPerPostSpeichern(): void
    {
        $this->setupAdmin();
        $meister = $this->createActiveUser('meister', 'Meister-Pass-1', 'master');

        $r = $meister->din1090('save_project', ['bezeichnung' => 'Von Meister angelegt', 'baustelleId' => 1]);
        $this->assertSame(200, $r->status, $r->describe());
        $this->assertTrue($r->json()['ok'] ?? false, $r->describe());
    }
}
