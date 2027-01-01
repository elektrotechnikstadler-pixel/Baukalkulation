<?php

namespace App\Handlers;

use App\Auth;
use App\Database;
use App\Services\BuchungValidator;
use App\Services\Zeiterfassung\Projektbuchungen;

/** Abgleich und Reparatur von Fehlbuchungen zwischen Zeiterfassung und Projekten. */
class ZeitBuchungsabgleichActions
{
    private Projektbuchungen $projektbuchungen;

    public function __construct(private \PDO $db, private array $body)
    {
        $this->projektbuchungen = new Projektbuchungen($db);
    }

    /**
     * reconcile_bookings – Querprüfung Zeiterfassung ↔ Projektbuchung (Admin/Master).
     *
     * Findet Fehlbuchungen in beide Richtungen:
     *  - orphans: Arbeits-Zeiteinträge mit Baustelle, für die KEINE Projektbuchung
     *    (arbeitszeit-Position) existiert.
     *  - ghosts:  verknüpfte Projektbuchungen (autoImport + zeitEntryId), zu denen
     *    KEIN Zeiterfassungs-Eintrag mehr existiert.
     */
    public function reconcileBookings(): void
    {
        Auth::requireRole('admin', 'master');

        $settings   = Auth::loadSettings($this->db);
        $autoImport = !empty($settings['auto_import_stunden']);

        // username -> kuerzel
        $kuerzelByUser = [];
        foreach (Database::fetchAll($this->db, "SELECT username, kuerzel FROM users") as $u) {
            $kuerzelByUser[$u['username']] = (string)($u['kuerzel'] ?? '');
        }

        $projekte = BuchungValidator::loadProjekte($this->db);

        // Verknüpfte Projektbuchungen für die Ghost-Prüfung sammeln.
        $linkedBookings = [];
        foreach ($projekte as $bId => $p) {
            foreach ($p['az'] as $a) {
                if (!is_array($a) || !($a['autoImport'] ?? false)) continue;
                $eid = isset($a['zeitEntryId']) ? (int)$a['zeitEntryId'] : 0;
                if ($eid <= 0) continue;
                $linkedBookings[] = [
                    'baustelleId' => $bId,
                    'projektName' => $p['name'],
                    'archiviert'  => $p['archiviert'],
                    'azId'        => $a['id'] ?? null,
                    'datum'       => (string)($a['datum'] ?? ''),
                    'stunden'     => (float)($a['stunden'] ?? 0),
                    'erstelltVon' => (string)($a['erstelltVon'] ?? ''),
                    'zeitEntryId' => $eid,
                    'zeitUser'    => (string)($a['zeitUser'] ?? ''),
                ];
            }
        }

        // Zeiterfassung: relevante Arbeits-Einträge
        $zrows = Database::fetchAll(
            $this->db,
            "SELECT username, entryId, clientUuid, datum, baustelleId, stunden, bemerkung, baustelleName
               FROM zeiterfassung
              WHERE typ = 'arbeit' AND baustelleId IS NOT NULL AND stunden > 0"
        );

        $zeitIndex = []; // "bId|eid|userLower" => true (für Ghost-Prüfung)
        $orphans   = [];
        $abweichungen = [];
        $hinweise  = [];
        foreach ($zrows as $r) {
            $bId     = (int)$r['baustelleId'];
            $user    = (string)$r['username'];
            $kuerzel = $kuerzelByUser[$user] ?? '';
            $eid     = $r['entryId'] !== null ? (int)$r['entryId'] : 0;
            if ($eid > 0) $zeitIndex[$bId . '|' . $eid . '|' . strtolower($user)] = true;

            $entry = [
                'typ'         => 'arbeit',
                'id'          => $eid ?: null,
                'datum'       => (string)$r['datum'],
                'baustelleId' => $bId,
                'stunden'     => (float)$r['stunden'],
            ];
            [$status, $code, $msg] = BuchungValidator::classify($entry, [
                'autoImportAktiv' => $autoImport,
                'projekte'        => $projekte,
                'username'        => $user,
                'kuerzel'         => $kuerzel,
            ]);
            if ($code === '') continue;

            $befund = BuchungValidator::befund($code, [
                'username'    => $user,
                'kuerzel'     => $kuerzel,
                'datum'       => (string)$r['datum'],
                'baustelleId' => $bId,
                'projektName' => $projekte[$bId]['name'] ?? (($r['baustelleName'] ?? '') ?: ('#' . $bId)),
                'archiviert'  => $projekte[$bId]['archiviert'] ?? false,
                'stunden'     => (float)$r['stunden'],
                'entryId'     => $eid,
                'clientUuid'  => (string)($r['clientUuid'] ?? ''),
                'bemerkung'   => (string)($r['bemerkung'] ?? ''),
                'status'      => $status,
            ]);

            // Nur ZE006 (fehlt) und ZE013 (weicht ab) sind behebbar; ZE005 ist reine Information.
            if ($code === 'ZE006')     $orphans[] = $befund;
            elseif ($code === 'ZE013') $abweichungen[] = $befund;
            else                       $hinweise[] = $befund;
        }

        // Ghosts: verknüpfte Buchungen ohne passende Zeiterfassung
        $ghosts = [];
        foreach ($linkedBookings as $bk) {
            $key = $bk['baustelleId'] . '|' . $bk['zeitEntryId'] . '|' . strtolower($bk['zeitUser']);
            if (empty($zeitIndex[$key])) {
                $ghosts[] = BuchungValidator::befund('ZE007', $bk);
            }
        }

        jsonOut([
            'ok'       => true,
            'orphans'  => $orphans,
            'ghosts'   => $ghosts,
            'abweichungen' => $abweichungen,
            'hinweise' => $hinweise,
            'katalog'  => BuchungValidator::KATALOG,
            'global'   => ['autoImportAktiv' => $autoImport],
            'counts'   => [
                'orphans'  => count($orphans),
                'ghosts'   => count($ghosts),
                'abweichungen' => count($abweichungen),
                'hinweise' => count($hinweise),
            ],
        ]);
    }

