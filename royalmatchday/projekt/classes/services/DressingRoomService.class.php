<?php
/**
 * Dressing-room score (Phase 3 Stufe C): one chemistry-style factor per squad.
 */
class DressingRoomService {

	public static function isEnabled() {
		return class_exists('TeamEffectsDataService')
			&& TeamEffectsDataService::isEnabled()
			&& ((int) getConfig('veteran_dressing_room_enabled', 1) === 1);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function computeForTeam(DbConnection $db, $teamId, $now = null) {
		$empty = array(
			'enabled' => false,
			'score' => 50,
			'level' => 'mid',
			'label_key' => 'dressing_room_label_mid',
			'training_bonus_pct' => 0.0,
			'morale_bonus' => 0,
			'factors' => array(),
			'has_warning' => false,
		);
		if (!self::isEnabled()) {
			return $empty;
		}
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return $empty;
		}

		$score = 50;
		$factors = array();

		if (class_exists('MentorSquadService') && MentorSquadService::isEnabled()) {
			try {
				MentorSquadService::ensureSchema($db);
				$mentor = MentorSquadService::getMentorRow($db, $teamId);
				if ($mentor && (int) ($mentor['player_id'] ?? 0) > 0) {
					$pts = max(0, min(25, (int) getConfig('veteran_dressing_room_mentor_pts', 15)));
					$score += $pts;
					$factors[] = array('key' => 'dressing_room_factor_mentor', 'value' => '+' . $pts);
				}
			} catch (Throwable $e) {
				// fail open
			}
		}

		$starPts = max(0, min(8, (int) getConfig('veteran_dressing_room_star_pts', 4)));
		$starMax = max(0, min(30, (int) getConfig('veteran_dressing_room_star_max_pts', 20)));
		$veteranCount = self::_countVeteransInTopStrength($db, $teamId, 18);
		if ($veteranCount > 0 && $starPts > 0) {
			$add = min($starMax, $veteranCount * $starPts);
			$score += $add;
			$factors[] = array('key' => 'dressing_room_factor_veterans', 'value' => '+' . $add, 'count' => $veteranCount);
		}

		$youthPts = max(0, min(5, (int) getConfig('veteran_dressing_room_youth_pts', 2)));
		$youthMax = max(0, min(15, (int) getConfig('veteran_dressing_room_youth_max_pts', 10)));
		$youthCount = self::_countYouthInSquad($db, $teamId, 21);
		if ($youthCount > 0 && $youthPts > 0) {
			$add = min($youthMax, $youthCount * $youthPts);
			$score += $add;
			$factors[] = array('key' => 'dressing_room_factor_youth', 'value' => '+' . $add, 'count' => $youthCount);
		}

		if (class_exists('TeamEffectsDataService')) {
			TeamEffectsDataService::ensureSchema($db);
			$disillusion = TeamEffectsDataService::getActiveTrainingBonusPct($db, $teamId, $now);
			if ($disillusion < 0) {
				$pen = max(5, min(35, (int) getConfig('veteran_dressing_room_disillusion_penalty', 22)));
				$score -= $pen;
				$factors[] = array('key' => 'dressing_room_factor_disillusion', 'value' => '-' . $pen);
			}
			$moraleFx = TeamEffectsDataService::getActiveMoraleBonusPct($db, $teamId, $now);
			if ($moraleFx < 0) {
				$penM = max(3, min(15, (int) round(abs($moraleFx) * 2)));
				$score -= $penM;
				$factors[] = array('key' => 'dressing_room_factor_morale_fx', 'value' => '-' . $penM);
			} elseif ($moraleFx > 0) {
				$addM = max(1, min(8, (int) round($moraleFx)));
				$score += $addM;
				$factors[] = array('key' => 'dressing_room_factor_morale_fx', 'value' => '+' . $addM);
			}
		}

		$score = max(-20, min(100, (int) $score));
		$level = self::_levelFromScore($score);
		$trainingBonus = self::_trainingBonusFromScore($score);
		$moraleBonus = self::_moraleBonusFromScore($score);

		return array(
			'enabled' => true,
			'score' => $score,
			'level' => $level,
			'label_key' => 'dressing_room_label_' . $level,
			'training_bonus_pct' => $trainingBonus,
			'morale_bonus' => $moraleBonus,
			'factors' => $factors,
			'has_warning' => ($score < 30),
		);
	}

	public static function getTrainingBonusPct(DbConnection $db, $teamId) {
		$p = self::computeForTeam($db, $teamId);
		return (float) ($p['training_bonus_pct'] ?? 0.0);
	}

