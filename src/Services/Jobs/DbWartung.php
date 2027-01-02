<?php
namespace App\Services\Jobs;

use App\Database\Migrator;
use App\Services\UpdateAuftrag;

/**
 * Datenbankwartung (Fahrplan AP-19): prüft Zustand, Größe, Statistiken und Migrationsstand
 * der Live-Datenbank und führt die treiberspezifische Pflege aus.
 *
 * - SQLite: `PRAGMA quick_check`, Seiten-/Freiseitenanteil, `VACUUM` nur bei ≥ 20 % freiem
 *   Anteil (oder erzwungen) und genug Plattenplatz, danach `PRAGMA optimize`.
 * - PostgreSQL: `ANALYZE` mit `statement_timeout`, danach Tabellenwachstum, Anteil toter
 *   Zeilen und ungenutzte Indizes aus den Statistiksichten des aktuellen Schemas.
 *
 * Läuft nie gleichzeitig mit Tagessicherung oder Update: Sperre `run/sicherung.lock`
 * (ohne Warten) und Update-Wartungsmarker. Fehler werden als feste Codes geworfen
 * (Ausnahmetext = Code, Details nur per error_log – E-014).
 */
final class DbWartung
{
    public const FEHLER_INTEGRITAET = 'DB_INTEGRITAET';
    public const FEHLER_GESPERRT = 'DB_WARTUNG_GESPERRT';
    public const FEHLER_ALLGEMEIN = 'DB_WARTUNG_FEHLER';

    public const FEHLER_TEXTE = [
        self::FEHLER_INTEGRITAET => 'Die Integritätsprüfung der Datenbank hat Fehler gefunden.',
        self::FEHLER_GESPERRT    => 'Die Datenbankwartung war durch Sicherung oder Update gesperrt.',
        self::FEHLER_ALLGEMEIN   => 'Die Datenbankwartung ist fehlgeschlagen.',
    ];

    /** VACUUM ab diesem Anteil freier Seiten (Prozent). */
    public const VACUUM_AB_PROZENT = 20;
    /** PostgreSQL: Obergrenze je Wartungsanweisung. */
    private const PG_TIMEOUT_SEKUNDEN = 300;
    /** SQLite: Wartezeit auf Schreibsperren während VACUUM (Restore/Speichern laufen vor). */
    private const SQLITE_VACUUM_WARTE_MS = 5000;

    /**
     * @param bool $vacuumErlaubt Planer: nur nach erfolgreicher Tagessicherung desselben Tages
     * @param bool $vacuumErzwingen Konsole `--vacuum`: unabhängig vom freien Anteil
     * @param string|null $datenVerzeichnis Basis für Sperre und Update-Marker (Standard DATA_DIR)
     * @return array<string,int|string> nur unkritische Kennzahlen (keine Pfade, keine Inhalte)
     * @throws \RuntimeException Nachricht = einer der FEHLER_*-Codes
     */
    public static function ausfuehren(\PDO $db, bool $vacuumErlaubt = true, bool $vacuumErzwingen = false, ?string $datenVerzeichnis = null): array
    {
        $basis = $datenVerzeichnis ?? (defined('DATA_DIR') ? DATA_DIR : '');
        $lock = self::sperreHolen($basis);
        $start = hrtime(true);
        try {
            $treiber = (string)$db->getAttribute(\PDO::ATTR_DRIVER_NAME);
            try {
                $kennzahlen = $treiber === 'pgsql'
                    ? self::pgsql($db)
                    : self::sqlite($db, $vacuumErlaubt, $vacuumErzwingen);
            } catch (\RuntimeException $e) {
                if (isset(self::FEHLER_TEXTE[$e->getMessage()])) {
                    throw $e;
                }
                error_log('[DbWartung] ' . $e->getMessage());
                throw new \RuntimeException(self::FEHLER_ALLGEMEIN);
            } catch (\Throwable $e) {
                error_log('[DbWartung] ' . $e->getMessage());
                throw new \RuntimeException(self::FEHLER_ALLGEMEIN);
            }

            $offen = 0;
            foreach (Migrator::status($db) as $zeile) {
                if (!$zeile['applied']) {
                    $offen++;
                }
            }
            $kennzahlen['schemaVersion'] = (string)Migrator::currentVersion($db);
            $kennzahlen['offeneMigrationen'] = $offen;
            $kennzahlen['dauerMs'] = (int)((hrtime(true) - $start) / 1_000_000);
            return $kennzahlen;
        } finally {
            if ($lock !== null) {
                flock($lock, LOCK_UN);
                fclose($lock);
            }
        }
    }