    /**
     * diagnose_fehlbuchungen – read-only Ursachenanalyse (Admin/Master).
     *
     * Beantwortet die Frage "warum gilt diese Buchung als Fehlbuchung?" für jeden
     * Eintrag und aggregiert die Befunde je Benutzer. Verändert nichts.
     * Optional: ?username=… schränkt auf einen Benutzer ein.
     */
    public function diagnoseFehlbuchungen(): void
    {
        Auth::requireRole('admin', 'master');
        $filterUser = trim((string)($_GET['username'] ?? ''));

        $settings    = Auth::loadSettings($this->db);
        $autoImport  = !empty($settings['auto_import_stunden']);
        $erweitert   = !empty($settings['erweiterte_zeiterfassung']);

        // Projekte inkl. archivierter Zeilen indizieren.
        $projekte = [];
        foreach (Database::fetchAll($this->db, "SELECT id, name, data, archiviert FROM baustellen") as $b) {
            $bId  = (int)$b['id'];
            $data = json_decode($b['data'], true) ?: [];
            $projekte[$bId] = [
                'name'       => (string)$b['name'],
                'archiviert' => (int)($b['archiviert'] ?? 0) === 1,
                'blocked'    => (isset($data['azImportBlocked']) && is_array($data['azImportBlocked'])) ? $data['azImportBlocked'] : [],
                'az'         => (isset($data['arbeitszeit']) && is_array($data['arbeitszeit'])) ? $data['arbeitszeit'] : [],
            ];
        }

        // Kürzel-Kollisionen: zwei Benutzer mit demselben Kürzel löschen sich
        // gegenseitig Projektbuchungen (erstelltVon ist dann nicht mehr eindeutig).
        $kuerzelMap = [];
        foreach (Database::fetchAll($this->db, "SELECT username, kuerzel FROM users WHERE kuerzel <> ''") as $ku) {
            $kuerzelMap[(string)$ku['kuerzel']][] = (string)$ku['username'];
        }
        $kollisionen = [];
        foreach ($kuerzelMap as $kz => $names) {
            if (count($names) > 1) $kollisionen[] = ['kuerzel' => $kz, 'benutzer' => $names];
        }

        $userRows = $filterUser !== ''
            ? Database::fetchAll($this->db, "SELECT username, kuerzel FROM users WHERE username = ?", [$filterUser])
            : Database::fetchAll($this->db, "SELECT username, kuerzel FROM users ORDER BY LOWER(username)");

        $result = [];
        foreach ($userRows as $u) {
            $username = (string)$u['username'];
            $kuerzel  = (string)($u['kuerzel'] ?? '');

            $rows = Database::fetchAll(
                $this->db,
                "SELECT entryId, datum, baustelleId, stunden, bemerkung, clientUuid, status, errorCode
                   FROM zeiterfassung
                  WHERE username = ? AND typ = 'arbeit' AND baustelleId IS NOT NULL AND stunden > 0
                  ORDER BY datum",
                [$username]
            );
            if (!$rows) continue;

            $counts = [
                'gesamt'            => count($rows),
                'buchungVorhanden'  => 0,
                'buchungFehlt'      => 0,
                'projektGeloescht'  => 0,
                'projektArchiviert' => 0,
                'gesperrt'          => 0,
                'nurFuzzyTreffer'   => 0,
                'ohneLink'          => 0,
                'abweichend'        => 0,
            ];
            $beispiele = [];

            foreach ($rows as $r) {
                $bId     = (int)$r['baustelleId'];
                $eid     = $r['entryId'] !== null ? (int)$r['entryId'] : 0;
                $stunden = (float)$r['stunden'];
                $datum   = (string)$r['datum'];
                $befund  = '';

                if (!isset($projekte[$bId])) {
                    $counts['projektGeloescht']++;
                    $befund = 'Projekt #' . $bId . ' existiert nicht mehr (hart gelöscht/archiviert)';
                } else {
                    $p = $projekte[$bId];
                    if ($p['archiviert']) $counts['projektArchiviert']++;

                    $idKey = 'id:' . strtolower($username) . ':' . $eid;
                    $fzKey = 'fz:' . $kuerzel . ':' . $datum . ':' . (round($stunden, 2) + 0);
                    $isBlocked = ($eid > 0 && in_array($idKey, $p['blocked'], true)) || in_array($fzKey, $p['blocked'], true);

                    $exact = BuchungValidator::findLinkedBooking($p['az'], $eid, $username);
                    $fuzzy = false;
                    foreach ($p['az'] as $a) {
                        if ($exact !== null) break;
                        if (!($a['autoImport'] ?? false)) continue;
                        $aEid = isset($a['zeitEntryId']) ? (int)$a['zeitEntryId'] : 0;
                        if ($aEid === 0 && ($a['datum'] ?? '') === $datum
                            && abs((float)($a['stunden'] ?? 0) - $stunden) < 0.01) {
                            $fuzzy = true;
                            if (($a['erstelltVon'] ?? '') !== $kuerzel) $counts['nurFuzzyTreffer']++;
                        }
                    }

                    if ($exact !== null) {
                        $counts['buchungVorhanden']++;
                        if (!$p['archiviert'] && BuchungValidator::weichtAb($exact, $stunden, $datum)) {
                            $counts['abweichend']++;
                            $befund = 'Projektbuchung weicht ab (' . (float)($exact['stunden'] ?? 0) . ' h am '
                                    . (string)($exact['datum'] ?? '') . ') – ZE013';
                        }
                    }
                    elseif ($isBlocked)  { $counts['gesperrt']++;  $befund = 'Projektbuchung wurde archiviert/gelöscht (Sperrliste) – korrekt, keine Fehlbuchung'; }
                    elseif ($fuzzy)      { $counts['buchungVorhanden']++; $counts['ohneLink']++; }
                    else {
                        $counts['buchungFehlt']++;
                        $befund = $autoImport
                            ? 'Keine Projektbuchung gefunden (Auto-Import ist AKTIV)'
                            : 'Keine Projektbuchung vorhanden, weil Auto-Import DEAKTIVIERT ist -> RC-1, keine echte Fehlbuchung';
                    }
                }

                if ($befund !== '' && count($beispiele) < 20) {
                    $beispiele[] = [
                        'datum' => $datum, 'entryId' => $eid, 'baustelleId' => $bId,
                        'stunden' => $stunden, 'befund' => $befund,
                    ];
                }
            }

            // entryId-Duplikate (RC-5): brechen die zeitEntryId-Verknüpfung.
            $dups = Database::fetchAll(
                $this->db,
                "SELECT entryId, COUNT(*) AS c FROM zeiterfassung
                  WHERE username = ? AND entryId IS NOT NULL
                  GROUP BY entryId HAVING COUNT(*) > 1",
                [$username]
            );

            // Gegenprobe aus Projektsicht: Existieren die Projektpositionen des
            // Mitarbeiters überhaupt? Unterscheidet "Buchung fehlt wirklich"
            // (→ Reparatur) von "Buchung da, nur Verknüpfung kaputt" (→ Reparatur
            // würde Dubletten anlegen).
            $eigeneEntryIds = [];
            foreach (Database::fetchAll($this->db, "SELECT entryId FROM zeiterfassung WHERE username = ? AND entryId IS NOT NULL", [$username]) as $r) {
                $eigeneEntryIds[(int)$r['entryId']] = true;
            }
            $pos = ['mitZeitUser' => 0, 'mitKuerzel' => 0, 'linkVerwaist' => 0, 'fremderZeitUser' => 0, 'ohneLink' => 0];
            foreach ($projekte as $p) {
                foreach ($p['az'] as $a) {
                    if (!is_array($a) || !($a['autoImport'] ?? false)) continue;
                    $zu   = (string)($a['zeitUser'] ?? '');
                    $aEid = isset($a['zeitEntryId']) ? (int)$a['zeitEntryId'] : 0;
                    $mine = $zu !== '' && strcasecmp($zu, $username) === 0;
                    $byKz = $kuerzel !== '' && ($a['erstelltVon'] ?? '') === $kuerzel;
                    if (!$mine && !$byKz) continue;

                    if ($mine)  $pos['mitZeitUser']++;
                    if ($byKz)  $pos['mitKuerzel']++;
                    if ($byKz && $zu !== '' && !$mine) $pos['fremderZeitUser']++;
                    if ($aEid === 0) $pos['ohneLink']++;
                    elseif ($mine && empty($eigeneEntryIds[$aEid])) $pos['linkVerwaist']++;
                }
            }

            $verdacht = [];
            if (!$autoImport && $counts['buchungFehlt'] > 0) {
                $verdacht[] = 'RC-1: Auto-Import ist deaktiviert – ' . $counts['buchungFehlt']
                            . ' Einträge werden fälschlich als Fehlbuchung gemeldet.';
            }
            if ($kuerzel === '') {
                $verdacht[] = 'RC-2: Benutzer hat KEIN Kürzel – der Legacy-Abgleich kann nicht greifen.';
            } elseif (count($kuerzelMap[$kuerzel] ?? []) > 1) {
                $verdacht[] = 'RC-2: Kürzel "' . $kuerzel . '" ist mehrfach vergeben ('
                            . implode(', ', $kuerzelMap[$kuerzel]) . ') – diese Benutzer löschen sich '
                            . 'gegenseitig Projektbuchungen.';
            } elseif ($counts['nurFuzzyTreffer'] > 0) {
                $verdacht[] = 'RC-2: ' . $counts['nurFuzzyTreffer'] . ' Positionen tragen ein abweichendes '
                            . 'Kürzel (erstelltVon != "' . $kuerzel . '") – vermutlich Kürzel-Wechsel.';
            }
            if ($counts['projektGeloescht'] > 0) {
                $verdacht[] = 'RC-3: ' . $counts['projektGeloescht'] . ' Einträge zeigen auf ein nicht mehr '
                            . 'existierendes Projekt (Archivierung löschte die Zeile hart).';
            }
            if ($counts['ohneLink'] > 0) {
                $verdacht[] = 'Hinweis: ' . $counts['ohneLink'] . ' Positionen haben keine zeitEntryId '
                            . '(Legacy) und hängen am unsicheren Fuzzy-Abgleich.';
            }
            if ($dups) {
                $verdacht[] = 'RC-5: ' . count($dups) . ' doppelte entryId(s) – Verknüpfungen können auf den '
                            . 'falschen Eintrag zeigen.';
            }

            // Handlungsempfehlung für fehlende Buchungen
            if ($counts['buchungFehlt'] > 0) {
                if ($pos['mitZeitUser'] === 0 && $pos['mitKuerzel'] === 0) {
                    $verdacht[] = 'EMPFEHLUNG: Es existiert KEINE einzige Projektposition dieses Mitarbeiters. '
                                . 'Die Buchungen fehlen tatsächlich – "Alle reparieren" ist sicher.';
                } elseif ($pos['linkVerwaist'] > 0 || $pos['ohneLink'] > 0) {
                    $verdacht[] = 'ACHTUNG: Es liegen ' . ($pos['mitZeitUser'] + $pos['mitKuerzel'])
                                . ' Projektpositionen vor, davon ' . $pos['linkVerwaist'] . ' mit totem Link und '
                                . $pos['ohneLink'] . ' ohne Link. Reparieren würde DUBLETTEN anlegen – '
                                . 'zuerst die Verknüpfung prüfen.';
                }
            }

            $result[] = [
                'username'         => $username,
                'kuerzel'          => $kuerzel,
                'counts'           => $counts,
                'projektPositionen'=> $pos,
                'entryIdDuplikate' => array_map(fn($d) => ['entryId' => (int)$d['entryId'], 'anzahl' => (int)$d['c']], $dups),
                'verdacht'         => $verdacht,
                'beispiele'        => $beispiele,
            ];
        }

        jsonOut([
            'ok'     => true,
            'global' => [
                'autoImportAktiv'         => $autoImport,
                'erweiterteZeiterfassung' => $erweitert,
                'projekteAktiv'           => count(array_filter($projekte, fn($p) => !$p['archiviert'])),
                'projekteArchiviert'      => count(array_filter($projekte, fn($p) => $p['archiviert'])),
                'kuerzelKollisionen'      => $kollisionen,
            ],
            'users'  => $result,
        ]);
    }

