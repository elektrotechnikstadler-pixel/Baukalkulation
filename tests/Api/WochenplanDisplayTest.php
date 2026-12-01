<?php

declare(strict_types=1);

namespace Tests\Api;

/**
 * B2d (AP-20261119-sammel-aenderungen, Ausgaben härten): M9 + F-B2-1
 * (`load_wochenplanung_display` – Datenminimierung + Token-Link), F-B2-2/L8
 * (`load_all_zeiterfassung` – Reduktion fremder Buchungen) und je ein
 * repräsentativer M12-Nachweis (feste Fehlermeldung statt Exception-Text).
 */
final class WochenplanDisplayTest extends ApiTestCase
{
    /** Setzt einzelne Permission-Keys für eine Rolle (Admin-Session $this->api). */
    private function grantPermission(string $role, array $overrides): void
    {
        $perms = $this->assertOk($this->api->get('get_permissions'))['permissions'];
        foreach ($overrides as $key => $val) {
            $perms[$role][$key] = $val;
        }
        $this->assertOk($this->api->post('set_permissions', ['permissions' => $perms]));
    }

    /** Erzeugt/erneuert den Anzeige-Token über die Admin-Session $this->api. */
    private function generateDisplayToken(): string
    {
        return $this->assertOk($this->api->post('get_wochenplan_display_token'))['token'];
    }

    // ── F-B2-1: Token-Pflicht für die anmeldefreie Anzeige ───────────────

    public function testAnonymOhneTokenIst403(): void
    {
        $this->setupAdmin();
        $anon = $this->server->client();

        $r = $anon->get('load_wochenplanung_display');
        $this->assertSame(403, $r->status, $r->describe());
        $this->assertStringContainsString('Anzeige-Link', $r->json()['error'] ?? '', $r->describe());
    }

    public function testAnonymMitFalschemTokenIst403(): void
    {
        $this->setupAdmin();
        $this->generateDisplayToken();
        $anon = $this->server->client();

        $r = $anon->get('load_wochenplanung_display', ['token' => 'falscher-token']);
        $this->assertSame(403, $r->status, $r->describe());
    }

    public function testErneuertesTokenMachtAltesUngueltig(): void
    {
        $this->setupAdmin();
        $alt  = $this->generateDisplayToken();
        $anon = $this->server->client();
        $this->assertOk($anon->get('load_wochenplanung_display', ['token' => $alt]));

        $neu = $this->generateDisplayToken();
        $this->assertNotSame($alt, $neu);

        $rAlt = $anon->get('load_wochenplanung_display', ['token' => $alt]);
        $this->assertSame(403, $rAlt->status, $rAlt->describe());

        $rNeu = $anon->get('load_wochenplanung_display', ['token' => $neu]);
        $this->assertSame(200, $rNeu->status, $rNeu->describe());
    }

    public function testAngemeldetMitCanSeeAllWochenplanOhneTokenIst200(): void
    {
        $this->setupAdmin();
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $this->grantPermission('normal', ['canSeeAllWochenplan' => true]);

        $r = $monteur->get('load_wochenplanung_display');
        $this->assertSame(200, $r->status, $r->describe());
        $this->assertTrue($r->json()['ok'] ?? false, $r->describe());
    }

    public function testDisplayTokenAktionZeigtBestehendenLinkOhneErneuernUndNichtAdminIst403(): void
    {
        $this->setupAdmin();

        $leer = $this->assertOk($this->api->get('get_wochenplan_display_token'));
        $this->assertArrayHasKey('token', $leer);
        $this->assertNull($leer['token'], 'Vor dem ersten Erzeugen muss token null sein.');

        $token = $this->generateDisplayToken();
        $gelesen = $this->assertOk($this->api->get('get_wochenplan_display_token'));
        $this->assertSame($token, $gelesen['token'], 'GET zeigt den bestehenden Link, ohne ihn zu erneuern.');

        // weiterhin gültig – der lesende GET-Abruf darf den Link nicht erneuert haben
        $anon = $this->server->client();
        $this->assertOk($anon->get('load_wochenplanung_display', ['token' => $token]));

        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $this->assertSame(403, $monteur->get('get_wochenplan_display_token')->status);
        $this->assertSame(403, $monteur->post('get_wochenplan_display_token')->status);
    }

    // ── Review B2d Korrekturrunde 1, Major 1: Token übersteht `save_settings` ──

