<?php
// ============================================================
// Lexware Office (ehem. lexoffice) – API-Client
// ============================================================
// Drosselung auf < 2 Anfragen/s (Limit der API), einmaliger
// Wiederholversuch bei 429 mit kurzem Retry-After, feste
// Fehlermeldungen für die Oberfläche (E-014) – Details nur ins Log.
// ============================================================

namespace App\Modules\Lexoffice;

final class LexofficeFehler extends \RuntimeException
{
    private const MELDUNGEN = [
        'schluessel_fehlt'     => 'Kein API-Schlüssel für Lexware Office hinterlegt.',
        'schluessel_ungueltig' => 'Der API-Schlüssel wurde von Lexware Office abgelehnt.',
        'tarif'                => 'Der Lexware-Office-Tarif erlaubt keinen Zugriff über die Schnittstelle.',
        'rate_limit'           => 'Lexware Office meldet zu viele Anfragen – bitte später erneut versuchen.',
        'nicht_erreichbar'     => 'Lexware Office ist nicht erreichbar.',
        'nicht_geprueft'       => 'Bitte zuerst die Verbindung zu Lexware Office testen.',
        'anderes_konto'        => 'Der API-Schlüssel gehört zu einem anderen Lexware-Konto als zuletzt geprüft – bitte die Verbindung erneut testen.',
        'mehrdeutig'           => 'In Lexware Office gibt es mehrere passende Kontakte – bitte im Kunden-Abgleich zuordnen.',
        'laeuft'               => 'Die Übertragung läuft bereits – bitte kurz warten.',
        'unklar'               => 'Die letzte Übertragung dieses Kunden blieb ohne Antwort. Bitte in Lexware Office prüfen und im Kunden-Abgleich zuordnen (oder die Verknüpfung lösen, falls dort kein Kontakt entstanden ist).',
        'bereits_verknuepft'   => 'Der Kunde ist bereits mit einem anderen Lexware-Kontakt verknüpft.',
        'keine_positionen'     => 'Keine Positionen zum Übertragen – Auswahl prüfen (evtl. sind alle bereits abgerechnet).',
        'kein_kunde'           => 'Dem Projekt ist kein Kunde zugeordnet.',
        'projekt_fehlt'        => 'Projekt nicht gefunden.',
        'unklar_beleg'         => 'Die letzte Übertragung dieses Projekts blieb ohne Antwort. Bitte in Lexware Office prüfen, ob der Beleg angelegt wurde – erst dann erneut senden.',
        'modus'                => 'Projekte werden nur übertragen, wenn „Rechnungen erzeugen in: Lexware Office“ eingestellt ist.',
        'kunde_fehlt'          => 'Kunde nicht gefunden.',
        'angebot_fehlt'        => 'Angebot nicht gefunden – bitte zuerst speichern.',
        'angebot_angenommen'   => 'Das Angebot ist bereits angenommen und in ein Projekt überführt.',
        'angebot_nicht_ueberfuehrt' => 'Das Angebot ist noch nicht als Projekt gespeichert – bitte kurz warten und erneut versuchen.',
        'fehler'               => 'Lexware Office hat die Anfrage abgelehnt.',
    ];

    /** Für die Oberfläche: Anpassungsvorschläge (LexofficeHinweise), feste Texte. */
    public array $hinweise = [];

    /**
     * @param list<array{feld:string, art:string}> $probleme beanstandete Felder aus der Lexware-Antwort (nur technische Namen)
     * @param string $bereich 'kontakt' | 'beleg' | '' – welche Anfrage abgelehnt wurde
     */
    public function __construct(
        public readonly string $fehlerCode,
        public readonly int $httpStatus = 0,
        string $detail = '',
        public readonly array $probleme = [],
        public readonly string $bereich = '',
        public readonly string $traceId = '',
    ) {
        parent::__construct($detail !== '' ? $detail : $fehlerCode);
    }

