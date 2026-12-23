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
 * Updates data base after a youth match has completed.
 *
 * @author Ingo Hofmann
 */
class YouthMatchDataUpdateSimulatorObserver implements ISimulatorObserver {
	private $_websoccer;
	private $_db;

	/** @var bool|null TRUE = Jugendliga, FALSE = Freundschaftsspiel */
	private $_youthMatchIsLeague = null;

	private static function medicalContextFromSimulationPlayer(SimulationPlayer $player) {
		return array(
			'mechanism' => (string) ($player->injuryMechanism ?? ''),
			'body_zone' => (string) ($player->injuryBodyZone ?? ''),
			'contact_type' => (string) ($player->injuryContactType ?? ''),
			'impact_severity' => (int) ($player->injuryImpactSeverity ?? 0),
			'treatment_cause' => (string) ($player->injuryTreatmentCause ?? ''),
		);
	}

	/**
	 *
	 * @param WebSoccer $websoccer application context
	 * @param DbConnection $db DB connection
	 */
	function __construct(WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	/**
	 * @see ISimulatorObserver::onBeforeMatchStarts()
	 */
	public function onBeforeMatchStarts(SimulationMatch $match) {
		// nothing to do here, just be compliant with API...
	}

	/**
	 * @see ISimulatorObserver::onSubstitution()
	 * Auswechslungen: YouthMatchReportSimulatorObserver → youth_matchreport (wie Profi-Liveticker).
	 */
	public function onSubstitution(SimulationMatch $match, SimulationSubstitution $substitution) {
	}

	/**
	 * @see ISimulatorObserver::onMatchCompleted()
	 */
	public function onMatchCompleted(SimulationMatch $match) {

		$this->_youthMatchIsLeague = $this->_resolveYouthLeagueMatch((int) $match->id);
		StadiumEconomyService::recordYouth($this->_websoccer,$this->_db,(int)$match->id);

		if (class_exists('YouthMatchesDataService')) {
			YouthMatchesDataService::ensureYouthMatchPlayerExtendedStatsSchema($this->_db);
		}
		if (class_exists('YouthDevelopmentService')) {
			YouthDevelopmentService::ensureSchema($this->_db);
		}

		$this->_updateTeam($match, $match->homeTeam, $this->_youthMatchIsLeague);
		$this->_updateTeam($match, $match->guestTeam, $this->_youthMatchIsLeague);

		if (class_exists('MatchAwardsService')) {
			MatchAwardsService::assignMotmForYouthMatch($this->_db, (int) $match->id);
		}

		// save result and set as simulated
		$columns = array(
				'home_noformation' => ($match->homeTeam->noFormationSet) ? '1' : '0',
				'home_goals' => $match->homeTeam->getGoals(),
				'guest_noformation' => ($match->guestTeam->noFormationSet) ? '1' : '0',
				'guest_goals' => $match->guestTeam->getGoals(),
				'simulated' => '1'
				);
        if (class_exists('YouthInternationalCompetition') && YouthInternationalCompetition::installed($this->_db)) {
            $row = FmtvService::rows($this->_db,'SELECT international_phase FROM youthmatch WHERE id=?',[(int)$match->id])[0]??[];
            if (isset($row['international_phase'])) {
                $home = $match->decisionType==='penalties' ? $match->shootoutHomeGoals : $match->homeTeam->getGoals();
                $away = $match->decisionType==='penalties' ? $match->shootoutGuestGoals : $match->guestTeam->getGoals();
                if ($home===$away && $row['international_phase']>0) throw new DomainException('Youth-League-K.-o.-Spiel ohne Entscheidung.');
                $columns['international_decision']=$match->decisionType;
                $columns['international_last_error']=null;
                $columns['international_winner']=$home===$away ? 0 : (int)($home>$away?$match->homeTeam->id:$match->guestTeam->id);
                $columns['international_home_penalties']=$match->shootoutHomeGoals;
                $columns['international_away_penalties']=$match->shootoutGuestGoals;
            }
        }
		$this->_db->queryUpdate($columns,'youthmatch', 'id = %d', $match->id);

		if (class_exists('YouthLeagueDataService')) {
			YouthLeagueDataService::applyStandingsAfterCompletedYouthMatch($this->_db, $match->id);
		}

		$this->_youthMatchIsLeague = null;
	}

	/**
	 * @return bool TRUE wenn Ligaspiel (youth_league_match = 1).
	 */
	private function _resolveYouthLeagueMatch($matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return false;
		}
        if (class_exists('YouthInternationalCompetition') && YouthInternationalCompetition::installed($this->_db)
            && FmtvService::rows($this->_db,'SELECT id FROM youthmatch WHERE id=? AND international_phase IS NOT NULL',[$matchId])) return true;
		$r = $this->_db->querySelect('youth_league_match', 'youthmatch', 'id = %d', $matchId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return $row && (int) ($row['youth_league_match'] ?? 0) === 1;
	}

	/**
	 * pay salary ans triger player updates.
	 *
	 * @param SimulationMatch $match
	 * @param SimulationTeam $team
	 */
	private function _updateTeam(SimulationMatch $match, SimulationTeam $team, $isLeagueYouthMatch) {
		// debit players salary (skipped when annual settlement at season end is active)
		if (!class_exists('SeasonEndSalaryPaymentsService') || !SeasonEndSalaryPaymentsService::isSeasonEndSalaryMode()) {
			$salary = YouthPlayersDataService::computeSalarySumOfYouthPlayersOfTeam($this->_websoccer, $this->_db, $team->id);
			if ($salary) {
				BankAccountDataService::debitAmount($this->_websoccer, $this->_db, $team->id,
					$salary, 'youthteam_salarypayment_subject', 'match_salarypayment_sender');
			}
		}

		$processed = array();
		$playedIds = array();
		if (is_array($team->positionsAndPlayers)) {
			foreach ($team->positionsAndPlayers as $position => $players) {
				foreach ($players as $player) {
					if (isset($processed[$player->id])) {
						continue;
					}
					$processed[$player->id] = true;
					$playedIds[] = $player->id;
					$this->_updatePlayer($match, $player, TRUE, $isLeagueYouthMatch);
				}
			}
		}
		if (is_array($team->removedPlayers)) {
			foreach ($team->removedPlayers as $player) {
				if (isset($processed[$player->id])) {
					continue;
				}
				$processed[$player->id] = true;
				$playedIds[] = $player->id;
				$this->_updatePlayer($match, $player, FALSE, $isLeagueYouthMatch);
			}
		}
		if ($isLeagueYouthMatch && class_exists('YouthPlayersDataService')) {
			YouthPlayersDataService::decrementYouthSuspensionForAbsentPlayers($this->_db, (int) $team->id, $playedIds);
		}
	}

	/**
	 * Update overall player statistics and match records of player.
	 *
	 * @param SimulationMatch $match
	 * @param SimulationPlayer $player
	 * @param $isOnPitch TRUE if player is on pitch in the end, FALSE if got removed (substitution or red card or injury).
	 */
	private function _updatePlayer(SimulationMatch $match, SimulationPlayer $player, $isOnPitch, $isLeagueYouthMatch) {

		$performanceScore = class_exists('PlayerPerformanceScoreService')
			? PlayerPerformanceScoreService::computeForSimulationPlayer($player, $match)
			: (int) max(0, min(100, round((6.0 - (float) $player->getMark()) / 5.0 * 100.0)));

		// update match statistics
		$columns = array(
				'name' => $player->name,
				'position_main' => $player->mainPosition,
				'grade' => $player->getMark(),
				'minutes_played' => $player->getMinutesPlayed(),
				'card_yellow' => $player->yellowCards,
				'card_red' => $player->redCard,
				'goals' => $player->getGoals(),
				'strength' => $player->strength,
				'ballcontacts' => max(0, min(65535, (int) $player->getBallContacts())),
				'wontackles' => $player->getWonTackles(),
				'losttackles' => max(0, (int) $player->getLostTackles()),
				'shoots' => $player->getShoots(),
				'passes_successed' => $player->getPassesSuccessed(),
				'passes_failed' => $player->getPassesFailed(),
				'assists' => $player->getAssists(),
				'interceptions' => max(0, (int) $player->getInterceptions()),
				'fouls_committed' => max(0, (int) $player->getFoulsCommitted()),
				'fouls_suffered' => max(0, (int) $player->getFoulsSuffered()),
				'saves' => max(0, (int) $player->getSaves()),
				'performance_score' => $performanceScore,
				'state' => ($isOnPitch) ? '1' : 'Ausgewechselt'
				);
		$this->_db->queryUpdate($columns,'youthmatch_player',
				'match_id = %d AND player_id = %d', array($match->id, $player->id));

		$result = $this->_db->querySelect('*','youthplayer', 'id = %d', $player->id);
		$playerinfo = $result->fetch_array();
		$result->free();
		if (!$playerinfo) return;

        $strengthChange=0;
        if ($player->getMinutesPlayed()>0 && (int)getConfig('youth_dev_enabled',1)===1) {
            $developmentResult=PlayerDevelopmentPipelineService::processYouthMatch(
                $this->_websoccer,$this->_db,(int)$match->id,(int)$player->id,$performanceScore,
                (int)$player->getMinutesPlayed(),(float)$player->getMark(),(int)$player->age,(string)$player->mainPosition,
                PlayerPerformanceScoreService::developmentSkills($player)
            );
            $strengthChange=(float)($developmentResult['strength_delta']??0);
        }

        if (getConfig('sim_played_min_minutes') <= $player->getMinutesPlayed()) {
			$event = new YouthPlayerPlayedEvent($this->_websoccer, $this->_db, I18n::getInstance(getConfig('supported_languages')), $player, $strengthChange);
			PluginMediator::dispatchEvent($event);

			$yellowRedCards = 0;
			if ($player->yellowCards == 2) {
				$yellowCards = 1;
				$yellowRedCards = 1;
			} else {
				$yellowCards = $player->yellowCards;
			}

            $columns = array(
				'st_goals' => $playerinfo['st_goals'] + $player->getGoals(),
				'st_matches' => $playerinfo['st_matches'] + 1,
				'st_assists' => $playerinfo['st_assists'] + $player->getAssists(),
			);
			if ($isLeagueYouthMatch) {
				$columns['verletzt'] = (int) $player->injured;
				$columns['st_cards_yellow'] = $playerinfo['st_cards_yellow'] + $yellowCards;
				$columns['st_cards_yellow_red'] = $playerinfo['st_cards_yellow_red'] + $yellowRedCards;
				$columns['st_cards_red'] = $playerinfo['st_cards_red'] + $player->redCard;
			}

			if ($isLeagueYouthMatch && class_exists('InjuriesDataService') && (int) $player->injured > 0 && (int) ($playerinfo['verletzt'] ?? 0) <= 0) {
				try {
					InjuriesDataService::assignInjuryToYouthPlayer(
						$this->_websoccer,
						$this->_db,
						(int) $player->id,
						(int) ($playerinfo['team_id'] ?? 0),
						'match',
						(int) $player->injured,
						self::medicalContextFromSimulationPlayer($player)
					);
					unset($columns['verletzt']);
				} catch (Exception $e) {}
			}
			$this->_db->queryUpdate($columns,'youthplayer', 'id = %d', $player->id);

        }

		if ($isLeagueYouthMatch) {
			$this->_persistYouthMatchSuspension($player);
		}
	}

	/**
	 * Sperren aus Simulation (Rot/Gelb-Rot) in youthplayer.gesperrt persistieren (wie Profis).
	 *
	 * @param SimulationPlayer $player
	 */
	private function _persistYouthMatchSuspension(SimulationPlayer $player) {
		if (!class_exists('YouthPlayersDataService') || !YouthPlayersDataService::hasGesperrtColumn($this->_db)) {
			return;
		}
		$gesperrt = (int) $player->blocked;
		if ($player->yellowCards == 2) {
			$gesperrt = max($gesperrt, 1);
		}
		$this->_db->queryUpdate(array('gesperrt' => $gesperrt), 'youthplayer', 'id = %d', $player->id);
	}

	/**
	 * Computes strength change after match, depending on player's grade/mark.
	 *
	 * @param SimulationPlayer $player
	 * @return int number of strength points which the player gained.
	 */


}
