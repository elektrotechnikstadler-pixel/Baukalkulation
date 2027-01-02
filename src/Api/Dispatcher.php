<?php

declare(strict_types=1);

namespace App\Api;

use App\Services\ApiAudit;

/**
 * Gemeinsamer Dispatcher für `public/api.php` (AP-07).
 *
 * Die Routen liegen je Fachgruppe in `App\Api\Routen\*`; die Aktionsnamen sind die bisherigen
 * (Kompatibilitätsebene für Web-App, Mobile Light und Skripte). Modul-Aktionen (`module`) laufen
 * weiter über den ModuleLoader.
 */
final class Dispatcher
{
    /** @var list<class-string<RoutenGruppe>> */
    public const GRUPPEN = [
        Routen\AuthRouten::class,
        Routen\BenutzerRouten::class,
        Routen\DatenRouten::class,
        Routen\SystemRouten::class,
        Routen\EmailRouten::class,
        Routen\BaustellenRouten::class,
        Routen\ZeiterfassungRouten::class,
        Routen\PlanungRouten::class,
        Routen\StammdatenRouten::class,
        Routen\DateiRouten::class,
        Routen\EinstellungenRouten::class,
        Routen\KatalogRouten::class,
        Routen\HintergrundRouten::class,
        Routen\ExportRouten::class,
        Routen\OciRouten::class,
    ];

    /** @var array<string, Route>|null */
    private static ?array $routen = null;

    /** @return array<string, Route> */
    public static function routen(): array
    {
        if (self::$routen !== null) {
            return self::$routen;
        }
        $alle = [];
        foreach (self::GRUPPEN as $gruppe) {
            foreach ($gruppe::routen() as $aktion => $route) {
                if (isset($alle[$aktion])) {
                    throw new \LogicException('Aktion doppelt vergeben: ' . $aktion);
                }
                $alle[$aktion] = $route;
            }
        }
        return self::$routen = $alle;
    }

    /** Metrik-Gruppe einer Aktion (AP-16): feste Menge, nie aus der Anfrage abgeleitet. */
    public static function gruppe(string $aktion): string
    {
        if ($aktion === 'module' || $aktion === 'list_modules') {
            return 'modul';
        }
        if ($aktion === 'features') {
            return 'system';
        }
        foreach (self::GRUPPEN as $gruppe) {
            if (isset($gruppe::routen()[$aktion])) {
                return strtolower(substr((new \ReflectionClass($gruppe))->getShortName(), 0, -strlen('Routen')));
            }
        }
        return 'unbekannt';
    }

    /** @param array<mixed> $body */
    public static function ausfuehren(\PDO $db, string $aktion, array $body): void
    {
        $route = self::routen()[$aktion] ?? null;
        if ($route === null) {
            jsonOut(['error' => 'Unbekannte Aktion: ' . htmlspecialchars($aktion, ENT_QUOTES, 'UTF-8')], 400);
        }
        // Vor der Zugriffsprüfung, damit abgewiesene sensible Aufrufe im Audit landen (AP-05).
        ApiAudit::beobachten($aktion);
        $route->zugriffPruefen();
        $klasse = $route->klasse;
        $methode = $route->methode;
        // Klasse/Methode stammen aus den festen Routentabellen, nie aus der Anfrage.
        (new $klasse($db, $body))->$methode(); // nosemgrep: php.lang.security.injection.tainted-object-instantiation.tainted-object-instantiation
    }
}
