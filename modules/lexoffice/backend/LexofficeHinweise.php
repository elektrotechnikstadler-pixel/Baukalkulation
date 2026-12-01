<?php
// ============================================================
// Lexware Office – Ablehnungen verständlich machen (AP-20261126)
// ============================================================
// Rein, ohne DB/HTTP. Übersetzt die von Lexware beanstandeten Felder
// (LexofficeFehler::$probleme) bzw. den Fehlercode in feste Texte
// mit Anpassungsvorschlag und Sprungziel in der Baukalkulation:
//   ziel: maske (Übertragungsmaske) | projekt | kunde | firma
//         (Verwaltung → Firma) | verbindung (Verwaltung → Schnittstellen) | ''
// Fallliste: tests/fixtures/lexoffice/hinweise.json.
// ============================================================

namespace App\Modules\Lexoffice;

final class LexofficeHinweise
{
    private const MAX = 8;

    /** [Muster auf das normalisierte Feld, Titel (mit {art}), Vorschlag, Ziel] – erste Übereinstimmung gilt. */
    private const FELDER = [
        // Beleg (Angebot/Rechnung)
        ['/^lineItems\[\]\.name$/', 'Bezeichnung {art}', 'Bezeichnung der Position im Projekt ergänzen bzw. kürzen (höchstens 255 Zeichen).', 'projekt'],
        ['/^lineItems\[\]\.description$/', 'Beschreibung {art}', 'Die Beschreibung ist zu lang: in der Maske für diese Gruppe „einzeln“ oder „nach Kategorie“ statt „Summe“ wählen.', 'maske'],
        ['/^lineItems\[\]\.quantity$/', 'Menge {art}', 'Menge der Position im Projekt prüfen (nicht 0, höchstens 4 Nachkommastellen).', 'projekt'],
        ['/^lineItems\[\]\.unitName$/', 'Einheit {art}', 'Einheit der Position im Projekt eintragen (z. B. Stk, m, Std).', 'projekt'],
        ['/^lineItems\[\]\.unitPrice\.taxRatePercentage$/', 'Steuersatz {art}', 'MwSt-Satz bzw. Kleinunternehmer-Einstellung unter Verwaltung → Firma prüfen – sie muss zu den Steuer-Einstellungen in Lexware Office passen.', 'firma'],
        ['/^lineItems\[\]\.unitPrice/', 'Einzelpreis {art}', 'Preis der Position im Projekt prüfen (höchstens 4 Nachkommastellen).', 'projekt'],
        ['/^lineItems/', 'Positionen {art}', 'Auswahl der Positionen in der Maske prüfen.', 'maske'],
        ['/^address(\.|$)/', 'Lexware-Kontakt des Kunden {art}', 'Kontakt in Lexware Office prüfen (archiviert oder gelöscht?). Sonst im Kundenformular die Lexware-Verknüpfung lösen und erneut übertragen.', 'kunde'],
        ['/^shippingConditions/', 'Leistungsdatum/-zeitraum {art}', 'Leistungszeitraum in der Maske setzen (von ≤ bis) oder die Datumsangaben der Arbeitszeiten im Projekt prüfen.', 'maske'],
        ['/^(voucherDate|expirationDate)/', 'Belegdatum {art}', 'Datum und Uhrzeit des Servers prüfen und erneut übertragen.', ''],
        ['/^introduction/', 'Einleitung {art}', 'Einleitung in der Maske kürzen.', 'maske'],
        ['/^remark/', 'Schlusstext {art}', 'Schlusstext in der Maske kürzen.', 'maske'],
        ['/^totalPrice/', 'Gesamtbetrag {art}', 'Der Beleg darf nicht 0 € oder negativ sein – Positionen in der Maske prüfen; Gutschriften getrennt in Lexware Office erfassen.', 'maske'],
        // Kontakt (Kunde)
        ['/^organizationId$/', 'Lexware-Kontakt gehört zu einem anderen Lexware-Konto', 'Im Kunden-Abgleich (Administrator) einen Kontakt dieses Kontos zuordnen bzw. die Verbindung erneut testen.', 'verbindung'],
        ['/^roles/', 'Lexware-Kontakt ist kein Kunde', 'Kontakt in Lexware Office als Kunde kennzeichnen oder im Kunden-Abgleich einen anderen Kontakt zuordnen.', 'kunde'],
        ['/(^|\.)(company\.name|person\.(lastName|firstName))$|company and person/', 'Name des Kunden {art}', 'Firma bzw. Vor- und Nachname im Kunden eintragen.', 'kunde'],
        ['/countryCode/', 'Land des Kunden {art}', 'Im Kunden das Land als Ländercode eintragen (z. B. DE, AT, CH).', 'kunde'],
        ['/^addresses\.billing$/', 'Rechnungsadresse des Kunden {art}', 'Straße, PLZ und Ort im Kunden eintragen und erneut übertragen. Hat der Kontakt in Lexware Office mehrere Rechnungsadressen, dort eine entfernen.', 'kunde'],
        ['/^addresses/', 'Adresse des Kunden {art}', 'Straße, PLZ und Ort im Kunden prüfen.', 'kunde'],
        ['/^emailAddresses/', 'E-Mail-Adresse des Kunden {art}', 'E-Mail-Adresse im Kunden prüfen.', 'kunde'],
        ['/^phoneNumbers/', 'Telefonnummer des Kunden {art}', 'Telefonnummer im Kunden prüfen (nur Ziffern, Leerzeichen, +, -, /).', 'kunde'],
        ['/vatRegistrationId|taxNumber/', 'USt-IdNr. des Kunden {art}', 'USt-IdNr. im Kunden prüfen (z. B. DE123456789) oder leer lassen.', 'kunde'],
        ['/contactPersons/', 'Ansprechpartner des Kunden {art}', 'Name und E-Mail des Ansprechpartners im Kunden prüfen.', 'kunde'],
        ['/^company/', 'Firmendaten des Kunden {art}', 'Firmenangaben im Kunden prüfen.', 'kunde'],
        ['/^person/', 'Personendaten des Kunden {art}', 'Anrede, Vor- und Nachname im Kunden prüfen.', 'kunde'],
    ];

