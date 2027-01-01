<?php

declare(strict_types=1);

namespace App\Services\Hintergrund;

/** AP-06: Fortschrittsmeldung einer laufenden Aufgabe (gedrosselt, höchstens alle 0,5 s in die DB). */
final class Fortschritt
{
    private float $zuletzt = 0.0;

    public function __construct(private readonly \PDO $db, private readonly string $id) {}

    public function melden(int $prozent, string $text = ''): void
    {
        $jetzt = microtime(true);
        if ($prozent < 100 && $jetzt - $this->zuletzt < 0.5) {
            return;
        }
        $this->zuletzt = $jetzt;
        $this->db->prepare('UPDATE hintergrund_auftraege SET fortschritt = ?, fortschrittText = ?, aktualisiertAm = ? WHERE id = ?')
            ->execute([max(0, min(100, $prozent)), mb_substr($text, 0, 200), date('Y-m-d H:i:s'), $this->id]);
    }

    /** true, wenn der Auftraggeber abgebrochen hat – lange Aufgaben prüfen das zwischen Schritten. */
    public function abbruchAngefordert(): bool
    {
        $stmt = $this->db->prepare('SELECT abbrechen FROM hintergrund_auftraege WHERE id = ?');
        $stmt->execute([$this->id]);
        return (int)$stmt->fetchColumn() === 1;
    }
}
