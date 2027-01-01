# AP-20270101-roadmap-ap03-oci-haertung: Webhooks/OCI-Punchout härten (Fahrplan AP-03)

| Feld | Wert |
|---|---|
| Status | abgeschlossen (HMAC nur für künftige Server-zu-Server-Webhooks, derzeit keine vorhanden) |
| Typ | Sicherheit |
| Testläufe rot | 1 |
| Review-Runden | 1 |
| Commit | – |

## 1. Auftrag

> Nutzer (2027-01-01): „CI Problem fixen, dann weiter mit AP02, gerne mehrere AP nacheinander erledigen vor
> Gesamtlauf“ – Fahrplan **AP-03** (Anhang A, Welle W3, vorgezogen; Abhängigkeit AP-02 erfüllt): OCI-Hook und externe
> Anbieter gegen Manipulation, Replay und missbräuchliche Wiederholung absichern.

Konfliktpunkte: K8 (Secrets: `SecretBox`, kein neuer Eintrag in `SECRET_SETTINGS` nötig), K9 (keine Migration).

## 2. Plan

### 2.1 Ist-Abgleich (2027-01-01)

| Stelle | Ist | Bewertung |
|---|---|---|
| Eingehende Webhooks | nur `oci_hook` (Browser-POST des Lieferanten, CSRF-/Origin-Ausnahme); `oauth_callback` ist kein Webhook (K3) | einziger Kandidat |
| `oci_prepare` | 256-Bit-Nonce, TTL 30 min; Aufräumen löscht auch gestartete Nonces nach 30 min | Fehler |
| `oci_start` | Nonce geprüft und als verwendet markiert (nicht atomar) | Wettlauf möglich |
| `oci_hook` | Nonce muss existieren (auch ohne Start), TTL×2, Löschen nicht atomar, keine Protokollierung, kein Limit | Replay-/Brute-Force-Lücken |
| Artikel einlesen | sucht `$_POST['NEW_ITEM-DESCRIPTION[1]']` – PHP liefert `$_POST['NEW_ITEM-DESCRIPTION'][1]` | Fehler: 0 Artikel |
| `oci_lieferanten.password` | Klartext in der DB (und in Sicherungen); Liste maskiert | offen |
| Lieferanten-URL | `FILTER_VALIDATE_URL` – erlaubt `javascript:` als Formularziel | offen |

### 2.2 Ziel & Abgrenzung

- **Signatur:** OCI ist ein Browser-POST ohne Signaturfähigkeit. Das 256-Bit-Einmal-Token in der Rückgabe-URL ist das
  gemeinsame Geheimnis; es wird an den gestarteten Punchout gebunden (`verwendetAm` gesetzt), sonst 403.
- **Replay:** Token wird atomar verbraucht (`DELETE` + `rowCount() === 1`); Start ebenfalls atomar.
- **Zeitfenster:** Rückgabe nur innerhalb `BK_OCI_HOOK_FENSTER` Minuten (Standard 60) ab Erzeugung.
- **Rate-Limit:** ungültige Tokens an `oci_start`/`oci_hook` zählen in `login_attempts` (Pseudo-Name `~oci_hook`)
  zum IP-Limit `BK_LOGIN_IP_*` → 429. Zugriffslisten je Anbieter entfallen: der Absender ist der Browser des Nutzers.
- **Secrets:** Lieferanten-Passwort per `SecretBox` verschlüsselt (Altbestand beim nächsten Start), nur im
  Start-Formular entschlüsselt.
- **Audit:** `oci_hook` (Lieferant, Artikelzahl) und `oci_hook_abgewiesen` (Schritt, Grund, nie das Token).
- **Fehler/Retry:** abgewiesene Rückgabe → Nutzer startet den Punchout neu (neues Token); kein serverseitiger Retry.
- Nicht enthalten: HMAC für Server-zu-Server-Webhooks (keine vorhanden; bei Einführung je Anbieter Secret in
  `SecretBox`, Zeitstempel ±5 min, Nachrichten-ID als Replay-Schlüssel).

