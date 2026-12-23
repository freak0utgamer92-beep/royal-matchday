<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Data service for leagues
 */
class FormationDataService {
	const AUTOSAVE_SNAPSHOT_TEMPLATE = '__autosave_last_form';
	const AUTOSAVE_SNAPSHOT_TEMPLATE_LEGACY = '__autosave_last_formation';
	const AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX = '__autosave_last_form%';

	/** Public schema guard for callers that join optional formation extensions. */
	public static function hasFormationColumn(DbConnection $db, $columnName) {
		$columnName = (string) $columnName;
		if (!strlen($columnName)) {
			return false;
		}
		try {
			$sql = "SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS " .
				"WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'aufstellung' AND COLUMN_NAME = '" . $db->connection->real_escape_string($columnName) . "'";
			$res = @$db->connection->query($sql);
			if (!$res) {
				return false;
			}
			$row = $res->fetch_array();
			$res->free();
			return ((int) ($row['cnt'] ?? 0)) > 0;
		} catch (\Throwable $e) {
			return false;
		}
	}

	public static function ensureBenchSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		// Backward compatibility for installations that still have only ersatz1..ersatz5.
		for ($benchNo = 6; $benchNo <= 9; $benchNo++) {
			$column = 'ersatz' . $benchNo;
			if (!self::hasFormationColumn($db, $column)) {
				$afterColumn = 'ersatz' . ($benchNo - 1);
				@$db->connection->query("ALTER TABLE `aufstellung` ADD COLUMN `" . $column . "` int(10) DEFAULT NULL AFTER `" . $afterColumn . "`");
			}
		}
		if (!self::hasFormationColumn($db, 'trainer_control')) {
			@$db->connection->query("ALTER TABLE `aufstellung` ADD COLUMN `trainer_control` tinyint(1) NOT NULL DEFAULT 0 AFTER `press_att`");
		}
		self::ensureMatchBehaviorSchema($db);
		self::ensureCornerSchema($db);
		self::ensureSetPieceSchema($db);
	}

	/** Stores structural behaviour separately from line tactics and strength. */
	public static function ensureMatchBehaviorSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$columns = array(
			'tempo' => "varchar(12) NOT NULL DEFAULT 'normal'",
			'buildup_risk' => "varchar(12) NOT NULL DEFAULT 'balanced'",
			'defensive_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
			'attacking_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
			'attack_focus' => "varchar(12) NOT NULL DEFAULT 'balanced'",
			'management_lead' => "varchar(12) NOT NULL DEFAULT 'planned'",
			'management_trailing_70' => "varchar(12) NOT NULL DEFAULT 'planned'",
			'management_trailing_85' => "varchar(12) NOT NULL DEFAULT 'planned'",
		);
		foreach ($columns as $column => $definition) {
			if (!self::hasFormationColumn($db, $column)) {
				@$db->connection->query("ALTER TABLE `aufstellung` ADD COLUMN `" . $column . "` " . $definition . " AFTER `press_att`");
			}
		}
	}

	public static function ensureCornerSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!self::hasFormationColumn($db, 'corner_attack')) {
			@$db->connection->query("ALTER TABLE `aufstellung` ADD COLUMN `corner_attack` varchar(24) NOT NULL DEFAULT 'standard_cross' AFTER `press_att`");
		}
		if (!self::hasFormationColumn($db, 'corner_defend')) {
			@$db->connection->query("ALTER TABLE `aufstellung` ADD COLUMN `corner_defend` varchar(24) NOT NULL DEFAULT 'mixed' AFTER `corner_attack`");
		}
	}

	public static function ensureSetPieceSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!self::hasFormationColumn($db, 'corner_left_player')) {
			@$db->connection->query("ALTER TABLE `aufstellung` ADD COLUMN `corner_left_player` int(10) DEFAULT NULL AFTER `freekickplayer`");
		}
		if (!self::hasFormationColumn($db, 'corner_right_player')) {
			@$db->connection->query("ALTER TABLE `aufstellung` ADD COLUMN `corner_right_player` int(10) DEFAULT NULL AFTER `corner_left_player`");
		}
		if (!self::hasFormationColumn($db, 'freekick_left_player')) {
			@$db->connection->query("ALTER TABLE `aufstellung` ADD COLUMN `freekick_left_player` int(10) DEFAULT NULL AFTER `corner_right_player`");
		}
		if (!self::hasFormationColumn($db, 'freekick_right_player')) {
			@$db->connection->query("ALTER TABLE `aufstellung` ADD COLUMN `freekick_right_player` int(10) DEFAULT NULL AFTER `freekick_left_player`");
		}
		if (!self::hasFormationColumn($db, 'penalty_player')) {
			@$db->connection->query("ALTER TABLE `aufstellung` ADD COLUMN `penalty_player` int(10) DEFAULT NULL AFTER `freekick_right_player`");
		}
	}

	/**
	 * Provides a previously saved formation of the specified team and match.
	 *
	 * @param WebSoccer $websoccer Application context
	 * @param DbConnection $db DB connection
	 * @param int $teamId ID of team.
	 * @param int $matchId ID of match
	 * @return array previously set formation.
	 */
	public static function getFormationByTeamId(WebSoccer $websoccer, DbConnection $db, $teamId, $matchId) {
		$whereCondition = 'verein_id = %d AND match_id = %d';
		$parameters = array($teamId, $matchId);

		return self::_getFormationByCondition($websoccer, $db, $whereCondition, $parameters);
	}

	/**
	 * Returns the most recently saved match-specific formation for a team.
	 * This is used as default base for new upcoming matches.
	 *
	 * Templates are excluded (match_id IS NULL).
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param int $teamId
	 * @return array
	 */
	public static function getLastFormationForTeamId(WebSoccer $websoccer, DbConnection $db, $teamId) {
		// Stable ordering: if multiple saves share the same timestamp second,
		// prefer the newest row by id.
		$whereCondition = 'verein_id = %d AND match_id IS NOT NULL ORDER BY datum DESC, id DESC';
		$parameters = array($teamId);
		return self::_getFormationByCondition($websoccer, $db, $whereCondition, $parameters);
	}

	/**
	 * Returns last saved match-specific formation that actually contains XI players.
	 * Useful fallback when current match has an existing but empty formation row.
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param int $teamId
	 * @param int $excludeMatchId Optional match id to ignore.
	 * @return array
	 */
	public static function getLastUsableFormationForTeamId(WebSoccer $websoccer, DbConnection $db, $teamId, $excludeMatchId = 0) {
		$starterWhere = array();
		for ($i = 1; $i <= 11; $i++) {
			$starterWhere[] = 'COALESCE(spieler' . $i . ', 0) > 0';
		}
		$whereCondition = 'verein_id = %d AND match_id IS NOT NULL';
		$parameters = array((int) $teamId);
		$excludeMatchId = (int) $excludeMatchId;
		if ($excludeMatchId > 0) {
			$whereCondition .= ' AND match_id != %d';
			$parameters[] = $excludeMatchId;
		}
		$whereCondition .= ' AND (' . implode(' OR ', $starterWhere) . ') ORDER BY datum DESC, id DESC';
		return self::_getFormationByCondition($websoccer, $db, $whereCondition, $parameters);
	}

	/**
	 * Returns the latest autosaved fallback formation (independent from match rows/FK).
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param int $teamId
	 * @return array
	 */
	public static function getAutosaveSnapshotFormationForTeamId(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$whereCondition = "verein_id = %d AND match_id IS NULL AND (templatename = '%s' OR templatename = '%s' OR templatename LIKE '%s') ORDER BY datum DESC, id DESC";
		$parameters = array((int) $teamId, self::AUTOSAVE_SNAPSHOT_TEMPLATE, self::AUTOSAVE_SNAPSHOT_TEMPLATE_LEGACY, self::AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX);
		return self::_getFormationByCondition($websoccer, $db, $whereCondition, $parameters);
	}

	/**
	 * Youth trainer autosave snapshot (match_id IS NULL, templatename __autosave_last_form_y*).
	 */
	public static function getYouthAutosaveSnapshotFormationForTeamId(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$prefix = '__autosave_last_form_y%';
		$whereCondition = "verein_id = %d AND match_id IS NULL AND templatename LIKE '%s' ORDER BY datum DESC, id DESC";
		$parameters = array((int) $teamId, $prefix);
		return self::_getFormationByCondition($websoccer, $db, $whereCondition, $parameters);
	}

	/**
	 * Quick check whether a loaded formation has at least one starter.
	 *
	 * @param array $formation
	 * @return bool
	 */
	public static function hasAnyStarter(array $formation) {
		for ($i = 1; $i <= 11; $i++) {
			$key = 'player' . $i;
			if (isset($formation[$key]) && (int) $formation[$key] > 0) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Provides a previously saved formation as template.
	 *
	 * @param WebSoccer $websoccer Application context
	 * @param DbConnection $db DB connection
	 * @param int $teamId ID of team.
	 * @param int $templateId ID of template (formation)
	 * @return array formation.
	 */
	public static function getFormationByTemplateId(WebSoccer $websoccer, DbConnection $db, $teamId, $templateId) {
		$whereCondition = 'id = %d AND verein_id = %d';
		$parameters = array($templateId, $teamId);
		return self::_getFormationByCondition($websoccer, $db, $whereCondition, $parameters);
	}

	private static function _getFormationByCondition(WebSoccer $websoccer, DbConnection $db, $whereCondition, $parameters) {
		self::ensureBenchSchema($db);
		$fromTable = 'aufstellung';

		// select
		$columns['id'] = 'id';
        if(self::hasFormationColumn($db,'tactics_v2'))$columns['tactics_v2']='tactics_v2';
		$columns['offensive'] = 'offensive';
		$columns['setup'] = 'setup';
		$columns['longpasses'] = 'longpasses';
		$columns['counterattacks'] = 'counterattacks';
		$columns['freekickplayer'] = 'freekickplayer';
		$columns['corner_left_player'] = 'corner_left_player';
		$columns['corner_right_player'] = 'corner_right_player';
		$columns['freekick_left_player'] = 'freekick_left_player';
		$columns['freekick_right_player'] = 'freekick_right_player';
		$columns['penalty_player'] = 'penalty_player';
		$columns['formation_preset'] = 'formation_preset';
		$columns['tactic_def'] = 'tactic_def';
		$columns['tactic_mid'] = 'tactic_mid';
		$columns['tactic_att'] = 'tactic_att';
		$columns['press_def'] = 'press_def';
		$columns['press_mid'] = 'press_mid';
		$columns['press_att'] = 'press_att';
		// A production installation may block runtime DDL. Never select a new
		// behaviour column before its SQL migration has actually been applied.
		$behaviorDefaults = array(
			'tempo' => 'normal', 'buildup_risk' => 'balanced',
			'defensive_width' => 'normal', 'attacking_width' => 'normal', 'attack_focus' => 'balanced',
			'management_lead' => 'planned', 'management_trailing_70' => 'planned',
			'management_trailing_85' => 'planned'
		);
		foreach ($behaviorDefaults as $behaviorColumn => $defaultValue) {
			if (self::hasFormationColumn($db, $behaviorColumn)) {
				$columns[$behaviorColumn] = $behaviorColumn;
			}
		}
		$columns['trainer_control'] = 'trainer_control';
		$columns['corner_attack'] = 'corner_attack';
		$columns['corner_defend'] = 'corner_defend';

		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$columns['spieler' . $playerNo] = 'player' . $playerNo;
			$columns['spieler' . $playerNo . '_position'] = 'player' . $playerNo . '_pos';
		}

		for ($playerNo = 1; $playerNo <= 9; $playerNo++) {
			$columns['ersatz' . $playerNo] = 'bench' . $playerNo;
		}

		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$columns['w'. $subNo . '_raus'] = 'sub' . $subNo .'_out';
			$columns['w'. $subNo . '_rein'] = 'sub' . $subNo .'_in';
			$columns['w'. $subNo . '_minute'] = 'sub' . $subNo .'_minute';
			$columns['w'. $subNo . '_condition'] = 'sub' . $subNo .'_condition';
			$columns['w'. $subNo . '_position'] = 'sub' . $subNo .'_position';
		}

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, 1);
		$formation = $result->fetch_array();
		if (!$formation) {
			$formation = array();
		}
		$result->free();
		foreach ($behaviorDefaults as $behaviorColumn => $defaultValue) {
			if (!isset($formation[$behaviorColumn]) || !strlen((string) $formation[$behaviorColumn])) {
				$formation[$behaviorColumn] = $defaultValue;
			}
		}

		if (count($formation)) {
			for ($i = 1; $i <= 11; $i++) {
				$key = 'player' . $i . '_pos';
				if (isset($formation[$key])) {
					$formation[$key] = self::normalizeStoredPositionCodeForUi($formation[$key]);
				}
			}
			for ($s = 1; $s <= 5; $s++) {
				$key = 'sub' . $s . '_position';
				if (isset($formation[$key])) {
					$formation[$key] = self::normalizeStoredPositionCodeForUi($formation[$key]);
				}
			}
		}

		return $formation;
	}

	/**
	 * Maps legacy / display aliases (LA/RA) to pitch/CSS codes (LS/RS) for hidden fields and JS.
	 */
	public static function normalizeStoredPositionCodeForUi($value) {
		$value = trim((string) $value);
		if (!strlen($value)) {
			return '';
		}
		$short = trim(explode('.', $value)[0]);
		if ($short === 'LA') {
			$short = 'LS';
		} elseif ($short === 'RA') {
			$short = 'RS';
		}
		return $short;
	}

	/**
	 * Provides a proposal for a formation, considering the specified formation setup and sort column.
	 *
	 * @param WebSoccer $websoccer Application Conttext
	 * @param DbConnection $db DB connection
	 * @param int $teamId ID of team
	 * @param int $setupDefense number of players in defense
	 * @param int $setupDM number of players in defensive midfield
	 * @param int $setupMidfield number of players in midfield
	 * @param int $setupOM number of players in offensive midfield
	 * @param int $setupStriker number of players in forward area (center forward only)
	 * @param int $setupOutsideforward number of outside forwards
	 * @param int $sortColumn DB sort column name
	 * @param string $sortDirection ASC|DESC (sort direction)
	 * @param boolean $isNationalteam TRUE if team is a national team.
	 * @param string $presetId optional formation preset for unambiguous slot assignment.
	 * @return array array of players. Each player is an array with keys {id, position}.
	 */
	public static function getFormationProposalForTeamId(WebSoccer $websoccer, DbConnection $db, $teamId, $setupDefense,
			$setupDM, $setupMidfield, $setupOM, $setupStriker, $setupOutsideforward, $sortColumn, $sortDirection = 'DESC',
			$isNationalteam = FALSE, $isCupMatch = FALSE, $presetId = '') {

		$columns = 'id,position,position_main,position_second,position_third';

		if (!$isNationalteam) {
			$fromTable = 'spieler';
			$blockedColumn = $isCupMatch ? 'gesperrt_cups' : 'gesperrt';
			$whereCondition = 'verein_id = %d AND ' . $blockedColumn . ' = 0 AND verletzt = 0 AND status = 1';
		} else {
			$fromTable = 'spieler AS P';
			$fromTable .= ' INNER JOIN nationalplayer AS NP ON NP.player_id = P.id';
			$whereCondition = "NP.team_id = %d AND gesperrt_nationalteam = 0 AND verletzt = 0 AND status = 1";
		}

		$whereCondition .=	' ORDER BY '. $sortColumn . ' ' . $sortDirection;
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $teamId);

		// determine open positions
		$openPositions['T'] = 1;

		// defense positions
		if ($setupDefense < 4) {
			$openPositions['IV'] = $setupDefense;
			$openPositions['LV'] = 0;
			$openPositions['RV'] = 0;
		} else {
			$openPositions['LV'] = 1;
			$openPositions['RV'] = 1;
			$openPositions['IV'] = $setupDefense - 2;
		}

		// defensive midfield positions
		$openPositions['DM'] = $setupDM;
		$openPositions['OM'] = $setupOM;

		// midfield positions
		if ($setupMidfield == 1) {
			$openPositions['ZM'] = 1;
		} else if ($setupMidfield == 2) {
			// 4-2-4 plays with a central double pivot, not with wingers. The
			// numeric setup alone used to fall through to LM/RM here, causing
			// auto lineups to ignore both ZM slots.
			$isFourTwoFour = ((string) $presetId === 'f424') || (
				(int) $setupDefense === 4 && (int) $setupDM === 0 && (int) $setupOM === 0
				&& (int) $setupStriker === 2 && (int) $setupOutsideforward === 2
			);
			if ($isFourTwoFour) {
				$openPositions['LM'] = 0;
				$openPositions['ZM'] = 2;
				$openPositions['RM'] = 0;
			} else {
				$openPositions['LM'] = 1;
				$openPositions['RM'] = 1;
			}
		} else if ($setupMidfield == 3) {
			$openPositions['LM'] = 1;
			$openPositions['ZM'] = 1;
			$openPositions['RM'] = 1;
		} else if ($setupMidfield >= 4) {
			$openPositions['LM'] = 1;
			$openPositions['ZM'] = $setupMidfield - 2;
			$openPositions['RM'] = 1;
		} else {
			$openPositions['LM'] = 0;
			$openPositions['ZM'] = 0;
			$openPositions['RM'] = 0;
		}

		// strikers
		$openPositions['MS'] = $setupStriker;

		// outside forward
		$openPositions['LS'] = (int) ceil($setupOutsideforward / 2);
		$openPositions['RS'] = (int) floor($setupOutsideforward / 2);

		$players = array();
		$unusedPlayers = array();
		$fallbackPlayers = array();
		$hasNaturalKeeper = false;
		while ($player = $result->fetch_array()) {
			$isNaturalKeeper=($player['position']??'')==='Torwart' || self::normalizeCoachSlotCode((string)($player['position_main']??''))==='T';
			if($isNaturalKeeper) {
				$hasNaturalKeeper=true;
				$player['position_main']='T';$player['position_second']='';$player['position_third']='';
			}

			$added = FALSE;

			// handle players without main position (all-rounder)
			if (!strlen($player['position_main'])) {

				if ($player['position'] == 'Torwart') {
					$possiblePositions = array('T');
				} elseif ($player['position'] == 'Abwehr') {
					$possiblePositions = array('LV', 'IV', 'RV');
				} elseif ($player['position'] == 'Mittelfeld') {
					$possiblePositions = array('RM', 'ZM', 'LM', 'RM', 'DM', 'OM');
				} else {
					$possiblePositions = array('LS', 'MS', 'RS');
				}

				foreach($possiblePositions as $possiblePosition) {
					if ($openPositions[$possiblePosition]) {
						$openPositions[$possiblePosition] = $openPositions[$possiblePosition] - 1;
						$players[] = array('id' => $player['id'], 'position' => $possiblePosition);
						$added = TRUE;
						break;
					}
				}

				// add at main position
			} elseif (strlen($player['position_main']) && isset($openPositions[$player['position_main']]) && $openPositions[$player['position_main']]) {
				$openPositions[$player['position_main']] = $openPositions[$player['position_main']] - 1;
				$players[] = array('id' => $player['id'], 'position' => $player['position_main']);
				$added = TRUE;
			}

			// Remember every unplaced player for a second pass. The second pass also
			// handles automatic LM↔LS and RM↔RS coverage without a stored secondary position.
			if (!$added) {
				$fallbackPlayers[] = $player;
				$unusedPlayers[] = $player;
			}

		}
		$result->free();

		// There might not be enough players with matching main positions. First use exact
		// positions, then the automatic wide-midfield/wide-attacker counterpart.
		// (numeric for-loop over $unusedPlayers was broken after unset(): sparse keys ⇒ positions like DM skipped)
		foreach ($openPositions as $position => $requiredPlayers) {
			$needLeft = (int) $requiredPlayers;
			while ($needLeft > 0) {
				$matchedIdx = null;
				$chosenCode = '';
				foreach (array(false, true) as $allowEquivalent) {
					foreach ($unusedPlayers as $idx => $uRow) {
						$isKeeper=($uRow['position']??'')==='Torwart' || self::normalizeCoachSlotCode((string)($uRow['position_main']??''))==='T';
						if((self::normalizeCoachSlotCode($position)==='T')!==$isKeeper)continue;
						foreach (array('position_main', 'position_second', 'position_third') as $positionKey) {
							$candidate = self::normalizeCoachSlotCode(isset($uRow[$positionKey]) ? (string) $uRow[$positionKey] : '');
							if (!strlen($candidate)) {
								continue;
							}
							if ((!$allowEquivalent && $candidate === self::normalizeCoachSlotCode($position))
								|| ($allowEquivalent && self::areFormationPositionsCompatible($candidate, $position))) {
								$matchedIdx = $idx;
								break 3;
							}
						}
					}
				}
				if ($matchedIdx === null) {
					break;
				}
				$players[] = array(
					'id' => (int) $unusedPlayers[$matchedIdx]['id'],
					'position' => $position
				);
				$openPositions[$position] = max(0, (int) $openPositions[$position] - 1);
				unset($unusedPlayers[$matchedIdx]);
				$needLeft--;
			}
		}

		// Final fallback: fill still-open slots with strongest remaining selectable players,
		// even when they don't have matching secondary positions.
		$usedIds = array();
		foreach ($players as $p) {
			$usedIds[(int) $p['id']] = true;
		}
		foreach ($openPositions as $position => $requiredPlayers) {
			$needLeft = (int) $requiredPlayers;
			while ($needLeft > 0) {
				$matchedIdx = null;
				foreach ($fallbackPlayers as $idx => $fp) {
					$pid = (int) ($fp['id'] ?? 0);
					$isKeeper = ($fp['position'] ?? '') === 'Torwart'
						|| self::normalizeCoachSlotCode((string) ($fp['position_main'] ?? '')) === 'T';
					$keeperSlot=self::normalizeCoachSlotCode($position)==='T';
					if(($isKeeper && !$keeperSlot) || ($keeperSlot && !$isKeeper && $hasNaturalKeeper))continue;
					if ($pid > 0 && !isset($usedIds[$pid])) {
						$matchedIdx = $idx;
						break;
					}
				}
				if ($matchedIdx === null) {
					break;
				}
				$pid = (int) $fallbackPlayers[$matchedIdx]['id'];
				$players[] = array('id' => $pid, 'position' => (string) $position);
				$usedIds[$pid] = true;
				unset($fallbackPlayers[$matchedIdx]);
				$needLeft--;
			}
		}

		return $players;
	}

	/**
	 * Last saved trainer_control (0/1) for match formations of this club.
	 * Used so the Reserve checkbox stays on for new matches until the user turns it off.
	 *
	 * @param int $excludeMatchId If set, ignores rows for this match (avoids a fresh/empty row for the
	 *        upcoming match shadowing an older save with trainer_control = 1 when deciding Büro-Ampel / dropdown).
	 */
	public static function getLastTrainerControlForVerein(DbConnection $db, $vereinId, $excludeMatchId = 0) {
		$vereinId = (int) $vereinId;
		$excludeMatchId = (int) $excludeMatchId;
		if ($vereinId < 1) {
			return 0;
		}
		$where = 'verein_id = %d AND match_id IS NOT NULL';
		$params = array($vereinId);
		if ($excludeMatchId > 0) {
			$where .= ' AND match_id != %d';
			$params[] = $excludeMatchId;
		}
		$where .= ' ORDER BY trainer_control DESC, datum DESC, id DESC';
		$result = $db->querySelect(
			'trainer_control',
			'aufstellung',
			$where,
			$params,
			1
		);
		$row = $result->fetch_array();
		$result->free();
		if ($row && isset($row['trainer_control'])) {
			return ((int) $row['trainer_control'] === 1) ? 1 : 0;
		}
		return 0;
	}

	/**
	 * Up to 5 bench↔XI substitutions for trainer automations (pro/reserve/youth).
	 *
	 * @param array $parameters request/save payload (player*, bench*, sub*)
	 * @param array $playersById player id => row (w_staerke or strength; optional position_main)
	 */
	public static function applyTrainerSubstitutionProposal(array &$parameters, array $playersById, $isYouth = false) {
		$normalizePos = function ($pos) {
			$p = strtoupper(trim((string) $pos));
			if ($p === '') {
				return '';
			}
			$p = explode('.', $p)[0];
			$p = trim((string) $p);
			if ($p === 'LA') {
				return 'LS';
			}
			if ($p === 'RA') {
				return 'RS';
			}
			return $p;
		};
		$playerPosSet = function ($row) use ($normalizePos) {
			$set = array();
			foreach (array('position_main', 'position_second', 'position_third') as $k) {
				$p = $normalizePos(isset($row[$k]) ? $row[$k] : '');
				if ($p !== '' && !in_array($p, $set, true)) {
					$set[] = $p;
				}
			}
			return $set;
		};
		$bench = array();
		for ($b = 1; $b <= 9; $b++) {
			$id = isset($parameters['bench' . $b]) ? (int) $parameters['bench' . $b] : 0;
			if ($id > 0) {
				$bench[] = $id;
			}
		}
		$starters = array();
		for ($i = 1; $i <= 11; $i++) {
			$id = isset($parameters['player' . $i]) ? (int) $parameters['player' . $i] : 0;
			if ($id <= 0) {
				continue;
			}
			$pos = isset($parameters['player' . $i . '_pos']) ? trim((string) $parameters['player' . $i . '_pos']) : '';
			$posShort = trim(explode('.', $pos)[0]);
			if ($posShort === 'LA') {
				$posShort = 'LS';
			}
			if ($posShort === 'RA') {
				$posShort = 'RS';
			}
			if ($posShort === 'T' || $posShort === '') {
				continue;
			}
			$starters[] = array(
				'id' => $id,
				'pos' => $posShort,
				'score' => self::getCoachPlayerReplacementScore(isset($playersById[$id]) ? $playersById[$id] : array(), $isYouth)
			);
		}
		usort($starters, function ($a, $b) {
			if ($a['score'] === $b['score']) {
				return $a['id'] <=> $b['id'];
			}
			return ($a['score'] < $b['score']) ? -1 : 1;
		});
		$benchCandidates = array();
		foreach ($bench as $id) {
			$row = isset($playersById[$id]) ? $playersById[$id] : array();
			$mainPos = $normalizePos(isset($row['position_main']) ? $row['position_main'] : '');
			// Auto-subs should not replace outfield players with goalkeepers.
			// (GK↔GK auto-sub is not planned by this helper because starters list excludes T.)
			if ($mainPos === 'T') {
				continue;
			}
			$benchCandidates[] = array(
				'id' => $id,
				'score' => self::getCoachPlayerSubstitutionScore($row, $isYouth),
			);
		}
		usort($benchCandidates, function ($a, $b) {
			if ($a['score'] === $b['score']) {
				return $a['id'] <=> $b['id'];
			}
			return ($a['score'] > $b['score']) ? -1 : 1;
		});
		$minutes = array(58, 64, 71, 78, 85);
		$conds = array('', 'Tie', '', 'Deficit', 'Tie');
		for ($s = 1; $s <= 5; $s++) {
			$parameters['sub' . $s . '_out'] = '';
			$parameters['sub' . $s . '_in'] = '';
			$parameters['sub' . $s . '_minute'] = '';
			$parameters['sub' . $s . '_condition'] = '';
			$parameters['sub' . $s . '_position'] = '';
		}
		$n = min(5, count($benchCandidates), count($starters));
		$usedOutIds = array();
		for ($s = 1; $s <= $n; $s++) {
			$inId = $benchCandidates[$s - 1]['id'];
			$inRow = isset($playersById[$inId]) ? $playersById[$inId] : array();
			$inPosSet = $playerPosSet($inRow);
			$inMain = $normalizePos(isset($inRow['position_main']) ? $inRow['position_main'] : '');
			$outSlot = null;
			// 1) strict position-for-position: same slot as incoming main/secondary/third position.
			foreach ($starters as $st) {
				if (isset($usedOutIds[$st['id']])) {
					continue;
				}
				if ((int) $st['id'] === (int) $inId) {
					continue;
				}
				if (count($inPosSet) && in_array((string) $st['pos'], $inPosSet, true)) {
					$outSlot = $st;
					break;
				}
			}
			// 2) fallback to same main position (if we had no full position-set match above).
			if ($outSlot === null && $inMain !== '') {
				foreach ($starters as $st) {
					if (isset($usedOutIds[$st['id']]) || (int) $st['id'] === (int) $inId) {
						continue;
					}
					if ((string) $st['pos'] === $inMain) {
						$outSlot = $st;
						break;
					}
				}
			}
			// 3) wide midfielders and wide attackers can replace each other,
			// even when no explicit secondary position exists.
			if ($outSlot === null && count($inPosSet)) {
				foreach ($starters as $st) {
					if (isset($usedOutIds[$st['id']]) || (int) $st['id'] === (int) $inId) {
						continue;
					}
					foreach ($inPosSet as $inPos) {
						if (self::areFormationPositionsCompatible($inPos, (string) $st['pos'])) {
							$outSlot = $st;
							break 2;
						}
					}
				}
			}
			// 4) final fallback: choose weakest non-goalkeeper starter.
			if ($outSlot === null) {
				foreach ($starters as $st) {
					if (isset($usedOutIds[$st['id']])) {
						continue;
					}
					if ((int) $st['id'] === (int) $inId) {
						continue;
					}
					$outSlot = $st;
					break;
				}
			}
			if ($outSlot === null) {
				break;
			}
			$usedOutIds[$outSlot['id']] = 1;
			$parameters['sub' . $s . '_out'] = (string) $outSlot['id'];
			$parameters['sub' . $s . '_in'] = (string) $inId;
			$parameters['sub' . $s . '_minute'] = (string) $minutes[$s - 1];
			$parameters['sub' . $s . '_condition'] = $conds[$s - 1];
			$inPos = $inMain;
			if ($inPos === 'T') {
				$inPos = '';
			}
			if (!strlen($inPos)) {
				$inPos = $outSlot['pos'];
			}
			$allowed = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
			if (!in_array($inPos, $allowed, true)) {
				$inPos = 'ZM';
			}
			$parameters['sub' . $s . '_position'] = $inPos;
		}
	}

	public static function getCoachPlayerSelectionScore(array $player, $isYouth = false) {
		$strength = (int) ($player['strength'] ?? $player['w_staerke'] ?? 0);
		$potential = (int) ($player['potenzial'] ?? $player['player_potenzial'] ?? 0);
		if ($potential <= 0) {
			$potential = $strength;
		}
		$formRating = (float) ($player['form_rating'] ?? $player['player_form_rating'] ?? 0.0);
		$talentFactor = (float) ($player['talent_factor'] ?? $player['player_talent_factor'] ?? 1.0);
		$potentialWeight = $isYouth ? 0.45 : 0.25;
		$formBonus = max(-1.0, min(1.0, $formRating)) * 12.0;
		$talentBonus = max(0.0, $talentFactor - 1.0) * 5.0;
		$matchBonus = (float) ($player['coach_match_bonus'] ?? 0);
		return $strength + ($potential * $potentialWeight) + $formBonus + $talentBonus + $matchBonus;
	}

	public static function getCoachPlayerSubstitutionScore(array $player, $isYouth = false) {
		return self::getCoachPlayerSelectionScore($player, $isYouth);
	}

	public static function getCoachPlayerReplacementScore(array $player, $isYouth = false) {
		$score = self::getCoachPlayerSelectionScore($player, $isYouth);
		$strength = (int) ($player['strength'] ?? $player['w_staerke'] ?? 0);
		return $score - ($strength * 0.2);
	}

	public static function sortFormationProposalByPlayerScore(array $players, array $playersById, $isYouth = false) {
		usort($players, function ($a, $b) use ($playersById, $isYouth) {
			$scoreA = isset($playersById[$a['id']]) ? self::getCoachPlayerSelectionScore($playersById[$a['id']], $isYouth) : 0;
			$scoreB = isset($playersById[$b['id']]) ? self::getCoachPlayerSelectionScore($playersById[$b['id']], $isYouth) : 0;
			if ($scoreA === $scoreB) {
				return $a['id'] <=> $b['id'];
			}
			return ($scoreA > $scoreB) ? -1 : 1;
		});
		return $players;
	}

	/**
	 * Eingriff-Vorlagen: feste Slots <code>L1:</code>… <code>L3:</code> im Feld <code>templatename</code> (max. 24 Zeichen).
	 *
	 * @param int $slot 1–3
	 * @param string $label Anzeigename (wird bereinigt/gekürzt)
	 * @return string z. B. <code>L2:Druck</code>
	 */
	/**
	 * SQL fragment: template rows are not bound to a match (NULL or legacy 0).
	 */
	public static function sqlGlobalTemplateMatchCondition() {
		return '(match_id IS NULL OR match_id = 0)';
	}

	public static function liveInterventionTemplateLabel($slot, $label) {
		$slot = max(1, min(3, (int) $slot));
		$label = trim((string) $label);
		if (function_exists('preg_replace')) {
			$label = preg_replace('/[^\p{L}\p{N} _\.\-]/u', '', $label);
		} else {
			$label = preg_replace('/[^a-zA-Z0-9 _\.\-]/', '', $label);
		}
		if ($label === '') {
			$label = 'S' . (string) $slot;
		}
		$prefix = 'L' . (string) $slot . ':';
		$maxName = 24 - strlen($prefix);
		if ($maxName < 1) {
			return substr($prefix, 0, 24);
		}
		if (function_exists('mb_substr')) {
			return $prefix . mb_substr($label, 0, $maxName, 'UTF-8');
		}
		return $prefix . substr($label, 0, $maxName);
	}

	/**
	 * Gespeicherte Eingriff-Vorlagen (je Slot höchste id).
	 *
	 * @return array<int,array<string,mixed>> Einträge: id, slot, name
	 */
	/**
	 * Anzahl gesetzter Startelf-Spieler (player1 … player11).
	 */
	public static function countFormationStarters(array $formation) {
		$used = array();
		for ($i = 1; $i <= 11; $i++) {
			$pid = (int) ($formation['player' . $i] ?? 0);
			if ($pid > 0) {
				$used[$pid] = true;
			}
		}
		return count($used);
	}

	/**
	 * Entfernt leere, unzulässige und doppelte Startelf-Slots vor einer Reparatur.
	 */
	public static function sanitizeFormationStarters(array &$formation, array $allowedPlayerIds = array()) {
		$used = array();
		$restrict = count($allowedPlayerIds) > 0;
		for ($i = 1; $i <= 11; $i++) {
			$key = 'player' . $i;
			$pid = (int) ($formation[$key] ?? 0);
			if ($pid < 1 || ($restrict && !isset($allowedPlayerIds[$pid])) || isset($used[$pid])) {
				$formation[$key] = 0;
				$formation[$key . '_pos'] = '';
				continue;
			}
			$used[$pid] = true;
		}
	}

	/**
	 * LA/RA → LS/RS für Slot-Matching (UI zeigt LA/RA, DB-Felder nutzen oft LS/RS).
	 */
	public static function normalizeCoachSlotCode($code) {
		$code = strtoupper(trim((string) $code));
		$code = trim((string) explode('.', $code)[0]);
		if ($code === 'LA') {
			return 'LS';
		}
		if ($code === 'RA') {
			return 'RS';
		}
		return $code;
	}

	/**
	 * Wide midfielders and wide attackers are reciprocal formation positions.
	 * LA/RA are normalized to LS/RS before comparing.
	 */
	public static function areFormationPositionsCompatible($first, $second) {
		$first = self::normalizeCoachSlotCode($first);
		$second = self::normalizeCoachSlotCode($second);
		if (!strlen($first) || !strlen($second)) {
			return false;
		}
		if ($first === $second) {
			return true;
		}
		return (in_array($first, array('LM', 'LS'), true) && in_array($second, array('LM', 'LS'), true))
			|| (in_array($first, array('RM', 'RS'), true) && in_array($second, array('RM', 'RS'), true));
	}

	public static function coachCoarseLaneForSlot($slotCode) {
		$slotCode = self::normalizeCoachSlotCode($slotCode);
		if ($slotCode === 'T') {
			return 'goalkeeper';
		}
		if (in_array($slotCode, array('LV', 'IV', 'RV'), true)) {
			return 'defense';
		}
		if (in_array($slotCode, array('LM', 'DM', 'ZM', 'OM', 'RM'), true)) {
			return 'midfield';
		}
		return 'striker';
	}

	private static function normalizeCoachLanePosition($lane) {
		$lane = strtolower(trim((string) $lane));
		if ($lane === 'torwart' || $lane === 'goaly' || $lane === 'goalkeeper') {
			return 'goalkeeper';
		}
		if ($lane === 'abwehr' || $lane === 'defense' || $lane === 'verteidigung') {
			return 'defense';
		}
		if ($lane === 'mittelfeld' || $lane === 'midfield') {
			return 'midfield';
		}
		if ($lane === 'sturm' || $lane === 'striker' || $lane === 'angriff') {
			return 'striker';
		}
		return '';
	}

	/**
	 * Wie gut ein Spieler auf einen Startplatz passt (Haupt-/Neben-/3. Position oder Großraum).
	 */
	public static function coachSlotFitnessScore($slotCode, array $pdata) {
		$slotCode = self::normalizeCoachSlotCode((string) $slotCode);
		$m = isset($pdata['position_main']) ? trim((string) $pdata['position_main']) : '';
		$s = isset($pdata['position_second']) ? trim((string) $pdata['position_second']) : '';
		$t = isset($pdata['position_third']) ? trim((string) $pdata['position_third']) : '';
		$isKeeper = self::normalizeCoachSlotCode($m) === 'T'
			|| self::normalizeCoachLanePosition((string) ($pdata['position'] ?? '')) === 'goalkeeper';
		if ($isKeeper !== ($slotCode === 'T')) return -10000;
		foreach (array(array($m, 100), array($s, 78), array($t, 58)) as $pair) {
			$pos = self::normalizeCoachSlotCode($pair[0]);
			if (strlen($pos) && $pos === $slotCode) {
				return (int) $pair[1];
			}
		}
		foreach (array(array($m, 100), array($s, 78), array($t, 58)) as $pair) {
			$pos = self::normalizeCoachSlotCode($pair[0]);
			if (strlen($pos) && self::areFormationPositionsCompatible($pos, $slotCode)) {
				return (int) $pair[1];
			}
		}
		$needLane = self::coachCoarseLaneForSlot($slotCode);
		$laneP = self::normalizeCoachLanePosition(isset($pdata['position']) ? (string) $pdata['position'] : '');
		if (strlen($laneP) && $laneP === $needLane) {
			return 22;
		}
		return 0;
	}

	/**
	 * Startelf player1–11 nach Preset-Slots befüllen (nicht nach Vorschlags-Array-Index).
	 *
	 * @param array $setup keys: defense, dm, midfield, om, striker, outsideforward
	 * @param array|null $proposedPlayers optional; wenn null → getFormationProposalForTeamId
	 */
	public static function applySlotOrderedLineupToFormation(
		array &$formation,
		WebSoccer $websoccer,
		DbConnection $db,
		$teamId,
		array $eligibleById,
		array $setup,
		$isNationalteam = false,
		$isCupMatch = false,
		$proposedPlayers = null,
		$isYouth = false
	) {
		if (!class_exists('TacticalSystemService')) {
			return;
		}
		$preset = isset($formation['formation_preset']) ? trim((string) $formation['formation_preset']) : '';
		if (!strlen($preset) || !TacticalSystemService::isValidPreset($preset)) {
			$preset = 'f442';
			$formation['formation_preset'] = $preset;
		}
		$preset = TacticalSystemService::canonicalPresetId($preset);
		$formation['formation_preset'] = $preset;

		if ($proposedPlayers === null) {
			$proposedPlayers = self::getFormationProposalForTeamId(
				$websoccer,
				$db,
				(int) $teamId,
				(int) ($setup['defense'] ?? 4),
				(int) ($setup['dm'] ?? 0),
				(int) ($setup['midfield'] ?? 0),
				(int) ($setup['om'] ?? 0),
				(int) ($setup['striker'] ?? 2),
				(int) ($setup['outsideforward'] ?? 0),
				'w_staerke',
				'DESC',
				(bool) $isNationalteam,
				(bool) $isCupMatch,
				$preset
			);
		}

		$slotOrder = self::getPitchDomSlotShortCodes($setup, $preset);
		$byPos = array();
		foreach ($proposedPlayers as $p) {
			$pos = isset($p['position']) ? self::normalizeCoachSlotCode((string) $p['position']) : '';
			$pid = isset($p['id']) ? (int) $p['id'] : 0;
			if ($pid <= 0 || !strlen($pos)) {
				continue;
			}
			if (!isset($byPos[$pos])) {
				$byPos[$pos] = array();
			}
			$byPos[$pos][] = $pid;
		}

		$allIds = array();
		foreach ($eligibleById as $pid => $pdata) {
			$pid = (int) $pid;
			if ($pid < 1) {
				continue;
			}
			$inj = (int) ($pdata['matches_injured'] ?? 0);
			$blk = (int) ($pdata['matches_blocked'] ?? 0);
			if ($inj > 0 || $blk > 0) {
				continue;
			}
			$allIds[] = $pid;
		}
		if (count($allIds)) {
			usort($allIds, function ($a, $b) use ($eligibleById, $isYouth) {
				$sa = self::getCoachPlayerSelectionScore(isset($eligibleById[$a]) ? $eligibleById[$a] : array(), $isYouth);
				$sb = self::getCoachPlayerSelectionScore(isset($eligibleById[$b]) ? $eligibleById[$b] : array(), $isYouth);
				if ($sa === $sb) {
					return $a <=> $b;
				}
				return ($sa > $sb) ? -1 : 1;
			});
		}

		$usedIds = array();
		for ($i = 1; $i <= 11; $i++) {
			$slot = isset($slotOrder[$i - 1]) ? self::normalizeCoachSlotCode($slotOrder[$i - 1]) : 'ZM';
			$pid = 0;

			if (!empty($byPos[$slot])) {
				while (!empty($byPos[$slot])) {
					$cand = (int) array_shift($byPos[$slot]);
					if ($cand > 0 && !isset($usedIds[$cand])
							&& self::coachSlotFitnessScore($slot, $eligibleById[$cand] ?? array()) >= 0) {
						$pid = $cand;
						break;
					}
				}
			}
			if ($pid <= 0) {
				$bestPid = 0;
				$bestFit = -1;
				$bestStr = -1;
				foreach ($allIds as $cand) {
					if ($cand < 1 || isset($usedIds[$cand])) {
						continue;
					}
					$row = isset($eligibleById[$cand]) ? $eligibleById[$cand] : array();
					$fit = self::coachSlotFitnessScore($slot, $row);
					if ($fit < 0) continue;
					$str = (int) (isset($row['strength']) ? $row['strength'] : (isset($row['w_staerke']) ? $row['w_staerke'] : 0));
					if ($fit > $bestFit || ($fit === $bestFit && $str > $bestStr)) {
						$bestFit = $fit;
						$bestStr = $str;
						$bestPid = $cand;
					}
				}
				if ($bestPid > 0) {
					$pid = $bestPid;
				}
			}
			if ($pid <= 0) {
				foreach ($allIds as $cand) {
					if (!isset($usedIds[$cand]) && self::coachSlotFitnessScore($slot, $eligibleById[$cand] ?? array()) >= 0) {
						$pid = (int) $cand;
						break;
					}
				}
			}
			if ($pid > 0) {
				$usedIds[$pid] = true;
			}
			$formation['player' . $i] = $pid > 0 ? $pid : '';
			$formation['player' . $i . '_pos'] = $slot;
		}

		for ($i = 1; $i <= 11; $i++) {
			if ((int) ($formation['player' . $i] ?? 0) > 0) {
				continue;
			}
			$slot = isset($slotOrder[$i - 1]) ? self::normalizeCoachSlotCode($slotOrder[$i - 1]) : 'ZM';
			$bestPid = 0;
			$bestScore = -1;
			$bestStr = -1;
			foreach ($allIds as $cand) {
				if ($cand < 1 || isset($usedIds[$cand])) {
					continue;
				}
				$row = isset($eligibleById[$cand]) ? $eligibleById[$cand] : array();
				$fit = self::coachSlotFitnessScore($slot, $row);
				if ($fit < 0) continue;
				$str = (int) (isset($row['strength']) ? $row['strength'] : (isset($row['w_staerke']) ? $row['w_staerke'] : 0));
				if ($fit > $bestScore || ($fit === $bestScore && $str > $bestStr)) {
					$bestScore = $fit;
					$bestStr = $str;
					$bestPid = $cand;
				}
			}
			if ($bestPid <= 0) {
				foreach ($allIds as $cand) {
					if ($cand > 0 && !isset($usedIds[$cand])
							&& self::coachSlotFitnessScore($slot, $eligibleById[$cand] ?? array()) >= 0) {
						$bestPid = $cand;
						break;
					}
				}
			}
			if ($bestPid > 0) {
				$usedIds[$bestPid] = true;
				$formation['player' . $i] = $bestPid;
				$formation['player' . $i . '_pos'] = $slot;
			}
		}

		if (count($usedIds) < 11) {
			for ($i = 1; $i <= 11; $i++) {
				$playerKey = 'player' . $i;
				if ((int) ($formation[$playerKey] ?? 0) > 0) {
					continue;
				}
				foreach ($allIds as $cand) {
					$slot = isset($slotOrder[$i - 1]) ? self::normalizeCoachSlotCode($slotOrder[$i - 1]) : 'ZM';
					if ($cand > 0 && !isset($usedIds[$cand])
							&& self::coachSlotFitnessScore($slot, $eligibleById[$cand] ?? array()) >= 0) {
						$formation[$playerKey] = $cand;
						$formation[$playerKey . '_pos'] = isset($slotOrder[$i - 1])
							? self::normalizeCoachSlotCode($slotOrder[$i - 1])
							: 'ZM';
						$usedIds[$cand] = true;
						break;
					}
				}
			}
		}

		if (isset($formation['setup']) && strlen((string) $formation['setup']) < 1 && class_exists('TacticalSystemService')) {
			$formation['setup'] = TacticalSystemService::setupForPreset($preset);
		}
	}

	/**
	 * Kurzpositionen in DOM-Reihenfolge (#pitch .position) — muss zu formation_base.twig passen.
	 */
	public static function getPitchDomSlotShortCodes(array $setup, $presetId = '') {
		if (!class_exists('TacticalSystemService')) {
			return array_fill(0, 11, 'ZM');
		}
		$presetId = TacticalSystemService::canonicalPresetId(strlen((string) $presetId) ? (string) $presetId : 'f442');
		$def = (int) ($setup['defense'] ?? 4);
		$dm = (int) ($setup['dm'] ?? 0);
		$mid = (int) ($setup['midfield'] ?? 0);
		$om = (int) ($setup['om'] ?? 0);
		$st = (int) ($setup['striker'] ?? 1);
		$of = (int) ($setup['outsideforward'] ?? 0);

		$slots = array('T');
		if ($def > 3) {
			$slots[] = 'LV';
			if ($def === 4 || $def === 2) {
				$slots[] = 'IV';
				$slots[] = 'IV';
			} elseif ($def === 3 || $def > 4) {
				$slots[] = 'IV';
				$slots[] = 'IV';
				$slots[] = 'IV';
			} else {
				$slots[] = 'IV';
			}
			$slots[] = 'RV';
		} else {
			for ($i = 0; $i < max(0, $def); $i++) {
				$slots[] = 'IV';
			}
		}

		if ($dm === 2) {
			$slots[] = 'DM';
			$slots[] = 'DM';
		} elseif ($dm === 1) {
			$slots[] = 'DM';
		} elseif ($dm === 3) {
			$slots[] = 'DM';
			$slots[] = 'DM';
			$slots[] = 'DM';
		}

		$centralMid3 = in_array($presetId, array('f433', 'f31321'), true);
		$wideMid3 = in_array($presetId, array('f31321w', 'f303112', 'f313012'), true);
		$centralMid2 = in_array($presetId, array('f433_2', 'f433_3', 'f41212_narrow', 'f424', 'f523', 'f4213_2', 'f4231_3'), true);
		$wideMid2 = in_array($presetId, array('f442_2', 'f41212_wide'), true);

		if ($mid === 6) {
			$slots = array_merge($slots, array('LM', 'ZM', 'ZM', 'ZM', 'ZM', 'RM'));
		} elseif ($mid === 5) {
			$slots = array_merge($slots, array('LM', 'ZM', 'ZM', 'ZM', 'RM'));
		} elseif ($mid === 4) {
			$slots[] = 'ZM';
			$slots[] = 'ZM';
		} elseif ($mid === 3 && $wideMid3) {
			$slots = array_merge($slots, array('LM', 'ZM', 'RM'));
		} elseif ($mid === 3 && $presetId === 'f5131') {
			$slots = array_merge($slots, array('LM', 'OM', 'RM'));
		} elseif ($mid === 3 && $centralMid3) {
			$slots = array_merge($slots, array('ZM', 'ZM', 'ZM'));
		} elseif ($mid === 2 && $centralMid2) {
			$slots[] = 'ZM';
			$slots[] = 'ZM';
		} elseif ($mid === 2 && $wideMid2) {
			$slots = array_merge($slots, array('LM', 'RM'));
		} elseif ($mid !== 2 && $mid !== 0) {
			$slots[] = 'ZM';
		}

		if ($mid > 1 && $mid !== 5 && $mid !== 6
			&& !($mid === 3 && $centralMid3)
			&& !($mid === 3 && $wideMid3)
			&& !($mid === 3 && $presetId === 'f5131')
			&& !($mid === 2 && ($centralMid2 || $wideMid2))) {
			$slots[] = 'LM';
			$slots[] = 'RM';
		}

		if ($om === 2) {
			$slots[] = 'OM';
			$slots[] = 'OM';
		} elseif ($om === 1) {
			$slots[] = 'OM';
		} elseif ($om === 3 && in_array($presetId, array('f4231_2', 'f4231_3'), true)) {
			$slots = array_merge($slots, array('LM', 'OM', 'RM'));
		} elseif ($om === 3) {
			$slots[] = 'OM';
			$slots[] = 'OM';
			$slots[] = 'OM';
		}

		if ($st === 1) {
			$slots[] = 'MS';
		} elseif ($st === 2) {
			$slots[] = 'MS';
			$slots[] = 'MS';
		} elseif ($st === 3) {
			$slots[] = 'LS';
			$slots[] = 'MS';
			$slots[] = 'RS';
		}

		if ($of > 0) {
			for ($i = 0; $i < $of; $i++) {
				$slots[] = ($i % 2 === 0) ? 'LS' : 'RS';
			}
		}

		while (count($slots) < 11) {
			$slots[] = 'ZM';
		}
		if (count($slots) > 11) {
			$slots = array_slice($slots, 0, 11);
		}
		return $slots;
	}

	/**
	 * Trainer-Autoaufstellung: bevorzugt stärkere Spieler, wechselt System wenn nötig.
	 */
	public static function applyCoachAutomatedLineupToFormation(
		array &$formation,
		WebSoccer $websoccer,
		DbConnection $db,
		$teamId,
		array &$eligibleById,
		$isNationalteam = false,
		$isCupMatch = false,
		$isYouth = false
	) {
		self::enrichCoachMatchBonuses($db, (int) $teamId, $eligibleById, (bool) $isYouth);

		$preferredPreset = isset($formation['formation_preset']) ? trim((string) $formation['formation_preset']) : '';
		$candidates = array();
		if (strlen($preferredPreset) && class_exists('TacticalSystemService') && TacticalSystemService::isValidPreset($preferredPreset)) {
			$candidates[] = TacticalSystemService::canonicalPresetId($preferredPreset);
		}
		foreach (array('f442', 'f433', 'f4231', 'f352', 'f541', 'f433_2', 'f41212', 'f4141', 'f361') as $p) {
			if (!in_array($p, $candidates, true)) {
				$candidates[] = $p;
			}
		}

		$bestFormation = null;
		$bestCount = -1;
		$bestScoreSum = -1;
		foreach ($candidates as $presetTry) {
			if (!class_exists('TacticalSystemService')) {
				break;
			}
			$tryFormation = $formation;
			$tryFormation['formation_preset'] = $presetTry;
			$tryFormation['setup'] = TacticalSystemService::setupForPreset($presetTry);
			$setupParts = explode('-', $tryFormation['setup']);
			$setupTry = array(
				'defense' => (int) ($setupParts[0] ?? 4),
				'dm' => (int) ($setupParts[1] ?? 0),
				'midfield' => (int) ($setupParts[2] ?? 0),
				'om' => (int) ($setupParts[3] ?? 0),
				'striker' => (int) ($setupParts[4] ?? 2),
				'outsideforward' => (int) ($setupParts[5] ?? 0),
			);
			self::applySlotOrderedLineupToFormation(
				$tryFormation,
				$websoccer,
				$db,
				$teamId,
				$eligibleById,
				$setupTry,
				$isNationalteam,
				$isCupMatch,
				array(),
				$isYouth
			);
			$cnt = self::countFormationStarters($tryFormation);
			$sum = 0;
			for ($i = 1; $i <= 11; $i++) {
				$pid = (int) ($tryFormation['player' . $i] ?? 0);
				if ($pid > 0) {
					$sum += (int) self::getCoachPlayerSelectionScore(isset($eligibleById[$pid]) ? $eligibleById[$pid] : array(), $isYouth);
				}
			}
			if ($cnt > $bestCount || ($cnt === $bestCount && $sum > $bestScoreSum)) {
				$bestCount = $cnt;
				$bestScoreSum = $sum;
				$bestFormation = $tryFormation;
			}
			if ($cnt >= 11) {
				break;
			}
		}

		if (is_array($bestFormation)) {
			$formation = $bestFormation;
		}
	}

	/**
	 * Belohnt starke letzte Spiele (3+ Tore, gute Note, starke Bankleistung).
	 */
	public static function enrichCoachMatchBonuses(DbConnection $db, $teamId, array &$eligibleById, $isYouth = false) {
		$teamId = (int) $teamId;
		if ($teamId < 1 || !count($eligibleById)) {
			return;
		}
		$lastMatchId = 0;
		if ($isYouth) {
			$res = $db->querySelect(
				'id',
				'youthmatch',
				'(home_team_id = %d OR guest_team_id = %d) AND simulated = \'1\' ORDER BY matchdate DESC, id DESC',
				array($teamId, $teamId),
				1
			);
			$row = $res ? $res->fetch_array() : null;
			if ($res) {
				$res->free();
			}
			$lastMatchId = (int) ($row['id'] ?? 0);
			if ($lastMatchId < 1) {
				return;
			}
			$pres = $db->querySelect(
				'player_id, goals, assists, grade, minutes_played, state',
				'youthmatch_player',
				'match_id = %d AND team_id = %d',
				array($lastMatchId, $teamId)
			);
			while ($pr = $pres->fetch_array()) {
				$pid = (int) ($pr['player_id'] ?? 0);
				if ($pid < 1 || !isset($eligibleById[$pid])) {
					continue;
				}
				$state = strtolower(trim((string) ($pr['state'] ?? '')));
				$isStarter = ($state !== 'ersatzbank' && $state !== 'bank');
				$eligibleById[$pid]['coach_match_bonus'] = self::computeCoachMatchBonusFromStats(
					(int) ($pr['goals'] ?? 0),
					(int) ($pr['assists'] ?? 0),
					(float) ($pr['grade'] ?? 0),
					(int) ($pr['minutes_played'] ?? 0),
					$isStarter
				);
			}
			$pres->free();
			return;
		}

		$res = $db->querySelect(
			'id',
			'spiel',
			'(home_verein = %d OR gast_verein = %d) AND berechnet = \'1\' ORDER BY datum DESC, id DESC',
			array($teamId, $teamId),
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		$lastMatchId = (int) ($row['id'] ?? 0);
		if ($lastMatchId < 1) {
			return;
		}

		$pres = $db->querySelect(
			'spieler_id, tore, assists, note, minuten_gespielt, feld',
			'spiel_berechnung',
			'spiel_id = %d AND team_id = %d AND minuten_gespielt > 0',
			array($lastMatchId, $teamId)
		);
		while ($pr = $pres->fetch_array()) {
			$pid = (int) ($pr['spieler_id'] ?? 0);
			if ($pid < 1 || !isset($eligibleById[$pid])) {
				continue;
			}
			$feld = strtolower(trim((string) ($pr['feld'] ?? '')));
			$isStarter = ($feld !== 'ersatzbank' && $feld !== 'bank' && $feld !== 'substitute');
			$eligibleById[$pid]['coach_match_bonus'] = self::computeCoachMatchBonusFromStats(
				(int) ($pr['tore'] ?? 0),
				(int) ($pr['assists'] ?? 0),
				(float) ($pr['note'] ?? 0),
				(int) ($pr['minuten_gespielt'] ?? 0),
				$isStarter
			);
		}
		$pres->free();
	}

	private static function computeCoachMatchBonusFromStats($goals, $assists, $grade, $minutes, $wasStarter) {
		$bonus = 0.0;
		$goals = max(0, (int) $goals);
		$assists = max(0, (int) $assists);
		$grade = (float) $grade;
		$minutes = max(0, (int) $minutes);

		if ($goals >= 3) {
			$bonus += 28.0;
		} elseif ($goals === 2) {
			$bonus += 16.0;
		} elseif ($goals === 1) {
			$bonus += 8.0;
		}
		if ($assists >= 2) {
			$bonus += 10.0;
		} elseif ($assists === 1) {
			$bonus += 5.0;
		}
		if ($grade > 0) {
			if ($grade <= 2.0) {
				$bonus += 22.0;
			} elseif ($grade <= 2.5) {
				$bonus += 14.0;
			} elseif ($grade <= 3.0) {
				$bonus += 6.0;
			} elseif ($grade >= 5.0) {
				$bonus -= 8.0;
			}
		}
		if (!$wasStarter && $minutes >= 20 && ($goals > 0 || $assists > 0 || ($grade > 0 && $grade <= 2.5))) {
			$bonus += 18.0;
		} elseif ($wasStarter && $goals > 0 && $grade > 0 && $grade <= 3.0) {
			$bonus += 6.0;
		}
		return $bonus;
	}

	/**
	 * Converts stored setup string (e.g. "4-4-2-0-2-0") to the array used by getPitchDomSlotShortCodes().
	 *
	 * @param array|string $setup
	 * @return array<string,int>
	 */
	public static function parseSetupToArray($setup) {
		if (is_array($setup)) {
			return $setup;
		}
		$setupString = trim((string) $setup);
		if ($setupString === '' && class_exists('TacticalSystemService')) {
			$setupString = TacticalSystemService::setupForPreset('f442');
		}
		$parts = array_map('intval', explode('-', $setupString));
		return array(
			'defense' => isset($parts[0]) ? $parts[0] : 4,
			'dm' => isset($parts[1]) ? $parts[1] : 0,
			'midfield' => isset($parts[2]) ? $parts[2] : 4,
			'om' => isset($parts[3]) ? $parts[3] : 0,
			'striker' => isset($parts[4]) ? $parts[4] : 2,
			'outsideforward' => isset($parts[5]) ? $parts[5] : 0,
		);
	}

	/**
	 * Leere Startplätze nach Verletzung/Sperre mit verfügbaren Spielern auffüllen (ohne Trainer-Haken).
	 *
	 * @param array|string $setup setup array or "4-4-2-0-2-0" string from aufstellung.setup
	 */
	public static function refillFormationEmptySlotsFromSquad(
		array &$formation,
		WebSoccer $websoccer,
		DbConnection $db,
		$teamId,
		array $eligibleById,
		$setup,
		$isNationalteam = false,
		$isCupMatch = false
	) {
		self::sanitizeFormationStarters($formation, $eligibleById);
		if (self::countFormationStarters($formation) >= 11) {
			return;
		}
		$setup = self::parseSetupToArray($setup);
		$slotOrder = self::getPitchDomSlotShortCodes($setup, isset($formation['formation_preset']) ? (string) $formation['formation_preset'] : '');
		$used = array();
		for ($i = 1; $i <= 11; $i++) {
			$pid = (int) ($formation['player' . $i] ?? 0);
			if ($pid > 0) {
				$used[$pid] = true;
			}
		}
		foreach ($slotOrder as $idx => $slotCode) {
			$i = $idx + 1;
			if ((int) ($formation['player' . $i] ?? 0) > 0) {
				continue;
			}
			$bestPid = 0;
			$bestScore = -1;
			foreach ($eligibleById as $pid => $row) {
				$pid = (int) $pid;
				if ($pid < 1 || isset($used[$pid])) {
					continue;
				}
				$inj = (int) ($row['matches_injured'] ?? 0);
				$blk = (int) ($row['matches_blocked'] ?? 0);
				if ($inj > 0 || $blk > 0) {
					continue;
				}
				$fit = self::coachSlotFitnessScore($slotCode, $row);
				if ($fit < 0) continue;
				$str = (int) ($row['strength'] ?? $row['w_staerke'] ?? 0);
				$score = $fit * 100 + $str;
				if (class_exists('DressingRoomService') && DressingRoomService::isEnabled()) {
					$score = DressingRoomService::formationScoreAdjustment($db, (int) $teamId, $pid, $score);
				}
				if ($score > $bestScore) {
					$bestScore = $score;
					$bestPid = $pid;
				}
			}
			if ($bestPid > 0) {
				$formation['player' . $i] = $bestPid;
				$formation['player' . $i . '_pos'] = self::normalizeCoachSlotCode($slotCode);
				$used[$bestPid] = true;
			}
		}
	}

	public static function listLiveInterventionTemplates(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$out = array();
		foreach (array(1, 2, 3) as $s) {
			$like = 'L' . $s . ':%';
			$r = $db->querySelect('id, templatename', 'aufstellung', 'verein_id = %d AND ' . self::sqlGlobalTemplateMatchCondition() . " AND templatename LIKE '%s' ORDER BY id DESC", array($teamId, $like), 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row && (int) ($row['id'] ?? 0) > 0) {
				$tn = (string) ($row['templatename'] ?? '');
				$pref = 'L' . $s . ':';
				$name = (strlen($tn) > strlen($pref) && substr($tn, 0, strlen($pref)) === $pref) ? substr($tn, strlen($pref)) : $tn;
				$out[] = array('id' => (int) ($row['id'] ?? 0), 'slot' => $s, 'name' => $name, 'kind' => 'live_slot');
			}
		}
		return $out;
	}

	/**
	 * Benannte Aufstellungsvorlagen (Feld „Vorlage speichern“), ohne Autosave und ohne L1–L3-Slots.
	 *
	 * @return array<int,array{id:int,name:string,kind:string,date:int}>
	 */
	public static function listNamedFormationTemplates(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return array();
		}
		$globalTpl = self::sqlGlobalTemplateMatchCondition();
		$result = $db->querySelect(
			'id, datum, templatename',
			'aufstellung',
			"verein_id = %d AND " . $globalTpl
				. " AND templatename IS NOT NULL AND templatename != '%s' AND templatename != '%s' AND templatename NOT LIKE '%s'"
				. " AND templatename NOT LIKE 'L1:%%' AND templatename NOT LIKE 'L2:%%' AND templatename NOT LIKE 'L3:%%' ORDER BY datum DESC, id DESC",
			array($teamId, self::AUTOSAVE_SNAPSHOT_TEMPLATE, self::AUTOSAVE_SNAPSHOT_TEMPLATE_LEGACY, self::AUTOSAVE_SNAPSHOT_TEMPLATE_PREFIX)
		);
		$out = array();
		while ($row = $result->fetch_array()) {
			$id = (int) ($row['id'] ?? 0);
			$name = trim((string) ($row['templatename'] ?? ''));
			if ($id < 1 || $name === '') {
				continue;
			}
			$out[] = array(
				'id' => $id,
				'name' => $name,
				'kind' => 'named',
				'date' => (int) ($row['datum'] ?? 0),
			);
		}
		$result->free();
		return $out;
	}

	/**
	 * Wendet eine gespeicherte Vorlage auf die Live-Aufstellung an.
	 *
	 * @param array<string,mixed> $formation
	 * @param array<string,mixed> $tplFormation
	 * @param array<int,bool> $allowedPlayerIds Spieler auf dem Platz + Bank
	 * @param string $templateName templatename aus DB
	 */
	public static function applyFormationTemplateToLiveFormation(array &$formation, array $tplFormation, array $allowedPlayerIds, $templateName) {
		if (!count($tplFormation)) {
			return;
		}
		$templateName = (string) $templateName;
		$isLiveSlot = (bool) preg_match('/^L[123]:/', $templateName);

		if ($isLiveSlot) {
			/*
			 * A live-intervention template is a tactical template, not a saved
			 * eleven.  Copying its player IDs (or their old slot order) makes a
			 * template from an earlier match move today's starters around and can
			 * even submit a player who is no longer on the pitch.  Keep the current
			 * eleven untouched and derive its slots exclusively from the requested
			 * formation preset.  This also makes a template portable between clubs.
			 */
			$preset = trim((string) ($tplFormation['formation_preset'] ?? ''));
			if (class_exists('TacticalSystemService') && TacticalSystemService::isValidPreset($preset)) {
				$preset = TacticalSystemService::canonicalPresetId($preset);
				$formation['formation_preset'] = $preset;
				$slotCodes = TacticalSystemService::getSlotPositionCodesForPreset($preset);
				for ($slot = 1; $slot <= 11; $slot++) {
					if (isset($slotCodes[$slot - 1])) {
						$formation['player' . $slot . '_pos'] = self::normalizeCoachSlotCode($slotCodes[$slot - 1]);
					}
				}
			}
		} else {
			$used = array();
			$nextSlot = 1;
			for ($t = 1; $t <= 11 && $nextSlot <= 11; $t++) {
				$tid = isset($tplFormation['player' . $t]) ? (int) $tplFormation['player' . $t] : 0;
				if ($tid < 1 || !isset($allowedPlayerIds[$tid]) || isset($used[$tid])) {
					continue;
				}
				$formation['player' . $nextSlot] = $tid;
				if (isset($tplFormation['player' . $t . '_pos'])) {
					$pos = trim((string) $tplFormation['player' . $t . '_pos']);
					if (strlen($pos)) {
						$formation['player' . $nextSlot . '_pos'] = self::normalizeCoachSlotCode($pos);
					}
				}
				$used[$tid] = true;
				$nextSlot++;
			}
			foreach (array('corner_left_player', 'corner_right_player', 'freekick_left_player', 'freekick_right_player', 'penalty_player', 'freekickplayer') as $spKey) {
				if (isset($tplFormation[$spKey]) && (int) $tplFormation[$spKey] > 0 && isset($allowedPlayerIds[(int) $tplFormation[$spKey]])) {
					$formation[$spKey] = (int) $tplFormation[$spKey];
				}
			}
		}

		foreach (array('tactics_v2','offensive', 'longpasses', 'counterattacks', 'tactic_def', 'tactic_mid', 'tactic_att', 'press_def', 'press_mid', 'press_att', 'tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85') as $tacKey) {
			if (isset($tplFormation[$tacKey])) {
				$formation[$tacKey] = $tplFormation[$tacKey];
			}
		}
		if (isset($tplFormation['formation_preset']) && strlen((string) $tplFormation['formation_preset'])) {
			$formation['formation_preset'] = (string) $tplFormation['formation_preset'];
		}
	}

	/**
	 * Count starters already linked on a match row (home_* / guest_* formation_playerN).
	 */
	public static function countStartersOnMatchinfo(array $matchinfo, $sidePrefix) {
		$sidePrefix = ($sidePrefix === 'guest') ? 'guest' : 'home';
		$used = array();
		for ($i = 1; $i <= 11; $i++) {
			$pid = (int) ($matchinfo[$sidePrefix . '_formation_player' . $i] ?? 0);
			if ($pid > 0) {
				$used[$pid] = true;
			}
		}
		return count($used);
	}

	/**
	 * Copy formation player slots into matchinfo keys used by MatchSimulationExecutor.
	 */
	public static function mergeFormationIntoMatchinfo(array &$matchinfo, $sidePrefix, array $formation) {
		$sidePrefix = ($sidePrefix === 'guest') ? 'guest' : 'home';
		for ($i = 1; $i <= 11; $i++) {
			$matchinfo[$sidePrefix . '_formation_player' . $i] = (int) ($formation['player' . $i] ?? 0);
			$pos = isset($formation['player' . $i . '_pos']) ? (string) $formation['player' . $i . '_pos'] : '';
			$matchinfo[$sidePrefix . '_formation_player_pos_' . $i] = self::normalizeCoachSlotCode($pos);
		}
		for ($i = 1; $i <= 9; $i++) {
			if (array_key_exists('bench' . $i, $formation)) {
				$matchinfo[$sidePrefix . '_formation_bench' . $i] = (int) $formation['bench' . $i];
			}
		}
		if (isset($formation['setup']) && strlen((string) $formation['setup'])) {
			$matchinfo[$sidePrefix . '_formation_setup'] = (string) $formation['setup'];
		}
		foreach (array('tactics_v2','tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85') as $behaviorKey) {
			if (isset($formation[$behaviorKey])) {
				$matchinfo[$sidePrefix . '_formation_' . $behaviorKey] = $formation[$behaviorKey];
			}
		}
	}

	public static function persistFormationStarters(DbConnection $db, $formationId, array $formation, $includeBench = false) {
		$formationId = (int) $formationId;
		if ($formationId < 1) {
			return;
		}
		self::sanitizeFormationStarters($formation);
		$data = array();
		for ($i = 1; $i <= 11; $i++) {
			$data['spieler' . $i] = (string) max(0, (int) ($formation['player' . $i] ?? 0));
			$pos = isset($formation['player' . $i . '_pos']) ? self::normalizeCoachSlotCode((string) $formation['player' . $i . '_pos']) : '';
			$data['spieler' . $i . '_position'] = strlen($pos) ? $pos : '';
		}
		if ($includeBench) {
			for ($i = 1; $i <= 9; $i++) $data['ersatz' . $i] = (string) max(0, (int) ($formation['bench' . $i] ?? 0));
		}
		$db->queryUpdate($data, 'aufstellung', 'id = %d', $formationId);
	}

	/** Remove invalid natural-keeper assignments from an automatic lineup, including cached full elevens. */
	public static function clearAutomaticKeeperRoleConflicts(array &$formation, array $eligibleById, $setup) {
		$hasKeeper = false;
		foreach ($eligibleById as $row) {
			if ((int) ($row['matches_injured'] ?? 0) > 0 || (int) ($row['matches_blocked'] ?? 0) > 0) continue;
			if (self::coachSlotFitnessScore('T', $row) >= 0) $hasKeeper = true;
		}
		$slots = self::getPitchDomSlotShortCodes(self::parseSetupToArray($setup), (string) ($formation['formation_preset'] ?? ''));
		$removed = array();
		for ($i = 1; $i <= 11; $i++) {
			$pid = (int) ($formation['player' . $i] ?? 0);
			if (!$pid || !isset($eligibleById[$pid])) continue;
			$slot = self::normalizeCoachSlotCode($formation['player' . $i . '_pos'] ?? '');
			if ($slot === '') $slot = self::normalizeCoachSlotCode($slots[$i - 1] ?? '');
			$isKeeper = self::coachSlotFitnessScore('T', $eligibleById[$pid]) >= 0;
			if (($isKeeper && $slot !== 'T') || (!$isKeeper && $slot === 'T' && $hasKeeper)) {
				$removed[] = $pid;
				$formation['player' . $i] = 0;
				$formation['player' . $i . '_pos'] = '';
			}
		}
		return $removed;
	}

	/** Keep promoted starters off the bench and retain displaced eligible players where space exists. */
	public static function reconcileAutomaticBench(array &$formation, array $removed) {
		$used = array();
		for ($i = 1; $i <= 11; $i++) $used[(int) ($formation['player' . $i] ?? 0)] = true;
		for ($i = 1; $i <= 9; $i++) {
			$pid = (int) ($formation['bench' . $i] ?? 0);
			if ($pid < 1 || isset($used[$pid])) $formation['bench' . $i] = 0;
			else $used[$pid] = true;
		}
		foreach ($removed as $pid) {
			if (isset($used[$pid])) continue;
			for ($i = 1; $i <= 9; $i++) if (empty($formation['bench' . $i])) {
				$formation['bench' . $i] = $pid; $used[$pid] = true; break;
			}
		}
	}

	/**
	 * Before kickoff: refill incomplete lineups (injuries/suspensions) so matches do not start with 8 field players.
	 */
	public static function ensureSimulationFormation(WebSoccer $websoccer, DbConnection $db, array &$matchinfo, $sidePrefix) {
		$sidePrefix = ($sidePrefix === 'guest') ? 'guest' : 'home';
		$teamId = (int) ($matchinfo[$sidePrefix . '_id'] ?? 0);
		$matchId = (int) ($matchinfo['match_id'] ?? 0);
		if ($teamId < 1 || $matchId < 1) {
			return;
		}
		// This method is a kickoff repair only. Never rewrite a resumed match.
		if ((int) ($matchinfo['minutes'] ?? 0) > 0) return;

		$isReserve = false;
		if (class_exists('ReserveTeamsDataService')) {
			try {
				$links = ReserveTeamsDataService::getLinkedClubsByClubId($db, $teamId);
				$isReserve = ((int) ($links['reserve_club_id'] ?? 0) === $teamId);
			} catch (Exception $e) {
				$isReserve = false;
			}
		}

		if ($isReserve && class_exists('TrainerFormationAutoService')) {
			TrainerFormationAutoService::ensureSeniorMatch($websoccer, $db, $teamId, $matchId, true, false, null);
		}

		$formation = self::getFormationByTeamId($websoccer, $db, $teamId, $matchId);
		if (!count($formation)) {
			$formation = self::getAutosaveSnapshotFormationForTeamId($websoccer, $db, $teamId);
		}
		if (!count($formation)) {
			return;
		}
		$automatic = (int) ($matchinfo[$sidePrefix . '_user_id'] ?? 0) === 0 || !empty($formation['trainer_control']);
		if (!$automatic && self::countStartersOnMatchinfo($matchinfo, $sidePrefix) >= 11) return;

		$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, $teamId);
		$eligibleById = array();
		foreach ($players as $p) {
			if (!isset($p['id'])) {
				continue;
			}
			$eligibleById[(int) $p['id']] = $p;
		}
		if (count($eligibleById) < 11) {
			return;
		}

		$setupRaw = isset($formation['setup']) ? $formation['setup'] : '';
		if (is_string($setupRaw) && strlen(trim($setupRaw)) < 1
			&& isset($formation['formation_preset']) && strlen((string) $formation['formation_preset'])
			&& class_exists('TacticalSystemService')) {
			$setupRaw = TacticalSystemService::setupForPreset((string) $formation['formation_preset']);
		}
		$setup = self::parseSetupToArray($setupRaw);
		$removed = $automatic ? self::clearAutomaticKeeperRoleConflicts($formation, $eligibleById, $setup) : array();
		$isCup = ((string) ($matchinfo['type'] ?? '') === 'Pokalspiel');
		self::refillFormationEmptySlotsFromSquad(
			$formation,
			$websoccer,
			$db,
			$teamId,
			$eligibleById,
			$setup,
			false,
			$isCup
		);

		if (self::countFormationStarters($formation) < 11) {
			return;
		}
		if ($automatic) self::reconcileAutomaticBench($formation, $removed);

		$formationId = (int) ($formation['id'] ?? 0);
		if ($formationId > 0) {
			self::persistFormationStarters($db, $formationId, $formation, $automatic);
		}
		self::mergeFormationIntoMatchinfo($matchinfo, $sidePrefix, $formation);
	}

}
?>
