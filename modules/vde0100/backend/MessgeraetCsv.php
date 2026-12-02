<?php
// ============================================================
// VDE 0100 – CSV-Austausch mit Prüfgeräte-Software (v3.0.37)
// ============================================================
// Export der Prüfstruktur (Gebäude → Verteiler → RCD → Stromkreis) inkl.
// Messwerten als CSV (Semikolon, Dezimalkomma, UTF-8 mit BOM) und Import von
// Messwerten aus CSV-/Excel-Exporten der Prüfgeräte-Software
// (Metrel ES Manager, Gossen Metrawatt ETC / IZYTRONIQ u.a.).
//
// Die herstellereigenen Dateiformate (.padfx, .etc, IZYTRONIQ-Datenbank) werden
// NICHT gelesen – beide Programme exportieren/importieren aber Excel/CSV mit frei
// zuordenbaren Spalten. Der Import erkennt deshalb viele Spaltennamen (Aliase).
// ============================================================

namespace App\Modules\Vde0100;

final class MessgeraetCsv
{
    public const FORMATE = ['standard', 'metrel', 'gossen'];

    /** Interne Spaltenschlüssel in Export-Reihenfolge. */
    private const SPALTEN = [
        'gebaeude', 'verteiler', 'rcd', 'stromkreis', 'typ', 'nennstrom', 'querschnitt',
        'riso', 'zs', 'zi', 're', 'rcd_id', 'rcd_tt', 'polaritaet', 'status', 'bkid',
    ];

    /** Spaltenüberschriften je Export-Vorlage. */
    private const KOEPFE = [
        'standard' => [
            'gebaeude' => 'Gebäude', 'verteiler' => 'Verteiler', 'rcd' => 'RCD', 'stromkreis' => 'Stromkreis',
            'typ' => 'Typ', 'nennstrom' => 'In (A)', 'querschnitt' => 'Querschnitt (mm²)',
            'riso' => 'Riso (MΩ)', 'zs' => 'Zs (Ω)', 'zi' => 'Zi (Ω)', 're' => 'Re (Ω)',
            'rcd_id' => 'IΔ (mA)', 'rcd_tt' => 'tA (ms)', 'polaritaet' => 'Polarität', 'status' => 'Status',
            'bkid' => 'BK-ID',
        ],
        'metrel' => [
            'gebaeude' => 'Objekt', 'verteiler' => 'Verteiler', 'rcd' => 'FI/RCD', 'stromkreis' => 'Stromkreis',
            'typ' => 'Schutzorgan', 'nennstrom' => 'In (A)', 'querschnitt' => 'Querschnitt (mm²)',
            'riso' => 'Riso (MΩ)', 'zs' => 'Z (L-PE) (Ω)', 'zi' => 'Z (L-N) (Ω)', 're' => 'R (PE) (Ω)',
            'rcd_id' => 'IΔ (mA)', 'rcd_tt' => 't IΔN (ms)', 'polaritaet' => 'Drehfeld/Polarität', 'status' => 'Status',
            'bkid' => 'BK-ID',
        ],
        'gossen' => [
            'gebaeude' => 'Gebäude', 'verteiler' => 'Verteiler', 'rcd' => 'RCD', 'stromkreis' => 'Stromkreis',
            'typ' => 'Sicherungstyp', 'nennstrom' => 'IN (A)', 'querschnitt' => 'Querschnitt (mm²)',
            'riso' => 'RISO (MΩ)', 'zs' => 'ZL-PE (Ω)', 'zi' => 'ZL-N (Ω)', 're' => 'RE (Ω)',
            'rcd_id' => 'IΔ (mA)', 'rcd_tt' => 'tA (ms)', 'polaritaet' => 'Polarität', 'status' => 'Bewertung',
            'bkid' => 'BK-ID',
        ],
    ];

