<?php

namespace App\Modules\Vde0100;

use App\Auth;

/** KI-Erkennung eines Verteilers per Foto und Übernahme in den Baum (aus Module.php herausgelöst, AP-08). */
final class VerteilerKiAktionen extends Basis
{
    public function verteilerKiScan(): void
    {
        $settings = Auth::loadSettings($this->db);
        $apiKey   = trim((string)($settings['gemini_api_key'] ?? ''));
        $model    = trim((string)($settings['gemini_model']   ?? 'gemini-2.5-flash-lite'));
        if ($apiKey === '') {
            \jsonOut(['error' => 'Kein Gemini API-Key konfiguriert. Bitte unter Einstellungen → KI hinterlegen.'], 400);
        }

        $mimeType = trim((string)($this->body['mimeType'] ?? ''));
        $data     = (string)($this->body['data'] ?? '');
        // v3.0.37: auch (mehrseitige) PDF-Verteilerpläne – Gemini verarbeitet PDFs nativ.
        $allowed  = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'];
        if (!in_array($mimeType, $allowed, true)) {
            \jsonOut(['error' => 'Nur Fotos oder PDF erlaubt (JPG, PNG, WEBP, GIF, PDF).'], 400);
        }
        if ($data === '') \jsonOut(['error' => 'Keine Datei übermittelt.'], 400);
        if (strlen($data) > 14_000_000) \jsonOut(['error' => 'Datei zu groß (max. 10 MB).'], 400);
        // Nur Base64-Zeichen erlaubt (OWASP Input Validation)
        if (!preg_match('/^[A-Za-z0-9+\/=]+$/', $data)) {
            \jsonOut(['error' => 'Ungültige Dateidaten (kein gültiges Base64).'], 400);
        }

        $verteilerSchema = '{ "bezeichnung": String, "nennstrom": Zahl|null, "rcd_gruppen": [ { "bezeichnung": String,'
            . ' "ohne_rcd": Boolean, "nennstrom": Zahl|null, "nennfehlerstrom": Zahl|null, "typ": String, "sicherungen": [ { "bezeichnung": String,'
            . ' "typ": String, "nennstrom": Zahl|null, "leiterquerschnitt": String } ] } ] }';
        $prompt = 'Analysiere dieses Dokument. Es ist entweder ein Foto eines elektrischen Verteilers / Unterverteilers /'
            . ' Baustromverteilers oder ein (ggf. mehrseitiger) Verteilerplan bzw. Stromlaufplan/Übersichtsschaltplan als PDF.'
            . ' Extrahiere den Aufbau ALLER enthaltenen Verteiler. Antworte ausschließlich mit einem JSON-Objekt (kein Markdown,'
            . ' kein zusätzlicher Text) mit folgender Struktur: { "verteiler": [ ' . $verteilerSchema . ' ] }.'
            . ' Lege für jeden eigenständigen Verteiler (z.B. Hauptverteilung, UV EG, UV OG) genau einen Eintrag in "verteiler" an.'
            . ' Erstreckt sich ein Verteiler über mehrere Seiten, fasse ihn zu EINEM Eintrag zusammen.'
            . ' "bezeichnung" des Verteilers: Beschriftung/Planbezeichnung, Typenschild-Angabe oder eine sinnvolle Kurzbeschreibung'
            . ' (z.B. "Baustromverteiler"), leerer String wenn nichts erkennbar.'
            . ' "nennstrom" des Verteilers ist die Haupteinspeisung/-sicherung in Ampere, null wenn nicht erkennbar.'
            . ' "rcd_gruppen": eine Gruppe je FI/RCD-Schutzschalter (auch FI/LS-Kombination) im Verteiler.'
            . ' "bezeichnung" der Gruppe z.B. "FI 40A/30mA Typ A" oder die Betriebsmittelkennzeichnung (z.B. "-F1").'
            . ' "nennstrom" (A) und "nennfehlerstrom" (mA) des FI,'
            . ' "typ" ist der FI-Typ (z.B. "A", "B", "AC", "F"), leerer String wenn nicht erkennbar. "ohne_rcd" ist dann false.'
            . ' Abgänge OHNE vorgeschalteten FI fasse in einer zusätzlichen Gruppe'
            . ' "bezeichnung":"Abgänge ohne RCD", "ohne_rcd": true zusammen (nennstrom/nennfehlerstrom dann null, typ leer).'
            . ' "sicherungen" sind die einzelnen Leitungsschutzschalter/Stromkreise unterhalb eines FI:'
            . ' "bezeichnung" (Beschriftung/Verwendungszweck bzw. Stromkreisbezeichnung, sonst z.B. "B16"), "typ" (z.B. "LS", "NH", "Sonstige"),'
            . ' "nennstrom" in Ampere (z.B. 16 für B16), "leiterquerschnitt" in mm² als String (z.B. "2,5" aus "NYM-J 3x2,5"),'
            . ' leerer String wenn nicht erkennbar.'
            . ' Wenn kein Verteiler erkennbar ist, gib { "verteiler": [] } zurück.';

        $payload = [
            'contents' => [[
                'parts' => [
                    ['inlineData' => ['mimeType' => $mimeType, 'data' => $data]],
                    ['text'       => $prompt],
                ],
            ]],
            'generationConfig' => [
                'response_mime_type' => 'application/json',
                'temperature'        => 0.1,
                // Mehrseitige Pläne mit mehreren Verteilern erzeugen deutlich längere Antworten.
                'maxOutputTokens'    => 32768,
            ],
        ];

        $url         = 'https://generativelanguage.googleapis.com/v1beta/models/'
                       . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);
        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $responseBody = $this->callGemini($url, $jsonPayload, $apiKey);
        if ($responseBody === false) {
            \jsonOut(['error' => 'Gemini API nicht erreichbar. Bitte Internetverbindung prüfen.'], 502);
        }

