<?php

namespace App\Modules\Vde0100;

/** Gruppen-Vorlagen: vordefinierte und eigene Vorlagen (aus Module.php herausgelöst, AP-08). */
final class VorlagenAktionen extends Basis
{
    private function getPredefinedTemplates(): array
    {
        $mkRcd = fn(string $bez, ?float $ns, ?float $nf, string $typ, array $sicherungen): array => [
            'bezeichnung' => $bez, 'nennstrom' => $ns, 'nennfehlerstrom' => $nf,
            'typ' => $typ, 'sicherungen' => $sicherungen,
        ];
        $mkS = fn(string $bez, string $typ, float $ns, string $mm2): array => [
            'bezeichnung' => $bez, 'typ' => $typ, 'nennstrom' => $ns, 'leiterquerschnitt' => $mm2,
        ];
        return [
            [
                'id' => 'pre_wohnbereich_std', 'name' => 'Wohnbereich Standard',
                'beschreibung' => 'FI 40A/30mA Typ A + 5× B16 + B10 Beleuchtung',
                'readonly' => true,
                'daten' => [
                    'bezeichnung' => 'UV Wohnbereich', 'nennstrom' => 40,
                    'rcd_gruppen' => [
                        $mkRcd('FI 40A / 30mA Typ A', 40, 30, 'A', [
                            $mkS('Steckdosen Wohnzimmer',   'LS', 16, '1,5'),
                            $mkS('Steckdosen Schlafzimmer', 'LS', 16, '1,5'),
                            $mkS('Steckdosen Kinderzimmer', 'LS', 16, '1,5'),
                            $mkS('Steckdosen Allgemein',    'LS', 16, '1,5'),
                            $mkS('Steckdosen Korridor',     'LS', 16, '1,5'),
                            $mkS('Beleuchtung EG',          'LS', 10, '1,5'),
                        ]),
                    ],
                ],
            ],
            [
                'id' => 'pre_kueche', 'name' => 'Küche',
                'beschreibung' => 'FI 40A/30mA Typ A + B32 Herd + B16×3 + B10 Beleuchtung',
                'readonly' => true,
                'daten' => [
                    'bezeichnung' => 'UV Küche', 'nennstrom' => 40,
                    'rcd_gruppen' => [
                        $mkRcd('FI 40A / 30mA Typ A', 40, 30, 'A', [
                            $mkS('Herd / Cerankochfeld',       'LS', 32, '2,5'),
                            $mkS('Kühlschrank / Gefrierkombi', 'LS', 16, '1,5'),
                            $mkS('Geschirrspüler',             'LS', 16, '1,5'),
                            $mkS('Steckdosen Arbeitsfläche',   'LS', 16, '1,5'),
                            $mkS('Beleuchtung Küche',          'LS', 10, '1,5'),
                        ]),
                    ],
                ],
            ],
            [
                'id' => 'pre_keller_technik', 'name' => 'Keller / Technikraum',
                'beschreibung' => 'FI 40A/100mA Typ B + B25 Heizung + B16×2 + B10',
                'readonly' => true,
                'daten' => [
                    'bezeichnung' => 'UV Keller', 'nennstrom' => 40,
                    'rcd_gruppen' => [
                        $mkRcd('FI 40A / 100mA Typ B', 40, 100, 'B', [
                            $mkS('Heizung / Wärmepumpe', 'LS', 25, '2,5'),
                            $mkS('Waschmaschine',        'LS', 16, '1,5'),
                            $mkS('Trockner',             'LS', 16, '1,5'),
                            $mkS('Steckdosen Keller',    'LS', 16, '1,5'),
                            $mkS('Beleuchtung Keller',   'LS', 10, '1,5'),
                        ]),
                    ],
                ],
            ],
            [
                'id' => 'pre_aussen', 'name' => 'Außenanlage / Garage',
                'beschreibung' => 'FI 25A/30mA Typ F + B16×3 Außensteckdosen + B10',
                'readonly' => true,
                'daten' => [
                    'bezeichnung' => 'UV Außen', 'nennstrom' => 25,
                    'rcd_gruppen' => [
                        $mkRcd('FI 25A / 30mA Typ F', 25, 30, 'F', [
                            $mkS('Außensteckdosen',   'LS', 16, '1,5'),
                            $mkS('Gartensteckdosen',  'LS', 16, '1,5'),
                            $mkS('Garage Steckdosen', 'LS', 16, '1,5'),
                            $mkS('Außenbeleuchtung',  'LS', 10, '1,5'),
                        ]),
                    ],
                ],
            ],
            [
                'id' => 'pre_buero', 'name' => 'Büro / Gewerbe',
                'beschreibung' => 'FI 63A/30mA Typ A + B16×6 EDV/Steckdosen + B10',
                'readonly' => true,
                'daten' => [
                    'bezeichnung' => 'UV Büro', 'nennstrom' => 63,
                    'rcd_gruppen' => [
                        $mkRcd('FI 63A / 30mA Typ A', 63, 30, 'A', [
                            $mkS('EDV / Server',          'LS', 16, '1,5'),
                            $mkS('Steckdosen Büro 1',     'LS', 16, '1,5'),
                            $mkS('Steckdosen Büro 2',     'LS', 16, '1,5'),
                            $mkS('Drucker / Kopierer',    'LS', 16, '1,5'),
                            $mkS('Klimaanlage',           'LS', 16, '2,5'),
                            $mkS('Steckdosen Allgemein',  'LS', 16, '1,5'),
                            $mkS('Beleuchtung Büro',      'LS', 10, '1,5'),
                        ]),
                    ],
                ],
            ],
            [
                'id' => 'pre_bad', 'name' => 'Bad / Nassbereich',
                'beschreibung' => 'FI 25A/30mA Typ A (Badschutz) + B16×2 + B10',
                'readonly' => true,
                'daten' => [
                    'bezeichnung' => 'UV Bad', 'nennstrom' => 25,
                    'rcd_gruppen' => [
                        $mkRcd('FI 25A / 30mA Typ A', 25, 30, 'A', [
                            $mkS('Steckdosen Bad',             'LS', 16, '1,5'),
                            $mkS('Handtuchheizung / Boiler',   'LS', 16, '1,5'),
                            $mkS('Beleuchtung Bad',            'LS', 10, '1,5'),
                        ]),
                    ],
                ],
            ],
        ];
    }

