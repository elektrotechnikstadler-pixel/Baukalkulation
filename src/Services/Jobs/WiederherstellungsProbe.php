<?php
namespace App\Services\Jobs;

use App\Backup\BackupArchive;
use App\Backup\Importer;
use App\Database\ConnectionConfig;
use App\Database\Dialect;
use App\Database\Migrator;

/**
 * Monatliche Wiederherstellungs-Probe (T3, E2, AP-20261012-datensicherung-nas; erweitert in AP-15):
 * prüft die neueste Tagessicherung vollständig:
 *
 * 1. Archivprüfung (BackupArchive, Prüfsummen) und PRAGMA integrity_check auf einer Kopie.
 * 2. Echter Import über den regulären Importer in eine leere, isolierte Zieldatenbank
 *    desselben Treibers wie der Live-Betrieb (SQLite: Temp-Datei, PostgreSQL: temporäres Schema).
 * 3. Vergleich von Zeilenanzahlen, Zählern (Sequenzen) und Benutzern/Rollenrechten
 *    (WiederherstellungsVergleich).
 *
 * Die Live-Datenbank wird dabei nie verändert. Reine Prüfung ohne eigene Protokollierung – der
 * Aufrufer (Planer) kapselt Fehler/Erfolg wie bei Tagessicherung::erstelle().
 */
final class WiederherstellungsProbe
{
    public const FEHLER_KEINE_SICHERUNG = 'PROBE_KEINE_SICHERUNG';
    public const FEHLER_DEFEKT = 'PROBE_DEFEKT';
    public const FEHLER_IMPORT = 'PROBE_IMPORT_FEHLER';
    public const FEHLER_ABWEICHUNG = 'PROBE_ABWEICHUNG';

    /** Feste deutsche Texte je Fehlercode (E-014). */
    public const FEHLER_TEXTE = [
        self::FEHLER_KEINE_SICHERUNG => 'Es liegt keine gültige Tagessicherung zur Prüfung vor.',
        self::FEHLER_DEFEKT          => 'Die Wiederherstellungs-Probe hat ein defektes Archiv festgestellt.',
        self::FEHLER_IMPORT          => 'Die Tagessicherung ließ sich nicht in eine Testdatenbank wiederherstellen.',
        self::FEHLER_ABWEICHUNG      => 'Nach der Test-Wiederherstellung weichen Daten oder Berechtigungen von der Sicherung ab.',
    ];

    /**
     * @param string|null $zielArt 'sqlite'|'pgsql'; Standard: Treiber des Live-Betriebs (BK_DB_DRIVER)
     * @return array{sicherungTag:string,tabellen:int,groesseBytes:int,ziel:string,tabellenGeprueft:int,zeilenGeprueft:int,sequenzenGeprueft:int,benutzerGeprueft:int,dauerMs:int}
     * @throws \RuntimeException Nachricht ist der feste Fehlercode (self::FEHLER_*);
     *         Details gehen nur per error_log() (E-014).
     */
    public static function pruefe(?string $zielArt = null): array
    {
        $start = hrtime(true);
        $tage = self::neuesteTagessicherungenAbsteigend();
        if ($tage === []) {
            throw new \RuntimeException(self::FEHLER_KEINE_SICHERUNG);
        }
        $neuesterTag = array_key_first($tage);
        $dir = $tage[$neuesterTag];

        try {
            $archiv = BackupArchive::fromDir($dir);
            $jsonDaten = $archiv->data();
        } catch (\Throwable $e) {
            error_log('[WiederherstellungsProbe] Archivprüfung fehlgeschlagen: ' . $e->getMessage());
            throw new \RuntimeException(self::FEHLER_DEFEKT);
        }

        try {
            $sqlitePfad = rtrim($dir, '/\\') . '/' . BackupArchive::FILE_DB;
            if (!is_file($sqlitePfad)) {
                error_log('[WiederherstellungsProbe] ' . BackupArchive::FILE_DB . ' fehlt in ' . $dir);
                throw new \RuntimeException(self::FEHLER_DEFEKT);
            }

            $kopie = self::kopieAnlegen($sqlitePfad);
            try {
                [$tabellen, $groesseBytes, $quelle, $quellTabellen] = self::kopiePruefen($kopie);
                $bericht = self::wiederherstellen($archiv, $quelle, $quellTabellen, $jsonDaten, $zielArt ?? ConnectionConfig::driver());
            } finally {
                $quelle = null;
                self::kopieEntfernen($kopie);
            }
        } finally {
            $archiv->cleanup();
        }

        return [
            'sicherungTag' => $neuesterTag,
            'tabellen'     => $tabellen,
            'groesseBytes' => $groesseBytes,
            ...$bericht,
            'dauerMs'      => (int)((hrtime(true) - $start) / 1_000_000),
        ];
    }

