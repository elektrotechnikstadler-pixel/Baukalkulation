<?php
// ============================================================
// Lexware Office – Projekt übertragen (AP-20261126, B4, Modus B)
// ============================================================
// Vorschau ohne API-Aufruf; Senden mit Sperre je Projekt (Token,
// E-003/E-022), Kontoprüfung, Kontakt sicherstellen und nur Entwürfe
// (nie finalize). Rechnungsentwürfe vermerken die abgerechneten
// Positionen (Teilabrechnung ohne Doppelungen).
// ============================================================

namespace App\Modules\Lexoffice;

use App\Database;
use App\Services\ProjektPositionen;

final class LexofficeProjekt
{
    public const APP_URL = 'https://app.lexware.de/permalink/';
    private const SPERRE_SEK = 300;
    private const MAX_BELEGE = 60;
    private const ZEIT_SEK = 20;
    /** Belegstatus, die sich in Lexware nicht mehr ändern (bezahlt, storniert, abgelehnt, gelöscht). */
    public const ENDSTATUS = ['geloescht', 'voided', 'paid', 'paidoff', 'rejected'];

    /**
     * SQL-Bedingung „Beleg kann sich noch ändern“ (automatischer Abgleich, B6): nicht im Endzustand – oder bezahlt,
     * aber das Zahlungsdatum fehlt noch (wird nachgeholt). $a: Tabellenalias mit Punkt oder ''.
     * @return array{0:string, 1:list<string>}
     */
    public static function offenSql(string $a): array
    {
        $platz = implode(',', array_fill(0, count(self::ENDSTATUS), '?'));
        return ["(COALESCE({$a}status, '') NOT IN ({$platz}) OR ({$a}status IN ('paid', 'paidoff') AND COALESCE({$a}bezahltAm, '') = ''))", self::ENDSTATUS];
    }
    /** Lexware-Belegart → API-/Permalink-Pfad */
    private const PFAD = ['quotation' => 'quotations', 'invoice' => 'invoices', 'downpaymentinvoice' => 'down-payment-invoices'];

    public function __construct(private \PDO $db, private LexofficeSync $sync) {}

