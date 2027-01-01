<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\CsrfSchutz;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** AP-02: Entscheidung, ob eine Anfrage ohne/mit CSRF-Token durchgelassen wird. */
final class CsrfSchutzTest extends TestCase
{
    protected function tearDown(): void
    {
        putenv('BK_CSRF_PRUEFUNG');
    }

    /** @return array<string,array{string,string,array<string,mixed>,array<string,mixed>,bool}> */
    public static function faelle(): array
    {
        $angemeldet = ['authenticated' => true, 'csrf_token' => str_repeat('ab12', 16)];
        $richtig = [CsrfSchutz::SERVER_KOPF => str_repeat('ab12', 16)];
        return [
            'GET ohne Token'                    => ['GET', 'load', $angemeldet, [], true],
            'HEAD ohne Token'                   => ['HEAD', 'load', $angemeldet, [], true],
            'POST ohne Token'                   => ['POST', 'save', $angemeldet, [], false],
            'DELETE ohne Token'                 => ['DELETE', 'save', $angemeldet, [], false],
            'POST mit Token'                    => ['post', 'save', $angemeldet, $richtig, true],
            'POST mit falschem Token'           => ['POST', 'save', $angemeldet, [CsrfSchutz::SERVER_KOPF => strrev(str_repeat('ab12', 16))], false],
            'POST leeres Token, leere Session'  => ['POST', 'save', ['authenticated' => true], [CsrfSchutz::SERVER_KOPF => ''], false],
            'nicht angemeldet'                  => ['POST', 'save', [], [], true],
            'Anmeldung ist Ausnahme'            => ['POST', 'login', $angemeldet, [], true],
            'Ersteinrichtung ist Ausnahme'      => ['POST', 'setup', $angemeldet, [], true],
            'OCI-Rückgabe ist Ausnahme'         => ['POST', 'oci_hook', $angemeldet, [], true],
            'Abmelden ist keine Ausnahme'       => ['POST', 'logout', $angemeldet, [], false],
        ];
    }

    /**
     * @param array<string,mixed> $session
     * @param array<string,mixed> $server
     */
    #[DataProvider('faelle')]
    public function testAnfrageErlaubt(string $methode, string $action, array $session, array $server, bool $erwartet): void
    {
        self::assertSame($erwartet, CsrfSchutz::anfrageErlaubt($methode, $action, $session, $server));
    }

    public function testNurMeldenPerUmgebungsvariable(): void
    {
        self::assertFalse(CsrfSchutz::nurMelden());
        putenv('BK_CSRF_PRUEFUNG= Melden ');
        self::assertTrue(CsrfSchutz::nurMelden());
        putenv('BK_CSRF_PRUEFUNG=an');
        self::assertFalse(CsrfSchutz::nurMelden());
    }
}
