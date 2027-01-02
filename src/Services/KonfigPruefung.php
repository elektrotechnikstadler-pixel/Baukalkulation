<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Prüft die Umgebungsvariablen der App beim Start (AP-23, `bin/console config:check`).
 *
 * Fehler = die App würde später sicher scheitern (Start abbrechen); Warnung = Wert wird ignoriert oder
 * schwächt die Sicherheit (Start läuft weiter, damit bestehende Instanzen nach dem Update nicht stehen).
 * Meldungen nennen nie den Wert einer Variable.
 */
final class KonfigPruefung
{
    /**
     * Alle Variablen, die der PHP-Code liest (Wächter: tests/Unit/KonfigPruefungTest), dokumentiert in docs/konfiguration.md.
     * typ: text|geheim|ganzzahl|auswahl|bool|pfad|datei|programm|ip_liste|repo|schluessel|test
     * @var array<string,array{typ:string,min?:int,max?:int,werte?:list<string>,mindestlaenge?:int}>
     */
    public const VARIABLEN = [
        'BK_DATA_DIR'                    => ['typ' => 'pfad'],
        'BK_DB_DRIVER'                   => ['typ' => 'auswahl', 'werte' => ['sqlite', 'pgsql']],
        'BK_DB_HOST'                     => ['typ' => 'text'],
        'BK_DB_PORT'                     => ['typ' => 'ganzzahl', 'min' => 1, 'max' => 65535],
        'BK_DB_NAME'                     => ['typ' => 'text'],
        'BK_DB_USER'                     => ['typ' => 'text'],
        'BK_DB_PASSWORD'                 => ['typ' => 'geheim'],
        'BK_DB_PASSWORD_FILE'            => ['typ' => 'datei'],
        'BK_SECRET_KEY'                  => ['typ' => 'schluessel'],
        'BK_SYSTEMADMIN_PASSWORD'        => ['typ' => 'geheim', 'mindestlaenge' => 12],
        'BK_BACKUP_PASSWORD'             => ['typ' => 'geheim', 'mindestlaenge' => 12],
        'BK_TRUSTED_PROXIES'             => ['typ' => 'ip_liste'],
        'BK_LOGIN_IP_MAX'                => ['typ' => 'ganzzahl', 'min' => 1],
        'BK_LOGIN_IP_FENSTER'            => ['typ' => 'ganzzahl', 'min' => 1],
        'BK_LOGIN_KONTO_MAX'             => ['typ' => 'ganzzahl', 'min' => 1],
        'BK_LOGIN_KONTO_SPERRE'          => ['typ' => 'ganzzahl', 'min' => 1],
        'BK_CSRF_PRUEFUNG'               => ['typ' => 'auswahl', 'werte' => ['melden']],
        'BK_UPLOAD_KONTINGENT_MB'        => ['typ' => 'ganzzahl', 'min' => 0],
        'BK_OCI_HOOK_FENSTER'            => ['typ' => 'ganzzahl', 'min' => 1],
        'BK_HINTERGRUND_PARALLEL'        => ['typ' => 'ganzzahl', 'min' => 1, 'max' => 8],
        'BK_HINTERGRUND_SPEICHER_MB'     => ['typ' => 'ganzzahl', 'min' => 64, 'max' => 4096],
        'BK_HINTERGRUND_WARTEZEIT_SEK'   => ['typ' => 'ganzzahl', 'min' => 0],
        'BK_HINTERGRUND_SOFORT'          => ['typ' => 'auswahl', 'werte' => ['0', '1']],
        'BK_METRICS_TOKEN'               => ['typ' => 'geheim', 'mindestlaenge' => 32],
        'BK_METRIK_LANGSAM_MS'           => ['typ' => 'ganzzahl', 'min' => 1],
        'BK_LOG_FORMAT'                  => ['typ' => 'auswahl', 'werte' => ['text', 'json']],
        'BK_UPDATE_REPO'                 => ['typ' => 'repo'],
        'BK_RCLONE_BIN'                  => ['typ' => 'programm'],
        'BK_PHP_BINARY'                  => ['typ' => 'programm'],
        'APP_ENABLE_OCR'                 => ['typ' => 'bool'],
        'APP_ENABLE_WHATSAPP'            => ['typ' => 'bool'],
        'BK_GEMINI_FAKE_DIR'             => ['typ' => 'test'],
        'BK_GEMINI_FAKE_VERZOEGERUNG_MS' => ['typ' => 'test'],
        'BK_LEXOFFICE_FAKE_DIR'          => ['typ' => 'test'],
        'BK_HINTERGRUND_TESTAUFGABEN'    => ['typ' => 'test'],
    ];

