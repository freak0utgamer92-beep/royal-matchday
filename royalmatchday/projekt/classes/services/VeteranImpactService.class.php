<?php
/**
 * Veteran / mentor / euphoria effects on transfer and squad moves.
 */
class VeteranImpactService {

	public static function isEnabled() {
		return class_exists('TeamEffectsDataService')
			&& TeamEffectsDataService::isEnabled()
			&& class_exists('PlayerReputationService')
			&& PlayerReputationService::isEnabled();
	}

	/**
	 * Resolve squad scope from the club the player is currently assigned to.
	 *
	 * @return array{team_id:int,scope:string,professional_club_id:int}
	 */
	public static function resolveSquadContext(DbConnection $db, $clubId) {
		$clubId = (int) $clubId;
		if ($clubId < 1) {
			return array('team_id' => 0, 'scope' => 'pro', 'professional_club_id' => 0);
		}

		if (class_exists('ReserveTeamsDataService')) {
			try {
				ReserveTeamsDataService::ensureSchema($db);
			} catch (Exception $e) {
				// fail open
			}
		}

		$cols = 'id,is_reserve,parent_club_id';
		$r = $db->querySelect($cols, 'verein', 'id = %d', $clubId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return array('team_id' => $clubId, 'scope' => 'pro', 'professional_club_id' => $clubId);
		}

		$isReserve = (int) ($row['is_reserve'] ?? 0) === 1;
		$parentId = (int) ($row['parent_club_id'] ?? 0);
		$scope = 'pro';
		if ($isReserve) {
			$scope = 'reserve';
		}
		$proClubId = $isReserve && $parentId > 0 ? $parentId : $clubId;

		return array(
			'team_id' => $clubId,
			'scope' => $scope,
			'professional_club_id' => $proClubId,
		);
	}

	/**
	 * Called after a completed transfer (buyer receives player).
	 */
	public static function onPlayerJoinedClub(WebSoccer $websoccer, DbConnection $db, $playerId, $buyerClubId, $transferId = 0, $isLoan = false, $playerName = '') {
		if (!self::isEnabled()) {
			return;
		}

		try {
			PlayerReputationService::ensureSchema($db);
			TeamEffectsDataService::ensureSchema($db);
		} catch (Throwable $e) {
			return;
		}

		$playerId = (int) $playerId;
		$buyerClubId = (int) $buyerClubId;
		$transferId = (int) $transferId;
		if ($playerId < 1 || $buyerClubId < 1) {
			return;
		}

		$rep = PlayerReputationService::refreshForPlayer($db, $playerId);
		$ctx = self::resolveSquadContext($db, $buyerClubId);
		$effectTeamId = (int) $ctx['team_id'];
		if ($effectTeamId < 1) {
			return;
		}

		$minRep = max(45, min(90, (int) getConfig('veteran_euphoria_min_reputation', 55)));
		$careerRep = (int) ($rep['career_reputation'] ?? 0);
		$tier = (string) ($rep['reputation_tier'] ?? 'unknown');
		$source = (string) ($rep['source'] ?? 'computed');
		if (!self::_qualifiesForEuphoria($careerRep, $tier, $source, $minRep)) {
			return;
		}

		$cooldownDays = max(30, min(365, (int) getConfig('veteran_euphoria_cooldown_days', 90)));
		$cooldownSince = getNowAsTimestamp() - ($cooldownDays * 86400);
		if (TeamEffectsDataService::hasRecentEffectForPlayer($db, $effectTeamId, $playerId, 'euphoria_join', $cooldownSince)) {
			return;
		}

		$loanMult = $isLoan
			? max(0.1, min(1.0, ((int) getConfig('veteran_loan_multiplier_pct', 50)) / 100.0))
			: 1.0;

		$now = getNowAsTimestamp();
		$euphoriaDays = max(3, min(21, (int) getConfig('veteran_euphoria_days', 7)));
		$mentorDays = max(7, min(42, (int) getConfig('veteran_mentor_days', 14)));
		$expiresEuphoria = $now + ($euphoriaDays * 86400);
		$expiresMentor = $now + ($mentorDays * 86400);

		$fanPull = (int) ($rep['fan_pull'] ?? 0);
		$mentorValue = (int) ($rep['mentor_value'] ?? 0);
		$fanDeltaMax = max(1, min(10, (int) getConfig('veteran_fan_delta_max', 5)));
		$fanDelta = (int) round(($fanPull / 100.0) * $fanDeltaMax * $loanMult);
		if ($tier === 'legend') {
			$fanDelta = min($fanDeltaMax, $fanDelta + 1);
		}
		if ($fanDelta > 0) {
			self::_applyFanPopularityDelta($db, $effectTeamId, $fanDelta);
		}

		$trainingBonus = round((2.0 + ($careerRep / 100.0) * 2.5) * $loanMult, 2);
		$trainingBonus = max(0.5, min(5.0, $trainingBonus));

		TeamEffectsDataService::addEffect(
			$db,
			$effectTeamId,
			$playerId,
			'euphoria_join',
			0,
			$now,
			$expiresEuphoria,
			$transferId,
			array('tier' => $tier, 'scope' => $ctx['scope'])
		);
		TeamEffectsDataService::addEffect(
			$db,
			$effectTeamId,
			$playerId,
			'euphoria_training',
			$trainingBonus,
			$now,
			$expiresEuphoria,
			$transferId,
			array('scope' => $ctx['scope'])
		);

		$moraleBonus = round(max(0.5, min(4.0, (float) getConfig('veteran_euphoria_morale_pct', 2))) * $loanMult, 2);
		TeamEffectsDataService::addEffect(
			$db,
			$effectTeamId,
			$playerId,
			'euphoria_morale',
			$moraleBonus,
			$now,
			$expiresEuphoria,
			$transferId,
			array('scope' => $ctx['scope'])
		);
		$attendanceBonus = round(max(0.5, min(5.0, (float) getConfig('veteran_euphoria_attendance_pct', 1.5))) * $loanMult, 2);
		if ($attendanceBonus > 0) {
			TeamEffectsDataService::addEffect(
				$db,
				$effectTeamId,
				$playerId,
				'euphoria_attendance',
				$attendanceBonus,
				$now,
				$expiresEuphoria,
				$transferId,
				array('scope' => $ctx['scope'])
			);
		}

		$minMentor = max(30, min(90, (int) getConfig('veteran_mentor_min_value', 50)));
		$minMentorAge = max(26, min(36, (int) getConfig('veteran_mentor_min_age', 30)));
		$playerRow = self::_loadPlayerBrief($db, $playerId);
		$age = $playerRow ? self::_playerAge($playerRow) : 0;
		if ($mentorValue >= $minMentor && $age >= $minMentorAge && !$isLoan) {
			$mentorBonus = round(1.0 + ($mentorValue / 100.0) * 2.0, 2);
			TeamEffectsDataService::addEffect(
				$db,
				$effectTeamId,
				$playerId,
				'mentor_training',
				$mentorBonus,
				$now,
				$expiresMentor,
				$transferId,
				array('scope' => $ctx['scope'])
			);
		}

		if ($playerName === '' && $playerRow) {
			$playerName = self::_displayName($playerRow);
		}
		if ($careerRep >= 55 && strlen($playerName)) {
			self::_postSocialAnnouncement($db, $effectTeamId, $playerName, $tier, $isLoan);
		}
		if ($careerRep >= 45 && strlen($playerName) && class_exists('FanForumService')) {
			self::_nudgeFanForumTransfer($websoccer, $db, $transferId, $effectTeamId, $playerName, $tier);
		}
	}

