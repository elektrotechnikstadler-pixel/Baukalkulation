<?php
namespace App\Services\Jobs;

use App\Services\LicenseService;
use App\Services\Logeintrag;
use App\Services\RequestKontext;

/**
 * Zeitgesteuerter Tageslauf „sicherung“ (F8) mit bis zu 3 Wiederholungen alle 30 min (F10).
 * Seit T3 zusätzlich: monatliche Wiederherstellungs-Probe, stündliche Speicherplatzprüfung,
 * Überwachung/Systemmeldungen und deren Zustellung (AP-20261012-datensicherung-nas).
 * Wird per Konsole `system:planer` jede Minute aufgerufen (Dockerfile.app Crontab).
 *
 * tageslaufStatus-Werte: '' (noch kein Versuch), 'laufend', 'ok',
 * 'fehler' (Fehlschlag, Wiederholung folgt), 'fehlgeschlagen' (alle Versuche gescheitert) und
 * 'uebersprungen' (Probe-/Wartungs-Baseline bei Neuinstallation, s. probeBaselineSetzen(), E-021).
 * Seit AP-19: tägliche Datenbankwartung 'db_wartung' nach abgeschlossener Tagessicherung.
 */
final class Planer
{
    private const MAX_VERSUCHE = 4; // Erstversuch + 3 Wiederholungen
    private const WIEDERHOLUNG_MINUTEN = 30;
    private const HAENGENDER_LAUF_STUNDEN = 3;
    private const SPERR_WARTE_SEKUNDEN = 30; // wie sicherung:erstellen – kein unbegrenztes Blockieren
    private const PROBE_UHRZEIT = '04:00'; // O5: monatlich ab 04:00
    private const SPEICHERPLATZ_INTERVALL_SEKUNDEN = 3600; // höchstens einmal je Stunde

    /**
     * Reine Funktion ohne Seiteneffekte – testbar ohne DB.
     * @param array<string,mixed> $status aktuelle job_status-Zeile des Jobs (oder [])
     * @param string $periode 'tag' (Standard, tageslaufDatum = Y-m-d) oder 'monat' (Y-m) – T3 Vertrag Punkt 5
     * @return string|null 'erstversuch'|'wiederholung'|null
     */
    public static function faelligkeit(array $status, string $uhrzeit, \DateTimeImmutable $jetzt, string $periode = 'tag'): ?string
    {
        $heute = $periode === 'monat' ? $jetzt->format('Y-m') : $jetzt->format('Y-m-d');
        $tageslaufDatum = (string)($status['tageslaufDatum'] ?? '');
        $tageslaufStatus = (string)($status['tageslaufStatus'] ?? '');
        $versuche = (int)($status['versuche'] ?? 0);
        $naechsterVersuchAm = (string)($status['naechsterVersuchAm'] ?? '');

        if ($tageslaufDatum !== $heute) {
            // Neue Periode: erster Versuch, sobald die Uhrzeit erreicht ist (auch nachgeholt).
            return $jetzt->format('H:i') >= $uhrzeit ? 'erstversuch' : null;
        }
        if ($tageslaufStatus === 'ok' || $tageslaufStatus === 'fehlgeschlagen' || $tageslaufStatus === 'uebersprungen') {
            return null; // Heutiger Tageslauf bereits abgeschlossen (bzw. Baseline, Reviewbefund 5).
        }
        if ($versuche >= self::MAX_VERSUCHE) {
            return null;
        }
        if ($naechsterVersuchAm !== '' && $jetzt->format('Y-m-d H:i:s') < $naechsterVersuchAm) {
            return null; // 30-Minuten-Abstand noch nicht erreicht.
        }
        return $versuche > 0 ? 'wiederholung' : 'erstversuch';
    }

