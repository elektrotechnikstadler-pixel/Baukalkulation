<?php

use Phinx\Migration\AbstractMigration;

/**
 * AP-05: Audit-Einträge tragen die Request-ID der auslösenden Anfrage (Zuordnung Fehlermeldung ↔ Audit/Log).
 */
final class AddRequestIdToAuditLog extends AbstractMigration
{
    public function up(): void
    {
        $this->table('audit_log')
            ->addColumn('request_id', 'string', ['limit' => 64, 'null' => false, 'default' => ''])
            ->addIndex(['request_id'], ['name' => 'idx_audit_log_request_id'])
            ->update();
    }

    public function down(): void
    {
        $this->table('audit_log')
            ->removeIndexByName('idx_audit_log_request_id')
            ->removeColumn('request_id')
            ->update();
    }
}
