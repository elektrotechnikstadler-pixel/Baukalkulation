<?php

namespace App\Services\Zeiterfassung;

use App\Database;
use App\Services\Sollzeit;

/** Arbeitszeit-Konfiguration, Abwesenheits-Gutschrift und Urlaubskonto eines Mitarbeiters (aus ZeiterfassungActions herausgelöst, AP-08). */
final class Zeitkonto
{
    /** Abwesenheitstypen, die serverseitig immer mit Soll/Tag gutgeschrieben werden (Gleitzeit-neutral). */
    public const CREDITED_ABSENCE_TYPEN = ['urlaub', 'krank'];

    public function __construct(private \PDO $db) {}

    /**
     * Lädt die Arbeitszeit-Konfiguration eines Users.
     * @return array<string, mixed>
     */
    public function loadUserZeitConfig(string $username): array
    {
        $u = Database::fetchOne($this->db, "SELECT sollstundenTag, sollTageWoche, arbeitstage, sollzeitJeWochentag, sollstundenMo, sollstundenDi, sollstundenMi, sollstundenDo, sollstundenFr, sollstundenSa, sollstundenSo, urlaubstageProJahr FROM users WHERE username = ?", [$username]);
        $upj = json_decode((string)($u['urlaubstageProJahr'] ?? '{}'), true);
        if (!is_array($upj)) $upj = [];
        return $u + ['urlaubProJahr' => $upj];
    }

    /** Gutschrift-Stunden für einen Abwesenheitstag nach dem aktuellen Tages-Soll. */
    public function absenceStundenForDate(string $datum, array $zeitCfg): float
    {
        return Sollzeit::tagesSoll($zeitCfg, $datum);
    }

    /** Ermittelt das Urlaubs-Jahreslimit (Default 30, falls für das Jahr nichts hinterlegt). */
    public function urlaubLimitForYear(array $urlaubProJahr, string $year): float
    {
        return Sollzeit::urlaubsanspruch(['urlaubstageProJahr' => $urlaubProJahr], (int)$year);
    }

    /** Tage für Meldungen formatieren (12 bzw. 12,5). */
    public static function tageText(float $tage): string
    {
        return str_replace('.', ',', (string)$tage);
    }

    /** Summe der Urlaubstage eines Users in einem Jahr (halbe Tage zählen 0,5), optional ohne einen Eintrag. */
    public function urlaubTageImJahr(string $username, string $year, ?int $ohneEntryId = null): float
    {
        $sql = "SELECT typ, tagesanteil FROM zeiterfassung WHERE username = ? AND typ = 'urlaub' AND substr(datum,1,4) = ?";
        $params = [$username, $year];
        if ($ohneEntryId !== null) {
            $sql .= ' AND entryId <> ?';
            $params[] = $ohneEntryId;
        }
        $summe = 0.0;
        foreach (Database::fetchAll($this->db, $sql, $params) as $r) $summe += Sollzeit::urlaubTage($r);
        return $summe;
    }
}
