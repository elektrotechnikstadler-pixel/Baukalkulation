<?php

namespace App\Services\Zeiterfassung;

use App\Auth;
use App\Database;
use App\Services\BuchungValidator;

/** Abgleich Zeiterfassung ↔ Projektbuchungen (Auto-Import, Fehlbuchungs-Status, Reparatur) (aus ZeiterfassungActions herausgelöst, AP-08). */
final class Projektbuchungen
{
    public function __construct(private \PDO $db) {}

    /**
     * Gleicht die Projektbuchungen eines Mitarbeiters mit seinem Zeiterfassungs-Stand ab:
     * verwaiste entfernen, fehlende anlegen, geänderte Werte nachziehen und den
     * Buchungsstatus setzen. Läuft in der Transaktion des Aufrufers und schreibt nie
     * Stunden oder Datum in die Zeiterfassung zurück.
     *
     * Deklariert der Client den Payload als unvollständig (z.B. Offline-Merge), wird
     * NICHT aufgeräumt – sonst würden fremde Projektbuchungen anhand einer Teilmenge
     * gelöscht.
     *
     * @param list<int> $vorherProjektIds Projekte des Stands vor der Änderung, damit
     *                                    auch dort verwaiste Buchungen entfernt werden
     * @param array<int, array<string, mixed>> $vorherWerte entryId => Zeiteintrag vor der
     *                                    Änderung (stunden, datum, stundenKatId)
     * @return array{imported: int, updated: int, removed: int, changed: bool}
     */
    public function syncProjektbuchungen(
        string $username,
        string $kuerzel,
        string $kategorie,
        array $entries,
        array $written,
        array $vorherProjektIds,
        bool $fullSnapshot,
        bool $autoImportAktiv,
        array $vorherWerte = []
    ): array {
        $result = ['imported' => 0, 'updated' => 0, 'removed' => 0, 'changed' => false];
        if ($kuerzel !== '') {
            if ($fullSnapshot) {
                $abgleich = $this->reconcileAutoImport($username, $kuerzel, $entries, $vorherProjektIds);
                $result['removed'] = $abgleich['removed'];
                $result['changed'] = $abgleich['written'];
            }
            if ($autoImportAktiv) {
                $import = $this->autoImportEntries($username, $kuerzel, $kategorie, $entries, $vorherWerte);
                $result['imported'] = $import['created'];
                $result['updated']  = $import['updated'];
                $result['changed']  = $result['changed'] || $import['written'];
            }
        }

        // Status NACH dem Abgleich bestimmen, damit neue Buchungen berücksichtigt sind.
        $this->applyBuchungsStatus($username, $kuerzel, $written, $autoImportAktiv);
        return $result;
    }

    /**
     * Gleicht nach einer Admin-Änderung den vollständigen Stand des Ziel-Benutzers ab
     * (gleiche Regeln wie save_zeiterfassung) und setzt den Status aller Einträge neu.
     *
     * @param list<int> $vorherProjektIds
     * @param array<int, array<string, mixed>> $vorherWerte siehe {@see syncProjektbuchungen()}
     * @return array{imported: int, updated: int, removed: int, changed: bool}
     */
    public function syncNachAdminAenderung(string $username, array $vorherProjektIds, array $vorherWerte = []): array
    {
        $u = Database::fetchOne($this->db, "SELECT kuerzel, stundenKategorie FROM users WHERE username = ?", [$username]);
        $rows = $this->resetBuchungsStatus($username);
        return $this->syncProjektbuchungen(
            $username,
            (string)($u['kuerzel'] ?? ''),
            (string)($u['stundenKategorie'] ?? ''),
            $rows,
            $rows,
            $vorherProjektIds,
            true,
            !empty(Auth::loadSettings($this->db)['auto_import_stunden']),
            $vorherWerte
        );
    }

    /**
     * Setzt den Buchungsstatus aller Einträge eines Benutzers zurück und liefert sie
     * im Format von save_zeiterfassung (id = entryId) für einen neuen Abgleich.
     *
     * @return list<array<string, mixed>>
     */
    public function resetBuchungsStatus(string $username): array
    {
        $this->db->prepare("UPDATE zeiterfassung SET status = ?, errorCode = '', errorMessage = '' WHERE username = ?")
            ->execute([BuchungValidator::STATUS_VALID, $username]);
        // entryId MUSS als "id" gelesen werden – sonst gelten alle Verknüpfungen als verwaist.
        return Database::fetchAll(
            $this->db,
            "SELECT entryId AS id, clientUuid, datum, typ, baustelleId, stunden, stundenKatId, bemerkung
               FROM zeiterfassung WHERE username = ?",
            [$username]
        );
    }

    /** Bewertet den Buchungsstatus aller Einträge eines Benutzers neu (nach Reparaturen). */
    public function aktualisiereBuchungsStatus(string $username): void
    {
        $u = Database::fetchOne($this->db, "SELECT kuerzel FROM users WHERE username = ?", [$username]);
        $this->applyBuchungsStatus(
            $username,
            (string)($u['kuerzel'] ?? ''),
            $this->resetBuchungsStatus($username),
            !empty(Auth::loadSettings($this->db)['auto_import_stunden'])
        );
    }

