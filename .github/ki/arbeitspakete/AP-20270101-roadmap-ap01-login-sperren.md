# AP-20270101-roadmap-ap01-login-sperren: Login und Kontosperren absichern (Fahrplan AP-01)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Sicherheit |
| Testläufe rot | 1 |
| Review-Runden | 1 |
| Commit | – |

## 1. Auftrag

> Nutzer (2027-01-01): „Nach Review des Arbeitspakets, starte mit dem 1. Punkt“ – erster Punkt der Gesamtreihenfolge
> (Welle W0) aus `AP-20261225-januar-roadmap-und-email` ist Fahrplan **AP-01** (Anhang A): Brute-Force-Schutz und
> Schutz vor missbräuchlicher Kontosperrung verbessern.

Abhängigkeiten laut Fahrplan: keine.

## 2. Plan

### 2.1 Ist-Abgleich (2027-01-01)

| Punkt Fahrplan | Ist (`src/Handlers/AuthActions.php::login`) | Bewertung |
|---|---|---|
| 1 IP- und Kontolimit getrennt | IP: 5 Fehlversuche / 60 s in `login_attempts` (`ip`, `username`, `ts`; Index nur `ip, ts`); Konto: Zähler `users.failedLoginAttempts`, ab 3 → `isLocked = 1` | getrennt, aber Kontolimit = Dauersperre |
| 2 Client-IP hinter Proxy | nur `REMOTE_ADDR`. Mit `docker-compose.cloudflare.yml` kommen **alle** Anfragen vom `cloudflared`-Container → ein gemeinsamer IP-Zähler: 5 Fehlversuche irgendeines Nutzers sperren alle für 60 s | **relevant** |
| 3 Sperrfrist statt Dauersperre | 3 Fehlversuche sperren dauerhaft, nur Admin (`unlock_user`) oder `bin/console user:reset-password` heben auf → fremde Konten gezielt sperrbar | **relevant** |
| 4 Keine Preisgabe des Kontostatus | „Ungültiges Passwort. Noch N Versuch(e)…“ nur bei existierendem Namen, „Konto gesperrt“ auch bei falschem Passwort → Benutzernamen und Sperrstatus abfragbar | **relevant** |
| 5 Audit | `login` (Erfolg), `account_locked`, `login_blocked` vorhanden; IP-Limit nicht protokolliert | teilweise |
| 6 Schwellenwerte konfigurierbar | fest im Code | fehlt |
| Tests | `tests/Api/AuthTest::testKontoWirdNachDreiFehlversuchenGesperrt` (Dauersperre) | wird ersetzt (Verhalten ändert sich bewusst) |

### 2.2 Ziel & Abgrenzung

- Neu `src/Services/ClientIp.php`: Client-IP aus `REMOTE_ADDR`; nur wenn `REMOTE_ADDR` in `BK_TRUSTED_PROXIES`
  (Komma-Liste, IPv4/IPv6, CIDR) liegt, gilt `CF-Connecting-IP` bzw. der rechteste nicht vertrauenswürdige Eintrag aus
  `X-Forwarded-For`. Standard leer = wie bisher nur `REMOTE_ADDR` (kein Vertrauen in Kopfzeilen).
- Neu `src/Services/LoginSchutz.php`: beide Limits auf `login_attempts`:
  - IP-Limit `BK_LOGIN_IP_MAX` (Standard **10**) Fehlversuche je `BK_LOGIN_IP_FENSTER` Sekunden (Standard **60**);
  - Kontolimit `BK_LOGIN_KONTO_MAX` (Standard **5**) Fehlversuche je Benutzername innerhalb der Sperrfrist
    `BK_LOGIN_KONTO_SPERRE` Minuten (Standard **15**). Die Sperre endet von selbst, wenn die Fehlversuche aus dem
    Fenster fallen. Während der Sperre wird das Passwort nicht geprüft und nichts gezählt (keine Verlängerung durch
    weitere Versuche).
  - Zählt auch unbekannte Benutzernamen → gleiche Antworten für existierende und unbekannte Namen.
