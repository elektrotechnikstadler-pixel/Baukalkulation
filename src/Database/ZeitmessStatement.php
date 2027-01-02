<?php
namespace App\Database;

/** AP-16: misst die Laufzeit jeder Abfrage für den Zähler „langsame Abfragen“ (nur mit aktivem Metrik-Export). */
class ZeitmessStatement extends \PDOStatement
{
    protected function __construct() {}

    public function execute(?array $params = null): bool
    {
        $start = microtime(true);
        try {
            return parent::execute($params);
        } finally {
            \App\Services\Metriken\MetrikErfassung::abfrage($start);
        }
    }
}
