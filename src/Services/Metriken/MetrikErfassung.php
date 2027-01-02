<?php

declare(strict_types=1);

namespace App\Services\Metriken;

/**
 * AP-16: Erfasst je API-Anfrage Gruppe, Status und Laufzeit sowie Anmeldeergebnisse und langsame Abfragen.
 * Alles wird im Speicher gesammelt und erst nach der Antwort (Shutdown) in einer Transaktion geschrieben;
 * Fehler dabei stören nie die Anfrage. Aktiv nur, wenn der Export konfiguriert ist (MetrikZugriff::aktiv()).
 */
final class MetrikErfassung
{
    /** Obergrenzen der Laufzeit-Klassen in Millisekunden. */
    public const KLASSEN_MS = [50, 100, 250, 500, 1000, 2500, 5000, 10000];

    public const ANMELDE_ERGEBNISSE = ['erfolg', 'fehlschlag', 'konto_gesperrt', 'ip_begrenzt', 'sperre_ausgeloest'];

    private static bool $beobachtet = false;
    private static int $langsam = 0;
    /** @var list<array{0:string,1:array<string,string>,2:int}> */
    private static array $schritte = [];

    public static function anfrageBeobachten(\PDO $db, string $gruppe, ?float $start = null): void
    {
        if (!MetrikZugriff::aktiv() || self::$beobachtet) {
            return;
        }
        self::$beobachtet = true;
        $start ??= (float)($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
        register_shutdown_function(static function () use ($db, $gruppe, $start): void {
            $status = (int)http_response_code();
            try {
                // Eine beim Abbruch offene Transaktion wird ohnehin verworfen; so gehen 5xx-Zähler nicht verloren.
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
            } catch (\Throwable $e) {
                error_log('[Metriken] Rollback fehlgeschlagen: ' . $e->getMessage());
            }
            self::schreiben($db, $gruppe, $status > 0 ? $status : 200, (microtime(true) - $start) * 1000);
        });
    }

    /** @param 'erfolg'|'fehlschlag'|'konto_gesperrt'|'ip_begrenzt'|'sperre_ausgeloest' $ergebnis */
    public static function anmeldung(string $ergebnis): void
    {
        if (self::$beobachtet) {
            self::$schritte[] = ['anmeldungen', ['ergebnis' => $ergebnis], 1];
        }
    }

    /** Wird von den Statement-Klassen nach jedem execute() gerufen. */
    public static function abfrage(float $start): void
    {
        if (self::$beobachtet && (microtime(true) - $start) * 1000 >= self::langsamSchwelleMs()) {
            self::$langsam++;
        }
    }

    public static function langsamSchwelleMs(): int
    {
        $wert = trim((string)getenv('BK_METRIK_LANGSAM_MS'));
        return ctype_digit($wert) && (int)$wert > 0 ? (int)$wert : 500;
    }

    public static function statusKlasse(int $status): string
    {
        return $status >= 100 && $status < 600 ? intdiv($status, 100) . 'xx' : 'andere';
    }

    public static function laufzeitKlasse(float $ms): string
    {
        foreach (self::KLASSEN_MS as $grenze) {
            if ($ms <= $grenze) {
                return (string)($grenze / 1000);
            }
        }
        return '+Inf';
    }

    /** @internal öffentlich für Tests */
    public static function schreiben(\PDO $db, string $gruppe, int $status, float $ms): void
    {
        $schritte = self::$schritte;
        $schritte[] = ['http_anfragen', ['gruppe' => $gruppe, 'status' => self::statusKlasse($status)], 1];
        $schritte[] = ['http_dauer_klasse', ['gruppe' => $gruppe, 'le' => self::laufzeitKlasse($ms)], 1];
        $schritte[] = ['http_dauer_ms_summe', ['gruppe' => $gruppe], (int)round($ms)];
        if (self::$langsam > 0) {
            $schritte[] = ['db_langsame_abfragen', [], self::$langsam];
        }
        self::$schritte = [];
        self::$langsam = 0;
        try {
            (new MetrikSpeicher($db))->erhoehen($schritte, time());
        } catch (\Throwable $e) {
            error_log('[Metriken] Zähler nicht geschrieben: ' . $e->getMessage());
        }
    }

    /** Nur für Tests. */
    public static function zuruecksetzen(): void
    {
        self::$beobachtet = false;
        self::$langsam = 0;
        self::$schritte = [];
    }
}
