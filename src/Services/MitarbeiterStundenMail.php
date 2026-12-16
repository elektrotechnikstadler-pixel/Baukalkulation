<?php
declare(strict_types=1);

namespace App\Services;

use App\Services\Jobs\SmtpKonfig;
use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Persönliche Stundenauswertung je Mitarbeiter per E-Mail (Verwaltung → Allgemein).
 * Zyklus (täglich Mo–Fr / wöchentlich / monatlich) und Uhrzeit sind einstellbar; der
 * Versand läuft als Schritt im minütlichen Planer (system:planer). Empfänger ist die
 * E-Mail aus der Benutzerverwaltung. Stichtag ist immer der Vortag des Versands.
 * Inhalt: Ist/Soll Woche + Monat sowie fehlende, fehlerhafte und abweichende Buchungen.
 */
final class MitarbeiterStundenMail
{
    public const ZYKLEN = ['taeglich', 'woechentlich', 'monatlich'];
    private const STATUS_DATEI = 'ma_stundenmail_status.json';
    private const MAX_VERSUCHE = 3;
    private const WIEDERHOLUNG_MINUTEN = 30;
    private const WOCHENTAGE = ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    private const MONATE = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    private const TYP_LABEL = ['arbeit' => 'Arbeit', 'urlaub' => 'Urlaub', 'krank' => 'Krank', 'feiertag' => 'Feiertag', 'gleitzeit' => 'Gleitzeit', 'abwesend' => 'Abwesend', 'sonstig' => 'Sonstiges'];

