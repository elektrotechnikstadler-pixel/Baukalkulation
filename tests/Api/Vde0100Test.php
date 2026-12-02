<?php

declare(strict_types=1);

namespace Tests\Api;

use Tests\Support\ApiResponse;

/**
 * VDE 0100 (v3.0.37): Abgänge ohne RCD, Fixiert-Schutz, Kopie, KI-Scan (PDF, mehrere
 * Verteiler) und Messgeräte-CSV-Austausch (Metrel / Gossen Metrawatt).
 */
final class Vde0100Test extends ApiTestCase
{
    private function vdeFehler(int $status, ApiResponse $r): void
    {
        $this->assertSame($status, $r->status, $r->describe());
    }

    /** @return array{p:int, g:int, v:int, rcd:int, sRcd:int, sDirekt:int} */
    private function anlage(): array
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['modul_vde0100' => true]));
        $p = (int) $this->assertOk($this->api->module('vde0100', 'protokoll_save', [
            'titel' => 'Testprotokoll', 'messgeraet_hersteller' => 'Metrel', 'messgeraet_typ' => 'MI 3155',
            'messgeraet_kalibrierung' => '2026-01-15',
        ]))['id'];
        $g = (int) $this->assertOk($this->api->module('vde0100', 'gebaeude_save', ['protokollId' => $p, 'bezeichnung' => 'Haus']))['id'];
        $v = (int) $this->assertOk($this->api->module('vde0100', 'verteiler_save', ['gebaeudeId' => $g, 'bezeichnung' => 'UV EG']))['id'];
        $rcd = (int) $this->assertOk($this->api->module('vde0100', 'rcd_save', ['verteilerId' => $v, 'bezeichnung' => 'FI1', 'nennfehlerstrom' => 30]))['id'];
        $sRcd = (int) $this->assertOk($this->api->module('vde0100', 'sicherung_save', ['rcdId' => $rcd, 'bezeichnung' => 'Küche', 'nennstrom' => 16]))['id'];
        $sDirekt = (int) $this->assertOk($this->api->module('vde0100', 'sicherung_save', ['rcdId' => null, 'verteilerId' => $v, 'bezeichnung' => 'Herd']))['id'];
        return compact('p', 'g', 'v', 'rcd', 'sRcd', 'sDirekt');
    }

    private function verteilerAus(int $protokollId): array
    {
        return $this->assertOk($this->api->module('vde0100', 'protokoll_get', ['id' => $protokollId]))['protokoll']['gebaeude'][0]['verteiler'][0];
    }

    public function testAbgangOhneRcdBleibtUeberWeitereRequestsErhalten(): void
    {
        $a = $this->anlage();
        // Vor v3.0.37 lief die v2.7.2-Migration bei jedem Request und schob den Abgang in ein Schein-RCD.
        $this->assertOk($this->api->module('vde0100', 'protokoll_list'));
        $v = $this->verteilerAus($a['p']);

        $this->assertCount(1, $v['rcd']);
        $this->assertSame(['Herd'], array_column($v['sicherungenDirekt'], 'bezeichnung'));
    }

    public function testFixiertesProtokollSperrtLoeschenUndAendern(): void
    {
        $a = $this->anlage();
        $this->assertOk($this->api->module('vde0100', 'protokoll_fixieren', ['id' => $a['p']]));

        $this->vdeFehler(400, $this->api->module('vde0100', 'sicherung_delete', ['id' => $a['sDirekt']]));
        $this->vdeFehler(400, $this->api->module('vde0100', 'sicherung_save', ['id' => $a['sRcd'], 'rcdId' => $a['rcd'], 'bezeichnung' => 'X']));
        $this->vdeFehler(400, $this->api->module('vde0100', 'sicherung_save', ['verteilerId' => $a['v'], 'bezeichnung' => 'Neu']));
        $this->vdeFehler(400, $this->api->module('vde0100', 'rcd_delete', ['id' => $a['rcd']]));
        $this->vdeFehler(400, $this->api->module('vde0100', 'verteiler_delete', ['id' => $a['v']]));
        $this->vdeFehler(400, $this->api->module('vde0100', 'gebaeude_delete', ['id' => $a['g']]));
        $this->vdeFehler(400, $this->api->module('vde0100', 'messgeraet_import', ['protokollId' => $a['p'], 'csv' => "Stromkreis;Zs\nHerd;0,5"]));

        $v = $this->verteilerAus($a['p']);
        $this->assertSame('Küche', $v['rcd'][0]['sicherungen'][0]['bezeichnung']);
        $this->assertCount(1, $v['sicherungenDirekt']);
    }

    public function testUnbekannteElternLiefern404(): void
    {
        $this->anlage();
        $this->vdeFehler(404, $this->api->module('vde0100', 'verteiler_save', ['gebaeudeId' => 999999, 'bezeichnung' => 'X']));
        $this->vdeFehler(404, $this->api->module('vde0100', 'sicherung_save', ['verteilerId' => 999999, 'bezeichnung' => 'X']));
    }

    public function testKopieUebernimmtDirektabgaengeUndMessgeraet(): void
    {
        $a = $this->anlage();
        $neu = (int) $this->assertOk($this->api->module('vde0100', 'protokoll_kopieren', ['id' => $a['p']]))['newId'];
        $p = $this->assertOk($this->api->module('vde0100', 'protokoll_get', ['id' => $neu]))['protokoll'];

        $this->assertSame('Metrel', $p['messgeraet_hersteller']);
        $this->assertSame('MI 3155', $p['messgeraet_typ']);
        $this->assertSame(['Herd'], array_column($p['gebaeude'][0]['verteiler'][0]['sicherungenDirekt'], 'bezeichnung'));
    }

    public function testVerteilerLoeschenEntferntAuchDirektabgaenge(): void
    {
        $a = $this->anlage();
        $this->assertOk($this->api->module('vde0100', 'verteiler_delete', ['id' => $a['v']]));
        // Ein verwaister Direktabgang würde hier noch auffindbar sein und ein Update erlauben.
        $this->vdeFehler(404, $this->api->module('vde0100', 'sicherung_save', ['verteilerId' => $a['v'], 'bezeichnung' => 'Herd']));
        $this->assertSame([], $this->assertOk($this->api->module('vde0100', 'protokoll_get', ['id' => $a['p']]))['protokoll']['gebaeude'][0]['verteiler']);
    }

    public function testKiScanPdfMitMehrerenVerteilernUndImportOhneRcd(): void
    {
        $a = $this->anlage();
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => 'fake-vde']));

        $this->vdeFehler(400, $this->api->module('vde0100', 'verteiler_ki_scan', ['mimeType' => 'text/plain', 'data' => base64_encode('x')]));
        $j = $this->assertOk($this->api->module('vde0100', 'verteiler_ki_scan', ['mimeType' => 'application/pdf', 'data' => base64_encode('%PDF-1.4 test')]));

        $this->assertSame(['HV Keller', 'UV OG'], array_column($j['verteilerListe'], 'bezeichnung'));
        $this->assertSame('HV Keller', $j['verteiler']['bezeichnung'], 'Altes Feld für ältere Clients');
        $gruppen = $j['verteilerListe'][0]['rcd_gruppen'];
        $this->assertFalse($gruppen[0]['ohne_rcd']);
        $this->assertTrue($gruppen[1]['ohne_rcd']);

        $this->assertOk($this->api->module('vde0100', 'verteiler_ki_import', ['gebaeudeId' => $a['g'], 'daten' => $j['verteilerListe'][0]]));
        $neu = $this->assertOk($this->api->module('vde0100', 'protokoll_get', ['id' => $a['p']]))['protokoll']['gebaeude'][0]['verteiler'][1];
        $this->assertSame('HV Keller', $neu['bezeichnung']);
        $this->assertSame(['FI 40A/30mA'], array_column($neu['rcd'], 'bezeichnung'));
        $this->assertSame(['Herd'], array_column($neu['sicherungenDirekt'], 'bezeichnung'));
    }

    public function testMessgeraetExportUndImport(): void
    {
        $a = $this->anlage();

        $exp = $this->assertOk($this->api->module('vde0100', 'messgeraet_export', ['id' => $a['p'], 'format' => 'metrel']));
        $this->assertStringEndsWith('.csv', $exp['dateiname']);
        $this->assertStringContainsString('UV EG', $exp['csv']);
        $this->assertStringContainsString('Herd', $exp['csv']);

        $csv = "Gebäude;Verteiler;RCD;Stromkreis;Riso (MΩ);Z (L-PE) (Ω);IΔ (mA);tA (ms);Bewertung\r\n"
            . "Haus;UV EG;FI1;Küche;>999;0,42;21;18,5;i.O.\r\n"
            . "Haus;UV EG;;Herd;250;0,61;;;n.i.O.\r\n"
            . "Haus;UV OG;;Bad;1;1;;;ok\r\n";

        $vorschau = $this->assertOk($this->api->module('vde0100', 'messgeraet_import', ['protokollId' => $a['p'], 'csv' => $csv, 'vorschau' => true]));
        $this->assertSame(3, $vorschau['zeilen']);
        $this->assertSame(2, $vorschau['zugeordnet']);
        $this->assertSame(2, $vorschau['stromkreise']);
        $this->assertSame(1, $vorschau['rcds']);
        $this->assertSame('Verteiler nicht gefunden', $vorschau['nichtZugeordnet'][0]['grund']);
        $this->assertNull($this->verteilerAus($a['p'])['rcd'][0]['sicherungen'][0]['messung_zs'], 'Vorschau schreibt nicht');

        $this->assertOk($this->api->module('vde0100', 'messgeraet_import', ['protokollId' => $a['p'], 'csv' => $csv, 'vorschau' => false]));
        $v = $this->verteilerAus($a['p']);
        $kueche = $v['rcd'][0]['sicherungen'][0];
        $this->assertEquals(999, $kueche['messung_iso']);
        $this->assertSame(0.42, $kueche['messung_zs']);
        $this->assertSame('ok', $kueche['pruefstatus']);
        $this->assertEquals(21, $v['rcd'][0]['messung_rcd_id']);
        $this->assertSame(18.5, $v['rcd'][0]['messung_rcd_tt']);
        $this->assertSame(0.61, $v['sicherungenDirekt'][0]['messung_zs']);
        $this->assertSame('fehler', $v['sicherungenDirekt'][0]['pruefstatus']);

        // RCD-Zeile nach der Stromkreiszeile: der eigene RCD-Messwert gewinnt
        $spaet = "Verteiler;RCD;Stromkreis;IΔ (mA);tA (ms)\r\nUV EG;FI1;Küche;15;10\r\nUV EG;FI1;;24;30\r\n";
        $this->assertOk($this->api->module('vde0100', 'messgeraet_import', ['protokollId' => $a['p'], 'csv' => $spaet]));
        $rcd = $this->verteilerAus($a['p'])['rcd'][0];
        $this->assertEquals(24, $rcd['messung_rcd_id']);
        $this->assertEquals(30, $rcd['messung_rcd_tt']);

        $this->vdeFehler(400, $this->api->module('vde0100', 'messgeraet_import', ['protokollId' => $a['p'], 'csv' => "Stromkreis;Kommentar\nHerd;x"]));
        $this->vdeFehler(404, $this->api->module('vde0100', 'messgeraet_import', ['protokollId' => 999999, 'csv' => $csv]));
    }

    public function testGossenEtcStrukturOrtsfesteAnlagenUndRueckimport(): void
    {
        $a = $this->anlage();

        $exp = $this->assertOk($this->api->module('vde0100', 'messgeraet_export', ['id' => $a['p'], 'format' => 'gossen']));
        $zeilen = array_map(
            static fn(string $z): array => str_getcsv($z, ';', '"', ''),
            array_values(array_filter(explode("\r\n", ltrim($exp['csv'], "\u{FEFF}")))),
        );
        $this->assertSame(['Kunde ID', 'Kunde Bezeichnung', 'Gebäude ID'], array_slice($zeilen[0], 0, 3));
        $this->assertSame(['RCD ID', 'Stromkreis ID', 'Stromkreis Nennstrom'], [$zeilen[0][6], $zeilen[0][12], $zeilen[0][18]]);
        foreach ($zeilen as $z) {
            $this->assertCount(19, $z);
        }
        // eine Zeile je Stromkreis; IDs sind lesbare Bezeichnungen (ETC zeigt die ID als Namen)
        $this->assertCount(3, $zeilen);
        [$kueche, $herd] = array_slice($zeilen, 1);
        $this->assertSame(
            ['Testprotokoll', 'Testprotokoll', 'Haus', 'Haus', 'UV EG', 'UV EG', 'FI1', 'FI1', '', '', '30', '',
                'Küche', 'Küche', '', '', '', '', '16'],
            $kueche,
        );
        $this->assertSame(['', '', '', '', '', '', 'Herd', 'Herd'], array_slice($herd, 6, 8));
        $this->assertStringNotContainsString('BK-', $exp['csv']);

        // Rückimport im ETC-Spaltenformat über die Bezeichnungen, RCD-Zeile ohne Stromkreis = FI-Messung
        $csv = implode(';', \App\Modules\Vde0100\MessgeraetCsv::ETC_KOPF) . ";Zs (Ω);IΔ (mA)\r\n"
            . "Kunde;Kunde;Haus;Haus;UV EG;UV EG;FI1;FI1;;A;30;40;Küche;Küche;;;2,5;B;16;0,41;\r\n"
            . "Kunde;Kunde;Haus;Haus;UV EG;UV EG;FI1;FI1;;A;30;40;;;;;;;;;23\r\n"
            . "Kunde;Kunde;Haus;Haus;UV EG;UV EG;;;;;;;Herd;Herd;;;;;;0,62;\r\n";
        $erg = $this->assertOk($this->api->module('vde0100', 'messgeraet_import', ['protokollId' => $a['p'], 'csv' => $csv]));
        $this->assertSame(3, $erg['zugeordnet'], json_encode($erg['nichtZugeordnet'] ?? []));
        $v = $this->verteilerAus($a['p']);
        $this->assertSame(0.41, $v['rcd'][0]['sicherungen'][0]['messung_zs']);
        $this->assertEquals(23, $v['rcd'][0]['messung_rcd_id']);
        $this->assertSame(0.62, $v['sicherungenDirekt'][0]['messung_zs']);

        // Dateien aus v3.0.38/39 (Prüfobjekt-Struktur): Seriennummer/Prüfobjekt-ID „BK-…“; numerische Fremd-IDs werden nicht als BK-ID gewertet
        $csv = "Prüfobjekt ID;Prüfobjekt Seriennummer;Zs (Ω);IΔ (mA)\r\n"
            . '9;BK-' . $a['sDirekt'] . ";0,77;\r\n"
            . 'FI1;BK-R' . $a['rcd'] . ";;19\r\n";
        $erg = $this->assertOk($this->api->module('vde0100', 'messgeraet_import', ['protokollId' => $a['p'], 'csv' => $csv]));
        $this->assertSame(2, $erg['zugeordnet']);
        $v = $this->verteilerAus($a['p']);
        $this->assertSame(0.77, $v['sicherungenDirekt'][0]['messung_zs']);
        $this->assertEquals(19, $v['rcd'][0]['messung_rcd_id']);

        // Ohne Seriennummer: Zuordnung über Ebene/Raum/Prüfobjekt-Bezeichnung – auch das RCD selbst;
        // alte Dateien (v3.0.38/39) mit „BK-…“ in der Prüfobjekt-ID funktionieren weiter
        $csv = "Ebene Bezeichnung;Raum Bezeichnung;Prüfobjekt ID;Prüfobjekt Bezeichnung;Zs (Ω);IΔ (mA)\r\n"
            . "UV EG;FI1;Küche;Küche;0,33;\r\n"
            . "UV EG;FI1;FI1;FI1;;25\r\n"
            . 'UV EG;ohne RCD;BK-' . $a['sDirekt'] . ";anders;0,55;\r\n";
        $erg = $this->assertOk($this->api->module('vde0100', 'messgeraet_import', ['protokollId' => $a['p'], 'csv' => $csv]));
        $this->assertSame(3, $erg['zugeordnet'], json_encode($erg['nichtZugeordnet'] ?? []));
        $v = $this->verteilerAus($a['p']);
        $this->assertSame(0.33, $v['rcd'][0]['sicherungen'][0]['messung_zs']);
        $this->assertEquals(25, $v['rcd'][0]['messung_rcd_id']);
        $this->assertSame(0.55, $v['sicherungenDirekt'][0]['messung_zs']);
    }
}
