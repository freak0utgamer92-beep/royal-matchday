<?php

return static function (DbConnection $db): void {
    $db->connection->query("CREATE TABLE IF NOT EXISTS fanshop_club_media (
        club_id INT NOT NULL,
        product_id INT NOT NULL,
        mime VARCHAR(16) NOT NULL,
        revision CHAR(24) NOT NULL,
        image MEDIUMBLOB NOT NULL,
        PRIMARY KEY (club_id, product_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};

