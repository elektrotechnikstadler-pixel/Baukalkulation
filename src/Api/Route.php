<?php

declare(strict_types=1);

namespace App\Api;

use App\Auth;

/**
 * Eine API-Aktion: Handler-Methode und Mindest-Zugriff (AP-07).
 *
 * Der Dispatcher prüft den Zugriff vor dem Handler; die Prüfungen im Handler bleiben zusätzlich
 * bestehen (feinere Rechte wie `canDo`, Sichtbarkeit, POST-Pflicht).
 */
final class Route
{
    public const OEFFENTLICH = 'oeffentlich';
    public const ANGEMELDET = 'angemeldet';
    public const ROLLEN = 'rollen';

    /**
     * @param class-string $klasse
     * @param list<string> $rollen
     */
    private function __construct(
        public readonly string $klasse,
        public readonly string $methode,
        public readonly string $zugriff,
        public readonly array $rollen = [],
    ) {}

    /** Ohne Anmeldung (Anmeldung selbst, Token-Links, Lieferanten-Rückgabe); Handler prüft selbst. */
    public static function oeffentlich(string $klasse, string $methode): self
    {
        return new self($klasse, $methode, self::OEFFENTLICH);
    }

    public static function angemeldet(string $klasse, string $methode): self
    {
        return new self($klasse, $methode, self::ANGEMELDET);
    }

    public static function admin(string $klasse, string $methode): self
    {
        return new self($klasse, $methode, self::ROLLEN, ['admin']);
    }

    /** Administratoren und Meister. */
    public static function leitung(string $klasse, string $methode): self
    {
        return new self($klasse, $methode, self::ROLLEN, ['admin', 'master']);
    }

    /** Alle regulären Rollen (schließt unbekannte Alt-Rollen aus). */
    public static function mitarbeiter(string $klasse, string $methode): self
    {
        return new self($klasse, $methode, self::ROLLEN, ['admin', 'master', 'normal']);
    }

    /** Beendet die Anfrage mit 401/403, wenn der Zugriff nicht erfüllt ist. */
    public function zugriffPruefen(): void
    {
        match ($this->zugriff) {
            self::OEFFENTLICH => null,
            self::ANGEMELDET => Auth::requireAuth(),
            default => Auth::requireRole(...$this->rollen),
        };
    }
}