    /**
     * Erkannte Spaltennamen (normalisiert: klein, ohne Einheit in Klammern, nur a-z0-9).
     * Reihenfolge ist egal; der erste Treffer je Spalte gewinnt.
     */
    private const ALIASE = [
        'bkid'       => ['bkid', 'baukalkulationid'],
        // ETC-Exporte aus v3.0.38/39 (Prüfobjekt-Struktur): BK-Kennung in der Prüfobjekt-ID;
        // aus diesen Spalten zählen nur Werte mit „BK-“-Präfix
        'serien'     => ['pruefobjektseriennummer', 'seriennummer'],
        'objektid'   => ['pruefobjektid'],
        'gebaeude'   => ['gebaeude', 'gebude', 'building', 'objekt', 'object', 'liegenschaft', 'anlage',
                         'gebaeudebezeichnung'],
        'verteiler'  => ['verteiler', 'unterverteiler', 'verteilung', 'verteilerbezeichnung', 'distributionboard',
                         'board', 'db', 'uv', 'schaltschrank', 'ebenebezeichnung'],
        'rcd'        => ['rcd', 'fi', 'firc', 'firccb', 'fircd', 'rcdgruppe', 'figruppe', 'fischalter', 'rccb',
                         'rcdbezeichnung', 'raumbezeichnung'],
        'stromkreis' => ['stromkreis', 'stromkreisbezeichnung', 'stromkreisnr', 'abgang', 'circuit', 'circuitname',
                         'sicherung', 'bezeichnung', 'name', 'messstelle', 'betriebsmittel', 'pruefobjektbezeichnung'],
        'typ'        => ['typ', 'schutzorgan', 'sicherungstyp', 'protectiontype', 'type', 'charakteristik',
                         'stromkreischarakteristik'],
        'nennstrom'  => ['in', 'nennstrom', 'inenn', 'ratedcurrent', 'stromkreisnennstrom'],
        'querschnitt'=> ['querschnitt', 'leiterquerschnitt', 'crosssection', 'mm2', 'mm', 'stromkreisquerschnitt'],
        // Stammdaten des RCD (ETC-Strukturdatei) – nur für neu anzulegende RCDs (Vorschlag beim Import)
        'rcd_typ'        => ['rcdtype', 'rcdtyp', 'fityp'],
        'rcd_nennfehler' => ['rcdnennfehlerstrom', 'nennfehlerstrom', 'finennfehlerstrom'],
        'rcd_nennstrom'  => ['rcdnennstrom', 'finennstrom'],
        'riso'       => ['riso', 'risolation', 'isor', 'isolationswiderstand', 'isolation', 'insulationresistance',
                         'rinsulation', 'risoln', 'risolpe', 'risonpe'],
        'zs'         => ['zs', 'zlpe', 'zloop', 'zschleife', 'schleifenimpedanz', 'schleifenwiderstand', 'zlooplpe'],
        'zi'         => ['zi', 'zln', 'zline', 'netzimpedanz', 'netzinnenwiderstand', 'zlinln'],
        're'         => ['re', 'rpe', 'rlo', 'rlow', 'rlowohm', 'erdungswiderstand', 'schutzleiterwiderstand',
                         'durchgaengigkeitschutzleiter', 'rcontinuity', 'r2', 'r1r2'],
        'rcd_id'     => ['id', 'idn', 'ia', 'iausl', 'ausloesestrom', 'auslosestrom', 'idelta', 'irca'],
        'rcd_tt'     => ['ta', 'tidn', 'tid', 'tausl', 'ausloesezeit', 'auslosezeit', 'tdelta', 'trcd'],
        'polaritaet' => ['polaritaet', 'polarity', 'drehfeld', 'drehfeldpolaritaet', 'phasesequence'],
        'status'     => ['status', 'bewertung', 'ergebnis', 'result', 'pruefstatus', 'passfail'],
    ];

    /** Messwert-Spalten → Feld in vde0100_sicherungen. */
    public const MESSFELDER = [
        'riso' => 'messung_iso', 'zs' => 'messung_zs', 'zi' => 'messung_zi', 're' => 'messung_re',
    ];

