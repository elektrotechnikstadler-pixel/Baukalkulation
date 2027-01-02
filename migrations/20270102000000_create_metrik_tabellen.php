<?php

use Phinx\Migration\AbstractMigration;

/**
 * AP-16: Zähler für den Monitoring-Export (HTTP je API-Gruppe, Anmeldungen, langsame Abfragen) und Zwischenwerte
 * teurer Messungen. DDL in SQLite-Syntax, PgsqlDialect::translate() übersetzt für PostgreSQL.
 * Serverlokal – nicht Teil der Sicherung (Importer::SKIP_TABLES).
 */
final class CreateMetrikTabellen extends AbstractMigration
{
    public function up(): void
    {
        $pdo = $this->getAdapter()->getConnection();
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS metrik_zaehler (
                schluessel TEXT NOT NULL PRIMARY KEY,
                name TEXT NOT NULL DEFAULT '',
                labels TEXT NOT NULL DEFAULT '',
                wert INTEGER NOT NULL DEFAULT 0,
                aktualisiertAm INTEGER NOT NULL DEFAULT 0
            )
        ");
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS metrik_zwischenwerte (
                name TEXT NOT NULL PRIMARY KEY,
                wert INTEGER NOT NULL DEFAULT 0,
                gemessenAm INTEGER NOT NULL DEFAULT 0
            )
        ");
    }

    public function down(): void
    {
        $pdo = $this->getAdapter()->getConnection();
        $pdo->exec('DROP TABLE IF EXISTS metrik_zwischenwerte');
        $pdo->exec('DROP TABLE IF EXISTS metrik_zaehler');
    }
}
