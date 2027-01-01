<?php

declare(strict_types=1);

namespace Tests\Api;

use App\Api\Dispatcher;
use App\Api\Route;

/**
 * AP-07: Die in `src/Api/Routen/*` erklärte Zugriffsstufe entspricht dem Verhalten jeder Route.
 *
 * Vor dem Umbau gegen die Handler-Prüfungen allein gelaufen (Vorher), danach mit zentraler
 * Prüfung im Dispatcher (Nachher) – eine falsch übertragene Stufe fällt in beiden Richtungen auf.
 */
final class RoutenZugriffTest extends ApiTestCase
{
    /** @return list<string> */
    private function aktionen(callable $filter): array
    {
        return array_keys(array_filter(Dispatcher::routen(), $filter));
    }

    public function testOhneAnmeldungLiefertJedeGeschuetzteRoute401(): void
    {
        $this->setupAdmin();
        $gast = $this->server->client();
        $abweichend = [];
        foreach ($this->aktionen(fn(Route $r) => $r->zugriff !== Route::OEFFENTLICH) as $aktion) {
            $status = $gast->post($aktion)->status;
            if ($status !== 401) {
                $abweichend[] = "$aktion=$status";
            }
        }
        $this->assertSame([], $abweichend);
    }

    public function testMeisterErhaeltBeiAdminRouten403(): void
    {
        $this->setupAdmin();
        $meister = $this->createActiveUser('meister', 'Meister-Pass-1', 'master');
        $abweichend = [];
        foreach ($this->aktionen(fn(Route $r) => $r->rollen === ['admin']) as $aktion) {
            $status = $meister->post($aktion)->status;
            if ($status !== 403) {
                $abweichend[] = "$aktion=$status";
            }
        }
        $this->assertSame([], $abweichend);
    }

    public function testMitarbeiterErhaeltBeiLeitungsRouten403(): void
    {
        $this->setupAdmin();
        $monteur = $this->createActiveUser('monteur', 'Monteur-Pass-1');
        $abweichend = [];
        foreach ($this->aktionen(fn(Route $r) => $r->rollen !== [] && !in_array('normal', $r->rollen, true)) as $aktion) {
            $status = $monteur->post($aktion)->status;
            if ($status !== 403) {
                $abweichend[] = "$aktion=$status";
            }
        }
        $this->assertSame([], $abweichend);
    }

    public function testUnbekannteAktionBleibt400(): void
    {
        $r = $this->api->get('gibt_es_nicht');
        $this->assertSame(400, $r->status, $r->describe());
        $this->assertStringContainsString('Unbekannte Aktion: gibt_es_nicht', (string) ($r->json()['error'] ?? ''));
    }
}
