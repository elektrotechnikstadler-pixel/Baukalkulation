<?php

declare(strict_types=1);

namespace Tests\Api;

use App\Services\Hintergrund\Warteschlange;

/**
 * AP-06: Langläufer außerhalb des Web-Requests – Warteschlange, Arbeiter (Kindprozess je Auftrag),
 * Wiederholung, Zeitlimit, Absturz, Abbruch, Neustart, Sichtbarkeit und umgestellte Aktionen.
 */
final class HintergrundAuftraegeTest extends ApiTestCase
{
    private const SCAN = ['mimeType' => 'image/png', 'data' => 'iVBORw0KGgo=', 'hintergrund' => true];

    private function grantPermission(string $role, array $overrides): void
    {
        $perms = $this->assertOk($this->api->get('get_permissions'))['permissions'];
        foreach ($overrides as $key => $val) {
            $perms[$role][$key] = $val;
        }
        $this->assertOk($this->api->post('set_permissions', ['permissions' => $perms]));
    }

    /** Testauftrag direkt einreihen (Typ „test“ gibt es nur mit BK_HINTERGRUND_TESTAUFGABEN=1). */
    private function testAuftrag(array $payload, string $von = self::ADMIN_USER): string
    {
        $pdo = $this->server->db();
        $schlange = new Warteschlange($pdo, $this->server->dataPath('hintergrund'));
        putenv('BK_HINTERGRUND_TESTAUFGABEN=1');
        try {
            return $schlange->einreihen('test', $payload, $von);
        } finally {
            putenv('BK_HINTERGRUND_TESTAUFGABEN');
        }
    }

