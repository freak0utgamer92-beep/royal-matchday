<?php

return static function (DbConnection $db): void {
    $db->executeQuery("CREATE TABLE IF NOT EXISTS stadium_sponsor_offer_outcome (
        offer_id INT UNSIGNED PRIMARY KEY,
        team_id INT UNSIGNED NOT NULL,
        status ENUM('accepted','declined') NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