    public function testSaveSettingsLoeschtOderUeberschreibtDisplayTokenNicht(): void
    {
        $this->setupAdmin();
        $token = $this->generateDisplayToken();
        $anon  = $this->server->client();
        $this->assertOk($anon->get('load_wochenplanung_display', ['token' => $token]));

        $this->assertOk($this->api->post('save_settings', ['wochenplan_display_token' => '']));
        $rLeer = $anon->get('load_wochenplanung_display', ['token' => $token]);
        $this->assertSame(200, $rLeer->status, $rLeer->describe() . ' – Token muss nach save_settings mit leerem Wert weiter gelten.');

        $this->assertOk($this->api->post('save_settings', ['wochenplan_display_token' => 'schwach']));
        $rSchwach = $anon->get('load_wochenplanung_display', ['token' => $token]);
        $this->assertSame(200, $rSchwach->status, $rSchwach->describe() . ' – Token muss nach save_settings mit fremdem Wert weiter gelten.');

        $r = $anon->get('load_wochenplanung_display', ['token' => 'schwach']);
        $this->assertSame(403, $r->status, $r->describe() . ' – das über save_settings gesendete schwache Token darf nicht gültig werden.');
    }

    // ── M9: Datenminimierung (Felder, Baustellennamen, showInWochenplanung) ──

    public function testGueltigesTokenLiefertNurErlaubteFelder(): void
    {
        $this->setupAdmin();
        $this->saveBaustellen([
            ['id' => 1, 'name' => 'Baustelle Eins'],
            ['id' => 2, 'name' => 'Baustelle Zwei (darf nicht erscheinen)'],
        ]);
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $this->assertOk($this->api->post('set_show_in_wochenplanung', ['username' => 'monteur', 'show' => false]));

        $heute = date('Y-m-d');
        $this->assertOk($this->api->post('save_zeiterfassung', ['entries' => [
            ['clientUuid' => 'adm-arbeit', 'datum' => $heute, 'typ' => 'arbeit', 'baustelleId' => 1, 'stunden' => 8, 'von' => '07:00', 'bis' => '15:30', 'pause' => 0.5, 'bemerkung' => 'Interne Notiz Arbeit'],
            ['clientUuid' => 'adm-krank', 'datum' => $heute, 'typ' => 'krank', 'stunden' => 0, 'bemerkung' => 'Diagnose vertraulich'],
            ['clientUuid' => 'adm-sonstig', 'datum' => $heute, 'typ' => 'sonstig', 'stunden' => 0, 'bemerkung' => 'Schulung Brandschutz'],
        ]]));
        $this->assertOk($monteur->post('save_zeiterfassung', ['entries' => [
            ['clientUuid' => 'mon-arbeit', 'datum' => $heute, 'typ' => 'arbeit', 'baustelleId' => 2, 'stunden' => 6, 'bemerkung' => 'Sollte nie in der Anzeige erscheinen'],
        ]]));

        $token = $this->generateDisplayToken();
        $anon  = $this->server->client();
        $json  = $this->assertOk($anon->get('load_wochenplanung_display', ['token' => $token]));

        // nur User mit showInWochenplanung
        $usernames = array_column($json['users'], 'username');
        $this->assertContains('admin', $usernames);
        $this->assertNotContains('monteur', $usernames, 'monteur hat showInWochenplanung=false');
        $this->assertArrayNotHasKey('monteur', $json['zeiterfassung'], 'Zeiterfassung ausgeblendeter User darf nicht geliefert werden');

        $byTyp = [];
        foreach ($json['zeiterfassung']['admin']['entries'] as $e) {
            $byTyp[$e['typ']][] = $e;
        }

        $arbeit = $byTyp['arbeit'][0];
        $keys   = $this->sortedKeys($arbeit);
        $this->assertSame(['baustelleId', 'datum', 'stunden', 'tagesanteil', 'typ'], $keys, 'arbeit-Eintrag: keine Bemerkung/von/bis');
        $this->assertEquals(1, $arbeit['baustelleId']);
        $this->assertEquals(8, $arbeit['stunden']);

        $krank = $byTyp['krank'][0];
        $this->assertSame(['baustelleId', 'datum', 'tagesanteil', 'typ'], $this->sortedKeys($krank), 'krank-Eintrag: kein Detail außer Typ');

        $sonstig = $byTyp['sonstig'][0];
        $this->assertSame(['baustelleId', 'bemerkung', 'datum', 'tagesanteil', 'typ'], $this->sortedKeys($sonstig), 'sonstig-Eintrag: Bemerkung erlaubt');
        $this->assertSame('Schulung Brandschutz', $sonstig['bemerkung']);

        // nur referenzierte Baustellennamen (id 2 wird nur von der ausgeblendeten
        // Buchung des Monteurs referenziert und darf deshalb nicht erscheinen)
        $this->assertArrayHasKey('1', $json['baustellenNamen']);
        $this->assertArrayNotHasKey('2', $json['baustellenNamen']);
    }

