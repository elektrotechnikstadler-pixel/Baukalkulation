<?php

namespace App\Handlers;

use App\Auth;
use App\Database;
use App\Services\BuchungValidator;
use App\Services\Feiertage;
use App\Services\Gleitzeit;
use App\Services\Sollzeit;
use App\Services\Zeiterfassung\Jahresabschluss;
use App\Services\Zeiterfassung\Papierkorb;
use App\Services\Zeiterfassung\Projektbuchungen;
use App\Services\Zeiterfassung\ZeitProtokoll;
use App\Services\Zeiterfassung\Zeitkonto;

/** Zeiterfassung: Speichern/Laden, Admin-Bearbeitung, Auto-Import, Jahreswechsel. */
class ZeiterfassungActions
{
    private Jahresabschluss $jahresabschluss;
    private Papierkorb $papierkorb;
    private Projektbuchungen $projektbuchungen;
    private ZeitProtokoll $zeitProtokoll;
    private Zeitkonto $zeitkonto;

    public function __construct(private \PDO $db, private array $body)
    {
        $this->jahresabschluss = new Jahresabschluss($db);
        $this->papierkorb = new Papierkorb($db);
        $this->projektbuchungen = new Projektbuchungen($db);
        $this->zeitProtokoll = new ZeitProtokoll($db);
        $this->zeitkonto = new Zeitkonto($db);
    }

    /** Herkunft des Requests für die Nachvollziehbarkeit (desktop|mobile|light|admin). */
    private function requestQuelle(): string
    {
        $q = strtolower(trim((string)($this->body['quelle'] ?? '')));
        return in_array($q, ['desktop', 'mobile', 'light', 'admin'], true) ? $q : '';
    }

