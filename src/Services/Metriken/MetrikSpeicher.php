<?php

declare(strict_types=1);

namespace App\Services\Metriken;

/**
 * AP-16: Persistente Zähler (Tabelle metrik_zaehler) und Zwischenwerte teurer Messungen. Läuft auf SQLite und
 * PostgreSQL (ON CONFLICT … excluded). Namen und Label-Werte stammen ausschließlich aus festen Mengen.
 */
final class MetrikSpeicher
{
    public function __construct(private readonly \PDO $db) {}

    /** @param array<string,string> $labels */
    public static function labelText(array $labels): string
    {
        $teile = [];
        foreach ($labels as $name => $wert) {
            $teile[] = $name . '="' . strtr($wert, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\n']) . '"';
        }
        return implode(',', $teile);
    }

    /**
     * Erhöht mehrere Zähler in einer Transaktion.
     * @param list<array{0:string,1:array<string,string>,2:int}> $schritte Name, Labels, Zuwachs
     */
    public function erhoehen(array $schritte, int $jetzt): void
    {
        if ($schritte === []) {
            return;
        }
        $stmt = $this->db->prepare(
            'INSERT INTO metrik_zaehler (schluessel, name, labels, wert, aktualisiertAm) VALUES (?, ?, ?, ?, ?)
             ON CONFLICT(schluessel) DO UPDATE SET wert = metrik_zaehler.wert + excluded.wert, aktualisiertAm = excluded.aktualisiertAm'
        );
        $eigene = !$this->db->inTransaction();
        if ($eigene) {
            $this->db->beginTransaction();
        }
        try {
            foreach ($schritte as [$name, $labels, $plus]) {
                $text = self::labelText($labels);
                $stmt->execute([$name . '{' . $text . '}', $name, $text, $plus, $jetzt]);
            }
            if ($eigene) {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($eigene && $this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** @return list<array{name:string,labels:string,wert:int}> */
    public function alle(): array
    {
        $rows = $this->db->query('SELECT name, labels, wert FROM metrik_zaehler ORDER BY name, labels')->fetchAll();
        return array_map(static fn(array $r): array => [
            'name' => (string)$r['name'], 'labels' => (string)$r['labels'], 'wert' => (int)$r['wert'],
        ], $rows);
    }

    /** Liefert den gespeicherten Wert oder misst neu, wenn er älter als $gueltigSek ist. */
    public function zwischenwert(string $name, int $gueltigSek, int $jetzt, callable $messen): int
    {
        $stmt = $this->db->prepare('SELECT wert, gemessenAm FROM metrik_zwischenwerte WHERE name = ?');
        $stmt->execute([$name]);
        $row = $stmt->fetch();
        if (is_array($row) && (int)$row['gemessenAm'] > $jetzt - $gueltigSek) {
            return (int)$row['wert'];
        }
        $wert = (int)$messen();
        $this->db->prepare(
            'INSERT INTO metrik_zwischenwerte (name, wert, gemessenAm) VALUES (?, ?, ?)
             ON CONFLICT(name) DO UPDATE SET wert = excluded.wert, gemessenAm = excluded.gemessenAm'
        )->execute([$name, $wert, $jetzt]);
        return $wert;
    }
}
