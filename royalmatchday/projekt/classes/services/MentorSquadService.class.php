<?php
/**
 * Team mentor assignment (pro / reserve scope) and weekly squad effects.
 */
class MentorSquadService {

	const T_MENTOR = 'cfm_team_mentor';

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
			"CREATE TABLE IF NOT EXISTS `" . self::T_MENTOR . "` (
				`team_id` INT(10) UNSIGNED NOT NULL,
				`player_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`professional_club_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`scope` VARCHAR(16) NOT NULL DEFAULT 'pro',
				`assigned_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`last_weekly_run_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				PRIMARY KEY (`team_id`),
				KEY `idx_cfm_mentor_player` (`player_id`),
				KEY `idx_cfm_mentor_pro` (`professional_club_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);

		self::_ensureReputationColumns($db);
	}

	private static function _ensureReputationColumns(DbConnection $db) {
		$cols = array(
			'tm_national_caps' => "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0",
			'tm_clubs_count' => "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0",
			'tm_career_mv_eur' => "INT(10) UNSIGNED NOT NULL DEFAULT 0",
			'leadership_score' => "TINYINT(3) UNSIGNED NOT NULL DEFAULT 0",
			'meta_json' => "TEXT NULL",
		);
		foreach ($cols as $name => $def) {
			$safe = preg_replace('/[^a-z0-9_]/', '', (string) $name);
			$res = @$db->connection->query("SHOW COLUMNS FROM `" . PlayerReputationService::T_REP . "` LIKE '" . $safe . "'");
			if ($res && $res->num_rows > 0) {
				$res->free();
				continue;
			}
			@$db->connection->query("ALTER TABLE `" . PlayerReputationService::T_REP . "` ADD COLUMN `" . $name . "` " . $def);
		}
	}

	public static function isEnabled() {
		return class_exists('PlayerReputationService') && PlayerReputationService::isEnabled()
			&& ((int) getConfig('veteran_mentor_job_enabled', 1) === 1);
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function getUiState(WebSoccer $websoccer, DbConnection $db, $userClubId) {
		self::ensureSchema($db);
		$userClubId = (int) $userClubId;
		$out = array(
			'enabled' => self::isEnabled(),
			'squads' => array(),
		);
		if (!self::isEnabled() || $userClubId < 1) {
			return $out;
		}

		$squads = self::_linkedSquads($db, $userClubId);
		foreach ($squads as $sq) {
			$tid = (int) $sq['team_id'];
			$mentor = self::getMentorRow($db, $tid);
			$mentorPlayer = null;
			if ($mentor && (int) ($mentor['player_id'] ?? 0) > 0) {
				$mentorPlayer = PlayersDataService::getPlayerById($websoccer, $db, (int) $mentor['player_id']);
				if (class_exists('PlayerReputationService')) {
					$rep = PlayerReputationService::getProfilePayload($db, (int) $mentor['player_id']);
					if ($mentorPlayer && is_array($rep)) {
						$mentorPlayer['player_reputation'] = $rep;
					}
				}
			}
			$out['squads'][] = array(
				'team_id' => $tid,
				'scope' => (string) $sq['scope'],
				'label' => (string) $sq['label'],
				'mentor' => $mentor,
				'mentor_player' => $mentorPlayer,
				'eligible' => self::getEligibleMentors($websoccer, $db, $tid),
				'weekly_bonus_pct' => self::getSquadMentorTrainingBonusPct($db, $tid),
			);
		}
		return $out;
	}

	/**
	 * @return array<string,mixed>|null
	 */
	public static function getMentorRow(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$r = $db->querySelect('*', self::T_MENTOR, 'team_id = %d', (int) $teamId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return $row ? $row : null;
	}

	public static function getMentorDisplayName(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return '';
		}
		$r = $db->querySelect('vorname,nachname,kunstname', 'spieler', 'id = %d', $playerId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$row) {
			return '';
		}
		$kn = trim((string) ($row['kunstname'] ?? ''));
		if ($kn !== '') {
			return $kn;
		}
		return trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
	}

	public static function assignMentor(DbConnection $db, $teamId, $playerId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$playerId = (int) $playerId;
		if ($teamId < 1) {
			throw new Exception(getMessage('veteran_mentor_err_team'));
		}

		$ctx = VeteranImpactService::resolveSquadContext($db, $teamId);
		$now = getNowAsTimestamp();

		if ($playerId < 1) {
			$db->queryDelete(self::T_MENTOR, 'team_id = %d', $teamId);
			return;
		}

		$minMentor = max(30, min(90, (int) getConfig('veteran_mentor_min_value', 50)));
		$minAge = max(26, min(40, (int) getConfig('veteran_mentor_min_age', 30)));
		$pr = $db->querySelect('id,verein_id,age,geburtstag,status', 'spieler', 'id = %d', $playerId, 1);
		$p = $pr ? $pr->fetch_array() : null;
		if ($pr) {
			$pr->free();
		}
		if (!$p || (int) ($p['status'] ?? 0) !== 1 || (int) ($p['verein_id'] ?? 0) !== $teamId) {
			throw new Exception(getMessage('veteran_mentor_err_not_in_squad'));
		}
		$age = self::_playerAge($p);
		if ($age < $minAge) {
			throw new Exception(getMessage('veteran_mentor_err_too_young'));
		}

		$rep = array('mentor_value' => 0);
		if (class_exists('PlayerReputationService')) {
			$rep = PlayerReputationService::refreshForPlayer($db, $playerId);
			if ((int) ($rep['mentor_value'] ?? 0) < $minMentor) {
				throw new Exception(getMessage('veteran_mentor_err_low_value'));
			}
		}

		$row = array(
			'team_id' => (string) $teamId,
			'player_id' => (string) $playerId,
			'professional_club_id' => (string) (int) $ctx['professional_club_id'],
			'scope' => (string) $ctx['scope'],
			'assigned_at' => (string) $now,
		);
		$existing = self::getMentorRow($db, $teamId);
		if ($existing) {
			unset($row['team_id']);
			$db->queryUpdate($row, self::T_MENTOR, 'team_id = %d', $teamId);
		} else {
			$row['last_weekly_run_at'] = '0';
			$db->queryInsert($row, self::T_MENTOR);
		}

		if (class_exists('TeamEffectsDataService')) {
			$days = max(7, min(42, (int) getConfig('veteran_mentor_days', 14)));
			TeamEffectsDataService::addEffect(
				$db,
				$teamId,
				$playerId,
				'mentor_squad',
				round(1.0 + ((int) ($rep['mentor_value'] ?? 50) / 100.0), 2),
				$now,
				$now + ($days * 86400),
				0,
				array('scope' => $ctx['scope'])
			);
		}
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getEligibleMentors(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		$minMentor = max(30, min(90, (int) getConfig('veteran_mentor_min_value', 50)));
		$minAge = max(26, min(40, (int) getConfig('veteran_mentor_min_age', 30)));
		$cols = 'id,vorname,nachname,kunstname,age,geburtstag,w_staerke,position_main';
		$res = $db->querySelect($cols, 'spieler', 'verein_id = %d AND status = \'1\'', $teamId, 50);
		$list = array();
		while ($row = $res->fetch_array()) {
			if (self::_playerAge($row) < $minAge) {
				continue;
			}
			$rep = class_exists('PlayerReputationService')
				? PlayerReputationService::getByPlayerId($db, (int) $row['id'])
				: null;
			$mv = $rep ? (int) ($rep['mentor_value'] ?? 0) : 0;
			if ($mv < $minMentor) {
				continue;
			}
			$name = trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
			if (strlen(trim((string) ($row['kunstname'] ?? '')))) {
				$name = trim((string) $row['kunstname']);
			}
			$list[] = array(
				'id' => (int) $row['id'],
				'name' => $name,
				'mentor_value' => $mv,
				'tier' => $rep ? (string) ($rep['reputation_tier'] ?? 'unknown') : 'unknown',
				'strength' => (int) ($row['w_staerke'] ?? 0),
			);
		}
		$res->free();
		usort($list, function ($a, $b) {
			return ((int) $b['mentor_value']) - ((int) $a['mentor_value']);
		});
		return $list;
	}

	public static function getSquadMentorTrainingBonusPct(DbConnection $db, $teamId) {
		if (!class_exists('TeamEffectsDataService')) {
			return 0.0;
		}
		$ts = getNowAsTimestamp();
		$q = @$db->connection->query(
			'SELECT SUM(effect_value) AS total FROM `' . TeamEffectsDataService::T_EFFECTS . '`'
			. ' WHERE team_id = ' . (int) $teamId
			. " AND effect_type IN ('mentor_squad','mentor_training')"
			. ' AND starts_at <= ' . $ts
			. ' AND (expires_at = 0 OR expires_at > ' . $ts . ')'
		);
		if (!$q) {
			return 0.0;
		}
		$row = $q->fetch_array();
		$q->free();
		return max(0.0, min(6.0, (float) ($row['total'] ?? 0)));
	}

	/**
	 * Weekly mentor processing for all assigned mentors (called from job).
	 */
	public static function processWeeklyMentorEffects(DbConnection $db) {
		if (!self::isEnabled()) {
			return 0;
		}
		self::ensureSchema($db);
		$intervalDays = max(5, min(14, (int) getConfig('veteran_mentor_weekly_days', 7)));
		$cutoff = getNowAsTimestamp() - ($intervalDays * 86400);
		$res = $db->querySelect('*', self::T_MENTOR, 'player_id > 0 AND (last_weekly_run_at = 0 OR last_weekly_run_at <= %d)', $cutoff, 100);
		$processed = 0;
		$maxYouthAge = max(18, min(23, (int) getConfig('veteran_mentor_youth_max_age', 21)));
		$potBoost = max(0, min(3, (int) getConfig('veteran_mentor_youth_potential_boost', 1)));

		while ($row = $res->fetch_array()) {
			$teamId = (int) ($row['team_id'] ?? 0);
			$mentorId = (int) ($row['player_id'] ?? 0);
			if ($teamId < 1 || $mentorId < 1) {
				continue;
			}
			$chk = $db->querySelect('verein_id', 'spieler', 'id = %d AND status = \'1\'', $mentorId, 1);
			$chkRow = $chk ? $chk->fetch_array() : null;
			if ($chk) {
				$chk->free();
			}
			if (!$chkRow || (int) ($chkRow['verein_id'] ?? 0) !== $teamId) {
				$db->queryUpdate(array('player_id' => '0'), self::T_MENTOR, 'team_id = %d', $teamId);
				continue;
			}

			self::_boostYouthPlayers($db, $teamId, $maxYouthAge, $potBoost);
			$db->queryUpdate(array('last_weekly_run_at' => (string) getNowAsTimestamp()), self::T_MENTOR, 'team_id = %d', $teamId);
			$processed++;
		}
		$res->free();
		return $processed;
	}

	private static function _boostYouthPlayers(DbConnection $db, $teamId, $maxAge, $potBoost) {
		if ($potBoost < 1) {
			return;
		}
		$res = $db->querySelect('id,age,geburtstag,potenzial', 'spieler', 'verein_id = %d AND status = \'1\'', (int) $teamId, 80);
		while ($row = $res->fetch_array()) {
			if (self::_playerAge($row) > $maxAge) {
				continue;
			}
			$pot = (int) ($row['potenzial'] ?? 0);
			if ($pot < 1 || $pot >= 99) {
				continue;
			}
			$newPot = min(99, $pot + $potBoost);
			if ($newPot > $pot) {
				$db->queryUpdate(array('potenzial' => (string) $newPot), 'spieler', 'id = %d', (int) $row['id']);
			}
		}
		$res->free();
	}

	/**
	 * @return array<int,array{team_id:int,scope:string,label:string}>
	 */
	private static function _linkedSquads(DbConnection $db, $userClubId) {
		$out = array();
		$ctx = VeteranImpactService::resolveSquadContext($db, $userClubId);
		$proId = (int) $ctx['professional_club_id'];
		if ($proId < 1) {
			$proId = $userClubId;
		}
		$r = $db->querySelect('id,name,is_reserve', 'verein', 'id = %d', $proId, 1);
		$pro = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		$proName = $pro ? (string) ($pro['name'] ?? 'Profis') : 'Profis';
		$out[] = array('team_id' => $proId, 'scope' => 'pro', 'label' => $proName);

		if (class_exists('ReserveTeamsDataService')) {
			try {
				ReserveTeamsDataService::ensureSchema($db);
				$linked = ReserveTeamsDataService::getLinkedClubsByClubId($db, $proId);
				$reserveId = (int) ($linked['reserve_club_id'] ?? 0);
				if ($reserveId > 0) {
					$rn = $db->querySelect('name', 'verein', 'id = %d', $reserveId, 1);
					$rr = $rn ? $rn->fetch_array() : null;
					if ($rn) {
						$rn->free();
					}
					$out[] = array(
						'team_id' => $reserveId,
						'scope' => 'reserve',
						'label' => $rr ? ((string) $rr['name'] . ' (Reserve)') : 'Reserve',
					);
				}
			} catch (Exception $e) {
				// fail open
			}
		}
		return $out;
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
		return 99;
	}
}
