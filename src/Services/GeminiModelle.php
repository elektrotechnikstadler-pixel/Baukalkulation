<?php
namespace App\Services;

/**
 * Abruf der für den hinterlegten Gemini-Key verfügbaren Modelle (B6, AP-20261119-sammel-aenderungen).
 *
 * Der HTTP-Abruf ist injizierbar (E-034): Produktiv per curl, in Tests über
 * BK_GEMINI_FAKE_DIR mit aufgezeichneten Antworten (E-037) – kein Test ruft Google auf.
 * Der Key geht nur als Header an Google, nie in eine Antwort an den Client (E-010).
 */
final class GeminiModelle
{
    public const URL = 'https://generativelanguage.googleapis.com/v1beta/models';
    private const MAX_SEITEN = 5;

    /** @param \Closure(string, string): ?array{status:int, body:string} $abruf (URL, Key) → Antwort oder null bei Netzfehler */
    public function __construct(private \Closure $abruf) {}

    public static function standard(): self
    {
        $fake = getenv('BK_GEMINI_FAKE_DIR');
        if (is_string($fake) && $fake !== '') {
            return new self(static fn (string $url, string $key): ?array => self::fakeAbruf($fake, $key));
        }
        return new self(static fn (string $url, string $key): ?array => self::curlAbruf($url, $key));
    }

    /**
     * @return list<string> Modell-IDs ohne Präfix `models/`, nur mit `generateContent`
     * @throws \RuntimeException bei Netz-/HTTP-/Formatfehlern (Text nur fürs Log, E-014)
     */
    public function liste(#[\SensitiveParameter] string $key): array
    {
        $modelle = [];
        $token = '';
        for ($seite = 0; $seite < self::MAX_SEITEN; $seite++) {
            $url = self::URL . '?pageSize=1000' . ($token !== '' ? '&pageToken=' . rawurlencode($token) : '');
            $antwort = ($this->abruf)($url, $key);
            if ($antwort === null) {
                throw new \RuntimeException('Gemini-Modellabruf: keine Verbindung');
            }
            $daten = json_decode($antwort['body'], true);
            if ($antwort['status'] !== 200 || !is_array($daten)) {
                $detail = is_array($daten) ? (string) ($daten['error']['message'] ?? '') : '';
                throw new \RuntimeException('Gemini-Modellabruf: HTTP ' . $antwort['status'] . ($detail !== '' ? ' – ' . strip_tags($detail) : ''));
            }
            foreach (self::ausAntwort($daten) as $m) {
                $modelle[$m] = true;
            }
            $token = (string) ($daten['nextPageToken'] ?? '');
            if ($token === '') {
                break;
            }
        }
        return array_keys($modelle);
    }

    /**
     * @param array<mixed> $daten dekodierte Antwort von `GET …/v1beta/models`
     * @return list<string>
     */
    public static function ausAntwort(array $daten): array
    {
        $out = [];
        foreach ((array) ($daten['models'] ?? []) as $m) {
            if (!is_array($m)) {
                continue;
            }
            $methoden = (array) ($m['supportedGenerationMethods'] ?? []);
            if (!in_array('generateContent', $methoden, true)) {
                continue;
            }
            $name = (string) ($m['name'] ?? '');
            if (str_starts_with($name, 'models/')) {
                $name = substr($name, 7);
            }
            // Nur unkritische Zeichen – der Wert landet als Pfadsegment in der Scan-URL
            if ($name !== '' && preg_match('/^[A-Za-z0-9._-]{1,100}$/', $name)) {
                $out[] = $name;
            }
        }
        return array_values(array_unique($out));
    }

    /** @return ?array{status:int, body:string} */
    private static function curlAbruf(string $url, #[\SensitiveParameter] string $key): ?array
    {
        if (!function_exists('curl_init')) {
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER     => ['x-goog-api-key: ' . $key, 'Accept: application/json'],
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $body === false ? null : ['status' => $status, 'body' => (string) $body];
    }

    /**
     * Aufzeichnung `<verzeichnis>/<key>/GET_models.json` ({status, body}); fehlt sie → 404.
     *
     * @return ?array{status:int, body:string}
     */
    private static function fakeAbruf(string $verzeichnis, #[\SensitiveParameter] string $key): ?array
    {
        $ordner = preg_replace('/[^A-Za-z0-9-]/', '', $key) ?? '';
        if ($ordner === 'fake-offline') {
            return null;
        }
        $datei = rtrim($verzeichnis, '/\\') . '/' . $ordner . '/GET_models.json';
        if ($ordner === '' || !is_file($datei)) {
            return ['status' => 404, 'body' => '{"error":{"message":"fake: keine Aufzeichnung"}}'];
        }
        $daten = json_decode((string) file_get_contents($datei), true);
        if (!is_array($daten)) {
            return ['status' => 500, 'body' => ''];
        }
        $body = $daten['body'] ?? '';
        return [
            'status' => (int) ($daten['status'] ?? 200),
            'body'   => is_string($body) ? $body : (string) json_encode($body, JSON_UNESCAPED_UNICODE),
        ];
    }
}
