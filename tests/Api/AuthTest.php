<?php

declare(strict_types=1);

namespace Tests\Api;

final class AuthTest extends ApiTestCase
{
    private const FIRMENDATEN = [
        'firma_name' => 'Elektro Testfirma Nord',
        'firma_iban' => 'DE02120300000000202051',
        'smtp_host'  => 'smtp.testfirma-nord.example',
        'smtp_user'  => 'versand@testfirma-nord.example',
    ];

    public function testFrischeInstallationVerlangtSetup(): void
    {
        $json = $this->api->get('check')->json();

        $this->assertFalse($json['loggedIn']);
        $this->assertTrue($json['needSetup']);
        $this->assertMatchesRegularExpression('/^\d+\.\d+\.\d+$/', $json['version']);
        $this->assertSame(trim((string) file_get_contents($this->server->appRoot . '/VERSION')), $json['version']);
    }

    public function testSetupLegtAdminAnUndMeldetIhnAn(): void
    {
        $this->setupAdmin();

        $json = $this->api->get('check')->json();
        $this->assertTrue($json['loggedIn']);
        $this->assertFalse($json['needSetup']);
        $this->assertSame(self::ADMIN_USER, $json['username']);
        $this->assertSame('admin', $json['role']);
        $this->assertFalse($json['mustChangePassword']);
    }

    public function testSetupIstNurEinmalMoeglich(): void
    {
        $this->setupAdmin();

        $this->assertStatus(403, $this->server->client()->post('setup', ['username' => 'zweiter', 'password' => 'Passwort-1']));
    }

    public function testSetupValidiertEingaben(): void
    {
        $this->assertStatus(400, $this->api->post('setup', ['username' => 'ab', 'password' => 'Passwort-1']));
        $this->assertStatus(400, $this->api->post('setup', ['username' => 'admin', 'password' => '12345']));
    }

    public function testGeschuetzteAktionOhneLoginLiefert401(): void
    {
        $this->setupAdmin();

        $json = $this->assertStatus(401, $this->server->client()->get('load'));
        $this->assertSame('login.html', $json['redirect']);
    }

    public function testUnbekannteAktionLiefert400(): void
    {
        $this->assertStatus(400, $this->api->get('gibt_es_nicht'));
    }

    public function testLogoutBeendetDieSession(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('logout'));

