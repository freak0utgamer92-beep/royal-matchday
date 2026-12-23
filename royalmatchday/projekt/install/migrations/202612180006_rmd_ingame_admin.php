<?php
return static function (DbConnection $db): void {
    $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_ingame_admin (
        user_id INT NOT NULL PRIMARY KEY,
        admin_id SMALLINT NULL,
        enabled TINYINT(1) NOT NULL DEFAULT 1,
        UNIQUE KEY linked_admin (admin_id),
        CONSTRAINT rmd_ingame_admin_user FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE CASCADE,
        CONSTRAINT rmd_ingame_admin_account FOREIGN KEY (admin_id) REFERENCES admin(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
    $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_ingame_admin_link (
        admin_id SMALLINT NOT NULL PRIMARY KEY,
        user_id INT NOT NULL,
        token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
        expires_at INT UNSIGNED NOT NULL,
        CONSTRAINT rmd_ingame_link_admin FOREIGN KEY (admin_id) REFERENCES admin(id) ON DELETE CASCADE,
        CONSTRAINT rmd_ingame_link_user FOREIGN KEY (user_id) REFERENCES user(id) ON DELETE CASCADE
    ) ENGINE=InnoDB");
};