    /** @var list<array{variable:string,stufe:'fehler'|'warnung',meldung:string}> */
    private array $befunde = [];

    /** @var \Closure(string):bool */
    private \Closure $extGeladen;

    /**
     * @param array<string,string>       $env        Umgebung (nur die Schlüssel aus VARIABLEN werden gelesen)
     * @param (callable(string):bool)|null $extGeladen für Tests ersetzbar, Standard extension_loaded()
     */
    public function __construct(
        private readonly array $env,
        private readonly string $dataDir,
        ?callable $extGeladen = null,
    ) {
        $this->extGeladen = \Closure::fromCallable($extGeladen ?? 'extension_loaded');
    }

    public static function ausUmgebung(string $dataDir): self
    {
        $env = [];
        foreach (array_keys(self::VARIABLEN) as $name) {
            $wert = getenv($name);
            if (is_string($wert)) {
                $env[$name] = $wert;
            }
        }
        return new self($env, $dataDir);
    }

    /** @return list<array{variable:string,stufe:'fehler'|'warnung',meldung:string}> */
    public function pruefen(): array
    {
        $this->befunde = [];
        foreach (self::VARIABLEN as $name => $regel) {
            $wert = $this->wert($name);
            if ($wert !== '') {
                $this->einzeln($name, $wert, $regel);
            }
        }
        $this->datenbank();
        $this->datenverzeichnis();
        $this->erweiterungen();
        return $this->befunde;
    }

    /** @param list<array{variable:string,stufe:string,meldung:string}> $befunde */
    public static function hatFehler(array $befunde): bool
    {
        foreach ($befunde as $befund) {
            if ($befund['stufe'] === 'fehler') {
                return true;
            }
        }
        return false;
    }

    private function wert(string $name): string
    {
        return trim($this->env[$name] ?? '');
    }

    /** @param array{typ:string,min?:int,max?:int,werte?:list<string>,mindestlaenge?:int} $regel */
    private function einzeln(string $name, string $wert, array $regel): void
    {
        switch ($regel['typ']) {
            case 'ganzzahl':
                $min = $regel['min'] ?? 0;
                $max = $regel['max'] ?? null;
                if (!ctype_digit($wert) || (int)$wert < $min || ($max !== null && (int)$wert > $max)) {
                    $bereich = $max === null ? "ab {$min}" : "{$min} bis {$max}";
                    $this->warnung($name, "keine ganze Zahl {$bereich} – der Standardwert bzw. die nächste Grenze gilt.");
                }
                break;
            case 'auswahl':
                $werte = $regel['werte'] ?? [];
                if (!in_array(strtolower($wert), $werte, true)) {
                    $text = 'erlaubt: ' . implode(', ', $werte) . ($name === 'BK_CSRF_PRUEFUNG' ? ' oder leer' : '');
                    $name === 'BK_DB_DRIVER'
                        ? $this->fehler($name, "nicht unterstützt ({$text}).")
                        : $this->warnung($name, "unbekannter Wert wird ignoriert ({$text}).");
                } elseif ($name === 'BK_CSRF_PRUEFUNG') {
                    $this->warnung($name, 'CSRF-Prüfung nur protokollierend – nur als Übergang für ältere Clients verwenden.');
                }
                break;
            case 'bool':
                if (!in_array(strtolower($wert), ['true', 'false'], true)) {
                    $this->warnung($name, 'erwartet true oder false.');
                }
                break;
            case 'geheim':
                $min = $regel['mindestlaenge'] ?? 0;
                if (mb_strlen($wert) < $min) {
                    match ($name) {
                        'BK_SYSTEMADMIN_PASSWORD' => $this->fehler($name, "muss mindestens {$min} Zeichen lang sein."),
                        'BK_METRICS_TOKEN'        => $this->warnung($name, "kürzer als {$min} Zeichen – Metrik-Export bleibt aus."),
                        default                   => $this->warnung($name, "kürzer als {$min} Zeichen – schwach."),
                    };
                }
                break;
            case 'schluessel':
                $roh = base64_decode($wert, true);
                if ($roh === false || strlen($roh) !== 32) {
                    $this->fehler($name, 'muss 32 Byte lang und base64-kodiert sein (z. B. openssl rand -base64 32).');
                }
                break;
            case 'datei':
                if (!is_file($wert) || !is_readable($wert)) {
                    $this->fehler($name, 'Datei nicht vorhanden oder nicht lesbar.');
                } elseif (self::fuerAlleLesbar($wert)) {
                    $this->warnung($name, 'Datei ist für alle Benutzer lesbar (chmod 600/640 empfohlen).');
                }
                break;
            case 'programm':
                if (!is_file($wert) || !is_executable($wert)) {
                    $this->warnung($name, 'Programm nicht gefunden oder nicht ausführbar.');
                }
                break;
            case 'ip_liste':
                foreach (array_filter(array_map('trim', explode(',', $wert)), static fn(string $e): bool => $e !== '') as $eintrag) {
                    if (!self::ipOderNetz($eintrag)) {
                        $this->warnung($name, 'enthält einen Eintrag, der keine IP-Adresse und kein CIDR-Netz ist – er wird ignoriert.');
                        break;
                    }
                }
                break;
            case 'repo':
                if (!(new UpdatePruefung($wert, ''))->repoGueltig()) {
                    $this->warnung($name, 'erwartet owner/name – Updateprüfung bleibt aus.');
                }
                break;
            case 'test':
                $this->warnung($name, 'nur für automatische Tests gedacht – im Produktivbetrieb entfernen.');
                break;
        }
    }