        $this->assertFalse($this->api->get('check')->json()['loggedIn']);
        $this->assertStatus(401, $this->api->get('load'));
    }

    public function testLoginMitKorrektemPasswort(): void
    {
        $this->setupAdmin();
        $client = $this->server->client();

        $this->assertOk($client->post('login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASS]));
        $this->assertTrue($client->get('check')->json()['loggedIn']);
    }

    /** AP-01: Sperrfrist statt Dauersperre; IP- und Kontolimit getrennt. */
    public function testKontoWirdNachFuenfFehlversuchenNurVoruebergehendGesperrt(): void
    {
        $this->setupAdmin();
        $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $client = $this->server->client();

        // Schreibweisen zählen gemeinsam (users.username ist ohne Groß-/Kleinschreibung eindeutig).
        foreach (['Monteur', 'MONTEUR', 'monTeur', 'monteuR', 'monteur'] as $i => $schreibweise) {
            $json = $this->assertStatus(401, $client->post('login', ['username' => $schreibweise, 'password' => 'falsch']));
            $this->assertSame('Ungültiger Benutzername oder Passwort.', $json['error'], "Versuch {$i}");
        }

        // Auch das richtige Passwort hilft während der Sperrfrist nicht.
        $gesperrt = $this->assertStatus(429, $client->post('login', ['username' => 'monteur', 'password' => 'Monteur-Pass-1']));
        $this->assertArrayNotHasKey('locked', $gesperrt);
        $this->assertStringContainsString('15 Minuten', $gesperrt['error']);

        // Kontolimit sperrt nicht die IP: ein anderes Konto meldet sich vom selben Rechner an.
        $this->assertOk($this->server->client()->post('login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASS]));

        $user = $this->benutzer('monteur');
        $this->assertTrue($user['isLocked']);
        $this->assertGreaterThan(time() + 800, $user['gesperrtBis']);
        $this->assertSame(1, $this->auditAnzahl('account_locked', 'Username=monteur'));

        // Ablauf der Sperrfrist (15 min) → Anmeldung wieder möglich, Zähler zurückgesetzt.
        $this->fehlversucheAltern(901);
        $this->assertOk($client->post('login', ['username' => 'monteur', 'password' => 'Monteur-Pass-1']));
        $this->assertFalse($this->benutzer('monteur')['isLocked']);
        $this->assertNull($this->benutzer('monteur')['gesperrtBis']);
    }

    public function testAdminEntsperrtVorzeitig(): void
    {
        $this->setupAdmin();
        $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $client = $this->server->client();
        for ($i = 0; $i < 5; $i++) {
            $client->post('login', ['username' => 'monteur', 'password' => 'falsch']);
        }
        $this->assertStatus(429, $client->post('login', ['username' => 'monteur', 'password' => 'Monteur-Pass-1']));

        $this->assertOk($this->api->post('unlock_user', ['username' => 'monteur']));
        $this->assertOk($client->post('login', ['username' => 'monteur', 'password' => 'Monteur-Pass-1']));
    }

    /** AP-01: Antworten verraten weder Existenz noch Sperrstatus eines Namens. */
    public function testAntwortenVerratenKeinenBenutzernamen(): void
    {
        $this->setupAdmin();
        $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $client = $this->server->client();

        $bekannt = $client->post('login', ['username' => 'monteur', 'password' => 'falsch']);
        $unbekannt = $client->post('login', ['username' => 'niemand', 'password' => 'falsch']);
        // AP-05: requestId ist pro Anfrage verschieden und verrät nichts.
        $ohneId = static fn(array $j): array => array_diff_key($j, ['requestId' => 1]);
        $this->assertSame([$bekannt->status, $ohneId($bekannt->json())], [$unbekannt->status, $ohneId($unbekannt->json())]);

        for ($i = 0; $i < 4; $i++) {
            $this->assertStatus(401, $client->post('login', ['username' => 'niemand', 'password' => 'falsch']));
        }
        $json = $this->assertStatus(429, $client->post('login', ['username' => 'niemand', 'password' => 'egal-123']));
        $this->assertArrayNotHasKey('locked', $json);
    }

    /** AP-01: IP-Limit über verschiedene Namen; gefälschte Proxy-Kopfzeilen umgehen es nicht. */
    public function testIpLimitGreiftUeberVerschiedeneNamenUndIgnoriertGefaelschteKopfzeilen(): void
    {
        $this->setupAdmin();
        $client = $this->server->client();

        for ($i = 1; $i <= 10; $i++) {
            $this->assertStatus(401, $client->post('login', ['username' => 'name' . $i, 'password' => 'falsch'], [], [
                'X-Forwarded-For: 203.0.113.' . $i,
                'CF-Connecting-IP: 203.0.113.' . $i,
            ]));
        }
        $json = $this->assertStatus(429, $this->server->client()->post('login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASS]));
        $this->assertStringContainsString('1 Minute', $json['error']);
        $this->assertSame(1, $this->auditAnzahl('login_ip_limit', 'IP=127.0.0.1'));

        $this->fehlversucheAltern(61);
        $this->assertOk($this->server->client()->post('login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASS]));
    }

    /** Sperre aus der Vorversion (isLocked) bleibt wirksam, wird aber nur nach richtigem Passwort gemeldet. */
    public function testAltsperreNurNachRichtigemPasswortGemeldet(): void
    {
        $this->setupAdmin();
        $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $this->server->db()->prepare('UPDATE users SET isLocked = 1 WHERE username = ?')->execute(['monteur']);
        $client = $this->server->client();

        $this->assertStatus(401, $client->post('login', ['username' => 'monteur', 'password' => 'falsch']));
        $this->assertTrue($this->assertStatus(403, $client->post('login', ['username' => 'monteur', 'password' => 'Monteur-Pass-1']))['locked']);

        $this->assertOk($this->api->post('unlock_user', ['username' => 'monteur']));
        $this->assertOk($client->post('login', ['username' => 'monteur', 'password' => 'Monteur-Pass-1']));
    }

    /** @return array<string,mixed> */
    private function benutzer(string $name): array
    {
        foreach ($this->assertOk($this->api->get('list_users'))['users'] as $u) {
            if ($u['username'] === $name) {
                return $u;
            }
        }
        $this->fail("Benutzer {$name} fehlt");
    }

    private function fehlversucheAltern(int $sekunden): void
    {
        $this->server->db()->prepare('UPDATE login_attempts SET ts = ts - ?')->execute([$sekunden]);
    }

    private function auditAnzahl(string $aktion, string $detail): int
    {
        $stmt = $this->server->db()->prepare('SELECT COUNT(*) FROM audit_log WHERE action = ? AND details LIKE ?');
        $stmt->execute([$aktion, '%' . $detail . '%']);
        return (int) $stmt->fetchColumn();
    }

    public function testUnbekannterBenutzerLiefert401(): void
    {
        $this->setupAdmin();

        $this->assertStatus(401, $this->server->client()->post('login', ['username' => 'niemand', 'password' => 'egal-123']));
    }

    public function testNeuerBenutzerMussPasswortAendern(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('add_user', ['username' => 'neuling', 'password' => 'Start-Pass-1', 'role' => 'normal']));
        $client = $this->server->client();

        $login = $this->assertOk($client->post('login', ['username' => 'neuling', 'password' => 'Start-Pass-1']));
        $this->assertTrue($login['mustChangePassword']);

        $blocked = $this->assertStatus(403, $client->get('load'));
        $this->assertTrue($blocked['mustChangePassword']);

        $this->assertStatus(401, $client->post('change_password', ['old' => 'falsch', 'new' => 'Neu-Pass-1']));
        $this->assertOk($client->post('change_password', ['old' => 'Start-Pass-1', 'new' => 'Neu-Pass-1']));
        $this->assertOk($client->get('load'));
    }

    public function testNormalerBenutzerDarfKeineAdminAktionen(): void
    {
        $this->setupAdmin();
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');

        $this->assertStatus(403, $monteur->get('list_users'));
        $this->assertStatus(403, $monteur->post('add_user', ['username' => 'x-user', 'password' => 'Pass-123']));
        $this->assertStatus(403, $monteur->get('backups'));
    }

    public function testSystemadminBekommtIndividuellesStartpasswort(): void
    {
        $this->setupAdmin();
        $this->api->get('check');

        $client = $this->server->client();

        $file = $this->server->dataPath('systemadmin-passwort.txt');
        $this->assertFileExists($file);
        $password = trim((string) file($file)[1]);
        $this->assertSame(20, strlen($password));
        $login = $this->assertOk($client->post('login', ['username' => 'Systemadmin', 'password' => $password]));
        $this->assertTrue($login['mustChangePassword']);
    }

    public function testGeheimeEinstellungenWerdenNieAusgeliefert(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['smtp_pass' => 'Smtp-Geheim-1', 'gemini_api_key' => 'AIza-geheim']));
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');

        foreach ([$this->api->get('check'), $monteur->get('check'), $this->api->get('load_settings')] as $r) {
            $this->assertStringNotContainsString('Smtp-Geheim-1', $r->body);
            $this->assertStringNotContainsString('AIza-geheim', $r->body);
            $settings = $r->json()['settings'];
            $this->assertSame('', $settings['smtp_pass']);
            $this->assertTrue($settings['smtp_pass_gesetzt']);
            $this->assertTrue($settings['gemini_api_key_gesetzt']);
        }

        $pdo = $this->server->db();
        $raw = (string) $pdo->query('SELECT data FROM settings WHERE id = 1')->fetchColumn();
        $this->assertStringNotContainsString('Smtp-Geheim-1', $raw);
        $this->assertStringStartsWith('enc:v1:', json_decode($raw, true)['smtp_pass']);
    }

    public function testGeheimeEinstellungBleibtBeiAnderenAenderungenErhalten(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['smtp_pass' => 'Smtp-Geheim-1']));

        $this->assertOk($this->api->post('save_settings', ['firma_name' => 'Elektro Muster']));
        $this->assertTrue($this->api->get('load_settings')->json()['settings']['smtp_pass_gesetzt']);

        // Korrekturrunde 2 (B2d, AP-20261119-sammel-aenderungen): ein leerer Wert
        // allein löscht ein Geheimnis nicht mehr (Schutz vor versehentlichem
        // Löschen durch Voll-Sends, z. B. den mobilen Gleitzeit-Pfad) – bewusstes
        // Löschen läuft über das Flag-Muster `{key}_loeschen`.
        $this->assertOk($this->api->post('save_settings', ['smtp_pass' => '']));
        $this->assertTrue($this->api->get('load_settings')->json()['settings']['smtp_pass_gesetzt'], 'Leerer Wert allein darf das Geheimnis nicht löschen.');

        $this->assertOk($this->api->post('save_settings', ['smtp_pass_loeschen' => true]));
        $this->assertFalse($this->api->get('load_settings')->json()['settings']['smtp_pass_gesetzt']);
    }

    private function schreibeLizenz(): void
    {
        file_put_contents($this->server->dataPath('license.json'), json_encode([
            'customer' => 'Test Lizenznehmer GmbH',
            'expires'  => '2099-12-31',
            'tier'     => 'professional',
            'modules'  => ['*'],
        ]));
    }

    /** C1 (AP-20260929-sicherheit) */
    public function testCheckOhneAnmeldungLiefertKeineEinstellungenUndKeinenLizenznehmer(): void
    {
        $this->setupAdmin();
        $this->schreibeLizenz();
        $this->assertOk($this->api->post('save_settings', self::FIRMENDATEN));

        $r = $this->server->client()->get('check');
        $json = $this->assertStatus(200, $r);

        $this->assertFalse($json['loggedIn']);
        $this->assertSame([], $json['settings']);
        $this->assertInstanceOf(\stdClass::class, json_decode($r->body)->settings);
        foreach ([...array_values(self::FIRMENDATEN), 'Test Lizenznehmer GmbH', '2099-12-31'] as $wert) {
            $this->assertStringNotContainsString($wert, $r->body);
        }
        $this->assertSame('professional', $json['license']['tier']);
        $this->assertArrayHasKey('customer', $json['license']);
        $this->assertNull($json['license']['customer']);
        $this->assertArrayHasKey('expires', $json['license']);
        $this->assertNull($json['license']['expires']);
        $this->assertFalse($json['needSetup']);
        $this->assertNull($json['username']);
        $this->assertNull($json['role']);
        $this->assertSame([], $json['permissions']);
        $this->assertSame([], $json['modules']);
    }

    /** C2: Docker-Healthcheck ruft check vor der Einrichtung ohne Anmeldung auf. */
    public function testCheckVorEinrichtungLiefert200(): void
    {
        $json = $this->assertStatus(200, $this->api->get('check'));

        $this->assertFalse($json['loggedIn']);
        $this->assertTrue($json['needSetup']);
        $this->assertNotEmpty($json['version']);
        $this->assertArrayHasKey('settings', $json);
        $this->assertArrayHasKey('tier', $json['license']);
    }

    /** C3: angemeldet bleibt die Antwort wie bisher. */
    public function testCheckAngemeldetLiefertEinstellungenWieBisher(): void
    {
        $this->setupAdmin();
        $this->schreibeLizenz();
        $this->assertOk($this->api->post('save_settings', self::FIRMENDATEN + ['smtp_pass' => 'Smtp-Geheim-1']));
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $erwarteteSchluessel = array_keys($this->assertOk($this->api->get('load_settings'))['settings']);
        sort($erwarteteSchluessel);

        foreach (['admin' => $this->api, 'monteur' => $monteur] as $wer => $client) {
            $json = $this->assertStatus(200, $client->get('check'));
            $this->assertTrue($json['loggedIn'], $wer);
            $settings = $json['settings'];
            foreach (self::FIRMENDATEN as $key => $wert) {
                $this->assertSame($wert, $settings[$key], "{$wer}: {$key}");
            }
            $this->assertSame('', $settings['smtp_pass'], $wer);
            $this->assertTrue($settings['smtp_pass_gesetzt'], $wer);
            $schluessel = array_keys($settings);
            sort($schluessel);
            $this->assertSame($erwarteteSchluessel, $schluessel, $wer);
            $this->assertSame('Test Lizenznehmer GmbH', $json['license']['customer'], $wer);
            $this->assertSame('2099-12-31', $json['license']['expires'], $wer);
        }
    }
}
