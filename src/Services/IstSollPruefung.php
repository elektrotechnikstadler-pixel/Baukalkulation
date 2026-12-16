<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Ist/Soll-Prüfung eines Mitarbeiters über einen Zeitraum (reine Funktion, ohne DB).
 * Gegenstück zu bkIstSollPruefung() in public/sollzeit.js – beide müssen dieselben
 * Regeln anwenden (Mobile-Übersicht und Mitarbeiter-Stundenmail):
 *  - Soll/Ist je Tag wie in der Stundenauswertung (Feiertag ohne Eintrag = Ist = Soll).
 *  - fehlend: Tag mit Soll > 0, kein Feiertag, keine einzige Buchung.
 *  - abweichung: Tag mit Buchungen, an dem Ist < Soll (Mehrstunden sind kein Befund) – außer der Tag enthält eine bewusste
 *    Abwesenheit (Gleitzeit, Abwesend, Sonstiges), die die Differenz erklärt.
 *  - Ausgleich: Maßgeblich ist die Wochen- bzw. Zeitraumsumme. Befunde einer Kalenderwoche entfallen,
 *    wenn die Woche (im Zeitraum) Ist ≥ Soll erreicht; alle Befunde entfallen, wenn der Zeitraum
 *    (z. B. Monat) insgesamt Ist ≥ Soll erreicht. Beispiel: Soll 40 h, Mo–Do je 9 h, Fr 4 h → kein Befund.
 */
final class IstSollPruefung
{
    public const ERKLAERTE_TYPEN = ['gleitzeit', 'abwesend', 'sonstig'];

    /**
     * @param array<string,mixed> $user
     * @param list<array<string,mixed>> $entries Buchungen des Mitarbeiters (beliebiger Zeitraum)
     * @param array<string,string> $feiertage datum => Name (alle betroffenen Jahre)
     * @param array<int|string,mixed> $customTypen
     * @return array{von:string,bis:string,soll:float,ist:float,diff:float,fehlend:list<string>,abweichung:list<array{datum:string,soll:float,ist:float,diff:float}>}
     */
    public static function zeitraum(array $user, array $entries, string $von, string $bis, array $feiertage, array $customTypen = []): array
    {
        $ergebnis = ['von' => $von, 'bis' => $bis, 'soll' => 0.0, 'ist' => 0.0, 'diff' => 0.0, 'fehlend' => [], 'abweichung' => []];
        if ($von > $bis) {
            return $ergebnis;
        }

        $istJeTag = [];
        $erklaert = [];
        foreach ($entries as $entry) {
            $datum = (string)($entry['datum'] ?? '');
            if ($datum < $von || $datum > $bis) {
                continue;
            }
            $istJeTag[$datum] = ($istJeTag[$datum] ?? 0.0) + Sollzeit::istStundenEintrag($user, $entry, $customTypen);
            if (in_array((string)($entry['typ'] ?? ''), self::ERKLAERTE_TYPEN, true)) {
                $erklaert[$datum] = true;
            }
        }

        $soll = 0.0;
        $ist = 0.0;
        $wochenSaldo = [];
        $tag = new \DateTimeImmutable($von);
        $ende = new \DateTimeImmutable($bis);
        for (; $tag <= $ende; $tag = $tag->modify('+1 day')) {
            $datum = $tag->format('Y-m-d');
            $tagesSoll = Sollzeit::tagesSoll($user, $datum);
            $soll += $tagesSoll;
            $kw = $tag->format('o-W');
            $wochenSaldo[$kw] = ($wochenSaldo[$kw] ?? 0.0) - $tagesSoll;
            if (!array_key_exists($datum, $istJeTag)) {
                if ($tagesSoll > 0.0 && isset($feiertage[$datum])) {
                    $ist += $tagesSoll;
                    $wochenSaldo[$kw] += $tagesSoll;
                } elseif ($tagesSoll > 0.0) {
                    $ergebnis['fehlend'][] = $datum;
                }
                continue;
            }
            $tagesIst = $istJeTag[$datum];
            $ist += $tagesIst;
            $wochenSaldo[$kw] += $tagesIst;
            $diff = round($tagesIst - $tagesSoll, 2);
            if ($diff <= -0.01 && !isset($erklaert[$datum])) {
                $ergebnis['abweichung'][] = ['datum' => $datum, 'soll' => round($tagesSoll, 2), 'ist' => round($tagesIst, 2), 'diff' => $diff];
            }
        }

        $ergebnis['soll'] = round($soll, 2);
        $ergebnis['ist'] = round($ist, 2);
        $ergebnis['diff'] = round($ist - $soll, 2);

        // Ausgleich über Woche bzw. Zeitraum: nur Befunde in Wochen mit Minderstunden, und nur wenn der Zeitraum insgesamt fehlt.
        $offen = static function (string $datum) use ($wochenSaldo, $ergebnis): bool {
            return $ergebnis['diff'] <= -0.01 && round($wochenSaldo[(new \DateTimeImmutable($datum))->format('o-W')] ?? 0.0, 2) <= -0.01;
        };
        $ergebnis['fehlend'] = array_values(array_filter($ergebnis['fehlend'], $offen));
        $ergebnis['abweichung'] = array_values(array_filter($ergebnis['abweichung'], static fn (array $a): bool => $offen($a['datum'])));
        return $ergebnis;
    }
}
