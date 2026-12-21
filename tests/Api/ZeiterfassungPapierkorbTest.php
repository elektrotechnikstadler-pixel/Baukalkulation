<?php

declare(strict_types=1);

namespace Tests\Api;

/** Papierkorb für gelöschte Stundenbuchungen und Sperre abgeschlossener Jahre. */
final class ZeiterfassungPapierkorbTest extends ApiTestCase
{
    private function eintrag(string $uuid, string $datum, float $stunden, array $extra = []): array
    {
        return $extra + [
            'clientUuid'  => $uuid,
            'datum'       => $datum,
            'typ'         => 'arbeit',
            'baustelleId' => 1,
            'stunden'     => $stunden,
            'von'         => '07:00',
            'bis'         => sprintf('%02d:00', 7 + (int) $stunden),
            'pause'       => 0,
            'bemerkung'   => '',
        ];
    }

    private function eintraegeVon(string $user): array
    {
        return $this->assertOk($this->api->get('load_all_zeiterfassung'))['data'][$user]['entries'] ?? [];
    }

    public function testSpeichernVerschiebtGeloeschteEintraegeInPapierkorbUndStelltWiederHer(): void
    {
        $this->setupAdmin();
        $this->saveBaustellen([['id' => 1, 'name' => 'Neubau']]);
        $saved = $this->assertOk($this->api->post('save_zeiterfassung', ['entries' => [
            $this->eintrag('u-1', '2026-03-02', 8, ['id' => 1, 'bemerkung' => 'Kabel']),
            $this->eintrag('u-2', '2026-03-03', 6, ['id' => 2]),
        ]]));
        $this->assertOk($this->api->post('save_zeiterfassung', [
            'entries'     => [$this->eintrag('u-2', '2026-03-03', 6, ['id' => 2])],
            'baseZeitRev' => $saved['zeitRev'],
        ]));

        $liste = $this->assertOk($this->api->get('zeiterfassung_papierkorb'));
        self::assertSame(90, $liste['aufbewahrungTage']);
        self::assertCount(1, $liste['eintraege']);
        $p = $liste['eintraege'][0];
        self::assertSame('2026-03-02', $p['datum']);
        self::assertSame('Neubau', $p['baustelleName']);
        self::assertSame(self::ADMIN_USER, $p['geloeschtVon']);

        $this->assertOk($this->api->post('zeiterfassung_wiederherstellen', ['id' => $p['id']]));
        self::assertSame([], $this->assertOk($this->api->get('zeiterfassung_papierkorb'))['eintraege']);
        $byUuid = array_column($this->eintraegeVon(self::ADMIN_USER), null, 'clientUuid');
        self::assertCount(2, $byUuid);
        self::assertSame('Kabel', $byUuid['u-1']['bemerkung']);
        self::assertEquals(8, $byUuid['u-1']['stunden']);

        // Zweimal wiederherstellen geht nicht.
        $this->assertStatus(404, $this->api->post('zeiterfassung_wiederherstellen', ['id' => $p['id']]));
    }

    public function testAdminLoeschungLandetImPapierkorb(): void
    {
        $this->setupAdmin();
        $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $this->assertOk($this->api->post('admin_add_zeiterfassung', [
            'username' => 'monteur', 'datum' => '2026-03-04', 'typ' => 'arbeit', 'stunden' => 5,
        ]));
        $eid = (int) $this->eintraegeVon('monteur')[0]['id'];
        $this->assertOk($this->api->post('admin_delete_zeiterfassung', ['username' => 'monteur', 'entryId' => $eid]));
        self::assertSame([], $this->eintraegeVon('monteur'));

        $eintraege = $this->assertOk($this->api->get('zeiterfassung_papierkorb'))['eintraege'];
        self::assertCount(1, $eintraege);
        self::assertSame('monteur', $eintraege[0]['username']);
        $this->assertOk($this->api->post('zeiterfassung_wiederherstellen', ['id' => $eintraege[0]['id']]));
        self::assertCount(1, $this->eintraegeVon('monteur'));
    }

    public function testPapierkorbNurMitBerechtigung(): void
    {
        $this->setupAdmin();
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $this->assertStatus(403, $monteur->get('zeiterfassung_papierkorb'));
        $this->assertStatus(403, $monteur->post('zeiterfassung_wiederherstellen', ['id' => 1]));
        $this->assertStatus(405, $this->api->get('zeiterfassung_wiederherstellen'));
    }

