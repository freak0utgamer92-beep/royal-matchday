<?php
require_once __DIR__ . "/services/TrainingPhysicalService.class.php";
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

require_once dirname(__FILE__) . '/ISimulationStrategy.class.php';

/**
 * Helps creating and updating the simulation state.
 * This enables live simulation (storing and loading the simulation state of a specified match).
 *
 * @author Ingo Hofmann
 */
class SimulationStateHelper {

	private static $_addedPlayers; // players cache with key=ID, value=player instance

	/**
	 * Ensures that optional extended stats columns exist in `spiel_berechnung`.
	 * Older installations might miss those columns.
	 */
	public static function ensureExtendedStatsSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$cols = array(
			'interceptions' => 'tinyint(3) NOT NULL DEFAULT 0',
			'fouls_committed' => 'tinyint(3) NOT NULL DEFAULT 0',
			'fouls_suffered' => 'tinyint(3) NOT NULL DEFAULT 0',
			'saves' => 'tinyint(3) NOT NULL DEFAULT 0',
			'shots_on_target' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'big_chances_missed' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'goals_inside_box' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'goals_outside_box' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'dribbles_won' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'ball_losses' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'blocked_shots' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'errors_leading_to_shots' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'errors_leading_to_goals' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'ball_wins_final_third' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'recoveries' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'goalkeeper_catches' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'goalkeeper_parries' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'saves_inside_box' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'saves_outside_box' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'goals_conceded_inside_box' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'goals_conceded_outside_box' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'sprint_duels_won' => 'smallint(5) UNSIGNED NOT NULL DEFAULT 0',
			'run_distance_m' => 'int(10) UNSIGNED NOT NULL DEFAULT 0',
			'performance_score' => 'tinyint(3) UNSIGNED NOT NULL DEFAULT 0'
		);
		foreach ($cols as $col => $def) {
			try {
				$check = $db->executeQuery("SHOW COLUMNS FROM `spiel_berechnung` LIKE '" . $db->connection->escape_string($col) . "'");
				$exists = $check && method_exists($check, 'num_rows') ? ((int) $check->num_rows > 0) : FALSE;
				if ($check && method_exists($check, 'free')) {
					$check->free();
				}
				if (!$exists) {
					$db->executeQuery("ALTER TABLE `spiel_berechnung` ADD COLUMN `" . $col . "` " . $def);
				}
			} catch (\Throwable $ignored) {
				// ignore schema issues to not break simulation
			}
		}