    public function templateList(): void
    {
        $predefined = $this->getPredefinedTemplates();
        // Strip internal 'daten' (PHP array) -> encode to string for JSON output
        foreach ($predefined as &$t) {
            $t['daten'] = json_encode($t['daten'], JSON_UNESCAPED_UNICODE);
        }

        $stmt = $this->db->query("SELECT id, name, beschreibung, erstellt_von, erstellt_am FROM vde0100_templates ORDER BY erstellt_am DESC");
        $userTemplates = $stmt->fetchAll(\PDO::FETCH_ASSOC);
        foreach ($userTemplates as &$t) {
            $t['id']       = (int)$t['id'];
            $t['readonly'] = false;
        }

        \jsonOut(['ok' => true, 'predefined' => $predefined, 'user' => $userTemplates]);
    }

    public function templateSave(): void
    {
        $name         = trim((string)($this->body['name'] ?? ''));
        $beschreibung = trim((string)($this->body['beschreibung'] ?? ''));
        $verteilerId  = isset($this->body['verteilerId']) ? (int)$this->body['verteilerId'] : 0;

        if ($name === '') \jsonOut(['error' => 'Name ist erforderlich.'], 400);

        if ($verteilerId > 0) {
            // Aus bestehendem Verteiler mit RCD-Gruppen aufbauen
            $vStmt = $this->db->prepare("SELECT * FROM vde0100_verteiler WHERE id = ?");
            $vStmt->execute([$verteilerId]);
            $v = $vStmt->fetch(\PDO::FETCH_ASSOC);
            if (!$v) \jsonOut(['error' => 'Verteiler nicht gefunden.'], 404);

            // RCDs und ihre Sicherungen laden
            $rStmt = $this->db->prepare(
                "SELECT * FROM vde0100_rcd WHERE verteilerId = ? ORDER BY sortPos, id"
            );
            $rStmt->execute([$verteilerId]);
            $rcds = $rStmt->fetchAll(\PDO::FETCH_ASSOC);

            $rcdGruppen = [];
            foreach ($rcds as $r) {
                $sStmt = $this->db->prepare(
                    "SELECT bezeichnung, typ, nennstrom, leiterquerschnitt
                     FROM vde0100_sicherungen WHERE rcdId = ? ORDER BY sortPos, id"
                );
                $sStmt->execute([$r['id']]);
                $sicherungen = $sStmt->fetchAll(\PDO::FETCH_ASSOC);

                $rcdGruppen[] = [
                    'bezeichnung'     => $r['bezeichnung'],
                    'nennstrom'       => $r['nennstrom']       !== null ? (float)$r['nennstrom']       : null,
                    'nennfehlerstrom' => $r['nennfehlerstrom'] !== null ? (float)$r['nennfehlerstrom'] : null,
                    'typ'             => $r['typ'],
                    'sicherungen'     => array_map(fn($s) => [
                        'bezeichnung'       => $s['bezeichnung'],
                        'typ'               => $s['typ'],
                        'nennstrom'         => $s['nennstrom'] !== null ? (float)$s['nennstrom'] : null,
                        'leiterquerschnitt' => $s['leiterquerschnitt'],
                    ], $sicherungen),
                ];
            }

            // Abgänge ohne RCD als eigene Gruppe mit Flag ohne_rcd (v3.0.37)
            $dStmt = $this->db->prepare(
                "SELECT bezeichnung, typ, nennstrom, leiterquerschnitt
                 FROM vde0100_sicherungen WHERE verteilerId = ? AND rcdId IS NULL ORDER BY sortPos, id"
            );
            $dStmt->execute([$verteilerId]);
            $direkt = $dStmt->fetchAll(\PDO::FETCH_ASSOC);
            if ($direkt) {
                $rcdGruppen[] = [
                    'bezeichnung'     => 'Abgänge ohne RCD',
                    'ohne_rcd'        => true,
                    'nennstrom'       => null,
                    'nennfehlerstrom' => null,
                    'typ'             => '',
                    'sicherungen'     => array_map(fn($s) => [
                        'bezeichnung'       => $s['bezeichnung'],
                        'typ'               => $s['typ'],
                        'nennstrom'         => $s['nennstrom'] !== null ? (float)$s['nennstrom'] : null,
                        'leiterquerschnitt' => $s['leiterquerschnitt'],
                    ], $direkt),
                ];
            }

            $daten = [
                'bezeichnung' => $v['bezeichnung'],
                'nennstrom'   => $v['nennstrom'] !== null ? (float)$v['nennstrom'] : null,
                'rcd_gruppen' => $rcdGruppen,
            ];
        } else {
            $daten = $this->body['daten'] ?? [];
        }

        $stmt = $this->db->prepare(
            "INSERT INTO vde0100_templates (name, beschreibung, daten, erstellt_von) VALUES (?,?,?,?)"
        );
        $stmt->execute([$name, $beschreibung, json_encode($daten, JSON_UNESCAPED_UNICODE), $this->user]);
        $id = (int)$this->db->lastInsertId();
        \jsonOut(['ok' => true, 'id' => $id]);
    }