    /**
     * repair_booking – behebt eine Fehlbuchung (Admin/Master). Idempotent.
     *
     * aktion (Standard "nachtragen"):
     *  - nachtragen:  fehlende Projektbuchung anlegen (ZE006)
     *  - uebernehmen: abweichende Projektbuchung auf den Zeiteintrag setzen (ZE013)
     *  - bestaetigen: Abweichung bewusst stehen lassen (ZE013 ausblenden)
     * Alle Aktionen schreiben nur ins Projekt, nie in die Zeiterfassung.
     */
    public function repairBooking(): void
    {
        Auth::requireRole('admin', 'master');
        Auth::requirePost();
        $username = trim((string)($this->body['username'] ?? ''));
        $entryId  = isset($this->body['entryId']) ? (int)$this->body['entryId'] : 0;
        $aktion   = (string)($this->body['aktion'] ?? 'nachtragen');
        if ($username === '' || $entryId <= 0) {
            jsonOut(['error' => 'username und entryId sind erforderlich.'], 400);
        }
        if (!in_array($aktion, ['nachtragen', 'uebernehmen', 'bestaetigen'], true)) {
            jsonOut(['error' => 'Unbekannte Aktion.'], 400);
        }

        $row = Database::fetchOne(
            $this->db,
            "SELECT datum, baustelleId, stunden, bemerkung, stundenKatId FROM zeiterfassung
              WHERE username = ? AND entryId = ? AND typ = 'arbeit'",
            [$username, $entryId]
        );
        if (!$row) jsonOut(['error' => 'Zeiterfassungs-Eintrag nicht gefunden.'], 404);
        $bId = (int)($row['baustelleId'] ?? 0);
        if ($bId <= 0 || (float)$row['stunden'] <= 0) {
            jsonOut(['error' => 'Eintrag hat keine gültige Baustelle oder Stunden.'], 400);
        }

        $u = Database::fetchOne($this->db, "SELECT kuerzel, stundenKategorie FROM users WHERE username = ?", [$username]);
        $entry = [
            'id'          => $entryId,
            'datum'       => $row['datum'],
            'stunden'     => (float)$row['stunden'],
            'bemerkung'   => $row['bemerkung'],
            'baustelleId' => $bId,
            'stundenKatId'=> $row['stundenKatId'] !== null ? (int)$row['stundenKatId'] : null,
        ];
        $kategorie = (string)($u['stundenKategorie'] ?? '');

        $added = false;
        $changed = false;
        $this->db->beginTransaction();
        try {
            if ($aktion === 'nachtragen') {
                $added = $this->projektbuchungen->ensureProjectBooking($bId, $entry, $username, (string)($u['kuerzel'] ?? ''), $kategorie, $changed);
            } else {
                $changed = $this->projektbuchungen->behandleAbweichung($bId, $entry, $username, $kategorie, $aktion);
            }
            if ($changed) \App\DataService::bumpRev($this->db, (string)($_SESSION['username'] ?? ''));
            $this->projektbuchungen->aktualisiereBuchungsStatus($username);
            $this->db->commit();
        } catch (\Throwable $ex) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('[bk] repair_booking fehlgeschlagen: ' . $ex->getMessage());
            jsonOut(['error' => 'Reparatur fehlgeschlagen.'], 500);
        }

