<?php

namespace App\Services\Zeiterfassung;

use App\Database;

/** Revision (Optimistic Locking), Änderungs- und Umbuchungsprotokoll der Zeiterfassung (aus ZeiterfassungActions herausgelöst, AP-08). */
final class ZeitProtokoll
{
    public function __construct(private \PDO $db) {}

    /** Aktuelle Zeiterfassungs-Revision eines Benutzers (Optimistic Locking). */
    public function currentZeitRev(string $username): int
    {
        $row = Database::fetchOne($this->db, "SELECT rev FROM zeiterfassung_meta WHERE username = ?", [$username]);
        return (int)($row['rev'] ?? 0);
    }

    /**
     * Erhöht die Zeiterfassungs-Revision eines Benutzers und liefert den neuen Wert.
     * Öffentlich, weil auch das Verschieben einer Projektbuchung (move_position) die
     * Zeiterfassung ändert und andere Geräte das erkennen müssen.
     */
    public static function bumpZeitRev(\PDO $db, string $username): int
    {
        $db->prepare("
            INSERT INTO zeiterfassung_meta (username, rev, updatedAt, updatedBy)
            VALUES (?, 1, ?, ?)
            ON CONFLICT(username) DO UPDATE SET
                rev       = zeiterfassung_meta.rev + 1,
                updatedAt = excluded.updatedAt,
                updatedBy = excluded.updatedBy
        ")->execute([$username, date('Y-m-d H:i:s'), (string)($_SESSION['username'] ?? '')]);
        $row = Database::fetchOne($db, "SELECT rev FROM zeiterfassung_meta WHERE username = ?", [$username]);
        return (int)($row['rev'] ?? 0);
    }

    /**
     * Schreibt Projektumbuchungen in den Audit-Trail (Anforderung: lückenlose
     * Historie mit altem/neuem Projektbezug, Zeitstempel und Bearbeiter).
     */
    public function writeMoveLogs(string $targetUser, array $moves, string $bearbeiter, string $now): void
    {
        $stmt = $this->db->prepare(
            "INSERT INTO zeiterfassung_log (username, entryId, aktion, alteWerte, neueWerte, geaendertVon, geaendertAm)
             VALUES (?,?,'move',?,?,?,?)"
        );
        foreach ($moves as $m) {
            $stmt->execute([
                $targetUser,
                $m['entryId'] ?? null,
                json_encode($m['alt'] ?? [], JSON_UNESCAPED_UNICODE),
                json_encode($m['neu'] ?? [], JSON_UNESCAPED_UNICODE),
                $bearbeiter,
                $now,
            ]);
        }
    }

    public function writeAuditLog(string $username, array $oldRows, array $newEntries): void
    {
        $now = date('Y-m-d H:i:s');
        $logStmt = $this->db->prepare("INSERT INTO zeiterfassung_log (username, entryId, aktion, alteWerte, neueWerte, geaendertVon, geaendertAm) VALUES (?,?,?,?,?,?,?)");

        // Index old/new by entryId
        $oldById = [];
        foreach ($oldRows as $r) {
            $eid = $r['entryId'] !== null ? (int)$r['entryId'] : null;
            if ($eid !== null) $oldById[$eid] = $r;
        }
        $newById = [];
        foreach ($newEntries as $e) {
            $eid = $e['id'] ?? null;
            if ($eid !== null) $newById[$eid] = $e;
        }

        // Deleted entries
        foreach ($oldById as $eid => $old) {
            if (!isset($newById[$eid])) {
                $logStmt->execute([$username, $eid, 'delete', json_encode($old, JSON_UNESCAPED_UNICODE), '', $username, $now]);
            }
        }

        // New entries
        foreach ($newById as $eid => $ne) {
            if (!isset($oldById[$eid])) {
                $logStmt->execute([$username, $eid, 'create', '', json_encode($ne, JSON_UNESCAPED_UNICODE), $username, $now]);
            }
        }

        // Modified entries (only log if key fields changed)
        foreach ($newById as $eid => $ne) {
            if (!isset($oldById[$eid])) continue;
            $old = $oldById[$eid];
            $changed = ($old['datum'] ?? '') !== ($ne['datum'] ?? '')
                || ($old['typ'] ?? '') !== ($ne['typ'] ?? '')
                || abs((float)($old['stunden'] ?? 0) - (float)($ne['stunden'] ?? 0)) > 0.001
                || ($old['von'] ?? '') !== ($ne['von'] ?? '')
                || ($old['bis'] ?? '') !== ($ne['bis'] ?? '')
                || abs((float)($old['pause'] ?? 0) - (float)($ne['pause'] ?? 0)) > 0.001;
            if ($changed) {
                $logStmt->execute([$username, $eid, 'edit', json_encode($old, JSON_UNESCAPED_UNICODE), json_encode($ne, JSON_UNESCAPED_UNICODE), $username, $now]);
            }
        }
    }

    /** Erzeugt eine RFC-4122-v4-UUID für Einträge ohne clientseitige Identität. */
    public static function newUuid(): string
    {
        $b = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }
}
