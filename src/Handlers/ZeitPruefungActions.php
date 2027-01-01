<?php

namespace App\Handlers;

use App\Auth;
use App\Database;

/** Wochen- und Tagesprüfung der Zeiterfassung durch Vorgesetzte. */
class ZeitPruefungActions
{
    public function __construct(private \PDO $db, private array $body) {}

    /** load_wochenpruefung – Prüfstatus aller User/KW als {username: {kw: {...}}} */
    public function loadWochenpruefung(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canSeeWochenpruefung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }

        $rows = Database::fetchAll($this->db, "SELECT * FROM zeiterfassung_wochenpruefung", []);
        $result = [];
        foreach ($rows as $r) {
            $un = $r['username'];
            $kw = $r['kw'];
            if (!isset($result[$un])) $result[$un] = [];
            $result[$un][$kw] = [
                'geprueft'    => (bool)$r['geprueft'],
                'geprueftVon' => $r['geprueftVon'],
                'geprueftAm'  => $r['geprueftAm'],
                'kommentar'   => $r['kommentar'],
            ];
        }
        jsonOut(['ok' => true, 'pruefungen' => $result]);
    }

    /** save_wochenpruefung – Prüfstatus für username+kw setzen */
    public function saveWochenpruefung(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canSeeWochenpruefung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }
        Auth::requirePost();

        $username  = trim($this->body['username'] ?? '');
        $kw        = trim($this->body['kw'] ?? '');
        $geprueft  = isset($this->body['geprueft']) ? (bool)$this->body['geprueft'] : false;
        $kommentar = trim($this->body['kommentar'] ?? '');

        if (!$username || !$kw) {
            http_response_code(400);
            jsonOut(['ok' => false, 'error' => 'username und kw sind Pflichtfelder'], 400);
            return;
        }

        // KW-Format validieren (YYYY-WNN)
        if (!preg_match('/^\d{4}-W\d{1,2}$/', $kw)) {
            http_response_code(400);
            jsonOut(['ok' => false, 'error' => 'Ungültiges KW-Format (erwartet: YYYY-WNN)'], 400);
            return;
        }

        $supervisor = $_SESSION['username'] ?? '';
        $now        = date('Y-m-d H:i:s');

        $stmt = $this->db->prepare("
            INSERT INTO zeiterfassung_wochenpruefung (username, kw, geprueft, geprueftVon, geprueftAm, kommentar)
            VALUES (?, ?, ?, ?, ?, ?)
            ON CONFLICT(username, kw) DO UPDATE SET
                geprueft   = excluded.geprueft,
                geprueftVon = excluded.geprueftVon,
                geprueftAm  = excluded.geprueftAm,
                kommentar   = excluded.kommentar
        ");
        $stmt->execute([$username, $kw, $geprueft ? 1 : 0, $supervisor, $geprueft ? $now : '', $kommentar]);

        // Kopplung: Wochenprüfung überträgt sich auf alle Tage der KW (persistiert).
        // Wird die Woche abgehakt, gelten alle erfassten Tage dieser Woche als geprüft;
        // wird sie zurückgesetzt, werden dieselben Tage wieder auf ungeprüft gesetzt.
        $this->propagateWochenpruefungToTage($username, $kw, $geprueft, $supervisor, $now);

        jsonOut(['ok' => true]);
    }

    /**
     * Überträgt den Prüfstatus einer KW auf alle Tage mit Zeiterfassungs-Einträgen
     * in dieser Woche (Mo–So).
     */
    private function propagateWochenpruefungToTage(string $username, string $kw, bool $geprueft, string $supervisor, string $now): void
    {
        if (!preg_match('/^(\d{4})-W(\d{1,2})$/', $kw, $mKw)) {
            return;
        }
        $year = (int)$mKw[1];
        $week = (int)$mKw[2];

        // Montag der ISO-Woche bestimmen, Sonntag = +6 Tage
        $monday = new \DateTime();
        $monday->setISODate($year, $week);
        $mondayKey = $monday->format('Y-m-d');
        $sunday = (clone $monday)->modify('+6 days');
        $sundayKey = $sunday->format('Y-m-d');

        $days = Database::fetchAll(
            $this->db,
            "SELECT DISTINCT datum FROM zeiterfassung WHERE username = ? AND datum >= ? AND datum <= ?",
            [$username, $mondayKey, $sundayKey]
        );
        if (!$days) {
            return;
        }

        $stmt = $this->db->prepare("
            INSERT INTO zeiterfassung_tagespruefung (username, datum, geprueft, geprueftVon, geprueftAm, kommentar)
            VALUES (?, ?, ?, ?, ?, '')
            ON CONFLICT(username, datum) DO UPDATE SET
                geprueft   = excluded.geprueft,
                geprueftVon = excluded.geprueftVon,
                geprueftAm  = excluded.geprueftAm
        ");
        foreach ($days as $d) {
            $datum = $d['datum'] ?? '';
            if (!$datum) continue;
            $stmt->execute([$username, $datum, $geprueft ? 1 : 0, $supervisor, $geprueft ? $now : '']);
        }
    }

    /** load_tagespruefung – Prüfstatus aller User/Tage als {username: {datum: {...}}} */
    public function loadTagespruefung(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canSeeWochenpruefung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }

        $rows = Database::fetchAll($this->db, "SELECT * FROM zeiterfassung_tagespruefung", []);
        $result = [];
        foreach ($rows as $r) {
            $un = $r['username'];
            $dt = $r['datum'];
            if (!isset($result[$un])) $result[$un] = [];
            $result[$un][$dt] = [
                'geprueft'    => (bool)$r['geprueft'],
                'geprueftVon' => $r['geprueftVon'],
                'geprueftAm'  => $r['geprueftAm'],
                'kommentar'   => $r['kommentar'],
            ];
        }
        jsonOut(['ok' => true, 'pruefungen' => $result]);
    }

    /** save_tagespruefung – Prüfstatus für username+datum setzen */
    public function saveTagespruefung(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canSeeWochenpruefung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }
        Auth::requirePost();

        $username  = trim($this->body['username'] ?? '');
        $datum     = trim($this->body['datum'] ?? '');
        $geprueft  = isset($this->body['geprueft']) ? (bool)$this->body['geprueft'] : false;
        $kommentar = trim($this->body['kommentar'] ?? '');

        if (!$username || !$datum) {
            http_response_code(400);
            jsonOut(['ok' => false, 'error' => 'username und datum sind Pflichtfelder'], 400);
            return;
        }

        // Datum-Format validieren (YYYY-MM-DD)
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) {
            http_response_code(400);
            jsonOut(['ok' => false, 'error' => 'Ungültiges Datum-Format (erwartet: YYYY-MM-DD)'], 400);
            return;
        }

        $supervisor = $_SESSION['username'] ?? '';
        $now        = date('Y-m-d H:i:s');

        $stmt = $this->db->prepare("
            INSERT INTO zeiterfassung_tagespruefung (username, datum, geprueft, geprueftVon, geprueftAm, kommentar)
            VALUES (?, ?, ?, ?, ?, ?)
            ON CONFLICT(username, datum) DO UPDATE SET
                geprueft   = excluded.geprueft,
                geprueftVon = excluded.geprueftVon,
                geprueftAm  = excluded.geprueftAm,
                kommentar   = excluded.kommentar
        ");
        $stmt->execute([$username, $datum, $geprueft ? 1 : 0, $supervisor, $geprueft ? $now : '', $kommentar]);

        jsonOut(['ok' => true]);
    }
}
