<?php

declare(strict_types=1);

namespace Tests\Api;

/**
 * B2d Korrekturrunde 2 (AP-20261119-sammel-aenderungen, Leitstand-Entscheidung
 * 2026-12-01): der mobile Gleitzeit-Pfad (`mobile.html:6453`, vor der Korrektur)
 * sendet beim Speichern des Gleitzeit-Startdatums den kompletten `appSettings`-
 * Stand aus `check`/`Auth::publicSettings()` zurück, in dem alle `SECRET_SETTINGS`
 * (`smtp_pass`, `gemini_api_key`, `lexoffice_api_key`) immer auf `''` stehen.
 * `save_settings` übernahm das bisher als bewusstes Löschen. Fix: Geheimnisse
 * werden nur mit ausdrücklich nicht-leerem Wert geändert; Löschen bleibt über
 * das bestehende Flag-Muster `{key}_loeschen` möglich (analog
 * `backup_email_passwort_loeschen` in `AdminActions::saveErinnerungSettings`).
 */
final class SettingsSecretsTest extends ApiTestCase
{
    private function setzeGeheimnisse(): void
    {
        $this->assertOk($this->api->post('save_settings', [
            'smtp_pass' => 'Smtp-Geheim-1',
            'gemini_api_key' => 'gemini-Geheim-1',
            'lexoffice_api_key' => 'lex-Geheim-1',
        ]));
    }

    private function geheimnisseGesetzt(): array
    {
        $s = $this->assertOk($this->api->get('load_settings'))['settings'];
        return [
            $s['smtp_pass_gesetzt'],
            $s['gemini_api_key_gesetzt'],
            $s['lexoffice_api_key_gesetzt'],
        ];
    }

    /** Reproduktion des gemeldeten Fehlers: exakt der Request, den der mobile
     *  Gleitzeit-Pfad vor der Korrektur sendete (kompletter `appSettings`-Stand
     *  aus `check`, nur `gleitzeit_startdatum` geändert). */
    public function testMobileGleitzeitPfadLoeschtGeheimnisseNichtMehr(): void
    {
        $this->setupAdmin();
        $this->setzeGeheimnisse();
        $this->assertSame([true, true, true], $this->geheimnisseGesetzt());

        $check = $this->assertStatus(200, $this->api->get('check'));
        $voller_body = $check['settings'];
        $voller_body['gleitzeit_startdatum'] = '2026-01-01';

        $this->assertOk($this->api->post('save_settings', $voller_body));

        $this->assertSame([true, true, true], $this->geheimnisseGesetzt(), 'Geheimnisse dürfen durch den kompletten appSettings-Rückversand nicht gelöscht werden.');
        $this->assertSame('2026-01-01', $this->assertOk($this->api->get('load_settings'))['settings']['gleitzeit_startdatum']);
    }

    /** Leerer/fehlender Wert allein (ohne Lösch-Flag) lässt das Geheimnis unverändert. */
    public function testLeererGeheimnisWertOhneFlagLoeschtNicht(): void
    {
        $this->setupAdmin();
        $this->setzeGeheimnisse();

        $this->assertOk($this->api->post('save_settings', ['smtp_pass' => '']));
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => '', 'firma_name' => 'Testfirma']));

        $this->assertSame([true, true, true], $this->geheimnisseGesetzt());
        $this->assertSame('Testfirma', $this->assertOk($this->api->get('load_settings'))['settings']['firma_name']);
    }

    /** Bewusstes Löschen bleibt über das Flag-Muster `{key}_loeschen` möglich. */
    public function testGeheimnisLoeschenUeberFlagFunktioniertWeiterhin(): void
    {
        $this->setupAdmin();
        $this->setzeGeheimnisse();

        $this->assertOk($this->api->post('save_settings', ['lexoffice_api_key_loeschen' => true]));

        [$smtp, $gemini, $lex] = $this->geheimnisseGesetzt();
        $this->assertTrue($smtp);
        $this->assertTrue($gemini);
        $this->assertFalse($lex, 'lexoffice_api_key muss über das Lösch-Flag entfernt werden.');
    }

    /** Ein nicht-leerer Wert ändert das Geheimnis weiterhin normal. */
    public function testGeheimnisKannWeiterhinGeaendertWerden(): void
    {
        $this->setupAdmin();
        $this->setzeGeheimnisse();

        $this->assertOk($this->api->post('save_settings', ['smtp_pass' => 'Neues-Geheimnis-1']));
        $this->assertSame([true, true, true], $this->geheimnisseGesetzt());
    }
}
