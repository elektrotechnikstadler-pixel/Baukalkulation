<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ClientIp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** AP-01: Client-IP hinter Proxys – Kopfzeilen nur von vertrauenswürdigen Absendern. */
final class ClientIpTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('BK_TRUSTED_PROXIES');
    }

    /** @return array<string,array{array<string,string>,list<string>,string}> */
    public static function faelle(): array
    {
        $cf = ['172.18.0.0/16'];
        return [
            'lokale IP ohne Proxy'                        => [['REMOTE_ADDR' => '192.168.1.20'], [], '192.168.1.20'],
            'gefälschte Kopfzeilen ohne Proxy-Liste'      => [['REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '10.0.0.1', 'HTTP_CF_CONNECTING_IP' => '10.0.0.2'], [], '198.51.100.7'],
            'gefälschte Kopfzeilen von fremdem Absender'  => [['REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '10.0.0.1'], $cf, '198.51.100.7'],
            'Cloudflare-Tunnel: CF-Connecting-IP'         => [['REMOTE_ADDR' => '172.18.0.5', 'HTTP_CF_CONNECTING_IP' => '203.0.113.9', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9'], $cf, '203.0.113.9'],
            'Proxy: rechtester fremder XFF-Eintrag'       => [['REMOTE_ADDR' => '172.18.0.5', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 203.0.113.9, 172.18.0.3'], $cf, '203.0.113.9'],
            'Proxy ohne Kopfzeile → Proxy-IP'             => [['REMOTE_ADDR' => '172.18.0.5'], $cf, '172.18.0.5'],
            'Proxy mit ungültiger Kopfzeile'              => [['REMOTE_ADDR' => '172.18.0.5', 'HTTP_CF_CONNECTING_IP' => 'kein-ip', 'HTTP_X_FORWARDED_FOR' => 'x, y'], $cf, '172.18.0.5'],
            'IPv6-Proxy (CIDR)'                           => [['REMOTE_ADDR' => '2001:db8::10', 'HTTP_X_FORWARDED_FOR' => '2001:db8:1::77'], ['2001:db8::/64'], '2001:db8:1::77'],
            'einzelne Proxy-IP ohne Präfix'               => [['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.50'], ['127.0.0.1'], '203.0.113.50'],
            'fehlende REMOTE_ADDR'                        => [[], $cf, 'unknown'],
        ];
    }

    /**
     * @param array<string,string> $server
     * @param list<string>         $proxys
     */
    #[DataProvider('faelle')]
    public function testErmitteln(array $server, array $proxys, string $erwartet): void
    {
        $this->assertSame($erwartet, ClientIp::ermitteln($server, $proxys));
    }

    /** @return array<string,array{string,string,bool}> */
    public static function netze(): array
    {
        return [
            'im /16'                => ['172.18.44.1', '172.18.0.0/16', true],
            'außerhalb /16'         => ['172.19.0.1', '172.18.0.0/16', false],
            'Präfix nicht auf Byte' => ['10.0.0.200', '10.0.0.128/25', true],
            'knapp außerhalb /25'   => ['10.0.0.127', '10.0.0.128/25', false],
            'IPv4 gegen IPv6-Netz'  => ['10.0.0.1', '::/0', false],
            'ungültiges Netz'       => ['10.0.0.1', 'lan', false],
            'ungültiges Präfix'     => ['10.0.0.1', '10.0.0.0/40', false],
            'ungültige IP'          => ['x', '10.0.0.0/8', false],
        ];
    }

    #[DataProvider('netze')]
    public function testImNetz(string $ip, string $netz, bool $erwartet): void
    {
        $this->assertSame($erwartet, ClientIp::imNetz($ip, $netz));
    }

    public function testProxyListeAusUmgebung(): void
    {
        putenv('BK_TRUSTED_PROXIES= 172.18.0.0/16 ,, 127.0.0.1');

        $this->assertSame(['172.18.0.0/16', '127.0.0.1'], ClientIp::vertrauenswuerdigeProxys());
        $this->assertSame('203.0.113.9', ClientIp::ermitteln(['REMOTE_ADDR' => '172.18.0.5', 'HTTP_CF_CONNECTING_IP' => '203.0.113.9']));
    }
}
