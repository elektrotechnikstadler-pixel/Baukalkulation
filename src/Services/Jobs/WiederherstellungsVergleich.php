<?php
namespace App\Services\Jobs;

use App\Backup\Importer;
use App\Database\Dialect;

/**
 * Vergleicht eine wiederhergestellte Probe-Datenbank mit der Sicherung (AP-15):
 * Zeilenanzahlen, Identity-/Autoincrement-Zähler und Benutzer/Berechtigungen.
 *
 * $quelle ist die auf den aktuellen Schema-Stand gehobene Kopie der database.sqlite aus der
 * Sicherung (gleiche Grundlage wie beim Importer), $ziel die Probe-Datenbank nach dem Import.
 * Abweichungen werden als technische Kurzbeschreibungen ohne Inhaltsdaten geliefert.
 */
final class WiederherstellungsVergleich
{
    /** Tabellen, die der Importer aus baukalkulation.json statt aus der SQLite-Datei füllt. */
    private const JSON_TABELLEN = [
        'pauschalen'       => 'pauschalen',
        'stunden_katalog'  => 'stundenKatalog',
        'material_katalog' => 'materialKatalog',
    ];

    /** @var list<string> */
    private array $abweichungen = [];
    private int $tabellen = 0;
    private int $zeilen = 0;
    private int $sequenzen = 0;
    private int $benutzer = 0;

    /**
     * @param list<string> $quellTabellen Tabellen, die die Sicherung selbst enthielt (vor dem Anheben)
     * @param array<string,mixed> $jsonDaten Inhalt von baukalkulation.json ("data")
     */
    public function __construct(
        private readonly \PDO $quelle,
        private readonly \PDO $ziel,
        private readonly array $quellTabellen,
        private readonly array $jsonDaten,
    ) {}

    /** @return array{tabellenGeprueft:int,zeilenGeprueft:int,sequenzenGeprueft:int,benutzerGeprueft:int,abweichungen:list<string>} */
    public function pruefe(): array
    {
        $kopiert = [];
        foreach ($this->quellTabellen as $t) {
            if (Importer::uebernimmtTabelle($t, Importer::MODE_REPLACE) && preg_match('/^[a-z][a-z0-9_]*$/', $t) === 1) {
                $kopiert[] = $t;
            }
        }

        foreach ($kopiert as $t) {
            $this->zeilenVergleichen($t, $this->anzahl($this->quelle, $t));
        }
        foreach (self::JSON_TABELLEN as $t => $schluessel) {
            if (!is_array($this->jsonDaten[$schluessel] ?? null)) continue;
            $this->zeilenVergleichen($t, count($this->jsonDaten[$schluessel]));
        }
        $this->baustellenVergleichen();

        $this->sequenzenPruefen(array_values(array_unique([...$kopiert, 'baustellen'])));
        if (in_array('users', $kopiert, true)) {
            $this->benutzerVergleichen();
        }
        if (in_array('permissions_config', $kopiert, true)) {
            $this->rechteVergleichen();
        }

        return [
            'tabellenGeprueft'  => $this->tabellen,
            'zeilenGeprueft'    => $this->zeilen,
            'sequenzenGeprueft' => $this->sequenzen,
            'benutzerGeprueft'  => $this->benutzer,
            'abweichungen'      => $this->abweichungen,
        ];
    }

    private function zeilenVergleichen(string $tabelle, int $erwartet): void
    {
        $this->tabellen++;
        $ist = Dialect::for($this->ziel)->tableExists($this->ziel, $tabelle) ? $this->anzahl($this->ziel, $tabelle) : -1;
        $this->zeilen += max(0, $ist);
        if ($ist !== $erwartet) {
            $this->abweichungen[] = "{$tabelle}: Sicherung {$erwartet}, wiederhergestellt " . ($ist < 0 ? 'fehlt' : (string)$ist);
        }
    }

    /** Aktive Baustellen aus baukalkulation.json, archivierte aus database.sqlite (wie Importer). */
    private function baustellenVergleichen(): void
    {
        if (!is_array($this->jsonDaten['baustellen'] ?? null)) return;
        $ids = [];
        foreach ($this->jsonDaten['baustellen'] as $b) {
            if (is_array($b) && isset($b['id'])) $ids[(int)$b['id']] = true;
        }
        if (in_array('baustellen', $this->quellTabellen, true)) {
            foreach ($this->quelle->query('SELECT id FROM baustellen WHERE archiviert = 1')->fetchAll(\PDO::FETCH_COLUMN) as $id) {
                $ids[(int)$id] = true;
            }
        }
        $this->zeilenVergleichen('baustellen', count($ids));
    }