    public function templateDelete(): void
    {
        $id = (int)($this->body['id'] ?? 0);
        if ($id <= 0) \jsonOut(['error' => 'Fehlende ID.'], 400);
        $this->db->prepare("DELETE FROM vde0100_templates WHERE id = ?")->execute([$id]);
        \jsonOut(['ok' => true]);
    }

    public function templateInsert(): void
    {
        $gebaeudeId = (int)($this->body['gebaeudeId'] ?? 0);
        $templateId = (string)($this->body['templateId'] ?? '');
        if ($gebaeudeId <= 0) \jsonOut(['error' => 'gebaeudeId fehlt.'], 400);

        // Fixiert-Check
        $gRow = $this->db->prepare("SELECT protokollId FROM vde0100_gebaeude WHERE id=?");
        $gRow->execute([$gebaeudeId]);
        $g = $gRow->fetch(\PDO::FETCH_ASSOC);
        if (!$g) \jsonOut(['error' => 'Gebäude nicht gefunden.'], 404);
        if ($this->isFixiert((int)$g['protokollId'])) \jsonOut(['error' => 'Protokoll ist fixiert.'], 400);

        // Daten laden
        if (str_starts_with($templateId, 'pre_')) {
            $all = $this->getPredefinedTemplates();
            $tpl = null;
            foreach ($all as $t) { if ($t['id'] === $templateId) { $tpl = $t; break; } }
            if (!$tpl) \jsonOut(['error' => 'Vordefinierte Vorlage nicht gefunden.'], 404);
            $daten = $tpl['daten']; // PHP-Array
        } else {
            $id = (int)$templateId;
            $stmt = $this->db->prepare("SELECT daten FROM vde0100_templates WHERE id=?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(\PDO::FETCH_ASSOC);
            if (!$row) \jsonOut(['error' => 'Vorlage nicht gefunden.'], 404);
            $daten = json_decode($row['daten'], true) ?: [];
        }

        $verteilerId = $this->baum()->insertVerteilerTree($gebaeudeId, $daten);
        \jsonOut(['ok' => true, 'protokollId' => (int)$g['protokollId'], 'verteilerId' => $verteilerId]);
    }
}