    /** Für die Oberfläche: nie Antworttexte oder Ausnahmedetails ausliefern. */
    public function meldung(): string
    {
        return self::MELDUNGEN[$this->fehlerCode] ?? self::MELDUNGEN['fehler'];
    }
}

final class LexofficeClient
{
    private static float $letzterAufruf = 0.0;

    public function __construct(
        private LexofficeTransport $transport,
        #[\SensitiveParameter] private string $schluessel,
        private float $mindestAbstandSek = 0.55,
        private int $maxRetryAfterSek = 3,
    ) {}

    public static function ausEinstellungen(array $settings): self
    {
        $schluessel = (string) ($settings['lexoffice_api_key'] ?? '');
        if ($schluessel === '') {
            throw new LexofficeFehler('schluessel_fehlt');
        }
        $fake = getenv('BK_LEXOFFICE_FAKE_DIR');
        if (is_string($fake) && $fake !== '') {
            $log = defined('DATA_DIR') ? DATA_DIR . 'lexoffice-fake.jsonl' : '';
            return new self(new FakeTransport($fake, $schluessel, $log), $schluessel, 0.0);
        }
        return new self(new CurlTransport(), $schluessel);
    }

    /** @return array<string,mixed> */
    public function get(string $pfad): array
    {
        return $this->anfrage('GET', $pfad, null);
    }

    /**
     * @param array<string,mixed> $daten
     * @return array<string,mixed>
     */
    public function post(string $pfad, array $daten): array
    {
        return $this->anfrage('POST', $pfad, $daten);
    }

    /**
     * @param array<string,mixed> $daten
     * @return array<string,mixed>
     */
    public function put(string $pfad, array $daten): array
    {
        return $this->anfrage('PUT', $pfad, $daten);
    }

    public static function codeFuerStatus(int $status): string
    {
        return match (true) {
            $status === 401, $status === 403 => 'schluessel_ungueltig',
            $status === 402                  => 'tarif',
            $status === 429                  => 'rate_limit',
            $status === 0, $status >= 500    => 'nicht_erreichbar',
            default                          => 'fehler',
        };
    }

    /**
     * @param array<string,mixed>|null $daten
     * @return array<string,mixed>
     */
    private function anfrage(string $methode, string $pfad, ?array $daten): array
    {
        $header = [
            'Authorization: Bearer ' . $this->schluessel,
            'Accept: application/json',
            'Content-Type: application/json',
        ];
        $body = $daten === null ? null : json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        for ($versuch = 0; ; $versuch++) {
            $this->drosseln();
            $antwort = $this->transport->senden($methode, $pfad, $header, $body);
            $status = $antwort['status'];
            if ($status === 429 && $versuch === 0) {
                $warten = (int) ($antwort['headers']['retry-after'] ?? 1);
                if ($warten <= $this->maxRetryAfterSek) {
                    if ($warten > 0) {
                        sleep($warten);
                    }
                    continue;
                }
            }
            if ($status >= 200 && $status < 300) {
                $json = json_decode($antwort['body'], true);
                return is_array($json) ? $json : [];
            }
            // Fürs Log nur Pfad ohne Query (E-Mail/Name) und beanstandete Felder – keine Personendaten.
            $probleme = self::probleme($antwort['body']);
            $pfadOhneQuery = explode('?', $pfad)[0];
            $bereich = match (true) {
                str_starts_with($pfadOhneQuery, '/v1/contacts')                                         => 'kontakt',
                str_starts_with($pfadOhneQuery, '/v1/quotations'), str_starts_with($pfadOhneQuery, '/v1/invoices') => 'beleg',
                default                                                                                => '',
            };
            $liste = array_map(static fn($p) => $p['art'] . '@' . $p['feld'], array_slice($probleme, 0, 5));
            $traceId = self::traceId($antwort['body'], $antwort['headers'] ?? []);
            $texte = $status >= 400 && $status < 500 ? self::meldungstexte($antwort['body']) : '';
            throw new LexofficeFehler(self::codeFuerStatus($status), $status,
                "{$methode} {$pfadOhneQuery} → HTTP {$status}" . ($liste ? ' [' . implode(', ', $liste) . ']' : '')
                . ($traceId !== '' ? " trace={$traceId}" : '') . ($texte !== '' ? " – Lexware: {$texte}" : ''),
                $probleme, $bereich, $traceId);
        }
    }

