<?php
namespace App\Handlers;

use App\Auth;
use App\Database;
use App\Database\Dialect;
use App\Services\AuditService;
use App\Services\RechnungsModus;

class CrudActions
{
    public function __construct(private \PDO $db, private array $body) {}

    // ══════════════════════════════════════════════════════════
    // KUNDEN
    // ══════════════════════════════════════════════════════════

    public function loadKunden(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canReadKunden')) jsonOut(['error' => 'Keine Berechtigung.'], 403);
        $this->ensureKundennummernAutofill();
        $rows = $this->db->query("SELECT * FROM kunden ORDER BY id")->fetchAll();
        $kunden = array_map(fn($r) => [
            'id' => (int)$r['id'], 'firma' => $r['firma'], 'anrede' => $r['anrede'],
            'vorname' => $r['vorname'], 'nachname' => $r['nachname'],
            'strasse' => $r['strasse'], 'plz' => $r['plz'], 'ort' => $r['ort'],
            'telefon' => $r['telefon'], 'mobil' => $r['mobil'], 'email' => $r['email'],
            'notizen' => $r['notizen'], 'erstellt' => $r['erstellt'], 'geaendert' => $r['geaendert'],
            'kundennummer' => $r['kundennummer'] ?? '',
            'land' => $r['land'] ?? 'DE', 'ustId' => $r['ustId'] ?? '', 'leitwegId' => $r['leitwegId'] ?? '',
        ], $rows);
        jsonOut(['ok' => true, 'kunden' => $kunden]);
    }

