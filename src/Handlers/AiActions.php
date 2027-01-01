<?php
namespace App\Handlers;

use App\Auth;
use App\Services\GeminiModelle;
use App\Services\Hintergrund\AufgabeFehler;
use App\Services\Hintergrund\Warteschlange;
use App\Services\KiBelegScan;

/**
 * KI-gestützte Dokumentenerkennung (v2.9.21)
 * Analysiert Fotos / PDFs per Gemini API und extrahiert Materialpositionen.
 */
class AiActions
{
    public function __construct(private \PDO $db, private array $body) {}

    // ── scanMaterial ─────────────────────────────────────────
    public function scanMaterial(): void
    {
        Auth::requireAuth();
        // M3 (B2a, 2026-11-19): Kosten-/Externe-API-Aufruf nur mit Material- oder
        // Arbeitszeitrecht (L3) – deckt sich mit dem bestehenden UI-Gate.
        if (!Auth::canDo($this->db, 'canEditMaterial') && !Auth::canDo($this->db, 'canEditArbeitszeit')) {
            \jsonOut(['error' => 'Keine Berechtigung für die KI-Belegerkennung.'], 403);
        }
        // Zustandsändernd/kostenpflichtig – nicht per GET-Link auslösbar (E-015).
        Auth::requirePost();

        $settings = Auth::loadSettings($this->db);
        $apiKey   = trim((string)($settings['gemini_api_key'] ?? ''));
        $model    = trim((string)($settings['gemini_model']   ?? 'gemini-2.5-flash-lite'));

        if ($apiKey === '') {
            \jsonOut(['error' => 'Kein Gemini API-Key konfiguriert. Bitte unter Einstellungen → KI hinterlegen.'], 400);
        }

        $mimeType = trim((string)($this->body['mimeType'] ?? ''));
        $data     = (string)($this->body['data'] ?? '');
        $fehler   = KiBelegScan::eingabeFehler($mimeType, $data);
        if ($fehler !== null) {
            \jsonOut(['error' => $fehler], 400);
        }

        // AP-06: Neue Clients lassen den Scan im Hintergrund laufen und fragen den Status ab (kein 45-s-Request,
        // kein belegter PHP-Worker). Ohne Flag bleibt der synchrone Weg für ältere, gecachte Clients erhalten.
        if (!empty($this->body['hintergrund'])) {
            $id = Warteschlange::fuerRequest($this->db, 'ki_beleg_scan', [
                'mimeType' => $mimeType,
                'data'     => $data,
                'model'    => $model,
            ]);
            \jsonOut(['ok' => true, 'auftragId' => $id], 202);
        }

        // Lange externe Anfrage: Session-Sperre freigeben, damit parallele Requests desselben Nutzers nicht warten.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        try {
            \jsonOut(KiBelegScan::analysieren($apiKey, $model, $mimeType, $data));
        } catch (AufgabeFehler $e) {
            \jsonOut(['error' => $e->getMessage()], 502);
        }
    }

    // ── listModels (B6) ──────────────────────────────────────
    /**
     * Verfügbare Gemini-Modelle des gespeicherten Keys (nur `generateContent`).
     * Admin-only wie `save_settings`; der Key verlässt den Server nie (E-010).
     */
    public function listModels(): void
    {
        Auth::requireRole('admin');
        // Externer Abruf mit Key – nicht per GET-Link auslösbar (E-015).
        Auth::requirePost();

        $settings = Auth::loadSettings($this->db);
        $apiKey   = trim((string)($settings['gemini_api_key'] ?? ''));
        if ($apiKey === '') {
            \jsonOut(['error' => 'Kein Gemini API-Key konfiguriert. Bitte zuerst den API-Key speichern.'], 400);
        }

        try {
            $modelle = GeminiModelle::standard()->liste($apiKey);
        } catch (\Throwable $e) {
            // Feste Meldung an den Client, Details nur ins Log (E-014)
            error_log('[AiActions] ' . $e->getMessage());
            \jsonOut(['error' => 'Die Modellliste konnte nicht von Google abgerufen werden. Bitte API-Key und Internetverbindung prüfen.'], 502);
        }

        \jsonOut(['ok' => true, 'modelle' => $modelle]);
    }
}