    /** save_zeiterfassung */
    public function save(): void
    {
        Auth::requireAuth();
        Auth::requirePost();
        $username = $_SESSION['username'];
        $entries  = $this->body['entries'] ?? [];
        if (!is_array($entries)) {
            jsonOut(['error' => 'Ungültige Zeiterfassungsdaten.'], 400);
        }
        // Blocker-Prüfung über den zentralen Fehlbuchungs-Katalog (ZE001/ZE002/ZE010/ZE011).
        $blockers = BuchungValidator::findBlockers($entries);
        if ($blockers) {
            $first = $blockers[0];
            jsonOut([
                'error'    => $first['user_friendly_message'] . (isset($first['detail']) ? ' (' . $first['detail'] . ')' : ''),
                'code'     => $first['error_code'],
                'befunde'  => $blockers,
            ] + $first, 400);
        }
        $settings  = Auth::loadSettings($this->db);
        $erweitert = !empty($settings['erweiterte_zeiterfassung']);

        // Abgeschlossene Jahre: Buchungen bleiben unverändert erhalten (siehe abschlussImSaveSichern()).
        $entries = $this->jahresabschluss->abschlussImSaveSichern(
            $username,
            array_values($entries),
            !array_key_exists('fullSnapshot', $this->body) || !empty($this->body['fullSnapshot']),
            $this->jahresabschluss->abschlussJahr($settings)
        );

        // Audit: alte Einträge lesen
        $oldRows = Database::fetchAll($this->db, "SELECT entryId, datum, typ, baustelleId, stunden, bemerkung, von, bis, pause FROM zeiterfassung WHERE username = ?", [$username]);

        // Arbeitszeit-Konfiguration (Soll/Tag, Arbeitstage, Urlaubslimit) laden
        $zeitCfg = $this->zeitkonto->loadUserZeitConfig($username);

        // Urlaubslimit-Prüfung: Buchung nur blockieren, wenn NEUE Urlaubstage über das
        // Jahreslimit hinaus hinzukommen. Bestehende Über-Limit-Altdaten werden geduldet,
        // damit reine Bearbeitungen (z.B. Arbeits-Eintrag ändern) nicht scheitern.
        $oldUrlaubByYear = [];
        $prevAnteil = []; // entryId => tagesanteil (alte Clients senden das Feld nicht mit)
        foreach (Database::fetchAll($this->db, "SELECT entryId, datum, typ, tagesanteil FROM zeiterfassung WHERE username = ? AND typ = 'urlaub'", [$username]) as $r) {
            $y = substr((string)($r['datum'] ?? ''), 0, 4);
            if ($y !== '') $oldUrlaubByYear[$y] = ($oldUrlaubByYear[$y] ?? 0) + Sollzeit::urlaubTage($r);
            if (isset($r['entryId'])) $prevAnteil[(int)$r['entryId']] = (float)$r['tagesanteil'];
        }
        $anteile = []; // Index in $entries => normalisierter tagesanteil
        foreach ($entries as $i => $e) {
            if (!is_array($e) || ($e['typ'] ?? '') !== 'urlaub') {
                $anteile[$i] = 1.0;
                continue;
            }
            $eid = isset($e['id']) ? (int)$e['id'] : 0;
            if (!array_key_exists('tagesanteil', $e) && isset($prevAnteil[$eid])) $e['tagesanteil'] = $prevAnteil[$eid];
            $anteile[$i] = Sollzeit::tagesanteil($e);
        }
        $newUrlaubByYear = [];
        foreach ($entries as $i => $e) {
            if (($e['typ'] ?? '') !== 'urlaub') continue;
            $y = substr((string)($e['datum'] ?? ''), 0, 4);
            if ($y !== '') $newUrlaubByYear[$y] = ($newUrlaubByYear[$y] ?? 0) + $anteile[$i];
        }
        foreach ($newUrlaubByYear as $y => $cnt) {
            $limit  = $this->zeitkonto->urlaubLimitForYear($zeitCfg['urlaubProJahr'], (string)$y);
            $oldCnt = $oldUrlaubByYear[$y] ?? 0;
            if ($cnt > $limit && $cnt > $oldCnt) {
                jsonOut(['error' => "Urlaubslimit für {$y} erreicht (" . Zeitkonto::tageText($limit) . " Tage). Buchung nicht möglich."], 400);
            }
        }

        // Auto-Import-Konfiguration des Users (Kürzel + Stundenkategorie) vorab laden,
        // damit die Projektbuchung in derselben Transaktion wie die Zeiterfassung erfolgt.
        $u = Database::fetchOne($this->db, "SELECT kuerzel, stundenKategorie FROM users WHERE username = ?", [$username]);
        $kuerzel   = (string)($u['kuerzel'] ?? '');
        $kategorie = (string)($u['stundenKategorie'] ?? '');
        $autoImported = 0;
        $autoUpdated  = 0;
        $autoRemoved  = 0;
        $newDataRev   = null;
        $newZeitRev   = null;
        // Alte Clients kennen das Flag nicht -> Default true erhält deren Verhalten.
        $fullSnapshot = !array_key_exists('fullSnapshot', $this->body) || !empty($this->body['fullSnapshot']);

        // Projektnamen für die Denormalisierung (inkl. archivierter Projekte).
        $projektNamen = [];
        foreach (Database::fetchAll($this->db, "SELECT id, name FROM baustellen") as $pn) {
            $projektNamen[(int)$pn['id']] = (string)$pn['name'];
        }

        // ── Optimistic Locking ──
        // Kennt der Client eine Revision und ist die serverseitige neuer, hat ein
        // anderes Gerät zwischenzeitlich gespeichert. Statt still zu überschreiben
        // wird der Konflikt gemeldet; der Client kann per clientUuid mergen.
        $baseZeitRev = array_key_exists('baseZeitRev', $this->body) && $this->body['baseZeitRev'] !== null
            ? (int)$this->body['baseZeitRev'] : null;
        $currentZeitRev = $this->zeitProtokoll->currentZeitRev($username);
        if ($baseZeitRev !== null && empty($this->body['forceReplace']) && $baseZeitRev < $currentZeitRev) {
            jsonOut([
                'error'      => 'Die Stunden wurden zwischenzeitlich auf einem anderen Gerät geändert. '
                              . 'Es wurde nichts überschrieben – bitte neu laden.',
                'code'       => 'zeit_conflict',
                'needsMerge' => true,
                'zeitRev'    => $currentZeitRev,
            ], 409);
        }

        // ── Datenverlust-Schutz: destruktives Full-Replace abfangen ──
        // save_zeiterfassung ersetzt ALLE Stunden des Users. Ein veralteter/leerer
        // Client-Payload (fehlgeschlagenes Laden, zweites Gerät/Tab) würde sonst die
        // gesamte Zeiterfassung überschreiben. Bei drastischer Schrumpfung ohne
        // ausdrückliche Bestätigung (forceReplace) wird NICHTS verändert.
        $forceReplace = !empty($this->body['forceReplace']);
        $dbCount = (int)(Database::fetchOne($this->db, "SELECT COUNT(*) AS c FROM zeiterfassung WHERE username = ?", [$username])['c'] ?? 0);
        $inCount = count($entries);
        if (!$forceReplace && $dbCount > 0 && $inCount < $dbCount) {
            $deletes = $dbCount - $inCount;
            $drastic = ($inCount === 0 && $dbCount >= 3) || ($deletes >= 5 && $inCount < $dbCount / 2);
            if ($drastic) {
                jsonOut([
                    'error'        => "Speichern abgebrochen: Es würden {$deletes} von {$dbCount} Stundeneinträgen gelöscht. "
                                    . "Vermutlich ist die Erfassung nicht vollständig geladen – es wurde NICHTS verändert.",
                    'needsConfirm' => true,
                ], 409);
            }
        }

        // Zeiterfassung UND Auto-Import atomar in einer Transaktion: Entweder beide
        // Seiten (User-Stunden + Projektbuchung) werden geschrieben oder keine.
        // Verhindert asynchrone Fehlbuchungen bei Abbruch/Timeout des Requests.
        $this->db->beginTransaction();
        try {
            // Identität und Erstellzeitpunkt über den Full-Replace hinweg retten,
            // damit clientUuid und createdAt nicht bei jedem Speichern neu entstehen.
            $prevMeta = [];
            $vorherWerte = []; // entryId => Werte vor dem Speichern (Altbuchungen ohne Spiegel)
            foreach (Database::fetchAll($this->db, "SELECT entryId, clientUuid, createdAt, baustelleId, baustelleName, typ, stunden, datum, stundenKatId FROM zeiterfassung WHERE username = ?", [$username]) as $pm) {
                if ($pm['entryId'] === null) continue;
                $prevMeta[(int)$pm['entryId']] = $pm;
                if ($pm['typ'] === 'arbeit') $vorherWerte[(int)$pm['entryId']] = $pm;
            }
            $now    = date('Y-m-d H:i:s');
            $quelle = $this->requestQuelle();

            // Entfernte Einträge in den Papierkorb (wiederherstellbar, 90 Tage).
            $behaltenIds = [];
            $behaltenUuids = [];
            foreach ($entries as $e) {
                if (!is_array($e)) continue;
                if (isset($e['id']) && $e['id'] !== '') $behaltenIds[(int)$e['id']] = true;
                $u = trim((string)($e['clientUuid'] ?? ''));
                if ($u !== '') $behaltenUuids[$u] = true;
            }
            $papierkorb = 0;
            foreach (Database::fetchAll($this->db, "SELECT * FROM zeiterfassung WHERE username = ?", [$username]) as $alt) {
                $bleibt = ($alt['entryId'] !== null && isset($behaltenIds[(int)$alt['entryId']]))
                    || ((string)$alt['clientUuid'] !== '' && isset($behaltenUuids[(string)$alt['clientUuid']]));
                if (!$bleibt) {
                    $this->papierkorb->inPapierkorb($username, $alt, $username, $now);
                    $papierkorb++;
                }
            }
            if ($papierkorb > 0) $this->papierkorb->papierkorbBereinigen();

            $this->db->prepare("DELETE FROM zeiterfassung WHERE username = ?")->execute([$username]);
            $stmt = $this->db->prepare(
                "INSERT INTO zeiterfassung
                   (username, entryId, datum, typ, baustelleId, stunden, bemerkung, von, bis, pause, stundenKatId,
                    clientUuid, status, errorCode, errorMessage, baustelleName, createdAt, updatedAt, quelle, tagesanteil)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
            );
            $written  = [];
            $moveLogs = [];
            foreach ($entries as $i => $e) {
                $typ        = $e['typ'] ?? '';
                $stundenVal = (float)($e['stunden'] ?? 0);
                $anteil     = $anteile[$i] ?? 1.0;
                // Urlaub/Krank werden serverseitig immer mit Soll/Tag gutgeschrieben (Gleitzeit-neutral), halber Urlaubstag mit halbem Soll
                // Abgeschlossene Jahre: gespeicherte Gutschrift beibehalten (nicht mit neuem Soll neu berechnen).
                if (in_array($typ, Zeitkonto::CREDITED_ABSENCE_TYPEN, true) && empty($e['_gesperrt'])) {
                    $stundenVal = $this->zeitkonto->absenceStundenForDate((string)($e['datum'] ?? ''), $zeitCfg) * $anteil;
                }
                $eid  = isset($e['id']) && $e['id'] !== null ? (int)$e['id'] : 0;
                $prev = $eid > 0 ? ($prevMeta[$eid] ?? null) : null;

                $uuid = trim((string)($e['clientUuid'] ?? ''));
                if ($uuid === '') $uuid = (string)($prev['clientUuid'] ?? '');
                if ($uuid === '') $uuid = ZeitProtokoll::newUuid();

                $bId = isset($e['baustelleId']) && $e['baustelleId'] !== '' && $e['baustelleId'] !== null
                    ? (int)$e['baustelleId'] : null;
                // Projektname denormalisieren: die Zuordnung muss ein Archivieren
                // oder Löschen des Projekts überleben.
                $bName = $bId !== null ? (string)($projektNamen[$bId] ?? ($prev['baustelleName'] ?? '')) : '';

                $stmt->execute([
                    $username,
                    $e['id'] ?? null,
                    $e['datum'] ?? '',
                    $typ,
                    $bId,
                    $stundenVal,
                    $e['bemerkung'] ?? '',
                    $e['von'] ?? '',
                    $e['bis'] ?? '',
                    (float)($e['pause'] ?? 0),
                    (isset($e['stundenKatId']) && $e['stundenKatId'] !== '' && $e['stundenKatId'] !== null) ? (int)$e['stundenKatId'] : null,
                    $uuid,
                    BuchungValidator::STATUS_VALID,
                    '',
                    '',
                    $bName,
                    (string)($prev['createdAt'] ?? $now),
                    $now,
                    $quelle,
                    $anteil,
                ]);

                $written[] = [
                    'clientUuid'  => $uuid,
                    'id'          => $eid ?: null,
                    'typ'         => $typ,
                    'datum'       => $e['datum'] ?? '',
                    'baustelleId' => $bId,
                    'stunden'     => $stundenVal,
                    'tagesanteil' => $anteil,
                ];

                // Projektwechsel für den Audit-Trail vormerken.
                $prevBId = $prev !== null && $prev['baustelleId'] !== null ? (int)$prev['baustelleId'] : null;
                if ($prev !== null && $prevBId !== $bId) {
                    $moveLogs[] = [
                        'entryId' => $eid,
                        'alt'     => ['baustelleId' => $prevBId, 'baustelleName' => (string)($prev['baustelleName'] ?? '')],
                        'neu'     => ['baustelleId' => $bId,      'baustelleName' => $bName],
                        'datum'   => (string)($e['datum'] ?? ''),
                    ];
                }
            }

            // Abgleich mit den Projektbuchungen (in derselben Transaktion).
            $vorherProjektIds = [];
            foreach ($oldRows as $r) {
                if (($r['typ'] ?? '') === 'arbeit' && $r['baustelleId'] !== null) $vorherProjektIds[] = (int)$r['baustelleId'];
            }
            $sync = $this->projektbuchungen->syncProjektbuchungen(
                $username, $kuerzel, $kategorie, $entries, $written, $vorherProjektIds,
                $fullSnapshot, !empty($settings['auto_import_stunden']), $vorherWerte
            );
            $autoImported = $sync['imported'];
            $autoUpdated  = $sync['updated'];
            $autoRemoved  = $sync['removed'];

            // Umbuchungen protokollieren (lückenlose Historie, unabhängig von der
            // Einstellung "erweiterte Zeiterfassung").
            if ($moveLogs) $this->zeitProtokoll->writeMoveLogs($username, $moveLogs, $username, $now);

            // Hat der Auto-Import/Abgleich Baustellen-Daten verändert, die globale
            // Datensatz-Revision erhöhen (Optimistic Locking), damit andere Clients
            // den neuen Stand erkennen. $newDataRev wird dem Client zurückgegeben,
            // sodass sein appDataRev aktuell bleibt (kein Selbst-Konflikt).
            if ($sync['changed']) {
                $newDataRev = \App\DataService::bumpRev($this->db, $username);
            }

            $newZeitRev = ZeitProtokoll::bumpZeitRev($this->db, $username);

            $this->db->commit();
        } catch (\Throwable $ex) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('[bk] save_zeiterfassung fehlgeschlagen: ' . $ex->getMessage());
            jsonOut(['error' => 'Zeiterfassung konnte nicht gespeichert werden.'], 500);
        }

