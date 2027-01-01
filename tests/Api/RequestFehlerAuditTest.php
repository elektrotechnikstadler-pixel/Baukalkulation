<?php

declare(strict_types=1);

namespace Tests\Api;

/** AP-05: Request-ID, einheitliche Fehlerform, Sicherheits-Header, zentrales Audit sensibler Aktionen. */
final class RequestFehlerAuditTest extends ApiTestCase
{
    private const NUTZER_PASS = 'Nutzer-Test-456';

    public function testJedeAntwortHatRequestIdUndFehlerEnthaltenSie(): void
    {
        $r = $this->api->get('unbekannte_aktion_xyz');
        self::assertSame(400, $r->status, $r->describe());
        $id = (string) $r->header('X-Request-ID');
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $id);
        self::assertSame($id, $r->json()['requestId'] ?? null);
        self::assertArrayHasKey('error', $r->json());
        self::assertSame("default-src 'none'; frame-ancestors 'none'", $r->header('Content-Security-Policy'));
        self::assertSame('nosniff', $r->header('X-Content-Type-Options'));
        self::assertNotNull($r->header('Permissions-Policy'));
    }

    public function testGueltigeRequestIdDesProxysWirdUebernommenUngueltigeNicht(): void
    {
        $r = $this->api->post('unbekannt', [], [], ['X-Request-ID: proxy-Abc.123_x']);
        self::assertSame('proxy-Abc.123_x', $r->header('X-Request-ID'));

        $r = $this->api->post('unbekannt', [], [], ['X-Request-ID: <script>']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', (string) $r->header('X-Request-ID'));
    }

    public function testValidierungsfehlerLiefern400StattOkFalseMit200(): void
    {
        $this->setupAdmin();
        $r = $this->api->post('save_wochenpruefung', ['username' => '', 'kw' => '']);
        self::assertSame(400, $r->status, $r->describe());
        self::assertNotEmpty($r->json()['requestId'] ?? '');

        $r = $this->api->post('save_tagespruefung', ['username' => 'admin', 'datum' => '31.12.2026']);
        self::assertSame(400, $r->status, $r->describe());
    }

    public function testAbgewieseneSensibleAktionWirdMitRequestIdAuditiert(): void
    {
        $this->setupAdmin();
        $nutzer = $this->createActiveUser('mitarbeiter1', self::NUTZER_PASS);

        $r = $nutzer->post('delete_user', ['username' => 'admin'], [], ['X-Request-ID: test-req-0000001']);
        self::assertSame(403, $r->status, $r->describe());
        self::assertSame('test-req-0000001', $r->json()['requestId'] ?? null);

        $row = $this->server->db()->query(
            "SELECT username, action, details, request_id FROM audit_log WHERE request_id = 'test-req-0000001'",
        )->fetch(\PDO::FETCH_ASSOC);
        self::assertIsArray($row, 'Audit-Eintrag mit Request-ID fehlt');
        self::assertSame('api_aufruf', $row['action']);
        self::assertSame('mitarbeiter1', $row['username']);
        self::assertStringContainsString('delete_user → HTTP 403', $row['details']);
    }

    public function testHandlerEigenesAuditBekommtRequestIdOhneDoppelEintragUndKetteBleibtGueltig(): void
    {
        $this->setupAdmin();
        $this->createActiveUser('mitarbeiter2', self::NUTZER_PASS);
        $r = $this->api->post('unlock_user', ['username' => 'mitarbeiter2'], [], ['X-Request-ID: test-req-0000002']);
        self::assertSame(200, $r->status, $r->describe());

        $aktionen = $this->server->db()->query(
            "SELECT action FROM audit_log WHERE request_id = 'test-req-0000002'",
        )->fetchAll(\PDO::FETCH_COLUMN);
        self::assertNotEmpty($aktionen);
        self::assertNotContains('api_aufruf', $aktionen, 'Handler protokolliert selbst – kein zusätzlicher Eintrag');

        $csv = $this->api->get('download_audit_log', ['format' => 'csv']);
        self::assertSame(200, $csv->status, $csv->describe());
        self::assertStringContainsString('Request-ID', $csv->body);
        self::assertStringContainsString('test-req-0000002', $csv->body);

        self::assertTrue($this->kettePruefen()['ok']);
    }

    /** @return array{ok:bool} Prüft die HMAC-Kette wie AuditService::verifyChain() – inkl. request_id, ältere Einträge ohne. */
    private function kettePruefen(): array
    {
        $pepper = trim((string) file_get_contents($this->server->dataPath('audit_pepper.txt')));
        $rows = $this->server->db()->query(
            'SELECT ts, username, action, details, prev_hash, hash, request_id FROM audit_log ORDER BY id',
        )->fetchAll(\PDO::FETCH_ASSOC);
        $prev = str_repeat('0', 64);
        foreach ($rows as $r) {
            $payload = $prev . '|' . $r['ts'] . '|' . $r['username'] . '|' . $r['action'] . '|' . $r['details']
                . ($r['request_id'] !== '' ? '|' . $r['request_id'] : '');
            if ($r['prev_hash'] !== $prev || !hash_equals(hash_hmac('sha256', $payload, $pepper), $r['hash'])) {
                return ['ok' => false];
            }
            $prev = $r['hash'];
        }
        return ['ok' => count($rows) > 0];
    }
}
