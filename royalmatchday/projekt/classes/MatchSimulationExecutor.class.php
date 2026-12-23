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

/**
 * Finds matches to simulate, initializes them and triggers their simulation.
 *
 * @author Ingo Hofmann
 */
class MatchSimulationExecutor {

	/**
	 * Wall-clock budget for one cron batch. AbstractJob disables the PHP time
	 * limit, so without this the host kills the request mid-batch and the
	 * scheduler row stays at 'running' with no error ever recorded.
	 */
	const MAX_BATCH_SECONDS = 45;

	/** @var int */
	private static $_forceMatchId = 0;

	/** @var bool */
	private static $_forceFullCatchup = false;

	/** @var int Optional minute chunk for the browser-driven live runtime. */
	private static $_forceInterval = 0;

	/** @var bool */
	private static $_exposeSimulationErrors = false;

	/** @var bool Run a spatial checkpoint to its end under its original strategy, even if sim_strategy now differs. */
	private static $_allowSavedSpatialContinuation = false;

	/** @var array<int,bool> Per-run memo of matches with a saved spatial checkpoint (avoids repeated SHOW TABLES). */
	private static $_spatialCheckpointCache = array();
	/** @var bool|null Einmalige Prüfung, ob überhaupt räumliche Checkpoints existieren. */
	private static $_hasAnySpatialCheckpoint = null;

	/**
	 * Gets matches to simulate, registers simulation obervers, creates internal data model (loading data from the database)
	 * and eventually calls the Simulator. After simulation, it stores the current state.
	 * Additionally, it triggers also youth matches simulation, in case maximum number of matches has not exceeded yet.
	 *
	 * @param WebSoccer $websoccer request context.
	 * @param DbConnection $db database connection.
	 */
	public static function simulateOpenMatches(WebSoccer $websoccer, DbConnection $db, $deadline = 0.0) {
		if (RmdTestSeasonRun::blocksRegularWork($db)) return;
		// Parteien mit gespeichertem räumlichem Checkpoint werden grundsätzlich
		// mit ihrer eigenen Engine zu Ende geführt (auch im Cron-Batch).
		self::$_allowSavedSpatialContinuation = true;
		self::$_spatialCheckpointCache = array();
		self::$_hasAnySpatialCheckpoint = null;
		self::releaseStaleBlockedMatches($db, 90);

		if (class_exists('FormationDataService')) {
			FormationDataService::ensureBenchSchema($db);
		}
		if (class_exists('TrainingcampsDataService')) {
			TrainingcampsDataService::ensureSchema($db);
		}
		PlayersDataService::ensureSpielerStatusColumn($db);
		// Optional extended stats columns for player match records and match
		// aggregate columns used by the simulation SELECT itself.
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureExtendedStatsSchema($db);
			SimulationStateHelper::ensureMatchAggregateSchema($db);
			SimulationStateHelper::ensureLiveMatchTacticSchema($db);
		}
		if (class_exists('MatchWeatherService')) {
			MatchWeatherService::ensureSchema($db);
		}
		if (class_exists('RefereeDataService')) {
			RefereeDataService::ensureSchema($db);
		}
		if (class_exists('CompetitionContextService')) {
			CompetitionContextService::ensureSpielTextContextColumns($db);
		}
		if (!class_exists('MatchesDataService', false)) {
			$matchesDataServiceFile = __DIR__ . '/services/MatchesDataService.class.php';
			if (is_file($matchesDataServiceFile)) {
				require_once $matchesDataServiceFile;
			}
		}
		if (class_exists('MatchesDataService')) {
			MatchesDataService::resetSpielSchemaRuntimeCache();
		}
		// Versionsgebündelte Liveticker-Texte einmalig auch in eine bereits
		// laufende Installation übernehmen. Der Seeder erkennt das installierte
		// Paket persistent und stellt später bewusst gelöschte Admin-Texte nicht
		// erneut her.
		if (!class_exists('LivetickerBundledTextSeeder', false)) {
			$livetickerSeederFile = __DIR__ . '/services/LivetickerBundledTextSeeder.class.php';
			if (is_file($livetickerSeederFile)) {
				require_once $livetickerSeederFile;
			}
		}
		if (class_exists('LivetickerBundledTextSeeder', false)) {
			LivetickerBundledTextSeeder::ensureBundledTexts($db);
		}
		if (class_exists('MatchAwardsService')) {
			MatchAwardsService::ensureSchema($db);
		}

		$forceMatchId = (int) self::$_forceMatchId;
		$fullMatchEngine = RmdTestSeasonCenter::fullMatchEngine($db);
		if (!$fullMatchEngine && $forceMatchId > 0 && self::trySimulateForcedBackgroundMatch($websoccer, $db, $forceMatchId)) {
			return;
		}

		$strategyOverride = null;
		$configuredStrategy = getConfig('sim_strategy', 'DefaultSimulationStrategy');
		if ($configuredStrategy !== 'DiscreteSpatialMatchStrategy'
			&& self::hasAnySavedSpatialCheckpoint($db)) {
			// Mindestens eine offene Partie wurde räumlich begonnen. Der Batch
			// spielt sie mit ihrer eigenen Engine zu Ende, auch wenn sim_strategy
			// inzwischen auf DefaultSimulationStrategy steht. Ohne diesen
			// strategieweiten Override scheiterte jede solche Partie an der
			// Fortsetzungsprüfung, weil der Simulator vorher festgelegt wird.
			$strategyOverride = 'DiscreteSpatialMatchStrategy';
		}
		$simulator = new Simulator($db, $websoccer, false, $strategyOverride);

		// add creating match report texts
		$strategy = $simulator->getSimulationStrategy();
		$simulationObservers = explode(',',getConfig('sim_simulation_observers'));
		foreach ($simulationObservers as $observerClassName) {
			$observerClass = trim($observerClassName);
			if (strlen($observerClass)) {
				$strategy->attachObserver(new $observerClass($websoccer, $db));
			}
		}

		$simulatorObservers = explode(',',getConfig('sim_simulator_observers'));
		foreach ($simulatorObservers as $observerClassName) {
			$observerClass = trim($observerClassName);
			if (strlen($observerClass)) {
				$simulator->attachObserver(new $observerClass($websoccer, $db));
			}
		}

		// find and execute open matches
		$fromTable = 'spiel AS M';
		$fromTable .= ' INNER JOIN verein AS HOME_T ON HOME_T.id = M.home_verein';
		$fromTable .= ' INNER JOIN verein AS GUEST_T ON GUEST_T.id = M.gast_verein';
		$fromTable .= ' LEFT JOIN liga AS L_MATCH ON L_MATCH.id = COALESCE(NULLIF(M.liga_id,0), HOME_T.liga_id)';
		$fromTable .= ' LEFT JOIN stadion AS EDITORIAL_STADIUM ON EDITORIAL_STADIUM.id = COALESCE(NULLIF(M.stadion_id,0), HOME_T.stadion_id)';
		$fromTable .= ' LEFT JOIN liga AS HOME_LAND_LIGA ON HOME_LAND_LIGA.id = HOME_T.liga_id';
		$fromTable .= ' LEFT JOIN aufstellung AS HOME_F ON HOME_F.match_id = M.id AND HOME_F.verein_id = M.home_verein';
		$fromTable .= ' LEFT JOIN aufstellung AS GUEST_F ON GUEST_F.match_id = M.id AND GUEST_F.verein_id = M.gast_verein';

		if (class_exists('MatchesDataService')) {
			MatchesDataService::ensureSpielCupJoinOnFrom($db, $fromTable);
		}

		$columns['M.id'] = 'match_id';
		$columns['M.datum'] = 'match_kickoff_ts';
		$columns['M.spieltyp'] = 'type';
		$columns['M.home_verein'] = 'home_id';
		$columns['M.gast_verein'] = 'guest_id';
		$columns['M.minutes'] = 'minutes';
		$columns['M.soldout'] = 'soldout';
		$columns['M.elfmeter'] = 'penaltyshooting';
		if (class_exists('MatchesDataService')) {
			MatchesDataService::appendSpielCupSelectColumns($db, $columns, 'cup_name', 'cup_roundname');
			MatchesDataService::appendSpielCupGroupColumn($db, $columns, 'cup_groupname');
		} else {
			$columns['M.pokalname'] = 'cup_name';
			$columns['M.pokalrunde'] = 'cup_roundname';
			$columns['M.pokalgruppe'] = 'cup_groupname';
		}
		$columns['M.stadion_id'] = 'custom_stadium_id';
		$columns['HOME_T.stadion_id'] = 'home_stadium_id';
		$columns['EDITORIAL_STADIUM.name'] = 'match_stadium_name';
		$columns['L_MATCH.name'] = 'league_name';
        $columns['L_MATCH.visibility_mode'] = 'league_mode';

		$columns['M.spieltag'] = 'match_spieltag';
		$columns['L_MATCH.id'] = 'match_league_id';

		$columns['M.weather_type'] = 'weather_type';
		$columns['M.weather_temp'] = 'weather_temp';
		$columns['M.weather_wind'] = 'weather_wind';
		$columns['M.weather_season'] = 'weather_season';
		$columns['M.weather_live_done'] = 'weather_live_done';
		$columns['M.referee_id'] = 'referee_id';

		$columns['M.player_with_ball'] = 'player_with_ball';
		$columns['M.prev_player_with_ball'] = 'prev_player_with_ball';
		$columns['M.home_tore'] = 'home_goals';
		$columns['M.gast_tore'] = 'guest_goals';
		$decisionColumns = array(
			'M.decision_type' => 'decision_type',
			'M.home_penalty_goals' => 'home_penalty_goals',
			'M.gast_penalty_goals' => 'guest_penalty_goals',
			'M.home_goals_after_90' => 'home_goals_after_90',
			'M.gast_goals_after_90' => 'guest_goals_after_90',
			'M.home_goals_after_120' => 'home_goals_after_120',
			'M.gast_goals_after_120' => 'guest_goals_after_120',
			'M.regular_time_end_minute' => 'regular_time_end_minute',
			'M.extra_time_end_minute' => 'extra_time_end_minute',
			'M.first_half_stoppage_minutes' => 'first_half_stoppage_minutes',
			'M.extra_first_half_stoppage_minutes' => 'extra_first_half_stoppage_minutes',
			'M.live_pause_until' => 'live_pause_until',
			'M.live_last_poll_at' => 'live_last_poll_at',
		);
		if (class_exists('MatchesDataService')) {
			$decisionColumns = MatchesDataService::filterSpielSelectColumns($db, $decisionColumns);
		} else {
			$decisionColumns = array();
		}
		foreach ($decisionColumns as $sourceColumn => $alias) {
			$columns[$sourceColumn] = $alias;
		}

		$columns['M.home_offensive'] = 'home_offensive';
		$columns['M.home_setup'] = 'home_setup';
		$columns['M.home_noformation'] = 'home_noformation';
		$columns['M.home_longpasses'] = 'home_longpasses';
		$columns['M.home_counterattacks'] = 'home_counterattacks';
		$columns['M.home_tactic_def'] = 'home_tactic_def';
		$columns['M.home_tactic_mid'] = 'home_tactic_mid';
		$columns['M.home_tactic_att'] = 'home_tactic_att';
		$columns['M.home_press_def'] = 'home_press_def';
		$columns['M.home_press_mid'] = 'home_press_mid';
		$columns['M.home_press_att'] = 'home_press_att';
		foreach (array('tactics_v2', 'tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85') as $behaviorKey) {
			$candidate = array('M.home_' . $behaviorKey => 'home_' . $behaviorKey);
			$candidate = class_exists('MatchesDataService') ? MatchesDataService::filterSpielSelectColumns($db, $candidate) : array();
			foreach ($candidate as $source => $alias) $columns[$source] = $alias;
		}
		$columns['M.home_morale'] = 'home_morale';
		$columns['M.gast_offensive'] = 'guest_offensive';
		$columns['M.guest_noformation'] = 'guest_noformation';
		$columns['M.gast_setup'] = 'guest_setup';
		$columns['M.gast_longpasses'] = 'guest_longpasses';
		$columns['M.gast_counterattacks'] = 'guest_counterattacks';
		$columns['M.gast_tactic_def'] = 'guest_tactic_def';
		$columns['M.gast_tactic_mid'] = 'guest_tactic_mid';
		$columns['M.gast_tactic_att'] = 'guest_tactic_att';
		$columns['M.gast_press_def'] = 'guest_press_def';
		$columns['M.gast_press_mid'] = 'guest_press_mid';
		$columns['M.gast_press_att'] = 'guest_press_att';
		foreach (array('tactics_v2', 'tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85') as $behaviorKey) {
			$candidate = array('M.gast_' . $behaviorKey => 'guest_' . $behaviorKey);
			$candidate = class_exists('MatchesDataService') ? MatchesDataService::filterSpielSelectColumns($db, $candidate) : array();
			foreach ($candidate as $source => $alias) $columns[$source] = $alias;
		}
		$columns['M.gast_morale'] = 'guest_morale';
		$aggregateColumns = array(
			'M.home_freekickplayer' => 'home_freekickplayer',
			'M.home_corner_left_player' => 'home_corner_left_player',
			'M.home_corner_right_player' => 'home_corner_right_player',
			'M.home_freekick_left_player' => 'home_freekick_left_player',
			'M.home_freekick_right_player' => 'home_freekick_right_player',
			'M.home_penalty_player' => 'home_penalty_player',
			'M.gast_freekickplayer' => 'guest_freekickplayer',
			'M.gast_corner_left_player' => 'guest_corner_left_player',
			'M.gast_corner_right_player' => 'guest_corner_right_player',
			'M.gast_freekick_left_player' => 'guest_freekick_left_player',
			'M.gast_freekick_right_player' => 'guest_freekick_right_player',
			'M.gast_penalty_player' => 'guest_penalty_player',
			'M.home_corners' => 'home_corners',
			'M.gast_corners' => 'guest_corners',
			'M.home_freistoesse' => 'home_freekicks',
			'M.gast_freistoesse' => 'guest_freekicks',
		);
		if (class_exists('MatchesDataService')) {
			$aggregateColumns = MatchesDataService::filterSpielSelectColumns($db, $aggregateColumns);
		} else {
			$aggregateColumns = array();
		}
		foreach ($aggregateColumns as $sourceColumn => $alias) {
			$columns[$sourceColumn] = $alias;
		}

		$columns['HOME_F.id'] = 'home_formation_id';
		$columns['HOME_F.offensive'] = 'home_formation_offensive';
		$columns['HOME_F.setup'] = 'home_formation_setup';
		$columns['HOME_F.longpasses'] = 'home_formation_longpasses';
		$columns['HOME_F.counterattacks'] = 'home_formation_counterattacks';
		$columns['HOME_F.freekickplayer'] = 'home_formation_freekickplayer';
		$columns["COALESCE(NULLIF(HOME_F.formation_preset,''),M.home_formation_preset)"] = 'home_formation_preset';
		$columns['HOME_F.tactic_def'] = 'home_formation_tactic_def';
		$columns['HOME_F.tactic_mid'] = 'home_formation_tactic_mid';
		$columns['HOME_F.tactic_att'] = 'home_formation_tactic_att';
		$columns['HOME_F.press_def'] = 'home_formation_press_def';
		$columns['HOME_F.press_mid'] = 'home_formation_press_mid';
		$columns['HOME_F.press_att'] = 'home_formation_press_att';
		foreach (array('tactics_v2', 'tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85') as $behaviorKey) {
			if (class_exists('FormationDataService') && FormationDataService::hasFormationColumn($db, $behaviorKey)) {
				$columns['HOME_F.' . $behaviorKey] = 'home_formation_' . $behaviorKey;
			}
		}
		$columns['HOME_F.corner_attack'] = 'home_formation_corner_attack';
		$columns['HOME_F.corner_defend'] = 'home_formation_corner_defend';
		$columns['HOME_F.corner_left_player'] = 'home_formation_corner_left_player';
		$columns['HOME_F.corner_right_player'] = 'home_formation_corner_right_player';
		$columns['HOME_F.freekick_left_player'] = 'home_formation_freekick_left_player';
		$columns['HOME_F.freekick_right_player'] = 'home_formation_freekick_right_player';
		$columns['HOME_F.penalty_player'] = 'home_formation_penalty_player';

