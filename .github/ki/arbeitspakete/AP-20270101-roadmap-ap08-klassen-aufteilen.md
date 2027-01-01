# AP-20270101-roadmap-ap08-klassen-aufteilen: Große Backend-Klassen aufteilen (Fahrplan AP-08)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Struktur / Backend |
| Testläufe rot | 0 |
| Review-Runden | 1 |
| Commit | – |

## 1. Auftrag

> Nutzer (2027-01-01): „Sufwand und umfang ap8?“ → „Weiter mit ap08“ – Fahrplan **AP-08** (Welle W5, vorgezogen;
> Abhängigkeit AP-07 erfüllt): `ZeiterfassungActions` und das VDE-0100-Modul aufteilen, Service-Rahmen für neue
> Logik festlegen, kritische Methoden unit-testen.

## 2. Umsetzung

Methoden wurden per Skript **unverändert** verschoben (samt Docblock); nur Aufrufe (`$this->x()`, `self::x()`,
Konstanten) wurden auf die neue Klasse umgelenkt. Vorher Call-Graph aller Methoden erstellt und geprüft, welche
Methoden Request-Daten nutzen (nur `requestQuelle` – bleibt im Handler).

**Zeiterfassung** (2.912 → größte Datei 838 Zeilen):

| Klasse | Inhalt |
|---|---|
| `Services/Zeiterfassung/Zeitkonto` | Arbeitszeit-Konfiguration, Abwesenheits-Gutschrift, Urlaubskonto, `CREDITED_ABSENCE_TYPEN` |
| `Services/Zeiterfassung/Projektbuchungen` | Abgleich Zeiterfassung ↔ Projektbuchungen, Auto-Import, Buchungsstatus, Reparatur |
| `Services/Zeiterfassung/Jahresabschluss` | Abschluss-Sperre (`imAbgeschlossenenJahr`, `unveraendert`, Sicherung in `save`) |
| `Services/Zeiterfassung/Papierkorb` | Aufbewahrung und Bereinigung gelöschter Buchungen |
| `Services/Zeiterfassung/ZeitProtokoll` | Revision (Optimistic Locking), Audit- und Umbuchungsprotokoll |
| `Handlers/ZeiterfassungActions` | Speichern/Laden, Historie, Admin-Bearbeitung, Auto-Import, Jahreswechsel |
| `Handlers/SollzeitActions` | Sollzeiten, Urlaubsanspruch, Gleitzeitkonto |
| `Handlers/ZeitBuchungsabgleichActions` | Fehlbuchungen abgleichen, diagnostizieren, reparieren |
| `Handlers/ZeitPruefungActions` | Wochen- und Tagesprüfung |
| `Handlers/ZeitPapierkorbActions` | Papierkorb-Liste, Wiederherstellen |

Routen in `src/Api/Routen/ZeiterfassungRouten.php` zeigen auf die neuen Handler (Aktionsnamen und Zugriffsstufen
unverändert, `RoutenZugriffTest` grün). `BaustelleActions` nutzt `Jahresabschluss` und `ZeitProtokoll` direkt.

**VDE 0100** (`modules/vde0100/backend/Module.php` 2.406 → 127 Zeilen): `Module::dispatch()` mit allen `case`-Zeilen
und Rechteprüfungen bleibt; die Aktion läuft in `ProtokollAktionen`, `BaumAktionen` (Gebäude/Verteiler/RCD/
Sicherung), `VerteilerKiAktionen`, `VorlagenAktionen` oder `MessgeraetAktionen` (gemeinsame Basis `Basis` mit
Fixierungs-Prüfung). Services: `VerteilerBaum` (Baum lesen/anlegen), `ProtokollPdf` (Rendern; `getPdfData` für den
Mailversand bleibt an `Module`). Die ungenutzte Methode `h()` entfiel.

**Datenzugriff:** Für PDO und SQL-Dialekte gibt es bereits `App\Database` (`fetchOne`/`fetchAll`) und
`App\Database\Dialect`; keine weitere Schicht ergänzt.

**Rahmen für neue Logik** (`docs/entwicklung.md`, „Fachlogik und Klassengröße“): Handler lesen Request, prüfen
Rechte, geben JSON aus; Fachlogik in `src/Services/<Fach>/`. Wächtertest `tests/Unit/KlassenGroesseTest.php`:
PHP-Dateien in `src/`, `modules/`, `public/` höchstens 1.000 Zeilen; Altbestand (`BaustelleActions` 1.146,
`CatalogActions` 1.204, `wissen/Module` 1.212) darf nicht wachsen.

## 3. Tests

- `tests/Unit/JahresabschlussTest.php`: Sperrgrenze einschließlich Abschlussjahr, kein Abschluss, ungültiges Datum;
  `unveraendert` toleriert Typ-/Leerzeichen-/Rundungsunterschiede, erkennt inhaltliche Änderungen, ignoriert die
  Soll-Gutschrift von Urlaub, erkennt aber halben statt ganzen Urlaubstag.
- `tests/Unit/KlassenGroesseTest.php` (s. o.).
- Bestehende API-Tests decken alle verschobenen Aktionen ab (Zeiterfassung, Papierkorb, Gleitzeit, Sollzeit,
  VDE 0100 inkl. KI-Scan, Vorlagen, Messgeräte-Import, PDF).
- PHPStan-Baseline: nur Pfade der verschobenen Alt-Befunde geändert, Anzahl je Fehlerart gleich.

## 4. Offen

- `BaustelleActions`, `CatalogActions` und `modules/wissen` liegen knapp über 1.000 Zeilen; Aufteilung bei der
  nächsten fachlichen Änderung dort.
