# AP-20270101-roadmap-ap04-upload-pruefung: Zentrale Upload-Validierung (Fahrplan AP-04)

| Feld | Wert |
|---|---|
| Status | abgeschlossen (Quoten je Benutzer/Mandant als Folgepunkt) |
| Typ | Sicherheit |
| Testläufe rot | 1 |
| Review-Runden | 1 |
| Commit | – |

## 1. Auftrag

> Nutzer (2027-01-01): „CI Problem fixen, dann weiter mit AP02, gerne mehrere AP nacheinander erledigen vor
> Gesamtlauf“ – Fahrplan **AP-04** (Anhang A, Welle W1) aus `AP-20261225-januar-roadmap-und-email`: eine gemeinsame
> Upload-Komponente (Größe, MIME, Inhalt, Dateiname), Pfadauflösung nur in erlaubten Datenverzeichnissen,
> Downloads mit Besitz-/Modul-/Rollenprüfung, Quoten, sichere Temp-Bereinigung.

Konfliktpunkte: K4 (E-Mail-Adapter EM-2.10/EM-4.6 bauen darauf auf; fachliche Limits bleiben modulspezifisch),
K9 (Quoten-Migration je AP).

## 2. Plan

### 2.1 Ist-Abgleich (2027-01-01)

| Stelle | Ist | Bewertung |
|---|---|---|
| `FileActions::uploadFile` | 20 MB, Sperrliste Endungen (nur letzte Endung), kein Inhaltsabgleich | Doppelendung/Inhalt offen |
| `FileActions::saveGeneratedFile`, `saveWeeklyExport`, `saveTagesbericht` | Base64 nicht strikt, keine Inhaltsprüfung; PDF im Tagesbericht ungeprüft | offen |
| `AdminActions::uploadLogo` | finfo-Whitelist, 2 MB | ok, doppelt implementiert |
| `CatalogActions::datanormUpload` | feste Zielnamen, 100 MB | ok, eigene Prüfung |
| `BaustelleActions::uploadArchiveJson/All` | keine Größenprüfung, ZIP ohne Bombenschutz; `archiveOffenesMaterial` Base64 ungeprüft | offen |
| `DataActions::_openUploadedArchive` / `backupDownload` | kein Typ-/Größencheck; Temp-ZIP bleibt bei Abbruch liegen | offen |
| Aufmaß/Lager OCR + KI-Foto | 3× identische finfo-Prüfung, Temp in `finally`, aber nicht bei `jsonOut`/`exit` | Duplikat |
| Wissenssammlung `hochladen` | Base64-Größe vor Dekodierung, Sperrliste, kein Inhaltsabgleich | teilweise |
| Downloads `download_file`, Wissen `datei`, `get_logo` | Sichtbarkeit + Ordnerrecht, realpath-Guard, `nosniff`, nur sichere MIME inline | ok |

### 2.2 Ziel & Abgrenzung

- Neu `src/Services/UploadPruefung.php` + `UploadFehler` (Status 400/413, vom globalen Handler in `api.php` als
  JSON-Fehler ausgegeben – auch für Module).
- Prüfungen: Einzeldatei, `is_uploaded_file`, tatsächliche Größe, Originalname ohne Pfad, Sperrliste Endungen +
  Server-Endungen auch als Zwischenendung, `.ht*`/`user.ini`, gefährliche Inhalte (PHP, ELF, PE), Inhalt ↔ Endung
  für eindeutige Formate (Bilder, PDF, ZIP; unbestimmtes `octet-stream` toleriert), optionale MIME-Whitelist.
- Base64 strikt mit Größenprüfung **vor** dem Dekodieren; `data:`-Präfix erlaubt.
- `zielPruefen()`: realpath-Guard auch für noch nicht existierende Zieldateien; `zipPruefen()` (Einträge, entpackte Größe).
- `tempDatei()`: Temp-Dateien werden per `register_shutdown_function` auch nach `exit` entfernt.
- Quote: optional `BK_UPLOAD_KONTINGENT_MB` (Gesamt für `uploads/`). **Quoten je Benutzer/Mandant** brauchen eine
  Migration + Verwaltungsoberfläche → Folgepunkt (kein Mandantenmodell vorhanden).
- Downloads: bestehende Prüfungen bleiben, neu abgesichert durch Tests.

### 2.3 Frontend

Keine Änderung nötig: alle Aufrufer senden echte PDFs/XLSX bzw. Dateien; Fehlermeldungen kommen als `error`.

### 2.4 Berücksichtigte Erkenntnisse

E-015 (nur POST), E-088 (API additiv; neue Ablehnungen im CHANGELOG unter Kompatibilität), E-090/E-092 (Tests
dauerhaft), E-110 (eigenes Teil-AP).

