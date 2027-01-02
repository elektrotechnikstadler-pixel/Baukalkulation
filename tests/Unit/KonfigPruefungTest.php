<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\KonfigPruefung;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class KonfigPruefungTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bk-konfig-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0750);
    }

    protected function tearDown(): void
    {
        foreach ((array) glob($this->dir . DIRECTORY_SEPARATOR . '*') as $datei) {
            unlink((string) $datei);
        }
        rmdir($this->dir);
    }

    /**
     * @param array<string,string> $env
     * @return list<string> "STUFE VARIABLE"
     */
    private function befunde(array $env, ?string $dataDir = null): array
    {
        $befunde = (new KonfigPruefung($env, $dataDir ?? $this->dir, static fn(): bool => true))->pruefen();
        return array_map(static fn(array $b): string => $b['stufe'] . ' ' . $b['variable'], $befunde);
    }

    /** @return array<string,array{0:array<string,string>,1:list<string>}> */
    public static function faelle(): array
    {
        $schluessel = base64_encode(str_repeat('k', 32));
        return [
            'leer ist gültig'               => [[], []],
            'Standardbetrieb mit Werten'    => [['BK_SECRET_KEY' => $schluessel, 'BK_LOGIN_IP_MAX' => '20', 'BK_TRUSTED_PROXIES' => '172.16.0.0/12, 10.0.0.1', 'APP_ENABLE_OCR' => 'TRUE', 'BK_UPDATE_REPO' => 'owner/repo', 'BK_HINTERGRUND_PARALLEL' => '8'], []],
            'Treiber unbekannt'             => [['BK_DB_DRIVER' => 'mysql'], ['fehler BK_DB_DRIVER']],
            'Schlüssel zu kurz'             => [['BK_SECRET_KEY' => base64_encode('kurz')], ['fehler BK_SECRET_KEY']],
            'Schlüssel kein base64'         => [['BK_SECRET_KEY' => '***'], ['fehler BK_SECRET_KEY']],
            'Systemadmin-Passwort zu kurz'  => [['BK_SYSTEMADMIN_PASSWORD' => 'kurz'], ['fehler BK_SYSTEMADMIN_PASSWORD']],
            'Metrik-Token zu kurz'          => [['BK_METRICS_TOKEN' => 'abc'], ['warnung BK_METRICS_TOKEN']],
            'Zahl ungültig'                 => [['BK_LOGIN_IP_MAX' => 'zehn'], ['warnung BK_LOGIN_IP_MAX']],
            'Zahl unter Minimum'            => [['BK_LOGIN_KONTO_MAX' => '0'], ['warnung BK_LOGIN_KONTO_MAX']],
            'Zahl über Maximum'             => [['BK_HINTERGRUND_PARALLEL' => '9'], ['warnung BK_HINTERGRUND_PARALLEL']],
            'Kontingent 0 erlaubt'          => [['BK_UPLOAD_KONTINGENT_MB' => '0'], []],
            'CSRF melden warnt'             => [['BK_CSRF_PRUEFUNG' => 'melden'], ['warnung BK_CSRF_PRUEFUNG']],
            'CSRF unbekannt'                => [['BK_CSRF_PRUEFUNG' => 'aus'], ['warnung BK_CSRF_PRUEFUNG']],
            'Bool ungültig'                 => [['APP_ENABLE_WHATSAPP' => 'ja'], ['warnung APP_ENABLE_WHATSAPP']],
            'Proxy-Liste ungültig'          => [['BK_TRUSTED_PROXIES' => '10.0.0.0/33'], ['warnung BK_TRUSTED_PROXIES']],
            'Repo ungültig'                 => [['BK_UPDATE_REPO' => 'kein repo'], ['warnung BK_UPDATE_REPO']],
            'Programm fehlt'                => [['BK_RCLONE_BIN' => '/gibt/es/nicht'], ['warnung BK_RCLONE_BIN']],
            'Testvariable im Betrieb'       => [['BK_GEMINI_FAKE_DIR' => '/tmp'], ['warnung BK_GEMINI_FAKE_DIR']],
            'pgsql ohne Passwort'           => [['BK_DB_DRIVER' => 'pgsql', 'BK_DB_HOST' => 'db', 'BK_DB_NAME' => 'bk', 'BK_DB_USER' => 'bk'], ['warnung BK_DB_PASSWORD_FILE']],
            'pgsql ohne Host/Name/Benutzer' => [['BK_DB_DRIVER' => 'pgsql', 'BK_DB_PASSWORD' => 'x'], ['warnung BK_DB_HOST', 'warnung BK_DB_NAME', 'warnung BK_DB_USER']],
            'pgsql Passwortdatei fehlt'     => [['BK_DB_DRIVER' => 'pgsql', 'BK_DB_HOST' => 'db', 'BK_DB_NAME' => 'bk', 'BK_DB_USER' => 'bk', 'BK_DB_PASSWORD_FILE' => '/gibt/es/nicht'], ['fehler BK_DB_PASSWORD_FILE']],
        ];
    }

    /**
     * @param array<string,string> $env
     * @param list<string>         $erwartet
     */
    #[DataProvider('faelle')]
    public function testBefunde(array $env, array $erwartet): void
    {
        $this->assertSame($erwartet, $this->befunde($env));
    }

    public function testFehlerBeendetDenStartUndWarnungNicht(): void
    {
        $this->assertTrue(KonfigPruefung::hatFehler([['variable' => 'X', 'stufe' => 'fehler', 'meldung' => '']]));
        $this->assertFalse(KonfigPruefung::hatFehler([['variable' => 'X', 'stufe' => 'warnung', 'meldung' => '']]));
    }

    public function testMeldungenEnthaltenKeineWerte(): void
    {
        $env = [
            'BK_SYSTEMADMIN_PASSWORD' => 'geheim-kurz',
            'BK_METRICS_TOKEN'        => 'token-kurz-123',
            'BK_SECRET_KEY'           => 'schluessel-falsch',
            'BK_BACKUP_PASSWORD'      => 'backup-kurz',
            'BK_DB_DRIVER'            => 'pgsql',
            'BK_DB_PASSWORD'          => 'db-pass-wert',
            'BK_DB_PASSWORD_FILE'     => '/pfad/zur/geheimen/datei',
        ];
        $text = (string) json_encode((new KonfigPruefung($env, $this->dir, static fn(): bool => true))->pruefen(), JSON_UNESCAPED_UNICODE);
        foreach ($env as $name => $wert) {
            if ($name !== 'BK_DB_DRIVER') {
                $this->assertStringNotContainsString($wert, $text, $name);
            }
        }
    }

    public function testPasswortdateiFuerAlleLesbarWarnt(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Unix-Rechte');
        }
        $datei = $this->dir . DIRECTORY_SEPARATOR . 'pw.txt';
        file_put_contents($datei, 'x');
        chmod($datei, 0644);
        $env = ['BK_DB_DRIVER' => 'pgsql', 'BK_DB_HOST' => 'db', 'BK_DB_NAME' => 'bk', 'BK_DB_USER' => 'bk', 'BK_DB_PASSWORD_FILE' => $datei];
        $this->assertSame(['warnung BK_DB_PASSWORD_FILE'], $this->befunde($env));
        chmod($datei, 0600);
        $this->assertSame([], $this->befunde($env));

        file_put_contents($this->dir . DIRECTORY_SEPARATOR . 'secret.key', 'x');
        chmod($this->dir . DIRECTORY_SEPARATOR . 'secret.key', 0644);
        $this->assertSame(['warnung BK_SECRET_KEY'], $this->befunde([]));
    }

    public function testDatenverzeichnisNichtAnlegbarIstFehler(): void
    {
        $this->assertSame(['fehler BK_DATA_DIR'], $this->befunde([], $this->dir . '/fehlt/auch/data'));
        $this->assertSame([], $this->befunde([], $this->dir . '/neu'), 'anlegbar im vorhandenen Elternverzeichnis');
    }

    public function testFehlendeErweiterungIstFehler(): void
    {
        $ohnePgsql = static fn(string $ext): bool => $ext !== 'pdo_pgsql';
        $befunde = (new KonfigPruefung(['BK_DB_DRIVER' => 'pgsql', 'BK_DB_PASSWORD' => 'x', 'BK_DB_HOST' => 'h', 'BK_DB_NAME' => 'n', 'BK_DB_USER' => 'u'], $this->dir, $ohnePgsql))->pruefen();
        $this->assertSame([['variable' => 'BK_DB_DRIVER', 'stufe' => 'fehler', 'meldung' => 'PHP-Erweiterung pdo_pgsql fehlt.']], $befunde);
    }

    /** Wächter: jede im Code gelesene Variable ist registriert und dokumentiert; Compose-Variablen ebenfalls dokumentiert. */
    public function testAlleVariablenSindRegistriertUndDokumentiert(): void
    {
        $root = dirname(__DIR__, 2);
        $dateien = array_merge(
            self::phpDateien($root . '/src'),
            self::phpDateien($root . '/modules'),
            (array) glob($root . '/public/*.php'),
            (array) glob($root . '/cron_*.php'),
            [$root . '/migrate.php', $root . '/bin/console'],
        );
        $gelesen = [];
        foreach ($dateien as $datei) {
            preg_match_all("/getenv\\(\\s*'((?:BK|APP)_[A-Z0-9_]+)'/", (string) file_get_contents((string) $datei), $treffer);
            $gelesen = array_merge($gelesen, $treffer[1]);
        }
        $gelesen = array_values(array_unique($gelesen));
        sort($gelesen);
        $this->assertNotEmpty($gelesen);
        $this->assertSame([], array_values(array_diff($gelesen, array_keys(KonfigPruefung::VARIABLEN))), 'in KonfigPruefung::VARIABLEN ergänzen');

        $compose = '';
        foreach ((array) glob($root . '/docker-compose*.yml') as $datei) {
            $compose .= (string) file_get_contents((string) $datei);
        }
        preg_match_all('/\$\{([A-Z][A-Z0-9_]+)/', $compose, $composeTreffer);
        preg_match_all('/^#?\s*([A-Z][A-Z0-9_]+)=/m', (string) file_get_contents($root . '/.env.example'), $envTreffer);

        $doku = (string) file_get_contents($root . '/docs/konfiguration.md');
        $fehlend = [];
        foreach (array_unique([...array_keys(KonfigPruefung::VARIABLEN), ...$composeTreffer[1], ...$envTreffer[1]]) as $name) {
            if (!str_contains($doku, '`' . $name . '`')) {
                $fehlend[] = $name;
            }
        }
        $this->assertSame([], $fehlend, 'in docs/konfiguration.md ergänzen');
    }

    /** @return list<string> */
    private static function phpDateien(string $dir): array
    {
        $liste = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $datei) {
            if ($datei instanceof \SplFileInfo && $datei->getExtension() === 'php') {
                $liste[] = $datei->getPathname();
            }
        }
        return $liste;
    }
}
