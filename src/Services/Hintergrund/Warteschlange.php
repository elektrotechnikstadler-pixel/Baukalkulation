<?php

declare(strict_types=1);

namespace App\Services\Hintergrund;

/**
 * AP-06: Persistente Warteschlange für Hintergrundaufträge (Tabelle hintergrund_auftraege).
 *
 * Status: wartend → laufend → fertig | fehlgeschlagen | abgebrochen. Wiederholbare Fehler gehen mit exponentiellem
 * Abstand zurück auf „wartend“, bis maxVersuche erreicht ist. Große Eingaben (z. B. Belegbilder) liegen als Datei
 * in DATA_DIR/hintergrund/ statt in der DB und werden nach Erfolg bzw. beim Aufräumen gelöscht.
 */
final class Warteschlange
{
    public const OFFEN_MAX_PRO_NUTZER = 5;
    public const AUFBEWAHRUNG_TAGE = 7;
    private const PAYLOAD_DB_MAX = 65_536;
    public const OFFEN = ['wartend', 'laufend'];
    public const ENDE = ['fertig', 'fehlgeschlagen', 'abgebrochen'];

    public function __construct(private readonly \PDO $db, private readonly string $verzeichnis) {}

    public static function standard(\PDO $db): self
    {
        return new self($db, rtrim(DATA_DIR, '/\\') . '/hintergrund');
    }

    /**
     * Für Handler: einreihen, Arbeiter anstoßen; bei zu vielen offenen Aufträgen HTTP 429.
     * @param array<string,mixed> $payload
     */
    public static function fuerRequest(\PDO $db, string $typ, array $payload): string
    {
        try {
            $id = self::standard($db)->einreihen($typ, $payload, (string)($_SESSION['username'] ?? ''), \App\Services\RequestKontext::id());
        } catch (\OverflowException $e) {
            \jsonOut(['error' => $e->getMessage()], 429);
        }
        Arbeiter::anstossen();
        return $id;
    }

