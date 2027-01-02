<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Jobs\WiederherstellungsVergleich;
use PHPUnit\Framework\TestCase;

final class WiederherstellungsVergleichTest extends TestCase
{
    private const SCHEMA = [
        "CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, username TEXT, password TEXT, role TEXT, visibleBaustellen TEXT, isLocked INTEGER DEFAULT 0)",
        "CREATE TABLE permissions_config (id INTEGER PRIMARY KEY, data TEXT)",
        "CREATE TABLE baustellen (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, archiviert INTEGER DEFAULT 0)",
        "CREATE TABLE pauschalen (id INTEGER PRIMARY KEY, name TEXT)",
        "CREATE TABLE kunden (id INTEGER PRIMARY KEY AUTOINCREMENT, firma TEXT)",
        "CREATE TABLE audit_log (id INTEGER PRIMARY KEY AUTOINCREMENT, aktion TEXT)",
    ];

    private const JSON = ['baustellen' => [['id' => 2]], 'pauschalen' => [['id' => 1]]];
    private const TABELLEN = ['audit_log', 'baustellen', 'kunden', 'pauschalen', 'permissions_config', 'users'];

    private function db(): \PDO
    {
        $pdo = new \PDO('sqlite::memory:', null, null, [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
        foreach (self::SCHEMA as $sql) {
            $pdo->exec($sql);
        }
        $pdo->exec("INSERT INTO users (id, username, password, role, visibleBaustellen) VALUES (1, 'chef', 'h1', 'admin', 'all'), (2, 'geselle', 'h2', 'normal', '[2]')");
        $pdo->exec("INSERT INTO permissions_config (id, data) VALUES (1, '{\"normal\":{\"rechnungen\":false}}')");
        $pdo->exec("INSERT INTO baustellen (id, name, archiviert) VALUES (1, 'Alt', 1), (2, 'Neu', 0)");
        $pdo->exec("INSERT INTO pauschalen (id, name) VALUES (1, 'Anfahrt')");
        $pdo->exec("INSERT INTO kunden (id, firma) VALUES (1, 'A'), (2, 'B'), (3, 'C')");
        return $pdo;
    }

    public function testIdentischeWiederherstellungOhneAbweichung(): void
    {
        $quelle = $this->db();
        $quelle->exec("INSERT INTO audit_log (aktion) VALUES ('serverlokal')");

        $bericht = (new WiederherstellungsVergleich($quelle, $this->db(), self::TABELLEN, self::JSON))->pruefe();

        self::assertSame([], $bericht['abweichungen'], 'serverlokale Tabellen (audit_log) zählen nicht');
        self::assertSame(2, $bericht['benutzerGeprueft']);
        self::assertSame(5, $bericht['tabellenGeprueft']);
        self::assertSame(3, $bericht['sequenzenGeprueft']);
    }

    public function testFehlendeZeilenZaehlerUndRechteWerdenGemeldet(): void
    {
        $ziel = $this->db();
        $ziel->exec('DELETE FROM kunden WHERE id = 3');
        $ziel->exec("UPDATE sqlite_sequence SET seq = 1 WHERE name = 'baustellen'");
        $ziel->exec("UPDATE users SET role = 'admin' WHERE id = 2");
        $ziel->exec("UPDATE permissions_config SET data = '{}'");
        $ziel->exec('DELETE FROM pauschalen');

        $abw = (new WiederherstellungsVergleich($this->db(), $ziel, self::TABELLEN, self::JSON))->pruefe()['abweichungen'];

        self::assertContains('kunden: Sicherung 3, wiederhergestellt 2', $abw);
        self::assertContains('pauschalen: Sicherung 1, wiederhergestellt 0', $abw);
        self::assertContains('baustellen: Zähler 2 nicht größer als höchste ID 2', $abw);
        self::assertContains('users: 1 Benutzer mit abweichenden Rechten/Zugangsdaten', $abw);
        self::assertContains('permissions_config: Rollenrechte weichen ab', $abw);
        self::assertStringNotContainsString('geselle', implode(' ', $abw), 'keine Inhaltsdaten im Bericht');
    }

    public function testOhneAktivenAdministratorWirdGemeldet(): void
    {
        $quelle = $this->db();
        $ziel = $this->db();
        foreach ([$quelle, $ziel] as $pdo) {
            $pdo->exec('UPDATE users SET isLocked = 1 WHERE id = 1');
        }

        $abw = (new WiederherstellungsVergleich($quelle, $ziel, self::TABELLEN, self::JSON))->pruefe()['abweichungen'];

        self::assertSame(['users: kein aktiver Administrator nach Wiederherstellung'], $abw);
    }
}