    /**
     * Ein Planer-Durchlauf. Reihenfolge laut T3-Vertrag (Punkt 5): Herzschlag, hängende
     * Läufe/abgelaufene Aufträge, Aufträge annehmen (sicherung + probe_wiederherstellung),
     * sicherung, db_wartung (AP-19), probe_wiederherstellung, speicherplatz, Überwachung, Zustellung, Aufräumen.
     * Jeder Schritt läuft in eigenem try/catch(\Throwable): ein Fehler in einem Schritt
     * darf die folgenden Schritte nie verhindern (E-022).
     * @return list<string> Meldungen für die CLI-Ausgabe
     */
    public function lauf(\PDO $db, \DateTimeImmutable $jetzt): array
    {
        $protokoll = new JobProtokoll($db, fn() => $jetzt);
        $jetztStr = $jetzt->format('Y-m-d H:i:s');
        $zeilen = [];
        $schritt = function (string $name, callable $fn) use (&$zeilen, $protokoll): void {
            try {
                $ergebnis = $fn();
                if (is_string($ergebnis) && $ergebnis !== '') {
                    $zeilen[] = $ergebnis;
                }
            } catch (\Throwable $e) {
                Logeintrag::ausnahme('planer', 'schritt_fehlgeschlagen', $e, ['schritt' => $name]);
            } finally {
                // Herzschlag nach jedem Schritt erneuern (nicht nur zu Laufbeginn) – wichtig für
                // lange Läufe (z. B. NAS-Abgleich in T4), damit der Watchdog den Planer
                // währenddessen nicht fälschlich als hängend meldet (Reviewbefund 14).
                try {
                    $protokoll->herzschlag('planer');
                } catch (\Throwable $e) {
                    Logeintrag::ausnahme('planer', 'herzschlag_fehlgeschlagen', $e, ['schritt' => $name]);
                }
            }
        };

        // 1. Herzschlag
        $schritt('herzschlag', function () use ($protokoll): void {
            $protokoll->herzschlag('planer');
        });

        // 2. Hängende Läufe (laeuftSeit älter als 3 h) abbrechen + abgelaufene Aufträge markieren
        $schritt('haengende-laeufe', function () use ($db, $jetzt, $jetztStr): void {
            $this->haengendeLaeufeAbschliessen($db, $jetzt);
            $db->prepare(
                "UPDATE job_auftraege SET status = 'abgelaufen', aktualisiertAm = ?
                 WHERE status = 'wartend' AND ablaufAm <> '' AND ablaufAm < ?"
            )->execute([$jetztStr, $jetztStr]);
        });

        // 3. Wartende Aufträge für 'sicherung' und 'probe_wiederherstellung' annehmen
        $auftragSicherung = null;
        $auftragProbe = null;
        $schritt('auftraege-annehmen', function () use (&$auftragSicherung, &$auftragProbe, $db, $jetztStr): void {
            $auftragSicherung = $this->auftragAnnehmen($db, 'sicherung', $jetztStr);
            $auftragProbe = $this->auftragAnnehmen($db, 'probe_wiederherstellung', $jetztStr);
        });

        // 4. Planmäßigen Job 'sicherung' ausführen
        $schritt('sicherung', function () use ($db, $protokoll, $jetzt, &$auftragSicherung) {
            $einstellungen = SystemEinstellungen::laden($db);
            $uhrzeit = (string)($einstellungen['sicherung']['uhrzeit'] ?? '02:00');
            $status = $protokoll->status('sicherung');
            $faellig = self::faelligkeit($status, $uhrzeit, $jetzt);
            if ($auftragSicherung !== null || $faellig !== null) {
                return RequestKontext::mit(
                    self::auftragRequestId($db, $auftragSicherung),
                    fn() => $this->sicherungAusfuehren($db, $protokoll, $jetzt, $status, $auftragSicherung, $faellig),
                );
            }
            return null;
        });

        // 4b. Datenbankwartung (täglich, im Sicherungsfenster nach der Tagessicherung – AP-19)
        $schritt('db_wartung', function () use ($db, $protokoll, $jetzt) {
            return $this->dbWartungAusfuehren($db, $protokoll, $jetzt);
        });

        // 5. Wiederherstellungs-Probe (monatlich, O5)
        $schritt('probe_wiederherstellung', function () use ($db, $protokoll, $jetzt, &$auftragProbe) {
            return RequestKontext::mit(
                self::auftragRequestId($db, $auftragProbe),
                fn() => $this->probeAusfuehren($db, $protokoll, $jetzt, $auftragProbe),
            );
        });

        // 5b. Lexware Office: Belege offener Projekte spiegeln (Modul lexoffice, stündlich, nur lesend – AP-20261126 B6)
        $schritt('lexoffice', function () use ($db, $jetzt) {
            $datei = rtrim(defined('MODULES_DIR') ? MODULES_DIR : dirname(__DIR__, 3) . '/modules/', '/\\') . '/lexoffice/backend/LexofficeJob.php';
            if (!is_file($datei) || !LicenseService::isModuleAllowed('lexoffice')) {
                return null;
            }
            require_once $datei;
            return \App\Modules\Lexoffice\LexofficeJob::lauf($db, $jetzt);
        });

        // 5c. Persönliche Stundenauswertung je Mitarbeiter per E-Mail (Zyklus/Uhrzeit aus Verwaltung → Allgemein)
        $schritt('ma_stundenmail', function () use ($db, $jetzt) {
            return \App\Services\MitarbeiterStundenMail::lauf($db, $jetzt);
        });

        // 6. Speicherplatz (höchstens einmal je Stunde, nur bei Zustandswechsel protokolliert)
        $schritt('speicherplatz', function () use ($db, $jetzt): void {
            $this->speicherplatzPruefen($db, $jetzt);
        });

        // 7. Überwachung (Systemmeldungen – Fehler/Ausbleiben/Entwarnung)
        $schritt('ueberwachung', function () use ($db, $jetzt): void {
            Ueberwachung::pruefen($db, $jetzt);
        });

        // 8. Zustellung der Systemmeldungen (Gesamtbudget 60 s, Reviewbefund 6)
        $schritt('zustellung', function () use ($db, $jetzt): void {
            (new MeldungsZustellung())->zustellen($db, $jetzt, 20, 30, 60);
        });

        // 9. Laufprotokoll aufräumen
        $schritt('aufraeumen', function () use ($protokoll): void {
            $protokoll->aufraeumen();
        });

        return $zeilen;
    }