    /** Vorschau für die Übertragungsmaske. */
    public function vorschau(int $baustelleId, array $auswahlRoh, array $settings): array
    {
        $projekt = $this->projekt($baustelleId);
        $auswahl = LexofficeBeleg::auswahl($auswahlRoh, ($projekt['data']['reverseCharge13b'] ?? false) === true);
        $alle = $this->positionen($baustelleId, $projekt['data']);
        $beleg = LexofficeBeleg::bilden($alle, $auswahl, self::firma($settings));
        $kunde = $projekt['kundeId'] > 0 ? Database::fetchOne($this->db, 'SELECT firma, vorname, nachname, leitwegId FROM kunden WHERE id = ?', [$projekt['kundeId']]) : null;

        $hinweise = [];
        if (!$kunde) {
            $hinweise[] = 'Dem Projekt ist kein Kunde zugeordnet – bitte zuerst einen Kunden wählen.';
        } elseif (trim((string) ($kunde['leitwegId'] ?? '')) !== '') {
            $hinweise[] = 'Der Kunde hat eine Leitweg-ID: für eine XRechnung in Lexware Office am Kontakt hinterlegen.';
        }
        if (array_filter($beleg['positionen'], static fn($p) => $p['ep'] == 0)) {
            $hinweise[] = 'Einige Positionen haben keinen Preis.';
        }
        if (array_filter($beleg['positionen'], static fn($p) => $p['menge'] * $p['ep'] < 0)) {
            $hinweise[] = 'Enthält Gutschrift-Positionen (negative Beträge).';
        }
        if (array_filter($alle, static fn($p) => $p['id'] === '')) {
            $hinweise[] = 'Einige Positionen haben keine feste Nummer und werden nicht als abgerechnet vermerkt.';
        }
        $abweichung = round($beleg['summen']['netto'] - $beleg['positionenNetto'], 2);
        if ($abweichung != 0.0) {
            $hinweise[] = sprintf('Durch das Zusammenfassen weicht der Nettobetrag um %s € von der Summe der Einzelpositionen ab.', number_format($abweichung, 2, ',', '.'));
        }
        $lexKlein = self::lexwareKleinunternehmer($settings);
        if ($lexKlein !== null && $lexKlein !== self::firma($settings)['kleinunternehmer']) {
            $hinweise[] = ($lexKlein ? 'Lexware Office ist als Kleinunternehmer eingerichtet, die Baukalkulation nicht'
                : 'Die Baukalkulation ist als Kleinunternehmer eingerichtet, Lexware Office nicht')
                . ' – Lexware lehnt den Beleg dann ab. Bitte unter Verwaltung → Firma angleichen.';
        }
        $inBeleg = [];
        foreach ($beleg['positionen'] as $p) {
            $inBeleg[$p['art'] . ':' . $p['id']] = true;
        }
        if ($auswahl['belegart'] === 'rechnung' && array_filter($alle, static fn($p) => $p['abgerechnet'] && isset($inBeleg[$p['art'] . ':' . $p['id']]))) {
            $hinweise[] = 'Enthält bereits abgerechnete Positionen – frühere Teilrechnungen werden nicht automatisch abgezogen.';
        }

        return [
            'projekt'    => ['id' => $baustelleId, 'name' => $projekt['name'], 'kunde' => $kunde ? trim(($kunde['firma'] ?: $kunde['vorname'] . ' ' . $kunde['nachname'])) : ''],
            'auswahl'    => $auswahl,
            'positionen' => array_map(static fn($p) => [
                'art' => $p['art'], 'id' => $p['id'], 'bezeichnung' => $p['bezeichnung'], 'menge' => $p['menge'], 'einheit' => $p['einheit'],
                'kategorie' => $p['kategorie'], 'ep' => round($p['ep'], 2), 'betrag' => LexofficeBeleg::betrag($p['menge'], $p['ep']), 'datum' => $p['datum'],
                'abgerechnet' => $p['abgerechnet'], 'imBeleg' => isset($inBeleg[$p['art'] . ':' . $p['id']]),
            ], $alle),
            'lineItems'  => array_map(static fn($li) => $li['type'] === 'custom'
                ? $li + ['betrag' => LexofficeBeleg::betrag($li['quantity'], $li['unitPrice']['netAmount'])] : $li, $beleg['lineItems']),
            'summen'     => $beleg['summen'],
            'taxType'    => $beleg['taxType'],
            'von'        => $beleg['von'],
            'bis'        => $beleg['bis'],
            'hinweise'   => $hinweise,
        ];
    }

    /** Legt das Angebot bzw. den Rechnungsentwurf in Lexware Office an. */
    public function senden(int $baustelleId, array $auswahlRoh, array $settings, bool $trotzdem): array
    {
        $projekt = $this->projekt($baustelleId);
        if ($projekt['kundeId'] <= 0) {
            throw new LexofficeFehler('kein_kunde', 400);
        }
        $auswahl = LexofficeBeleg::auswahl($auswahlRoh, ($projekt['data']['reverseCharge13b'] ?? false) === true);
        $beleg = LexofficeBeleg::bilden($this->positionen($baustelleId, $projekt['data']), $auswahl, self::firma($settings));
        if (!array_filter($beleg['lineItems'], static fn($li) => $li['type'] === 'custom')) {
            throw new LexofficeFehler('keine_positionen', 400);
        }

        $lexId = $this->uebertragen($baustelleId, $projekt['kundeId'], $auswahl, $beleg, $settings, $trotzdem, $this->titel($baustelleId, $auswahl));
        $endpunkt = $auswahl['belegart'] === 'angebot' ? 'quotations' : 'invoices';
        return ['lexId' => $lexId, 'belegart' => $auswahl['belegart'], 'rechnungsart' => $auswahl['belegart'] === 'rechnung' ? $auswahl['rechnungsart'] : '', 'link' => self::APP_URL . $endpunkt . '/edit/' . rawurlencode($lexId), 'summen' => $beleg['summen']];
    }