		self::ensureBallcontactsColumnsWideEnough($db);
	}

	/**
	 * `ballcontacts` was historically tinyint (max 127/255). Simulation can exceed that; PHP caps at 65535.
	 * Widen to SMALLINT UNSIGNED on existing DBs; new installs use owsPro.sql.
	 * Also upgrades signed SMALLINT (max 32767), which can still overflow vs. the 65535 cap.
	 *
	 * @param DbConnection $db
	 */
	public static function ensureBallcontactsColumnsWideEnough(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		self::_upgradeBallcontactsColumnIfNeeded($db, 'spiel_berechnung');
		self::_upgradeBallcontactsColumnIfNeeded($db, 'youthmatch_player');
	}

	/**
	 * @param DbConnection $db
	 * @param string $table spiel_berechnung|youthmatch_player
	 */
	private static function _ballcontactsTypeNeedsUpgrade($typeStr) {
		$t = strtolower((string) $typeStr);
		if ($t === '') {
			return FALSE;
		}
		if (strpos($t, 'tinyint') !== FALSE) {
			return TRUE;
		}
		if (strpos($t, 'smallint') !== FALSE && strpos($t, 'unsigned') === FALSE) {
			return TRUE;
		}
		return FALSE;
	}

	/**
	 * @param DbConnection $db
	 * @param string $table spiel_berechnung|youthmatch_player
	 */
	private static function _upgradeBallcontactsColumnIfNeeded(DbConnection $db, $table) {
		try {
			$table = (string) $table;
			if ($table !== 'spiel_berechnung' && $table !== 'youthmatch_player') {
				return;
			}
			$esc = method_exists($db->connection, 'real_escape_string')
				? $db->connection->real_escape_string($table)
				: addslashes($table);
			$chk = @$db->executeQuery('SHOW TABLES LIKE \'' . $esc . '\'');
			if (!$chk || !method_exists($chk, 'num_rows') || (int) $chk->num_rows < 1) {
				if ($chk && method_exists($chk, 'free')) {
					$chk->free();
				}
				return;
			}
			if ($chk && method_exists($chk, 'free')) {
				$chk->free();
			}

			$col = $db->executeQuery('SHOW COLUMNS FROM `' . $table . '` LIKE \'ballcontacts\'');
			if (!$col || !method_exists($col, 'num_rows') || (int) $col->num_rows < 1) {
				if ($col && method_exists($col, 'free')) {
					$col->free();
				}
				return;
			}
			$row = $col->fetch_assoc();
			if ($col && method_exists($col, 'free')) {
				$col->free();
			}
			if (!$row || !isset($row['Type']) || !self::_ballcontactsTypeNeedsUpgrade($row['Type'])) {
				return;
			}

			if ($table === 'spiel_berechnung') {
				$db->executeQuery('ALTER TABLE `spiel_berechnung` MODIFY COLUMN `ballcontacts` smallint(5) UNSIGNED DEFAULT NULL');
			} else {
				$db->executeQuery('ALTER TABLE `youthmatch_player` MODIFY COLUMN `ballcontacts` smallint(5) UNSIGNED DEFAULT 0');
			}
		} catch (\Throwable $ignored) {
		}
	}

	/**
	 * Team-Aggregate aus der Simulation (Ecken / Freistöße) in `spiel` speichern.
	 */
	/**
	 * Taktik-Spalten auf `spiel` (Live-Eingriff / Simulation).
	 */
	public static function ensureLiveMatchTacticSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$cols = array(
			'home_formation_preset' => "varchar(40) NOT NULL DEFAULT ''",
			'gast_formation_preset' => "varchar(40) NOT NULL DEFAULT ''",
			'home_tactic_def' => "varchar(24) DEFAULT 'deep_line'",
			'home_tactic_mid' => "varchar(24) DEFAULT 'short_passing'",
			'home_tactic_att' => "varchar(24) DEFAULT 'wings'",
			'home_press_def' => 'tinyint(1) NOT NULL DEFAULT 1',
			'home_press_mid' => 'tinyint(1) NOT NULL DEFAULT 1',
			'home_press_att' => 'tinyint(1) NOT NULL DEFAULT 1',
			'home_tempo' => "varchar(12) NOT NULL DEFAULT 'normal'",
			'home_buildup_risk' => "varchar(12) NOT NULL DEFAULT 'balanced'",
			'home_defensive_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
			'home_attacking_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
			'home_attack_focus' => "varchar(12) NOT NULL DEFAULT 'balanced'",
			'home_management_lead' => "varchar(12) NOT NULL DEFAULT 'planned'",
			'home_management_trailing_70' => "varchar(12) NOT NULL DEFAULT 'planned'",
			'home_management_trailing_85' => "varchar(12) NOT NULL DEFAULT 'planned'",
			'gast_tactic_def' => "varchar(24) DEFAULT 'deep_line'",
			'gast_tactic_mid' => "varchar(24) DEFAULT 'short_passing'",
			'gast_tactic_att' => "varchar(24) DEFAULT 'wings'",
			'gast_press_def' => 'tinyint(1) NOT NULL DEFAULT 1',
			'gast_press_mid' => 'tinyint(1) NOT NULL DEFAULT 1',
			'gast_press_att' => 'tinyint(1) NOT NULL DEFAULT 1',
			'gast_tempo' => "varchar(12) NOT NULL DEFAULT 'normal'",
			'gast_buildup_risk' => "varchar(12) NOT NULL DEFAULT 'balanced'",
			'gast_defensive_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
			'gast_attacking_width' => "varchar(12) NOT NULL DEFAULT 'normal'",
			'gast_attack_focus' => "varchar(12) NOT NULL DEFAULT 'balanced'",
			'gast_management_lead' => "varchar(12) NOT NULL DEFAULT 'planned'",
			'gast_management_trailing_70' => "varchar(12) NOT NULL DEFAULT 'planned'",
			'gast_management_trailing_85' => "varchar(12) NOT NULL DEFAULT 'planned'",
		);
		foreach ($cols as $col => $def) {
			try {
				$check = $db->executeQuery("SHOW COLUMNS FROM `spiel` LIKE '" . $db->connection->escape_string($col) . "'");
				$exists = $check && method_exists($check, 'num_rows') ? ((int) $check->num_rows > 0) : FALSE;
				if ($check && method_exists($check, 'free')) {
					$check->free();
				}
				if (!$exists) {
					$db->executeQuery("ALTER TABLE `spiel` ADD COLUMN `" . $col . "` " . $def);
				}
			} catch (\Throwable $ignored) {
			}
		}
		if (class_exists('MatchesDataService')) {
			MatchesDataService::resetSpielSchemaRuntimeCache();
		}
	}

	public static function ensureMatchAggregateSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		$cols = array(
			'home_corners' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'gast_corners' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'home_freistoesse' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'gast_freistoesse' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			// New set piece assignments (persisted during live matches)
			'home_corner_left_player' => 'int(10) DEFAULT NULL',
			'home_corner_right_player' => 'int(10) DEFAULT NULL',
			'home_freekick_left_player' => 'int(10) DEFAULT NULL',
			'home_freekick_right_player' => 'int(10) DEFAULT NULL',
			'home_penalty_player' => 'int(10) DEFAULT NULL',
			'gast_corner_left_player' => 'int(10) DEFAULT NULL',
			'gast_corner_right_player' => 'int(10) DEFAULT NULL',
			'gast_freekick_left_player' => 'int(10) DEFAULT NULL',
			'gast_freekick_right_player' => 'int(10) DEFAULT NULL',
			'gast_penalty_player' => 'int(10) DEFAULT NULL',
			'winner_team_id' => 'int(10) NOT NULL DEFAULT 0',
			'nationalteam_tournament_id' => 'int(10) NOT NULL DEFAULT 0',
			'neutral_venue' => 'tinyint(1) NOT NULL DEFAULT 0',
			'decision_type' => "varchar(16) NOT NULL DEFAULT ''",
			'home_penalty_goals' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'gast_penalty_goals' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'home_goals_after_90' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'gast_goals_after_90' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'home_goals_after_120' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'gast_goals_after_120' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'regular_time_end_minute' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'extra_time_end_minute' => 'smallint(5) unsigned NOT NULL DEFAULT 0',
			'first_half_stoppage_minutes' => 'tinyint(3) unsigned NOT NULL DEFAULT 0',
			'extra_first_half_stoppage_minutes' => 'tinyint(3) unsigned NOT NULL DEFAULT 0',
			'live_pause_until' => 'int(10) unsigned NOT NULL DEFAULT 0',
			'source_home' => "varchar(32) NOT NULL DEFAULT ''",
			'source_away' => "varchar(32) NOT NULL DEFAULT ''",
			'winner_to_match_id' => 'int(10) NOT NULL DEFAULT 0',
			'loser_to_match_id' => 'int(10) NOT NULL DEFAULT 0'
		);
		foreach ($cols as $col => $def) {
			try {
				$check = $db->executeQuery("SHOW COLUMNS FROM `spiel` LIKE '" . $db->connection->escape_string($col) . "'");
				$exists = $check && method_exists($check, 'num_rows') ? ((int) $check->num_rows > 0) : FALSE;
				if ($check && method_exists($check, 'free')) {
					$check->free();
				}
				if (!$exists) {
					$db->executeQuery("ALTER TABLE `spiel` ADD COLUMN `" . $col . "` " . $def);
				}
			} catch (\Throwable $ignored) {
			}
		}
		if (class_exists('MatchesDataService')) {
			MatchesDataService::resetSpielSchemaRuntimeCache();
		}
	}

	/**
	 * Creates a new record within the simulation state DB table for the specified player.
	 * The state table enables live-simulation (simulating not the whole match a once, but only parts) and also stores all
	 * statistical information about the player for the specified match id (e.g. ball contacts, cards, attempts, etc.).
	 *
	 * @param WebSoccer $websoccer application context.
	 * @param DbConnection $db Database connection.
	 * @param int $matchId match ID
	 * @param SimulationPlayer $player player model to store.
	 * @param boolean $onBench TRUE if player is on bench, FALSE if on pitch.
	 */
	public static function createSimulationRecord(WebSoccer $websoccer, DbConnection $db, $matchId, SimulationPlayer $player, $onBench = FALSE) {

		$fromTable = 'spiel_berechnung';

		$db->queryInsert(self::getPlayerColumns($matchId, $player, ($onBench) ? 'Ersatzbank' : '1'), $fromTable);
	}

	/**
	 * Saves the current match state (statistics, players, results) in database.
	 *
	 * @param WebSoccer $websoccer application context.
	 * @param DbConnection $db Database connection.
	 * @param SimulationMatch $match Match state to store.
	 */
	public static function updateState(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match) {
		self::updateMatch($websoccer, $db, $match);
		self::updateTeamState($websoccer, $db, $match, $match->homeTeam);
		self::updateTeamState($websoccer, $db, $match, $match->guestTeam);
	}

	/**
	 * Loads the simulation state (statistics, players, results, etc.) from the database and builds the internal model
	 * for continuing the match simulation.
	 *
	 * @param WebSoccer $websoccer application context.
	 * @param DbConnection $db database connection.
	 * @param array $matchinfo match data from match database table.
	 * @return SimulationMatch loaded match, ready for simulation.
	 */
	public static function loadMatchState(WebSoccer $websoccer, DbConnection $db, $matchinfo) {
        // Ein gespeicherter räumlicher Checkpoint gehört immer zu seiner
        // ursprünglichen Engine. Statt die Partie mit einem Fehler liegen zu
        // lassen, wird sie mit ihrem eigenen Checkpoint fortgesetzt – auch wenn
        // sim_strategy inzwischen auf DefaultSimulationStrategy steht.
        if($db->connection instanceof mysqli && !empty($matchinfo['match_id'])) {
            $spatialCheckpoint=SpatialMatchRuntimeStore::hasCheckpoint($db,(int)$matchinfo['match_id']);
            if($spatialCheckpoint) {
                if(!SpatialMatchRuntimeStore::available($db))throw new RuntimeException('Spatial runtime migration required');
                $checkpoint=SpatialMatchRuntimeStore::load($db,(int)$matchinfo['match_id']);
                if($checkpoint)return $checkpoint;
            }
        }
        if(getConfig('sim_strategy','DefaultSimulationStrategy')==='DiscreteSpatialMatchStrategy') {
            if(!SpatialMatchRuntimeStore::available($db))throw new RuntimeException('Spatial runtime migration required');
            $checkpoint=SpatialMatchRuntimeStore::load($db,(int)$matchinfo['match_id']);
            if($checkpoint)return $checkpoint;
            if((int)($matchinfo['minutes']??0)>0)throw new RuntimeException('Cannot continue a legacy running match with spatial physics; finish it with its original strategy');
        }

		$homeTeam = new SimulationTeam($matchinfo['home_id']);
		$guestTeam = new SimulationTeam($matchinfo['guest_id']);

		self::loadTeam($websoccer, $db, $matchinfo['match_id'], $homeTeam);
		self::loadTeam($websoccer, $db, $matchinfo['match_id'], $guestTeam);
		$homeTeam->substitutionsExecuted = self::countExecutedSubstitutions($db, (int) $matchinfo['match_id'], true);
		$guestTeam->substitutionsExecuted = self::countExecutedSubstitutions($db, (int) $matchinfo['match_id'], false);

		$homeTeam->setGoals($matchinfo['home_goals']);
		$homeTeam->offensive = $matchinfo['home_offensive'];
		$homeTeam->isNationalTeam = $matchinfo['home_nationalteam'];
		$homeTeam->isManagedByInterimManager = $matchinfo['home_interimmanager'];
		$homeTeam->noFormationSet = $matchinfo['home_noformation'];
		$homeTeam->setup = $matchinfo['home_setup'];
		$homePreset = trim((string) ($matchinfo['home_formation_preset'] ?? ''));
		$homeTeam->formationPreset = $homePreset !== '' ? TacticalSystemService::canonicalPresetId($homePreset) : TacticalSystemService::presetIdFromSetupString($homeTeam->setup);
		$homeTeam->name = $matchinfo['home_name'];
		$homeTeam->longPasses = ($matchinfo['home_longpasses'] == '1');
		$homeTeam->counterattacks = ($matchinfo['home_counterattacks'] == '1');
		$homeTeam->morale = $matchinfo['home_morale'];
		$homeTeam->cornersWon = isset($matchinfo['home_corners']) ? (int) $matchinfo['home_corners'] : 0;
		$homeTeam->freeKicksAwarded = isset($matchinfo['home_freekicks']) ? (int) $matchinfo['home_freekicks'] : 0;
		$homeTeam->tacticDef = TacticalSystemService::normalizeDefTactic(
				isset($matchinfo['home_tactic_def']) && strlen((string) $matchinfo['home_tactic_def']) ? $matchinfo['home_tactic_def'] : 'deep_line');
		$homeTeam->tacticMid = TacticalSystemService::normalizeMidTactic(
				isset($matchinfo['home_tactic_mid']) && strlen((string) $matchinfo['home_tactic_mid']) ? $matchinfo['home_tactic_mid'] : 'short_passing');
		$homeTeam->tacticAtt = TacticalSystemService::normalizeAttTactic(
				isset($matchinfo['home_tactic_att']) && strlen((string) $matchinfo['home_tactic_att']) ? $matchinfo['home_tactic_att'] : 'wings');
		$homeTeam->pressDef = TacticalSystemService::normalizePressing(isset($matchinfo['home_press_def']) ? $matchinfo['home_press_def'] : 1);
		$homeTeam->pressMid = TacticalSystemService::normalizePressing(isset($matchinfo['home_press_mid']) ? $matchinfo['home_press_mid'] : 1);
		$homeTeam->pressAtt = TacticalSystemService::normalizePressing(isset($matchinfo['home_press_att']) ? $matchinfo['home_press_att'] : 1);
		self::hydrateTeamBehavior($homeTeam, 'home', $matchinfo);

		// Optional: staff analyst bonus influences match strength (MVP).
		$homeTeam->analystBonusPct = 0.0;
		$homeTeam->announcerHomeBonusPct = 0.0;
		if (class_exists('StaffsDataService')) {
			$homeTeam->analystBonusPct = StaffsDataService::getAnalystBonusPct($websoccer, $db, $homeTeam->id);
			$homeTeam->announcerHomeBonusPct = StaffsDataService::getStadiumAnnouncerHomeBonusPct($websoccer, $db, $homeTeam->id);
		}

		$guestTeam->setGoals($matchinfo['guest_goals']);
		$guestTeam->offensive = $matchinfo['guest_offensive'];
		$guestTeam->isNationalTeam = $matchinfo['guest_nationalteam'];
		$guestTeam->isManagedByInterimManager = $matchinfo['guest_interimmanager'];
		$guestTeam->noFormationSet = $matchinfo['guest_noformation'];
		$guestTeam->setup = $matchinfo['guest_setup'];
		$guestPreset = trim((string) ($matchinfo['guest_formation_preset'] ?? ''));
		$guestTeam->formationPreset = $guestPreset !== '' ? TacticalSystemService::canonicalPresetId($guestPreset) : TacticalSystemService::presetIdFromSetupString($guestTeam->setup);
		$guestTeam->name = $matchinfo['guest_name'];
		$guestTeam->longPasses = ($matchinfo['guest_longpasses'] == '1');
		$guestTeam->counterattacks = ($matchinfo['guest_counterattacks'] == '1');
		$guestTeam->morale = $matchinfo['guest_morale'];
		$guestTeam->cornersWon = isset($matchinfo['guest_corners']) ? (int) $matchinfo['guest_corners'] : 0;
		$guestTeam->freeKicksAwarded = isset($matchinfo['guest_freekicks']) ? (int) $matchinfo['guest_freekicks'] : 0;
		$guestTeam->tacticDef = TacticalSystemService::normalizeDefTactic(
				isset($matchinfo['guest_tactic_def']) && strlen((string) $matchinfo['guest_tactic_def']) ? $matchinfo['guest_tactic_def'] : 'deep_line');
		$guestTeam->tacticMid = TacticalSystemService::normalizeMidTactic(
				isset($matchinfo['guest_tactic_mid']) && strlen((string) $matchinfo['guest_tactic_mid']) ? $matchinfo['guest_tactic_mid'] : 'short_passing');
		$guestTeam->tacticAtt = TacticalSystemService::normalizeAttTactic(
				isset($matchinfo['guest_tactic_att']) && strlen((string) $matchinfo['guest_tactic_att']) ? $matchinfo['guest_tactic_att'] : 'wings');
		$guestTeam->pressDef = TacticalSystemService::normalizePressing(isset($matchinfo['guest_press_def']) ? $matchinfo['guest_press_def'] : 1);
		$guestTeam->pressMid = TacticalSystemService::normalizePressing(isset($matchinfo['guest_press_mid']) ? $matchinfo['guest_press_mid'] : 1);
		$guestTeam->pressAtt = TacticalSystemService::normalizePressing(isset($matchinfo['guest_press_att']) ? $matchinfo['guest_press_att'] : 1);
		self::hydrateTeamBehavior($guestTeam, 'guest', $matchinfo);

		// Optional: staff analyst bonus influences match strength (MVP).
		$guestTeam->analystBonusPct = 0.0;
		$guestTeam->announcerHomeBonusPct = 0.0;
		if (class_exists('StaffsDataService')) {
			$guestTeam->analystBonusPct = StaffsDataService::getAnalystBonusPct($websoccer, $db, $guestTeam->id);
		}

		require_once __DIR__.'/services/TrainingCenterService.class.php';
		TrainingCenterService::applyToMatch($db,(int)$matchinfo['match_id'],(int)($matchinfo['match_kickoff_ts']??$matchinfo['datum']??0),false,$homeTeam,$guestTeam);
		$match = new SimulationMatch($matchinfo['match_id'], $homeTeam, $guestTeam, $matchinfo['minutes']);
		MatchEditorialContext::hydrate($match,$matchinfo);
		$match->type = $matchinfo['type'];
		$match->penaltyShootingEnabled = $matchinfo['penaltyshooting'];
		$match->cupName = $matchinfo['cup_name'];
		$match->cupRoundName = $matchinfo['cup_roundname'];
		$match->cupRoundGroup = $matchinfo['cup_groupname'];
		$match->decisionType = isset($matchinfo['decision_type']) ? (string) $matchinfo['decision_type'] : '';
		$match->shootoutHomeGoals = isset($matchinfo['home_penalty_goals']) ? (int) $matchinfo['home_penalty_goals'] : 0;
		$match->shootoutGuestGoals = isset($matchinfo['guest_penalty_goals']) ? (int) $matchinfo['guest_penalty_goals'] : 0;
		$match->homeGoalsAfter90 = isset($matchinfo['home_goals_after_90']) ? (int) $matchinfo['home_goals_after_90'] : 0;
		$match->guestGoalsAfter90 = isset($matchinfo['guest_goals_after_90']) ? (int) $matchinfo['guest_goals_after_90'] : 0;
		$match->homeGoalsAfter120 = isset($matchinfo['home_goals_after_120']) ? (int) $matchinfo['home_goals_after_120'] : 0;
		$match->guestGoalsAfter120 = isset($matchinfo['guest_goals_after_120']) ? (int) $matchinfo['guest_goals_after_120'] : 0;
		$match->regularTimeEndMinute = isset($matchinfo['regular_time_end_minute']) ? (int) $matchinfo['regular_time_end_minute'] : 0;
		$match->extraTimeEndMinute = isset($matchinfo['extra_time_end_minute']) ? (int) $matchinfo['extra_time_end_minute'] : 0;
		$decisionType = strtolower(trim((string) ($matchinfo['decision_type'] ?? '')));
		$isKnockoutMatch = ((string) $match->type === 'Pokalspiel')
			? !SimulationCupMatchHelper::allowsDrawWithoutDecider($match)
			: !empty($match->penaltyShootingEnabled);
		$match->extraTimeStarted = $isKnockoutMatch
			&& ($decisionType === '' || $decisionType === 'extra_time' || $decisionType === 'penalties')
			&& (int) $match->regularTimeEndMinute >= 90
			&& (int) $match->extraTimeEndMinute > (int) $match->regularTimeEndMinute
			&& (int) $match->minute > (int) $match->regularTimeEndMinute;
		if (!$isKnockoutMatch) {
			$match->extraTimeEndMinute = 0;
			$match->extraTimeStarted = FALSE;
		}
		$match->firstHalfStoppageMinutes = isset($matchinfo['first_half_stoppage_minutes'])
			? (int) $matchinfo['first_half_stoppage_minutes'] : 0;
		$match->extraFirstHalfStoppageMinutes = isset($matchinfo['extra_first_half_stoppage_minutes'])
			? (int) $matchinfo['extra_first_half_stoppage_minutes'] : 0;
		$match->livePauseUntil = isset($matchinfo['live_pause_until']) ? (int) $matchinfo['live_pause_until'] : 0;
		$match->isSoldOut = $matchinfo['soldout'];
		$match->matchday = isset($matchinfo['match_spieltag']) ? (int) $matchinfo['match_spieltag'] : 0;
		// stadion_id is an optional override. Only treat as foreign if it differs from home stadium.
		$customStadiumId = isset($matchinfo['custom_stadium_id']) ? (int) $matchinfo['custom_stadium_id'] : 0;
		$homeStadiumId = isset($matchinfo['home_stadium_id']) ? (int) $matchinfo['home_stadium_id'] : 0;
		$match->isAtForeignStadium = ($customStadiumId > 0 && $homeStadiumId > 0 && $customStadiumId !== $homeStadiumId) ? TRUE : FALSE;

		//get and set player with ball
		if ($matchinfo['player_with_ball'] && isset(self::$_addedPlayers[$matchinfo['player_with_ball']])) {
			$match->setPlayerWithBall(self::$_addedPlayers[$matchinfo['player_with_ball']], 'state_restore');
		}

		if ($matchinfo['prev_player_with_ball'] && isset(self::$_addedPlayers[$matchinfo['prev_player_with_ball']])) {
			$match->setPreviousPlayerWithBall(self::$_addedPlayers[$matchinfo['prev_player_with_ball']]);
		}

		// set free kick takers
		if ($matchinfo['home_freekickplayer'] && isset(self::$_addedPlayers[$matchinfo['home_freekickplayer']])) {
			$homeTeam->freeKickPlayer = self::$_addedPlayers[$matchinfo['home_freekickplayer']];
		}
		if ($matchinfo['guest_freekickplayer'] && isset(self::$_addedPlayers[$matchinfo['guest_freekickplayer']])) {
			$guestTeam->freeKickPlayer = self::$_addedPlayers[$matchinfo['guest_freekickplayer']];
		}
		if (!empty($matchinfo['home_corner_left_player']) && isset(self::$_addedPlayers[$matchinfo['home_corner_left_player']])) {
			$homeTeam->cornerLeftPlayer = self::$_addedPlayers[$matchinfo['home_corner_left_player']];
		}
		if (!empty($matchinfo['home_corner_right_player']) && isset(self::$_addedPlayers[$matchinfo['home_corner_right_player']])) {
			$homeTeam->cornerRightPlayer = self::$_addedPlayers[$matchinfo['home_corner_right_player']];
		}
		if (!empty($matchinfo['home_freekick_left_player']) && isset(self::$_addedPlayers[$matchinfo['home_freekick_left_player']])) {
			$homeTeam->freeKickLeftPlayer = self::$_addedPlayers[$matchinfo['home_freekick_left_player']];
		}
		if (!empty($matchinfo['home_freekick_right_player']) && isset(self::$_addedPlayers[$matchinfo['home_freekick_right_player']])) {
			$homeTeam->freeKickRightPlayer = self::$_addedPlayers[$matchinfo['home_freekick_right_player']];
		}
		if (!empty($matchinfo['home_penalty_player']) && isset(self::$_addedPlayers[$matchinfo['home_penalty_player']])) {
			$homeTeam->penaltyPlayer = self::$_addedPlayers[$matchinfo['home_penalty_player']];
		}
		if (!empty($matchinfo['guest_corner_left_player']) && isset(self::$_addedPlayers[$matchinfo['guest_corner_left_player']])) {
			$guestTeam->cornerLeftPlayer = self::$_addedPlayers[$matchinfo['guest_corner_left_player']];
		}
		if (!empty($matchinfo['guest_corner_right_player']) && isset(self::$_addedPlayers[$matchinfo['guest_corner_right_player']])) {
			$guestTeam->cornerRightPlayer = self::$_addedPlayers[$matchinfo['guest_corner_right_player']];
		}
		if (!empty($matchinfo['guest_freekick_left_player']) && isset(self::$_addedPlayers[$matchinfo['guest_freekick_left_player']])) {
			$guestTeam->freeKickLeftPlayer = self::$_addedPlayers[$matchinfo['guest_freekick_left_player']];
		}
		if (!empty($matchinfo['guest_freekick_right_player']) && isset(self::$_addedPlayers[$matchinfo['guest_freekick_right_player']])) {
			$guestTeam->freeKickRightPlayer = self::$_addedPlayers[$matchinfo['guest_freekick_right_player']];
		}
		if (!empty($matchinfo['guest_penalty_player']) && isset(self::$_addedPlayers[$matchinfo['guest_penalty_player']])) {
			$guestTeam->penaltyPlayer = self::$_addedPlayers[$matchinfo['guest_penalty_player']];
		}

		self::attachPlannedSubstitutionsFromMatchInfo($websoccer, $db, $matchinfo, $homeTeam, 'home_sub', (int) $matchinfo['match_id']);
		self::attachPlannedSubstitutionsFromMatchInfo($websoccer, $db, $matchinfo, $guestTeam, 'guest_sub', (int) $matchinfo['match_id']);

		// reset cache
		self::$_addedPlayers = null;

		if (class_exists('MatchWeatherService')) {
			MatchWeatherService::restoreOnMatch($match, $matchinfo);
            MatchWeatherService::attachCampusPitch($db,$match);
		}

		if (class_exists('RefereeDataService')) {
			RefereeDataService::attachProfileToMatch($db, $match, isset($matchinfo['referee_id']) ? (int) $matchinfo['referee_id'] : 0);
		}

		return $match;
	}

	private static function hydrateTeamBehavior(SimulationTeam $team, $prefix, array $matchinfo) {
		$prefix = ($prefix === 'guest') ? 'guest' : 'home';
		$team->tacticsV2=$matchinfo[$prefix.'_tactics_v2']??null;
		$team->tempo = MatchBehaviorService::normalizeTempo($matchinfo[$prefix . '_tempo'] ?? 'normal');
		$team->buildupRisk = MatchBehaviorService::normalizeBuildUpRisk($matchinfo[$prefix . '_buildup_risk'] ?? 'balanced');
		$team->defensiveWidth = MatchBehaviorService::normalizeWidth($matchinfo[$prefix . '_defensive_width'] ?? 'normal');
		$team->attackingWidth = MatchBehaviorService::normalizeWidth($matchinfo[$prefix . '_attacking_width'] ?? 'normal');
		$team->attackFocus = MatchBehaviorService::normalizeAttackFocus($matchinfo[$prefix . '_attack_focus'] ?? 'balanced');
		$team->managementLead = MatchBehaviorService::normalizeLeadManagement($matchinfo[$prefix . '_management_lead'] ?? 'planned');
		$team->managementTrailing70 = MatchBehaviorService::normalizeTrailingManagement($matchinfo[$prefix . '_management_trailing_70'] ?? 'planned');
		$team->managementTrailing85 = MatchBehaviorService::normalizeTrailingManagement($matchinfo[$prefix . '_management_trailing_85'] ?? 'planned');
	}

	private static function appendTeamBehaviorColumns(array &$columns, SimulationTeam $team, $prefix) {
		$columns[$prefix . '_tempo'] = MatchBehaviorService::normalizeTempo($team->tempo);
		$columns[$prefix . '_buildup_risk'] = MatchBehaviorService::normalizeBuildUpRisk($team->buildupRisk);
		$columns[$prefix . '_defensive_width'] = MatchBehaviorService::normalizeWidth($team->defensiveWidth);
		$columns[$prefix . '_attacking_width'] = MatchBehaviorService::normalizeWidth($team->attackingWidth);
		$columns[$prefix . '_attack_focus'] = MatchBehaviorService::normalizeAttackFocus($team->attackFocus);
		$columns[$prefix . '_management_lead'] = MatchBehaviorService::normalizeLeadManagement($team->managementLead);
		$columns[$prefix . '_management_trailing_70'] = MatchBehaviorService::normalizeTrailingManagement($team->managementTrailing70);
		$columns[$prefix . '_management_trailing_85'] = MatchBehaviorService::normalizeTrailingManagement($team->managementTrailing85);
	}

	private static function updateMatch(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match) {
		if ($match->isCompleted && (string) $match->decisionType === 'penalties') {
			// The report rows are written before the final aggregate update. They
			// therefore provide a reliable recovery path if a resumed process lost
			// its in-memory shootout counters.
			$reportShootout = array('home' => 0, 'guest' => 0);
			$result = $db->querySelect(
				'R.active_home, COUNT(*) AS hits',
				'matchreport AS R INNER JOIN spiel_text AS T ON T.id = R.message_id',
				"R.match_id = %d AND T.aktion = 'Elfmeterschiessen_Treffer' GROUP BY R.active_home",
				(int) $match->id
			);
			while ($row = $result->fetch_array()) {
				$key = !empty($row['active_home']) ? 'home' : 'guest';
				$reportShootout[$key] = (int) ($row['hits'] ?? 0);
			}
			$result->free();
			$match->shootoutHomeGoals = max((int) $match->shootoutHomeGoals, $reportShootout['home']);
			$match->shootoutGuestGoals = max((int) $match->shootoutGuestGoals, $reportShootout['guest']);
		}

		if ($match->isCompleted) {
			$columns['berechnet'] = 1;
		}

		$columns['minutes'] = $match->minute;
		$columns['soldout'] = ($match->isSoldOut) ? '1' : '0';

		// Das Ergebnis kommt ausschließlich aus den SimulationTeam-Objekten.
		// Liveticker-Texte sind Ausgabe und dürfen hier nie zurückwirken.
		$columns['home_tore'] = $match->homeTeam->getGoals();
		$columns['gast_tore'] = $match->guestTeam->getGoals();
		$columns['home_penalty_goals'] = (int) $match->shootoutHomeGoals;
		$columns['gast_penalty_goals'] = (int) $match->shootoutGuestGoals;
		$columns['home_goals_after_90'] = (int) $match->homeGoalsAfter90;
		$columns['gast_goals_after_90'] = (int) $match->guestGoalsAfter90;
		$columns['home_goals_after_120'] = (int) $match->homeGoalsAfter120;
		$columns['gast_goals_after_120'] = (int) $match->guestGoalsAfter120;
		$columns['regular_time_end_minute'] = (int) $match->regularTimeEndMinute;
		$columns['extra_time_end_minute'] = (int) $match->extraTimeEndMinute;
		$columns['first_half_stoppage_minutes'] = (int) $match->firstHalfStoppageMinutes;
		$columns['extra_first_half_stoppage_minutes'] = (int) $match->extraFirstHalfStoppageMinutes;
		$columns['live_pause_until'] = (int) $match->livePauseUntil;
		if ($match->isCompleted) {
			$homeGoals = (int) $match->homeTeam->getGoals();
			$guestGoals = (int) $match->guestTeam->getGoals();
			if ($match->decisionType === 'penalties') {
				$columns['winner_team_id'] = ((int) $match->shootoutHomeGoals > (int) $match->shootoutGuestGoals)
					? (int) $match->homeTeam->id
					: (int) $match->guestTeam->id;
			} else {
				$columns['winner_team_id'] = ($homeGoals > $guestGoals)
					? (int) $match->homeTeam->id
					: (($guestGoals > $homeGoals) ? (int) $match->guestTeam->id : 0);
			}
			$decisionType = isset($match->decisionType) ? trim((string) $match->decisionType) : '';
			if ($decisionType === '') {
				$decisionType = ($columns['winner_team_id'] > 0) ? 'regular' : 'draw';
			}
			$columns['decision_type'] = substr($decisionType, 0, 16);
		}

        // A terminal simulation is not necessarily a sporting result. Keep an
        // abandoned fixture out of league/cup result processing until adjudicated.
        $pendingAdjudication=$match->decisionType==='abandoned';
        if ($match->isCompleted && !$pendingAdjudication && RmdMatchdayTask::ready($db)) $columns['rmd_report_completed_at']=getNowAsTimestamp();
        if($pendingAdjudication) {
            $columns['berechnet']=0;$columns['blocked']=1;$columns['winner_team_id']=0;
            $columns['decision_type']='abandoned';
        }

		$columns['home_setup'] = $match->homeTeam->setup;
		$columns['gast_setup'] = $match->guestTeam->setup;
		$columns['home_formation_preset'] = (string) $match->homeTeam->formationPreset;
		$columns['gast_formation_preset'] = (string) $match->guestTeam->formationPreset;

		$columns['home_offensive'] = $match->homeTeam->offensive;
		$columns['gast_offensive'] = $match->guestTeam->offensive;

		$columns['home_noformation'] = ($match->homeTeam->noFormationSet) ? '1' : '0';
		$columns['guest_noformation'] = ($match->guestTeam->noFormationSet) ? '1' : '0';

		$columns['home_longpasses'] = ($match->homeTeam->longPasses) ? '1' : '0';
		$columns['gast_longpasses'] = ($match->guestTeam->longPasses) ? '1' : '0';

		$columns['home_counterattacks'] = ($match->homeTeam->counterattacks) ? '1' : '0';
		$columns['gast_counterattacks'] = ($match->guestTeam->counterattacks) ? '1' : '0';

		$columns['home_tactic_def'] = $match->homeTeam->tacticDef;
		$columns['home_tactic_mid'] = $match->homeTeam->tacticMid;
		$columns['home_tactic_att'] = $match->homeTeam->tacticAtt;
		$columns['home_press_def'] = $match->homeTeam->pressDef;
		$columns['home_press_mid'] = $match->homeTeam->pressMid;
		$columns['home_press_att'] = $match->homeTeam->pressAtt;
		self::appendTeamBehaviorColumns($columns, $match->homeTeam, 'home');

		$columns['gast_tactic_def'] = $match->guestTeam->tacticDef;
		$columns['gast_tactic_mid'] = $match->guestTeam->tacticMid;
		$columns['gast_tactic_att'] = $match->guestTeam->tacticAtt;
		$columns['gast_press_def'] = $match->guestTeam->pressDef;
		$columns['gast_press_mid'] = $match->guestTeam->pressMid;
		$columns['gast_press_att'] = $match->guestTeam->pressAtt;
		self::appendTeamBehaviorColumns($columns, $match->guestTeam, 'gast');

		$columns['home_morale'] = $match->homeTeam->morale;
		$columns['gast_morale'] = $match->guestTeam->morale;

		$columns['home_corners'] = (int) $match->homeTeam->cornersWon;
		$columns['gast_corners'] = (int) $match->guestTeam->cornersWon;
		$columns['home_freistoesse'] = (int) $match->homeTeam->freeKicksAwarded;
		$columns['gast_freistoesse'] = (int) $match->guestTeam->freeKicksAwarded;

		if ($match->getPlayerWithBall() != null) {
			$columns['player_with_ball'] = $match->getPlayerWithBall()->id;
		} else {
			$columns['player_with_ball'] = 0;
		}

		if ($match->getPreviousPlayerWithBall() != null) {
			$columns['prev_player_with_ball'] = $match->getPreviousPlayerWithBall()->id;
		} else {
			$columns['prev_player_with_ball'] = 0;
		}

		$columns['home_freekickplayer'] = ($match->homeTeam->freeKickPlayer != NULL) ? $match->homeTeam->freeKickPlayer->id : '';
		$columns['gast_freekickplayer'] = ($match->guestTeam->freeKickPlayer != NULL) ? $match->guestTeam->freeKickPlayer->id : '';
		$columns['home_corner_left_player'] = ($match->homeTeam->cornerLeftPlayer != NULL) ? $match->homeTeam->cornerLeftPlayer->id : '';
		$columns['home_corner_right_player'] = ($match->homeTeam->cornerRightPlayer != NULL) ? $match->homeTeam->cornerRightPlayer->id : '';
		$columns['home_freekick_left_player'] = ($match->homeTeam->freeKickLeftPlayer != NULL) ? $match->homeTeam->freeKickLeftPlayer->id : '';
		$columns['home_freekick_right_player'] = ($match->homeTeam->freeKickRightPlayer != NULL) ? $match->homeTeam->freeKickRightPlayer->id : '';
		$columns['home_penalty_player'] = ($match->homeTeam->penaltyPlayer != NULL) ? $match->homeTeam->penaltyPlayer->id : '';
		$columns['gast_corner_left_player'] = ($match->guestTeam->cornerLeftPlayer != NULL) ? $match->guestTeam->cornerLeftPlayer->id : '';
		$columns['gast_corner_right_player'] = ($match->guestTeam->cornerRightPlayer != NULL) ? $match->guestTeam->cornerRightPlayer->id : '';
		$columns['gast_freekick_left_player'] = ($match->guestTeam->freeKickLeftPlayer != NULL) ? $match->guestTeam->freeKickLeftPlayer->id : '';
		$columns['gast_freekick_right_player'] = ($match->guestTeam->freeKickRightPlayer != NULL) ? $match->guestTeam->freeKickRightPlayer->id : '';
		$columns['gast_penalty_player'] = ($match->guestTeam->penaltyPlayer != NULL) ? $match->guestTeam->penaltyPlayer->id : '';

		self::appendSubstitutionColumnsForTeam($db, $match, $match->homeTeam, 'home', $columns);
		self::appendSubstitutionColumnsForTeam($db, $match, $match->guestTeam, 'gast', $columns);

		if (class_exists('MatchWeatherService')) {
			$columns = array_merge($columns, MatchWeatherService::persistColumns($match));
		}

		$fromTable = 'spiel';
		$whereCondition = 'id = %d';
		$parameters = $match->id;

		if (class_exists('MatchesDataService')) {
			$columns = MatchesDataService::filterSpielUpdateColumns($db, $columns);
		}

		$db->queryUpdate($columns, $fromTable, $whereCondition, $parameters);

		if ($match->isCompleted && !$pendingAdjudication) {
			// Never let optional post-match automation break core simulation persistence.
			if (class_exists('MatchPreviewTextService')) {
				try {
					MatchPreviewTextService::deleteStoryCacheForMatch($db, (int) $match->id);
				} catch (\Throwable $ignored) {
				}
			}
			if (class_exists('InternationalCompetitionService')) {
				try {
					InternationalCompetitionService::processAutomationForCurrentSeason($websoccer, $db);
				} catch (\Throwable $ignored) {
				}
			}
			if (class_exists('NationalTeamTournamentService')) {
				try {
					NationalTeamTournamentService::processAutomationForCurrentSeason($websoccer, $db);
				} catch (\Throwable $ignored) {
				}
			}
			if (class_exists('ClubWorldRankingService')) {
				try {
					ClubWorldRankingService::processAfterMatchSaved($websoccer, $db, $match);
				} catch (\Throwable $ignored) {
				}
			}
			if (class_exists('StockMarketService')) {
				try {
					StockMarketService::processAutomationForCompletedMatch($websoccer, $db, (int) $match->id);
				} catch (\Throwable $failure) {
                    error_log('Vereinsbörse: Spiel '.$match->id.' konnte nicht verarbeitet werden: '.$failure->getMessage());
                    try {
                        StockMarketService::enqueueAutomationRetry($db,(int)$match->id);
                    } catch (Throwable $retryFailure) {
                        error_log('Vereinsbörse: Wiederholung konnte nicht eingereiht werden: '.$retryFailure->getMessage());
                    }
				}
			}
			if (class_exists('NewsmagazineService')) {
				try {
					NewsmagazineService::processAutoGeneration($websoccer, $db);
				} catch (\Throwable $ignored) {
				}
			}
		}
	}

	private static function updateTeamState(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match, SimulationTeam $team) {

		// field players
		if (is_array($team->positionsAndPlayers)) {
			foreach ($team->positionsAndPlayers as $positions => $players) {
				foreach ($players as $player) {
					self::updatePlayerState($websoccer, $db, $match->id, $player, '1');
				}
			}
		}

		// bench
		if (is_array($team->playersOnBench)) {
			foreach ($team->playersOnBench as $player) {
				self::updatePlayerState($websoccer, $db, $match->id, $player, 'Ersatzbank');
			}
		}

		// removed
		if (is_array($team->removedPlayers)) {
			foreach ($team->removedPlayers as $player) {
				self::updatePlayerState($websoccer, $db, $match->id, $player, 'Ausgewechselt');
			}
		}

	}

	private static function updatePlayerState(WebSoccer $websoccer, DbConnection $db, $matchId, $player, $fieldArea) {
		$fromTable = 'spiel_berechnung';
		$whereCondition = 'spieler_id = %d AND spiel_id = %d';
		$parameters = array($player->id, $matchId);

		$columns = self::getPlayerColumns($matchId, $player, $fieldArea);

		$db->queryUpdate($columns, $fromTable, $whereCondition, $parameters);
	}

	private static function getPlayerColumns($matchId, SimulationPlayer $player, $fieldArea) {
		$columns['spiel_id'] = $matchId;
		$columns['spieler_id'] = $player->id;
		$columns['team_id'] = $player->team->id;
		$columns['name'] = $player->name;
		$columns['note'] = max(1.0, min(6.0, round((float) $player->getMark(), 1)));
		$columns['minuten_gespielt'] = $player->getMinutesPlayed();
		$columns['karte_gelb'] = $player->yellowCards;
		$columns['karte_rot'] = $player->redCard;
		$columns['verletzt'] = $player->injured;
		$columns['gesperrt'] = $player->blocked;
		$columns['tore'] = $player->getGoals();
		$columns['feld'] = $fieldArea;
		$columns['position'] = $player->position;
		$columns['position_main'] = $player->mainPosition;
		$columns['age'] = $player->age;

		$columns['w_staerke'] = $player->strength;
		$columns['w_technik'] = $player->strengthTech;
		$columns['w_kondition'] = $player->strengthStamina;
		$columns['w_frische'] = $player->strengthFreshness;
		$columns['w_zufriedenheit'] = $player->strengthSatisfaction;

		$columns['ballcontacts'] = max(0, min(65535, (int) $player->getBallContacts()));
		$columns['wontackles'] = $player->getWonTackles();
		$columns['losttackles'] = $player->getLostTackles();
		$columns['shoots'] = $player->getShoots();
		$columns['passes_successed'] = $player->getPassesSuccessed();
		$columns['passes_failed'] = $player->getPassesFailed();
		$columns['assists'] = $player->getAssists();
		$columns['interceptions'] = $player->getInterceptions();
		$columns['fouls_committed'] = $player->getFoulsCommitted();
		$columns['fouls_suffered'] = $player->getFoulsSuffered();
		$columns['saves'] = $player->getSaves();
		$columns['shots_on_target'] = $player->getShotsOnTarget();
		$columns['big_chances_missed'] = $player->getBigChancesMissed();
		$columns['goals_inside_box'] = $player->getGoalsInsideBox();
		$columns['goals_outside_box'] = $player->getGoalsOutsideBox();
		$columns['dribbles_won'] = $player->getDribblesWon();
		$columns['ball_losses'] = $player->getBallLosses();
		$columns['blocked_shots'] = $player->getBlockedShots();
		$columns['errors_leading_to_shots'] = $player->getErrorsLeadingToShots();
		$columns['errors_leading_to_goals'] = $player->getErrorsLeadingToGoals();
		$columns['ball_wins_final_third'] = $player->getBallWinsFinalThird();
		$columns['recoveries'] = $player->getRecoveries();
		$columns['goalkeeper_catches'] = $player->getGoalkeeperCatches();
		$columns['goalkeeper_parries'] = $player->getGoalkeeperParries();
		$columns['saves_inside_box'] = $player->getSavesInsideBox();
		$columns['saves_outside_box'] = $player->getSavesOutsideBox();
		$columns['goals_conceded_inside_box'] = $player->getGoalsConcededInsideBox();
		$columns['goals_conceded_outside_box'] = $player->getGoalsConcededOutsideBox();
		$columns['sprint_duels_won'] = $player->getSprintDuelsWon();
		$runM = $player->getRunDistanceM();
		if (class_exists('MatchPitchReportService')) {
			$runM = MatchPitchReportService::sanitizeRunDistanceMeters($runM, $player->getMinutesPlayed());
		} else {
			$runM = self::sanitizeRunDistanceMeters($runM, $player->getMinutesPlayed());
		}
		$columns['run_distance_m'] = $runM;
		$columns['performance_score'] = class_exists('PlayerPerformanceScoreService')
			? PlayerPerformanceScoreService::computeForSimulationPlayer($player)
			: 0;

		return $columns;
	}

	private static function sanitizeRunDistanceMeters($runDistanceM, $minutesPlayed) {
		$m = max(0, (int) $runDistanceM);
		$min = max(0, (int) $minutesPlayed);
		if ($min < 1) {
			return 0;
		}
		$cap = max(1800, min(13500, (int) round($min * 150)));
		if ($m > $cap) {
			$est = (int) round($min * 108);
			return max(0, min($cap, $est));
		}
		return $m;
	}

	private static function loadTeam(WebSoccer $websoccer, DbConnection $db, $matchId, SimulationTeam $team) {

		// get players
		$columns['spieler_id'] = 'player_id';
		$columns['name'] = 'name';
		$columns['note'] = 'mark';
		$columns['minuten_gespielt'] = 'minutes_played';
		$columns['karte_gelb'] = 'yellow_cards';
		$columns['karte_rot'] = 'red_cards';
		$columns['verletzt'] = 'injured';
		$columns['gesperrt'] = 'blocked';
		$columns['tore'] = 'goals';
		$columns['feld'] = 'field_area';
		$columns['position'] = 'position';
		$columns['position_main'] = 'main_position';
		$columns['age'] = 'age';

		$columns['w_staerke'] = 'strength';
		$columns['w_technik'] = 'strength_tech';
		$columns['w_kondition'] = 'strength_stamina';
		$columns['w_frische'] = 'strength_freshness';
		$columns['w_zufriedenheit'] = 'strength_satisfaction';

		$columns['ballcontacts'] = 'ballcontacts';
		$columns['wontackles'] = 'wontackles';
		$columns['losttackles'] = 'losttackles';
		$columns['shoots'] = 'shoots';
		$columns['passes_successed'] = 'passes_successed';
		$columns['passes_failed'] = 'passes_failed';
		$columns['assists'] = 'assists';
		$columns['interceptions'] = 'interceptions';
		$columns['fouls_committed'] = 'fouls_committed';
		$columns['fouls_suffered'] = 'fouls_suffered';
		$columns['saves'] = 'saves';
		$columns['shots_on_target'] = 'shots_on_target';
		$columns['big_chances_missed'] = 'big_chances_missed';
		$columns['goals_inside_box'] = 'goals_inside_box';
		$columns['goals_outside_box'] = 'goals_outside_box';
		$columns['dribbles_won'] = 'dribbles_won';
		$columns['ball_losses'] = 'ball_losses';
		$columns['blocked_shots'] = 'blocked_shots';
		$columns['errors_leading_to_shots'] = 'errors_leading_to_shots';
		$columns['errors_leading_to_goals'] = 'errors_leading_to_goals';
		$columns['ball_wins_final_third'] = 'ball_wins_final_third';
		$columns['recoveries'] = 'recoveries';
		$columns['goalkeeper_catches'] = 'goalkeeper_catches';
		$columns['goalkeeper_parries'] = 'goalkeeper_parries';
		$columns['saves_inside_box'] = 'saves_inside_box';
		$columns['saves_outside_box'] = 'saves_outside_box';
		$columns['goals_conceded_inside_box'] = 'goals_conceded_inside_box';
		$columns['goals_conceded_outside_box'] = 'goals_conceded_outside_box';
		$columns['sprint_duels_won'] = 'sprint_duels_won';
		$columns['run_distance_m'] = 'run_distance_m';
		$columns['performance_score'] = 'performance_score';

		$fromTable = 'spiel_berechnung';
		$whereCondition = 'spiel_id = %d AND team_id = %d ORDER BY id ASC';
		$parameters = array($matchId, $team->id);

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);
		while ($playerinfo = $result->fetch_array()) {

			$player = new SimulationPlayer($playerinfo['player_id'], $team, $playerinfo['position'], $playerinfo['main_position'], '', '',
					$playerinfo['mark'], $playerinfo['age'], $playerinfo['strength'], $playerinfo['strength_tech'],
					$playerinfo['strength_stamina'], $playerinfo['strength_freshness'], $playerinfo['strength_satisfaction']);
			self::_hydratePlayerSimulationExtras($db, $player);

			$player->name = $playerinfo['name'];
			$player->setBallContacts($playerinfo['ballcontacts']);
			$player->setWonTackles($playerinfo['wontackles']);
			$player->setLostTackles($playerinfo['losttackles']);
			$player->setGoals($playerinfo['goals']);
			$player->setShoots($playerinfo['shoots']);
			$player->setPassesSuccessed($playerinfo['passes_successed']);
			$player->setPassesFailed($playerinfo['passes_failed']);
			$player->setAssists($playerinfo['assists']);
			if (isset($playerinfo['interceptions'])) {
				$player->setInterceptions((int) $playerinfo['interceptions']);
			}
			if (isset($playerinfo['fouls_committed'])) {
				$player->setFoulsCommitted((int) $playerinfo['fouls_committed']);
			}
			if (isset($playerinfo['fouls_suffered'])) {
				$player->setFoulsSuffered((int) $playerinfo['fouls_suffered']);
			}
			if (isset($playerinfo['saves'])) {
				$player->setSaves((int) $playerinfo['saves']);
			}
			if (isset($playerinfo['shots_on_target'])) { $player->setShotsOnTarget((int) $playerinfo['shots_on_target']); }
			if (isset($playerinfo['big_chances_missed'])) { $player->setBigChancesMissed((int) $playerinfo['big_chances_missed']); }
			if (isset($playerinfo['goals_inside_box'])) { $player->setGoalsInsideBox((int) $playerinfo['goals_inside_box']); }
			if (isset($playerinfo['goals_outside_box'])) { $player->setGoalsOutsideBox((int) $playerinfo['goals_outside_box']); }
			if (isset($playerinfo['dribbles_won'])) { $player->setDribblesWon((int) $playerinfo['dribbles_won']); }
			if (isset($playerinfo['ball_losses'])) { $player->setBallLosses((int) $playerinfo['ball_losses']); }
			if (isset($playerinfo['blocked_shots'])) { $player->setBlockedShots((int) $playerinfo['blocked_shots']); }
			if (isset($playerinfo['errors_leading_to_shots'])) { $player->setErrorsLeadingToShots((int) $playerinfo['errors_leading_to_shots']); }
			if (isset($playerinfo['errors_leading_to_goals'])) { $player->setErrorsLeadingToGoals((int) $playerinfo['errors_leading_to_goals']); }
			if (isset($playerinfo['ball_wins_final_third'])) { $player->setBallWinsFinalThird((int) $playerinfo['ball_wins_final_third']); }
			if (isset($playerinfo['recoveries'])) { $player->setRecoveries((int) $playerinfo['recoveries']); }
			if (isset($playerinfo['goalkeeper_catches'])) { $player->setGoalkeeperCatches((int) $playerinfo['goalkeeper_catches']); }
			if (isset($playerinfo['goalkeeper_parries'])) { $player->setGoalkeeperParries((int) $playerinfo['goalkeeper_parries']); }
			if (isset($playerinfo['saves_inside_box'])) { $player->setSavesInsideBox((int) $playerinfo['saves_inside_box']); }
			if (isset($playerinfo['saves_outside_box'])) { $player->setSavesOutsideBox((int) $playerinfo['saves_outside_box']); }
			if (isset($playerinfo['goals_conceded_inside_box'])) { $player->setGoalsConcededInsideBox((int) $playerinfo['goals_conceded_inside_box']); }
			if (isset($playerinfo['goals_conceded_outside_box'])) { $player->setGoalsConcededOutsideBox((int) $playerinfo['goals_conceded_outside_box']); }
			if (isset($playerinfo['sprint_duels_won'])) { $player->setSprintDuelsWon((int) $playerinfo['sprint_duels_won']); }
			if (isset($playerinfo['run_distance_m'])) { $player->setRunDistanceM((int) $playerinfo['run_distance_m']); }
			$player->setMinutesPlayed($playerinfo['minutes_played'], FALSE);

			$player->yellowCards = $playerinfo['yellow_cards'];
			$player->redCard = $playerinfo['red_cards'];
			$player->injured = $playerinfo['injured'];
			$player->blocked = $playerinfo['blocked'];

			// add player
			self::$_addedPlayers[$player->id] = $player;

			if ($playerinfo['field_area'] == 'Ausgewechselt') {
				$team->removedPlayers[$player->id] = $player;
			} else if ($playerinfo['field_area'] == 'Ersatzbank') {
				$team->playersOnBench[$player->id] = $player;
			} else {
				$team->positionsAndPlayers[$player->position][] = $player;
			}
		}
		$result->free();

	}

	private static function countExecutedSubstitutions(DbConnection $db, $matchId, $activeHome) {
		$result = $db->querySelect(
			'COUNT(*) AS substitutions_count',
			'matchreport AS R INNER JOIN spiel_text AS T ON T.id = R.message_id',
			"R.match_id = %d AND R.active_home = '%s' AND T.aktion IN ('Auswechslung','ymreport_substitution')",
			array((int) $matchId, $activeHome ? '1' : '0'),
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return min(SimulationHelper::MAX_SUBSTITUTIONS_PER_TEAM, max(0, (int) ($row['substitutions_count'] ?? 0)));
	}

	private static function _hydratePlayerSimulationExtras(DbConnection $db, SimulationPlayer $player) {
		$columns = array('groesse' => 'heightCm');
		for ($i = 1; $i <= 8; $i++) {
			$columns['pa_' . $i] = 'paSlot' . $i;
		}
		for ($i = 1; $i <= 3; $i++) {
			$columns['ps_' . $i] = 'playstyleSlot' . $i;
		}
		try {
			$result = $db->querySelect($columns, 'spieler', 'id = %d', (int) $player->id, 1);
			$row = $result ? $result->fetch_array() : null;
			if ($result && method_exists($result, 'free')) {
				$result->free();
			}
			if (!$row) {
				return;
			}
			$player->heightCm = isset($row['heightCm']) ? (int) $row['heightCm'] : 0;
			$slots = array();
			for ($i = 1; $i <= 8; $i++) {
				$slots[] = isset($row['paSlot' . $i]) ? (int) $row['paSlot' . $i] : 50;
			}
			$player->paSlots = $slots;
			$styles = array();
			for ($i = 1; $i <= 3; $i++) {
				$style = isset($row['playstyleSlot' . $i]) ? trim((string) $row['playstyleSlot' . $i]) : '';
				if ($style !== '') {
					$styles[] = $style;
				}
			}
			$player->playstyleIds = $styles;
		} catch (\Throwable $ignored) {
			// Simulation must continue even if optional player metadata cannot be reloaded.
		}
	}

	/**
	 * Live-Wechsel: Einwechselspieler muss in spiel_berechnung (Ersatzbank) existieren, sonst lädt die Sim den Wechsel nicht.
	 */
	public static function ensureBenchPlayerForLiveSubstitution(WebSoccer $websoccer, DbConnection $db, $matchId, $teamId, $playerId, ?SimulationTeam $team = null) {
		$matchId = (int) $matchId;
		$teamId = (int) $teamId;
		$playerId = (int) $playerId;
		if ($matchId < 1 || $teamId < 1 || $playerId < 1) {
			return;
		}
		if (TrainingPhysicalService::leave($db, false, TrainingPhysicalService::matchTime($db, false, $matchId), [$playerId])) {
			return;
		}
		$targetTeam = ($team instanceof SimulationTeam) ? $team : null;
		if ($targetTeam !== null && isset($targetTeam->playersOnBench[$playerId])) {
			return;
		}
		self::ensureExtendedStatsSchema($db);
		$needsDbRow = true;
		$existing = $db->querySelect('id', 'spiel_berechnung', 'spiel_id = %d AND spieler_id = %d', array($matchId, $playerId), 1);
		if ($existing) {
			$row = $existing->fetch_array();
			$existing->free();
			if ($row && isset($row['id'])) {
				$needsDbRow = false;
			}
		}
		$columns = array(
			'id' => 'id',
			'vorname' => 'firstname',
			'nachname' => 'lastname',
			'kunstname' => 'pseudonym',
			'position' => 'position',
			'position_main' => 'mainPosition',
			'position_second' => 'secondPosition',
			'position_third' => 'thirdPosition',
			'age' => 'age',
			'w_staerke' => 'strength',
			'w_technik' => 'technique',
			'w_kondition' => 'stamina',
			'w_frische' => 'freshness',
			'w_zufriedenheit' => 'satisfaction',
		);
		$result = $db->querySelect($columns, 'spieler', 'id = %d AND verein_id = %d', array($playerId, $teamId), 1);
		$playerinfo = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		if (!$playerinfo || !isset($playerinfo['id'])) {
			return;
		}
		$mapping = SimulationHelper::getPositionsMapping();
		$mainPosition = trim((string) ($playerinfo['mainPosition'] ?? ''));
		$position = isset($mapping[$mainPosition]) ? $mapping[$mainPosition] : (string) ($playerinfo['position'] ?? PLAYER_POSITION_MIDFIELD);
		$benchTeam = ($targetTeam !== null) ? $targetTeam : new SimulationTeam($teamId);
		$player = new SimulationPlayer(
			$playerId,
			$benchTeam,
			$position,
			$mainPosition,
			(string) ($playerinfo['secondPosition'] ?? ''),
			(string) ($playerinfo['thirdPosition'] ?? ''),
			3.0,
			(int) ($playerinfo['age'] ?? 0),
			(int) ($playerinfo['strength'] ?? 0),
			(int) ($playerinfo['technique'] ?? 0),
			(int) ($playerinfo['stamina'] ?? 0),
			(int) ($playerinfo['freshness'] ?? 0),
			(int) ($playerinfo['satisfaction'] ?? 0)
		);
		$pseudonym = trim((string) ($playerinfo['pseudonym'] ?? ''));
		if (strlen($pseudonym)) {
			$player->name = $pseudonym;
		} else {
            $player->name = trim(preg_replace('/(?:^|\s)[–—-](?=\s|$)/u',' ',trim((string) ($playerinfo['firstname'] ?? '') . ' ' . (string) ($playerinfo['lastname'] ?? ''))));
		}
		if ($needsDbRow) {
			self::createSimulationRecord($websoccer, $db, $matchId, $player, TRUE);
		}
		if ($targetTeam !== null) {
			$targetTeam->playersOnBench[$playerId] = $player;
		}
		if (self::$_addedPlayers === null) {
			self::$_addedPlayers = array();
		}
		self::$_addedPlayers[$playerId] = $player;
	}

	/**
	 * Liest Wechsel-Felder aus $matchinfo (verschiedene Alias-Konventionen im Projekt).
	 *
	 * @param array<string,mixed> $matchinfo
	 * @param string $infoPrefix z. B. home_sub, guest_sub
	 * @param int $subNo 1..5
	 * @param string $field out|in|minute|condition|position
	 * @return mixed|null
	 */
	private static function matchinfoSubstitutionField(array $matchinfo, $infoPrefix, $subNo, $field) {
		$subNo = (int) $subNo;
		$formPrefix = (strpos((string) $infoPrefix, 'home') === 0) ? 'home' : 'guest';
		$keys = array(
			$infoPrefix . $subNo . '_' . $field,
			$infoPrefix . '_' . $subNo . '_' . $field,
			$formPrefix . '_formation_sub' . $subNo . '_' . $field,
		);
		foreach ($keys as $key) {
			if (array_key_exists($key, $matchinfo) && $matchinfo[$key] !== '' && $matchinfo[$key] !== null) {
				return $matchinfo[$key];
			}
		}
		return null;
	}

	/**
	 * @param array<string,mixed> $matchinfo
	 */
	private static function attachPlannedSubstitutionsFromMatchInfo(WebSoccer $websoccer, DbConnection $db, array $matchinfo, SimulationTeam $team, $infoPrefix, $matchId) {
		$infoPrefix = (string) $infoPrefix;
		$matchId = (int) $matchId;
		$team->substitutions = array();
		$seenIn = array();
		$seenOut = array();

		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$outId = (int) (self::matchinfoSubstitutionField($matchinfo, $infoPrefix, $subNo, 'out') ?? 0);
			$inId = (int) (self::matchinfoSubstitutionField($matchinfo, $infoPrefix, $subNo, 'in') ?? 0);
			$minute = self::normalizeSubstitutionMinuteFromDb(self::matchinfoSubstitutionField($matchinfo, $infoPrefix, $subNo, 'minute') ?? 0);
			if ($outId < 1 || $inId < 1 || $minute === null || $minute < 1) {
				continue;
			}
			if ($minute === SimulationHelper::SUB_MINUTE_DEFERRED) {
				continue;
			}
			if (isset($seenIn[$inId]) || isset($seenOut[$outId])) {
				continue;
			}

			$playerIn = self::resolveSubstitutionPlayer($websoccer, $db, $matchId, $team, $inId, FALSE);
			$playerOut = self::resolveSubstitutionPlayer($websoccer, $db, $matchId, $team, $outId, TRUE);
			if ($playerIn === null || $playerOut === null) {
				continue;
			}

			$seenIn[$inId] = TRUE;
			$seenOut[$outId] = TRUE;
			$condition = self::matchinfoSubstitutionField($matchinfo, $infoPrefix, $subNo, 'condition');
			$position = self::matchinfoSubstitutionField($matchinfo, $infoPrefix, $subNo, 'position');
			$team->substitutions[] = new SimulationSubstitution(
				$minute,
				$playerIn,
				$playerOut,
				$condition,
				$position
			);
		}

		// Immer auch spiel.home_w* / gast_w* lesen (Match-SELECT kann Aliase filtern oder veralten).
		$dbPrefix = (strpos($infoPrefix, 'home') === 0) ? 'home' : 'gast';
		self::attachPlannedSubstitutionsFromSpielRow($websoccer, $db, $team, $matchId, $dbPrefix, $seenIn, $seenOut);
	}

	/**
	 * Fallback: Wechsel direkt aus spiel.gast_w* / home_w* (falls Match-SELECT-Aliase fehlen).
	 */
	private static function attachPlannedSubstitutionsFromSpielRow(WebSoccer $websoccer, DbConnection $db, SimulationTeam $team, $matchId, $dbPrefix, array &$seenIn, array &$seenOut) {
		$dbSubs = self::readPlannedSubstitutionsFromSpiel($db, (int) $matchId, (string) $dbPrefix);
		foreach ($dbSubs as $dbSub) {
			$outId = (int) $dbSub['out'];
			$inId = (int) $dbSub['in'];
			$minute = (int) $dbSub['minute'];
			if ($outId < 1 || $inId < 1 || $minute < 1 || isset($seenIn[$inId]) || isset($seenOut[$outId])) {
				continue;
			}
			$playerIn = self::resolveSubstitutionPlayer($websoccer, $db, (int) $matchId, $team, $inId, FALSE);
			$playerOut = self::resolveSubstitutionPlayer($websoccer, $db, (int) $matchId, $team, $outId, TRUE);
			if ($playerIn === null || $playerOut === null) {
				continue;
			}
			$seenIn[$inId] = TRUE;
			$seenOut[$outId] = TRUE;
			$team->substitutions[] = new SimulationSubstitution(
				$minute,
				$playerIn,
				$playerOut,
				$dbSub['condition'] ?? null,
				$dbSub['position'] ?? null
			);
		}
	}

	/**
	 * @return SimulationPlayer|null
	 */
	private static function resolveSubstitutionPlayer(WebSoccer $websoccer, DbConnection $db, $matchId, SimulationTeam $team, $playerId, $mustBeOnField) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return null;
		}
		if (isset(self::$_addedPlayers[$playerId])) {
			$player = self::$_addedPlayers[$playerId];
			if ($mustBeOnField) {
				if (isset($team->removedPlayers[$playerId])) {
					return null;
				}
				return self::findPlayerOnField($team, $playerId);
			}
			if (isset($team->playersOnBench[$playerId])) {
				return $team->playersOnBench[$playerId];
			}
			if (isset($team->removedPlayers[$playerId])) {
				return null;
			}
			return self::findPlayerOnField($team, $playerId) ? null : $player;
		}
		if ($mustBeOnField) {
			return self::findPlayerOnField($team, $playerId);
		}
		self::ensureBenchPlayerForLiveSubstitution($websoccer, $db, $matchId, (int) $team->id, $playerId, $team);
		if (isset(self::$_addedPlayers[$playerId]) && isset($team->playersOnBench[$playerId])) {
			return $team->playersOnBench[$playerId];
		}
		return null;
	}

	/**
	 * @return SimulationPlayer|null
	 */
	private static function findPlayerOnField(SimulationTeam $team, $playerId) {
		$playerId = (int) $playerId;
		if (!is_array($team->positionsAndPlayers)) {
			return null;
		}
		foreach ($team->positionsAndPlayers as $players) {
			if (!is_array($players)) {
				continue;
			}
			foreach ($players as $player) {
				if ($player instanceof SimulationPlayer && (int) $player->id === $playerId) {
					return $player;
				}
			}
		}
		return null;
	}

	/**
	 * @param array<string,mixed> $columns
	 */
	private static function appendSubstitutionColumnsForTeam(DbConnection $db, SimulationMatch $match, SimulationTeam $team, $dbPrefix, array &$columns) {
		$dbPrefix = (string) $dbPrefix;
		$memorySubs = is_array($team->substitutions) ? SimulationHelper::filterSubstitutionsForPersistence($team->substitutions) : array();
		$dbSubs = self::readPlannedSubstitutionsFromSpiel($db, (int) $match->id, $dbPrefix);
		$memorySubs = array_values(array_filter($memorySubs, function ($sub) use ($team) {
			return isset($sub->playerOut->id, $sub->playerIn->id)
				&& !isset($team->removedPlayers[(int) $sub->playerOut->id])
				&& isset($team->playersOnBench[(int) $sub->playerIn->id]);
		}));
		$dbSubs = array_values(array_filter($dbSubs, function ($sub) use ($team) {
			return !isset($team->removedPlayers[(int) $sub['out']])
				&& isset($team->playersOnBench[(int) $sub['in']]);
		}));
		$merged = self::mergePlannedSubstitutionsForPersistence($memorySubs, $dbSubs);
		$merged = array_slice($merged, 0, 5);

		// Clear stale/executed slots before writing the currently pending plans.
		for ($slot = 1; $slot <= 5; $slot++) {
			$columns[$dbPrefix . '_w' . $slot . '_raus'] = 0;
			$columns[$dbPrefix . '_w' . $slot . '_rein'] = 0;
			$columns[$dbPrefix . '_w' . $slot . '_minute'] = 0;
			$columns[$dbPrefix . '_w' . $slot . '_condition'] = '';
			$columns[$dbPrefix . '_w' . $slot . '_position'] = '';
		}

		for ($subIndex = 0; $subIndex < count($merged); $subIndex++) {
			$sub = $merged[$subIndex];
			$slot = $subIndex + 1;
			$columns[$dbPrefix . '_w' . $slot . '_raus'] = (int) $sub['out'];
			$columns[$dbPrefix . '_w' . $slot . '_rein'] = (int) $sub['in'];
			$columns[$dbPrefix . '_w' . $slot . '_minute'] = self::substitutionMinuteForDb($sub['minute']);
			$columns[$dbPrefix . '_w' . $slot . '_condition'] = (string) ($sub['condition'] ?? '');
			$columns[$dbPrefix . '_w' . $slot . '_position'] = (string) ($sub['position'] ?? '');
		}
	}

	/**
	 * @return array<int, array{out:int,in:int,minute:int,condition:string,position:string}>
	 */
	private static function readPlannedSubstitutionsFromSpiel(DbConnection $db, $matchId, $dbPrefix) {
		$matchId = (int) $matchId;
		$out = array();
		if ($matchId < 1) {
			return $out;
		}
		$select = array();
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$select[$dbPrefix . '_w' . $subNo . '_raus'] = 'o' . $subNo;
			$select[$dbPrefix . '_w' . $subNo . '_rein'] = 'i' . $subNo;
			$select[$dbPrefix . '_w' . $subNo . '_minute'] = 'm' . $subNo;
			$select[$dbPrefix . '_w' . $subNo . '_condition'] = 'c' . $subNo;
			$select[$dbPrefix . '_w' . $subNo . '_position'] = 'p' . $subNo;
		}
		$filtered = MatchesDataService::filterSpielSelectColumns($db, $select);
		if (!count($filtered) && class_exists('MatchesDataService')) {
			MatchesDataService::resetSpielSchemaRuntimeCache();
			$filtered = MatchesDataService::filterSpielSelectColumns($db, $select);
		}
		if (!count($filtered)) {
			return $out;
		}
		$result = $db->querySelect($filtered, 'spiel', 'id = %d', $matchId, 1);
		$row = $result->fetch_array();
		$result->free();
		if (!is_array($row)) $row = array();
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$outId = (int) ($row['o' . $subNo] ?? 0);
			$inId = (int) ($row['i' . $subNo] ?? 0);
			$minute = self::normalizeSubstitutionMinuteFromDb($row['m' . $subNo] ?? 0);
			if ($outId < 1 || $inId < 1 || $minute === null || $minute < 1 || $minute === SimulationHelper::SUB_MINUTE_DEFERRED) {
				continue;
			}
			$out[] = array(
				'out' => $outId,
				'in' => $inId,
				'minute' => (int) $minute,
				'condition' => (string) ($row['c' . $subNo] ?? ''),
				'position' => (string) ($row['p' . $subNo] ?? ''),
			);
		}
		return $out;
	}

	/**
	 * @param array $memorySubs SimulationSubstitution[]
	 * @param array<int, array<string,mixed>> $dbSubs
	 * @return array<int, array<string,mixed>>
	 */
	private static function mergePlannedSubstitutionsForPersistence(array $memorySubs, array $dbSubs) {
		$merged = array();
		$usedOut = array();
		$usedIn = array();

		foreach ($memorySubs as $sub) {
			if (!isset($sub->playerOut, $sub->playerIn)) {
				continue;
			}
			$minute = (int) $sub->minute;
			if ($minute < 1 || $minute === SimulationHelper::SUB_MINUTE_DEFERRED) {
				continue;
			}
			$oid = (int) $sub->playerOut->id;
			$iid = (int) $sub->playerIn->id;
			if ($oid < 1 || $iid < 1 || isset($usedOut[$oid]) || isset($usedIn[$iid])) {
				continue;
			}
			$usedOut[$oid] = TRUE;
			$usedIn[$iid] = TRUE;
			$merged[] = array(
				'out' => $oid,
				'in' => $iid,
				'minute' => $minute,
				'condition' => (string) ($sub->condition ?? ''),
				'position' => (string) ($sub->position ?? ''),
			);
		}

		foreach ($dbSubs as $dbSub) {
			$oid = (int) $dbSub['out'];
			$iid = (int) $dbSub['in'];
			if ($oid < 1 || $iid < 1 || isset($usedOut[$oid]) || isset($usedIn[$iid])) {
				continue;
			}
			$usedOut[$oid] = TRUE;
			$usedIn[$iid] = TRUE;
			$merged[] = $dbSub;
		}

		usort($merged, function ($a, $b) {
			return (int) $a['minute'] - (int) $b['minute'];
		});

		return $merged;
	}

	/**
	 * spiel.home_w*_minute columns are signed TINYINT (-128..127). Deferred-marker 999 from legacy builds must not reach MySQL.
	 *
	 * @param mixed $minute
	 * @return int|null
	 */
	private static function substitutionMinuteForDb($minute) {
		if ($minute === null || $minute === '') {
			return null;
		}
		$m = (int) $minute;
		if ($m === 999 && class_exists('SimulationHelper')) {
			return SimulationHelper::SUB_MINUTE_DEFERRED;
		}
		if ($m < 0 || $m > 127) {
			return null;
		}
		return $m;
	}

	/**
	 * @param mixed $minute
	 * @return int|null
	 */
	private static function normalizeSubstitutionMinuteFromDb($minute) {
		if ($minute === null || $minute === '') {
			return null;
		}
		$m = (int) $minute;
		if ($m === 999 && class_exists('SimulationHelper')) {
			return SimulationHelper::SUB_MINUTE_DEFERRED;
		}
		return $m;
	}
}

?>