    /** @return resource|null */
    private static function sperreHolen(string $basis)
    {
        if ($basis === '') {
            return null;
        }
        $basis = rtrim($basis, '/\\');
        if (UpdateAuftrag::wartungAktiv($basis . '/update', time())) {
            throw new \RuntimeException(self::FEHLER_GESPERRT);
        }
        $runDir = $basis . '/run';
        if (!is_dir($runDir) && !mkdir($runDir, 0750, true) && !is_dir($runDir)) {
            error_log('[DbWartung] Sperrverzeichnis konnte nicht erstellt werden.');
            throw new \RuntimeException(self::FEHLER_ALLGEMEIN);
        }
        $lock = fopen($runDir . '/sicherung.lock', 'c');
        if ($lock === false) {
            error_log('[DbWartung] Sperrdatei konnte nicht geöffnet werden.');
            throw new \RuntimeException(self::FEHLER_ALLGEMEIN);
        }
        if (!flock($lock, LOCK_EX | LOCK_NB)) {
            fclose($lock);
            throw new \RuntimeException(self::FEHLER_GESPERRT);
        }
        return $lock;
    }

    /** @return array<string,int|string> */
    private static function sqlite(\PDO $db, bool $vacuumErlaubt, bool $vacuumErzwingen): array
    {
        try {
            $befunde = $db->query('PRAGMA quick_check')->fetchAll(\PDO::FETCH_COLUMN);
        } catch (\PDOException $e) {
            // "database disk image is malformed" u. Ä. – die Datei selbst ist beschädigt.
            error_log('[DbWartung] quick_check: ' . $e->getMessage());
            throw new \RuntimeException(self::FEHLER_INTEGRITAET);
        }
        if ($befunde !== ['ok']) {
            error_log('[DbWartung] quick_check meldet ' . count($befunde) . ' Befund(e).');
            throw new \RuntimeException(self::FEHLER_INTEGRITAET);
        }

        [$bytesVorher, $freiProzent] = self::sqliteGroesse($db);
        $vacuum = 'nein';
        if ($vacuumErzwingen || $freiProzent >= self::VACUUM_AB_PROZENT) {
            $vacuum = self::sqliteVacuum($db, $vacuumErlaubt || $vacuumErzwingen, $bytesVorher);
        }
        $db->exec('PRAGMA optimize');
        [$bytesNachher, $freiNachher] = self::sqliteGroesse($db);

        return [
            'treiber' => 'sqlite',
            'integritaet' => 'ok',
            'groesseKb' => intdiv($bytesVorher, 1024),
            'freiAnteilProzent' => $freiProzent,
            'vacuum' => $vacuum,
            'groesseNachherKb' => intdiv($bytesNachher, 1024),
            'freiAnteilNachherProzent' => $freiNachher,
        ];
    }

    /** @return array{0:int,1:int} Dateigröße in Byte, Anteil freier Seiten in Prozent */
    private static function sqliteGroesse(\PDO $db): array
    {
        $seiten = (int)$db->query('PRAGMA page_count')->fetchColumn();
        $seitenGroesse = (int)$db->query('PRAGMA page_size')->fetchColumn();
        $frei = (int)$db->query('PRAGMA freelist_count')->fetchColumn();
        return [$seiten * $seitenGroesse, $seiten > 0 ? intdiv($frei * 100, $seiten) : 0];
    }

