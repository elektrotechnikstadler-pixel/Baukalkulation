<?php

namespace App\Handlers;

use App\Auth;
use App\Database;
use App\Services\Gleitzeit;
use App\Services\Sollzeit;

/** Sollzeiten, Urlaubsanspruch und Gleitzeitkonto je Mitarbeiter. */
class SollzeitActions
{
    public function __construct(private \PDO $db, private array $body) {}

    /** set_sollstunden */
    public function setSollstunden(): void
    {
        Auth::requireRole('admin', 'master');
        Auth::requirePost();
        $target      = trim($this->body['username'] ?? '');
        $sollstunden = (float)($this->body['sollstunden'] ?? 0);
        if (strtolower($target) === 'systemadmin') jsonOut(['error' => 'Eigenschaften von Systemadmin nicht änderbar.'], 403);
        $cnt = $this->db->prepare("UPDATE users SET sollstunden = ? WHERE username = ?");
        $cnt->execute([$sollstunden, $target]);
        if ($cnt->rowCount() === 0) jsonOut(['error' => 'Benutzer nicht gefunden.'], 404);
        jsonOut(['ok' => true]);
    }

    /** get_sollstunden */
    public function getSollstunden(): void
    {
        Auth::requireRole('admin', 'master');
        $rows = $this->db->query("SELECT username, role, sollstunden FROM users ORDER BY LOWER(username)")->fetchAll();
        $result = array_map(fn($r) => [
            'username'     => $r['username'],
            'role'         => $r['role'],
            'sollstunden'  => (float)$r['sollstunden'],
        ], $rows);
        jsonOut(['ok' => true, 'users' => $result]);
    }

    /** set_sollstunden_tag */
    public function setSollstundenTag(): void
    {
        Auth::requireRole('admin', 'master');
        Auth::requirePost();
        $target = trim($this->body['username'] ?? '');
        $fields = [];
        $params = [];
        $weekdayFields = [
            'sollstundenMo', 'sollstundenDi', 'sollstundenMi', 'sollstundenDo',
            'sollstundenFr', 'sollstundenSa', 'sollstundenSo',
        ];
        $hasWeekdayInput = array_key_exists('sollzeitJeWochentag', $this->body);
        foreach ($weekdayFields as $field) {
            if (array_key_exists($field, $this->body)) $hasWeekdayInput = true;
        }
        if (array_key_exists('sollstundenTag', $this->body) || !$hasWeekdayInput) {
            $raw = $this->body['sollstundenTag'] ?? 8;
            if (!is_numeric($raw) || (float)$raw < 0 || (float)$raw > 24) {
                jsonOut(['error' => 'Sollstunden müssen numerisch zwischen 0 und 24 liegen.'], 400);
            }
            $fields[] = 'sollstundenTag = ?'; $params[] = (float)$raw;
        }
        if (array_key_exists('sollzeitJeWochentag', $this->body)) {
            $enabled = $this->body['sollzeitJeWochentag'];
            if (!in_array($enabled, [true, false, 0, 1, '0', '1'], true)) {
                jsonOut(['error' => 'Ungültiger Wert für Sollzeit je Wochentag.'], 400);
            }
            $fields[] = 'sollzeitJeWochentag = ?'; $params[] = $enabled ? 1 : 0;
        }
        foreach ($weekdayFields as $field) {
            if (!array_key_exists($field, $this->body)) continue;
            $raw = $this->body[$field];
            if (!is_numeric($raw) || (float)$raw < 0 || (float)$raw > 24) {
                jsonOut(['error' => 'Wochentags-Sollstunden müssen numerisch zwischen 0 und 24 liegen.'], 400);
            }
            $fields[] = $field . ' = ?'; $params[] = (float)$raw;
        }
        if (strtolower($target) === 'systemadmin') jsonOut(['error' => 'Eigenschaften von Systemadmin nicht änderbar.'], 403);
        $params[] = $target;
        $cnt = $this->db->prepare('UPDATE users SET ' . implode(', ', $fields) . ' WHERE username = ?');
        $cnt->execute($params);
        if ($cnt->rowCount() === 0) jsonOut(['error' => 'Benutzer nicht gefunden.'], 404);
        jsonOut(['ok' => true]);
    }