    private function sicherungAusfuehren(
        \PDO $db,
        JobProtokoll $protokoll,
        \DateTimeImmutable $jetzt,
        array $status,
        ?string $auftragId,
        ?string $faellig,
    ): string {
        $heute = $jetzt->format('Y-m-d');
        $tageslaufHeute = ($status['tageslaufDatum'] ?? '') === $heute;
        $versucheVorher = $tageslaufHeute ? (int)($status['versuche'] ?? 0) : 0;
        $neueVersuche = $versucheVorher + 1;
        $ausloeser = $auftragId !== null ? 'manuell' : 'planer';

        $laufId = $protokoll->start('sicherung', $ausloeser);
        if ($faellig !== null) {
            $this->tageslaufSetzen($db, 'sicherung', $heute, 'laufend', $neueVersuche, '');
        }

        try {
            $ergebnis = Tagessicherung::erstelle($db, $jetzt, self::SPERR_WARTE_SEKUNDEN);
        } catch (\Throwable $e) {
            Logeintrag::ausnahme('planer', 'sicherung_fehlgeschlagen', $e, ['job' => 'sicherung', 'lauf' => $laufId]);
            $this->tageslaufFehlschlagBehandeln($db, 'sicherung', $protokoll, $jetzt, $heute, $laufId, $faellig, $auftragId, $neueVersuche, 'SICHERUNG_FEHLER', 'Tagessicherung fehlgeschlagen.');
            return 'sicherung: fehlgeschlagen';
        }

        // Eine gehaltene Sperre ist kein Erfolg – sonst würde eine durch einen anderen Vorgang
        // (z. B. gleichzeitiges Speichern) gesperrte Tagessicherung fälschlich als "ok" gezählt.
        if ($ergebnis === Tagessicherung::GESPERRT) {
            $this->tageslaufFehlschlagBehandeln($db, 'sicherung', $protokoll, $jetzt, $heute, $laufId, $faellig, $auftragId, $neueVersuche, 'SICHERUNG_GESPERRT', 'Tagessicherung war durch einen anderen Vorgang gesperrt.');
            return 'sicherung: gesperrt';
        }

        $protokoll->erfolg($laufId, ['ergebnis' => $ergebnis]);
        if ($faellig !== null || $auftragId !== null) {
            $this->tageslaufSetzen($db, 'sicherung', $heute, 'ok', 0, '');
        }
        if ($auftragId !== null) {
            $this->auftragAbschliessen($db, $auftragId, 'fertig', ['ergebnis' => $ergebnis], $jetzt);
        }
        return "sicherung: {$ergebnis}";
    }

