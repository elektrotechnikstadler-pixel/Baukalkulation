<?php

declare(strict_types=1);

namespace App\Services\Hintergrund\Aufgaben;

use App\Auth;
use App\Services\Hintergrund\Aufgabe;
use App\Services\Hintergrund\AufgabeFehler;
use App\Services\Hintergrund\Fortschritt;
use App\Services\KiBelegScan;

/** KI-Belegerkennung; der API-Key wird erst im Hintergrundprozess aus den Einstellungen gelesen (nie im Auftrag gespeichert). */
final class KiBelegScanAufgabe implements Aufgabe
{
    public function zeitlimitSekunden(): int
    {
        return 150;
    }

    public function maxVersuche(): int
    {
        return 3;
    }

    public function ausfuehren(\PDO $db, array $payload, Fortschritt $fortschritt): array
    {
        $mimeType = (string)($payload['mimeType'] ?? '');
        $data = (string)($payload['data'] ?? '');
        if (KiBelegScan::eingabeFehler($mimeType, $data) !== null) {
            throw new AufgabeFehler('eingabe', 'Die Belegdaten sind nicht mehr vorhanden oder ungültig.');
        }
        $settings = Auth::loadSettings($db);
        $apiKey = trim((string)($settings['gemini_api_key'] ?? ''));
        if ($apiKey === '') {
            throw new AufgabeFehler('kein_key', 'Kein Gemini API-Key konfiguriert. Bitte unter Einstellungen → KI hinterlegen.');
        }
        $model = trim((string)($payload['model'] ?? '')) ?: trim((string)($settings['gemini_model'] ?? 'gemini-2.5-flash-lite'));
        $fortschritt->melden(10, 'Beleg wird von der KI analysiert …');
        $ergebnis = KiBelegScan::analysieren($apiKey, $model, $mimeType, $data);
        $fortschritt->melden(100, count($ergebnis['items']) . ' Positionen erkannt');
        return $ergebnis;
    }
}
