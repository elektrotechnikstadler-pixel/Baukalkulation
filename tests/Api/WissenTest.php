<?php

declare(strict_types=1);

namespace Tests\Api;

use Tests\Support\ApiClient;

/**
 * Wissenssammlung (v3.0.42): Notizen/Links/Dokumente, Filter + Suche, Rechte und
 * Sichtbarkeit, KI-Suche/-Schlagwörter und Websuche (aufgezeichnete Gemini-Antworten).
 */
final class WissenTest extends ApiTestCase
{
    private string $pw = 'Wissen-Test-Pw-1';

    /** @return array{kunde:int} */
    private function aufbau(): array
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['modul_wissen' => true]));
        $kunde = (int) $this->assertOk($this->api->post('save_kunde', ['firma' => 'Meier GmbH']))['kunde']['id'];
        $this->saveBaustellen([
            ['id' => 1, 'name' => 'Haus Meier', 'kundeId' => $kunde],
            ['id' => 2, 'name' => 'Halle Nord'],
        ]);
        return ['kunde' => $kunde];
    }

    private function liste(array $filter = [], ?ApiClient $c = null): array
    {
        return $this->assertOk(($c ?? $this->api)->module('wissen', 'list', $filter));
    }

    public function testModulSchalterSperrtAlleAktionen(): void
    {
        $this->setupAdmin();
        $this->assertStatus(403, $this->api->module('wissen', 'list'));
        $this->assertOk($this->api->post('save_settings', ['modul_wissen' => true]));
        $this->assertSame([], $this->liste()['eintraege']);
    }

    public function testAnlegenFilternSuchenUndDateiAusliefern(): void
    {
        $a = $this->aufbau();
        $notiz = (int) $this->assertOk($this->api->module('wissen', 'save', [
            'typ' => 'notiz', 'titel' => 'Zählerschrank', 'inhalt' => 'Schlüssel liegt beim Hausmeister',
            'baustelleId' => 1, 'schlagwoerter' => 'Zähler, Schlüssel , zähler',
        ]))['id'];
        $this->assertOk($this->api->module('wissen', 'save', ['typ' => 'link', 'url' => 'https://example.com/norm', 'schlagwoerter' => ['Norm']]));
        $this->assertStatus(400, $this->api->module('wissen', 'save', ['typ' => 'link', 'url' => 'javascript:alert(1)']));
        $this->assertStatus(400, $this->api->module('wissen', 'upload', ['dateiName' => 'x.php', 'data' => base64_encode('<?php')]));
        $datei = (int) $this->assertOk($this->api->module('wissen', 'upload', [
            'dateiName' => 'anleitung.txt', 'data' => base64_encode("Montage des Überspannungsschutz Typ 2\nSeite 2"),
        ]))['id'];

        $alle = $this->liste();
        $this->assertSame(3, $alle['gesamt']);
        $n = $alle['eintraege'][array_search($notiz, array_column($alle['eintraege'], 'id'), true)];
        $this->assertSame(['zähler', 'schlüssel'], $n['schlagwoerter']);
        $this->assertSame($a['kunde'], $n['kundeId'], 'Kunde wird vom Projekt übernommen');
        $this->assertSame('Haus Meier', $n['baustelleName']);

        $this->assertSame([$notiz], array_column($this->liste(['kundeId' => $a['kunde']])['eintraege'], 'id'));
        $this->assertOk($this->api->post('save_settings', ['wissen_basis_elektrotechnik' => false])); // Grundlagen hier ausblenden
        $this->assertSame([$datei], array_column($this->liste(['q' => 'überspannungsschutz'])['eintraege'], 'id'), 'Volltext aus Datei');
        $this->assertSame([$notiz], array_column($this->liste(['q' => 'meier hausmeister'])['eintraege'], 'id'), 'Alle Wörter, auch Projektname');
        $this->assertSame([], $this->liste(['q' => 'meier norm'])['eintraege']);
        $this->assertSame(['link'], array_column($this->liste(['tag' => 'norm'])['eintraege'], 'typ'));
        $this->assertSame(2, count($this->liste(['nurAllgemein' => true])['eintraege']));

        $r = $this->api->get('module', ['module' => 'wissen', 'sub' => 'datei', 'id' => $datei]);
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('Überspannungsschutz', $r->body);
        $this->assertStringContainsString('attachment', (string) $r->header('content-disposition'));

        // Bilder inline anzeigen, mit download=1 als Anhang
        $png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $bild = (int) $this->assertOk($this->api->module('wissen', 'upload', ['dateiName' => 'foto.png', 'data' => $png]))['id'];
        $inline = $this->api->get('module', ['module' => 'wissen', 'sub' => 'datei', 'id' => $bild]);
        $this->assertSame('image/png', $inline->header('content-type'));
        $this->assertStringStartsWith('inline', (string) $inline->header('content-disposition'));
        $anhang = $this->api->module('wissen', 'datei', ['id' => $bild, 'download' => 1]);
        $this->assertStringStartsWith('attachment', (string) $anhang->header('content-disposition'));

        $this->assertOk($this->api->module('wissen', 'delete', ['id' => $datei]));
        $this->assertSame(404, $this->api->get('module', ['module' => 'wissen', 'sub' => 'datei', 'id' => $datei])->status);
    }

    public function testTeilenAlsPdfUndPerEmail(): void
    {
        $this->aufbau();
        $notiz = (int) $this->assertOk($this->api->module('wissen', 'save', [
            'typ' => 'notiz', 'titel' => 'Zählerschrank: Hinweise', 'inhalt' => "Schlüssel liegt beim Hausmeister\n<b>kein HTML</b>", 'baustelleId' => 1,
        ]))['id'];
        $datei = (int) $this->assertOk($this->api->module('wissen', 'upload', ['dateiName' => 'plan.txt', 'data' => base64_encode('Inhalt des Plans')]))['id'];
        $link = (int) $this->assertOk($this->api->module('wissen', 'save', ['typ' => 'link', 'titel' => 'Norm', 'url' => 'https://example.com/norm']))['id'];

        // Notiz als PDF (inline bzw. als Anhang), Inhalt und Zuordnung im Text
        $pdf = $this->api->get('module', ['module' => 'wissen', 'sub' => 'pdf', 'id' => $notiz]);
        $this->assertSame(200, $pdf->status, $pdf->describe());
        $this->assertSame('application/pdf', $pdf->header('content-type'));
        $this->assertStringStartsWith('%PDF', $pdf->body);
        $this->assertStringContainsString('Hinweise.pdf', (string) $pdf->header('content-disposition'));
        $text = (new \Smalot\PdfParser\Parser())->parseContent($pdf->body)->getText();
        foreach (['Zählerschrank', 'Hausmeister', '<b>kein HTML</b>', 'Haus Meier'] as $soll) {
            $this->assertStringContainsString($soll, $text);
        }
        $this->assertStringStartsWith('attachment', (string) $this->api->get('module', ['module' => 'wissen', 'sub' => 'pdf', 'id' => $notiz, 'download' => 1])->header('content-disposition'));
        $this->assertStatus(400, $this->api->get('module', ['module' => 'wissen', 'sub' => 'pdf', 'id' => $datei]));
        $basisId = $this->liste(['typ' => 'basis'])['eintraege'][0]['id'];
        $this->assertStringStartsWith('%PDF', $this->api->get('module', ['module' => 'wissen', 'sub' => 'pdf', 'id' => $basisId])->body);

        // Nicht sichtbare Einträge lassen sich weder als PDF holen noch versenden
        $privat = (int) $this->assertOk($this->api->module('wissen', 'save', ['titel' => 'Geheim', 'inhalt' => 'x', 'freigabe' => ['modus' => 'privat']]))['id'];
        $azubi = $this->createActiveUser('azubi', $this->pw);
        $this->assertStatus(404, $azubi->get('module', ['module' => 'wissen', 'sub' => 'pdf', 'id' => $privat]));

        // E-Mail: ohne SMTP abgelehnt, mit SMTP inkl. Anhang zugestellt
        $this->assertFalse($this->liste()['mailAktiv']);
        $this->assertStatus(400, $this->api->module('wissen', 'teilen_mail', ['id' => $notiz, 'an' => 'kein-mail']));
        $r = $this->api->module('wissen', 'teilen_mail', ['id' => $notiz, 'an' => 'kunde@example.com']);
        $this->assertStringContainsString('nicht eingerichtet', (string) $this->assertStatus(400, $r)['error']);

        $postfach = tempnam(sys_get_temp_dir(), 'bk-smtp-');
        $proc = proc_open([PHP_BINARY, __DIR__ . '/../fixtures/smtp/fake-smtp.php', $postfach], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($proc);
        try {
            $port = (int) trim((string) fgets($pipes[1]));
            $this->assertGreaterThan(0, $port);
            $this->assertOk($this->api->post('save_settings', [
                'smtp_host' => '127.0.0.1', 'smtp_port' => (string) $port, 'smtp_security' => 'none',
                'smtp_from_email' => 'buero@firma.de', 'smtp_from_name' => 'Firma Test',
            ]));
            $this->assertTrue($this->liste()['mailAktiv']);
            $this->assertStatus(404, $azubi->module('wissen', 'teilen_mail', ['id' => $privat, 'an' => 'x@example.com']));

            $this->assertOk($this->api->module('wissen', 'teilen_mail', ['id' => $datei, 'an' => 'kunde@example.com', 'nachricht' => 'Hallo <Kunde>']));
            $this->assertOk($this->api->module('wissen', 'teilen_mail', ['id' => $notiz, 'an' => 'kunde@example.com', 'betreff' => "Info\r\nBcc: x@evil.test"]));
            $this->assertOk($this->api->module('wissen', 'teilen_mail', ['id' => $link, 'an' => 'kunde@example.com']));
            $mails = array_values(array_filter(explode("\n--ENDE--\n", (string) file_get_contents($postfach)), fn(string $m): bool => trim($m) !== ''));
            $this->assertCount(3, $mails);
            $this->assertStringContainsString('To: kunde@example.com', $mails[0]);
            $this->assertStringContainsString('filename=plan.txt', $mails[0]);
            $this->assertStringContainsString(base64_encode('Inhalt des Plans'), $mails[0]);
            $this->assertStringContainsString('Hallo &lt;Kunde&gt;', $mails[0]);
            $this->assertStringContainsString('Content-Type: application/pdf', $mails[1]);
            $this->assertStringContainsString('Hinweise.pdf', $mails[1]);
            $this->assertStringNotContainsString("\nBcc:", $mails[1], 'Kein Header-Einschleusen über den Betreff');
            $this->assertStringContainsString('https://example.com/norm', $mails[2]);
            $this->assertStringNotContainsString('Content-Disposition: attachment', $mails[2]);
        } finally {
            proc_terminate($proc);
            proc_close($proc);
            @unlink($postfach);
        }
    }

    public function testRechteUndProjektSichtbarkeit(): void
    {
        $this->aufbau();
        $projekt = (int) $this->assertOk($this->api->module('wissen', 'save', ['titel' => 'Halle intern', 'inhalt' => 'x', 'baustelleId' => 2]))['id'];
        $allgemein = (int) $this->assertOk($this->api->module('wissen', 'save', ['titel' => 'Allgemein', 'inhalt' => 'y']))['id'];

        $this->createActiveUser('monteur', $this->pw);
        $this->assertOk($this->api->post('set_visibility', ['username' => 'monteur', 'visibleBaustellen' => [1]]));
        $m = $this->server->client();
        $this->assertOk($m->post('login', ['username' => 'monteur', 'password' => $this->pw]));

        $this->assertSame([$allgemein], array_column($this->liste([], $m)['eintraege'], 'id'));
        $this->assertStatus(404, $m->module('wissen', 'get', ['id' => $projekt]));
        $this->assertStatus(403, $m->module('wissen', 'save', ['titel' => 'Fremd', 'inhalt' => 'z', 'baustelleId' => 2]));
        $this->assertStatus(403, $m->module('wissen', 'save', ['id' => $allgemein, 'titel' => 'Geändert']));
        $this->assertStatus(403, $m->module('wissen', 'delete', ['id' => $allgemein]));
        $eigen = (int) $this->assertOk($m->module('wissen', 'save', ['titel' => 'Mein Tipp', 'inhalt' => 'z', 'baustelleId' => 1]))['id'];
        $this->assertOk($m->module('wissen', 'save', ['id' => $eigen, 'titel' => 'Mein Tipp 2']));
        $this->assertOk($this->api->module('wissen', 'delete', ['id' => $eigen])); // Admin verwaltet alle Einträge
    }

    public function testKiSucheSchlagwoerterUndWebsuche(): void
    {
        $this->aufbau();
        $this->assertStatus(400, $this->api->module('wissen', 'ki_suche', ['q' => 'fi']));
        $this->assertOk($this->api->post('save_settings', ['gemini_api_key' => 'fake-wissen']));
        $id = (int) $this->assertOk($this->api->module('wissen', 'save', ['titel' => 'Prüfung Fehlerstromschutzschalter', 'inhalt' => 'Auslösezeit messen']))['id'];
        $this->assertOk($this->api->module('wissen', 'save', ['titel' => 'Kabelkanal', 'inhalt' => 'Maße']));

        $ki = $this->assertOk($this->api->module('wissen', 'ki_suche', ['q' => 'FI']));
        $this->assertContains('rcd', $ki['begriffe']);
        $eigene = array_values(array_filter($ki['eintraege'], fn($e) => $e['typ'] !== 'basis'));
        $this->assertSame([$id], array_column($eigene, 'id'), 'Synonym findet Eintrag ohne das Suchwort');
        $this->assertContains('basis', array_column($ki['eintraege'], 'typ'), 'Grundlagen werden bei der KI-Suche mitgefunden');

        $sw = $this->assertOk($this->api->module('wissen', 'ki_schlagwoerter', ['titel' => 'FI prüfen']));
        $this->assertSame(['rcd', 'prüfung'], $sw['schlagwoerter']);
        $this->assertSame('Messtechnik', $sw['kategorie']);

        $web = $this->assertOk($this->api->module('wissen', 'web_suche', ['q' => 'RCD Typ B']));
        $this->assertStringContainsString('Gleichfehlerströme', $web['zusammenfassung']);
        $this->assertSame(['https://example.com/rcd-typ-b.pdf', 'https://example.org/fi-ratgeber'], array_column($web['treffer'], 'url'));
        $this->assertSame('pdf', $web['treffer'][0]['typ']);
    }

    public function testWebUebernahmeBlocktInterneAdressenUndSpeichertLink(): void
    {
        $this->aufbau();
        foreach (['http://127.0.0.1/x.pdf', 'http://localhost/x.pdf', 'file:///etc/passwd', 'http://10.0.0.1/a.pdf', 'https://example.com:8443/a.pdf'] as $url) {
            $this->assertStatus(400, $this->api->module('wissen', 'web_uebernehmen', ['url' => $url, 'modus' => 'dokument', 'titel' => 'x']));
        }
        $id = (int) $this->assertOk($this->api->module('wissen', 'web_uebernehmen', [
            'url' => 'https://example.com/rcd-typ-b.pdf', 'modus' => 'link', 'titel' => 'Datenblatt', 'inhalt' => 'Herstellerdatenblatt',
        ]))['id'];
        $e = $this->assertOk($this->api->module('wissen', 'get', ['id' => $id]))['eintrag'];
        $this->assertSame(['link', 'web'], [$e['typ'], $e['quelle']]);
    }

    public function testSchnellnotizenUndProjektdateienWerdenMitgesucht(): void
    {
        $this->aufbau();
        $this->assertOk($this->api->post('save_schnellnotiz', ['text' => 'Klingelanlage Code 4711', 'baustelleId' => 2, 'baustelleName' => 'Halle Nord']));
        $snId = (int) $this->assertOk($this->api->get('load_schnellnotizen'))['notes'][0]['id'];
        $tmp = sys_get_temp_dir() . '/Klingelanlage_Plan.txt';
        file_put_contents($tmp, 'Plan');
        $this->assertOk($this->api->upload('upload_file', 'file', $tmp, [], ['baustelleId' => 2, 'category' => 'Dateien']));
        unlink($tmp);

        $extern = $this->liste(['q' => 'klingelanlage', 'extern' => true])['extern'];
        $this->assertSame([$snId], array_column($extern['schnellnotizen'], 'id'));
        $this->assertSame([['Halle Nord', 'Dateien']], array_map(fn($d) => [$d['baustelleName'], $d['kategorie']], $extern['projektdateien']));

        $neu = (int) $this->assertOk($this->api->module('wissen', 'schnellnotiz_uebernehmen', ['id' => $snId]))['id'];
        $e = $this->assertOk($this->api->module('wissen', 'get', ['id' => $neu]))['eintrag'];
        $this->assertSame(['Klingelanlage Code 4711', 2, 'schnellnotiz'], [$e['titel'], $e['baustelleId'], $e['quelle']]);

        $this->createActiveUser('geselle', $this->pw);
        $g = $this->server->client();
        $this->assertOk($g->post('login', ['username' => 'geselle', 'password' => $this->pw]));
        $this->assertSame([], $this->liste(['q' => 'klingelanlage', 'extern' => true], $g)['extern']['schnellnotizen'], 'Fremde Schnellnotizen bleiben privat');
        $this->assertStatus(404, $g->module('wissen', 'schnellnotiz_uebernehmen', ['id' => $snId]));
    }

    public function testGrundlagenwissenNurBeiSucheUndJeBereichAbschaltbar(): void
    {
        $this->aufbau();
        $alle = $this->liste();
        $this->assertSame([], $alle['eintraege'], 'Grundlagen überdecken nicht das eigene Wissen');
        $this->assertGreaterThan(40, $alle['basisAnzahl']);
        $this->assertSame(['mathematik', 'physik', 'metallbau', 'elektrotechnik'], array_column($alle['basisBereiche'], 'bereich'));
        $this->assertSame([], $alle['schlagwoerter'], 'Grundlagen-Schlagwörter fluten die Wolke nicht');

        $treffer = $this->liste(['q' => 'spannungsfall'])['eintraege'];
        $this->assertNotEmpty($treffer);
        $e = $treffer[0];
        $this->assertSame('basis', $e['typ']);
        $this->assertSame('elektrotechnik', $e['bereich']);
        $this->assertFalse($e['darfBearbeiten']);
        $this->assertStringStartsWith('basis:', $e['id']);
        $this->assertSame($e['titel'], $this->assertOk($this->api->module('wissen', 'get', ['id' => $e['id']]))['eintrag']['titel']);

        $nurBasis = $this->liste(['typ' => 'basis']);
        $this->assertSame(['basis'], array_values(array_unique(array_column($nurBasis['eintraege'], 'typ'))));
        $this->assertNotEmpty($nurBasis['schlagwoerter']);
        $this->assertSame([], $this->liste(['typ' => 'basis', 'baustelleId' => 1])['eintraege']);

        // Je Benutzer ausblenden (basisAus) und global per Einstellung abschalten
        $ohneEt = array_unique(array_column($this->liste(['typ' => 'basis', 'basisAus' => ['elektrotechnik']])['eintraege'], 'bereich'));
        $this->assertNotContains('elektrotechnik', $ohneEt);
        $this->assertOk($this->api->post('save_settings', ['wissen_basis_elektrotechnik' => false, 'wissen_basis_physik' => false]));
        $r = $this->liste(['typ' => 'basis']);
        $this->assertSame(['mathematik', 'metallbau'], array_column($r['basisBereiche'], 'bereich'));
        $this->assertEqualsCanonicalizing(['mathematik', 'metallbau'], array_values(array_unique(array_column($r['eintraege'], 'bereich'))));
        $this->assertStatus(404, $this->api->module('wissen', 'get', ['id' => $e['id']]));
        $this->assertStatus(404, $this->api->module('wissen', 'delete', ['id' => $e['id']]));
    }

    public function testFreigabeFuerRollenGruppenBenutzerUndRechte(): void
    {
        $this->aufbau();
        $azubi = $this->createActiveUser('azubi', $this->pw);
        $geselle = $this->createActiveUser('geselle', $this->pw);
        $meister = $this->createActiveUser('meister', $this->pw, 'master');
        $gruppe = (int) $this->assertOk($this->api->post('save_gruppe', ['name' => 'Montage', 'mitglieder' => ['geselle']]))['id'];

        $anlegen = fn(string $titel, mixed $freigabe) => (int) $this->assertOk($this->api->module('wissen', 'save', ['titel' => $titel, 'inhalt' => 'x', 'freigabe' => $freigabe]))['id'];
        $offen = $anlegen('Offen', ['modus' => 'alle']);
        $privat = $anlegen('Privat', ['modus' => 'privat']);
        $rolle = $anlegen('Nur Master', ['modus' => 'auswahl', 'rollen' => ['master', 'admin']]);
        $grp = $anlegen('Gruppe Montage', ['modus' => 'auswahl', 'gruppen' => [$gruppe]]);
        $user = $anlegen('Für Azubi', ['modus' => 'auswahl', 'benutzer' => ['AZUBI']]);
        $recht = $anlegen('Wissens-Verwalter', ['modus' => 'auswahl', 'rechte' => ['canManageWissen', 'gibtsNicht']]);
        $leer = $anlegen('Leere Auswahl', ['modus' => 'auswahl']);
        $projektPrivat = (int) $this->assertOk($this->api->module('wissen', 'save', ['titel' => 'Projekt privat', 'inhalt' => 'x', 'baustelleId' => 1, 'freigabe' => ['modus' => 'privat']]))['id'];

        $ids = fn(ApiClient $c) => array_column($this->liste([], $c)['eintraege'], 'id');
        $this->assertEqualsCanonicalizing([$offen, $user], $ids($azubi));
        $this->assertEqualsCanonicalizing([$offen, $grp], $ids($geselle));
        $this->assertEqualsCanonicalizing([$offen, $rolle, $recht], $ids($meister), 'Master hat canManageWissen');
        $this->assertCount(8, $ids($this->api), 'Ersteller/Admin sieht alles');
        $this->assertStatus(404, $meister->module('wissen', 'get', ['id' => $projektPrivat])); // Freigabe gilt auch für Projekteinträge
        $this->assertStatus(404, $azubi->module('wissen', 'get', ['id' => $privat]));

        $e = $this->assertOk($this->api->module('wissen', 'get', ['id' => $grp]))['eintrag'];
        $this->assertSame(['Montage'], $e['freigabe']['gruppenNamen']);
        $this->assertSame(['master'], $this->assertOk($this->api->module('wissen', 'get', ['id' => $rolle]))['eintrag']['freigabe']['rollen'], 'Unbekannte Rollen verworfen');
        $this->assertSame(['canManageWissen'], $this->assertOk($this->api->module('wissen', 'get', ['id' => $recht]))['eintrag']['freigabe']['rechte']);
        $this->assertSame('privat', $this->assertOk($this->api->module('wissen', 'get', ['id' => $leer]))['eintrag']['freigabe']['modus'], 'Leere Auswahl = privat');

        // Recht nachträglich vergeben → sichtbar
        $perms = $this->assertOk($this->api->get('get_permissions'))['permissions'];
        $perms['normal']['canManageWissen'] = true;
        $this->assertOk($this->api->post('set_permissions', ['permissions' => $perms]));
        $this->assertContains($recht, $ids($azubi));

        // Bearbeiten ohne Freigabe-Feld behält die Freigabe
        $this->assertOk($this->api->module('wissen', 'save', ['id' => $privat, 'titel' => 'Privat 2']));
        $this->assertNotContains($privat, $ids($azubi));

        $opt = $this->assertOk($geselle->module('wissen', 'freigabe_optionen'));
        $this->assertSame(['master', 'normal'], $opt['rollen']);
        $this->assertSame('Montage', $opt['gruppen'][0]['name']);
        $this->assertContains('azubi', $opt['benutzer']);
        $this->assertNotContains('admin', $opt['benutzer'], 'Admins sehen ohnehin alles');
        $this->assertContains('canReadWissen', $opt['rechte']);
    }
}
