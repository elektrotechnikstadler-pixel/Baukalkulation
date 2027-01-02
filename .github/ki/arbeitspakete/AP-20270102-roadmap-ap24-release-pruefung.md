# AP-20270102-roadmap-ap24-release-pruefung: Releases reproduzierbar und überprüfbar machen (Fahrplan AP-24)

| Feld | Wert |
|---|---|
| Status | abgeschlossen |
| Typ | Release / Updater / Sicherheit |
| Testläufe rot | 3 (ShellCheck-Hinweise im Updater; Release-Lauf v3.0.57 von grype gestoppt; v3.0.58 SBOM-Zielordner fehlte) |
| Review-Runden | 0 |
| Commit | `88222b9`, `4873355`, `5e15605`, Release 3.0.59 |

## 1. Auftrag

> Nutzer (2027-01-02): „AP24 noch umsetzen, nach allen läufen release“ (Empfehlung AP-24 vor dem nächsten Release).

## 2. Ist-Abgleich

| Schritt | Vorher |
|---|---|
| 1 Lockfile + Digest je Release | Lockfiles im Repo, Digest nur in der Registry; Release nennt beides nicht |
| 2 SBOM Composer/npm | nur Buildx-SBOM-Attestierung am Image (nicht als Release-Artefakt) |
| 3 Provenance/Signatur | Buildx-Provenance, keine Signatur |
| 4 Schwachstellenprüfung | keine; lokaler Trivy-Lauf: Image 3.0.56 mit 11 kritischen behebbaren Lücken (apache2 2.4.69, linux-libc-dev) |
| 5 Update-Doku / Updater | Updater zieht `ghcr.io/<repo>:<version>` per Tag, ohne Prüfung |

## 3. Umsetzung

| Schritt | Umsetzung |
|---|---|
| 1 | `scripts/release-manifest.sh` → `release-manifest.json` (Version, Commit, Image, Digests `standard`/`noocr`, SHA-256 der Lockfiles); Lockfiles und `SHA256SUMS` als Release-Artefakte |
| 2 | `anchore/sbom-action`: `sbom-abhaengigkeiten.cdx.json` (Composer + npm), `sbom-image.spdx.json` |
| 3 | cosign schlüssellos (OIDC): beide Image-Digests und Manifest-Bundle `release-manifest.json.sigstore.json`; Buildx-Provenance bleibt |
| 4 | `anchore/scan-action` (grype) je Image, `severity-cutoff: critical`, `only-fixed`; Release erst danach. `Dockerfile.app`: `apt-get upgrade` mit `ARG BK_PAKETSTAND` (Commit) gegen veralteten Build-Cache – lokal 0 kritische behebbare Lücken |
| 5 | Updater: `release_digest` liest das Manifest der Ziel-Release (nur Download-URL genau dieser Release, max. 64 KB, nur https), prüft Schema/Version/Image/Digest-Format, zieht `ghcr.io/<repo>@sha256:…` und taggt lokal; ohne Manifest Abbruch vor Pull/Sicherung; Digest im Verlauf. Doku: Prüfbefehle, Neubau des Updaters, alte Releases |

Actions per Commit-SHA gepinnt (cosign-installer v4.1.4, sbom-action v0.24.4, scan-action v7.4.3); `actionlint` sauber.

Erster Release-Lauf (Tag v3.0.57): grype meldete kritische Lücken in PHP 8.3.36 und im Debian-`rclone` 1.60 (Go 1.23) – keine Release entstanden. Behoben mit `php:8.3.38-apache` und rclone 1.76.1 als gepinnter Stage `rclone/rclone@sha256:…`; Zweiter Lauf (v3.0.58): Scan und Image-Signatur grün, `anchore/sbom-action` legt den Zielordner nicht an → `mkdir -p release-assets` vor den SBOM-Schritten; Release als 3.0.59. Keine der beiden Versionen wurde als GitHub-Release veröffentlicht, der Updater bot sie daher nicht an.

## 4. Tests

- `tests/Unit/UpdaterRueckfallTest.php` (curl-Stub, Manifest aus `scripts/release-manifest.sh` als Vertrag): Pull/Tag per Digest, Variante `-noocr`, kein Update bei fehlendem/fremdem/unlesbarem Manifest (kein Pull, keine Sicherung, `.env` unverändert), Skript lehnt ungültige Digests/Image-Namen ab.
- Lokal: Image gebaut, Trivy (kritisch, behebbar) 0 Funde, Smoke-Test (PHP, Erweiterungen, Apache 2.4.72, Konsole).

## 5. Offen

- Der Updater prüft die cosign-Signatur nicht selbst (Vertrauen über das Manifest der Release, das erst nach Scan und Signatur entsteht); manuelle Prüfung dokumentiert.
- Kein Scan bei jedem Push (nur im Release); HIGH-Befunde brechen nicht ab.
