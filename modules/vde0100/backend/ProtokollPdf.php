<?php

namespace App\Modules\Vde0100;

use App\Auth;
use App\Services\FirmenLogo;
use Dompdf\Dompdf;
use Dompdf\Options;

/** PDF-Erzeugung für VDE-0100-Prüfprotokolle (aus Module.php herausgelöst, AP-08). */
final class ProtokollPdf
{
    public function __construct(private \PDO $db) {}

    /**
     * Ladet alle Daten fuer ein Protokoll, rendert das PDF und gibt
     * die Binaerdaten sowie den Dateinamen zurueck.
     *
     * @return array{pdfData: string, fileName: string, baustelleId: int}
     * @throws \RuntimeException wenn dompdf fehlt oder das Protokoll nicht existiert
     */
    public function renderPdf(int $id): array
    {
        if (!class_exists(\Dompdf\Dompdf::class)) {
            throw new \RuntimeException('PDF-Funktion nicht verfügbar (dompdf fehlt).');
        }

        $stmt = $this->db->prepare("SELECT * FROM vde0100_protokolle WHERE id = ?");
        $stmt->execute([$id]);
        $p = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$p) throw new \RuntimeException('Protokoll nicht gefunden.');

        $kunde = null;
        if (!empty($p['kundeId'])) {
            $kStmt = $this->db->prepare("SELECT * FROM kunden WHERE id = ?");
            $kStmt->execute([$p['kundeId']]);
            $kunde = $kStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
        }

        $baustelle = null;
        if (!empty($p['baustelleId'])) {
            $bStmt = $this->db->prepare("SELECT id, name, data FROM baustellen WHERE id = ?");
            $bStmt->execute([$p['baustelleId']]);
            $baustelle = $bStmt->fetch(\PDO::FETCH_ASSOC) ?: null;
        }

        $gebRows = (new VerteilerBaum($this->db))->ladeBaum($id);

        $settings = Auth::loadSettings($this->db);
        $html     = $this->buildPdfHtml($p, $gebRows, $kunde, $baustelle, $settings);

        $prevErrorLevel = error_reporting(E_ALL & ~E_DEPRECATED);
        try {
            $options = new Options();
            $options->set('isRemoteEnabled', false);
            $options->set('isHtml5ParserEnabled', true);
            $options->set('defaultFont', 'DejaVu Sans');
            $dompdf = new Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();
            $pgCanvas = $dompdf->getCanvas();
            try {
                $pgFont = $dompdf->getFontMetrics()->getFont('DejaVu Sans', 'normal');
            } catch (\Throwable $e) {
                $pgFont = null;
            }
            $pgCanvas->page_text(
                $pgCanvas->get_width() - 105,
                $pgCanvas->get_height() - 20,
                'Seite {PAGE_NUM} / {PAGE_COUNT}',
                $pgFont, 7, [0.33, 0.33, 0.33]
            );
            $pdfData = $dompdf->output();
        } finally {
            error_reporting($prevErrorLevel);
        }

        $safeTitel = preg_replace('/[^A-Za-z0-9_\-]/', '_', $p['titel'] ?: 'Protokoll');
        $fileName  = 'VDE0100_' . $safeTitel . '_' . date('Ymd') . '.pdf';