    /**
     * Gemeinsame Fehlschlag-Behandlung für einen gescheiterten/gesperrten Tageslauf
     * (sicherung und probe_wiederherstellung, T3): Protokoll-Fehler, Tageslauf-Wiederholung
     * (bis zu self::MAX_VERSUCHE) bzw. manueller Auftrag → 'fehlgeschlagen' mit Fehlercode.
     */
    private function tageslaufFehlschlagBehandeln(
        \PDO $db,
        string $job,
        JobProtokoll $protokoll,
        \DateTimeImmutable $jetzt,
        string $periodenSchluessel,
        int $laufId,
        ?string $faellig,
        ?string $auftragId,
        int $neueVersuche,
        string $fehlerCode,
        string $fehlerMeldung,
    ): void {
        $protokoll->fehler($laufId, $fehlerCode, $fehlerMeldung);
        if ($faellig !== null) {
            $endgueltig = $neueVersuche >= self::MAX_VERSUCHE;
            $naechsterVersuchAm = $endgueltig ? '' : $jetzt->modify('+' . self::WIEDERHOLUNG_MINUTEN . ' minutes')->format('Y-m-d H:i:s');
            $this->tageslaufSetzen($db, $job, $periodenSchluessel, $endgueltig ? 'fehlgeschlagen' : 'fehler', $neueVersuche, $naechsterVersuchAm);
        }
        if ($auftragId !== null) {
            $this->auftragAbschliessen($db, $auftragId, 'fehlgeschlagen', ['fehlerCode' => $fehlerCode], $jetzt);
        }
    }

    private function tageslaufSetzen(\PDO $db, string $job, string $datum, string $status, int $versuche, string $naechsterVersuchAm): void
    {
        $db->prepare(
            'UPDATE job_status SET tageslaufDatum = ?, tageslaufStatus = ?, versuche = ?, naechsterVersuchAm = ? WHERE job = ?'
        )->execute([$datum, $status, $versuche, $naechsterVersuchAm, $job]);
    }

