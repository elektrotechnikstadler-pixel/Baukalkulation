<?php

declare(strict_types=1);

namespace Tests\Api;

/**
 * Lexware Office – Bündel B4: Projekt übertragen (AP-20261126-lexoffice-schnittstelle, AK 9–11).
 * Nur Aufzeichnungen (fake-ok), nie die echte API (E-037). Belegbildung im Detail: Unit LexofficeBelegTest.
 */
final class LexofficeProjektTest extends ApiTestCase
{
    private const ANGEBOT  = 'a1a1a1a1-0000-4000-8000-000000000001';
    private const RECHNUNG = 'b2b2b2b2-0000-4000-8000-000000000002';
    private const ABSCHLAG = 'd3d3d3d3-0000-4000-8000-000000000003';
    private const SCHLUSS  = 'e4e4e4e4-0000-4000-8000-000000000004';

    private int $rev = 0;

    private function vorbereiten(bool $mitKunde = true, bool $lexwareModus = true, string $schluessel = 'fake-ok', bool $projekt13b = false, bool $mitAdresse = true): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['modul_lexoffice' => true, 'lexoffice_api_key' => $schluessel]));
        $this->assertOk($this->api->module('lexoffice', 'verbindung_testen'));
        $kundeId = $mitKunde ? (int) $this->assertOk($this->api->post('save_kunde', ['firma' => 'Muster GmbH', 'email' => 'info@muster.example']
            + ($mitAdresse ? ['strasse' => 'Hauptstr. 1', 'plz' => '84028', 'ort' => 'Landshut'] : [])))['kunde']['id'] : null;
        $this->rev = (int) $this->assertOk($this->api->post('save', ['data' => [
            'baustellen'     => [$this->projekt($kundeId, []) + ($projekt13b ? ['reverseCharge13b' => true] : [])],
            'pauschalen'     => [['id' => 1, 'name' => 'Anfahrt', 'preis' => 45.5]],
            'stundenKatalog' => [['id' => 1, 'kategorie' => 'Geselle', 'preis' => 58, 'fixkosten' => 12.25]],
        ]]))['rev'];
        if ($lexwareModus) {
            $this->assertOk($this->api->module('lexoffice', 'modus_setzen', ['modus' => 'lexware']));
        }
    }

    private function projekt(?int $kundeId, array $weitereArbeitszeit): array
    {
        return ['id' => 1, 'name' => 'Neubau Musterstraße', 'kundeId' => $kundeId,
            'material'    => [['id' => 1, 'bezeichnung' => 'NYM-J 3x1,5', 'anzahl' => 100, 'einheit' => 'm', 'ek' => 0.88, 'aufschlag' => 25]],
            'arbeitszeit' => array_merge([['id' => 1, 'beschreibung' => 'Montage', 'stunden' => 8, 'stundenpreis' => 58, 'stundenKatId' => 1, 'datum' => '2026-03-02']], $weitereArbeitszeit),
            'pauschalen'  => [['entryId' => 1, 'id' => 1, 'anzahl' => 2]],
        ];
    }

    private function vorschau(array $auswahl = []): array
    {
        return $this->assertOk($this->api->module('lexoffice', 'projekt_vorschau', ['baustelleId' => 1, 'auswahl' => $auswahl]));
    }

    /** @return list<array{methode:string,pfad:string,body:?string}> */
    private function anfragen(string $methode, string $pfadAnfang): array
    {
        $datei = $this->server->dataPath('lexoffice-fake.jsonl');
        $alle = is_file($datei) ? array_map(fn($z) => json_decode($z, true), file($datei, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
        return array_values(array_filter($alle, fn($a) => $a['methode'] === $methode && str_starts_with($a['pfad'], $pfadAnfang)));
    }

    public function testNurInBetriebsartLexwareUndMitRechten(): void
    {
        $this->vorbereiten(true, false);
        $this->assertSame('modus', $this->assertStatus(409, $this->api->module('lexoffice', 'projekt_vorschau', ['baustelleId' => 1]))['fehlerCode']);
        $this->assertOk($this->api->module('lexoffice', 'modus_setzen', ['modus' => 'lexware']));

        $normal = $this->createActiveUser('monteur', 'Monteur-Pass-123');
        $this->assertStatus(403, $normal->module('lexoffice', 'projekt_vorschau', ['baustelleId' => 1]));
        $this->assertStatus(403, $normal->module('lexoffice', 'projekt_senden', ['baustelleId' => 1]));
        $this->assertStatus(403, $normal->module('lexoffice', 'bezahlt_summen'));
        $this->assertSame('projekt_fehlt', $this->assertStatus(404, $this->api->module('lexoffice', 'projekt_vorschau', ['baustelleId' => 999]))['fehlerCode']);
        $this->assertStatus(405, $this->api->get('module', ['module' => 'lexoffice', 'sub' => 'projekt_senden', 'baustelleId' => 1]));
    }

    public function testAngebotWirdAlsEntwurfAngelegtUndRechnetNichtAb(): void
    {
        $this->vorbereiten();
        $vorschau = $this->vorschau();
        $this->assertEquals(['netto' => 665.0, 'steuer' => 126.35, 'brutto' => 791.35], $vorschau['summen']);
        $this->assertSame(['Muster GmbH', 3], [$vorschau['projekt']['kunde'], count($vorschau['positionen'])]);
        $this->assertSame(['', 'Geselle', ''], array_column($vorschau['positionen'], 'kategorie'), 'Kategorie für die Gruppierung im Dialog');

        $ergebnis = $this->assertOk($this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'angebot']]));
        $this->assertSame(self::ANGEBOT, $ergebnis['lexId']);
        $this->assertStringEndsWith('/permalink/quotations/edit/' . self::ANGEBOT, $ergebnis['link']);

        $gesendet = $this->anfragen('POST', '/v1/quotations');
        $this->assertCount(1, $gesendet);
        $this->assertSame('/v1/quotations', $gesendet[0]['pfad'], 'nie finalize');
        $body = json_decode((string) $gesendet[0]['body'], true);
        $this->assertSame('11111111-1111-4111-8111-111111111111', $body['address']['contactId'], 'vorhandener Kontakt per E-Mail verknüpft');
        $this->assertCount(0, $this->anfragen('POST', '/v1/contacts'));

        $belege = $this->assertOk($this->api->module('lexoffice', 'projekt_belege', ['baustelleId' => 1]))['belege'];
        $this->assertSame([['quotation', 'draft']], array_map(fn($b) => [$b['belegart'], $b['status']], $belege));
        $this->assertSame([false, false, false], array_column($this->vorschau()['positionen'], 'abgerechnet'), 'Angebot rechnet nichts ab');
    }

    public function testRechnungsentwurfRechnetAbUndNaechsterEntwurfEnthaeltNurNeues(): void
    {
        $this->vorbereiten();
        $this->assertSame(self::RECHNUNG, $this->assertOk($this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'rechnung']]))['lexId']);
        $body = json_decode((string) $this->anfragen('POST', '/v1/invoices')[0]['body'], true);
        $this->assertSame('service', $body['shippingConditions']['shippingType']);
        $this->assertSame('1. Teilrechnung', $body['title'], 'ohne Angabe: Teilrechnung');

        // Lexware-Kontakt ohne Rechnungsadresse (HTTP 406 beim Beleg) → vorher aus dem Kunden ergänzt, Rest unverändert
        $put = $this->anfragen('PUT', '/v1/contacts/11111111-1111-4111-8111-111111111111');
        $this->assertCount(1, $put);
        $kontakt = json_decode((string) $put[0]['body'], true);
        $this->assertSame([['street' => 'Hauptstr. 1', 'zip' => '84028', 'city' => 'Landshut', 'countryCode' => 'DE']], $kontakt['addresses']['billing']);
        $this->assertSame([3, 'Muster GmbH', ['number' => 10001]], [$kontakt['version'], $kontakt['company']['name'], $kontakt['roles']['customer']]);
        $this->assertArrayNotHasKey('organizationId', $kontakt);
        $this->assertStringStartsWith('2026-03-02T00:00:00.000', $body['shippingConditions']['shippingDate']);

        $danach = $this->vorschau(['belegart' => 'rechnung']);
        $this->assertSame([true, true, true], array_column($danach['positionen'], 'abgerechnet'));
        $this->assertSame(0.0, (float) $danach['summen']['netto']);
        $this->assertSame('keine_positionen', $this->assertStatus(400, $this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'rechnung']]))['fehlerCode']);

        // Projektansicht: Rechnungsart am Beleg, abgerechnete Positionen mit ihrem Beleg
        $projekt = $this->assertOk($this->api->module('lexoffice', 'projekt_belege', ['baustelleId' => 1]));
        $this->assertSame('teil', $projekt['belege'][0]['rechnungsart']);
        $this->assertCount(3, $projekt['abgerechnet']);
        $this->assertSame([self::RECHNUNG], array_values(array_unique($projekt['abgerechnet'])));

        // Neue Arbeitszeit kommt hinzu → nur sie ist offen; „alles erneut“ zeigt wieder alle
        $this->saveBaustellen([$this->projekt(1, [['id' => 2, 'beschreibung' => 'Nacharbeit', 'stunden' => 2, 'stundenpreis' => 58, 'stundenKatId' => 1, 'datum' => '2026-03-09']])], $this->rev);
        $this->assertSame(116.0, (float) $this->vorschau(['belegart' => 'rechnung'])['summen']['netto']);
        $this->assertSame(781.0, (float) $this->vorschau(['belegart' => 'rechnung', 'nurOffene' => false])['summen']['netto']);
    }

    public function testSperreUnklarerVersandUndUmschaltsperre(): void
    {
        $this->vorbereiten();
        $db = $this->server->db();
        $db->prepare("INSERT INTO lexoffice_verknuepfung (objektTyp, objektId, lexId, organisationId, status, geprueftAm) VALUES ('projekt', '1', 'sperre:alt', '00000000-0000-4000-8000-000000000001', 'sendet', ?)")
            ->execute([date('c')]);
        $this->assertSame('laeuft', $this->assertStatus(409, $this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1]))['fehlerCode']);
        $this->assertStatus(409, $this->api->module('lexoffice', 'modus_setzen', ['modus' => 'baukalkulation']));

        $db->exec("UPDATE lexoffice_verknuepfung SET status = 'fehler' WHERE objektTyp = 'projekt'");
        $this->assertSame('unklar_beleg', $this->assertStatus(409, $this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1]))['fehlerCode']);
        $this->assertCount(0, $this->anfragen('POST', '/v1/quotations'));
        $this->assertOk($this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'trotzdem' => true]));
        $this->assertSame(0, (int) $db->query("SELECT COUNT(*) FROM lexoffice_verknuepfung WHERE objektTyp = 'projekt'")->fetchColumn(), 'Sperre nach Erfolg frei');
    }

    public function testBelegPostOhneAntwortSperrtUndAbgelehnterGibtFrei(): void
    {
        $this->vorbereiten(true, true, 'fake-beleg');
        $sperre = fn() => $this->server->db()->query("SELECT status FROM lexoffice_verknuepfung WHERE objektTyp = 'projekt'")->fetchColumn();

        // 503 beim Angebot: Beleg evtl. angelegt → Sperre bleibt „fehler“, kein stiller Neuversand; Hinweis rät zur Prüfung
        $json503 = $this->assertStatus(502, $this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'angebot']]));
        $this->assertSame('nicht_erreichbar', $json503['fehlerCode']);
        $this->assertSame('Beleg wurde evtl. schon angelegt', $json503['hinweise'][0]['titel']);
        $this->assertSame('fehler', $sperre());
        $this->assertStatus(409, $this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'angebot']]));
        $this->assertCount(1, $this->anfragen('POST', '/v1/quotations'));

        // 406 beim Rechnungsentwurf (bewusst „trotzdem“): eindeutig abgelehnt → Sperre frei, nichts vermerkt
        $json = $this->assertStatus(502, $this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'rechnung'], 'trotzdem' => true]));
        $this->assertSame('fehler', $json['fehlerCode']);
        $this->assertFalse($sperre());
        $this->assertSame(0, (int) $this->server->db()->query('SELECT COUNT(*) FROM lexoffice_abrechnung')->fetchColumn());
        // Anpassungsvorschlag mit Zeile und Positionsname (Zeile 1 = Überschrift „Material“), ohne Freitext von Lexware
        $this->assertSame('Zeile 2 „NYM-J 3x1,5“: Einheit fehlt', $json['hinweise'][0]['titel']);
        $this->assertSame('projekt', $json['hinweise'][0]['ziel']);
        $this->assertStringNotContainsString('darf nicht leer', json_encode($json, JSON_UNESCAPED_UNICODE));
    }

    public function testSchlussrechnungMitTitelUndAngebotOhneTitel(): void
    {
        $this->vorbereiten();
        $this->assertOk($this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'angebot', 'rechnungsart' => 'schluss']]));
        $this->assertArrayNotHasKey('title', json_decode((string) $this->anfragen('POST', '/v1/quotations')[0]['body'], true));

        $ergebnis = $this->assertOk($this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'rechnung', 'rechnungsart' => 'schluss']]));
        $this->assertSame('schluss', $ergebnis['rechnungsart']);
        $this->assertSame('Schlussrechnung', json_decode((string) $this->anfragen('POST', '/v1/invoices')[0]['body'], true)['title']);
        $arten = array_column($this->assertOk($this->api->module('lexoffice', 'projekt_belege', ['baustelleId' => 1]))['belege'], 'rechnungsart', 'lexId');
        $this->assertSame([self::ANGEBOT => '', self::RECHNUNG => 'schluss'], $arten);
    }

    public function testKundeOhneAdresseWirdVorDemBelegGemeldet(): void
    {
        $this->vorbereiten(true, true, 'fake-ok', false, false);
        $json = $this->assertStatus(502, $this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'rechnung']]));
        $this->assertSame('Rechnungsadresse des Kunden fehlt', $json['hinweise'][0]['titel']);
        $this->assertSame('kunde', $json['hinweise'][0]['ziel']);
        $this->assertCount(0, $this->anfragen('POST', '/v1/invoices'));
        $this->assertCount(0, $this->anfragen('PUT', '/v1/contacts'));
        $this->assertFalse($this->server->db()->query("SELECT status FROM lexoffice_verknuepfung WHERE objektTyp = 'projekt'")->fetchColumn(), 'Sperre frei');
    }

    public function testOhnePreisrechtKeineUebertragungUndStornoGibtPositionenFrei(): void
    {
        $this->vorbereiten();
        $rechte = $this->assertOk($this->api->get('get_permissions'))['permissions'];
        $rechte['master']['canSeePrices'] = false;
        $this->assertOk($this->api->post('set_permissions', ['permissions' => $rechte]));
        $master = $this->createActiveUser('chef', 'Chef-Pass-12345', 'master');
        $this->assertStatus(403, $master->module('lexoffice', 'projekt_vorschau', ['baustelleId' => 1]));

        $this->assertOk($this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'rechnung']]));
        $this->server->db()->exec("UPDATE lexoffice_belege SET status = 'voided'");
        $this->assertSame([false, false, false], array_column($this->vorschau(['belegart' => 'rechnung'])['positionen'], 'abgerechnet'));
    }

    public function testParagraph13bAusDemProjekt(): void
    {
        $this->vorbereiten(true, true, 'fake-ok', true);
        $v = $this->vorschau();
        $this->assertTrue($v['auswahl']['reverseCharge13b']);
        $this->assertSame(['constructionService13b', 0.0], [$v['taxType'], (float) $v['summen']['steuer']]);
        $this->assertSame('net', $this->vorschau(['reverseCharge13b' => false])['taxType']);
    }

    public function testAbgleichSpiegeltBelegketteUndGibtGeloeschteEntwuerfeFrei(): void
    {
        $this->vorbereiten();
        $this->assertOk($this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'angebot']]));
        $this->assertOk($this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'rechnung']]));
        $schreibend = fn() => count($this->anfragen('POST', '/v1/')) + count($this->anfragen('PUT', '/v1/'));
        $schreibendVorher = $schreibend();

        $ergebnis = $this->assertOk($this->api->module('lexoffice', 'projekt_abgleichen', ['baustelleId' => 1]));
        $this->assertSame(2, $ergebnis['neu'], 'Abschlag und Schlussrechnung aus der Belegkette des Angebots');
        $belege = array_column($ergebnis['belege'], null, 'lexId');
        $this->assertSame(['accepted', 'AG0001'], [$belege[self::ANGEBOT]['status'], $belege[self::ANGEBOT]['nummer']]);
        $this->assertSame(['geloescht', 'teil'], [$belege[self::RECHNUNG]['status'], $belege[self::RECHNUNG]['rechnungsart']], 'in Lexware gelöschter Entwurf, Art bleibt');
        $this->assertSame([], $ergebnis['abgerechnet'], 'gelöschter Entwurf gibt frei');
        $abschlag = $belege['d3d3d3d3-0000-4000-8000-000000000003'];
        $this->assertSame(['downpaymentinvoice', 'paid', '2026-11-30', 1190.0], [$abschlag['belegart'], $abschlag['status'], $abschlag['bezahltAm'], (float) $abschlag['brutto']]);
        $schluss = $belege['e4e4e4e4-0000-4000-8000-000000000004'];
        $this->assertSame([true, 2380.0, 2000.0, ''], [$schluss['schlussrechnung'], (float) $schluss['brutto'], (float) $schluss['netto'], $schluss['bezahltAm']], 'nur noch geforderter Betrag (brutto und netto)');
        $this->assertStringContainsString('/permalink/down-payment-invoices/view/', $abschlag['link']);

        // Gelöschter Rechnungsentwurf gibt seine Positionen frei
        $this->assertSame([false, false, false], array_column($this->vorschau(['belegart' => 'rechnung'])['positionen'], 'abgerechnet'));

        // Zweiter Abgleich: nichts Neues, Zahlungsdatum nicht erneut abgefragt
        $this->assertSame(0, $this->assertOk($this->api->module('lexoffice', 'projekt_abgleichen', ['baustelleId' => 1]))['neu']);
        $this->assertCount(1, $this->anfragen('GET', '/v1/payments/'));
        $this->assertSame($schreibendVorher, $schreibend(), 'Abgleich schreibt nie nach Lexware');

        // Summen für alle Leser: nur bezahlter Abschlag (Schlussrechnung offen, Angebot zählt nie)
        // netto, weil die Projektsummen (Rechnungssumme − Abschläge = offen) netto sind
        $this->assertEquals(['1' => 1000], $this->assertOk($this->api->module('lexoffice', 'bezahlt_summen'))['summen']);

        // Fehlender fertiggestellter Beleg gibt nichts frei, sondern meldet einen Fehler
        $this->server->db()->exec("UPDATE lexoffice_belege SET status = 'open' WHERE lexId = '" . self::RECHNUNG . "'");
        $this->assertStatus(502, $this->api->module('lexoffice', 'projekt_abgleichen', ['baustelleId' => 1]));
        $this->assertSame('open', $this->server->db()->query("SELECT status FROM lexoffice_belege WHERE lexId = '" . self::RECHNUNG . "'")->fetchColumn());
    }

    /** Angebot im Projekt (angebote[]) → Lexware-Angebot; angenommen → Unterprojekt übernimmt die Belegkette. */
    public function testAngebotImProjektSendenAnnehmenUndBelegeZuordnen(): void
    {
        $this->vorbereiten();
        $kundeId = (int) $this->server->db()->query('SELECT id FROM kunden LIMIT 1')->fetchColumn();
        $angebot = ['id' => 1, 'nr' => 'A26-0001', 'name' => 'Küche', 'status' => 'entwurf', 'positionen' => [
            ['id' => 1, 'typ' => 'titel', 'bezeichnung' => 'Küche'],
            ['id' => 2, 'bezeichnung' => 'Steckdose', 'langtext' => 'inkl. Montage', 'menge' => 4, 'einheit' => 'Stk', 'ek' => 5, 'aufschlag' => 30, 'lohnStd' => 0.5, 'stundensatz' => 60],
        ]];
        $projekt = $this->projekt($kundeId, []) + ['angebote' => [$angebot], 'nextAngebotId' => 2];
        $this->rev = (int) $this->saveBaustellen([$projekt], $this->rev)['rev'];

        $normal = $this->createActiveUser('monteur', 'Monteur-Pass-123');
        $this->assertStatus(403, $normal->module('lexoffice', 'angebot_senden', ['baustelleId' => 1, 'angebotId' => '1']));
        $this->assertStatus(405, $this->api->get('module', ['module' => 'lexoffice', 'sub' => 'angebot_senden', 'baustelleId' => 1]));
        $this->assertSame('angebot_fehlt', $this->assertStatus(404, $this->api->module('lexoffice', 'angebot_senden', ['baustelleId' => 1, 'angebotId' => '9']))['fehlerCode']);

        $ergebnis = $this->assertOk($this->api->module('lexoffice', 'angebot_senden', ['baustelleId' => 1, 'angebotId' => '1']));
        $this->assertSame([self::ANGEBOT, 'angebot'], [$ergebnis['lexId'], $ergebnis['belegart']]);
        $this->assertEquals(['netto' => 146.0, 'steuer' => 27.74, 'brutto' => 173.74], $ergebnis['summen']);
        $body = json_decode((string) $this->anfragen('POST', '/v1/quotations')[0]['body'], true);
        $this->assertSame(['text', 'custom'], array_column($body['lineItems'], 'type'), 'ein Abschnitt, nur die Angebotspositionen');
        $this->assertSame([4, 36.5, 'inkl. Montage'], [$body['lineItems'][1]['quantity'], $body['lineItems'][1]['unitPrice']['netAmount'], $body['lineItems'][1]['description']]);
        $this->assertSame('Unser Angebot A26-0001 – Küche', $body['introduction']);
        $this->assertArrayHasKey('expirationDate', $body);

        // Lexware meldet „angenommen“ (Abgleich), Folgebelege hängen am Angebot
        $belege = array_column($this->assertOk($this->api->module('lexoffice', 'projekt_abgleichen', ['baustelleId' => 1]))['belege'], null, 'lexId');
        $this->assertSame('accepted', $belege[self::ANGEBOT]['status']);

        // Zuordnen erst, wenn die Überführung gespeichert ist
        $zuordnen = fn() => $this->api->module('lexoffice', 'angebot_zuordnen', ['baustelleId' => 1, 'angebotId' => '1', 'zielId' => 2]);
        $this->assertSame('angebot_nicht_ueberfuehrt', $this->assertStatus(409, $zuordnen())['fehlerCode']);
        $angebot = ['status' => 'angenommen', 'lexId' => self::ANGEBOT, 'projektId' => 2] + $angebot;
        $sub = ['id' => 2, 'name' => 'Küche', 'parentId' => 1, 'kundeId' => $kundeId, 'material' => [], 'arbeitszeit' => [],
            'ausAngebot' => ['parentId' => 1, 'angebotId' => 1, 'nr' => 'A26-0001', 'lexId' => self::ANGEBOT]];
        $this->rev = (int) $this->saveBaustellen([['angebote' => [$angebot]] + $projekt, $sub], $this->rev)['rev'];

        $this->assertSame(3, $this->assertOk($zuordnen())['zugeordnet'], 'Angebot, Abschlag, Schlussrechnung');
        $this->assertSame([], $this->assertOk($this->api->module('lexoffice', 'projekt_belege', ['baustelleId' => 1]))['belege']);
        $imSub = $this->assertOk($this->api->module('lexoffice', 'projekt_belege', ['baustelleId' => 2]))['belege'];
        $this->assertEqualsCanonicalizing([self::ANGEBOT, self::ABSCHLAG, self::SCHLUSS], array_column($imSub, 'lexId'));
        $this->assertSame(0, $this->assertOk($zuordnen())['zugeordnet'], 'wiederholbar');
        $this->assertSame('angebot_angenommen', $this->assertStatus(409, $this->api->module('lexoffice', 'angebot_senden', ['baustelleId' => 1, 'angebotId' => '1']))['fehlerCode']);

        // Fremdes Projekt als Ziel wird abgelehnt
        $this->rev = (int) $this->saveBaustellen([['angebote' => [['projektId' => 3] + $angebot]] + $projekt, $sub, ['id' => 3, 'name' => 'Fremd']], $this->rev)['rev'];
        $this->assertStatus(409, $this->api->module('lexoffice', 'angebot_zuordnen', ['baustelleId' => 1, 'angebotId' => '1', 'zielId' => 3]));
    }

    private function planer(): void
    {
        [$code, $out] = $this->server->runCli('bin/console', ['system:planer']);
        $this->assertSame(0, $code, $out);
    }

    /** @return array<string,mixed> */
    private function jobStatus(): array
    {
        $row = $this->server->db()->query("SELECT * FROM job_status WHERE job = 'lexoffice'")->fetch(\PDO::FETCH_ASSOC);
        return is_array($row) ? $row : [];
    }

    private function eineStundeSpaeter(): void
    {
        $this->server->db()->exec("UPDATE job_status SET letzterLaufAm = '2000-01-01 00:00:00', letzterErfolgAm = CASE WHEN letzterErfolgAm = '' THEN '' ELSE '2000-01-01 00:00:00' END WHERE job = 'lexoffice'");
    }

    private function profilOrganisation(string $org): void
    {
        $db = $this->server->db();
        $data = json_decode((string) $db->query('SELECT data FROM settings WHERE id = 1')->fetchColumn(), true);
        $data['lexoffice_profil']['organisationId'] = $org;
        $db->prepare('UPDATE settings SET data = ? WHERE id = 1')->execute([json_encode($data)]);
    }

    public function testPlanerGleichtStuendlichAbUndMeldetZugangsfehlerSofort(): void
    {
        $this->vorbereiten(lexwareModus: false);
        $this->planer();
        $this->assertSame([], $this->jobStatus(), 'Betriebsart Baukalkulation: kein Lexware-Job');

        $this->assertOk($this->api->module('lexoffice', 'modus_setzen', ['modus' => 'lexware']));
        $this->assertOk($this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'angebot']]));
        $this->assertOk($this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1, 'auswahl' => ['belegart' => 'rechnung']]));
        $schreibend = count($this->anfragen('POST', '/v1/')) + count($this->anfragen('PUT', '/v1/'));
        $this->planer();
        $this->assertSame('', $this->jobStatus()['fehlerCode']);
        $this->assertNotSame('', $this->jobStatus()['letzterErfolgAm']);
        $status = $this->server->db()->query('SELECT lexId, status FROM lexoffice_belege')->fetchAll(\PDO::FETCH_KEY_PAIR);
        $this->assertSame(['accepted', 'geloescht', 'paid', 'open'], [$status[self::ANGEBOT], $status[self::RECHNUNG],
            $status[self::ABSCHLAG], $status[self::SCHLUSS]], 'Belegkette wie beim manuellen Abgleich');

        $anzahl = count($this->anfragen('GET', '/v1/'));
        $this->planer();
        $this->assertCount($anzahl, $this->anfragen('GET', '/v1/'), 'höchstens stündlich');

        // Eine Stunde später: nur Belege, die sich noch ändern können (bezahlter Abschlag, gelöschter Entwurf nicht erneut)
        $this->eineStundeSpaeter();
        $this->planer();
        $this->assertCount(1, $this->anfragen('GET', '/v1/down-payment-invoices/'));
        $this->assertCount(1, $this->anfragen('GET', '/v1/invoices/' . self::RECHNUNG));
        $this->assertCount(2, $this->anfragen('GET', '/v1/invoices/' . self::SCHLUSS));

        // Bezahlt, aber Zahlungsdatum fehlt (Abruf war fehlgeschlagen) → wird nachgeholt
        $db = $this->server->db();
        $db->exec("UPDATE lexoffice_belege SET bezahltAm = '' WHERE lexId = '" . self::ABSCHLAG . "'");
        $this->eineStundeSpaeter();
        $this->planer();
        $this->assertCount(2, $this->anfragen('GET', '/v1/payments/'));
        $this->assertSame('2026-11-30', $db->query("SELECT bezahltAm FROM lexoffice_belege WHERE lexId = '" . self::ABSCHLAG . "'")->fetchColumn());

        // Fehler einzelner Projekte: Störung erst nach 24 h gemeldet, Entwarnung nach Erfolg
        $db->exec("UPDATE lexoffice_belege SET status = 'open' WHERE lexId = '" . self::RECHNUNG . "'"); // fertiger Beleg fehlt (404)
        $this->eineStundeSpaeter();
        $this->planer();
        $this->assertSame('LEXWARE_ABGLEICH', $this->jobStatus()['fehlerCode']);
        $this->assertSame([], $this->meldungen());
        $db->exec("UPDATE job_status SET stoerungSeit = '2000-01-01 00:00:00' WHERE job = 'lexoffice'");
        $this->eineStundeSpaeter();
        $this->planer();
        $this->assertSame(['fehler'], $this->meldungen());
        $db->exec("UPDATE lexoffice_belege SET status = 'geloescht' WHERE lexId = '" . self::RECHNUNG . "'");
        $db->exec("UPDATE meldungen_outbox SET erstelltAm = '" . date('Y-m-d H:i:s', time() - 3600) . "' WHERE job = 'lexoffice'");
        $this->eineStundeSpaeter();
        $this->planer();
        $this->assertSame('', $this->jobStatus()['fehlerCode']);
        $this->assertSame(['entwarnung', 'fehler'], $this->meldungen());

        // Schlüssel gehört zu einem anderen Konto → Störung sofort
        $db->exec("DELETE FROM meldungen_outbox WHERE job = 'lexoffice'");
        $this->profilOrganisation('00000000-0000-4000-8000-0000000000ff');
        $this->eineStundeSpaeter();
        $this->planer();
        $this->assertSame('LEXWARE_ZUGANG', $this->jobStatus()['fehlerCode']);
        $this->assertSame(['fehler'], $this->meldungen());
        $this->assertSame(2, (int) $db->query("SELECT COUNT(*) FROM job_laeufe WHERE job = 'lexoffice' AND status = 'fehler'")->fetchColumn(), 'Protokoll nur bei Zustandswechsel');

        // Wieder in Ordnung → Fehler zurückgesetzt; der Job hat nie nach Lexware geschrieben
        $this->profilOrganisation('00000000-0000-4000-8000-000000000001');
        $this->eineStundeSpaeter();
        $this->planer();
        $this->assertSame('', $this->jobStatus()['fehlerCode']);

        // Verbindung nach Schlüsselwechsel nicht geprüft (Profil leer) → Störung statt stiller Pause
        $this->profilOrganisation('');
        $this->eineStundeSpaeter();
        $this->planer();
        $this->assertSame('LEXWARE_ZUGANG', $this->jobStatus()['fehlerCode']);
        $this->profilOrganisation('00000000-0000-4000-8000-000000000001');
        $this->assertSame($schreibend, count($this->anfragen('POST', '/v1/')) + count($this->anfragen('PUT', '/v1/')), 'Job schreibt nie nach Lexware');

        // Projektauswahl: angenommenes Angebot nur ohne gültige Schlussrechnung
        require_once dirname(__DIR__, 2) . '/modules/lexoffice/backend/LexofficeJob.php';
        $org = '00000000-0000-4000-8000-000000000001';
        $this->assertSame([1], \App\Modules\Lexoffice\LexofficeJob::offeneProjekte($db, $org), 'Schlussrechnung offen');
        $db->exec("UPDATE lexoffice_belege SET status = 'paid', bezahltAm = '2026-12-01' WHERE lexId = '" . self::SCHLUSS . "'");
        $this->assertSame([], \App\Modules\Lexoffice\LexofficeJob::offeneProjekte($db, $org), 'alles bezahlt');

        // Migration 20261203000000: alte bezahlte Schlussrechnung mit Gesamt-netto → Job gleicht neu ab, netto = gefordert
        $db->exec("UPDATE lexoffice_belege SET netto = 3000 WHERE lexId = '" . self::SCHLUSS . "'");
        $db->exec("UPDATE lexoffice_belege SET bezahltAm = '' WHERE schlussrechnung = 1 AND status IN ('paid', 'paidoff')");
        $this->eineStundeSpaeter();
        $this->planer();
        $this->assertSame(2000.0, (float) $db->query("SELECT netto FROM lexoffice_belege WHERE lexId = '" . self::SCHLUSS . "'")->fetchColumn());
        $db->exec("UPDATE lexoffice_belege SET status = 'voided' WHERE lexId = '" . self::SCHLUSS . "'");
        $this->assertSame([1], \App\Modules\Lexoffice\LexofficeJob::offeneProjekte($db, $org), 'Schlussrechnung storniert → Angebot wieder offen');
    }

    /** @return list<string> */
    private function meldungen(): array
    {
        return $this->server->db()->query("SELECT typ FROM meldungen_outbox WHERE job = 'lexoffice' ORDER BY typ")->fetchAll(\PDO::FETCH_COLUMN);
    }

    public function testOhneKundeKeinVersand(): void
    {
        $this->vorbereiten(false);
        $this->assertNotEmpty($this->vorschau()['hinweise']);
        $this->assertSame('kein_kunde', $this->assertStatus(400, $this->api->module('lexoffice', 'projekt_senden', ['baustelleId' => 1]))['fehlerCode']);
    }

    public function testInformExportRechnetWieDieUebertragung(): void
    {
        $this->vorbereiten(true, false);
        $csv = $this->api->post('export_inform_csv', ['baustelleId' => 1]);
        $this->assertSame(200, $csv->status, $csv->describe());
        $zeilen = array_slice(explode("\r\n", trim(substr($csv->body, 3))), 1);
        $this->assertSame([
            '1;"";"NYM-J 3x1,5";100;m;1,1;110;Material',
            '2;"";"Montage";8;Std;58;464;Arbeitszeit',
            '3;"";"Anfahrt";2;psch;45,5;91;Pauschale',
        ], $zeilen);
    }
}
