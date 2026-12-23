<?php
/**
 * Manager-facing UI payloads for the veteran / mentor / euphoria system.
 */
class VeteranUiService {

	/**
	 * @return array<string,mixed>
	 */
	public static function buildManagerPayload(DbConnection $db, $proClubId, $reserveClubId = 0) {
		$empty = array(
			'enabled' => false,
			'has_items' => false,
			'squads' => array(),
			'training_bonus_total_pct' => 0.0,
			'morale_bonus_total_pct' => 0.0,
			'attendance_bonus_total_pct' => 0.0,
		);
		if (!class_exists('TeamEffectsDataService') || !TeamEffectsDataService::isEnabled()) {
			return $empty;
		}

		TeamEffectsDataService::ensureSchema($db);
		$proClubId = (int) $proClubId;
		$reserveClubId = (int) $reserveClubId;
		if ($proClubId < 1 && $reserveClubId < 1) {
			return $empty;
		}

		$squads = array();
		if ($proClubId > 0) {
			$squads[] = self::_buildSquadBlock($db, $proClubId, 'veteran_squad_label_pro');
		}
		if ($reserveClubId > 0 && $reserveClubId !== $proClubId) {
			$squads[] = self::_buildSquadBlock($db, $reserveClubId, 'veteran_squad_label_reserve');
		}

		$hasItems = false;
		$bonusTotal = 0.0;
		$moraleTotal = 0.0;
		$attTotal = 0.0;
		foreach ($squads as $sq) {
			if (!empty($sq['has_items'])) {
				$hasItems = true;
			}
			$bonusTotal += (float) ($sq['training_bonus_pct'] ?? 0);
			$moraleTotal += (float) ($sq['morale_bonus_pct'] ?? 0);
			$attTotal += (float) ($sq['attendance_bonus_pct'] ?? 0);
		}

		return array(
			'enabled' => true,
			'has_items' => $hasItems,
			'squads' => $squads,
			'training_bonus_total_pct' => round($bonusTotal, 2),
			'morale_bonus_total_pct' => round($moraleTotal, 2),
			'attendance_bonus_total_pct' => round($attTotal, 2),
		);
	}

	/**
	 * @return array<string,mixed>
	 */
	private static function _buildSquadBlock(DbConnection $db, $teamId, $labelKey) {
		$teamId = (int) $teamId;
		$effects = TeamEffectsDataService::getActiveEffectsForTeam($db, $teamId, 12);
		$mentor = null;
		if (class_exists('MentorSquadService') && MentorSquadService::isEnabled()) {
			try {
				MentorSquadService::ensureSchema($db);
				$row = MentorSquadService::getMentorRow($db, $teamId);
				if ($row && (int) ($row['player_id'] ?? 0) > 0) {
					$mentor = array(
						'player_id' => (int) $row['player_id'],
						'name' => MentorSquadService::getMentorDisplayName($db, (int) $row['player_id']),
					);
				}
			} catch (Exception $e) {
				// fail open
			}
		}

		$teamName = '';
		$tr = $db->querySelect('name', 'verein', 'id = %d', $teamId, 1);
		if ($tr && ($trow = $tr->fetch_array())) {
			$teamName = trim((string) ($trow['name'] ?? ''));
		}
		if ($tr) {
			$tr->free();
		}

		return array(
			'team_id' => $teamId,
			'team_name' => $teamName,
			'label_key' => $labelKey,
			'training_bonus_pct' => TeamEffectsDataService::getActiveTrainingBonusPct($db, $teamId),
			'morale_bonus_pct' => TeamEffectsDataService::getActiveMoraleBonusPct($db, $teamId),
			'attendance_bonus_pct' => TeamEffectsDataService::getActiveAttendanceBonusPct($db, $teamId),
			'effects' => $effects,
			'mentor' => $mentor,
			'has_items' => count($effects) > 0 || $mentor !== null,
		);
	}

	/**
	 * @param array<string,mixed> $player
	 * @return array<string,mixed>
	 */
	public static function enrichPlayerWithReputation(DbConnection $db, array $player) {
		if (!class_exists('PlayerReputationService') || !PlayerReputationService::isEnabled()) {
			$player['player_reputation'] = array('has_reputation' => false);
			$player['veteran_tier'] = '';
			return $player;
		}
		$playerId = (int) ($player['id'] ?? 0);
		if ($playerId < 1) {
			$player['player_reputation'] = array('has_reputation' => false);
			$player['veteran_tier'] = '';
			return $player;
		}
		try {
			PlayerReputationService::ensureSchema($db);
			$payload = PlayerReputationService::getProfilePayload($db, $playerId);
			if (empty($payload['has_reputation'])) {
				$payload = PlayerReputationService::refreshForPlayer($db, $playerId);
				$payload = PlayerReputationService::getProfilePayload($db, $playerId);
			}
			$player['player_reputation'] = $payload;
			$tier = (string) ($payload['reputation_tier'] ?? '');
			$player['veteran_tier'] = ($tier !== '' && $tier !== 'unknown') ? $tier : '';
		} catch (Exception $e) {
			$player['player_reputation'] = array('has_reputation' => false);
			$player['veteran_tier'] = '';
		}
		return $player;
	}

	/**
	 * Youth profile: computed tier only (no DB row for youthplayer id).
	 *
	 * @param array<string,mixed> $youthRow
	 * @return array<string,mixed>
	 */
	public static function getYouthProfilePayload(DbConnection $db, array $youthRow) {
		if (!class_exists('PlayerReputationService') || !PlayerReputationService::isEnabled()) {
			return array('has_reputation' => false);
		}
		$mapped = array(
			'id' => (int) ($youthRow['id'] ?? 0),
			'marktwert' => (int) ($youthRow['transfer_fee'] ?? $youthRow['marktwert'] ?? 0),
			'w_staerke' => (int) ($youthRow['strength'] ?? $youthRow['w_staerke'] ?? 0),
			'age' => (int) ($youthRow['age'] ?? 0),
			'st_spiele' => 0,
			'sa_spiele' => 0,
			'st_tore' => 0,
			'sa_tore' => 0,
		);
		$computed = PlayerReputationService::computeFromPlayerRow($db, $mapped);
		$tier = (string) ($computed['reputation_tier'] ?? 'unknown');
		if ($tier === 'unknown' || (int) ($computed['career_reputation'] ?? 0) < 35) {
			return array('has_reputation' => false);
		}
		return array(
			'has_reputation' => true,
			'career_reputation' => (int) ($computed['career_reputation'] ?? 0),
			'reputation_tier' => $tier,
			'tier_label_key' => PlayerReputationService::tierLabelKey($tier),
			'is_youth_estimate' => true,
		);
	}
}