    private function haengendeLaeufeAbschliessen(\PDO $db, \DateTimeImmutable $jetzt): void
    {
        $jetztStr = $jetzt->format('Y-m-d H:i:s');
        $grenze = $jetzt->modify('-' . self::HAENGENDER_LAUF_STUNDEN . ' hours')->format('Y-m-d H:i:s');
        $ergebnisAbgebrochen = json_encode(['fehlerCode' => 'AUFTRAG_ABGEBROCHEN'], JSON_UNESCAPED_UNICODE) ?: '{}';

        $stmt = $db->prepare("SELECT job FROM job_status WHERE laeuftSeit <> '' AND laeuftSeit < ?");
        $stmt->execute([$grenze]);
        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $job) {
            $db->prepare("UPDATE job_laeufe SET status = 'abgebrochen', beendetAm = ? WHERE job = ? AND status = 'laufend'")
                ->execute([$jetztStr, $job]);
            $db->prepare("UPDATE job_status SET laeuftSeit = '' WHERE job = ?")->execute([$job]);
            // Ein zum hängenden Job gehörender manueller Auftrag darf nicht "laufend" bleiben,
            // sonst wartet die UI unbegrenzt auf ein Ergebnis, das nie kommt.
            $db->prepare("UPDATE job_auftraege SET status = 'fehlgeschlagen', aktualisiertAm = ?, ergebnis = ? WHERE job = ? AND status = 'laufend'")
                ->execute([$jetztStr, $ergebnisAbgebrochen, $job]);
        }

