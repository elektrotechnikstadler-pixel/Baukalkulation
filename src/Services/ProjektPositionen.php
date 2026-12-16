<?php

namespace App\Services;

/**
 * Abrechenbare Projektpositionen (Material, Arbeitszeit, Pauschalen) mit Verkaufspreis –
 * eine Rechenquelle für IN-FORM-Export und Lexware-Übertragung (AP-20261126, B4, E-086).
 * JS-Gegenstück der Rechenregeln: public/kalkulation-summen.js (`bkMatVk`, `bkAzZaehlt`,
 * `bkKalkulationSummen`); gemeinsame Fallliste tests/fixtures/kalkulation/faelle.json (E-036).
 * Unproduktive Arbeitszeit (`unproduktiv`) ist nicht abrechenbar und fehlt hier komplett (AP-20261119 B3, F3).
 */
final class ProjektPositionen
{
    /**
     * @param array<string,mixed> $projekt          Projekt-JSON (baustellen.data)
     * @param array<int,array{name:string,preis:float}> $pauschalen Katalog, Preis in Euro
     * @param array<int,string> $stundenKategorien  stunden_katalog.id → Kategoriename
     * @return list<array{art:string,id:string,bezeichnung:string,artikelNr:string,menge:float,einheit:string,ep:float,kategorie:string,datum:string,kuerzel:string}>
     */
    public static function aus(array $projekt, array $pauschalen, array $stundenKategorien = []): array
    {
        $matKat = [];
        foreach ((array) ($projekt['matKategorien'] ?? []) as $k) {
            $matKat[(string) ($k['id'] ?? '')] = (string) ($k['name'] ?? '');
        }
        $out = [];
        foreach ((array) ($projekt['material'] ?? []) as $m) {
            $out[] = [
                'art'         => 'material',
                'id'          => (string) ($m['id'] ?? ''),
                'bezeichnung' => (string) ($m['bezeichnung'] ?? ''),
                'artikelNr'   => (string) ($m['artikelNr'] ?? $m['artikelnr'] ?? ''),
                'menge'       => (float) ($m['anzahl'] ?? 0),
                'einheit'     => (string) (($m['einheit'] ?? '') ?: 'Stk'),
                'ep'          => self::materialVk($m, (float) ($projekt['materialAufschlagGlobal'] ?? 0)),
                'kategorie'   => $matKat[(string) ($m['kategorieId'] ?? '')] ?? '',
                'datum'       => (string) ($m['datum'] ?? ''),
                'kuerzel'     => (string) ($m['erstelltVon'] ?? ''),
            ];
        }
        foreach ((array) ($projekt['arbeitszeit'] ?? []) as $a) {
            if (!is_array($a) || !self::arbeitszeitZaehlt($a)) {
                continue;
            }
            $kat = $stundenKategorien[(int) ($a['stundenKatId'] ?? 0)] ?? '';
            $out[] = [
                'art'         => 'arbeitszeit',
                'id'          => (string) ($a['id'] ?? ''),
                'bezeichnung' => (string) (($a['beschreibung'] ?? '') ?: 'Arbeitszeit'),
                'artikelNr'   => '',
                'menge'       => (float) ($a['stunden'] ?? 0),
                'einheit'     => 'Std',
                'ep'          => (float) ($a['stundenpreis'] ?? 0),
                'kategorie'   => $kat,
                'datum'       => (string) ($a['datum'] ?? ''),
                'kuerzel'     => (string) ($a['erstelltVon'] ?? ''),
            ];
        }
        foreach ((array) ($projekt['pauschalen'] ?? []) as $p) {
            $katalogId = (int) (is_array($p) ? ($p['id'] ?? 0) : $p);
            $def = $pauschalen[$katalogId] ?? null;
            $out[] = [
                'art'         => 'pauschale',
                'id'          => (string) (is_array($p) && isset($p['entryId']) ? $p['entryId'] : $katalogId),
                'bezeichnung' => (string) ($def['name'] ?? 'Pauschale'),
                'artikelNr'   => '',
                'menge'       => (float) (is_array($p) ? ($p['anzahl'] ?? 1) : 1),
                'einheit'     => 'psch',
                'ep'          => (float) ($def['preis'] ?? 0),
                'kategorie'   => '',
                'datum'       => (string) (is_array($p) ? ($p['datum'] ?? '') : ''),
                'kuerzel'     => '',
            ];
        }
        return $out;
    }

