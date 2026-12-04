<?php
// ============================================================
// WissenDatabase – Schema der Wissenssammlung (v3.0.42)
// ============================================================

namespace App\Modules\Wissen;

final class WissenDatabase
{
    public static function init(\PDO $db): void
    {
        $db->exec("
            CREATE TABLE IF NOT EXISTS wissen_eintraege (
                id            INTEGER PRIMARY KEY AUTOINCREMENT,
                typ           TEXT    NOT NULL DEFAULT 'notiz',
                titel         TEXT    NOT NULL DEFAULT '',
                inhalt        TEXT    NOT NULL DEFAULT '',
                url           TEXT    NOT NULL DEFAULT '',
                kategorie     TEXT    NOT NULL DEFAULT '',
                schlagwoerter TEXT    NOT NULL DEFAULT '',
                kundeId       INTEGER DEFAULT NULL,
                baustelleId   INTEGER DEFAULT NULL,
                dateiName     TEXT    NOT NULL DEFAULT '',
                dateiOriginal TEXT    NOT NULL DEFAULT '',
                mime          TEXT    NOT NULL DEFAULT '',
                groesse       INTEGER NOT NULL DEFAULT 0,
                textIndex     TEXT    NOT NULL DEFAULT '',
                quelle        TEXT    NOT NULL DEFAULT '',
                erstelltVon   TEXT    NOT NULL DEFAULT '',
                erstelltAm    TEXT    NOT NULL DEFAULT '',
                geaendertAm   TEXT    NOT NULL DEFAULT ''
            )
        ");
        $db->exec('CREATE INDEX IF NOT EXISTS idx_wissen_kunde ON wissen_eintraege(kundeId)');
        $db->exec('CREATE INDEX IF NOT EXISTS idx_wissen_baustelle ON wissen_eintraege(baustelleId)');
        // Freigabe (JSON): leer = alle; sonst {modus: privat|auswahl, rollen, gruppen, benutzer, rechte}
        try {
            $db->exec("ALTER TABLE wissen_eintraege ADD COLUMN freigabe TEXT NOT NULL DEFAULT ''");
        } catch (\Exception $e) { /* Spalte existiert bereits */ }
    }
}