    /**
     * Angebot der Baukalkulation (Projekt → `angebote[]`) als Angebotsentwurf in Lexware Office anlegen.
     * Gleiche Sperre/Kontaktprüfung wie senden(); der Beleg wird beim Projekt vermerkt (Status-Abgleich wie gehabt).
     */
    public function angebotSenden(int $baustelleId, string $angebotId, array $settings, bool $trotzdem): array
    {
        $projekt = $this->projekt($baustelleId);
        if ($projekt['kundeId'] <= 0) {
            throw new LexofficeFehler('kein_kunde', 400);
        }
        $angebot = self::angebot($projekt['data'], $angebotId);
        if (($angebot['status'] ?? '') === 'angenommen' || !empty($angebot['projektId'])) {
            throw new LexofficeFehler('angebot_angenommen', 409);
        }
        $nr = trim((string) ($angebot['nr'] ?? ''));
        $name = trim((string) ($angebot['name'] ?? ''));
        $auswahl = LexofficeBeleg::auswahl([
            'belegart' => 'angebot', 'ueberschriften' => false, 'nurOffene' => false,
            'einleitung' => trim((string) ($angebot['einleitung'] ?? '')) ?: trim('Unser Angebot ' . $nr . ($name !== '' ? ' – ' . $name : '')),
            'schluss' => (string) ($angebot['schluss'] ?? ''),
        ], ($projekt['data']['reverseCharge13b'] ?? false) === true);
        $beleg = LexofficeBeleg::bilden(ProjektPositionen::ausAngebot($angebot), $auswahl, self::firma($settings));
        if (!array_filter($beleg['lineItems'], static fn($li) => $li['type'] === 'custom')) {
            throw new LexofficeFehler('keine_positionen', 400);
        }

        $lexId = $this->uebertragen($baustelleId, $projekt['kundeId'], $auswahl, $beleg, $settings, $trotzdem, '');
        return ['lexId' => $lexId, 'belegart' => 'angebot', 'link' => self::APP_URL . 'quotations/edit/' . rawurlencode($lexId), 'summen' => $beleg['summen']];
    }

    /**
     * Angenommenes Angebot ist in ein Unterprojekt überführt: Lexware-Angebot samt Folgebelegen (Abschläge,
     * Schlussrechnung) dem Unterprojekt zuordnen. Prüft den gespeicherten Projektstand (Angebot → projektId,
     * Unterprojekt → parentId), damit nur echte Überführungen umgehängt werden.
     */
    public function angebotZuordnen(int $baustelleId, string $angebotId, int $zielId): int
    {
        $projekt = $this->projekt($baustelleId);
        $angebot = self::angebot($projekt['data'], $angebotId);
        $lexId = (string) ($angebot['lexId'] ?? '');
        $ziel = Database::fetchOne($this->db, 'SELECT data FROM baustellen WHERE id = ?', [$zielId]);
        $zielData = $ziel ? (json_decode((string) $ziel['data'], true) ?: []) : [];
        if ($lexId === '' || (int) ($angebot['projektId'] ?? 0) !== $zielId || (int) ($zielData['parentId'] ?? 0) !== $baustelleId) {
            throw new LexofficeFehler('angebot_nicht_ueberfuehrt', 409);
        }
        $org = $this->sync->organisationId();
        $kette = [$lexId];
        $anzahl = 0;
        $upd = $this->db->prepare('UPDATE lexoffice_belege SET baustelleId = ? WHERE lexId = ? AND organisationId = ? AND baustelleId = ?');
        $folge = $this->db->prepare('SELECT lexId FROM lexoffice_belege WHERE vorgaengerLexId = ? AND organisationId = ?');
        for ($i = 0; $i < count($kette) && $i < self::MAX_BELEGE; $i++) {
            $upd->execute([$zielId, $kette[$i], $org, $baustelleId]);
            $anzahl += $upd->rowCount();
            $folge->execute([$kette[$i], $org]);
            foreach ($folge->fetchAll(\PDO::FETCH_COLUMN) as $id) {
                if (!in_array((string) $id, $kette, true)) {
                    $kette[] = (string) $id;
                }
            }
        }
        return $anzahl;
    }

