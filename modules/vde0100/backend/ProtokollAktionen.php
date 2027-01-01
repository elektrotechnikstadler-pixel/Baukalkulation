<?php

namespace App\Modules\Vde0100;

/** Protokolle: Liste, Laden, Speichern, Löschen, Kopieren, Fixieren, PDF (aus Module.php herausgelöst, AP-08). */
final class ProtokollAktionen extends Basis
{
    public function protokollList(): void
    {
        $rows = $this->db->query(
            "SELECT p.*, k.firma as k_firma, k.nachname as k_nachname, k.vorname as k_vorname,
                    b.name as b_name
             FROM vde0100_protokolle p
             LEFT JOIN kunden k ON k.id = p.kundeId
             LEFT JOIN baustellen b ON CAST(b.id AS TEXT) = p.baustelleId
             ORDER BY p.id DESC"
        )->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($rows as &$r) {
            $r['id']      = (int)$r['id'];
            $r['kundeId'] = $r['kundeId'] !== null ? (int)$r['kundeId'] : null;
            $r['kunde_display'] = trim(($r['k_firma'] ?: '') ?: (($r['k_vorname'] ?? '') . ' ' . ($r['k_nachname'] ?? '')));
            unset($r['k_firma'], $r['k_nachname'], $r['k_vorname'], $r['unterschrift']);
        }
        \jsonOut(['ok' => true, 'protokolle' => $rows]);
    }

    public function protokollGet(): void
    {
        $id = (int)($this->body['id'] ?? 0);
        if ($id <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);

        $stmt = $this->db->prepare("SELECT * FROM vde0100_protokolle WHERE id = ?");
        $stmt->execute([$id]);
        $p = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$p) \jsonOut(['error' => 'Protokoll nicht gefunden.'], 404);
        $p['id'] = (int)$p['id'];
        $p['kundeId'] = $p['kundeId'] !== null ? (int)$p['kundeId'] : null;

