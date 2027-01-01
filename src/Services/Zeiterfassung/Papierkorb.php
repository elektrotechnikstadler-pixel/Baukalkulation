<?php

namespace App\Services\Zeiterfassung;



/** Papierkorb gelöschter Stundenbuchungen (aus ZeiterfassungActions herausgelöst, AP-08). */
final class Papierkorb
{
    /** Aufbewahrungsdauer gelöschter Stundenbuchungen im Papierkorb. */
    public const PAPIERKORB_TAGE = 90;

    /** Spalten, die beim Wiederherstellen aus dem Papierkorb übernommen werden. */
    public const PAPIERKORB_SPALTEN = [
        'entryId', 'datum', 'typ', 'baustelleId', 'stunden', 'bemerkung', 'von', 'bis', 'pause', 'stundenKatId',
        'clientUuid', 'status', 'errorCode', 'errorMessage', 'baustelleName', 'createdAt', 'updatedAt', 'quelle', 'tagesanteil',
    ];

    public function __construct(private \PDO $db) {}

    /** Legt eine vollständige Zeile aus `zeiterfassung` im Papierkorb ab. */
    public function inPapierkorb(string $username, array $zeile, string $geloeschtVon, string $now): void
    {
        unset($zeile['pk']);
        $this->db->prepare(
            "INSERT INTO zeiterfassung_papierkorb (username, entryId, datum, typ, stunden, baustelleName, daten, geloeschtVon, geloeschtAm)
             VALUES (?,?,?,?,?,?,?,?,?)"
        )->execute([
            $username,
            $zeile['entryId'] !== null ? (int)$zeile['entryId'] : null,
            (string)($zeile['datum'] ?? ''),
            (string)($zeile['typ'] ?? ''),
            (float)($zeile['stunden'] ?? 0),
            (string)($zeile['baustelleName'] ?? ''),
            json_encode($zeile, JSON_UNESCAPED_UNICODE),
            $geloeschtVon,
            $now,
        ]);
    }

    public static function papierkorbGrenze(): string
    {
        return date('Y-m-d H:i:s', strtotime('-' . self::PAPIERKORB_TAGE . ' days'));
    }

    /** Entfernt Papierkorb-Einträge, die älter als die Aufbewahrungsdauer sind. */
    public function papierkorbBereinigen(): void
    {
        $this->db->prepare("DELETE FROM zeiterfassung_papierkorb WHERE geloeschtAm < ?")->execute([self::papierkorbGrenze()]);
    }
}
