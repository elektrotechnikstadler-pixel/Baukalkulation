<?php

declare(strict_types=1);

namespace App\Handlers;

use App\Services\Metriken\MetrikExport;
use App\Services\Metriken\MetrikZugriff;

/** AP-16: geschützter Prometheus-Export (`?action=metrics`, Bearer-Token aus BK_METRICS_TOKEN). */
final class MetrikActions
{
    public function __construct(private \PDO $db) {}

    public function export(): void
    {
        if (!MetrikZugriff::aktiv()) {
            jsonOut(['error' => 'Unbekannte Aktion: metrics'], 404);
        }
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            header('Allow: GET');
            jsonOut(['error' => 'Nur GET erlaubt.'], 405);
        }
        if (!MetrikZugriff::erlaubt($_SERVER)) {
            header('WWW-Authenticate: Bearer realm="metrics"');
            jsonOut(['error' => 'Nicht autorisiert.'], 401);
        }
        $export = new MetrikExport($this->db, DATA_DIR, BACKUP_DIR, defined('APP_VERSION') ? (string)APP_VERSION : '', time());
        $text = $export->text();
        header('Content-Type: text/plain; version=0.0.4; charset=utf-8');
        header('Cache-Control: no-store');
        echo $text;
        exit;
    }
}
