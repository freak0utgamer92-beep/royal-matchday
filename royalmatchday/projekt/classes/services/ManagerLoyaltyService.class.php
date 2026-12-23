<?php

/**
 * Treue-Bonus: längerer Hauptverein → Legacy-Multiplikator.
 */
class ManagerLoyaltyService {
	const T_LOYALTY = 'manager_club_loyalty';

	private static $_schemaEnsured = false;

	public static function isEnabled() {
		return (int) getConfig('manager_loyalty_enabled', 1) === 1
			&& class_exists('ManagerMainClubService') && ManagerMainClubService::isEnabled();
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured || !$db || !isset($db->connection)) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_LOYALTY . "` (
				`user_id` INT(10) UNSIGNED NOT NULL,
				`club_id` INT(10) UNSIGNED NOT NULL,
				`seasons_at_club` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`last_season_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`updated_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`user_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::$_schemaEnsured = true;
	}

	public static function onLeagueSeasonEnd(DbConnection $db, $userId, $clubId, $seasonId) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureSchema($db);
		$userId = (int) $userId;
		$clubId = (int) $clubId;
		$seasonId = (int) $seasonId;
		if ($userId < 1 || $clubId < 1 || $seasonId < 1) {
			return;
		}
		$legacyClub = ManagerMainClubService::getLegacyClubId($db, $userId);
		if ($legacyClub !== $clubId) {
			return;
		}

		$res = $db->querySelect('*', self::T_LOYALTY, 'user_id = %d', $userId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}

		$now = (int) getNowAsTimestamp();
		if ($row && (int) ($row['club_id'] ?? 0) === $clubId) {
			$lastSeason = (int) ($row['last_season_id'] ?? 0);
			if ($lastSeason === $seasonId) {
				return;
			}
			$db->queryUpdate(array(
				'seasons_at_club' => (string) ((int) ($row['seasons_at_club'] ?? 0) + 1),
				'last_season_id' => (string) $seasonId,
				'updated_at' => (string) $now,
			), self::T_LOYALTY, 'user_id = %d', $userId);
		} else {
			$db->queryInsert(array(
				'user_id' => (string) $userId,
				'club_id' => (string) $clubId,
				'seasons_at_club' => '1',
				'last_season_id' => (string) $seasonId,
				'updated_at' => (string) $now,
			), self::T_LOYALTY);
		}
	}

	/**
	 * @return array{seasons:int,multiplier:float,tier_key:string,tier_label:string}
	 */
	public static function getProfile(DbConnection $db, I18n $i18n, $userId) {
		$empty = array('seasons' => 0, 'multiplier' => 1.0, 'tier_key' => '', 'tier_label' => '');
		if (!self::isEnabled()) {
			return $empty;
		}
		self::ensureSchema($db);
		$userId = (int) $userId;
		$clubId = ManagerMainClubService::getLegacyClubId($db, $userId);
		if ($clubId < 1) {
			return $empty;
		}
		$res = $db->querySelect('*', self::T_LOYALTY, 'user_id = %d AND club_id = %d', array($userId, $clubId), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		$seasons = $row ? (int) ($row['seasons_at_club'] ?? 0) : 0;
		$tier = self::resolveTier($seasons);
		return array(
			'seasons' => $seasons,
			'multiplier' => $tier['multiplier'],
			'tier_key' => $tier['key'],
			'tier_label' => $i18n->getMessage('manager_loyalty_tier_' . $tier['key']),
		);
	}

	public static function getLegacyMultiplier(DbConnection $db, $userId) {
		if (!self::isEnabled()) {
			return 1.0;
		}
		self::ensureSchema($db);
		$userId = (int) $userId;
		$clubId = ManagerMainClubService::getLegacyClubId($db, $userId);
		if ($clubId < 1) {
			return 1.0;
		}
		$res = $db->querySelect('seasons_at_club', self::T_LOYALTY, 'user_id = %d AND club_id = %d', array($userId, $clubId), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		$seasons = $row ? (int) ($row['seasons_at_club'] ?? 0) : 0;
		return self::resolveTier($seasons)['multiplier'];
	}

	private static function resolveTier($seasons) {
		$seasons = (int) $seasons;
		$t3 = max(1, (int) getConfig('manager_loyalty_tier_pro_seasons', 3));
		$t5 = max($t3 + 1, (int) getConfig('manager_loyalty_tier_legend_seasons', 5));
		$t10 = max($t5 + 1, (int) getConfig('manager_loyalty_tier_immortal_seasons', 10));
		$m3 = (float) getConfig('manager_loyalty_mult_pro', '1.10');
		$m5 = (float) getConfig('manager_loyalty_mult_legend', '1.15');
		$m10 = (float) getConfig('manager_loyalty_mult_immortal', '1.25');

		if ($seasons >= $t10) {
			return array('key' => 'immortal', 'multiplier' => $m10);
		}
		if ($seasons >= $t5) {
			return array('key' => 'legend', 'multiplier' => $m5);
		}
		if ($seasons >= $t3) {
			return array('key' => 'pro', 'multiplier' => $m3);
		}
		return array('key' => 'rookie', 'multiplier' => 1.0);
	}
}