    /**
     * Beanstandete Felder aus beiden Fehlerformaten von Lexware: alt `IssueList[{i18nKey, source}]` (Kontakte),
     * neu `details[{violation, field}]` (Angebote/Rechnungen). Freitexte (`message`) werden nie übernommen (E-014).
     * @return list<array{feld:string, art:string}>
     */
    public static function probleme(string $body): array
    {
        $json = json_decode($body, true);
        if (!is_array($json)) {
            return [];
        }
        $roh = [];
        foreach ((array) ($json['IssueList'] ?? []) as $i) {
            $roh[] = [(string) ($i['source'] ?? ''), (string) ($i['i18nKey'] ?? '')];
        }
        foreach ((array) ($json['details'] ?? []) as $d) {
            $roh[] = [(string) ($d['field'] ?? ''), (string) ($d['violation'] ?? '')];
        }
        $out = [];
        foreach (array_slice($roh, 0, 10) as [$feld, $art]) {
            // Leerzeichen nur im bekannten Ausdruck „company and person“ – sonst könnten Freitexte durchrutschen.
            $erlaubt = trim($feld) === 'company and person' ? '/[^a-z ]/' : '/[^A-Za-z0-9_.\[\]]/';
            $out[] = [
                'feld' => mb_substr((string) preg_replace($erlaubt, '', trim($feld)), 0, 100),
                'art'  => mb_substr((string) preg_replace('/[^A-Za-z0-9_]/', '', $art), 0, 50),
            ];
        }
        return $out;
    }

    /** Fehler-ID von Lexware (für Support-Anfragen), nur technische Zeichen. */
    public static function traceId(string $body, array $headers = []): string
    {
        $json = json_decode($body, true);
        $id = is_array($json) ? (string) ($json['traceId'] ?? $json['requestId'] ?? '') : '';
        if ($id === '') {
            $headers = array_change_key_case($headers);
            $id = (string) ($headers['x-trace-id'] ?? $headers['x-request-id'] ?? '');
        }
        return mb_substr((string) preg_replace('/[^A-Za-z0-9\-]/', '', $id), 0, 64);
    }

    /**
     * Fehlertexte aus der Lexware-Antwort – nur fürs Server-Log, nie für die Oberfläche (E-014).
     * Liefert auch bei unbekanntem Format etwas, damit Ablehnungen ohne Feldangabe nachvollziehbar sind.
     */
    public static function meldungstexte(string $body): string
    {
        $json = json_decode($body, true);
        $texte = [];
        if (is_array($json)) {
            foreach (['error', 'message'] as $k) {
                if (is_scalar($json[$k] ?? null)) {
                    $texte[] = (string) $json[$k];
                }
            }
            foreach (array_merge((array) ($json['details'] ?? []), (array) ($json['IssueList'] ?? [])) as $d) {
                if (is_array($d)) {
                    $texte[] = implode(' ', array_filter(array_map(static fn($v) => is_scalar($v) ? (string) $v : '', $d)));
                }
            }
            if ($texte === []) {
                $texte[] = 'Schlüssel: ' . implode(',', array_map('strval', array_keys($json)));
            }
        } elseif (trim($body) !== '') {
            $texte[] = $body;
        }
        $text = (string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', implode(' | ', $texte));
        return mb_substr(trim($text), 0, 800);
    }

    private function drosseln(): void
    {
        if ($this->mindestAbstandSek <= 0) {
            return;
        }
        $warten = self::$letzterAufruf + $this->mindestAbstandSek - microtime(true);
        if ($warten > 0) {
            usleep((int) ($warten * 1_000_000));
        }
        self::$letzterAufruf = microtime(true);
    }
}