    /**
     * Setzt status/errorCode/errorMessage der gerade geschriebenen Einträge über den
     * zentralen Fehlbuchungs-Katalog. Wird NACH dem Auto-Import aufgerufen.
     *
     * @param array $written Liste mit clientUuid, id, typ, datum, baustelleId, stunden
     */
    public function applyBuchungsStatus(string $username, string $kuerzel, array $written, bool $autoImportAktiv): void
    {
        $bIds = [];
        foreach ($written as $w) {
            if (($w['typ'] ?? '') === 'arbeit' && !empty($w['baustelleId'])) $bIds[] = (int)$w['baustelleId'];
        }
        if (!$bIds) return;

        $ctx = [
            'autoImportAktiv' => $autoImportAktiv,
            'projekte'        => BuchungValidator::loadProjekte($this->db, $bIds),
            'username'        => $username,
            'kuerzel'         => $kuerzel,
        ];

        $upd = $this->db->prepare(
            "UPDATE zeiterfassung SET status = ?, errorCode = ?, errorMessage = ?
              WHERE username = ? AND clientUuid = ?"
        );
        foreach ($written as $w) {
            [$status, $code, $msg] = BuchungValidator::classify($w, $ctx);
            if ($status === BuchungValidator::STATUS_VALID && $code === '') continue;
            $upd->execute([$status, $code, $msg, $username, $w['clientUuid']]);
        }
    }

    /**
     * Bucht alle Arbeits-Einträge des aktuellen Speichervorgangs in die jeweiligen
     * Baustellen (Auto-Import) und zieht bestehende Buchungen nach.
     * Idempotent über {@see ensureProjectBookingInData()}.
     *
     * @param array<int, array<string, mixed>> $vorherWerte siehe {@see syncProjektbuchungen()}
     * @return array{created: int, updated: int, written: bool}
     */
    public function autoImportEntries(string $username, string $kuerzel, string $kategorie, array $entries, array $vorherWerte = []): array
    {
        $result = ['created' => 0, 'updated' => 0, 'written' => false];
        $projectIds = [];
        foreach ($entries as $entry) {
            if (($entry['typ'] ?? '') !== 'arbeit') continue;
            $bId = (int)($entry['baustelleId'] ?? 0);
            if ($bId > 0 && (float)($entry['stunden'] ?? 0) > 0) $projectIds[$bId] = true;
        }
        if (!$projectIds) return $result;

        $ids = array_keys($projectIds);
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $projects = [];
        foreach (Database::fetchAll(
            $this->db,
            "SELECT id, data, archiviert FROM baustellen WHERE id IN ($ph)",
            $ids
        ) as $row) {
            $bId = (int)$row['id'];
            $projects[$bId] = [
                'archiviert' => (int)($row['archiviert'] ?? 0) === 1,
                'data'       => json_decode((string)$row['data'], true) ?: [],
                'changed'    => false,
            ];
        }

        [$catalogById, $catalogByName] = $this->loadStundenKatalog();

        foreach ($entries as $entry) {
            if (($entry['typ'] ?? '') !== 'arbeit') continue;
            $bId = (int)($entry['baustelleId'] ?? 0);
            if (!isset($projects[$bId]) || $projects[$bId]['archiviert']) continue;
            $ergebnis = $this->ensureProjectBookingInData(
                $projects[$bId]['data'],
                $entry,
                $username,
                $kuerzel,
                $kategorie,
                $catalogById,
                $catalogByName,
                $projects[$bId]['changed'],
                $vorherWerte[(int)($entry['id'] ?? 0)] ?? null
            );
            if ($ergebnis === 'created') $result['created']++;
            if ($ergebnis === 'updated') $result['updated']++;
        }

        $update = $this->db->prepare("UPDATE baustellen SET data = ? WHERE id = ?");
        foreach ($projects as $bId => $project) {
            if (!$project['changed']) continue;
            $update->execute([json_encode($project['data'], JSON_UNESCAPED_UNICODE), $bId]);
            $result['written'] = true;
        }
        return $result;
    }