		$columns['HOME_T.name'] = 'home_name';
		$columns['HOME_LAND_LIGA.land'] = 'home_match_country';
		$columns['HOME_T.nationalteam'] = 'home_nationalteam';
		$columns['HOME_T.interimmanager'] = 'home_interimmanager';
		$columns['HOME_T.user_id'] = 'home_user_id';
		$columns['HOME_T.captain_id'] = 'home_captain_id';
		$columns['GUEST_T.nationalteam'] = 'guest_nationalteam';
		$columns['GUEST_T.name'] = 'guest_name';
		$columns['GUEST_T.captain_id'] = 'guest_captain_id';
		$columns['GUEST_T.interimmanager'] = 'guest_interimmanager';
		$columns['GUEST_T.user_id'] = 'guest_user_id';

		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$columns['HOME_F.spieler' . $playerNo] = 'home_formation_player' . $playerNo;
			$columns['HOME_F.spieler' . $playerNo . '_position'] = 'home_formation_player_pos_' . $playerNo;
			$columns['GUEST_F.spieler' . $playerNo] = 'guest_formation_player' . $playerNo;
			$columns['GUEST_F.spieler' . $playerNo . '_position'] = 'guest_formation_player_pos_' . $playerNo;

			if ($playerNo <= 9) {
				$columns['HOME_F.ersatz' . $playerNo] = 'home_formation_bench' . $playerNo;
				$columns['GUEST_F.ersatz' . $playerNo] = 'guest_formation_bench' . $playerNo;
			}
		}

		// substitutions
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			// will be used for initial creation
			$columns['HOME_F.w' . $subNo . '_raus'] = 'home_formation_sub' . $subNo . '_out';
			$columns['HOME_F.w' . $subNo . '_rein'] = 'home_formation_sub' . $subNo . '_in';
			$columns['HOME_F.w' . $subNo . '_minute'] = 'home_formation_sub' . $subNo . '_minute';
			$columns['HOME_F.w' . $subNo . '_condition'] = 'home_formation_sub' . $subNo . '_condition';
			$columns['HOME_F.w' . $subNo . '_position'] = 'home_formation_sub' . $subNo . '_position';

			// will be used for loading from state
			$columns['M.home_w' . $subNo . '_raus'] = 'home_sub_' . $subNo . '_out';
			$columns['M.home_w' . $subNo . '_rein'] = 'home_sub_' . $subNo . '_in';
			$columns['M.home_w' . $subNo . '_minute'] = 'home_sub_' . $subNo . '_minute';
			$columns['M.home_w' . $subNo . '_condition'] = 'home_sub_' . $subNo . '_condition';
			$columns['M.home_w' . $subNo . '_position'] = 'home_sub_' . $subNo . '_position';

			$columns['GUEST_F.w' . $subNo . '_raus'] = 'guest_formation_sub' . $subNo . '_out';
			$columns['GUEST_F.w' . $subNo . '_rein'] = 'guest_formation_sub' . $subNo . '_in';
			$columns['GUEST_F.w' . $subNo . '_minute'] = 'guest_formation_sub' . $subNo . '_minute';
			$columns['GUEST_F.w' . $subNo . '_condition'] = 'guest_formation_sub' . $subNo . '_condition';
			$columns['GUEST_F.w' . $subNo . '_position'] = 'guest_formation_sub' . $subNo . '_position';

			$columns['M.gast_w' . $subNo . '_raus'] = 'guest_sub_' . $subNo . '_out';
			$columns['M.gast_w' . $subNo . '_rein'] = 'guest_sub_' . $subNo . '_in';
			$columns['M.gast_w' . $subNo . '_minute'] = 'guest_sub_' . $subNo . '_minute';
			$columns['M.gast_w' . $subNo . '_condition'] = 'guest_sub_' . $subNo . '_condition';
			$columns['M.gast_w' . $subNo . '_position'] = 'guest_sub_' . $subNo . '_position';
		}

		$columns['GUEST_F.id'] = 'guest_formation_id';
		$columns['GUEST_F.offensive'] = 'guest_formation_offensive';
		$columns['GUEST_F.setup'] = 'guest_formation_setup';
		$columns['GUEST_F.longpasses'] = 'guest_formation_longpasses';
		$columns['GUEST_F.counterattacks'] = 'guest_formation_counterattacks';
		$columns['GUEST_F.freekickplayer'] = 'guest_formation_freekickplayer';
		$columns["COALESCE(NULLIF(GUEST_F.formation_preset,''),M.gast_formation_preset)"] = 'guest_formation_preset';
		$columns['GUEST_F.tactic_def'] = 'guest_formation_tactic_def';
		$columns['GUEST_F.tactic_mid'] = 'guest_formation_tactic_mid';
		$columns['GUEST_F.tactic_att'] = 'guest_formation_tactic_att';
		$columns['GUEST_F.press_def'] = 'guest_formation_press_def';
		$columns['GUEST_F.press_mid'] = 'guest_formation_press_mid';
		$columns['GUEST_F.press_att'] = 'guest_formation_press_att';
		foreach (array('tactics_v2', 'tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85') as $behaviorKey) {
			if (class_exists('FormationDataService') && FormationDataService::hasFormationColumn($db, $behaviorKey)) {
				$columns['GUEST_F.' . $behaviorKey] = 'guest_formation_' . $behaviorKey;
			}
		}
		$columns['GUEST_F.corner_attack'] = 'guest_formation_corner_attack';
		$columns['GUEST_F.corner_defend'] = 'guest_formation_corner_defend';
		$columns['GUEST_F.corner_left_player'] = 'guest_formation_corner_left_player';
		$columns['GUEST_F.corner_right_player'] = 'guest_formation_corner_right_player';
		$columns['GUEST_F.freekick_left_player'] = 'guest_formation_freekick_left_player';
		$columns['GUEST_F.freekick_right_player'] = 'guest_formation_freekick_right_player';
		$columns['GUEST_F.penalty_player'] = 'guest_formation_penalty_player';

        $pendingFilter=class_exists('MatchesDataService') && MatchesDataService::spielTableHasColumn($db,'decision_type')
            ? " AND COALESCE(M.decision_type,'') <> 'abandoned'" : '';
        require_once __DIR__.'/services/RmdSeasonExecution.class.php';
        $pendingFilter.=RmdSeasonExecution::fixturePlanningFilter($db,'M.saison_id');
        $leagueFilter=" AND (M.spieltyp<>'Ligaspiel' OR COALESCE(L_MATCH.visibility_mode,'active')<>'disabled')";
		if ($forceMatchId > 0) {
			$whereCondition = 'M.id = %d AND M.berechnet != \'1\' AND M.blocked != \'1\' AND M.datum <= '.time().$leagueFilter.$pendingFilter.' ORDER BY M.datum ASC';
			$parameters = $forceMatchId;
		} else {
            if (!$fullMatchEngine) $leagueFilter.=" AND (M.spieltyp<>'Ligaspiel' OR NOT ".LeagueVisibilityService::reducedMatchSql('L_MATCH').")";
			$whereCondition = 'M.berechnet != \'1\' AND M.blocked != \'1\' AND M.datum <= %d'
				. $leagueFilter
				. $pendingFilter.' ORDER BY M.datum ASC';
			$parameters = getNowAsTimestamp();
		}

		$interval = self::$_forceInterval > 0
			? max(1, min(5, (int) self::$_forceInterval))
			: (int)getConfig('sim_interval');
		$maxMatches = (int)getConfig('sim_max_matches_per_run');
		
		// Increase default limit to handle backlog of open matches more efficiently
		if ($maxMatches < 50) {
			$maxMatches = 50;
		}

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $maxMatches);
		$openMatches = array();
		while ($row = $result->fetch_array()) {
			$openMatches[] = $row;
		}
		$matchesSimulated = 0;
		$firstSimulationError = null;
		$simulationErrorCount = 0;
		$simulationErrorMatchIds = array();
		$lockArray = array('blocked' => '1');
		$unlockArray = array('blocked' => '0');
		$matchTable = 'spiel';
		$liveCtxMap = self::buildLiveTableContextMap($db, $openMatches);
		$openCount = count($openMatches);
		$kickoffPendingCount = 0;
		foreach ($openMatches as $mRow) {
			if ((int) ($mRow['minutes'] ?? 0) < 1) {
				$kickoffPendingCount++;
			}
		}
		$batchCapEnabled = ((int) getConfig('sim_batch_cap_enabled', 0) === 1);
		$batchMaxMinutes = max(1, min(15, (int) getConfig('sim_batch_max_minutes_per_match', 15)));
		$useBatchMinuteCap = $batchCapEnabled && ($openCount > 1 && $interval > $batchMaxMinutes);
		$nowTs = getNowAsTimestamp();
		$batchDeadline = $deadline > 0.0 ? $deadline : microtime(true) + self::MAX_BATCH_SECONDS;
		$matchesAttempted = 0;
		foreach ($openMatches as $matchinfo) {
			// Always attempt at least one match; the rest continue next cron run.
			if ($matchesAttempted > 0 && microtime(true) >= $batchDeadline) break;
			$matchesAttempted++;
			$matchinfo = self::injectLiveContextForMatch($matchinfo, $liveCtxMap);

			$matchId = (int) $matchinfo['match_id'];
			$match = null;
			$namedLock = 'ftg_match_' . $matchId;
			$namedLockResult = @$db->connection->query("SELECT GET_LOCK('" . $namedLock . "',0) AS acquired");
			$namedLockRow = $namedLockResult ? $namedLockResult->fetch_assoc() : null;
			if ($namedLockResult) $namedLockResult->free();
			if (!$namedLockRow || (int) ($namedLockRow['acquired'] ?? 0) !== 1) {
				continue;
			}

			// Atomare Sperre: Ein parallel laufender Live-Eingriff darf nicht von
			// einem zuvor gelesenen Simulationsdatensatz ueberschrieben werden.
			$lockResult = @$db->connection->query(
				"UPDATE `spiel` SET `blocked`='1' WHERE `id`=" . $matchId
				. " AND `blocked`!='1' AND `berechnet`!='1'"
			);
			if (!$lockResult || (int) $db->connection->affected_rows !== 1) {
				@$db->connection->query("SELECT RELEASE_LOCK('" . $namedLock . "')");
				continue;
			}
			// Die offene Matchliste wurde vor dem Lock gelesen. Nach einem
			// Live-Eingriff duerfen wir auf keinen Fall mit diesem alten Snapshot
			// weiterarbeiten, sonst wuerde updateState() die neue Taktik erneut
			// durch den vorigen Simulationszustand ersetzen.
			$freshLiveState = MatchesDataService::getMatchSubstitutionsById($websoccer, $db, $matchId);
			if (!isset($freshLiveState['match_id']) || !empty($freshLiveState['match_simulated'])) {
				$db->queryUpdate($unlockArray, $matchTable, 'id = %d', $matchId);
				@$db->connection->query("SELECT RELEASE_LOCK('" . $namedLock . "')");
				continue;
			}
			$freshMap = array(
				'match_minutes' => 'minutes', 'match_goals_home' => 'home_goals', 'match_goals_guest' => 'guest_goals',
				'match_home_offensive' => 'home_offensive', 'match_guest_offensive' => 'guest_offensive',
				'match_home_setup' => 'home_setup', 'match_guest_setup' => 'guest_setup',
				'match_home_formation_preset' => 'home_formation_preset', 'match_guest_formation_preset' => 'guest_formation_preset',
				'match_home_longpasses' => 'home_longpasses', 'match_guest_longpasses' => 'guest_longpasses',
				'match_home_counterattacks' => 'home_counterattacks', 'match_guest_counterattacks' => 'guest_counterattacks',
				'match_home_tactic_def' => 'home_tactic_def', 'match_home_tactic_mid' => 'home_tactic_mid', 'match_home_tactic_att' => 'home_tactic_att',
				'match_guest_tactic_def' => 'guest_tactic_def', 'match_guest_tactic_mid' => 'guest_tactic_mid', 'match_guest_tactic_att' => 'guest_tactic_att',
				'match_home_press_def' => 'home_press_def', 'match_home_press_mid' => 'home_press_mid', 'match_home_press_att' => 'home_press_att',
				'match_guest_press_def' => 'guest_press_def', 'match_guest_press_mid' => 'guest_press_mid', 'match_guest_press_att' => 'guest_press_att'
			);
			foreach (array('tactics_v2', 'tempo', 'buildup_risk', 'defensive_width', 'attacking_width', 'attack_focus', 'management_lead', 'management_trailing_70', 'management_trailing_85') as $behaviorKey) {
				$freshMap['match_home_' . $behaviorKey] = 'home_' . $behaviorKey;
				$freshMap['match_guest_' . $behaviorKey] = 'guest_' . $behaviorKey;
			}
			foreach ($freshMap as $from => $to) {
				if (array_key_exists($from, $freshLiveState)) $matchinfo[$to] = $freshLiveState[$from];
			}

			try {
				$savedSpatial=null;
                if((int)getConfig('sim_match_drain',0)===1 && (int)($matchinfo['minutes']??0)<1
                    && !SpatialMatchRuntimeStore::hasCheckpoint($db,$matchId))continue;
                $hasSpatialCheckpoint=self::hasSavedSpatialCheckpoint($db,$matchId);
                $spatialStrategy=getConfig('sim_strategy','DefaultSimulationStrategy')==='DiscreteSpatialMatchStrategy';
                // Ein gespeicherter räumlicher Checkpoint gehört immer zu seiner
                // ursprünglichen Engine. Ein bereits begonnener räumlicher Lauf wird
                // deshalb unter der räumlichen Strategie zu Ende geführt, auch wenn
                // sim_strategy inzwischen wieder auf DefaultSimulationStrategy steht
                // (sonst bleibt die Partie für immer liegen und der sim-Job scheitert).
                $continueSavedSpatial=$hasSpatialCheckpoint && ($spatialStrategy || self::$_allowSavedSpatialContinuation
                    || ($strategyOverride !== null && $strategyOverride === 'DiscreteSpatialMatchStrategy'));
                if($spatialStrategy || $continueSavedSpatial) {
                    if(!SpatialMatchRuntimeStore::available($db))throw new RuntimeException('Spatial runtime migration required before starting or resuming matches');
                    $savedSpatial=SpatialMatchRuntimeStore::load($db,$matchId);
                    // A committed runtime may be newer than the aggregate row
                    // after an interrupted updateState. Never initialise it again.
                    if($savedSpatial)$matchinfo['minutes']=$savedSpatial->minute;
                }
				if ((int) ($matchinfo['minutes'] ?? 0) < 1) {
					$forfeitPath = dirname(__FILE__) . '/services/InsufficientSquadMatchService.class.php';
					if (!class_exists('InsufficientSquadMatchService', false) && is_file($forfeitPath)) require_once $forfeitPath;
					if (class_exists('InsufficientSquadMatchService', false) && InsufficientSquadMatchService::decideAtKickoff($db, $matchinfo)) {
						$matchesSimulated++;
						continue;
					}
				}
				if ((int) ($matchinfo['minutes'] ?? 0) < 1 && class_exists('FormationDataService')) {
					FormationDataService::ensureSimulationFormation($websoccer, $db, $matchinfo, 'home');
					FormationDataService::ensureSimulationFormation($websoccer, $db, $matchinfo, 'guest');
				}
				if (($matchinfo['type'] ?? '') === 'Freundschaft' && class_exists('TrainingcampsDataService')) {
					$friendlyCtx = TrainingcampsDataService::getFriendlyContextForMatch($websoccer, $db, (int) $matchinfo['home_id'], (int) $matchinfo['guest_id']);
					if (is_array($friendlyCtx)) {
						if (isset($friendlyCtx['country']) && strlen((string) $friendlyCtx['country'])) {
							$matchinfo['home_match_country'] = (string) $friendlyCtx['country'];
						}
						$matchinfo['trainingcamp_ref_style'] = (string) ($friendlyCtx['ref_style'] ?? '');
					}
				}
				if (class_exists('RefereeDataService')) {
					RefereeDataService::ensureMatchHasReferee($websoccer, $db, $matchinfo);
					if ((int)$matchinfo['minutes']<1 && RefereeDataService::requiresAppointment($matchinfo) && empty($matchinfo['referee_id'])) {
						throw new DomainException('Vor Anstoß fehlt ein berechtigter Schiedsrichter.');
					}
				}
				if($savedSpatial) {
                    $match=$savedSpatial;
                    // Laufende Partie aus einem räumlichen Checkpoint: fehlende
                    // KI-Matchpläne werden ergänzt, damit die Taktikzentrale wirkt.
                    self::ensureAiTacticsDocument($db, $matchinfo, $match->homeTeam, 'home');
                    self::ensureAiTacticsDocument($db, $matchinfo, $match->guestTeam, 'guest');
				} elseif ($matchinfo['minutes'] < 1) {
					$match = self::createInitialMatchData($websoccer, $db, $matchinfo);
				} else {
					$match = SimulationStateHelper::loadMatchState($websoccer, $db, $matchinfo);
					self::rehydrateGlobalAttributesForResumedMatch($db, $match);
				}
				if ($match !== null) {
					$match->homeTeam->humanManaged = (int) ($matchinfo['home_user_id'] ?? 0) > 0;
					$match->guestTeam->humanManaged = (int) ($matchinfo['guest_user_id'] ?? 0) > 0;
                    IndividualTrainingService::applyMatchFocus($db,(int)($matchinfo['match_kickoff_ts']??0),false,$match->homeTeam,$match->guestTeam);
                    if($spatialStrategy || $continueSavedSpatial)SpatialLiveInputs::apply($match,$db,$freshLiveState);
				}

				if ($match != null) {
					/*
					 * Jeder Cron-Lauf ist ein neuer PHP-Prozess. Die Verbindung
					 * des Ereignisjournals aus dem Anpfiff-Lauf existiert deshalb
					 * beim Fortsetzen nicht mehr und muss erneut gesetzt werden.
					 * attach() übernimmt zugleich die höchsten persistenten
					 * Sequenznummern, damit keine Ereignisse kollidieren.
					 */
					$ledgerPath = dirname(__FILE__) . '/services/StandardMatchEventLedgerService.class.php';
					if (!class_exists('StandardMatchEventLedgerService', false) && is_file($ledgerPath)) {
						require_once $ledgerPath;
					}
					if (class_exists('StandardMatchEventLedgerService', false)) {
						StandardMatchEventLedgerService::attach($db, $match);
					}
					$tracePath = dirname(__FILE__) . '/services/MatchSimulationTraceService.class.php';
					if (!class_exists('MatchSimulationTraceService', false) && is_file($tracePath)) {
						require_once $tracePath;
					}
					if (class_exists('MatchSimulationTraceService', false)) {
						MatchSimulationTraceService::attach($db, $match);
					}
					$minutesToSimulate = (int) $interval;
                    $backgroundLeague=$matchinfo['type']==='Ligaspiel' && $matchinfo['league_mode']==='background';
                    $testPlayback=RmdTestSeasonRun::clock()!==null;
					$isActivelyWatched = !$backgroundLeague && !$testPlayback
                        && (int) ($matchinfo['live_last_poll_at'] ?? 0) >= (time() - 20);
					$forceFullCatchup = self::$_forceFullCatchup || $testPlayback;
					$kickoffTs = (int) ($matchinfo['match_kickoff_ts'] ?? 0);
					// Reserve one cron interval for completing the physical calculation.
					// An open browser must not disable the match's wall-clock deadline.
					$deadlineCatchup = $kickoffTs > 0 && $nowTs - $kickoffTs >=
                        (max(5, min(120, (int) getConfig('live_match_max_duration_minutes', 25))) * 60 - 60);
					$overdueCatchup = $deadlineCatchup || $forceFullCatchup || (!$isActivelyWatched
						&& self::isOverdueCatchupMatch($matchinfo, $nowTs, $interval));
					if ($overdueCatchup) {
						$catchupMax = max(30, min(150, (int) getConfig('sim_catchup_max_minutes', 150)));
						$expectedEndMinute = self::expectedCatchupEndMinute($matchinfo);
						$remaining = max(1, $expectedEndMinute - (int) ($matchinfo['minutes'] ?? 0));
						$minutesToSimulate = min($catchupMax, $remaining);
					} elseif ($isActivelyWatched) {
						// Cron honours sim_interval. Browser-triggered steps already
						// supply their explicit smaller interval via _forceInterval.
						$minutesToSimulate = $interval;
					} elseif ($useBatchMinuteCap) {
						$minutesToSimulate = min($interval, $batchMaxMinutes);
					}
					$skipKickoffDelay = $overdueCatchup
						|| ((int) getConfig('sim_skip_kickoff_delay', 1) === 1)
						|| ($interval >= 45)
						|| ($openCount > 1);
					if (!$skipKickoffDelay && (int) $matchinfo['minutes'] < 1) {
						$kickoffTs = isset($matchinfo['match_kickoff_ts']) ? (int) $matchinfo['match_kickoff_ts'] : 0;
						$secondsSinceKickoff = ($kickoffTs > 0) ? ($nowTs - $kickoffTs) : 9999;
						// First live impression: on fresh kickoff, do not jump immediately to the full interval.
						// Within the first minute after kickoff we keep the match at 0' and start simulating next run.
						if ($secondsSinceKickoff >= 0 && $secondsSinceKickoff < 60) {
							$minutesToSimulate = 0;
						}
					}
					if ((int) $matchinfo['minutes'] < 1 && $minutesToSimulate < 1) {
						$minutesToSimulate = max(1, (int) $interval);
					}
                    if ($testPlayback && $strategy instanceof DiscreteSpatialMatchStrategy) {
                        $minutesToSimulate=min($minutesToSimulate,45);
                    } elseif ($backgroundLeague && $strategy instanceof DiscreteSpatialMatchStrategy) {
                        $minutesToSimulate=min($minutesToSimulate,max(2,min(20,(int)getConfig('sim_headless_chunk_minutes',10))));
                    }
					$match->livePresentationEnabled = !$backgroundLeague && !$testPlayback && !$overdueCatchup
						&& ($isActivelyWatched || (int) $interval < 45);
					if ($match->livePresentationEnabled && (int) ($matchinfo['live_pause_until'] ?? 0) > time()) {
						$minutesToSimulate = 0;
					}
                    if($match->spatialState) {
                        $diag=&$match->spatialState['worker_diagnostics'];
                        if(!$diag)$diag=array('engine_version'=>'FREEZE_069_R31','first_started_at'=>time(),'scheduled_kickoff_at'=>$kickoffTs,'worker_starts'=>0,'recent_workers'=>array());
                        $diag['worker_starts']++;$workerStarted=microtime(true);$workerFromMinute=(int)$match->minute;
                        MatchSimulationTraceService::record($match,'worker','started','info','','','Native checkpoint worker',array(
                            'engine_version'=>'FREEZE_069_R31','started_at'=>time(),'first_started_at'=>$diag['first_started_at'],
                            'worker_starts'=>$diag['worker_starts'],'from_minute'=>$workerFromMinute,'resumed'=>$savedSpatial!==null));
                    }
					$simulator->simulateMatch($match, $minutesToSimulate);
                    if($match->spatialState) {
                        // Simulation/checkpoint snapshots may detach the array
                        // previously referenced by the worker's local variable.
                        $diag=&$match->spatialState['worker_diagnostics'];
                        $diag['last_successful_minute']=(int)$match->minute;
                        $diag['last_checkpoint_at']=time();
                        if($match->isCompleted)$diag['completed_at']=time();
                        $diag['elapsed_seconds']=($diag['completed_at']??time())-$diag['first_started_at'];
                        $diag['recent_workers'][]=array('from'=>$workerFromMinute,'to'=>(int)$match->minute,
                            'started_at'=>$workerStarted,'duration_seconds'=>round(microtime(true)-$workerStarted,4),'completed'=>(bool)$match->isCompleted);
                        $diag['recent_workers']=array_slice($diag['recent_workers'],-32);
                        MatchSimulationTraceService::record($match,'worker','checkpoint_ready','info','','','Physical chunk completed',array(
                            'diagnostics'=>$diag,'last_event_id'=>$match->spatialState['last_event_id'],
                            'rng_hash'=>hash('sha256',serialize($match->physicalRandomEngine))));
                        unset($diag);
                    }
					SimulationStateHelper::updateState($websoccer, $db, $match);
                    // Simulator commits its physical checkpoint before the
                    // outer worker has its end time. Persist that bounded
                    // lifecycle metadata using the same optimistic revision.
                    if($match->spatialState && $db->connection instanceof mysqli) {
                        $db->connection->begin_transaction();
                        try {SpatialMatchRuntimeStore::save($db,$match);$db->connection->commit();}
                        catch(Throwable $checkpointError){$db->connection->rollback();throw $checkpointError;}
                    }
					// Mentality relationship evolution only once match is completed.
					if (!empty($match->isCompleted) && $match->decisionType!=='abandoned' && class_exists('MentalFactorsService')) {
						MentalFactorsService::updateAfterMatch($websoccer, $db, $match);
					}
					if (!empty($match->isCompleted) && $match->decisionType!=='abandoned' && class_exists('TrainerFormationAutoService')) {
						TrainerFormationAutoService::onSeniorMatchCompleted(
							$websoccer,
							$db,
							(int) ($matchinfo['home_id'] ?? 0),
							(int) ($matchinfo['guest_id'] ?? 0)
						);
					}
				}

				if ($match!==null && $minutesToSimulate>0) AdminMatchOperations::recordFailure($db,false,$matchId,null);
				$matchesSimulated++;
			} catch (\Throwable $e) {
				AdminMatchOperations::recordFailure($db,false,$matchId,$e);
				if ($firstSimulationError === null) $firstSimulationError = $e;
				$simulationErrorCount++;
				$simulationErrorMatchIds[]=$matchId;
				// Never leave the match blocked. Log and continue with next match.
				// In debug mode, rethrow so the webservice can display the exact cause.
				if ((defined('WS_JOB_DEBUG') && WS_JOB_DEBUG) || self::$_exposeSimulationErrors) {
					throw $e;
				}
				try {
					$detail = get_class($e) . ': ' . $e->getMessage();
					$prev = $e->getPrevious();
					if ($prev instanceof Throwable) {
						$detail .= ' | caused by ' . get_class($prev) . ': ' . $prev->getMessage();
					}
					$trace = $e->getTraceAsString();
					if (strlen($trace) > 800) {
						$trace = substr($trace, 0, 800) . '...';
					}
					$line = '[sim-error] match_id=' . $matchId . ' ' . $detail . ' | trace: ' . str_replace(array("\r", "\n"), ' ', $trace);
					error_log($line);
					self::appendSimulationErrorLog($line);
				} catch (\Throwable $ignored) {
				}
			} finally {
                $pendingAdjudication=$match!=null && $match->decisionType==='abandoned';
				if ($match != null) {
					try {
						$match->cleanReferences();
					} catch (\Throwable $ignored) {
					}
					unset($match);
				}
				// unlock record even if simulation crashed
				$db->queryUpdate($pendingAdjudication?array('blocked'=>'1'):$unlockArray, $matchTable, 'id = %d', $matchId);
				@$db->connection->query("SELECT RELEASE_LOCK('" . $namedLock . "')");
			}

		}
		$result->free();

		// Simulate youth matches.
		// Previously youth only ran with remaining capacity from pro matches.
		// On busy installations this could starve youth simulation indefinitely.
		$remainingCapacity = $maxMatches - $matchesSimulated;
		$minYouthPerRun = 1;
		try {
			$cfgVal = (int) getConfig('sim_min_youth_matches_per_run');
			if ($cfgVal > 0) {
				$minYouthPerRun = $cfgVal;
			}
		} catch (Exception $e) {
			// Backward compatible: installations without this key should still simulate youth matches.
		}
		if ($minYouthPerRun < 1) {
			$minYouthPerRun = 1;
		}
		$maxYouthMatchesToSimulate = max($minYouthPerRun, $remainingCapacity);
		if (microtime(true) >= $batchDeadline) {
			// Keep youth progressing without extending an already exhausted batch.
			$maxYouthMatchesToSimulate = $minYouthPerRun;
		}
		if ($maxYouthMatchesToSimulate > 0) {
			YouthMatchSimulationExecutor::simulateOpenYouthMatches($websoccer, $db, $maxYouthMatchesToSimulate);
		}

		self::reconcileCompetitionRewards($websoccer,$db);
		self::releaseStaleBlockedMatches($db, 90);
		// Continue other matches. Nur wenn in einem Lauf KEIN Spiel fertig wurde,
		// ist der Batch als Ganzes gescheitert; einzelne liegengebliebene Partien
		// dürfen den sim-Job (und damit livepresent/stats) nicht dauerhaft blockieren.
		if ($firstSimulationError !== null) {
			$detail='Mindestens ein Spiel konnte nicht simuliert werden: '.$firstSimulationError->getMessage();
			if ($simulationErrorCount > 0) {
				$detail.=' ('.$simulationErrorCount.' Spiel(e): #'.implode(', #', array_slice($simulationErrorMatchIds,0,10)).')';
			}
			if ($matchesSimulated < 1 && $simulationErrorCount > 0) {
				throw new RuntimeException($detail, 0, $firstSimulationError);
			}
			try {
				error_log('[sim-warning] '.$detail);
				self::appendSimulationErrorLog('[sim-warning] '.$detail);
			} catch (\Throwable $ignored) {
			}
		}
	}

	public static function reconcileCompetitionRewards(WebSoccer $websoccer,DbConnection $db): void {
		require_once __DIR__.'/services/NationalCupSeasonAwards.class.php';
		require_once __DIR__.'/services/YouthInternationalAwards.class.php';
		NationalCupSeasonAwards::reconcile($websoccer,$db);
		RmdCompetitionRewards::leagueMatches($websoccer,$db);
		RmdCompetitionRewards::internationalMatches($websoccer,$db);
		YouthInternationalAwards::reconcile($websoccer,$db);
	}

	/**
	 * Runs several simulation passes in one request (admin catch-up).
	 * Kept deliberately bounded so a manual admin action cannot block the whole site.
	 *
	 * @return array{runs:int,open_remaining:int,released_blocked:int}
	 */
	public static function simulateCatchupRuns(WebSoccer $websoccer, DbConnection $db, $maxRuns = 15, $maxSeconds = 18) {
		$maxRuns = max(1, min(30, (int) $maxRuns));
		$deadline = time() + max(3, min(25, (int) $maxSeconds));
		$releasedTotal = 0;
		$runsDone = 0;
		for ($i = 0; $i < $maxRuns && time() < $deadline; $i++) {
			$releasedTotal += self::releaseStaleBlockedMatches($db, 90);
			self::simulateOpenMatches($websoccer, $db);
			$runsDone = $i + 1;
			$res = $db->querySelect(
				'COUNT(*) AS hits',
				'spiel',
				"berechnet != '1' AND datum <= %d",
				getNowAsTimestamp(),
				1
			);
			$row = $res ? $res->fetch_array() : null;
			if ($res) {
				$res->free();
			}
			if ((int) ($row['hits'] ?? 0) < 1) {
				return array(
					'runs' => $runsDone,
					'open_remaining' => 0,
					'released_blocked' => $releasedTotal,
				);
			}
		}
		$res = $db->querySelect(
			'COUNT(*) AS hits',
			'spiel',
			"berechnet != '1' AND datum <= %d",
			getNowAsTimestamp(),
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return array(
			'runs' => $runsDone,
			'open_remaining' => (int) ($row['hits'] ?? 0),
			'released_blocked' => $releasedTotal,
		);
	}

	/**
	 * Hebt hängengebliebene Simulations-Sperren auf (z. B. nach Server-Abbruch mitten in simulateOpenMatches).
	 * Ohne dies bleibt das Spiel dauerhaft auf „LIVE / Anpfiff“ (minutes=0), weil blocked=1 vom Cron ignoriert wird.
	 *
	 * @return int number of rows unblocked
	 */
	public static function releaseStaleBlockedMatches(DbConnection $db, $maxAgeSeconds = 90) {
		$now = getNowAsTimestamp();
		$maxAgeSeconds = max(45, (int) $maxAgeSeconds);
		$cutoff = $now - $maxAgeSeconds;
		$released = 0;
		try {
            $pendingFilter=class_exists('MatchesDataService') && MatchesDataService::spielTableHasColumn($db,'decision_type')
                ? " AND COALESCE(decision_type,'') <> 'abandoned'" : '';
			// Due matches blocked after crash/timeout — must be pickable again.
			$sql = "UPDATE spiel SET blocked = '0'"
				. " WHERE blocked = '1' AND berechnet != '1' AND datum <= " . (int) $now.$pendingFilter;
			@$db->connection->query($sql);
			$released += (int) @$db->connection->affected_rows;
			// Kickoff stuck at 0' for several minutes despite cron.
			$sql2 = "UPDATE spiel SET blocked = '0'"
				. " WHERE blocked = '1' AND berechnet != '1'"
				. " AND (minutes IS NULL OR minutes = 0)"
				. ' AND datum <= ' . (int) $cutoff
				. ' AND datum > 0'.$pendingFilter;
			@$db->connection->query($sql2);
			$released += (int) @$db->connection->affected_rows;
			if ($released > 0) {
				error_log('[sim-recovery] released blocked matches: ' . $released);
			}
		} catch (Throwable $e) {
			// fail open — simulation must continue
		}
		return $released;
	}

	/**
	 * @param array<string,mixed> $matchinfo
	 */
	private static function appendSimulationErrorLog($line) {
		if (class_exists('ErrorFingerprintLogService')) {
			$matchId = 0;
			if (preg_match('/match_id=(\d+)/i', (string) $line, $matches)) $matchId = (int) $matches[1];
			ErrorFingerprintLogService::capture('match-simulation', (string) $line, array('match_id' => $matchId));
			return;
		}
		$base = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(__FILE__) . '/..';
		$dir = $base . '/generated';
		if (!is_dir($dir)) {
			@mkdir($dir, 0755, true);
		}
		$path = $dir . '/sim_match_errors.log';
		@file_put_contents($path, date('Y-m-d H:i:s') . ' ' . $line . "\n", FILE_APPEND | LOCK_EX);
	}

	/**
	 * @param array<string,mixed> $matchinfo
	 */
	private static function isOverdueCatchupMatch(array $matchinfo, $nowTs, $interval) {
		$kickoffTs = isset($matchinfo['match_kickoff_ts']) ? (int) $matchinfo['match_kickoff_ts'] : 0;
		if ($kickoffTs < 1) {
			$kickoffTs = isset($matchinfo['datum']) ? (int) $matchinfo['datum'] : 0;
		}
		if ($kickoffTs < 1) {
			return false;
		}
		$currentMinutes = (int) ($matchinfo['minutes'] ?? 0);
		if ($currentMinutes >= self::expectedCatchupEndMinute($matchinfo)) {
			return false;
		}
		$catchupAfterMinutes = max(5, (int) getConfig('sim_catchup_after_real_minutes', 20));
		$realSecondsSinceKickoff = $nowTs - $kickoffTs;
		if ($currentMinutes < 1 && $realSecondsSinceKickoff >= 10 * 60) {
			return true;
		}
		return $realSecondsSinceKickoff >= ($catchupAfterMinutes * 60);
	}

	private static function expectedCatchupEndMinute(array $matchinfo) {
		$type = (string) ($matchinfo['type'] ?? $matchinfo['spieltyp'] ?? '');
		$isKnockout = ($type === 'Pokalspiel')
			|| !empty($matchinfo['penaltyShootingEnabled'])
			|| !empty($matchinfo['penaltyshooting'])
			|| !empty($matchinfo['elfmeter']);
		if ($isKnockout) {
			return 132;
		}
		$regularEnd = isset($matchinfo['regular_time_end_minute']) ? (int) $matchinfo['regular_time_end_minute'] : 0;
		if ($regularEnd >= 90) {
			return min(112, max(100, $regularEnd + 2));
		}
		return 105;
	}

	/**
	 * Simulates one match by ID (admin recovery). Surfaces errors instead of swallowing them.
	 *
	 * @return array{ok:bool,minutes:int,berechnet:string,error:string}
	 */
	public static function forceSimulateMatchById(WebSoccer $websoccer, DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return array('ok' => false, 'minutes' => 0, 'berechnet' => '0', 'error' => 'Invalid match ID');
		}
		self::releaseStaleBlockedMatches($db, 90);
		$db->queryUpdate(array('blocked' => '0'), 'spiel', 'id = %d', $matchId);
		$before = $db->querySelect('minutes, berechnet', 'spiel', 'id = %d', $matchId, 1);
		$beforeRow = $before ? $before->fetch_array() : null;
		if ($before) {
			$before->free();
		}
		if (!$beforeRow) {
			return array('ok' => false, 'minutes' => 0, 'berechnet' => '0', 'error' => 'Match not found');
		}
		if ((string) ($beforeRow['berechnet'] ?? '') === '1') {
			return array(
				'ok' => true,
				'minutes' => (int) ($beforeRow['minutes'] ?? 0),
				'berechnet' => '1',
				'error' => '',
			);
		}
		$lastError = '';
		try {
			$previousMinutes = (int) ($beforeRow['minutes'] ?? 0);
			for ($attempt = 0; $attempt < 8; $attempt++) {
				self::simulateOpenMatchesForMatchId($websoccer, $db, $matchId, true);
				$chk = $db->querySelect('minutes, berechnet', 'spiel', 'id = %d', $matchId, 1);
				$chkRow = $chk ? $chk->fetch_array() : null;
				if ($chk) {
					$chk->free();
				}
				if ($chkRow && (string) ($chkRow['berechnet'] ?? '') === '1') {
					break;
				}
				$currentMinutes = $chkRow ? (int) ($chkRow['minutes'] ?? 0) : $previousMinutes;
				if ($currentMinutes <= $previousMinutes) {
					break;
				}
				$previousMinutes = $currentMinutes;
			}
		} catch (Throwable $e) {
			$db->queryUpdate(array('blocked' => '0'), 'spiel', 'id = %d', $matchId);
			$lastError = get_class($e) . ': ' . $e->getMessage();
		}
		if (strlen($lastError)) {
			return array(
				'ok' => false,
				'minutes' => (int) ($beforeRow['minutes'] ?? 0),
				'berechnet' => (string) ($beforeRow['berechnet'] ?? '0'),
				'error' => $lastError,
			);
		}
		$after = $db->querySelect('minutes, berechnet', 'spiel', 'id = %d', $matchId, 1);
		$afterRow = $after ? $after->fetch_array() : null;
		if ($after) {
			$after->free();
		}
		$minutesAfter = (int) ($afterRow['minutes'] ?? 0);
		$berechnet = (string) ($afterRow['berechnet'] ?? '0');
		$ok = ($berechnet === '1') || ($minutesAfter > (int) ($beforeRow['minutes'] ?? 0));
		return array(
			'ok' => $ok,
			'minutes' => $minutesAfter,
			'berechnet' => $berechnet,
			'error' => $ok ? '' : 'Simulation lief ohne Fortschritt (Minuten unverändert). Server-Log prüfen: [sim-error] match_id=' . $matchId,
		);
	}

	/**
	 * @param bool $forceFullCatchup simulate up to 150 minutes in one pass
	 */
	public static function simulateOpenMatchesForMatchId(WebSoccer $websoccer, DbConnection $db, $matchId, $forceFullCatchup = false) {
		self::$_forceMatchId = (int) $matchId;
		self::$_forceFullCatchup = (bool) $forceFullCatchup;
		self::$_exposeSimulationErrors = true;
		self::$_allowSavedSpatialContinuation = true;
		try {
			self::simulateOpenMatches($websoccer, $db);
		} finally {
			self::$_forceMatchId = 0;
			self::$_forceFullCatchup = false;
			self::$_forceInterval = 0;
			self::$_exposeSimulationErrors = false;
			self::$_allowSavedSpatialContinuation = false;
			self::$_spatialCheckpointCache = array();
		}
	}

	/**
	 * Merkt sich pro Lauf, ob eine Partie einen gespeicherten räumlichen
	 * Checkpoint hat. hasCheckpoint() fragt sonst pro Spiel zweimal die
	 * Tabellenliste ab.
	 */
	private static function hasSavedSpatialCheckpoint(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if (array_key_exists($matchId, self::$_spatialCheckpointCache)) {
			return self::$_spatialCheckpointCache[$matchId];
		}
		$has = SpatialMatchRuntimeStore::hasCheckpoint($db, $matchId);
		self::$_spatialCheckpointCache[$matchId] = $has;
		return $has;
	}

	/**
	 * Gibt es irgendeinen gespeicherten räumlichen Checkpoint? Die Prüfung läuft
	 * einmal pro Lauf und entscheidet, ob der Batch mit der räumlichen Engine
	 * arbeiten muss, damit begonnene Partien nicht liegen bleiben.
	 */
	private static function hasAnySavedSpatialCheckpoint(DbConnection $db) {
		if (self::$_hasAnySpatialCheckpoint !== null) {
			return self::$_hasAnySpatialCheckpoint;
		}
		self::$_hasAnySpatialCheckpoint = false;
		try {
			if (!SpatialMatchRuntimeStore::available($db)) {
				return false;
			}
			// Die Tabelle heißt wie im Speicher selbst; nur die Existenz einer
			// Zeile zählt, die Partie-IDs werden hier nicht gebraucht.
			$result = $db->connection->query('SELECT match_id FROM ' . SpatialMatchRuntimeStore::TABLE . ' LIMIT 1');
			if ($result) {
				self::$_hasAnySpatialCheckpoint = $result->num_rows > 0;
				$result->free();
			}
		} catch (Throwable $e) {
			self::$_hasAnySpatialCheckpoint = false;
		}
		return self::$_hasAnySpatialCheckpoint;
	}

	/** Simulates a small authoritative chunk for an actively watched live match. */
	public static function simulateLiveMatchChunk(WebSoccer $websoccer, DbConnection $db, $matchId, $minutes = 2) {
		self::$_forceInterval = max(1, min(5, (int) $minutes));
		self::simulateOpenMatchesForMatchId($websoccer, $db, (int) $matchId, false);
	}

	private static function trySimulateForcedBackgroundMatch(WebSoccer $websoccer, DbConnection $db, $matchId) {
		if ((int) $matchId <= 0) {
			return false;
		}
		if (!class_exists('BackgroundLeagueSimulationService', false)) {
			$file = __DIR__ . '/services/BackgroundLeagueSimulationService.class.php';
			if (is_file($file)) {
				require_once $file;
			}
		}
		if (!class_exists('BackgroundLeagueSimulationService', false)) {
			return false;
		}
		if (!BackgroundLeagueSimulationService::isReducedMatchById($db, (int) $matchId)) {
			return false;
		}
		BackgroundLeagueSimulationService::simulateMatchById($websoccer, $db, (int) $matchId);
		return true;
	}

	private static function handleBothTeamsHaveNoFormation(WebSoccer $websoccer, DbConnection $db, $homeTeam, $guestTeam, SimulationMatch $match) {
		$homeTeam->noFormationSet = TRUE;
		$guestTeam->noFormationSet = TRUE;

		if (getConfig('sim_noformation_bothteams') == 'computer') {
			SimulationFormationHelper::generateNewFormationForTeam($websoccer, $db, $homeTeam, $match->id);
			SimulationFormationHelper::generateNewFormationForTeam($websoccer, $db, $guestTeam, $match->id);
		} else {
			$match->isCompleted = TRUE;
		}

	}

	private static function handleOneTeamHasNoFormation(WebSoccer $websoccer, DbConnection $db, $team, SimulationMatch $match) {
		$team->noFormationSet = TRUE;
		$isNationalTournament = ($team->isNationalTeam && self::isNationalTeamTournamentMatch($match));

		if (($isNationalTournament && self::teamHasNoManager($websoccer, $db, $team->id))
			|| (getConfig('sim_createformation_without_manager') && self::teamHasNoManager($websoccer, $db, $team->id))) {
			SimulationFormationHelper::generateNewFormationForTeam($websoccer, $db, $team, $match->id);
		} else {
			if (getConfig('sim_noformation_oneteam') == '0_0') {
				$match->isCompleted = TRUE;
			} else if (getConfig('sim_noformation_oneteam') == '3_0') {
				$opponentTeam = ($match->homeTeam->id == $team->id) ? $match->guestTeam : $match->homeTeam;
				$opponentTeam->setGoals(3);
				$match->isCompleted = TRUE;
			} else {
				SimulationFormationHelper::generateNewFormationForTeam($websoccer, $db, $team, $match->id);
			}
		}

	}

	private static function createInitialMatchData(WebSoccer $websoccer, DbConnection $db, $matchinfo) {

		// delete any match report items, in case a previous initial simulation failed in between.
		$db->queryDelete('spiel_berechnung', 'spiel_id = %d', $matchinfo['match_id']);
		$db->queryDelete('matchreport', 'match_id = %d', $matchinfo['match_id']);

		// create model
		$homeOffensive = ($matchinfo['home_formation_offensive'] > 0) ? $matchinfo['home_formation_offensive'] : getConfig('sim_createformation_without_manager_offensive');
		$guestOffensive = ($matchinfo['guest_formation_offensive'] > 0) ? $matchinfo['guest_formation_offensive'] : getConfig('sim_createformation_without_manager_offensive');

		$homeTeam = new SimulationTeam($matchinfo['home_id'], $homeOffensive);
		$homeTeam->setup = $matchinfo['home_formation_setup'];
		$homeTeam->isNationalTeam = $matchinfo['home_nationalteam'];
		$homeTeam->isManagedByInterimManager = $matchinfo['home_interimmanager'];
		$homeTeam->humanManaged = (int) ($matchinfo['home_user_id'] ?? 0) > 0;
		$homeTeam->name = $matchinfo['home_name'];
		$homeTeam->longPasses = ($matchinfo['home_formation_longpasses'] == '1');
		$homeTeam->counterattacks = ($matchinfo['home_formation_counterattacks'] == '1');
		self::hydrateTeamTacticsFromFormation($homeTeam, 'home', $matchinfo);

		// Staff analyst bonus influences match strength.
		$homeTeam->analystBonusPct = 0.0;
		$homeTeam->announcerHomeBonusPct = 0.0;
		if (class_exists('StaffsDataService')) {
			$homeTeam->analystBonusPct = StaffsDataService::getAnalystBonusPct($websoccer, $db, (int) $homeTeam->id);
			$homeTeam->announcerHomeBonusPct = StaffsDataService::getStadiumAnnouncerHomeBonusPct($websoccer, $db, (int) $homeTeam->id);
		}

		$guestTeam = new SimulationTeam($matchinfo['guest_id'], $guestOffensive);
		$guestTeam->setup = $matchinfo['guest_formation_setup'];
		$guestTeam->isNationalTeam = $matchinfo['guest_nationalteam'];
		$guestTeam->isManagedByInterimManager = $matchinfo['guest_interimmanager'];
		$guestTeam->humanManaged = (int) ($matchinfo['guest_user_id'] ?? 0) > 0;
		$guestTeam->name = $matchinfo['guest_name'];
		$guestTeam->longPasses = ($matchinfo['guest_formation_longpasses'] == '1');
		$guestTeam->counterattacks = ($matchinfo['guest_formation_counterattacks'] == '1');
		self::hydrateTeamTacticsFromFormation($guestTeam, 'guest', $matchinfo);

		// Staff analyst bonus influences match strength.
		$guestTeam->analystBonusPct = 0.0;
		$guestTeam->announcerHomeBonusPct = 0.0;
		if (class_exists('StaffsDataService')) {
			$guestTeam->analystBonusPct = StaffsDataService::getAnalystBonusPct($websoccer, $db, (int) $guestTeam->id);
		}

		if (!strlen((string) $homeTeam->setup)) {
			$homeTeam->setup = TacticalSystemService::setupForPreset('f442');
		}
		if (!strlen((string) $guestTeam->setup)) {
			$guestTeam->setup = TacticalSystemService::setupForPreset('f442');
		}

		require_once __DIR__.'/services/TrainingCenterService.class.php';
		TrainingCenterService::applyToMatch($db,(int)$matchinfo['match_id'],(int)($matchinfo['match_kickoff_ts']??0),false,$homeTeam,$guestTeam);

		// KI-/CPU-Teams ohne gespeicherte Taktikzentrale erhalten einen aus Formation,
		// Aufstellung und klassischen Taktikfeldern abgeleiteten KI-Matchplan. Er wird
		// in der Partie gespeichert, damit er über den Anpfiff hinaus stabil bleibt und
		// die Taktikzentrale auch ohne Manager wirkt (Tendenzgewichte der Engine).
		self::ensureAiTacticsDocument($db, $matchinfo, $homeTeam, 'home');
		self::ensureAiTacticsDocument($db, $matchinfo, $guestTeam, 'guest');

		$match = new SimulationMatch($matchinfo['match_id'], $homeTeam, $guestTeam, 0);
		MatchEditorialContext::hydrate($match,$matchinfo);
		MatchEditorialContext::hydrateHeadToHead($match, $db);
		$match->type = $matchinfo['type'];
		$match->penaltyShootingEnabled = $matchinfo['penaltyshooting'];
		$match->cupName = $matchinfo['cup_name'];
		$match->cupRoundName = $matchinfo['cup_roundname'];
		$match->cupRoundGroup = $matchinfo['cup_groupname'];
		$match->matchday = isset($matchinfo['match_spieltag']) ? (int) $matchinfo['match_spieltag'] : 0;
		$match->stakesTitleRace = !empty($matchinfo['stakes_title_race']);
		$match->stakesPromotionRace = !empty($matchinfo['stakes_promotion_race']);
		$match->stakesRelegationRace = !empty($matchinfo['stakes_relegation_race']);
		$match->stakesSimultaneousMatchday = !empty($matchinfo['stakes_simultaneous_matchday']);
		// stadion_id is an optional override. Only treat as foreign if it differs from home stadium.
		$customStadiumId = isset($matchinfo['custom_stadium_id']) ? (int) $matchinfo['custom_stadium_id'] : 0;
		$homeStadiumId = isset($matchinfo['home_stadium_id']) ? (int) $matchinfo['home_stadium_id'] : 0;
		$match->isAtForeignStadium = ($customStadiumId > 0 && $homeStadiumId > 0 && $customStadiumId !== $homeStadiumId) ? TRUE : FALSE;
		if (($matchinfo['type'] ?? '') === 'Freundschaft' && strlen((string) ($matchinfo['trainingcamp_ref_style'] ?? ''))) {
			$match->isAtForeignStadium = TRUE;
		}
		self::consumeSuspensionsForMatch($db, $matchinfo);

		if (!$matchinfo['home_formation_id'] && !$matchinfo['guest_formation_id']) {
			self::handleBothTeamsHaveNoFormation($websoccer, $db, $homeTeam, $guestTeam, $match);
		} else if (!$matchinfo['home_formation_id']) {
			self::handleOneTeamHasNoFormation($websoccer, $db, $homeTeam, $match);

			self::addPlayers($websoccer, $db, $match->guestTeam, $matchinfo, 'guest');
			self::addSubstitution($websoccer, $db, $match->guestTeam, $matchinfo, 'guest');
		} else if (!$matchinfo['guest_formation_id']) {
			self::handleOneTeamHasNoFormation($websoccer, $db, $guestTeam, $match);

			self::addPlayers($websoccer, $db, $match->homeTeam, $matchinfo, 'home');
			self::addSubstitution($websoccer, $db, $match->homeTeam, $matchinfo, 'home');
		} else {

			self::addPlayers($websoccer, $db, $match->homeTeam, $matchinfo, 'home');
			self::addPlayers($websoccer, $db, $match->guestTeam, $matchinfo, 'guest');

			self::addSubstitution($websoccer, $db, $match->homeTeam, $matchinfo, 'home');
			self::addSubstitution($websoccer, $db, $match->guestTeam, $matchinfo, 'guest');
		}

		// CPU fallback: if a team has no manager, create default bench substitutions.
		$homeHasNoManager = self::teamHasNoManager($websoccer, $db, $matchinfo['home_id']);
		$guestHasNoManager = self::teamHasNoManager($websoccer, $db, $matchinfo['guest_id']);

		// Only teams without a manager get auto-substitutions. Managed teams may intentionally set none.
		// Injuries are handled separately during simulation and can still force a substitution.
		if ($homeHasNoManager && count($match->homeTeam->substitutions) < SimulationHelper::MAX_SUBSTITUTIONS_PER_TEAM) {
			self::addDefaultCpuSubstitutions($match, $match->homeTeam);
		}
		if ($guestHasNoManager && count($match->guestTeam->substitutions) < SimulationHelper::MAX_SUBSTITUTIONS_PER_TEAM) {
			self::addDefaultCpuSubstitutions($match, $match->guestTeam);
		}

		if (class_exists('MatchWeatherService')) {
			MatchWeatherService::bootstrapNewMatch($websoccer, $db, $match, $matchinfo);
		}

		if (class_exists('RefereeDataService')) {
			RefereeDataService::attachProfileToMatch($db, $match, isset($matchinfo['referee_id']) ? (int) $matchinfo['referee_id'] : 0);
			if (($matchinfo['type'] ?? '') === 'Freundschaft') {
				self::applyFriendlyRefStyleToMatch($match, (string) ($matchinfo['trainingcamp_ref_style'] ?? ''));
			}
		}

		// Mental factors (nerves + relationships) for subtle 1-5% effects.
		$svc = dirname(__FILE__) . '/services/MentalFactorsService.class.php';
		if (file_exists($svc)) {
			require_once $svc;
		}
		if (class_exists('MentalFactorsService')) {
			MentalFactorsService::applyToMatch($websoccer, $db, $match);
		}
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::initializeMatch($match, $db);
		}

		return $match;
	}

	/**
	 * Sperren werden für beide Teams mit Anpfiff des passenden Wettbewerbsspiels abgebaut.
	 * So laufen "1 Spiel gesperrt" korrekt aus, auch wenn der Spieler nicht in der Aufstellung steht.
	 *
	 * @param array<string,mixed> $matchinfo
	 */
	private static function consumeSuspensionsForMatch(DbConnection $db, array $matchinfo) {
		$type = (string) ($matchinfo['type'] ?? '');
		$homeId = (int) ($matchinfo['home_id'] ?? 0);
		$guestId = (int) ($matchinfo['guest_id'] ?? 0);
		$minutes = (int) ($matchinfo['minutes'] ?? 0);
		if ($homeId < 1 || $guestId < 1) {
			return;
		}
		if ($minutes > 0) {
			return;
		}
		$teamIds = array($homeId, $guestId);
		if ($type === 'Pokalspiel') {
			$db->executeQuery(
				"UPDATE spieler SET gesperrt_cups = GREATEST(0, gesperrt_cups - 1) WHERE status = '1' AND verein_id IN (" . (int) $teamIds[0] . "," . (int) $teamIds[1] . ") AND gesperrt_cups > 0"
			);
		} elseif ($type !== 'Freundschaft') {
			$db->executeQuery(
				"UPDATE spieler SET gesperrt = GREATEST(0, gesperrt - 1) WHERE status = '1' AND verein_id IN (" . (int) $teamIds[0] . "," . (int) $teamIds[1] . ") AND gesperrt > 0"
			);
		}
	}

	private static function applyFriendlyRefStyleToMatch(SimulationMatch $match, $style) {
		$style = strtolower(trim((string) $style));
		if (!is_array($match->refereeProfile) || $style === '') return;
		if ($style === 'flow') {
			$match->refereeProfile['tend_few_fouls'] = true;
			$match->refereeProfile['tend_advantage'] = true;
			$match->refereeProfile['tend_quick_yellow'] = false;
		} elseif ($style === 'strict') {
			$match->refereeProfile['tend_quick_yellow'] = true;
			$match->refereeProfile['tend_stops_often'] = true;
		}
	}

	private static function injectLiveContextForMatch(array $matchinfo, array $liveCtxMap) {
		$matchId = (int) ($matchinfo['match_id'] ?? 0);
		$ctx = isset($liveCtxMap[$matchId]) ? $liveCtxMap[$matchId] : array();
		$matchinfo['stakes_title_race'] = !empty($ctx['title']);
		$matchinfo['stakes_promotion_race'] = !empty($ctx['promotion']);
		$matchinfo['stakes_relegation_race'] = !empty($ctx['relegation']);
		$matchinfo['stakes_simultaneous_matchday'] = !empty($ctx['simultaneous']);
		return $matchinfo;
	}

	private static function buildLiveTableContextMap(DbConnection $db, array $openMatches) {
		$map = array();
		$groups = array();
		foreach ($openMatches as $m) {
			$lid = (int) ($m['match_league_id'] ?? 0);
			$md = (int) ($m['match_spieltag'] ?? 0);
			$type = (string) ($m['type'] ?? '');
			if ($lid < 1 || $md < 1 || $type !== 'Ligaspiel') {
				continue;
			}
			$key = $lid . ':' . $md;
			if (!isset($groups[$key])) {
				$groups[$key] = array('league_id' => $lid, 'matchday' => $md, 'matches' => array());
			}
			$groups[$key]['matches'][] = $m;
		}
		foreach ($groups as $g) {
			$ctxByTeam = self::buildLeagueMatchdayContext($db, (int) $g['league_id'], (int) $g['matchday'], $g['matches']);
			$simultaneous = (count($g['matches']) > 1);
			foreach ($g['matches'] as $m) {
				$mid = (int) $m['match_id'];
				$homeId = (int) $m['home_id'];
				$guestId = (int) $m['guest_id'];
				$h = isset($ctxByTeam[$homeId]) ? $ctxByTeam[$homeId] : array();
				$a = isset($ctxByTeam[$guestId]) ? $ctxByTeam[$guestId] : array();
				$map[$mid] = array(
					'title' => (!empty($h['title']) || !empty($a['title'])),
					'promotion' => (!empty($h['promotion']) || !empty($a['promotion'])),
					'relegation' => (!empty($h['relegation']) || !empty($a['relegation'])),
					'simultaneous' => $simultaneous,
				);
			}
		}
		return $map;
	}

	private static function buildLeagueMatchdayContext(DbConnection $db, $leagueId, $matchday, array $groupMatches) {
		$ctxByTeam = array();
		$teams = array();
		$tr = $db->querySelect(
			array(
				'id' => 'id',
				'sa_punkte' => 'score',
				'(sa_tore - sa_gegentore)' => 'goals_diff',
				'sa_siege' => 'wins',
				'sa_unentschieden' => 'draws',
				'sa_tore' => 'goals',
				'name' => 'name',
			),
			'verein',
			'liga_id = %d AND status = \'1\' ORDER BY ' . TeamsDataService::vereinLeagueStandingsOrderSql(),
			$leagueId
		);
		while ($t = $tr->fetch_array()) {
			$teams[] = $t;
		}
		$tr->free();
		if (!count($teams)) {
			return $ctxByTeam;
		}
		$teamIds = array();
		foreach ($teams as $t) {
			$teamIds[] = (int) $t['id'];
		}
		$remain = array();
		foreach ($teamIds as $tid) {
			$remain[$tid] = 0;
		}
		$sql = 'SELECT home_verein,gast_verein FROM spiel WHERE berechnet != \'1\' AND blocked != \'1\' AND (home_verein IN (' . implode(',', $teamIds) . ') OR gast_verein IN (' . implode(',', $teamIds) . '))';
		$r = @$db->connection->query($sql);
		if ($r) {
			while ($row = $r->fetch_array()) {
				$h = (int) ($row['home_verein'] ?? 0);
				$g = (int) ($row['gast_verein'] ?? 0);
				if (isset($remain[$h])) { $remain[$h]++; }
				if (isset($remain[$g])) { $remain[$g]++; }
			}
			$r->free();
		}
		$promoteMaxPlace = 2;
		$relegateFromPlace = max(2, count($teams) - 1);
		$mr = $db->querySelect('bezeichnung,platz_von,platz_bis', 'tabelle_markierung', 'liga_id = %d ORDER BY platz_von ASC', $leagueId);
		while ($m = $mr->fetch_array()) {
			$n = strtolower((string) ($m['bezeichnung'] ?? ''));
			$from = (int) ($m['platz_von'] ?? 0);
			$to = (int) ($m['platz_bis'] ?? 0);
			if (strpos($n, 'aufstieg') !== FALSE || strpos($n, 'champ') !== FALSE || strpos($n, 'europa') !== FALSE) {
				$promoteMaxPlace = max($promoteMaxPlace, $to);
			}
			if (strpos($n, 'abstieg') !== FALSE || strpos($n, 'releg') !== FALSE) {
				$relegateFromPlace = min($relegateFromPlace, max(1, $from));
			}
		}
		$mr->free();
		$leaderPoints = (int) ($teams[0]['score'] ?? 0);
		$promoteCutPoints = (int) ($teams[min(count($teams) - 1, max(0, $promoteMaxPlace - 1))]['score'] ?? $leaderPoints);
		$safeIndex = max(0, min(count($teams) - 1, $relegateFromPlace - 2));
		$safePoints = (int) ($teams[$safeIndex]['score'] ?? 0);
		$rank = 0;
		foreach ($teams as $t) {
			$rank++;
			$tid = (int) $t['id'];
			$pts = (int) ($t['score'] ?? 0);
			$rem = isset($remain[$tid]) ? (int) $remain[$tid] : 0;
			$maxPts = $pts + ($rem * 3);
			$minPts = $pts - ($rem * 3);
			$title = ($maxPts >= $leaderPoints && $rank <= 4);
			$promotion = ($maxPts >= $promoteCutPoints && $rank <= ($promoteMaxPlace + 3));
			$relegation = ($minPts <= $safePoints && $rank >= max(1, $relegateFromPlace - 3));
			$ctxByTeam[$tid] = array('title' => $title, 'promotion' => $promotion, 'relegation' => $relegation);
		}
		return $ctxByTeam;
	}

	public static function addPlayers(WebSoccer $websoccer, DbConnection $db, SimulationTeam $team, $matchinfo, $columnPrefix) {

		$fromTable = 'spieler';

		// Ensure language schema exists (MVP).
		if (class_exists('LanguagesDataService')) {
			LanguagesDataService::ensureSchema($db);
		}
		if (class_exists('PenaltyCareerAttributeService')) {
			PenaltyCareerAttributeService::ensureSchema($db);
		}

		$columns['verein_id'] = 'team_id';
		$columns['nation'] = 'nation';
		// Language skill fields (MVP schema).
		$columns['language_mother'] = 'languageMother';
		$columns['language_foreign1'] = 'languageForeign1';
		$columns['language_foreign1_level'] = 'languageForeign1Level';
		$columns['language_foreign2'] = 'languageForeign2';
		$columns['language_foreign2_level'] = 'languageForeign2Level';
		$columns['language_foreign3'] = 'languageForeign3';
		$columns['language_foreign3_level'] = 'languageForeign3Level';
		$columns['language_foreign4'] = 'languageForeign4';
		$columns['language_foreign4_level'] = 'languageForeign4Level';
		$columns['language_foreign5'] = 'languageForeign5';
		$columns['language_foreign5_level'] = 'languageForeign5Level';
		$columns['position'] = 'position';
		$columns['position_main'] = 'mainPosition';
		$columns['position_second'] = 'secondPosition';
		$columns['position_third'] = 'thirdPosition';
		$columns['groesse'] = 'heightCm';
		$columns['vorname'] = 'firstName';
		$columns['nachname'] = 'lastName';
		$columns['kunstname'] = 'pseudonym';
		$columns['w_staerke'] = 'strength';
		$columns['w_technik'] = 'technique';
		$columns['w_kondition'] = 'stamina';
		$columns['w_frische'] = 'freshness';
		$columns['w_zufriedenheit'] = 'satisfaction';
		$columns['w_selbstvertrauen'] = 'confidenceBase';
		$columns['selbstvertrauen_effects'] = 'confidenceEffects';
		$columns['vertrag_torpraemie'] = 'contractGoalBonus';
		$columns['vertrag_einsatzpraemie'] = 'contractAppearanceBonus';
		$columns['vertrag_vorlagenpraemie'] = 'contractAssistBonus';
		$columns['vertrag_zu_null_praemie'] = 'contractCleanSheetBonus';
		$columns['vertrag_titelpraemie'] = 'contractTitleBonus';
		$columns['vertrag_ausstiegsklausel'] = 'contractReleaseClause';
		for ($pi = 1; $pi <= 8; $pi++) {
			$columns['pa_' . $pi] = 'paSlot' . $pi;
		}
		if (class_exists('PlayerGlobalAttributeService')) {
			PlayerGlobalAttributeService::ensureSchema($db);
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
				$dbCol = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
				$columns[$dbCol] = $dbCol;
			}
		}
		for ($psi = 1; $psi <= 3; $psi++) {
			$columns['ps_' . $psi] = 'playstyleSlot' . $psi;
		}
		$columns['standard_penalty'] = 'standard_penalty';
		$columns['standard_freekick'] = 'standard_freekick';
		$columns['standard_corner'] = 'standard_corner';
		$columns['penalty_career_scored'] = 'penalty_career_scored';
		$columns['penalty_career_missed'] = 'penalty_career_missed';
		$columns['penalty_gk_saved'] = 'penalty_gk_saved';
		$columns['penalty_gk_conceded'] = 'penalty_gk_conceded';
		$columns['st_spiele'] = 'matches_played';

		if (getConfig('players_aging') == 'birthday') {
			$ageColumn = 'TIMESTAMPDIFF(YEAR,geburtstag,FROM_UNIXTIME('.(int)getNowAsTimestamp().'))';
		} else {
			$ageColumn = 'age';
		}
		$columns[$ageColumn] = 'age';

		$whereCondition = 'id = %d AND verletzt = 0' . TrainingPhysicalService::exclusion($db, false, (int) ($matchinfo['match_kickoff_ts'] ?? 0), 'spieler.id');

		// player must not be blocked
		if ($team->isNationalTeam) {
			$whereCondition .= ' AND gesperrt_nationalteam = 0';
		} elseif ($matchinfo['type'] == 'Pokalspiel') {
			$whereCondition .= ' AND gesperrt_cups = 0';
		} elseif ($matchinfo['type'] != 'Freundschaft') {
			$whereCondition .= ' AND gesperrt = 0';
		}

		$positionMapping = SimulationHelper::getPositionsMapping();

		$teamLanguageCode = '';
		if (class_exists('LanguagesDataService')) {
			if ($team->isNationalTeam) {
				$teamLanguageCode = LanguagesDataService::normalizeNationToLanguageCode($team->name);
			} else {
				$teamLanguageCode = LanguagesDataService::getTeamLanguageCode($db, (int) $team->id);
			}
		}

		$interpreterActive = FALSE;
		if (!$team->isNationalTeam && class_exists('StaffsDataService') && class_exists('LanguagesDataService')) {
			try {
				if (StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1)) {
					$interpreterActive = !!StaffsDataService::getActiveStaffByPosition($db, (int) $team->id, StaffsDataService::POS_TRANSLATOR);
				}
			} catch (Exception $e) {
				$interpreterActive = FALSE;
			}
		}
		$baseMismatchPenaltyPct = (int) LanguagesDataService::getConfigOrDefaultInt('language_mismatch_penalty_pct', 5);
		$translatorMismatchPenaltyPct = (int) LanguagesDataService::getConfigOrDefaultInt('language_mismatch_penalty_with_translator_pct', 2);

		$addedPlayers = 0;
		for ($playerNo = 1; $playerNo <= 11; $playerNo++) {
			$playerId = (int) ($matchinfo[$columnPrefix . '_formation_player' . $playerNo] ?? 0);
			$mainPosition = (string) ($matchinfo[$columnPrefix . '_formation_player_pos_' . $playerNo] ?? '');
			if ($playerId < 1) {
				// Unvollstaendige Aufstellungen werden nach der Schleife durch die
				// konfigurierte Ersatzaufstellung ersetzt. Niemals NULL an querySelect
				// geben, da sonst der SQL-Platzhalter %d unverarbeitet bleibt.
				continue;
			}

			$result = $db->querySelect($columns, $fromTable, $whereCondition, $playerId);
			$playerinfo = $result->fetch_array();
			$result->free();
			if ($playerinfo && class_exists('PlayerGlobalAttributeService')) {
				$rowForGa = array(
					'id' => (int) $playerId,
					'position' => isset($playerinfo['position']) ? $playerinfo['position'] : '',
					'position_main' => isset($playerinfo['mainPosition']) ? $playerinfo['mainPosition'] : '',
					'marktwert' => isset($playerinfo['marktwert']) ? (int) $playerinfo['marktwert'] : 0,
					'w_staerke' => isset($playerinfo['strength']) ? $playerinfo['strength'] : 50,
					'w_technik' => isset($playerinfo['technique']) ? $playerinfo['technique'] : 50,
					'w_kondition' => isset($playerinfo['stamina']) ? $playerinfo['stamina'] : 50,
					'w_zufriedenheit' => isset($playerinfo['satisfaction']) ? $playerinfo['satisfaction'] : 50,
				);
				for ($i = 1; $i <= 8; $i++) {
					$rowForGa['pa_' . $i] = isset($playerinfo['paSlot' . $i]) ? $playerinfo['paSlot' . $i] : 50;
				}
				foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
					$dbCol = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
					$rowForGa[$dbCol] = isset($playerinfo[$dbCol]) ? $playerinfo[$dbCol] : 50;
				}
				$gaUpd = PlayerGlobalAttributeService::ensureInitializedForPlayerRow($db, $rowForGa);
				foreach ($gaUpd as $gk => $gv) {
					$playerinfo[$gk] = $gv;
				}
			}

			// is player still in team?
			if (isset($playerinfo['team_id']) && $playerinfo['team_id'] == $team->id
					|| $team->isNationalTeam && $playerinfo['nation'] == $team->name) {

				if (FormationDataService::coachSlotFitnessScore($mainPosition, array(
					'position_main' => $playerinfo['mainPosition'] ?? '',
					'position' => $playerinfo['position'] ?? ''
				)) < 0) {
					// Reject a persisted keeper/outfield mismatch before replacing
					// the natural position with the formation slot. Existing incomplete
					// lineup recovery below will rebuild the team.
					continue;
				}
				$position = $positionMapping[$mainPosition];

				$strength = $playerinfo['strength'];
				$isMainPosition = SimulationHelper::arePositionsEquivalent($playerinfo['mainPosition'], $mainPosition);
				$isSecondaryPosition = SimulationHelper::arePositionsEquivalent($playerinfo['secondPosition'], $mainPosition)
					|| SimulationHelper::arePositionsEquivalent($playerinfo['thirdPosition'], $mainPosition);

				$strength = PlayerRatingService::matchStrength($playerinfo,$strength,$mainPosition,$playerinfo['mainPosition'],
                    $playerinfo['secondPosition'],$playerinfo['thirdPosition']);

				// +5% strength bonus if contract includes performance-related bonuses / clauses
				$hasBonusContract = ((int) $playerinfo['contractGoalBonus'] > 0
					|| (int) $playerinfo['contractAppearanceBonus'] > 0
					|| (int) $playerinfo['contractAssistBonus'] > 0
					|| (int) $playerinfo['contractCleanSheetBonus'] > 0
					|| (int) $playerinfo['contractTitleBonus'] > 0
					|| (int) $playerinfo['contractReleaseClause'] > 0);
				if ($hasBonusContract) {
					$strength = $strength * 1.05;
				}

				// Language barrier effect:
				// - level 0 => -5%
				// - level 1 => -3%
				// - level 2 => -1%
				// - level 3+ => 0%
				// Dolmetscher reduces penalty for any mismatch level < 3.
				if (class_exists('LanguagesDataService') && strlen((string) $teamLanguageCode)) {
					$playerLangRow = array(
						'language_mother' => isset($playerinfo['languageMother']) ? (string) $playerinfo['languageMother'] : '',
						'language_foreign1' => isset($playerinfo['languageForeign1']) ? (string) $playerinfo['languageForeign1'] : '',
						'language_foreign1_level' => isset($playerinfo['languageForeign1Level']) ? (int) $playerinfo['languageForeign1Level'] : 0,
						'language_foreign2' => isset($playerinfo['languageForeign2']) ? (string) $playerinfo['languageForeign2'] : '',
						'language_foreign2_level' => isset($playerinfo['languageForeign2Level']) ? (int) $playerinfo['languageForeign2Level'] : 0,
						'language_foreign3' => isset($playerinfo['languageForeign3']) ? (string) $playerinfo['languageForeign3'] : '',
						'language_foreign3_level' => isset($playerinfo['languageForeign3Level']) ? (int) $playerinfo['languageForeign3Level'] : 0,
						'language_foreign4' => isset($playerinfo['languageForeign4']) ? (string) $playerinfo['languageForeign4'] : '',
						'language_foreign4_level' => isset($playerinfo['languageForeign4Level']) ? (int) $playerinfo['languageForeign4Level'] : 0,
						'language_foreign5' => isset($playerinfo['languageForeign5']) ? (string) $playerinfo['languageForeign5'] : '',
						'language_foreign5_level' => isset($playerinfo['languageForeign5Level']) ? (int) $playerinfo['languageForeign5Level'] : 0,
					);

					// Backfill in-memory if language columns are not initialized yet.
					$allForeignEmpty = !strlen((string) $playerLangRow['language_foreign1'])
						&& !strlen((string) $playerLangRow['language_foreign2'])
						&& !strlen((string) $playerLangRow['language_foreign3'])
						&& !strlen((string) $playerLangRow['language_foreign4'])
						&& !strlen((string) $playerLangRow['language_foreign5']);
					if (!strlen((string) $playerLangRow['language_mother']) || $allForeignEmpty) {
						$motherLangCode = LanguagesDataService::normalizeNationToLanguageCode($playerinfo['nation']);
						$init = LanguagesDataService::computeInitialLanguagesForPlayerFromInputs(
							$playerId,
							$motherLangCode,
							$teamLanguageCode,
							(int) ($playerinfo['age'] ?? 0),
							(int) ($playerinfo['strength'] ?? $strength),
							FALSE
						);
						$playerLangRow['language_mother'] = $init['mother'];
						$playerLangRow['language_foreign1'] = $init['foreign1'];
						$playerLangRow['language_foreign1_level'] = $init['foreign1_level'];
						$playerLangRow['language_foreign2'] = $init['foreign2'];
						$playerLangRow['language_foreign2_level'] = $init['foreign2_level'];
						$playerLangRow['language_foreign3'] = $init['foreign3'];
						$playerLangRow['language_foreign3_level'] = $init['foreign3_level'];
						$playerLangRow['language_foreign4'] = $init['foreign4'];
						$playerLangRow['language_foreign4_level'] = $init['foreign4_level'];
						$playerLangRow['language_foreign5'] = $init['foreign5'];
						$playerLangRow['language_foreign5_level'] = $init['foreign5_level'];
					}

					$level = LanguagesDataService::getLanguageLevelForTeamLanguage($playerLangRow, $teamLanguageCode);
					$penaltyPct = 0;
					if ($level < 3) {
						if ($interpreterActive) {
							$penaltyPct = max(0, $translatorMismatchPenaltyPct);
						} else {
							// Factors chosen to map basePct(=5) to 5/3/1.
							if ($level === 0) {
								$penaltyPct = $baseMismatchPenaltyPct;
							} elseif ($level === 1) {
								$penaltyPct = (int) round($baseMismatchPenaltyPct * 0.6);
							} else { // level 2
								$penaltyPct = (int) round($baseMismatchPenaltyPct * 0.2);
							}
						}
					}

					if ($penaltyPct > 0) {
						$penaltyMultiplier = 1.0 - ($penaltyPct / 100.0);
						$strength = $strength * $penaltyMultiplier;
						$playerinfo['technique'] = (int) round(((int) $playerinfo['technique']) * $penaltyMultiplier);
						$playerinfo['stamina'] = (int) round(((int) $playerinfo['stamina']) * $penaltyMultiplier);
						$playerinfo['freshness'] = (int) round(((int) $playerinfo['freshness']) * $penaltyMultiplier);
						$playerinfo['satisfaction'] = (int) round(((int) $playerinfo['satisfaction']) * $penaltyMultiplier);
					}
				}

				$player = new SimulationPlayer($playerId, $team, $position, $mainPosition, $playerinfo['secondPosition'], $playerinfo['thirdPosition'],
						3.0, $playerinfo['age'], $strength, $playerinfo['technique'], $playerinfo['stamina'],
						$playerinfo['freshness'], $playerinfo['satisfaction']);
				if($position===PLAYER_POSITION_GOALY && ($playerinfo['position']??'')!=='Torwart'
					&& strtoupper((string)($playerinfo['mainPosition']??''))!=='T')
					$player->pendingGoalkeeperDesignation=array('position_before'=>(string)$playerinfo['mainPosition'],'reason'=>'field_player_in_starting_goal');
				$player->heightCm = isset($playerinfo['heightCm']) ? (int) $playerinfo['heightCm'] : 0;
				self::_attachPaSlots($player, $playerinfo);
				self::_attachGlobalAttributes($player, $playerinfo);
				self::_finalizePenaltySimulationState($player, $playerinfo);
				self::_attachPlaystyles($player, $playerinfo);
				self::attachPlayerConfidenceFromRow($db, $player, $playerinfo);

				if (strlen((string) ($playerinfo['pseudonym'] ?? ''))) {
					$player->name = $playerinfo['pseudonym'];
				} else {
					$player->name = $playerinfo['firstName'] . ' ' . $playerinfo['lastName'];
				}

				$team->positionsAndPlayers[$player->position][] = $player;

				SimulationStateHelper::createSimulationRecord($websoccer, $db, $matchinfo['match_id'], $player);

				$addedPlayers++;

				// is player the team captain?
				if ($matchinfo[$columnPrefix . '_captain_id'] == $playerId) {
					self::computeMorale($player, $playerinfo['matches_played']);
				}

				// is player free kick taker?
				if ($matchinfo[$columnPrefix . '_formation_freekickplayer'] == $playerId) {
					$team->freeKickPlayer = $player;
				}
				if (($matchinfo[$columnPrefix . '_formation_corner_left_player'] ?? 0) == $playerId) {
					$team->cornerLeftPlayer = $player;
				}
				if (($matchinfo[$columnPrefix . '_formation_corner_right_player'] ?? 0) == $playerId) {
					$team->cornerRightPlayer = $player;
				}
				if (($matchinfo[$columnPrefix . '_formation_freekick_left_player'] ?? 0) == $playerId) {
					$team->freeKickLeftPlayer = $player;
				}
				if (($matchinfo[$columnPrefix . '_formation_freekick_right_player'] ?? 0) == $playerId) {
					$team->freeKickRightPlayer = $player;
				}
				if (($matchinfo[$columnPrefix . '_formation_penalty_player'] ?? 0) == $playerId) {
					$team->penaltyPlayer = $player;
				}
			}
		}

		// generate new formation if formation is invalid
		if ($addedPlayers < 11
				&& getConfig('sim_createformation_on_invalidsubmission')) {

			// delete existing invalid formation
			$db->queryDelete('spiel_berechnung', 'spiel_id = %d AND team_id = %d', array($matchinfo['match_id'], $team->id));
			$team->positionsAndPlayers = array();

			// generate a new one
			SimulationFormationHelper::generateNewFormationForTeam($websoccer, $db, $team, $matchinfo['match_id']);
			$team->noFormationSet = TRUE;
			return;
		}

		// bench
		for ($playerNo = 1; $playerNo <= 9; $playerNo++) {
			$playerId = (int) ($matchinfo[$columnPrefix . '_formation_bench' . $playerNo] ?? 0);
			if ($playerId < 1) {
				continue;
			}

			$result = $db->querySelect($columns, $fromTable, $whereCondition, $playerId);
			$playerinfo = $result->fetch_array();
			$result->free();
			if ($playerinfo && class_exists('PlayerGlobalAttributeService')) {
				$rowForGa = array(
					'id' => (int) $playerId,
					'position' => isset($playerinfo['position']) ? $playerinfo['position'] : '',
					'position_main' => isset($playerinfo['mainPosition']) ? $playerinfo['mainPosition'] : '',
					'marktwert' => isset($playerinfo['marktwert']) ? (int) $playerinfo['marktwert'] : 0,
					'w_staerke' => isset($playerinfo['strength']) ? $playerinfo['strength'] : 50,
					'w_technik' => isset($playerinfo['technique']) ? $playerinfo['technique'] : 50,
					'w_kondition' => isset($playerinfo['stamina']) ? $playerinfo['stamina'] : 50,
					'w_zufriedenheit' => isset($playerinfo['satisfaction']) ? $playerinfo['satisfaction'] : 50,
				);
				for ($i = 1; $i <= 8; $i++) {
					$rowForGa['pa_' . $i] = isset($playerinfo['paSlot' . $i]) ? $playerinfo['paSlot' . $i] : 50;
				}
				foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
					$dbCol = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
					$rowForGa[$dbCol] = isset($playerinfo[$dbCol]) ? $playerinfo[$dbCol] : 50;
				}
				$gaUpd = PlayerGlobalAttributeService::ensureInitializedForPlayerRow($db, $rowForGa);
				foreach ($gaUpd as $gk => $gv) {
					$playerinfo[$gk] = $gv;
				}
			}

			// is player still in team?
			if (isset($playerinfo['team_id']) && $playerinfo['team_id'] == $team->id
					|| $team->isNationalTeam && $playerinfo['nation'] == $team->name) {
				$strength = (float) $playerinfo['strength'];
				$hasBonusContract = ((int) $playerinfo['contractGoalBonus'] > 0
					|| (int) $playerinfo['contractAppearanceBonus'] > 0
					|| (int) $playerinfo['contractAssistBonus'] > 0
					|| (int) $playerinfo['contractCleanSheetBonus'] > 0
					|| (int) $playerinfo['contractTitleBonus'] > 0
					|| (int) $playerinfo['contractReleaseClause'] > 0);
				if ($hasBonusContract) {
					$strength = $strength * 1.05;
				}
				$benchBroadPosition = SimulationHelper::resolveBroadPositionForPlayer(
					(string) ($playerinfo['mainPosition'] ?? ''),
					(string) ($playerinfo['position'] ?? '')
				);
				$player = new SimulationPlayer($playerId, $team, $benchBroadPosition, $playerinfo['mainPosition'], $playerinfo['secondPosition'], $playerinfo['thirdPosition'],
						3.0, $playerinfo['age'], $strength, $playerinfo['technique'], $playerinfo['stamina'],
						$playerinfo['freshness'], $playerinfo['satisfaction']);
				$player->heightCm = isset($playerinfo['heightCm']) ? (int) $playerinfo['heightCm'] : 0;
				self::_attachPaSlots($player, $playerinfo);
				self::_attachGlobalAttributes($player, $playerinfo);
				self::_finalizePenaltySimulationState($player, $playerinfo);
				self::_attachPlaystyles($player, $playerinfo);
				self::attachPlayerConfidenceFromRow($db, $player, $playerinfo);

				$pseudonym = (string) ($playerinfo['pseudonym'] ?? '');
				if (strlen($pseudonym)) {
					$player->name = $pseudonym;
				} else {
					$player->name = $playerinfo['firstName'] . ' ' . $playerinfo['lastName'];
				}

				$team->playersOnBench[$playerId] = $player;

				SimulationStateHelper::createSimulationRecord($websoccer, $db, $matchinfo['match_id'], $player, TRUE);
			}
		}

		if (!$team->isNationalTeam && class_exists('TeamHierarchyService')) {
			TeamHierarchyService::blendSimulationTeamMorale($websoccer, $db, (int) $team->id, $team);
		}
		if (!$team->isNationalTeam && class_exists('VeteranImpactService')) {
			$captainId = (int) ($matchinfo[$columnPrefix . '_captain_id'] ?? 0);
			try {
				VeteranImpactService::applyCaptainVeteranMoraleBoost($db, (int) $team->id, $team, $captainId);
			} catch (Throwable $e) {
				// fail open
			}
		}

		self::ensurePlannedSubstitutePlayersOnBench($websoccer, $db, $team, $matchinfo, $columnPrefix);
	}

	/**
	 * Geplante Einwechselspieler auf die Sim-Bank legen.
	 * SaveFormation entfernt sub*_in aus ersatz*-Slots (kein Doppel auf Bank + Wechsel) — ohne diesen Schritt fehlen sie in addSubstitution().
	 */
	private static function ensurePlannedSubstitutePlayersOnBench(WebSoccer $websoccer, DbConnection $db, SimulationTeam $team, $matchinfo, $columnPrefix) {
		$matchId = (int) ($matchinfo['match_id'] ?? 0);
		if ($matchId < 1) {
			return;
		}
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$inId = (int) ($matchinfo[$columnPrefix . '_formation_sub' . $subNo . '_in'] ?? 0);
			if ($inId < 1) {
				$inId = (int) ($matchinfo[$columnPrefix . '_sub_' . $subNo . '_in'] ?? 0);
			}
			if ($inId < 1) {
				continue;
			}
			self::ensurePlayerOnBenchForSimulation($websoccer, $db, $matchId, $team, $inId);
		}
	}

	/**
	 * Lädt einen Spieler auf die Ersatzbank im Sim-Modell (spiel_berechnung), falls noch nicht vorhanden.
	 */
	private static function ensurePlayerOnBenchForSimulation(WebSoccer $websoccer, DbConnection $db, $matchId, SimulationTeam $team, $playerId) {
		$playerId = (int) $playerId;
		$matchId = (int) $matchId;
		if ($playerId < 1 || $matchId < 1) {
			return;
		}
		if (isset($team->playersOnBench[$playerId])) {
			return;
		}
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureBenchPlayerForLiveSubstitution($websoccer, $db, $matchId, (int) $team->id, $playerId, $team);
		}
	}

	private static function addSubstitution(WebSoccer $websoccer, DbConnection $db, SimulationTeam $team, $matchinfo, $columnPrefix) {

		// A bench player can only come in once. Duplicate formation slots (same "rein" twice) would show twice in the match report.
		$seenPlayerInIds = array();
		$matchId = (int) ($matchinfo['match_id'] ?? 0);

		$liveMatch = (int) ($matchinfo['minutes'] ?? $matchinfo['match_minutes'] ?? 0) > 0;
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			$out = (int) ($matchinfo[$columnPrefix . '_formation_sub' . $subNo . '_out'] ?? 0);
			$in = (int) ($matchinfo[$columnPrefix . '_formation_sub' . $subNo . '_in'] ?? 0);
			$minute = (int) ($matchinfo[$columnPrefix . '_formation_sub' . $subNo . '_minute'] ?? 0);
			$condition = $matchinfo[$columnPrefix . '_formation_sub' . $subNo . '_condition'] ?? null;
			$position = $matchinfo[$columnPrefix . '_formation_sub' . $subNo . '_position'] ?? null;

			if ($liveMatch) {
				$liveOut = (int) ($matchinfo[$columnPrefix . '_sub_' . $subNo . '_out'] ?? 0);
				$liveIn = (int) ($matchinfo[$columnPrefix . '_sub_' . $subNo . '_in'] ?? 0);
				$liveMin = (int) ($matchinfo[$columnPrefix . '_sub_' . $subNo . '_minute'] ?? 0);
				if ($liveOut > 0 && $liveIn > 0 && $liveMin > 0) {
					$out = $liveOut;
					$in = $liveIn;
					$minute = $liveMin;
					if (isset($matchinfo[$columnPrefix . '_sub_' . $subNo . '_condition'])) {
						$condition = $matchinfo[$columnPrefix . '_sub_' . $subNo . '_condition'];
					}
					if (isset($matchinfo[$columnPrefix . '_sub_' . $subNo . '_position'])) {
						$position = $matchinfo[$columnPrefix . '_sub_' . $subNo . '_position'];
					}
				} else {
					continue;
				}
			}

			if ($out < 1 || $in < 1 || $minute < 1) {
				continue;
			}

			self::ensurePlayerOnBenchForSimulation($websoccer, $db, $matchId, $team, $in);

			if (!isset($team->playersOnBench[$in])) {
				continue;
			}
			$playerIn = $team->playersOnBench[$in];
			$playerOut = self::findPlayerOnField($team, $out);
			if (!$playerIn || !$playerOut) {
				continue;
			}
			$pid = (int) $playerIn->id;
			if (isset($seenPlayerInIds[$pid])) {
				continue;
			}
			$seenPlayerInIds[$pid] = TRUE;
			$team->substitutions[] = new SimulationSubstitution($minute, $playerIn, $playerOut, $condition, $position);
		}

	}

	private static function addDefaultCpuSubstitutions(SimulationMatch $match, SimulationTeam $team) {
		if (count($team->playersOnBench) < 1) {
			return;
		}

		$seed = abs(((int) $match->id * 97) + ((int) $team->id * 31));
		$isFriendly = (string) ($match->type ?? '') === 'Freundschaft';
		$minuteStarts = array(
			48 + ($seed % 8),
			57 + (($seed >> 3) % 8),
			66 + (($seed >> 6) % 8),
			74 + (($seed >> 9) % 7),
			82 + (($seed >> 12) % 6),
		);
		$minutes = array();
		$lastMinute = 0;
		foreach ($minuteStarts as $minute) {
			$minute = max($lastMinute + 5, min(89, (int) $minute));
			$minutes[] = $minute;
			$lastMinute = $minute;
		}
		$positionSets = array(
			array(PLAYER_POSITION_MIDFIELD, PLAYER_POSITION_STRIKER, PLAYER_POSITION_DEFENCE, PLAYER_POSITION_MIDFIELD, PLAYER_POSITION_STRIKER),
			array(PLAYER_POSITION_STRIKER, PLAYER_POSITION_MIDFIELD, PLAYER_POSITION_DEFENCE, PLAYER_POSITION_STRIKER, PLAYER_POSITION_MIDFIELD),
			array(PLAYER_POSITION_DEFENCE, PLAYER_POSITION_MIDFIELD, PLAYER_POSITION_STRIKER, PLAYER_POSITION_MIDFIELD, PLAYER_POSITION_DEFENCE),
		);
		$positionOrder = $positionSets[$seed % count($positionSets)];
		$usedOut = array();
		$usedIn = array();

		if ($isFriendly) {
			$roll = $seed % 100;
			if ($roll < 4) {
				$desiredMaxSubs = 1;
			} elseif ($roll < 16) {
				$desiredMaxSubs = 2;
			} elseif ($roll < 42) {
				$desiredMaxSubs = 3;
			} elseif ($roll < 74) {
				$desiredMaxSubs = 4;
			} else {
				$desiredMaxSubs = 5;
			}
		} else {
			$roll = $seed % 100;
			if ($roll < 6) {
				$desiredMaxSubs = 0;
			} elseif ($roll < 16) {
				$desiredMaxSubs = 1;
			} elseif ($roll < 37) {
				$desiredMaxSubs = 2;
			} elseif ($roll < 68) {
				$desiredMaxSubs = 3;
			} elseif ($roll < 89) {
				$desiredMaxSubs = 4;
			} else {
				$desiredMaxSubs = 5;
			}
		}
		$desiredMaxSubs = min(5, count($team->playersOnBench), $desiredMaxSubs);
		$existingSubs = is_array($team->substitutions) ? count($team->substitutions) : 0;
		if ($existingSubs >= $desiredMaxSubs) {
			return;
		}

		// Avoid duplicates when we "top-up" missing substitution slots.
		$remainingToAdd = $desiredMaxSubs - $existingSubs;
		if (is_array($team->substitutions)) {
			foreach ($team->substitutions as $sub) {
				if (isset($sub->playerOut) && isset($sub->playerOut->id)) {
					$usedOut[$sub->playerOut->id] = TRUE;
				}
				if (isset($sub->playerIn) && isset($sub->playerIn->id)) {
					$usedIn[$sub->playerIn->id] = TRUE;
				}
			}
		}

		for ($i = 0; $i < $desiredMaxSubs && $remainingToAdd > 0; $i++) {
			$benchPlayer = self::findBestBenchPlayer($team, $positionOrder[$i], $usedIn);
			$fieldPlayer = self::findWeakestFieldPlayer($team, $benchPlayer ? $benchPlayer->position : $positionOrder[$i], $usedOut);
			if ($benchPlayer === null || $fieldPlayer === null) {
				continue;
			}
			$team->substitutions[] = new SimulationSubstitution($minutes[$i], $benchPlayer, $fieldPlayer, null, $benchPlayer->mainPosition);
			$usedOut[$fieldPlayer->id] = TRUE;
			$usedIn[$benchPlayer->id] = TRUE;
			$remainingToAdd--;
		}
	}

	private static function findBestBenchPlayer(SimulationTeam $team, $position, $usedIn) {
		$candidate = null;
		foreach ($team->playersOnBench as $player) {
			if (isset($usedIn[$player->id])) {
				continue;
			}
			if ($player->position !== $position) {
				continue;
			}
			if ($candidate === null || $player->strength > $candidate->strength) {
				$candidate = $player;
			}
		}
		if ($candidate !== null) {
			return $candidate;
		}
		foreach ($team->playersOnBench as $player) {
			if (isset($usedIn[$player->id])) {
				continue;
			}
			if ($candidate === null || $player->strength > $candidate->strength) {
				$candidate = $player;
			}
		}
		return $candidate;
	}

	private static function findWeakestFieldPlayer(SimulationTeam $team, $position, $usedOut) {
		$candidate = null;
		if (isset($team->positionsAndPlayers[$position])) {
			foreach ($team->positionsAndPlayers[$position] as $player) {
				if (isset($usedOut[$player->id])) {
					continue;
				}
				if ($candidate === null || $player->strength < $candidate->strength) {
					$candidate = $player;
				}
			}
		}
		if ($candidate !== null) {
			return $candidate;
		}

		foreach ($team->positionsAndPlayers as $players) {
			foreach ($players as $player) {
				if (isset($usedOut[$player->id])) {
					continue;
				}
				if ($player->position == PLAYER_POSITION_GOALY) {
					continue;
				}
				if ($candidate === null || $player->strength < $candidate->strength) {
					$candidate = $player;
				}
			}
		}
		return $candidate;
	}

	private static function findPlayerOnField(SimulationTeam $team, $playerId) {
		foreach ($team->positionsAndPlayers as $position => $players) {
			foreach ($players as $player) {
				if ($player->id == $playerId) {
					return $player;
				}
			}
		}

		return false;
	}

	private static function teamHasNoManager(WebSoccer $websoccer, DbConnection $db, $teamId) {
        return LeagueVisibilityService::clubUnderProtection($db,(int)$teamId);
	}

	private static function isNationalTeamTournamentMatch(SimulationMatch $match) {
		$cup = strtolower(trim((string) ($match->cupName ?? '')));
		return in_array($cup, array('weltmeisterschaft', 'europameisterschaft'), true);
	}

	/**
	 * Liest paSlot1..8 aus dem Abfrageergebnis und setzt SimulationPlayer::paSlots (0..7).
	 */
	public static function attachPaSlots(SimulationPlayer $player, array $playerinfo) {
		$slots = array();
		for ($i = 1; $i <= 8; $i++) {
			$key = 'paSlot' . $i;
			if (isset($playerinfo[$key]) && $playerinfo[$key] !== null && $playerinfo[$key] !== '') {
				$slots[$i - 1] = (int) $playerinfo[$key];
			} else {
				$slots[$i - 1] = (int) $player->strength;
			}
			if ($slots[$i - 1] < 1) {
				$slots[$i - 1] = 1;
			}
			if ($slots[$i - 1] > 99) {
				$slots[$i - 1] = 99;
			}
		}
		$player->paSlots = $slots;
	}

	private static function _attachPaSlots(SimulationPlayer $player, array $playerinfo) {
		self::attachPaSlots($player, $playerinfo);
	}

	public static function attachGlobalAttributes(SimulationPlayer $player, array $playerinfo) {
		$attrs = array();
		if (class_exists('PlayerGlobalAttributeService')) {
			foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gaKey) {
				$dbCol = PlayerGlobalAttributeService::getDbColumnForKey($gaKey);
				$raw = isset($playerinfo[$dbCol]) ? $playerinfo[$dbCol] : 50;
				$attrs[$dbCol] = PlayerGlobalAttributeService::normalizeValue($raw, $player->strength);
			}
		}
		$player->globalAttributes = $attrs;
	}

	private static function _attachGlobalAttributes(SimulationPlayer $player, array $playerinfo) {
		self::attachGlobalAttributes($player, $playerinfo);
	}

	private static function _finalizePenaltySimulationState(SimulationPlayer $player, array $playerinfo) {
		if (class_exists('PenaltyCareerAttributeService')) {
			PenaltyCareerAttributeService::applyCareerStatsToGlobalAttributes($player->globalAttributes, $playerinfo);
		}
		$sp = isset($playerinfo['standard_penalty']) ? (int) $playerinfo['standard_penalty'] : 50;
		$player->standardPenalty = max(1, min(100, $sp));
		$player->standardFreekick = max(1,min(100,(int)($playerinfo['standard_freekick']??50)));
		$player->standardCorner = max(1,min(100,(int)($playerinfo['standard_corner']??50)));
	}

	/**
	 * Fortsetzung einer Live-Simulation: aus `spiel_berechnung` geladene Spieler haben keine globalAttributes — aus `spieler` nachladen.
	 *
	 * @param DbConnection $db
	 * @param SimulationMatch $match
	 */
	public static function rehydrateGlobalAttributesForResumedMatch(DbConnection $db, SimulationMatch $match) {
		if (!class_exists('PlayerGlobalAttributeService') || $match === null) {
			return;
		}
		PlayerGlobalAttributeService::ensureSchema($db);
		if (class_exists('PenaltyCareerAttributeService')) {
			PenaltyCareerAttributeService::ensureSchema($db);
		}
		$ids = array();
		foreach (array($match->homeTeam, $match->guestTeam) as $team) {
			if (!is_object($team)) {
				continue;
			}
			if (is_array($team->positionsAndPlayers)) {
				foreach ($team->positionsAndPlayers as $players) {
					if (!is_array($players)) {
						continue;
					}
					foreach ($players as $p) {
						if ($p && isset($p->id)) {
							$ids[(int) $p->id] = true;
						}
					}
				}
			}
			if (is_array($team->playersOnBench)) {
				foreach ($team->playersOnBench as $p) {
					if ($p && isset($p->id)) {
						$ids[(int) $p->id] = true;
					}
				}
			}
			if (is_array($team->removedPlayers)) {
				foreach ($team->removedPlayers as $p) {
					if ($p && isset($p->id)) {
						$ids[(int) $p->id] = true;
					}
				}
			}
		}
		$idArr = array_keys($ids);
		if (!count($idArr)) {
			return;
		}
		sort($idArr, SORT_NUMERIC);
		$selectCols = array(
			'id' => 'id',
			'standard_penalty' => 'standard_penalty',
			'standard_corner' => 'standard_corner',
			'standard_freekick' => 'standard_freekick',
			'penalty_career_scored' => 'penalty_career_scored',
			'penalty_career_missed' => 'penalty_career_missed',
			'penalty_gk_saved' => 'penalty_gk_saved',
			'penalty_gk_conceded' => 'penalty_gk_conceded',
		);
		foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gak) {
			$dc = PlayerGlobalAttributeService::getDbColumnForKey($gak);
			$selectCols[$dc] = $dc;
		}
		$inList = implode(',', $idArr);
		$result = $db->querySelect($selectCols, 'spieler', 'id IN (' . $inList . ')');
		$byId = array();
		while ($row = $result->fetch_array()) {
			if (isset($row['id'])) {
				$byId[(int) $row['id']] = $row;
			}
		}
		$result->free();

		foreach (array($match->homeTeam, $match->guestTeam) as $team) {
			if (!is_object($team)) {
				continue;
			}
			if (is_array($team->positionsAndPlayers)) {
				foreach ($team->positionsAndPlayers as $players) {
					if (!is_array($players)) {
						continue;
					}
					foreach ($players as $p) {
						self::_applyRehydratedPlayerRow($p, $byId);
					}
				}
			}
			if (is_array($team->playersOnBench)) {
				foreach ($team->playersOnBench as $p) {
					self::_applyRehydratedPlayerRow($p, $byId);
				}
			}
			if (is_array($team->removedPlayers)) {
				foreach ($team->removedPlayers as $p) {
					self::_applyRehydratedPlayerRow($p, $byId);
				}
			}
		}
	}

	private static function _applyRehydratedPlayerRow($player, array $byId) {
		if (!$player || !isset($player->id)) {
			return;
		}
		$rid = (int) $player->id;
		if (!isset($byId[$rid])) {
			return;
		}
		$info = $byId[$rid];
		self::attachGlobalAttributes($player, $info);
		self::_finalizePenaltySimulationState($player, $info);
	}

	public static function attachPlaystyles(SimulationPlayer $player, array $playerinfo) {
		$ids = array();
		for ($i = 1; $i <= 3; $i++) {
			$k = 'playstyleSlot' . $i;
			if (isset($playerinfo[$k]) && $playerinfo[$k] !== null && strlen(trim((string) $playerinfo[$k]))) {
				$ids[] = trim((string) $playerinfo[$k]);
			}
		}
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$player->playstyleIds = PlayerPlayingStyleService::sanitizeAssignments($player->mainPosition, $ids);
		} else {
			$player->playstyleIds = array();
		}
	}

	private static function _attachPlaystyles(SimulationPlayer $player, array $playerinfo) {
		self::attachPlaystyles($player, $playerinfo);
	}

	private static function computeMorale(SimulationPlayer $captain, $matchesPlayed) {
		// morale is at the moment completely dependend on team captain
		$morale = 0;

		// consider age: Every year gives 5%. Example: a 30 years old player brings 70%.
		$morale += ($captain->age - 16) * 5;

		// consider number of played matches. Bonus of up to 40%, if player had 100+ matches.
		$morale += min(40, round($matchesPlayed / 2));

		// consider strength. Weak teams will be too strong otherwise.
		$morale = $morale * $captain->strength / 100;

		$morale = min(100, max(0, $morale));
		$captain->team->morale = $morale;
	}

	/**
	 * Legt für Mannschaften ohne eigenes Taktikdokument einen KI-Matchplan an
	 * (Formation, Aufstellung und klassische Taktikfelder fließen ein) und
	 * speichert ihn in der Partie, sofern die Taktikspalten existieren.
	 */
	private static function ensureAiTacticsDocument(DbConnection $db, $matchinfo, SimulationTeam $team, $side) {
		if (!empty($team->tacticsV2) || !class_exists('TacticsV2Service')) {
			return;
		}
		try {
			$document = TacticsV2Service::document($team);
		} catch (Throwable $e) {
			return;
		}
		if (empty($document) || empty($document['enabled'])) {
			return;
		}
		$column = ($side === 'guest' ? 'gast_tactics_v2' : 'home_tactics_v2');
		$matchId = (int) ($matchinfo['match_id'] ?? 0);
		if ($matchId < 1 || !class_exists('FormationDataService')
			|| !FormationDataService::hasFormationColumn($db, $column)) {
			return;
		}
		try {
			$encoded = TacticsV2Catalog::encode($document);
			$db->queryUpdate(array($column => $encoded), 'spiel', 'id = %d', $matchId);
			$matchinfo[$side . '_tactics_v2'] = $encoded;
		} catch (Throwable $e) {
			// Die Partie bleibt auch ohne gespeicherten KI-Plan spielbar.
		}
	}

	private static function hydrateTeamTacticsFromFormation(SimulationTeam $team, $side, $matchinfo) {
		$pre = ($side === 'home') ? 'home_formation_' : 'guest_formation_';
		$presetKey = $pre . 'preset';
		$team->formationPreset = (isset($matchinfo[$presetKey]) && strlen((string) $matchinfo[$presetKey])) ? $matchinfo[$presetKey] : '';
		$td = isset($matchinfo[$pre . 'tactic_def']) ? $matchinfo[$pre . 'tactic_def'] : '';
		$tm = isset($matchinfo[$pre . 'tactic_mid']) ? $matchinfo[$pre . 'tactic_mid'] : '';
		$ta = isset($matchinfo[$pre . 'tactic_att']) ? $matchinfo[$pre . 'tactic_att'] : '';
		$team->tacticDef = TacticalSystemService::normalizeDefTactic(strlen((string) $td) ? $td : 'deep_line');
		$team->tacticMid = TacticalSystemService::normalizeMidTactic(strlen((string) $tm) ? $tm : 'short_passing');
		$team->tacticAtt = TacticalSystemService::normalizeAttTactic(strlen((string) $ta) ? $ta : 'wings');
		$pd = isset($matchinfo[$pre . 'press_def']) ? $matchinfo[$pre . 'press_def'] : 1;
		$pm = isset($matchinfo[$pre . 'press_mid']) ? $matchinfo[$pre . 'press_mid'] : 1;
		$pa = isset($matchinfo[$pre . 'press_att']) ? $matchinfo[$pre . 'press_att'] : 1;
		$team->pressDef = TacticalSystemService::normalizePressing($pd);
		$team->pressMid = TacticalSystemService::normalizePressing($pm);
		$team->pressAtt = TacticalSystemService::normalizePressing($pa);
		$team->tacticsV2=$matchinfo[$pre.'tactics_v2']??null;
		$team->tempo = MatchBehaviorService::normalizeTempo($matchinfo[$pre . 'tempo'] ?? 'normal');
		$team->buildupRisk = MatchBehaviorService::normalizeBuildUpRisk($matchinfo[$pre . 'buildup_risk'] ?? 'balanced');
		$team->defensiveWidth = MatchBehaviorService::normalizeWidth($matchinfo[$pre . 'defensive_width'] ?? 'normal');
		$team->attackingWidth = MatchBehaviorService::normalizeWidth($matchinfo[$pre . 'attacking_width'] ?? 'normal');
		$team->attackFocus = MatchBehaviorService::normalizeAttackFocus($matchinfo[$pre . 'attack_focus'] ?? 'balanced');
		$team->managementLead = MatchBehaviorService::normalizeLeadManagement($matchinfo[$pre . 'management_lead'] ?? 'planned');
		$team->managementTrailing70 = MatchBehaviorService::normalizeTrailingManagement($matchinfo[$pre . 'management_trailing_70'] ?? 'planned');
		$team->managementTrailing85 = MatchBehaviorService::normalizeTrailingManagement($matchinfo[$pre . 'management_trailing_85'] ?? 'planned');
		$ca = isset($matchinfo[$pre . 'corner_attack']) ? $matchinfo[$pre . 'corner_attack'] : '';
		$cd = isset($matchinfo[$pre . 'corner_defend']) ? $matchinfo[$pre . 'corner_defend'] : '';
		if (class_exists('CornerTacticService')) {
			$team->cornerAttack = CornerTacticService::normalizeAttack($ca);
			$team->cornerDefend = CornerTacticService::normalizeDefend($cd);
		} else {
			$team->cornerAttack = 'standard_cross';
			$team->cornerDefend = 'mixed';
		}
	}

	/**
	 * @param array<string,mixed> $playerinfo Zeilen aus querySelect inkl. confidenceBase / confidenceEffects
	 */
	public static function attachPlayerConfidenceFromRow(DbConnection $db, SimulationPlayer $player, array $playerinfo) {
		if (!class_exists('PlayerConfidenceService')) {
			return;
		}
		PlayerConfidenceService::ensureSchema($db);
		$base = 50;
		if (isset($playerinfo['confidenceBase']) && strlen((string) $playerinfo['confidenceBase'])) {
			$base = (int) $playerinfo['confidenceBase'];
		}
		$fx = isset($playerinfo['confidenceEffects']) ? $playerinfo['confidenceEffects'] : '';
		PlayerConfidenceService::attachToSimulationPlayer($player, $base, $fx);
	}

}

?>
