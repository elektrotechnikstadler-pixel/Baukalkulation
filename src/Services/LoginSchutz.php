<?php

declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Begrenzt Fehlversuche beim Login getrennt nach Client-IP und Benutzername (Tabelle login_attempts).
 * Das Kontolimit ist eine Sperrfrist: Sie endet von selbst, sobald die Fehlversuche aus dem Fenster
 * fallen. Unbekannte Benutzernamen zählen genauso, damit Antworten die Existenz nicht verraten.
 */
final class LoginSchutz
{
    public function __construct(
        private readonly PDO $db,
        public readonly int $ipMax = 10,
        public readonly int $ipFenster = 60,
        public readonly int $kontoMax = 5,
        public readonly int $kontoSperre = 900,
    ) {}

    /**
     * BK_LOGIN_IP_MAX, BK_LOGIN_IP_FENSTER (Sekunden), BK_LOGIN_KONTO_MAX, BK_LOGIN_KONTO_SPERRE (Minuten);
     * fehlende oder ungültige Werte → Standard.
     */
    public static function ausUmgebung(PDO $db): self
    {
        return new self(
            $db,
            self::zahl('BK_LOGIN_IP_MAX', 10),
            self::zahl('BK_LOGIN_IP_FENSTER', 60),
            self::zahl('BK_LOGIN_KONTO_MAX', 5),
            self::zahl('BK_LOGIN_KONTO_SPERRE', 15) * 60,
        );
    }

    private static function zahl(string $name, int $standard): int
    {
        $wert = trim((string)getenv($name));
        return ctype_digit($wert) && (int)$wert > 0 ? (int)$wert : $standard;
    }

    public function aufraeumen(int $jetzt): void
    {
        $this->db->prepare('DELETE FROM login_attempts WHERE ts < ?')
            ->execute([$jetzt - max($this->ipFenster, $this->kontoSperre)]);
    }

    public function ipGesperrt(string $ip, int $jetzt): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND ts > ?');
        $stmt->execute([$ip, $jetzt - $this->ipFenster]);
        return (int)$stmt->fetchColumn() >= $this->ipMax;
    }

    /** Ende der Sperrfrist (Unix-Zeit) oder null, wenn der Name nicht gesperrt ist. */
    public function kontoGesperrtBis(string $username, int $jetzt): ?int
    {
        $stmt = $this->db->prepare(
            'SELECT ts FROM login_attempts WHERE username = ? AND ts > ? ORDER BY ts DESC LIMIT ' . $this->kontoMax
        );
        $stmt->execute([self::schluessel($username), $jetzt - $this->kontoSperre]);
        $ts = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if (count($ts) < $this->kontoMax) {
            return null;
        }
        return min($ts) + $this->kontoSperre;
    }

    /**
     * Sperrfristen aller Namen mit laufender Sperre.
     * @return array<string,int> Benutzername (klein, siehe schluessel()) → Ende der Sperrfrist
     */
    public function gesperrteKonten(int $jetzt): array
    {
        $stmt = $this->db->prepare(
            'SELECT username FROM login_attempts WHERE ts > ? GROUP BY username HAVING COUNT(*) >= ?'
        );
        // Als Integer binden: SQLite wertet COUNT(*) >= '5' (Text) sonst immer als falsch.
        $stmt->bindValue(1, $jetzt - $this->kontoSperre, PDO::PARAM_INT);
        $stmt->bindValue(2, $this->kontoMax, PDO::PARAM_INT);
        $stmt->execute();
        $ergebnis = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $name) {
            $bis = $this->kontoGesperrtBis((string)$name, $jetzt);
            if ($bis !== null) {
                $ergebnis[(string)$name] = $bis;
            }
        }
        return $ergebnis;
    }

    /** @return array{kontoGesperrtBis:?int, ipGesperrt:bool} Zustand nach dem Fehlversuch */
    public function fehlversuch(string $ip, string $username, int $jetzt): array
    {
        $this->db->prepare('INSERT INTO login_attempts (ip, username, ts) VALUES (?, ?, ?)')
            ->execute([$ip, self::schluessel($username), $jetzt]);
        return [
            'kontoGesperrtBis' => $this->kontoGesperrtBis($username, $jetzt),
            'ipGesperrt'       => $this->ipGesperrt($ip, $jetzt),
        ];
    }

    /** Nach erfolgreicher Anmeldung oder Entsperren: Fehlversuche des Namens verwerfen. */
    public function zuruecksetzen(string $username): void
    {
        $this->db->prepare('DELETE FROM login_attempts WHERE username = ?')->execute([self::schluessel($username)]);
    }

    /**
     * users.username ist ohne Groß-/Kleinschreibung eindeutig (NOCASE/CITEXT), login_attempts nicht –
     * daher einheitlich klein speichern und suchen, sonst hätte jede Schreibweise ein eigenes Limit.
     */
    public static function schluessel(string $username): string
    {
        return mb_strtolower($username);
    }
}
