<?php
/**
 * Match awards (MOTM) + schema helpers.
 */
class MatchAwardsService {
	const COL_MOTM = 'motm_player_id';

	/** @var bool|null */
	private static $_schemaOk = null;

	/** @var bool|null */
	private static $_youthSchemaOk = null;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaOk !== null) {
			return (bool) self::$_schemaOk;
		}
		$ok = false;
		try {
			$res = @$db->connection->query("SHOW COLUMNS FROM `spiel` LIKE '" . self::COL_MOTM . "'");
			$exists = ($res && $res->num_rows > 0);
			if ($res) { $res->free(); }
			if (!$exists) {
				@$db->connection->query("ALTER TABLE `spiel` ADD COLUMN `" . self::COL_MOTM . "` INT(11) DEFAULT NULL");
			}
			$ok = true;
		} catch (\Throwable $e) {
			$ok = false;
		}
		self::$_schemaOk = $ok;
		return $ok;
	}

	/** Picks and persists a position-aware MOTM for a simulated match. */
	public static function assignMotmForMatch(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return 0;
		}
		self::ensureSchema($db);

		// Already set?
		try {
			$r0 = $db->querySelect(self::COL_MOTM, 'spiel', 'id = %d', $matchId, 1);
			$row0 = $r0 ? $r0->fetch_array() : null;
			if ($r0) { $r0->free(); }
			if ($row0 && (int) ($row0[self::COL_MOTM] ?? 0) > 0) {
				return (int) $row0[self::COL_MOTM];
			}
		} catch (\Throwable $e) {
			// continue
		}

		$columns = self::tableColumns($db, 'spiel_berechnung');
		$field = function ($name, $alias = null) use ($columns) {
			$alias = $alias === null ? $name : $alias;
			return isset($columns[$name]) ? 'COALESCE(B.`' . $name . '`,0) AS `' . $alias . '`' : '0 AS `' . $alias . '`';
		};
		$sql = "SELECT B.spieler_id AS pid, B.note AS note, "
			. $field('tore', 'goals') . ', ' . $field('assists') . ', ' . $field('minuten_gespielt', 'mins') . ', '
			. $field('position_main', 'position_main') . ', ' . $field('wontackles') . ', ' . $field('interceptions') . ', '
			. $field('recoveries') . ', ' . $field('passes_successed') . ', ' . $field('shots_on_target') . ', '
			. $field('saves') . ', ' . $field('goalkeeper_catches') . ', ' . $field('goalkeeper_parries') . ', '
			. $field('errors_leading_to_goals') . ', ' . $field('fouls_committed')
			. " FROM spiel_berechnung B WHERE B.spiel_id = " . $matchId
			. " AND COALESCE(B.minuten_gespielt,0) > 0 AND COALESCE(B.note,0) > 0";
		$res = @$db->connection->query($sql);
		$best = null;
		while ($res && ($candidate = $res->fetch_assoc())) {
			$candidate['_motm_score'] = self::motmScore($candidate, $matchId);
			if ($best === null || $candidate['_motm_score'] > $best['_motm_score']
					|| ($candidate['_motm_score'] === $best['_motm_score'] && (float) $candidate['note'] < (float) $best['note'])) {
				$best = $candidate;
			}
		}
		if ($res) { $res->free(); }
		$pid = $best ? (int) ($best['pid'] ?? 0) : 0;
		if ($pid > 0) {
			try {
				$db->queryUpdate(array(self::COL_MOTM => (string) $pid), 'spiel', 'id = %d', $matchId);
			} catch (\Throwable $e) {
				// ignore
			}
		}
		return $pid;
	}

	private static function motmScore(array $row, $matchId) {
		$position = strtoupper((string) ($row['position_main'] ?? ''));
		$score = (10.0 - (float) ($row['note'] ?? 10)) * 12.0;
		$score += (int) ($row['goals'] ?? 0) * (in_array($position, array('TW', 'IV', 'LV', 'RV', 'LAV', 'RAV'), true) ? 11.0 : 8.0);
		$score += (int) ($row['assists'] ?? 0) * 6.0;
		if ($position === 'TW') {
			$score += (int) ($row['saves'] ?? 0) * 1.25 + (int) ($row['goalkeeper_catches'] ?? 0) * .35
				+ (int) ($row['goalkeeper_parries'] ?? 0) * .45;
		} elseif (in_array($position, array('IV', 'LV', 'RV', 'LAV', 'RAV', 'DM'), true)) {
			$score += (int) ($row['wontackles'] ?? 0) * .55 + (int) ($row['interceptions'] ?? 0) * .75
				+ (int) ($row['recoveries'] ?? 0) * .22;
		} elseif (in_array($position, array('ZM', 'OM', 'LM', 'RM'), true)) {
			$score += (int) ($row['passes_successed'] ?? 0) * .025 + (int) ($row['interceptions'] ?? 0) * .45
				+ (int) ($row['recoveries'] ?? 0) * .18;
		} else {
			$score += (int) ($row['shots_on_target'] ?? 0) * .45;
		}
		$score -= (int) ($row['errors_leading_to_goals'] ?? 0) * 4.0 + (int) ($row['fouls_committed'] ?? 0) * .15;
		// Stabiler, matchabhängiger Tie-Break statt dauerhaft kleinster Spieler-ID.
		return round($score + (((int) $matchId * 31 + (int) ($row['pid'] ?? 0) * 17) % 100) / 10000, 4);
	}

	private static function tableColumns(DbConnection $db, $table) {
		$out = array();
		$r = @$db->connection->query('SHOW COLUMNS FROM `' . preg_replace('/[^A-Za-z0-9_]/', '', (string) $table) . '`');
		while ($r && ($row = $r->fetch_assoc())) {
			$out[(string) ($row['Field'] ?? '')] = true;
		}
		if ($r) { $r->free(); }
		return $out;
	}

	public static function ensureYouthMatchMotmSchema(DbConnection $db) {
		if (self::$_youthSchemaOk !== null) {
			return (bool) self::$_youthSchemaOk;
		}
		$ok = false;
		try {
			$res = @$db->connection->query("SHOW COLUMNS FROM `youthmatch` LIKE '" . self::COL_MOTM . "'");
			$exists = ($res && $res->num_rows > 0);
			if ($res) {
				$res->free();
			}
			if (!$exists) {
				@$db->connection->query("ALTER TABLE `youthmatch` ADD COLUMN `" . self::COL_MOTM . "` INT(11) DEFAULT NULL");
			}
			$ok = true;
		} catch (\Throwable $e) {
			$ok = false;
		}
		self::$_youthSchemaOk = $ok;
		return $ok;
	}

	/**
	 * MOTM für Jugendspiel (beste Note, dann Tore, Vorlagen, Minuten).
	 *
	 * @return int youthplayer.id
	 */
	public static function assignMotmForYouthMatch(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return 0;
		}
		if (!self::ensureYouthMatchMotmSchema($db)) {
			return 0;
		}
		try {
			$r0 = $db->querySelect(self::COL_MOTM, 'youthmatch', 'id = %d', $matchId, 1);
			$row0 = $r0 ? $r0->fetch_array() : null;
			if ($r0) {
				$r0->free();
			}
			if ($row0 && (int) ($row0[self::COL_MOTM] ?? 0) > 0) {
				return (int) $row0[self::COL_MOTM];
			}
		} catch (\Throwable $e) {
			// continue
		}

		$sql = "SELECT
				MP.player_id AS pid,
				MP.grade AS note,
				COALESCE(MP.goals,0) AS goals,
				COALESCE(MP.assists,0) AS assists,
				COALESCE(MP.minutes_played,0) AS mins
			FROM youthmatch_player MP
			WHERE MP.match_id = " . $matchId . "
				AND COALESCE(MP.minutes_played,0) > 0
				AND COALESCE(MP.grade,0) > 0
			ORDER BY MP.grade ASC, goals DESC, assists DESC, mins DESC, pid ASC
			LIMIT 1";
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) {
			$res->free();
		}
		$pid = $row ? (int) ($row['pid'] ?? 0) : 0;
		if ($pid > 0) {
			try {
				$db->queryUpdate(array(self::COL_MOTM => (string) $pid), 'youthmatch', 'id = %d', $matchId);
			} catch (\Throwable $e) {
				// ignore
			}
		}
		return $pid;
	}
}

?>