    /**
     * Gemeinsamer Versand (Projekt- und Angebotsbeleg): Konto prüfen, Projekt sperren, Kontakt sicherstellen,
     * Beleg anlegen und vermerken. Nach dem Absenden bleibt die Sperre bei Fehlern als „unklar“ stehen (nie still doppelt).
     */
    private function uebertragen(int $baustelleId, int $kundeId, array $auswahl, array $beleg, array $settings, bool $trotzdem, string $titel): string
    {
        $this->sync->kontoPruefen();
        $token = $this->sperren($baustelleId, $trotzdem);
        $belegGesendet = false;
        try {
            $contactId = $this->sync->kontaktSicherstellen($kundeId);
            $this->sync->rechnungsadresseSicherstellen($kundeId, $contactId);
            $heute = date('Y-m-d');
            $endpunkt = $auswahl['belegart'] === 'angebot' ? 'quotations' : 'invoices';
            $belegGesendet = true;
            $antwort = $this->sync->client()->post('/v1/' . $endpunkt, LexofficeBeleg::anfrage($beleg, $auswahl, $contactId, $heute, $titel));
            $lexId = (string) ($antwort['id'] ?? '');
            if ($lexId === '') {
                throw new LexofficeFehler('nicht_erreichbar', 0, 'Antwort ohne Beleg-ID');
            }
            $this->vermerken($baustelleId, $kundeId, $lexId, $auswahl, $beleg, $heute);
        } catch (LexofficeFehler $e) {
            if ($belegGesendet) {
                $this->sperreBeenden($baustelleId, $token, $e);
            } else {
                $this->entsperren($baustelleId, $token);
            }
            $e->hinweise = LexofficeHinweise::erklaeren($e, [
                'lineItems' => $beleg['lineItems'], 'kundeId' => $kundeId, 'taxType' => $beleg['taxType'],
                'netto' => $beleg['summen']['netto'], 'gesendet' => $belegGesendet,
                'kleinunternehmerBk' => self::firma($settings)['kleinunternehmer'],
                'kleinunternehmerLexware' => self::lexwareKleinunternehmer($settings),
            ]);
            throw $e;
        }
        // Beleg ist angelegt und vermerkt – ein Fehler beim Freigeben darf das Ergebnis nicht verfälschen (E-022).
        try {
            $this->entsperren($baustelleId, $token);
        } catch (\Throwable $e) {
            error_log('[Lexoffice] Sperre für Projekt ' . $baustelleId . ' nicht freigegeben: ' . $e->getMessage());
        }
        return $lexId;
    }

    /** @return array<string,mixed> */
    private static function angebot(array $data, string $angebotId): array
    {
        foreach ((array) ($data['angebote'] ?? []) as $a) {
            if (is_array($a) && (string) ($a['id'] ?? '') === $angebotId && $angebotId !== '') {
                return $a;
            }
        }
        throw new LexofficeFehler('angebot_fehlt', 404);
    }

    /** @return list<array<string,mixed>> Lexware-Belege des Projekts (geprüftes Konto) */
    public function belege(int $baustelleId): array
    {
        $stmt = $this->db->prepare('SELECT lexId, belegart, nummer, datum, netto, brutto, status, bezahltAm, schlussrechnung, rechnungsart FROM lexoffice_belege WHERE baustelleId = ? AND organisationId = ? ORDER BY datum, id');
        $stmt->execute([$baustelleId, $this->sync->organisationId()]);
        return array_map(static function ($b) {
            $b['schlussrechnung'] = (bool) $b['schlussrechnung'];
            $b['netto'] = (float) $b['netto'];
            $b['brutto'] = (float) $b['brutto'];
            return $b + ['link' => self::APP_URL . (self::PFAD[$b['belegart']] ?? 'invoices') . '/view/' . rawurlencode((string) $b['lexId'])];
        }, $stmt->fetchAll(\PDO::FETCH_ASSOC));
    }

