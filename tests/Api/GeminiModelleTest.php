<?php

declare(strict_types=1);

namespace Tests\Api;

/**
 * B6 (AP-20261119-sammel-aenderungen): `ai_list_models` – Modellabruf von Google mit dem
 * gespeicherten Gemini-Key. Google wird nie aufgerufen: TestServer setzt BK_GEMINI_FAKE_DIR,
 * der Key wählt die Aufzeichnung unter tests/fixtures/gemini/fake/<key>/GET_models.json (E-034/E-037).
 */
final class GeminiModelleTest extends ApiTestCase
{
    public function testNichtAdminErhaelt403(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => 'fake-ok']));
        foreach (['normal', 'master'] as $rolle) {
            $client = $this->createActiveUser('nutzer_' . $rolle, 'Nutzer-Passwort-1', $rolle);
            $this->assertStatus(403, $client->post('ai_list_models'));
        }
        $this->assertStatus(401, $this->server->client()->post('ai_list_models'));
    }

    public function testGetIst405(): void
    {
        $this->setupAdmin();
        $this->assertStatus(405, $this->api->get('ai_list_models'));
    }

    public function testOhneKeyKlareMeldung(): void
    {
        $this->setupAdmin();
        $json = $this->assertStatus(400, $this->api->post('ai_list_models'));
        $this->assertStringContainsString('Kein Gemini API-Key', $json['error']);
    }

    public function testLiefertNurGenerateContentModelleOhnePraefixUndOhneKey(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => 'fake-ok']));
        $r = $this->api->post('ai_list_models');
        $json = $this->assertOk($r);
        $this->assertSame(['gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-3.5-flash'], $json['modelle']);
        $this->assertStringNotContainsString('fake-ok', $r->body);
    }

    public function testUpstreamFehlerGibtFesteMeldung(): void
    {
        $this->setupAdmin();
        foreach (['fake-403', 'fake-offline', 'fake-ohne-aufzeichnung'] as $key) {
            $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => $key]));
            $r = $this->api->post('ai_list_models');
            $json = $this->assertStatus(502, $r);
            $this->assertSame('Die Modellliste konnte nicht von Google abgerufen werden. Bitte API-Key und Internetverbindung prüfen.', $json['error'], $key);
            $this->assertStringNotContainsString('Upstream-Detail', $r->body);
            $this->assertStringNotContainsString($key, $r->body);
        }
        $this->assertStringContainsString('geheimes Upstream-Detail', $this->server->errorLogTail());
    }
}
