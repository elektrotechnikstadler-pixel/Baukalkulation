<?php

namespace App\Modules\Vde0100;

/** Gebäude, Verteiler, RCDs und Sicherungen eines Protokolls (aus Module.php herausgelöst, AP-08). */
final class BaumAktionen extends Basis
{
    public function gebaeudeeSave(): void
    {
        $b           = $this->body;
        $id          = isset($b['id']) ? (int)$b['id'] : 0;
        $protokollId = (int)($b['protokollId'] ?? 0);
        $bezeichnung = trim((string)($b['bezeichnung'] ?? ''));
        $sortPos     = (int)($b['sortPos'] ?? 0);

        if ($protokollId <= 0) \jsonOut(['error' => 'protokollId fehlt.'], 400);
        if ($bezeichnung === '') \jsonOut(['error' => 'Bezeichnung ist erforderlich.'], 400);
        if ($this->isFixiert($protokollId)) \jsonOut(['error' => 'Protokoll ist fixiert.'], 400);

        if ($id > 0) {
            $stmt = $this->db->prepare("UPDATE vde0100_gebaeude SET bezeichnung=?, sortPos=? WHERE id=? AND protokollId=?");
            $stmt->execute([$bezeichnung, $sortPos, $id, $protokollId]);
        } else {
            $stmt = $this->db->prepare("INSERT INTO vde0100_gebaeude (protokollId, bezeichnung, sortPos) VALUES (?,?,?)");
            $stmt->execute([$protokollId, $bezeichnung, $sortPos]);
            $id = (int)$this->db->lastInsertId();
        }
        \jsonOut(['ok' => true, 'id' => $id]);
    }

