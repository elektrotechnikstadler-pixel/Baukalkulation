<?php

declare(strict_types=1);

namespace App\Services\Hintergrund;

/**
 * AP-06: Externe Prozesse mit festen Grenzen – Argument-Array (nie Shell), hartes Zeitlimit (Prozess wird beendet),
 * begrenzte Ausgabe, optionale Abbruchprüfung. Ersetzt `shell_exec("timeout 30 …")`, das ohne coreutils (Windows,
 * Alpine ohne `timeout`) gar kein Limit hatte und die komplette Ausgabe in den Speicher las.
 */
final class ExternerProzess
{
    public const STANDARD_AUSGABE_MAX = 1_048_576;

    /**
     * @param list<string>              $argv
     * @param array<string,string>|null $env      null = Umgebung erben
     * @param (callable(): bool)|null   $abbrechen wird ca. jede Sekunde gefragt; true beendet den Prozess
     * @return array{code:int, ausgabe:string, fehler:string, zeitUeberschritten:bool, abgebrochen:bool, gekuerzt:bool}
     */
    public static function ausfuehren(
        array $argv,
        int $zeitlimitSek,
        int $ausgabeMax = self::STANDARD_AUSGABE_MAX,
        ?array $env = null,
        ?string $arbeitsverzeichnis = null,
        ?callable $abbrechen = null,
    ): array {
        $ergebnis = ['code' => -1, 'ausgabe' => '', 'fehler' => '', 'zeitUeberschritten' => false, 'abgebrochen' => false, 'gekuerzt' => false];
        if ($argv === [] || !function_exists('proc_open')) {
            $ergebnis['fehler'] = 'proc_open nicht verfügbar';
            return $ergebnis;
        }
        $pipes = [];
        $prozess = @proc_open($argv, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $arbeitsverzeichnis, $env);
        if (!is_resource($prozess)) {
            $ergebnis['fehler'] = 'Prozess konnte nicht gestartet werden';
            return $ergebnis;
        }
        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $ende = microtime(true) + max(1, $zeitlimitSek);
        $naechstePruefung = microtime(true) + 1.0;
        $offen = [1 => $pipes[1], 2 => $pipes[2]];
        $puffer = [1 => '', 2 => ''];
        $exitCode = null;

        while (true) {
            $rest = $ende - microtime(true);
            if ($rest <= 0) {
                $ergebnis['zeitUeberschritten'] = true;
                break;
            }
            if ($offen !== []) {
                $lesen = array_values($offen);
                $schreiben = $ausnahme = null;
                if (@stream_select($lesen, $schreiben, $ausnahme, 0, (int)min(200_000, $rest * 1_000_000)) === false) {
                    $lesen = [];
                    usleep(50_000);
                }
                foreach ($lesen as $strom) {
                    $nr = $strom === ($offen[1] ?? null) ? 1 : 2;
                    $teil = fread($strom, 65536);
                    if ($teil === false || ($teil === '' && feof($strom))) {
                        fclose($strom);
                        unset($offen[$nr]);
                        continue;
                    }
                    $platz = ($nr === 1 ? $ausgabeMax : 65536) - strlen($puffer[$nr]);
                    if ($platz > 0) {
                        $puffer[$nr] .= substr($teil, 0, $platz);
                    }
                    if ($nr === 1 && strlen($teil) > $platz) {
                        $ergebnis['gekuerzt'] = true;
                    }
                }
            } else {
                usleep(50_000);
            }
            if ($exitCode === null) {
                $status = proc_get_status($prozess);
                if (!$status['running']) {
                    $exitCode = (int)$status['exitcode'];
                }
            }
            if ($exitCode !== null && $offen === []) {
                break;
            }
            if ($abbrechen !== null && microtime(true) >= $naechstePruefung) {
                $naechstePruefung = microtime(true) + 1.0;
                if ($abbrechen()) {
                    $ergebnis['abgebrochen'] = true;
                    break;
                }
            }
        }

        if ($ergebnis['zeitUeberschritten'] || $ergebnis['abgebrochen']) {
            self::beenden($prozess);
        }
        foreach ($offen as $strom) {
            fclose($strom);
        }
        $code = proc_close($prozess);
        $ergebnis['code'] = $exitCode ?? $code;
        if ($ergebnis['zeitUeberschritten'] || $ergebnis['abgebrochen']) {
            $ergebnis['code'] = -1;
        }
        $ergebnis['ausgabe'] = $puffer[1];
        $ergebnis['fehler'] = $puffer[2];
        return $ergebnis;
    }

    /** @param resource $prozess */
    private static function beenden($prozess): void
    {
        $status = proc_get_status($prozess);
        if (!$status['running']) {
            return;
        }
        // Prozessgruppe/Kinder: unter Linux erst TERM, dann KILL; Windows kennt nur terminate.
        @proc_terminate($prozess, 15);
        $bis = microtime(true) + 2.0;
        while (microtime(true) < $bis && proc_get_status($prozess)['running']) {
            usleep(50_000);
        }
        if (proc_get_status($prozess)['running']) {
            @proc_terminate($prozess, 9);
        }
    }

    /** PHP-CLI-Binärdatei: BK_PHP_BINARY, sonst PHP_BINARY (nicht FPM/Apache), sonst übliche Pfade. */
    public static function php(): string
    {
        $vorgabe = getenv('BK_PHP_BINARY');
        if (is_string($vorgabe) && $vorgabe !== '') {
            return $vorgabe;
        }
        $bin = PHP_BINARY;
        $name = strtolower(basename($bin));
        if (str_starts_with($name, 'php') && !str_contains($name, 'fpm') && !str_contains($name, 'cgi')) {
            return $bin;
        }
        foreach (['/usr/local/bin/php', '/usr/bin/php'] as $pfad) {
            if (is_executable($pfad)) {
                return $pfad;
            }
        }
        return 'php';
    }

    /** Umgebung für Hilfsprogramme (OCR): nur ein Thread, damit ein Beleg nicht alle Kerne belegt. */
    public static function ocrUmgebung(): array
    {
        $env = getenv();
        $env['OMP_THREAD_LIMIT'] = '1';
        return $env;
    }

    /** Textausgabe eines Hilfsprogramms (pdftotext/tesseract) mit Zeitlimit; '' bei Fehler/Zeitüberschreitung. */
    public static function text(array $argv, int $zeitlimitSek = 30, int $ausgabeMax = 262_144): string
    {
        $r = self::ausfuehren($argv, $zeitlimitSek, $ausgabeMax, self::ocrUmgebung());
        if ($r['zeitUeberschritten']) {
            error_log('[ExternerProzess] Zeitlimit ' . $zeitlimitSek . ' s überschritten: ' . basename($argv[0]));
            return '';
        }
        return $r['code'] === 0 ? $r['ausgabe'] : '';
    }
}
