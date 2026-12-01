<?php

use Phinx\Migration\AbstractMigration;

/**
 * Lexware Office: Rechnungsart eines aus der Baukalkulation übertragenen Rechnungsentwurfs
 * ('teil' | 'schluss'; leer = Angebot oder in Lexware erzeugter Beleg). Wird nur lokal gesetzt,
 * der Abgleich überschreibt sie nicht.
 */
final class AddRechnungsartToLexofficeBelege extends AbstractMigration
{
    public function up(): void
    {
        $this->table('lexoffice_belege')
            ->addColumn('rechnungsart', 'string', ['default' => '', 'null' => false])
            ->update();
    }

    public function down(): void
    {
        throw new \RuntimeException('Nicht umkehrbar.');
    }
}
