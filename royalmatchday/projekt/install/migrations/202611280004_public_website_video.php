<?php

return static function (DbConnection $db): void {
    $db->executeQuery("CREATE TABLE IF NOT EXISTS public_site_video (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        title VARCHAR(150) NOT NULL,
        mime VARCHAR(32) NOT NULL,
        bytes LONGBLOB NOT NULL,
        created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
