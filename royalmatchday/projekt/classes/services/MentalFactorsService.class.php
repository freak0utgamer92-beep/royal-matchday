<?php
/**
 * Mental factors & relationships (subtle 1-5% modifiers).
 * Stored mostly hidden; only influences simulation.
 */
class MentalFactorsService {
	const T_MENTAL = 'player_mentality';
	const T_REL = 'team_player_relation';

	public static function ensureSchema(WebSoccer $websoccer) {
		$db = $websoccer->getDbConnection();
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldBlockRuntimeDdl($db)) {
			return true;
		}
		@ $db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_MENTAL . "` (
				`player_id` INT(10) UNSIGNED NOT NULL,
				`nerves` TINYINT(3) UNSIGNED NOT NULL DEFAULT 50,
				`updated_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`player_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@ $db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_REL . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`team_id` INT(10) UNSIGNED NOT NULL,
				`player_a` INT(10) UNSIGNED NOT NULL,
				`player_b` INT(10) UNSIGNED NOT NULL,
				`relation` TINYINT(2) NOT NULL DEFAULT 0,
				`strength` TINYINT(3) UNSIGNED NOT NULL DEFAULT 50,
				`updated_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_pair` (`team_id`,`player_a`,`player_b`),
				KEY `idx_team` (`team_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
	}

	public static function applyToMatch(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match) {
		// best-effort; never break simulation
		try {
			self::ensureSchema($websoccer);
		} catch (Throwable $e) {
			return;
		}

		$ids = array();
		foreach (array($match->homeTeam, $match->guestTeam) as $t) {
			if (!$t) continue;
			foreach ($t->positionsAndPlayers as $pos => $players) {
				foreach ($players as $p) {
					if ($p && isset($p->id)) $ids[] = (int) $p->id;
				}
			}
			if (is_array($t->playersOnBench)) {
				foreach ($t->playersOnBench as $p) {
					if ($p && isset($p->id)) $ids[] = (int) $p->id;
				}
			}
		}
		$ids = array_values(array_unique(array_filter($ids)));
		if (!count($ids)) return;

		$in = implode(',', array_map('intval', $ids));
		$now = (int) $websoccer->getNowAsTimestamp();

		// Load nerves
		$nervesById = array();
		$q = @$db->connection->query("SELECT player_id, nerves FROM `" . self::T_MENTAL . "` WHERE player_id IN (" . $in . ")");
		if ($q) {
			while ($row = $q->fetch_array()) {
				$nervesById[(int) ($row['player_id'] ?? 0)] = (int) ($row['nerves'] ?? 50);
			}
			$q->free();
		}

		// Create missing nerves rows with a realistic distribution around 55.
		foreach ($ids as $pid) {
			if (!isset($nervesById[$pid])) {
				$val = max(0, min(100, 55 + mt_rand(-18, 18)));
				$nervesById[$pid] = $val;
				try {
					$db->queryInsert(array(
						'player_id' => (string) $pid,
						'nerves' => (string) $val,
						'updated_at' => (string) $now
					), self::T_MENTAL);
				} catch (Throwable $e) {
					// ignore duplicates
				}
			}
		}

		// Attach nerves to simulation players
		foreach (array($match->homeTeam, $match->guestTeam) as $t) {
			if (!$t) continue;
			foreach ($t->positionsAndPlayers as $pos => $players) {
				foreach ($players as $p) {
					if (!$p || !isset($p->id)) continue;
					$p->nervesStrength = (int) ($nervesById[(int) $p->id] ?? 50);
				}
			}
			if (is_array($t->playersOnBench)) {
				foreach ($t->playersOnBench as $p) {
					if (!$p || !isset($p->id)) continue;
					$p->nervesStrength = (int) ($nervesById[(int) $p->id] ?? 50);
				}
			}
		}

		// Relationships per team
		foreach (array($match->homeTeam, $match->guestTeam) as $team) {
			if (!$team || (int) $team->id < 1) continue;
			$team->relationMap = array();
			$q = @$db->connection->query(
				"SELECT player_a, player_b, relation, strength FROM `" . self::T_REL . "` WHERE team_id=" . (int) $team->id
			);
			if ($q) {
				while ($row = $q->fetch_array()) {
					$a = (int) ($row['player_a'] ?? 0);
					$b = (int) ($row['player_b'] ?? 0);
					if ($a < 1 || $b < 1) continue;
					$rel = (int) ($row['relation'] ?? 0); // -1..+1
					$str = max(0, min(100, (int) ($row['strength'] ?? 50)));
					$pct = ($rel === 0) ? 0.0 : (($rel > 0 ? 1.0 : -1.0) * ($str / 100.0));
					if (!isset($team->relationMap[$a])) $team->relationMap[$a] = array();
					if (!isset($team->relationMap[$b])) $team->relationMap[$b] = array();
					$team->relationMap[$a][$b] = $pct;
					$team->relationMap[$b][$a] = $pct;
				}
				$q->free();
			}
		}
	}

	public static function updateAfterMatch(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match) {
		if (!$match || empty($match->isCompleted)) return;
		if ((int) getConfig('sim_mentality_enabled', 1) !== 1) return;

		try {
			self::ensureSchema($websoccer);
		} catch (Throwable $e) {
			return;
		}

		$now = (int) $websoccer->getNowAsTimestamp();
		foreach (array($match->homeTeam, $match->guestTeam) as $team) {
			if (!$team || (int) $team->id < 1) continue;

			$players = array();
			foreach ($team->positionsAndPlayers as $pos => $pl) {
				foreach ($pl as $p) {
					if ($p && (int) $p->id > 0) $players[(int) $p->id] = $p;
				}
			}
			if (is_array($team->removedPlayers)) {
				foreach ($team->removedPlayers as $p) {
					if ($p && (int) $p->id > 0) $players[(int) $p->id] = $p;
				}
			}
			$ids = array_keys($players);
			if (count($ids) < 2) continue;

			$opp = ($team === $match->homeTeam) ? $match->guestTeam : $match->homeTeam;
			$gd = (int) $team->getGoals() - (int) $opp->getGoals();

			// Lightweight evolution:
			// - After wins: small chance to create/strengthen friendships among starters
			// - After losses: small chance to create/strengthen conflicts (esp. if both got carded)
			$win = ($gd > 0);
			$loss = ($gd < 0);

			$pairCount = 0;
			$maxPairs = 70; // keep it cheap
			for ($i = 0; $i < count($ids); $i++) {
				for ($j = $i + 1; $j < count($ids); $j++) {
					if ($pairCount++ > $maxPairs) break 2;
					$a = (int) $ids[$i];
					$b = (int) $ids[$j];
					if ($a < 1 || $b < 1) continue;

					$pa = $players[$a];
					$pb = $players[$b];
					$carded = (((int) ($pa->yellowCards ?? 0) + (int) ($pa->redCard ?? 0)) > 0)
						&& (((int) ($pb->yellowCards ?? 0) + (int) ($pb->redCard ?? 0)) > 0);

					$rollFriend = $win ? 2 : 1; // %
					$rollConflict = $loss ? ($carded ? 3 : 1) : 0; // %

					$r = mt_rand(1, 100);
					if ($r <= $rollFriend) {
						self::upsertRelation($db, (int) $team->id, $a, $b, 1, $now);
					} else if ($rollConflict > 0 && $r >= (101 - $rollConflict)) {
						self::upsertRelation($db, (int) $team->id, $a, $b, -1, $now);
					} else {
						// minor drift: stabilize existing relation slightly over time
						self::driftExistingRelation($db, (int) $team->id, $a, $b, $win, $loss, $now);
					}
				}
			}
		}
	}

	private static function upsertRelation(DbConnection $db, $teamId, $a, $b, $rel, $now) {
		$pa = min((int) $a, (int) $b);
		$pb = max((int) $a, (int) $b);
		$rel = ($rel < 0) ? -1 : 1;
		$row = @$db->connection->query(
			"SELECT id, relation, strength FROM `" . self::T_REL . "` WHERE team_id=" . (int) $teamId
			. " AND player_a=" . (int) $pa . " AND player_b=" . (int) $pb . " LIMIT 1"
		);
		$existing = null;
		if ($row) {
			$existing = $row->fetch_array();
			$row->free();
		}
		if ($existing && (int) ($existing['id'] ?? 0) > 0) {
			$str = (int) ($existing['strength'] ?? 50);
			$cur = (int) ($existing['relation'] ?? 0);
			// if flipping sign, reset strength a bit
			if ($cur !== 0 && $cur !== $rel) {
				$str = 45;
			}
			$str = max(1, min(100, $str + mt_rand(1, 2)));
			$db->queryUpdate(
				array('relation' => (string) $rel, 'strength' => (string) $str, 'updated_at' => (string) $now),
				self::T_REL,
				'id = %d',
				(int) $existing['id']
			);
			return;
		}
		$db->queryInsert(array(
			'team_id' => (string) (int) $teamId,
			'player_a' => (string) $pa,
			'player_b' => (string) $pb,
			'relation' => (string) $rel,
			'strength' => (string) mt_rand(50, 65),
			'updated_at' => (string) $now
		), self::T_REL);
	}

	private static function driftExistingRelation(DbConnection $db, $teamId, $a, $b, $win, $loss, $now) {
		$pa = min((int) $a, (int) $b);
		$pb = max((int) $a, (int) $b);
		$q = @$db->connection->query(
			"SELECT id, relation, strength FROM `" . self::T_REL . "` WHERE team_id=" . (int) $teamId
			. " AND player_a=" . (int) $pa . " AND player_b=" . (int) $pb . " LIMIT 1"
		);
		if (!$q) return;
		$row = $q->fetch_array();
		$q->free();
		if (!$row || (int) ($row['id'] ?? 0) < 1) return;
		$rel = (int) ($row['relation'] ?? 0);
		if ($rel === 0) return;
		$str = (int) ($row['strength'] ?? 50);
		$delta = 0;
		if ($win && $rel > 0) $delta = 1;
		if ($loss && $rel < 0) $delta = 1;
		if ($win && $rel < 0) $delta = -1;
		if ($loss && $rel > 0) $delta = -1;
		if ($delta !== 0) {
			$str = max(1, min(100, $str + $delta));
			$db->queryUpdate(
				array('strength' => (string) $str, 'updated_at' => (string) $now),
				self::T_REL,
				'id = %d',
				(int) $row['id']
			);
		}
	}
}