    /** @param array<string,mixed> $payload */
    public function einreihen(string $typ, array $payload, string $von, string $requestId = ''): string
    {
        $aufgabe = Aufgaben::fuer($typ);
        if ($aufgabe === null) {
            throw new \InvalidArgumentException('Unbekannter Auftragstyp: ' . $typ);
        }
        if ($von !== '') {
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM hintergrund_auftraege WHERE angefordertVon = ? AND status IN ('wartend', 'laufend')");
            $stmt->execute([$von]);
            if ((int)$stmt->fetchColumn() >= self::OFFEN_MAX_PRO_NUTZER) {
                throw new \OverflowException('Zu viele laufende Hintergrundaufträge. Bitte warten, bis die bisherigen abgeschlossen sind.');
            }
        }
        $id = bin2hex(random_bytes(16));
        $json = (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > self::PAYLOAD_DB_MAX) {
            if (!is_dir($this->verzeichnis) && !@mkdir($this->verzeichnis, 0750, true) && !is_dir($this->verzeichnis)) {
                throw new \RuntimeException('Verzeichnis für Hintergrundaufträge nicht anlegbar.');
            }
            if (file_put_contents($this->datei($id), $json, LOCK_EX) === false) {
                throw new \RuntimeException('Auftragsdaten konnten nicht gespeichert werden.');
            }
            $json = '{"_datei":true}';
        }
        $jetzt = self::jetzt();
        $this->db->prepare(
            'INSERT INTO hintergrund_auftraege (id, typ, status, erstelltAm, aktualisiertAm, maxVersuche, angefordertVon, requestId, payload)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$id, $typ, 'wartend', $jetzt, $jetzt, max(1, $aufgabe->maxVersuche()), $von, mb_substr($requestId, 0, 64), $json]);
        return $id;
    }

    /** @return array<string,mixed>|null */
    public function laden(string $id): ?array
    {
        if (!preg_match('/^[0-9a-f]{32}$/', $id)) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT * FROM hintergrund_auftraege WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : null;
    }

    /** @return array<string,mixed> */
    public function payload(string $id): array
    {
        $row = $this->laden($id);
        if ($row === null) {
            return [];
        }
        $daten = json_decode((string)$row['payload'], true);
        if (is_array($daten) && ($daten['_datei'] ?? false) === true) {
            $datei = $this->datei($id);
            $daten = is_file($datei) ? json_decode((string)file_get_contents($datei), true) : null;
        }
        return is_array($daten) ? $daten : [];
    }

    /** @return list<string> fällige wartende Aufträge, älteste zuerst */
    public function faellige(int $anzahl): array
    {
        $stmt = $this->db->prepare(
            "SELECT id FROM hintergrund_auftraege WHERE status = 'wartend' AND naechsterVersuchAm <= ? ORDER BY erstelltAm, id LIMIT " . max(1, $anzahl)
        );
        $stmt->execute([self::jetzt()]);
        return array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function anzahlFaellig(): int
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM hintergrund_auftraege WHERE status = 'wartend' AND naechsterVersuchAm <= ?");
        $stmt->execute([self::jetzt()]);
        return (int)$stmt->fetchColumn();
    }

    /** Atomar übernehmen – nur ein Arbeiter gewinnt. */
    public function annehmen(string $id): bool
    {
        $jetzt = self::jetzt();
        $stmt = $this->db->prepare(
            "UPDATE hintergrund_auftraege SET status = 'laufend', gestartetAm = ?, aktualisiertAm = ?, versuche = versuche + 1,
                    fortschritt = 0, fortschrittText = '' WHERE id = ? AND status = 'wartend' AND abbrechen = 0"
        );
        $stmt->execute([$jetzt, $jetzt, $id]);
        return $stmt->rowCount() === 1;
    }

    /** @param array<string,mixed> $ergebnis */
    public function erfolg(string $id, array $ergebnis): void
    {
        $jetzt = self::jetzt();
        $this->db->prepare(
            "UPDATE hintergrund_auftraege SET status = 'fertig', fortschritt = 100, beendetAm = ?, aktualisiertAm = ?, ergebnis = ?,
                    payload = '{}', fehlerCode = '', meldung = '' WHERE id = ? AND status = 'laufend'"
        )->execute([$jetzt, $jetzt, (string)json_encode($ergebnis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $id]);
        $this->dateiLoeschen($id);
    }

    /**
     * Fehlschlag eines laufenden Auftrags. Wiederholbar + Versuche übrig → wieder „wartend“ mit Abstand
     * (BK_HINTERGRUND_WARTEZEIT_SEK · 2^(Versuch-1), Standard 30 s).
     * @param array<string,mixed> $ergebnis
     */
    public function fehler(string $id, string $code, string $meldung, bool $wiederholbar, array $ergebnis = []): void
    {
        $row = $this->laden($id);
        if ($row === null || $row['status'] !== 'laufend') {
            return;
        }
        $jetzt = self::jetzt();
        $versuche = (int)$row['versuche'];
        $ergebnisJson = (string)json_encode($ergebnis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($wiederholbar && $versuche < (int)$row['maxVersuche'] && (int)$row['abbrechen'] === 0) {
            $basis = getenv('BK_HINTERGRUND_WARTEZEIT_SEK');
            $basis = is_string($basis) && $basis !== '' ? max(0, (int)$basis) : 30;
            $naechster = date('Y-m-d H:i:s', time() + $basis * (2 ** max(0, $versuche - 1)));
            $this->db->prepare(
                "UPDATE hintergrund_auftraege SET status = 'wartend', naechsterVersuchAm = ?, aktualisiertAm = ?, fehlerCode = ?, meldung = ?,
                        fortschrittText = ? WHERE id = ? AND status = 'laufend'"
            )->execute([$naechster, $jetzt, $code, mb_substr($meldung, 0, 500), 'Neuer Versuch geplant', $id]);
            return;
        }
        $this->db->prepare(
            "UPDATE hintergrund_auftraege SET status = 'fehlgeschlagen', beendetAm = ?, aktualisiertAm = ?, fehlerCode = ?, meldung = ?, ergebnis = ?
             WHERE id = ? AND status = 'laufend'"
        )->execute([$jetzt, $jetzt, $code, mb_substr($meldung, 0, 500), $ergebnisJson, $id]);
    }

    /** Laufender Auftrag wurde vom Arbeiter beendet (Abbruchwunsch). */
    public function alsAbgebrochen(string $id): void
    {
        $jetzt = self::jetzt();
        $this->db->prepare(
            "UPDATE hintergrund_auftraege SET status = 'abgebrochen', beendetAm = ?, aktualisiertAm = ?, fehlerCode = 'abgebrochen',
                    meldung = 'Vom Benutzer abgebrochen.' WHERE id = ? AND status IN ('wartend', 'laufend')"
        )->execute([$jetzt, $jetzt, $id]);
    }

    /** Abbruch anfordern: wartend → sofort abgebrochen, laufend → Flag, der Arbeiter beendet den Prozess. */
    public function abbrechen(string $id): bool
    {
        $row = $this->laden($id);
        if ($row === null || !in_array($row['status'], self::OFFEN, true)) {
            return false;
        }
        $this->db->prepare('UPDATE hintergrund_auftraege SET abbrechen = 1, aktualisiertAm = ? WHERE id = ?')->execute([self::jetzt(), $id]);
        if ($row['status'] === 'wartend') {
            $this->alsAbgebrochen($id);
        }
        return true;
    }

    /** Fehlgeschlagenen/abgebrochenen Auftrag erneut einreihen (Eingabedaten müssen noch vorhanden sein). */
    public function neustart(string $id): bool
    {
        $row = $this->laden($id);
        if ($row === null || !in_array($row['status'], ['fehlgeschlagen', 'abgebrochen'], true)) {
            return false;
        }
        if (str_contains((string)$row['payload'], '"_datei"') && !is_file($this->datei($id))) {
            return false;
        }
        $stmt = $this->db->prepare(
            "UPDATE hintergrund_auftraege SET status = 'wartend', versuche = 0, abbrechen = 0, naechsterVersuchAm = '', gestartetAm = '',
                    beendetAm = '', fortschritt = 0, fortschrittText = '', fehlerCode = '', meldung = '', ergebnis = '{}', aktualisiertAm = ?
             WHERE id = ? AND status IN ('fehlgeschlagen', 'abgebrochen')"
        );
        $stmt->execute([self::jetzt(), $id]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Aufträge, die „laufend“ blieben, obwohl ihr Zeitlimit lange vorbei ist (Arbeiter/Server abgestürzt),
     * als Fehler abschließen bzw. – wenn wiederholbar – neu einplanen.
     */
    public function haengendeAufraeumen(int $toleranzSek = 120): int
    {
        $n = 0;
        $stmt = $this->db->query("SELECT id, typ, gestartetAm FROM hintergrund_auftraege WHERE status = 'laufend'");
        foreach ($stmt !== false ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [] as $row) {
            $aufgabe = Aufgaben::fuer((string)$row['typ']);
            $limit = ($aufgabe?->zeitlimitSekunden() ?? 300) + $toleranzSek;
            $start = strtotime((string)$row['gestartetAm']);
            if ($start !== false && $start + $limit < time()) {
                $this->fehler((string)$row['id'], 'haengend', 'Der Auftrag wurde unterbrochen (Server-Neustart oder Absturz).', true);
                $n++;
            }
        }
        return $n;
    }

    /** Abgeschlossene Aufträge nach AUFBEWAHRUNG_TAGE löschen, verwaiste Eingabedateien entfernen. */
    public function aufraeumen(): int
    {
        $grenze = date('Y-m-d H:i:s', time() - self::AUFBEWAHRUNG_TAGE * 86400);
        $stmt = $this->db->prepare("SELECT id FROM hintergrund_auftraege WHERE status IN ('fertig', 'fehlgeschlagen', 'abgebrochen') AND beendetAm < ?");
        $stmt->execute([$grenze]);
        $ids = array_map('strval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
        foreach ($ids as $id) {
            $this->db->prepare('DELETE FROM hintergrund_auftraege WHERE id = ?')->execute([$id]);
            $this->dateiLoeschen($id);
        }
        foreach (glob($this->verzeichnis . '/*.json') ?: [] as $datei) {
            $id = basename($datei, '.json');
            if ($this->laden($id) === null && filemtime($datei) < time() - 3600) {
                @unlink($datei);
            }
        }
        return count($ids);
    }

    /**
     * Für Anzeige/API: Zeile ohne Eingabedaten; Ergebnis nur bei „fertig“ bzw. Teilergebnis bei Fehlschlag.
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    public static function oeffentlich(array $row, bool $mitErgebnis = true): array
    {
        $aus = [
            'id'              => (string)$row['id'],
            'typ'             => (string)$row['typ'],
            'bezeichnung'     => Aufgaben::bezeichnung((string)$row['typ']),
            'status'          => (string)$row['status'],
            'fortschritt'     => (int)$row['fortschritt'],
            'fortschrittText' => (string)$row['fortschrittText'],
            'versuche'        => (int)$row['versuche'],
            'maxVersuche'     => (int)$row['maxVersuche'],
            'erstelltAm'      => (string)$row['erstelltAm'],
            'gestartetAm'     => (string)$row['gestartetAm'],
            'beendetAm'       => (string)$row['beendetAm'],
            'naechsterVersuchAm' => (string)$row['naechsterVersuchAm'],
            'angefordertVon'  => (string)$row['angefordertVon'],
            'requestId'       => (string)$row['requestId'],
            'fehlerCode'      => (string)$row['fehlerCode'],
            'meldung'         => (string)$row['meldung'],
            'abbruchAngefordert' => (int)$row['abbrechen'] === 1,
        ];
        if ($mitErgebnis && in_array($row['status'], ['fertig', 'fehlgeschlagen'], true)) {
            $ergebnis = json_decode((string)$row['ergebnis'], true);
            $aus['ergebnis'] = is_array($ergebnis) ? $ergebnis : [];
        }
        return $aus;
    }

    public static function jetzt(): string
    {
        return date('Y-m-d H:i:s');
    }

    private function datei(string $id): string
    {
        return $this->verzeichnis . '/' . $id . '.json';
    }

    private function dateiLoeschen(string $id): void
    {
        $datei = $this->datei($id);
        if (is_file($datei)) {
            @unlink($datei);
        }
    }
}