    /** Fehlercodes ohne Feldangabe. */
    private const CODES = [
        'schluessel_fehlt'     => ['Verbindung zu Lexware Office', 'Unter Verwaltung → Schnittstellen → Lexware Office den API-Schlüssel eintragen und „Verbindung testen“.', 'verbindung'],
        'schluessel_ungueltig' => ['Verbindung zu Lexware Office', 'In Lexware Office einen neuen API-Schlüssel erzeugen, unter Verwaltung → Schnittstellen eintragen und „Verbindung testen“.', 'verbindung'],
        'tarif'                => ['Tarif von Lexware Office', 'Der Tarif erlaubt die Schnittstelle nicht – Tarif in Lexware Office prüfen bzw. erweitern.', ''],
        'anderes_konto'        => ['Anderes Lexware-Konto', 'Unter Verwaltung → Schnittstellen „Verbindung testen“ – erst danach erneut übertragen.', 'verbindung'],
        'nicht_geprueft'       => ['Verbindung nicht geprüft', 'Unter Verwaltung → Schnittstellen → Lexware Office „Verbindung testen“.', 'verbindung'],
        'mehrdeutig'           => ['Kunde nicht eindeutig', 'Im Kunden-Abgleich (Verwaltung → Schnittstellen) den passenden Lexware-Kontakt zuordnen.', 'verbindung'],
        'unklar'               => ['Kundenübertragung unklar', 'In Lexware Office nachsehen, ob der Kontakt angelegt wurde, und ihn im Kunden-Abgleich zuordnen.', 'verbindung'],
        'bereits_verknuepft'   => ['Kunde bereits verknüpft', 'Im Kundenformular die bestehende Lexware-Verknüpfung prüfen bzw. lösen.', 'kunde'],
        'kein_kunde'           => ['Kein Kunde', 'Dem Projekt im Projektkopf einen Kunden zuordnen.', 'projekt'],
        'keine_positionen'     => ['Keine Positionen', 'In der Maske Positionen auswählen oder „Nur noch nicht abgerechnete Positionen“ abwählen.', 'maske'],
        'rate_limit'           => ['Lexware Office ausgelastet', 'Eine Minute warten und erneut übertragen.', ''],
        'nicht_erreichbar'     => ['Lexware Office nicht erreichbar', 'Einige Minuten warten und erneut übertragen.', ''],
    ];

    /** Zeitüberschreitung/5xx NACH dem Versand: Beleg evtl. schon angelegt – nie „einfach erneut senden“ (E-022). */
    private const UNKLAR_NACH_VERSAND = ['Beleg wurde evtl. schon angelegt',
        'Erst in Lexware Office prüfen, ob der Beleg angelegt wurde – nicht einfach erneut senden. Fehlt er dort, erneut übertragen und die Rückfrage bestätigen.', ''];

