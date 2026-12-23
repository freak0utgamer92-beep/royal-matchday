<?php
/**
 * Short-lived team effects (euphoria, mentor training boost, etc.).
 */
class TeamEffectsDataService {

	const T_EFFECTS = 'cfm_team_effects';

	/** @var bool */
	private static $_schemaEnsured = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		if (self::$_schemaEnsured) {
			return;
		}
		self::$_schemaEnsured = true;

		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_EFFECTS . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) UNSIGNED NOT NULL,
				`player_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`effect_type` VARCHAR(32) NOT NULL,
				`effect_value` DECIMAL(8,2) NOT NULL DEFAULT 0,
				`meta_json` TEXT NULL,
				`transfer_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`starts_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`expires_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`created_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				KEY `idx_cfm_eff_team_type` (`team_id`,`effect_type`,`expires_at`),
				KEY `idx_cfm_eff_player` (`player_id`,`team_id`),
				KEY `idx_cfm_eff_expires` (`expires_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
	}

	public static function isEnabled() {
		return ((int) getConfig('veteran_system_enabled', 1) === 1);
	}

	/**
	 * @param array<string,mixed> $meta
	 */
	public static function addEffect(DbConnection $db, $teamId, $playerId, $effectType, $effectValue, $startsAt, $expiresAt, $transferId = 0, array $meta = array()) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1 || !strlen(trim((string) $effectType))) {
			return 0;
		}
		$now = getNowAsTimestamp();
		$metaJson = count($meta) ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null;
		$db->queryInsert(array(
			'team_id' => (string) $teamId,
			'player_id' => (string) max(0, (int) $playerId),
			'effect_type' => substr((string) $effectType, 0, 32),
			'effect_value' => (string) round((float) $effectValue, 2),
			'meta_json' => $metaJson,
			'transfer_id' => (string) max(0, (int) $transferId),
			'starts_at' => (string) max(0, (int) $startsAt),
			'expires_at' => (string) max(0, (int) $expiresAt),
			'created_at' => (string) $now,
		), self::T_EFFECTS);
		return (int) $db->getLastInsertedId();
	}

	public static function expireDueEffects(DbConnection $db, $now = null) {
		self::ensureSchema($db);
		$ts = $now !== null ? (int) $now : getNowAsTimestamp();
		if ($ts < 1) {
			return 0;
		}
		@$db->connection->query(
			'DELETE FROM `' . self::T_EFFECTS . '` WHERE `expires_at` > 0 AND `expires_at` <= ' . (int) $ts
		);
		return (int) @$db->connection->affected_rows;
	}

	public static function hasRecentEffectForPlayer(DbConnection $db, $teamId, $playerId, $effectType, $sinceTs) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$playerId = (int) $playerId;
		if ($teamId < 1 || $playerId < 1) {
			return false;
		}
		$r = $db->querySelect(
			'COUNT(*) AS hits',
			self::T_EFFECTS,
			'team_id = %d AND player_id = %d AND effect_type = \'%s\' AND created_at >= %d',
			array($teamId, $playerId, (string) $effectType, (int) $sinceTs),
			1
		);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return ((int) ($row['hits'] ?? 0) > 0);
	}

	/**
	 * Sum active training bonus percent for a team (euphoria + mentor).
	 */
	public static function getActiveTrainingBonusPct(DbConnection $db, $teamId, $now = null) {
		if (!self::isEnabled()) {
			return 0.0;
		}
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return 0.0;
		}
		$ts = $now !== null ? (int) $now : getNowAsTimestamp();
		$q = @$db->connection->query(
			'SELECT SUM(effect_value) AS total FROM `' . self::T_EFFECTS . '`'
			. ' WHERE team_id = ' . $teamId
			. ' AND effect_type IN (\'euphoria_training\',\'mentor_training\',\'mentor_squad\',\'disillusion_training\')'
			. ' AND starts_at <= ' . $ts
			. ' AND (expires_at = 0 OR expires_at > ' . $ts . ')'
		);
		if (!$q) {
			return 0.0;
		}
		$row = $q->fetch_array();
		$q->free();
		$total = isset($row['total']) ? (float) $row['total'] : 0.0;
		return max(-3.0, min(8.0, $total));
	}

	/**
	 * Sum active match-morale bonus percent (euphoria / disillusion morale effects).
	 */
	public static function getActiveMoraleBonusPct(DbConnection $db, $teamId, $now = null) {
		return self::_sumActiveEffectPct($db, $teamId, array('euphoria_morale', 'disillusion_morale'), -4.0, 5.0, $now);
	}

	/**
	 * Sum active ticket-demand bonus percent (star sale / euphoria attendance).
	 */
	public static function getActiveAttendanceBonusPct(DbConnection $db, $teamId, $now = null) {
		return self::_sumActiveEffectPct($db, $teamId, array('euphoria_attendance', 'disillusion_attendance'), -8.0, 6.0, $now);
	}

	/**
	 * @param array<int,string> $effectTypes
	 */
	private static function _sumActiveEffectPct(DbConnection $db, $teamId, array $effectTypes, $minTotal, $maxTotal, $now = null) {
		if (!self::isEnabled()) {
			return 0.0;
		}
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1 || !count($effectTypes)) {
			return 0.0;
		}
		$ts = $now !== null ? (int) $now : getNowAsTimestamp();
		$inTypes = implode(',', array_map(function ($t) {
			return '\'' . preg_replace('/[^a-z0-9_]/', '', (string) $t) . '\'';
		}, $effectTypes));
		$q = @$db->connection->query(
			'SELECT SUM(effect_value) AS total FROM `' . self::T_EFFECTS . '`'
			. ' WHERE team_id = ' . $teamId
			. ' AND effect_type IN (' . $inTypes . ')'
			. ' AND starts_at <= ' . $ts
			. ' AND (expires_at = 0 OR expires_at > ' . $ts . ')'
		);
		if (!$q) {
			return 0.0;
		}
		$row = $q->fetch_array();
		$q->free();
		$total = isset($row['total']) ? (float) $row['total'] : 0.0;
		return max((float) $minTotal, min((float) $maxTotal, $total));
	}

	/**
	 * UI-visible effect types (skip zero-value marker rows like euphoria_join).
	 */
	public static function uiEffectTypes() {
		return array(
			'euphoria_training',
			'euphoria_morale',
			'euphoria_attendance',
			'mentor_training',
			'mentor_squad',
			'disillusion_training',
			'disillusion_morale',
			'disillusion_attendance',
		);
	}

	public static function effectTypeLabelKey($effectType) {
		$map = array(
			'euphoria_training' => 'veteran_effect_euphoria_training',
			'euphoria_join' => 'veteran_effect_euphoria_join',
			'euphoria_morale' => 'veteran_effect_euphoria_morale',
			'euphoria_attendance' => 'veteran_effect_euphoria_attendance',
			'mentor_training' => 'veteran_effect_mentor_training',
			'mentor_squad' => 'veteran_effect_mentor_squad',
			'disillusion_training' => 'veteran_effect_disillusion_training',
			'disillusion_morale' => 'veteran_effect_disillusion_morale',
			'disillusion_attendance' => 'veteran_effect_disillusion_attendance',
		);
		$t = (string) $effectType;
		return isset($map[$t]) ? $map[$t] : 'veteran_effect_unknown';
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getActiveEffectsForTeam(DbConnection $db, $teamId, $limit = 15, $now = null) {
		if (!self::isEnabled()) {
			return array();
		}
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$ts = $now !== null ? (int) $now : getNowAsTimestamp();
		$inTypes = "'euphoria_training','euphoria_morale','euphoria_attendance','mentor_training','mentor_squad','disillusion_training','disillusion_morale','disillusion_attendance'";
		$limit = max(1, min(30, (int) $limit));
		$q = @$db->connection->query(
			'SELECT E.*, P.vorname, P.nachname, P.kunstname'
			. ' FROM `' . self::T_EFFECTS . '` E'
			. ' LEFT JOIN spieler P ON P.id = E.player_id'
			. ' WHERE E.team_id = ' . $teamId
			. ' AND E.effect_type IN (' . $inTypes . ')'
			. ' AND E.starts_at <= ' . $ts
			. ' AND (E.expires_at = 0 OR E.expires_at > ' . $ts . ')'
			. ' ORDER BY E.expires_at ASC, E.id ASC'
			. ' LIMIT ' . $limit
		);
		if (!$q) {
			return array();
		}
		$out = array();
		while ($row = $q->fetch_array()) {
			$pname = trim((string) ($row['kunstname'] ?? ''));
			if ($pname === '') {
				$pname = trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
			}
			$exp = (int) ($row['expires_at'] ?? 0);
			$val = (float) ($row['effect_value'] ?? 0);
			$out[] = array(
				'id' => (int) ($row['id'] ?? 0),
				'team_id' => $teamId,
				'player_id' => (int) ($row['player_id'] ?? 0),
				'player_name' => $pname,
				'effect_type' => (string) ($row['effect_type'] ?? ''),
				'effect_label_key' => self::effectTypeLabelKey((string) ($row['effect_type'] ?? '')),
				'effect_value' => $val,
				'effect_value_signed' => ($val >= 0 ? '+' : '') . rtrim(rtrim(number_format($val, 2, '.', ''), '0'), '.') . '%',
				'expires_at' => $exp,
				'expires_in_days' => $exp > 0 ? max(0, (int) ceil(($exp - $ts) / 86400)) : 0,
				'is_negative' => $val < 0,
			);
		}
		$q->free();
		return $out;
	}

	public static function movePlayerEffectsToTeam(DbConnection $db, $playerId, $fromTeamId, $toTeamId) {
		self::ensureSchema($db);
		$playerId = (int) $playerId;
		$fromTeamId = (int) $fromTeamId;
		$toTeamId = (int) $toTeamId;
		if ($playerId < 1 || $fromTeamId < 1 || $toTeamId < 1 || $fromTeamId === $toTeamId) {
			return;
		}
		$ts = getNowAsTimestamp();
		@$db->connection->query(
			'UPDATE `' . self::T_EFFECTS . '` SET team_id = ' . $toTeamId
			. ' WHERE player_id = ' . $playerId
			. ' AND team_id = ' . $fromTeamId
			. ' AND (expires_at = 0 OR expires_at > ' . $ts . ')'
		);
	}
}
