<?php

declare(strict_types=1);

namespace App\Services\Metriken;

use App\Database\Migrator;

/**
 * AP-16: Prometheus-Textformat (Version 0.0.4) für den Betrieb. Metriknamen und Labels stammen aus festen
 * Mengen (API-Gruppen, Statusklassen, Jobnamen, Auftragsstatus); es erscheinen weder Benutzer- oder
 * Kundendaten noch Secrets oder Dateipfade.
 */
final class MetrikExport
{
    private const PREFIX = 'bk_';
    private const SITZUNG_AKTIV_SEK = 900;
    private const DATEIEN_OBERGRENZE = 200000;

    /** @var array<string,array{typ:string,hilfe:string,zeilen:list<array{0:string,1:string,2:int|float}>}> */
    private array $familien = [];

    public function __construct(
        private readonly \PDO $db,
        private readonly string $datenVerzeichnis,
        private readonly string $sicherungsVerzeichnis,
        private readonly string $version,
        private readonly int $jetzt,
    ) {}

    public function text(): string
    {
        $this->familien = [];
        $this->anwendung();
        $this->anfragen();
        $this->datenbank();
        $this->jobs();
        $this->warteschlange();
        $this->system();

        $aus = '';
        foreach ($this->familien as $name => $f) {
            $aus .= "# HELP {$name} {$f['hilfe']}\n# TYPE {$name} {$f['typ']}\n";
            foreach ($f['zeilen'] as [$suffix, $labels, $wert]) {
                $aus .= $name . $suffix . ($labels === '' ? '' : '{' . $labels . '}') . ' ' . self::zahl($wert) . "\n";
            }
        }
        return $aus;
    }

    private function zeile(string $name, string $typ, string $hilfe, int|float $wert, string $labels = '', string $suffix = ''): void
    {
        $name = self::PREFIX . $name;
        $this->familien[$name] ??= ['typ' => $typ, 'hilfe' => $hilfe, 'zeilen' => []];
        $this->familien[$name]['zeilen'][] = [$suffix, $labels, $wert];
    }

    private static function zahl(int|float $wert): string
    {
        return is_int($wert) ? (string)$wert : rtrim(rtrim(sprintf('%.6F', $wert), '0'), '.');
    }

    private static function sauber(string $wert): string
    {
        return (string)preg_replace('/[^A-Za-z0-9_.-]/', '_', mb_substr($wert, 0, 64));
    }

    /** @param array<string,string> $labels */
    private static function labels(array $labels): string
    {
        return MetrikSpeicher::labelText(array_map(self::sauber(...), $labels));
    }

    private function anwendung(): void
    {
        $this->zeile(
            'info',
            'gauge',
            'Version und Datenbanktreiber.',
            1,
            self::labels(['version' => $this->version, 'db_treiber' => (string)$this->db->getAttribute(\PDO::ATTR_DRIVER_NAME)]),
        );
    }

    private function anfragen(): void
    {
        $klassen = [];
        $summen = [];
        $anmeldungen = array_fill_keys(MetrikErfassung::ANMELDE_ERGEBNISSE, 0);
        $langsam = 0;
        foreach ((new MetrikSpeicher($this->db))->alle() as $z) {
            switch ($z['name']) {
                case 'http_anfragen':
                    $this->zeile('http_anfragen_total', 'counter', 'API-Anfragen je Gruppe und Statusklasse.', $z['wert'], $z['labels']);
                    break;
                case 'anmeldungen':
                    if (preg_match('/^ergebnis="([^"]*)"$/', $z['labels'], $m)) {
                        $anmeldungen[$m[1]] = $z['wert'];
                    }
                    break;
                case 'db_langsame_abfragen':
                    $langsam = $z['wert'];
                    break;
                case 'http_dauer_klasse':
                    $klassen[] = $z;
                    break;
                case 'http_dauer_ms_summe':
                    $summen[] = $z;
                    break;
            }
        }
        foreach ($anmeldungen as $ergebnis => $wert) {
            $this->zeile('anmeldungen_total', 'counter', 'Anmeldeergebnisse (Erfolg, Fehlschlag, Sperren, IP-Begrenzung).', $wert, self::labels(['ergebnis' => (string)$ergebnis]));
        }
        $this->zeile('db_langsame_abfragen_total', 'counter', 'Datenbankabfragen über der Schwelle BK_METRIK_LANGSAM_MS.', $langsam);
        $this->laufzeit($klassen, $summen);
    }