    /**
     * Normalisierte Einstellungen aus erinnerung_settings.
     * @param array<string,mixed> $er
     * @return array{aktiv:bool,zyklus:string,wochentag:int,monatstag:int,uhrzeit:string,nurBeiFehlern:bool}
     */
    public static function einstellungen(array $er): array
    {
        $zyklus = (string)($er['ma_stundenmail_zyklus'] ?? 'woechentlich');
        $uhrzeit = (string)($er['ma_stundenmail_uhrzeit'] ?? '07:00');
        return [
            'aktiv' => (bool)($er['ma_stundenmail_aktiv'] ?? false),
            'zyklus' => in_array($zyklus, self::ZYKLEN, true) ? $zyklus : 'woechentlich',
            'wochentag' => max(1, min(7, (int)($er['ma_stundenmail_wochentag'] ?? 1))),
            'monatstag' => max(1, min(28, (int)($er['ma_stundenmail_monatstag'] ?? 1))),
            'uhrzeit' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $uhrzeit) ? $uhrzeit : '07:00',
            'nurBeiFehlern' => (bool)($er['ma_stundenmail_nur_bei_fehlern'] ?? false),
        ];
    }

    /**
     * Liefert den Perioden-Schlüssel, wenn der Versand jetzt fällig ist (sonst null).
     * Verpasste Termine (Server aus) werden innerhalb derselben Woche/desselben Monats nachgeholt.
     * @param array{zyklus:string,wochentag:int,monatstag:int,uhrzeit:string} $cfg
     */
    public static function periodenSchluessel(array $cfg, \DateTimeImmutable $jetzt): ?string
    {
        $zeitErreicht = $jetzt->format('H:i') >= $cfg['uhrzeit'];
        if ($cfg['zyklus'] === 'taeglich') {
            return ((int)$jetzt->format('N') <= 5 && $zeitErreicht) ? 'T' . $jetzt->format('Y-m-d') : null;
        }
        if ($cfg['zyklus'] === 'monatlich') {
            $tag = (int)$jetzt->format('j');
            $faellig = $tag > $cfg['monatstag'] || ($tag === $cfg['monatstag'] && $zeitErreicht);
            return $faellig ? 'M' . $jetzt->format('Y-m') : null;
        }
        $wt = (int)$jetzt->format('N');
        $faellig = $wt > $cfg['wochentag'] || ($wt === $cfg['wochentag'] && $zeitErreicht);
        return $faellig ? 'W' . $jetzt->format('o-W') : null;
    }

    /**
     * Zeiträume zum Stichtag: laufende Woche (Mo–Stichtag), laufender Monat (1.–Stichtag) und
     * der Prüfzeitraum für die Fehlerliste (frühester der beiden Starts bis Stichtag).
     * @return array{woche:array{0:string,1:string},monat:array{0:string,1:string},pruefung:array{0:string,1:string}}
     */
    public static function zeitraeume(string $stichtag): array
    {
        $tag = new \DateTimeImmutable($stichtag);
        $wocheVon = $tag->modify('-' . ((int)$tag->format('N') - 1) . ' days')->format('Y-m-d');
        $monatVon = $tag->format('Y-m-01');
        return [
            'woche' => [$wocheVon, $stichtag],
            'monat' => [$monatVon, $stichtag],
            'pruefung' => [min($wocheVon, $monatVon), $stichtag],
        ];
    }

    /**
     * Mitarbeiter mit Zeiterfassung und gültiger E-Mail (Benutzerverwaltung).
     * @return list<array<string,mixed>>
     */
    public static function empfaenger(\PDO $db, ?string $nurUsername = null): array
    {
        $stmt = $db->prepare(
            'SELECT username, kuerzel, email, sollstundenTag, sollTageWoche, arbeitstage, sollzeitJeWochentag,
                    sollstundenMo, sollstundenDi, sollstundenMi, sollstundenDo, sollstundenFr, sollstundenSa, sollstundenSo
               FROM users WHERE role != ? AND COALESCE(showInZeitverwaltung, 1) != 0 ORDER BY LOWER(username)'
        );
        $stmt->execute(['admin']);
        $liste = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $u) {
            if ($nurUsername !== null && strcasecmp((string)$u['username'], $nurUsername) !== 0) {
                continue;
            }
            $u['email'] = trim((string)($u['email'] ?? ''));
            $liste[] = $u;
        }
        return $liste;
    }

    /**
     * Auswertung eines Mitarbeiters zum Stichtag (inkl. fertigem Mailtext).
     * @param array<string,mixed> $settings settings-Zeile (Feiertage, Custom-Typen, Firma)
     * @param array<string,mixed> $user
     * @return array<string,mixed>
     */
    public static function bericht(\PDO $db, array $settings, array $user, string $stichtag): array
    {
        $zr = self::zeitraeume($stichtag);
        [$von, $bis] = $zr['pruefung'];
        $username = (string)$user['username'];

        $stmt = $db->prepare(
            'SELECT entryId, datum, typ, stunden, tagesanteil, baustelleId, baustelleName, errorCode, errorMessage, bemerkung
               FROM zeiterfassung WHERE username = ? AND datum >= ? AND datum <= ? ORDER BY datum, entryId'
        );
        $stmt->execute([$username, $von, $bis]);
        $entries = $stmt->fetchAll(\PDO::FETCH_ASSOC);

        $custom = Feiertage::customAusEinstellungen($settings);
        $feiertage = Feiertage::fuerJahr((int)substr($von, 0, 4), $custom) + Feiertage::fuerJahr((int)substr($bis, 0, 4), $custom);
        $customTypen = is_array($settings['ze_custom_typen'] ?? null) ? $settings['ze_custom_typen'] : [];

        $woche = IstSollPruefung::zeitraum($user, $entries, $zr['woche'][0], $zr['woche'][1], $feiertage, $customTypen);
        $monat = IstSollPruefung::zeitraum($user, $entries, $zr['monat'][0], $zr['monat'][1], $feiertage, $customTypen);
        $gesamt = IstSollPruefung::zeitraum($user, $entries, $von, $bis, $feiertage, $customTypen);

        $namen = self::projektNamen($db, $entries);
        $fehlerhaft = [];
        foreach ($entries as $e) {
            $code = (string)($e['errorCode'] ?? '');
            if ($code === '' || $code === 'ZE005' || self::azGesperrt($namen, $e, $user)) {
                continue;
            }
            $fehlerhaft[] = [
                'datum' => (string)$e['datum'],
                'code' => $code,
                'projekt' => self::projektName($namen, $e),
                'stunden' => round((float)$e['stunden'], 2),
                'meldung' => (string)($e['errorMessage'] ?? '') !== '' ? (string)$e['errorMessage'] : BuchungValidator::message($code),
            ];
        }

        $bericht = [
            'username' => $username,
            'email' => (string)($user['email'] ?? ''),
            'stichtag' => $stichtag,
            'woche' => $woche,
            'monat' => $monat,
            'fehlend' => $gesamt['fehlend'],
            'abweichung' => $gesamt['abweichung'],
            'fehlerhaft' => $fehlerhaft,
            'tage' => self::tagesliste($user, $entries, $gesamt, $feiertage, $customTypen, $namen),
        ];
        $bericht['anzahlBefunde'] = count($bericht['fehlend']) + count($bericht['abweichung']) + count($fehlerhaft);
        $firma = (string)($settings['firma_name'] ?? 'Baukalkulation');
        $bericht['betreff'] = 'Ihre Stundenauswertung bis ' . self::datumDe($stichtag) . ' – '
            . ($bericht['anzahlBefunde'] > 0 ? $bericht['anzahlBefunde'] . ' Punkt(e) zu prüfen' : 'alles in Ordnung') . ' – ' . $firma;
        $bericht['html'] = self::mailHtml($bericht, $firma);
        return $bericht;
    }

    /**
     * Planer-Schritt: versendet fällige Mails (je Mitarbeiter höchstens einmal pro Periode,
     * fehlgeschlagene Empfänger bis zu 3× im Abstand von 30 min).
     * @param (callable(string,string,string,string,string,string):void)|null $sender
     */
    public static function lauf(\PDO $db, \DateTimeImmutable $jetzt, ?callable $sender = null, ?string $statusDatei = null): ?string
    {
        $statusDatei ??= DATA_DIR . self::STATUS_DATEI;
        $cfg = self::einstellungen(self::erinnerungSettings($db));
        if (!$cfg['aktiv']) {
            return null;
        }
        $schluessel = self::periodenSchluessel($cfg, $jetzt);
        if ($schluessel === null) {
            return null;
        }
        $status = self::statusLaden($statusDatei);
        if (($status['schluessel'] ?? '') !== $schluessel) {
            $status = ['schluessel' => $schluessel, 'erledigt' => [], 'versuche' => [], 'naechsterVersuch' => ''];
        }
        if ((string)$status['naechsterVersuch'] !== '' && $jetzt->format('Y-m-d H:i:s') < (string)$status['naechsterVersuch']) {
            return null;
        }

        $offen = array_values(array_filter(
            self::empfaenger($db),
            static fn(array $u): bool => empty($status['erledigt'][strtolower((string)$u['username'])])
                && (int)($status['versuche'][strtolower((string)$u['username'])] ?? 0) < self::MAX_VERSUCHE
        ));
        if ($offen === []) {
            return null;
        }

        $ergebnis = self::versenden($db, $offen, $jetzt->modify('-1 day')->format('Y-m-d'), $cfg['nurBeiFehlern'], $sender);
        foreach ($ergebnis['gesendet'] as $u) {
            $status['erledigt'][strtolower($u)] = true;
        }
        foreach ($ergebnis['uebersprungen'] as $u) {
            $status['erledigt'][strtolower($u['username'])] = true;
        }
        foreach ($ergebnis['fehler'] as $u) {
            $k = strtolower($u['username']);
            $status['versuche'][$k] = (int)($status['versuche'][$k] ?? 0) + 1;
        }
        $status['naechsterVersuch'] = $ergebnis['fehler'] !== []
            ? $jetzt->modify('+' . self::WIEDERHOLUNG_MINUTEN . ' minutes')->format('Y-m-d H:i:s')
            : '';
        self::statusSpeichern($statusDatei, $status);

        $zeile = 'ma_stundenmail: ' . count($ergebnis['gesendet']) . ' gesendet, ' . count($ergebnis['fehler']) . ' Fehler';
        self::log(dirname($statusDatei), $zeile . ($ergebnis['fehler'] !== [] ? ' (' . implode('; ', array_map(static fn($f) => $f['username'] . ': ' . $f['grund'], $ergebnis['fehler'])) . ')' : ''));
        return $zeile;
    }

    /**
     * Sofortversand (Admin-Button): ignoriert Zyklus und Status, Stichtag = Vortag.
     * @param list<array<string,mixed>> $mitarbeiter
     * @param (callable(string,string,string,string,string,string):void)|null $sender
     * @return array{gesendet:list<string>,uebersprungen:list<array{username:string,grund:string}>,fehler:list<array{username:string,grund:string}>}
     */
    public static function versenden(\PDO $db, array $mitarbeiter, string $stichtag, bool $nurBeiFehlern = false, ?callable $sender = null): array
    {
        $settings = self::settings($db);
        $sender ??= self::smtpSender($db);
        $ergebnis = ['gesendet' => [], 'uebersprungen' => [], 'fehler' => []];
        foreach ($mitarbeiter as $user) {
            $username = (string)$user['username'];
            $email = trim((string)($user['email'] ?? ''));
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $ergebnis['uebersprungen'][] = ['username' => $username, 'grund' => 'keine gültige E-Mail in der Benutzerverwaltung'];
                continue;
            }
            try {
                $bericht = self::bericht($db, $settings, $user, $stichtag);
                if ($nurBeiFehlern && $bericht['anzahlBefunde'] === 0) {
                    $ergebnis['uebersprungen'][] = ['username' => $username, 'grund' => 'keine Auffälligkeiten'];
                    continue;
                }
                $pdf = self::pdf($bericht, (string)($settings['firma_name'] ?? 'Baukalkulation'));
                $sender($email, $username, (string)$bericht['betreff'], (string)$bericht['html'], $pdf, 'Stundenauswertung_' . $username . '_' . $stichtag . '.pdf');
                $ergebnis['gesendet'][] = $username;
            } catch (\Throwable $e) {
                $ergebnis['fehler'][] = ['username' => $username, 'grund' => $e->getMessage()];
            }
        }
        return $ergebnis;
    }

    /** @param array<string,mixed> $bericht */
    public static function pdf(array $bericht, string $firma): string
    {
        $rows = '';
        foreach ($bericht['tage'] as $t) {
            $farbe = $t['hinweis'] === '' ? '' : ' style="background:#FDECEA"';
            $rows .= '<tr' . $farbe . '><td>' . self::esc($t['wochentag'] . ' ' . self::datumDe($t['datum'])) . '</td>'
                . '<td class="num">' . self::h2($t['soll']) . '</td><td class="num">' . self::h2($t['ist']) . '</td>'
                . '<td class="num">' . self::vz($t['diff']) . '</td><td>' . self::esc($t['buchungen']) . '</td><td>' . self::esc($t['hinweis']) . '</td></tr>';
        }
        $html = '<html><head><meta charset="utf-8"><style>'
            . 'body{font-family:DejaVu Sans,Arial,sans-serif;font-size:10px;color:#1a1a2e}h1{font-size:15px;margin:0 0 2px}'
            . 'h2{font-size:11px;color:#555;margin:0 0 12px;font-weight:400}table{width:100%;border-collapse:collapse;margin-bottom:12px}'
            . 'th,td{border:1px solid #ccc;padding:4px 6px;text-align:left;vertical-align:top}th{background:#00B4D8;color:#fff}'
            . 'td.num,th.num{text-align:right;white-space:nowrap}thead{display:table-header-group}tr{page-break-inside:avoid}'
            . '</style></head><body>'
            . '<h1>Stundenauswertung ' . self::esc($bericht['username']) . '</h1>'
            . '<h2>' . self::esc($firma) . ' · Stand ' . self::datumDe((string)$bericht['stichtag']) . ' · erstellt am ' . date('d.m.Y') . '</h2>'
            . self::summenTabelle($bericht)
            . '<table><thead><tr><th>Tag</th><th class="num">Soll</th><th class="num">Ist</th><th class="num">+/-</th><th>Buchungen</th><th>Hinweis</th></tr></thead>'
            . '<tbody>' . $rows . '</tbody></table>'
            . self::befundListenHtml($bericht)
            . '</body></html>';
        $opts = new Options();
        $opts->set('isRemoteEnabled', false);
        $opts->set('defaultFont', 'DejaVu Sans');
        $dompdf = new Dompdf($opts);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        return (string)$dompdf->output();
    }

    // ── intern ───────────────────────────────────────────────────

    /** @param array<string,mixed> $bericht */
    private static function mailHtml(array $bericht, string $firma): string
    {
        $status = $bericht['anzahlBefunde'] === 0
            ? '<p style="color:#2E7D32;font-weight:700">✔ Alle Buchungen vollständig – Ist erreicht das Soll.</p>'
            : '<p style="color:#C62828;font-weight:700">⚠ Bitte prüfen: ' . (int)$bericht['anzahlBefunde'] . ' fehlende oder fehlerhafte Buchung(en).</p>';
        return '<div style="font-family:Arial,sans-serif;font-size:14px;color:#1a1a2e">'
            . '<p>Hallo ' . self::esc($bericht['username']) . ',</p>'
            . '<p>hier Ihre Stundenauswertung mit Stand ' . self::datumDe((string)$bericht['stichtag']) . '.</p>'
            . $status
            . self::summenTabelle($bericht)
            . self::befundListenHtml($bericht)
            . '<p>Bitte fehlende oder fehlerhafte Buchungen in der Stundenerfassung nachtragen bzw. korrigieren. '
            . 'Die Tagesübersicht finden Sie im PDF-Anhang.</p>'
            . '<p style="color:#888;font-size:12px">Automatische Nachricht von ' . self::esc($firma) . '.</p></div>';
    }

    /** @param array<string,mixed> $bericht */
    private static function summenTabelle(array $bericht): string
    {
        $kw = (new \DateTimeImmutable((string)$bericht['woche']['von']))->format('W');
        $monat = self::MONATE[(int)substr((string)$bericht['monat']['von'], 5, 2)] . ' ' . substr((string)$bericht['monat']['von'], 0, 4);
        $zeile = static function (string $label, array $z): string {
            $ok = (float)$z['diff'] > -0.01; // Ist ≥ Soll
            return '<tr><td style="padding:4px 8px;border:1px solid #ccc">' . self::esc($label)
                . '</td><td style="padding:4px 8px;border:1px solid #ccc;text-align:right">' . self::h2($z['ist'])
                . '</td><td style="padding:4px 8px;border:1px solid #ccc;text-align:right">' . self::h2($z['soll'])
                . '</td><td style="padding:4px 8px;border:1px solid #ccc;text-align:right;font-weight:700;color:' . ($ok ? '#2E7D32' : '#C62828') . '">'
                . ($ok ? '✔ ' : '') . self::vz($z['diff']) . '</td></tr>';
        };
        return '<table style="border-collapse:collapse;margin:8px 0 14px"><thead><tr>'
            . '<th style="padding:4px 8px;border:1px solid #ccc;background:#00B4D8;color:#fff;text-align:left">Zeitraum</th>'
            . '<th style="padding:4px 8px;border:1px solid #ccc;background:#00B4D8;color:#fff">Ist</th>'
            . '<th style="padding:4px 8px;border:1px solid #ccc;background:#00B4D8;color:#fff">Soll</th>'
            . '<th style="padding:4px 8px;border:1px solid #ccc;background:#00B4D8;color:#fff">Ist − Soll</th></tr></thead><tbody>'
            . $zeile('Woche (KW ' . $kw . ', bis ' . self::datumDe((string)$bericht['stichtag']) . ')', $bericht['woche'])
            . $zeile('Monat ' . $monat . ' (bis ' . self::datumDe((string)$bericht['stichtag']) . ')', $bericht['monat'])
            . '</tbody></table>';
    }

    /** @param array<string,mixed> $bericht */
    private static function befundListenHtml(array $bericht): string
    {
        $out = '';
        if ($bericht['fehlend'] !== []) {
            $out .= '<p style="margin:10px 0 4px;font-weight:700">Fehlende Buchungen (' . count($bericht['fehlend']) . '):</p><ul style="margin:0 0 8px">';
            foreach ($bericht['fehlend'] as $d) {
                $out .= '<li>' . self::WOCHENTAGE[(int)(new \DateTimeImmutable($d))->format('N')] . ' ' . self::datumDe($d) . ' – keine Buchung</li>';
            }
            $out .= '</ul>';
        }
        if ($bericht['fehlerhaft'] !== []) {
            $out .= '<p style="margin:10px 0 4px;font-weight:700">Fehlerhafte Buchungen (' . count($bericht['fehlerhaft']) . '):</p><ul style="margin:0 0 8px">';
            foreach ($bericht['fehlerhaft'] as $f) {
                $out .= '<li>' . self::datumDe($f['datum']) . ($f['projekt'] !== '' ? ' · ' . self::esc($f['projekt']) : '') . ' · ' . self::h2($f['stunden'])
                    . ' – ' . self::esc($f['meldung']) . ' (' . self::esc($f['code']) . ')</li>';
            }
            $out .= '</ul>';
        }
        if ($bericht['abweichung'] !== []) {
            $out .= '<p style="margin:10px 0 4px;font-weight:700">Tage mit Ist < Soll (' . count($bericht['abweichung']) . '):</p><ul style="margin:0 0 8px">';
            foreach ($bericht['abweichung'] as $a) {
                $out .= '<li>' . self::WOCHENTAGE[(int)(new \DateTimeImmutable($a['datum']))->format('N')] . ' ' . self::datumDe($a['datum'])
                    . ': Ist ' . self::h2($a['ist']) . ' / Soll ' . self::h2($a['soll']) . ' (' . self::vz($a['diff']) . ')</li>';
            }
            $out .= '</ul>';
        }
        return $out;
    }

    /**
     * @param list<array<string,mixed>> $entries
     * @param array{von:string,bis:string,fehlend:list<string>,abweichung:list<array{datum:string,soll:float,ist:float,diff:float}>} $pruefung
     * @param array<string,string> $feiertage
     * @param array<int|string,mixed> $customTypen
     * @param array<int,array{name:string,blocked:list<string>}> $namen
     * @return list<array{datum:string,wochentag:string,soll:float,ist:float,diff:float,buchungen:string,hinweis:string}>
     */
    private static function tagesliste(array $user, array $entries, array $pruefung, array $feiertage, array $customTypen, array $namen): array
    {
        $jeTag = [];
        foreach ($entries as $e) {
            $jeTag[(string)$e['datum']][] = $e;
        }
        $fehlend = array_flip($pruefung['fehlend']);
        $abw = array_flip(array_column($pruefung['abweichung'], 'datum'));
        $liste = [];
        for ($t = new \DateTimeImmutable($pruefung['von']); $t->format('Y-m-d') <= $pruefung['bis']; $t = $t->modify('+1 day')) {
            $d = $t->format('Y-m-d');
            $soll = Sollzeit::tagesSoll($user, $d);
            $tagEntries = $jeTag[$d] ?? [];
            if ($soll <= 0.0 && $tagEntries === []) {
                continue;
            }
            $ist = 0.0;
            $teile = [];
            foreach ($tagEntries as $e) {
                $ist += Sollzeit::istStundenEintrag($user, $e, $customTypen);
                $typ = (string)$e['typ'];
                $projekt = self::projektName($namen, $e);
                $teile[] = (self::TYP_LABEL[$typ] ?? $typ) . ($projekt !== '' ? ' ' . $projekt : '') . ' ' . self::h2((float)$e['stunden']);
            }
            $hinweis = '';
            if ($tagEntries === [] && isset($feiertage[$d])) {
                $ist = $soll;
                $teile[] = 'Feiertag: ' . $feiertage[$d];
            } elseif (isset($fehlend[$d])) {
                $hinweis = 'Keine Buchung';
            } elseif (isset($abw[$d])) {
                $hinweis = 'Ist < Soll';
            }
            $liste[] = [
                'datum' => $d,
                'wochentag' => self::WOCHENTAGE[(int)$t->format('N')],
                'soll' => round($soll, 2),
                'ist' => round($ist, 2),
                'diff' => round($ist - $soll, 2),
                'buchungen' => implode(' · ', $teile),
                'hinweis' => $hinweis,
            ];
        }
        return $liste;
    }

    /**
     * @param list<array<string,mixed>> $entries
     * @return array<int,array{name:string,blocked:list<string>}>
     */
    private static function projektNamen(\PDO $db, array $entries): array
    {
        $ids = array_values(array_unique(array_filter(array_map(static fn($e) => (int)($e['baustelleId'] ?? 0), $entries))));
        if ($ids === []) {
            return [];
        }
        $stmt = $db->prepare('SELECT id, name, data FROM baustellen WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $stmt->execute($ids);
        $map = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $b) {
            $data = json_decode((string)($b['data'] ?? '{}'), true);
            $blocked = is_array($data) && is_array($data['azImportBlocked'] ?? null) ? array_map('strval', $data['azImportBlocked']) : [];
            $map[(int)$b['id']] = ['name' => (string)$b['name'], 'blocked' => $blocked];
        }
        return $map;
    }

    /** @param array<int,array{name:string,blocked:list<string>}> $namen */
    private static function projektName(array $namen, array $e): string
    {
        $id = (int)($e['baustelleId'] ?? 0);
        if ($id === 0) {
            return '';
        }
        return $namen[$id]['name'] ?? ((string)($e['baustelleName'] ?? '') !== '' ? (string)$e['baustelleName'] : 'Projekt #' . $id);
    }

    /**
     * Gleiche Ausnahme wie _saIsAzBlocked() in script.js: durch archivierte Projektposition gedeckt.
     * @param array<int,array{name:string,blocked:list<string>}> $namen
     */
    private static function azGesperrt(array $namen, array $e, array $user): bool
    {
        $blocked = $namen[(int)($e['baustelleId'] ?? 0)]['blocked'] ?? [];
        if ($blocked === []) {
            return false;
        }
        $idKey = 'id:' . strtolower((string)$user['username']) . ':' . (int)($e['entryId'] ?? 0);
        $fzKey = 'fz:' . (string)($user['kuerzel'] ?? '') . ':' . (string)$e['datum'] . ':' . (string)(round((float)$e['stunden'], 2) + 0);
        return ((int)($e['entryId'] ?? 0) !== 0 && in_array($idKey, $blocked, true)) || in_array($fzKey, $blocked, true);
    }

    /** @return callable(string,string,string,string,string,string):void */
    private static function smtpSender(\PDO $db): callable
    {
        $cfg = SmtpKonfig::laden($db);
        $cfg['smtp_timeout'] = 30;
        return static function (string $to, string $name, string $betreff, string $html, string $pdf, string $pdfName) use ($cfg): void {
            if (trim($cfg['smtp_host']) === '') {
                throw new \RuntimeException('SMTP ist nicht konfiguriert (Einstellungen → E-Mail).');
            }
            MailService::send($cfg, $to, $name, $betreff, $html, $pdf, $pdfName, 'application/pdf');
        };
    }

    /** @return array<string,mixed> settings-Zeile (Firma, Feiertage, Custom-Typen) */
    public static function settings(\PDO $db): array
    {
        return self::jsonZeile($db, 'settings');
    }

    /** @return array<string,mixed> */
    public static function erinnerungSettings(\PDO $db): array
    {
        return self::jsonZeile($db, 'erinnerung_settings');
    }

    /** @return array<string,mixed> */
    private static function jsonZeile(\PDO $db, string $tabelle): array
    {
        $row = $db->query('SELECT data FROM ' . $tabelle . ' WHERE id = 1')->fetch();
        $s = $row ? json_decode((string)$row['data'], true) : [];
        return is_array($s) ? $s : [];
    }

    private static function esc(mixed $v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
    }

    /** @return array<string,mixed> */
    private static function statusLaden(string $datei): array
    {
        $s = is_file($datei) ? json_decode((string)file_get_contents($datei), true) : null;
        return is_array($s) ? $s : [];
    }

    /** @param array<string,mixed> $status */
    private static function statusSpeichern(string $datei, array $status): void
    {
        file_put_contents($datei, (string)json_encode($status, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    private static function log(string $dir, string $msg): void
    {
        @file_put_contents($dir . '/erinnerung.log', '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND);
    }

    private static function datumDe(string $ymd): string
    {
        return substr($ymd, 8, 2) . '.' . substr($ymd, 5, 2) . '.' . substr($ymd, 0, 4);
    }

    private static function h2(mixed $n): string
    {
        return number_format((float)$n, 2, ',', '.') . ' h';
    }

    private static function vz(mixed $n): string
    {
        $n = (float)$n;
        return ($n > 0 ? '+' : ($n < 0 ? '−' : '±')) . number_format(abs($n), 2, ',', '.') . ' h';
    }
}
