<?php

declare(strict_types=1);

namespace App\Handlers;

use App\Auth;
use App\Services\AuditService;
use App\Services\Hintergrund\Arbeiter;
use App\Services\Hintergrund\Warteschlange;

/**
 * AP-06: Status, Liste, Neustart und Abbruch von Hintergrundaufträgen. Nutzer sehen nur eigene Aufträge
 * (fremde → 404, keine Existenzauskunft), Admins alle. Eingabedaten (payload) verlassen den Server nie.
 */
final class HintergrundActions
{
    private const ANSTOSS_NACH_SEK = 10;

    public function __construct(private \PDO $db, private array $body) {}

    /** hintergrund_status (GET id) */
    public function status(): void
    {
        Auth::requireAuth();
        $schlange = Warteschlange::standard($this->db);
        $row = $this->eigenerAuftrag($schlange, (string)($_GET['id'] ?? ''));
        // Polling darf parallele Requests desselben Nutzers nicht über die Session-Sperre ausbremsen.
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        // Liegt ein fälliger Auftrag zu lange (Anstoß verloren, kein Cron), Arbeiter erneut anstoßen – gedrosselt.
        if ($row['status'] === 'wartend' && (string)$row['naechsterVersuchAm'] <= Warteschlange::jetzt()
            && strtotime((string)$row['aktualisiertAm']) < time() - self::ANSTOSS_NACH_SEK) {
            $this->db->prepare('UPDATE hintergrund_auftraege SET aktualisiertAm = ? WHERE id = ? AND status = ?')
                ->execute([Warteschlange::jetzt(), $row['id'], 'wartend']);
            Arbeiter::anstossen();
        }
        jsonOut(['ok' => true, 'auftrag' => Warteschlange::oeffentlich($row)]);
    }

    /** hintergrund_liste (GET, Admin) – letzte 100 Aufträge ohne Ergebnis. */
    public function liste(): void
    {
        Auth::requireRole('admin');
        $stmt = $this->db->query('SELECT * FROM hintergrund_auftraege ORDER BY erstelltAm DESC, id DESC LIMIT 100');
        $rows = $stmt !== false ? $stmt->fetchAll(\PDO::FETCH_ASSOC) : [];
        jsonOut([
            'ok'       => true,
            'auftraege' => array_map(static fn (array $r): array => Warteschlange::oeffentlich($r, false), $rows),
            'parallel' => Arbeiter::parallel(),
        ]);
    }

    /** hintergrund_neustart (POST id) – fehlgeschlagene/abgebrochene Aufträge erneut einreihen. */
    public function neustart(): void
    {
        Auth::requireAuth();
        Auth::requirePost();
        $schlange = Warteschlange::standard($this->db);
        $row = $this->eigenerAuftrag($schlange, (string)($this->body['id'] ?? ''));
        if (!$schlange->neustart((string)$row['id'])) {
            jsonOut(['error' => 'Nur fehlgeschlagene oder abgebrochene Aufträge mit noch vorhandenen Eingabedaten können neu gestartet werden.'], 409);
        }
        AuditService::log('hintergrund_neustart', 'Auftrag=' . $row['id'] . ' Typ=' . $row['typ']);
        Arbeiter::anstossen();
        jsonOut(['ok' => true, 'auftragId' => (string)$row['id']]);
    }

    /** hintergrund_abbrechen (POST id) */
    public function abbrechen(): void
    {
        Auth::requireAuth();
        Auth::requirePost();
        $schlange = Warteschlange::standard($this->db);
        $row = $this->eigenerAuftrag($schlange, (string)($this->body['id'] ?? ''));
        if (!$schlange->abbrechen((string)$row['id'])) {
            jsonOut(['error' => 'Der Auftrag ist bereits abgeschlossen.'], 409);
        }
        AuditService::log('hintergrund_abbrechen', 'Auftrag=' . $row['id'] . ' Typ=' . $row['typ']);
        jsonOut(['ok' => true]);
    }

    /** @return array<string,mixed> */
    private function eigenerAuftrag(Warteschlange $schlange, string $id): array
    {
        $row = $schlange->laden($id);
        $istAdmin = ($_SESSION['role'] ?? '') === 'admin';
        if ($row === null || (!$istAdmin && (string)$row['angefordertVon'] !== (string)($_SESSION['username'] ?? ''))) {
            jsonOut(['error' => 'Auftrag nicht gefunden.'], 404);
        }
        return $row;
    }
}
