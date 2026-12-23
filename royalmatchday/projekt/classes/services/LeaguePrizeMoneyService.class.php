<?php

/**
 * League prize money configuration per league and rank.
 */
class LeaguePrizeMoneyService {

	const TABLE = 'league_prize_money';

	/** @var bool */
	private static $_schemaEnsured = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured || !$db || !isset($db->connection)) {
			return;
		}
		self::$_schemaEnsured = true;

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
				`league_id` int(10) NOT NULL,
				`rank` smallint(5) NOT NULL,
				`amount` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`league_id`,`rank`),
				KEY `idx_lpm_league` (`league_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
		);
	}

	/**
	 * Seeds default prize money for a league if no rows exist yet.
	 * Creates ranks 1..$maxRank. Default amounts are applied for rank 1..12, others 0.
	 */
	public static function ensureDefaultsForLeague(DbConnection $db, $leagueId, $maxRank = 16) {
		self::ensureSchema($db);
        if (RmdCompetitionRewards::ready($db)) return;
		$leagueId = (int) $leagueId;
		$maxRank = (int) $maxRank;
		if ($leagueId < 1) {
			return;
		}
		if ($maxRank < 1) {
			$maxRank = 16;
		}

		$check = $db->querySelect('league_id', self::TABLE, 'league_id = %d', $leagueId, 1);
		$has = $check->fetch_array();
		$check->free();
		if ($has) {
			return;
		}

		$defaults = array(
			1 => 30000000,
			2 => 22000000,
			3 => 18000000,
			4 => 14000000,
			5 => 12000000,
			6 => 10000000,
			7 => 7000000,
			8 => 5000000,
			9 => 3000000,
			10 => 2000000,
			11 => 1000000,
			12 => 500000,
		);

		// Reserve leagues default to 0 (user can still change manually).
		$isReserve = false;
		$lr = $db->querySelect('is_reserve', 'liga', 'id = %d', $leagueId, 1);
		$lrow = $lr->fetch_array();
		$lr->free();
		if ($lrow && isset($lrow['is_reserve']) && (int) $lrow['is_reserve'] === 1) {
			$isReserve = true;
		}

		for ($r = 1; $r <= $maxRank; $r++) {
			$amount = $isReserve ? 0 : (isset($defaults[$r]) ? (int) $defaults[$r] : 0);
			// `rank` is a reserved keyword in MySQL - always quote it.
			$sql = 'INSERT INTO `' . self::TABLE . '` (league_id, `rank`, amount)
				VALUES (' . $leagueId . ', ' . (int) $r . ', ' . (int) $amount . ')
				ON DUPLICATE KEY UPDATE amount = VALUES(amount)';
			$db->executeQuery($sql);
		}
	}

	public static function getAmountForLeagueAndRank(DbConnection $db, $leagueId, $rank,int $season=0) {
		self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		$rank = (int) $rank;
		if ($leagueId < 1 || $rank < 1) {
			return 0;
		}
        if (RmdCompetitionRewards::ready($db)) {
            $snapshot=RmdCompetitionRewards::snapshot($db,$season,'league',(string)$leagueId);
            if ($snapshot) return (int)($snapshot['placement'][$rank]??0);
            $league=RmdSpotlightService::query($db,'SELECT * FROM liga WHERE id=?',[$leagueId])[0]??null;
            return $league?(int)(RmdCompetitionRewards::leagueRules($db,$league)['placement'][$rank]??0):0;
        }
		$r = $db->querySelect('amount', self::TABLE, 'league_id = %d AND `rank` = %d', array($leagueId, $rank), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['amount'] ?? 0);
	}
}

