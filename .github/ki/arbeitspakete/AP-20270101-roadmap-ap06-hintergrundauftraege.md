# AP-20270101-roadmap-ap06-hintergrundauftraege: Langläufer aus dem Request (Fahrplan AP-06)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Performance / Stabilität |
| Testläufe rot | 1 (Stundenmail-Test erwartete 200 statt 202, Endpunkt-Inventar) |
| Review-Runden | 1 |
| Commit | – |

## 1. Auftrag

> Nutzer (2027-01-01): „Was enthält ap06 und welcher aufwand“ → „Bitte umsetzen“ – Fahrplan **AP-06** (Welle W3):
> lang laufende Arbeit (KI, Mailversand, OCR, externe Programme) aus der Web-Anfrage in Hintergrundaufträge mit
> Status, Wiederholung, Zeit-/Speicherlimit und Abbruch verlagern.

Konfliktpunkte: K6 (E-Mail-Abruf nutzt das Muster später; `JobProtokoll` unverändert), K9 (neue Migration).

## 2. Ist-Abgleich

| Stelle | Ist |
|---|---|
| `ai_scan_material` | Gemini-Aufruf bis 90 s in der Anfrage, Sitzung gesperrt |
| `trigger_*` (Zeit-/Material-Erinnerung, Backup-Mail, Stundenauswertung) | `shell_exec` eines Cron-Skripts, Anfrage wartet bis Versandende |
| `ma_stundenmail_senden` | PDF-Erzeugung + SMTP je Mitarbeiter in der Anfrage |
| OCR (`extractText`, Lager, Aufmaß) | `shell_exec` von `pdftotext`/`tesseract` ohne Zeitlimit |

## 3. Umsetzung

- Migration `hintergrund_auftraege` (Status wartend/laufend/fertig/fehlgeschlagen/abgebrochen, Versuche,
  Fortschritt, Abbruch-Flag, Request-ID, Payload/Ergebnis/Fehlercode). Vom Backup-Import ausgenommen.
- `App\Services\Hintergrund\Warteschlange`: Einreihen (max. 5 offene je Benutzer, große Payloads als Datei),
  atomares Annehmen, Wiederholung mit Backoff (`BK_HINTERGRUND_WARTEZEIT_SEK` × 2^n), Abbrechen, Neustart,
  Aufräumen (7 Tage, hängende Aufträge). Öffentliche Sicht ohne Payload.
- `Arbeiter`: führt jeden Auftrag als eigenen PHP-Prozess aus (`hintergrund:ausfuehren <id>`,
  `memory_limit` = `BK_HINTERGRUND_SPEICHER_MB`), parallel bis `BK_HINTERGRUND_PARALLEL`, überwacht Zeitlimit,
  Abbruch und Absturz. `anstossen()` startet nach dem Einreihen einen abgekoppelten Arbeiter
  (abschaltbar mit `BK_HINTERGRUND_SOFORT=0`); Cron `hintergrund:abarbeiten` jede Minute (Dockerfile.app) mit Sperre.
- `ExternerProzess`: `proc_open` mit argv (keine Shell), Zeitlimit, Ausgabelimit, TERM/KILL.
- Aufgaben: `ki_beleg_scan` (`KiBelegScan`, aus `AiActions` herausgelöst; API-Schlüssel wird im Kindprozess
  gelesen, nie gespeichert), `zeit_erinnerung`, `material_erinnerung`, `backup_email`,
  `stundenauswertung_email` (Skript-Aufgaben), `ma_stundenmail`.
- API: Trigger und Stundenmail antworten 202 `{auftragId}`; `ai_scan_material` mit `hintergrund:true` ebenso
  (ohne: synchron wie bisher, für ältere Clients). Neu `hintergrund_status`, `hintergrund_liste` (Admin),
  `hintergrund_neustart`, `hintergrund_abbrechen` (Audit).
- Frontend: `hintergrund.js` (`bkHintergrund.ausfuehren/abwarten`, Polling 0,7–3 s); KI-Scan Desktop/Mobil,
  Trigger-Knöpfe und Stundenmail zeigen Fortschritt; Verwaltung → Allgemein → „Hintergrundaufträge“ (Admin).

## 4. Tests

- `tests/Api/HintergrundAuftraegeTest.php` (12): Erfolg, Wiederholung/Backoff, Zeitlimit, Absturz, Abbruch,
  Neustart, Rechte (fremde Aufträge 404, Liste nur Admin), Limit 5, KI-Scan mit Fake-Gemini, Trigger-Endpunkte.
- `tests/Unit/ExternerProzessTest.php` (5), `tests/js/hintergrund.test.mjs` (4).
- Angepasst: Stundenmail-Test (202 + Arbeiter), POST-Pflicht, Endpunkt-Inventar.
- Manuell: `anstossen()` außerhalb der Tests – Auftrag nach 0,2 s fertig, Anstoßen kehrt nach 2 ms zurück.

## 5. Offen / bewusst nicht

- Übrige externe HTTP-Aufrufe (Lexware, Wissen, VDE-0100, Update-Prüfung) bleiben synchron (kurz, interaktiv).
- E-Mail-Abruf (EM-2.5) nutzt das Muster, sobald er gebaut wird (K6).