    /**
     * Bezahlte Lexware-Rechnungen/-Abschläge je Projekt, **netto** – die Projektsummen der Baukalkulation sind netto
     * (Spiegel, ohne API-Aufruf).
     * @return array<int,float>
     */
    public static function bezahltSummen(\PDO $db, string $organisationId): array
    {
        $stmt = $db->prepare("SELECT baustelleId, SUM(netto) AS summe FROM lexoffice_belege
            WHERE organisationId = ? AND belegart IN ('invoice', 'downpaymentinvoice') AND status IN ('paid', 'paidoff') AND baustelleId IS NOT NULL
            GROUP BY baustelleId");
        $stmt->execute([$organisationId]);
        $out = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['baustelleId']] = round((float) $r['summe'], 2);
        }
        return $out;
    }

    /**
     * Spiegelt die Belege des Projekts aus Lexware Office: Status, Nummer, Beträge, bezahlt am; findet über die
     * Belegkette (relatedVouchers) in Lexware erzeugte Abschlags- und Schlussrechnungen. Nur lesend gegenüber Lexware.
     * Zeitbudget: bricht nach ZEIT_SEK ab (`vollstaendig` = false) – der nächste Abgleich macht weiter.
     * $nurOffene (automatischer Abgleich, B6): Belege im Endzustand nicht erneut abfragen.
     * @return array{belege:list<array<string,mixed>>, neu:int, geprueft:int, vollstaendig:bool}
     */
    public function abgleichen(int $baustelleId, bool $nurOffene = false): array
    {
        $this->sync->kontoPruefen();
        $org = $this->sync->organisationId();
        $ende = microtime(true) + self::ZEIT_SEK;
        // In Lexware gelöschte Entwürfe sind endgültig weg – nicht erneut abfragen.
        [$offen, $offenParam] = $nurOffene ? self::offenSql('') : ['1 = 1', []];
        $stmt = $this->db->prepare("SELECT lexId, belegart, kundeId, bezahltAm, status FROM lexoffice_belege WHERE baustelleId = ? AND organisationId = ?
            AND COALESCE(status, '') <> 'geloescht' AND {$offen} ORDER BY geprueftAm, id");
        $stmt->execute([$baustelleId, $org, ...$offenParam]);
        $warteschlange = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        $gesehen = [];
        $neu = 0;
        $vollstaendig = true;
        for ($i = 0; $i < count($warteschlange); $i++) {
            if ($i >= self::MAX_BELEGE || microtime(true) > $ende) {
                $vollstaendig = false;
                break;
            }
            $b = $warteschlange[$i];
            if (isset($gesehen[$b['lexId']]) || !isset(self::PFAD[$b['belegart']])) {
                continue;
            }
            $gesehen[$b['lexId']] = true;
            try {
                $daten = $this->sync->client()->get('/v1/' . self::PFAD[$b['belegart']] . '/' . rawurlencode((string) $b['lexId']));
            } catch (LexofficeFehler $e) {
                // Nur Entwürfe lassen sich in Lexware löschen: dann Positionen freigeben (AK 11). Ein fehlender
                // fertiggestellter Beleg ist ein Fehler, keine Freigabe (sonst Doppelabrechnung).
                if ($e->httpStatus === 404 && in_array((string) $b['status'], ['draft', ''], true)) {
                    $this->db->prepare("UPDATE lexoffice_belege SET status = 'geloescht', geprueftAm = ? WHERE lexId = ?")->execute([date('c'), $b['lexId']]);
                    continue;
                }
                throw $e;
            }
            $this->spiegeln($b, $daten);
            foreach ((array) ($daten['relatedVouchers'] ?? []) as $rv) {
                $art = (string) ($rv['voucherType'] ?? '');
                $id = (string) ($rv['id'] ?? '');
                if (!in_array($art, ['downpaymentinvoice', 'invoice'], true) || $id === '' || isset($gesehen[$id])) {
                    continue;
                }
                $ins = $this->db->prepare("INSERT INTO lexoffice_belege (lexId, organisationId, belegart, nummer, baustelleId, kundeId, vorgaengerLexId, geprueftAm)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT (lexId) DO NOTHING");
                $ins->execute([$id, $org, $art, (string) ($rv['voucherNumber'] ?? ''), $baustelleId, $b['kundeId'], $b['lexId'], date('c')]);
                if ($ins->rowCount() === 1) {
                    $neu++;
                    $warteschlange[] = ['lexId' => $id, 'belegart' => $art, 'kundeId' => $b['kundeId'], 'bezahltAm' => '', 'status' => ''];
                }
            }
        }
        return ['belege' => $this->belege($baustelleId), 'abgerechnet' => $this->abgerechnet($baustelleId), 'neu' => $neu, 'geprueft' => count($gesehen), 'vollstaendig' => $vollstaendig];
    }

    // ── intern ───────────────────────────────────────────────

    private function spiegeln(array $b, array $daten): void
    {
        $status = (string) ($daten['voucherStatus'] ?? '');
        $schluss = !empty($daten['closingInvoice']);
        $preis = (array) ($daten['totalPrice'] ?? []);
        // Schlussrechnung: nur der noch geforderte Betrag (ohne erhaltene Abschläge) – keine Doppelzählung.
        $brutto = $schluss && isset($preis['claimedGrossAmount']) ? (float) $preis['claimedGrossAmount'] : (float) ($preis['totalGrossAmount'] ?? 0);
        $netto = $schluss ? self::schlussNetto($daten) : (float) ($preis['totalNetAmount'] ?? 0);
        $bezahltAm = (string) ($b['bezahltAm'] ?? '');
        if (in_array($status, ['paid', 'paidoff'], true) && $bezahltAm === '') {
            try {
                $zahlung = $this->sync->client()->get('/v1/payments/' . rawurlencode((string) $b['lexId']));
                $bezahltAm = substr((string) ($zahlung['paidDate'] ?? ''), 0, 10);
            } catch (LexofficeFehler $e) {
                // Zahlungsdatum ist Zusatzinfo – Status und Betrag trotzdem spiegeln, Datum beim nächsten Abgleich.
                error_log('[Lexoffice] Zahlungsdatum ' . $b['lexId'] . ': ' . $e->fehlerCode);
            }
        }
        if (!in_array($status, ['paid', 'paidoff'], true)) {
            $bezahltAm = '';
        }
        $this->db->prepare('UPDATE lexoffice_belege SET status = ?, nummer = ?, datum = ?, netto = ?, brutto = ?, schlussrechnung = ?, bezahltAm = ?, geprueftAm = ? WHERE lexId = ?')
            ->execute([$status, (string) ($daten['voucherNumber'] ?? ''), substr((string) ($daten['voucherDate'] ?? ''), 0, 10),
                round($netto, 2), $brutto, $schluss ? 1 : 0, $bezahltAm, date('c'), $b['lexId']]);
    }

    /** Geforderter Nettobetrag einer Schlussrechnung: Gesamt netto abzüglich der netto erhaltenen Abschläge. */
    private static function schlussNetto(array $daten): float
    {
        $preis = (array) ($daten['totalPrice'] ?? []);
        $netto = (float) ($preis['totalNetAmount'] ?? 0);
        $brutto = (float) ($preis['totalGrossAmount'] ?? 0);
        // Fehlt receivedNetAmount, anteilig über das Verhältnis netto/brutto des Belegs.
        $quote = $brutto != 0.0 ? $netto / $brutto : 1.0;
        foreach ((array) ($daten['downPaymentDeductions'] ?? []) as $abzug) {
            $netto -= isset($abzug['receivedNetAmount']) ? (float) $abzug['receivedNetAmount'] : (float) ($abzug['receivedGrossAmount'] ?? 0) * $quote;
        }
        return $netto;
    }

    private static function firma(array $settings): array
    {
        return [
            'kleinunternehmer' => (bool) ($settings['firma_kleinunternehmer'] ?? false),
            'steuersatz'       => (float) str_replace(',', '.', (string) ($settings['firma_mwst_satz'] ?? '19')),
        ];
    }

    /** Kleinunternehmer laut letzter Verbindungsprüfung (null = unbekannt). */
    private static function lexwareKleinunternehmer(array $settings): ?bool
    {
        $wert = is_array($settings['lexoffice_profil'] ?? null) ? ($settings['lexoffice_profil']['kleinunternehmer'] ?? null) : null;
        return is_bool($wert) ? $wert : null;
    }

    /** @return array{name:string, kundeId:int, data:array<string,mixed>} */
    private function projekt(int $baustelleId): array
    {
        $row = Database::fetchOne($this->db, 'SELECT name, kundeId, data FROM baustellen WHERE id = ?', [$baustelleId]);
        if (!$row) {
            throw new LexofficeFehler('projekt_fehlt', 404);
        }
        $data = json_decode((string) $row['data'], true) ?: [];
        return ['name' => (string) $row['name'], 'kundeId' => (int) ($row['kundeId'] ?? $data['kundeId'] ?? 0), 'data' => $data];
    }

    /**
     * Abgerechnete Projektpositionen: „art:id“ → lexId des Rechnungsentwurfs/der Rechnung. Stornierte und in
     * Lexware gelöschte Belege geben ihre Positionen wieder frei.
     * @return array<string,string>
     */
    public function abgerechnet(int $baustelleId): array
    {
        $stmt = $this->db->prepare('SELECT a.positionArt, a.positionId, a.lexId FROM lexoffice_abrechnung a JOIN lexoffice_belege b ON b.lexId = a.lexId
            WHERE a.baustelleId = ? AND b.organisationId = ? AND b.status NOT IN (?, ?) ORDER BY b.datum, b.id');
        $stmt->execute([$baustelleId, $this->sync->organisationId(), 'voided', 'geloescht']);
        $abgerechnet = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $r) {
            $abgerechnet[$r['positionArt'] . ':' . $r['positionId']] = (string) $r['lexId'];
        }
        return $abgerechnet;
    }

    /** Projektpositionen mit Kennzeichen „bereits in einem Rechnungsentwurf/einer Rechnung“. */
    private function positionen(int $baustelleId, array $data): array
    {
        $abgerechnet = $this->abgerechnet($baustelleId);
        $alle = ProjektPositionen::aus($data, ProjektPositionen::pauschalenKatalog($this->db), ProjektPositionen::stundenKategorien($this->db));
        foreach ($alle as &$p) {
            $p['abgerechnet'] = isset($abgerechnet[$p['art'] . ':' . $p['id']]);
        }
        return $alle;
    }

    /** Belegtitel in Lexware: „Schlussrechnung“ bzw. „n. Teilrechnung“ (gezählt ohne stornierte/gelöschte). */
    private function titel(int $baustelleId, array $auswahl): string
    {
        if ($auswahl['belegart'] !== 'rechnung') {
            return '';
        }
        if ($auswahl['rechnungsart'] === 'schluss') {
            return 'Schlussrechnung';
        }
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM lexoffice_belege WHERE baustelleId = ? AND organisationId = ? AND rechnungsart = 'teil'
            AND COALESCE(status, '') NOT IN ('voided', 'geloescht')");
        $stmt->execute([$baustelleId, $this->sync->organisationId()]);
        return ((int) $stmt->fetchColumn() + 1) . '. Teilrechnung';
    }

    private function vermerken(int $baustelleId, int $kundeId, string $lexId, array $auswahl, array $beleg, string $heute): void
    {
        $belegart = $auswahl['belegart'];
        $this->db->beginTransaction();
        try {
            $this->db->prepare("INSERT INTO lexoffice_belege (lexId, organisationId, belegart, datum, netto, brutto, status, baustelleId, kundeId, rechnungsart, geprueftAm)
                VALUES (?, ?, ?, ?, ?, ?, 'draft', ?, ?, ?, ?)")
                ->execute([$lexId, $this->sync->organisationId(), $belegart === 'angebot' ? 'quotation' : 'invoice', $heute,
                    $beleg['summen']['netto'], $beleg['summen']['brutto'], $baustelleId, $kundeId,
                    $belegart === 'rechnung' ? $auswahl['rechnungsart'] : '', date('c')]);
            if ($belegart === 'rechnung') {
                $ins = $this->db->prepare('INSERT INTO lexoffice_abrechnung (baustelleId, positionArt, positionId, lexId) VALUES (?, ?, ?, ?)');
                $vermerkt = [];
                foreach ($beleg['positionen'] as $p) {
                    $schluessel = $p['art'] . ':' . $p['id'];
                    if ((string) $p['id'] === '' || isset($vermerkt[$schluessel])) {
                        continue;
                    }
                    $vermerkt[$schluessel] = true;
                    $ins->execute([$baustelleId, $p['art'], (string) $p['id'], $lexId]);
                }
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            // Beleg existiert in Lexware bereits – Sperre als unklar stehen lassen, nie still erneut senden.
            error_log('[Lexoffice] Beleg ' . $lexId . ' angelegt, aber nicht vermerkt: ' . $e->getMessage());
            throw new LexofficeFehler('nicht_erreichbar', 0, 'Vermerk fehlgeschlagen');
        }
    }

    private function sperren(int $baustelleId, bool $trotzdem): string
    {
        $token = 'sperre:' . bin2hex(random_bytes(8));
        $jetzt = date('c');
        $org = $this->sync->organisationId();
        $zeile = Database::fetchOne($this->db, "SELECT status, lexId, organisationId, geprueftAm FROM lexoffice_verknuepfung WHERE objektTyp = 'projekt' AND objektId = ?", [(string) $baustelleId]);
        if (!$zeile) {
            try {
                $this->db->prepare("INSERT INTO lexoffice_verknuepfung (objektTyp, objektId, lexId, organisationId, status, geprueftAm) VALUES ('projekt', ?, ?, ?, 'sendet', ?)")
                    ->execute([(string) $baustelleId, $token, $org, $jetzt]);
                return $token;
            } catch (\PDOException $e) {
                throw new LexofficeFehler('laeuft', 409, 'parallele Sperre');
            }
        }
        if ($zeile['status'] === 'sendet' && strtotime((string) $zeile['geprueftAm']) > time() - self::SPERRE_SEK) {
            throw new LexofficeFehler('laeuft', 409);
        }
        if ($zeile['organisationId'] === $org && !$trotzdem) {
            throw new LexofficeFehler('unklar_beleg', 409);
        }
        $upd = $this->db->prepare("UPDATE lexoffice_verknuepfung SET status = 'sendet', lexId = ?, organisationId = ?, fehlerCode = '', geprueftAm = ?
            WHERE objektTyp = 'projekt' AND objektId = ? AND status = ? AND lexId = ?");
        $upd->execute([$token, $org, $jetzt, (string) $baustelleId, $zeile['status'], $zeile['lexId']]);
        if ($upd->rowCount() !== 1) {
            throw new LexofficeFehler('laeuft', 409, 'Sperre verloren');
        }
        return $token;
    }

    private function entsperren(int $baustelleId, string $token): void
    {
        $this->db->prepare("DELETE FROM lexoffice_verknuepfung WHERE objektTyp = 'projekt' AND objektId = ? AND lexId = ?")
            ->execute([(string) $baustelleId, $token]);
    }

    /** Ohne Antwort (Timeout/5xx) bleibt die Sperre als „unklar“ stehen – Neuversand nur bewusst („trotzdem“). */
    private function sperreBeenden(int $baustelleId, string $token, LexofficeFehler $e): void
    {
        if ($e->fehlerCode === 'nicht_erreichbar') {
            $this->db->prepare("UPDATE lexoffice_verknuepfung SET status = 'fehler', fehlerCode = 'nicht_erreichbar' WHERE objektTyp = 'projekt' AND objektId = ? AND lexId = ?")
                ->execute([(string) $baustelleId, $token]);
            return;
        }
        $this->entsperren($baustelleId, $token);
    }
}
