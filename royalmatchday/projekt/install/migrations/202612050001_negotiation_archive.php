<?php
return static function (DbConnection $db): void {
    if (!$db->connection->query("CREATE TABLE IF NOT EXISTS transfer_negotiation_archive (
        offer_id INT UNSIGNED NOT NULL PRIMARY KEY,
        buyer_club_id INT UNSIGNED NOT NULL,
        seller_club_id INT UNSIGNED NOT NULL,
        transfer_id INT UNSIGNED NOT NULL DEFAULT 0,
        archived_at INT UNSIGNED NOT NULL,
        status VARCHAR(16) NOT NULL,
        offer_json JSON NOT NULL,
        KEY negotiation_archive_transfer (transfer_id),
        KEY negotiation_archive_buyer (buyer_club_id, archived_at),
        KEY negotiation_archive_seller (seller_club_id, archived_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
        throw new RuntimeException($db->connection->error);
    }
    if (!$db->connection->query("CREATE TABLE IF NOT EXISTS transfer_negotiation_workspace (
        offer_id INT UNSIGNED NOT NULL,
        club_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        seen_at INT UNSIGNED NOT NULL DEFAULT 0,
        last_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
        private_note TEXT NULL,
        draft_json JSON NULL,
        PRIMARY KEY (offer_id, club_id, user_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")) {
        throw new RuntimeException($db->connection->error);
    }
};