    /**
     * @param list<array{name:string,labels:string,wert:int}> $klassen
     * @param list<array{name:string,labels:string,wert:int}> $summen
     */
    private function laufzeit(array $klassen, array $summen): void
    {
        $name = 'http_anfrage_dauer_seconds';
        $hilfe = 'Laufzeit der API-Anfragen je Gruppe.';
        $je = [];
        foreach ($klassen as $k) {
            if (!preg_match('/^gruppe="([^"]*)",le="([^"]*)"$/', $k['labels'], $m)) {
                continue;
            }
            $je[$m[1]][$m[2]] = $k['wert'];
        }
        ksort($je);
        foreach ($je as $gruppe => $werte) {
            $lauf = 0;
            foreach ([...array_map(static fn(int $ms): string => (string)($ms / 1000), MetrikErfassung::KLASSEN_MS), '+Inf'] as $le) {
                $lauf += $werte[$le] ?? 0;
                $this->zeile($name, 'histogram', $hilfe, $lauf, 'gruppe="' . $gruppe . '",le="' . $le . '"', '_bucket');
            }
            $this->zeile($name, 'histogram', $hilfe, $lauf, 'gruppe="' . $gruppe . '"', '_count');
        }
        foreach ($summen as $s) {
            $this->zeile($name, 'histogram', $hilfe, $s['wert'] / 1000, $s['labels'], '_sum');
        }
    }

    private function datenbank(): void
    {
        $pg = $this->db->getAttribute(\PDO::ATTR_DRIVER_NAME) === 'pgsql';
        $this->zeile('db_erreichbar', 'gauge', 'Datenbank antwortet (1) – sonst liefert der Endpunkt keine Antwort.', 1);
        $offen = 0;
        foreach (Migrator::status($this->db) as $migration) {
            $offen += $migration['applied'] ? 0 : 1;
        }
        $this->zeile('db_offene_migrationen', 'gauge', 'Noch nicht ausgeführte Schema-Migrationen.', $offen);
        if ($pg) {
            $n = $this->db->query('SELECT COUNT(*) FROM pg_stat_activity WHERE datname = current_database()')->fetchColumn();
            $this->zeile('db_verbindungen', 'gauge', 'Offene Datenbankverbindungen (nur PostgreSQL).', (int)$n);
            $bytes = (int)$this->db->query('SELECT pg_database_size(current_database())')->fetchColumn();
        } else {
            $datei = rtrim($this->datenVerzeichnis, '/\\') . DIRECTORY_SEPARATOR . 'database.sqlite';
            $bytes = is_file($datei) ? (int)filesize($datei) : 0;
        }
        $this->zeile('db_groesse_bytes', 'gauge', 'Größe der Datenbank.', $bytes);
    }

    private function jobs(): void
    {
        $status = $this->db->query(
            'SELECT job, letzterLaufAm, letzterErfolgAm, stoerungSeit FROM job_status ORDER BY job'
        )->fetchAll();
        foreach ($status as $r) {
            $l = self::labels(['job' => (string)$r['job']]);
            $this->zeile('job_letzter_lauf_zeitstempel_seconds', 'gauge', 'Start des letzten Laufs (Unix-Zeit, 0 = nie).', self::zeit((string)$r['letzterLaufAm']), $l);
            $this->zeile('job_letzter_erfolg_zeitstempel_seconds', 'gauge', 'Letzter erfolgreicher Lauf (Unix-Zeit, 0 = nie).', self::zeit((string)$r['letzterErfolgAm']), $l);
            $this->zeile('job_stoerung', 'gauge', 'Job ist gestört (1) oder nicht (0).', (string)$r['stoerungSeit'] !== '' ? 1 : 0, $l);
        }
        $laeufe = $this->db->query('SELECT job, status, COUNT(*) AS n FROM job_laeufe GROUP BY job, status ORDER BY job, status')->fetchAll();
        foreach ($laeufe as $r) {
            $this->zeile('job_laeufe', 'gauge', 'Läufe im Laufprotokoll (Aufbewahrungsfrist) je Job und Status.', (int)$r['n'], self::labels(['job' => (string)$r['job'], 'status' => (string)$r['status']]));
        }
        $gesehen = [];
        $letzte = $this->db->query(
            "SELECT job, gestartetAm, beendetAm FROM job_laeufe WHERE beendetAm <> '' ORDER BY gestartetAm DESC, id DESC LIMIT 500"
        )->fetchAll();
        foreach ($letzte as $r) {
            $job = (string)$r['job'];
            if (isset($gesehen[$job])) {
                continue;
            }
            $gesehen[$job] = true;
            $dauer = max(0, self::zeit((string)$r['beendetAm']) - self::zeit((string)$r['gestartetAm']));
            $this->zeile('job_letzte_dauer_seconds', 'gauge', 'Dauer des zuletzt beendeten Laufs.', $dauer, self::labels(['job' => $job]));
        }
    }

