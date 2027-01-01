<?php

declare(strict_types=1);

namespace App\Services;

/**
 * AP-04: Zentrale Prüfung für hochgeladene und intern abgelegte Dateien.
 *
 * Alle Upload-Endpunkte prüfen hierüber Größe, Dateiname, Endung und
 * tatsächlichen Inhalt (finfo). Ablagepfade werden auf das erlaubte
 * Datenverzeichnis begrenzt; Temp-Dateien werden auch dann entfernt, wenn
 * die Anfrage über jsonOut()/exit vorzeitig endet (finally läuft dann nicht).
 */
final class UploadPruefung
{
    public const MB = 1024 * 1024;

    /** Endungen, die nie abgelegt werden (Server-Ausführung, Skripte, Programme). */
    public const GESPERRTE_ENDUNGEN = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'shtml', 'cgi', 'fcgi',
        'pl', 'py', 'rb', 'sh', 'bash', 'htaccess', 'htpasswd', 'asp', 'aspx', 'jsp',
        'exe', 'com', 'scr', 'bat', 'cmd', 'ps1', 'vbs', 'msi', 'dll',
    ];

    /** Vom Webserver ausführbare Endungen – auch als Zwischenendung („bild.php.jpg“) gesperrt. */
    private const SERVER_ENDUNGEN = [
        'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'shtml', 'cgi', 'fcgi',
        'asp', 'aspx', 'jsp',
    ];

    /** Nur Rasterbilder (kein SVG – kann Skripte enthalten); MIME → Endung. */
    public const RASTERBILDER = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif',
        'image/bmp' => 'bmp', 'image/x-ms-bmp' => 'bmp', 'image/tiff' => 'tiff',
    ];

    /** Inhaltstypen, die nie angenommen werden – egal unter welcher Endung. */
    private const GEFAEHRLICHE_MIMES = [
        'text/x-php', 'application/x-php', 'application/x-httpd-php',
        'application/x-executable', 'application/x-pie-executable', 'application/x-sharedlib',
        'application/x-dosexec', 'application/x-msdownload', 'application/x-mach-binary', 'application/x-elf',
    ];

    /** Endungen mit eindeutigem Format: Inhalt muss dazu passen. */
    private const ENDUNG_MIMES = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'jpe' => ['image/jpeg'],
        'png' => ['image/png'], 'gif' => ['image/gif'], 'webp' => ['image/webp'],
        'bmp' => ['image/bmp', 'image/x-ms-bmp'], 'tif' => ['image/tiff'], 'tiff' => ['image/tiff'],
        'pdf' => ['application/pdf'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
    ];

    /** @var array<string, true> */
    private static array $tempDateien = [];
    private static bool $aufraeumenRegistriert = false;

    /**
     * Prüft einen Eintrag aus $_FILES.
     *
     * @param list<string>|null $erlaubteMimes null = jeder nicht gefährliche Inhalt
     * @return array{pfad:string,name:string,endung:string,mime:string,groesse:int}
     */
    public static function datei(mixed $f, int $maxBytes, ?array $erlaubteMimes = null, bool $endungPflicht = true): array
    {
        if (!is_array($f) || !isset($f['tmp_name'], $f['error'])) {
            throw new UploadFehler('Keine Datei hochgeladen.');
        }
        if (is_array($f['tmp_name'])) {
            throw new UploadFehler('Bitte je Feld genau eine Datei senden.');
        }
        $fehler = (int)$f['error'];
        if ($fehler === UPLOAD_ERR_INI_SIZE || $fehler === UPLOAD_ERR_FORM_SIZE) {
            throw new UploadFehler('Datei zu groß (max. ' . self::mbText($maxBytes) . ').', 413);
        }
        if ($fehler === UPLOAD_ERR_NO_FILE) throw new UploadFehler('Keine Datei hochgeladen.');
        if ($fehler !== UPLOAD_ERR_OK) throw new UploadFehler('Upload-Fehler (Code ' . $fehler . ').');

        $pfad = (string)$f['tmp_name'];
        if ($pfad === '' || !is_uploaded_file($pfad)) throw new UploadFehler('Keine gültige Datei hochgeladen.');
        $groesse = (int)(filesize($pfad) ?: 0);
        if ($groesse > $maxBytes) throw new UploadFehler('Datei zu groß (max. ' . self::mbText($maxBytes) . ').', 413);

        $name = self::originalName((string)($f['name'] ?? ''));
        $endung = self::endung($name);
        self::endungPruefen($name, $endung, $endungPflicht);
        $mime = self::mimeDatei($pfad);
        self::inhaltPruefen($mime, $endung, $erlaubteMimes, $groesse);
        return ['pfad' => $pfad, 'name' => $name, 'endung' => $endung, 'mime' => $mime, 'groesse' => $groesse];
    }

    /**
     * Prüft intern übermittelte Binärdaten (z. B. erzeugte PDFs aus dem Browser).
     *
     * @param list<string>|null $erlaubteMimes
     * @return array{name:string,endung:string,mime:string,groesse:int}
     */
    public static function inhalt(string $bin, string $name, int $maxBytes, ?array $erlaubteMimes = null, bool $endungPflicht = true): array
    {
        $groesse = strlen($bin);
        if ($groesse === 0) throw new UploadFehler('Leere Datei.');
        if ($groesse > $maxBytes) throw new UploadFehler('Datei zu groß (max. ' . self::mbText($maxBytes) . ').', 413);
        $name = self::originalName($name);
        $endung = self::endung($name);
        self::endungPruefen($name, $endung, $endungPflicht);
        $mime = self::mimeInhalt($bin);
        self::inhaltPruefen($mime, $endung, $erlaubteMimes, $groesse);
        return ['name' => $name, 'endung' => $endung, 'mime' => $mime, 'groesse' => $groesse];
    }

    /** Strikte Base64-Dekodierung mit Größenprüfung vor dem Dekodieren (kein Speicher für übergroße Daten). */
    public static function base64(string $daten, int $maxBytes): string
    {
        if (str_starts_with($daten, 'data:') && ($komma = strpos($daten, ',')) !== false) {
            $daten = substr($daten, $komma + 1);
        }
        if (strlen($daten) > (int)ceil($maxBytes / 3) * 4 + 4) {
            throw new UploadFehler('Datei zu groß (max. ' . self::mbText($maxBytes) . ').', 413);
        }
        $bin = base64_decode($daten, true);
        if ($bin === false || $bin === '') throw new UploadFehler('Ungültige Dateidaten.');
        return $bin;
    }

    /** Sicherer Ablagename: keine Pfadanteile, keine versteckten Dateien, begrenzte Länge. */
    public static function dateiname(string $name, string $ersatz = 'datei'): string
    {
        $name = self::originalName($name);
        $name = (string)preg_replace('/[^a-zA-Z0-9äöüÄÖÜß._\-]/u', '_', $name);
        $name = (string)preg_replace('/\.{2,}/', '.', $name);
        $name = ltrim($name, '.');
        if ($name === '' || trim($name, '_.') === '') $name = $ersatz;
        if (mb_strlen($name) > 180) {
            $endung = self::endung($name);
            $stamm = mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 170);
            $name = $endung === '' ? $stamm : $stamm . '.' . $endung;
        }
        return $name;
    }

    /** Pfad liegt (nach Auflösung von Symlinks/..) innerhalb von $basis; Zieldatei darf noch fehlen. */
    public static function innerhalb(string $pfad, string $basis): bool
    {
        $realBasis = realpath($basis);
        if ($realBasis === false) return false;
        $real = realpath($pfad);
        if ($real === false) {
            $ordner = realpath(dirname($pfad));
            $datei = basename($pfad);
            if ($ordner === false || $datei === '' || $datei === '.' || $datei === '..') return false;
            $real = $ordner . DIRECTORY_SEPARATOR . $datei;
        }
        $realBasis = rtrim($realBasis, '/\\') . DIRECTORY_SEPARATOR;
        return str_starts_with($real . DIRECTORY_SEPARATOR, $realBasis) && $real !== rtrim($realBasis, '/\\');
    }

    /** Wirft, wenn $pfad außerhalb von $basis liegt. */
    public static function zielPruefen(string $pfad, string $basis): string
    {
        if (!self::innerhalb($pfad, $basis)) throw new UploadFehler('Ungültiger Ablageort.');
        return $pfad;
    }

    /**
     * Optionales Gesamtkontingent für Projektdateien und Wissenssammlung
     * (BK_UPLOAD_KONTINGENT_MB, 0/leer = unbegrenzt).
     */
    public static function kontingentPruefen(string $basis, int $neueBytes): void
    {
        $mb = (int)(getenv('BK_UPLOAD_KONTINGENT_MB') ?: 0);
        if ($mb <= 0 || !is_dir($basis)) return;
        $belegt = 0;
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($basis, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $datei) {
            if ($datei instanceof \SplFileInfo && $datei->isFile()) $belegt += (int)$datei->getSize();
        }
        if ($belegt + $neueBytes > $mb * self::MB) {
            throw new UploadFehler('Speicherkontingent für Dateien erschöpft (' . $mb . ' MB). Bitte alte Dateien entfernen oder den Administrator fragen.', 413);
        }
    }

    /**
     * Prüft ein hochgeladenes ZIP vor dem Entpacken (Zip-Bomben-Schutz).
     */
    public static function zipPruefen(\ZipArchive $zip, int $maxEintraege, int $maxEntpackt): void
    {
        if ($zip->numFiles > $maxEintraege) {
            throw new UploadFehler('ZIP enthält zu viele Dateien (max. ' . $maxEintraege . ').');
        }
        $summe = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $summe += is_array($stat) ? (int)$stat['size'] : 0;
            if ($summe > $maxEntpackt) {
                throw new UploadFehler('ZIP ist entpackt zu groß (max. ' . self::mbText($maxEntpackt) . ').', 413);
            }
        }
    }

    /** Temp-Datei im System-Temp, die spätestens am Anfrageende gelöscht wird. */
    public static function tempDatei(string $praefix, string $endung = ''): string
    {
        $praefix = (string)preg_replace('/[^a-z0-9_]/i', '', $praefix) ?: 'bk';
        $endung = (string)preg_replace('/[^a-z0-9]/i', '', $endung);
        $pfad = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . $praefix . '_' . bin2hex(random_bytes(8))
            . ($endung !== '' ? '.' . $endung : '');
        self::tempMerken($pfad);
        return $pfad;
    }

    /** Vorhandene Temp-Datei zum Aufräumen am Anfrageende vormerken. */
    public static function tempMerken(string $pfad): void
    {
        self::$tempDateien[$pfad] = true;
        if (!self::$aufraeumenRegistriert) {
            self::$aufraeumenRegistriert = true;
            register_shutdown_function([self::class, 'tempAufraeumen']);
        }
    }

    /** Löscht alle vorgemerkten Temp-Dateien (auch nach exit/Abbruch der Verbindung). */
    public static function tempAufraeumen(): void
    {
        foreach (array_keys(self::$tempDateien) as $pfad) {
            if (is_file($pfad)) @unlink($pfad);
            unset(self::$tempDateien[$pfad]);
        }
    }

    public static function mimeDatei(string $pfad): string
    {
        if (!class_exists(\finfo::class)) return '';
        try {
            return (string)((new \finfo(FILEINFO_MIME_TYPE))->file($pfad) ?: '');
        } catch (\Throwable) {
            return '';
        }
    }

    public static function mimeInhalt(string $bin): string
    {
        if (!class_exists(\finfo::class)) return '';
        try {
            return (string)((new \finfo(FILEINFO_MIME_TYPE))->buffer($bin) ?: '');
        } catch (\Throwable) {
            return '';
        }
    }

    public static function endung(string $name): string
    {
        return mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));
    }

    private static function originalName(string $name): string
    {
        $name = str_replace(["\0", "\r", "\n"], '', $name);
        return trim(basename(str_replace('\\', '/', $name)));
    }

    private static function endungPruefen(string $name, string $endung, bool $pflicht): void
    {
        if ($pflicht && $endung === '') throw new UploadFehler('Datei ohne Endung ist nicht erlaubt.');
        if ($endung !== '' && in_array($endung, self::GESPERRTE_ENDUNGEN, true)) {
            throw new UploadFehler('Dieser Dateityp ist nicht erlaubt.');
        }
        // Mehrfachendungen wie „bild.php.jpg“ würden bei Apache-AddHandler ausgeführt.
        foreach (array_slice(explode('.', mb_strtolower($name)), 1) as $teil) {
            if (in_array($teil, self::SERVER_ENDUNGEN, true)) throw new UploadFehler('Dieser Dateityp ist nicht erlaubt.');
        }
        if (str_starts_with(mb_strtolower($name), '.ht') || in_array(mb_strtolower($name), ['.user.ini', 'user.ini', 'php.ini'], true)) throw new UploadFehler('Dieser Dateityp ist nicht erlaubt.');
    }

    /** @param list<string>|null $erlaubteMimes */
    private static function inhaltPruefen(string $mime, string $endung, ?array $erlaubteMimes, int $groesse): void
    {
        if ($mime !== '' && in_array($mime, self::GEFAEHRLICHE_MIMES, true)) {
            throw new UploadFehler('Dieser Dateiinhalt ist nicht erlaubt.');
        }
        if ($erlaubteMimes !== null) {
            // Ohne ext-fileinfo bleibt nur die Endung als Anhaltspunkt.
            $pruef = $mime !== '' ? $mime : (self::ENDUNG_MIMES[$endung][0] ?? '');
            if (!in_array($pruef, $erlaubteMimes, true)) {
                throw new UploadFehler('Dateityp nicht erlaubt.');
            }
        }
        // Unbestimmter Binärinhalt (z. B. leicht beschädigtes PDF) ist kein Typwechsel und bleibt erlaubt.
        if ($mime !== '' && $mime !== 'application/octet-stream' && $groesse > 0 && isset(self::ENDUNG_MIMES[$endung]) && !in_array($mime, self::ENDUNG_MIMES[$endung], true)) {
            throw new UploadFehler('Dateiinhalt passt nicht zur Endung .' . $endung . '.');
        }
    }

    private static function mbText(int $bytes): string
    {
        $mb = $bytes / self::MB;
        return ($mb >= 1 ? rtrim(rtrim(number_format($mb, 1, ',', ''), '0'), ',') : '< 1') . ' MB';
    }
}
