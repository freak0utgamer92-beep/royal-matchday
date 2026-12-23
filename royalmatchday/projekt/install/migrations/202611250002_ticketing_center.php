<?php

return static function (DbConnection $db): void {
	TicketPricingService::ensureSchema($db);
	$db->connection->query("CREATE TABLE IF NOT EXISTS ticketing_preference (
		club_id INT NOT NULL PRIMARY KEY, mode VARCHAR(16) NOT NULL, automatic TINYINT UNSIGNED NOT NULL DEFAULT 0,
		target TINYINT UNSIGNED NOT NULL DEFAULT 90, change_limit TINYINT UNSIGNED NOT NULL DEFAULT 10,
		keep_guest TINYINT UNSIGNED NOT NULL DEFAULT 1, derby TINYINT UNSIGNED NOT NULL DEFAULT 0,
		CONSTRAINT fk_ticketing_pref_club FOREIGN KEY(club_id) REFERENCES verein(id) ON DELETE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	$db->connection->query("CREATE TABLE IF NOT EXISTS ticketing_match_price (
		match_id INT NOT NULL PRIMARY KEY, club_id INT NOT NULL, prices JSON NOT NULL, updated_at INT UNSIGNED NOT NULL,
		CONSTRAINT fk_ticketing_price_match FOREIGN KEY(match_id) REFERENCES spiel(id) ON DELETE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
	$db->connection->query("CREATE TABLE IF NOT EXISTS ticketing_match_sale (
		match_id INT NOT NULL PRIMARY KEY, club_id INT NOT NULL, season_id INT NOT NULL DEFAULT 0,
		created_at INT UNSIGNED NOT NULL, payload JSON NOT NULL,
		KEY idx_ticketing_sale_club_season(club_id,season_id),
		CONSTRAINT fk_ticketing_sale_match FOREIGN KEY(match_id) REFERENCES spiel(id) ON DELETE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
};

