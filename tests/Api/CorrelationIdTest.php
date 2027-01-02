<?php

declare(strict_types=1);

namespace Tests\Api;

use App\Services\Hintergrund\Warteschlange;

/**
 * AP-17: Eine Request-/Correlation-ID verbindet HTTP-Aufruf, Auftrag, Joblauf, Audit-Eintrag und Logzeile.
 */
final class CorrelationIdTest extends ApiTestCase
{
    public function testManuelleSicherungTraegtDieIdDerAnforderungBisZumJoblauf(): void
    {
        $this->setupAdmin();
        $antwort = $this->api->post('job_anfordern', ['job' => 'sicherung']);
        $this->assertOk($antwort);
        $requestId = (string) $antwort->header('X-Request-ID');
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $requestId);

        [$code, $out] = $this->server->runCli('bin/console', ['system:planer']);
        self::assertSame(0, $code, $out);

        $db = $this->server->db();
        $lauf = $db->query("SELECT requestId, status FROM job_laeufe WHERE job = 'sicherung' AND ausloeser = 'manuell'")->fetch();
        self::assertIsArray($lauf, 'manueller Sicherungslauf fehlt');
        self::assertSame($requestId, $lauf['requestId']);
        $audit = $db->query("SELECT request_id FROM audit_log WHERE action = 'job_angefordert'")->fetchColumn();
        self::assertSame($requestId, $audit);

        // Planmäßige Läufe desselben Zeitplaner-Laufs tragen eine eigene, gemeinsame Lauf-ID.
        $andere = $db->query("SELECT DISTINCT requestId FROM job_laeufe WHERE ausloeser <> 'manuell'")->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($andere as $id) {
            self::assertNotSame($requestId, $id);
            self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', (string) $id);
        }

        $laeufe = $this->assertOk($this->api->get('system_jobs_status'))['laeufe'];
        {
            self::assertContains($requestId, array_column($laeufe, 'requestId'), 'Überwachung liefert die ID (additiv)');
        }
    }

    public function testHintergrundauftragLaeuftMitDerIdDerAnlegendenAnfrage(): void
    {
        $this->setupAdmin();
        $schlange = new Warteschlange($this->server->db(), $this->server->dataPath('hintergrund'));
        putenv('BK_HINTERGRUND_TESTAUFGABEN=1');
        try {
            $id = $schlange->einreihen('test', ['modus' => 'kontext'], self::ADMIN_USER, 'anfrage-1234-abcd');
        } finally {
            putenv('BK_HINTERGRUND_TESTAUFGABEN');
        }

        $auftrag = $this->hintergrundAbarbeiten($id);

        self::assertSame('fertig', $auftrag['status']);
        self::assertSame(['requestId' => 'anfrage-1234-abcd'], $auftrag['ergebnis']);
    }

    public function testInternerFehlerLandetStrukturiertMitIdImLog(): void
    {
        $this->setupAdmin();
        $schlange = new Warteschlange($this->server->db(), $this->server->dataPath('hintergrund'));
        putenv('BK_HINTERGRUND_TESTAUFGABEN=1');
        try {
            $id = $schlange->einreihen('test', ['modus' => 'intern'], self::ADMIN_USER, 'log-trace-0002');
            self::assertTrue($schlange->annehmen($id));
            // Ohne error_log-Ziel schreibt PHP auf stderr, das runCli mitliefert.
            [, $out] = $this->server->runCli('bin/console', ['hintergrund:ausfuehren', $id]);
        } finally {
            putenv('BK_HINTERGRUND_TESTAUFGABEN');
        }

        self::assertStringContainsString('[hintergrund][req log-trace-0002] auftrag_fehlgeschlagen stufe=fehler typ=test auftrag=' . $id . ' klasse=RuntimeException', $out);
        self::assertStringContainsString('ort=src/Services/Hintergrund/Aufgaben/TestAufgabe.php:', $out, 'Ort relativ zur Installation');
        self::assertStringNotContainsString((string) realpath(__DIR__ . '/../..'), $out, 'kein absoluter Installationspfad');
        self::assertSame('intern', $schlange->laden($id)['fehlerCode'] ?? null);
    }
}