        // Sicherheitsnetz unabhängig von job_status: auch Aufträge, die seit über 3 h
        // "laufend" sind (aktualisiertAm), aber keinem (mehr) hängenden Job zugeordnet wurden.
        $db->prepare("UPDATE job_auftraege SET status = 'fehlgeschlagen', aktualisiertAm = ?, ergebnis = ? WHERE status = 'laufend' AND aktualisiertAm < ?")
            ->execute([$jetztStr, $ergebnisAbgebrochen, $grenze]);
    }

    /** AP-17: Request-ID der Anfrage, die den manuellen Auftrag angelegt hat ('' ohne Auftrag). */
    public static function auftragRequestId(\PDO $db, ?string $auftragId): string
    {
        if ($auftragId === null) {
            return '';
        }
        $stmt = $db->prepare('SELECT requestId FROM job_auftraege WHERE id = ?');
        $stmt->execute([$auftragId]);
        return (string)($stmt->fetchColumn() ?: '');
    }

    /** UPDATE … WHERE id = ? AND status = 'wartend' + rowCount()-Prüfung (E-003) gegen gleichzeitige Planer-Läufe. */
    private function auftragAnnehmen(\PDO $db, string $job, string $jetztStr): ?string
    {
        $stmt = $db->prepare("SELECT id FROM job_auftraege WHERE job = ? AND status = 'wartend' ORDER BY erstelltAm ASC LIMIT 1");
        $stmt->execute([$job]);
        $id = $stmt->fetchColumn();
        if ($id === false) return null;

        $upd = $db->prepare("UPDATE job_auftraege SET status = 'laufend', aktualisiertAm = ? WHERE id = ? AND status = 'wartend'");
        $upd->execute([$jetztStr, $id]);
        return $upd->rowCount() === 1 ? (string)$id : null;
    }

    /** @param array<string,mixed> $ergebnis */
    private function auftragAbschliessen(\PDO $db, string $id, string $status, array $ergebnis, \DateTimeImmutable $jetzt): void
    {
        $db->prepare('UPDATE job_auftraege SET status = ?, aktualisiertAm = ?, ergebnis = ? WHERE id = ?')
            ->execute([$status, $jetzt->format('Y-m-d H:i:s'), json_encode($ergebnis, JSON_UNESCAPED_UNICODE) ?: '{}', $id]);
    }

    private function probeAusfuehren(\PDO $db, JobProtokoll $protokoll, \DateTimeImmutable $jetzt, ?string $auftragId): ?string
    {
        $status = $protokoll->status('probe_wiederherstellung');

        // Abweichung (E-084, siehe AP-20261012-datensicherung-nas, Abschnitt 3 „T3“, Umsetzung
        // Runde 2, Reviewbefund 5): Eine frische Installation hat noch keinen
        // job_status-Datensatz für diesen Job. Ohne Baseline wäre die Probe schon beim
        // allerersten Planer-Lauf fällig (jeden Tag ab 04:00 Uhr, solange "noch nie gelaufen"),
        // noch bevor überhaupt eine Tagessicherung existiert – und das bricht den bestehenden
        // Test SystemPlanerApiTest::testPlanerErstelltTaeglicheSicherungNurEinmalUndSetztStatus
        // (genau 1 job_laeufe-Zeile nach dem ersten Planer-Lauf). Die Baseline wird daher nur
        // gesetzt, wenn noch kein gültiger (älterer) Tagesordner existiert – bei Updates
        // bestehender Installationen (ältere Tagessicherungen vorhanden) läuft die Probe
        // stattdessen normal zur ersten Fälligkeit. Status 'uebersprungen' statt 'ok' (E-021:
        // kein falscher Erfolg ohne tatsächliche Ausführung); faelligkeit() behandelt ihn für
        // die laufende Periode wie abgeschlossen. Manuelles Anfordern (job_anfordern) läuft
        // unabhängig davon sofort.
        if ($status === [] && $auftragId === null && !WiederherstellungsProbe::hatGueltigenTagesordnerVor($jetzt->format('Y-m-d'))) {
            $this->probeBaselineSetzen($db, $jetzt->format('Y-m'));
            return null;
        }

        $faellig = self::faelligkeit($status, self::PROBE_UHRZEIT, $jetzt, 'monat');
        if ($auftragId === null && $faellig === null) {
            return null;
        }

        $periodenSchluessel = $jetzt->format('Y-m');
        $periodeAktuell = ($status['tageslaufDatum'] ?? '') === $periodenSchluessel;
        $versucheVorher = $periodeAktuell ? (int)($status['versuche'] ?? 0) : 0;
        $neueVersuche = $versucheVorher + 1;
        $ausloeser = $auftragId !== null ? 'manuell' : 'planer';

        $laufId = $protokoll->start('probe_wiederherstellung', $ausloeser);
        if ($faellig !== null) {
            $this->tageslaufSetzen($db, 'probe_wiederherstellung', $periodenSchluessel, 'laufend', $neueVersuche, '');
        }

        try {
            $ergebnis = WiederherstellungsProbe::pruefe();
        } catch (\Throwable $e) {
            $code = $e->getMessage();
            if (!isset(WiederherstellungsProbe::FEHLER_TEXTE[$code])) {
                $code = WiederherstellungsProbe::FEHLER_DEFEKT;
            }
            $text = WiederherstellungsProbe::FEHLER_TEXTE[$code];
            Logeintrag::ausnahme('planer', 'probe_fehlgeschlagen', $e, ['job' => 'probe_wiederherstellung', 'lauf' => $laufId]);
            $this->tageslaufFehlschlagBehandeln($db, 'probe_wiederherstellung', $protokoll, $jetzt, $periodenSchluessel, $laufId, $faellig, $auftragId, $neueVersuche, $code, $text);
            return 'probe_wiederherstellung: fehlgeschlagen';
        }

        $protokoll->erfolg($laufId, $ergebnis);
        if ($faellig !== null || $auftragId !== null) {
            $this->tageslaufSetzen($db, 'probe_wiederherstellung', $periodenSchluessel, 'ok', 0, '');
        }
        if ($auftragId !== null) {
            $this->auftragAbschliessen($db, $auftragId, 'fertig', ['ergebnis' => $ergebnis], $jetzt);
        }
        return 'probe_wiederherstellung: ok';
    }

    /**
     * Datenbankwartung (AP-19): fällig ab der Sicherungsuhrzeit, aber erst, wenn der heutige
     * Sicherungslauf abgeschlossen ist – so liegt vor einem VACUUM immer eine frische Sicherung
     * vor (VACUUM nur nach 'ok'). Bei einer frischen Installation (noch nie gelaufen) wird der
     * erste Tag als 'uebersprungen' markiert (Baseline wie bei der Probe, E-021), damit der erste
     * Planer-Lauf nur die Sicherung protokolliert. Integritätsfehler sind sofort endgültig.
     */
    private function dbWartungAusfuehren(\PDO $db, JobProtokoll $protokoll, \DateTimeImmutable $jetzt): ?string
    {
        $status = $protokoll->status('db_wartung');
        $heute = $jetzt->format('Y-m-d');
        if ((string)($status['letzterLaufAm'] ?? '') === '' && (string)($status['tageslaufDatum'] ?? '') === '') {
            $this->sicherstellenJobStatus($db, 'db_wartung');
            $this->tageslaufSetzen($db, 'db_wartung', $heute, 'uebersprungen', 0, '');
            return null;
        }

        $sicherung = $protokoll->status('sicherung');
        $sicherungAbgeschlossen = ($sicherung['tageslaufDatum'] ?? '') === $heute
            && in_array((string)($sicherung['tageslaufStatus'] ?? ''), ['ok', 'fehlgeschlagen'], true);
        if (!$sicherungAbgeschlossen) {
            return null;
        }
        $uhrzeit = (string)(SystemEinstellungen::laden($db)['sicherung']['uhrzeit'] ?? '02:00');
        $faellig = self::faelligkeit($status, $uhrzeit, $jetzt);
        if ($faellig === null) {
            return null;
        }

        $versucheVorher = ($status['tageslaufDatum'] ?? '') === $heute ? (int)($status['versuche'] ?? 0) : 0;
        $neueVersuche = $versucheVorher + 1;
        $laufId = $protokoll->start('db_wartung', 'planer');
        $this->tageslaufSetzen($db, 'db_wartung', $heute, 'laufend', $neueVersuche, '');

        try {
            $kennzahlen = DbWartung::ausfuehren($db, ($sicherung['tageslaufStatus'] ?? '') === 'ok');
        } catch (\Throwable $e) {
            $code = isset(DbWartung::FEHLER_TEXTE[$e->getMessage()]) ? $e->getMessage() : DbWartung::FEHLER_ALLGEMEIN;
            if ($code === DbWartung::FEHLER_ALLGEMEIN) {
                Logeintrag::ausnahme('planer', 'db_wartung_fehlgeschlagen', $e, ['job' => 'db_wartung', 'lauf' => $laufId]);
            }
            // Beschädigte Datenbank wird durch Wiederholen nicht besser – sofort melden.
            $versuche = $code === DbWartung::FEHLER_INTEGRITAET ? self::MAX_VERSUCHE : $neueVersuche;
            $this->tageslaufFehlschlagBehandeln($db, 'db_wartung', $protokoll, $jetzt, $heute, $laufId, $faellig, null, $versuche, $code, DbWartung::FEHLER_TEXTE[$code]);
            return 'db_wartung: fehlgeschlagen';
        }

        $protokoll->erfolg($laufId, $kennzahlen);
        $this->tageslaufSetzen($db, 'db_wartung', $heute, 'ok', 0, '');
        return 'db_wartung: ok';
    }

    /**
     * Markiert den laufenden Monat als übersprungen, ohne die Probe auszuführen (s.
     * probeAusfuehren()). Status 'uebersprungen' statt 'ok' (Reviewbefund 5, E-021): kein
     * falscher Erfolg ohne tatsächliche Ausführung.
     */
    private function probeBaselineSetzen(\PDO $db, string $periodenSchluessel): void
    {
        $db->prepare(
            "INSERT INTO job_status (job, letzterLaufAm, letzterErfolgAm, letzterFehlerAm, fehlerCode, stoerungSeit,
                                      laeuftSeit, tageslaufDatum, tageslaufStatus, versuche, naechsterVersuchAm)
             VALUES ('probe_wiederherstellung', '', '', '', '', '', '', ?, 'uebersprungen', 0, '')
             ON CONFLICT(job) DO NOTHING"
        )->execute([$periodenSchluessel]);
    }

    /**
     * Freier Speicherplatz in BACKUP_DIR (T3, E3): höchstens einmal je Stunde geprüft; ein
     * job_laeufe-Eintrag entsteht nur bei Zustandswechsel (sonst würde die Stundenprüfung das
     * Protokoll füllen). Liefert disk_free_space() false, wird der Job ohne Fehler übersprungen.
     */
    private function speicherplatzPruefen(\PDO $db, \DateTimeImmutable $jetzt): void
    {
        $jetztStr = $jetzt->format('Y-m-d H:i:s');
        $stmt = $db->prepare('SELECT * FROM job_status WHERE job = ?');
        $stmt->execute(['speicherplatz']);
        $vorher = $stmt->fetch();
        $vorher = is_array($vorher) ? $vorher : [];

        $letzterLaufAm = (string)($vorher['letzterLaufAm'] ?? '');
        if ($letzterLaufAm !== '' && (strtotime($jetztStr) - strtotime($letzterLaufAm)) < self::SPEICHERPLATZ_INTERVALL_SEKUNDEN) {
            return;
        }

        // Kein @ (E-063, der globale Error-Handler wirft trotzdem) – explizite Prüfung des
        // Verzeichnisses plus vorübergehend deaktivierter Error-Handler für disk_free_space()
        // selbst (kann z. B. bei Rechteproblemen eine Warnung auslösen).
        $backupDir = rtrim(BACKUP_DIR, '/\\');
        if (!is_dir($backupDir)) {
            return; // "wird der Job uebersprungen (kein Fehler)"
        }
        set_error_handler(static fn (): bool => true);
        try {
            $frei = disk_free_space($backupDir);
        } finally {
            restore_error_handler();
        }
        if ($frei === false) {
            return; // "wird der Job uebersprungen (kein Fehler)"
        }

        $einstellungen = SystemEinstellungen::laden($db);
        $minMb = (int)($einstellungen['ueberwachung']['speicherMinMb'] ?? 1024);
        $freiMb = (int)floor($frei / 1024 / 1024);
        $istKnapp = $freiMb < $minMb;
        $vorherigerFehlerCode = (string)($vorher['fehlerCode'] ?? '');
        $neuerFehlerCode = $istKnapp ? 'SPEICHER_KNAPP' : '';

        $this->sicherstellenJobStatus($db, 'speicherplatz');

        if ($neuerFehlerCode !== $vorherigerFehlerCode) {
            $protokoll = new JobProtokoll($db, fn() => $jetzt);
            $laufId = $protokoll->start('speicherplatz', 'planer');
            if ($istKnapp) {
                $protokoll->fehler($laufId, 'SPEICHER_KNAPP', 'Freier Speicherplatz unterschreitet die eingestellte Mindestgrenze.');
            } else {
                $protokoll->erfolg($laufId, ['freiMb' => $freiMb]);
            }
            return;
        }

        if ($istKnapp) {
            $db->prepare("UPDATE job_status SET letzterLaufAm = ?, letzterFehlerAm = ? WHERE job = 'speicherplatz'")
                ->execute([$jetztStr, $jetztStr]);
            $db->prepare("UPDATE job_status SET stoerungSeit = ? WHERE job = 'speicherplatz' AND stoerungSeit = ''")
                ->execute([$jetztStr]);
        } else {
            $db->prepare("UPDATE job_status SET letzterLaufAm = ?, letzterErfolgAm = ? WHERE job = 'speicherplatz'")
                ->execute([$jetztStr, $jetztStr]);
        }
    }

    private function sicherstellenJobStatus(\PDO $db, string $job): void
    {
        $db->prepare(
            "INSERT INTO job_status (job, letzterLaufAm, letzterErfolgAm, letzterFehlerAm, fehlerCode, stoerungSeit,
                                      laeuftSeit, tageslaufDatum, tageslaufStatus, versuche, naechsterVersuchAm)
             VALUES (?, '', '', '', '', '', '', '', '', 0, '')
             ON CONFLICT(job) DO NOTHING"
        )->execute([$job]);
    }
}