    /**
     * @param array{lineItems?:list<array<string,mixed>>, kundeId?:int, taxType?:string, netto?:float, gesendet?:bool,
     *              kleinunternehmerLexware?:?bool, kleinunternehmerBk?:bool} $k Kontext der Übertragung
     *              (gesendet = Beleg-POST war bereits abgeschickt)
     * @return list<array{titel:string, vorschlag:string, ziel:string, zielId?:int}>
     */
    public static function erklaeren(LexofficeFehler $e, array $k = []): array
    {
        $out = [];
        if ($e->fehlerCode === 'nicht_erreichbar' && ($k['gesendet'] ?? false) === true) {
            $out[] = self::hinweis(...self::UNKLAR_NACH_VERSAND);
        } elseif ($e->fehlerCode !== 'fehler') {
            if (isset(self::CODES[$e->fehlerCode])) {
                $out[] = self::hinweis(...self::CODES[$e->fehlerCode]);
            }
        } else {
            foreach ($e->probleme as $p) {
                $out[] = self::ausFeld($p['feld'], $p['art'], $k);
            }
            // Ohne Feldangabe: aus dem gesendeten Beleg erkennbare Ursachen als Vermutung nennen.
            if ($out === [] && $e->bereich !== 'kontakt') {
                $out = self::vermutungen($k);
            }
            if ($out === []) {
                $out[] = $e->bereich === 'kontakt'
                    ? self::hinweis('Lexware Office hat keinen Grund genannt',
                        'Kunden testweise in Lexware Office von Hand anlegen und dann im Kunden-Abgleich zuordnen; bleibt der Fehler, Zeitpunkt notieren und den Lexware-Support kontaktieren.'
                        . self::kennung($e), 'kunde')
                    : self::hinweis('Lexware Office hat keinen Grund genannt',
                        'Beleg testweise in Lexware Office von Hand anlegen; bleibt der Fehler, Zeitpunkt notieren und den Lexware-Support kontaktieren.'
                        . self::kennung($e), '');
            }
        }
        foreach ($out as &$h) {
            if ($h['ziel'] === 'kunde' && ($k['kundeId'] ?? 0) > 0) {
                $h['zielId'] = (int) $k['kundeId'];
            }
        }
        unset($h);
        $eindeutig = [];
        foreach ($out as $h) {
            $eindeutig[$h['titel'] . '|' . $h['vorschlag']] ??= $h;
        }
        return array_slice(array_values($eindeutig), 0, self::MAX);
    }

    /** Lexware-Verstoß → Wortlaut. */
    public static function artText(string $art): string
    {
        $a = strtoupper(str_replace('_', '', $art));
        return match (true) {
            in_array($a, ['NOTNULL', 'NOTEMPTY', 'NOTBLANK', 'MISSINGENTITY', 'MISSING'], true)  => 'fehlt',
            in_array($a, ['SIZE', 'LENGTH', 'TOOLONG', 'TOOSHORT', 'MAXLENGTH'], true)           => 'ist zu lang oder zu kurz',
            in_array($a, ['MIN', 'MAX', 'RANGE', 'DECIMALMIN', 'DECIMALMAX', 'POSITIVE', 'POSITIVEORZERO', 'NEGATIVE', 'DIGITS'], true) => 'liegt außerhalb des erlaubten Bereichs',
            in_array($a, ['PATTERN', 'EMAIL', 'INVALIDFORMAT', 'FORMAT'], true)                   => 'hat ein ungültiges Format',
            default                                                                              => 'ist ungültig',
        };
    }

    // ── intern ───────────────────────────────────────────────