    /**
     * Positionen eines Angebots (Projekt → `angebote[]`): ein Abschnitt, Position = Material und/oder Lohn.
     * Textzeilen (`typ` = 'titel') bleiben als Überschrift erhalten (`text` = true, ohne Betrag).
     * JS-Gegenstück: public/angebot-kalkulation.js; gemeinsame Fallliste tests/fixtures/angebot/faelle.json.
     * @param array<string,mixed> $angebot
     * @return list<array{art:string,id:string,bezeichnung:string,artikelNr:string,menge:float,einheit:string,ep:float,kategorie:string,datum:string,kuerzel:string,beschreibung:string,text:bool}>
     */
    public static function ausAngebot(array $angebot): array
    {
        $out = [];
        foreach ((array) ($angebot['positionen'] ?? []) as $p) {
            if (!is_array($p)) {
                continue;
            }
            $text = ($p['typ'] ?? '') === 'titel';
            $out[] = [
                'art'          => 'angebot',
                'id'           => (string) ($p['id'] ?? ''),
                'bezeichnung'  => trim((string) ($p['bezeichnung'] ?? '')),
                'artikelNr'    => (string) ($p['artikelNr'] ?? ''),
                'menge'        => $text ? 0.0 : (float) ($p['menge'] ?? 0),
                'einheit'      => (string) (($p['einheit'] ?? '') ?: 'Stk'),
                'ep'           => $text ? 0.0 : self::angebotPosition($p)['ep'],
                'kategorie'    => '',
                'datum'        => '',
                'kuerzel'      => '',
                'beschreibung' => trim((string) ($p['langtext'] ?? '')),
                'text'         => $text,
            ];
        }
        return $out;
    }

    /**
     * Kalkulation einer Angebotsposition je Einheit: Material-VK = EK × (1 + Aufschlag), Lohn = Std × Stundensatz,
     * EP = Material-VK + Lohn (je 4 Stellen); Gesamt = Zeilenbetrag(Menge, EP).
     * @param array<string,mixed> $p
     * @return array{matVk:float,lohn:float,ep:float,gesamt:float,stunden:float,ekGesamt:float}
     */
    public static function angebotPosition(array $p): array
    {
        if (($p['typ'] ?? '') === 'titel') {
            return ['matVk' => 0.0, 'lohn' => 0.0, 'ep' => 0.0, 'gesamt' => 0.0, 'stunden' => 0.0, 'ekGesamt' => 0.0];
        }
        $menge = (float) ($p['menge'] ?? 0);
        $ek = (float) ($p['ek'] ?? 0);
        $matVk = round($ek * (1 + ((float) ($p['aufschlag'] ?? 0)) / 100), 4);
        $std = (float) ($p['lohnStd'] ?? 0);
        $lohn = round($std * (float) ($p['stundensatz'] ?? 0), 4);
        $ep = round($matVk + $lohn, 4);
        return ['matVk' => $matVk, 'lohn' => $lohn, 'ep' => $ep, 'gesamt' => self::zeilenbetrag($menge, $ep),
            'stunden' => round($menge * $std, 4), 'ekGesamt' => round($menge * $ek, 2)];
    }

    /** Zeilenbetrag: Menge (4 Stellen) × Einzelpreis (4 Stellen), auf Cent – gilt für Export und Lexware. */
    public static function zeilenbetrag(float $menge, float $ep): float
    {
        return round(round($menge, 4) * round($ep, 4), 2);
    }

    /**
     * Verkaufs-Einzelpreis Material (EK × Aufschlag × globaler Aufschlag × Rabatt bzw. VK direkt).
     * `ohneGlobalAufschlag`: nur der globale Aufschlag entfällt, der Positionsaufschlag bleibt.
     */
    public static function materialVk(array $m, float $globalAufschlag): float
    {
        $ek = (float) ($m['ek'] ?? 0);
        $rabattF = 1 - ((float) ($m['rabatt'] ?? 0)) / 100;
        if (!empty($m['vkDirekt'])) {
            return $ek * $rabattF;
        }
        $ga = empty($m['ohneGlobalAufschlag']) ? $globalAufschlag : 0.0;
        return $ek * (1 + ((float) ($m['aufschlag'] ?? 0)) / 100) * (1 + $ga / 100) * $rabattF;
    }