        // Audit-Trail schreiben (nur bei erweiterter Zeiterfassung)
        if ($erweitert) {
            $this->zeitProtokoll->writeAuditLog($username, $oldRows, $entries);
        }

        jsonOut([
            'ok'           => true,
            'autoImported' => $autoImported,
            'autoUpdated'  => $autoUpdated,
            'autoRemoved'  => $autoRemoved,
            // Bewusst NICHT „dataRev“: Clients bis 3.0.15 übernehmen dataRev ungeprüft als
            // Basis für das nächste Projekt-Speichern und würden die gerade serverseitig
            // geänderten Projektbuchungen mit ihrem alten Stand überschreiben. Ohne dataRev
            // bekommen sie einen Konflikt, den das Zusammenführen ohne Verlust löst.
            'projektRev'   => $newDataRev,
            'zeitRev'      => $newZeitRev,
            'entries'      => $written,
        ]);
    }

    /** load_zeiterfassung */
    public function load(): void
    {
        Auth::requireAuth();
        $rows = Database::fetchAll($this->db, "SELECT entryId, datum, typ, baustelleId, stunden, bemerkung, von, bis, pause, stundenKatId, clientUuid, status, errorCode, errorMessage, baustelleName, tagesanteil FROM zeiterfassung WHERE username = ? ORDER BY datum, pk", [$_SESSION['username']]);
        $entries = array_map(fn($r) => [
            'id'          => $r['entryId'] !== null ? (int)$r['entryId'] : null,
            'datum'       => $r['datum'],
            'typ'         => $r['typ'],
            'baustelleId' => $r['baustelleId'] !== null ? (int)$r['baustelleId'] : null,
            'stunden'     => (float)$r['stunden'],
            'bemerkung'   => $r['bemerkung'],
            'von'         => $r['von'] ?? '',
            'bis'         => $r['bis'] ?? '',
            'pause'       => (float)($r['pause'] ?? 0),
            'stundenKatId'=> $r['stundenKatId'] !== null ? (int)$r['stundenKatId'] : null,
            'clientUuid'  => (string)($r['clientUuid'] ?? ''),
            'status'      => (string)($r['status'] ?? BuchungValidator::STATUS_VALID),
            'errorCode'   => (string)($r['errorCode'] ?? ''),
            'errorMessage'=> (string)($r['errorMessage'] ?? ''),
            'baustelleName'=> (string)($r['baustelleName'] ?? ''),
            'tagesanteil' => Sollzeit::tagesanteil($r),
        ], $rows);
        jsonOut(['ok' => true, 'entries' => $entries, 'zeitRev' => $this->zeitProtokoll->currentZeitRev($_SESSION['username'])]);
    }

    /** load_all_zeiterfassung */
    public function loadAll(): void
    {
        Auth::requireAuth();
        // F-B2-2 (AP-20261119-sammel-aenderungen B2d, L8): Nutzer ohne
        // canSeeAllStunden/canSeeStundenauswertung sehen fremde Buchungen nur
        // reduziert (Felder unverändert, nur Teilmenge – E-088).
        $ownUsername = (string)($_SESSION['username'] ?? '');
        $vollzugriff = Auth::canDo($this->db, 'canSeeAllStunden') || Auth::canDo($this->db, 'canSeeStundenauswertung');
        $rows = $this->db->query("SELECT username, entryId, datum, typ, baustelleId, stunden, bemerkung, von, bis, pause, stundenKatId, clientUuid, status, errorCode, errorMessage, baustelleName, tagesanteil FROM zeiterfassung ORDER BY username, datum, pk")->fetchAll();
        $data = [];
        foreach ($rows as $r) {
            $u = $r['username'];
            if (!isset($data[$u])) $data[$u] = ['entries' => [], 'nextId' => 1];
            $entry = [
                'id'          => $r['entryId'] !== null ? (int)$r['entryId'] : null,
                'datum'       => $r['datum'],
                'typ'         => $r['typ'],
                'baustelleId' => $r['baustelleId'] !== null ? (int)$r['baustelleId'] : null,
                'stunden'     => (float)$r['stunden'],
                'bemerkung'   => $r['bemerkung'],
                'von'         => $r['von'] ?? '',
                'bis'         => $r['bis'] ?? '',
                'pause'       => (float)($r['pause'] ?? 0),
                'stundenKatId'=> $r['stundenKatId'] !== null ? (int)$r['stundenKatId'] : null,
                'clientUuid'  => (string)($r['clientUuid'] ?? ''),
                'status'      => (string)($r['status'] ?? BuchungValidator::STATUS_VALID),
                'errorCode'   => (string)($r['errorCode'] ?? ''),
                'errorMessage'=> (string)($r['errorMessage'] ?? ''),
                'baustelleName'=> (string)($r['baustelleName'] ?? ''),
                'tagesanteil' => Sollzeit::tagesanteil($r),
            ];
            if (!$vollzugriff && $u !== $ownUsername) {
                // Fremde Buchung ohne Zusatzrecht: nur das, was die Wochenplanung
                // zur Zuordnung braucht (Feldnamen unverändert, Rest entfällt).
                $entry = [
                    'id'          => $entry['id'],
                    'datum'       => $entry['datum'],
                    'typ'         => $entry['typ'],
                    'baustelleId' => $entry['baustelleId'],
                    'stunden'     => $entry['stunden'],
                    'tagesanteil' => $entry['tagesanteil'],
                ];
            }
            $data[$u]['entries'][] = $entry;
            if (($entry['id'] ?? null) !== null && $entry['id'] >= $data[$u]['nextId']) {
                $data[$u]['nextId'] = $entry['id'] + 1;
            }
        }
        jsonOut(['ok' => true, 'data' => $data]);
    }

    /**
     * get_zeiterfassung_historie – Audit-Trail eines Benutzers bzw. eines Eintrags.
     * Eigene Historie ist immer einsehbar; fremde nur mit Auswertungs-Recht.
     * Optional: ?entryId=… schränkt auf einen Eintrag ein.
     */
    public function getHistorie(): void
    {
        Auth::requireAuth();
        $target = trim((string)($_GET['username'] ?? ($_SESSION['username'] ?? '')));
        if (strcasecmp($target, (string)($_SESSION['username'] ?? '')) !== 0
            && !Auth::canDo($this->db, 'canSeeStundenauswertung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }

        $entryId = isset($_GET['entryId']) ? (int)$_GET['entryId'] : 0;
        $sql = "SELECT entryId, aktion, alteWerte, neueWerte, geaendertVon, geaendertAm
                  FROM zeiterfassung_log WHERE username = ?";
        $par = [$target];
        if ($entryId > 0) { $sql .= " AND entryId = ?"; $par[] = $entryId; }
        $sql .= " ORDER BY geaendertAm DESC, id DESC LIMIT 500";

        $eintraege = [];
        foreach (Database::fetchAll($this->db, $sql, $par) as $r) {
            $alt = json_decode((string)($r['alteWerte'] ?? ''), true);
            $neu = json_decode((string)($r['neueWerte'] ?? ''), true);
            $eintraege[] = [
                'entryId'      => $r['entryId'] !== null ? (int)$r['entryId'] : null,
                'aktion'       => (string)$r['aktion'],
                'alt'          => is_array($alt) ? $alt : null,
                'neu'          => is_array($neu) ? $neu : null,
                'geaendertVon' => (string)$r['geaendertVon'],
                'geaendertAm'  => (string)$r['geaendertAm'],
            ];
        }

        jsonOut(['ok' => true, 'username' => $target, 'historie' => $eintraege]);
    }

    /** admin_edit_zeiterfassung – Admin bearbeitet einen Eintrag eines Users */
    public function adminEditEntry(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canSeeStundenauswertung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }
        Auth::requirePost();
        $target  = trim($this->body['username'] ?? '');
        $entryId = (int)($this->body['entryId'] ?? 0);
        if (!$target || !$entryId) jsonOut(['error' => 'Ungültige Parameter.'], 400);

        $old = Database::fetchOne($this->db, "SELECT datum, typ, stunden, baustelleId, baustelleName, bemerkung, von, bis, pause, tagesanteil FROM zeiterfassung WHERE username = ? AND entryId = ?", [$target, $entryId]);
        if (!$old) jsonOut(['error' => 'Eintrag nicht gefunden.'], 404);

        // Nicht gesendete Felder behalten ihren Wert (die mobile Bearbeitung sendet z.B.
        // weder Projekt noch Uhrzeiten – diese dürfen dabei nicht verloren gehen).
        $feld = fn(string $key, mixed $alt): mixed => array_key_exists($key, $this->body) ? $this->body[$key] : $alt;
        $datum   = trim((string)$feld('datum', $old['datum']));
        $typ     = trim((string)$feld('typ', $old['typ']));
        $stunden = (float)$feld('stunden', $old['stunden']);
        $bIdRaw  = $feld('baustelleId', $old['baustelleId']);
        $baustelleId = ($bIdRaw === null || $bIdRaw === '') ? null : (int)$bIdRaw;
        $bemerkung = trim((string)$feld('bemerkung', $old['bemerkung']));
        $von     = trim((string)$feld('von', $old['von']));
        $bis     = trim((string)$feld('bis', $old['bis']));
        $pause   = (float)$feld('pause', $old['pause']);
        $anteil  = Sollzeit::tagesanteil(['typ' => $typ, 'tagesanteil' => $feld('tagesanteil', $old['tagesanteil'])]);

        $abschluss = $this->jahresabschluss->abschlussJahr();
        if (Jahresabschluss::imAbgeschlossenenJahr((string)$old['datum'], $abschluss) || Jahresabschluss::imAbgeschlossenenJahr($datum, $abschluss)) {
            $this->jahresabschluss->abschlussFehler($abschluss);
        }

        // Urlaub/Krank serverseitig immer mit Soll/Tag gutschreiben (Gleitzeit-neutral), halber Urlaubstag mit halbem Soll
        $zeitCfg = $this->zeitkonto->loadUserZeitConfig($target);
        if (in_array($typ, Zeitkonto::CREDITED_ABSENCE_TYPEN, true)) {
            $stunden = $this->zeitkonto->absenceStundenForDate($datum, $zeitCfg) * $anteil;
        }
        // Urlaubslimit prüfen (dieser Eintrag ausgenommen)
        if ($typ === 'urlaub') {
            $year  = substr($datum, 0, 4);
            $limit = $this->zeitkonto->urlaubLimitForYear($zeitCfg['urlaubProJahr'], $year);
            if ($this->zeitkonto->urlaubTageImJahr($target, $year, $entryId) + $anteil > $limit) {
                jsonOut(['error' => "Urlaubslimit für {$year} erreicht (" . Zeitkonto::tageText($limit) . " Tage). Buchung nicht möglich."], 400);
            }
        }

        $settings = Auth::loadSettings($this->db);
        $now = date('Y-m-d H:i:s');

        // Projektname denormalisieren, damit die Zuordnung ein Archivieren überlebt.
        $neuName = '';
        if ($baustelleId !== null) {
            $bn = Database::fetchOne($this->db, "SELECT name FROM baustellen WHERE id = ?", [$baustelleId]);
            $neuName = (string)($bn['name'] ?? '');
        }
        $altBId = $old['baustelleId'] !== null ? (int)$old['baustelleId'] : null;

        $dataRev = null;
        $this->db->beginTransaction();
        try {
            // Audit-Trail: alten Wert protokollieren
            if (!empty($settings['erweiterte_zeiterfassung'])) {
                $logStmt = $this->db->prepare("INSERT INTO zeiterfassung_log (username, entryId, aktion, alteWerte, neueWerte, geaendertVon, geaendertAm) VALUES (?,?,?,?,?,?,?)");
                $logStmt->execute([
                    $target, $entryId, 'edit',
                    json_encode($old, JSON_UNESCAPED_UNICODE),
                    json_encode(['datum'=>$datum,'typ'=>$typ,'stunden'=>$stunden,'bemerkung'=>$bemerkung,'von'=>$von,'bis'=>$bis,'pause'=>$pause,'tagesanteil'=>$anteil], JSON_UNESCAPED_UNICODE),
                    $_SESSION['username'],
                    $now,
                ]);
            }

            // Umbuchung immer protokollieren – unabhängig von "erweiterte Zeiterfassung".
            if ($altBId !== $baustelleId) {
                $this->zeitProtokoll->writeMoveLogs($target, [[
                    'entryId' => $entryId,
                    'alt'     => ['baustelleId' => $altBId,      'baustelleName' => (string)($old['baustelleName'] ?? '')],
                    'neu'     => ['baustelleId' => $baustelleId, 'baustelleName' => $neuName],
                    'datum'   => $datum,
                ]], (string)($_SESSION['username'] ?? ''), $now);
            }

            $vorherKat = Database::fetchOne($this->db, "SELECT stundenKatId FROM zeiterfassung WHERE username = ? AND entryId = ?", [$target, $entryId]);
            $stmt = $this->db->prepare("UPDATE zeiterfassung SET datum = ?, typ = ?, stunden = ?, baustelleId = ?, baustelleName = ?, bemerkung = ?, von = ?, bis = ?, pause = ?, tagesanteil = ?, updatedAt = ? WHERE username = ? AND entryId = ?");
            $stmt->execute([$datum, $typ, $stunden, $baustelleId, $neuName, $bemerkung, $von, $bis, $pause, $anteil, $now, $target, $entryId]);

            $vorherWerte = [$entryId => $old + ['stundenKatId' => $vorherKat['stundenKatId'] ?? null]];
            if ($this->projektbuchungen->syncNachAdminAenderung($target, $altBId !== null ? [$altBId] : [], $vorherWerte)['changed']) {
                $dataRev = \App\DataService::bumpRev($this->db, (string)($_SESSION['username'] ?? ''));
            }
            ZeitProtokoll::bumpZeitRev($this->db, $target);
            $this->db->commit();
        } catch (\Throwable $ex) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('[bk] admin_edit_zeiterfassung fehlgeschlagen: ' . $ex->getMessage());
            jsonOut(['error' => 'Eintrag konnte nicht gespeichert werden.'], 500);
        }
        jsonOut(['ok' => true, 'stunden' => $stunden, 'dataRev' => $dataRev]);
    }

    /** admin_add_zeiterfassung – Admin fügt einen oder mehrere Einträge für einen User nach.
     *  Optional: datumBis → erzeugt einen Eintrag pro Werktag im Zeitraum datum..datumBis. */
    public function adminAddEntry(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canSeeStundenauswertung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }
        Auth::requirePost();
        $target      = trim($this->body['username'] ?? '');
        $datum       = trim($this->body['datum']    ?? '');
        $datumBis    = trim($this->body['datumBis'] ?? '');
        $typ         = trim($this->body['typ']      ?? 'arbeit');
        $stunden     = (float)($this->body['stunden'] ?? 0);
        $baustelleId = isset($this->body['baustelleId']) && $this->body['baustelleId'] !== '' ? (int)$this->body['baustelleId'] : null;
        $bemerkung   = trim($this->body['bemerkung'] ?? '');
        $von         = trim($this->body['von']  ?? '');
        $bis         = trim($this->body['bis']  ?? '');
        $pause       = (float)($this->body['pause'] ?? 0);
        $anteil      = Sollzeit::tagesanteil(['typ' => $typ, 'tagesanteil' => $this->body['tagesanteil'] ?? 1]);

        if (!$target || !$datum) jsonOut(['error' => 'Ungültige Parameter.'], 400);

        // Arbeitszeit-Konfiguration laden (Soll/Tag, Arbeitstage, Urlaubslimit)
        $zeitCfg = $this->zeitkonto->loadUserZeitConfig($target);
        $settings = Auth::loadSettings($this->db);

        // Datumsbereich aufbauen: bei Zeitraum nur echte Soll-Tage ohne Feiertag.
        $dates = [];
        if ($datumBis && $datumBis > $datum) {
            $start    = new \DateTimeImmutable($datum);
            $end      = new \DateTimeImmutable($datumBis);
            $end      = $end->modify('+1 day');
            $interval = new \DateInterval('P1D');
            $period   = new \DatePeriod($start, $interval, $end);
            $customFeiertage = Feiertage::customAusEinstellungen($settings);
            $feiertageByYear = [];
            foreach ($period as $d) {
                $key = $d->format('Y-m-d');
                $year = (int)$d->format('Y');
                if (!isset($feiertageByYear[$year])) {
                    $feiertageByYear[$year] = Feiertage::fuerJahr($year, $customFeiertage);
                }
                if (Sollzeit::tagesSoll($zeitCfg, $key) > 0.0 && !isset($feiertageByYear[$year][$key])) {
                    $dates[] = $key;
                }
            }
        } else {
            $dates[] = $datum;
        }

        if (empty($dates)) jsonOut(['error' => 'Keine Arbeitstage im gewählten Zeitraum.'], 400);

        $abschluss = $this->jahresabschluss->abschlussJahr($settings);
        foreach ($dates as $d) {
            if (Jahresabschluss::imAbgeschlossenenJahr($d, $abschluss)) $this->jahresabschluss->abschlussFehler($abschluss);
        }

        // Urlaubslimit prüfen (bestehende + neue Tage pro Jahr)
        if ($typ === 'urlaub') {
            $newByYear = [];
            foreach ($dates as $d) { $y = substr($d, 0, 4); $newByYear[$y] = ($newByYear[$y] ?? 0) + $anteil; }
            foreach ($newByYear as $y => $cnt) {
                $limit    = $this->zeitkonto->urlaubLimitForYear($zeitCfg['urlaubProJahr'], (string)$y);
                if ($this->zeitkonto->urlaubTageImJahr($target, (string)$y) + $cnt > $limit) {
                    jsonOut(['error' => "Urlaubslimit für {$y} erreicht (" . Zeitkonto::tageText($limit) . " Tage). Buchung nicht möglich."], 400);
                }
            }
        }

        // Nächste freie entryId für diesen User ermitteln
        $row    = Database::fetchOne($this->db, "SELECT COALESCE(MAX(entryId),0) AS m FROM zeiterfassung WHERE username = ?", [$target]);
        $nextId = (int)($row['m'] ?? 0) + 1;

        $stmt         = $this->db->prepare("INSERT INTO zeiterfassung (username, entryId, datum, typ, baustelleId, baustelleName, stunden, bemerkung, von, bis, pause, clientUuid, status, createdAt, updatedAt, quelle, tagesanteil) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'admin',?)");
        $auditEnabled = !empty($settings['erweiterte_zeiterfassung']);
        $auditStmt    = $auditEnabled
            ? $this->db->prepare("INSERT INTO zeiterfassung_log (username, entryId, aktion, alteWerte, neueWerte, geaendertVon, geaendertAm) VALUES (?,?,?,?,?,?,?)")
            : null;

        $nowTs   = date('Y-m-d H:i:s');
        // Gutschrift-Typen: Urlaub/Krank + eigene "Ist = Soll"-Arbeitstypen (Soll/Tag als Ist).
        $creditedTypen = Zeitkonto::CREDITED_ABSENCE_TYPEN;
        foreach (($settings['ze_custom_typen'] ?? []) as $ct) {
            if (is_array($ct) && !empty($ct['value']) && ($ct['isArbeit'] ?? true) !== false && ($ct['istGleichSoll'] ?? false) === true) {
                $creditedTypen[] = $ct['value'];
            }
        }
        $bName   = '';
        if ($baustelleId !== null) {
            $bn    = Database::fetchOne($this->db, "SELECT name FROM baustellen WHERE id = ?", [$baustelleId]);
            $bName = (string)($bn['name'] ?? '');
        }

        $inserted = [];
        $dataRev  = null;
        $this->db->beginTransaction();
        try {
            foreach ($dates as $d) {
                // Urlaub/Krank + "Ist = Soll"-Typen pro Tag mit Soll/Tag gutschreiben (Gleitzeit-neutral)
                $stundenForDate = in_array($typ, $creditedTypen, true)
                    ? $this->zeitkonto->absenceStundenForDate($d, $zeitCfg) * $anteil
                    : $stunden;
                $stmt->execute([
                    $target, $nextId, $d, $typ, $baustelleId, $bName, $stundenForDate, $bemerkung, $von, $bis, $pause,
                    ZeitProtokoll::newUuid(), BuchungValidator::STATUS_VALID, $nowTs, $nowTs, $anteil,
                ]);
                if ($auditStmt) {
                    $auditStmt->execute([
                        $target, $nextId, 'add', '',
                        json_encode(['datum'=>$d,'typ'=>$typ,'stunden'=>$stundenForDate,'bemerkung'=>$bemerkung,'von'=>$von,'bis'=>$bis,'pause'=>$pause,'tagesanteil'=>$anteil], JSON_UNESCAPED_UNICODE),
                        $_SESSION['username'],
                        $nowTs,
                    ]);
                }
                $inserted[] = ['entryId' => $nextId, 'datum' => $d, 'stunden' => $stundenForDate, 'tagesanteil' => $anteil];
                $nextId++;
            }

            if ($this->projektbuchungen->syncNachAdminAenderung($target, [])['changed']) {
                $dataRev = \App\DataService::bumpRev($this->db, (string)($_SESSION['username'] ?? ''));
            }
            ZeitProtokoll::bumpZeitRev($this->db, $target);
            $this->db->commit();
        } catch (\Throwable $ex) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('[bk] admin_add_zeiterfassung fehlgeschlagen: ' . $ex->getMessage());
            jsonOut(['error' => 'Einträge konnten nicht gespeichert werden.'], 500);
        }
        jsonOut(['ok' => true, 'inserted' => $inserted, 'dataRev' => $dataRev]);
    }

    /** admin_delete_zeiterfassung – Admin löscht einen Eintrag eines Users */
    public function adminDeleteEntry(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canSeeStundenauswertung')) {
            jsonOut(['error' => 'Keine Berechtigung.'], 403);
        }
        Auth::requirePost();
        $target  = trim($this->body['username'] ?? '');
        $entryId = (int)($this->body['entryId'] ?? 0);
        if (!$target || !$entryId) jsonOut(['error' => 'Ungültige Parameter.'], 400);

        $old = Database::fetchOne($this->db, "SELECT datum, typ, stunden, baustelleId, bemerkung, von, bis, pause FROM zeiterfassung WHERE username = ? AND entryId = ?", [$target, $entryId]);
        if (!$old) jsonOut(['error' => 'Eintrag nicht gefunden.'], 404);

        $settings = Auth::loadSettings($this->db);
        $abschluss = $this->jahresabschluss->abschlussJahr($settings);
        if (Jahresabschluss::imAbgeschlossenenJahr((string)$old['datum'], $abschluss)) $this->jahresabschluss->abschlussFehler($abschluss);
        $sync     = ['removed' => 0];
        $dataRev  = null;
        $this->db->beginTransaction();
        try {
            if (!empty($settings['erweiterte_zeiterfassung'])) {
                $logStmt = $this->db->prepare("INSERT INTO zeiterfassung_log (username, entryId, aktion, alteWerte, neueWerte, geaendertVon, geaendertAm) VALUES (?,?,?,?,?,?,?)");
                $logStmt->execute([$target, $entryId, 'delete', json_encode($old, JSON_UNESCAPED_UNICODE), '', $_SESSION['username'], date('Y-m-d H:i:s')]);
            }

            foreach (Database::fetchAll($this->db, "SELECT * FROM zeiterfassung WHERE username = ? AND entryId = ?", [$target, $entryId]) as $voll) {
                $this->papierkorb->inPapierkorb($target, $voll, (string)($_SESSION['username'] ?? ''), date('Y-m-d H:i:s'));
            }
            $this->papierkorb->papierkorbBereinigen();
            $this->db->prepare("DELETE FROM zeiterfassung WHERE username = ? AND entryId = ?")->execute([$target, $entryId]);

            // Abgleich: zugehörige Auto-Import-Buchung entfernen – auch wenn es der letzte
            // Eintrag des Benutzers auf diesem Projekt war.
            $sync = $this->projektbuchungen->syncNachAdminAenderung($target, $old['baustelleId'] !== null ? [(int)$old['baustelleId']] : []);
            if ($sync['changed']) {
                $dataRev = \App\DataService::bumpRev($this->db, (string)($_SESSION['username'] ?? ''));
            }
            ZeitProtokoll::bumpZeitRev($this->db, $target);
            $this->db->commit();
        } catch (\Throwable $ex) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('[bk] admin_delete_zeiterfassung fehlgeschlagen: ' . $ex->getMessage());
            jsonOut(['error' => 'Eintrag konnte nicht gelöscht werden.'], 500);
        }

        jsonOut(['ok' => true, 'autoRemoved' => $sync['removed'], 'dataRev' => $dataRev]);
    }

    /**
     * auto_import_stunden – „Jetzt importieren“: bucht die Stunden aller Benutzer mit
     * Kürzel nach denselben Regeln wie save_zeiterfassung ins Projekt (exakte Verknüpfung,
     * Sperrliste, archivierte Projekte, Handänderungen bleiben). Entfernt nichts.
     */
    public function autoImport(): void
    {
        // Wirkt auf die Projektbuchungen aller Mitarbeiter – wie der Knopf in
        // „Allgemein“ nur für Administratoren.
        Auth::requireRole('admin');
        Auth::requirePost();
        $settings = Auth::loadSettings($this->db);
        if (empty($settings['auto_import_stunden'])) jsonOut(['error' => 'Auto-Import ist deaktiviert.'], 400);

        $users = $this->db->query("SELECT username, kuerzel, stundenKategorie FROM users WHERE kuerzel != ''")->fetchAll();
        $imported = 0;
        $changed  = false;
        $dataRev  = null;
        $this->db->beginTransaction();
        try {
            foreach ($users as $u) {
                $username = (string)$u['username'];
                $rows = $this->projektbuchungen->resetBuchungsStatus($username);
                $sync = $this->projektbuchungen->syncProjektbuchungen(
                    $username, (string)$u['kuerzel'], (string)($u['stundenKategorie'] ?? ''),
                    $rows, $rows, [], false, true
                );
                $imported += $sync['imported'];
                $changed = $changed || $sync['changed'];
            }
            if ($changed) $dataRev = \App\DataService::bumpRev($this->db, (string)($_SESSION['username'] ?? ''));
            $this->db->commit();
        } catch (\Throwable $ex) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('[bk] auto_import_stunden fehlgeschlagen: ' . $ex->getMessage());
            jsonOut(['error' => 'Import fehlgeschlagen.'], 500);
        }
        jsonOut(['ok' => true, 'imported' => $imported, 'dataRev' => $dataRev]);
    }

    /** get_jahreswechsel_data – Daten für den Jahreswechsel-Assistenten */
    public function getJahreswechselData(): void
    {
        Auth::requireRole('admin', 'master');
        $year = (int)($_GET['year'] ?? (int)date('Y'));

        $settings      = Auth::loadSettings($this->db);
        $gleitzeitAktiv = ($settings['gleitzeit_enabled'] ?? null) !== false;
        $customFeiertage = Feiertage::customAusEinstellungen($settings);

        $rows = $this->db->query(
            "SELECT username, role, sollstundenTag, sollTageWoche, arbeitstage, sollzeitJeWochentag, sollstundenMo, sollstundenDi, sollstundenMi, sollstundenDo, sollstundenFr, sollstundenSa, sollstundenSo, urlaubstageProJahr
               FROM users
              WHERE LOWER(username) != 'systemadmin'
              ORDER BY LOWER(username)"
        )->fetchAll();

        // Bereits gebuchte Überträge am 01.01. des Ziel-Jahres – schützt vor doppeltem Übertrag.
        $uebertraege = [];
        if ($gleitzeitAktiv) {
            $stmt = $this->db->prepare('SELECT username, SUM(betrag) AS summe, COUNT(*) AS anzahl FROM gleitzeitkonto_buchungen WHERE datum = ? GROUP BY username');
            $stmt->execute([sprintf('%04d-01-01', $year + 1)]);
            foreach ($stmt->fetchAll() as $u) {
                $uebertraege[(string)$u['username']] = ['summe' => round((float)$u['summe'], 2), 'anzahl' => (int)$u['anzahl']];
            }
        }

        $users = [];
        foreach ($rows as $r) {
            $uProJahr  = json_decode($r['urlaubstageProJahr'] ?? '{}', true) ?? [];
            $gleitzeitSaldo = null;
            if ($gleitzeitAktiv) {
                $gleitzeitSaldo = Gleitzeit::saldo($this->db, (string)$r['username'], $r, $year, $settings);
            }

            $users[] = [
                'username'          => $r['username'],
                'role'              => $r['role'],
                'urlaubstageProJahr' => $uProJahr,
                'gleitzeitSaldo'    => $gleitzeitSaldo,
                'gleitzeitUebertrag' => $uebertraege[(string)$r['username']] ?? null,
            ];
        }

        jsonOut([
            'ok'              => true,
            'users'           => $users,
            'customFeiertage' => $customFeiertage,
            'gleitzeitAktiv'  => $gleitzeitAktiv,
        ]);
    }
}