    /**
     * Nur Namen/Kundennummer der Kunden, denen eine für den User sichtbare Baustelle zugeordnet ist –
     * ohne canReadKunden (keine Kontaktdaten). Damit gruppieren und durchsuchen auch normale User
     * ihre Baustellen nach Kunde (Projektliste, Stundenerfassung).
     */
    public function loadKundenNamen(): void
    {
        Auth::requireAuth();
        $vis = Auth::getEffectiveVisibility($this->db);
        $sql = "SELECT DISTINCT k.id, k.firma, k.vorname, k.nachname, k.kundennummer
                FROM kunden k JOIN baustellen b ON b.kundeId = k.id WHERE b.archiviert = 0";
        $params = [];
        if (is_array($vis)) {
            if ($vis === []) jsonOut(['ok' => true, 'kunden' => []]);
            $sql .= ' AND b.id IN (' . implode(',', array_fill(0, count($vis), '?')) . ')';
            $params = array_map('intval', $vis);
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY k.id');
        $stmt->execute($params);
        $kunden = array_map(fn($r) => [
            'id' => (int)$r['id'], 'firma' => (string)$r['firma'], 'vorname' => (string)$r['vorname'],
            'nachname' => (string)$r['nachname'], 'kundennummer' => (string)($r['kundennummer'] ?? ''),
        ], $stmt->fetchAll());
        jsonOut(['ok' => true, 'kunden' => $kunden]);
    }

    public function saveKunde(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canWriteKunden')) jsonOut(['error' => 'Keine Berechtigung.'], 403);
        Auth::requirePost();

        $kunde = $this->body;
        if (empty(trim($kunde['nachname'] ?? '')) && empty(trim($kunde['firma'] ?? ''))) {
            jsonOut(['error' => 'Firma oder Nachname ist erforderlich.'], 400);
        }

        $allowed = ['firma','anrede','vorname','nachname','strasse','plz','ort','telefon','mobil','email','notizen','kundennummer'];
        $clean = [];
        foreach ($allowed as $f) $clean[$f] = trim($kunde[$f] ?? '');
        $clean['geaendert'] = date('Y-m-d H:i');

        // Felder für Lexware Office (AP-20261126, B2): nur übernehmen, wenn gesendet –
        // alte Clients kennen sie nicht und dürfen sie beim Speichern nicht leeren (E-088).
        $zusatz = [];
        if (array_key_exists('land', $kunde)) {
            $land = strtoupper(trim((string)$kunde['land']));
            if ($land === '') $land = 'DE';
            if (!preg_match('/^[A-Z]{2}$/', $land)) jsonOut(['error' => 'Land bitte als zweistelligen Ländercode angeben (z. B. DE, AT).'], 400);
            $zusatz['land'] = $land;
        }
        if (array_key_exists('ustId', $kunde)) {
            $zusatz['ustId'] = strtoupper((string)preg_replace('/\s+/', '', (string)$kunde['ustId']));
            if (strlen($zusatz['ustId']) > 20) jsonOut(['error' => 'USt-IdNr. ist zu lang.'], 400);
        }
        if (array_key_exists('leitwegId', $kunde)) {
            $zusatz['leitwegId'] = trim((string)$kunde['leitwegId']);
            if (strlen($zusatz['leitwegId']) > 50) jsonOut(['error' => 'Leitweg-ID ist zu lang.'], 400);
        }

        $settings = Auth::loadSettings($this->db);
        $kundennummerAuto = (bool)($settings['kundennummer_auto'] ?? true);
        $kundennummerLen = max(1, min(12, (int)($settings['kundennummer_stellen'] ?? 6)));
        if (!$kundennummerAuto && $clean['kundennummer'] === '') {
            jsonOut(['error' => 'Kundennummer ist erforderlich (Auto-Vergabe ist deaktiviert).'], 400);
        }

        $existingId = (int)($kunde['id'] ?? 0);
        if ($existingId > 0) {
            $existing = Database::fetchOne($this->db, "SELECT erstellt, kundennummer FROM kunden WHERE id = ?", [$existingId]);
            if (!$existing) jsonOut(['error' => 'Kunde nicht gefunden.'], 404);
            $clean['erstellt'] = $existing['erstellt'];
            $clean['id'] = $existingId;

            if ($kundennummerAuto) {
                if (trim((string)($existing['kundennummer'] ?? '')) === '') {
                    $clean['kundennummer'] = $this->nextFormattedNumber('kunden', 'kundennummer', $kundennummerLen);
                } else {
                    $clean['kundennummer'] = trim((string)$existing['kundennummer']);
                }
            } elseif ($clean['kundennummer'] === '') {
                $clean['kundennummer'] = trim((string)($existing['kundennummer'] ?? ''));
            }

            $this->db->prepare(
                "UPDATE kunden SET firma=?, anrede=?, vorname=?, nachname=?, strasse=?, plz=?, ort=?, telefon=?, mobil=?, email=?, notizen=?, geaendert=?, kundennummer=? WHERE id=?"
            )->execute([$clean['firma'], $clean['anrede'], $clean['vorname'], $clean['nachname'],
                        $clean['strasse'], $clean['plz'], $clean['ort'], $clean['telefon'],
                        $clean['mobil'], $clean['email'], $clean['notizen'], $clean['geaendert'], $clean['kundennummer'], $existingId]);
        } else {
            $clean['erstellt'] = date('Y-m-d H:i');
            // M7 (v1.8.0): Race-Condition-Schutz für Auto-Kundennummer.
            // Vergabe + INSERT laufen in einer SQLite IMMEDIATE-Transaktion;
            // bei UNIQUE-Konflikt (theoretisch) bis zu 3x neu versuchen.
            $needsAuto = ($kundennummerAuto || $clean['kundennummer'] === '');
            $insertSql = "INSERT INTO kunden (firma, anrede, vorname, nachname, strasse, plz, ort, telefon, mobil, email, notizen, erstellt, geaendert, kundennummer) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
            $tries = 0;
            while (true) {
                $tries++;
                try {
                    Dialect::for($this->db)->beginExclusive($this->db, 'kunden_nummer');
                    if ($needsAuto) {
                        $clean['kundennummer'] = $this->nextFormattedNumber('kunden', 'kundennummer', $kundennummerLen);
                    }
                    $this->db->prepare($insertSql)->execute([
                        $clean['firma'], $clean['anrede'], $clean['vorname'], $clean['nachname'],
                        $clean['strasse'], $clean['plz'], $clean['ort'], $clean['telefon'],
                        $clean['mobil'], $clean['email'], $clean['notizen'],
                        $clean['erstellt'], $clean['geaendert'], $clean['kundennummer']
                    ]);
                    $clean['id'] = (int)$this->db->lastInsertId();
                    $this->db->exec("COMMIT");
                    break;
                } catch (\Throwable $e) {
                    try {
                        $this->db->exec("ROLLBACK");
                    } catch (\PDOException) {
                    }
                    if ($tries >= 3) throw $e;
                    usleep(50_000); // 50ms backoff
                }
            }
        }

        if ($zusatz) {
            $set = implode(', ', array_map(fn($k) => "{$k} = ?", array_keys($zusatz)));
            $this->db->prepare("UPDATE kunden SET {$set} WHERE id = ?")->execute([...array_values($zusatz), $clean['id']]);
        }
        $clean += $zusatz;

        AuditService::log($existingId > 0 ? 'kunde_update' : 'kunde_create', 'ID=' . $clean['id'] . ', ' . trim(($clean['firma'] ?: '') . ' ' . $clean['vorname'] . ' ' . $clean['nachname']));

        // Kompatibilität: "data" mit allen Kunden zurückgeben
        $allKunden = $this->db->query("SELECT * FROM kunden ORDER BY id")->fetchAll();
        $kundenData = ['nextKundeId' => ((int)$this->db->query("SELECT COALESCE(MAX(id),0)+1 FROM kunden")->fetchColumn()), 'kunden' => $allKunden];
        jsonOut(['ok' => true, 'kunde' => $clean, 'data' => $kundenData]);
    }

    public function deleteKunde(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canWriteKunden')) jsonOut(['error' => 'Keine Berechtigung.'], 403);
        Auth::requirePost();
        $delId = (int)($this->body['id'] ?? 0);
        if ($delId <= 0) jsonOut(['error' => 'Ungültige ID.'], 400);
        $cnt = $this->db->prepare("DELETE FROM kunden WHERE id = ?");
        $cnt->execute([$delId]);
        if ($cnt->rowCount() === 0) jsonOut(['error' => 'Kunde nicht gefunden.'], 404);
        $this->db->prepare("DELETE FROM lexoffice_verknuepfung WHERE objektTyp = 'kunde' AND objektId = ?")->execute([(string)$delId]);
        AuditService::log('kunde_delete', 'ID=' . $delId);
        jsonOut(['ok' => true]);
    }

    /** DSGVO Art. 20 – Kundendaten als JSON exportieren (Datenportabilität) */
    public function exportKunde(): void
    {
        Auth::requireAuth();
        if (!Auth::canDo($this->db, 'canWriteKunden')) jsonOut(['error' => 'Keine Berechtigung.'], 403);
        $id = (int)($this->body['id'] ?? $_GET['id'] ?? 0);
        if ($id <= 0) jsonOut(['error' => 'Ungültige ID.'], 400);

        $kunde = Database::fetchOne($this->db, "SELECT * FROM kunden WHERE id = ?", [$id]);
        if (!$kunde) jsonOut(['error' => 'Kunde nicht gefunden.'], 404);

        // Zugehörige Rechnungen/Angebote sammeln
        $rechnungen = $this->db->prepare("SELECT id, typ, nummer, datum, status, positionen, notizen FROM rechnungen WHERE kundeId = ?");
        $rechnungen->execute([$id]);
        $reData = $rechnungen->fetchAll();

        $export = [
            'exportDatum' => date('c'),
            'exportTyp'   => 'DSGVO Art. 20 Datenportabilität',
            'kunde'       => [
                'firma'    => $kunde['firma'],
                'anrede'   => $kunde['anrede'],
                'vorname'  => $kunde['vorname'],
                'nachname' => $kunde['nachname'],
                'strasse'  => $kunde['strasse'],
                'plz'      => $kunde['plz'],
                'ort'      => $kunde['ort'],
                'telefon'  => $kunde['telefon'],
                'mobil'    => $kunde['mobil'],
                'email'    => $kunde['email'],
                'land'     => $kunde['land'] ?? 'DE',
                'ustId'    => $kunde['ustId'] ?? '',
                'leitwegId'=> $kunde['leitwegId'] ?? '',
                'notizen'  => $kunde['notizen'],
                'erstellt' => $kunde['erstellt'],
                'geaendert'=> $kunde['geaendert'],
            ],
            'rechnungen'  => array_map(fn($r) => [
                'typ'     => $r['typ'],
                'nummer'  => $r['nummer'],
                'datum'   => $r['datum'],
                'status'  => $r['status'],
            ], $reData),
        ];

        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="kunde_' . $id . '_dsgvo_export.json"');
        // JSON-Download (Content-Type application/json, attachment) – kein HTML-Kontext.
        echo json_encode($export, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE); // nosemgrep: php.lang.security.injection.echoed-request.echoed-request
        exit;
    }

    /** DSGVO Art. 17 – Kundendaten vollständig löschen (Recht auf Löschung) */
    public function dsgvoDeleteKunde(): void
    {
        Auth::requireRole('admin');
        Auth::requirePost();
        $id = (int)($this->body['id'] ?? 0);
        if ($id <= 0) jsonOut(['error' => 'Ungültige ID.'], 400);

        $kunde = Database::fetchOne($this->db, "SELECT * FROM kunden WHERE id = ?", [$id]);
        if (!$kunde) jsonOut(['error' => 'Kunde nicht gefunden.'], 404);

        // Kundendaten aus Rechnungen anonymisieren (Aufbewahrungspflicht: Rechnungsdaten 10 Jahre)
        $re = $this->db->prepare("SELECT id, absender FROM rechnungen WHERE kundeId = ?");
        $re->execute([$id]);
        $updAbs = $this->db->prepare("UPDATE rechnungen SET absender = ? WHERE id = ?");
        foreach ($re->fetchAll() as $r) {
            $abs = json_decode((string)($r['absender'] ?? ''), true);
            if (!is_array($abs)) $abs = [];
            $abs['kundeAnonymisiert'] = 1;
            $updAbs->execute([json_encode($abs, JSON_UNESCAPED_UNICODE), $r['id']]);
        }
        $this->db->prepare("UPDATE rechnungen SET kundeId = NULL WHERE kundeId = ?")->execute([$id]);

        // Kundenreferenz aus Baustellen entfernen
        // Baustellen speichern kundeId im JSON-Feld
        $baustellen = $this->db->query("SELECT id, data FROM baustellen")->fetchAll();
        foreach ($baustellen as $b) {
            $data = json_decode($b['data'], true);
            if ($data && isset($data['kundeId']) && (int)$data['kundeId'] === $id) {
                $data['kundeId'] = null;
                $this->db->prepare("UPDATE baustellen SET data = ? WHERE id = ?")->execute([
                    json_encode($data, JSON_UNESCAPED_UNICODE), $b['id']
                ]);
            }
        }

        // Kunden-Datensatz löschen
        $lexStmt = $this->db->prepare("SELECT lexId FROM lexoffice_verknuepfung WHERE objektTyp = 'kunde' AND objektId = ? AND status = 'uebertragen'");
        $lexStmt->execute([(string)$id]);
        $lexId = (string)($lexStmt->fetchColumn() ?: '');
        $this->db->prepare("DELETE FROM kunden WHERE id = ?")->execute([$id]);
        $this->db->prepare("DELETE FROM lexoffice_verknuepfung WHERE objektTyp = 'kunde' AND objektId = ?")->execute([(string)$id]);

        // Audit-Log
        AuditService::log('dsgvo_delete_kunde', 'Kundendaten gelöscht (DSGVO Art. 17): ID=' . $id . ', Name=' . trim(($kunde['firma'] ?: '') . ' ' . ($kunde['vorname'] ?? '') . ' ' . ($kunde['nachname'] ?? '')));

        // Der Kontakt in Lexware Office wird nicht automatisch gelöscht – Hinweis an den Bearbeiter.
        jsonOut(['ok' => true, 'message' => 'Kundendaten vollständig gelöscht (DSGVO Art. 17).', 'lexwareKontakt' => $lexId]);
    }

    // logAudit → AuditService::log()

    // ══════════════════════════════════════════════════════════
    // DIENSTLEISTER
    // ══════════════════════════════════════════════════════════

    public function listDienstleister(): void
    {
        Auth::requireAuth();
        $rows = $this->db->query("SELECT * FROM dienstleister ORDER BY id")->fetchAll();
        $list = array_map(fn($r) => [
            'id' => (int)$r['id'], 'firma' => $r['firma'], 'kontakt' => $r['kontakt'],
            'telefon' => $r['telefon'], 'email' => $r['email'], 'notizen' => $r['notizen'],
        ], $rows);
        jsonOut(['ok' => true, 'dienstleister' => $list]);
    }

    public function addDienstleister(): void
    {
        Auth::requireRole('admin');
        Auth::requirePost();
        $firma = trim($this->body['firma'] ?? '');
        if ($firma === '') jsonOut(['error' => 'Firmenname ist erforderlich.'], 400);
        $this->db->prepare("INSERT INTO dienstleister (firma, kontakt, telefon, email, notizen) VALUES (?,?,?,?,?)")
                  ->execute([$firma, trim($this->body['kontakt'] ?? ''), trim($this->body['telefon'] ?? ''), trim($this->body['email'] ?? ''), trim($this->body['notizen'] ?? '')]);
        $id = (int)$this->db->lastInsertId();
        $dl = Database::fetchOne($this->db, "SELECT * FROM dienstleister WHERE id = ?", [$id]);
        $dl['id'] = (int)$dl['id'];
        jsonOut(['ok' => true, 'dienstleister' => $dl]);
    }

    public function editDienstleister(): void
    {
        Auth::requireRole('admin');
        Auth::requirePost();
        $dlId = (int)($this->body['id'] ?? 0);
        if ($dlId <= 0) jsonOut(['error' => 'Ungültige ID.'], 400);
        $sets = []; $params = [];
        foreach (['firma','kontakt','telefon','email','notizen'] as $f) {
            if (isset($this->body[$f])) { $sets[] = "$f = ?"; $params[] = trim($this->body[$f]); }
        }
        if (empty($sets)) jsonOut(['ok' => true]);
        $params[] = $dlId;
        $cnt = $this->db->prepare("UPDATE dienstleister SET " . implode(', ', $sets) . " WHERE id = ?");
        $cnt->execute($params);
        if ($cnt->rowCount() === 0) jsonOut(['error' => 'Dienstleister nicht gefunden.'], 404);
        jsonOut(['ok' => true]);
    }

    public function deleteDienstleister(): void
    {
        Auth::requireRole('admin');
        Auth::requirePost();
        $dlId = (int)($this->body['id'] ?? 0);
        if ($dlId <= 0) jsonOut(['error' => 'Ungültige ID.'], 400);
        $cnt = $this->db->prepare("DELETE FROM dienstleister WHERE id = ?");
        $cnt->execute([$dlId]);
        if ($cnt->rowCount() === 0) jsonOut(['error' => 'Dienstleister nicht gefunden.'], 404);
        // User-Zuordnungen entfernen
        $this->db->prepare("UPDATE users SET dienstleisterId = NULL, isSubunternehmer = 0 WHERE dienstleisterId = ?")
                  ->execute([$dlId]);
        jsonOut(['ok' => true]);
    }

    // ══════════════════════════════════════════════════════════
    // RECHNUNGEN & ANGEBOTE
    // ══════════════════════════════════════════════════════════

    public function listRechnungen(): void
    {
        Auth::requireAuth();
        $canSeeRe = Auth::canDo($this->db, 'canSeeRechnungen') || Auth::canDo($this->db, 'canManageRechnungen');
        $canSeeAn = Auth::canDo($this->db, 'canSeeAngebote') || Auth::canDo($this->db, 'canManageAngebote');
        if (!$canSeeRe && !$canSeeAn) jsonOut(['error' => 'Keine Berechtigung.'], 403);

        $kundeId     = (int)($_GET['kundeId'] ?? $this->body['kundeId'] ?? 0);
        $baustelleId = (int)($_GET['baustelleId'] ?? $this->body['baustelleId'] ?? 0);

        $sql = "SELECT r.*, k.firma AS kundeFirma, k.vorname AS kundeVorname, k.nachname AS kundeNachname, k.kundennummer AS kundeNummer, b.name AS baustelleNameRaw, b.data AS baustelleData
                FROM rechnungen r
                LEFT JOIN kunden k ON k.id = r.kundeId
                LEFT JOIN baustellen b ON b.id = r.baustelleId
                WHERE 1=1";
        $params = [];
        $allowedTyps = [];
        if ($canSeeRe) $allowedTyps[] = 'rechnung';
        if ($canSeeAn) $allowedTyps[] = 'angebot';
        if (count($allowedTyps) === 1) {
            $sql .= " AND r.typ = ?";
            $params[] = $allowedTyps[0];
        } else {
            $sql .= " AND r.typ IN (?,?)";
            $params[] = $allowedTyps[0];
            $params[] = $allowedTyps[1];
        }
        if ($kundeId)     { $sql .= " AND kundeId = ?";     $params[] = $kundeId; }
        if ($baustelleId) { $sql .= " AND baustelleId = ?"; $params[] = $baustelleId; }
        $sql .= " ORDER BY r.createdAt DESC";

        $rows = Database::fetchAll($this->db, $sql, $params);
        // F-B2-3a (B2a, 2026-11-19): nur Belege zu sichtbaren Baustellen
        // (Admin/Sichtbarkeit 'all' unverändert); Belege ohne Baustellenbezug
        // nur mit 'all' oder dem jeweiligen Verwaltungsrecht.
        // B2a Korrekturrunde 1 (Minor, N+1): Sichtbarkeit einmal vorab ermitteln
        // (E-096: IDs als int normalisiert) statt je Zeile neu abzufragen.
        $vis = Auth::getEffectiveVisibility($this->db);
        $visSet = is_array($vis) ? array_flip(array_map('intval', $vis)) : null;
        $hasManageRe = Auth::canDo($this->db, 'canManageRechnungen');
        $hasManageAn = Auth::canDo($this->db, 'canManageAngebote');
        $rows = array_values(array_filter($rows, function ($r) use ($visSet, $hasManageRe, $hasManageAn) {
            $hasManage = (($r['typ'] ?? '') === 'rechnung') ? $hasManageRe : $hasManageAn;
            $bId = (int)($r['baustelleId'] ?? 0);
            if ($bId > 0) {
                return $visSet === null || isset($visSet[$bId]);
            }
            if ($hasManage) return true;
            return $visSet === null; // Sichtbarkeit 'all'
        }));
        $all = array_map(fn($r) => $this->castRechnung($r), $rows);
        jsonOut(['ok' => true, 'rechnungen' => $all]);
    }

    public function saveRechnung(): void
    {
        Auth::requireAuth();
        Auth::requirePost();
        $rechnung = $this->body['rechnung'] ?? [];
        if (empty($rechnung['typ']) || !in_array($rechnung['typ'], ['rechnung', 'angebot'])) {
            jsonOut(['error' => 'Ungültiger Typ.'], 400);
        }
        if ($rechnung['typ'] === 'rechnung' && !Auth::canDo($this->db, 'canManageRechnungen')) {
            jsonOut(['error' => 'Keine Berechtigung für Rechnungen.'], 403);
        }
        if ($rechnung['typ'] === 'angebot' && !Auth::canDo($this->db, 'canManageAngebote')) {
            jsonOut(['error' => 'Keine Berechtigung für Angebote.'], 403);
        }
        // B2a Korrekturrunde 1 (Minor, F-B2-3a): Sichtbarkeit der Baustelle prüfen
        // (gespeicherte Baustelle bei Update, neue Baustelle aus dem Request).
        $hasManageSave = $rechnung['typ'] === 'rechnung'
            ? Auth::canDo($this->db, 'canManageRechnungen')
            : Auth::canDo($this->db, 'canManageAngebote');

        $settings = Auth::loadSettings($this->db);
        // Betriebsart Lexware: Archiv – keine neuen Belege; Administratoren dürfen bei bestehenden
        // nur den Status ändern (z. B. Altrechnung bezahlt) – AP-20261126-lexoffice-schnittstelle.
        $nurStatus = RechnungsModus::inLexware($settings);
        if ($nurStatus) {
            if (empty($rechnung['id'])) {
                jsonOut(['error' => RechnungsModus::MELDUNG_DEAKTIVIERT], 403);
            }
            if (($_SESSION['role'] ?? '') !== 'admin') {
                jsonOut(['error' => 'Im Archiv können nur Administratoren den Status ändern.'], 403);
            }
            // Alte Clients senden das volle Formular – nicht still verwerfen (E-088).
            if (array_diff(array_keys($rechnung), ['id', 'typ', 'status']) !== []) {
                jsonOut(['error' => 'Im Archiv lässt sich nur der Status ändern. Bitte die Seite neu laden.'], 409);
            }
            $erlaubt = $rechnung['typ'] === 'rechnung' ? ['offen', 'bezahlt', 'storniert'] : ['offen', 'angenommen', 'abgelehnt'];
            if (!in_array($rechnung['status'] ?? '', $erlaubt, true)) {
                jsonOut(['error' => 'Ungültiger Status.'], 400);
            }
        }

        if (isset($rechnung['id']) && $rechnung['id']) {
            // Update
            $existing = Database::fetchOne($this->db, "SELECT * FROM rechnungen WHERE id = ?", [$rechnung['id']]);
            if (!$existing) jsonOut(['error' => 'Nicht gefunden.'], 404);
            // B2a Korrekturrunde 2 (Minor, Typwechsel-IDOR): Typrecht auf den
            // gespeicherten Typ prüfen (nicht nur auf den Request-Typ) und
            // einen Typwechsel ablehnen, bevor Request-Daten überlagert werden.
            $hasManageExisting = $existing['typ'] === 'rechnung'
                ? Auth::canDo($this->db, 'canManageRechnungen')
                : Auth::canDo($this->db, 'canManageAngebote');
            if (!$hasManageExisting) {
                jsonOut(['error' => 'Keine Berechtigung für diesen Beleg.'], 403);
            }
            if ($existing['typ'] !== $rechnung['typ']) {
                jsonOut(['error' => 'Der Belegtyp kann nicht nachträglich geändert werden.'], 409);
            }
            // Gespeicherte Baustelle zuerst prüfen (vor dem Überlagern mit Request-Daten).
            if (!Auth::canSeeBelegBaustelle($this->db, $existing['baustelleId'] ?? null, $hasManageSave)) {
                jsonOut(['error' => 'Keine Berechtigung für diese Baustelle.'], 403);
            }
            $merged = array_merge(json_decode(json_encode($existing), true), $rechnung);
            // Neue (ggf. geänderte) Baustelle aus dem Request zusätzlich prüfen.
            if (!Auth::canSeeBelegBaustelle($this->db, $merged['baustelleId'] ?? null, $hasManageSave)) {
                jsonOut(['error' => 'Keine Berechtigung für diese Baustelle.'], 403);
            }
            $merged['updatedAt'] = date('c');
            $this->db->prepare(
                "UPDATE rechnungen SET typ=?, nummer=?, kundeId=?, baustelleId=?, datum=?, faelligAm=?, status=?, absender=?, positionen=?, notizen=?, beschreibung=?, zahlungsziel=?, updatedAt=? WHERE id=?"
            )->execute([
                $merged['typ'], $merged['nummer'], $merged['kundeId'] ?? null, $merged['baustelleId'] ?? null,
                $merged['datum'] ?? '', $merged['faelligAm'] ?? '', $merged['status'] ?? 'offen',
                is_string($merged['absender']) ? $merged['absender'] : json_encode($merged['absender'] ?? [], JSON_UNESCAPED_UNICODE),
                is_string($merged['positionen']) ? $merged['positionen'] : json_encode($merged['positionen'] ?? [], JSON_UNESCAPED_UNICODE),
                $merged['notizen'] ?? '', $merged['beschreibung'] ?? '', $merged['zahlungsziel'] ?? '', $merged['updatedAt'], $rechnung['id'],
            ]);
            $rechnung = $merged;
        } else {
            // Neu: Baustelle aus dem Request prüfen (es gibt noch keinen
            // gespeicherten Datensatz).
            if (!Auth::canSeeBelegBaustelle($this->db, $rechnung['baustelleId'] ?? null, $hasManageSave)) {
                jsonOut(['error' => 'Keine Berechtigung für diese Baustelle.'], 403);
            }
            $prefix = $rechnung['typ'] === 'rechnung' ? 'RE' : 'AN';
            $year   = date('Y');
            $rows = Database::fetchAll($this->db, "SELECT nummer FROM rechnungen WHERE nummer LIKE ?", [$prefix . '-' . $year . '-%']);
            $maxNum = 0;
            foreach ($rows as $row) {
                if (preg_match('/^' . $prefix . '-' . $year . '-(\d+)$/', $row['nummer'], $m)) {
                    $maxNum = max($maxNum, (int)$m[1]);
                }
            }

            // Format bleibt Sekunde + 3 Ziffern; bei Kollision (zwei Belege in derselben Sekunde) neu ziehen.
            $pruefId = $this->db->prepare('SELECT 1 FROM rechnungen WHERE id = ?');
            do {
                $rechnung['id'] = time() . random_int(100, 999);
                $pruefId->execute([$rechnung['id']]);
                $belegt = $pruefId->fetchColumn() !== false;
                $pruefId->closeCursor();
            } while ($belegt);
            $rechnung['nummer']    = $prefix . '-' . $year . '-' . str_pad($maxNum + 1, 4, '0', STR_PAD_LEFT);
            $rechnung['createdAt'] = date('c');
            $rechnung['createdBy'] = $_SESSION['username'] ?? '';
            $rechnung['beschreibung'] = trim((string)($rechnung['beschreibung'] ?? ''));
            $rechnung['absender']  = [
                'firma'    => $settings['firma_name'] ?? '',
                'strasse'  => $settings['firma_strasse'] ?? '',
                'plz'      => $settings['firma_plz'] ?? '',
                'ort'      => $settings['firma_ort'] ?? '',
                'telefon'  => $settings['firma_telefon'] ?? '',
                'email'    => $settings['firma_email'] ?? '',
                'steuernr' => $settings['firma_steuernr'] ?? '',
                'ustid'    => $settings['firma_ustid'] ?? '',
                'bankname' => $settings['firma_bankname'] ?? '',
                'iban'     => $settings['firma_iban'] ?? '',
                'bic'      => $settings['firma_bic'] ?? '',
            ];
            $this->db->prepare(
                "INSERT INTO rechnungen (id, typ, nummer, kundeId, baustelleId, datum, faelligAm, status, absender, positionen, notizen, beschreibung, zahlungsziel, createdAt, createdBy) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
            )->execute([
                $rechnung['id'], $rechnung['typ'], $rechnung['nummer'],
                $rechnung['kundeId'] ?? null, $rechnung['baustelleId'] ?? null,
                $rechnung['datum'] ?? '', $rechnung['faelligAm'] ?? '', $rechnung['status'] ?? 'offen',
                json_encode($rechnung['absender'], JSON_UNESCAPED_UNICODE),
                is_string($rechnung['positionen'] ?? null) ? $rechnung['positionen'] : json_encode($rechnung['positionen'] ?? [], JSON_UNESCAPED_UNICODE),
                $rechnung['notizen'] ?? '', $rechnung['beschreibung'] ?? '', $rechnung['zahlungsziel'] ?? '',
                $rechnung['createdAt'], $rechnung['createdBy'],
            ]);
        }
        AuditService::log(isset($existing) ? 'rechnung_update' : 'rechnung_create', 'Nummer=' . ($rechnung['nummer'] ?? '') . ', Typ=' . ($rechnung['typ'] ?? ''));
        jsonOut(['ok' => true, 'rechnung' => $rechnung]);
    }

    public function deleteRechnung(): void
    {
        Auth::requireAuth();
        if (RechnungsModus::inLexware(Auth::loadSettings($this->db))) {
            jsonOut(['error' => RechnungsModus::MELDUNG_DEAKTIVIERT], 403);
        }
        Auth::requirePost();
        $delId = $this->body['id'] ?? '';
        $existing = Database::fetchOne($this->db, "SELECT typ, baustelleId FROM rechnungen WHERE id = ?", [$delId]);
        if (!$existing) jsonOut(['error' => 'Nicht gefunden.'], 404);
        if ($existing['typ'] === 'rechnung' && !Auth::canDo($this->db, 'canManageRechnungen')) {
            jsonOut(['error' => 'Keine Berechtigung für Rechnungen.'], 403);
        }
        if ($existing['typ'] === 'angebot' && !Auth::canDo($this->db, 'canManageAngebote')) {
            jsonOut(['error' => 'Keine Berechtigung für Angebote.'], 403);
        }
        // B2a Korrekturrunde 1 (Minor, F-B2-3a): Sichtbarkeit der gespeicherten
        // Baustelle prüfen.
        $hasManageDel = $existing['typ'] === 'rechnung'
            ? Auth::canDo($this->db, 'canManageRechnungen')
            : Auth::canDo($this->db, 'canManageAngebote');
        if (!Auth::canSeeBelegBaustelle($this->db, $existing['baustelleId'] ?? null, $hasManageDel)) {
            jsonOut(['error' => 'Keine Berechtigung für diese Baustelle.'], 403);
        }
        $this->db->prepare("DELETE FROM rechnungen WHERE id = ?")->execute([$delId]);
        AuditService::log('rechnung_delete', 'ID=' . $delId);
        jsonOut(['ok' => true]);
    }

    // ── Hilfsfunktion ────────────────────────────────────────
    private function castRechnung(array $r): array
    {
        $projektNr = '';
        if (!empty($r['baustelleData'])) {
            $bd = json_decode((string)$r['baustelleData'], true) ?: [];
            $projektNr = trim((string)($bd['projektNr'] ?? ''));
        }
        $kundeName = trim((string)($r['kundeFirma'] ?? ''));
        if ($kundeName === '') {
            $kundeName = trim(trim((string)($r['kundeVorname'] ?? '')) . ' ' . trim((string)($r['kundeNachname'] ?? '')));
        }
        return [
            'id'           => $r['id'],
            'typ'          => $r['typ'],
            'nummer'       => $r['nummer'],
            'kundeId'      => $r['kundeId'] !== null ? (int)$r['kundeId'] : null,
            'baustelleId'  => $r['baustelleId'] !== null ? (int)$r['baustelleId'] : null,
            'kundeName'    => $kundeName,
            'kundeNummer'  => trim((string)($r['kundeNummer'] ?? '')),
            'baustelleName'=> trim((string)($r['baustelleNameRaw'] ?? '')),
            'projektNr'    => $projektNr,
            'datum'        => $r['datum'],
            'faelligAm'    => $r['faelligAm'],
            'status'       => $r['status'],
            'absender'     => json_decode($r['absender'] ?? '{}', true) ?: [],
            'positionen'   => json_decode($r['positionen'] ?? '[]', true) ?: [],
            'notizen'      => $r['notizen'] ?? '',
            'beschreibung' => $r['beschreibung'] ?? '',
            'zahlungsziel' => $r['zahlungsziel'] ?? '',
            'createdAt'    => $r['createdAt'],
            'createdBy'    => $r['createdBy'],
            'updatedAt'    => $r['updatedAt'],
        ];
    }

    private function nextFormattedNumber(string $table, string $column, int $length): string
    {
        $rows = Database::fetchAll($this->db, "SELECT {$column} AS no FROM {$table} WHERE TRIM(COALESCE({$column}, '')) <> ''");
        $max = 0;
        foreach ($rows as $r) {
            $digits = preg_replace('/\D+/', '', (string)($r['no'] ?? ''));
            if ($digits === '') continue;
            $num = (int)$digits;
            if ($num > $max) $max = $num;
        }
        return str_pad((string)($max + 1), $length, '0', STR_PAD_LEFT);
    }

    private function ensureKundennummernAutofill(): void
    {
        $settings = Auth::loadSettings($this->db);
        $auto = (bool)($settings['kundennummer_auto'] ?? true);
        if (!$auto) return;
        $length = max(1, min(12, (int)($settings['kundennummer_stellen'] ?? 6)));
        $rows = Database::fetchAll($this->db, "SELECT id FROM kunden WHERE TRIM(COALESCE(kundennummer, '')) = '' ORDER BY id");
        if (!$rows) return;
        foreach ($rows as $row) {
            $next = $this->nextFormattedNumber('kunden', 'kundennummer', $length);
            $this->db->prepare("UPDATE kunden SET kundennummer = ? WHERE id = ?")->execute([$next, (int)$row['id']]);
        }
    }
}
