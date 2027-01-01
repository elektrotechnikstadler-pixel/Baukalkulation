<?php

namespace App\Modules\Vde0100;

/** Gemeinsame Basis der VDE-0100-Aktionsklassen: Request-Daten und Fixierungs-Prüfung (aus Module.php herausgelöst, AP-08). */
abstract class Basis
{
    public function __construct(protected \PDO $db, protected array $body, protected string $user) {}

    protected function baum(): VerteilerBaum
    {
        return new VerteilerBaum($this->db);
    }

    protected function isFixiert(int $id): bool
    {
        $row = $this->db->prepare("SELECT status FROM vde0100_protokolle WHERE id = ?");
        $row->execute([$id]);
        $r = $row->fetch(\PDO::FETCH_ASSOC);
        return $r && $r['status'] === 'fixiert';
    }

    /** Protokoll-ID eines Baum-Elements (null = Element existiert nicht). */
    protected function protokollIdVon(string $ebene, int $id): ?int
    {
        $sql = match ($ebene) {
            'gebaeude'  => "SELECT protokollId FROM vde0100_gebaeude WHERE id = ?",
            'verteiler' => "SELECT g.protokollId FROM vde0100_verteiler v
                            INNER JOIN vde0100_gebaeude g ON g.id = v.gebaeudeId WHERE v.id = ?",
            'rcd'       => "SELECT g.protokollId FROM vde0100_rcd r
                            INNER JOIN vde0100_verteiler v ON v.id = r.verteilerId
                            INNER JOIN vde0100_gebaeude g ON g.id = v.gebaeudeId WHERE r.id = ?",
            'sicherung' => "SELECT g.protokollId FROM vde0100_sicherungen s
                            INNER JOIN vde0100_verteiler v ON v.id = s.verteilerId
                            INNER JOIN vde0100_gebaeude g ON g.id = v.gebaeudeId WHERE s.id = ?",
            default     => throw new \InvalidArgumentException($ebene),
        };
        $stmt = $this->db->prepare($sql);
        $stmt->execute([$id]);
        $pid = $stmt->fetchColumn();
        return $pid === false || $pid === null ? null : (int)$pid;
    }

    /** Bricht mit 400 ab, wenn das Element zu einem fixierten Protokoll gehört. */
    protected function pruefeNichtFixiert(string $ebene, int $id): void
    {
        $pid = $this->protokollIdVon($ebene, $id);
        if ($pid !== null && $this->isFixiert($pid)) {
            \jsonOut(['error' => 'Protokoll ist fixiert.'], 400);
        }
    }
}