    private function datenbank(): void
    {
        if (strtolower($this->wert('BK_DB_DRIVER')) !== 'pgsql') {
            return;
        }
        $hatPasswort = $this->wert('BK_DB_PASSWORD') !== '';
        $hatDatei = $this->wert('BK_DB_PASSWORD_FILE') !== '';
        if ($hatPasswort && $hatDatei) {
            $this->warnung('BK_DB_PASSWORD', 'BK_DB_PASSWORD und BK_DB_PASSWORD_FILE gesetzt – die Datei gilt.');
        } elseif (!$hatPasswort && !$hatDatei) {
            $this->warnung('BK_DB_PASSWORD_FILE', 'PostgreSQL ohne Passwort – nur bei Vertrauensanmeldung (trust/peer) möglich.');
        }
        foreach (['BK_DB_HOST', 'BK_DB_NAME', 'BK_DB_USER'] as $name) {
            if ($this->wert($name) === '') {
                $this->warnung($name, 'nicht gesetzt – Standardwert wird verwendet.');
            }
        }
    }

    private function datenverzeichnis(): void
    {
        $dir = rtrim($this->dataDir, '/\\');
        $vorhanden = is_dir($dir);
        $pruefen = $vorhanden ? $dir : dirname($dir);
        if (!is_dir($pruefen) || !is_writable($pruefen)) {
            $this->fehler('BK_DATA_DIR', $vorhanden ? 'Datenverzeichnis ist nicht beschreibbar.' : 'Datenverzeichnis fehlt und kann nicht angelegt werden.');
            return;
        }
        $schluessel = $dir . DIRECTORY_SEPARATOR . 'secret.key';
        if ($this->wert('BK_SECRET_KEY') === '' && is_file($schluessel) && self::fuerAlleLesbar($schluessel)) {
            $this->warnung('BK_SECRET_KEY', 'secret.key im Datenverzeichnis ist für alle Benutzer lesbar (chmod 600 empfohlen).');
        }
    }

    private function erweiterungen(): void
    {
        $treiber = strtolower($this->wert('BK_DB_DRIVER')) === 'pgsql' ? 'pdo_pgsql' : 'pdo_sqlite';
        foreach ([$treiber, 'sodium', 'mbstring'] as $ext) {
            if (!($this->extGeladen)($ext)) {
                $this->fehler($ext === $treiber ? 'BK_DB_DRIVER' : 'PHP', "PHP-Erweiterung {$ext} fehlt.");
            }
        }
    }

    private static function fuerAlleLesbar(string $pfad): bool
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            return false; // Windows kennt keine Unix-Rechte
        }
        $rechte = fileperms($pfad);
        return $rechte !== false && ($rechte & 0o004) !== 0;
    }

    private static function ipOderNetz(string $eintrag): bool
    {
        [$ip, $maske] = array_pad(explode('/', $eintrag, 2), 2, null);
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        if ($maske === null) {
            return true;
        }
        $max = str_contains($ip, ':') ? 128 : 32;
        return ctype_digit($maske) && (int)$maske <= $max;
    }

    private function fehler(string $variable, string $meldung): void
    {
        $this->befunde[] = ['variable' => $variable, 'stufe' => 'fehler', 'meldung' => $meldung];
    }

    private function warnung(string $variable, string $meldung): void
    {
        $this->befunde[] = ['variable' => $variable, 'stufe' => 'warnung', 'meldung' => $meldung];
    }
}
