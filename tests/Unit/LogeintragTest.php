<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Logeintrag;
use App\Services\RequestKontext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** AP-17: strukturierte Logzeilen mit Request-ID, ohne Zugangs- oder Kundendaten. */
final class LogeintragTest extends TestCase
{
    protected function setUp(): void
    {
        RequestKontext::fortsetzen('req-test-0001', 'system_planer');
    }

    protected function tearDown(): void
    {
        RequestKontext::zuruecksetzen();
        putenv('BK_LOG_FORMAT');
    }

    public function testTextzeileNenntQuelleRequestIdUndFelder(): void
    {
        $zeile = Logeintrag::zeile('fehler', 'planer', 'sicherung_fehlgeschlagen', ['job' => 'sicherung', 'lauf' => 7, 'meldung' => 'Datei gesperrt']);
        self::assertSame('[planer][req req-test-0001] sicherung_fehlgeschlagen stufe=fehler job=sicherung lauf=7 meldung="Datei gesperrt"', $zeile);
    }

    public function testJsonZeileIstMaschinenlesbar(): void
    {
        putenv('BK_LOG_FORMAT=json');
        self::assertSame('json', Logeintrag::format());
        $daten = json_decode(Logeintrag::zeile('warnung', 'nas', 'abgleich', ['dauerMs' => 12], Logeintrag::format()), true);
        self::assertIsArray($daten);
        self::assertSame(['warnung', 'nas', 'abgleich', 'req-test-0001', 'system_planer', 12], [
            $daten['stufe'], $daten['quelle'], $daten['ereignis'], $daten['requestId'], $daten['aktion'], $daten['dauerMs'],
        ]);
        putenv('BK_LOG_FORMAT=xml');
        self::assertSame('text', Logeintrag::format(), 'unbekanntes Format fällt auf text zurück');
    }

    /** @return array<string, array{0: array<string,mixed>, 1: list<string>}> */
    public static function geheimeDaten(): array
    {
        return [
            'sensible Feldnamen'  => [['password' => 'Geheim-123', 'apiKey' => 'k-1', 'smtp_pass' => 'x', 'email' => 'a@b.de', 'session_id' => 's'], ['Geheim-123', 'k-1', 'a@b.de']],
            'verschachtelt'       => [['kontext' => ['token' => 'tok-999']], ['tok-999']],
            'Bearer im Text'      => [['meldung' => 'HTTP 401 Authorization: Bearer abc.def-ghi'], ['abc.def-ghi']],
            'Schlüssel=Wert'      => [['meldung' => 'Login fehlgeschlagen password=Hallo123 token: xyz789'], ['Hallo123', 'xyz789']],
            'URL mit Zugang'      => [['meldung' => 'connect smb://admin:Nas-Pw1@nas.local/share'], ['Nas-Pw1', 'admin:']],
            'E-Mail und IBAN'     => [['meldung' => 'Kunde max.mustermann@example.com, IBAN DE89 3704 0044 0532 0130 00'], ['max.mustermann@example.com', '0532 0130']],
            'langes Geheimnis'    => [['meldung' => 'Schlüssel zufall_Q7w2E9r4T1y8U3i6O0p5A2s7D9f abgelehnt'], ['Q7w2E9r4T1y8U3i6O0p5A2s7D9f']],
        ];
    }

    /** @param array<string,mixed> $felder @param list<string> $verboten */
    #[DataProvider('geheimeDaten')]
    public function testGeheimnisseUndKundendatenWerdenMaskiert(array $felder, array $verboten): void
    {
        foreach (['text', 'json'] as $format) {
            $zeile = Logeintrag::zeile('fehler', 'test', 'maskierung', $felder, $format);
            foreach ($verboten as $wert) {
                self::assertStringNotContainsString($wert, $zeile, $format);
            }
        }
    }

    public function testSteuerzeichenKoennenKeineZeilenEinschleusen(): void
    {
        $zeile = Logeintrag::zeile('info', 'test', 'eingabe', ['meldung' => "a\n[api][req gefaelscht] b\x07"]);
        self::assertStringNotContainsString("\n", $zeile);
        self::assertStringContainsString('a\n[api]', $zeile);
        self::assertStringContainsString('\x07', $zeile);
    }

    public function testAusnahmeNenntOrtRelativOhneAbsolutenPfad(): void
    {
        $log = tempnam(sys_get_temp_dir(), 'bk_log_');
        $alt = ini_set('error_log', (string) $log);
        try {
            Logeintrag::ausnahme('api', 'ausnahme', new \RuntimeException('Datei ' . sys_get_temp_dir() . '/x.db fehlt'));
        } finally {
            ini_set('error_log', $alt === false ? '' : $alt);
        }
        $inhalt = (string) file_get_contents((string) $log);
        unlink((string) $log);
        self::assertStringContainsString('[api][req req-test-0001] ausnahme stufe=fehler klasse=RuntimeException', $inhalt);
        self::assertMatchesRegularExpression('~ort=(tests/Unit/)?LogeintragTest\.php:\d+~', $inhalt);
        self::assertStringNotContainsString(sys_get_temp_dir() . '/x.db', $inhalt);
    }

    public function testKontextMitStelltVorherigeIdWiederHer(): void
    {
        $innen = RequestKontext::mit('auftrag-0000-0001', static fn(): string => RequestKontext::id());
        self::assertSame('auftrag-0000-0001', $innen);
        self::assertSame('req-test-0001', RequestKontext::id());
        self::assertSame('req-test-0001', RequestKontext::mit('', static fn(): string => RequestKontext::id()), 'leere ID: Kontext bleibt');
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', RequestKontext::fortsetzen('ungültig!', 'x'), 'ungültige ID: neue ID');
    }
}
