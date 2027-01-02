<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Api\Dispatcher;
use App\Api\Route;
use PHPUnit\Framework\TestCase;

/** AP-07: Routentabellen je Fachgruppe sind vollständig und zeigen auf vorhandene Handler. */
final class ApiRoutenTest extends TestCase
{
    public function testJedeRouteZeigtAufOeffentlicheHandlerMethode(): void
    {
        $fehler = [];
        foreach (Dispatcher::routen() as $aktion => $route) {
            if (!method_exists($route->klasse, $route->methode) || !(new \ReflectionMethod($route->klasse, $route->methode))->isPublic()) {
                $fehler[] = $aktion;
            }
        }
        $this->assertSame([], $fehler);
    }

    public function testOeffentlicheRoutenSindBewusstFreigegeben(): void
    {
        $oeffentlich = array_keys(array_filter(Dispatcher::routen(), fn(Route $r) => $r->zugriff === Route::OEFFENTLICH));
        sort($oeffentlich);
        $this->assertSame([
            'check', 'export_wochenplan_ical', 'get_logo', 'load_wochenplanung_display', 'login', 'logout',
            'metrics', 'oci_hook', 'oci_start', 'setup',
        ], $oeffentlich);
    }

    public function testApiPhpEnthaeltKeineRoutentabelleMehr(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2) . '/public/api.php');
        $this->assertStringNotContainsString('App\\\\Handlers\\\\', $src);
        $this->assertStringContainsString('Dispatcher::ausfuehren(', $src);
    }
}