    private function warteschlange(): void
    {
        $zeilen = $this->db->query('SELECT status, COUNT(*) AS n FROM hintergrund_auftraege GROUP BY status ORDER BY status')->fetchAll();
        foreach ($zeilen as $r) {
            $this->zeile('hintergrund_auftraege', 'gauge', 'Hintergrundaufträge je Status.', (int)$r['n'], self::labels(['status' => (string)$r['status']]));
        }
        $stmt = $this->db->prepare("SELECT MIN(erstelltAm) FROM hintergrund_auftraege WHERE status = 'wartend'");
        $stmt->execute();
        $aeltester = (string)$stmt->fetchColumn();
        $this->zeile('hintergrund_aelteste_wartend_seconds', 'gauge', 'Alter des ältesten wartenden Auftrags (0 = keiner).', $aeltester === '' ? 0 : max(0, $this->jetzt - self::zeit($aeltester)));
    }

    private function system(): void
    {
        try {
            $frei = disk_free_space($this->datenVerzeichnis);
            $gesamt = disk_total_space($this->datenVerzeichnis);
        } catch (\Throwable $e) {
            $frei = $gesamt = false;
        }
        if ($frei !== false && $gesamt !== false) {
            $this->zeile('festplatte_frei_bytes', 'gauge', 'Freier Platz auf dem Datenträger des Datenverzeichnisses.', (int)$frei);
            $this->zeile('festplatte_gesamt_bytes', 'gauge', 'Gesamtgröße des Datenträgers des Datenverzeichnisses.', (int)$gesamt);
        }
        $speicher = new MetrikSpeicher($this->db);
        $this->zeile(
            'datenverzeichnis_bytes',
            'gauge',
            'Größe des Datenverzeichnisses (stündlich gemessen).',
            $speicher->zwischenwert('datenverzeichnis_bytes', 3600, $this->jetzt, fn(): int => $this->verzeichnisGroesse()),
        );
        $alter = $this->sicherungsAlter();
        $this->zeile('backup_vorhanden', 'gauge', 'Mindestens eine Sicherung vorhanden (1/0).', $alter === null ? 0 : 1);
        if ($alter !== null) {
            $this->zeile('backup_alter_seconds', 'gauge', 'Alter der neuesten Sicherung.', $alter);
        }
        $sitzungen = $this->aktiveSitzungen();
        if ($sitzungen !== null) {
            $this->zeile('sitzungen_aktiv', 'gauge', 'Sitzungen mit Aktivität in den letzten 15 Minuten.', $sitzungen);
        }
    }

    private static function zeit(string $text): int
    {
        $t = $text === '' ? false : strtotime($text);
        return $t === false ? 0 : $t;
    }

    private function verzeichnisGroesse(): int
    {
        if (!is_dir($this->datenVerzeichnis)) {
            return 0;
        }
        $summe = 0;
        $n = 0;
        try {
            $dateien = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($this->datenVerzeichnis, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY,
                \RecursiveIteratorIterator::CATCH_GET_CHILD,
            );
            foreach ($dateien as $datei) {
                if ($datei instanceof \SplFileInfo && $datei->isFile()) {
                    $summe += (int)$datei->getSize();
                    if (++$n >= self::DATEIEN_OBERGRENZE) {
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            error_log('[Metriken] Datenverzeichnis nicht vollständig lesbar: ' . $e->getMessage());
        }
        return $summe;
    }

    /** Alter der neuesten Sicherung (Ordner mit dem größten Namen) in Sekunden. */
    private function sicherungsAlter(): ?int
    {
        if (!is_dir($this->sicherungsVerzeichnis)) {
            return null;
        }
        $basis = rtrim($this->sicherungsVerzeichnis, '/\\') . DIRECTORY_SEPARATOR;
        $neueste = null;
        foreach (scandir($basis) ?: [] as $name) {
            if ($name !== '.' && $name !== '..' && is_dir($basis . $name) && ($neueste === null || strcmp($name, $neueste) > 0)) {
                $neueste = $name;
            }
        }
        $mtime = $neueste === null ? false : filemtime($basis . $neueste);
        return $mtime === false ? null : max(0, $this->jetzt - $mtime);
    }

    private function aktiveSitzungen(): ?int
    {
        $pfad = (string)ini_get('session.save_path');
        $pfad = (string)preg_replace('/^\d+;(?:\d+;)?/', '', $pfad);
        if ($pfad === '' || ini_get('session.save_handler') !== 'files' || !is_dir($pfad)) {
            return null;
        }
        $n = 0;
        foreach (new \DirectoryIterator($pfad) as $datei) {
            if ($datei->isFile() && str_starts_with($datei->getFilename(), 'sess_') && $datei->getMTime() > $this->jetzt - self::SITZUNG_AKTIV_SEK) {
                $n++;
            }
        }
        return $n;
    }
}
