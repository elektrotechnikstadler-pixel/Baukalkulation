<?php

use Phinx\Migration\AbstractMigration;

/**
 * AP-01: Das Kontolimit beim Login zählt Fehlversuche je Benutzername (LoginSchutz) – Index dafür.
 */
final class AddUsernameIndexToLoginAttempts extends AbstractMigration
{
    public function up(): void
    {
        $this->table('login_attempts')
            ->addIndex(['username', 'ts'], ['name' => 'idx_login_attempts_username_ts'])
            ->update();
    }

    public function down(): void
    {
        $this->table('login_attempts')
            ->removeIndexByName('idx_login_attempts_username_ts')
            ->update();
    }
}
