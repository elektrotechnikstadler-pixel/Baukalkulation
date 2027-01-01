<?php

namespace App\Modules\Vde0100;

/** Prüfgeräte-Austausch per CSV (Metrel / Gossen Metrawatt) (aus Module.php herausgelöst, AP-08). */
final class MessgeraetAktionen extends Basis
{
    public function messgeraetExport(): void
    {
        $id     = (int)($this->body['id'] ?? $_GET['id'] ?? 0);
        $format = (string)($this->body['format'] ?? $_GET['format'] ?? 'standard');
        if ($id <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);
        if (!in_array($format, MessgeraetCsv::FORMATE, true)) $format = 'standard';

        $stmt = $this->db->prepare(
            "SELECT p.titel, p.projektnummer, p.kundeId, k.firma AS k_firma, k.vorname AS k_vorname, k.nachname AS k_nachname
             FROM vde0100_protokolle p LEFT JOIN kunden k ON k.id = p.kundeId WHERE p.id = ?"
        );
        $stmt->execute([$id]);
        $p = $stmt->fetch(\PDO::FETCH_ASSOC);
        if ($p === false) \jsonOut(['error' => 'Protokoll nicht gefunden.'], 404);
        $titel = (string)$p['titel'];

        // Gossen Metrawatt ETC: feste 19-Spalten-Strukturdatei „ortsfeste Anlagen“ (Kunde … Stromkreis)
        $csv = $format === 'gossen'
            ? MessgeraetCsv::exportEtc([
                'protokollId'   => $id,
                'titel'         => $titel,
                'projektnummer' => (string)($p['projektnummer'] ?? ''),
                'kundeId'       => $p['kundeId'] !== null ? (int)$p['kundeId'] : null,
                'kunde'         => trim(((string)($p['k_firma'] ?? '')) ?: ((string)($p['k_vorname'] ?? '') . ' ' . (string)($p['k_nachname'] ?? ''))),
            ], $this->baum()->ladeBaum($id))
            : MessgeraetCsv::export($this->baum()->ladeBaum($id), $format);
        $name = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string)$titel) ?: 'Protokoll';
        \jsonOut([
            'ok'        => true,
            'format'    => $format,
            'dateiname' => 'VDE0100_' . trim(substr($name, 0, 60), '_') . '_' . $format . '.csv',
            'csv'       => $csv,
        ]);
    }

    public function messgeraetImport(): void
    {
        $protokollId = (int)($this->body['protokollId'] ?? 0);
        $csv         = (string)($this->body['csv'] ?? '');
        $vorschau    = !empty($this->body['vorschau']);
        if ($protokollId <= 0) \jsonOut(['error' => 'protokollId fehlt.'], 400);
        if (trim($csv) === '') \jsonOut(['error' => 'Keine CSV-Daten übermittelt.'], 400);
        if (strlen($csv) > 3_000_000) \jsonOut(['error' => 'Datei zu groß (max. 3 MB).'], 400);

        $stmt = $this->db->prepare("SELECT status FROM vde0100_protokolle WHERE id = ?");
        $stmt->execute([$protokollId]);
        $status = $stmt->fetchColumn();
        if ($status === false) \jsonOut(['error' => 'Protokoll nicht gefunden.'], 404);
        if ($status === 'fixiert') \jsonOut(['error' => 'Protokoll ist fixiert.'], 400);

        $parsed = MessgeraetCsv::parse($csv);
        $messSpalten = ['riso', 'zs', 'zi', 're', 'rcd_id', 'rcd_tt', 'polaritaet', 'status'];
        if (array_intersect($messSpalten, $parsed['spalten']) === []) {
            \jsonOut(['error' => 'Keine Messwert-Spalten erkannt (z.B. Riso, Zs/Z(L-PE), Zi/Z(L-N), RE/RPE, IΔ, tA, Status). '
                . 'Erkannte Spalten: ' . (implode(', ', $parsed['spalten']) ?: 'keine')], 400);
        }
        if (!array_intersect(['stromkreis', 'rcd', 'bkid', 'serien', 'objektid'], $parsed['spalten'])) {
            \jsonOut(['error' => 'Keine Spalte für Stromkreis/RCD gefunden – Zuordnung nicht möglich.'], 400);
        }

        // Indizes über den Baum
        $verteiler = [];
        $gebaeude = [];
        $sicherungById = [];
        $rcdById = [];
        foreach ($this->baum()->ladeBaum($protokollId) as $g) {
            $gebaeude[] = ['id' => (int)$g['id'], 'bez' => MessgeraetCsv::norm((string)$g['bezeichnung']), 'name' => (string)$g['bezeichnung']];
            foreach ($g['verteiler'] as $v) {
                $eintrag = [
                    'id' => (int)$v['id'], 'bez' => MessgeraetCsv::norm((string)$v['bezeichnung']), 'name' => (string)$v['bezeichnung'],
                    'geb' => MessgeraetCsv::norm((string)$g['bezeichnung']), 'rcds' => [], 'sicherungen' => [],
                ];
                foreach ($v['rcd'] as $r) {
                    $eintrag['rcds'][] = ['id' => (int)$r['id'], 'bez' => MessgeraetCsv::norm((string)$r['bezeichnung']), 'name' => (string)$r['bezeichnung']];
                    $rcdById[(int)$r['id']] = ['id' => (int)$r['id']];
                    foreach ($r['sicherungen'] as $sx) {
                        $eintrag['sicherungen'][] = ['id' => (int)$sx['id'], 'rcdId' => (int)$r['id'],
                            'bez' => MessgeraetCsv::norm((string)$sx['bezeichnung']), 'rcdBez' => MessgeraetCsv::norm((string)$r['bezeichnung'])];
                    }
                }
                foreach ($v['sicherungenDirekt'] as $sx) {
                    $eintrag['sicherungen'][] = ['id' => (int)$sx['id'], 'rcdId' => null,
                        'bez' => MessgeraetCsv::norm((string)$sx['bezeichnung']), 'rcdBez' => ''];
                }
                foreach ($eintrag['sicherungen'] as $sx) {
                    $sicherungById[$sx['id']] = $sx;
                }
                $verteiler[] = $eintrag;
            }
        }

        $sAenderungen = [];   // sicherungId → [feld => wert]
        $rAenderungen = [];   // rcdId → [feld => wert]
        $rExplizit = [];      // rcdId → [feld => wert] aus eigenen RCD-Zeilen
        $nichtZugeordnet = [];
        $vorschlaege = [];    // Zeilennr. → ['z' => Zeile, 'pfad' => Vorschlag] (nicht zugeordnet, anlegbar)
        $zugeordnet = 0;
        $anlegen = !empty($this->body['anlegen']);
        $ausser = array_map('intval', (array)($this->body['anlegenAusser'] ?? []));

        $uebernehmen = function (array $z, array $ziel) use (&$sAenderungen, &$rAenderungen, &$rExplizit): void {
            $rcdWerte = [];
            foreach (['rcd_id' => 'messung_rcd_id', 'rcd_tt' => 'messung_rcd_tt'] as $k => $feld) {
                $w = MessgeraetCsv::messwert($z[$k] ?? '');
                if ($w !== null) $rcdWerte[$feld] = $w;
            }
            if ($ziel[0] === 'r') {
                if ($rcdWerte) $rExplizit[$ziel[1]['id']] = $rcdWerte + ($rExplizit[$ziel[1]['id']] ?? []);
                return;
            }
            $sx = $ziel[1];
            $werte = [];
            foreach (MessgeraetCsv::MESSFELDER as $k => $feld) {
                $w = MessgeraetCsv::messwert($z[$k] ?? '');
                if ($w !== null) $werte[$feld] = $w;
            }
            $pol = MessgeraetCsv::bewertung($z['polaritaet'] ?? '');
            if ($pol === 'ok' || $pol === 'fehler') $werte['messung_polaritaet'] = $pol;
            $st = MessgeraetCsv::bewertung($z['status'] ?? '');
            if ($st !== '') $werte['pruefstatus'] = $st;
            if ($werte) $sAenderungen[$sx['id']] = array_merge($sAenderungen[$sx['id']] ?? [], $werte);
            // FI-Messung einer Stromkreiszeile gehört zum vorgeschalteten RCD (nicht überschreiben, wenn RCD-Zeile vorhanden)
            if ($rcdWerte && $sx['rcdId'] !== null) {
                $rAenderungen[$sx['rcdId']] = ($rAenderungen[$sx['rcdId']] ?? []) + $rcdWerte;
            }
        };
        foreach ($parsed['zeilen'] as $nr => $z) {
            $skBez  = MessgeraetCsv::norm($z['stromkreis'] ?? '');
            $rcdBez = MessgeraetCsv::norm($z['rcd'] ?? '');
            $ziel   = null;
            $grund  = '';

            // BK-ID: „123“ bzw. „BK-123“ (Stromkreis) oder „BK-R12“ (RCD, ETC-Prüfobjekt-ID)
            $bkidRoh = strtoupper(trim($z['bkid'] ?? ''));
            foreach (['serien', 'objektid'] as $sp) {
                if (preg_match('/^(BK-?)?R?\d+$/', $bkidRoh)) break;
                $w = strtoupper(trim($z[$sp] ?? ''));
                if (preg_match('/^BK-?R?\d+$/', $w)) $bkidRoh = $w;
            }
            $bkid = preg_match('/^(?:BK-?)?(\d+)$/', $bkidRoh, $m) ? (int)$m[1] : 0;
            $bkRcd = preg_match('/^BK-?R(\d+)$/', $bkidRoh, $m) ? (int)$m[1] : 0;
            if ($bkid > 0 && isset($sicherungById[$bkid])) {
                $ziel = ['s', $sicherungById[$bkid]];
            } elseif ($bkRcd > 0 && isset($rcdById[$bkRcd])) {
                $ziel = ['r', $rcdById[$bkRcd]];
            } else {
                $vBez = MessgeraetCsv::norm($z['verteiler'] ?? '');
                $gBez = MessgeraetCsv::norm($z['gebaeude'] ?? '');
                $kand = $vBez === '' ? $verteiler : array_values(array_filter($verteiler, fn($v) => $v['bez'] === $vBez));
                if (count($kand) > 1 && $gBez !== '') {
                    $kand = array_values(array_filter($kand, fn($v) => $v['geb'] === $gBez));
                }
                if ($vBez === '' && count($kand) > 1) {
                    // ohne Verteiler-Spalte: Stromkreis muss protokollweit eindeutig sein
                    $treffer = [];
                    foreach ($kand as $v) {
                        foreach ($v['sicherungen'] as $sx) {
                            if ($skBez !== '' && $sx['bez'] === $skBez) $treffer[] = $sx;
                        }
                    }
                    if (count($treffer) === 1) $ziel = ['s', $treffer[0]];
                    else $grund = $treffer ? 'Stromkreis mehrdeutig – Spalte „Verteiler“ ergänzen' : 'Stromkreis nicht gefunden';
                } elseif (count($kand) !== 1) {
                    $grund = $kand ? 'Verteiler mehrdeutig – Spalte „Gebäude“ ergänzen' : 'Verteiler nicht gefunden';
                } elseif ($skBez !== '') {
                    $treffer = array_values(array_filter($kand[0]['sicherungen'], fn($sx) => $sx['bez'] === $skBez));
                    if (count($treffer) > 1 && $rcdBez !== '') {
                        $treffer = array_values(array_filter($treffer, fn($sx) => $sx['rcdBez'] === $rcdBez));
                    }
                    if (count($treffer) === 1) $ziel = ['s', $treffer[0]];
                    else $grund = $treffer ? 'Stromkreis mehrdeutig' : 'Stromkreis nicht gefunden';
                    if (!$treffer) {
                        // ETC-Struktur: das RCD ist selbst ein Prüfobjekt (Bezeichnung = RCD-Name)
                        $rTreffer = array_values(array_filter($kand[0]['rcds'], fn($r) => $r['bez'] === $skBez));
                        if (count($rTreffer) === 1) { $ziel = ['r', $rTreffer[0]]; $grund = ''; }
                    }
                } elseif ($rcdBez !== '') {
                    $treffer = array_values(array_filter($kand[0]['rcds'], fn($r) => $r['bez'] === $rcdBez));
                    if (count($treffer) === 1) $ziel = ['r', $treffer[0]];
                    else $grund = $treffer ? 'RCD mehrdeutig' : 'RCD nicht gefunden';
                } else {
                    $grund = 'Weder Stromkreis noch RCD angegeben';
                }
            }

            if ($ziel === null) {
                $pfad = $this->importVorschlag($z, $verteiler, $gebaeude);
                if ($pfad !== null) {
                    $vorschlaege[$nr + 2] = ['z' => $z, 'pfad' => $pfad];
                }
                if (count($nichtZugeordnet) < 100) {
                    $nichtZugeordnet[] = [
                        'zeile'     => $nr + 2,
                        'text'      => implode(' / ', array_filter([$z['verteiler'] ?? '', $z['rcd'] ?? '', $z['stromkreis'] ?? ''])),
                        'grund'     => $grund,
                        'vorschlag' => $pfad !== null ? self::vorschlagText($pfad) : null,
                    ];
                }
                continue;
            }

            $zugeordnet++;
            $uebernehmen($z, $ziel);
        }

        $gewaehlt = $anlegen ? array_diff_key($vorschlaege, array_flip($ausser)) : [];
        $neuAnzahl = self::vorschlagZaehlen($gewaehlt);

        $schreiben = !$vorschau && ($sAenderungen || $rAenderungen || $rExplizit || $gewaehlt);
        if ($schreiben) {
            $this->db->beginTransaction();
            try {
                if ($gewaehlt) {
                    $this->vorschlaegeAnlegen($protokollId, $gewaehlt, $uebernehmen);
                }
                // Eigene RCD-Zeilen haben Vorrang vor FI-Werten aus Stromkreiszeilen – unabhängig von der Zeilenfolge
                foreach ($rExplizit as $rid => $werte) {
                    $rAenderungen[$rid] = $werte + ($rAenderungen[$rid] ?? []);
                }
                foreach ($sAenderungen as $sid => $werte) {
                    $set = implode(', ', array_map(fn($f) => "$f = ?", array_keys($werte)));
                    $this->db->prepare("UPDATE vde0100_sicherungen SET $set WHERE id = ?")
                        ->execute([...array_values($werte), $sid]);
                }
                foreach ($rAenderungen as $rid => $werte) {
                    $set = implode(', ', array_map(fn($f) => "$f = ?", array_keys($werte)));
                    $this->db->prepare("UPDATE vde0100_rcd SET $set WHERE id = ?")
                        ->execute([...array_values($werte), $rid]);
                }
                $this->db->commit();
            } catch (\Throwable $e) {
                $this->db->rollBack();
                error_log('[VDE0100] Messwert-Import fehlgeschlagen: ' . $e->getMessage());
                \jsonOut(['error' => 'Import fehlgeschlagen.'], 500);
            }
        }

        if (!$schreiben) {
            foreach ($rExplizit as $rid => $werte) {
                $rAenderungen[$rid] = $werte + ($rAenderungen[$rid] ?? []);
            }
        }

        \jsonOut([
            'ok'                => true,
            'vorschau'          => $vorschau,
            'zeilen'            => count($parsed['zeilen']),
            'zugeordnet'        => $zugeordnet,
            'stromkreise'       => count($sAenderungen),
            'rcds'              => count($rAenderungen),
            'vorschlaege'       => count($vorschlaege),
            'neu'               => $neuAnzahl,
            'nichtZugeordnet'   => $nichtZugeordnet,
            'erkannteSpalten'   => $parsed['spalten'],
            'unbekannteSpalten' => $parsed['unbekannt'],
        ]);
    }

    /**
     * Vorschlag für eine nicht zugeordnete Messwertzeile (im Messgerät nachträglich angelegter Stromkreis/RCD):
     * vorhandene Ebenen werden wiederverwendet, fehlende neu angelegt. null, wenn die Zeile mehrdeutig ist
     * (z. B. ohne Verteiler-Spalte bei mehreren Verteilern) oder nichts anzulegen wäre.
     *
     * @param list<array<string, mixed>> $verteiler Index aus messgeraetImport
     * @param list<array{id: int, bez: string, name: string}> $gebaeude
     * @return array{geb: ?array, vert: array, rcd: ?array, sk: ?array}|null
     */
    private function importVorschlag(array $z, array $verteiler, array $gebaeude): ?array
    {
        $roh = static fn(string $k): string => trim(preg_replace('/\s+/u', ' ', (string)($z[$k] ?? '')) ?? '');
        $sk = $roh('stromkreis');
        $rc = $roh('rcd');
        $vt = $roh('verteiler');
        $gb = $roh('gebaeude');
        $skN = MessgeraetCsv::norm($sk);
        $rcN = MessgeraetCsv::norm($rc);
        $vtN = MessgeraetCsv::norm($vt);
        $gbN = MessgeraetCsv::norm($gb);
        if ($skN === '' && $rcN === '') return null;

        // Zeile nur mit FI-Messung und ohne RCD-Spalte: das RCD ist selbst das Prüfobjekt (ETC)
        $hatSkWert = false;
        foreach (array_keys(MessgeraetCsv::MESSFELDER) as $k) {
            if (MessgeraetCsv::messwert($z[$k] ?? '') !== null) $hatSkWert = true;
        }
        $hatFiWert = MessgeraetCsv::messwert($z['rcd_id'] ?? '') !== null || MessgeraetCsv::messwert($z['rcd_tt'] ?? '') !== null;
        if ($skN !== '' && $rcN === '' && !$hatSkWert && $hatFiWert) {
            [$rc, $rcN, $sk, $skN] = [$sk, $skN, '', ''];
        }

        $vert = null;
        if ($vtN !== '') {
            $kand = array_values(array_filter($verteiler, fn($v) => $v['bez'] === $vtN));
            if (count($kand) > 1 && $gbN !== '') {
                $kand = array_values(array_filter($kand, fn($v) => $v['geb'] === $gbN));
            }
            if (count($kand) > 1) return null;
            $vert = $kand[0] ?? null;
        } elseif (count($verteiler) > 1) {
            return null;
        } else {
            $vert = $verteiler[0] ?? null;
        }

        $pfad = ['geb' => null, 'vert' => [], 'rcd' => null, 'sk' => null];
        if ($vert === null) {
            $g = null;
            foreach ($gebaeude as $kandidat) {
                if ($gbN === '' || $kandidat['bez'] === $gbN) { $g = $kandidat; break; }
            }
            $pfad['geb'] = $g !== null ? ['id' => $g['id'], 'name' => $g['name']] : ['id' => null, 'name' => $gb !== '' ? $gb : 'Gebäude'];
            $pfad['vert'] = ['id' => null, 'name' => $vt !== '' ? $vt : 'Verteiler'];
        } else {
            $pfad['vert'] = ['id' => $vert['id'], 'name' => $vert['name']];
        }

        if ($rcN !== '') {
            $treffer = $vert !== null ? array_values(array_filter($vert['rcds'], fn($r) => $r['bez'] === $rcN)) : [];
            if (count($treffer) > 1) return null;
            $pfad['rcd'] = $treffer
                ? ['id' => $treffer[0]['id'], 'name' => $treffer[0]['name']]
                : ['id' => null, 'name' => $rc, 'typ' => $roh('rcd_typ'),
                   'nennfehler' => MessgeraetCsv::messwert($z['rcd_nennfehler'] ?? ''),
                   'nennstrom' => MessgeraetCsv::messwert($z['rcd_nennstrom'] ?? '')];
        }

        if ($skN !== '') {
            foreach ($vert['sicherungen'] ?? [] as $sx) {
                // gleichnamiger Stromkreis vorhanden (ohne RCD-Angabe bzw. am selben RCD) → nicht doppelt anlegen
                if ($sx['bez'] === $skN && ($rcN === '' || $sx['rcdBez'] === $rcN)) return null;
            }
            $pfad['sk'] = ['name' => $sk, 'typ' => $roh('typ'),
                'nennstrom' => MessgeraetCsv::messwert($z['nennstrom'] ?? ''),
                'querschnitt' => str_replace(',', '.', $roh('querschnitt'))];
        } elseif ($pfad['rcd'] === null || $pfad['rcd']['id'] !== null) {
            return null;
        }
        return $pfad;
    }

    /** Schlüssel je Ebene – gleiche neue Elemente aus mehreren Zeilen werden nur einmal angelegt. */
    private static function vorschlagSchluessel(array $pfad): array
    {
        $g = $pfad['geb'] === null ? '' : ($pfad['geb']['id'] !== null ? 'g' . $pfad['geb']['id'] : 'gn:' . MessgeraetCsv::norm($pfad['geb']['name']));
        $v = $pfad['vert']['id'] !== null ? 'v' . $pfad['vert']['id'] : $g . '|vn:' . MessgeraetCsv::norm($pfad['vert']['name']);
        $r = $pfad['rcd'] === null ? '-' : ($pfad['rcd']['id'] !== null ? 'r' . $pfad['rcd']['id'] : $v . '|rn:' . MessgeraetCsv::norm($pfad['rcd']['name']));
        $s = $pfad['sk'] === null ? null : $v . '|' . $r . '|s:' . MessgeraetCsv::norm($pfad['sk']['name']);
        return ['g' => $g, 'v' => $v, 'r' => $r, 's' => $s];
    }

    private static function vorschlagText(array $pfad): string
    {
        $teile = [];
        if ($pfad['geb'] !== null) $teile[] = 'Gebäude „' . $pfad['geb']['name'] . '“' . ($pfad['geb']['id'] === null ? ' (neu)' : '');
        $teile[] = 'Verteiler „' . $pfad['vert']['name'] . '“' . ($pfad['vert']['id'] === null ? ' (neu)' : '');
        if ($pfad['rcd'] !== null) $teile[] = 'RCD „' . $pfad['rcd']['name'] . '“' . ($pfad['rcd']['id'] === null ? ' (neu)' : '');
        if ($pfad['sk'] !== null) $teile[] = 'Stromkreis „' . $pfad['sk']['name'] . '“ (neu)';
        return implode(' › ', $teile);
    }

    /**
     * @param array<int, array{z: array, pfad: array}> $vorschlaege
     * @return array{gebaeude: int, verteiler: int, rcds: int, stromkreise: int}
     */
    private static function vorschlagZaehlen(array $vorschlaege): array
    {
        $neu = ['gebaeude' => [], 'verteiler' => [], 'rcds' => [], 'stromkreise' => []];
        foreach ($vorschlaege as $v) {
            $p = $v['pfad'];
            $k = self::vorschlagSchluessel($p);
            if ($p['geb'] !== null && $p['geb']['id'] === null) $neu['gebaeude'][$k['g']] = true;
            if ($p['vert']['id'] === null) $neu['verteiler'][$k['v']] = true;
            if ($p['rcd'] !== null && $p['rcd']['id'] === null) $neu['rcds'][$k['r']] = true;
            if ($k['s'] !== null) $neu['stromkreise'][$k['s']] = true;
        }
        return array_map('count', $neu);
    }

    /**
     * Legt die gewählten Vorschläge an (innerhalb der laufenden Transaktion) und übernimmt ihre Messwerte.
     *
     * @param array<int, array{z: array, pfad: array}> $vorschlaege
     * @param callable(array, array): void $uebernehmen
     */
    private function vorschlaegeAnlegen(int $protokollId, array $vorschlaege, callable $uebernehmen): void
    {
        $ids = [];
        $pos = function (string $tabelle, string $spalte, int $id): int {
            $st = $this->db->prepare("SELECT COALESCE(MAX(sortPos), 0) FROM $tabelle WHERE $spalte = ?");
            $st->execute([$id]);
            return (int)$st->fetchColumn() + 1;
        };
        foreach ($vorschlaege as $v) {
            $p = $v['pfad'];
            $k = self::vorschlagSchluessel($p);

            $vid = $p['vert']['id'];
            if ($vid === null) {
                $gid = $p['geb']['id'] ?? null;
                if ($gid === null) {
                    if (!isset($ids[$k['g']])) {
                        $this->db->prepare("INSERT INTO vde0100_gebaeude (protokollId, bezeichnung, sortPos) VALUES (?,?,?)")
                            ->execute([$protokollId, $p['geb']['name'], $pos('vde0100_gebaeude', 'protokollId', $protokollId)]);
                        $ids[$k['g']] = (int)$this->db->lastInsertId();
                    }
                    $gid = $ids[$k['g']];
                }
                if (!isset($ids[$k['v']])) {
                    $this->db->prepare("INSERT INTO vde0100_verteiler (gebaeudeId, bezeichnung, sortPos) VALUES (?,?,?)")
                        ->execute([$gid, $p['vert']['name'], $pos('vde0100_verteiler', 'gebaeudeId', $gid)]);
                    $ids[$k['v']] = (int)$this->db->lastInsertId();
                }
                $vid = $ids[$k['v']];
            }

            $rid = null;
            if ($p['rcd'] !== null) {
                $rid = $p['rcd']['id'];
                if ($rid === null) {
                    if (!isset($ids[$k['r']])) {
                        $this->db->prepare(
                            "INSERT INTO vde0100_rcd (verteilerId, bezeichnung, nennstrom, nennfehlerstrom, typ, sortPos) VALUES (?,?,?,?,?,?)"
                        )->execute([$vid, $p['rcd']['name'], $p['rcd']['nennstrom'], $p['rcd']['nennfehler'], $p['rcd']['typ'],
                            $pos('vde0100_rcd', 'verteilerId', $vid)]);
                        $ids[$k['r']] = (int)$this->db->lastInsertId();
                    }
                    $rid = $ids[$k['r']];
                }
            }

            if ($p['sk'] === null) {
                $uebernehmen($v['z'], ['r', ['id' => $rid]]);
                continue;
            }
            if (!isset($ids[$k['s']])) {
                $this->db->prepare(
                    "INSERT INTO vde0100_sicherungen (verteilerId, rcdId, bezeichnung, typ, nennstrom, leiterquerschnitt, sortPos)
                     VALUES (?,?,?,?,?,?,?)"
                )->execute([$vid, $rid, $p['sk']['name'], $p['sk']['typ'], $p['sk']['nennstrom'], $p['sk']['querschnitt'],
                    $pos('vde0100_sicherungen', 'verteilerId', $vid)]);
                $ids[$k['s']] = (int)$this->db->lastInsertId();
            }
            $uebernehmen($v['z'], ['s', ['id' => $ids[$k['s']], 'rcdId' => $rid]]);
        }
    }
}
