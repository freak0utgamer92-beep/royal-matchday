<?php

return static function (DbConnection $db): void {
    RmdSpotlightService::query($db,"CREATE TABLE IF NOT EXISTS rmd_attribute_generation_item (
        batch_id INT UNSIGNED NOT NULL, scope VARCHAR(11) NOT NULL, player_id INT UNSIGNED NOT NULL,
        status VARCHAR(16) NOT NULL, proposal JSON NOT NULL, profile_hash CHAR(64) NULL,
        PRIMARY KEY (batch_id,scope,player_id), INDEX work (batch_id,status,scope,player_id), INDEX profiles (batch_id,profile_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
