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
        $this->assertSame([$id], array_column($ki['eintraege'], 'id'), 'Synonym findet Eintrag ohne das Suchwort');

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
}