- `login`: einheitlich 401 „Ungültiger Benutzername oder Passwort.“; gesperrt → 429 mit Wartezeit, ohne Aussage über
  Existenz; Dummy-`password_verify` bei unbekanntem Namen (Laufzeit). Altsperre `isLocked = 1` (ältere Version) bleibt
  wirksam, wird aber nur nach **richtigem** Passwort gemeldet (403 `locked`, wie bisher); neue Sperren setzen
  `isLocked` nicht mehr.
- Audit: `login` (wie bisher), `account_locked` (Beginn der Sperrfrist, mit Ende), `login_ip_limit` (IP erreicht
  Limit), `login_blocked` (Altsperre).
- `list_users`: `isLocked` ist zusätzlich während einer laufenden Sperrfrist `true`, neues Feld `gesperrtBis`
  (additiv, E-088) → vorhandenes „Gesperrt“-Abzeichen und „Entsperren“ funktionieren ohne Frontend-Änderung.
  `unlock_user` löscht zusätzlich die Fehlversuche des Namens; `user:reset-password` ebenso.
- Migration `20270101000000_add_username_index_to_login_attempts.php` (Index `username, ts`; nur additiv, keine
  Datenänderung, keine neue Backup-Fixture nötig – `login_attempts` ist vom Backup ausgenommen).
- Nicht Teil: CSRF (`AP-02`), Konfigurationsvalidierung (`AP-23`), Benachrichtigung des Admins per Mail.

### 2.3 Frontend nach Vite-Leitlinie

Kein neuer Frontend-Code: `login.html` behandelt 429/401 schon generisch (`j.error`), Altsperre weiter über
`j.locked`; Benutzerliste nutzt vorhandenes `isLocked`. Kein Umzug nötig (E-109: nur bei ohnehin nötiger Änderung).

### 2.4 Berücksichtigte Erkenntnisse

E-015 (nur POST), E-088 (API additiv, alte Clients), E-090/E-092 (Tests dauerhaft, SQLite + PostgreSQL), E-081
(Bedienungsanleitung), E-110 (Fahrplan-Teilpaket mit eigenem AP).

### 2.5 Risiken

| Risiko | Gegenmaßnahme |
|---|---|
| Angreifer hält ein Konto durch wiederholte Fehlversuche vorübergehend gesperrt | Sperre endet selbst (max. 15 min je 5 Versuche), IP-Limit bremst, Audit `account_locked`, Admin sieht „Gesperrt“ und kann entsperren |
| Falsch gesetztes `BK_TRUSTED_PROXIES` (z. B. ganzes LAN) erlaubt gefälschte IP-Kopfzeilen | Standard leer; Doku nennt nur die Proxy-Adresse/das Docker-Netz; Kontolimit greift unabhängig von der IP |
| Altsperren aus Vorversion bleiben bestehen | dokumentiert (CHANGELOG): Admin entsperrt wie bisher |

### 2.6 Abnahmekriterien

1. Viele Fehlversuche sperren ein Konto nur **vorübergehend**; nach Ablauf der Sperrfrist ist die Anmeldung wieder möglich; Admin kann vorzeitig entsperren.
2. IP- und Kontolimit wirken getrennt: ein gesperrtes Konto sperrt andere Konten derselben IP nicht; das IP-Limit greift auch über verschiedene Benutzernamen.
3. Antworten verraten nicht, ob ein Benutzername existiert oder gesperrt ist (gleiche Antwort für unbekannt/bekannt, auch während der Sperre).
4. Hinter vertrauenswürdigen Proxys wird die echte Client-IP verwendet; gefälschte Kopfzeilen von nicht vertrauenswürdigen Absendern werden ignoriert.
5. Erfolg, Kontosperre und IP-Limit stehen im Audit-Protokoll.
6. Schwellenwerte per Umgebungsvariable einstellbar, Standardwerte sinnvoll.

**Freigabe G1:** ☑ durch Nutzer am 2027-01-01 („starte mit dem 1. Punkt“); Standardwerte und Verhalten wie in 2.2
als Annahme des Leitstands (Autopilot), änderbar per Umgebungsvariable.

## 3. Umsetzung