    /** @param list<string> $tabellen */
    private function sequenzenPruefen(array $tabellen): void
    {
        $pg = $this->ziel->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql';
        $spalten = $pg ? $this->identitySpaltenPgsql() : $this->autoincrementSpaltenSqlite();
        foreach ($tabellen as $t) {
            if (!isset($spalten[$t])) continue;
            $col = $spalten[$t];
            $max = (int)$this->ziel->query('SELECT COALESCE(MAX(' . Dialect::quoteIdentifier($col) . '), 0) FROM ' . Dialect::quoteIdentifier($t))->fetchColumn();
            $this->sequenzen++;
            if ($max <= 0) continue;
            $naechster = $pg ? $this->naechsterWertPgsql($t, $col) : $this->naechsterWertSqlite($t);
            if ($naechster <= $max) {
                $this->abweichungen[] = "{$t}: Zähler {$naechster} nicht größer als höchste ID {$max}";
            }
        }
    }

    /** @return array<string,string> Tabelle => Identity-Spalte */
    private function identitySpaltenPgsql(): array
    {
        $rows = $this->ziel->query(
            "SELECT table_name, column_name FROM information_schema.columns
              WHERE table_schema = current_schema() AND is_identity = 'YES'"
        )->fetchAll(\PDO::FETCH_NUM);
        $map = [];
        foreach ($rows as [$t, $c]) $map[(string)$t] = (string)$c;
        return $map;
    }

    /** @return array<string,string> Tabelle => "id" für AUTOINCREMENT-Tabellen */
    private function autoincrementSpaltenSqlite(): array
    {
        $map = [];
        $rows = $this->ziel->query("SELECT name, sql FROM sqlite_master WHERE type = 'table'")->fetchAll(\PDO::FETCH_NUM);
        foreach ($rows as [$t, $sql]) {
            if (preg_match('/\b(\w+)\s+INTEGER\s+PRIMARY\s+KEY\s+AUTOINCREMENT\b/i', (string)$sql, $m) === 1) {
                $map[(string)$t] = $m[1];
            }
        }
        return $map;
    }

    private function naechsterWertPgsql(string $tabelle, string $spalte): int
    {
        $stmt = $this->ziel->prepare('SELECT pg_get_serial_sequence(?, ?)');
        $stmt->execute([Dialect::quoteIdentifier($tabelle), $spalte]);
        $seq = (string)$stmt->fetchColumn();
        if ($seq === '') return 0;
        $row = $this->ziel->query("SELECT last_value, is_called FROM {$seq}")->fetch(\PDO::FETCH_NUM);
        if (!is_array($row)) return 0;
        $called = $row[1] === true || $row[1] === 't' || $row[1] === 1 || $row[1] === '1';
        return (int)$row[0] + ($called ? 1 : 0);
    }

    private function naechsterWertSqlite(string $tabelle): int
    {
        $stmt = $this->ziel->prepare('SELECT seq FROM sqlite_sequence WHERE name = ?');
        $stmt->execute([$tabelle]);
        return (int)$stmt->fetchColumn() + 1;
    }

    /** Benutzer mit Rolle, Sichtbarkeit, Sperre und Passwort-Hash müssen 1:1 übereinstimmen. */
    private function benutzerVergleichen(): void
    {
        $spalten = array_values(array_intersect(
            ['id', 'username', 'password', 'role', 'visibleBaustellen', 'isLocked', 'isSubunternehmer'],
            Dialect::for($this->ziel)->columns($this->ziel, 'users'),
        ));
        $quelle = $this->fingerabdruecke($this->quelle, $spalten);
        $ziel = $this->fingerabdruecke($this->ziel, $spalten);
        $this->benutzer = count($ziel);
        $unterschiede = count(array_diff_key($quelle, $ziel)) + count(array_diff_key($ziel, $quelle));
        foreach (array_intersect_key($quelle, $ziel) as $id => $fp) {
            if ($ziel[$id] !== $fp) $unterschiede++;
        }
        if ($unterschiede > 0) {
            $this->abweichungen[] = "users: {$unterschiede} Benutzer mit abweichenden Rechten/Zugangsdaten";
        }
        if ($quelle !== [] && (int)$this->ziel->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND COALESCE(isLocked, 0) = 0")->fetchColumn() === 0) {
            $this->abweichungen[] = 'users: kein aktiver Administrator nach Wiederherstellung';
        }
    }

    /**
     * @param list<string> $spalten
     * @return array<int,string> id => Hash der Werte
     */
    private function fingerabdruecke(\PDO $pdo, array $spalten): array
    {
        $cols = implode(', ', array_map([Dialect::class, 'quoteIdentifier'], $spalten));
        $map = [];
        foreach ($pdo->query("SELECT {$cols} FROM users")->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $werte = array_map(static fn ($v) => $v === null ? null : (string)$v, $row);
            $map[(int)$row['id']] = hash('sha256', (string)json_encode($werte));
        }
        return $map;
    }

    private function rechteVergleichen(): void
    {
        $lesen = static fn (\PDO $pdo): mixed => json_decode((string)$pdo->query('SELECT data FROM permissions_config WHERE id = 1')->fetchColumn(), true);
        if ($lesen($this->quelle) !== $lesen($this->ziel)) {
            $this->abweichungen[] = 'permissions_config: Rollenrechte weichen ab';
        }
    }

    private function anzahl(\PDO $pdo, string $tabelle): int
    {
        return (int)$pdo->query('SELECT COUNT(*) FROM ' . Dialect::quoteIdentifier($tabelle))->fetchColumn();
    }
}