    /**
     * @param list<string> $quellTabellen
     * @param array<string,mixed> $jsonDaten
     * @return array{ziel:string,tabellenGeprueft:int,zeilenGeprueft:int,sequenzenGeprueft:int,benutzerGeprueft:int}
     */
    private static function wiederherstellen(BackupArchive $archiv, \PDO $quelle, array $quellTabellen, array $jsonDaten, string $zielArt): array
    {
        try {
            $ziel = WiederherstellungsZiel::oeffnen($zielArt);
        } catch (\Throwable $e) {
            error_log('[WiederherstellungsProbe] Testdatenbank (' . $zielArt . ') nicht anlegbar: ' . $e->getMessage());
            throw new \RuntimeException(self::FEHLER_IMPORT);
        }
        try {
            try {
                $ziel->migrieren();
                (new Importer($ziel->pdo))->import($archiv, Importer::MODE_REPLACE, 'wiederherstellungsprobe');
            } catch (\Throwable $e) {
                error_log('[WiederherstellungsProbe] Import in Testdatenbank fehlgeschlagen: ' . $e->getMessage());
                throw new \RuntimeException(self::FEHLER_IMPORT);
            }

            try {
                $vergleich = (new WiederherstellungsVergleich($quelle, $ziel->pdo, $quellTabellen, $jsonDaten))->pruefe();
            } catch (\Throwable $e) {
                error_log('[WiederherstellungsProbe] Vergleich fehlgeschlagen: ' . $e->getMessage());
                throw new \RuntimeException(self::FEHLER_ABWEICHUNG);
            }
            if ($vergleich['abweichungen'] !== []) {
                error_log('[WiederherstellungsProbe] Abweichungen: ' . implode('; ', $vergleich['abweichungen']));
                throw new \RuntimeException(self::FEHLER_ABWEICHUNG);
            }
            unset($vergleich['abweichungen']);
            return ['ziel' => $ziel->art, ...$vergleich];
        } finally {
            $ziel->aufraeumen();
        }
    }

