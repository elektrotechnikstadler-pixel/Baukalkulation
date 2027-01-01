<?php

declare(strict_types=1);

namespace Tests\Api;

final class MitarbeiterStundenMailApiTest extends ApiTestCase
{
    private function mitarbeiterAnlegen(): void
    {
        $this->setupAdmin();
        $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $this->createActiveUser('ohnemail', 'Ohnemail-Pass-1');
        $this->assertOk($this->api->post('save_user_profile', [
            'username' => 'monteur', 'sollstundenTag' => 8, 'arbeitstage' => '1,2,3,4,5', 'email' => 'monteur@example.org',
        ]));
        $pdo = $this->server->db();
        $ins = $pdo->prepare("INSERT INTO zeiterfassung (username, entryId, datum, typ, stunden, clientUuid, errorCode) VALUES ('monteur', ?, ?, 'arbeit', ?, ?, ?)");
        $ins->execute([1, '2025-04-14', 8, 'u1', '']);
        $ins->execute([2, '2025-04-16', 6, 'u2', '']);
        $ins->execute([3, '2025-04-17', 8, 'u3', 'ZE006']);
    }

    public function testEinstellungenWerdenNormalisiertGespeichertUndBleibenBeiAelterenClientsErhalten(): void
    {
        $this->setupAdmin();
        $start = $this->assertOk($this->api->get('load_erinnerung_settings'))['settings'];
        self::assertFalse($start['ma_stundenmail_aktiv']);
        self::assertSame('woechentlich', $start['ma_stundenmail_zyklus']);

        $this->assertOk($this->api->post('save_erinnerung_settings', [
            'ma_stundenmail_aktiv' => true, 'ma_stundenmail_zyklus' => 'monatlich', 'ma_stundenmail_monatstag' => 40,
            'ma_stundenmail_uhrzeit' => '18:30', 'ma_stundenmail_nur_bei_fehlern' => true,
        ]));
        // Client ohne die neuen Felder (z. B. alter Cache) darf sie nicht zurücksetzen.
        $this->assertOk($this->api->post('save_erinnerung_settings', ['backup_email_aktiv' => false]));

        $s = $this->assertOk($this->api->get('load_erinnerung_settings'))['settings'];
        self::assertTrue($s['ma_stundenmail_aktiv']);
        self::assertSame('monatlich', $s['ma_stundenmail_zyklus']);
        self::assertSame(28, $s['ma_stundenmail_monatstag']);
        self::assertSame('18:30', $s['ma_stundenmail_uhrzeit']);
        self::assertTrue($s['ma_stundenmail_nur_bei_fehlern']);
    }

    public function testVorschauListetFehlendeUndFehlerhafteBuchungen(): void
    {
        $this->mitarbeiterAnlegen();

        $b = $this->assertOk($this->api->get('ma_stundenmail_vorschau', ['username' => 'monteur', 'stichtag' => '2025-04-17']))['bericht'];

        self::assertSame('monteur@example.org', $b['email']);
        self::assertSame(['2025-04-01', '2025-04-02', '2025-04-03', '2025-04-04', '2025-04-07', '2025-04-08', '2025-04-09', '2025-04-10', '2025-04-11', '2025-04-15'], $b['fehlend']);
        self::assertSame('2025-04-16', $b['abweichung'][0]['datum']);
        self::assertSame('ZE006', $b['fehlerhaft'][0]['code']);
        self::assertEqualsWithDelta(22.0, $b['woche']['ist'], 0.001);
        self::assertEqualsWithDelta(32.0, $b['woche']['soll'], 0.001);
        self::assertStringContainsString('Hallo monteur', $b['html']);
    }

    public function testVorschauNurFuerAdmin(): void
    {
        $this->setupAdmin();
        $user = $this->createActiveUser('monteur', 'Monteur-Pass-1');

        $this->assertStatus(403, $user->get('ma_stundenmail_vorschau', ['username' => 'monteur']));
        $this->assertStatus(403, $user->post('ma_stundenmail_senden', []));
    }

    public function testJetztSendenMeldetSmtpFehlerUndUebersprungeneMitarbeiter(): void
    {
        $this->mitarbeiterAnlegen();

        // AP-06: Versand läuft als Hintergrundauftrag – Antwort 202 mit Auftrags-ID, Ergebnis per hintergrund_status.
        $start = $this->assertStatus(202, $this->api->post('ma_stundenmail_senden', []));
        self::assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $start['auftragId']);
        $auftrag = $this->hintergrundAbarbeiten($start['auftragId']);
        self::assertSame('fertig', $auftrag['status']);
        $r = $auftrag['ergebnis'];

        self::assertFalse($r['ok']);
        self::assertSame($start['stichtag'], $r['stichtag']);
        self::assertSame([], $r['gesendet']);
        self::assertSame('monteur', $r['fehler'][0]['username']);
        self::assertStringContainsString('SMTP', $r['fehler'][0]['grund']);
        self::assertSame('ohnemail', $r['uebersprungen'][0]['username']);

        $this->assertStatus(404, $this->api->post('ma_stundenmail_senden', ['username' => 'gibtsnicht']));
    }

    public function testPlanerVersuchtFaelligenVersandUndMerktSichDenStatus(): void
    {
        $this->mitarbeiterAnlegen();
        $this->assertOk($this->api->post('save_erinnerung_settings', [
            'ma_stundenmail_aktiv' => true, 'ma_stundenmail_zyklus' => 'monatlich', 'ma_stundenmail_monatstag' => 1, 'ma_stundenmail_uhrzeit' => '00:00',
        ]));

        [$code, $out] = $this->server->runCli('bin/console', ['system:planer']);

        self::assertSame(0, $code, $out);
        $status = json_decode((string) file_get_contents($this->server->dataPath('ma_stundenmail_status.json')), true);
        self::assertSame('M' . date('Y-m'), $status['schluessel']);
        self::assertSame(1, $status['versuche']['monteur'], 'SMTP fehlt in Tests → Fehlversuch, Wiederholung später');
        self::assertTrue($status['erledigt']['ohnemail']);
        self::assertNotSame('', $status['naechsterVersuch']);
    }
}
