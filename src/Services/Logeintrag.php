<?php

declare(strict_types=1);

namespace App\Services;

/**
 * AP-17: Strukturierte Logeinträge mit Request-/Correlation-ID.
 *
 * Ausgabe weiter über error_log() (gleicher Kanal wie bisher, Fallback bleibt): Standard Schlüssel/Wert-Text
 * `[quelle][req <id>] ereignis stufe=… schluessel=wert …`, mit BK_LOG_FORMAT=json eine JSON-Zeile je Eintrag
 * (für Log-Sammler wie Loki/Promtail, Vector, Fluent Bit über das Docker-Log).
 *
 * Maskierung: Felder mit sensiblen Namen (Passwort, Token, Schlüssel, Cookie, E-Mail …) werden nie ausgegeben;
 * in Texten werden Bearer-/Zugangsdaten, Zugangsdaten in URLs, E-Mail-Adressen, IBANs, lange Geheimnis-Zeichenketten
 * und absolute Pfade ersetzt. Steuerzeichen werden entwertet (keine Log-Injektion), Werte auf 1000 Zeichen gekürzt.
 */
final class Logeintrag
{
    public const FORMATE = ['text', 'json'];
    private const MAX_LAENGE = 1000;
    /** Kennungen der App (Auftrag, Lauf, Request) – sehen wie lange Zufallswerte aus, sind aber zur Rückverfolgung nötig. */
    private const KENNUNG_SCHLUESSEL = '/^(auftrag|lauf|id|requestId|auftragId|laufId)$/';
    private const SENSIBLE_SCHLUESSEL = '/pass|pwd|secret|geheim|token|schluessel|apikey|api_key|key$|auth|cookie|session|iban|mail|telefon|phone/i';

    public static function fehler(string $quelle, string $ereignis, array $felder = []): void
    {
        self::schreiben('fehler', $quelle, $ereignis, $felder);
    }

    public static function warnung(string $quelle, string $ereignis, array $felder = []): void
    {
        self::schreiben('warnung', $quelle, $ereignis, $felder);
    }

    public static function info(string $quelle, string $ereignis, array $felder = []): void
    {
        self::schreiben('info', $quelle, $ereignis, $felder);
    }

    /** Ausnahme mit Klasse, bereinigter Meldung und Ort relativ zur Installation. */
    public static function ausnahme(string $quelle, string $ereignis, \Throwable $e, array $felder = []): void
    {
        self::fehler($quelle, $ereignis, $felder + [
            'klasse'  => $e::class,
            'meldung' => $e->getMessage(),
            'ort'     => self::ort($e),
        ]);
    }

    /** @param array<string,mixed> $felder */
    public static function schreiben(string $stufe, string $quelle, string $ereignis, array $felder = []): void
    {
        error_log(self::zeile($stufe, $quelle, $ereignis, $felder, self::format()));
    }

    public static function format(): string
    {
        $wert = strtolower(trim((string)getenv('BK_LOG_FORMAT')));
        return in_array($wert, self::FORMATE, true) ? $wert : 'text';
    }

