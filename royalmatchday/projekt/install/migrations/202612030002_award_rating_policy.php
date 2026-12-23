<?php

return static function (DbConnection $db): void {
    $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_award_cycle_policy (
        cycle_id INT UNSIGNED PRIMARY KEY,
        policy JSON NOT NULL,
        frozen_at BIGINT UNSIGNED NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_award_ranked_setup (
        ballot_id INT UNSIGNED PRIMARY KEY,
        candidates JSON NOT NULL,
        jury_minimum TINYINT UNSIGNED NOT NULL,
        published_at BIGINT UNSIGNED NOT NULL DEFAULT 0,
        FOREIGN KEY (ballot_id) REFERENCES rmd_award_ballot(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $db->connection->query("CREATE TABLE IF NOT EXISTS rmd_award_ranked_vote (
        ballot_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        ranks JSON NOT NULL,
        PRIMARY KEY (ballot_id,user_id),
        FOREIGN KEY (ballot_id,user_id) REFERENCES rmd_award_vote(ballot_id,user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};