- `src/Services/ClientIp.php` (neu), `src/Services/LoginSchutz.php` (neu; Namen als Schlüssel klein, `schluessel()`).
- `src/Handlers/AuthActions.php::login` neu gegliedert: IP-Limit → Sperrfrist (429, ohne Passwortprüfung) →
  `password_verify` (Dummy-Hash bei unbekanntem Namen) → Erfolg/Altsperre bzw. Fehlversuch (einheitlich 401).
- `src/Handlers/UserActions.php`: `list_users` (`isLocked` inkl. Sperrfrist, additiv `gesperrtBis`), `unlock_user`
  löscht Fehlversuche; `src/Console/Command/UserResetPasswordCommand.php` ebenso.
- Migration `migrations/20270101000000_add_username_index_to_login_attempts.php`.
- Doku: `.env.example`, `docker-compose.yml` (`BK_TRUSTED_PROXIES`, `BK_LOGIN_*`), `docs/installation.md`
  (Login-Schutz/Reverse-Proxy, Systemadmin-Notzugang), `public/bedienungsanleitung.html` Kap. 1, `CHANGELOG.md`
  (Abschnitt „Unveröffentlicht“ mit Kompatibilität).
- Kein Frontend-Code geändert (2.3).

## 4. Tests

| Abnahmekriterium | Test (Datei::Methode) | SQLite | PostgreSQL | JS |
|---|---|---|---|---|
| 1 Sperrfrist, Ablauf, Admin entsperrt | `tests/Api/AuthTest::testKontoWirdNachFuenfFehlversuchenNurVoruebergehendGesperrt`, `::testAdminEntsperrtVorzeitig`, `::testAltsperreNurNachRichtigemPasswortGemeldet` | ✅ | ✅ | – |
| 2 Limits getrennt, IP-Limit über Namen | `AuthTest::testKontoWirdNachFuenfFehlversuchenNurVoruebergehendGesperrt` (Admin gleiche IP), `::testIpLimitGreiftUeberVerschiedeneNamenUndIgnoriertGefaelschteKopfzeilen` | ✅ | ✅ | – |
| 3 keine Preisgabe; Schreibweisen zählen gemeinsam | `AuthTest::testAntwortenVerratenKeinenBenutzernamen`, Schreibweisen in `::testKontoWirdNach…` | ✅ | ✅ | – |
| 4 Client-IP hinter Proxy | `tests/Unit/ClientIpTest` (19 Fälle), gefälschte Kopfzeilen in `AuthTest::testIpLimit…` | ✅ | ✅ | – |
| 5 Audit | `AuthTest` prüft `account_locked`, `login_ip_limit` in `audit_log` | ✅ | ✅ | – |
| 6 Schwellenwerte per Umgebung | `ClientIpTest::testProxyListeAusUmgebung`; Limits: Standardwerte durch API-Tests belegt | ✅ | ✅ | – |

Läufe: SQLite komplett 984 Tests grün; PostgreSQL gezielt (Auth/ClientIp/User/Migration/Schema, 55 Tests) grün;
PHPStan ohne Fehler, PHP-CS-Fixer sauber, `npm run test:js` 155 grün. Ersetzt:
`testKontoWirdNachDreiFehlversuchenGesperrt` (Dauersperre – Verhalten bewusst geändert, E-090).

Rot (1): Übersicht zeigte Sperrfrist in SQLite nicht – `HAVING COUNT(*) >= ?` mit Text-Parameter; behoben per
`bindValue(…, PDO::PARAM_INT)`.

## 5. Review

Runde 1 (Code-Review-Agent): **Kontolimit über Groß-/Kleinschreibung umgehbar** (`users.username` NOCASE/CITEXT,
`login_attempts` nicht) → Schlüssel `mb_strtolower` in `LoginSchutz` und `list_users`; Test mit fünf Schreibweisen.
Keine weiteren Befunde.

## 6. Lernpunkte

- Zahlen in SQL-Vergleichen mit Aggregaten/Ausdrücken als `PDO::PARAM_INT` binden (SQLite: Zahl < Text).
- Zähl-/Sperrtabellen müssen denselben Vergleich (Groß-/Kleinschreibung) wie die Quelltabelle verwenden.
- Beides im Lernprotokoll (2027-01-01) als Kandidat vermerkt.
