<?php

namespace App\Modules\Vde0100;

/** Verteilerbaum eines Protokolls lesen und aus Vorlagen/KI-Daten anlegen (aus Module.php herausgelöst, AP-08). */
final class VerteilerBaum
{
    public function __construct(private \PDO $db) {}

    /**
     * Legt einen Verteiler samt RCD-Gruppen und Abgängen an – gemeinsame Basis für
     * die Vorlagen-Einfügung (templateInsert) und die KI-Erkennung (verteilerKiImport).
     */
    public function insertVerteilerTree(int $gebaeudeId, array $daten): int
    {
        // Verteiler anlegen (ohne RCD-Felder in der Verteiler-Tabelle)
        $stmt = $this->db->prepare(
            "INSERT INTO vde0100_verteiler (gebaeudeId, bezeichnung, nennstrom, sortPos)
             VALUES (?,?,?,0)"
        );
        $stmt->execute([
            $gebaeudeId,
            $daten['bezeichnung'] ?? 'Neuer Verteiler',
            $daten['nennstrom']   ?? null,
        ]);
        $verteilerId = (int)$this->db->lastInsertId();

        // RCD-Gruppen anlegen
        $rcdGruppen = $daten['rcd_gruppen'] ?? null;

        // Rückwärtskompatibilität: altes Format mit flachen rcd_*-Feldern
        if ($rcdGruppen === null) {
            $rcdGruppen = [[
                'bezeichnung'     => $daten['rcd_vorhanden']
                    ? ('FI ' . ($daten['rcd_nennstrom'] ?? '') . 'A / ' . ($daten['rcd_nennfehler'] ?? '') . ' mA Typ ' . ($daten['rcd_typ'] ?? 'A'))
                    : 'Abgänge',
                'nennstrom'       => $daten['rcd_nennstrom']  ?? null,
                'nennfehlerstrom' => $daten['rcd_nennfehler'] ?? null,
                'typ'             => $daten['rcd_typ'] ?? '',
                'sicherungen'     => $daten['sicherungen'] ?? [],
            ]];
        }

        foreach ($rcdGruppen as $ri => $rg) {
            if (!is_array($rg)) continue;
            if (!empty($rg['ohne_rcd'])) {
                // Abgänge direkt am Verteiler (rcdId NULL), v3.0.37
                $this->insertSicherungen(null, $verteilerId, (array)($rg['sicherungen'] ?? []));
                continue;
            }
            $rStmt = $this->db->prepare(
                "INSERT INTO vde0100_rcd
                 (verteilerId, bezeichnung, nennstrom, nennfehlerstrom, typ, sortPos)
                 VALUES (?,?,?,?,?,?)"
            );
            $rStmt->execute([
                $verteilerId,
                $rg['bezeichnung']     ?? 'RCD',
                $rg['nennstrom']       ?? null,
                $rg['nennfehlerstrom'] ?? null,
                $rg['typ']             ?? '',
                $ri,
            ]);
            $rcdId = (int)$this->db->lastInsertId();

            $this->insertSicherungen($rcdId, $verteilerId, (array)($rg['sicherungen'] ?? []));
        }

        return $verteilerId;
    }

    /** @param array<int, mixed> $sicherungen */
    public function insertSicherungen(?int $rcdId, int $verteilerId, array $sicherungen): void
    {
        $sStmt = $this->db->prepare(
            "INSERT INTO vde0100_sicherungen
             (rcdId, verteilerId, bezeichnung, typ, nennstrom, leiterquerschnitt, sortPos)
             VALUES (?,?,?,?,?,?,?)"
        );
        foreach (array_values($sicherungen) as $si => $s) {
            if (!is_array($s)) continue;
            $sStmt->execute([
                $rcdId,
                $verteilerId,
                ($s['bezeichnung'] ?? '') !== '' ? $s['bezeichnung'] : 'Abgang ' . ($si + 1),
                $s['typ']               ?? 'LS',
                $s['nennstrom']         ?? null,
                $s['leiterquerschnitt'] ?? '',
                $si,
            ]);
        }
    }

    /**
     * Vollständiger Baum eines Protokolls: Gebäude → Verteiler → rcd[] (→ sicherungen[]) + sicherungenDirekt[].
     *
     * @return list<array<string, mixed>>
     */
    public function ladeBaum(int $protokollId): array
    {
        $gebStmt = $this->db->prepare("SELECT * FROM vde0100_gebaeude WHERE protokollId = ? ORDER BY sortPos, id");
        $gebStmt->execute([$protokollId]);
        $gebRows = $gebStmt->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($gebRows as &$g) {
            $vStmt = $this->db->prepare("SELECT * FROM vde0100_verteiler WHERE gebaeudeId = ? ORDER BY sortPos, id");
            $vStmt->execute([$g['id']]);
            $verteiler = $vStmt->fetchAll(\PDO::FETCH_ASSOC);
            foreach ($verteiler as &$v) {
                $rStmt = $this->db->prepare("SELECT * FROM vde0100_rcd WHERE verteilerId = ? ORDER BY sortPos, id");
                $rStmt->execute([$v['id']]);
                $rcds = $rStmt->fetchAll(\PDO::FETCH_ASSOC);
                foreach ($rcds as &$r) {
                    $sStmt = $this->db->prepare("SELECT * FROM vde0100_sicherungen WHERE rcdId = ? ORDER BY sortPos, id");
                    $sStmt->execute([$r['id']]);
                    $r['sicherungen'] = $sStmt->fetchAll(\PDO::FETCH_ASSOC);
                }
                unset($r);
                $v['rcd'] = $rcds;
                $dStmt = $this->db->prepare("SELECT * FROM vde0100_sicherungen WHERE verteilerId = ? AND rcdId IS NULL ORDER BY sortPos, id");
                $dStmt->execute([$v['id']]);
                $v['sicherungenDirekt'] = $dStmt->fetchAll(\PDO::FETCH_ASSOC);
            }
            unset($v);
            $g['verteiler'] = $verteiler;
        }
        unset($g);
        return $gebRows;
    }
}