    public function testKiBelegScanLaeuftImHintergrundUndLiefertPositionen(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => 'fake-ok']));

        $start = $this->assertStatus(202, $this->api->post('ai_scan_material', self::SCAN));
        $id = $start['auftragId'];
        $wartend = $this->assertOk($this->api->get('hintergrund_status', ['id' => $id]))['auftrag'];
        self::assertSame('wartend', $wartend['status']);
        self::assertArrayNotHasKey('ergebnis', $wartend);
        self::assertArrayNotHasKey('payload', $wartend);

        $auftrag = $this->hintergrundAbarbeiten($id);

        self::assertSame('fertig', $auftrag['status'], json_encode($auftrag) . $this->server->errorLogTail());
        self::assertSame(100, $auftrag['fortschritt']);
        self::assertSame('netto', $auftrag['ergebnis']['preisbasis']);
        self::assertCount(2, $auftrag['ergebnis']['items']);
        self::assertSame('NYM-J 3x1,5 Ring 100 m', $auftrag['ergebnis']['items'][0]['bezeichnung']);
        self::assertEqualsWithDelta(0.055, $auftrag['ergebnis']['items'][1]['ek'], 0.0001, 'Preis je 100 Stk auf 1 Stk umgerechnet');
        self::assertSame('Elektro Großhandel Muster GmbH', $auftrag['ergebnis']['absender']['firma']);
        self::assertStringNotContainsString('fake-ok', json_encode($auftrag));
        $row = $this->server->db()->query("SELECT payload FROM hintergrund_auftraege WHERE id = '{$id}'")->fetchColumn();
        self::assertSame('{}', $row, 'Eingabedaten werden nach Erfolg gelöscht');
    }

    public function testSynchronerScanBleibtFuerAeltereClients(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => 'fake-ok']));

        $r = $this->assertOk($this->api->post('ai_scan_material', ['mimeType' => 'image/png', 'data' => 'iVBORw0KGgo=']));

        self::assertCount(2, $r['items']);
        self::assertArrayNotHasKey('auftragId', $r);
    }

    public function testScanOhneErreichbareKiWirdWiederholtUndScheitertMitFesterMeldung(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => 'fake-offline']));
        $id = $this->assertStatus(202, $this->api->post('ai_scan_material', self::SCAN))['auftragId'];

        $auftrag = $this->hintergrundAbarbeiten($id);

        self::assertSame('fehlgeschlagen', $auftrag['status']);
        self::assertSame(3, $auftrag['versuche'], 'Netzfehler sind wiederholbar (3 Versuche)');
        self::assertSame('ki_nicht_erreichbar', $auftrag['fehlerCode']);
        self::assertStringContainsString('nicht erreichbar', $auftrag['meldung']);

        // Eingabedaten bleiben für den Neustart erhalten.
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => 'fake-ok']));
        $this->assertOk($this->api->post('hintergrund_neustart', ['id' => $id]));
        $neu = $this->hintergrundAbarbeiten($id);
        self::assertSame('fertig', $neu['status']);
        self::assertSame(1, $neu['versuche']);
        $this->assertStatus(409, $this->api->post('hintergrund_neustart', ['id' => $id]));
    }

    public function testFremdeAuftraegeSindUnsichtbarAdminSiehtAlle(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => 'fake-ok']));
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $kollege = $this->createActiveUser('kollege', 'Kollege-Pass-1');
        $this->grantPermission('normal', ['canEditMaterial' => true]);

        $id = $this->assertStatus(202, $monteur->post('ai_scan_material', self::SCAN))['auftragId'];

        $this->assertStatus(404, $kollege->get('hintergrund_status', ['id' => $id]));
        $this->assertStatus(404, $kollege->post('hintergrund_abbrechen', ['id' => $id]));
        $this->assertStatus(404, $monteur->get('hintergrund_status', ['id' => 'nicht-hex']));
        $this->assertStatus(403, $monteur->get('hintergrund_liste'));
        $this->assertStatus(401, $this->server->client()->get('hintergrund_status', ['id' => $id]));
        self::assertSame('monteur', $this->assertOk($this->api->get('hintergrund_status', ['id' => $id]))['auftrag']['angefordertVon']);

        $liste = $this->assertOk($this->api->get('hintergrund_liste'));
        self::assertSame($id, $liste['auftraege'][0]['id']);
        self::assertSame('KI-Belegerkennung', $liste['auftraege'][0]['bezeichnung']);
        self::assertArrayNotHasKey('ergebnis', $liste['auftraege'][0]);

        self::assertSame('fertig', $this->hintergrundAbarbeiten($id, $monteur)['status']);
    }

    public function testJeNutzerHoechstensFuenfOffeneAuftraege(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => 'fake-ok']));
        for ($i = 0; $i < Warteschlange::OFFEN_MAX_PRO_NUTZER; $i++) {
            $this->assertStatus(202, $this->api->post('ai_scan_material', self::SCAN));
        }

        $r = $this->assertStatus(429, $this->api->post('ai_scan_material', self::SCAN));

        self::assertStringContainsString('Zu viele', $r['error']);
    }

    public function testAbbrechenEinesWartendenAuftrags(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => 'fake-ok']));
        $id = $this->assertStatus(202, $this->api->post('ai_scan_material', self::SCAN))['auftragId'];

        $this->assertOk($this->api->post('hintergrund_abbrechen', ['id' => $id]));

        $auftrag = $this->hintergrundAbarbeiten($id);
        self::assertSame('abgebrochen', $auftrag['status']);
        self::assertSame(0, $auftrag['versuche'], 'abgebrochener Auftrag wird nicht mehr gestartet');
        $this->assertStatus(409, $this->api->post('hintergrund_abbrechen', ['id' => $id]));
    }

    public function testWiederholbarerFehlerWirdBisMaxVersucheWiederholt(): void
    {
        $this->setupAdmin();
        $id = $this->testAuftrag(['modus' => 'wiederholbar']);

        $auftrag = $this->hintergrundAbarbeiten($id);

        self::assertSame('fehlgeschlagen', $auftrag['status']);
        self::assertSame(2, $auftrag['versuche']);
        self::assertSame('test_wiederholbar', $auftrag['fehlerCode']);
    }

    public function testInterneFehlerVerratenKeineDetails(): void
    {
        $this->setupAdmin();
        $id = $this->testAuftrag(['modus' => 'intern']);

        $auftrag = $this->hintergrundAbarbeiten($id);

        self::assertSame('fehlgeschlagen', $auftrag['status']);
        self::assertSame(1, $auftrag['versuche'], 'interne Fehler werden nicht wiederholt');
        self::assertSame('Interner Fehler im Hintergrundauftrag.', $auftrag['meldung']);
        self::assertStringNotContainsString('/pfad/zur/db', json_encode($auftrag));
    }

    public function testZeitlimitBeendetDenProzessUndAbsturzWirdErkannt(): void
    {
        $this->setupAdmin();
        $schlaefer = $this->testAuftrag(['modus' => 'schlafen']);
        $absturz = $this->testAuftrag(['modus' => 'absturz']);

        $t0 = microtime(true);
        $a = $this->hintergrundAbarbeiten($schlaefer);
        self::assertLessThan(20, microtime(true) - $t0, 'Kindprozess (30 s Schlaf) wird nach 3 s Zeitlimit beendet');

        self::assertSame('fehlgeschlagen', $a['status']);
        self::assertSame('zeitlimit', $a['fehlerCode']);
        $b = $this->assertOk($this->api->get('hintergrund_status', ['id' => $absturz]))['auftrag'];
        self::assertSame('fehlgeschlagen', $b['status']);
        self::assertSame('abgestuerzt', $b['fehlerCode']);
        self::assertSame(2, $b['versuche'], 'Absturz gilt als wiederholbar');
    }

    public function testErfolgreicherTestauftragUndAuditBeimNeustart(): void
    {
        $this->setupAdmin();
        $id = $this->testAuftrag(['modus' => 'ok', 'echo' => 'hallo']);

        $a = $this->hintergrundAbarbeiten($id);

        self::assertSame('fertig', $a['status']);
        self::assertSame(['ok' => true, 'echo' => 'hallo'], $a['ergebnis']);
        $this->assertStatus(409, $this->api->post('hintergrund_neustart', ['id' => $id]));
    }

    public function testAdminTriggerLaufenAlsAuftrag(): void
    {
        $this->setupAdmin();
        $ids = [
            'trigger_erinnerung'              => $this->assertStatus(202, $this->api->post('trigger_erinnerung', []))['auftragId'],
            'trigger_material_erinnerung'     => $this->assertStatus(202, $this->api->post('trigger_material_erinnerung', []))['auftragId'],
            'trigger_backup_email'            => $this->assertStatus(202, $this->api->post('trigger_backup_email', []))['auftragId'],
            'trigger_stundenauswertung_email' => $this->assertStatus(202, $this->api->post('trigger_stundenauswertung_email', []))['auftragId'],
        ];

        $this->hintergrundAbarbeiten($ids['trigger_erinnerung']);

        foreach ($ids as $aktion => $id) {
            $a = $this->assertOk($this->api->get('hintergrund_status', ['id' => $id]))['auftrag'];
            self::assertContains($a['status'], ['fertig', 'fehlgeschlagen'], $aktion . ': ' . json_encode($a));
            self::assertArrayHasKey('output', $a['ergebnis'], $aktion);
            self::assertSame(1, $a['versuche'], $aktion . ': Skript-Trigger werden nicht automatisch wiederholt');
        }
        $audit = $this->server->db()->query("SELECT COUNT(*) FROM audit_log WHERE action = 'hintergrund_auftrag'")->fetchColumn();
        self::assertSame(4, (int) $audit);
    }

    public function testAusfuehrenNimmtNurLaufendeAuftraege(): void
    {
        $this->setupAdmin();
        $id = $this->testAuftrag(['modus' => 'ok']);

        // Ein wartender Auftrag darf nicht am Arbeiter vorbei (ohne annehmen) ausgeführt werden.
        [$code, $out] = $this->server->runCli('bin/console', ['hintergrund:ausfuehren', $id]);

        self::assertSame(1, $code, $out);
        self::assertSame('wartend', $this->assertOk($this->api->get('hintergrund_status', ['id' => $id]))['auftrag']['status']);
    }
}
