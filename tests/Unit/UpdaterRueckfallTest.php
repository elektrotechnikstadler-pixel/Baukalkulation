<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * AP-18: Update-Ablauf des Sidecars (updater/updater.sh) mit einem gestubbten `docker`.
 * Nachweis: Erfolg nur nach Gesundheit + Version, Rückfall auf das vorherige Image bei
 * ungesunder neuer Version, Kennzeichnung "manuell" bei Schemawechsel, Verlauf je Lauf.
 * AP-24: Das Image kommt nur per Digest aus release-manifest.json der Release (erzeugt mit
 * scripts/release-manifest.sh wie in der Release-Pipeline); ohne passendes Manifest kein Update.
 */
final class UpdaterRueckfallTest extends TestCase
{
    private const DOCKER_STUB = <<<'SH'
        #!/bin/sh
        # compose() ruft docker mit bereinigter Umgebung (env -i) auf – Stub-Verzeichnis aus dem eigenen Pfad
        STUB=$(cd "$(dirname "$0")/.." && pwd)
        echo "docker $*" >>"$STUB/aufrufe.log"
        tag=$(sed -n 's/^APP_IMAGE_TAG=//p' "$STUB/compose/.env" | tail -n 1)
        sz=$(cat "$STUB/szenario")
        neu=0
        [ "$tag" = 1.1.0 ] && neu=1
        case $1 in
            inspect)
                case $3 in
                    *RestartCount*)
                        if [ "$neu" = 1 ] && [ "$sz" = schema ]; then echo "exited 0"; exit 0; fi
                        if [ "$neu" = 0 ] && [ "$sz" = schema ]; then
                            n=$(cat "$STUB/neustarts" 2>/dev/null || echo 0)
                            echo $((n + 2)) >"$STUB/neustarts"
                            echo "restarting $n"
                            exit 0
                        fi
                        echo "running 0" ;;
                    *Health*)
                        if [ "$neu" = 1 ] && [ "$sz" = erfolg ]; then echo healthy
                        elif [ "$neu" = 1 ]; then echo unhealthy
                        elif [ "$sz" = schema ]; then echo starting
                        else echo healthy; fi ;;
                    *.Image*) echo sha256:alt ;;
                    *) echo "" ;;
                esac ;;
            image)
                [ "$2" = inspect ] || exit 1
                case $3 in -f) echo sha256:neu ;; esac ;;
            exec)
                case "$*" in
                    *VERSION*) if [ "$neu" = 1 ]; then echo 1.1.0; else echo 1.0.0; fi ;;
                    *backup:create*) echo "Sicherung angelegt: 2027-01-02_12-00_pre-update-1-0-0-auf-1-1-0 (Schema 20270101000000)" ;;
                esac ;;
            logs)
                if [ "$neu" = 0 ] && [ "$sz" = schema ]; then
                    echo "Datenbank-Schema 20270201000000 ist neuer als der Code (20270101000000). Abbruch."
                fi ;;
            compose)
                case "$*" in
                    *config*) printf '{"services":{"app":{"image":"ghcr.io/o/r:%s","volumes":[{"target":"/var/www/html/data","source":"/host/data"}]}}}\n' "$tag" ;;
                esac ;;
        esac
        exit 0
        SH;

    /** GitHub-API und Release-Download: Antworten aus Dateien des Testverzeichnisses, fehlt die Datei → HTTP-Fehler. */
    private const CURL_STUB = <<<'SH'
        #!/bin/sh
        STUB=$(cd "$(dirname "$0")/.." && pwd)
        for a in "$@"; do url=$a; done
        echo "curl $url" >>"$STUB/aufrufe.log"
        case $url in
            https://api.github.com/repos/o/r/releases/tags/*) datei=$STUB/release.json ;;
            https://github.com/*/release-manifest.json) datei=$STUB/manifest.json ;;
            *) exit 22 ;;
        esac
        [ -f "$datei" ] || exit 22
        cat "$datei"
        SH;

    private const DIGEST_STANDARD = 'sha256:' . '1111111111111111111111111111111111111111111111111111111111111111';
    private const DIGEST_NOOCR = 'sha256:' . '2222222222222222222222222222222222222222222222222222222222222222';

    private string $dir = '';

    protected function setUp(): void
    {
        if (DIRECTORY_SEPARATOR === '\\' || !is_executable('/bin/sh') || trim((string) shell_exec('command -v jq')) === '' || trim((string) shell_exec('command -v timeout')) === '') {
            $this->markTestSkipped('Updater-Test braucht /bin/sh, jq und timeout (Linux).');
        }
        $this->dir = sys_get_temp_dir() . '/bk_updater_' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/bin', 0755, true);
        mkdir($this->dir . '/compose');
        mkdir($this->dir . '/update');
        file_put_contents($this->dir . '/bin/docker', self::DOCKER_STUB);
        chmod($this->dir . '/bin/docker', 0755);
        file_put_contents($this->dir . '/bin/curl', self::CURL_STUB);
        chmod($this->dir . '/bin/curl', 0755);
        file_put_contents($this->dir . '/compose/.env', "BK_UPDATE_REPO=o/r\nAPP_IMAGE_TAG=1.0.0\n");
        $this->releaseMitManifest('1.1.0', 'ghcr.io/o/r');
    }

    /** Release v1.1.0 mit Manifest-Asset; Manifest wie in der Release-Pipeline erzeugt. */
    private function releaseMitManifest(string $version, string $image): void
    {
        file_put_contents($this->dir . '/release.json', json_encode(['tag_name' => 'v1.1.0', 'assets' => [
            ['name' => 'sbom-abhaengigkeiten.cdx.json', 'browser_download_url' => 'https://github.com/O/R/releases/download/v1.1.0/sbom-abhaengigkeiten.cdx.json'],
            ['name' => 'release-manifest.json', 'browser_download_url' => 'https://github.com/O/R/releases/download/v1.1.0/release-manifest.json'],
        ]]));
        $skript = dirname(__DIR__, 2) . '/scripts/release-manifest.sh';
        $befehl = ['/bin/sh', $skript, $version, str_repeat('a', 40), $image, self::DIGEST_STANDARD, self::DIGEST_NOOCR];
        $proc = proc_open($befehl, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        $this->assertIsResource($proc);
        $manifest = (string) stream_get_contents($pipes[1]);
        $fehler = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($proc), $fehler);
        file_put_contents($this->dir . '/manifest.json', $manifest);
    }

    protected function tearDown(): void
    {
        if ($this->dir !== '' && is_dir($this->dir)) {
            if (getenv('BK_TEST_BEHALTEN') !== '1') {
                exec('rm -rf ' . escapeshellarg($this->dir));
            }
        }
    }

    public function testErfolgNachGesundheitUndVersionMitVerlauf(): void
    {
        [$status, $verlauf] = $this->lauf('erfolg');

        $this->assertSame(['fertig', 'erfolg'], [$status['phase'], $status['ergebnis']]);
        $this->assertStringContainsString('APP_IMAGE_TAG=1.1.0', (string) file_get_contents($this->dir . '/compose/.env'));
        $this->assertCount(1, $verlauf);
        $this->assertSame([
            'phase' => 'fertig', 'ergebnis' => 'erfolg', 'version_alt' => '1.0.0', 'version_ziel' => '1.1.0',
            'image_alt' => 'ghcr.io/o/r:1.0.0', 'image_neu' => 'ghcr.io/o/r:1.1.0',
            'image_id_alt' => 'sha256:alt', 'image_id_neu' => 'sha256:neu', 'image_digest' => self::DIGEST_STANDARD,
            'sicherung' => '2027-01-02_12-00_pre-update-1-0-0-auf-1-1-0', 'schema_vorher' => '20270101000000',
        ], array_intersect_key($verlauf[0], array_flip([
            'phase', 'ergebnis', 'version_alt', 'version_ziel', 'image_alt', 'image_neu',
            'image_id_alt', 'image_id_neu', 'image_digest', 'sicherung', 'schema_vorher',
        ])));
        $aufrufe = (string) file_get_contents($this->dir . '/aufrufe.log');
        $this->assertStringContainsString('backup:create --name pre-update-1-0-0-auf-1-1-0', $aufrufe);
        // AP-24: nie per Tag ziehen, sondern genau das Digest aus dem Manifest
        $this->assertStringContainsString('docker pull ghcr.io/o/r@' . self::DIGEST_STANDARD, $aufrufe);
        $this->assertStringContainsString('docker tag ghcr.io/o/r@' . self::DIGEST_STANDARD . ' ghcr.io/o/r:1.1.0', $aufrufe);
        $this->assertStringNotContainsString('docker pull ghcr.io/o/r:1.1.0', $aufrufe);
    }

    public function testVarianteOhneOcrZiehtIhrEigenesDigest(): void
    {
        file_put_contents($this->dir . '/compose/.env', "BK_UPDATE_REPO=o/r\nAPP_IMAGE_TAG=1.0.0\nAPP_IMAGE_VARIANT=-noocr\n");
        file_put_contents($this->dir . '/bin/docker', str_replace('"ghcr.io/o/r:%s"', '"ghcr.io/o/r:%s-noocr"', self::DOCKER_STUB));

        [$status] = $this->lauf('erfolg');

        $this->assertSame('erfolg', $status['ergebnis'], (string) file_get_contents($this->dir . '/update/update.log'));
        $this->assertStringContainsString('docker tag ghcr.io/o/r@' . self::DIGEST_NOOCR . ' ghcr.io/o/r:1.1.0-noocr', (string) file_get_contents($this->dir . '/aufrufe.log'));
    }

    /** @return array<string, array{0: string}> */
    public static function unbekannteImages(): array
    {
        return [
            'Release ohne Manifest'   => ['ohne'],
            'Manifest anderer Version' => ['version'],
            'Manifest anderes Image'  => ['image'],
            'Manifest unlesbar'       => ['kaputt'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('unbekannteImages')]
    public function testUnbekanntesImageWirdNichtAutomatischInstalliert(string $fall): void
    {
        match ($fall) {
            'ohne'    => file_put_contents($this->dir . '/release.json', json_encode(['tag_name' => 'v1.1.0', 'assets' => []])),
            'version' => $this->releaseMitManifest('1.0.9', 'ghcr.io/o/r'),
            'image'   => $this->releaseMitManifest('1.1.0', 'ghcr.io/fremd/r'),
            'kaputt'  => file_put_contents($this->dir . '/manifest.json', '{"schema":1,"version":"1.1.0","image":"ghcr.io/o/r","images":{"standard":{"digest":"latest"}}}'),
            default   => self::fail('unbekannter Fall ' . $fall),
        };

        [$status, $verlauf] = $this->lauf('erfolg');

        $this->assertSame(['fehlgeschlagen', 'fehler'], [$status['phase'], $status['ergebnis']]);
        $this->assertStringContainsString('release-manifest.json', $status['meldung']);
        $aufrufe = (string) file_get_contents($this->dir . '/aufrufe.log');
        $this->assertStringNotContainsString('docker pull', $aufrufe);
        $this->assertStringNotContainsString('backup:create', $aufrufe);
        $this->assertStringContainsString('APP_IMAGE_TAG=1.0.0', (string) file_get_contents($this->dir . '/compose/.env'));
        $this->assertSame('fehler', $verlauf[0]['ergebnis']);
    }

    public function testManifestSkriptLehntUngueltigeDigestsAb(): void
    {
        $skript = dirname(__DIR__, 2) . '/scripts/release-manifest.sh';
        exec('/bin/sh ' . escapeshellarg($skript) . ' 1.1.0 ' . str_repeat('a', 40) . ' ghcr.io/o/r sha256:kurz ' . self::DIGEST_NOOCR . ' 2>&1', $aus, $code);
        $this->assertSame(2, $code, implode("\n", $aus));
        exec('/bin/sh ' . escapeshellarg($skript) . ' 1.1.0 ' . str_repeat('a', 40) . ' ghcr.io/O/R ' . self::DIGEST_STANDARD . ' ' . self::DIGEST_NOOCR . ' 2>&1', $aus2, $code2);
        $this->assertSame(2, $code2, 'Image mit Großbuchstaben (Docker-Namen sind klein)');
    }

    public function testUngesundeNeueVersionFaelltAufVorherigesImageZurueck(): void
    {
        [$status, $verlauf] = $this->lauf('ungesund');

        $this->assertSame(['rueckfall', 'rueckfall'], [$status['phase'], $status['ergebnis']]);
        $this->assertStringContainsString('APP_IMAGE_TAG=1.0.0', (string) file_get_contents($this->dir . '/compose/.env'));
        $this->assertSame('rueckfall', $verlauf[0]['ergebnis']);
        $this->assertFileDoesNotExist($this->dir . '/update/maintenance');
    }

    public function testSchemawechselWirdAlsManuelleWiederherstellungGekennzeichnet(): void
    {
        $start = microtime(true);
        [$status, $verlauf] = $this->lauf('schema', 60);

        $this->assertSame(['manuell', 'manuell'], [$status['phase'], $status['ergebnis']]);
        $this->assertStringContainsString('Datenbankschema', $status['meldung']);
        $this->assertStringContainsString('2027-01-02_12-00_pre-update-1-0-0-auf-1-1-0', $status['meldung']);
        $this->assertSame('manuell', $verlauf[0]['ergebnis']);
        $this->assertLessThan(45, microtime(true) - $start, 'Neustartschleife muss vor dem Gesundheitslimit erkannt werden');
    }

    public function testVerlaufBehaeltNurDieLetztenLaeufe(): void
    {
        $zeilen = '';
        for ($i = 0; $i < 60; $i++) {
            $zeilen .= json_encode(['ts' => $i, 'ergebnis' => 'erfolg']) . "\n";
        }
        file_put_contents($this->dir . '/update/verlauf.jsonl', $zeilen);

        [, $verlauf] = $this->lauf('erfolg');

        $this->assertCount(50, $verlauf);
        $this->assertSame(11, $verlauf[0]['ts']);
        $this->assertSame('1.1.0', end($verlauf)['version_ziel']);
    }

    /** @return array{0: array<string, mixed>, 1: list<array<string, mixed>>} */
    private function lauf(string $szenario, int $gesundheitLimit = 1): array
    {
        file_put_contents($this->dir . '/szenario', $szenario);
        $updater = dirname(__DIR__, 2) . '/updater/updater.sh';
        $d = $this->dir;
        $treiber = <<<SH
            set -eu
            . '{$updater}'
            # Der Sidecar läuft als root; im Test (CI ohne root) gelten die Dateien des Testbenutzers als eigene.
            eigene_datei() { kein_link "\$1"; }
            DIR='{$d}/update'; LOGF=\$DIR/update.log; VERLAUF=\$DIR/verlauf.jsonl
            ENV_FILE='{$d}/compose/.env'; REPO=o/r; APP=app; T_HEALTH={$gesundheitLimit}
            pruefe_projekt() { PROJECT=bk; WD='{$d}/compose'; CFG_FILES='{$d}/compose/docker-compose.yml'; APP_DATA=/host/data; }
            release_versions() { printf '1.1.0\\n1.0.0\\n'; }
            REQ_ID=0123456789abcdef; V_ZIEL=1.1.0
            ablauf
            SH;
        file_put_contents($this->dir . '/treiber.sh', $treiber);

        $env = ['PATH' => $this->dir . '/bin:' . getenv('PATH'), 'HOME' => $this->dir];
        $proc = proc_open(['/bin/sh', $this->dir . '/treiber.sh'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->dir, $env);
        $this->assertIsResource($proc);
        $aus = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $this->assertSame(0, proc_close($proc), $aus);

        $status = json_decode((string) file_get_contents($this->dir . '/update/status.json'), true);
        $this->assertIsArray($status, $aus);
        $verlauf = [];
        foreach (file($this->dir . '/update/verlauf.jsonl', FILE_IGNORE_NEW_LINES) ?: [] as $zeile) {
            $verlauf[] = json_decode($zeile, true);
        }
        return [$status, $verlauf];
    }
}
