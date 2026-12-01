<?php

use Phinx\Migration\AbstractMigration;

/**
 * Lexware Office (v3.0.35): bezahlte Belege mindern den offenen Betrag jetzt netto. Ältere Schlussrechnungen tragen in
 * `netto` noch den Gesamtbetrag statt des nach Abzug der Abschläge geforderten Betrags. Das Zahlungsdatum wird geleert,
 * damit der automatische Abgleich sie einmal neu abfragt (offenSql) und `netto` sowie `bezahltAm` neu setzt.
 */
final class LexofficeSchlussrechnungNettoNeuAbgleichen extends AbstractMigration
{
    public function up(): void
    {
        $this->execute("UPDATE lexoffice_belege SET bezahltAm = '' WHERE schlussrechnung = 1 AND status IN ('paid', 'paidoff')");
    }

    public function down(): void
    {
        // Datenkorrektur – nichts zurückzunehmen.
    }
}
