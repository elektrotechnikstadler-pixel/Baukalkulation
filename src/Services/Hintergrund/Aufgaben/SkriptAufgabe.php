<?php

declare(strict_types=1);

namespace App\Services\Hintergrund\Aufgaben;

use App\Services\Hintergrund\Aufgabe;
use App\Services\Hintergrund\AufgabeFehler;
use App\Services\Hintergrund\ExternerProzess;
use App\Services\Hintergrund\Fortschritt;

/** Führt ein Wartungsskript (bisher synchron per exec() im Admin-Request) als begrenzten Kindprozess aus. */
final class SkriptAufgabe implements Aufgabe
{
    private const AUSGABE_MAX = 65_536;

    /** @param list<string> $skript Skriptpfad + Argumente (ohne PHP-Binärdatei) */
    public function __construct(private readonly array $skript, private readonly int $zeitlimit) {}

    public function zeitlimitSekunden(): int
    {
        return $this->zeitlimit;
    }

    public function maxVersuche(): int
    {
        return 1;
    }

    public function ausfuehren(\PDO $db, array $payload, Fortschritt $fortschritt): array
    {
        if (!is_file($this->skript[0])) {
            throw new AufgabeFehler('skript_fehlt', basename($this->skript[0]) . ' nicht gefunden (Installation unvollständig).');
        }
        $fortschritt->melden(5, 'Läuft …');
        // Eigenes Limit etwas unter dem des Auftrags, damit der Kindprozess sauber beendet und die Ausgabe gemeldet wird.
        $r = ExternerProzess::ausfuehren(
            [ExternerProzess::php(), ...$this->skript],
            max(5, $this->zeitlimit - 15),
            self::AUSGABE_MAX,
            null,
            dirname($this->skript[0]),
            static fn (): bool => $fortschritt->abbruchAngefordert(),
        );
        $ausgabe = rtrim($r['ausgabe'] . ($r['fehler'] !== '' ? "\n" . $r['fehler'] : ''));
        if ($r['abgebrochen']) {
            throw new AufgabeFehler('abgebrochen', 'Vom Benutzer abgebrochen.', false, ['output' => $ausgabe]);
        }
        if ($r['zeitUeberschritten']) {
            throw new AufgabeFehler('zeitlimit', 'Zeitlimit überschritten – der Vorgang wurde beendet.', false, ['output' => $ausgabe]);
        }
        if ($r['code'] !== 0) {
            throw new AufgabeFehler('exit_' . $r['code'], 'Der Vorgang ist mit Fehler beendet worden (Code ' . $r['code'] . ').', false, ['output' => $ausgabe]);
        }
        return ['ok' => true, 'output' => $ausgabe];
    }
}