	/**
	 * Star player left the club (sale) — short disillusionment for selling team.
	 */
	public static function onPlayerLeftClub(WebSoccer $websoccer, DbConnection $db, $playerId, $sellerClubId, $transferFee = 0, $playerName = '', $buyerClubId = 0, $transferId = 0) {
		if (!self::isEnabled()) {
			return;
		}
		$playerId = (int) $playerId;
		$sellerClubId = (int) $sellerClubId;
		if ($playerId < 1 || $sellerClubId < 1) {
			return;
		}
		try {
			PlayerReputationService::ensureSchema($db);
			TeamEffectsDataService::ensureSchema($db);
		} catch (Throwable $e) {
			return;
		}

		$rep = PlayerReputationService::getByPlayerId($db, $playerId);
		if (!$rep) {
			$rep = PlayerReputationService::refreshForPlayer($db, $playerId);
		}
		$minRep = max(45, min(90, (int) getConfig('veteran_disillusion_min_reputation', 55)));
		$careerRep = (int) ($rep['career_reputation'] ?? 0);
		if ($careerRep < $minRep) {
			return;
		}

		$ctx = self::resolveSquadContext($db, $sellerClubId);
		$effectTeamId = (int) $ctx['team_id'];
		$tier = (string) ($rep['reputation_tier'] ?? 'unknown');
		$now = getNowAsTimestamp();
		$days = max(3, min(14, (int) getConfig('veteran_disillusion_days', 5)));
		$fanDelta = -max(1, min(6, (int) round(((int) ($rep['fan_pull'] ?? 0) / 100.0) * 4)));
		if ($tier === 'legend') {
			$fanDelta = min(-2, $fanDelta - 1);
		}
		self::_applyFanPopularityDelta($db, $effectTeamId, $fanDelta);

		$expires = $now + ($days * 86400);
		TeamEffectsDataService::addEffect(
			$db,
			$effectTeamId,
			$playerId,
			'disillusion_training',
			-round(1.0 + ($careerRep / 100.0) * 1.5, 2),
			$now,
			$expires,
			(int) $transferId,
			array('tier' => $tier, 'scope' => $ctx['scope'])
		);
		$moraleMalus = -round(max(0.5, min(4.0, (float) getConfig('veteran_disillusion_morale_pct', 1.5)) + ($careerRep / 100.0) * 0.5), 2);
		TeamEffectsDataService::addEffect(
			$db,
			$effectTeamId,
			$playerId,
			'disillusion_morale',
			$moraleMalus,
			$now,
			$expires,
			(int) $transferId,
			array('tier' => $tier, 'scope' => $ctx['scope'])
		);
		$attMalus = -round(max(1.0, min(6.0, (float) getConfig('veteran_disillusion_attendance_pct', 2.5)) + ($tier === 'legend' ? 1.0 : 0.0)), 2);
		TeamEffectsDataService::addEffect(
			$db,
			$effectTeamId,
			$playerId,
			'disillusion_attendance',
			$attMalus,
			$now,
			$expires,
			(int) $transferId,
			array('tier' => $tier, 'scope' => $ctx['scope'])
		);

		if ($playerName === '') {
			$row = self::_loadPlayerBrief($db, $playerId);
			$playerName = $row ? self::_displayName($row) : '';
		}
		if (strlen($playerName) && class_exists('SocialFeedDataService')) {
			try {
				SocialFeedDataService::ensureSchema($db);
				$text = 'Die Fans trauern: ' . $playerName . ' verlässt den Verein.';
				SocialFeedDataService::createSystemPost($db, $effectTeamId, $text, null, null);
			} catch (Throwable $e) {
				// fail open
			}
		}

		if (class_exists('MentorSquadService')) {
			$mentor = MentorSquadService::getMentorRow($db, $effectTeamId);
			if ($mentor && (int) ($mentor['player_id'] ?? 0) === $playerId) {
				MentorSquadService::assignMentor($db, $effectTeamId, 0);
			}
		}

	}