        $resp = json_decode($responseBody, true);
        if (!is_array($resp)) \jsonOut(['error' => 'Ungültige Antwort der KI-API.'], 502);
        if (isset($resp['error'])) {
            $msg = strip_tags((string)($resp['error']['message'] ?? 'Unbekannter API-Fehler'));
            \jsonOut(['error' => 'Gemini-Fehler: ' . $msg], 502);
        }

        // Gemini 2.5+ Thinking-Modelle: ersten Non-Thought-Part verwenden
        $text = '';
        foreach ($resp['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (isset($part['text']) && !($part['thought'] ?? false)) { $text = $part['text']; break; }
        }

        $liste = $this->parseVerteilerKiResponse($text);
        if ($liste === null) {
            \jsonOut(['error' => 'Antwort der KI konnte nicht ausgewertet werden.'], 502);
        }
        $leer = ['bezeichnung' => '', 'nennstrom' => null, 'rcd_gruppen' => []];
        // `verteiler` (erster Eintrag) bleibt für ältere Clients erhalten (E-088),
        // `verteilerListe` enthält alle erkannten Verteiler (mehrseitige PDF-Pläne).
        $antwort = ['ok' => true, 'verteiler' => $liste[0] ?? $leer, 'verteilerListe' => $liste];
        if ($liste === []) {
            $antwort['hint'] = 'Kein Verteiler im Dokument erkannt. Bitte prüfen oder manuell ergänzen.';
        }
        \jsonOut($antwort);
    }

    /**
     * Parst die Gemini-Antwort in eine Liste normalisierter Verteiler (oder null bei Parse-Fehler).
     * Akzeptiert das neue Format `{ "verteiler": [ … ] }` und das alte Einzelobjekt.
     *
     * @return ?list<array{bezeichnung:string, nennstrom:?float, rcd_gruppen:list<array<string,mixed>>}>
     */
    private function parseVerteilerKiResponse(string $text): ?array
    {
        $text = trim($text);
        // Markdown-Fences entfernen, falls KI sie trotzdem liefert
        $text = (string)preg_replace('/^```(?:json)?\s*/i', '', $text);
        $text = (string)preg_replace('/\s*```$/', '', $text);
        $decoded = json_decode(trim($text), true);
        if (!is_array($decoded)) return null;

        if (isset($decoded['verteiler']) && is_array($decoded['verteiler'])) {
            $roh = $decoded['verteiler'];
        } elseif (array_is_list($decoded)) {
            $roh = $decoded;
        } else {
            $roh = [$decoded];
        }

        $liste = [];
        foreach ($roh as $v) {
            if (!is_array($v)) continue;
            $n = $this->normalisiereKiVerteiler($v);
            if ($n['bezeichnung'] === '' && $n['rcd_gruppen'] === []) continue;
            $liste[] = $n;
        }
        return $liste;
    }