        // Gebäude
        $gebaeude = $this->db->prepare(
            "SELECT * FROM vde0100_gebaeude WHERE protokollId = ? ORDER BY sortPos, id"
        );
        $gebaeude->execute([$id]);
        $gebRows = $gebaeude->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($gebRows as &$g) {
            $g['id'] = (int)$g['id'];
            $g['protokollId'] = (int)$g['protokollId'];
            $g['sortPos'] = (int)$g['sortPos'];

            // Verteiler
            $vStmt = $this->db->prepare(
                "SELECT * FROM vde0100_verteiler WHERE gebaeudeId = ? ORDER BY sortPos, id"
            );
            $vStmt->execute([$g['id']]);
            $verteiler = $vStmt->fetchAll(\PDO::FETCH_ASSOC);

            foreach ($verteiler as &$v) {
                $v['id'] = (int)$v['id'];
                $v['gebaeudeId'] = (int)$v['gebaeudeId'];
                $v['rcd_vorhanden'] = (int)$v['rcd_vorhanden'];
                $v['sortPos'] = (int)$v['sortPos'];

                // RCD-Einträge
                $rStmt = $this->db->prepare(
                    "SELECT * FROM vde0100_rcd WHERE verteilerId = ? ORDER BY sortPos, id"
                );
                $rStmt->execute([$v['id']]);
                $rcds = $rStmt->fetchAll(\PDO::FETCH_ASSOC);

                foreach ($rcds as &$r) {
                    $r['id']          = (int)$r['id'];
                    $r['verteilerId'] = (int)$r['verteilerId'];
                    $r['sortPos']     = (int)$r['sortPos'];
                    foreach (['nennstrom','nennfehlerstrom','messung_rcd_id','messung_rcd_tt'] as $f) {
                        $r[$f] = isset($r[$f]) && $r[$f] !== null ? (float)$r[$f] : null;
                    }

                    // Abgänge (Sicherungen) je RCD
                    $sStmt = $this->db->prepare(
                        "SELECT * FROM vde0100_sicherungen WHERE rcdId = ? ORDER BY sortPos, id"
                    );
                    $sStmt->execute([$r['id']]);
                    $sicherungen = $sStmt->fetchAll(\PDO::FETCH_ASSOC);
                    foreach ($sicherungen as &$s) {
                        $s['id']         = (int)$s['id'];
                        $s['rcdId']      = (int)$s['rcdId'];
                        $s['verteilerId']= (int)$s['verteilerId'];
                        $s['sortPos']    = (int)$s['sortPos'];
                        foreach (['nennstrom','messung_iso','messung_zs','messung_rb','messung_re','messung_zi'] as $f) {
                            $s[$f] = isset($s[$f]) && $s[$f] !== null ? (float)$s[$f] : null;
                        }
                    }
                    $r['sicherungen'] = $sicherungen;
                }
                $v['rcd'] = $rcds;

                // Abgänge direkt am Verteiler (ohne RCD, rcdId IS NULL)
                $sDirektStmt = $this->db->prepare(
                    "SELECT * FROM vde0100_sicherungen WHERE verteilerId = ? AND rcdId IS NULL ORDER BY sortPos, id"
                );
                $sDirektStmt->execute([$v['id']]);
                $sicherungenDirekt = $sDirektStmt->fetchAll(\PDO::FETCH_ASSOC);
                foreach ($sicherungenDirekt as &$sd) {
                    $sd['id']          = (int)$sd['id'];
                    $sd['rcdId']       = null;
                    $sd['verteilerId'] = (int)$sd['verteilerId'];
                    $sd['sortPos']     = (int)$sd['sortPos'];
                    foreach (['nennstrom','messung_iso','messung_zs','messung_rb','messung_re','messung_zi'] as $f) {
                        $sd[$f] = isset($sd[$f]) && $sd[$f] !== null ? (float)$sd[$f] : null;
                    }
                }
                unset($sd);
                $v['sicherungenDirekt'] = $sicherungenDirekt;
            }
            $g['verteiler'] = $verteiler;
        }
        $p['gebaeude'] = $gebRows;
        \jsonOut(['ok' => true, 'protokoll' => $p]);
    }

    public function protokollSave(): void
    {
        $b  = $this->body;
        $id = isset($b['id']) ? (int)$b['id'] : 0;

        if ($id > 0 && $this->isFixiert($id)) {
            \jsonOut(['error' => 'Fixiertes Protokoll kann nicht mehr bearbeitet werden.'], 400);
        }

        $titel           = trim((string)($b['titel'] ?? ''));
        $kundeId         = isset($b['kundeId']) && $b['kundeId'] !== '' ? (int)$b['kundeId'] : null;
        $baustelleId     = isset($b['baustelleId']) && $b['baustelleId'] !== '' ? trim((string)$b['baustelleId']) : null;
        $anlagenart      = trim((string)($b['anlagenart'] ?? ''));
        $schutzmassnahme = trim((string)($b['schutzmassnahme'] ?? ''));
        $nennspannung    = trim((string)($b['nennspannung'] ?? '230'));
        $nennfrequenz    = trim((string)($b['nennfrequenz'] ?? '50'));
        $nennstrom       = trim((string)($b['nennstrom'] ?? ''));
        $bemerkung       = trim((string)($b['bemerkung'] ?? ''));
        $norm            = in_array($b['norm'] ?? '', ['vde0100_600', 'vde0105', 'dguv_v3'], true)
                           ? $b['norm'] : 'vde0100_600';
        $projektnummer   = trim((string)($b['projektnummer'] ?? ''));
        $pruefDatum      = trim((string)($b['pruef_datum'] ?? ''));
        // Einfaches Datumsformat sicherstellen (YYYY-MM-DD oder leer)
        if ($pruefDatum && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $pruefDatum)) {
            $pruefDatum = '';
        }
        $sichtStatus   = trim((string)($b['sichtpruefung_status'] ?? ''));
        $sichtBem      = trim((string)($b['sichtpruefung_bem'] ?? ''));
        $funkStatus    = trim((string)($b['funktionspruefung_status'] ?? ''));
        $funkBem       = trim((string)($b['funktionspruefung_bem'] ?? ''));
        $messgeraetHerstellerIn  = trim((string)($b['messgeraet_hersteller'] ?? ''));
        $messgeraetTypIn         = trim((string)($b['messgeraet_typ'] ?? ''));
        $messgeraetKalibrierungIn = trim((string)($b['messgeraet_kalibrierung'] ?? ''));
        if ($messgeraetKalibrierungIn && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $messgeraetKalibrierungIn)) {
            $messgeraetKalibrierungIn = '';
        }
        $anlagenanschrift  = trim((string)($b['anlagenanschrift'] ?? ''));
        $kundenanschrift   = trim((string)($b['kundenanschrift'] ?? ''));
        $netzbetreiber     = trim((string)($b['netzbetreiber'] ?? ''));

        if ($titel === '') \jsonOut(['error' => 'Titel ist erforderlich.'], 400);

        $now = date('Y-m-d H:i:s');
        $user = $this->user ?? '';

        if ($id > 0) {
            $stmt = $this->db->prepare(
                "UPDATE vde0100_protokolle
                 SET titel=?, kundeId=?, baustelleId=?, anlagenart=?, schutzmassnahme=?,
                     nennspannung=?, nennfrequenz=?, nennstrom=?, bemerkung=?, norm=?, projektnummer=?, pruef_datum=?,
                     sichtpruefung_status=?, sichtpruefung_bem=?, funktionspruefung_status=?, funktionspruefung_bem=?,
                     messgeraet_hersteller=?, messgeraet_typ=?, messgeraet_kalibrierung=?,
                     anlagenanschrift=?, kundenanschrift=?, netzbetreiber=?
                 WHERE id=?"
            );
            $stmt->execute([$titel, $kundeId, $baustelleId, $anlagenart, $schutzmassnahme,
                            $nennspannung, $nennfrequenz, $nennstrom, $bemerkung, $norm, $projektnummer, $pruefDatum,
                            $sichtStatus, $sichtBem, $funkStatus, $funkBem,
                            $messgeraetHerstellerIn, $messgeraetTypIn, $messgeraetKalibrierungIn,
                            $anlagenanschrift, $kundenanschrift, $netzbetreiber, $id]);
        } else {
            $stmt = $this->db->prepare(
                "INSERT INTO vde0100_protokolle
                 (titel, kundeId, baustelleId, status, anlagenart, schutzmassnahme,
                  nennspannung, nennfrequenz, nennstrom, erstellt_von, erstellt_am, bemerkung, norm, projektnummer, pruef_datum,
                  sichtpruefung_status, sichtpruefung_bem, funktionspruefung_status, funktionspruefung_bem,
                  messgeraet_hersteller, messgeraet_typ, messgeraet_kalibrierung,
                  anlagenanschrift, kundenanschrift, netzbetreiber)
                 VALUES (?,?,?,'entwurf',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
            );
            $stmt->execute([$titel, $kundeId, $baustelleId, $anlagenart, $schutzmassnahme,
                            $nennspannung, $nennfrequenz, $nennstrom, $user, $now, $bemerkung, $norm, $projektnummer, $pruefDatum,
                            $sichtStatus, $sichtBem, $funkStatus, $funkBem,
                            $messgeraetHerstellerIn, $messgeraetTypIn, $messgeraetKalibrierungIn,
                            $anlagenanschrift, $kundenanschrift, $netzbetreiber]);
            $id = (int)$this->db->lastInsertId();
        }
        \jsonOut(['ok' => true, 'id' => $id]);
    }

    public function protokollDelete(): void
    {
        $id = (int)($this->body['id'] ?? 0);
        if ($id <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);
        if ($this->isFixiert($id)) \jsonOut(['error' => 'Fixiertes Protokoll kann nicht gelöscht werden.'], 400);

        // Cascade: sicherungen -> rcd -> verteiler -> gebaeude -> protokoll
        // Über verteilerId, damit auch Abgänge ohne RCD (rcdId NULL) gelöscht werden.
        $this->db->prepare(
            "DELETE FROM vde0100_sicherungen WHERE verteilerId IN (
               SELECT v.id FROM vde0100_verteiler v
               INNER JOIN vde0100_gebaeude g ON g.id = v.gebaeudeId
               WHERE g.protokollId = ?
             )"
        )->execute([$id]);
        $this->db->prepare(
            "DELETE FROM vde0100_rcd WHERE verteilerId IN (
               SELECT v.id FROM vde0100_verteiler v
               INNER JOIN vde0100_gebaeude g ON g.id = v.gebaeudeId
               WHERE g.protokollId = ?
             )"
        )->execute([$id]);
        $this->db->prepare(
            "DELETE FROM vde0100_verteiler WHERE gebaeudeId IN (
               SELECT id FROM vde0100_gebaeude WHERE protokollId = ?
             )"
        )->execute([$id]);
        $this->db->prepare("DELETE FROM vde0100_gebaeude WHERE protokollId = ?")->execute([$id]);
        $this->db->prepare("DELETE FROM vde0100_protokolle WHERE id = ?")->execute([$id]);
        \jsonOut(['ok' => true]);
    }

    public function protokollKopieren(): void
    {
        $srcId = (int)($this->body['id'] ?? 0);
        if ($srcId <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);

        // Quell-Protokoll laden
        $stmt = $this->db->prepare("SELECT * FROM vde0100_protokolle WHERE id = ?");
        $stmt->execute([$srcId]);
        $src = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$src) \jsonOut(['error' => 'Protokoll nicht gefunden.'], 404);

        $now  = date('Y-m-d H:i:s');
        $user = $this->user ?? '';
        $neuTitel = 'Kopie von ' . $src['titel'];

        // Neues Protokoll als Entwurf anlegen (ohne Fixier-Daten und Unterschrift)
        $ins = $this->db->prepare(
            "INSERT INTO vde0100_protokolle
             (titel, kundeId, baustelleId, status, anlagenart, schutzmassnahme,
              nennspannung, nennfrequenz, nennstrom, erstellt_von, erstellt_am,
              bemerkung, norm, projektnummer, pruef_datum,
              sichtpruefung_status, sichtpruefung_bem,
              funktionspruefung_status, funktionspruefung_bem,
              anlagenanschrift, kundenanschrift, netzbetreiber,
              messgeraet_hersteller, messgeraet_typ, messgeraet_kalibrierung)
             VALUES (?,?,?,'entwurf',?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        );
        $ins->execute([
            $neuTitel, $src['kundeId'], $src['baustelleId'],
            $src['anlagenart'], $src['schutzmassnahme'],
            $src['nennspannung'], $src['nennfrequenz'], $src['nennstrom'],
            $user, $now,
            $src['bemerkung'], $src['norm'], $src['projektnummer'], '',
            $src['sichtpruefung_status'], $src['sichtpruefung_bem'],
            $src['funktionspruefung_status'], $src['funktionspruefung_bem'],
            $src['anlagenanschrift'] ?? '', $src['kundenanschrift'] ?? '', $src['netzbetreiber'] ?? '',
            $src['messgeraet_hersteller'] ?? '', $src['messgeraet_typ'] ?? '', $src['messgeraet_kalibrierung'] ?? '',
        ]);
        $newProtokollId = (int)$this->db->lastInsertId();

        $insS = $this->db->prepare(
            "INSERT INTO vde0100_sicherungen
             (rcdId, verteilerId, bezeichnung, typ, nennstrom, leiterquerschnitt,
              messung_iso, messung_zs, messung_rcd_id, messung_rcd_tt,
              messung_rb, messung_re, messung_zi, messung_polaritaet,
              pruefstatus, sortPos, bemerkung)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
        );
        $kopiereSicherungen = function (string $where, array $params, ?int $newRcdId, int $newVtId) use ($insS): void {
            $sRows = $this->db->prepare("SELECT * FROM vde0100_sicherungen WHERE $where ORDER BY sortPos, id");
            $sRows->execute($params);
            foreach ($sRows->fetchAll(\PDO::FETCH_ASSOC) as $s) {
                $insS->execute([
                    $newRcdId, $newVtId,
                    $s['bezeichnung'], $s['typ'], $s['nennstrom'], $s['leiterquerschnitt'],
                    $s['messung_iso'], $s['messung_zs'], $s['messung_rcd_id'], $s['messung_rcd_tt'],
                    $s['messung_rb'], $s['messung_re'], $s['messung_zi'], $s['messung_polaritaet'],
                    $s['pruefstatus'], $s['sortPos'], $s['bemerkung'],
                ]);
            }
        };

        // Gebäude kopieren
        $gebRows = $this->db->prepare(
            "SELECT * FROM vde0100_gebaeude WHERE protokollId = ? ORDER BY sortPos, id"
        );
        $gebRows->execute([$srcId]);
        foreach ($gebRows->fetchAll(\PDO::FETCH_ASSOC) as $g) {
            $this->db->prepare(
                "INSERT INTO vde0100_gebaeude (protokollId, bezeichnung, sortPos) VALUES (?,?,?)"
            )->execute([$newProtokollId, $g['bezeichnung'], $g['sortPos']]);
            $newGebId = (int)$this->db->lastInsertId();

            // Verteiler kopieren
            $vtRows = $this->db->prepare(
                "SELECT * FROM vde0100_verteiler WHERE gebaeudeId = ? ORDER BY sortPos, id"
            );
            $vtRows->execute([$g['id']]);
            foreach ($vtRows->fetchAll(\PDO::FETCH_ASSOC) as $v) {
                $this->db->prepare(
                    "INSERT INTO vde0100_verteiler
                     (gebaeudeId, bezeichnung, nennstrom, rcd_vorhanden, rcd_nennstrom,
                      rcd_nennfehler, rcd_typ, sortPos, bemerkung)
                     VALUES (?,?,?,?,?,?,?,?,?)"
                )->execute([
                    $newGebId, $v['bezeichnung'], $v['nennstrom'], $v['rcd_vorhanden'],
                    $v['rcd_nennstrom'], $v['rcd_nennfehler'], $v['rcd_typ'],
                    $v['sortPos'], $v['bemerkung'],
                ]);
                $newVtId = (int)$this->db->lastInsertId();

                // RCDs kopieren
                $rcdRows = $this->db->prepare(
                    "SELECT * FROM vde0100_rcd WHERE verteilerId = ? ORDER BY sortPos, id"
                );
                $rcdRows->execute([$v['id']]);
                foreach ($rcdRows->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                    $this->db->prepare(
                        "INSERT INTO vde0100_rcd
                         (verteilerId, bezeichnung, nennstrom, nennfehlerstrom, typ, sortPos, bemerkung,
                          messung_rcd_id, messung_rcd_tt)
                         VALUES (?,?,?,?,?,?,?,?,?)"
                    )->execute([
                        $newVtId, $r['bezeichnung'], $r['nennstrom'], $r['nennfehlerstrom'],
                        $r['typ'], $r['sortPos'], $r['bemerkung'],
                        $r['messung_rcd_id'], $r['messung_rcd_tt'],
                    ]);
                    $newRcdId = (int)$this->db->lastInsertId();

                    $kopiereSicherungen('rcdId = ?', [$r['id']], $newRcdId, $newVtId);
                }

                // Abgänge ohne RCD (rcdId NULL) kopieren
                $kopiereSicherungen('verteilerId = ? AND rcdId IS NULL', [$v['id']], null, $newVtId);
            }
        }

        \jsonOut(['ok' => true, 'newId' => $newProtokollId]);
    }

    public function protokollSavePruefDatum(): void
    {
        $id         = (int)($this->body['id'] ?? 0);
        $pruefDatum = trim((string)($this->body['pruef_datum'] ?? ''));
        if ($id <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);
        if ($pruefDatum !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $pruefDatum)) {
            \jsonOut(['error' => 'Ungültiges Datumsformat.'], 400);
        }
        $stmt = $this->db->prepare("UPDATE vde0100_protokolle SET pruef_datum=? WHERE id=?");
        $stmt->execute([$pruefDatum, $id]);
        \jsonOut(['ok' => true]);
    }

    public function protokollFixieren(): void
    {
        $id           = (int)($this->body['id'] ?? 0);
        $unterschrift = trim((string)($this->body['unterschrift'] ?? ''));
        if ($id <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);
        if ($this->isFixiert($id)) \jsonOut(['error' => 'Protokoll ist bereits fixiert.'], 400);

        $now = date('Y-m-d H:i:s');
        $stmt = $this->db->prepare(
            "UPDATE vde0100_protokolle SET status='fixiert', fixiert_am=?, unterschrift=? WHERE id=?"
        );
        $stmt->execute([$now, $unterschrift, $id]);

        // PDF automatisch im Protokolle-Ordner der Baustelle speichern
        $savedFile = null;
        if (defined('UPLOADS_DIR')) {
            try {
                $pdf         = (new ProtokollPdf($this->db))->renderPdf($id);
                $baustelleId = $pdf['baustelleId'];
                if ($baustelleId > 0) {
                    $bRow   = $this->db->prepare("SELECT name FROM baustellen WHERE id = ?");
                    $bRow->execute([$baustelleId]);
                    $b      = $bRow->fetch();
                    $bName  = $b ? $b['name'] : 'Baustelle_' . $baustelleId;
                    $folder = preg_replace('/[^a-zA-Z0-9äöüÄÖÜß_\- ]/u', '_', $bName);
                    $dir    = UPLOADS_DIR . $folder . '/Protokolle/';
                    if (!is_dir($dir)) mkdir($dir, 0750, true);
                    $safeName = date('Y-m-d_His') . '_' . $pdf['fileName'];
                    file_put_contents($dir . $safeName, $pdf['pdfData']);
                    $savedFile = $safeName;
                }
            } catch (\Throwable $e) {
                error_log('[VDE0100] PDF-Speicherung beim Fixieren fehlgeschlagen: ' . $e->getMessage());
            }
        }

        \jsonOut(['ok' => true, 'savedFile' => $savedFile]);
    }

    public function protokollPdf(): void
    {
        if (!class_exists(\Dompdf\Dompdf::class)) {
            \jsonOut(['error' => 'PDF-Funktion nicht verfügbar (dompdf fehlt).'], 503);
        }

        $id = (int)($this->body['id'] ?? 0);
        if ($id <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);

        $result = (new ProtokollPdf($this->db))->renderPdf($id);

        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $result['fileName'] . '"');
        header('Content-Length: ' . strlen($result['pdfData']));
        header('Cache-Control: private');
        echo $result['pdfData'];
        exit;
    }
}