    private static function sqliteVacuum(\PDO $db, bool $erlaubt, int $bytes): string
    {
        if (!$erlaubt) {
            return 'uebersprungen_keine_sicherung';
        }
        $datei = '';
        foreach ($db->query('PRAGMA database_list')->fetchAll(\PDO::FETCH_ASSOC) as $zeile) {
            if (($zeile['name'] ?? '') === 'main') {
                $datei = (string)($zeile['file'] ?? '');
            }
        }
        if ($datei !== '') {
            // VACUUM schreibt eine vollständige Kopie – ohne doppelten Platz lieber auslassen.
            $verzeichnis = dirname($datei);
            set_error_handler(static fn (): bool => true);
            try {
                $freiPlatte = is_dir($verzeichnis) ? disk_free_space($verzeichnis) : false;
            } finally {
                restore_error_handler();
            }
            if ($freiPlatte === false || $freiPlatte < 2 * $bytes) {
                return 'uebersprungen_platz';
            }
        }
        if ($db->inTransaction()) {
            return 'uebersprungen_gesperrt';
        }

        $vorher = (int)$db->query('PRAGMA busy_timeout')->fetchColumn();
        $db->exec('PRAGMA busy_timeout=' . self::SQLITE_VACUUM_WARTE_MS);
        try {
            $db->exec('VACUUM');
        } catch (\PDOException $e) {
            // Ein laufender Restore/Speichervorgang hält die Schreibsperre – er hat Vorrang.
            if (stripos($e->getMessage(), 'locked') !== false || stripos($e->getMessage(), 'busy') !== false) {
                return 'uebersprungen_gesperrt';
            }
            throw $e;
        } finally {
            $db->exec('PRAGMA busy_timeout=' . $vorher);
        }
        return 'ausgefuehrt';
    }

    /** @return array<string,int|string> */
    private static function pgsql(\PDO $db): array
    {
        $db->exec("SET statement_timeout = '" . self::PG_TIMEOUT_SEKUNDEN . "s'");
        try {
            $db->exec('ANALYZE');
        } finally {
            $db->exec('RESET statement_timeout');
        }

        $tabellen = $db->query(
            'SELECT relname, n_live_tup, n_dead_tup, pg_total_relation_size(relid) AS bytes
               FROM pg_stat_user_tables WHERE schemaname = current_schema()
              ORDER BY bytes DESC, relname'
        )->fetchAll(\PDO::FETCH_ASSOC);
        $lebend = 0;
        $tot = 0;
        $groesste = [];
        foreach ($tabellen as $i => $t) {
            $lebend += (int)$t['n_live_tup'];
            $tot += (int)$t['n_dead_tup'];
            if ($i < 3) {
                $groesste[] = (string)$t['relname'] . ':' . intdiv((int)$t['bytes'], 1024);
            }
        }
        $ungenutzt = (int)$db->query(
            'SELECT COUNT(*) FROM pg_stat_user_indexes s JOIN pg_index i ON i.indexrelid = s.indexrelid
              WHERE s.schemaname = current_schema() AND s.idx_scan = 0
                AND NOT i.indisunique AND NOT i.indisprimary'
        )->fetchColumn();
        $bytes = (int)$db->query('SELECT pg_database_size(current_database())')->fetchColumn();

        return [
            'treiber' => 'pgsql',
            'integritaet' => 'nicht_anwendbar',
            'analyze' => 'ausgefuehrt',
            'groesseKb' => intdiv($bytes, 1024),
            'tabellen' => count($tabellen),
            'toteZeilenAnteilProzent' => ($lebend + $tot) > 0 ? intdiv($tot * 100, $lebend + $tot) : 0,
            'ungenutzteIndizes' => $ungenutzt,
            'groessteTabellenKb' => implode(', ', $groesste),
        ];
    }
}