    /** @return array{titel:string, vorschlag:string, ziel:string} */
    private static function ausFeld(string $feld, string $art, array $k): array
    {
        $normal = (string) preg_replace('/\[\d+\]/', '[]', $feld);
        $zeile = null;
        if (preg_match('/^lineItems\[(\d+)\]/', $feld, $m)) {
            $zeile = (int) $m[1];
        }
        $treffer = ['Feld „' . $feld . '“ {art}', 'In Lexware Office prüfen; bleibt der Fehler, Zeitpunkt notieren und den Lexware-Support kontaktieren.', ''];
        foreach (self::FELDER as [$muster, $titel, $vorschlag, $ziel]) {
            if (preg_match($muster, $normal)) {
                $treffer = [$titel, $vorschlag, $ziel];
                break;
            }
        }
        [$titel, $vorschlag, $ziel] = $treffer;
        $item = $zeile !== null ? ($k['lineItems'][$zeile] ?? null) : null;

        // Negativer Einzelpreis = Gutschrift-Position: anderer Vorschlag (nicht beim Steuersatz)
        if (preg_match('/^lineItems\[\]\.unitPrice(\.(netAmount|grossAmount))?$/', $normal) && is_array($item) && (float) ($item['unitPrice']['netAmount'] ?? 0) < 0) {
            $vorschlag = 'Gutschrift-Position (negativer Preis): in der Maske abwählen und die Gutschrift in Lexware Office getrennt erfassen.';
            $ziel = 'maske';
        }
        if ($normal === 'taxConditions.taxType' || str_starts_with($normal, 'taxConditions')) {
            $titel = 'Steuerart {art}';
            [$vorschlag, $ziel] = ($k['taxType'] ?? '') === 'constructionService13b'
                ? ['Option „§ 13b“ in der Maske prüfen – sie passt nicht zu den Steuer-Einstellungen in Lexware Office (z. B. Kleinunternehmer).', 'maske']
                : ['Kleinunternehmer-Einstellung unter Verwaltung → Firma mit den Einstellungen in Lexware Office abgleichen.', 'firma'];
        }
        $titel = str_replace('{art}', self::artText($art), $titel);
        if ($zeile !== null) {
            $name = is_array($item) ? trim((string) ($item['name'] ?? '')) : '';
            $titel = 'Zeile ' . ($zeile + 1) . ($name !== '' ? ' „' . mb_substr($name, 0, 60) . '“' : '') . ': ' . $titel;
        }
        return self::hinweis($titel, $vorschlag, $ziel);
    }

    /** Aus dem gesendeten Beleg erkennbare typische Ablehnungsgründe. */
    private static function vermutungen(array $k): array
    {
        $out = [];
        $items = array_values(array_filter($k['lineItems'] ?? [], static fn($li) => ($li['type'] ?? '') === 'custom'));
        if (array_filter($items, static fn($li) => (float) ($li['unitPrice']['netAmount'] ?? 0) < 0)) {
            $out[] = self::hinweis('Beleg enthält Gutschrift-Positionen (negative Preise)',
                'Lexware Office lehnt negative Einzelpreise u. U. ab: Gutschrift-Positionen in der Maske abwählen und getrennt in Lexware erfassen.', 'maske');
        }
        if (array_key_exists('netto', $k) && (float) $k['netto'] <= 0 && $items) {
            $out[] = self::hinweis('Gesamtbetrag 0 € oder negativ',
                'Lexware Office legt keine Belege ohne positiven Betrag an – Positionen in der Maske prüfen.', 'maske');
        }
        $lexKlein = $k['kleinunternehmerLexware'] ?? null;
        if (is_bool($lexKlein) && $lexKlein !== (bool) ($k['kleinunternehmerBk'] ?? false)) {
            $out[] = self::hinweis($lexKlein ? 'Lexware Office ist als Kleinunternehmer eingerichtet, die Baukalkulation nicht'
                    : 'Die Baukalkulation ist als Kleinunternehmer eingerichtet, Lexware Office nicht',
                'Kleinunternehmer-Einstellung unter Verwaltung → Firma an Lexware Office angleichen und „Verbindung testen“.', 'firma');
        }
        return $out;
    }

    /** @return array{titel:string, vorschlag:string, ziel:string} */
    /** Status und Lexware-Fehler-ID für die Support-Anfrage; Details stehen im Server-Log unter „[Lexoffice]“. */
    private static function kennung(LexofficeFehler $e): string
    {
        $teile = array_filter([$e->httpStatus > 0 ? 'HTTP ' . $e->httpStatus : '', $e->traceId !== '' ? 'Fehler-ID ' . $e->traceId : '']);
        return $teile ? ' (' . implode(', ', $teile) . '; Details im Server-Log unter „[Lexoffice]“)' : '';
    }

    private static function hinweis(string $titel, string $vorschlag, string $ziel): array
    {
        return ['titel' => $titel, 'vorschlag' => $vorschlag, 'ziel' => $ziel];
    }
}
