<?php

namespace App\Handlers;

use App\Auth;
use App\Database;
use App\Services\BuchungValidator;
use App\Services\Zeiterfassung\Jahresabschluss;
use App\Services\Zeiterfassung\Papierkorb;
use App\Services\Zeiterfassung\Projektbuchungen;
use App\Services\Zeiterfassung\ZeitProtokoll;

/** Papierkorb der Zeiterfassung: Liste und Wiederherstellen. */
class ZeitPapierkorbActions
{
    private Jahresabschluss $jahresabschluss;
    private Papierkorb $papierkorb;
    private Projektbuchungen $projektbuchungen;

    public function __construct(private \PDO $db, private array $body)
    {
        $this->jahresabschluss = new Jahresabschluss($db);
        $this->papierkorb = new Papierkorb($db);
        $this->projektbuchungen = new Projektbuchungen($db);
    }

    /** zeiterfassung_papierkorb – gelöschte Stundenbuchungen der letzten 90 Tage */
    public function papierkorbListe(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canSeeStundenauswertung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }
        $rows = Database::fetchAll(
            $this->db,
            "SELECT id, username, entryId, datum, typ, stunden, baustelleName, geloeschtVon, geloeschtAm
               FROM zeiterfassung_papierkorb WHERE geloeschtAm >= ? ORDER BY geloeschtAm DESC, id DESC",
            [Papierkorb::papierkorbGrenze()]
        );
        $abschluss = $this->jahresabschluss->abschlussJahr();
        $eintraege = array_map(static fn(array $r): array => [
            'id'            => (int)$r['id'],
            'username'      => (string)$r['username'],
            'entryId'       => $r['entryId'] !== null ? (int)$r['entryId'] : null,
            'datum'         => (string)$r['datum'],
            'typ'           => (string)$r['typ'],
            'stunden'       => (float)$r['stunden'],
            'baustelleName' => (string)$r['baustelleName'],
            'geloeschtVon'  => (string)$r['geloeschtVon'],
            'geloeschtAm'   => (string)$r['geloeschtAm'],
            'gesperrt'      => Jahresabschluss::imAbgeschlossenenJahr((string)$r['datum'], $abschluss),
        ], $rows);
        jsonOut(['ok' => true, 'eintraege' => $eintraege, 'aufbewahrungTage' => Papierkorb::PAPIERKORB_TAGE]);
    }

    /** zeiterfassung_wiederherstellen – Eintrag aus dem Papierkorb zurückholen */
    public function papierkorbWiederherstellen(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canSeeStundenauswertung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }
        Auth::requirePost();
        $id = (int)($this->body['id'] ?? 0);
        if ($id <= 0) jsonOut(['error' => 'Ungültige Parameter.'], 400);

        $p = Database::fetchOne($this->db, "SELECT * FROM zeiterfassung_papierkorb WHERE id = ? AND geloeschtAm >= ?", [$id, Papierkorb::papierkorbGrenze()]);
        if (!$p) jsonOut(['error' => 'Eintrag nicht im Papierkorb gefunden.'], 404);
        $zeile = json_decode((string)$p['daten'], true);
        if (!is_array($zeile)) jsonOut(['error' => 'Eintrag im Papierkorb ist unvollständig.'], 422);

        $target   = (string)$p['username'];
        $settings = Auth::loadSettings($this->db);
        $abschluss = $this->jahresabschluss->abschlussJahr($settings);
        if (Jahresabschluss::imAbgeschlossenenJahr((string)($zeile['datum'] ?? ''), $abschluss)) $this->jahresabschluss->abschlussFehler($abschluss);

        $werte = [];
        foreach (Papierkorb::PAPIERKORB_SPALTEN as $sp) {
            if (array_key_exists($sp, $zeile)) $werte[$sp] = $zeile[$sp];
        }
        $now = date('Y-m-d H:i:s');
        $werte['updatedAt'] = $now;
        $werte['status'] = BuchungValidator::STATUS_VALID;
        $werte['errorCode'] = '';
        $werte['errorMessage'] = '';

        $dataRev = null;
        $this->db->beginTransaction();
        try {
            // Zwischenzeitlich vergebene entryId/clientUuid nicht doppelt belegen.
            $eid = isset($werte['entryId']) ? (int)$werte['entryId'] : 0;
            if ($eid <= 0 || Database::fetchOne($this->db, "SELECT 1 AS x FROM zeiterfassung WHERE username = ? AND entryId = ?", [$target, $eid])) {
                $m = Database::fetchOne($this->db, "SELECT COALESCE(MAX(entryId),0) AS m FROM zeiterfassung WHERE username = ?", [$target]);
                $eid = max((int)($m['m'] ?? 0), $eid) + 1;
            }
            $werte['entryId'] = $eid;
            $uuid = trim((string)($werte['clientUuid'] ?? ''));
            if ($uuid === '' || Database::fetchOne($this->db, "SELECT 1 AS x FROM zeiterfassung WHERE username = ? AND clientUuid = ?", [$target, $uuid])) {
                $werte['clientUuid'] = ZeitProtokoll::newUuid();
            }

            $spalten = array_keys($werte);
            $this->db->prepare(
                'INSERT INTO zeiterfassung (username, ' . implode(', ', $spalten) . ') VALUES (?' . str_repeat(', ?', count($spalten)) . ')'
            )->execute(array_merge([$target], array_values($werte)));
            $this->db->prepare("DELETE FROM zeiterfassung_papierkorb WHERE id = ?")->execute([$id]);

            if (!empty($settings['erweiterte_zeiterfassung'])) {
                $this->db->prepare("INSERT INTO zeiterfassung_log (username, entryId, aktion, alteWerte, neueWerte, geaendertVon, geaendertAm) VALUES (?,?,?,?,?,?,?)")
                    ->execute([$target, $eid, 'restore', '', json_encode($werte, JSON_UNESCAPED_UNICODE), (string)($_SESSION['username'] ?? ''), $now]);
            }

            if ($this->projektbuchungen->syncNachAdminAenderung($target, [])['changed']) {
                $dataRev = \App\DataService::bumpRev($this->db, (string)($_SESSION['username'] ?? ''));
            }
            ZeitProtokoll::bumpZeitRev($this->db, $target);
            $this->papierkorb->papierkorbBereinigen();
            $this->db->commit();
        } catch (\Throwable $ex) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('[bk] zeiterfassung_wiederherstellen fehlgeschlagen: ' . $ex->getMessage());
            jsonOut(['error' => 'Eintrag konnte nicht wiederhergestellt werden.'], 500);
        }

        jsonOut(['ok' => true, 'username' => $target, 'entryId' => $eid, 'dataRev' => $dataRev]);
    }
}