    /** @param array<string,mixed> $felder */
    public static function zeile(string $stufe, string $quelle, string $ereignis, array $felder, string $format = 'text'): string
    {
        $quelle = self::name($quelle);
        $ereignis = self::name($ereignis);
        $requestId = RequestKontext::id();
        $felder = self::maskieren($felder);

        if ($format === 'json') {
            $eintrag = ['zeit' => date('c'), 'stufe' => $stufe, 'quelle' => $quelle, 'ereignis' => $ereignis];
            if ($requestId !== '') {
                $eintrag['requestId'] = $requestId;
            }
            if (RequestKontext::aktion() !== '') {
                $eintrag['aktion'] = RequestKontext::aktion();
            }
            return (string)json_encode($eintrag + $felder, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        }

        $zeile = '[' . $quelle . ']' . ($requestId !== '' ? "[req {$requestId}]" : '') . ' ' . $ereignis . ' stufe=' . $stufe;
        foreach ($felder as $schluessel => $wert) {
            $text = is_scalar($wert) || $wert === null ? self::skalar($wert) : (string)json_encode($wert, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $zeile .= ' ' . $schluessel . '=' . (preg_match('/^[^\s"=]+$/u', $text) ? $text : '"' . str_replace('"', '\"', $text) . '"');
        }
        return $zeile;
    }

    /**
     * @param array<array-key,mixed> $felder
     * @return array<string,mixed>
     */
    public static function maskieren(array $felder, int $tiefe = 0): array
    {
        $aus = [];
        foreach ($felder as $schluessel => $wert) {
            $schluessel = self::name((string)$schluessel);
            if ($schluessel === 'ort' && is_string($wert) && preg_match('~^[\w./-]+:\d+$~', $wert)) {
                $aus[$schluessel] = $wert;
            } elseif (is_string($wert) && preg_match(self::KENNUNG_SCHLUESSEL, $schluessel) && preg_match('/^[A-Za-z0-9_-]{1,64}$/', $wert)) {
                $aus[$schluessel] = $wert;
            } elseif (preg_match(self::SENSIBLE_SCHLUESSEL, $schluessel)) {
                $aus[$schluessel] = '***';
            } elseif (is_array($wert)) {
                $aus[$schluessel] = $tiefe < 3 ? self::maskieren($wert, $tiefe + 1) : '…';
            } elseif (is_string($wert)) {
                $aus[$schluessel] = self::text($wert);
            } elseif (is_scalar($wert) || $wert === null) {
                $aus[$schluessel] = $wert;
            } else {
                $aus[$schluessel] = get_debug_type($wert);
            }
        }
        return $aus;
    }

    /** Freitext (z. B. Ausnahme-Meldung) von Zugangsdaten, Kundendaten, Pfaden und Steuerzeichen befreien. */
    public static function text(string $text): string
    {
        $text = Fehlerausgabe::bereinigen($text);
        $muster = [
            '/\bBearer\s+[^\s"\',;]+/i'                                                   => 'Bearer ***',
            '/\b(pass(?:wor[dt])?|pwd|secret|token|api[_-]?key|key|auth\w*)(\s*[=:]\s*)("?)[^\s"\'&,;]+/i' => '$1$2$3***',
            '#(://)[^/\s:@]+:[^/\s@]+@#'                                                   => '$1***@',
            '/[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/'                             => '[E-Mail]',
            '/\b[A-Z]{2}\d{2}(?: ?[A-Z0-9]{4}){3,7}(?: ?[A-Z0-9]{1,3})?\b/'                => '[IBAN]',
            '/\b(?=[A-Za-z0-9_+-]*\d)(?=[A-Za-z0-9_+-]*[A-Za-z])[A-Za-z0-9_+-]{32,}={0,2}/'  => '[Geheimnis]',
        ];
        $text = (string)preg_replace(array_keys($muster), array_values($muster), $text);
        $text = (string)preg_replace_callback('/[\x00-\x1F\x7F]/', static fn(array $m): string => match ($m[0]) {
            "\n" => '\n', "\r" => '\r', "\t" => '\t', default => sprintf('\x%02X', ord($m[0])),
        }, $text);
        return mb_strlen($text) > self::MAX_LAENGE ? mb_substr($text, 0, self::MAX_LAENGE) . '…' : $text;
    }

    private static function ort(\Throwable $e): string
    {
        $datei = str_replace('\\', '/', $e->getFile());
        $wurzel = defined('APP_ROOT') ? rtrim(str_replace('\\', '/', (string)constant('APP_ROOT')), '/') . '/' : '';
        if ($wurzel !== '' && str_starts_with($datei, $wurzel)) {
            $datei = substr($datei, strlen($wurzel));
        } else {
            $datei = basename($datei);
        }
        return $datei . ':' . $e->getLine();
    }

    private static function name(string $name): string
    {
        $name = (string)preg_replace('/[^A-Za-z0-9_.:-]+/', '_', $name);
        return $name === '' ? 'unbekannt' : substr($name, 0, 64);
    }

    private static function skalar(mixed $wert): string
    {
        return match (true) {
            $wert === null  => 'null',
            is_bool($wert)  => $wert ? 'true' : 'false',
            default         => (string)$wert,
        };
    }
}