        return [
            'pdfData'     => $pdfData,
            'fileName'    => $fileName,
            'baustelleId' => (int)($p['baustelleId'] ?? 0),
        ];
    }

    private function buildPdfHtml(array $p, array $gebRows, ?array $kunde, ?array $baustelle, array $s): string
    {
        $h   = fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $fmt = fn($v): string => $v !== null ? str_replace('.', ',', (string)$v) : '–';

        // ── Firmendaten ────────────────────────────────────────
        $firma        = $h($s['firma_name']   ?? '');
        $strasse      = $h($s['firma_strasse'] ?? '');
        $plzOrt       = $h(trim(($s['firma_plz'] ?? '') . ' ' . ($s['firma_ort'] ?? '')));
        $tel          = $s['firma_telefon'] ?? '';
        $email        = $s['firma_email']   ?? '';
        $firmaAdr     = array_filter([$strasse, $plzOrt]);
        $firmaContact = array_filter([$tel ? 'Tel.: ' . $tel : '', $email]);
        $firmaAdrLine = $h(implode(' · ', $firmaAdr));
        $firmaConLine = $h(implode(' · ', $firmaContact));
        // ── Firmen-Logo (inline Base64) ────────────────────────
        $logoHtml = '';
        $logoUri  = FirmenLogo::dataUri($s);
        if ($logoUri !== '') {
            $logoHtml = '<img src="' . $logoUri . '" style="max-height:42px;max-width:150px;display:block;" />';
        }

        // ── Kundendaten ────────────────────────────────────────
        $kundeName    = '';
        $kundeAdr1    = '';
        $kundeAdr2    = '';
        $kundeTel     = '';
        if ($kunde) {
            $kundeName = $h(trim(($kunde['firma'] ?: '') ?: (($kunde['anrede'] ?? '') . ' ' . ($kunde['vorname'] ?? '') . ' ' . ($kunde['nachname'] ?? ''))));
            $kundeAdr1 = $h(trim($kunde['strasse'] ?? ''));
            $kundeAdr2 = $h(trim(($kunde['plz'] ?? '') . ' ' . ($kunde['ort'] ?? '')));
            $kundeTel  = $h(trim($kunde['telefon'] ?? $kunde['mobile'] ?? ''));
        }
        $baustelleName = $baustelle ? $h($baustelle['name'] ?? '') : '';

        // ── Projektnummer: Baustelle.data.projektNr › Protokoll.projektnummer › Fallback ──
        $projektNr = '';
        if (!empty($p['projektnummer'])) {
            $projektNr = $h($p['projektnummer']);
        } elseif ($baustelle && !empty($baustelle['data'])) {
            $bauData = json_decode((string)$baustelle['data'], true) ?: [];
            if (!empty($bauData['projektNr'])) {
                $projektNr = $h((string)$bauData['projektNr']);
            }
        }
        if (!$projektNr) {
            $projektNr = 'VDE-' . sprintf('%05d', (int)$p['id']);
        }

        // ── Norm-abhängige Texte ───────────────────────────────
        $norm = $p['norm'] ?? 'vde0100_600';
        if ($norm === 'vde0105') {
            $normTitle    = 'Pr&uuml;fprotokoll &ndash; Betrieb elektrischer Anlagen';
            $normSub      = 'DIN VDE 0105-100 &nbsp;&middot;&nbsp; EN&nbsp;50110-1';
            $normFooter   = 'Gem&auml;&szlig; DIN VDE 0105-100 / EN 50110-1';
            $normRefLabel = 'Gepr&uuml;ft nach';
            $normRefVal   = 'DIN VDE 0105-100 (EN 50110-1)';
        } elseif ($norm === 'dguv_v3') {
            $normTitle    = 'Pr&uuml;fprotokoll &ndash; Elektrische Anlagen &amp; Betriebsmittel';
            $normSub      = 'DGUV Vorschrift 3 (BGV A3) &nbsp;&middot;&nbsp; DIN VDE 0701-0702';
            $normFooter   = 'Gem&auml;&szlig; DGUV Vorschrift 3 (BGV A3) / DIN VDE 0701-0702';
            $normRefLabel = 'Gepr&uuml;ft nach';
            $normRefVal   = 'DGUV Vorschrift 3 (BGV A3)';
        } else {
            $normTitle    = 'Pr&uuml;fprotokoll &ndash; Erst- &amp; Wiederholungspr&uuml;fung';
            $normSub      = 'DIN VDE 0100-600 &nbsp;&middot;&nbsp; HD&nbsp;60364-6 &nbsp;&middot;&nbsp; IEC&nbsp;60364-6';
            $normFooter   = 'Gem&auml;&szlig; DIN VDE 0100-600 / HD 60364-6 / IEC 60364-6';
            $normRefLabel = 'Gepr&uuml;ft nach';
            $normRefVal   = 'DIN VDE 0100-600 (HD 60364-6 / IEC 60364-6)';
        }

        // ── Protokoll-Metadaten ───────────────────────────────
        $titel           = $h($p['titel'] ?? '');
        $anlagenart      = $h($p['anlagenart'] ?? '') ?: '–';
        $schutzmassnahme = $h($p['schutzmassnahme'] ?? '') ?: '–';
        $nennspannung    = $h($p['nennspannung'] ?? '') ?: '–';
        $nennfrequenz    = $h($p['nennfrequenz'] ?? '') ?: '–';
        $nennstrom       = ($p['nennstrom'] ?? '') !== '' ? $h($p['nennstrom']) . ' A' : '–';
        $messgeraetHersteller  = $h($p['messgeraet_hersteller'] ?? '');
        $messgeraetTyp         = $h($p['messgeraet_typ'] ?? '');
        $messgeraetKalibrierung = $h($p['messgeraet_kalibrierung'] ?? '');
        $erstelltVon     = $h($p['erstellt_von'] ?? '');
        $erstelltAm      = $h(substr($p['erstellt_am'] ?? '', 0, 10));
        $anlagenanschrift = nl2br($h($p['anlagenanschrift'] ?? ''));
        $kundenanschrift  = nl2br($h($p['kundenanschrift'] ?? ''));
        $netzbetreiber    = $h($p['netzbetreiber'] ?? '');
        $fixiertAm       = $p['fixiert_am'] ? $h(substr($p['fixiert_am'], 0, 10)) : '';
        $statusLabel     = $p['status'] === 'fixiert' ? 'Gepr&uuml;ft &#10003;' : 'Entwurf';
        $statusColor     = $p['status'] === 'fixiert' ? '#1b5e20' : '#e65100';
        $bemerkung       = $h($p['bemerkung'] ?? '');

        // ── Unterschrift ──────────────────────────────────────
        // Sichtpruefung + Funktionspruefung (v2.8.0)
        $fmtPruefStatus = static function (string $st): string {
            return match($st) {
                'ok'         => '<span style="background:#e8f5e9;color:#1b5e20;font-weight:bold;padding:1px 6px;border-radius:3px;">&#10003; OK</span>',
                'fehler'     => '<span style="background:#ffebee;color:#b71c1c;font-weight:bold;padding:1px 6px;border-radius:3px;">&#10007; Fehler</span>',
                'ausstehend' => '<span style="background:#fff3e0;color:#e65100;padding:1px 6px;border-radius:3px;">&#9679; Ausstehend</span>',
                default      => '<span style="color:#bbb;">&#8211;</span>',
            };
        };
        $sichtStatus   = $p['sichtpruefung_status'] ?? '';
        $sichtBem      = $h($p['sichtpruefung_bem'] ?? '');
        $funkStatus    = $p['funktionspruefung_status'] ?? '';
        $funkBem       = $h($p['funktionspruefung_bem'] ?? '');
        $hasSichtFunk  = $sichtStatus !== '' || $sichtBem !== '' || $funkStatus !== '' || $funkBem !== '';

        $unterschriftHtml = '';
        if (!empty($p['unterschrift'])) {
            $unterschriftHtml = '<img src="' . $h($p['unterschrift']) . '" style="max-height:70px;max-width:220px;" />';
        }

        // ── Messtabellen ──────────────────────────────────────
        $tabellen = '';
        $vorspann = '<div class="sec-head">Messergebnisse</div>';
        foreach ($gebRows as $g) {
            // Überschriften (Gebäude, Verteiler) werden mit der ersten Abgangsgruppe in einen
            // umbruchgeschützten Block gelegt – so bleiben sie nie allein am Seitenende stehen.
            // Ganze Verteiler NICHT schützen: länger als eine Seite → Dompdf schiebt sie samt Leerraum weiter.
            $tabellen .= '<div class="geb-block">';
            $vorspann .= '<div class="geb-title">' . $h($g['bezeichnung']) . '</div>';
            if (empty($g['verteiler'])) {
                $tabellen .= $vorspann;
                $vorspann = '';
            }
            foreach ($g['verteiler'] as $v) {
                $vNenn = $v['nennstrom'] ? ' &nbsp;<span style="font-size:7pt;color:#555;">In = ' . $v['nennstrom'] . ' A</span>' : '';
                $tabellen .= '<div class="vtl-block">';
                $vorspann .= '<div class="vtl-title">' . $h($v['bezeichnung']) . $vNenn . '</div>';
                if ($v['bemerkung']) {
                    $vorspann .= '<p style="font-size:7.5pt;color:#666;padding:2px 6px 4px;">&#8618; ' . $h($v['bemerkung']) . '</p>';
                }
                $gruppen = $v['rcd'] ?? [];
                if (!empty($v['sicherungenDirekt'])) {
                    $gruppen[] = [
                        'bezeichnung' => 'Abgänge ohne RCD', 'nennstrom' => null, 'nennfehlerstrom' => null,
                        'typ' => '', 'sicherungen' => $v['sicherungenDirekt'],
                    ];
                }
                if (empty($gruppen)) {
                    $tabellen .= '<div class="grp-block">' . $vorspann . '<p style="font-size:7.5pt;color:#aaa;padding:4px 6px;">– Keine Abg&auml;nge –</p></div>';
                    $vorspann = '';
                } else {
                    foreach ($gruppen as $r) {
                        $rcdInfo = '';
                        if ($r['nennstrom'] !== null)       $rcdInfo .= $r['nennstrom'] . ' A';
                        if ($r['nennfehlerstrom'] !== null) $rcdInfo .= ($rcdInfo ? ' / ' : '') . $r['nennfehlerstrom'] . ' mA';
                        if ($r['typ'])                     $rcdInfo .= ($rcdInfo ? ' Typ ' : 'Typ ') . $h($r['typ']);
                        $rcdSub = $rcdInfo
                            ? $h($r['bezeichnung']) . ' <span style="font-size:6.5pt;font-weight:normal;color:#3949ab;">(' . $rcdInfo . ')</span>'
                            : $h($r['bezeichnung']);
                        // RCD-Messwerte (Id + Auslösezeit)
                        $rcdMessLine = '';
                        $rcdMessParts = [];
                        if (isset($r['messung_rcd_id']) && $r['messung_rcd_id'] !== null && $r['messung_rcd_id'] !== '') {
                            $rcdMessParts[] = 'I&Delta;N gemessen: <strong>' . $fmt((float)$r['messung_rcd_id']) . ' mA</strong>';
                        }
                        if (isset($r['messung_rcd_tt']) && $r['messung_rcd_tt'] !== null && $r['messung_rcd_tt'] !== '') {
                            $rcdMessParts[] = 'Auslösezeit: <strong>' . $fmt((float)$r['messung_rcd_tt']) . ' ms</strong>';
                        }
                        if ($rcdMessParts) {
                            $rcdMessLine = ' &nbsp;<span style="font-size:6pt;color:#5c6bc0;">' . implode(' &nbsp;|&nbsp; ', $rcdMessParts) . '</span>';
                        }
                        // Sehr lange Gruppen (> ~1 Seite) nicht schützen, sonst bliebe davor eine halbe Seite leer.
                        $tabellen .= '<div class="' . (count($r['sicherungen'] ?? []) <= 30 ? 'grp-block' : 'grp-lang') . '">' . $vorspann;
                        $vorspann = '';
                        $tabellen .= '<div style="margin:4px 0 2px 0;padding:3px 8px;background:#e8eaf6;border-left:4px solid #3949ab;font-size:7.5pt;font-weight:bold;color:#1a237e;">'
                            . '&#9697; ' . $rcdSub . $rcdMessLine . '</div>';
                        if (empty($r['sicherungen'])) {
                            $tabellen .= '<p style="font-size:7.5pt;color:#aaa;padding:2px 14px;">– Keine Abg&auml;nge –</p>';
                        } else {
                            $tabellen .= '<table class="mess-tab" style="margin-left:4px;width:calc(100% - 4px);">'
                                . '<thead><tr>'
                                . '<th style="width:19%;">Bezeichnung</th>'
                                . '<th style="width:7%;">Typ</th>'
                                . '<th style="width:6%;">In (A)</th>'
                                . '<th style="width:6%;">mm&sup2;</th>'
                                . '<th style="width:8%;">Iso-R M&#937;</th>'
                                . '<th style="width:8%;">Zs &#937;</th>'
                                . '<th style="width:8%;">Zi &#937;</th>'
                                . '<th style="width:8%;">Polarit&auml;t</th>'
                                . '<th style="width:8%;">Re &#937;</th>'
                                . '<th style="width:10%;">Status</th>'
                                . '</tr></thead><tbody>';
                            foreach ($r['sicherungen'] as $idx => $s2) {
                                $st  = $s2['pruefstatus'] ?? '';
                                $stc = match($st) {
                                    'ok'         => '<span style="color:#1b5e20;font-weight:bold;">&#10003; OK</span>',
                                    'fehler'     => '<span style="color:#b71c1c;font-weight:bold;">&#10007; Fehler</span>',
                                    'ausstehend' => '<span style="color:#e65100;">&#9679; Offen</span>',
                                    default      => '<span style="color:#bbb;">–</span>',
                                };
                                $pol = $s2['messung_polaritaet'] ?? '';
                                $polc = match($pol) {
                                    'ok'     => '<span style="color:#1b5e20;">&#10003;</span>',
                                    'fehler' => '<span style="color:#b71c1c;">&#10007;</span>',
                                    default  => '<span style="color:#bbb;">–</span>',
                                };
                                $rowBg = ($idx % 2 === 1) ? 'background:#f4f7ff;' : '';
                                $tabellen .= '<tr style="' . $rowBg . '">'
                                    . '<td>' . $h($s2['bezeichnung']) . '</td>'
                                    . '<td style="text-align:center;">' . ($h($s2['typ']) ?: '–') . '</td>'
                                    . '<td style="text-align:center;">' . ($s2['nennstrom'] !== null ? $fmt($s2['nennstrom']) : '–') . '</td>'
                                    . '<td style="text-align:center;">' . ($s2['leiterquerschnitt'] ? $h($s2['leiterquerschnitt']) : '–') . '</td>'
                                    . '<td style="text-align:center;">' . $fmt($s2['messung_iso']) . '</td>'
                                    . '<td style="text-align:center;">' . $fmt($s2['messung_zs'])  . '</td>'
                                    . '<td style="text-align:center;">' . $fmt($s2['messung_zi'] ?? null) . '</td>'
                                    . '<td style="text-align:center;">' . $polc . '</td>'
                                    . '<td style="text-align:center;">' . $fmt($s2['messung_re'])  . '</td>'
                                    . '<td style="text-align:center;">' . $stc . '</td>'
                                    . '</tr>';
                            }
                            $tabellen .= '</tbody></table>';
                        }
                        $tabellen .= '</div>'; // grp-block
                    }
                }
                $tabellen .= '</div>'; // vtl-block
            }
            $tabellen .= '</div>'; // geb-block
        }
        if (!$tabellen) {
            $tabellen = $vorspann . '<p style="font-size:8pt;color:#aaa;padding:8px;">Noch keine Messdaten erfasst.</p>';
        }

        // ── Signatur-Zeile ────────────────────────────────────
        // pruef_datum (manuell gesetzt) hat Vorrang vor fixiert_am
        $pruefdatum = ($p['pruef_datum'] ?? '') ?: ($fixiertAm ?: '_______________');

        // ── Logo-Fallback: Firmenname in Letterhead ───────────
        $lhLogoBlock = $logoHtml ?: '<span style="font-size:10pt;font-weight:bold;color:#1565c0;">' . $firma . '</span>';

        // ── HTML ───────────────────────────────────────────────
        $html = <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<style>
  /* Dompdf wendet „*“ auch auf die Seite an → Reset nur innerhalb von body, sonst wären die @page-Ränder 0
     und Inhalt auf Folgeseiten liefe unter Kopf-/Fußzeile (verdeckte Zeilen). */
  @page { margin: 35mm 12mm 18mm 12mm; }
  body, body * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: "DejaVu Sans", Arial, sans-serif; font-size: 9pt; color: #1a1a1a; background: #fff; color-scheme: light; }

  /* ── Sektions-Überschrift ────────────────────── */
  .sec-head { background: #1565c0; color: #fff; font-size: 8.5pt; font-weight: bold;
              padding: 4px 9px; margin: 9px 0 4px; }

  /* ── Sektions-Wrapper (Seitenumbruch vor Abschnitt) ── */
  .sec-block { page-break-inside: avoid; }

  /* ── Info-Tabelle ────────────────────────────── */
  .info-tab     { width: 100%; border-collapse: collapse; font-size: 8pt; }
  .info-tab td  { padding: 3px 6px; border: 1px solid #dde; vertical-align: top; }
  .info-tab .lbl { width: 44%; background: #f0f4ff; font-weight: bold; color: #444; }

  /* ── Gebäude-Blöcke ──────────────────────────── */
  .geb-block { margin-bottom: 10px; }
  .geb-title { font-size: 9.5pt; font-weight: bold; background: #dce8ff;
               padding: 4px 9px; border-left: 4px solid #1565c0; margin-bottom: 3px; }
  .vtl-block { margin-bottom: 6px; padding-left: 6px; }
  .grp-block { page-break-inside: avoid; }
  .vtl-title { font-size: 8.5pt; font-weight: bold; padding: 3px 7px;
               background: #f5f7ff; border-bottom: 1px solid #c5cae9; margin-bottom: 3px; }

  /* ── Mess-Tabelle ────────────────────────────── */
  .mess-tab    { width: 100%; border-collapse: collapse; font-size: 7pt; }
  .mess-tab th { background: #1a237e; color: #fff; padding: 3px 3px; text-align: center;
                 border: 1px solid #0d47a1; font-size: 6.5pt; }
  .mess-tab td { padding: 2px 3px; border: 1px solid #dde; }

  /* ── Kopf- und Fußzeile ──────────────────────── */
  /* Fixed-Positionen beziehen sich auf den Inhaltsbereich → negativ in den Seitenrand legen. */
  .pdf-header-fixed { position: fixed; top: -35mm; left: -12mm; right: -12mm; height: 33mm; background: #fff; }
  .pdf-footer-fixed { position: fixed; bottom: -18mm; left: -12mm; right: -12mm; height: 14mm;
                      background: #fff; border-top: 2px solid #1565c0; padding: 3px 12px 0; }
</style>
</head>
<body>
<div class="pdf-header-fixed">

  <!-- ── Briefkopf ─────────────────────────────── -->
  <table style="width:100%;border-collapse:collapse;border-bottom:2px solid #1565c0;">
    <tr>
      <td style="width:40%;vertical-align:middle;padding:5px 12px 4px;">{$lhLogoBlock}</td>
      <td style="width:60%;vertical-align:middle;text-align:right;padding:5px 12px 4px;">
HTML;
        if ($firma) {
            $html .= '        <div style="font-size:9pt;font-weight:bold;color:#1565c0;">' . $firma . '</div>' . "\n";
        }
        if ($firmaAdrLine || $firmaConLine) {
            $html .= '        <div style="font-size:6.5pt;color:#555;margin-top:2px;line-height:1.4;">';
            if ($firmaAdrLine) $html .= $firmaAdrLine;
            if ($firmaAdrLine && $firmaConLine) $html .= '<br />';
            if ($firmaConLine) $html .= $firmaConLine;
            $html .= '</div>' . "\n";
        }
        $html .= <<<HTML
      </td>
    </tr>
  </table>

  <!-- ── Titelband ─────────────────────────────── -->
  <div style="background:#1565c0;">
    <table style="width:100%;border-collapse:collapse;">
      <tr>
        <td style="vertical-align:middle;padding:5px 12px;">
          <div style="font-size:10pt;font-weight:bold;color:#fff;">&#9889; {$normTitle}</div>
          <div style="font-size:6pt;color:#bbdefb;margin-top:2px;letter-spacing:0.02em;">{$normSub}</div>
        </td>
        <td style="width:36%;vertical-align:middle;text-align:right;padding:5px 12px;">
          <div style="display:inline-block;background:rgba(255,255,255,0.15);color:#fff;font-size:7.5pt;font-weight:bold;padding:2px 8px;border-radius:3px;border:1px solid rgba(255,255,255,0.3);">Nr. {$projektNr}</div>
        </td>
      </tr>
    </table>
  </div>
</div>
<div class="pdf-footer-fixed">
  <table style="width:100%;border-collapse:collapse;font-size:7pt;color:#555;padding:3px 0;">
    <tr>
      <td style="text-align:left;">Nr. {$projektNr} &nbsp;|&nbsp; {$erstelltAm} &nbsp;|&nbsp; {$statusLabel}</td>
      <td style="text-align:right;">{$firma}</td>
    </tr>
  </table>
</div>

  <!-- ── Inhalt ────────────────────────────────── -->
  <div>
    <table style="width:100%;border-collapse:collapse;margin-bottom:9px;border-bottom:1px solid #ddd;">
      <tr>
        <td style="vertical-align:middle;font-size:11pt;font-weight:bold;padding-bottom:5px;">{$titel}</td>
        <td style="vertical-align:middle;text-align:right;font-size:8pt;font-weight:bold;padding-bottom:5px;color:{$statusColor};">{$statusLabel}</td>
      </tr>
    </table>

    <!-- ── Anlage & Auftraggeber ─────────── -->
    <div class="sec-block">
    <div class="sec-head">Anlage &amp; Auftraggeber</div>
    <table style="width:100%;border-collapse:collapse;margin-bottom:4px;">
      <tr>
        <td style="width:50%;vertical-align:top;padding-right:3px;">
          <table class="info-tab">
            <tr><td class="lbl">Gepr&uuml;ft nach</td><td>{$normRefVal}</td></tr>
            <tr><td class="lbl">Anlagenart</td><td>{$anlagenart}</td></tr>
            <tr><td class="lbl">Netzform</td><td>{$schutzmassnahme}</td></tr>
            <tr><td class="lbl">Nennspannung</td><td>{$nennspannung} V</td></tr>
            <tr><td class="lbl">Nennfrequenz</td><td>{$nennfrequenz} Hz</td></tr>
            <tr><td class="lbl">Nennstrom</td><td>{$nennstrom}</td></tr>
HTML;
        if ($messgeraetHersteller) $html .= '<tr><td class="lbl">Hersteller Messger&auml;t</td><td>' . $messgeraetHersteller . '</td></tr>';
        if ($messgeraetTyp)        $html .= '<tr><td class="lbl">Typ Messger&auml;t</td><td>' . $messgeraetTyp . '</td></tr>';
        if ($messgeraetKalibrierung) $html .= '<tr><td class="lbl">Letzte Kalibrierung</td><td>' . $messgeraetKalibrierung . '</td></tr>';
        $html .= <<<HTML
          </table>
        </td>
        <td style="width:50%;vertical-align:top;padding-left:3px;">
          <table class="info-tab">
HTML;
        $html .= '<tr><td class="lbl">Auftraggeber</td><td>' . ($kundeName ?: '–') . '</td></tr>';
        if ($kundeAdr1) $html .= '<tr><td class="lbl">Adresse</td><td>' . $kundeAdr1 . ($kundeAdr2 ? ', ' . $kundeAdr2 : '') . '</td></tr>';
        if ($kundeTel)  $html .= '<tr><td class="lbl">Telefon</td><td>' . $kundeTel . '</td></tr>';
        if ($kundenanschrift) $html .= '<tr><td class="lbl">Kundenanschrift</td><td>' . $kundenanschrift . '</td></tr>';
        $html .= '<tr><td class="lbl">Anlage / Baustelle</td><td>' . ($baustelleName ?: '–') . '</td></tr>';
        if ($anlagenanschrift) $html .= '<tr><td class="lbl">Anlagenanschrift</td><td>' . $anlagenanschrift . '</td></tr>';
        if ($netzbetreiber)   $html .= '<tr><td class="lbl">Netzbetreiber</td><td>' . $netzbetreiber . '</td></tr>';
        $html .= '<tr><td class="lbl">Projektnummer</td><td><strong>' . $projektNr . '</strong></td></tr>';
        $html .= '<tr><td class="lbl">Gepr&uuml;ft von</td><td>' . $erstelltVon . '</td></tr>';
        $html .= '<tr><td class="lbl">Erstellt am</td><td>' . $erstelltAm . '</td></tr>';
        if ($fixiertAm) $html .= '<tr><td class="lbl">Gepr&uuml;ft am</td><td><strong>' . $fixiertAm . '</strong></td></tr>';
        $html .= <<<HTML
          </table>
        </td>
      </tr>
    </table>
    </div><!-- /sec-block Anlage -->

    <!-- ── Messwerte ─────────────────────── -->
    {$tabellen}

HTML;
        $html .= '    <div class="sec-block">' . "\n";
        $html .= '    <div class="sec-head">Sichtpr&uuml;fung &amp; Funktionspr&uuml;fung</div>' . "\n";
        $html .= '    <table class="info-tab" style="width:100%;margin-bottom:6px;">' . "\n";
        $html .= '      <tr>'
            . '<td class="lbl" style="width:22%;">Sichtpr&uuml;fung</td>'
            . '<td style="width:28%;">' . $fmtPruefStatus($sichtStatus) . '</td>'
            . '<td class="lbl" style="width:22%;border-left:3px solid #c5cae9;">Funktionspr&uuml;fung</td>'
            . '<td style="width:28%;">' . $fmtPruefStatus($funkStatus) . '</td>'
            . '</tr>' . "\n";
        if ($sichtBem || $funkBem) {
            $html .= '      <tr>'
                . '<td class="lbl">Bemerkung Sicht</td>'
                . '<td>' . $sichtBem . '</td>'
                . '<td class="lbl" style="border-left:3px solid #c5cae9;">Bemerkung Funkt.</td>'
                . '<td>' . $funkBem . '</td>'
                . '</tr>' . "\n";
        }
        $html .= '    </table>' . "\n";
        $html .= '    </div>' . "\n"; // /sec-block Sichtpruefung
        if ($bemerkung) {
            $html .= '    <div class="sec-block">' . "\n";
            $html .= '    <div class="sec-head">Bemerkungen</div>' . "\n";
            $html .= '    <p style="font-size:8.5pt;padding:5px 0;">' . $bemerkung . '</p>' . "\n";
            $html .= '    </div>' . "\n"; // /sec-block Bemerkungen
        }

        $html .= <<<HTML

    <!-- ── Best&auml;tigung / Unterschrift ────── -->
    <div class="sec-block" style="page-break-before:always;">
    <div class="sec-head">Best&auml;tigung</div>
    <table style="width:100%;border-collapse:collapse;border:1px solid #ccd;background:#fafbff;margin-top:10px;">
      <tr>
        <td style="width:33.33%;padding:10px 10px;text-align:center;border-right:1px solid #ccd;vertical-align:bottom;">
          <div style="font-size:8.5pt;font-weight:bold;">{$pruefdatum}</div>
          <div style="border-top:1px solid #555;padding-top:3px;font-size:7pt;color:#666;margin-top:70px;">Datum der Pr&uuml;fung</div>
        </td>
        <td style="width:33.33%;padding:10px 10px;text-align:center;border-right:1px solid #ccd;vertical-align:bottom;">
          <div style="min-height:70px;">{$unterschriftHtml}</div>
          <div style="border-top:1px solid #555;padding-top:3px;font-size:7pt;color:#666;">Unterschrift Pr&uuml;fer</div>
        </td>
        <td style="width:33.33%;padding:10px 10px;text-align:center;vertical-align:bottom;">
          <div style="border:1px dashed #bbb;min-height:70px;margin-bottom:2px;"></div>
          <div style="border-top:1px solid #555;padding-top:3px;font-size:7pt;color:#666;">Stempel / Firmenstempel</div>
        </td>
      </tr>
    </table>
    </div><!-- /sec-block Bestaetigung -->

    <p style="font-size:7pt;color:#888;margin-top:6px;text-align:center;">{$normFooter}</p>

  </div><!-- /body-pad -->
</body>
</html>
HTML;
        return $html;
    }
}
