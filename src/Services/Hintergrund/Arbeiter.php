<?php

declare(strict_types=1);

namespace App\Services\Hintergrund;

/**
 * AP-06: Arbeitet die Warteschlange ab. Jeder Auftrag läuft in einem eigenen Kindprozess
 * (`bin/console hintergrund:ausfuehren <id>` mit Speicherlimit), damit Zeitlimit, Abbruch und Abstürze den Arbeiter
 * nicht mitreißen. Höchstens BK_HINTERGRUND_PARALLEL (Standard 2) Aufträge gleichzeitig.
 */
final class Arbeiter
{
    /** @var array<string, array{prozess: resource, start: float, limit: int, abbruchSeit: float|null}> */
    private array $laufend = [];

    public function __construct(private readonly Warteschlange $schlange) {}

    public static function parallel(): int
    {
        $n = (int)(getenv('BK_HINTERGRUND_PARALLEL') ?: 2);
        return max(1, min(8, $n));
    }

    public static function speicherMb(): int
    {
        $n = (int)(getenv('BK_HINTERGRUND_SPEICHER_MB') ?: 256);
        return max(64, min(4096, $n));
    }

    /**
     * Läuft, bis nichts mehr fällig ist und kein Kind mehr läuft – höchstens $maxSekunden lang für neue Aufträge
     * (laufende Kinder werden immer zu Ende überwacht).
     * @return int Anzahl gestarteter Aufträge
     */
    public function abarbeiten(int $maxSekunden = 55): int
    {
        $this->schlange->haengendeAufraeumen();
        $ende = microtime(true) + $maxSekunden;
        $gestartet = 0;
        while (true) {
            $frei = self::parallel() - count($this->laufend);
            if ($frei > 0 && microtime(true) < $ende) {
                foreach ($this->schlange->faellige($frei) as $id) {
                    if ($this->starten($id)) {
                        $gestartet++;
                    }
                }
            }
            $this->ueberwachen();
            if ($this->laufend === [] && (microtime(true) >= $ende || $this->schlange->anzahlFaellig() === 0)) {
                break;
            }
            usleep(200_000);
        }
        return $gestartet;
    }

    private function starten(string $id): bool
    {
        $row = $this->schlange->laden($id);
        $aufgabe = $row !== null ? Aufgaben::fuer((string)$row['typ']) : null;
        if (!$this->schlange->annehmen($id)) {
            return false;
        }
        if ($aufgabe === null) {
            $this->schlange->fehler($id, 'unbekannt', 'Unbekannter Auftragstyp.', false);
            return true;
        }
        $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        $argv = [
            ExternerProzess::php(), '-d', 'memory_limit=' . self::speicherMb() . 'M',
            self::console(), 'hintergrund:ausfuehren', $id,
        ];
        $pipes = [];
        $prozess = @proc_open($argv, [0 => ['file', $null, 'r'], 1 => ['file', $null, 'w'], 2 => ['file', $null, 'w']], $pipes);
        if (!is_resource($prozess)) {
            $this->schlange->fehler($id, 'start', 'Der Hintergrundprozess konnte nicht gestartet werden.', true);
            return true;
        }
        $this->laufend[$id] = ['prozess' => $prozess, 'start' => microtime(true), 'limit' => $aufgabe->zeitlimitSekunden(), 'abbruchSeit' => null];
        return true;
    }

    private function ueberwachen(): void
    {
        foreach ($this->laufend as $id => $info) {
            $status = proc_get_status($info['prozess']);
            if (!$status['running']) {
                proc_close($info['prozess']);
                unset($this->laufend[$id]);
                // Kind ohne Abschluss beendet (Speicherlimit, fatal error, exit): Status steht noch auf „laufend“.
                $row = $this->schlange->laden($id);
                if ($row !== null && $row['status'] === 'laufend') {
                    if ((int)$row['abbrechen'] === 1) {
                        $this->schlange->alsAbgebrochen($id);
                    } else {
                        $this->schlange->fehler($id, 'abgestuerzt', 'Der Hintergrundprozess wurde unerwartet beendet (z. B. Speicherlimit).', true);
                    }
                }
                continue;
            }
            $row = $this->schlange->laden($id);
            $abbruch = $row !== null && (int)$row['abbrechen'] === 1;
            if ($abbruch && $info['abbruchSeit'] === null) {
                // Aufgaben dürfen selbst sauber reagieren (z. B. Skript beenden) – nach 5 s wird hart beendet.
                $this->laufend[$id]['abbruchSeit'] = microtime(true);
                continue;
            }
            if ($abbruch && microtime(true) - (float)$info['abbruchSeit'] > 5) {
                $this->beenden($id);
                $this->schlange->alsAbgebrochen($id);
                continue;
            }
            if (microtime(true) - $info['start'] > $info['limit']) {
                $this->beenden($id);
                $this->schlange->fehler($id, 'zeitlimit', 'Zeitlimit von ' . $info['limit'] . ' s überschritten – der Auftrag wurde beendet.', false);
            }
        }
    }

    private function beenden(string $id): void
    {
        $prozess = $this->laufend[$id]['prozess'];
        @proc_terminate($prozess, 15);
        $bis = microtime(true) + 2.0;
        while (microtime(true) < $bis && proc_get_status($prozess)['running']) {
            usleep(50_000);
        }
        if (proc_get_status($prozess)['running']) {
            @proc_terminate($prozess, 9);
        }
        proc_close($prozess);
        unset($this->laufend[$id]);
    }

    public static function console(): string
    {
        $root = defined('APP_ROOT') ? (string)APP_ROOT : dirname(__DIR__, 3);
        return $root . '/bin/console';
    }

    /**
     * Startet sofort einen entkoppelten Arbeiter (statt bis zum nächsten Cron-Lauf zu warten). Der Web-Request wartet
     * nicht darauf. Läuft bereits einer, endet der neue wegen der Sperre sofort. BK_HINTERGRUND_SOFORT=0 schaltet ab
     * (dann nur per Cron `hintergrund:abarbeiten`).
     */
    public static function anstossen(): bool
    {
        if (getenv('BK_HINTERGRUND_SOFORT') === '0' || !function_exists('proc_open')) {
            return false;
        }
        $befehl = escapeshellarg(ExternerProzess::php()) . ' ' . escapeshellarg(self::console()) . ' hintergrund:abarbeiten';
        try {
            if (PHP_OS_FAMILY === 'Windows') {
                $h = @popen('start "" /B ' . $befehl . ' > NUL 2>&1', 'r');
                if ($h === false) {
                    return false;
                }
                pclose($h);
                return true;
            }
            // Shell gibt sofort zurück (&), der Arbeiter läuft in eigener Sitzung weiter (setsid, falls vorhanden).
            $setsid = is_executable('/usr/bin/setsid') ? '/usr/bin/setsid ' : (is_executable('/bin/setsid') ? '/bin/setsid ' : '');
            $pipes = [];
            $p = @proc_open($setsid . 'nohup ' . $befehl . ' > /dev/null 2>&1 &', [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
            if (!is_resource($p)) {
                return false;
            }
            proc_close($p);
            return true;
        } catch (\Throwable $e) {
            error_log('[Hintergrund] Arbeiter konnte nicht angestoßen werden: ' . $e->getMessage());
            return false;
        }
    }
}