    public function testAbgeschlossenesJahrIstGesperrt(): void
    {
        $this->setupAdmin();
        $this->saveBaustellen([['id' => 1, 'name' => 'Neubau']]);
        $alt = [
            $this->eintrag('u-1', '2025-12-01', 8, ['id' => 1]),
            $this->eintrag('u-2', '2025-12-02', 7, ['id' => 2]),
        ];
        $rev = $this->assertOk($this->api->post('save_zeiterfassung', ['entries' => $alt]))['zeitRev'];
        $this->assertOk($this->api->post('save_settings', ['zeiterfassung_abschluss_jahr' => 2025]));

        // Ändern, Löschen und Hinzufügen im abgeschlossenen Jahr → 403
        $geaendert = $alt;
        $geaendert[0]['stunden'] = 4;
        $r = $this->assertStatus(403, $this->api->post('save_zeiterfassung', ['entries' => $geaendert, 'baseZeitRev' => $rev]));
        self::assertSame('jahr_abgeschlossen', $r['code']);
        $this->assertStatus(403, $this->api->post('save_zeiterfassung', ['entries' => [$alt[1]], 'baseZeitRev' => $rev, 'forceReplace' => true]));
        $this->assertStatus(403, $this->api->post('save_zeiterfassung', [
            'entries' => array_merge($alt, [$this->eintrag('u-3', '2025-12-03', 2)]), 'baseZeitRev' => $rev,
        ]));

        // Unverändert mitgesendet + neues Jahr → ok
        $rev = $this->assertOk($this->api->post('save_zeiterfassung', [
            'entries' => array_merge($alt, [$this->eintrag('u-3', '2026-01-05', 3)]), 'baseZeitRev' => $rev,
        ]))['zeitRev'];
        self::assertCount(3, $this->eintraegeVon(self::ADMIN_USER));

        // Admin-Pfade
        $this->assertStatus(403, $this->api->post('admin_edit_zeiterfassung', [
            'username' => self::ADMIN_USER, 'entryId' => 1, 'datum' => '2025-12-01', 'typ' => 'arbeit', 'stunden' => 1,
        ]));
        $this->assertStatus(403, $this->api->post('admin_delete_zeiterfassung', ['username' => self::ADMIN_USER, 'entryId' => 1]));
        $this->assertStatus(403, $this->api->post('admin_add_zeiterfassung', [
            'username' => self::ADMIN_USER, 'datum' => '2025-11-03', 'typ' => 'arbeit', 'stunden' => 1,
        ]));
        $this->assertStatus(403, $this->api->post('move_position', [
            'zeitEntryId' => 1, 'zeitUser' => self::ADMIN_USER, 'destBaustelleId' => 1,
        ]));
        self::assertCount(3, $this->eintraegeVon(self::ADMIN_USER));
    }

    public function testWiederherstellenInsAbgeschlosseneJahrGesperrt(): void
    {
        $this->setupAdmin();
        $this->saveBaustellen([['id' => 1, 'name' => 'Neubau']]);
        $this->assertOk($this->api->post('save_zeiterfassung', ['entries' => [$this->eintrag('u-1', '2025-12-01', 8, ['id' => 1])]]));
        $this->assertOk($this->api->post('admin_delete_zeiterfassung', ['username' => self::ADMIN_USER, 'entryId' => 1]));
        $this->assertOk($this->api->post('save_settings', ['zeiterfassung_abschluss_jahr' => 2025]));
        $p = $this->assertOk($this->api->get('zeiterfassung_papierkorb'))['eintraege'][0];
        self::assertTrue($p['gesperrt']);
        $this->assertStatus(403, $this->api->post('zeiterfassung_wiederherstellen', ['id' => $p['id']]));
    }

    public function testAbschlussWirdNurMitFlagAufgehoben(): void
    {
        $this->setupAdmin();
        $this->assertOk($this->api->post('save_settings', ['zeiterfassung_abschluss_jahr' => 2025]));
        $this->assertOk($this->api->post('save_settings', ['zeiterfassung_abschluss_jahr' => 0]));
        self::assertSame(2025, (int) $this->assertOk($this->api->get('load_settings'))['settings']['zeiterfassung_abschluss_jahr']);
        $this->assertOk($this->api->post('save_settings', ['zeiterfassung_abschluss_jahr' => 0, 'zeiterfassung_abschluss_aufheben' => true]));
        self::assertSame(0, (int) $this->assertOk($this->api->get('load_settings'))['settings']['zeiterfassung_abschluss_jahr']);
    }
}
