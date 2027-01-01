<?php

declare(strict_types=1);

namespace Tests\Api;

use PHPUnit\Framework\Attributes\DataProvider;

/** AP-04: alle Upload-Endpunkte nutzen die zentrale Prüfung. */
final class UploadPruefungTest extends ApiTestCase
{
    private const MONTEUR_PASS = 'Monteur-Pass-1';
    private const PNG_1X1 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

    /** @var list<string> */
    private array $tmp = [];

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            if (is_file($f)) {
                unlink($f);
            }
        }
    }

    private function datei(string $name, string $inhalt): string
    {
        $dir = sys_get_temp_dir() . '/bk_ap04_' . bin2hex(random_bytes(4));
        mkdir($dir);
        $pfad = $dir . '/' . $name;
        file_put_contents($pfad, $inhalt);
        $this->tmp[] = $pfad;
        return $pfad;
    }

    private function aufbau(): void
    {
        $this->setupAdmin();
        $this->saveBaustellen([['id' => 1, 'name' => 'Halle Nord']]);
    }

    /** @return array<string, array{string, string}> */
    public static function abgelehnteDateien(): array
    {
        $png = (string) base64_decode(self::PNG_1X1, true);
        return [
            'PHP-Skript'                  => ['shell.php', '<?php echo 1;'],
            'PHP als Zwischenendung'      => ['bild.php.jpg', $png],
            'PDF-Endung mit Textinhalt'   => ['rechnung.pdf', 'kein pdf'],
            'JPG-Endung mit PHP-Inhalt'   => ['foto.jpg', "<?php system(\$_GET['c']); ?>"],
            'htaccess'                    => ['.htaccess', 'AddHandler php-script .jpg'],
            'ohne Endung'                 => ['README', 'Text'],
        ];
    }

    #[DataProvider('abgelehnteDateien')]
    public function testUploadFileWeistGefaehrlicheOderFalscheDateienAb(string $name, string $inhalt): void
    {
        $this->aufbau();
        $r = $this->api->upload('upload_file', 'file', $this->datei($name, $inhalt), [], ['baustelleId' => 1, 'category' => 'Dateien']);
        $this->assertStatus(400, $r);
        $this->assertNotEmpty($r->json()['error'] ?? '');
        $this->assertSame([], glob($this->server->dataDir . '/uploads/*/Dateien/*') ?: []);
    }

    public function testUploadFileNimmtPassendeDateiAnUndEntferntPfadanteile(): void
    {
        $this->aufbau();
        $pfad = $this->datei('plan.png', (string) base64_decode(self::PNG_1X1, true));
        $j = $this->assertOk($this->api->upload('upload_file', 'file', $pfad, [], ['baustelleId' => 1, 'category' => 'Dateien']));
        $this->assertMatchesRegularExpression('/^\d{4}-\d\d-\d\d_\d{6}_plan\.png$/', $j['fileName']);

        $r = $this->api->get('download_file', ['baustelleId' => 1, 'category' => 'Dateien', 'fileName' => '../../../VERSION']);
        $this->assertSame(404, $r->status);
    }

    public function testSaveGeneratedFilePrueftInhaltUndName(): void
    {
        $this->aufbau();
        $basis = ['baustelleId' => 1, 'category' => 'Dateien'];
        $this->assertStatus(400, $this->api->post('save_generated_file', $basis + ['fileName' => 'x.pdf', 'fileData' => base64_encode('<html>kein PDF</html>')]));
        $this->assertStatus(400, $this->api->post('save_generated_file', $basis + ['fileName' => 'x.php', 'fileData' => base64_encode('<?php')]));
        $this->assertStatus(400, $this->api->post('save_generated_file', $basis + ['fileName' => 'x.pdf', 'fileData' => '%%%kein-base64%%%']));

        $j = $this->assertOk($this->api->post('save_generated_file', $basis + ['fileName' => '..\\..\\Angebot 1.pdf', 'fileData' => base64_encode("%PDF-1.4\n%%EOF\n")]));
        $this->assertSame('Angebot_1.pdf', $j['fileName']);
    }

    public function testLogoUploadPrueftInhalt(): void
    {
        $this->setupAdmin();
        $this->assertStatus(400, $this->api->upload('upload_logo', 'logo', $this->datei('logo.png', '<svg onload="alert(1)"/>')));
        $this->assertOk($this->api->upload('upload_logo', 'logo', $this->datei('logo.png', (string) base64_decode(self::PNG_1X1, true))));
    }

    public function testArchivZipMitFalschemInhaltWirdAbgelehnt(): void
    {
        $this->setupAdmin();
        $this->assertStatus(400, $this->api->upload('upload_archive_all', 'archive', $this->datei('archiv.zip', 'kein zip')));
    }

    public function testDownloadNurFuerSichtbareProjekte(): void
    {
        $this->setupAdmin();
        $this->saveBaustellen([['id' => 1, 'name' => 'Halle Nord'], ['id' => 2, 'name' => 'Haus Süd']]);
        $pfad = $this->datei('plan.png', (string) base64_decode(self::PNG_1X1, true));
        $name = $this->assertOk($this->api->upload('upload_file', 'file', $pfad, [], ['baustelleId' => 1, 'category' => 'Dateien']))['fileName'];
        $query = ['baustelleId' => 1, 'category' => 'Dateien', 'fileName' => $name];
        $r = $this->api->get('download_file', $query);
        $this->assertSame(200, $r->status);
        $this->assertStringStartsWith("\x89PNG", $r->body);

        $this->createActiveUser('monteur', self::MONTEUR_PASS);
        $this->assertOk($this->api->post('set_visibility', ['username' => 'monteur', 'visibleBaustellen' => [2]]));
        $monteur = $this->server->client();
        $this->assertOk($monteur->post('login', ['username' => 'monteur', 'password' => self::MONTEUR_PASS]));
        $this->assertSame(403, $monteur->get('download_file', $query)->status);
        $this->assertSame(401, $this->server->client()->get('download_file', $query)->status);
    }
}