    /** @return array<string,string> Tagesordner (JJJJ-MM-TT => Pfad), absteigend sortiert nach Tag */
    private static function neuesteTagessicherungenAbsteigend(): array
    {
        $dirs = glob(rtrim(BACKUP_DIR, '/\\') . '/[0-9][0-9][0-9][0-9]-[0-9][0-9]-[0-9][0-9]', GLOB_ONLYDIR) ?: [];
        $tage = [];
        foreach ($dirs as $dir) {
            $name = basename($dir);
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $name) === 1) {
                $tage[$name] = $dir;
            }
        }
        krsort($tage);
        return $tage;
    }

    /**
     * Existiert ein gültiger Tagesordner (bestandene BackupArchive-Prüfung) mit einem Datum vor
     * $heute? Wird vom Planer genutzt, um die Probe-Baseline nur bei Neuinstallationen (noch
     * keine ältere Tagessicherung vorhanden) zu setzen (Reviewbefund 5).
     */
    public static function hatGueltigenTagesordnerVor(string $heute): bool
    {
        foreach (self::neuesteTagessicherungenAbsteigend() as $tag => $dir) {
            if ($tag >= $heute) continue;
            try {
                BackupArchive::fromDir($dir)->cleanup();
                return true;
            } catch (\Throwable $e) {
                continue; // ungültiger Tagesordner zählt nicht als Nachweis einer bestehenden Installation
            }
        }
        return false;
    }

    private static function kopieAnlegen(string $sqlitePfad): string
    {
        $tmpDir = rtrim(sys_get_temp_dir(), '/\\') . '/bk_probe_' . bin2hex(random_bytes(6)) . '/';
        if (!mkdir($tmpDir, 0700, true)) {
            throw new \RuntimeException(self::FEHLER_DEFEKT);
        }
        $tmpDb = $tmpDir . 'database.sqlite';
        if (!copy($sqlitePfad, $tmpDb)) {
            self::kopieEntfernen($tmpDb);
            throw new \RuntimeException(self::FEHLER_DEFEKT);
        }
        return $tmpDb;
    }

    /**
     * Integritätsprüfung der Kopie; danach wird sie (wie beim Importer) auf den aktuellen
     * Schema-Stand gehoben und dient als Vergleichsgrundlage.
     * @return array{0:int,1:int,2:\PDO,3:list<string>} [Tabellenanzahl, Dateigröße, Verbindung, Tabellen der Sicherung]
     */
    private static function kopiePruefen(string $tmpDb): array
    {
        try {
            $groesseBytes = (int)(filesize($tmpDb) ?: 0);
            $pdo = ConnectionConfig::openSqlite($tmpDb);
            $check = $pdo->query('PRAGMA integrity_check')->fetchColumn();
            if ($check !== 'ok') {
                error_log('[WiederherstellungsProbe] integrity_check: ' . (string)$check);
                throw new \RuntimeException(self::FEHLER_DEFEKT);
            }
            $quellTabellen = Dialect::for($pdo)->tableNames($pdo);
            if (count($quellTabellen) < 1) {
                throw new \RuntimeException(self::FEHLER_DEFEKT);
            }
            if (Migrator::currentVersion($pdo) > Migrator::latestVersion()) {
                error_log('[WiederherstellungsProbe] Sicherung stammt aus einer neueren App-Version.');
                throw new \RuntimeException(self::FEHLER_IMPORT);
            }
        } catch (\RuntimeException $e) {
            throw $e;
        } catch (\Throwable $e) {
            error_log('[WiederherstellungsProbe] Prüfung der Kopie fehlgeschlagen: ' . $e->getMessage());
            throw new \RuntimeException(self::FEHLER_DEFEKT);
        }
        try {
            Migrator::migrate($pdo);
        } catch (\Throwable $e) {
            error_log('[WiederherstellungsProbe] Anheben der Sicherungskopie fehlgeschlagen: ' . $e->getMessage());
            throw new \RuntimeException(self::FEHLER_IMPORT);
        }
        return [count($quellTabellen), $groesseBytes, $pdo, $quellTabellen];
    }

    private static function kopieEntfernen(string $tmpDb): void
    {
        // SQLite hält das Datei-Handle bis zur Objekt-Freigabe – gc_collect_cycles()
        // vor dem Löschen stellt sicher, dass unlink() unter Windows nicht fehlschlägt (E-030).
        gc_collect_cycles();
        // Kein @ (E-063, der globale Error-Handler wirft trotzdem) – stattdessen explizite
        // Prüfung + vorübergehend deaktivierter Error-Handler fürs reine Aufräumen.
        set_error_handler(static fn (): bool => true);
        try {
            foreach ([$tmpDb, $tmpDb . '-wal', $tmpDb . '-shm', $tmpDb . '-journal'] as $f) {
                if (is_file($f)) unlink($f);
            }
            $dir = dirname($tmpDb);
            if (is_dir($dir)) rmdir($dir);
        } finally {
            restore_error_handler();
        }
    }
}