	/**
	 * Extra match-morale when captain or squad mentor is a star/legend veteran.
	 */
	public static function applyCaptainVeteranMoraleBoost(DbConnection $db, $teamId, SimulationTeam $team, $captainPlayerId = 0) {
		if (!self::isEnabled() || $team->isNationalTeam) {
			return;
		}
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return;
		}
		$boostPct = max(0.0, min(5.0, (float) getConfig('veteran_captain_morale_boost_pct', 2)));
		if ($boostPct <= 0) {
			return;
		}
		$captainPlayerId = (int) $captainPlayerId;
		$eligible = false;
		if ($captainPlayerId > 0 && self::_playerHasVeteranTier($db, $captainPlayerId)) {
			$eligible = true;
		}
		if (!$eligible && class_exists('MentorSquadService') && MentorSquadService::isEnabled()) {
			try {
				MentorSquadService::ensureSchema($db);
				$mentor = MentorSquadService::getMentorRow($db, $teamId);
				if ($mentor && self::_playerHasVeteranTier($db, (int) ($mentor['player_id'] ?? 0))) {
					$eligible = true;
				}
			} catch (Throwable $e) {
				// fail open
			}
		}
		if (!$eligible) {
			return;
		}
		$team->morale = min(100, max(0, (int) $team->morale + (int) round($boostPct)));
	}

	/**
	 * Player moved between pro and reserve — effects follow the player's current squad.
	 */
	public static function onPlayerSquadScopeChanged(DbConnection $db, $playerId, $fromClubId, $toClubId) {
		if (!self::isEnabled()) {
			return;
		}
		$playerId = (int) $playerId;
		$fromClubId = (int) $fromClubId;
		$toClubId = (int) $toClubId;
		if ($playerId < 1 || $fromClubId < 1 || $toClubId < 1 || $fromClubId === $toClubId) {
			return;
		}
		try {
			TeamEffectsDataService::ensureSchema($db);
			TeamEffectsDataService::movePlayerEffectsToTeam($db, $playerId, $fromClubId, $toClubId);
		} catch (Throwable $e) {
			// fail open
		}
	}

	private static function _applyFanPopularityDelta(DbConnection $db, $teamId, $delta) {
		$delta = (int) $delta;
		if ($delta === 0) {
			return;
		}
		$r = $db->querySelect('user_id', 'verein', 'id = %d', (int) $teamId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		$uid = $row ? (int) ($row['user_id'] ?? 0) : 0;
		if ($uid > 0 && self::_columnExists($db, 'user', 'fanbeliebtheit')) {
			$fr = $db->querySelect('fanbeliebtheit', 'user', 'id = %d', $uid, 1);
			$f = $fr ? $fr->fetch_array() : null;
			if ($fr) {
				$fr->free();
			}
			$cur = $f ? (int) ($f['fanbeliebtheit'] ?? 50) : 50;
			$new = max(1, min(99, $cur + $delta));
			$db->queryUpdate(array('fanbeliebtheit' => (string) $new), 'user', 'id = %d', $uid);
			return;
		}
		// AI clubs often have no manager user. Their fan profile is optional and
		// must not make the durable transfer event fail on older installations.
		if (self::_columnExists($db, 'club_fan_profile', 'fanbeliebtheit')) {
			@$db->connection->query(
				'UPDATE club_fan_profile SET fanbeliebtheit = GREATEST(1, LEAST(99, fanbeliebtheit + ('
				. $delta . '))) WHERE club_id = ' . (int) $teamId
			);
		}
	}

	private static function _columnExists(DbConnection $db, $table, $column) {
		$table = $db->connection->real_escape_string((string) $table);
		$column = $db->connection->real_escape_string((string) $column);
		$result = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		$exists = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $exists;
	}

	/**
	 * Euphorie nur für echte Veteranen/Stars — nicht für jeden Neuzugang mit niedriger Reputation.
	 */
	private static function _qualifiesForEuphoria($careerRep, $tier, $source, $minRep) {
		$careerRep = (int) $careerRep;
		$minRep = (int) $minRep;
		$tier = (string) $tier;
		$source = (string) $source;
		if ($tier === 'legend') {
			return true;
		}
		if ($tier === 'star' && $careerRep >= max(50, $minRep - 5)) {
			return true;
		}
		if ($source === 'tm' && $careerRep >= max(60, $minRep)) {
			return true;
		}
		return ($careerRep >= max(65, $minRep + 5));
	}

	private static function _postSocialAnnouncement(DbConnection $db, $teamId, $playerName, $tier, $isLoan) {
		if (!class_exists('SocialFeedDataService')) {
			return;
		}
		try {
			SocialFeedDataService::ensureSchema($db);
		} catch (Throwable $e) {
			return;
		}
		$prefix = $isLoan ? 'Leihgabe' : 'Neuzugang';
		$text = $prefix . ': ' . $playerName . ' sorgt für Euphorie in der Mannschaft!';
		try {
			SocialFeedDataService::createSystemPost($db, (int) $teamId, $text, null, null);
		} catch (Throwable $e) {
			// fail open
		}
	}

	private static function _playerHasVeteranTier(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1 || !class_exists('PlayerReputationService')) {
			return false;
		}
		try {
			PlayerReputationService::ensureSchema($db);
			$rep = PlayerReputationService::getByPlayerId($db, $playerId);
			$tier = $rep ? (string) ($rep['reputation_tier'] ?? '') : '';
			return ($tier === 'legend' || $tier === 'star');
		} catch (Throwable $e) {
			return false;
		}
	}

	private static function _nudgeFanForumTransfer(WebSoccer $websoccer, DbConnection $db, $transferId, $buyerClubId, $playerName, $tier) {
		if (!class_exists('FanForumService') || !method_exists('FanForumService', 'onTransferCompleted')) {
			return;
		}
		try {
			FanForumService::ensureSchema($db);
			FanForumService::onTransferCompleted(
				$websoccer,
				$db,
				(int) $transferId,
				(int) $buyerClubId,
				0,
				$playerName,
				0,
				false
			);
		} catch (Throwable $e) {
			// fail open
		}
	}

	/**
	 * @return array<string,mixed>|null
	 */
	private static function _loadPlayerBrief(DbConnection $db, $playerId) {
		$r = $db->querySelect('id,vorname,nachname,kunstname,age,geburtstag', 'spieler', 'id = %d', (int) $playerId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return $row ? $row : null;
	}

	/**
	 * @param array<string,mixed> $player
	 */
	private static function _playerAge(array $player) {
		if (isset($player['age']) && (int) $player['age'] > 0) {
			return (int) $player['age'];
		}
		$bday = isset($player['geburtstag']) ? trim((string) $player['geburtstag']) : '';
		if ($bday !== '' && $bday !== '0000-00-00') {
			$ts = strtotime($bday);
			if ($ts) {
				return max(16, (int) date('Y') - (int) date('Y', $ts));
			}
		}
		return 0;
	}

	/**
	 * @param array<string,mixed> $player
	 */
	private static function _displayName(array $player) {
		$kunst = isset($player['kunstname']) ? trim((string) $player['kunstname']) : '';
		if ($kunst !== '') {
			return $kunst;
		}
		return trim((string) ($player['vorname'] ?? '') . ' ' . (string) ($player['nachname'] ?? ''));
	}
}
