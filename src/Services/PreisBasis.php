<?php
namespace App\Services;

/**
 * Preisbasis von Belegpositionen normalisieren (B6, AP-20261119-sammel-aenderungen).
 *
 * Belege drucken Einzelpreise oft je Mengenbasis („€/100 Stk", „pro 1000"). Die KI liefert
 * den gedruckten Preis plus `preisBasis`; hier wird daraus der Preis je EINER Einheit.
 * Reine Funktionen ohne Seiteneffekte (testbar ohne Server).
 */
final class PreisBasis
{
    private const MAX_BASIS = 100000.0;
    private const KANDIDATEN = [10.0, 100.0, 1000.0];

    /**
     * @param mixed $basisRoh Zahl oder Text der KI (z. B. 100, "100", "€/100 Stk", "pro 1.000")
     * @return array{ek: float, ekGedruckt: float, preisBasis: float, einheit: string}
     *         ek = Preis je Einheit; ekGedruckt = Belegwert; preisBasis = erkannte bzw. plausibilisierte Basis
     */
    public static function normalisiere(float $einzelpreis, float $anzahl, float $gesamtpreis, string $einheit, mixed $basisRoh): array
    {
        $einzelpreis = max(0.0, $einzelpreis);
        $basis = self::parseBasis($basisRoh);
        if ($basis === 1.0) {
            // Basis fehlt evtl. nur im Feld, steckt aber in der Einheit („100 Stk")
            $basis = self::basisAusEinheit($einheit) ?? 1.0;
        }

        // Plausibilisierung über den gedruckten Positions-Gesamtpreis (falls vorhanden)
        if ($gesamtpreis > 0 && $anzahl > 0 && $einzelpreis > 0) {
            $abw1 = abs($anzahl * $einzelpreis - $gesamtpreis);
            if ($basis > 1.0 && $abw1 < abs($anzahl * $einzelpreis / $basis - $gesamtpreis)) {
                $basis = 1.0; // gedruckter Preis gilt offensichtlich bereits je Einheit
            } elseif ($basis === 1.0 && $abw1 > self::toleranz($gesamtpreis)) {
                foreach (self::KANDIDATEN as $k) {
                    if (abs($anzahl * $einzelpreis / $k - $gesamtpreis) <= self::toleranz($gesamtpreis)) {
                        $basis = $k;
                        break;
                    }
                }
            }
        }

        return [
            'ek'         => round($einzelpreis / $basis, $basis > 1.0 ? 4 : 2),
            'ekGedruckt' => round($einzelpreis, 2),
            'preisBasis' => $basis,
            'einheit'    => self::einheitOhneBasis($einheit, $basis),
        ];
    }

    /** Zahl aus der KI-Angabe; fehlend/ungültig/unplausibel → 1. */
    public static function parseBasis(mixed $roh): float
    {
        if (is_int($roh) || is_float($roh)) {
            $wert = (float) $roh;
        } elseif (is_string($roh) && preg_match('/\d+(?:[.\s]\d{3})+(?![\d,])|\d+(?:,\d+)?/u', $roh, $m)) {
            $zahl = $m[0];
            $wert = preg_match('/^\d+(?:[.\s]\d{3})+$/u', $zahl)
                ? (float) preg_replace('/[.\s]/u', '', $zahl)
                : (float) str_replace(',', '.', $zahl);
        } else {
            return 1.0;
        }
        if (!is_finite($wert) || $wert <= 0.0 || $wert > self::MAX_BASIS) {
            return 1.0;
        }
        return $wert;
    }

    /**
     * „€/100 Stk", „/100 Stk", „pro 1000 m" → Basis; sonst null. Ohne Kennzeichen („100 Stk")
     * bewusst keine Basis – das kann auch eine Packungseinheit sein, in der die Menge zählt.
     */
    private static function basisAusEinheit(string $einheit): ?float
    {
        if (!preg_match('/^\s*(?:€\s*\/|\/|pro\s|je\s|per\s)/iu', $einheit)) {
            return null;
        }
        $teile = self::zerlegeEinheit($einheit);
        if ($teile === null) {
            return null;
        }
        $b = self::parseBasis($teile[0]);
        return $b > 1.0 ? $b : null;
    }

    /** Entfernt eine führende Basisangabe aus der Einheit, wenn sie der Basis entspricht. */
    private static function einheitOhneBasis(string $einheit, float $basis): string
    {
        $einheit = trim($einheit);
        $teile = self::zerlegeEinheit($einheit);
        if ($teile !== null && self::parseBasis($teile[0]) === $basis) {
            return $teile[1];
        }
        return $einheit;
    }

    /** @return ?array{0: string, 1: string} [Zahl, Rest-Einheit] */
    private static function zerlegeEinheit(string $einheit): ?array
    {
        if (preg_match('/^\s*(?:€\s*)?(?:\/\s*|pro\s+|je\s+|per\s+)?(\d+(?:[.\s]\d{3})*)\s*([^\d\s].*)$/iu', $einheit, $m)) {
            return [$m[1], trim($m[2])];
        }
        return null;
    }

    private static function toleranz(float $gesamtpreis): float
    {
        return max(0.02, $gesamtpreis * 0.01);
    }
}
