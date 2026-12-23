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
define('DEFAULT_YOUTH_OFFENSIVE', 60);
define('DEFAULT_PLAYER_AGE', 20);
require_once __DIR__.'/services/YouthInternationalCompetition.class.php';
define('MIN_NUMBER_OF_PLAYERS', YouthInternationalCompetition::MIN_PLAYERS);
define('YOUTH_MATCH_TYPE', 'Youth');

define('YOUTH_STRENGTH_STAMINA', 100);
define('YOUTH_STRENGTH_FRESHNESS', 100);
define('YOUTH_STRENGTH_SATISFACTION', 100);

/**
 * Finds matches to simulate, initializes them and triggers their simulation.
 */
class YouthMatchSimulationExecutor {

	/**
	 * Simulates youth matches. They are executed differently from normal matches sinc they have a different structure
	 * and other simulation observers.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB conncetion.
	 * @param int $maxMatchesToSimulate Maximum number of matches to simulate.
	 */
	public static function simulateOpenYouthMatches(WebSoccer $websoccer, DbConnection $db, $maxMatchesToSimulate) {

		// is feature enabled at the moment?
		if (!getConfig('youth_enabled')) {
			return;
		}

		if (class_exists('YouthPlayersDataService')) {
			YouthPlayersDataService::ensureSchema($db);
		}
		if (class_exists('YouthMatchesDataService')) {
			YouthMatchesDataService::ensureYouthMatchTacticalSchema($db);
		}
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureExtendedStatsSchema($db);
		}

		// Do NOT auto-seed liveticker texts here:
		// admin-managed deletions/customizations must persist and must not be re-inserted during simulation.

		$simulator = new Simulator($db, $websoccer,true);

		// observer stores results
		$simulator->attachObserver(new YouthMatchDataUpdateSimulatorObserver($websoccer, $db));

		// Liveticker wie Profis: Auswechslungen (ISimulatorObserver)
		$simulator->attachObserver(new YouthMatchReportSimulatorObserver($websoccer, $db));

		// Spielbericht aus spiel_text (ISimulationObserver)
		$simulator->getSimulationStrategy()->attachObserver(new YouthMatchReportSimulationObserver($websoccer, $db));

