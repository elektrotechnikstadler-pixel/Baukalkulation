<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Startet api.php im PHP-Built-in-Server mit eigenem Datenverzeichnis (BK_DATA_DIR).
 * Ein Server pro PHPUnit-Prozess; resetData() sorgt für Isolation zwischen Tests.
 *
 * PostgreSQL: BK_DB_DRIVER=pgsql und BK_DB_* setzen (werden an Server/CLI vererbt).
 * BK_TEST_PHP_ARGS (z. B. "-d extension=pdo_pgsql") wird jedem Kindprozess übergeben.
 */
final class TestServer
{
    private static ?self $instance = null;

    /** @var resource */
    private $process;
    public readonly string $baseUrl;
    public readonly string $appRoot;
    public readonly string $dataDir;
    public readonly string $driver;
    private readonly string $workDir;
    private readonly string $errorLog;

    /** AP-16: schaltet Erfassung und Export der Betriebsmetriken in den Testprozessen ein. */
    public const METRIK_TOKEN = 'test-metriken-token-0123456789abcdef';

    public static function instance(): self
    {
        return self::$instance ??= new self();
    }

    private function __construct()
    {
        $this->appRoot  = dirname(__DIR__, 2);
        $this->driver   = (string) (getenv('BK_DB_DRIVER') ?: 'sqlite');
        $this->workDir  = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bk-test-' . bin2hex(random_bytes(4));
        $this->dataDir  = $this->workDir . DIRECTORY_SEPARATOR . 'data';
        $this->errorLog = $this->workDir . DIRECTORY_SEPARATOR . 'php_errors.log';
        $sessionDir     = $this->workDir . DIRECTORY_SEPARATOR . 'sessions';
        mkdir($this->dataDir, 0777, true);
        mkdir($sessionDir, 0777, true);

        $port = self::freePort();
        $this->baseUrl = "http://127.0.0.1:{$port}";

        $env = getenv();
        $env['BK_DATA_DIR'] = $this->dataDir;
        // Update-Prüfung in Tests nie gegen GitHub (AP-20261001-update, AK 9).
        unset($env['BK_UPDATE_REPO']);
        // Lexware Office in Tests nie gegen die echte API (AP-20261126-lexoffice-schnittstelle, E-037).
        $env['BK_LEXOFFICE_FAKE_DIR'] = $this->appRoot . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'lexoffice' . DIRECTORY_SEPARATOR . 'fake';
        // Gemini-Modellabruf in Tests nie gegen Google (AP-20261119-sammel-aenderungen B6, E-034/E-037).
        $env['BK_GEMINI_FAKE_DIR'] = $this->appRoot . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'gemini' . DIRECTORY_SEPARATOR . 'fake';
        // Hintergrundaufträge (AP-06): Tests stoßen den Arbeiter selbst an (runCli hintergrund:abarbeiten) – deterministisch,
        // kein entkoppelter Prozess, der nach dem Test weiter in die DB schreibt. Testaufträge an, kein Wiederholungsabstand.
        $env['BK_HINTERGRUND_SOFORT'] = '0';
        $env['BK_HINTERGRUND_TESTAUFGABEN'] = '1';
        $env['BK_HINTERGRUND_WARTEZEIT_SEK'] = '0';
        $env['BK_METRICS_TOKEN'] = self::METRIK_TOKEN;

        $cmd = [
            ...self::phpCommand(),
            '-d', 'session.save_path=' . $sessionDir,
            '-d', 'display_errors=0',
            '-d', 'log_errors=1',
            '-d', 'error_log=' . $this->errorLog,
            '-d', 'upload_max_filesize=50M',
            '-d', 'post_max_size=50M',
            '-S', "127.0.0.1:{$port}",
            '-t', $this->appRoot . DIRECTORY_SEPARATOR . 'public',
        ];
        $serverLog = $this->workDir . DIRECTORY_SEPARATOR . 'server.log';
        $process = proc_open(
            $cmd,
            [0 => ['pipe', 'r'], 1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']],
            $pipes,
            $this->appRoot,
            $env,
        );
        if (!is_resource($process)) {
            throw new \RuntimeException('PHP-Built-in-Server konnte nicht gestartet werden.');
        }
        $this->process = $process;
        register_shutdown_function([$this, 'stop']);
        $this->waitUntilReachable($port);
        $this->resetDatabase();
    }

    public function isPgsql(): bool
    {
        return $this->driver === 'pgsql';
    }

    /** Verbindung zur Test-Datenbank der App (SQLite-Datei bzw. PostgreSQL), ohne Migration. */
    public function db(): \PDO
    {
        return $this->isPgsql()
            ? \App\Database\ConnectionConfig::openPgsql()
            : \App\Database\ConnectionConfig::openSqlite($this->dataPath('database.sqlite'));
    }

    /** @return list<string> */
    private static function phpCommand(): array
    {
        $extra = trim((string) getenv('BK_TEST_PHP_ARGS'));
        return array_merge([PHP_BINARY], $extra === '' ? [] : (preg_split('/\s+/', $extra) ?: []));
    }

    /** PostgreSQL: Schema leeren (SQLite: nichts zu tun, resetData() löscht die Datei). */
    public function resetDatabase(): void
    {
        if (!$this->isPgsql()) {
            return;
        }
        $pdo = \App\Database\ConnectionConfig::openPgsql();
        $pdo->exec('DROP SCHEMA IF EXISTS public CASCADE');
        $pdo->exec('CREATE SCHEMA public');
    }

    public function client(): ApiClient
    {
        return new ApiClient($this->baseUrl);
    }

    /** Leert das Datenverzeichnis; der nächste Request legt eine frische DB an. */
    public function resetData(): void
    {
        // Windows: Der Built-in-Server kann die SQLite-Datei nach großen Antworten (z. B. PDF)
        // noch einige Millisekunden geöffnet halten – kurz wiederholen statt Altdaten zu behalten.
        $bis = microtime(true) + 2.0;
        self::removeDir($this->dataDir);
        while (is_dir($this->dataDir) && microtime(true) < $bis) {
            usleep(20000);
            self::removeDir($this->dataDir);
        }
        mkdir($this->dataDir, 0777, true);
        @file_put_contents($this->errorLog, '');
        $this->resetDatabase();
    }

    public function dataPath(string $relative = ''): string
    {
        return $this->dataDir . DIRECTORY_SEPARATOR . $relative;
    }

    public function errorLogTail(int $lines = 20): string
    {
        if (!is_file($this->errorLog)) {
            return '';
        }
        $all = file($this->errorLog, FILE_IGNORE_NEW_LINES) ?: [];
        return $all ? "\n--- PHP-Fehlerlog ---\n" . implode("\n", array_slice($all, -$lines)) : '';
    }

    /**
     * Führt ein CLI-Skript der App (z. B. migrate.php) mit demselben Datenverzeichnis aus.
     * @return array{0:int,1:string} Exit-Code und Ausgabe
     */
    public function runCli(string $script, array $args = []): array
    {
        $env = getenv();
        $env['BK_DATA_DIR'] = $this->dataDir;
        unset($env['BK_UPDATE_REPO']);
        $env['BK_LEXOFFICE_FAKE_DIR'] = $this->appRoot . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'lexoffice' . DIRECTORY_SEPARATOR . 'fake';
        // Gemini-Modellabruf in Tests nie gegen Google (AP-20261119-sammel-aenderungen B6, E-034/E-037).
        $env['BK_GEMINI_FAKE_DIR'] = $this->appRoot . DIRECTORY_SEPARATOR . 'tests' . DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR . 'gemini' . DIRECTORY_SEPARATOR . 'fake';
        // Hintergrundaufträge (AP-06): Tests stoßen den Arbeiter selbst an (runCli hintergrund:abarbeiten) – deterministisch,
        // kein entkoppelter Prozess, der nach dem Test weiter in die DB schreibt. Testaufträge an, kein Wiederholungsabstand.
        $env['BK_HINTERGRUND_SOFORT'] = '0';
        $env['BK_HINTERGRUND_TESTAUFGABEN'] = '1';
        $env['BK_HINTERGRUND_WARTEZEIT_SEK'] = '0';
        $env['BK_METRICS_TOKEN'] = self::METRIK_TOKEN;
        $proc = proc_open(
            array_merge(self::phpCommand(), [$this->appRoot . DIRECTORY_SEPARATOR . $script], $args),
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->appRoot,
            $env,
        );
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($proc), (string) $out];
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }
        self::removeDir($this->workDir);
    }

    private function waitUntilReachable(int $port): void
    {
        $deadline = microtime(true) + 10;
        while (microtime(true) < $deadline) {
            $sock = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($sock) {
                fclose($sock);
                return;
            }
            usleep(50_000);
        }
        throw new \RuntimeException("Test-Server auf Port {$port} nicht erreichbar.");
    }

    private static function freePort(): int
    {
        $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        if (!$sock) {
            throw new \RuntimeException("Kein freier Port: {$errstr}");
        }
        $name = stream_socket_get_name($sock, false);
        fclose($sock);
        return (int) substr((string) strrchr((string) $name, ':'), 1);
    }

    private static function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
