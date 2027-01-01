<?php

declare(strict_types=1);

namespace App\Services;

/**
 * AP-05: Zentrales Audit sensibler API-Aktionen. Am Ende der Anfrage wird ein Eintrag `api_aufruf` geschrieben,
 * wenn die Aktion abgewiesen wurde (Status >= 400, z. B. fehlende Rechte) oder der Handler selbst nichts
 * protokolliert hat. Jeder Audit-Eintrag trägt die Request-ID (AuditService).
 */
final class ApiAudit
{
    public const SENSIBEL = [
        'add_user', 'delete_user', 'set_role', 'set_visibility', 'admin_reset_password', 'unlock_user',
        'restore', 'backup_create', 'backup_download', 'backup_upload', 'backup_upload_replace',
        'system_einstellungen_speichern', 'job_anfordern', 'secret_key_anzeigen',
        'delete_archive', 'clear_archive', 'repair_archiv_projekte', 'upload_archive_all', 'upload_archive_json',
        'admin_edit_zeiterfassung', 'admin_delete_zeiterfassung', 'admin_add_zeiterfassung', 'zeiterfassung_wiederherstellen',
        'delete_kunde', 'export_kunde', 'dsgvo_delete_kunde', 'delete_rechnung', 'delete_file',
        'set_permissions', 'save_settings', 'upload_logo', 'save_storage_paths', 'browse_directory',
        'download_audit_log', 'update_start', 'datanorm_clear', 'oci_save_lieferant', 'oci_delete_lieferant',
        'get_wochenplan_display_token', 'hintergrund_neustart',
    ];

    public static function istSensibel(string $aktion): bool
    {
        return in_array($aktion, self::SENSIBEL, true);
    }

    public static function beobachten(string $aktion): void
    {
        if (!self::istSensibel($aktion)) {
            return;
        }
        $vorher = AuditService::eintraegeImRequest();
        register_shutdown_function(static function () use ($aktion, $vorher): void {
            $status = (int)http_response_code();
            if ($status < 400 && AuditService::eintraegeImRequest() > $vorher) {
                return;
            }
            AuditService::log('api_aufruf', sprintf(
                '%s → HTTP %d (IP %s)',
                $aktion,
                $status,
                ClientIp::ermitteln($_SERVER),
            ));
        });
    }
}
