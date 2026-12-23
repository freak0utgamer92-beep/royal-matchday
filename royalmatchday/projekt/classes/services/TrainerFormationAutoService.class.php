<?php
/******************************************************
 * Auto-persist reserve / youth trainer-controlled lineups for upcoming matches.
 ******************************************************/

class TrainerFormationAutoService {

	/**
	 * After a senior match finished: prepare next match lineups for teams with trainer control on.
	 */
	public static function onSeniorMatchCompleted(WebSoccer $websoccer, DbConnection $db, $homeTeamId, $guestTeamId) {
		$homeTeamId = (int) $homeTeamId;
		$guestTeamId = (int) $guestTeamId;
		if ($homeTeamId > 0) {
			self::ensureNextSeniorMatchForTeam($websoccer, $db, $homeTeamId);
		}
		if ($guestTeamId > 0) {
			self::ensureNextSeniorMatchForTeam($websoccer, $db, $guestTeamId);
		}
	}

	/**
	 * After a youth match finished.
	 */
	public static function onYouthMatchCompleted(WebSoccer $websoccer, DbConnection $db, $homeTeamId, $guestTeamId) {
		$homeTeamId = (int) $homeTeamId;
		$guestTeamId = (int) $guestTeamId;
		if ($homeTeamId > 0) {
			self::ensureNextYouthMatchForTeam($websoccer, $db, $homeTeamId);
		}
		if ($guestTeamId > 0) {
			self::ensureNextYouthMatchForTeam($websoccer, $db, $guestTeamId);
		}
	}

	public static function ensureNextSeniorMatchForTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !class_exists('FormationDataService') || !class_exists('MatchesDataService')) {
			return false;
		}
		$next = MatchesDataService::getNextMatch($websoccer, $db, $teamId);
		$matchId = (int) ($next['match_id'] ?? 0);
		if ($matchId < 1) {
			return false;
		}
		$isReserve = false;
		if (class_exists('ReserveTeamsDataService')) {
			try {
				$links = ReserveTeamsDataService::getLinkedClubsByClubId($db, $teamId);
				if ((int) ($links['reserve_club_id'] ?? 0) === $teamId) {
					$isReserve = true;
				}
			} catch (Exception $e) {
				// ignore
			}
		}
		if (!$isReserve) {
			return false;
		}
		return self::ensureSeniorMatch($websoccer, $db, $teamId, $matchId, true, false, null);
	}

	public static function ensureNextYouthMatchForTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !class_exists('YouthMatchesDataService')) {
			return false;
		}
		$next = YouthMatchesDataService::getNextYouthMatchForTeam($websoccer, $db, $teamId);
		$matchId = (int) ($next['match_id'] ?? 0);
		if ($matchId < 1) {
			return false;
		}
		return self::ensureYouthMatch($websoccer, $db, $teamId, $matchId, null);
	}

	/**
	 * Persist trainer lineup for a reserve/U19 senior match when checkbox mode is active.
	 *
	 * @param array|null $formation Optional in-memory formation from FormationModel (already prefilled).
	 */
	public static function ensureSeniorMatch(WebSoccer $websoccer, DbConnection $db, $teamId, $matchId, $isReserve, $isU19, ?I18n $i18n = null, ?array $formation = null) {
		$teamId = (int) $teamId;
		$matchId = (int) $matchId;
		if ($teamId < 1 || $matchId < 1 || (!$isReserve && !$isU19)) {
			return false;
		}
		if (!class_exists('FormationDataService') || !class_exists('SaveFormationController')) {
			return false;
		}
		FormationDataService::ensureBenchSchema($db);

		if (!self::isTrainerControlEnabledForSenior($db, $teamId, $matchId)) {
			return false;
		}

		$existing = FormationDataService::getFormationByTeamId($websoccer, $db, $teamId, $matchId);
		if (count($existing) && (int) ($existing['trainer_control'] ?? 0) === 1
			&& self::countFormationStarters($existing) >= 11) {
			return true;
		}

		if (is_array($formation) && self::countFormationStarters($formation) >= 11) {
			$formation['trainer_control'] = 1;
			return self::persistSeniorViaController($websoccer, $db, $i18n, $teamId, $matchId, $isReserve, $isU19, $formation);
		}

		$snap = FormationDataService::getAutosaveSnapshotFormationForTeamId($websoccer, $db, $teamId);
		if (count($snap) && self::countFormationStarters($snap) >= 11) {
			$snap['trainer_control'] = 1;
			return self::persistSeniorViaController($websoccer, $db, $i18n, $teamId, $matchId, $isReserve, $isU19, $snap);
		}

		return self::persistSeniorViaController($websoccer, $db, $i18n, $teamId, $matchId, $isReserve, $isU19, array('trainer_control' => 1));
	}

	public static function ensureYouthMatch(WebSoccer $websoccer, DbConnection $db, $teamId, $matchId, ?I18n $i18n = null, ?array $formation = null) {
		$teamId = (int) $teamId;
		$matchId = (int) $matchId;
		if ($teamId < 1 || $matchId < 1 || !class_exists('YouthMatchesDataService') || !class_exists('SaveYouthFormationController')) {
			return false;
		}
		YouthMatchesDataService::ensureYouthMatchTacticalSchema($db);

		$mode=(new StaffCenterService($db,$websoccer))->youthLineupMode($teamId);
		if ($mode==='auto') {
			return self::saveDelegatedYouthLineup($websoccer,$db,$teamId,$matchId,$i18n,false);
		}
		if ($mode!==null || !self::isTrainerControlEnabledForYouth($db, $teamId, $matchId)) {
			return false;
		}

		$c = $db->querySelect(
			'COUNT(*) AS cnt',
			'youthmatch_player',
			"match_id = %d AND team_id = %d AND state != 'Ersatzbank'",
			array($matchId, $teamId),
			1
		);
		$row = $c->fetch_array();
		$c->free();
		if ($row && (int) ($row['cnt'] ?? 0) >= 11) {
			$tcCol = self::getYouthTrainerControlColumn($db, $matchId, $teamId);
			if ($tcCol !== null && (int) $tcCol === 1) {
				return true;
			}
		}

		if (is_array($formation) && self::countFormationStarters($formation) >= 11) {
			return self::persistYouthViaController($websoccer, $db, $i18n, $teamId, $matchId, $formation);
		}

		$snap = FormationDataService::getYouthAutosaveSnapshotFormationForTeamId($websoccer, $db, $teamId);
		if (count($snap) && self::countFormationStarters($snap) >= 11) {
			$snap['trainer_control'] = 1;
			return self::persistYouthViaController($websoccer, $db, $i18n, $teamId, $matchId, $snap);
		}

		return self::persistYouthViaController($websoccer, $db, $i18n, $teamId, $matchId, array('trainer_control' => 1));
	}

	public static function ensureDelegatedYouthLineupAtKickoff(WebSoccer $websoccer, DbConnection $db, int $teamId, int $matchId): bool {
		if ((new StaffCenterService($db,$websoccer))->youthLineupMode($teamId)!=='auto') return false;
		return self::saveDelegatedYouthLineup($websoccer,$db,$teamId,$matchId,null,true);
	}

	private static function saveDelegatedYouthLineup(WebSoccer $websoccer, DbConnection $db, int $teamId, int $matchId,
		?I18n $i18n, bool $atKickoff): bool {
		try {
			$parameters=self::buildSeniorParameters([]);
			$parameters['matchid']=$matchId;
			$parameters['tactics_v2']='';
			$controller=new SaveYouthFormationController(self::resolveI18n($i18n),$websoccer,$db);
			return $controller->executeDelegatedLineup($parameters,$teamId,$atKickoff);
		} catch (Throwable $error) {
			error_log('Delegierte Jugendaufstellung für Verein '.$teamId.' und Spiel '.$matchId.': '.$error->getMessage());
			return false;
		}
	}

	public static function isTrainerControlEnabledForSenior(DbConnection $db, $teamId, $excludeMatchId = 0) {
		if (!class_exists('FormationDataService')) {
			return false;
		}
		return FormationDataService::getLastTrainerControlForVerein($db, (int) $teamId, (int) $excludeMatchId) === 1;
	}

	public static function isTrainerControlEnabledForYouth(DbConnection $db, $teamId, $excludeMatchId = 0) {
		if (!class_exists('YouthMatchesDataService')) {
			return false;
		}
		return YouthMatchesDataService::getLastYouthTrainerControlForTeam($db, (int) $teamId, (int) $excludeMatchId) === 1;
	}

	private static function resolveI18n(?I18n $i18n = null) {
		if ($i18n instanceof I18n) {
			return $i18n;
		}
		return I18n::getInstance(getSupportedLanguages());
	}

	private static function persistSeniorViaController(WebSoccer $websoccer, DbConnection $db, ?I18n $i18n, $teamId, $matchId, $isReserve, $isU19, array $formation) {
		$i18n = self::resolveI18n($i18n);
		$reqBackup = self::backupRequestKeys(array('page', 'id', 'reserve', 'nationalteam', 'action'));
		try {
			$_REQUEST['page'] = $isReserve ? 'reserve-formation' : ($isU19 ? 'nationalformation-u19' : 'formation');
			$_REQUEST['id'] = (string) $matchId;
			if ($isReserve) {
				$_REQUEST['reserve'] = '1';
			}
			if ($isU19) {
				$_REQUEST['nationalteam'] = 'u19';
			}
			$params = self::buildSeniorParameters($formation);
			$params['id'] = $matchId;
			$ctrl = new SaveFormationController($i18n, $websoccer, $db);
			$ctrl->executeAction($params);
			return true;
		} catch (Exception $e) {
			return false;
		} catch (Throwable $e) {
			return false;
		} finally {
			self::restoreRequestKeys($reqBackup);
		}
	}

	private static function persistYouthViaController(WebSoccer $websoccer, DbConnection $db, ?I18n $i18n, $teamId, $matchId, array $formation) {
		$i18n = self::resolveI18n($i18n);
		$reqBackup = self::backupRequestKeys(array('page', 'matchid', 'action'));
		try {
			$_REQUEST['page'] = 'youth-formation';
			$params = self::buildSeniorParameters($formation);
			$params['matchid'] = $matchId;
			$params['trainer_control'] = 1;
			$ctrl = new SaveYouthFormationController($i18n, $websoccer, $db);
			$ctrl->executeAction($params);
			return true;
		} catch (Exception $e) {
			return false;
		} catch (Throwable $e) {
			return false;
		} finally {
			self::restoreRequestKeys($reqBackup);
		}
	}

	private static function buildSeniorParameters(array $formation) {
		$params = array(
			'trainer_control' => 1,
			'setup' => isset($formation['setup']) ? (string) $formation['setup'] : '4-4-2-0-2-0',
			'offensive' => isset($formation['offensive']) ? (int) $formation['offensive'] : 60,
			'tactic_def' => isset($formation['tactic_def']) ? (string) $formation['tactic_def'] : 'deep_line',
			'tactic_mid' => isset($formation['tactic_mid']) ? (string) $formation['tactic_mid'] : 'short_passing',
			'tactic_att' => isset($formation['tactic_att']) ? (string) $formation['tactic_att'] : 'wings',
			'press_def' => isset($formation['press_def']) ? (int) $formation['press_def'] : 1,
			'press_mid' => isset($formation['press_mid']) ? (int) $formation['press_mid'] : 1,
			'press_att' => isset($formation['press_att']) ? (int) $formation['press_att'] : 1,
			'freekickplayer' => isset($formation['freekickplayer']) ? (int) $formation['freekickplayer'] : 0,
			'corner_left_player' => isset($formation['corner_left_player']) ? (int) $formation['corner_left_player'] : 0,
			'corner_right_player' => isset($formation['corner_right_player']) ? (int) $formation['corner_right_player'] : 0,
			'freekick_left_player' => isset($formation['freekick_left_player']) ? (int) $formation['freekick_left_player'] : 0,
			'freekick_right_player' => isset($formation['freekick_right_player']) ? (int) $formation['freekick_right_player'] : 0,
			'penalty_player' => isset($formation['penalty_player']) ? (int) $formation['penalty_player'] : 0,
		);
		if (isset($formation['formation_preset']) && strlen((string) $formation['formation_preset'])) {
			$params['formation_preset'] = (string) $formation['formation_preset'];
		}
		for ($i = 1; $i <= 11; $i++) {
			$params['player' . $i] = isset($formation['player' . $i]) ? (int) $formation['player' . $i] : 0;
			$params['player' . $i . '_pos'] = isset($formation['player' . $i . '_pos']) ? (string) $formation['player' . $i . '_pos'] : '';
		}
		for ($b = 1; $b <= 9; $b++) {
			$params['bench' . $b] = isset($formation['bench' . $b]) ? (int) $formation['bench' . $b] : 0;
		}
		for ($s = 1; $s <= 5; $s++) {
			$params['sub' . $s . '_out'] = isset($formation['sub' . $s . '_out']) ? (int) $formation['sub' . $s . '_out'] : 0;
			$params['sub' . $s . '_in'] = isset($formation['sub' . $s . '_in']) ? (int) $formation['sub' . $s . '_in'] : 0;
			$params['sub' . $s . '_minute'] = isset($formation['sub' . $s . '_minute']) ? (int) $formation['sub' . $s . '_minute'] : 0;
			$params['sub' . $s . '_condition'] = isset($formation['sub' . $s . '_condition']) ? (string) $formation['sub' . $s . '_condition'] : '';
			$params['sub' . $s . '_position'] = isset($formation['sub' . $s . '_position']) ? (string) $formation['sub' . $s . '_position'] : '';
		}
		return $params;
	}

	private static function countFormationStarters(array $formation) {
		if (class_exists('FormationDataService')) {
			return FormationDataService::countFormationStarters($formation);
		}
		$used = array();
		for ($i = 1; $i <= 11; $i++) {
			$pid = (int) ($formation['player' . $i] ?? 0);
			if ($pid > 0) {
				$used[$pid] = true;
			}
		}
		return count($used);
	}

	private static function getYouthTrainerControlColumn(DbConnection $db, $matchId, $teamId) {
		$res = $db->querySelect(
			'home_team_id, guest_team_id, home_trainer_control, guest_trainer_control',
			'youthmatch',
			'id = %d',
			(int) $matchId,
			1
		);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return null;
		}
		if ((int) ($row['home_team_id'] ?? 0) === (int) $teamId) {
			return (int) ($row['home_trainer_control'] ?? 0);
		}
		if ((int) ($row['guest_team_id'] ?? 0) === (int) $teamId) {
			return (int) ($row['guest_trainer_control'] ?? 0);
		}
		return null;
	}

	private static function backupRequestKeys(array $keys) {
		$backup = array();
		foreach ($keys as $key) {
			$backup[$key] = array_key_exists($key, $_REQUEST) ? $_REQUEST[$key] : null;
		}
		return $backup;
	}

	private static function restoreRequestKeys(array $backup) {
		foreach ($backup as $key => $value) {
			if ($value === null) {
				unset($_REQUEST[$key]);
			} else {
				$_REQUEST[$key] = $value;
			}
		}
	}
}