    /**
     * Stellt sicher, dass für einen Arbeits-Zeiteintrag eine Projektbuchung
     * (arbeitszeit-Position mit autoImport=true) in der Ziel-Baustelle existiert.
     * Verknüpfung primär exakt über zeitEntryId/zeitUser; Legacy-Positionen ohne
     * Link werden per Fuzzy-Treffer (Kürzel/Datum/Stunden) erkannt und – sofern
     * eine entryId vorliegt – nachträglich mit dem Link versehen (Migration).
     *
     * @param array $entry Zeiteintrag mit Keys id, datum, stunden, bemerkung
     * @param bool  $geschrieben true, wenn Projektdaten gespeichert wurden (auch ohne neue Buchung)
     * @return bool true, wenn eine neue Buchung angelegt wurde
     */
    public function ensureProjectBooking(
        int $bId,
        array $entry,
        string $username,
        string $kuerzel,
        string $kategorie,
        bool &$geschrieben = false
    ): bool {
        $geschrieben = false;
        $row = Database::fetchOne($this->db, "SELECT data, archiviert FROM baustellen WHERE id = ?", [$bId]);
        if (!$row || (int)($row['archiviert'] ?? 0) === 1) return false;

        [$catalogById, $catalogByName] = $this->loadStundenKatalog();

        $data = json_decode((string)$row['data'], true) ?: [];
        $ergebnis = $this->ensureProjectBookingInData(
            $data,
            $entry,
            $username,
            $kuerzel,
            $kategorie,
            $catalogById,
            $catalogByName,
            $geschrieben
        );
        if ($geschrieben) {
            $this->db->prepare("UPDATE baustellen SET data = ? WHERE id = ?")
                ->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $bId]);
        }
        return $ergebnis === 'created';
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, array<string, mixed>>}
     */
    public function loadStundenKatalog(): array
    {
        $byId = [];
        $byName = [];
        foreach (Database::fetchAll($this->db, "SELECT id, kategorie, preis, fixkosten FROM stunden_katalog") as $row) {
            $byId[(int)$row['id']] = $row;
            $byName[(string)$row['kategorie']] = $row;
        }
        return [$byId, $byName];
    }

    /**
     * Stellt die Projektbuchung zu einem Arbeits-Zeiteintrag in den Baustellen-Daten
     * sicher: neu anlegen oder – bei exakter Verknüpfung – nach {@see zieheBuchungNach()}
     * aktualisieren.
     *
     * @param bool $changed wird nur auf true gesetzt, nie zurückgesetzt
     * @param array<string, mixed>|null $vorher Zeiteintrag vor der Änderung (für Altbuchungen ohne Spiegel)
     * @return ''|'created'|'updated'
     */
    public function ensureProjectBookingInData(
        array &$bData,
        array $entry,
        string $username,
        string $kuerzel,
        string $kategorie,
        array $catalogById,
        array $catalogByName,
        bool &$changed,
        ?array $vorher = null
    ): string {
        $stunden = (float)($entry['stunden'] ?? 0);
        $datum   = (string)($entry['datum'] ?? '');
        $eid     = isset($entry['id']) && $entry['id'] !== null ? (int)$entry['id'] : 0;
        if ($stunden <= 0 || $datum === '') return '';
        if (!isset($bData['arbeitszeit']) || !is_array($bData['arbeitszeit'])) $bData['arbeitszeit'] = [];

        // Sperrliste: Vom Nutzer archivierte/gelöschte Buchungen NICHT erneut anlegen.
        // Schlüssel identisch zum Client (_azBookingKeys in script.js).
        $blocked = (isset($bData['azImportBlocked']) && is_array($bData['azImportBlocked'])) ? $bData['azImportBlocked'] : [];
        if ($blocked) {
            $idKey = 'id:' . strtolower($username) . ':' . $eid;
            $fzKey = 'fz:' . $kuerzel . ':' . $datum . ':' . (round($stunden, 2) + 0);
            if (($eid > 0 && in_array($idKey, $blocked, true)) || in_array($fzKey, $blocked, true)) {
                return '';
            }
        }

        // Preis aus Stundenkatalog (v2.9.20: Cents -> Euro).
        // Bevorzugt die pro Zeiteintrag gewählte Kategorie (stundenKatId), damit die
        // Projektbuchung dieselbe Kategorie/den selben Preis wie die Desktop-Auswahl trägt.
        // Fallback: Standard-Stundenkategorie des Users.
        $sk = $this->katalogEintrag($entry, $kategorie, $catalogById, $catalogByName);

        // Duplikat-/Bestandsprüfung
        foreach ($bData['arbeitszeit'] as $idx => $existing) {
            if (!($existing['autoImport'] ?? false)) continue;
            $hasLink = isset($existing['zeitEntryId']) && (int)$existing['zeitEntryId'] > 0;

            if ($eid > 0 && $hasLink
                && (int)$existing['zeitEntryId'] === $eid
                && strcasecmp((string)($existing['zeitUser'] ?? ''), $username) === 0) {
                $vorherBuchung = $bData['arbeitszeit'][$idx];
                if ($vorher !== null) {
                    // Eintragskategorie (null = Standard des Benutzers) wie bei der Buchung auflösen.
                    $vk = $this->katalogEintrag($vorher, $kategorie, $catalogById, $catalogByName);
                    $vorher['stundenKatId'] = $vk ? (int)$vk['id'] : null;
                }
                $nachgezogen = $this->zieheBuchungNach(
                    $bData['arbeitszeit'][$idx], $stunden, $datum, $sk, self::hatEigeneKategorie($entry), $catalogById, $vorher
                );
                if ($bData['arbeitszeit'][$idx] !== $vorherBuchung) $changed = true;
                return $nachgezogen ? 'updated' : '';
            }

            if (!$hasLink && ($existing['erstelltVon'] ?? '') === $kuerzel
                && ($existing['datum'] ?? '') === $datum
                && abs((float)($existing['stunden'] ?? 0) - $stunden) < 0.01) {
                // Legacy-Fuzzy-Treffer: Buchung existiert bereits.
                if ($eid > 0) {
                    // Nachträglich mit exaktem Link versehen (Migration).
                    $bData['arbeitszeit'][$idx]['zeitEntryId'] = $eid;
                    $bData['arbeitszeit'][$idx]['zeitUser']    = $username;
                    $this->zieheBuchungNach($bData['arbeitszeit'][$idx], $stunden, $datum, $sk, self::hatEigeneKategorie($entry), $catalogById);
                    $changed = true;
                }
                return '';
            }
        }

        $stundenKatId = $sk ? (int)$sk['id'] : null;
        $katName      = $sk ? (string)$sk['kategorie'] : $kategorie;

        // Gleiche Regel wie die Clients (_ensureUniquePosIds): nie unter nextAzId. Legt ein
        // älterer Client parallel eine lokale Kopie an, erhält sie dieselbe Nummer – das
        // Zusammenführen meldet dann einen Konflikt statt zwei Buchungen zu behalten.
        $newId = 1;
        foreach ($bData['arbeitszeit'] as $a) {
            if (($a['id'] ?? 0) >= $newId) $newId = $a['id'] + 1;
        }
        $newId = max($newId, (int)($bData['nextAzId'] ?? 1));
        $bData['nextAzId'] = $newId + 1;
        $item = [
            'id'           => $newId,
            'beschreibung' => ((string)($entry['bemerkung'] ?? '')) ?: $katName,
            'stunden'      => $stunden,
            'stundenpreis' => $sk ? money_from_cents($sk['preis']) : 0.0,
            'stundenKatId' => $stundenKatId,
            'fixkosten'    => $sk ? money_from_cents($sk['fixkosten']) : 0.0,
            'datum'        => $datum,
            'erstelltVon'  => $kuerzel,
            'autoImport'   => true,
        ];
        if ($eid > 0) {
            $item['zeitEntryId']      = $eid;
            $item['zeitUser']         = $username;
            $item['zeitStunden']      = $stunden;
            $item['zeitDatum']        = $datum;
            $item['zeitStundenKatId'] = $stundenKatId;
            $item['zeitStundenpreis'] = $item['stundenpreis'];
            $item['zeitFixkosten']    = $item['fixkosten'];
        }
        $bData['arbeitszeit'][] = $item;
        $changed = true;
        return 'created';
    }

    /**
     * Katalogzeile für einen Zeiteintrag: bevorzugt die pro Eintrag gewählte
     * Kategorie, sonst die Standard-Stundenkategorie des Benutzers.
     *
     * @return array<string, mixed>|null
     */
    public function katalogEintrag(array $entry, string $kategorie, array $catalogById, array $catalogByName): ?array
    {
        $entryKatId = (isset($entry['stundenKatId']) && $entry['stundenKatId'] !== '' && $entry['stundenKatId'] !== null)
            ? (int)$entry['stundenKatId'] : 0;
        return $entryKatId > 0 ? ($catalogById[$entryKatId] ?? null) : ($catalogByName[$kategorie] ?? null);
    }

    /**
     * Zieht eine verknüpfte Projektbuchung dem Zeiteintrag nach.
     *
     * Die Felder zeitStunden/zeitDatum/zeitStundenKatId spiegeln den zuletzt
     * abgeglichenen Zeiteintrag. Weicht die Buchung davon ab, wurde sie im Projekt von
     * Hand geändert und behält ihre Werte; nur der Spiegel wird aktualisiert. Altbuchungen
     * ohne Spiegel werden mit dem Zeiteintrag vor der Änderung ($vorher) verglichen; ist
     * auch der unbekannt, wird nichts überschrieben. Zur Kategorie siehe {@see folgeKategorie()}.
     *
     * @param array<string, mixed>      $booking
     * @param array<string, mixed>|null $sk          Katalogzeile des Zeiteintrags
     * @param bool                      $katExplizit Eintrag hat eine eigene Stundenkategorie
     * @param array<int, array<string, mixed>> $catalogById
     * @param array<string, mixed>|null $vorher      Zeiteintrag vor der Änderung
     * @return bool true, wenn Stunden, Datum oder Kategorie geändert wurden
     */
    public function zieheBuchungNach(
        array &$booking,
        float $stunden,
        string $datum,
        ?array $sk,
        bool $katExplizit,
        array $catalogById,
        ?array $vorher = null
    ): bool {
        $geaendert = false;

        $spiegel = array_key_exists('zeitStunden', $booking)
            ? ['stunden' => $booking['zeitStunden'], 'datum' => $booking['zeitDatum'] ?? '', 'kat' => $booking['zeitStundenKatId'] ?? null]
            : ($vorher !== null
                ? ['stunden' => $vorher['stunden'] ?? 0, 'datum' => $vorher['datum'] ?? '', 'kat' => $vorher['stundenKatId'] ?? null]
                : null);

        if ($spiegel !== null) {
            $handGeaendert = abs((float)($booking['stunden'] ?? 0) - (float)$spiegel['stunden']) >= 0.01
                || (string)($booking['datum'] ?? '') !== (string)$spiegel['datum'];
            if (!$handGeaendert
                && (abs((float)($booking['stunden'] ?? 0) - $stunden) >= 0.01 || (string)($booking['datum'] ?? '') !== $datum)) {
                $booking['stunden'] = $stunden;
                $booking['datum']   = $datum;
                $geaendert = true;
            }
            if ($this->folgeKategorie($booking, $sk, $katExplizit, $catalogById, $spiegel['kat'])) $geaendert = true;
        }

        if (abs((float)($booking['zeitStunden'] ?? -1) - $stunden) >= 0.01) $booking['zeitStunden'] = $stunden;
        if (($booking['zeitDatum'] ?? null) !== $datum) $booking['zeitDatum'] = $datum;
        $this->spiegleKategorie($booking, $sk, $katExplizit);
        return $geaendert;
    }

    /**
     * Übernimmt Kategorie, Stundenpreis und Fixkosten des Zeiteintrags in die Buchung.
     *
     * Nur bei einer ausdrücklich gewählten Kategorie des Eintrags – eine geänderte
     * Standardkategorie des Benutzers preist bestehende Buchungen nicht um. Wurden
     * Kategorie oder Preis im Projekt von Hand geändert, bleibt die Buchung unverändert.
     *
     * @param array<string, mixed>             $booking
     * @param array<string, mixed>|null        $sk
     * @param array<int, array<string, mixed>> $catalogById
     */
    public function folgeKategorie(array &$booking, ?array $sk, bool $katExplizit, array $catalogById, mixed $spiegelKat): bool
    {
        if (!$sk || !$katExplizit) return false;
        $neueKatId  = (int)$sk['id'];
        $buchungKat = self::katId($booking['stundenKatId'] ?? null);
        if ($buchungKat === $neueKatId || $buchungKat !== self::katId($spiegelKat)) return false;
        if ($this->preisHandGeaendert($booking, $catalogById)) return false;

        $booking['stundenKatId']      = $neueKatId;
        $booking['stundenpreis']      = money_from_cents($sk['preis']);
        $booking['fixkosten']         = money_from_cents($sk['fixkosten']);
        $booking['zeitStundenpreis']  = $booking['stundenpreis'];
        $booking['zeitFixkosten']     = $booking['fixkosten'];
        return true;
    }

    /**
     * Wurden Stundenpreis oder Fixkosten der Buchung im Projekt von Hand geändert?
     * Vergleich mit dem zuletzt vom System gesetzten Preis (zeitStundenpreis/zeitFixkosten),
     * bei älteren Buchungen mit dem aktuellen Katalogpreis ihrer Kategorie. Ist das nicht
     * bestimmbar, gilt der Preis als geändert (nichts wird überschrieben).
     *
     * @param array<string, mixed>             $booking
     * @param array<int, array<string, mixed>> $catalogById
     */
    public function preisHandGeaendert(array $booking, array $catalogById): bool
    {
        if (array_key_exists('zeitStundenpreis', $booking)) {
            $preis = (float)$booking['zeitStundenpreis'];
            $fix   = (float)($booking['zeitFixkosten'] ?? 0);
        } else {
            $kat = $catalogById[self::katId($booking['stundenKatId'] ?? null) ?? 0] ?? null;
            if (!$kat) return true;
            $preis = money_from_cents($kat['preis']);
            $fix   = money_from_cents($kat['fixkosten']);
        }
        return abs((float)($booking['stundenpreis'] ?? 0) - $preis) >= 0.005
            || abs((float)($booking['fixkosten'] ?? 0) - $fix) >= 0.005;
    }

    /**
     * Spiegelt die Kategorie des Zeiteintrags. Ohne eigene Kategorie des Eintrags
     * (Standard des Benutzers) bleibt der Spiegel unverändert, damit eine spätere
     * ausdrückliche Wahl korrekt erkannt wird.
     *
     * @param array<string, mixed>      $booking
     * @param array<string, mixed>|null $sk
     */
    public function spiegleKategorie(array &$booking, ?array $sk, bool $katExplizit): void
    {
        if ($katExplizit) {
            $neu = $sk ? (int)$sk['id'] : null;
            if (!array_key_exists('zeitStundenKatId', $booking) || self::katId($booking['zeitStundenKatId']) !== $neu) {
                $booking['zeitStundenKatId'] = $neu;
            }
        } elseif (!array_key_exists('zeitStundenKatId', $booking)) {
            $booking['zeitStundenKatId'] = self::katId($booking['stundenKatId'] ?? null);
        }
    }

    public static function katId(mixed $v): ?int
    {
        return ($v === null || $v === '') ? null : (int)$v;
    }

    /** Hat der Zeiteintrag eine eigene Stundenkategorie (statt des Benutzer-Standards)? */
    public static function hatEigeneKategorie(array $entry): bool
    {
        return isset($entry['stundenKatId']) && $entry['stundenKatId'] !== '' && (int)$entry['stundenKatId'] > 0;
    }

    /**
     * Gleicht die Auto-Import-Buchungen eines Mitarbeiters in den Baustellen mit
     * seiner aktuellen Stundenerfassung ab. Auto-Import-Positionen, für die es keinen
     * passenden Arbeits-Eintrag mehr gibt, werden entfernt. So werden gelöschte oder
     * geänderte Stunden auch im Projekt zurückgenommen.
     *
     * Die Zuordnung erfolgt primär über zeitUser, nicht über das Kürzel: zwei Benutzer
     * mit demselben Kürzel würden sich sonst gegenseitig Buchungen aus den Projekten
     * löschen. Legacy-Positionen ohne zeitUser werden bei mehrdeutigem Kürzel gar nicht
     * mehr angefasst.
     *
     * @param list<int> $zusatzProjektIds weitere Projekte (Vorher-Stand), deren Buchungen
     *                                    ebenfalls abgeglichen werden
     * @return array{removed: int, written: bool} entfernte Auto-Import-Positionen und ob Projektdaten geschrieben wurden
     */
    public function reconcileAutoImport(string $username, string $kuerzel, array $entries, array $zusatzProjektIds = []): array
    {
        $ambiguous = $this->kuerzelIsAmbiguous($kuerzel);

        // Gewünschte Buchungen je Baustelle ableiten:
        //  - exakt: Menge der zeitEntryIds (moderne, verknüpfte Positionen)
        //  - fuzzy: Multiset datum|stunden (Legacy-Positionen ohne Link)
        $desiredIds   = []; // [bId => [entryId => true]]
        $desiredFuzzy = []; // [bId => ['datum|stunden' => count]]
        foreach ($entries as $entry) {
            if (($entry['typ'] ?? '') !== 'arbeit') continue;
            $bId     = (int)($entry['baustelleId'] ?? 0);
            $stunden = (float)($entry['stunden'] ?? 0);
            $datum   = $entry['datum'] ?? '';
            if (!$bId || $stunden <= 0 || !$datum) continue;
            $eid = isset($entry['id']) && $entry['id'] !== null ? (int)$entry['id'] : 0;
            if ($eid > 0) $desiredIds[$bId][$eid] = true;
            $key = $datum . '|' . number_format($stunden, 2, '.', '');
            $desiredFuzzy[$bId][$key] = ($desiredFuzzy[$bId][$key] ?? 0) + 1;
        }

        // Eintrag -> Projekt (für verknüpfte Buchungen im falschen Projekt). Steht dieselbe
        // entryId in mehreren Projekten (Altdaten), ist die Zuordnung mehrdeutig.
        $eintragProjekt = [];
        $eintragWerte   = [];
        $mehrdeutig     = [];
        foreach ($desiredIds as $bId => $eids) {
            foreach (array_keys($eids) as $eid) {
                if (isset($eintragProjekt[$eid]) && $eintragProjekt[$eid] !== $bId) $mehrdeutig[$eid] = true;
                $eintragProjekt[$eid] = $bId;
            }
        }
        foreach ($entries as $entry) {
            $eid = isset($entry['id']) ? (int)$entry['id'] : 0;
            if ($eid > 0) $eintragWerte[$eid] = ['stunden' => (float)($entry['stunden'] ?? 0), 'datum' => (string)($entry['datum'] ?? '')];
        }

        $removed = 0;
        $geschrieben = false;
        // Alle noch vorhandenen Eintrags-IDs des Benutzers (jeder Typ): Sperren für gelöschte
        // Einträge werden aufgehoben, weil die ID sonst bei einem neuen Eintrag wiederverwendet
        // würde und dieser nie gebucht würde.
        $vorhandeneIds = [];
        foreach ($entries as $entry) {
            $eid = isset($entry['id']) ? (int)$entry['id'] : 0;
            if ($eid > 0) $vorhandeneIds[$eid] = true;
        }
        $sperrPrefix = 'id:' . strtolower($username) . ':';

        // Betroffene Baustellen: aktuell referenzierte und die des Vorher-Stands. Zusätzlich
        // alle aktiven Baustellen mit verknüpften Buchungen dieses Benutzers – nur so werden
        // Buchungen im falschen Projekt gefunden (z. B. nachdem ein veralteter Client eine
        // Umbuchung überschrieben hat). Archivierte Projekte bleiben eingefroren.
        $affectedBIds = array_values(array_unique(array_merge(
            array_keys($desiredIds),
            array_keys($desiredFuzzy),
            array_filter($zusatzProjektIds, static fn(int $id): bool => $id > 0)
        )));
        $rows = [];
        if ($affectedBIds) {
            $phB = implode(',', array_fill(0, count($affectedBIds), '?'));
            $rows = Database::fetchAll($this->db, "SELECT id, data FROM baustellen WHERE archiviert = 0 AND id IN ($phB)", $affectedBIds);
        }
        $needle = strtolower(substr((string)json_encode($username, JSON_UNESCAPED_UNICODE), 1, -1));
        $muster = '%"zeituser":"' . strtr($needle, ['!' => '!!', '%' => '!%', '_' => '!_']) . '"%';
        $weitere = Database::fetchAll(
            $this->db,
            "SELECT id, data FROM baustellen WHERE archiviert = 0 AND LOWER(data) LIKE ? ESCAPE '!'",
            [$muster]
        );

        $projekte = [];
        foreach (array_merge($rows, $weitere) as $bRow) {
            $bId = (int)$bRow['id'];
            if (isset($projekte[$bId])) continue;
            $projekte[$bId] = [
                'data'    => json_decode((string)$bRow['data'], true) ?: [],
                // Nur über die Suche gefunden: Altbuchungen ohne Verknüpfung dort nicht anfassen.
                'weit'    => !in_array($bId, $affectedBIds, true),
                'plan'    => [],
                'changed' => false,
            ];
        }
        if (!$projekte) return ['removed' => 0, 'written' => false];

        // Schritt 1: jede Buchung bewerten (behalten, entfernen oder je Eintrag entscheiden).
        $kandidaten = []; // eid => list<[bId, pos]>
        foreach ($projekte as $bId => &$p) {
            $bData = &$p['data'];
            if (!empty($bData['azImportBlocked']) && is_array($bData['azImportBlocked'])) {
                $sperren = array_values(array_filter(
                    $bData['azImportBlocked'],
                    static fn($k): bool => !is_string($k) || !str_starts_with($k, $sperrPrefix)
                        || !empty($vorhandeneIds[(int)substr($k, strlen($sperrPrefix))])
                ));
                if (count($sperren) !== count($bData['azImportBlocked'])) {
                    $bData['azImportBlocked'] = $sperren;
                    $p['changed'] = true;
                }
            }

            $ids   = $desiredIds[$bId] ?? [];
            $fuzzy = $desiredFuzzy[$bId] ?? [];
            foreach ((isset($bData['arbeitszeit']) && is_array($bData['arbeitszeit'])) ? $bData['arbeitszeit'] : [] as $pos => $a) {
                $isAuto = is_array($a) && ($a['autoImport'] ?? false);
                $zu     = $isAuto ? (string)($a['zeitUser'] ?? '') : '';
                if ($zu !== '') {
                    // Verknüpfte Position: gehört eindeutig einem Benutzer, unabhängig vom Kürzel.
                    $isAutoByUser = strcasecmp($zu, $username) === 0;
                } else {
                    // Legacy ohne Link: nur bei eindeutigem Kürzel zuordenbar.
                    $isAutoByUser = $isAuto && ($a['erstelltVon'] ?? '') === $kuerzel && !$ambiguous;
                }
                $aktion = 'keep';
                if ($isAutoByUser) {
                    $eid = isset($a['zeitEntryId']) ? (int)$a['zeitEntryId'] : 0;
                    if ($eid > 0) {
                        if (isset($mehrdeutig[$eid])) {
                            $aktion = ($p['weit'] || !empty($ids[$eid])) ? 'keep' : 'remove';
                        } elseif (!isset($eintragProjekt[$eid])) {
                            // Zeiteintrag gelöscht bzw. keine Arbeit auf einem Projekt mehr.
                            $aktion = 'remove';
                        } else {
                            $aktion = 'defer';
                            $kandidaten[$eid][] = [$bId, $pos];
                        }
                    } elseif (!$p['weit']) {
                        // Legacy ohne Link: Fuzzy-Multiset-Abgleich.
                        $key = ($a['datum'] ?? '') . '|' . number_format((float)($a['stunden'] ?? 0), 2, '.', '');
                        if (($fuzzy[$key] ?? 0) > 0) { $fuzzy[$key]--; } else { $aktion = 'remove'; }
                    }
                }
                $p['plan'][$pos] = ['a' => $a, 'aktion' => $aktion, 'ziel' => null];
            }
            unset($bData);
        }
        unset($p);

        // Schritt 2: je Zeiteintrag genau eine Buchung – im Projekt des Eintrags. Eine Buchung
        // im falschen Projekt wird mit allen Werten (auch Handänderungen) dorthin verschoben
        // statt neu angelegt; überzählige Kopien werden entfernt.
        foreach ($kandidaten as $eid => $liste) {
            $ziel = $eintragProjekt[$eid];
            if (!isset($projekte[$ziel])) {
                // Projekt des Eintrags archiviert oder nicht mehr vorhanden: wie bisher – in
                // betroffenen Projekten entfernen, nur über die Suche gefundene unverändert lassen.
                foreach ($liste as [$bId, $pos]) {
                    $projekte[$bId]['plan'][$pos]['aktion'] = $projekte[$bId]['weit'] ? 'keep' : 'remove';
                }
                continue;
            }
            $sperrenZiel = $projekte[$ziel]['data']['azImportBlocked'] ?? [];
            if (is_array($sperrenZiel) && in_array($sperrPrefix . $eid, $sperrenZiel, true)) {
                // Im Projekt des Eintrags bewusst gelöscht: dort nichts ändern. Kopien in bisher
                // abgeglichenen Projekten entfernen; nur über die Suche gefundene bleiben
                // unangetastet (im Zweifel nicht bereinigen statt löschen).
                foreach ($liste as [$bId, $pos]) {
                    $projekte[$bId]['plan'][$pos]['aktion'] = ($bId === $ziel || $projekte[$bId]['weit']) ? 'keep' : 'remove';
                }
                continue;
            }
            $imZiel   = array_values(array_filter($liste, static fn(array $k): bool => $k[0] === $ziel));
            $gewinner = $this->besteKopie($imZiel ?: $liste, $projekte, $eintragWerte[$eid] ?? null);
            foreach ($liste as $k) {
                [$bId, $pos] = $k;
                if ($k === $gewinner) {
                    $projekte[$bId]['plan'][$pos]['aktion'] = $bId === $ziel ? 'keep' : 'move';
                    $projekte[$bId]['plan'][$pos]['ziel']   = $ziel;
                } else {
                    $projekte[$bId]['plan'][$pos]['aktion'] = 'remove';
                }
            }
        }

        // Schritt 3: anwenden und geänderte Projekte schreiben.
        $verschoben = []; // ziel => list<booking>
        foreach ($projekte as $bId => &$p) {
            if (!$p['plan']) continue;
            $neu = [];
            foreach ($p['plan'] as $e) {
                if ($e['aktion'] === 'remove') { $removed++; $p['changed'] = true; continue; }
                if ($e['aktion'] === 'move')   { $verschoben[$e['ziel']][] = $e['a']; $p['changed'] = true; continue; }
                $neu[] = $e['a'];
            }
            $p['data']['arbeitszeit'] = $neu;
        }
        unset($p);
        foreach ($verschoben as $ziel => $buchungen) {
            $zielData = &$projekte[$ziel]['data'];
            if (!isset($zielData['arbeitszeit']) || !is_array($zielData['arbeitszeit'])) $zielData['arbeitszeit'] = [];
            foreach ($buchungen as $a) {
                $maxId = 0;
                foreach ($zielData['arbeitszeit'] as $x) $maxId = max($maxId, (int)($x['id'] ?? 0));
                $a['id'] = max($maxId + 1, (int)($zielData['nextAzId'] ?? 1));
                $zielData['nextAzId'] = $a['id'] + 1;
                array_unshift($zielData['arbeitszeit'], $a);
            }
            unset($zielData);
            $projekte[$ziel]['changed'] = true;
        }

        $upd = $this->db->prepare("UPDATE baustellen SET data = ? WHERE id = ?");
        foreach ($projekte as $bId => $p) {
            if (!$p['changed']) continue;
            $upd->execute([json_encode($p['data'], JSON_UNESCAPED_UNICODE), $bId]);
            $geschrieben = true;
        }
        return ['removed' => $removed, 'written' => $geschrieben];
    }

    /**
     * Wählt unter mehreren verknüpften Buchungen desselben Zeiteintrags die zu behaltende:
     * bevorzugt eine im Projekt von Hand geänderte (weicht vom Eintrag ab), sonst eine mit
     * Spiegelfeldern (vom aktuellen Abgleich angelegt), sonst die erste.
     *
     * @param list<array{0:int,1:int}>          $liste
     * @param array<int, array<string, mixed>>   $projekte
     * @param array{stunden: float, datum: string}|null $werte
     * @return array{0:int,1:int}
     */
    public function besteKopie(array $liste, array $projekte, ?array $werte): array
    {
        $buchung = static fn(array $k): array => $projekte[$k[0]]['plan'][$k[1]]['a'];
        if ($werte !== null) {
            foreach ($liste as $k) {
                $a = $buchung($k);
                if (abs((float)($a['stunden'] ?? 0) - $werte['stunden']) >= 0.01 || (string)($a['datum'] ?? '') !== $werte['datum']) {
                    return $k;
                }
            }
        }
        foreach ($liste as $k) {
            if (array_key_exists('zeitStunden', $buchung($k))) return $k;
        }
        return $liste[0];
    }

    /** Prüft, ob ein Kürzel an mehr als einen Benutzer vergeben ist (Altbestand). */
    public function kuerzelIsAmbiguous(string $kuerzel): bool
    {
        if ($kuerzel === '') return true;
        $row = Database::fetchOne($this->db, "SELECT COUNT(*) AS c FROM users WHERE kuerzel = ?", [$kuerzel]);
        return (int)($row['c'] ?? 0) > 1;
    }

    /**
     * Setzt eine abweichende, verknüpfte Projektbuchung auf den Zeiteintrag
     * ("uebernehmen") oder vermerkt die Abweichung als bestätigt ("bestaetigen").
     *
     * @return bool true, wenn die Buchung gefunden und gespeichert wurde
     */
    public function behandleAbweichung(int $bId, array $entry, string $username, string $kategorie, string $aktion): bool
    {
        $row = Database::fetchOne($this->db, "SELECT data FROM baustellen WHERE id = ? AND archiviert = 0", [$bId]);
        if (!$row) return false;
        $data = json_decode((string)$row['data'], true) ?: [];
        $eid  = (int)$entry['id'];

        foreach ($data['arbeitszeit'] ?? [] as $idx => $a) {
            if (BuchungValidator::findLinkedBooking([$a], $eid, $username) === null) continue;

            $booking = &$data['arbeitszeit'][$idx];
            if ($aktion === 'uebernehmen') {
                // Stunden und Datum folgen der Zeiterfassung; Kategorie und Preis nur nach
                // denselben Regeln wie beim Speichern (ein Handpreis bleibt erhalten).
                [$catalogById, $catalogByName] = $this->loadStundenKatalog();
                $sk = $this->katalogEintrag($entry, $kategorie, $catalogById, $catalogByName);
                $booking['stunden'] = (float)$entry['stunden'];
                $booking['datum']   = (string)$entry['datum'];
                $this->folgeKategorie($booking, $sk, self::hatEigeneKategorie($entry), $catalogById, $booking['zeitStundenKatId'] ?? ($booking['stundenKatId'] ?? null));
                $booking['zeitStunden'] = (float)$entry['stunden'];
                $booking['zeitDatum']   = (string)$entry['datum'];
                $this->spiegleKategorie($booking, $sk, self::hatEigeneKategorie($entry));
                unset($booking['abweichungBestaetigt']);
            } else {
                $booking['abweichungBestaetigt'] = [
                    'stunden'     => (float)($booking['stunden'] ?? 0),
                    'datum'       => (string)($booking['datum'] ?? ''),
                    'zeitStunden' => (float)$entry['stunden'],
                    'zeitDatum'   => (string)$entry['datum'],
                ];
            }
            unset($booking);

            $this->db->prepare("UPDATE baustellen SET data = ? WHERE id = ?")
                ->execute([json_encode($data, JSON_UNESCAPED_UNICODE), $bId]);
            return true;
        }
        return false;
    }
}