	public static function getMoraleBonus(DbConnection $db, $teamId) {
		$p = self::computeForTeam($db, $teamId);
		return (int) ($p['morale_bonus'] ?? 0);
	}

	/**
	 * Lower auto-formation priority for star/legend veterans on reserve squads.
	 */
	public static function formationScoreAdjustment(DbConnection $db, $teamId, $playerId, $baseScore) {
		if (!self::isEnabled() || ((int) getConfig('veteran_reserve_star_bench_enabled', 1) !== 1)) {
			return (int) $baseScore;
		}
		$teamId = (int) $teamId;
		$playerId = (int) $playerId;
		if ($teamId < 1 || $playerId < 1 || !self::_isReserveTeam($db, $teamId)) {
			return (int) $baseScore;
		}
		if (!self::_playerHasStarTier($db, $playerId)) {
			return (int) $baseScore;
		}
		$penalty = max(40, min(200, (int) getConfig('veteran_reserve_star_bench_penalty', 120)));
		return (int) $baseScore - $penalty;
	}

	private static function _levelFromScore($score) {
		$s = (int) $score;
		if ($s < 30) {
			return 'low';
		}
		if ($s < 61) {
			return 'mid';
		}
		return 'high';
	}

	private static function _trainingBonusFromScore($score) {
		$s = (int) $score;
		if ($s < 0) {
			return -max(0.5, min(3.0, (float) getConfig('veteran_dressing_room_training_malus_pct', 2)));
		}
		if ($s < 31) {
			return 0.0;
		}
		if ($s < 61) {
			return max(0.5, min(2.0, (float) getConfig('veteran_dressing_room_training_bonus_mid_pct', 1)));
		}
		return max(1.0, min(3.0, (float) getConfig('veteran_dressing_room_training_bonus_high_pct', 2)));
	}

	private static function _moraleBonusFromScore($score) {
		$s = (int) $score;
		if ($s < 31) {
			return 0;
		}
		if ($s < 61) {
			return max(0, min(2, (int) getConfig('veteran_dressing_room_morale_bonus_mid', 1)));
		}
		return max(0, min(3, (int) getConfig('veteran_dressing_room_morale_bonus_high', 2)));
	}

	private static function _isReserveTeam(DbConnection $db, $teamId) {
		if (!class_exists('ReserveTeamsDataService')) {
			return false;
		}
		try {
			ReserveTeamsDataService::ensureSchema($db);
			$links = ReserveTeamsDataService::getLinkedClubsByClubId($db, (int) $teamId);
			return ((int) ($links['current_is_reserve'] ?? 0) === 1);
		} catch (Throwable $e) {
			return false;
		}
	}

	private static function _playerHasStarTier(DbConnection $db, $playerId) {
		if (!class_exists('PlayerReputationService')) {
			return false;
		}
		try {
			PlayerReputationService::ensureSchema($db);
			$rep = PlayerReputationService::getByPlayerId($db, (int) $playerId);
			if (!$rep) {
				$rep = PlayerReputationService::refreshForPlayer($db, (int) $playerId);
			}
			$tier = (string) ($rep['reputation_tier'] ?? '');
			return ($tier === 'legend' || $tier === 'star');
		} catch (Throwable $e) {
			return false;
		}
	}

	private static function _countVeteransInTopStrength(DbConnection $db, $teamId, $limit) {
		if (!class_exists('PlayerReputationService')) {
			return 0;
		}
		$limit = max(11, min(22, (int) $limit));
		$q = @$db->connection->query(
			'SELECT S.id, S.w_staerke, R.reputation_tier'
			. ' FROM spieler S'
			. ' LEFT JOIN `' . PlayerReputationService::T_REP . '` R ON R.player_id = S.id'
			. ' WHERE S.verein_id = ' . (int) $teamId
			. " AND S.status = '1'"
			. ' ORDER BY S.w_staerke DESC, S.id ASC'
			. ' LIMIT ' . $limit
		);
		if (!$q) {
			return 0;
		}
		$count = 0;
		while ($row = $q->fetch_array()) {
			$tier = (string) ($row['reputation_tier'] ?? '');
			if ($tier === 'legend' || $tier === 'star') {
				$count++;
			}
		}
		$q->free();
		return $count;
	}

	private static function _countYouthInSquad(DbConnection $db, $teamId, $maxAge) {
		$maxAge = max(16, min(23, (int) $maxAge));
		$q = @$db->connection->query(
			'SELECT COUNT(*) AS c FROM spieler'
			. ' WHERE verein_id = ' . (int) $teamId
			. " AND status = '1'"
			. ' AND age > 0 AND age <= ' . $maxAge
		);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['c'] ?? 0);
	}
}
