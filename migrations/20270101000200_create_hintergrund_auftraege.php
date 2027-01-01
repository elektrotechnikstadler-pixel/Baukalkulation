<?php

use Phinx\Migration\AbstractMigration;

/**
 * AP-06: Warteschlange für Langläufer (KI-Belegerkennung, Erinnerungen, E-Mail-Versand …) außerhalb des
 * Web-Requests. DDL in SQLite-Syntax, PgsqlDialect::translate() übersetzt für PostgreSQL.
 * Serverlokal – nicht Teil der Sicherung (Importer::SKIP_TABLES).
 */
final class CreateHintergrundAuftraege extends AbstractMigration
{
    public function up(): void
    {
        $pdo = $this->getAdapter()->getConnection();
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS hintergrund_auftraege (
                id TEXT NOT NULL PRIMARY KEY,
                typ TEXT NOT NULL DEFAULT '',
                status TEXT NOT NULL DEFAULT 'wartend',
                erstelltAm TEXT NOT NULL DEFAULT '',
                gestartetAm TEXT NOT NULL DEFAULT '',
                beendetAm TEXT NOT NULL DEFAULT '',
                aktualisiertAm TEXT NOT NULL DEFAULT '',
                naechsterVersuchAm TEXT NOT NULL DEFAULT '',
                versuche INTEGER NOT NULL DEFAULT 0,
                maxVersuche INTEGER NOT NULL DEFAULT 1,
                fortschritt INTEGER NOT NULL DEFAULT 0,
                fortschrittText TEXT NOT NULL DEFAULT '',
                abbrechen INTEGER NOT NULL DEFAULT 0,
                angefordertVon TEXT NOT NULL DEFAULT '',
                requestId TEXT NOT NULL DEFAULT '',
                payload TEXT NOT NULL DEFAULT '{}',
                ergebnis TEXT NOT NULL DEFAULT '{}',
                fehlerCode TEXT NOT NULL DEFAULT '',
                meldung TEXT NOT NULL DEFAULT ''
            )
        ");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_hintergrund_status ON hintergrund_auftraege(status, naechsterVersuchAm)');
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_hintergrund_von ON hintergrund_auftraege(angefordertVon, status)');
    }

    public function down(): void
    {
        $this->getAdapter()->getConnection()->exec('DROP TABLE IF EXISTS hintergrund_auftraege');
    }
}