    /** Feste Spaltenfolge der ETC-Strukturdatei „ortsfeste Anlagen“ (19 Spalten, ab v3.0.40). */
    public const ETC_KOPF = [
        'Kunde ID', 'Kunde Bezeichnung', 'Gebäude ID', 'Gebäude Bezeichnung', 'Verteiler ID', 'Verteiler Bezeichnung',
        'RCD ID', 'RCD Bezeichnung', 'RCD Charakteristik', 'RCD Type', 'RCD Nennfehlerstrom', 'RCD Nennstrom',
        'Stromkreis ID', 'Stromkreis Bezeichnung', 'Stromkreis Leitungstyp', 'Stromkreis Leitungslänge',
        'Stromkreis Querschnitt', 'Stromkreis Charakteristik', 'Stromkreis Nennstrom',
    ];

    // ── Export ────────────────────────────────────────────────

    /**
     * Strukturdatei für Gossen Metrawatt ETC, ortsfeste Anlagen:
     * Kunde → Gebäude → Verteiler → RCD → Stromkreis, eine Zeile je Stromkreis (RCD ohne Stromkreise bzw.
     * leere Verteiler/Gebäude als eigene Zeile, Direktabgänge mit leeren RCD-Spalten).
     * ETC zeigt die IDs als Namen an – sie sind deshalb die lesbaren Bezeichnungen (innerhalb der
     * übergeordneten Ebene eindeutig, notfalls mit „(2)“). Der Rückimport ordnet über die Bezeichnungen zu.
     *
     * @param array{protokollId: int, titel: string, projektnummer?: string, kundeId?: int|null, kunde?: string} $kopf
     * @param list<array<string, mixed>> $gebaeude Baum wie protokoll_get
     */
    public static function exportEtc(array $kopf, array $gebaeude): string
    {
        $projektnr = trim((string)($kopf['projektnummer'] ?? ''));
        $kunde = trim((string)($kopf['kunde'] ?? ''))
            ?: trim(implode(' ', array_filter([$projektnr, trim((string)$kopf['titel'])])))
            ?: 'Protokoll ' . (int)$kopf['protokollId'];
        $kundeSp = [$kunde, $kunde];

        $zeilen = [self::ETC_KOPF];
        $gebIds = [];
        foreach ($gebaeude as $g) {
            $gBez = trim((string)($g['bezeichnung'] ?? ''));
            $gebSp = [self::eindeutig($gebIds, trim($projektnr . ' ' . ($gBez !== '' ? $gBez : 'Gebäude ' . (int)($g['id'] ?? 0)))), $gBez];
            $verteiler = (array)($g['verteiler'] ?? []);
            if ($verteiler === []) {
                $zeilen[] = self::etcZeile([...$kundeSp, ...$gebSp]);
            }
            $vIds = [];
            foreach ($verteiler as $v) {
                $vBez = trim((string)($v['bezeichnung'] ?? ''));
                $basis = [...$kundeSp, ...$gebSp,
                    self::eindeutig($vIds, $vBez !== '' ? $vBez : 'Verteiler ' . (int)($v['id'] ?? 0)), $vBez];
                $rIds = [];
                $skIds = [];
                $leer = true;
                foreach ((array)($v['rcd'] ?? []) as $r) {
                    $rBez = trim((string)($r['bezeichnung'] ?? ''));
                    $rcdSp = [self::eindeutig($rIds, $rBez !== '' ? $rBez : 'RCD ' . (int)($r['id'] ?? 0)), $rBez, '',
                        trim((string)($r['typ'] ?? '')), self::zahl($r['nennfehlerstrom'] ?? null), self::zahl($r['nennstrom'] ?? null)];
                    $sk = (array)($r['sicherungen'] ?? []);
                    if ($sk === []) {
                        $zeilen[] = self::etcZeile([...$basis, ...$rcdSp]);
                    }
                    foreach ($sk as $s) {
                        $zeilen[] = self::etcZeile([...$basis, ...$rcdSp, ...self::etcStromkreis($s, $skIds)]);
                    }
                    $leer = false;
                }
                foreach ((array)($v['sicherungenDirekt'] ?? []) as $s) {
                    $zeilen[] = self::etcZeile([...$basis, '', '', '', '', '', '', ...self::etcStromkreis($s, $skIds)]);
                    $leer = false;
                }
                if ($leer) {
                    $zeilen[] = self::etcZeile($basis);
                }
            }
        }

        $out = "\u{FEFF}";
        foreach ($zeilen as $z) {
            $out .= implode(';', array_map([self::class, 'feld'], $z)) . "\r\n";
        }
        return $out;
    }

