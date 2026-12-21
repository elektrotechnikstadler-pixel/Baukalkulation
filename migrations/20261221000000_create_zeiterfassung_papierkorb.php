<?php

use Phinx\Migration\AbstractMigration;

/**
 * Papierkorb der Zeiterfassung (v3.0.53): gelöschte Stundenbuchungen werden 90 Tage aufbewahrt und
 * lassen sich wiederherstellen. `daten` enthält die vollständige Zeile als JSON.
 * DDL in SQLite-Syntax, PgsqlDialect::translate() übersetzt für PostgreSQL.
 */
final class CreateZeiterfassungPapierkorb extends AbstractMigration
{
    public function up(): void
    {
        $pdo = $this->getAdapter()->getConnection();
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS zeiterfassung_papierkorb (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                username TEXT NOT NULL DEFAULT '',
                entryId INTEGER,
                datum TEXT NOT NULL DEFAULT '',
                typ TEXT NOT NULL DEFAULT '',
                stunden REAL NOT NULL DEFAULT 0,
                baustelleName TEXT NOT NULL DEFAULT '',
                daten TEXT NOT NULL DEFAULT '',
                geloeschtVon TEXT NOT NULL DEFAULT '',
                geloeschtAm TEXT NOT NULL DEFAULT ''
            )
        ");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_ze_papierkorb_am ON zeiterfassung_papierkorb(geloeschtAm)');
    }

    public function down(): void
    {
        $this->getAdapter()->getConnection()->exec('DROP TABLE IF EXISTS zeiterfassung_papierkorb');
    }
}