    public function gebaeudeDelete(): void
    {
        $id          = (int)($this->body['id'] ?? 0);
        $protokollId = (int)($this->body['protokollId'] ?? 0);
        if ($id <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);
        if ($protokollId > 0 && $this->isFixiert($protokollId)) \jsonOut(['error' => 'Protokoll ist fixiert.'], 400);
        $this->pruefeNichtFixiert('gebaeude', $id);

        $this->db->prepare(
            "DELETE FROM vde0100_sicherungen WHERE verteilerId IN (
               SELECT id FROM vde0100_verteiler WHERE gebaeudeId = ?
             )"
        )->execute([$id]);
        $this->db->prepare(
            "DELETE FROM vde0100_rcd WHERE verteilerId IN (
               SELECT id FROM vde0100_verteiler WHERE gebaeudeId = ?
             )"
        )->execute([$id]);
        $this->db->prepare("DELETE FROM vde0100_verteiler WHERE gebaeudeId = ?")->execute([$id]);
        $this->db->prepare("DELETE FROM vde0100_gebaeude WHERE id = ?")->execute([$id]);
        \jsonOut(['ok' => true]);
    }

    public function verteilerSave(): void
    {
        $b             = $this->body;
        $id            = isset($b['id']) ? (int)$b['id'] : 0;
        $gebaeudeId    = (int)($b['gebaeudeId'] ?? 0);
        $bezeichnung   = trim((string)($b['bezeichnung'] ?? ''));
        $nennstrom     = isset($b['nennstrom']) && $b['nennstrom'] !== '' ? (float)$b['nennstrom'] : null;
        $rcd_vorhanden = !empty($b['rcd_vorhanden']) ? 1 : 0;
        $rcd_nennstrom = isset($b['rcd_nennstrom']) && $b['rcd_nennstrom'] !== '' ? (float)$b['rcd_nennstrom'] : null;
        $rcd_nennfehler= isset($b['rcd_nennfehler']) && $b['rcd_nennfehler'] !== '' ? (float)$b['rcd_nennfehler'] : null;
        $rcd_typ       = trim((string)($b['rcd_typ'] ?? ''));
        $sortPos       = (int)($b['sortPos'] ?? 0);
        $bemerkung     = trim((string)($b['bemerkung'] ?? ''));

        if ($gebaeudeId <= 0) \jsonOut(['error' => 'gebaeudeId fehlt.'], 400);
        if ($bezeichnung === '') \jsonOut(['error' => 'Bezeichnung ist erforderlich.'], 400);

        // Fixiert-Check via Gebäude → Protokoll
        $gRow = $this->db->prepare("SELECT protokollId FROM vde0100_gebaeude WHERE id=?");
        $gRow->execute([$gebaeudeId]);
        $g = $gRow->fetch(\PDO::FETCH_ASSOC);
        if (!$g) \jsonOut(['error' => 'Gebäude nicht gefunden.'], 404);
        if ($this->isFixiert((int)$g['protokollId'])) \jsonOut(['error' => 'Protokoll ist fixiert.'], 400);

        if ($id > 0) {
            $stmt = $this->db->prepare(
                "UPDATE vde0100_verteiler
                 SET bezeichnung=?, nennstrom=?, rcd_vorhanden=?, rcd_nennstrom=?,
                     rcd_nennfehler=?, rcd_typ=?, sortPos=?, bemerkung=?
                 WHERE id=? AND gebaeudeId=?"
            );
            $stmt->execute([$bezeichnung, $nennstrom, $rcd_vorhanden, $rcd_nennstrom,
                            $rcd_nennfehler, $rcd_typ, $sortPos, $bemerkung, $id, $gebaeudeId]);
        } else {
            $stmt = $this->db->prepare(
                "INSERT INTO vde0100_verteiler
                 (gebaeudeId, bezeichnung, nennstrom, rcd_vorhanden, rcd_nennstrom,
                  rcd_nennfehler, rcd_typ, sortPos, bemerkung)
                 VALUES (?,?,?,?,?,?,?,?,?)"
            );
            $stmt->execute([$gebaeudeId, $bezeichnung, $nennstrom, $rcd_vorhanden, $rcd_nennstrom,
                            $rcd_nennfehler, $rcd_typ, $sortPos, $bemerkung]);
            $id = (int)$this->db->lastInsertId();
        }
        \jsonOut(['ok' => true, 'id' => $id]);
    }

    public function verteilerDelete(): void
    {
        $id = (int)($this->body['id'] ?? 0);
        if ($id <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);
        $this->pruefeNichtFixiert('verteiler', $id);
        $this->db->prepare("DELETE FROM vde0100_sicherungen WHERE verteilerId = ?")->execute([$id]);
        $this->db->prepare("DELETE FROM vde0100_rcd WHERE verteilerId = ?")->execute([$id]);
        $this->db->prepare("DELETE FROM vde0100_verteiler WHERE id = ?")->execute([$id]);
        \jsonOut(['ok' => true]);
    }

    public function rcdSave(): void
    {
        $b               = $this->body;
        $id              = isset($b['id']) ? (int)$b['id'] : 0;
        $verteilerId     = (int)($b['verteilerId'] ?? 0);
        $bezeichnung     = trim((string)($b['bezeichnung'] ?? 'RCD'));
        $nennstrom       = isset($b['nennstrom'])       && $b['nennstrom']       !== '' ? (float)$b['nennstrom']       : null;
        $nennfehlerstrom = isset($b['nennfehlerstrom']) && $b['nennfehlerstrom'] !== '' ? (float)$b['nennfehlerstrom'] : null;
        $typ             = trim((string)($b['typ'] ?? ''));
        $sortPos         = (int)($b['sortPos'] ?? 0);
        $bemerkung       = trim((string)($b['bemerkung'] ?? ''));

        if ($verteilerId <= 0) \jsonOut(['error' => 'verteilerId fehlt.'], 400);
        if ($bezeichnung === '') $bezeichnung = 'RCD';

        // Fixiert-Check via Verteiler → Gebäude → Protokoll
        $vRow = $this->db->prepare("SELECT gebaeudeId FROM vde0100_verteiler WHERE id=?");
        $vRow->execute([$verteilerId]);
        $vData = $vRow->fetch(\PDO::FETCH_ASSOC);
        if (!$vData) \jsonOut(['error' => 'Verteiler nicht gefunden.'], 404);
        $gRow = $this->db->prepare("SELECT protokollId FROM vde0100_gebaeude WHERE id=?");
        $gRow->execute([$vData['gebaeudeId']]);
        $gData = $gRow->fetch(\PDO::FETCH_ASSOC);
        if ($gData && $this->isFixiert((int)$gData['protokollId'])) {
            \jsonOut(['error' => 'Protokoll ist fixiert.'], 400);
        }

        $messRcdId = isset($b['messung_rcd_id']) && $b['messung_rcd_id'] !== '' ? (float)$b['messung_rcd_id'] : null;
        $messRcdTt = isset($b['messung_rcd_tt']) && $b['messung_rcd_tt'] !== '' ? (float)$b['messung_rcd_tt'] : null;

        if ($id > 0) {
            $stmt = $this->db->prepare(
                "UPDATE vde0100_rcd
                 SET bezeichnung=?, nennstrom=?, nennfehlerstrom=?, typ=?, sortPos=?, bemerkung=?,
                     messung_rcd_id=?, messung_rcd_tt=?
                 WHERE id=? AND verteilerId=?"
            );
            $stmt->execute([$bezeichnung, $nennstrom, $nennfehlerstrom, $typ, $sortPos, $bemerkung,
                            $messRcdId, $messRcdTt, $id, $verteilerId]);
        } else {
            $stmt = $this->db->prepare(
                "INSERT INTO vde0100_rcd
                 (verteilerId, bezeichnung, nennstrom, nennfehlerstrom, typ, sortPos, bemerkung,
                  messung_rcd_id, messung_rcd_tt)
                 VALUES (?,?,?,?,?,?,?,?,?)"
            );
            $stmt->execute([$verteilerId, $bezeichnung, $nennstrom, $nennfehlerstrom, $typ, $sortPos, $bemerkung,
                            $messRcdId, $messRcdTt]);
            $id = (int)$this->db->lastInsertId();
        }
        \jsonOut(['ok' => true, 'id' => $id]);
    }

    public function rcdDelete(): void
    {
        $id = (int)($this->body['id'] ?? 0);
        if ($id <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);
        $this->pruefeNichtFixiert('rcd', $id);
        $this->db->prepare("DELETE FROM vde0100_sicherungen WHERE rcdId = ?")->execute([$id]);
        $this->db->prepare("DELETE FROM vde0100_rcd WHERE id = ?")->execute([$id]);
        \jsonOut(['ok' => true]);
    }

    public function sicherungSave(): void
    {
        $b           = $this->body;
        $id          = isset($b['id']) ? (int)$b['id'] : 0;
        // rcdId kann null sein (Abgang direkt am Verteiler, ohne RCD)
        $rcdIdRaw    = (isset($b['rcdId']) && $b['rcdId'] !== '' && $b['rcdId'] !== null) ? (int)$b['rcdId'] : null;
        $bezeichnung = trim((string)($b['bezeichnung'] ?? ''));
        $typ         = trim((string)($b['typ'] ?? ''));
        $nennstrom   = isset($b['nennstrom']) && $b['nennstrom'] !== '' ? (float)$b['nennstrom'] : null;
        $leiter      = trim((string)($b['leiterquerschnitt'] ?? ''));
        $sortPos     = (int)($b['sortPos'] ?? 0);
        $pruefstatus = trim((string)($b['pruefstatus'] ?? ''));
        $bemerkung   = trim((string)($b['bemerkung'] ?? ''));

        // Messwerte (null wenn leer)
        $floatOrNull = function ($key) use ($b): ?float {
            return isset($b[$key]) && $b[$key] !== '' ? (float)$b[$key] : null;
        };
        $iso        = $floatOrNull('messung_iso');
        $zs         = $floatOrNull('messung_zs');
        // messung_rcd_id / messung_rcd_tt werden zur Backward-Compat noch gelesen,
        // aber primär auf RCD-Ebene gespeichert (v2.8.0)
        $messRcdId  = $floatOrNull('messung_rcd_id');
        $rcdTt      = $floatOrNull('messung_rcd_tt');
        $rb         = $floatOrNull('messung_rb');
        $re         = $floatOrNull('messung_re');
        $zi         = $floatOrNull('messung_zi');
        $polaritaet = trim((string)($b['messung_polaritaet'] ?? ''));

        if ($bezeichnung === '') \jsonOut(['error' => 'Bezeichnung ist erforderlich.'], 400);

        // verteilerId: entweder aus RCD-Tabelle ermitteln oder direkt aus Body (wenn kein RCD)
        if ($rcdIdRaw !== null) {
            $rRow = $this->db->prepare("SELECT verteilerId FROM vde0100_rcd WHERE id=?");
            $rRow->execute([$rcdIdRaw]);
            $rData = $rRow->fetch(\PDO::FETCH_ASSOC);
            $verteilerId = $rData ? (int)$rData['verteilerId'] : 0;
            if ($verteilerId <= 0) \jsonOut(['error' => 'RCD nicht gefunden.'], 404);
        } else {
            $verteilerId = isset($b['verteilerId']) && $b['verteilerId'] !== '' ? (int)$b['verteilerId'] : 0;
            if ($verteilerId <= 0) \jsonOut(['error' => 'verteilerId fehlt.'], 400);
        }
        if ($id > 0) {
            $this->pruefeNichtFixiert('sicherung', $id);
        }
        if ($this->protokollIdVon('verteiler', $verteilerId) === null) {
            \jsonOut(['error' => 'Verteiler nicht gefunden.'], 404);
        }
        $this->pruefeNichtFixiert('verteiler', $verteilerId);

        if ($id > 0) {
            $stmt = $this->db->prepare(
                "UPDATE vde0100_sicherungen
                 SET bezeichnung=?, typ=?, nennstrom=?, leiterquerschnitt=?,
                     messung_iso=?, messung_zs=?, messung_rcd_id=?, messung_rcd_tt=?,
                     messung_rb=?, messung_re=?, messung_zi=?, messung_polaritaet=?,
                     pruefstatus=?, sortPos=?, bemerkung=?
                 WHERE id=?"
            );
            $stmt->execute([$bezeichnung, $typ, $nennstrom, $leiter,
                            $iso, $zs, $messRcdId, $rcdTt, $rb, $re, $zi, $polaritaet,
                            $pruefstatus, $sortPos, $bemerkung, $id]);
        } else {
            $stmt = $this->db->prepare(
                "INSERT INTO vde0100_sicherungen
                 (rcdId, verteilerId, bezeichnung, typ, nennstrom, leiterquerschnitt,
                  messung_iso, messung_zs, messung_rcd_id, messung_rcd_tt,
                  messung_rb, messung_re, messung_zi, messung_polaritaet,
                  pruefstatus, sortPos, bemerkung)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
            );
            $stmt->execute([$rcdIdRaw, $verteilerId, $bezeichnung, $typ, $nennstrom, $leiter,
                            $iso, $zs, $messRcdId, $rcdTt, $rb, $re, $zi, $polaritaet,
                            $pruefstatus, $sortPos, $bemerkung]);
            $id = (int)$this->db->lastInsertId();
        }
        \jsonOut(['ok' => true, 'id' => $id]);
    }

    public function sicherungDelete(): void
    {
        $id = (int)($this->body['id'] ?? 0);
        if ($id <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);
        $this->pruefeNichtFixiert('sicherung', $id);
        $this->db->prepare("DELETE FROM vde0100_sicherungen WHERE id = ?")->execute([$id]);
        \jsonOut(['ok' => true]);
    }
}
