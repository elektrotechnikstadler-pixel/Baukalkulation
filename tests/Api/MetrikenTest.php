<?php

declare(strict_types=1);

namespace Tests\Api;

use Tests\Support\ApiResponse;
use Tests\Support\TestServer;

/** AP-16: geschützter Prometheus-Export, Zähler je API-Gruppe und Anmeldungen, keine Pfade/Benutzerdaten. */
final class MetrikenTest extends ApiTestCase
{
    private function metrics(): ApiResponse
    {
        return $this->api->get('metrics', [], ['Authorization: Bearer ' . TestServer::METRIK_TOKEN]);
    }

    private function wert(string $text, string $serie): ?float
    {
        foreach (explode("\n", $text) as $zeile) {
            if (str_starts_with($zeile, $serie . ' ')) {
                return (float) substr($zeile, strlen($serie) + 1);
            }
        }
        return null;
    }

    public function testOhneOderMitFalschemTokenAbgelehnt(): void
    {
        $this->assertStatus(401, $this->api->get('metrics'));
        $falsch = $this->api->get('metrics', [], ['Authorization: Bearer falsch']);
        $this->assertStatus(401, $falsch);
        self::assertStringContainsString('Bearer', (string) $falsch->header('www-authenticate'));
        $this->assertStatus(405, $this->api->post('metrics', [], [], ['Authorization: Bearer ' . TestServer::METRIK_TOKEN]));
    }

    public function testExportIstPrometheusTextOhnePfadeUndBenutzerdaten(): void
    {
        $this->setupAdmin();
        $r = $this->metrics();
        self::assertSame(200, $r->status, $r->describe());
        self::assertStringStartsWith('text/plain; version=0.0.4', (string) $r->header('content-type'));
        self::assertStringContainsString('# TYPE bk_info gauge', $r->body);
        foreach (['bk_db_erreichbar 1', 'bk_db_offene_migrationen 0', 'bk_festplatte_frei_bytes ', 'bk_datenverzeichnis_bytes ',
            'bk_backup_vorhanden ', 'bk_hintergrund_aelteste_wartend_seconds ', 'bk_db_langsame_abfragen_total '] as $erwartet) {
            self::assertStringContainsString($erwartet, $r->body);
        }
        self::assertStringNotContainsString($this->server->dataDir, $r->body);
        self::assertStringNotContainsString(self::ADMIN_USER, $r->body);
        self::assertStringNotContainsString(self::ADMIN_PASS, $r->body);
        self::assertStringNotContainsString(TestServer::METRIK_TOKEN, $r->body);
        self::assertDoesNotMatchRegularExpression('#[A-Za-z]:\\\\|="/[^"]*"#', $r->body);
    }

    public function testAnfragenUndAnmeldungenWerdenGezaehlt(): void
    {
        $this->setupAdmin();
        $vorher = $this->metrics()->body;
        $fehl = $this->wert($vorher, 'bk_anmeldungen_total{ergebnis="fehlschlag"}') ?? 0.0;
        $gut = $this->wert($vorher, 'bk_anmeldungen_total{ergebnis="erfolg"}') ?? 0.0;
        $anfragen = $this->wert($vorher, 'bk_http_anfragen_total{gruppe="auth",status="4xx"}') ?? 0.0;

        $anderer = $this->server->client();
        $this->assertStatus(401, $anderer->post('login', ['username' => self::ADMIN_USER, 'password' => 'falsch']));
        $this->assertOk($anderer->post('login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASS]));

        $nachher = $this->metrics()->body;
        self::assertSame($fehl + 1, $this->wert($nachher, 'bk_anmeldungen_total{ergebnis="fehlschlag"}'));
        self::assertSame($gut + 1, $this->wert($nachher, 'bk_anmeldungen_total{ergebnis="erfolg"}'));
        self::assertSame($anfragen + 1, $this->wert($nachher, 'bk_http_anfragen_total{gruppe="auth",status="4xx"}'));
        $inf = $this->wert($nachher, 'bk_http_anfrage_dauer_seconds_bucket{gruppe="auth",le="+Inf"}');
        self::assertNotNull($inf);
        self::assertSame($inf, $this->wert($nachher, 'bk_http_anfrage_dauer_seconds_count{gruppe="auth"}'));
        self::assertNotNull($this->wert($nachher, 'bk_http_anfrage_dauer_seconds_sum{gruppe="auth"}'));
        // Der Metrik-Abruf zählt nicht als API-Gruppe, Scrapes erzeugen keine Sitzung.
        self::assertStringNotContainsString('gruppe="system"', $vorher);
    }

    public function testJobsUndWarteschlangeStehenImExport(): void
    {
        $this->setupAdmin();
        $pdo = $this->server->db();
        $pdo->prepare("INSERT INTO job_status (job, letzterLaufAm, letzterErfolgAm, stoerungSeit) VALUES ('sicherung', '2027-01-01 02:00:00', '2026-12-31 02:00:00', '2027-01-01 02:00:00')")->execute();
        $pdo->prepare("INSERT INTO job_laeufe (job, ausloeser, gestartetAm, beendetAm, status) VALUES ('sicherung', 'plan', '2027-01-01 02:00:00', '2027-01-01 02:00:30', 'fehler')")->execute();
        $pdo->prepare("INSERT INTO hintergrund_auftraege (id, typ, status, erstelltAm) VALUES ('abc', 'test', 'wartend', '2027-01-01 02:00:00')")->execute();

        $text = $this->metrics()->body;
        self::assertSame(1.0, $this->wert($text, 'bk_job_stoerung{job="sicherung"}'));
        self::assertSame(30.0, $this->wert($text, 'bk_job_letzte_dauer_seconds{job="sicherung"}'));
        self::assertSame(1.0, $this->wert($text, 'bk_job_laeufe{job="sicherung",status="fehler"}'));
        self::assertSame(1.0, $this->wert($text, 'bk_hintergrund_auftraege{status="wartend"}'));
        self::assertGreaterThan(0.0, $this->wert($text, 'bk_hintergrund_aelteste_wartend_seconds'));
        self::assertStringNotContainsString('abc', $text);
    }
}
