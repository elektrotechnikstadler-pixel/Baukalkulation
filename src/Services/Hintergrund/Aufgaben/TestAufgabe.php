<?php

declare(strict_types=1);

namespace App\Services\Hintergrund\Aufgaben;

use App\Services\Hintergrund\Aufgabe;
use App\Services\Hintergrund\AufgabeFehler;
use App\Services\Hintergrund\Fortschritt;

/** Nur mit BK_HINTERGRUND_TESTAUFGABEN=1 (Tests): steuerbares Verhalten für Wiederholung, Zeitlimit, Absturz. */
final class TestAufgabe implements Aufgabe
{
    public function zeitlimitSekunden(): int
    {
        return 3;
    }

    public function maxVersuche(): int
    {
        return 2;
    }

    public function ausfuehren(\PDO $db, array $payload, Fortschritt $fortschritt): array
    {
        $modus = (string)($payload['modus'] ?? 'ok');
        $fortschritt->melden(50, 'Test läuft');
        return match ($modus) {
            'fehler'       => throw new AufgabeFehler('test_fehler', 'Testfehler.'),
            'wiederholbar' => throw new AufgabeFehler('test_wiederholbar', 'Vorübergehender Testfehler.', true),
            'intern'       => throw new \RuntimeException('geheimes Detail /pfad/zur/db'),
            'absturz'      => exit(3),
            'kontext'      => ['requestId' => \App\Services\RequestKontext::id()],
            'schlafen'     => (static function (): array { sleep(30); return ['ok' => true]; })(),
            default        => ['ok' => true, 'echo' => (string)($payload['echo'] ?? '')],
        };
    }
}