    /** set_soll_tage_woche */
    public function setSollTageWoche(): void
    {
        Auth::requireRole('admin', 'master');
        Auth::requirePost();
        $target = trim($this->body['username'] ?? '');
        $val    = (float)($this->body['sollTageWoche'] ?? 5);
        if ($val < 1) $val = 1;
        if ($val > 7) $val = 7;
        if (strtolower($target) === 'systemadmin') jsonOut(['error' => 'Eigenschaften von Systemadmin nicht änderbar.'], 403);
        $cnt = $this->db->prepare("UPDATE users SET sollTageWoche = ? WHERE username = ?");
        $cnt->execute([$val, $target]);
        if ($cnt->rowCount() === 0) jsonOut(['error' => 'Benutzer nicht gefunden.'], 404);
        jsonOut(['ok' => true]);
    }

    /** set_urlaubstage */
    public function setUrlaubstage(): void
    {
        Auth::requireRole('admin', 'master');
        Auth::requirePost();
        $target     = trim($this->body['username'] ?? '');
        $year       = (int)($this->body['year'] ?? date('Y'));
        $urlaubstage = Sollzeit::urlaubstageNormalisieren($this->body['urlaubstage'] ?? 30);
        if (strtolower($target) === 'systemadmin') jsonOut(['error' => 'Eigenschaften von Systemadmin nicht änderbar.'], 403);

        $row = Database::fetchOne($this->db, "SELECT urlaubstageProJahr FROM users WHERE username = ?", [$target]);
        if (!$row) jsonOut(['error' => 'Benutzer nicht gefunden.'], 404);
        $uProJahr = json_decode($row['urlaubstageProJahr'] ?? '{}', true) ?? [];
        $uProJahr[(string)$year] = $urlaubstage;
        $this->db->prepare("UPDATE users SET urlaubstageProJahr = ? WHERE username = ?")
                  ->execute([json_encode($uProJahr), $target]);
        jsonOut(['ok' => true]);
    }

    /** get_sollstunden_extended */
    public function getSollstundenExtended(): void
    {
        Auth::requireRole('admin', 'master');
        $rows = $this->db->query("SELECT username, role, sollstundenTag, sollTageWoche, arbeitstage, sollzeitJeWochentag, sollstundenMo, sollstundenDi, sollstundenMi, sollstundenDo, sollstundenFr, sollstundenSa, sollstundenSo, sollstunden, urlaubstageProJahr, showInZeitverwaltung, showInWochenplanung FROM users ORDER BY LOWER(username)")->fetchAll();
        $result = array_map(fn($r) => [
            'username'             => $r['username'],
            'role'                 => $r['role'],
            'sollstundenTag'       => (float)($r['sollstundenTag'] ?? 8),
            'sollTageWoche'        => (float)($r['sollTageWoche'] ?? 5),
            'arbeitstage'          => $r['arbeitstage'] ?? '1,2,3,4,5',
            'sollzeitJeWochentag'  => (bool)($r['sollzeitJeWochentag'] ?? 0),
            'sollstundenMo'        => (float)($r['sollstundenMo'] ?? 0),
            'sollstundenDi'        => (float)($r['sollstundenDi'] ?? 0),
            'sollstundenMi'        => (float)($r['sollstundenMi'] ?? 0),
            'sollstundenDo'        => (float)($r['sollstundenDo'] ?? 0),
            'sollstundenFr'        => (float)($r['sollstundenFr'] ?? 0),
            'sollstundenSa'        => (float)($r['sollstundenSa'] ?? 0),
            'sollstundenSo'        => (float)($r['sollstundenSo'] ?? 0),
            'sollstunden'          => (float)($r['sollstunden'] ?? 0),
            'urlaubstageProJahr'   => json_decode($r['urlaubstageProJahr'] ?? '{}', true) ?? [],
            'showInZeitverwaltung' => (bool)$r['showInZeitverwaltung'],
            'showInWochenplanung'  => (bool)$r['showInWochenplanung'],
        ], $rows);
        jsonOut(['ok' => true, 'users' => $result]);
    }