    /** @return array{bezeichnung:string, nennstrom:?float, rcd_gruppen:list<array<string,mixed>>} */
    private function normalisiereKiVerteiler(array $decoded): array
    {
        $zahl = static fn($w): ?float => is_scalar($w) && is_numeric(str_replace(',', '.', (string)$w))
            ? (float)str_replace(',', '.', (string)$w) : null;
        $gruppen = [];
        foreach ((array)($decoded['rcd_gruppen'] ?? []) as $rg) {
            if (!is_array($rg)) continue;
            $sicherungen = [];
            foreach ((array)($rg['sicherungen'] ?? []) as $s) {
                if (!is_array($s)) continue;
                $sicherungen[] = [
                    'bezeichnung'       => mb_substr((string)($s['bezeichnung'] ?? ''), 0, 200),
                    'typ'               => mb_substr((string)($s['typ'] ?? ''), 0, 40),
                    'nennstrom'         => $zahl($s['nennstrom'] ?? null),
                    'leiterquerschnitt' => mb_substr((string)($s['leiterquerschnitt'] ?? ''), 0, 20),
                ];
            }
            $bez = mb_substr((string)($rg['bezeichnung'] ?? 'RCD'), 0, 200);
            $nf  = $zahl($rg['nennfehlerstrom'] ?? null);
            $ohneRcd = !empty($rg['ohne_rcd'])
                || ($nf === null && preg_match('/ohne\s*(rcd|fi)|direktabg/i', $bez) === 1);
            $gruppen[] = [
                'bezeichnung'     => $bez,
                'ohne_rcd'        => $ohneRcd,
                'nennstrom'       => $ohneRcd ? null : $zahl($rg['nennstrom'] ?? null),
                'nennfehlerstrom' => $ohneRcd ? null : $nf,
                'typ'             => $ohneRcd ? '' : mb_substr((string)($rg['typ'] ?? ''), 0, 20),
                'sicherungen'     => $sicherungen,
            ];
        }

        return [
            'bezeichnung' => mb_substr((string)($decoded['bezeichnung'] ?? ''), 0, 200),
            'nennstrom'   => $zahl($decoded['nennstrom'] ?? null),
            'rcd_gruppen' => $gruppen,
        ];
    }

    /** HTTP-Call an Gemini (curl mit file_get_contents-Fallback). */
    private function callGemini(string $url, string $payload, #[\SensitiveParameter] string $apiKey = ''): string|false
    {
        // Tests: aufgezeichnete Antwort statt Google (E-037) – <dir>/<key>/POST_vde0100_verteiler.json
        $fake = getenv('BK_GEMINI_FAKE_DIR');
        if (is_string($fake) && $fake !== '') {
            $ordner = preg_replace('/[^A-Za-z0-9-]/', '', $apiKey) ?? '';
            $datei  = rtrim($fake, '/\\') . '/' . $ordner . '/POST_vde0100_verteiler.json';
            if ($ordner === '' || $ordner === 'fake-offline' || !is_file($datei)) {
                return false;
            }
            return (string)file_get_contents($datei);
        }
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 120,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            ]);
            $body = curl_exec($ch);
            curl_close($ch);
            return ($body !== false) ? (string)$body : false;
        }

        $ctx = stream_context_create(['http' => [
            'method'        => 'POST',
            'header'        => "Content-Type: application/json\r\n",
            'content'       => $payload,
            'timeout'       => 120,
            'ignore_errors' => true,
        ]]);
        $r = @file_get_contents($url, false, $ctx);
        return ($r !== false) ? (string)$r : false;
    }

    public function verteilerKiImport(): void
    {
        $gebaeudeId = (int)($this->body['gebaeudeId'] ?? 0);
        $daten      = (array)($this->body['daten'] ?? []);
        if ($gebaeudeId <= 0) \jsonOut(['error' => 'gebaeudeId fehlt.'], 400);
        if (trim((string)($daten['bezeichnung'] ?? '')) === '') {
            \jsonOut(['error' => 'Bezeichnung ist erforderlich.'], 400);
        }

        $gRow = $this->db->prepare("SELECT protokollId FROM vde0100_gebaeude WHERE id=?");
        $gRow->execute([$gebaeudeId]);
        $g = $gRow->fetch(\PDO::FETCH_ASSOC);
        if (!$g) \jsonOut(['error' => 'Gebäude nicht gefunden.'], 404);
        if ($this->isFixiert((int)$g['protokollId'])) \jsonOut(['error' => 'Protokoll ist fixiert.'], 400);

        $verteilerId = $this->baum()->insertVerteilerTree($gebaeudeId, $daten);
        \jsonOut(['ok' => true, 'protokollId' => (int)$g['protokollId'], 'verteilerId' => $verteilerId]);
    }
}
