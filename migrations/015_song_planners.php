<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $exists = (int) $db->query("SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'org_members' AND CONSTRAINT_NAME = 'org_members_level_chk'")->fetchColumn();
    if ($exists) {
        $drop = str_contains((string) $db->query('SELECT VERSION()')->fetchColumn(), 'MariaDB') ? 'DROP CONSTRAINT' : 'DROP CHECK';
        $db->exec("ALTER TABLE org_members $drop org_members_level_chk");
    }
    $db->exec("ALTER TABLE org_members ADD CONSTRAINT org_members_level_chk CHECK (level IN ('viewer', 'member', 'song_plan', 'scheduler', 'admin', 'owner'))");
};