    /** get_user_sollstunden – eigene Sollstunden (für normalen User) */
    public function getUserSollstunden(): void
    {
        Auth::requireAuth();
        $username = $_SESSION['username'];
        $row = Database::fetchOne($this->db, "SELECT sollstundenTag, sollTageWoche, arbeitstage, sollzeitJeWochentag, sollstundenMo, sollstundenDi, sollstundenMi, sollstundenDo, sollstundenFr, sollstundenSa, sollstundenSo, sollstunden, urlaubstageProJahr FROM users WHERE username = ?", [$username]);
        if (!$row) jsonOut(['error' => 'Benutzer nicht gefunden.'], 404);
        jsonOut(['ok' => true, 'sollstundenTag' => (float)($row['sollstundenTag'] ?? 8), 'sollTageWoche' => (float)($row['sollTageWoche'] ?? 5), 'arbeitstage' => $row['arbeitstage'] ?? '1,2,3,4,5', 'sollzeitJeWochentag' => (bool)($row['sollzeitJeWochentag'] ?? 0), 'sollstundenMo' => (float)($row['sollstundenMo'] ?? 0), 'sollstundenDi' => (float)($row['sollstundenDi'] ?? 0), 'sollstundenMi' => (float)($row['sollstundenMi'] ?? 0), 'sollstundenDo' => (float)($row['sollstundenDo'] ?? 0), 'sollstundenFr' => (float)($row['sollstundenFr'] ?? 0), 'sollstundenSa' => (float)($row['sollstundenSa'] ?? 0), 'sollstundenSo' => (float)($row['sollstundenSo'] ?? 0), 'sollstunden' => (float)($row['sollstunden'] ?? 0), 'urlaubstageProJahr' => json_decode($row['urlaubstageProJahr'] ?? '{}', true) ?? []]);
    }

    /** get_gleitzeitkonto_buchungen – Buchungen für einen User */
    public function getGleitzeitBuchungen(): void
    {
        Auth::requireAuth();
        $username = $_GET['username'] ?? $_SESSION['username'];
        // Normale User dürfen nur eigene sehen
        if ($username !== $_SESSION['username'] && !Auth::canDo($this->db, 'canSeeStundenauswertung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }
        $rows = Database::fetchAll($this->db, "SELECT * FROM gleitzeitkonto_buchungen WHERE username = ? ORDER BY erstellt_am DESC", [$username]);
        jsonOut(['ok' => true, 'buchungen' => $rows]);
    }

    /** save_gleitzeitkonto_buchung – Admin bucht Gleitzeit (z.B. Auszahlung) */
    public function saveGleitzeitBuchung(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canSeeStundenauswertung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }
        Auth::requirePost();
        $target   = trim($this->body['username'] ?? '');
        $betrag   = (float)($this->body['betrag'] ?? 0);
        $kommentar = trim($this->body['kommentar'] ?? '');
        // Optionales Datum (z.B. für Jahreswechsel-Übertrag); Standardwert = heute
        $datumRaw  = trim($this->body['datum'] ?? '');
        $datum     = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $datumRaw) && strtotime($datumRaw)) ? $datumRaw : date('Y-m-d');
        if (!$target) jsonOut(['error' => 'Benutzername fehlt.'], 400);
        if (!$kommentar) jsonOut(['error' => 'Kommentar ist Pflicht.'], 400);

        $stmt = $this->db->prepare("INSERT INTO gleitzeitkonto_buchungen (username, datum, betrag, kommentar, erstellt_von, erstellt_am) VALUES (?,?,?,?,?,?)");
        $stmt->execute([$target, $datum, $betrag, $kommentar, $_SESSION['username'], date('Y-m-d H:i:s')]);
        jsonOut(['ok' => true]);
    }
}
