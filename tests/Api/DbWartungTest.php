<?php

declare(strict_types=1);

namespace Tests\Api;

/** AP-19: Datenbankwartung als Planer-Job und Konsolenbefehl (SQLite und PostgreSQL). */
final class DbWartungTest extends ApiTestCase
{
    /** @return array{0:int,1:string} */
    private function wartung(string ...$optionen): array
    {
        return $this->server->runCli('bin/console', ['db:wartung', ...$optionen]);
    }

    private function runPlaner(): void
    {
        [$code, $out] = $this->server->runCli('bin/console', ['system:planer']);
        $this->assertSame(0, $code, $out);
    }

    /** @return array<string,mixed> */
    private function statusRow(string $job): array
    {
        $stmt = $this->server->db()->prepare('SELECT * FROM job_status WHERE job = ?');
        $stmt->execute([$job]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : [];
    }

    /** @return array<string,mixed> */
    private function letzterLauf(): array
    {
        $row = $this->server->db()->query("SELECT * FROM job_laeufe WHERE job = 'db_wartung' ORDER BY id DESC LIMIT 1")->fetch();
        return is_array($row) ? $row : [];
    }

    /** @return resource */
    private function sperreHalten()
    {
        $runDir = $this->server->dataPath('run');
        if (!is_dir($runDir)) {
            mkdir($runDir, 0777, true);
        }
        $lock = fopen($runDir . DIRECTORY_SEPARATOR . 'sicherung.lock', 'c');
        $this->assertIsResource($lock);
        $this->assertTrue(flock($lock, LOCK_EX | LOCK_NB), 'Vorbedingung: Sperre muss exklusiv gehalten werden.');
        return $lock;
    }

    public function testKonsoleLiefertReproduzierbareKennzahlenUndProtokolliert(): void
    {
        $this->setupAdmin();
        $treiber = (string) $this->server->db()->getAttribute(\PDO::ATTR_DRIVER_NAME);

        [$code, $out] = $this->wartung('--json');
        $this->assertSame(0, $code, $out);
        $erg = $this->cliJson($out);
        $this->assertTrue($erg['ok']);
        $this->assertSame($treiber, $erg['treiber']);
        $this->assertSame(0, $erg['offeneMigrationen']);
        $this->assertMatchesRegularExpression('/^\d{14}$/', (string) $erg['schemaVersion']);
        $this->assertGreaterThan(0, $erg['groesseKb']);
        if ($treiber === 'pgsql') {
            $this->assertSame('ausgefuehrt', $erg['analyze']);
            $this->assertGreaterThan(10, $erg['tabellen']);
            $this->assertSame('nicht_anwendbar', $erg['integritaet']);
        } else {
            $this->assertSame('ok', $erg['integritaet']);
            $this->assertContains($erg['vacuum'], ['nein', 'uebersprungen_keine_sicherung']);
        }
        $this->assertStringNotContainsString($this->server->dataPath(''), $out, 'keine absoluten Pfade');

        $lauf = $this->letzterLauf();
        $this->assertSame('erfolg', $lauf['status'] ?? null);
        $this->assertSame('konsole', $lauf['ausloeser'] ?? null);
        $this->assertSame($erg['treiber'], json_decode((string) $lauf['kennzahlen'], true)['treiber'] ?? null);

        // Textausgabe ohne --json; --vacuum erzwingt bei SQLite das VACUUM.
        [$code, $out] = $this->wartung('--vacuum');
        $this->assertSame(0, $code, $out);
        $this->assertMatchesRegularExpression($treiber === 'pgsql' ? '/^analyze\s+ausgefuehrt$/m' : '/^vacuum\s+ausgefuehrt$/m', $out);
        $this->assertStringContainsString('offeneMigrationen', $out);
    }

    public function testGehalteneSicherungssperreOderUpdateMarkerSperrenWartung(): void
    {
        $this->setupAdmin();
        $lock = $this->sperreHalten();
        try {
            [$code, $out] = $this->wartung('--json');
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
        $this->assertSame(1, $code, $out);
        $this->assertSame(['ok' => false, 'fehlerCode' => 'DB_WARTUNG_GESPERRT'], $this->cliJson($out));
        $this->assertSame('DB_WARTUNG_GESPERRT', $this->letzterLauf()['fehlerCode'] ?? null);

        $updateDir = $this->server->dataPath('update');
        if (!is_dir($updateDir)) {
            mkdir($updateDir, 0777, true);
        }
        touch($updateDir . DIRECTORY_SEPARATOR . 'maintenance');
        try {
            [$code, $out] = $this->wartung();
        } finally {
            unlink($updateDir . DIRECTORY_SEPARATOR . 'maintenance');
        }
        $this->assertSame(1, $code, $out);
        $this->assertStringContainsString('DB_WARTUNG_GESPERRT', $out);
    }

    public function testPlanerSetztBaselineUndWartetDannAufDieTagessicherung(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('system_einstellungen_speichern', ['sicherung' => ['uhrzeit' => '00:00', 'aufbewahrungTage' => 7]]));
        $heute = (new \DateTimeImmutable())->format('Y-m-d');

        // Erster Lauf: Sicherung läuft, Wartung nur als Baseline markiert (kein Laufeintrag).
        $this->runPlaner();
        $this->assertSame('uebersprungen', $this->statusRow('db_wartung')['tageslaufStatus'] ?? null);
        $this->assertSame($heute, $this->statusRow('db_wartung')['tageslaufDatum'] ?? null);
        $this->assertSame([], $this->letzterLauf());

        // Bestehende Installation (gestern gewartet): läuft nach der heutigen Sicherung.
        $this->server->db()->exec("UPDATE job_status SET tageslaufDatum = '2000-01-01', tageslaufStatus = 'ok', letzterLaufAm = '2000-01-01 03:00:00' WHERE job = 'db_wartung'");
        $this->runPlaner();
        $lauf = $this->letzterLauf();
        $this->assertSame('erfolg', $lauf['status'] ?? null, (string) ($lauf['meldung'] ?? ''));
        $this->assertSame('planer', $lauf['ausloeser'] ?? null);
        $this->assertSame('ok', $this->statusRow('db_wartung')['tageslaufStatus'] ?? null);

        // Zweiter Lauf am selben Tag: keine erneute Wartung.
        $this->runPlaner();
        $this->assertSame(1, (int) $this->server->db()->query("SELECT COUNT(*) FROM job_laeufe WHERE job = 'db_wartung'")->fetchColumn());

        $status = $this->assertOk($this->api->get('system_jobs_status'));
        $this->assertArrayHasKey('db_wartung', $status['status']);
    }

    public function testEndgueltigerFehlschlagErzeugtSystemmeldung(): void
    {
        $this->setupAdmin();
        $this->runPlaner();
        $heute = (new \DateTimeImmutable())->format('Y-m-d');
        $jetzt = (new \DateTimeImmutable())->format('Y-m-d H:i:s');
        $stmt = $this->server->db()->prepare(
            "UPDATE job_status SET tageslaufDatum = ?, tageslaufStatus = 'fehlgeschlagen', fehlerCode = 'DB_INTEGRITAET',
                    letzterLaufAm = ?, letzterFehlerAm = ?, stoerungSeit = ? WHERE job = 'db_wartung'",
        );
        $stmt->execute([$heute, $jetzt, $jetzt, $jetzt]);

        $this->runPlaner();

        $meldung = $this->server->db()->query("SELECT typ, daten FROM meldungen_outbox WHERE job = 'db_wartung'")->fetch();
        $this->assertIsArray($meldung);
        $this->assertSame('fehler', $meldung['typ']);
        $this->assertSame('DB_INTEGRITAET', json_decode((string) $meldung['daten'], true)['fehlerCode'] ?? null);
    }
}
