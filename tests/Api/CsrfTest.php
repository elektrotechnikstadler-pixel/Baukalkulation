<?php

declare(strict_types=1);

namespace Tests\Api;

/** AP-02: CSRF-Token je Session für alle schreibenden Anfragen. */
final class CsrfTest extends ApiTestCase
{
    public function testSchreibendeAnfrageOhneTokenIst403(): void
    {
        $this->setupAdmin();
        $this->api->csrfSenden = false;

        $json = $this->assertStatus(403, $this->api->post('save_schnellnotiz', ['text' => 'ohne Token']));
        $this->assertTrue($json['csrf']);
        $this->assertStringContainsString('neu laden', $json['error']);
        $this->assertSame([], $this->notizen());
    }

    public function testFalschesTokenIst403(): void
    {
        $this->setupAdmin();

        $r = $this->api->post('save_schnellnotiz', ['text' => 'falsch'], [], ['X-CSRF-Token: ' . str_repeat('0', 64)]);
        $this->assertTrue($this->assertStatus(403, $r)['csrf']);
    }

    public function testMitTokenAusCookieFunktioniert(): void
    {
        $this->setupAdmin();
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $this->api->cookie('bk_csrf'));

        $this->assertOk($this->api->post('save_schnellnotiz', ['text' => 'mit Token']));
        $this->assertCount(1, $this->notizen());
    }

    public function testCookieVonFremderSessionHilftNicht(): void
    {
        $this->setupAdmin();
        $fremd = $this->createActiveUser('monteur', 'Monteur-Pass-1');

        $r = $this->api->post('save_schnellnotiz', ['text' => 'fremd'], [], ['X-CSRF-Token: ' . $fremd->cookie('bk_csrf')]);
        $this->assertStatus(403, $r);
    }

    public function testLesendeAnfragenUndAnmeldungBrauchenKeinToken(): void
    {
        $this->setupAdmin();
        $this->api->csrfSenden = false;
        $this->assertOk($this->api->get('load'));

        $neu = $this->server->client();
        $neu->csrfSenden = false;
        $this->assertOk($neu->post('login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASS]));
    }

    public function testAnmeldungErneuertDasToken(): void
    {
        $this->setupAdmin();
        $alt = $this->api->cookie('bk_csrf');

        $this->assertOk($this->api->post('login', ['username' => self::ADMIN_USER, 'password' => self::ADMIN_PASS]));
        $neu = $this->api->cookie('bk_csrf');
        $this->assertNotNull($neu);
        $this->assertNotSame($alt, $neu);
        $this->assertStatus(403, $this->api->post('save_schnellnotiz', ['text' => 'alt'], [], ['X-CSRF-Token: ' . $alt]));
    }

    public function testFehlendesCookieWirdBeimNaechstenAufrufNachgeliefert(): void
    {
        $this->setupAdmin();
        $token = $this->api->cookie('bk_csrf');
        $this->assertNotNull($token);

        // Session ohne Cookie (z. B. angemeldet vor dem Update): die nächste Antwort liefert es nach.
        $this->api->cookieEntfernen('bk_csrf');
        $this->assertStatus(200, $this->api->get('check'));
        $this->assertSame($token, $this->api->cookie('bk_csrf'));
        $this->assertOk($this->api->post('save_schnellnotiz', ['text' => 'nach Update']));
    }

    public function testAbmeldungNurPerPostMitToken(): void
    {
        $this->setupAdmin();

        $this->assertStatus(405, $this->api->get('logout'));
        $this->api->csrfSenden = false;
        $this->assertStatus(403, $this->api->post('logout'));
        $this->assertTrue($this->api->get('check')->json()['loggedIn']);

        $this->api->csrfSenden = true;
        $this->assertOk($this->api->post('logout'));
        $this->assertNull($this->api->cookie('bk_csrf'));
        $this->assertFalse($this->api->get('check')->json()['loggedIn']);
    }

    public function testPasswortwechselNurMitToken(): void
    {
        $this->setupAdmin();
        $this->api->csrfSenden = false;
        $neu = ['old' => self::ADMIN_PASS, 'new' => 'Neues-Admin-456'];

        $this->assertTrue($this->assertStatus(403, $this->api->post('change_password', $neu))['csrf']);
        $this->api->csrfSenden = true;
        $this->assertOk($this->api->post('change_password', $neu));
    }

    public function testAuditLogDownloadPerPostMitToken(): void
    {
        $this->setupAdmin();

        $r = $this->api->post('download_audit_log', ['format' => 'csv']);
        $this->assertSame(200, $r->status, $r->describe());
        $this->assertStringStartsWith('text/csv', (string) $r->header('content-type'));
        $this->assertStringContainsString('setup', $r->body);

        $this->api->csrfSenden = false;
        $this->assertStatus(403, $this->api->post('download_audit_log', ['format' => 'txt']));
    }

    public function testDin1090ApiPhpPrueftDasTokenEbenfalls(): void
    {
        $this->setupAdmin();
        $this->api->csrfSenden = false;

        $r = $this->api->din1090('delete_project', ['id' => 1]);
        $this->assertSame(403, $r->status, $r->describe());
        $this->assertTrue($r->json()['csrf'] ?? false, $r->describe());

        $this->api->csrfSenden = true;
        $r = $this->api->din1090('list_projects');
        $this->assertArrayNotHasKey('csrf', (array) $r->json(), $r->describe());
    }

    public function testModulwegPrueftDasToken(): void
    {
        $this->setupAdmin();
        $this->api->csrfSenden = false;

        $r = $this->api->module('lager', 'save_artikel', ['name' => 'x']);
        $this->assertTrue($this->assertStatus(403, $r)['csrf']);
    }

    /** @return list<mixed> */
    private function notizen(): array
    {
        return $this->assertOk($this->api->get('load_schnellnotizen'))['notes'];
    }
}
