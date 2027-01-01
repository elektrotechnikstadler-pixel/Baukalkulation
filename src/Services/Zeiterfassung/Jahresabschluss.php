<?php

namespace App\Services\Zeiterfassung;

use App\Auth;
use App\Database;
use App\Services\Sollzeit;

/** Abschluss-Sperre: Stundenbuchungen abgeschlossener Jahre bleiben unverändert (aus ZeiterfassungActions herausgelöst, AP-08). */
final class Jahresabschluss
{
    public function __construct(private \PDO $db) {}

    /** Bis einschließlich dieses Jahres sind Stundenbuchungen abgeschlossen (0 = kein Abschluss). */
    public function abschlussJahr(?array $settings = null): int
    {
        $settings ??= Auth::loadSettings($this->db);
        return max(0, (int)($settings['zeiterfassung_abschluss_jahr'] ?? 0));
    }

    public static function imAbgeschlossenenJahr(string $datum, int $abschlussJahr): bool
    {
        if ($abschlussJahr <= 0 || !preg_match('/^(\d{4})-/', $datum, $m)) return false;
        return (int)$m[1] <= $abschlussJahr;
    }

    public static function abschlussFehlerText(int $abschlussJahr): string
    {
        return "Die Stundenbuchungen bis einschließlich {$abschlussJahr} sind abgeschlossen und können nicht mehr "
            . 'geändert oder gelöscht werden. Ein Administrator kann den Abschluss im Jahreswechsel-Assistenten aufheben.';
    }

    public function abschlussFehler(int $abschlussJahr): never
    {
        jsonOut([
            'error'         => self::abschlussFehlerText($abschlussJahr),
            'code'          => 'jahr_abgeschlossen',
            'abschlussJahr' => $abschlussJahr,
        ], 403);
    }

    /**
     * save_zeiterfassung ersetzt alle Buchungen eines Benutzers. Buchungen abgeschlossener Jahre
     * müssen unverändert mitgesendet werden (Abgleich über entryId, ohne entryId über clientUuid);
     * neue, geänderte oder fehlende Buchungen dieser Jahre lehnt der Server ab. Fehlen sie in einem
     * Teil-Stand (fullSnapshot = false), werden sie unverändert übernommen. Gespeichert werden immer
     * die Werte aus der Datenbank – auch die Gutschrift für Urlaub/Krank wird nicht neu berechnet.
     *
     * @param list<mixed> $entries
     * @return list<mixed>
     */
    public function abschlussImSaveSichern(string $username, array $entries, bool $fullSnapshot, int $abschlussJahr): array
    {
        if ($abschlussJahr <= 0) return $entries;
        $gesperrt = [];
        foreach (Database::fetchAll($this->db, "SELECT entryId, datum, typ, baustelleId, stunden, bemerkung, von, bis, pause, stundenKatId, clientUuid, tagesanteil FROM zeiterfassung WHERE username = ? ORDER BY pk", [$username]) as $r) {
            if (self::imAbgeschlossenenJahr((string)$r['datum'], $abschlussJahr)) $gesperrt[] = $r;
        }
        $nachId = [];
        $nachUuid = [];
        foreach ($gesperrt as $k => $r) {
            if ($r['entryId'] !== null) $nachId[(int)$r['entryId']] = $k;
            if ((string)$r['clientUuid'] !== '') $nachUuid[(string)$r['clientUuid']] = $k;
        }

        $getroffen = [];
        foreach ($entries as $i => $e) {
            if (!is_array($e)) continue;
            $eid  = isset($e['id']) && $e['id'] !== '' ? (int)$e['id'] : 0;
            $uuid = trim((string)($e['clientUuid'] ?? ''));
            $k = $eid > 0 ? ($nachId[$eid] ?? null) : ($uuid !== '' ? ($nachUuid[$uuid] ?? null) : null);
            if ($k === null) {
                if (self::imAbgeschlossenenJahr((string)($e['datum'] ?? ''), $abschlussJahr)) $this->abschlussFehler($abschlussJahr);
                continue;
            }
            if (isset($getroffen[$k]) || !self::unveraendert($gesperrt[$k], $e)) $this->abschlussFehler($abschlussJahr);
            $getroffen[$k] = true;
            $entries[$i] = self::eintragAusZeile($gesperrt[$k]);
        }
        foreach ($gesperrt as $k => $r) {
            if (isset($getroffen[$k])) continue;
            if ($fullSnapshot) $this->abschlussFehler($abschlussJahr);
            $entries[] = self::eintragAusZeile($r);
        }
        return $entries;
    }

    /** Vergleicht eine gespeicherte Buchung mit dem gesendeten Stand (nur fachliche Felder). */
    public static function unveraendert(array $r, array $e): bool
    {
        $text = static fn(mixed $v): string => trim((string)($v ?? ''));
        $id   = static fn(mixed $v): ?int => ($v === null || $v === '') ? null : (int)$v;
        $typ  = $text($r['typ']);
        if ($text($e['datum'] ?? '') !== $text($r['datum']) || $text($e['typ'] ?? '') !== $typ) return false;
        if ($id($e['baustelleId'] ?? null) !== $id($r['baustelleId'])) return false;
        if ($text($e['bemerkung'] ?? '') !== $text($r['bemerkung'])) return false;
        if ($text($e['von'] ?? '') !== $text($r['von']) || $text($e['bis'] ?? '') !== $text($r['bis'])) return false;
        if (abs((float)($e['pause'] ?? 0) - (float)$r['pause']) > 0.001) return false;
        if (!in_array($typ, Zeitkonto::CREDITED_ABSENCE_TYPEN, true) && abs((float)($e['stunden'] ?? 0) - (float)$r['stunden']) > 0.005) return false;
        if ($typ === 'urlaub' && array_key_exists('tagesanteil', $e)
            && abs(Sollzeit::tagesanteil($e) - (float)$r['tagesanteil']) > 0.001) return false;
        return true;
    }

    /** Gespeicherte Zeile im Eingabeformat von save_zeiterfassung. */
    public static function eintragAusZeile(array $r): array
    {
        return [
            'id'           => $r['entryId'] !== null ? (int)$r['entryId'] : null,
            'datum'        => (string)$r['datum'],
            'typ'          => (string)$r['typ'],
            'baustelleId'  => $r['baustelleId'] !== null ? (int)$r['baustelleId'] : null,
            'stunden'      => (float)$r['stunden'],
            'bemerkung'    => (string)$r['bemerkung'],
            'von'          => (string)$r['von'],
            'bis'          => (string)$r['bis'],
            'pause'        => (float)$r['pause'],
            'stundenKatId' => $r['stundenKatId'] !== null ? (int)$r['stundenKatId'] : null,
            'clientUuid'   => (string)$r['clientUuid'],
            'tagesanteil'  => (float)$r['tagesanteil'],
            '_gesperrt'    => true,
        ];
    }
}