    /**
     * @param array<string, true> $ids bereits vergebene IDs (Schreibweise egal) der Ebene
     * @return list<string> Stromkreis-Spalten 13–19
     */
    private static function etcStromkreis(array $s, array &$ids): array
    {
        $bez = trim((string)($s['bezeichnung'] ?? ''));
        return [self::eindeutig($ids, $bez !== '' ? $bez : 'Stromkreis ' . (int)($s['id'] ?? 0)), $bez, '', '',
            str_replace('.', ',', trim((string)($s['leiterquerschnitt'] ?? ''))), '', self::zahl($s['nennstrom'] ?? null)];
    }

    /** @param list<string> $werte @return list<string> auf ETC_KOPF-Breite aufgefüllt */
    private static function etcZeile(array $werte): array
    {
        return array_pad($werte, count(self::ETC_KOPF), '');
    }

    /** @param array<string, true> $vergeben */
    private static function eindeutig(array &$vergeben, string $id): string
    {
        $basis = $id;
        for ($n = 2; isset($vergeben[self::norm($id)]); $n++) {
            $id = $basis . ' (' . $n . ')';
        }
        $vergeben[self::norm($id)] = true;
        return $id;
    }

    /**
     * @param list<array<string, mixed>> $gebaeude Baum wie protokoll_get (verteiler → rcd → sicherungen, sicherungenDirekt)
     */
    public static function export(array $gebaeude, string $format): string
    {
        $kopf = self::KOEPFE[$format] ?? self::KOEPFE['standard'];
        $zeilen = [array_map(static fn(string $k): string => $kopf[$k], self::SPALTEN)];

        foreach ($gebaeude as $g) {
            foreach ((array)($g['verteiler'] ?? []) as $v) {
                $basis = ['gebaeude' => (string)($g['bezeichnung'] ?? ''), 'verteiler' => (string)($v['bezeichnung'] ?? '')];
                foreach ((array)($v['rcd'] ?? []) as $r) {
                    $rcdBez = (string)($r['bezeichnung'] ?? '');
                    // RCD-Zeile (ohne Stromkreis) trägt die FI-Messung IΔ / tA
                    $zeilen[] = self::zeile($basis + [
                        'rcd'       => $rcdBez,
                        'typ'       => trim('RCD ' . (string)($r['typ'] ?? '')),
                        'nennstrom' => self::zahl($r['nennstrom'] ?? null),
                        'rcd_id'    => self::zahl($r['messung_rcd_id'] ?? null),
                        'rcd_tt'    => self::zahl($r['messung_rcd_tt'] ?? null),
                    ]);
                    foreach ((array)($r['sicherungen'] ?? []) as $s) {
                        $zeilen[] = self::zeile($basis + ['rcd' => $rcdBez] + self::stromkreisWerte($s));
                    }
                }
                foreach ((array)($v['sicherungenDirekt'] ?? []) as $s) {
                    $zeilen[] = self::zeile($basis + ['rcd' => ''] + self::stromkreisWerte($s));
                }
            }
        }

        $out = "\u{FEFF}";
        foreach ($zeilen as $z) {
            $out .= implode(';', array_map([self::class, 'feld'], $z)) . "\r\n";
        }
        return $out;
    }