    /** @return list<string> sortierte Schlüssel eines Eintrags */
    private function sortedKeys(array $entry): array
    {
        $keys = array_keys($entry);
        sort($keys);
        return $keys;
    }

    // ── F-B2-2/L8: load_all_zeiterfassung reduziert fremde Buchungen ────

    public function testLoadAllZeiterfassungReduziertFremdeBuchungenOhneRecht(): void
    {
        $this->setupAdmin();
        $this->saveBaustellen([['id' => 1, 'name' => 'Baustelle Eins']]);
        $monteurA = $this->createActiveUser('monteurA', 'Monteur-Pass-1');
        $monteurB = $this->createActiveUser('monteurB', 'Monteur-Pass-1');

        $this->assertOk($monteurA->post('save_zeiterfassung', ['entries' => [
            ['clientUuid' => 'a1', 'datum' => '2026-03-02', 'typ' => 'arbeit', 'baustelleId' => 1, 'stunden' => 8, 'von' => '07:00', 'bis' => '15:00', 'pause' => 0, 'bemerkung' => 'Geheime Notiz A'],
        ]]));
        $this->assertOk($monteurB->post('save_zeiterfassung', ['entries' => [
            ['clientUuid' => 'b1', 'datum' => '2026-03-02', 'typ' => 'arbeit', 'baustelleId' => 1, 'stunden' => 7, 'von' => '08:00', 'bis' => '15:00', 'pause' => 0, 'bemerkung' => 'Geheime Notiz B'],
        ]]));

        $data = $this->assertOk($monteurA->get('load_all_zeiterfassung'))['data'];

        $own = $data['monteurA']['entries'][0];
        $this->assertSame('Geheime Notiz A', $own['bemerkung'], 'eigene Buchung bleibt vollständig');
        $this->assertSame('07:00', $own['von']);

        $foreign = $data['monteurB']['entries'][0];
        $this->assertArrayNotHasKey('bemerkung', $foreign, 'fremde Buchung ohne Recht: keine Bemerkung');
        $this->assertArrayNotHasKey('von', $foreign, 'fremde Buchung ohne Recht: kein von');
        $this->assertArrayNotHasKey('bis', $foreign, 'fremde Buchung ohne Recht: kein bis');
        $this->assertEquals(7, $foreign['stunden']);
        $this->assertSame(1, $foreign['baustelleId']);
    }

    public function testLoadAllZeiterfassungMitCanSeeAllStundenVollstaendig(): void
    {
        $this->setupAdmin();
        $this->saveBaustellen([['id' => 1, 'name' => 'Baustelle Eins']]);
        $monteurA = $this->createActiveUser('monteurA', 'Monteur-Pass-1');
        $monteurB = $this->createActiveUser('monteurB', 'Monteur-Pass-1');
        $this->assertOk($monteurB->post('save_zeiterfassung', ['entries' => [
            ['clientUuid' => 'b1', 'datum' => '2026-03-02', 'typ' => 'arbeit', 'baustelleId' => 1, 'stunden' => 7, 'von' => '08:00', 'bis' => '15:00', 'pause' => 0, 'bemerkung' => 'Geheime Notiz B'],
        ]]));
        $this->grantPermission('normal', ['canSeeAllStunden' => true]);

        $data = $this->assertOk($monteurA->get('load_all_zeiterfassung'))['data'];
        $foreign = $data['monteurB']['entries'][0];
        $this->assertSame('Geheime Notiz B', $foreign['bemerkung'], 'mit canSeeAllStunden bleiben fremde Buchungen vollständig');
        $this->assertSame('08:00', $foreign['von']);
    }

    // ── Review B2d Korrekturrunde 1, Major 2: Server-Fenster relativ zu "heute" ──

