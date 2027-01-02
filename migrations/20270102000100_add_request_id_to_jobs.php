<?php

use Phinx\Migration\AbstractMigration;

/**
 * AP-17: Jobläufe und manuelle Job-Aufträge tragen die Request-/Correlation-ID der auslösenden Anfrage bzw. des
 * Zeitplaner-Laufs (Zuordnung HTTP-Aufruf ↔ Auftrag ↔ Joblauf ↔ Audit ↔ Log). Beide Tabellen sind serverlokal
 * (nicht Teil der Sicherung). DDL in SQLite-Syntax, PgsqlDialect::translate() übersetzt für PostgreSQL.
 */
final class AddRequestIdToJobs extends AbstractMigration
{
    public function up(): void
    {
        $pdo = $this->getAdapter()->getConnection();
        $pdo->exec("ALTER TABLE job_laeufe ADD COLUMN requestId TEXT NOT NULL DEFAULT ''");
        $pdo->exec("ALTER TABLE job_auftraege ADD COLUMN requestId TEXT NOT NULL DEFAULT ''");
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_job_laeufe_request_id ON job_laeufe (requestId)');
    }

    public function down(): void
    {
        throw new \RuntimeException('AP-17: Migration ist nur vorwärts vorgesehen.');
    }
}