    /** @return array<string, string> */
    private static function stromkreisWerte(array $s): array
    {
        return [
            'stromkreis'  => (string)($s['bezeichnung'] ?? ''),
            'typ'         => (string)($s['typ'] ?? ''),
            'nennstrom'   => self::zahl($s['nennstrom'] ?? null),
            'querschnitt' => (string)($s['leiterquerschnitt'] ?? ''),
            'riso'        => self::zahl($s['messung_iso'] ?? null),
            'zs'          => self::zahl($s['messung_zs'] ?? null),
            'zi'          => self::zahl($s['messung_zi'] ?? null),
            're'          => self::zahl($s['messung_re'] ?? null),
            'polaritaet'  => (string)($s['messung_polaritaet'] ?? ''),
            'status'      => (string)($s['pruefstatus'] ?? ''),
            'bkid'        => isset($s['id']) ? (string)(int)$s['id'] : '',
        ];
    }

    /** @param array<string, string> $werte @return list<string> */
    private static function zeile(array $werte): array
    {
        return array_map(static fn(string $k): string => (string)($werte[$k] ?? ''), self::SPALTEN);
    }

    private static function zahl(mixed $w): string
    {
        if ($w === null || $w === '' || !is_numeric($w)) return '';
        $s = rtrim(rtrim(number_format((float)$w, 4, ',', ''), '0'), ',');
        return $s === '-0' ? '0' : $s;
    }

    private static function feld(string $w): string
    {
        // CSV-/Formel-Injection in Excel verhindern (OWASP)
        if ($w !== '' && strpbrk($w[0], '=+-@') !== false && !is_numeric(str_replace(',', '.', $w))) {
            $w = "'" . $w;
        }
        if (strpbrk($w, ";\"\r\n") !== false) {
            $w = '"' . str_replace('"', '""', $w) . '"';
        }
        return $w;
    }

    // ── Import ────────────────────────────────────────────────

    /**
     * Zerlegt eine CSV-Datei in Datensätze mit internen Spaltenschlüsseln.
     *
     * @return array{zeilen: list<array<string, string>>, spalten: list<string>, unbekannt: list<string>}
     */
    public static function parse(string $csv): array
    {
        $csv = self::nachUtf8($csv);
        $csv = preg_replace('/^\x{FEFF}/u', '', $csv) ?? $csv;
        $csv = str_replace(["\r\n", "\r"], "\n", $csv);

        $ersteZeile = strtok($csv, "\n") ?: '';
        $trenner = ';';
        $max = -1;
        foreach ([';', "\t", ','] as $t) {
            $n = substr_count($ersteZeile, $t);
            if ($n > $max) { $max = $n; $trenner = $t; }
        }

        $roh = [];
        $fh = fopen('php://temp', 'r+');
        if ($fh === false) return ['zeilen' => [], 'spalten' => [], 'unbekannt' => []];
        fwrite($fh, $csv);
        rewind($fh);
        while (($r = fgetcsv($fh, 0, $trenner, '"', '')) !== false) {
            if ($r === [null]) continue;
            $roh[] = array_map(static fn($c): string => trim((string)$c), $r);
            if (count($roh) > 10001) break;
        }
        fclose($fh);
        if ($roh === []) return ['zeilen' => [], 'spalten' => [], 'unbekannt' => []];

        $kopf = array_shift($roh);
        $zuordnung = [];
        $unbekannt = [];
        foreach ($kopf as $i => $name) {
            $key = self::spalteZu($name, $zuordnung);
            if ($key === null) {
                if ($name !== '') $unbekannt[] = $name;
                continue;
            }
            $zuordnung[$key] = $i;
        }

        $zeilen = [];
        foreach ($roh as $r) {
            $z = [];
            foreach ($zuordnung as $key => $i) {
                $z[$key] = ltrim($r[$i] ?? '', "'");
            }
            if (implode('', $z) === '') continue;
            $zeilen[] = $z;
        }
        return ['zeilen' => $zeilen, 'spalten' => array_keys($zuordnung), 'unbekannt' => $unbekannt];
    }

