<?php
namespace App\Services\Jobs;

use App\Core\ModuleLoader;
use App\Database\ConnectionConfig;
use App\Database\Dialect;
use App\Database\Migrator;

/**
 * Leere, isolierte Zieldatenbank für die Wiederherstellungs-Probe (AP-15).
 *
 * - SQLite: eigene Datei im Temp-Verzeichnis.
 * - PostgreSQL: temporäres Schema "bk_probe_<zeit>_<zufall>" in derselben Datenbank über eine
 *   eigene Verbindung (kein CREATEDB-Recht nötig). Der search_path zeigt ausschließlich auf das
 *   Probe-Schema, damit nie versehentlich Live-Tabellen gelesen oder beschrieben werden; citext
 *   wird dort als Domäne über den Typ der installierten Erweiterung bereitgestellt.
 *
 * aufraeumen() entfernt Datei bzw. Schema vollständig; liegengebliebene Probe-Schemata älter als
 * einen Tag (z. B. nach Prozessabbruch) werden beim nächsten Öffnen entfernt.
 */
final class WiederherstellungsZiel
{
    private const SCHEMA_PREFIX = 'bk_probe_';

    private function __construct(
        public readonly \PDO $pdo,
        public readonly string $art,
        private readonly ?string $datei,
        private readonly ?string $schema,
    ) {}

    public static function oeffnen(string $art): self
    {
        return $art === 'pgsql' ? self::oeffnePgsql() : self::oeffneSqlite();
    }

    /** Schema auf den aktuellen Stand heben (Kern + Module), wie BackupWriter::exportToSqlite(). */
    public function migrieren(): void
    {
        Migrator::migrate($this->pdo, null, null, $this->schema);
        (new ModuleLoader($this->pdo))->migrateAll(false);
        if ($this->schema !== null) {
            // Phinx ergänzt beim Anlegen der Migrationstabelle "public" im search_path – zurücksetzen.
            $this->searchPathSetzen();
        }
    }

    public function aufraeumen(): void
    {
        if ($this->schema !== null) {
            try {
                if ($this->pdo->inTransaction()) $this->pdo->rollBack();
                $this->pdo->exec('DROP SCHEMA IF EXISTS ' . Dialect::quoteIdentifier($this->schema) . ' CASCADE');
            } catch (\Throwable $e) {
                error_log('[WiederherstellungsProbe] Probe-Schema nicht entfernt: ' . $e->getMessage());
            }
            return;
        }
        if ($this->datei === null) return;
        gc_collect_cycles();
        set_error_handler(static fn (): bool => true);
        try {
            foreach ([$this->datei, $this->datei . '-wal', $this->datei . '-shm'] as $f) {
                if (is_file($f)) unlink($f);
            }
            $dir = dirname($this->datei);
            if (is_dir($dir)) rmdir($dir);
        } finally {
            restore_error_handler();
        }
    }

    private static function oeffneSqlite(): self
    {
        $dir = rtrim(sys_get_temp_dir(), '/\\') . '/bk_probe_ziel_' . bin2hex(random_bytes(6));
        if (!mkdir($dir, 0700, true)) {
            throw new \RuntimeException('Temp-Verzeichnis für die Probe nicht anlegbar.');
        }
        $datei = $dir . '/database.sqlite';
        return new self(ConnectionConfig::openSqlite($datei), 'sqlite', $datei, null);
    }

    private static function oeffnePgsql(): self
    {
        $pdo = ConnectionConfig::openPgsql();
        self::altlastenEntfernen($pdo);

        $schema = self::SCHEMA_PREFIX . time() . '_' . bin2hex(random_bytes(4));
        $citextSchema = $pdo->query(
            "SELECT n.nspname FROM pg_extension e JOIN pg_namespace n ON n.oid = e.extnamespace WHERE e.extname = 'citext'"
        )->fetchColumn();

        $pdo->exec('CREATE SCHEMA ' . Dialect::quoteIdentifier($schema));
        $ziel = new self($pdo, 'pgsql', null, $schema);
        try {
            $ziel->searchPathSetzen();
            if (is_string($citextSchema) && $citextSchema !== '') {
                $pdo->exec('CREATE DOMAIN ' . Dialect::quoteIdentifier($schema) . '.citext AS '
                    . Dialect::quoteIdentifier($citextSchema) . '.citext');
            }
        } catch (\Throwable $e) {
            $ziel->aufraeumen();
            throw $e;
        }
        return $ziel;
    }

    private function searchPathSetzen(): void
    {
        $this->pdo->exec('SET search_path TO ' . Dialect::quoteIdentifier((string)$this->schema));
        $aktuell = (string)$this->pdo->query('SELECT current_schema()')->fetchColumn();
        if ($aktuell !== $this->schema) {
            throw new \RuntimeException('Probe-Schema ist nicht aktiv.');
        }
    }

    private static function altlastenEntfernen(\PDO $pdo): void
    {
        $grenze = time() - 86400;
        $namen = $pdo->query(
            "SELECT nspname FROM pg_namespace WHERE nspname LIKE 'bk\\_probe\\_%'"
        )->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($namen as $name) {
            if (preg_match('/^bk_probe_(\d+)_[0-9a-f]+$/', (string)$name, $m) !== 1 || (int)$m[1] >= $grenze) continue;
            try {
                $pdo->exec('DROP SCHEMA IF EXISTS ' . Dialect::quoteIdentifier((string)$name) . ' CASCADE');
            } catch (\Throwable $e) {
                error_log('[WiederherstellungsProbe] Altes Probe-Schema nicht entfernt: ' . $e->getMessage());
            }
        }
    }
}
