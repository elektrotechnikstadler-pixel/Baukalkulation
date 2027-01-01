<?php

declare(strict_types=1);

namespace Tests\Api;

use App\Services\SecretBox;
use Tests\Support\ApiClient;

/** AP-03: OCI-Punchout – Token-Bindung, Einmal-Verwendung, Zeitfenster, IP-Limit, verschlüsselte Zugangsdaten. */
final class OciHookTest extends ApiTestCase
{
    private const LIEFERANT_PASS = 'oci-zugang-synthetisch';

    private function lieferant(): int
    {
        $this->setupAdmin();
        $d = $this->assertOk($this->api->post('oci_save_lieferant', [
            'name' => 'Testgroßhandel', 'url' => 'https://lieferant.example/oci',
            'username' => 'kunde42', 'password' => self::LIEFERANT_PASS,
        ]));
        return (int) $d['id'];
    }

    private function nonce(int $id): string
    {
        return (string) $this->assertOk($this->api->get('oci_prepare', ['lieferantId' => $id]))['nonce'];
    }

    /** Fremder Browser (Lieferant) ohne Session/CSRF. */
    private function lieferantBrowser(): ApiClient
    {
        return $this->server->client();
    }

    private function rueckgabe(ApiClient $c, string $nonce): \Tests\Support\ApiResponse
    {
        return $c->postForm('oci_hook', [
            'NEW_ITEM-DESCRIPTION[1]' => 'NYM-J 3x1,5', 'NEW_ITEM-QUANTITY[1]' => '50',
            'NEW_ITEM-UNIT[1]' => 'MTR', 'NEW_ITEM-PRICE[1]' => '0.89',
        ], ['t' => $nonce], ['Origin: https://lieferant.example']);
    }

    public function testPasswortWirdVerschluesseltGespeichertUndNurBeimStartEntschluesselt(): void
    {
        $id = $this->lieferant();
        $roh = (string) $this->server->db()->query("SELECT password FROM oci_lieferanten WHERE id = {$id}")->fetchColumn();
        self::assertTrue(SecretBox::isEncrypted($roh));
        self::assertStringNotContainsString(self::LIEFERANT_PASS, $roh);

        $liste = $this->assertOk($this->api->get('oci_list_lieferanten'));
        self::assertStringNotContainsString(self::LIEFERANT_PASS, json_encode($liste, JSON_UNESCAPED_UNICODE) ?: '');

        $start = $this->lieferantBrowser()->get('oci_start', ['t' => $this->nonce($id)]);
        self::assertSame(200, $start->status, $start->describe());
        self::assertStringContainsString('value="' . self::LIEFERANT_PASS . '"', $start->body);
    }

    public function testKlartextAltbestandWirdBeimStartVerschluesselt(): void
    {
        $id = $this->lieferant();
        $this->server->db()->prepare('UPDATE oci_lieferanten SET password = ? WHERE id = ?')->execute([self::LIEFERANT_PASS, $id]);
        $start = $this->lieferantBrowser()->get('oci_start', ['t' => $this->nonce($id)]);
        self::assertStringContainsString(self::LIEFERANT_PASS, $start->body);
        $roh = (string) $this->server->db()->query("SELECT password FROM oci_lieferanten WHERE id = {$id}")->fetchColumn();
        self::assertTrue(SecretBox::isEncrypted($roh));
    }

    public function testNurHttpUrlsAlsLieferantenziel(): void
    {
        $this->setupAdmin();
        $r = $this->api->post('oci_save_lieferant', ['name' => 'X', 'url' => 'javascript://x%0aalert(1)']);
        $this->assertStatus(400, $r);
    }

    public function testRueckgabeWirdGenauEinmalVerarbeitet(): void
    {
        $id = $this->lieferant();
        $nonce = $this->nonce($id);
        $browser = $this->lieferantBrowser();
        self::assertSame(200, $browser->get('oci_start', ['t' => $nonce])->status);

        $erste = $this->rueckgabe($browser, $nonce);
        self::assertSame(200, $erste->status, $erste->describe());
        self::assertStringContainsString('NYM-J 3x1,5', $erste->body);

        $wiederholt = $this->rueckgabe($browser, $nonce);
        self::assertSame(403, $wiederholt->status);
        self::assertStringNotContainsString('NYM-J', $wiederholt->body);
    }

    public function testRueckgabeOhneGestartetenPunchoutWirdAbgewiesen(): void
    {
        $nonce = $this->nonce($this->lieferant());
        self::assertSame(403, $this->rueckgabe($this->lieferantBrowser(), $nonce)->status);
    }

    public function testUnbekannterTokenWirdAbgewiesen(): void
    {
        $this->lieferant();
        self::assertSame(403, $this->rueckgabe($this->lieferantBrowser(), str_repeat('ab', 32))->status);
        self::assertSame(403, $this->lieferantBrowser()->get('oci_start', ['t' => str_repeat('cd', 32)])->status);
    }

    public function testAlteRueckgabeAusserhalbDesZeitfenstersWirdAbgewiesen(): void
    {
        $id = $this->lieferant();
        $nonce = $this->nonce($id);
        $browser = $this->lieferantBrowser();
        self::assertSame(200, $browser->get('oci_start', ['t' => $nonce])->status);
        $this->server->db()->prepare('UPDATE oci_nonces SET erstelltAm = ? WHERE nonce = ?')
            ->execute([date('Y-m-d H:i:s', time() - 2 * 3600), $nonce]);

        $r = $this->rueckgabe($browser, $nonce);
        self::assertSame(403, $r->status);
        self::assertStringContainsString('abgelaufen', $r->body);
    }

    public function testGestarteterPunchoutUeberlebtAufraeumenNachTtl(): void
    {
        $id = $this->lieferant();
        $nonce = $this->nonce($id);
        $browser = $this->lieferantBrowser();
        self::assertSame(200, $browser->get('oci_start', ['t' => $nonce])->status);
        $this->server->db()->prepare('UPDATE oci_nonces SET erstelltAm = ? WHERE nonce = ?')
            ->execute([date('Y-m-d H:i:s', time() - 45 * 60), $nonce]);
        $this->nonce($id); // zweiter prepare räumt auf

        self::assertSame(200, $this->rueckgabe($browser, $nonce)->status);
    }

    public function testVieleUngueltigeTokensSperrenDieIp(): void
    {
        $this->lieferant();
        $browser = $this->lieferantBrowser();
        for ($i = 0; $i < 10; $i++) {
            $this->rueckgabe($browser, bin2hex(random_bytes(32)));
        }
        self::assertSame(429, $this->rueckgabe($browser, bin2hex(random_bytes(32)))->status);
        self::assertSame(429, $browser->get('oci_start', ['t' => bin2hex(random_bytes(32))])->status);
    }

    public function testArtikelMitUnterstrichSchreibweiseUndPreiseinheit(): void
    {
        $nonce = $this->nonce($this->lieferant());
        $browser = $this->lieferantBrowser();
        $browser->get('oci_start', ['t' => $nonce]);
        $r = $browser->postForm('oci_hook', [
            'NEW_ITEM-DESCRIPTION_1' => 'Abzweigdose', 'NEW_ITEM-PRICE_1' => '12,50',
            'NEW_ITEM-PRICEUNIT_1' => '10', 'NEW_ITEM-QUANTITY_1' => '3',
        ], ['t' => $nonce]);
        self::assertSame(200, $r->status, $r->describe());
        self::assertStringContainsString('"bezeichnung":"Abzweigdose"', $r->body);
        self::assertStringContainsString('"ek":1.25', $r->body);
    }
}
