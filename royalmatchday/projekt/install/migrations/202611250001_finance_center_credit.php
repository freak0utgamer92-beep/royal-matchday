<?php

return static function (DbConnection $db): void {
	$connection = $db->connection;
	$legacy = $connection->query("SHOW INDEX FROM credit_contract WHERE Key_name='uniq_team_active'");
	$hasLegacy = $legacy->num_rows > 0;
	$legacy->free();
	$index = $connection->query("SHOW INDEX FROM credit_contract WHERE Key_name='uq_credit_active_team'");
	$hasIndex = $index->num_rows > 0;
	$index->free();
	if (!$hasIndex) {
		// MySQL unique indexes allow multiple NULLs. Only active loans compete
		// for the same team id. The old index also constrained closed loans.
		$connection->query("ALTER TABLE credit_contract
			ADD COLUMN active_team_guard INT UNSIGNED GENERATED ALWAYS AS (CASE WHEN active=1 THEN team_id ELSE NULL END) STORED,
			ADD UNIQUE KEY uq_credit_active_team (active_team_guard)" . ($hasLegacy ? ', DROP INDEX uniq_team_active' : ''));
	} elseif ($hasLegacy) {
		$connection->query('ALTER TABLE credit_contract DROP INDEX uniq_team_active');
	}
	$connection->query("CREATE TABLE IF NOT EXISTS credit_matchday_processed (
		contract_id INT UNSIGNED NOT NULL,
		season_id INT UNSIGNED NOT NULL,
		matchday SMALLINT UNSIGNED NOT NULL,
		PRIMARY KEY (contract_id,season_id,matchday),
		CONSTRAINT fk_credit_processed_contract FOREIGN KEY (contract_id) REFERENCES credit_contract(id) ON DELETE CASCADE
	) ENGINE=InnoDB");
	$connection->query("INSERT IGNORE INTO credit_matchday_processed (contract_id,season_id,matchday)
		SELECT id,last_paid_season_id,last_paid_matchday FROM credit_contract WHERE last_paid_season_id>0 AND last_paid_matchday>0");
	$connection->query("CREATE TABLE IF NOT EXISTS finance_season_settlement (
		kind VARCHAR(24) NOT NULL,
		season_id INT UNSIGNED NOT NULL,
		reference_id INT UNSIGNED NOT NULL,
		PRIMARY KEY (kind,season_id,reference_id)
	) ENGINE=InnoDB");
};

