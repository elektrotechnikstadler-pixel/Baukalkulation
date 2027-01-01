<?php
// ============================================================
// VDE 0100 Prüfprotokolle – Backend-Modul (v0.2.0)
// ============================================================
// Endpoints (via ?action=module&module=vde0100&sub=...):
//   ping
//   protokoll_list, protokoll_get, protokoll_save, protokoll_delete
//   protokoll_fixieren, protokoll_pdf
//   gebaeude_save, gebaeude_delete
//   verteiler_save, verteiler_delete
//   verteiler_ki_scan, verteiler_ki_import
//   rcd_save, rcd_delete
//   sicherung_save, sicherung_delete
//   messgeraet_export, messgeraet_import (CSV-Austausch Metrel / Gossen Metrawatt, v3.0.37)
// ============================================================

namespace App\Modules\Vde0100;

use App\Core\AbstractModule;
use App\Auth;

require_once __DIR__ . '/../Vde0100Database.php';
require_once __DIR__ . '/MessgeraetCsv.php';
require_once __DIR__ . '/Basis.php';
require_once __DIR__ . '/VerteilerBaum.php';
require_once __DIR__ . '/ProtokollPdf.php';
require_once __DIR__ . '/ProtokollAktionen.php';
require_once __DIR__ . '/BaumAktionen.php';
require_once __DIR__ . '/VerteilerKiAktionen.php';
require_once __DIR__ . '/VorlagenAktionen.php';
require_once __DIR__ . '/MessgeraetAktionen.php';

class Module extends AbstractModule
{
    public static function migrate(\PDO $db): void
    {
        Vde0100Database::init($db);
    }

    public function dispatch(string $action): void
    {
        $settings = Auth::loadSettings($this->db);
        if (isset($settings['modul_vde0100']) && $settings['modul_vde0100'] === false) {
            \jsonOut(['error' => 'Modul VDE 0100 ist deaktiviert.'], 403);
        }

        switch ($action) {
            case 'ping':
                \jsonOut(['ok' => true, 'module' => 'vde0100', 'version' => $this->manifest['version'] ?? '0.1.0']);
                break;

            // ── Protokolle ────────────────────────────────────
            case 'protokoll_list':    $this->requirePerm('canReadVde0100');   $this->mit(ProtokollAktionen::class)->protokollList();    break;
            case 'protokoll_get':     $this->requirePerm('canReadVde0100');   $this->mit(ProtokollAktionen::class)->protokollGet();     break;
            case 'protokoll_save':    $this->requirePerm('canWriteVde0100');  Auth::requirePost(); $this->mit(ProtokollAktionen::class)->protokollSave();    break;
            case 'protokoll_delete':  $this->requirePerm('canWriteVde0100');  Auth::requirePost(); $this->mit(ProtokollAktionen::class)->protokollDelete();  break;
            case 'protokoll_fixieren':       $this->requirePerm('canFixateVde0100'); Auth::requirePost(); $this->mit(ProtokollAktionen::class)->protokollFixieren();       break;
            case 'protokoll_kopieren':        $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(ProtokollAktionen::class)->protokollKopieren();        break;
            case 'protokoll_save_pruefdatum': $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(ProtokollAktionen::class)->protokollSavePruefDatum(); break;
            case 'protokoll_pdf':             $this->requirePerm('canReadVde0100');   $this->mit(ProtokollAktionen::class)->protokollPdf();             break;

            // ── Gebäude ───────────────────────────────────────
            case 'gebaeude_save':   $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(BaumAktionen::class)->gebaeudeeSave();   break;
            case 'gebaeude_delete': $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(BaumAktionen::class)->gebaeudeDelete(); break;

            // ── Verteiler ─────────────────────────────────────
            case 'verteiler_save':   $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(BaumAktionen::class)->verteilerSave();   break;
            case 'verteiler_delete': $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(BaumAktionen::class)->verteilerDelete(); break;
            case 'verteiler_ki_scan':   $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(VerteilerKiAktionen::class)->verteilerKiScan();   break;
            case 'verteiler_ki_import': $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(VerteilerKiAktionen::class)->verteilerKiImport(); break;

            // ── RCD ───────────────────────────────────────────────
            case 'rcd_save':   $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(BaumAktionen::class)->rcdSave();   break;
            case 'rcd_delete': $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(BaumAktionen::class)->rcdDelete(); break;

            // ── Sicherungen ───────────────────────────────────
            case 'sicherung_save':   $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(BaumAktionen::class)->sicherungSave();   break;
            case 'sicherung_delete': $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(BaumAktionen::class)->sicherungDelete(); break;

            // ── Prüfgeräte-Austausch (CSV) ────────────────────
            case 'messgeraet_export': $this->requirePerm('canReadVde0100');  $this->mit(MessgeraetAktionen::class)->messgeraetExport(); break;
            case 'messgeraet_import': $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(MessgeraetAktionen::class)->messgeraetImport(); break;
            // ── Gruppen-Vorlagen ──────────────────────────────────
            case 'template_list':   $this->requirePerm('canReadVde0100');  $this->mit(VorlagenAktionen::class)->templateList();   break;
            case 'template_save':   $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(VorlagenAktionen::class)->templateSave();   break;
            case 'template_delete': $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(VorlagenAktionen::class)->templateDelete(); break;
            case 'template_insert': $this->requirePerm('canWriteVde0100'); Auth::requirePost(); $this->mit(VorlagenAktionen::class)->templateInsert(); break;
            default:
                \jsonOut(['error' => 'Unbekannte VDE-0100-Aktion: ' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8')], 400);
        }
    }

    /**
     * @template T of Basis
     * @param class-string<T> $klasse
     * @return T
     */
    private function mit(string $klasse): Basis
    {
        return new $klasse($this->db, $this->body, $this->user);
    }

    private function requirePerm(string $key): void
    {
        if (!Auth::canDo($this->db, $key)) {
            \jsonOut(['error' => "Keine Berechtigung: $key"], 403);
        }
    }

    /**
     * Gibt PDF-Bytes für ein Prüfprotokoll zurück, ohne HTTP-Output.
     * Wird von EmailActions::sendVde() genutzt.
     *
     * @return array{pdfData: string, fileName: string}
     * @throws \RuntimeException
     */
    public function getPdfData(int $id): array
    {
        if (!class_exists(\Dompdf\Dompdf::class)) {
            throw new \RuntimeException('PDF-Funktion nicht verfügbar (dompdf fehlt).');
        }
        if ($id <= 0) {
            throw new \RuntimeException('Fehlende Protokoll-ID.');
        }
        return (new ProtokollPdf($this->db))->renderPdf($id);
    }
}