### 2.3 Frontend

Keine Änderung; Fehlermeldung bei ungültiger URL lautet jetzt „Ungültige OCI-URL (nur http/https).“

### 2.4 Berücksichtigte Erkenntnisse

- Testpasswörter als Klassenkonstante (Gitleaks, AP-01).
- `jsonOut()`/`exit` – Abbruchpfade schreiben Audit vor der Ausgabe.

### 2.5 Risiken

- Sicherung einer anderen Installation: Lieferanten-Passwort nicht entschlüsselbar → Hinweis im Start-Fenster,
  Passwort in der Verwaltung neu eingeben (wie SMTP-Passwort).
- IP-Limit wird mit dem Login geteilt (bewusst: gleicher Angreifer, gleiche Sperre).

### 2.6 Abnahmekriterien

1. Rückgabe ohne gültiges, gestartetes Token wird abgewiesen.
2. Wiederholte Rückgabe wird nicht doppelt verarbeitet.
3. Rückgabe außerhalb des Zeitfensters wird abgewiesen.
4. Viele ungültige Tokens → 429.
5. Lieferanten-Passwort nie im Klartext in DB oder API-Liste.
6. Artikel in beiden OCI-Schreibweisen werden übernommen.

## 3. Umsetzung

- `src/Handlers/OciActions.php`: Token-Bindung, atomarer Verbrauch, Zeitfenster, IP-Limit, Audit, `SecretBox`,
  URL-Schema, `MAX_ARTIKEL` 500, `ociFeld()` (Array- und Unterstrich-Schreibweise), Aufräumen in `prepare`.
- Tests: `tests/Support/ApiClient::postForm`, `tests/Unit/EndpunktInventarTest` erkennt `postForm`,
  `endpunkt-luecken.json` (OCI bis auf `oci_delete_lieferant` entfernt).
- Doku: `.env.example`, `docker-compose.yml`, `docs/installation.md`, `CHANGELOG.md`.

## 4. Tests

| Abnahmekriterium | Test (`tests/Api/OciHookTest`) | SQLite | PostgreSQL |
|---|---|---|---|
| 1 | `::testRueckgabeOhneGestartetenPunchoutWirdAbgewiesen`, `::testUnbekannterTokenWirdAbgewiesen` | ✅ | ☐ Gesamtlauf |
| 2 | `::testRueckgabeWirdGenauEinmalVerarbeitet` | ✅ | ☐ |
| 3 | `::testAlteRueckgabeAusserhalbDesZeitfenstersWirdAbgewiesen`, `::testGestarteterPunchoutUeberlebtAufraeumenNachTtl` | ✅ | ☐ |
| 4 | `::testVieleUngueltigeTokensSperrenDieIp` | ✅ | ☐ |
| 5 | `::testPasswortWirdVerschluesseltGespeichertUndNurBeimStartEntschluesselt`, `::testKlartextAltbestandWirdBeimStartVerschluesselt`, `::testNurHttpUrlsAlsLieferantenziel` | ✅ | ☐ |
| 6 | `::testRueckgabeWirdGenauEinmalVerarbeitet` (Klammern), `::testArtikelMitUnterstrichSchreibweiseUndPreiseinheit` | ✅ | ☐ |

Rot (1): erster Lauf – Rückgabe mit `NEW_ITEM-DESCRIPTION[1]` enthielt 0 Artikel → vorbestehender Einlesefehler
behoben (Lernprotokoll).

## 5. Review

Runde 1 (Selbstreview): `prepare` löschte gestartete Punchouts nach 30 min, obwohl die Rückgabe 60 min gültig ist →
Aufräumen unterscheidet jetzt gestartet/nicht gestartet (Test ergänzt).

## 6. Lernpunkte

- Formularfelder `name[n]` kommen in PHP als Array an – mit echtem Formular-POST testen.
- Einmal-Tokens atomar verbrauchen und Aufräumfristen an der längsten gültigen Phase ausrichten.
