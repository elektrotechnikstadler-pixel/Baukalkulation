<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\MitarbeiterStundenMail;
use PHPUnit\Framework\TestCase;

final class MitarbeiterStundenMailTest extends TestCase
{
    private \PDO $db;
    private string $statusDatei;
    /** @var list<array{to:string,name:string,betreff:string,html:string,pdf:string,pdfName:string}> */
    private array $gesendet = [];

    protected function setUp(): void
    {
        $this->db = new \PDO('sqlite::memory:');
        $this->db->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
        $this->db->setAttribute(\PDO::ATTR_DEFAULT_FETCH_MODE, \PDO::FETCH_ASSOC);
        $this->db->exec('CREATE TABLE settings (id INTEGER PRIMARY KEY, data TEXT)');
        $this->db->exec('CREATE TABLE erinnerung_settings (id INTEGER PRIMARY KEY, data TEXT)');
        $this->db->exec("CREATE TABLE users (username TEXT, role TEXT DEFAULT 'normal', kuerzel TEXT DEFAULT '', email TEXT DEFAULT '',
            showInZeitverwaltung INTEGER DEFAULT 1, sollstundenTag REAL DEFAULT 8, sollTageWoche REAL DEFAULT 5, arbeitstage TEXT DEFAULT '1,2,3,4,5',
            sollzeitJeWochentag INTEGER DEFAULT 0, sollstundenMo REAL DEFAULT 0, sollstundenDi REAL DEFAULT 0, sollstundenMi REAL DEFAULT 0,
            sollstundenDo REAL DEFAULT 0, sollstundenFr REAL DEFAULT 0, sollstundenSa REAL DEFAULT 0, sollstundenSo REAL DEFAULT 0)");
        $this->db->exec("CREATE TABLE zeiterfassung (username TEXT, entryId INTEGER, datum TEXT, typ TEXT, stunden REAL, tagesanteil REAL DEFAULT 1,
            baustelleId INTEGER, baustelleName TEXT DEFAULT '', errorCode TEXT DEFAULT '', errorMessage TEXT DEFAULT '', bemerkung TEXT DEFAULT '')");
        $this->db->exec("CREATE TABLE baustellen (id INTEGER PRIMARY KEY, name TEXT, data TEXT DEFAULT '{}')");
        $this->db->exec("INSERT INTO settings (id, data) VALUES (1, '{\"firma_name\":\"Elektro Test\"}')");

        $this->db->exec("INSERT INTO users (username, role, email) VALUES
            ('monteur', 'normal', 'monteur@example.org'),
            ('ohnemail', 'normal', ''),
            ('chef', 'admin', 'chef@example.org')");
        $this->db->exec("INSERT INTO users (username, email, showInZeitverwaltung) VALUES ('versteckt', 'v@example.org', 0)");

        $this->statusDatei = sys_get_temp_dir() . '/ma_stundenmail_' . bin2hex(random_bytes(4)) . '.json';
        $this->gesendet = [];
    }

    protected function tearDown(): void
    {
        @unlink($this->statusDatei);
        @unlink(dirname($this->statusDatei) . '/erinnerung.log');
    }

    private function sender(): callable
    {
        return function (string $to, string $name, string $betreff, string $html, string $pdf, string $pdfName): void {
            $this->gesendet[] = compact('to', 'name', 'betreff', 'html', 'pdf', 'pdfName');
        };
    }

    /** @param array<string,mixed> $werte */
    private function einstellen(array $werte): void
    {
        $data = json_encode($werte + ['ma_stundenmail_aktiv' => true]);
        $this->db->prepare('INSERT OR REPLACE INTO erinnerung_settings (id, data) VALUES (1, ?)')->execute([$data]);
    }

    private function buchung(string $datum, string $typ, float $stunden, array $extra = []): void
    {
        static $id = 0;
        $id++;
        $row = $extra + ['username' => 'monteur', 'entryId' => $id, 'datum' => $datum, 'typ' => $typ, 'stunden' => $stunden, 'baustelleId' => null, 'errorCode' => '', 'errorMessage' => ''];
        $this->db->prepare('INSERT INTO zeiterfassung (username, entryId, datum, typ, stunden, baustelleId, errorCode, errorMessage) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$row['username'], $row['entryId'], $row['datum'], $row['typ'], $row['stunden'], $row['baustelleId'], $row['errorCode'], $row['errorMessage']]);
    }

    /** Alle Soll-Tage 01.–17.04.2025 vollständig (18.04. Karfreitag, 21.04. Ostermontag). */
    private function aprilVollstaendig(): void
    {
        for ($t = new \DateTimeImmutable('2025-04-01'); $t->format('Y-m-d') <= '2025-04-17'; $t = $t->modify('+1 day')) {
            if ((int) $t->format('N') <= 5) {
                $this->buchung($t->format('Y-m-d'), 'arbeit', 8);
            }
        }
    }

    public function testEinstellungenWerdenNormalisiert(): void
    {
        $cfg = MitarbeiterStundenMail::einstellungen(['ma_stundenmail_zyklus' => 'stuendlich', 'ma_stundenmail_wochentag' => 9, 'ma_stundenmail_monatstag' => 31, 'ma_stundenmail_uhrzeit' => '25:00']);

        self::assertFalse($cfg['aktiv']);
        self::assertSame('woechentlich', $cfg['zyklus']);
        self::assertSame(7, $cfg['wochentag']);
        self::assertSame(28, $cfg['monatstag']);
        self::assertSame('07:00', $cfg['uhrzeit']);
    }

    public function testPeriodenSchluesselJeZyklus(): void
    {
        $basis = ['wochentag' => 3, 'monatstag' => 5, 'uhrzeit' => '07:00'];
        $t = static fn(string $s) => new \DateTimeImmutable($s);

        // täglich: nur Mo–Fr ab Uhrzeit
        self::assertNull(MitarbeiterStundenMail::periodenSchluessel(['zyklus' => 'taeglich'] + $basis, $t('2025-04-19 09:00')));
        self::assertNull(MitarbeiterStundenMail::periodenSchluessel(['zyklus' => 'taeglich'] + $basis, $t('2025-04-22 06:59')));
        self::assertSame('T2025-04-22', MitarbeiterStundenMail::periodenSchluessel(['zyklus' => 'taeglich'] + $basis, $t('2025-04-22 07:00')));

        // wöchentlich Mittwoch: vorher nicht, ab Uhrzeit fällig, später in der Woche nachgeholt
        self::assertNull(MitarbeiterStundenMail::periodenSchluessel(['zyklus' => 'woechentlich'] + $basis, $t('2025-04-22 12:00')));
        self::assertNull(MitarbeiterStundenMail::periodenSchluessel(['zyklus' => 'woechentlich'] + $basis, $t('2025-04-23 06:00')));
        self::assertSame('W2025-17', MitarbeiterStundenMail::periodenSchluessel(['zyklus' => 'woechentlich'] + $basis, $t('2025-04-23 07:00')));
        self::assertSame('W2025-17', MitarbeiterStundenMail::periodenSchluessel(['zyklus' => 'woechentlich'] + $basis, $t('2025-04-24 01:00')));

        // monatlich am 5.
        self::assertNull(MitarbeiterStundenMail::periodenSchluessel(['zyklus' => 'monatlich'] + $basis, $t('2025-04-04 23:00')));
        self::assertNull(MitarbeiterStundenMail::periodenSchluessel(['zyklus' => 'monatlich'] + $basis, $t('2025-04-05 06:00')));
        self::assertSame('M2025-04', MitarbeiterStundenMail::periodenSchluessel(['zyklus' => 'monatlich'] + $basis, $t('2025-04-06 00:10')));
    }

    public function testZeitraeumeZumStichtag(): void
    {
        $z = MitarbeiterStundenMail::zeitraeume('2025-04-02');
        self::assertSame(['2025-03-31', '2025-04-02'], $z['woche']);
        self::assertSame(['2025-04-01', '2025-04-02'], $z['monat']);
        self::assertSame(['2025-03-31', '2025-04-02'], $z['pruefung']);

        $z = MitarbeiterStundenMail::zeitraeume('2025-03-31');
        self::assertSame(['2025-03-31', '2025-03-31'], $z['woche']);
        self::assertSame(['2025-03-01', '2025-03-31'], $z['pruefung']);
    }

    public function testLaufSendetJeMitarbeiterMitFehlendenUndFehlerhaftenBuchungen(): void
    {
        $this->einstellen(['ma_stundenmail_zyklus' => 'taeglich', 'ma_stundenmail_uhrzeit' => '07:00']);
        $this->db->exec("INSERT INTO baustellen (id, name, data) VALUES (7, 'Schule Nord', '{}'), (8, 'Halle', '{\"azImportBlocked\":[\"id:monteur:902\"]}')");
        $this->aprilVollstaendig();
        $this->db->exec("DELETE FROM zeiterfassung WHERE datum = '2025-04-15'");
        $this->db->exec("UPDATE zeiterfassung SET stunden = 6 WHERE datum = '2025-04-16'");
        $this->buchung('2025-04-17', 'arbeit', 1, ['baustelleId' => 7, 'errorCode' => 'ZE006']);
        $this->buchung('2025-04-14', 'arbeit', 0.5, ['baustelleId' => 99, 'errorCode' => 'ZE005']);
        $this->buchung('2025-04-14', 'arbeit', 0.25, ['baustelleId' => 8, 'errorCode' => 'ZE006', 'entryId' => 902]);
        // Tagessummen bleiben bei 8 h, damit nur die gewollten Befunde entstehen.
        $this->db->exec("UPDATE zeiterfassung SET stunden = 7.25 WHERE datum = '2025-04-14' AND baustelleId IS NULL");
        $this->db->exec("UPDATE zeiterfassung SET stunden = 7 WHERE datum = '2025-04-17' AND baustelleId IS NULL");

        $zeile = MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-04-22 07:05'), $this->sender(), $this->statusDatei);

        self::assertSame('ma_stundenmail: 1 gesendet, 0 Fehler', $zeile);
        self::assertCount(1, $this->gesendet, 'Admin, ausgeblendete und Mitarbeiter ohne E-Mail erhalten nichts');
        $mail = $this->gesendet[0];
        self::assertSame('monteur@example.org', $mail['to']);
        self::assertStringContainsString('bis 21.04.2025', $mail['betreff']);
        self::assertStringContainsString('3 Punkt(e) zu prüfen', $mail['betreff']);
        self::assertStringContainsString('15.04.2025 – keine Buchung', $mail['html']);
        self::assertStringContainsString('Schule Nord', $mail['html']);
        self::assertStringContainsString('ZE006', $mail['html']);
        self::assertStringNotContainsString('ZE005', $mail['html'], 'Projekt weg = nur Information, keine Fehlbuchung');
        self::assertStringNotContainsString('Halle', $mail['html'], 'durch archivierte Position gedeckt');
        self::assertStringContainsString('16.04.2025: Ist 6,00 h / Soll 8,00 h', $mail['html']);
        self::assertStringContainsString('Woche (KW 17', $mail['html']);
        self::assertStringStartsWith('%PDF', $mail['pdf']);
        self::assertSame('Stundenauswertung_monteur_2025-04-21.pdf', $mail['pdfName']);

        self::assertNull(MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-04-22 09:00'), $this->sender(), $this->statusDatei));
        self::assertCount(1, $this->gesendet, 'je Periode nur einmal');

        MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-04-23 07:00'), $this->sender(), $this->statusDatei);
        self::assertCount(2, $this->gesendet, 'nächster Tag = neue Periode');
    }

    public function testVollstaendigeBuchungenMeldenIstGleichSoll(): void
    {
        $this->aprilVollstaendig();
        $user = MitarbeiterStundenMail::empfaenger($this->db, 'monteur')[0];

        $b = MitarbeiterStundenMail::bericht($this->db, ['firma_name' => 'X'], $user, '2025-04-21');

        self::assertSame(0, $b['anzahlBefunde']);
        self::assertEqualsWithDelta(0.0, $b['monat']['diff'], 0.001);
        self::assertEqualsWithDelta(8.0, $b['woche']['ist'], 0.001, 'KW 17 bis Stichtag = Ostermontag, als Feiertag gutgeschrieben');
        self::assertEqualsWithDelta(8.0 * 15, $b['monat']['soll'], 0.001);
        self::assertStringContainsString('alles in Ordnung', $b['betreff']);
        self::assertStringContainsString('Ist entspricht dem Soll', $b['html']);
    }

    public function testNurBeiFehlernUeberspringtVollstaendigeMitarbeiter(): void
    {
        $this->einstellen(['ma_stundenmail_zyklus' => 'taeglich', 'ma_stundenmail_nur_bei_fehlern' => true]);
        $this->aprilVollstaendig();

        MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-04-22 08:00'), $this->sender(), $this->statusDatei);

        self::assertSame([], $this->gesendet);
        $status = json_decode((string) file_get_contents($this->statusDatei), true);
        self::assertTrue($status['erledigt']['monteur']);
    }

    public function testVersandfehlerWirdHoechstensDreimalIm30MinutenAbstandWiederholt(): void
    {
        $this->einstellen(['ma_stundenmail_zyklus' => 'monatlich', 'ma_stundenmail_monatstag' => 1, 'ma_stundenmail_uhrzeit' => '06:00']);
        $versuche = 0;
        $kaputt = function () use (&$versuche): void {
            $versuche++;
            throw new \RuntimeException('SMTP down');
        };

        self::assertSame('ma_stundenmail: 0 gesendet, 1 Fehler', MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-05-01 06:00'), $kaputt, $this->statusDatei));
        self::assertNull(MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-05-01 06:20'), $kaputt, $this->statusDatei));
        MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-05-01 06:31'), $kaputt, $this->statusDatei);
        MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-05-01 07:02'), $kaputt, $this->statusDatei);
        self::assertNull(MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-05-01 08:00'), $kaputt, $this->statusDatei));
        self::assertSame(3, $versuche);

        // Nach 3 Fehlversuchen ruht der Versand bis zur nächsten Periode.
        MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-05-02 08:00'), $this->sender(), $this->statusDatei);
        self::assertSame([], $this->gesendet);
        // Neue Periode → neuer Versuch
        MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-06-01 08:00'), $this->sender(), $this->statusDatei);
        self::assertCount(1, $this->gesendet);
    }

    public function testDeaktiviertSendetNichts(): void
    {
        $this->einstellen(['ma_stundenmail_aktiv' => false, 'ma_stundenmail_zyklus' => 'taeglich']);

        self::assertNull(MitarbeiterStundenMail::lauf($this->db, new \DateTimeImmutable('2025-04-22 12:00'), $this->sender(), $this->statusDatei));
        self::assertSame([], $this->gesendet);
    }

    public function testEmpfaengerOhneSichtbarkeitsWertGeltenAlsSichtbar(): void
    {
        $this->db->exec("INSERT INTO users (username, email, showInZeitverwaltung) VALUES ('altbestand', 'a@example.org', NULL)");

        $namen = array_column(MitarbeiterStundenMail::empfaenger($this->db), 'username');

        self::assertContains('altbestand', $namen);
        self::assertNotContains('versteckt', $namen);
    }

    public function testVersendenMeldetMitarbeiterOhneEmailAlsUebersprungen(): void
    {
        $r = MitarbeiterStundenMail::versenden($this->db, MitarbeiterStundenMail::empfaenger($this->db), '2025-04-21', false, $this->sender());

        self::assertSame(['monteur'], $r['gesendet']);
        self::assertSame('ohnemail', $r['uebersprungen'][0]['username']);
        self::assertSame([], $r['fehler']);
    }
}