		// get matches to simulate
        require_once __DIR__.'/services/RmdSeasonExecution.class.php';
        $planningFilter=RmdSeasonExecution::fixturePlanningFilter($db,'youthmatch.youth_saison_id');
		$result = $db->querySelect('*','youthmatch',
				'simulated != \'1\' AND matchdate <= %d'.$planningFilter.' ORDER BY matchdate ASC',getNowAsTimestamp(), $maxMatchesToSimulate);
        $firstSimulationError=null;
        $deadline=RmdTestSeasonRun::workDeadline();
        $attempted=0;
		while ($matchinfo = $result->fetch_array()) {
            if ($attempted++>0 && $deadline!==null && microtime(true)>=$deadline) break;
			$match = null;
            $matchId=(int)$matchinfo['id'];
            $international=isset($matchinfo['international_phase']);
            $lock='rmd-youth-match-'.$matchId;
            if ($lock && (int)FmtvService::rows($db,'SELECT GET_LOCK(?,0) acquired',[$lock])[0]['acquired']!==1) continue;
			try {
                if ($lock && FmtvService::rows($db,"SELECT id FROM youthmatch WHERE id=? AND simulated='1'",[$matchId])) continue;
				// alte Ticker-Einträge entfernen (wie matchreport bei Profis)
				if (class_exists('YouthMatchesDataService')) {
					YouthMatchesDataService::ensureYouthMatchReportTable($db);
				}
				$db->queryDelete('youth_matchreport', 'match_id = %d', $matchinfo['id']);
				$db->queryDelete('youthmatch_reportitem', 'match_id = %d', $matchinfo['id']);

				if (class_exists('TrainerFormationAutoService')) {
					$homeSaved=TrainerFormationAutoService::ensureDelegatedYouthLineupAtKickoff(
						$websoccer,$db,(int)$matchinfo['home_team_id'],$matchId);
					$guestSaved=TrainerFormationAutoService::ensureDelegatedYouthLineupAtKickoff(
						$websoccer,$db,(int)$matchinfo['guest_team_id'],$matchId);
					if ($homeSaved || $guestSaved) {
						$matchinfo=FmtvService::rows($db,'SELECT * FROM youthmatch WHERE id=?',[$matchId])[0];
					}
				}
				$match = self::_createMatch($websoccer, $db, $matchinfo);

				if ($match != null) {
                    if (array_key_exists('rmd_forfeit',$matchinfo) && ($international || !empty($matchinfo['youth_league_match']))
                        && self::applyNonAttendance($db,$match,$matchinfo)) continue;
					$simulator->simulateMatch($match, ($international || $simulator->getSimulationStrategy() instanceof DiscreteSpatialMatchStrategy) ? 150 : 100);
					AdminMatchOperations::recordFailure($db,true,$matchId,null);
					if (!empty($match->isCompleted) && class_exists('TrainerFormationAutoService')) {
						TrainerFormationAutoService::onYouthMatchCompleted(
							$websoccer,
							$db,
							(int) ($matchinfo['home_team_id'] ?? 0),
							(int) ($matchinfo['guest_team_id'] ?? 0)
						);
					}
				}
			} catch (\Throwable $e) {
                $firstSimulationError??=$e;
                AdminMatchOperations::recordFailure($db,true,$matchId,$e);
                if ($international) FmtvService::rows($db,'UPDATE youthmatch SET international_last_error=? WHERE id=?',
                    [mb_substr($e->getMessage(),0,490),$matchId]);
				try {
					error_log('[youth-sim-error] match_id=' . (int) ($matchinfo['id'] ?? 0) . ' ' . get_class($e) . ': ' . $e->getMessage());
				} catch (\Throwable $ignored) {
				}
			} finally {
                if ($lock) FmtvService::rows($db,'SELECT RELEASE_LOCK(?)',[$lock]);
				// let garbage collector free memory before script execution by removing all references to objects
				if ($match != null) {
					$match->cleanReferences();
					unset($match);
				}
			}
		}
		$result->free();
		YouthInternationalCompetition::advance($db);
        if ($firstSimulationError && RmdTestSeasonRun::clock()!==null) {
            throw new RuntimeException('Mindestens ein Jugendspiel konnte nicht simuliert werden: '.$firstSimulationError->getMessage(),0,$firstSimulationError);
        }
	}

	/**
	 * Builds the simulation model for a specified match.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param array $matchinfo Match data from DB.
	 * @return SimulationMatch internal simulation model.
	 */
	private static function _createMatch(WebSoccer $websoccer, DbConnection $db, $matchinfo) {

		$homeTeam = new SimulationTeam($matchinfo['home_team_id'], DEFAULT_YOUTH_OFFENSIVE);
		$guestTeam = new SimulationTeam($matchinfo['guest_team_id'], DEFAULT_YOUTH_OFFENSIVE);

		$homeTeam->setup=(string)($matchinfo['home_setup']??'');
		$guestTeam->setup=(string)($matchinfo['guest_setup']??'');
		$homeTeam->tacticsV2=$matchinfo['home_tactics_v2']??null;
        $guestTeam->tacticsV2=$matchinfo['guest_tactics_v2']??null;
		$homeTeam->offensive = isset($matchinfo['home_offensive']) ? (int) $matchinfo['home_offensive'] : DEFAULT_YOUTH_OFFENSIVE;
		$guestTeam->offensive = isset($matchinfo['guest_offensive']) ? (int) $matchinfo['guest_offensive'] : DEFAULT_YOUTH_OFFENSIVE;
		$homeTeam->longPasses = (isset($matchinfo['home_longpasses']) && (string) $matchinfo['home_longpasses'] === '1');
		$guestTeam->longPasses = (isset($matchinfo['guest_longpasses']) && (string) $matchinfo['guest_longpasses'] === '1');
		$homeTeam->counterattacks = (isset($matchinfo['home_counterattacks']) && (string) $matchinfo['home_counterattacks'] === '1');
		$guestTeam->counterattacks = (isset($matchinfo['guest_counterattacks']) && (string) $matchinfo['guest_counterattacks'] === '1');
		$homeTeam->tacticDef = TacticalSystemService::normalizeDefTactic(isset($matchinfo['home_tactic_def']) ? $matchinfo['home_tactic_def'] : 'deep_line');
		$homeTeam->tacticMid = TacticalSystemService::normalizeMidTactic(isset($matchinfo['home_tactic_mid']) ? $matchinfo['home_tactic_mid'] : 'short_passing');
		$homeTeam->tacticAtt = TacticalSystemService::normalizeAttTactic(isset($matchinfo['home_tactic_att']) ? $matchinfo['home_tactic_att'] : 'wings');
		$homeTeam->pressDef = TacticalSystemService::normalizePressing(isset($matchinfo['home_press_def']) ? $matchinfo['home_press_def'] : 1);
		$homeTeam->pressMid = TacticalSystemService::normalizePressing(isset($matchinfo['home_press_mid']) ? $matchinfo['home_press_mid'] : 1);
		$homeTeam->pressAtt = TacticalSystemService::normalizePressing(isset($matchinfo['home_press_att']) ? $matchinfo['home_press_att'] : 1);
		$guestTeam->tacticDef = TacticalSystemService::normalizeDefTactic(isset($matchinfo['guest_tactic_def']) ? $matchinfo['guest_tactic_def'] : 'deep_line');
		$guestTeam->tacticMid = TacticalSystemService::normalizeMidTactic(isset($matchinfo['guest_tactic_mid']) ? $matchinfo['guest_tactic_mid'] : 'short_passing');
		$guestTeam->tacticAtt = TacticalSystemService::normalizeAttTactic(isset($matchinfo['guest_tactic_att']) ? $matchinfo['guest_tactic_att'] : 'wings');
		$guestTeam->pressDef = TacticalSystemService::normalizePressing(isset($matchinfo['guest_press_def']) ? $matchinfo['guest_press_def'] : 1);
		$guestTeam->pressMid = TacticalSystemService::normalizePressing(isset($matchinfo['guest_press_mid']) ? $matchinfo['guest_press_mid'] : 1);
		$guestTeam->pressAtt = TacticalSystemService::normalizePressing(isset($matchinfo['guest_press_att']) ? $matchinfo['guest_press_att'] : 1);

		require_once __DIR__.'/services/TrainingCenterService.class.php';
		TrainingCenterService::applyToMatch($db,(int)$matchinfo['id'],(int)$matchinfo['matchdate'],true,$homeTeam,$guestTeam);
		$match = new SimulationMatch($matchinfo['id'], $homeTeam, $guestTeam, 0);
		$match->type = YOUTH_MATCH_TYPE;
		$isInternational = isset($matchinfo['international_phase']);
		$match->penaltyShootingEnabled = $isInternational && (int)$matchinfo['international_phase'] > 0;
		$approved = $isInternational ? (int)$matchinfo['youth_saison_id'] : 0;
        $checkAge=RmdYouthCompetitionPlan::ready($db) && ($isInternational || !empty($matchinfo['youth_league_match']))
            ?(int)$matchinfo['matchdate']:0;

		self::_addPlayers($websoccer, $db, $match, $homeTeam, $approved,$checkAge);
		self::_addSubstitutions($websoccer, $db, $match, $homeTeam, $matchinfo, 'home');

		self::_addPlayers($websoccer, $db, $match, $guestTeam, $approved,$checkAge);
		self::_addSubstitutions($websoccer, $db, $match, $guestTeam, $matchinfo, 'guest');
        IndividualTrainingService::applyMatchFocus($db,(int)$matchinfo['matchdate'],true,$homeTeam,$guestTeam);

		$homeFk = isset($matchinfo['home_freekickplayer']) ? (int) $matchinfo['home_freekickplayer'] : 0;
		if ($homeFk > 0) {
			$homeTeam->freeKickPlayer = self::_findPlayerById($homeTeam, $homeFk);
		}
		$guestFk = isset($matchinfo['guest_freekickplayer']) ? (int) $matchinfo['guest_freekickplayer'] : 0;
		if ($guestFk > 0) {
			$guestTeam->freeKickPlayer = self::_findPlayerById($guestTeam, $guestFk);
		}

		return $match;
	}

    private static function applyNonAttendance(DbConnection $db,SimulationMatch $match,array $fixture): bool {
        $ready=static function(SimulationTeam $team): bool {
            $players=array_merge(...array_values($team->positionsAndPlayers));
            $unique=[];
            $keeper=false;
            foreach ($players as $player) {
                $unique[$player->id]=true;
                $keeper=$keeper || $player->position==='Torwart';
            }
            return $keeper && count($unique)>=MIN_NUMBER_OF_PLAYERS;
        };
        $home=$ready($match->homeTeam);
        $away=$ready($match->guestTeam);
        if ($home && $away) return false;

        $double=!$home && !$away;
        $type=$double?'both':($home?'away':'home');
        $id=(int)$match->id;
        $columns=['simulated'=>'1','home_goals'=>$home?3:0,'guest_goals'=>$away?3:0,'rmd_forfeit'=>$type];
        if (isset($fixture['international_phase'])) {
            $columns['international_winner']=$double?0:(int)($home?$match->homeTeam->id:$match->guestTeam->id);
            $columns['international_last_error']=$double && (int)$fixture['international_phase']>0
                ?'Beidseitige Nichtantretung. Die Administration muss über das Weiterkommen entscheiden.':null;
        }
        YouthLeagueDataService::ensureSchema($db);
        $db->connection->begin_transaction();
        try {
            $db->queryUpdate($columns,'youthmatch',"id = %d AND simulated != '1'",$id);
            $db->queryDelete('youthmatch_player','match_id = %d',$id);
            YouthLeagueDataService::applyStandingsAfterCompletedYouthMatch($db,$id,true);
            $db->connection->commit();
        } catch (Throwable $error) {
            $db->connection->rollback();
            throw $error;
        }
        return true;
    }

	private static function _findPlayerById(SimulationTeam $team, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return null;
		}
		foreach ($team->positionsAndPlayers as $players) {
			foreach ($players as $player) {
				if ((int) $player->id === $playerId) {
					return $player;
				}
			}
		}
		if (isset($team->playersOnBench[$playerId])) {
			return $team->playersOnBench[$playerId];
		}
		return null;
	}

	/**
	 * Adds players to the team model. First tries to query in a formation saved players. If not enough, then
	 * creates a random formation.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param SimulationMatch $match match model.
	 * @param SimulationTeam $team team model.
	 */
	private static function _addPlayers(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match, SimulationTeam $team, int $approvedSeason,int $checkAge=0) {

		// query set players
		$fromTable = 'youthmatch_player AS MP';
		$fromTable .= ' INNER JOIN youthplayer AS P ON P.id = MP.player_id';
		if ($approvedSeason) {
			$fromTable .= ' INNER JOIN youth_international_roster AS Y ON Y.player_id=P.id AND Y.team_id=P.team_id AND Y.season_id='.$approvedSeason;
		}

		// ensure that player still is in team in WHERE condition.
		$whereCondition = 'MP.match_id = %d AND MP.team_id = %d AND P.team_id = %d'
			. TrainingPhysicalService::exclusion($db, true, TrainingPhysicalService::matchTime($db, true, (int) $match->id), 'P.id') . ' ORDER BY playernumber ASC';
		$parameters = array($match->id, $team->id, $team->id);

		$columns = array(
				'P.id' => 'id',
				'P.strength' => 'player_strength',
				'P.age' => 'player_age',
				'P.firstname' => 'firstname',
				'P.lastname' => 'lastname',
				'P.position' => 'player_position',
				'P.nation' => 'player_nation',
				'P.groesse' => 'groesse',
				// Language skills (optional, will be used if columns exist)
				'P.language_mother' => 'player_language_mother',
				'P.language_foreign1' => 'player_language_foreign1',
				'P.language_foreign1_level' => 'player_language_foreign1_level',
				'P.language_foreign2' => 'player_language_foreign2',
				'P.language_foreign2_level' => 'player_language_foreign2_level',
				'P.language_foreign3' => 'player_language_foreign3',
				'P.language_foreign3_level' => 'player_language_foreign3_level',
				'P.language_foreign4' => 'player_language_foreign4',
				'P.language_foreign4_level' => 'player_language_foreign4_level',
				'P.language_foreign5' => 'player_language_foreign5',
				'P.language_foreign5_level' => 'player_language_foreign5_level',
				'MP.position' => 'match_position',
				'MP.position_main' => 'match_position_main',
				'MP.grade' => 'grade',
				'MP.state' => 'state',
				'P.position_main' => 'youth_position_main',
				'P.position_second' => 'youth_position_second',
				'P.position_third' => 'youth_position_third',
				'P.pa_1' => 'pa_1',
				'P.pa_2' => 'pa_2',
				'P.pa_3' => 'pa_3',
				'P.pa_4' => 'pa_4',
				'P.pa_5' => 'pa_5',
				'P.pa_6' => 'pa_6',
				'P.pa_7' => 'pa_7',
				'P.pa_8' => 'pa_8',
				'P.ps_1' => 'ps_1',
				'P.ps_2' => 'ps_2',
				'P.ps_3' => 'ps_3',
				);
		if (TrainingCenterService::installed($db)) {
			$columns['P.w_kondition'] = 'w_kondition';
			$columns['P.w_frische'] = 'w_frische';
            $columns['P.standard_corner'] = 'standard_corner';
            $columns['P.standard_freekick'] = 'standard_freekick';
            $columns['P.standard_penalty'] = 'standard_penalty';
		}
        if ($checkAge) $columns['P.geburtstag']='youth_birthday';
		self::_appendYouthGlobalAttributeSelectColumns($db, $columns);

		$teamLanguageCode = '';
		$interpreterActive = FALSE;
		$baseMismatchPenaltyPct = 0;
		$translatorMismatchPenaltyPct = 0;
		if (class_exists('LanguagesDataService')) {
			try {
				LanguagesDataService::ensureSchema($db);
			} catch (Exception $e) {
				// ignore
			}
			try {
				$teamLanguageCode = LanguagesDataService::getTeamLanguageCode($db, (int) $team->id);
			} catch (Exception $e) {
				$teamLanguageCode = '';
			}
			$baseMismatchPenaltyPct = (int) LanguagesDataService::getConfigOrDefaultInt('language_mismatch_penalty_pct', 5);
			$translatorMismatchPenaltyPct = (int) LanguagesDataService::getConfigOrDefaultInt('language_mismatch_penalty_with_translator_pct', 2);
		}
		if (class_exists('StaffsDataService')) {
			try {
				if ((int) StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1) === 1) {
					$translator = StaffsDataService::getActiveStaffByPosition($db, (int) $team->id, StaffsDataService::POS_TRANSLATOR);
					$interpreterActive = !empty($translator);
				}
			} catch (Exception $e) {
				$interpreterActive = FALSE;
			}
		}

		$result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters);

		$addedFieldPlayers = 0;
		$hasKeeper = false;
		while ($playerinfo = $result->fetch_array()) {
            if ($checkAge && (YouthPlayersDataService::eligibleYouthAge($playerinfo['youth_birthday'],$checkAge)===null
                || YouthPlayersDataService::isYouthPlayerSuspended($db,(int)$team->id,(int)$playerinfo['id'])
                || YouthPlayersDataService::isYouthPlayerInjured($db,(int)$team->id,(int)$playerinfo['id']))) continue;

			$name = $playerinfo['firstname'] . ' ' . $playerinfo['lastname'];

			// default values
			$strength = $playerinfo['player_strength'];
			$technique = $strength;
			$position = $playerinfo['player_position'];
			$mainPosition = $playerinfo['match_position_main'];

			// Language barrier effect: scale strength/technique by level-based malus.
			if (class_exists('LanguagesDataService') && strlen((string) $teamLanguageCode)) {
				$playerLangRow = array(
					'language_mother' => isset($playerinfo['player_language_mother']) ? (string) $playerinfo['player_language_mother'] : '',
					'language_foreign1' => isset($playerinfo['player_language_foreign1']) ? (string) $playerinfo['player_language_foreign1'] : '',
					'language_foreign1_level' => isset($playerinfo['player_language_foreign1_level']) ? (int) $playerinfo['player_language_foreign1_level'] : 0,
					'language_foreign2' => isset($playerinfo['player_language_foreign2']) ? (string) $playerinfo['player_language_foreign2'] : '',
					'language_foreign2_level' => isset($playerinfo['player_language_foreign2_level']) ? (int) $playerinfo['player_language_foreign2_level'] : 0,
					'language_foreign3' => isset($playerinfo['player_language_foreign3']) ? (string) $playerinfo['player_language_foreign3'] : '',
					'language_foreign3_level' => isset($playerinfo['player_language_foreign3_level']) ? (int) $playerinfo['player_language_foreign3_level'] : 0,
					'language_foreign4' => isset($playerinfo['player_language_foreign4']) ? (string) $playerinfo['player_language_foreign4'] : '',
					'language_foreign4_level' => isset($playerinfo['player_language_foreign4_level']) ? (int) $playerinfo['player_language_foreign4_level'] : 0,
					'language_foreign5' => isset($playerinfo['player_language_foreign5']) ? (string) $playerinfo['player_language_foreign5'] : '',
					'language_foreign5_level' => isset($playerinfo['player_language_foreign5_level']) ? (int) $playerinfo['player_language_foreign5_level'] : 0,
				);

				// If language columns were not initialized yet, compute stable initial languages in-memory.
				$allForeignEmpty = !strlen((string) $playerLangRow['language_foreign1'])
					&& !strlen((string) $playerLangRow['language_foreign2'])
					&& !strlen((string) $playerLangRow['language_foreign3'])
					&& !strlen((string) $playerLangRow['language_foreign4'])
					&& !strlen((string) $playerLangRow['language_foreign5']);
				if (!strlen((string) $playerLangRow['language_mother']) || $allForeignEmpty) {
					$motherLang = LanguagesDataService::normalizeNationToLanguageCode($playerinfo['player_nation'] ?? '');
					$init = LanguagesDataService::computeInitialLanguagesForPlayerFromInputs(
						(int) $playerinfo['id'],
						$motherLang,
						$teamLanguageCode,
						(int) ($playerinfo['player_age'] ?? 0),
						(int) $strength,
						TRUE
					);
					$playerLangRow['language_mother'] = $init['mother'];
					$playerLangRow['language_foreign1'] = $init['foreign1'];
					$playerLangRow['language_foreign1_level'] = (int) $init['foreign1_level'];
					$playerLangRow['language_foreign2'] = $init['foreign2'];
					$playerLangRow['language_foreign2_level'] = (int) $init['foreign2_level'];
					$playerLangRow['language_foreign3'] = $init['foreign3'];
					$playerLangRow['language_foreign3_level'] = (int) $init['foreign3_level'];
					$playerLangRow['language_foreign4'] = $init['foreign4'];
					$playerLangRow['language_foreign4_level'] = (int) $init['foreign4_level'];
					$playerLangRow['language_foreign5'] = $init['foreign5'];
					$playerLangRow['language_foreign5_level'] = (int) $init['foreign5_level'];
				}

				$level = LanguagesDataService::getLanguageLevelForTeamLanguage($playerLangRow, $teamLanguageCode);
				$penaltyPct = 0;
				if ($level < 3) {
					if ($interpreterActive) {
						$penaltyPct = max(0, $translatorMismatchPenaltyPct);
					} else {
						if ($level === 0) {
							$penaltyPct = max(0, $baseMismatchPenaltyPct);
						} elseif ($level === 1) {
							$penaltyPct = (int) round($baseMismatchPenaltyPct * 0.6);
						} else { // level 2
							$penaltyPct = (int) round($baseMismatchPenaltyPct * 0.2);
						}
					}
				}

				if ($penaltyPct > 0) {
					$multiplier = 1.0 - ($penaltyPct / 100.0);
					$strength = $strength * $multiplier;
					$technique = (int) round($technique * $multiplier);
				}
			}

			$simAge = max(16, min(40, (int) (isset($playerinfo['player_age']) ? $playerinfo['player_age'] : DEFAULT_PLAYER_AGE)));
			$player = new SimulationPlayer($playerinfo['id'], $team, $position, $mainPosition,
					(string) ($playerinfo['youth_position_second'] ?? ''), (string) ($playerinfo['youth_position_third'] ?? ''), $playerinfo['grade'],
					$simAge, $strength, $technique,
					(int)($playerinfo['w_kondition'] ?? YOUTH_STRENGTH_STAMINA),
					(int)($playerinfo['w_frische'] ?? YOUTH_STRENGTH_FRESHNESS), YOUTH_STRENGTH_SATISFACTION);
			$player->heightCm = isset($playerinfo['groesse']) ? (int) $playerinfo['groesse'] : 0;
			$player->name = $name;

			// bench player
			if ($playerinfo['state'] == 'Ersatzbank') {
				$team->playersOnBench[$playerinfo['id']] = $player;

				// field player
			} else {

				// first player must be always goalkeeper
				if ($addedFieldPlayers == 0) {
					$hasKeeper = ($playerinfo['youth_position_main'] ?? '')==='T' || $position==='Torwart';
					$player->position = 'Torwart';
					$player->mainPosition = 'T';
				} else {
					$player->position = $playerinfo['match_position'];
				}

				// strength adaption required?
				$isMainPosition = SimulationHelper::arePositionsEquivalent($mainPosition, $playerinfo['youth_position_main'] ?? '');
				$isSecondaryPosition = SimulationHelper::arePositionsEquivalent($mainPosition, $playerinfo['youth_position_second'] ?? '')
					|| SimulationHelper::arePositionsEquivalent($mainPosition, $playerinfo['youth_position_third'] ?? '');
				$player->strength = PlayerRatingService::matchStrength($playerinfo,$strength,$mainPosition,$playerinfo['youth_position_main']??'ZM',
                    $playerinfo['youth_position_second']??'',$playerinfo['youth_position_third']??'');

				$team->positionsAndPlayers[$player->position][] = $player;

				$addedFieldPlayers++;
			}

			self::_hydrateYouthSimulationSkills($player, $playerinfo, (int) $player->strength);
		}
		$result->free();

        $needsKeeper=($approvedSeason || $checkAge) && !$hasKeeper;
		if ($addedFieldPlayers < MIN_NUMBER_OF_PLAYERS || $needsKeeper) {
			$team->noFormationSet = TRUE;
            foreach ($team->positionsAndPlayers as &$playersAtPosition) $playersAtPosition=[];
            unset($playersAtPosition);
            $team->playersOnBench=[];

			self::_createRandomFormation($websoccer, $db, $match, $team, $approvedSeason,$checkAge);
		}
	}

	/**
	 * Creates a new formation for specified team.
	 * Will simply take the first 11 players and place them in a 4-4-2 formation.
	 *
	 * @param WebSoccer $websoccer Application context.
	 * @param DbConnection $db DB connection.
	 * @param SimulationMatch $match match model.
	 * @param SimulationTeam $team team model.
	 */
	private static function _createRandomFormation(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match, SimulationTeam $team, int $approvedSeason,int $checkAge=0) {
		// better delete possible previous formation with too few players
		$db->queryDelete('youthmatch_player', 'match_id = %d AND team_id = %d', array($match->id, $team->id));

		// define the exact default formation
		$formationPositions = array('T', 'LV', 'IV', 'IV', 'RV', 'LM', 'ZM', 'ZM', 'RM', 'LS', 'RS');
		$positionMapping = SimulationHelper::getPositionsMapping();

		$teamLanguageCode = '';
		$interpreterActive = FALSE;
		$baseMismatchPenaltyPct = 0;
		$translatorMismatchPenaltyPct = 0;
		if (class_exists('LanguagesDataService')) {
			try {
				LanguagesDataService::ensureSchema($db);
			} catch (Exception $e) {
				// ignore
			}
			try {
				$teamLanguageCode = LanguagesDataService::getTeamLanguageCode($db, (int) $team->id);
			} catch (Exception $e) {
				$teamLanguageCode = '';
			}
			$baseMismatchPenaltyPct = (int) LanguagesDataService::getConfigOrDefaultInt('language_mismatch_penalty_pct', 5);
			$translatorMismatchPenaltyPct = (int) LanguagesDataService::getConfigOrDefaultInt('language_mismatch_penalty_with_translator_pct', 2);
		}
		if (class_exists('StaffsDataService')) {
			try {
				if ((int) StaffsDataService::getConfigOrDefaultInt('staff_enabled', 1) === 1) {
					$translator = StaffsDataService::getActiveStaffByPosition($db, (int) $team->id, StaffsDataService::POS_TRANSLATOR);
					$interpreterActive = !empty($translator);
				}
			} catch (Exception $e) {
				$interpreterActive = FALSE;
			}
		}

		// set players
		$players = YouthPlayersDataService::getYouthPlayersOfTeam($websoccer, $db, $team->id);
		$positionIndex = 0;
		$leave = TrainingPhysicalService::leave($db, true, TrainingPhysicalService::matchTime($db, true, (int) $match->id), array_column($players, 'id'));
        if ($approvedSeason || $checkAge) {
            $approved = $approvedSeason?YouthInternationalCompetition::playerIds($db,$approvedSeason,(int)$team->id):[];
            $players = array_values(array_filter($players,static fn($player)=>(!$approvedSeason || isset($approved[$player['id']]))
                && (!$checkAge || YouthPlayersDataService::eligibleYouthAge($player['geburtstag']??null,$checkAge)!==null)
                && !isset($leave[$player['id']])
                && !YouthPlayersDataService::isYouthPlayerSuspended($db,(int)$team->id,(int)$player['id'])
                && !YouthPlayersDataService::isYouthPlayerInjured($db,(int)$team->id,(int)$player['id'])));
            $goalkeepers = array_filter($players,static fn($player)=>YouthInternationalCompetition::position($player)==='Torwart');
            if (count($players)<MIN_NUMBER_OF_PLAYERS || !$goalkeepers) {
                if (!DatabaseMigrationService::isMigrationApplied($db,'202612130001')) {
                    throw new DomainException('Jugendspiel · Verein '.$team->id.' kann keine spielberechtigte Mannschaft aufstellen.');
                }
                return;
            }
            $keeper = array_key_first($goalkeepers);
            $first = $players[$keeper];
            unset($players[$keeper]);
            array_unshift($players,$first);
        }
		foreach ($players as $playerinfo) {
			if (isset($leave[$playerinfo['id']])) continue;
			$mainPosition = $formationPositions[$positionIndex];
			$position = $positionMapping[$mainPosition];

			$strength = (float) $playerinfo['strength'];
			$technique = $strength;
			if (class_exists('LanguagesDataService') && strlen((string) $teamLanguageCode)) {
				$playerLangRow = array(
					'language_mother' => isset($playerinfo['language_mother']) ? (string) $playerinfo['language_mother'] : '',
					'language_foreign1' => isset($playerinfo['language_foreign1']) ? (string) $playerinfo['language_foreign1'] : '',
					'language_foreign1_level' => isset($playerinfo['language_foreign1_level']) ? (int) $playerinfo['language_foreign1_level'] : 0,
					'language_foreign2' => isset($playerinfo['language_foreign2']) ? (string) $playerinfo['language_foreign2'] : '',
					'language_foreign2_level' => isset($playerinfo['language_foreign2_level']) ? (int) $playerinfo['language_foreign2_level'] : 0,
					'language_foreign3' => isset($playerinfo['language_foreign3']) ? (string) $playerinfo['language_foreign3'] : '',
					'language_foreign3_level' => isset($playerinfo['language_foreign3_level']) ? (int) $playerinfo['language_foreign3_level'] : 0,
					'language_foreign4' => isset($playerinfo['language_foreign4']) ? (string) $playerinfo['language_foreign4'] : '',
					'language_foreign4_level' => isset($playerinfo['language_foreign4_level']) ? (int) $playerinfo['language_foreign4_level'] : 0,
					'language_foreign5' => isset($playerinfo['language_foreign5']) ? (string) $playerinfo['language_foreign5'] : '',
					'language_foreign5_level' => isset($playerinfo['language_foreign5_level']) ? (int) $playerinfo['language_foreign5_level'] : 0,
				);

				$allForeignEmpty = !strlen((string) $playerLangRow['language_foreign1'])
					&& !strlen((string) $playerLangRow['language_foreign2'])
					&& !strlen((string) $playerLangRow['language_foreign3'])
					&& !strlen((string) $playerLangRow['language_foreign4'])
					&& !strlen((string) $playerLangRow['language_foreign5']);
				if (!strlen((string) $playerLangRow['language_mother']) || $allForeignEmpty) {
					$motherLang = LanguagesDataService::normalizeNationToLanguageCode($playerinfo['nation'] ?? '');
					$init = LanguagesDataService::computeInitialLanguagesForPlayerFromInputs(
						(int) $playerinfo['id'],
						$motherLang,
						$teamLanguageCode,
						(int) ($playerinfo['age'] ?? 0),
						(int) ($playerinfo['strength'] ?? $strength),
						TRUE
					);
					$playerLangRow['language_mother'] = $init['mother'];
					$playerLangRow['language_foreign1'] = $init['foreign1'];
					$playerLangRow['language_foreign1_level'] = (int) $init['foreign1_level'];
					$playerLangRow['language_foreign2'] = $init['foreign2'];
					$playerLangRow['language_foreign2_level'] = (int) $init['foreign2_level'];
					$playerLangRow['language_foreign3'] = $init['foreign3'];
					$playerLangRow['language_foreign3_level'] = (int) $init['foreign3_level'];
					$playerLangRow['language_foreign4'] = $init['foreign4'];
					$playerLangRow['language_foreign4_level'] = (int) $init['foreign4_level'];
					$playerLangRow['language_foreign5'] = $init['foreign5'];
					$playerLangRow['language_foreign5_level'] = (int) $init['foreign5_level'];
				}

				$level = LanguagesDataService::getLanguageLevelForTeamLanguage($playerLangRow, $teamLanguageCode);
				$penaltyPct = 0;
				if ($level < 3) {
					if ($interpreterActive) {
						$penaltyPct = max(0, $translatorMismatchPenaltyPct);
					} else {
						if ($level === 0) {
							$penaltyPct = max(0, $baseMismatchPenaltyPct);
						} elseif ($level === 1) {
							$penaltyPct = (int) round($baseMismatchPenaltyPct * 0.6);
						} else { // level 2
							$penaltyPct = (int) round($baseMismatchPenaltyPct * 0.2);
						}
					}
				}

				if ($penaltyPct > 0) {
					$multiplier = 1.0 - ($penaltyPct / 100.0);
					$strength = $strength * $multiplier;
					$technique = (int) round($technique * $multiplier);
				}
			}

			$simAge = max(16, min(40, (int) (isset($playerinfo['age']) ? $playerinfo['age'] : DEFAULT_PLAYER_AGE)));
			$player = new SimulationPlayer($playerinfo['id'], $team, $position, $mainPosition,
					(string) ($playerinfo['position_second'] ?? ''), (string) ($playerinfo['position_third'] ?? ''), 3.0,
					$simAge, $strength, $technique,
					(int)($playerinfo['w_kondition'] ?? YOUTH_STRENGTH_STAMINA),
					(int)($playerinfo['w_frische'] ?? YOUTH_STRENGTH_FRESHNESS), YOUTH_STRENGTH_SATISFACTION);
			$player->heightCm = isset($playerinfo['groesse']) ? (int) $playerinfo['groesse'] : 0;
			$player->name = $playerinfo['firstname'] . ' ' . $playerinfo['lastname'];

			// strength adaption required?
			$isMainPosition = SimulationHelper::arePositionsEquivalent($mainPosition, $playerinfo['position_main'] ?? '');
			$isSecondaryPosition = SimulationHelper::arePositionsEquivalent($mainPosition, $playerinfo['position_second'] ?? '')
				|| SimulationHelper::arePositionsEquivalent($mainPosition, $playerinfo['position_third'] ?? '');
			$player->strength = PlayerRatingService::matchStrength($playerinfo,$playerinfo['strength'],$mainPosition,$playerinfo['position_main']??'ZM',
                    $playerinfo['position_second']??'',$playerinfo['position_third']??'');

			self::_hydrateYouthSimulationSkills($player, $playerinfo, (int) $player->strength);

			try {
				// create record
				$columns = array(
						'match_id' => $match->id,
						'team_id' => $team->id,
						'player_id' => $player->id,
						'playernumber' => $positionIndex + 1,
						'position' => $player->position,
						'position_main' => $player->mainPosition,
						'name' => $player->name
						);
				$db->queryInsert($columns, 'youthmatch_player');

				$team->positionsAndPlayers[$player->position][] = $player;
			} catch (Exception $e) {
				// could not be stored. Can happen when the youth player moved from the opponent to this team.
				// then we get a PK violation. We just don't add this player then.
			}

			$positionIndex++;

			if ($positionIndex == 11) {
				break;
			}
		}
	}

	/**
	 * Reads the planned substitutions and adds them to the model
	 *
	 * @param WebSoccer $websoccer
	 * @param DbConnection $db
	 * @param SimulationMatch $match
	 * @param SimulationTeam $team
	 * @param array $matchinfo
	 * @param string $teamPrefix home|guest
	 */
	private static function _addSubstitutions(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match, SimulationTeam $team, $matchinfo, $teamPrefix) {
		for ($subNo = 1; $subNo <= 5; $subNo++) {
			if ($matchinfo[$teamPrefix . '_s' . $subNo . '_out']) {
				$out = $matchinfo[$teamPrefix . '_s' . $subNo . '_out'];
				$in = $matchinfo[$teamPrefix . '_s' . $subNo . '_in'];
				$minute = $matchinfo[$teamPrefix . '_s' . $subNo . '_minute'];
				$condition = $matchinfo[$teamPrefix . '_s' . $subNo . '_condition'];
				$position = $matchinfo[$teamPrefix . '_s' . $subNo . '_position'];

				if (isset($team->playersOnBench[$in])) {
					$playerIn = $team->playersOnBench[$in];

					$playerOut = self::findPlayerOnField($team, $out);

					if ($playerIn && $playerOut) {
						$sub = new SimulationSubstitution($minute, $playerIn, $playerOut, $condition, $position);
						$team->substitutions[] = $sub;
					}
				}

			}

		}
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

	/**
	 * SELECT-Aliase P.ga_* => ga_* für attachGlobalAttributes.
	 *
	 * @param DbConnection $db
	 * @param array $columns
	 */
	private static function _appendYouthGlobalAttributeSelectColumns(DbConnection $db, array &$columns) {
		if (!class_exists('PlayerGlobalAttributeService')) {
			return;
		}
		PlayerGlobalAttributeService::ensureYouthplayerSchema($db);
		foreach (PlayerGlobalAttributeService::getAllAttributeKeys() as $gak) {
			$dbc = PlayerGlobalAttributeService::getDbColumnForKey($gak);
			$columns['P.' . $dbc] = $dbc;
		}
	}

	/**
	 * Positionsattribute + Spielerstile + globale Attribute wie Profis (Simulation).
	 *
	 * @param SimulationPlayer $player
	 * @param array $playerinfo DB-Zeile mit pa_*, ps_*, ga_*
	 * @param int $strengthFallback
	 */
	private static function _hydrateYouthSimulationSkills(SimulationPlayer $player, array $playerinfo, $strengthFallback) {
		$attach = array('position_main' => $player->mainPosition);
        $player->standardCorner = (int)($playerinfo['standard_corner']??50);
        $player->standardFreekick = (int)($playerinfo['standard_freekick']??50);
        $player->standardPenalty = (int)($playerinfo['standard_penalty']??50);
        if (class_exists('PlayerConfidenceService')) PlayerConfidenceService::attachToSimulationPlayer($player,50,'');
		$sf = max(1, min(99, (int) $strengthFallback));
		for ($i = 1; $i <= 8; $i++) {
			$k = 'pa_' . $i;
			$attach['paSlot' . $i] = isset($playerinfo[$k]) && $playerinfo[$k] !== null && $playerinfo[$k] !== ''
				? (int) $playerinfo[$k] : $sf;
		}
		for ($i = 1; $i <= 3; $i++) {
			$attach['playstyleSlot' . $i] = isset($playerinfo['ps_' . $i]) ? $playerinfo['ps_' . $i] : '';
		}
		MatchSimulationExecutor::attachPaSlots($player, $attach);
		MatchSimulationExecutor::attachPlaystyles($player, $attach);
		if (class_exists('PlayerGlobalAttributeService')) {
			MatchSimulationExecutor::attachGlobalAttributes($player, $playerinfo);
		}
	}
}