        if ($aktion !== 'nachtragen') {
            if (!$changed) jsonOut(['error' => 'Keine verknüpfte Projektbuchung gefunden.'], 404);
            jsonOut(['ok' => true, 'repaired' => 1]);
        }
        jsonOut(['ok' => true, 'repaired' => $added ? 1 : 0, 'alreadyPresent' => !$added]);
    }

    /**
     * repair_bookings_bulk – repariert mehrere verwaiste Buchungen in einer
     * Transaktion (Admin/Master). Body: items = [{username, entryId}].
     */
    public function repairBookingsBulk(): void
    {
        Auth::requireRole('admin', 'master');
        Auth::requirePost();
        $items = $this->body['items'] ?? null;
        if (!is_array($items)) jsonOut(['error' => 'items-Array ist erforderlich.'], 400);

        $repaired = 0; $skipped = 0; $failed = 0;
        $betroffen = [];
        $anyWritten = false;
        $this->db->beginTransaction();
        try {
            foreach ($items as $it) {
                $username = trim((string)($it['username'] ?? ''));
                $entryId  = isset($it['entryId']) ? (int)$it['entryId'] : 0;
                if ($username === '' || $entryId <= 0) { $failed++; continue; }

                $row = Database::fetchOne(
                    $this->db,
                    "SELECT datum, baustelleId, stunden, bemerkung, stundenKatId FROM zeiterfassung
                      WHERE username = ? AND entryId = ? AND typ = 'arbeit'",
                    [$username, $entryId]
                );
                if (!$row) { $failed++; continue; }
                $bId = (int)($row['baustelleId'] ?? 0);
                if ($bId <= 0 || (float)$row['stunden'] <= 0) { $failed++; continue; }

                $u = Database::fetchOne($this->db, "SELECT kuerzel, stundenKategorie FROM users WHERE username = ?", [$username]);
                $entry = [
                    'id'          => $entryId,
                    'datum'       => $row['datum'],
                    'stunden'     => (float)$row['stunden'],
                    'bemerkung'   => $row['bemerkung'],
                    'baustelleId' => $bId,
                    'stundenKatId'=> $row['stundenKatId'] !== null ? (int)$row['stundenKatId'] : null,
                ];
                $geschrieben = false;
                if ($this->projektbuchungen->ensureProjectBooking($bId, $entry, $username, (string)($u['kuerzel'] ?? ''), (string)($u['stundenKategorie'] ?? ''), $geschrieben)) {
                    $repaired++;
                } else {
                    $skipped++;
                }
                $anyWritten = $anyWritten || $geschrieben;
                $betroffen[$username] = true;
            }
            if ($anyWritten) \App\DataService::bumpRev($this->db, (string)($_SESSION['username'] ?? ''));
            foreach (array_keys($betroffen) as $username) {
                $this->projektbuchungen->aktualisiereBuchungsStatus((string)$username);
            }
            $this->db->commit();
        } catch (\Throwable $ex) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('[bk] repair_bookings_bulk fehlgeschlagen: ' . $ex->getMessage());
            jsonOut(['error' => 'Bulk-Reparatur fehlgeschlagen.'], 500);
        }

        jsonOut(['ok' => true, 'repaired' => $repaired, 'skipped' => $skipped, 'failed' => $failed]);
    }
}
