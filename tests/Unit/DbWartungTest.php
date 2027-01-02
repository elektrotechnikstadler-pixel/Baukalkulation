<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Jobs\DbWartung;
use PHPUnit\Framework\TestCase;

/** AP-19: SQLite-Wartung – VACUUM-Schwelle, Sicherungsbedingung und Integritätsfehler. */
final class DbWartungTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/bk_dbwartung_' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        foreach (array_merge(glob($this->dir . '/*') ?: [], glob($this->dir . '/run/*') ?: []) as $datei) {
            if (is_file($datei)) {
                unlink($datei);
            }
        }
        if (is_dir($this->dir . '/run')) {
            rmdir($this->dir . '/run');
        }
        rmdir($this->dir);
    }

    private function datenbank(int $zeilen, int $loeschen): \PDO
    {
        $pdo = new \PDO('sqlite:' . $this->dir . '/test.sqlite', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $pdo->exec('CREATE TABLE t (id INTEGER PRIMARY KEY, inhalt TEXT)');
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('INSERT INTO t (inhalt) VALUES (?)');
        for ($i = 0; $i < $zeilen; $i++) {
            $stmt->execute([str_repeat('x', 500)]);
        }
        $pdo->commit();
        $pdo->exec("DELETE FROM t WHERE id <= {$loeschen}");
        return $pdo;
    }

    public function testVacuumNurAbSchwelleUndNachSicherung(): void
    {
        $pdo = $this->datenbank(2000, 1500);

        $ohneSicherung = DbWartung::ausfuehren($pdo, false, false, $this->dir);
        $this->assertSame('uebersprungen_keine_sicherung', $ohneSicherung['vacuum']);
        $this->assertGreaterThanOrEqual(DbWartung::VACUUM_AB_PROZENT, $ohneSicherung['freiAnteilProzent']);
        $this->assertSame('ok', $ohneSicherung['integritaet']);

        $mitSicherung = DbWartung::ausfuehren($pdo, true, false, $this->dir);
        $this->assertSame('ausgefuehrt', $mitSicherung['vacuum']);
        $this->assertSame(0, $mitSicherung['freiAnteilNachherProzent']);
        $this->assertLessThan($mitSicherung['groesseKb'], $mitSicherung['groesseNachherKb']);

        // Ohne freien Anteil kein VACUUM – gleiche Eingabe, gleiche Kennzahlen (reproduzierbar).
        $a = DbWartung::ausfuehren($pdo, true, false, $this->dir);
        $b = DbWartung::ausfuehren($pdo, true, false, $this->dir);
        $this->assertSame('nein', $a['vacuum']);
        unset($a['dauerMs'], $b['dauerMs']);
        $this->assertSame($a, $b);
    }

    public function testGehalteneSperreWirftGesperrt(): void
    {
        $pdo = $this->datenbank(10, 0);
        mkdir($this->dir . '/run');
        $lock = fopen($this->dir . '/run/sicherung.lock', 'c');
        $this->assertIsResource($lock);
        flock($lock, LOCK_EX);
        try {
            DbWartung::ausfuehren($pdo, true, false, $this->dir);
            $this->fail('Sperre wurde ignoriert.');
        } catch (\RuntimeException $e) {
            $this->assertSame(DbWartung::FEHLER_GESPERRT, $e->getMessage());
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    public function testBeschaedigteDateiMeldetIntegritaetsfehler(): void
    {
        $pdo = $this->datenbank(2000, 0);
        $pdo = null;
        $pfad = $this->dir . '/test.sqlite';
        $f = fopen($pfad, 'r+b');
        $this->assertIsResource($f);
        $groesse = (int) filesize($pfad);
        // Seiten hinter der Kopfseite mit Müll überschreiben (B-Baum-Seiten der Tabelle).
        for ($pos = 4096; $pos < $groesse; $pos += 8192) {
            fseek($f, $pos);
            fwrite($f, random_bytes(512));
        }
        fclose($f);

        $kaputt = new \PDO('sqlite:' . $pfad, null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        $logAlt = ini_set('error_log', $this->dir . '/fehler.log');
        try {
            DbWartung::ausfuehren($kaputt, true, false, $this->dir);
            $this->fail('Beschädigung nicht erkannt.');
        } catch (\RuntimeException $e) {
            $this->assertSame(DbWartung::FEHLER_INTEGRITAET, $e->getMessage());
        } finally {
            ini_set('error_log', $logAlt === false ? '' : $logAlt);
        }
    }
}