    /** @param array<string, int> $schonBelegt */
    private static function spalteZu(string $name, array $schonBelegt): ?string
    {
        // Einheiten in Klammern entfernen – „Z (L-PE)“ bleibt aber erhalten
        $einheit = '/\(\s*(?:[kmMG]?Ω|[kmMG]?ohm|mA|A|ms|s|V|mm²|mm2|%)\s*\)|\[[^\]]*\]/u';
        $n = self::norm(preg_replace($einheit, '', $name) ?? $name);
        // „IΔ“/„I∆N“ → id/idn, „tA“ → ta
        $n = str_replace(['ä', 'ö', 'ü', 'ß', 'δ', '∆'], ['ae', 'oe', 'ue', 'ss', 'd', 'd'], $n);
        $n = preg_replace('/[^a-z0-9]/', '', $n) ?? '';
        if ($n === '') return null;
        foreach (self::ALIASE as $key => $liste) {
            if (isset($schonBelegt[$key])) continue;
            if (!in_array($n, $liste, true)) continue;
            // „ID“/„Ia“ allein ist meist eine Datensatz-Nummer – nur mit Δ oder mA als Auslösestrom werten
            if ($key === 'rcd_id' && in_array($n, ['id', 'ia'], true)
                && !preg_match('/[Δ∆δ]|delta|\bmA\b/iu', $name)) {
                return null;
            }
            return $key;
        }
        return null;
    }

    /**
     * Zahl aus Messgeräte-Notation: Dezimalkomma, Einheiten, „>999“/„<0,01“ → Grenzwert.
     * „OL“, „---“, „n.g.“ u.ä. → null (kein Messwert, Feld bleibt unverändert).
     */
    public static function messwert(string $w): ?float
    {
        $w = trim($w);
        if ($w === '') return null;
        $w = str_replace(["\u{2009}", "\u{00A0}", ' '], '', $w);
        // Tausenderpunkt nur zusammen mit Dezimalkomma („1.234,5“); „1.234“ ist ein Dezimalpunkt (engl. Export)
        if (!preg_match('/^[<>≥≤]?=?(-?\d{1,3}(?:\.\d{3})+,\d+|-?\d+(?:[.,]\d+)?)/u', $w, $m)) return null;
        $z = $m[1];
        if (str_contains($z, '.') && str_contains($z, ',')) {
            $z = str_replace('.', '', $z);
        }
        $z = str_replace(',', '.', $z);
        $f = (float)$z;
        // Einheiten mit Präfix (kΩ, GΩ, mΩ) auf die Feld-Einheit wird bewusst NICHT umgerechnet –
        // die Spalten der Prüfsoftware sind einheitlich (MΩ bzw. Ω, mA, ms).
        return $f;
    }

    /** ok / fehler / '' aus Freitext (i.O., Pass, ✓, n.i.O., Fail …). */
    public static function bewertung(string $w): string
    {
        $n = self::norm($w);
        if ($n === '') return '';
        if (preg_match('/^(n\.?\s*i\.?\s*o|nio|fail|fehler|nicht\s*ok|nok|✗|✘|falsch|mangel)/u', $n) || $n === 'x') return 'fehler';
        if (preg_match('/^(i\.?\s*o|io|ok|pass|bestanden|✓|✔|richtig|rechts|korrekt|ja)/u', $n)) return 'ok';
        if (preg_match('/^(offen|ausstehend|open|n\.?\s*g|nicht\s*gepr)/u', $n)) return 'ausstehend';
        return '';
    }

    public static function norm(string $s): string
    {
        return preg_replace('/\s+/u', ' ', mb_strtolower(trim($s))) ?? '';
    }

    private static function nachUtf8(string $s): string
    {
        if (str_starts_with($s, "\xFF\xFE") || str_starts_with($s, "\xFE\xFF")) {
            $c = mb_convert_encoding($s, 'UTF-8', 'UTF-16');
            return is_string($c) ? $c : $s;
        }
        if (mb_check_encoding($s, 'UTF-8')) return $s;
        $c = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        return is_string($c) ? $c : $s;
    }
}
