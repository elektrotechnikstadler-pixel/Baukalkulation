<?php
// ============================================================
// Wissenssammlung – Modul-Adapter (v3.0.42)
// ============================================================
// Notizen (allgemein/kunden-/projektbezogen), Dokumente und Links
// mit Schlagwörtern ablegen und über Filter + KI wiederfinden.
// Bestehende Quellen (Schnellnotizen, Projekt-Dateien) werden in die
// Suche einbezogen. Websuche über Gemini (Google-Suche), Treffer
// lassen sich als Link oder Dokument übernehmen.
// ============================================================

namespace App\Modules\Wissen;

use App\Auth;
use App\Core\AbstractModule;
use App\Services\AuditService;
use App\Services\BelegPdfService;
use App\Services\Jobs\SmtpKonfig;
use App\Services\MailConfigException;
use App\Services\MailService;

require_once __DIR__ . '/../WissenDatabase.php';

class Module extends AbstractModule
{
    private const TYPEN = ['notiz', 'datei', 'link'];
    private const MAX_DATEI = 20 * 1024 * 1024;
    private const MAX_TEXTINDEX = 20000;
    private const MAX_LISTE = 500;
    /** Mitgeliefertes Grundlagenwissen (modules/wissen/basiswissen/<bereich>.json), je Bereich abschaltbar */
    private const BASIS_BEREICHE = ['mathematik', 'physik', 'metallbau', 'elektrotechnik'];
    private const FREIGABE_ROLLEN = ['master', 'normal'];
    /** Projekt-Dokumentordner wie in FileActions::DOC_CATEGORIES */
    private const DOC_KATEGORIEN = ['Eingangsbelege', 'Ausgangsbelege', 'Angebote', 'Dateien', 'Fotos', 'Protokolle', 'Sonstiges'];
    private const GESPERRTE_ENDUNGEN = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'shtml', 'cgi',
        'pl', 'py', 'rb', 'sh', 'bash', 'htaccess', 'htm', 'html', 'xhtml', 'svg', 'js', 'exe', 'bat', 'cmd', 'ps1'];
    private const INLINE_MIMES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'application/pdf'];
    /** Aus dem Netz übernehmbare Dokumenttypen (MIME → Endung) */
    private const WEB_MIMES = [
        'application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp',
        'text/plain' => 'txt', 'text/csv' => 'csv',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/msword' => 'doc', 'application/vnd.ms-excel' => 'xls',
    ];

    public static function migrate(\PDO $db): void
    {
        WissenDatabase::init($db);
    }

    public function dispatch(string $action): void
    {
        $settings = Auth::loadSettings($this->db);
        if (($settings['modul_wissen'] ?? false) !== true) {
            \jsonOut(['error' => 'Modul Wissenssammlung ist deaktiviert.'], 403);
        }

        switch ($action) {
            case 'list':                 $this->requirePerm('canReadWissen');  $this->liste(); break;
            case 'get':                  $this->requirePerm('canReadWissen');  $this->holen(); break;
            case 'datei':                $this->requirePerm('canReadWissen');  $this->dateiAusliefern(); break;
            case 'pdf':                  $this->requirePerm('canReadWissen');  $this->pdfAusliefern(); break;
            case 'teilen_mail':          $this->requirePerm('canReadWissen');  Auth::requirePost(); $this->teilenMail(); break;
            case 'save':                 $this->requirePerm('canWriteWissen'); Auth::requirePost(); $this->speichern(); break;
            case 'delete':               $this->requirePerm('canWriteWissen'); Auth::requirePost(); $this->loeschen(); break;
            case 'upload':               $this->requirePerm('canWriteWissen'); Auth::requirePost(); $this->hochladen(); break;
            case 'schnellnotiz_uebernehmen': $this->requirePerm('canWriteWissen'); Auth::requirePost(); $this->schnellnotizUebernehmen(); break;
            // Kostenpflichtige/externe Aufrufe nur per POST (E-015)
            case 'ki_suche':             $this->requirePerm('canReadWissen');  Auth::requirePost(); $this->kiSuche(); break;
            case 'ki_schlagwoerter':     $this->requirePerm('canWriteWissen'); Auth::requirePost(); $this->kiSchlagwoerter(); break;
            case 'web_suche':            $this->requirePerm('canReadWissen');  Auth::requirePost(); $this->webSuche(); break;
            case 'freigabe_optionen':    $this->requirePerm('canWriteWissen'); $this->freigabeOptionen(); break;
            case 'web_uebernehmen':      $this->requirePerm('canWriteWissen'); Auth::requirePost(); $this->webUebernehmen(); break;
            default:
                \jsonOut(['error' => 'Unbekannte Wissen-Aktion: ' . htmlspecialchars($action, ENT_QUOTES, 'UTF-8')], 400);
        }
    }

    // ── Hilfen ───────────────────────────────────────────────
    private function requirePerm(string $key): void
    {
        if (!Auth::canDo($this->db, $key)) {
            \jsonOut(['error' => "Keine Berechtigung: $key"], 403);
        }
    }

    private function audit(string $sub, string $details): void
    {
        try { AuditService::log('wissen.' . $sub, $details); } catch (\Throwable $e) { /* Audit darf nie blockieren */ }
    }

    private function param(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $_GET[$key] ?? $default;
    }

    private function user(): string
    {
        return (string)($_SESSION['username'] ?? '');
    }

    private function jetzt(): string
    {
        return date('Y-m-d H:i:s');
    }

    private function speicherOrdner(): string
    {
        // Punkt-Präfix: kann nicht mit einem Projektordner kollidieren (dort wird '.' ersetzt).
        return rtrim(UPLOADS_DIR, '/\\') . '/.wissenssammlung/';
    }

    private static function lower(string $s): string
    {
        return mb_strtolower($s, 'UTF-8');
    }

    /** @return list<string> normalisierte, eindeutige Schlagwörter */
    private static function schlagwoerter(mixed $roh): array
    {
        $liste = is_array($roh) ? $roh : preg_split('/[,;#\n]+/u', (string)$roh);
        $out = [];
        foreach ($liste ?: [] as $w) {
            $w = trim(preg_replace('/\s+/u', ' ', self::lower(trim((string)$w))) ?? '');
            $w = mb_substr($w, 0, 40);
            if ($w !== '' && !in_array($w, $out, true)) $out[] = $w;
            if (count($out) >= 30) break;
        }
        return $out;
    }

    private static function intOderNull(mixed $v): ?int
    {
        if ($v === null || $v === '' || $v === false) return null;
        $i = (int)$v;
        return $i > 0 ? $i : null;
    }

    // ── Sichtbarkeit ─────────────────────────────────────────
    /** @var array{alle:bool, baustellen:array<int,true>, kunden:array<int,true>}|null */
    private ?array $sicht = null;

    /** @return array{alle:bool, baustellen:array<int,true>, kunden:array<int,true>} */
    private function sichtbarkeit(): array
    {
        if ($this->sicht !== null) return $this->sicht;
        $vis = Auth::getEffectiveVisibility($this->db);
        $alle = ($vis === 'all' || !is_array($vis));
        $baustellen = [];
        $kunden = [];
        if (!$alle) {
            foreach ($vis as $id) $baustellen[(int)$id] = true;
        }
        $kundenLesbar = Auth::canDo($this->db, 'canReadKunden');
        // Kundenbezogenes Wissen: mit Kundenrecht oder über ein sichtbares Projekt des Kunden
        foreach ($this->db->query('SELECT id, kundeId FROM baustellen WHERE kundeId IS NOT NULL')->fetchAll(\PDO::FETCH_ASSOC) as $b) {
            if ($alle || isset($baustellen[(int)$b['id']])) $kunden[(int)$b['kundeId']] = true;
        }
        if ($kundenLesbar) {
            foreach ($this->db->query('SELECT id FROM kunden')->fetchAll(\PDO::FETCH_COLUMN) as $kid) $kunden[(int)$kid] = true;
        }
        return $this->sicht = ['alle' => $alle, 'baustellen' => $baustellen, 'kunden' => $kunden];
    }

    private function darfSehen(array $e): bool
    {
        $s = $this->sichtbarkeit();
        $bid = self::intOderNull($e['baustelleId'] ?? null);
        if ($bid !== null) return ($s['alle'] || isset($s['baustellen'][$bid])) && $this->freigabePasst($e);
        $kid = self::intOderNull($e['kundeId'] ?? null);
        if ($kid !== null && !isset($s['kunden'][$kid])) return false;
        return $this->freigabePasst($e);
    }

    // ── Freigabe (user-/rechtespezifisches Wissen) ───────────
    /** @return array{modus:string, rollen:list<string>, gruppen:list<int>, benutzer:list<string>, rechte:list<string>} */
    private static function freigabeLesen(mixed $roh): array
    {
        $j = is_array($roh) ? $roh : (is_string($roh) && $roh !== '' ? json_decode($roh, true) : null);
        $leer = ['modus' => 'alle', 'rollen' => [], 'gruppen' => [], 'benutzer' => [], 'rechte' => []];
        if (!is_array($j)) return $leer;
        $modus = in_array($j['modus'] ?? '', ['alle', 'privat', 'auswahl'], true) ? (string)$j['modus'] : 'alle';
        if ($modus !== 'auswahl') return ['modus' => $modus] + $leer;
        $texte = fn($l, $max) => array_values(array_unique(array_filter(array_map(fn($v) => mb_substr(trim((string)$v), 0, $max), is_array($l) ? $l : []), fn($v) => $v !== '')));
        $rechte = array_keys(Auth::getDefaultPermissions()['master']);
        return [
            'modus'    => 'auswahl',
            'rollen'   => array_values(array_intersect($texte($j['rollen'] ?? [], 20), self::FREIGABE_ROLLEN)),
            'gruppen'  => array_values(array_unique(array_filter(array_map('intval', is_array($j['gruppen'] ?? null) ? $j['gruppen'] : []), fn($v) => $v > 0))),
            'benutzer' => $texte($j['benutzer'] ?? [], 100),
            'rechte'   => array_values(array_intersect($texte($j['rechte'] ?? [], 60), $rechte)),
        ];
    }

    /** Speicherform: '' für „alle“, sonst kompaktes JSON. */
    private static function freigabeSpeichern(mixed $roh): string
    {
        $f = self::freigabeLesen($roh);
        if ($f['modus'] === 'alle') return '';
        if ($f['modus'] === 'auswahl' && !$f['rollen'] && !$f['gruppen'] && !$f['benutzer'] && !$f['rechte']) $f['modus'] = 'privat';
        return (string)json_encode($f['modus'] === 'privat' ? ['modus' => 'privat'] : $f, JSON_UNESCAPED_UNICODE);
    }

    /** @var array<int,true>|null */
    private ?array $meineGruppen = null;

    private function freigabePasst(array $e): bool
    {
        $roh = (string)($e['freigabe'] ?? '');
        if ($roh === '') return true;
        // Ersteller und Admin sehen immer alles (Admin muss aufräumen können)
        if (($e['erstelltVon'] ?? '') === $this->user() || ($_SESSION['role'] ?? '') === 'admin') return true;
        $f = self::freigabeLesen($roh);
        if ($f['modus'] === 'alle') return true;
        if ($f['modus'] !== 'auswahl') return false;
        if (in_array((string)($_SESSION['role'] ?? 'normal'), $f['rollen'], true)) return true;
        foreach ($f['benutzer'] as $b) if (strcasecmp($b, $this->user()) === 0) return true;
        if ($f['gruppen']) {
            if ($this->meineGruppen === null) {
                $st = $this->db->prepare('SELECT gruppen_id FROM gruppen_mitglieder WHERE LOWER(username) = LOWER(?)');
                $st->execute([$this->user()]);
                $this->meineGruppen = array_fill_keys(array_map('intval', $st->fetchAll(\PDO::FETCH_COLUMN)), true);
            }
            foreach ($f['gruppen'] as $g) if (isset($this->meineGruppen[$g])) return true;
        }
        foreach ($f['rechte'] as $r) if (Auth::canDo($this->db, $r)) return true;
        return false;
    }

    /** @var array<int,string>|null */
    private ?array $gruppenNamen = null;

    /** Freigabe für die Ausgabe, Gruppen zusätzlich mit Namen. */
    private function freigabeMitNamen(string $roh): array
    {
        $f = self::freigabeLesen($roh);
        if ($f['gruppen']) {
            $this->gruppenNamen ??= $this->namen('SELECT id, name AS n FROM gruppen');
            $f['gruppenNamen'] = array_map(fn($g) => $this->gruppenNamen[$g] ?? ('#' . $g), $f['gruppen']);
        }
        return $f;
    }

    private function freigabeOptionen(): void
    {
        $gruppen = array_map(fn($g) => ['id' => (int)$g['id'], 'name' => (string)$g['name']],
            $this->db->query('SELECT id, name FROM gruppen ORDER BY LOWER(name)')->fetchAll(\PDO::FETCH_ASSOC));
        $benutzer = array_map('strval', $this->db->query("SELECT username FROM users WHERE role <> 'admin' ORDER BY LOWER(username)")->fetchAll(\PDO::FETCH_COLUMN));
        \jsonOut(['ok' => true, 'rollen' => self::FREIGABE_ROLLEN, 'gruppen' => $gruppen, 'benutzer' => $benutzer,
            'rechte' => array_keys(Auth::getDefaultPermissions()['master'])]);
    }

    // ── Grundlagenwissen ─────────────────────────────────────
    /** @var array<string, array{titel:string, icon:string, eintraege:list<array<string,mixed>>}>|null */
    private static ?array $basisCache = null;

    /** @return array<string, array{titel:string, icon:string, eintraege:list<array<string,mixed>>}> */
    private static function basisDaten(): array
    {
        if (self::$basisCache !== null) return self::$basisCache;
        $out = [];
        foreach (self::BASIS_BEREICHE as $b) {
            $j = json_decode((string)@file_get_contents(__DIR__ . '/../basiswissen/' . $b . '.json'), true);
            if (!is_array($j) || !is_array($j['eintraege'] ?? null)) continue;
            $out[$b] = ['titel' => (string)($j['titel'] ?? ucfirst($b)), 'icon' => (string)($j['icon'] ?? '📘'), 'eintraege' => $j['eintraege']];
        }
        return self::$basisCache = $out;
    }

    /** Vom Admin freigeschaltete Bereiche. @return list<string> */
    private function basisAktiv(): array
    {
        $s = Auth::loadSettings($this->db);
        return array_values(array_filter(self::BASIS_BEREICHE, fn($b) => ($s['wissen_basis_' . $b] ?? true) !== false));
    }

    /** @return list<array{bereich:string, titel:string, icon:string, anzahl:int}> */
    private function basisBereiche(): array
    {
        $daten = self::basisDaten();
        $out = [];
        foreach ($this->basisAktiv() as $b) {
            if (isset($daten[$b])) $out[] = ['bereich' => $b, 'titel' => $daten[$b]['titel'], 'icon' => $daten[$b]['icon'], 'anzahl' => count($daten[$b]['eintraege'])];
        }
        return $out;
    }

    /** Grundlagen-Einträge als Zeilen im DB-Format (aktive Bereiche ohne die vom User ausgeblendeten). */
    private function basisZeilen(): array
    {
        $aus = $this->param('basisAus', []);
        $aus = is_array($aus) ? array_map('strval', $aus) : array_filter(explode(',', (string)$aus));
        $daten = self::basisDaten();
        $rows = [];
        foreach ($this->basisAktiv() as $b) {
            if (in_array($b, $aus, true) || !isset($daten[$b])) continue;
            foreach ($daten[$b]['eintraege'] as $e) {
                if (!is_array($e) || empty($e['id'])) continue;
                $rows[] = [
                    'id' => 'basis:' . $e['id'], 'typ' => 'basis', 'bereich' => $b, 'bereichTitel' => $daten[$b]['titel'],
                    'bereichIcon' => $daten[$b]['icon'], 'titel' => (string)($e['titel'] ?? ''), 'inhalt' => (string)($e['inhalt'] ?? ''),
                    'url' => '', 'kategorie' => (string)($e['kategorie'] ?? ''), 'schlagwoerter' => $e['schlagwoerter'] ?? [],
                    'kundeId' => null, 'baustelleId' => null, 'dateiName' => '', 'dateiOriginal' => '', 'mime' => '', 'groesse' => 0,
                    'textIndex' => '', 'quelle' => 'basis', 'erstelltVon' => '', 'erstelltAm' => '', 'geaendertAm' => '', 'freigabe' => '',
                ];
            }
        }
        return $rows;
    }

    private function darfBearbeiten(array $e): bool
    {
        if (($e['typ'] ?? '') === 'basis') return false;
        return ($e['erstelltVon'] ?? '') === $this->user() || Auth::canDo($this->db, 'canManageWissen');
    }

    private function zuordnungPruefen(?int $kundeId, ?int $baustelleId): void
    {
        $s = $this->sichtbarkeit();
        if ($baustelleId !== null) {
            $st = $this->db->prepare('SELECT id FROM baustellen WHERE id = ?');
            $st->execute([$baustelleId]);
            if (!$st->fetchColumn()) \jsonOut(['error' => 'Projekt nicht gefunden.'], 400);
            if (!$s['alle'] && !isset($s['baustellen'][$baustelleId])) \jsonOut(['error' => 'Keine Berechtigung für dieses Projekt.'], 403);
        }
        if ($kundeId !== null) {
            $st = $this->db->prepare('SELECT id FROM kunden WHERE id = ?');
            $st->execute([$kundeId]);
            if (!$st->fetchColumn()) \jsonOut(['error' => 'Kunde nicht gefunden.'], 400);
            if (!isset($s['kunden'][$kundeId])) \jsonOut(['error' => 'Keine Berechtigung für diesen Kunden.'], 403);
        }
    }

    private function eintragLaden(int $id): array
    {
        $st = $this->db->prepare('SELECT * FROM wissen_eintraege WHERE id = ?');
        $st->execute([$id]);
        $e = $st->fetch(\PDO::FETCH_ASSOC);
        if (!$e || !$this->darfSehen($e)) \jsonOut(['error' => 'Eintrag nicht gefunden.'], 404);
        return $e;
    }

    /** @return array<int,string> */
    private function namen(string $sql): array
    {
        $out = [];
        foreach ($this->db->query($sql)->fetchAll(\PDO::FETCH_ASSOC) as $r) $out[(int)$r['id']] = (string)$r['n'];
        return $out;
    }

    /** @return array<int,string> */
    private function kundenNamen(): array
    {
        return $this->namen("SELECT id, CASE WHEN COALESCE(firma, '') <> '' THEN firma ELSE TRIM(COALESCE(vorname, '') || ' ' || COALESCE(nachname, '')) END AS n FROM kunden");
    }

    // ── Liste / Suche ────────────────────────────────────────
    private function liste(): void
    {
        $q          = trim((string)$this->param('q', ''));
        $typ        = (string)$this->param('typ', '');
        $kundeId    = self::intOderNull($this->param('kundeId'));
        $baustelleId = self::intOderNull($this->param('baustelleId'));
        $tag        = self::lower(trim((string)$this->param('tag', '')));
        $kategorie  = trim((string)$this->param('kategorie', ''));
        $begriffe   = $this->param('begriffe');
        $extern     = filter_var($this->param('extern', false), FILTER_VALIDATE_BOOLEAN);

        $ergebnis = $this->suchen($q, is_array($begriffe) ? $begriffe : null, $typ, $kundeId, $baustelleId, $tag, $kategorie);
        $out = ['ok' => true] + $ergebnis + ['basisBereiche' => $this->basisBereiche(), 'mailAktiv' => self::mailAktiv(SmtpKonfig::laden($this->db))];
        if ($extern && $q !== '' && ($typ === '' || $typ === 'extern')) {
            $out['extern'] = $this->externeQuellen($q);
        }
        \jsonOut($out);
    }

    /**
     * @param list<string>|null $kiBegriffe KI-Suchbegriffe (ODER-Verknüpfung mit Gewichtung)
     * @return array{eintraege:list<array<string,mixed>>, schlagwoerter:list<array{wort:string,anzahl:int}>, kategorien:list<string>, gesamt:int, basisAnzahl:int}
     */
    private function suchen(string $q, ?array $kiBegriffe, string $typ = '', ?int $kundeId = null, ?int $baustelleId = null, string $tag = '', string $kategorie = ''): array
    {
        $kunden     = $this->kundenNamen();
        $baustellen = $this->namen('SELECT id, name AS n FROM baustellen');
        $bauKunde   = [];
        foreach ($this->db->query('SELECT id, kundeId FROM baustellen WHERE kundeId IS NOT NULL')->fetchAll(\PDO::FETCH_ASSOC) as $b) {
            $bauKunde[(int)$b['id']] = (int)$b['kundeId'];
        }

        $rows = $this->db->query('SELECT * FROM wissen_eintraege ORDER BY geaendertAm DESC, id DESC')->fetchAll(\PDO::FETCH_ASSOC);
        // Grundlagen nur bei Suche/Filter oder im Reiter „Grundlagen“ – sonst überdecken sie das eigene Wissen
        $basisZeigen = $typ === 'basis' || $q !== '' || $kiBegriffe || $tag !== '' || $kategorie !== '';
        $basisAnzahl = 0;
        if ($kundeId === null && $baustelleId === null) {
            foreach ($this->basisZeilen() as $b) {
                if ($basisZeigen) $rows[] = $b;
                else $basisAnzahl++;
            }
        }
        $tokens = $q === '' ? [] : array_values(array_filter(preg_split('/\s+/u', self::lower($q)) ?: [], fn($t) => $t !== ''));
        $ki = [];
        foreach ($kiBegriffe ?? [] as $b) {
            $b = self::lower(trim((string)$b));
            if ($b !== '' && !in_array($b, $ki, true)) $ki[] = $b;
        }

        $nurAllgemein = $kundeId === null && $baustelleId === null && filter_var($this->param('nurAllgemein', false), FILTER_VALIDATE_BOOLEAN);
        $tagZaehler = [];
        $kategorienAlle = [];
        $treffer = [];
        foreach ($rows as $e) {
            if (!$this->darfSehen($e)) continue;
            $tags = self::schlagwoerter($e['schlagwoerter']);
            $eKunde = self::intOderNull($e['kundeId']);
            $eBau   = self::intOderNull($e['baustelleId']);
            $istBasis = $e['typ'] === 'basis';
            $zaehlen = !$istBasis || $typ === 'basis';
            if ($zaehlen && $e['kategorie'] !== '' && !in_array($e['kategorie'], $kategorienAlle, true)) $kategorienAlle[] = $e['kategorie'];

            if ($typ !== '' && $typ !== 'extern' && $e['typ'] !== $typ) continue;
            if ($typ === 'extern') continue;
            if ($kategorie !== '' && $e['kategorie'] !== $kategorie) continue;
            if ($baustelleId !== null && $eBau !== $baustelleId) continue;
            if ($kundeId !== null && $eKunde !== $kundeId && ($eBau === null || ($bauKunde[$eBau] ?? null) !== $kundeId)) continue;
            if ($nurAllgemein && ($eKunde !== null || $eBau !== null)) continue;
            if ($zaehlen) foreach ($tags as $t) $tagZaehler[$t] = ($tagZaehler[$t] ?? 0) + 1;
            if ($tag !== '' && !in_array($tag, $tags, true)) continue;

            $felder = [
                'titel' => self::lower($e['titel']),
                'tags'  => implode(' ', $tags),
                'text'  => self::lower($e['inhalt'] . ' ' . $e['url'] . ' ' . $e['dateiOriginal'] . ' ' . $e['kategorie']
                    . ' ' . ($eKunde !== null ? ($kunden[$eKunde] ?? '') : '') . ' ' . ($eBau !== null ? ($baustellen[$eBau] ?? '') : '')),
                'index' => self::lower($e['textIndex']),
            ];
            $score = 0;
            if ($tokens) {
                // Normale Suche: jedes Wort muss irgendwo vorkommen
                foreach ($tokens as $t) {
                    $s = $this->wertung($felder, $t);
                    if ($s === 0) { $score = -1; break; }
                    $score += $s;
                }
                if ($score < 0 && $ki) $score = 0; // KI-Suche: ODER über Begriffe unten
                elseif ($score < 0) continue;
            }
            if ($ki) {
                foreach ($ki as $b) $score += $this->wertung($felder, $b);
                if ($score === 0) continue;
            }

            $eintrag = $this->ausgabe($e, $tags, $kunden, $baustellen);
            $eintrag['treffer'] = $score;
            $eintrag['auszug'] = $this->auszug($e, array_merge($tokens, $ki));
            $treffer[] = $eintrag;
        }
        if ($tokens || $ki) {
            // Gleiche Wertung: eigenes Wissen vor Grundlagen
            usort($treffer, fn($a, $b) => $b['treffer'] <=> $a['treffer']
                ?: (($a['typ'] === 'basis') <=> ($b['typ'] === 'basis'))
                ?: strcmp((string)$b['geaendertAm'], (string)$a['geaendertAm']));
        }
        arsort($tagZaehler);
        $schlagwoerter = [];
        foreach (array_slice($tagZaehler, 0, 60, true) as $w => $n) $schlagwoerter[] = ['wort' => (string)$w, 'anzahl' => $n];
        sort($kategorienAlle);
        return [
            'eintraege'     => array_slice($treffer, 0, self::MAX_LISTE),
            'schlagwoerter' => $schlagwoerter,
            'kategorien'    => $kategorienAlle,
            'gesamt'        => count($treffer),
            'basisAnzahl'   => $basisAnzahl,
        ];
    }

    /** @param array{titel:string,tags:string,text:string,index:string} $f */
    private function wertung(array $f, string $wort): int
    {
        $s = 0;
        if (str_contains($f['titel'], $wort)) $s += 5;
        if (str_contains($f['tags'], $wort))  $s += 4;
        if (str_contains($f['text'], $wort))  $s += 2;
        if (str_contains($f['index'], $wort)) $s += 1;
        return $s;
    }

    private function auszug(array $e, array $woerter): string
    {
        $text = (string)($e['textIndex'] !== '' ? $e['textIndex'] : '');
        if ($text === '' || !$woerter) return '';
        $lower = self::lower($text);
        foreach ($woerter as $w) {
            $pos = mb_strpos($lower, (string)$w);
            if ($pos !== false) {
                $start = max(0, $pos - 60);
                return ($start > 0 ? '…' : '') . trim(mb_substr($text, $start, 180)) . '…';
            }
        }
        return '';
    }

    /**
     * @param list<string> $tags
     * @param array<int,string> $kunden
     * @param array<int,string> $baustellen
     */
    private function ausgabe(array $e, array $tags, array $kunden, array $baustellen): array
    {
        $kid = self::intOderNull($e['kundeId']);
        $bid = self::intOderNull($e['baustelleId']);
        $basis = $e['typ'] === 'basis';
        return [
            'id'            => $basis ? (string)$e['id'] : (int)$e['id'],
            'typ'           => (string)$e['typ'],
            'titel'         => (string)$e['titel'],
            'inhalt'        => (string)$e['inhalt'],
            'url'           => (string)$e['url'],
            'kategorie'     => (string)$e['kategorie'],
            'schlagwoerter' => $tags,
            'kundeId'       => $kid,
            'kundeName'     => $kid !== null ? ($kunden[$kid] ?? '') : '',
            'baustelleId'   => $bid,
            'baustelleName' => $bid !== null ? ($baustellen[$bid] ?? '') : '',
            'dateiOriginal' => (string)$e['dateiOriginal'],
            'mime'          => (string)$e['mime'],
            'groesse'       => (int)$e['groesse'],
            'quelle'        => (string)$e['quelle'],
            'erstelltVon'   => (string)$e['erstelltVon'],
            'erstelltAm'    => (string)$e['erstelltAm'],
            'geaendertAm'   => (string)$e['geaendertAm'],
            'darfBearbeiten' => $this->darfBearbeiten($e),
            'freigabe'      => $this->freigabeMitNamen((string)($e['freigabe'] ?? '')),
        ] + ($basis ? ['bereich' => $e['bereich'], 'bereichTitel' => $e['bereichTitel'], 'bereichIcon' => $e['bereichIcon']] : []);
    }

    /** Bestehende Quellen: Schnellnotizen und Dateinamen in Projektordnern. */
    private function externeQuellen(string $q): array
    {
        $tokens = array_values(array_filter(preg_split('/\s+/u', self::lower($q)) ?: [], fn($t) => $t !== ''));
        $passt = function (string $text) use ($tokens): bool {
            $l = self::lower($text);
            foreach ($tokens as $t) if (!str_contains($l, $t)) return false;
            return true;
        };
        $s = $this->sichtbarkeit();
        $role = (string)($_SESSION['role'] ?? 'normal');

        $notizen = [];
        $sql = 'SELECT id, text, baustelleId, baustelleName, ersteller, datum, archiviert FROM schnellnotizen';
        $params = [];
        if (!in_array($role, ['admin', 'master'], true)) {
            $sql .= ' WHERE ersteller = ?';
            $params[] = $this->user();
        }
        $st = $this->db->prepare($sql . ' ORDER BY id DESC');
        $st->execute($params);
        foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $n) {
            $bid = self::intOderNull($n['baustelleId']);
            if ($bid !== null && !$s['alle'] && !isset($s['baustellen'][$bid])) continue;
            if (!$passt((string)$n['text'] . ' ' . (string)$n['baustelleName'])) continue;
            $notizen[] = [
                'id' => (int)$n['id'], 'text' => mb_substr((string)$n['text'], 0, 500), 'baustelleId' => $bid,
                'baustelleName' => (string)$n['baustelleName'], 'ersteller' => (string)$n['ersteller'],
                'datum' => (string)$n['datum'], 'archiviert' => (int)$n['archiviert'] === 1,
            ];
            if (count($notizen) >= 50) break;
        }

        $dateien = [];
        $lesbar = array_values(array_filter(self::DOC_KATEGORIEN, fn($k) => Auth::canDo($this->db, 'canRead' . $k)));
        $gezaehlt = 0;
        if ($lesbar) {
            foreach ($this->db->query('SELECT id, name FROM baustellen WHERE archiviert = 0 ORDER BY id DESC')->fetchAll(\PDO::FETCH_ASSOC) as $b) {
                $bid = (int)$b['id'];
                if (!$s['alle'] && !isset($s['baustellen'][$bid])) continue;
                $ordner = rtrim(UPLOADS_DIR, '/\\') . '/' . preg_replace('/[^a-zA-Z0-9äöüÄÖÜß_\- ]/u', '_', (string)$b['name']) . '/';
                if (!is_dir($ordner)) continue;
                foreach ($lesbar as $kat) {
                    $dir = $ordner . $kat . '/';
                    if (!is_dir($dir)) continue;
                    foreach (scandir($dir) ?: [] as $f) {
                        if ($f === '.' || $f === '..' || $f[0] === '.' || !is_file($dir . $f)) continue;
                        if (++$gezaehlt > 5000) break 3;
                        if (!$passt($f . ' ' . $b['name'])) continue;
                        $dateien[] = ['baustelleId' => $bid, 'baustelleName' => (string)$b['name'], 'kategorie' => $kat, 'fileName' => $f];
                        if (count($dateien) >= 50) break 3;
                    }
                }
            }
        }
        return ['schnellnotizen' => $notizen, 'projektdateien' => $dateien];
    }

    private function holen(): void
    {
        $id = (string)$this->param('id', '');
        if (str_starts_with($id, 'basis:')) {
            foreach ($this->basisZeilen() as $b) {
                if ($b['id'] === $id) \jsonOut(['ok' => true, 'eintrag' => $this->ausgabe($b, self::schlagwoerter($b['schlagwoerter']), [], [])]);
            }
            \jsonOut(['error' => 'Eintrag nicht gefunden.'], 404);
        }
        $e = $this->eintragLaden((int)$id);
        $kunden = $this->kundenNamen();
        $baustellen = $this->namen('SELECT id, name AS n FROM baustellen');
        \jsonOut(['ok' => true, 'eintrag' => $this->ausgabe($e, self::schlagwoerter($e['schlagwoerter']), $kunden, $baustellen)]);
    }

    // ── Anlegen / Ändern / Löschen ───────────────────────────
    /** Gemeinsame Felder aus dem Body lesen und prüfen. */
    private function felder(array $alt = []): array
    {
        $b = $this->body;
        $typ = (string)($b['typ'] ?? ($alt['typ'] ?? 'notiz'));
        if (!in_array($typ, self::TYPEN, true)) \jsonOut(['error' => 'Ungültiger Typ.'], 400);
        $titel = trim(mb_substr((string)($b['titel'] ?? ($alt['titel'] ?? '')), 0, 200));
        $url = trim(mb_substr((string)($b['url'] ?? ($alt['url'] ?? '')), 0, 2000));
        if ($url !== '' && !preg_match('#^https?://#i', $url)) \jsonOut(['error' => 'Links müssen mit http:// oder https:// beginnen.'], 400);
        if ($typ === 'link' && $url === '') \jsonOut(['error' => 'Bitte einen Link angeben.'], 400);
        if ($titel === '') {
            $titel = $typ === 'link' ? (string)(parse_url($url, PHP_URL_HOST) ?: $url) : '';
        }
        $inhalt = mb_substr((string)($b['inhalt'] ?? ($alt['inhalt'] ?? '')), 0, 100000);
        if ($titel === '' && $typ === 'notiz') $titel = trim(mb_substr(strtok(trim($inhalt), "\n") ?: '', 0, 80));
        if ($titel === '') \jsonOut(['error' => 'Bitte einen Titel angeben.'], 400);
        $kundeId = array_key_exists('kundeId', $b) ? self::intOderNull($b['kundeId']) : self::intOderNull($alt['kundeId'] ?? null);
        $baustelleId = array_key_exists('baustelleId', $b) ? self::intOderNull($b['baustelleId']) : self::intOderNull($alt['baustelleId'] ?? null);
        $this->zuordnungPruefen($kundeId, $baustelleId);
        // Projekt gehört zu einem Kunden → Kunde mitführen (Filter „Kunde“ findet es so direkt)
        if ($baustelleId !== null && $kundeId === null) {
            $st = $this->db->prepare('SELECT kundeId FROM baustellen WHERE id = ?');
            $st->execute([$baustelleId]);
            $kundeId = self::intOderNull($st->fetchColumn());
        }
        return [
            'typ' => $typ, 'titel' => $titel, 'inhalt' => $inhalt, 'url' => $url,
            'kategorie' => trim(mb_substr((string)($b['kategorie'] ?? ($alt['kategorie'] ?? '')), 0, 60)),
            'schlagwoerter' => implode(',', self::schlagwoerter($b['schlagwoerter'] ?? ($alt['schlagwoerter'] ?? ''))),
            'kundeId' => $kundeId, 'baustelleId' => $baustelleId,
            'freigabe' => self::freigabeSpeichern(array_key_exists('freigabe', $b) ? $b['freigabe'] : ($alt['freigabe'] ?? '')),
        ];
    }

    private function einfuegen(array $f, array $datei = [], string $quelle = ''): int
    {
        $jetzt = $this->jetzt();
        $st = $this->db->prepare('INSERT INTO wissen_eintraege (typ, titel, inhalt, url, kategorie, schlagwoerter, kundeId, baustelleId,
            dateiName, dateiOriginal, mime, groesse, textIndex, quelle, erstelltVon, erstelltAm, geaendertAm, freigabe)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
        $st->execute([
            $f['typ'], $f['titel'], $f['inhalt'], $f['url'], $f['kategorie'], $f['schlagwoerter'], $f['kundeId'], $f['baustelleId'],
            $datei['dateiName'] ?? '', $datei['dateiOriginal'] ?? '', $datei['mime'] ?? '', (int)($datei['groesse'] ?? 0),
            $datei['textIndex'] ?? '', $quelle, $this->user(), $jetzt, $jetzt, $f['freigabe'],
        ]);
        return (int)$this->db->lastInsertId();
    }

    private function speichern(): void
    {
        $id = (int)($this->body['id'] ?? 0);
        if ($id > 0) {
            $alt = $this->eintragLaden($id);
            if (!$this->darfBearbeiten($alt)) \jsonOut(['error' => 'Nur eigene Einträge dürfen bearbeitet werden.'], 403);
            $f = $this->felder($alt);
            if ($alt['typ'] === 'datei') $f['typ'] = 'datei';
            elseif ($f['typ'] === 'datei') \jsonOut(['error' => 'Dokumente bitte über „Hochladen“ anlegen.'], 400);
            $st = $this->db->prepare('UPDATE wissen_eintraege SET typ = ?, titel = ?, inhalt = ?, url = ?, kategorie = ?, schlagwoerter = ?,
                kundeId = ?, baustelleId = ?, freigabe = ?, geaendertAm = ? WHERE id = ?');
            $st->execute([$f['typ'], $f['titel'], $f['inhalt'], $f['url'], $f['kategorie'], $f['schlagwoerter'],
                $f['kundeId'], $f['baustelleId'], $f['freigabe'], $this->jetzt(), $id]);
            $this->audit('save', "#$id " . $f['titel']);
            \jsonOut(['ok' => true, 'id' => $id]);
        }
        $f = $this->felder();
        if ($f['typ'] === 'datei') \jsonOut(['error' => 'Dokumente bitte über „Hochladen“ anlegen.'], 400);
        $id = $this->einfuegen($f);
        $this->audit('save', "#$id neu " . $f['titel']);
        \jsonOut(['ok' => true, 'id' => $id]);
    }

    private function loeschen(): void
    {
        $id = (int)($this->body['id'] ?? 0);
        $e = $this->eintragLaden($id);
        if (!$this->darfBearbeiten($e)) \jsonOut(['error' => 'Nur eigene Einträge dürfen gelöscht werden.'], 403);
        $this->db->prepare('DELETE FROM wissen_eintraege WHERE id = ?')->execute([$id]);
        if ($e['dateiName'] !== '') {
            $pfad = $this->speicherOrdner() . basename((string)$e['dateiName']);
            if (is_file($pfad) && !unlink($pfad)) error_log('[Wissen] Datei konnte nicht gelöscht werden: ' . $pfad);
        }
        $this->audit('delete', "#$id " . $e['titel']);
        \jsonOut(['ok' => true]);
    }

    private function schnellnotizUebernehmen(): void
    {
        $id = (int)($this->body['id'] ?? 0);
        $st = $this->db->prepare('SELECT * FROM schnellnotizen WHERE id = ?');
        $st->execute([$id]);
        $n = $st->fetch(\PDO::FETCH_ASSOC);
        $role = (string)($_SESSION['role'] ?? 'normal');
        if (!$n || (!in_array($role, ['admin', 'master'], true) && ($n['ersteller'] ?? '') !== $this->user())) {
            \jsonOut(['error' => 'Schnellnotiz nicht gefunden.'], 404);
        }
        $text = trim((string)$n['text']);
        $bid = self::intOderNull($n['baustelleId'] ?? null);
        if ($bid !== null) {
            $chk = $this->db->prepare('SELECT id FROM baustellen WHERE id = ?');
            $chk->execute([$bid]);
            if (!$chk->fetchColumn()) $bid = null;
        }
        $this->body = [
            'typ' => 'notiz', 'inhalt' => $text,
            'titel' => trim((string)($this->body['titel'] ?? '')) ?: mb_substr(strtok($text, "\n") ?: 'Schnellnotiz', 0, 80),
            'baustelleId' => $bid,
            'schlagwoerter' => $this->body['schlagwoerter'] ?? '',
        ];
        $f = $this->felder();
        $neu = $this->einfuegen($f, [], 'schnellnotiz');
        $this->audit('save', "#$neu aus Schnellnotiz #$id");
        \jsonOut(['ok' => true, 'id' => $neu]);
    }

    // ── Dateien ──────────────────────────────────────────────
    private function hochladen(): void
    {
        $name = basename(str_replace('\\', '/', trim((string)($this->body['dateiName'] ?? ''))));
        $data = (string)($this->body['data'] ?? '');
        if ($name === '' || $data === '') \jsonOut(['error' => 'Keine Datei übermittelt.'], 400);
        // AP-04: zentrale Prüfung (Größe vor dem Dekodieren, Endung, tatsächlicher Inhalt).
        $bin = \App\Services\UploadPruefung::base64($data, self::MAX_DATEI);
        $endung = self::lower(pathinfo($name, PATHINFO_EXTENSION));
        if ($endung === '' || in_array($endung, self::GESPERRTE_ENDUNGEN, true)) \jsonOut(['error' => 'Dieser Dateityp ist nicht erlaubt.'], 400);
        \App\Services\UploadPruefung::inhalt($bin, $name, self::MAX_DATEI);
        \App\Services\UploadPruefung::kontingentPruefen(UPLOADS_DIR, strlen($bin));

        if (!isset($this->body['titel']) || trim((string)$this->body['titel']) === '') {
            $this->body['titel'] = pathinfo($name, PATHINFO_FILENAME);
        }
        $this->body['typ'] = 'datei';
        $f = $this->felder();
        $datei = $this->dateiAblegen($bin, $name, $endung);
        $id = $this->einfuegen($f, $datei, (string)($this->body['quelle'] ?? '') === 'web' ? 'web' : '');
        $this->audit('upload', "#$id " . $name);
        \jsonOut(['ok' => true, 'id' => $id]);
    }

    /** @return array{dateiName:string,dateiOriginal:string,mime:string,groesse:int,textIndex:string} */
    private function dateiAblegen(string $bin, string $original, string $endung): array
    {
        $ordner = $this->speicherOrdner();
        if (!is_dir($ordner) && !mkdir($ordner, 0750, true) && !is_dir($ordner)) {
            \jsonOut(['error' => 'Ablageordner konnte nicht angelegt werden.'], 500);
        }
        $gespeichert = date('Ymd_His') . '_' . bin2hex(random_bytes(6)) . '.' . preg_replace('/[^a-z0-9]/', '', $endung);
        $pfad = $ordner . $gespeichert;
        if (file_put_contents($pfad, $bin) === false) \jsonOut(['error' => 'Datei konnte nicht gespeichert werden.'], 500);
        try { $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($pfad) ?: 'application/octet-stream'; }
        catch (\Throwable $e) { $mime = 'application/octet-stream'; }
        return [
            'dateiName' => $gespeichert, 'dateiOriginal' => mb_substr($original, 0, 200), 'mime' => $mime,
            'groesse' => strlen($bin), 'textIndex' => $this->textExtrahieren($pfad, $mime, $bin),
        ];
    }

    /** Volltext für die Suche (PDF/Text); Fehler sind unkritisch. */
    private function textExtrahieren(string $pfad, string $mime, string $bin): string
    {
        $text = '';
        try {
            if ($mime === 'application/pdf' && function_exists('feature_enabled') && \feature_enabled('pdfparser')) {
                $cfg = new \Smalot\PdfParser\Config();
                $cfg->setDecodeMemoryLimit(32 * 1024 * 1024);
                $cfg->setRetainImageContent(false);
                $text = (new \Smalot\PdfParser\Parser([], $cfg))->parseFile($pfad)->getText();
            } elseif (str_starts_with($mime, 'text/')) {
                $text = $bin;
            }
        } catch (\Throwable $e) {
            error_log('[Wissen] Textauszug fehlgeschlagen: ' . $e->getMessage());
            $text = '';
        }
        if (!mb_check_encoding($text, 'UTF-8')) $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $text) ?? ''), 0, self::MAX_TEXTINDEX);
    }

    private function dateiAusliefern(): void
    {
        $e = $this->eintragLaden((int)$this->param('id', 0));
        $pfad = $this->speicherOrdner() . basename((string)$e['dateiName']);
        if ($e['dateiName'] === '' || !is_file($pfad)) \jsonOut(['error' => 'Datei nicht gefunden.'], 404);
        $mime = (string)$e['mime'] ?: 'application/octet-stream';
        $name = str_replace(['"', "\r", "\n"], '', (string)$e['dateiOriginal'] ?: (string)$e['dateiName']);
        $inline = in_array($mime, self::INLINE_MIMES, true) && !$this->param('download');
        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $name . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Content-Length: ' . filesize($pfad));
        header('X-Content-Type-Options: nosniff');
        readfile($pfad);
        exit;
    }

    // ── Teilen (PDF / E-Mail) ────────────────────────────────
    /** Sichtbaren Eintrag (auch Grundlagen „basis:…“) in Ausgabeform laden. */
    private function teilEintrag(): array
    {
        $id = (string)$this->param('id', '');
        if (str_starts_with($id, 'basis:')) {
            foreach ($this->basisZeilen() as $b) {
                if ($b['id'] === $id) return $this->ausgabe($b, self::schlagwoerter($b['schlagwoerter']), [], []);
            }
            \jsonOut(['error' => 'Eintrag nicht gefunden.'], 404);
        }
        $e = $this->eintragLaden((int)$id);
        return $this->ausgabe($e, self::schlagwoerter($e['schlagwoerter']), $this->kundenNamen(), $this->namen('SELECT id, name AS n FROM baustellen'));
    }

    /** Dateiname ohne Pfad-/Steuerzeichen. */
    private static function sichererName(string $name): string
    {
        $name = trim(preg_replace('/[\\\\\/:*?"<>|\x00-\x1f]+/u', ' ', $name) ?? '');
        return mb_substr($name !== '' ? $name : 'Wissen', 0, 120);
    }

    /** HTML für das PDF einer Notiz / eines Links / eines Grundlagen-Eintrags. */
    public static function pdfHtml(array $e, string $firma = ''): string
    {
        $h = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $meta = array_filter([
            $e['typ'] === 'basis' ? 'Grundlagen · ' . ($e['bereichTitel'] ?? '') : '',
            $e['kundeName'] !== '' ? 'Kunde: ' . $e['kundeName'] : '',
            $e['baustelleName'] !== '' ? 'Projekt: ' . $e['baustelleName'] : '',
            $e['kategorie'] !== '' ? 'Kategorie: ' . $e['kategorie'] : '',
            $e['schlagwoerter'] ? 'Schlagwörter: ' . implode(', ', $e['schlagwoerter']) : '',
        ]);
        $stand = substr((string)($e['geaendertAm'] ?: $e['erstelltAm']), 0, 10);
        $fuss = array_filter([$firma, $e['erstelltVon'] !== '' ? 'Erstellt von ' . $e['erstelltVon'] : '', $stand !== '' ? 'Stand ' . $stand : '']);
        return '<!DOCTYPE html><html><head><meta charset="utf-8"><style>'
            . '@page{margin:18mm 16mm}body{font-family:"DejaVu Sans",sans-serif;font-size:10.5pt;color:#222}'
            . 'h1{font-size:16pt;margin:0 0 6px}.meta{color:#666;font-size:9pt;margin-bottom:12px}'
            . '.inhalt{white-space:pre-wrap;line-height:1.45}.url{margin:8px 0;word-wrap:break-word}'
            . '.fuss{margin-top:18px;border-top:1px solid #ccc;padding-top:6px;color:#888;font-size:8pt}'
            . '</style></head><body>'
            . '<h1>' . $h((string)$e['titel']) . '</h1>'
            . ($meta ? '<div class="meta">' . implode('<br>', array_map($h, $meta)) . '</div>' : '')
            . ($e['url'] !== '' ? '<div class="url">Link: <a href="' . $h((string)$e['url']) . '">' . $h((string)$e['url']) . '</a></div>' : '')
            . ($e['inhalt'] !== '' ? '<div class="inhalt">' . $h((string)$e['inhalt']) . '</div>' : '')
            . ($e['typ'] === 'basis' ? '<p class="meta">Mitgeliefertes Grundlagenwissen – Angaben ohne Gewähr.</p>' : '')
            . ($fuss ? '<div class="fuss">' . $h(implode(' · ', $fuss)) . '</div>' : '')
            . '</body></html>';
    }

    /** @return array{0:string,1:string,2:string} [Bytes, Dateiname, MIME] des zu teilenden Inhalts */
    private function teilInhalt(array $e): array
    {
        if ($e['typ'] === 'datei') {
            $roh = $this->eintragLaden((int)$e['id']);
            $pfad = $this->speicherOrdner() . basename((string)$roh['dateiName']);
            if ($roh['dateiName'] === '' || !is_file($pfad)) \jsonOut(['error' => 'Datei nicht gefunden.'], 404);
            $name = self::sichererName((string)$roh['dateiOriginal'] ?: (string)$roh['dateiName']);
            return [(string)file_get_contents($pfad), $name, (string)$roh['mime'] ?: 'application/octet-stream'];
        }
        $firma = (string)(Auth::loadSettings($this->db)['firma_name'] ?? '');
        try {
            $pdf = (new BelegPdfService())->generatePdf(self::pdfHtml($e, $firma));
        } catch (\Throwable $ex) {
            error_log('[Wissen] PDF-Fehler: ' . $ex->getMessage());
            \jsonOut(['error' => 'PDF konnte nicht erzeugt werden.'], 500);
        }
        return [$pdf, self::sichererName((string)$e['titel']) . '.pdf', 'application/pdf'];
    }

    private function pdfAusliefern(): void
    {
        $e = $this->teilEintrag();
        if ($e['typ'] === 'datei') \jsonOut(['error' => 'Dokumente bitte direkt herunterladen.'], 400);
        [$pdf, $name] = $this->teilInhalt($e);
        $inline = !$this->param('download');
        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . str_replace(['"', "\r", "\n"], '', $name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('Content-Length: ' . strlen($pdf));
        header('X-Content-Type-Options: nosniff');
        echo $pdf;
        exit;
    }

    /** @param array<string,string> $cfg */
    private static function mailAktiv(array $cfg): bool
    {
        return trim($cfg['smtp_host'] ?? '') !== '' && trim($cfg['smtp_from_email'] ?? '') !== '';
    }

    /** Eintrag per E-Mail versenden: Dokument bzw. PDF als Anhang, Links im Text. */
    private function teilenMail(): void
    {
        $an = trim((string)($this->body['an'] ?? ''));
        if ($an === '' || !filter_var($an, FILTER_VALIDATE_EMAIL)) \jsonOut(['error' => 'Bitte eine gültige E-Mail-Adresse angeben.'], 400);
        $cfg = SmtpKonfig::laden($this->db);
        if (!self::mailAktiv($cfg)) \jsonOut(['error' => 'E-Mail-Versand ist nicht eingerichtet (Einstellungen → E-Mail/SMTP).'], 400);
        $e = $this->teilEintrag();
        $h = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $betreff = trim(mb_substr(str_replace(["\r", "\n"], ' ', (string)($this->body['betreff'] ?? '')), 0, 200)) ?: (string)$e['titel'];
        $nachricht = trim(mb_substr((string)($this->body['nachricht'] ?? ''), 0, 5000));
        $anhang = $e['typ'] === 'link' ? [null, null, 'application/pdf'] : $this->teilInhalt($e);
        $html = ($nachricht !== '' ? '<p>' . nl2br($h($nachricht)) . '</p>' : '')
            . ($e['typ'] === 'link' ? '<p><strong>' . $h((string)$e['titel']) . '</strong><br><a href="' . $h((string)$e['url']) . '">' . $h((string)$e['url']) . '</a></p>'
                : '<p>Im Anhang: <strong>' . $h((string)$anhang[1]) . '</strong></p>')
            . '<p style="color:#888">' . $h($cfg['smtp_from_name'] ?: $cfg['smtp_from_email']) . '</p>';
        try {
            MailService::send($cfg, $an, '', $betreff, $html, $anhang[0], $anhang[1], $anhang[2]);
        } catch (MailConfigException $ex) {
            \jsonOut(['error' => $ex->getMessage()], 400);
        } catch (\RuntimeException $ex) {
            error_log('[Wissen] Mailversand fehlgeschlagen: ' . $ex->getMessage());
            \jsonOut(['error' => 'E-Mail konnte nicht gesendet werden. Bitte SMTP-Einstellungen prüfen.'], 502);
        }
        $this->audit('teilen_mail', 'Eintrag ' . $e['id'] . ' („' . $e['titel'] . '“) per E-Mail an ' . $an);
        \jsonOut(['ok' => true]);
    }

    // ── KI (Gemini) ──────────────────────────────────────────
    /** @return array{0:string,1:string} [apiKey, model] */
    private function gemini(): array
    {
        $s = Auth::loadSettings($this->db);
        $key = trim((string)($s['gemini_api_key'] ?? ''));
        if ($key === '') \jsonOut(['error' => 'Kein Gemini API-Key konfiguriert. Bitte unter Einstellungen → KI hinterlegen.'], 400);
        return [$key, trim((string)($s['gemini_model'] ?? '')) ?: 'gemini-2.5-flash-lite'];
    }

    /** Schickt die Anfrage und liefert [Antworttext, Rohantwort]. */
    private function geminiAnfrage(array $payload, string $zweck): array
    {
        [$key, $model] = $this->gemini();
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($key);
        $roh = $this->callGemini($url, (string)json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $key, $zweck);
        if ($roh === false) \jsonOut(['error' => 'Gemini API nicht erreichbar. Bitte Internetverbindung prüfen.'], 502);
        $resp = json_decode($roh, true);
        if (!is_array($resp)) \jsonOut(['error' => 'Ungültige Antwort der KI-API.'], 502);
        if (isset($resp['error'])) {
            error_log('[Wissen] Gemini-Fehler: ' . strip_tags((string)($resp['error']['message'] ?? '')));
            \jsonOut(['error' => 'Die KI-Anfrage ist fehlgeschlagen. Bitte später erneut versuchen.'], 502);
        }
        $text = '';
        foreach ($resp['candidates'][0]['content']['parts'] ?? [] as $part) {
            if (isset($part['text']) && !($part['thought'] ?? false)) $text .= $part['text'];
        }
        return [$text, $resp];
    }

    /** JSON-Objekt aus einer KI-Antwort lesen (auch in ```json-Blöcken). */
    private static function jsonAusText(string $text): array
    {
        $t = trim($text);
        $t = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $t) ?? $t;
        $j = json_decode($t, true);
        if (!is_array($j)) {
            $a = strpos($t, '{');
            $b = strrpos($t, '}');
            if ($a !== false && $b !== false && $b > $a) $j = json_decode(substr($t, $a, $b - $a + 1), true);
        }
        return is_array($j) ? $j : [];
    }

    /** @return list<string> */
    private function vorhandeneSchlagwoerter(): array
    {
        $alle = [];
        foreach ($this->db->query('SELECT * FROM wissen_eintraege ORDER BY id DESC')->fetchAll(\PDO::FETCH_ASSOC) as $e) {
            if (!$this->darfSehen($e)) continue;
            foreach (self::schlagwoerter($e['schlagwoerter'] ?? '') as $w) $alle[$w] = true;
            if (count($alle) >= 300) break;
        }
        return array_keys($alle);
    }

    private function kiSuche(): void
    {
        $q = trim(mb_substr((string)($this->body['q'] ?? ''), 0, 300));
        if ($q === '') \jsonOut(['error' => 'Bitte einen Suchbegriff eingeben.'], 400);
        $tags = $this->vorhandeneSchlagwoerter();
        $prompt = "Du hilfst bei der Suche in der Wissenssammlung eines Handwerksbetriebs (Elektrotechnik/Bau) in Deutschland.\n"
            . "Suchanfrage: \"$q\"\n"
            . ($tags ? 'Vorhandene Schlagwörter: ' . implode(', ', array_slice($tags, 0, 300)) . "\n" : '')
            . "Liefere bis zu 12 kurze deutsche Suchbegriffe (Synonyme, Fachbegriffe, Abkürzungen, Oberbegriffe, passende vorhandene Schlagwörter), "
            . "kleingeschrieben. Antworte nur mit JSON: {\"begriffe\": [\"…\"]}";
        [$text] = $this->geminiAnfrage([
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['response_mime_type' => 'application/json', 'temperature' => 0.2, 'maxOutputTokens' => 1024],
        ], 'suche');
        $begriffe = self::schlagwoerter((array)(self::jsonAusText($text)['begriffe'] ?? []));
        foreach (preg_split('/\s+/u', self::lower($q)) ?: [] as $w) {
            if ($w !== '' && !in_array($w, $begriffe, true)) array_unshift($begriffe, $w);
        }
        $begriffe = array_slice($begriffe, 0, 16);
        $f = $this->body;
        $ergebnis = $this->suchen('', $begriffe, (string)($f['typ'] ?? ''), self::intOderNull($f['kundeId'] ?? null),
            self::intOderNull($f['baustelleId'] ?? null), self::lower(trim((string)($f['tag'] ?? ''))), trim((string)($f['kategorie'] ?? '')));
        \jsonOut(['ok' => true, 'begriffe' => $begriffe] + $ergebnis);
    }

    private function kiSchlagwoerter(): void
    {
        $titel = trim(mb_substr((string)($this->body['titel'] ?? ''), 0, 200));
        $inhalt = trim(mb_substr((string)($this->body['inhalt'] ?? ''), 0, 3000));
        $id = (int)($this->body['id'] ?? 0);
        if ($id > 0) {
            $e = $this->eintragLaden($id);
            if ($inhalt === '') $inhalt = mb_substr((string)$e['textIndex'], 0, 3000);
            if ($titel === '') $titel = (string)$e['titel'];
        }
        if ($titel === '' && $inhalt === '') \jsonOut(['error' => 'Bitte zuerst Titel oder Inhalt eingeben.'], 400);
        $tags = $this->vorhandeneSchlagwoerter();
        $prompt = "Schlage für einen Eintrag in der Wissenssammlung eines Handwerksbetriebs (Elektrotechnik/Bau) 3 bis 8 deutsche Schlagwörter vor, "
            . "kleingeschrieben, kurz (1–3 Wörter). Verwende vorhandene Schlagwörter, wenn sie passen.\n"
            . ($tags ? 'Vorhandene Schlagwörter: ' . implode(', ', array_slice($tags, 0, 300)) . "\n" : '')
            . "Titel: $titel\nInhalt: $inhalt\n"
            . "Antworte nur mit JSON: {\"schlagwoerter\": [\"…\"], \"kategorie\": \"kurze Kategorie\"}";
        [$text] = $this->geminiAnfrage([
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['response_mime_type' => 'application/json', 'temperature' => 0.2, 'maxOutputTokens' => 1024],
        ], 'schlagwoerter');
        $j = self::jsonAusText($text);
        \jsonOut([
            'ok' => true,
            'schlagwoerter' => array_slice(self::schlagwoerter((array)($j['schlagwoerter'] ?? [])), 0, 8),
            'kategorie' => trim(mb_substr((string)($j['kategorie'] ?? ''), 0, 60)),
        ]);
    }

    private function webSuche(): void
    {
        $q = trim(mb_substr((string)($this->body['q'] ?? ''), 0, 300));
        if ($q === '') \jsonOut(['error' => 'Bitte einen Suchbegriff eingeben.'], 400);
        $prompt = "Suche im Internet nach: \"$q\".\n"
            . "Kontext: Handwerksbetrieb (Elektrotechnik/Bau) in Deutschland. Finde bis zu 8 hilfreiche, seriöse Quellen – bevorzugt direkte Dokumente "
            . "(PDF-Datenblätter, Montage-/Bedienungsanleitungen, Herstellerinfos, Normen-Übersichten).\n"
            . "Antworte nur mit JSON: {\"zusammenfassung\": \"kurze Antwort (max. 5 Sätze)\", "
            . "\"treffer\": [{\"titel\": \"…\", \"url\": \"https://…\", \"beschreibung\": \"1 Satz\", \"typ\": \"pdf|webseite|bild|video\"}]}";
        [$text, $resp] = $this->geminiAnfrage([
            'contents' => [['parts' => [['text' => $prompt]]]],
            'tools' => [['google_search' => new \stdClass()]],
            'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 4096],
        ], 'web');
        $j = self::jsonAusText($text);
        $treffer = [];
        $gesehen = [];
        $add = function (string $titel, string $url, string $beschreibung, string $typ) use (&$treffer, &$gesehen): void {
            $url = trim($url);
            if (!preg_match('#^https?://#i', $url) || isset($gesehen[$url]) || count($treffer) >= 10) return;
            $gesehen[$url] = true;
            if (!in_array($typ, ['pdf', 'webseite', 'bild', 'video'], true)) {
                $typ = preg_match('/\.pdf(\?|$)/i', $url) ? 'pdf' : 'webseite';
            }
            $treffer[] = [
                'titel' => mb_substr(trim($titel) ?: (string)(parse_url($url, PHP_URL_HOST) ?: $url), 0, 200),
                'url' => mb_substr($url, 0, 2000), 'beschreibung' => mb_substr(trim($beschreibung), 0, 500), 'typ' => $typ,
            ];
        };
        foreach ((array)($j['treffer'] ?? []) as $t) {
            if (is_array($t)) $add((string)($t['titel'] ?? ''), (string)($t['url'] ?? ''), (string)($t['beschreibung'] ?? ''), (string)($t['typ'] ?? ''));
        }
        // Belegte Quellen der Google-Suche ergänzen (die KI-Liste kann unvollständig sein)
        foreach ($resp['candidates'][0]['groundingMetadata']['groundingChunks'] ?? [] as $c) {
            if (isset($c['web']['uri'])) $add((string)($c['web']['title'] ?? ''), (string)$c['web']['uri'], '', '');
        }
        $zusammenfassung = trim((string)($j['zusammenfassung'] ?? ''));
        if ($zusammenfassung === '' && !$j) $zusammenfassung = trim(mb_substr($text, 0, 2000));
        \jsonOut(['ok' => true, 'zusammenfassung' => mb_substr($zusammenfassung, 0, 3000), 'treffer' => $treffer]);
    }

    private function webUebernehmen(): void
    {
        $url = trim((string)($this->body['url'] ?? ''));
        $modus = (string)($this->body['modus'] ?? 'link');
        if (!preg_match('#^https?://#i', $url)) \jsonOut(['error' => 'Ungültiger Link.'], 400);
        if ($modus !== 'dokument') {
            $this->body['typ'] = 'link';
            $f = $this->felder();
            $id = $this->einfuegen($f, [], 'web');
            $this->audit('save', "#$id Web-Link");
            \jsonOut(['ok' => true, 'id' => $id, 'typ' => 'link']);
        }

        $this->body['typ'] = 'datei';
        $f = $this->felder();
        $f['typ'] = 'datei';
        [$bin, $mime, $endUrl] = $this->herunterladen($url);
        $endung = self::WEB_MIMES[$mime] ?? null;
        if ($endung === null) {
            // Webseite o. ä. → als Link ablegen statt HTML zu speichern
            $f['typ'] = 'link';
            $id = $this->einfuegen($f, [], 'web');
            $this->audit('save', "#$id Web-Link (kein Dokument)");
            \jsonOut(['ok' => true, 'id' => $id, 'typ' => 'link', 'hinweis' => 'Die Adresse liefert kein Dokument – als Link gespeichert.']);
        }
        $pfadName = basename((string)(parse_url($endUrl, PHP_URL_PATH) ?: ''));
        $original = preg_replace('/[^\p{L}\p{N}._\- ]/u', '_', rawurldecode($pfadName)) ?: 'dokument';
        if (self::lower(pathinfo($original, PATHINFO_EXTENSION)) !== $endung) $original .= '.' . $endung;
        $datei = $this->dateiAblegen($bin, $original, $endung);
        $id = $this->einfuegen($f, $datei, 'web');
        $this->audit('upload', "#$id Web-Dokument");
        \jsonOut(['ok' => true, 'id' => $id, 'typ' => 'datei']);
    }

    /**
     * Prüft eine URL gegen SSRF: nur http(s), Standard-Ports, öffentliche Ziel-IPs.
     * @return array{host:string, port:int, ip:string}
     */
    private function urlPruefen(string $url): array
    {
        $p = parse_url($url);
        $scheme = self::lower((string)($p['scheme'] ?? ''));
        $host = (string)($p['host'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true) || $host === '' || isset($p['user']) || isset($p['pass'])) {
            \jsonOut(['error' => 'Nur öffentliche http(s)-Adressen sind erlaubt.'], 400);
        }
        $port = (int)($p['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (!in_array($port, [80, 443], true)) \jsonOut(['error' => 'Nur Standard-Ports (80/443) sind erlaubt.'], 400);
        $host = trim($host, '[]');
        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : [];
        if (!$ips) {
            $records = dns_get_record($host, DNS_A | DNS_AAAA);
            foreach ($records ?: [] as $r) {
                if (isset($r['ip'])) $ips[] = (string)$r['ip'];
                if (isset($r['ipv6'])) $ips[] = (string)$r['ipv6'];
            }
        }
        if (!$ips) \jsonOut(['error' => 'Adresse nicht auflösbar.'], 400);
        foreach ($ips as $ip) {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                \jsonOut(['error' => 'Nur öffentliche http(s)-Adressen sind erlaubt.'], 400);
            }
        }
        return ['host' => $host, 'port' => $port, 'ip' => $ips[0]];
    }

    /** @return array{0:string,1:string,2:string} [Inhalt, MIME, End-URL] */
    private function herunterladen(string $url): array
    {
        if (!function_exists('curl_init')) \jsonOut(['error' => 'Download nicht möglich (cURL fehlt).'], 500);
        for ($i = 0; $i < 4; $i++) {
            $ziel = $this->urlPruefen($url);
            $daten = '';
            $zuGross = false;
            $ip = str_contains($ziel['ip'], ':') ? '[' . $ziel['ip'] . ']' : $ziel['ip'];
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RESOLVE        => [$ziel['host'] . ':' . $ziel['port'] . ':' . $ip], // gegen DNS-Rebinding fixieren
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_TIMEOUT        => 40,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_USERAGENT      => 'Baukalkulation-Wissenssammlung/1.0',
                CURLOPT_WRITEFUNCTION  => function ($ch, string $chunk) use (&$daten, &$zuGross): int {
                    if (strlen($daten) + strlen($chunk) > self::MAX_DATEI) { $zuGross = true; return 0; }
                    $daten .= $chunk;
                    return strlen($chunk);
                },
            ]);
            $ok = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $typ = (string)curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
            $weiter = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
            curl_close($ch);
            if ($zuGross) \jsonOut(['error' => 'Dokument zu groß (max. 20 MB).'], 400);
            if ($ok === false && $status === 0) \jsonOut(['error' => 'Dokument konnte nicht geladen werden.'], 502);
            if ($status >= 300 && $status < 400 && $weiter !== '') { $url = $weiter; continue; }
            if ($status !== 200) \jsonOut(['error' => 'Dokument konnte nicht geladen werden (HTTP ' . $status . ').'], 502);
            $mime = self::lower(trim(explode(';', $typ)[0]));
            if ($mime === '' || $mime === 'application/octet-stream') {
                $mime = (string)((new \finfo(FILEINFO_MIME_TYPE))->buffer($daten) ?: 'application/octet-stream');
            }
            return [$daten, $mime, $url];
        }
        \jsonOut(['error' => 'Zu viele Weiterleitungen.'], 502);
    }

    /** HTTP-Call an Gemini (curl mit file_get_contents-Fallback). */
    private function callGemini(string $url, string $payload, #[\SensitiveParameter] string $apiKey, string $zweck): string|false
    {
        // Tests: aufgezeichnete Antwort statt Google (E-037) – <dir>/<key>/POST_wissen_<zweck>.json
        $fake = getenv('BK_GEMINI_FAKE_DIR');
        if (is_string($fake) && $fake !== '') {
            $ordner = preg_replace('/[^A-Za-z0-9-]/', '', $apiKey) ?? '';
            $datei = rtrim($fake, '/\\') . '/' . $ordner . '/POST_wissen_' . $zweck . '.json';
            if ($ordner === '' || !is_file($datei)) return false;
            return (string)file_get_contents($datei);
        }
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_POSTFIELDS     => $payload,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 90,
                CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            ]);
            $body = curl_exec($ch);
            curl_close($ch);
            return ($body !== false) ? (string)$body : false;
        }
        $ctx = stream_context_create(['http' => [
            'method' => 'POST', 'header' => "Content-Type: application/json\r\n", 'content' => $payload,
            'timeout' => 90, 'ignore_errors' => true,
        ]]);
        $r = file_get_contents($url, false, $ctx);
        return ($r !== false) ? (string)$r : false;
    }
}