    /** Erwartetes Fenster identisch zu `PlanActions::anzeigeFenster()`. */
    private function anzeigeFensterErwartet(): array
    {
        $montag = new \DateTimeImmutable('monday this week');
        $von    = $montag->modify('-7 days');
        $bis    = $montag->modify('+8 weeks')->modify('-1 day');
        return [$von, $bis];
    }

    public function testServerFensterBegrenztEintraegeAnBeidenRaendern(): void
    {
        $this->setupAdmin();
        [$von, $bis] = $this->anzeigeFensterErwartet();

        // Deckt implizit auch den Jahreswechsel-Fall ab, wenn der Testlauf nahe
        // am Jahresende liegt (Fenster reicht dann über den 31.12. hinaus).
        $knappVorher  = $von->modify('-1 day')->format('Y-m-d');
        $amStartRand  = $von->format('Y-m-d');
        $amEndeRand   = $bis->format('Y-m-d');
        $knappNachher = $bis->modify('+1 day')->format('Y-m-d');

        $this->assertOk($this->api->post('save_zeiterfassung', ['entries' => [
            ['clientUuid' => 'vor',  'datum' => $knappVorher,  'typ' => 'sonstig', 'stunden' => 0, 'bemerkung' => 'außerhalb vorher'],
            ['clientUuid' => 'in1',  'datum' => $amStartRand,  'typ' => 'sonstig', 'stunden' => 0, 'bemerkung' => 'innerhalb Start'],
            ['clientUuid' => 'in2',  'datum' => $amEndeRand,   'typ' => 'sonstig', 'stunden' => 0, 'bemerkung' => 'innerhalb Ende'],
            ['clientUuid' => 'nach', 'datum' => $knappNachher, 'typ' => 'sonstig', 'stunden' => 0, 'bemerkung' => 'außerhalb nachher'],
        ]]));

        $token = $this->generateDisplayToken();
        $anon  = $this->server->client();
        $json  = $this->assertOk($anon->get('load_wochenplanung_display', ['token' => $token]));

        $daten = array_column($json['zeiterfassung']['admin']['entries'], 'datum');
        sort($daten);
        $this->assertSame([$amStartRand, $amEndeRand], $daten, 'Nur Einträge innerhalb des Fensters dürfen geliefert werden.');

        $this->assertSame($amStartRand, $json['fensterVon'], 'fensterVon muss additiv mitgeliefert werden (E-088).');
        $this->assertSame($amEndeRand, $json['fensterBis'], 'fensterBis muss additiv mitgeliefert werden (E-088).');
    }

    // ── Review B2d Korrekturrunde 1, Minor: Domänenmeldung bleibt erhalten ──

    public function testM12MailConfigDomainmeldungBleibtErhalten(): void
    {
        $this->setupAdmin();
        $an = $this->assertOk($this->api->post('save_rechnung', ['rechnung' => [
            'typ' => 'angebot', 'positionen' => [['bezeichnung' => 'Montage', 'menge' => 1, 'einheit' => 'h', 'einzelpreis' => 58.0]],
        ]]))['rechnung'];

        // SMTP ist in der Testumgebung nicht konfiguriert -> MailService wirft
        // MailConfigException VOR jedem Verbindungsversuch (keine Interna).
        $r = $this->api->post('send_angebot', ['angebotId' => $an['id'], 'to' => 'kunde@example.com']);
        $this->assertSame(500, $r->status, $r->describe());
        $this->assertSame('Absender-E-Mail nicht konfiguriert. Bitte SMTP-Einstellungen im Admin-Bereich prüfen.', $r->json()['error']);
    }

    // ── M12 (repräsentativ): feste Fehlermeldung statt Exception-Text ───

    public function testM12SchemaZuNeuLiefertFesteMeldungOhneInterna(): void
    {
        $this->setupAdmin();
        $future = 99999999999999;
        $this->server->db()->exec("INSERT INTO schema_migrations (version) VALUES ({$future})");

        $r = $this->api->get('check');
        $this->assertSame(503, $r->status, $r->describe());
        $json = $r->json();
        $this->assertSame('Datenbank ist neuer als die App – bitte App aktualisieren.', $json['error']);
        $this->assertStringNotContainsString((string) $future, $json['error']);
        $this->assertStringNotContainsString('Schema', $json['error']);
    }

}