### 2.5 Risiken

| Risiko | Gegenmaßnahme |
|---|---|
| Echte Dateien mit falscher Endung (HEIC als `.jpg`) werden abgelehnt | klare Meldung, CHANGELOG-Hinweis; `octet-stream` toleriert |
| Kontingentberechnung bei sehr vielen Dateien langsam | nur aktiv, wenn `BK_UPLOAD_KONTINGENT_MB` gesetzt |
| Großes Backup-ZIP über Limit | Limit 2 GB, praktische Grenze bleibt `upload_max_filesize` |

### 2.6 Abnahmekriterien

1. Path-Traversal in Upload- und Downloadnamen ist wirkungslos.
2. Endung/Inhalt-Abweichung und ausführbare Dateien werden abgewiesen.
3. Downloads ohne Sichtbarkeit/Anmeldung werden abgewiesen.
4. Alle Upload-Endpunkte nutzen dieselbe Komponente.
5. Große/beschädigte Dateien: Größenprüfung vor dem Einlesen/Dekodieren, ZIP-Bombenschutz, Temp-Bereinigung.

**Freigabe G1:** ☑ durch Nutzer am 2027-01-01 („mehrere AP nacheinander erledigen“); Umfang der Quoten
(nur Gesamtkontingent) als Annahme des Leitstands (Autopilot).

## 3. Umsetzung

- Neu: `src/Services/UploadPruefung.php`, `src/Services/UploadFehler.php`; `public/api.php` (Exception-Handler).
- Umgestellt: `FileActions` (uploadFile, saveGeneratedFile, saveWeeklyExport, saveTagesbericht), `AdminActions::uploadLogo`,
  `CatalogActions` (Datanorm), `BaustelleActions` (Archiv-JSON/-ZIP, offenes Material, Excel-Archiv),
  `DataActions` (Backup-Upload, Temp-ZIP Download), `modules/aufmass`, `modules/lager` (OCR/KI), `modules/wissen`.
- `phpstan-baseline.neon`: zwei nicht mehr zutreffende Einträge entfernt.
- Doku: `.env.example`, `docker-compose.yml`, `docs/installation.md`, `CHANGELOG.md`.

## 4. Tests

| Abnahmekriterium | Test (Datei::Methode) | SQLite | PostgreSQL |
|---|---|---|---|
| 1 Traversal | `tests/Unit/UploadPruefungTest::testDateinameEntferntPfadeUndVersteckteDateien`, `::testInnerhalbErkenntTraversalUndSymlinks`; `tests/Api/UploadPruefungTest::testUploadFileNimmtPassendeDateiAnUndEntferntPfadanteile`, `::testSaveGeneratedFilePrueftInhaltUndName` | ✅ | ☐ Gesamtlauf |
| 2 Inhalt/Endung | `Api/UploadPruefungTest::testUploadFileWeistGefaehrlicheOderFalscheDateienAb` (6 Fälle), `::testLogoUploadPrueftInhalt`; `Unit/UploadPruefungTest::testInhaltMussZurEndungPassen` | ✅ | ☐ |
| 3 Download-Rechte | `Api/UploadPruefungTest::testDownloadNurFuerSichtbareProjekte` | ✅ | ☐ |
| 4 alle Endpunkte | bestehende Suites Wissen, Logo, Backup*, RechteHaertung, Datanorm grün; `::testArchivZipMitFalschemInhaltWirdAbgelehnt` | ✅ | ☐ |
| 5 Größe/ZIP/Temp | `Unit/UploadPruefungTest::testBase64PrueftGroesseVorDemDekodieren`, `::testZipPruefungBegrenztEintraegeUndEntpackteGroesse`, `::testTempDateienWerdenAufgeraeumt` | ✅ | ☐ |

Rot (1): 5 Tests in `RechteHaertungTest` schickten Text als `.pdf` → Testdaten auf echtes Minimal-PDF umgestellt
(Prüfung korrekt, Lernprotokoll).

## 5. Review

Runde 1 (Selbstreview): PDF im Tagesbericht wurde erst nach dem Schreiben des HTML geprüft → Prüfung vorgezogen,
damit bei Ablehnung kein halber Bericht liegen bleibt. Frontend-Aufrufer geprüft (reines Base64, echte Formate).

## 6. Lernpunkte

- Testdateien immer mit echtem Minimalinhalt des Formats anlegen.
- Neue Upload-Wege nur über `UploadPruefung`; Temp-Dateien über `tempDatei()`, da `jsonOut()` per `exit` endet
  und `finally` dann nicht läuft.
