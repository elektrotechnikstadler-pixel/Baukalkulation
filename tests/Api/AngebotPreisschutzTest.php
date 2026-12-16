<?php

declare(strict_types=1);

namespace Tests\Api;

/** Angebote im Projekt: Preise bleiben vor Nutzern ohne Preisrecht verborgen und gehen beim Speichern nicht verloren. */
final class AngebotPreisschutzTest extends ApiTestCase
{
    public function testOhnePreisrechtVerborgenUndBeimSpeichernErhalten(): void
    {
        $this->setupAdmin();
        $angebot = ['id' => 1, 'nr' => 'A26-0001', 'name' => 'Küche', 'status' => 'entwurf', 'nextPosId' => 2,
            'positionen' => [['id' => 1, 'bezeichnung' => 'Steckdose', 'menge' => 4, 'einheit' => 'Stk', 'ek' => 5, 'aufschlag' => 30, 'lohnStd' => 0.5, 'stundensatz' => 60]]];
        $sub = ['id' => 2, 'name' => 'Küche', 'parentId' => 1, 'ausAngebot' => ['angebotId' => 1, 'nr' => 'A26-0001', 'soll' => ['matVk' => 26, 'azEin' => 120, 'stunden' => 2, 'summe' => 146]]];
        $rev = (int) $this->saveBaustellen([['id' => 1, 'name' => 'Neubau', 'angebote' => [$angebot], 'nextAngebotId' => 2], $sub])['rev'];

        $normal = $this->createActiveUser('monteur', 'Monteur-Pass-123');
        $geladen = array_column($this->assertOk($normal->get('load'))['data']['baustellen'], null, 'id');
        $pos = $geladen[1]['angebote'][0]['positionen'][0];
        foreach (['ek', 'aufschlag', 'stundensatz'] as $k) {
            $this->assertArrayNotHasKey($k, $pos, $k);
        }
        $this->assertSame(['stunden' => 2], $geladen[2]['ausAngebot']['soll']);

        // Speichert der Monteur das Projekt (ohne Preise, mit geänderter Menge), bleibt das Angebot unverändert.
        $geladen[1]['angebote'][0]['positionen'][0]['menge'] = 99;
        $this->saveBaustellen(array_values($geladen), $rev, $normal);

        $admin = array_column($this->assertOk($this->api->get('load'))['data']['baustellen'], null, 'id');
        $this->assertSame([$angebot], $admin[1]['angebote']);
        $this->assertSame($sub['ausAngebot'], $admin[2]['ausAngebot']);
    }
}