    /**
     * Aufschlüsselung je Materialposition (Zeilenbeträge, × Anzahl):
     * aufschlag = (VK vor Rabatt − EK) × Anzahl, marge = gesamt − ekGesamt.
     * @return array{vk:float,gesamt:float,ekGesamt:float,aufschlag:float,marge:float}
     */
    public static function materialPosition(array $m, float $globalAufschlag): array
    {
        $anzahl = (float) ($m['anzahl'] ?? 0);
        $ek = (float) ($m['ek'] ?? 0);
        $vk = self::materialVk($m, $globalAufschlag);
        if (!empty($m['vkDirekt'])) {
            $vkOhneRabatt = $ek;
        } else {
            $ohneRabatt = $m;
            $ohneRabatt['rabatt'] = 0;
            $vkOhneRabatt = self::materialVk($ohneRabatt, $globalAufschlag);
        }
        return [
            'vk'        => $vk,
            'gesamt'    => $vk * $anzahl,
            'ekGesamt'  => $ek * $anzahl,
            'aufschlag' => ($vkOhneRabatt - $ek) * $anzahl,
            'marge'     => ($vk - $ek) * $anzahl,
        ];
    }

    /** Unproduktive Arbeitszeit zählt weder in Stunden noch in Beträgen (F3). */
    public static function arbeitszeitZaehlt(array $a): bool
    {
        return empty($a['unproduktiv']);
    }

    /**
     * Projektsummen Material + Arbeitszeit (ohne Pauschalen) – Parität zu `bkKalkulationSummen()`.
     * @return array{matVk:float,matEk:float,matAufschlag:float,matMarge:float,azStunden:float,azEin:float,azFk:float,azUnprodStunden:float}
     */
    public static function summen(array $projekt): array
    {
        $s = ['matVk' => 0.0, 'matEk' => 0.0, 'matAufschlag' => 0.0, 'matMarge' => 0.0,
              'azStunden' => 0.0, 'azEin' => 0.0, 'azFk' => 0.0, 'azUnprodStunden' => 0.0];
        $ga = (float) ($projekt['materialAufschlagGlobal'] ?? 0);
        foreach ((array) ($projekt['material'] ?? []) as $m) {
            if (!is_array($m)) continue;
            $p = self::materialPosition($m, $ga);
            $s['matVk'] += $p['gesamt'];
            $s['matEk'] += $p['ekGesamt'];
            $s['matAufschlag'] += $p['aufschlag'];
            $s['matMarge'] += $p['marge'];
        }
        foreach ((array) ($projekt['arbeitszeit'] ?? []) as $a) {
            if (!is_array($a)) continue;
            $stunden = (float) ($a['stunden'] ?? 0);
            if (!self::arbeitszeitZaehlt($a)) {
                $s['azUnprodStunden'] += $stunden;
                continue;
            }
            $s['azStunden'] += $stunden;
            $s['azEin'] += $stunden * (float) ($a['stundenpreis'] ?? 0);
            $s['azFk'] += $stunden * (float) ($a['fixkosten'] ?? 0);
        }
        return $s;
    }

    /** Pauschalenkatalog aus der DB (Preis in Cent gespeichert). @return array<int,array{name:string,preis:float}> */
    public static function pauschalenKatalog(\PDO $db): array
    {
        $out = [];
        foreach ($db->query('SELECT id, name, preis FROM pauschalen ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC) as $p) {
            $out[(int) $p['id']] = ['name' => (string) $p['name'], 'preis' => money_from_cents($p['preis'])];
        }
        return $out;
    }

    /** @return array<int,string> */
    public static function stundenKategorien(\PDO $db): array
    {
        $out = [];
        foreach ($db->query('SELECT id, kategorie FROM stunden_katalog')->fetchAll(\PDO::FETCH_ASSOC) as $s) {
            $out[(int) $s['id']] = (string) $s['kategorie'];
        }
        return $out;
    }
}
