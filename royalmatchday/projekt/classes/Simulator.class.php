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
 * Simulates whole matches or only parts of it (e.g minutes 10 to 15).
 * The actual simulation logic is implemented by a simulation strategy (see ISimulationStrategy).
 * The simulator only triggers the actions within a match.
 *
 * @author Ingo Hofmann
 */
class Simulator {

	private $_db;
	private $_websoccer;
	private $_simStrategy;
	private $_observers;

	/**
	 * @return ISimulationStrategy used simulation strategy implementation.
	 */
	public function getSimulationStrategy() {
		return $this->_simStrategy;
	}

	/**
	 * Initilialize new simulator.
	 *
	 * @param DbConnection $db database connection.
	 * @param WebSoccer $websoccer Application context.
	 * @throws Exception if simulation strategy class could not be found.
	 */
    public function __construct(?DbConnection $db, WebSoccer $websoccer, bool $youth=false, $strategyOverride=null) {

    	$strategyClass = ($strategyOverride !== null && $strategyOverride !== '')
    		? (string) $strategyOverride
    		: getConfig('sim_strategy', 'DefaultSimulationStrategy');
    	// Fehlt die Einstellung oder steht dort ein leerer Wert, arbeitet die
    	// Standard-Engine. Eine Partie darf nicht daran scheitern, dass eine
    	// Einstellung in der Konfiguration fehlt.
    	if ($strategyClass === null || trim((string) $strategyClass) === '') {
    		$strategyClass = 'DefaultSimulationStrategy';
    	}
    	if (!class_exists($strategyClass)) {
    		throw new Exception('simulation strategy class not found: ' . $strategyClass);
    	}
    	$this->_websoccer = $websoccer;
    	$this->_db = $db;
    	$this->_simStrategy = new $strategyClass($websoccer);
        if($db && !$youth && method_exists($this->_simStrategy,'bindDatabase'))$this->_simStrategy->bindDatabase($db);
    	$this->_simStrategy->attachObserver(new DefaultSimulationObserver());
    	$this->_observers = array();
    }

    /**
     * Attaches new event observer.
     *
     * @param ISimulatorObserver $observer event observer.
     */
    public function attachObserver(ISimulatorObserver $observer) {
    	$this->_observers[] = $observer;
    }

    /**
     * Simulates the specified match by the number of specified minutes.
     *
     * @param SimulationMatch $match match to simulate.
     * @param int $minutes number of minutes to simuate.
     */
    public function simulateMatch(SimulationMatch $match, $minutes) {
        // Die Taktikzentrale (Rollen, Anweisungen, Matchpläne) wirkt in beiden
        // Engines: die räumliche Engine liest sie direkt, die Standard-Engine über
        // TacticsV2Service::tendency(). Deshalb bindet ein aktiviertes Dokument
        // die Partie nicht mehr an eine bestimmte Strategie.
        if($match->spatialState && !($this->_simStrategy instanceof DiscreteSpatialMatchStrategy))throw new RuntimeException('Saved spatial match must continue with its original strategy');
        if($match->runtimeNeedsReload)throw new RuntimeException('Reload match state after a rolled-back chunk before retrying');
        if($match->isCompleted && $match->spatialState)return;
        $previousRuntimeRevision=$match->runtimeRevision;
        $youth=defined('YOUTH_MATCH_TYPE') && $match->type===YOUTH_MATCH_TYPE;
        $transaction=$this->_simStrategy instanceof DiscreteSpatialMatchStrategy && $this->_db && $this->_db->connection instanceof mysqli;
        if($transaction && !$youth && !SpatialMatchRuntimeStore::available($this->_db))throw new RuntimeException('Spatial checkpoint migration required before simulation');
        if($transaction && !$youth && !StandardMatchEventLedgerService::attach($this->_db,$match))throw new RuntimeException('Spatial simulation requires the persistent event ledger');
        $match->ticketSettlementInTransaction = $transaction;
        try {
            $work=function()use($match,$minutes,$transaction,$youth){
                $result=SimulationHelper::withMatchRandom($match, function()use($match,$minutes){
                    $result=$this->simulateMatchBody($match,$minutes);
                    // The spatial runtime stores the complete RNG/state atomically in its own table.
                    if(!($this->_simStrategy instanceof DiscreteSpatialMatchStrategy))MatchRandomCheckpoint::record($match);
                    return $result;
                });
                if ($transaction) {
                    if ($youth && !$match->isCompleted) throw new RuntimeException('Jugendbegegnung wurde nicht vollständig berechnet.');
                    if (!$youth) SpatialMatchRuntimeStore::save($this->_db,$match);
                }
                return $result;
            };
            // Register the shared transaction so player development joins it and runtime DDL is suppressed.
            return $transaction?TrainingCenterService::atomic($this->_db,$work):$work();
        } catch(Throwable $e) {
            if($transaction){$match->runtimeRevision=$previousRuntimeRevision;$match->runtimeNeedsReload=true;}
            throw $e;
        } finally {
            $match->ticketSettlementInTransaction = false;
        }
	}
	private function simulateMatchBody(SimulationMatch $match, $minutes) {
        if($this->_simStrategy instanceof DiscreteSpatialMatchStrategy && $this->_simStrategy->enforceMinimumPlayers($match))return;
    	if ($match->minute == null) {
    		$match->minute = 0;
    	}
		// Provisional regular-time boundary is replaced by the interruption-based value at 90.
		if ((int) $match->regularTimeEndMinute < 90) {
			$match->regularTimeEndMinute = 95;
		}
		$isKnockoutMatch = $this->requiresDecider($match);
		if ($isKnockoutMatch && (int) $match->extraTimeEndMinute < 120) {
			$match->extraTimeEndMinute = 125;
		} elseif (!$isKnockoutMatch) {
			$match->extraTimeEndMinute = 0;
			$match->extraTimeStarted = FALSE;
		}

    	// start the match
    	if ($match->minute == 0) {
	    	foreach ($this->_observers as $observer) {
	    		$observer->onBeforeMatchStarts($match);
	    	}
    	}

    	// match might be completed already before simulation, e.g. when there is no formation provided
    	if ($match->isCompleted) {
    		$this->completeMatch($match);
    		return;
    	}

    	// complete match if team has no players
    	if (!$this->_hasPlayers($match->homeTeam) || !$this->_hasPlayers($match->guestTeam)) {
    		$this->completeMatch($match);
    		return;
		}

		$this->normalizeEndBoundaries($match);
		if ($this->shouldCompleteStaleRegularMatch($match, TRUE)) {
			if ($match->decisionType === '') {
				$match->decisionType = 'regular';
			}
			$this->completeMatch($match);
			return;
		}

    	for ($simMinute = 1; $simMinute <= $minutes; $simMinute++) {
	    	$match->minute = $match->minute + 1;
			$this->normalizeEndBoundaries($match);
			if ($this->shouldCompleteStaleRegularMatch($match, FALSE)) {
				if ($match->decisionType === '') {
					$match->decisionType = 'regular';
				}
				$this->completeMatch($match);
				break;
			}
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::minuteStart($match);
			}
			if (class_exists('MatchSimulationDynamicsService')) {
				MatchSimulationDynamicsService::initializeMatchContext($this->_websoccer, $match);
				MatchSimulationDynamicsService::updatePhase($match);
			}
			if ((int) $match->minute === 45 && (int) $match->firstHalfStoppageMinutes < 1) {
				$match->firstHalfStoppageMinutes = $this->announceStoppageTime(
					$match, 'first_half', 1, 5, 1, 45
				);
				$this->shiftSecondHalfSubstitutions($match, (int) $match->firstHalfStoppageMinutes);
			}
			$firstHalfEnd = 45 + (int) $match->firstHalfStoppageMinutes;
            TacticsV2Service::beginMinute($match);
            foreach (array($match->homeTeam,$match->guestTeam) as $tacticsTeam) {
                foreach ((TacticsV2Service::document($tacticsTeam)['slots'] ?? array()) as $slot=>$assignment) {
                    foreach ($tacticsTeam->positionsAndPlayers as $line) foreach ($line as $player) {
                        if ((int)$player->id === (int)$assignment['player_id']) $player->tacticsV2Slot = $slot;
                    }
                }
            }
			$regularBaseEnd = 90 + (int) $match->firstHalfStoppageMinutes;
			if ((int) $match->minute === $regularBaseEnd) {
				$added = $this->announceStoppageTime(
				$match, 'second_half', 1, 8, $firstHalfEnd + 1, $regularBaseEnd
				);
				$match->regularTimeEndMinute = min(
					$regularBaseEnd + $added,
					$this->regularTimeHardEndMinute($match)
				);
			}

			if ($match->minute == 1) {
				$this->_simStrategy->kickoff($match);
				$this->periodBoundary($match,'coin_toss');
				$this->periodBoundary($match,'kickoff');
			} else {
				if((int)$match->minute===$firstHalfEnd+1) {
					TickerV21PrematchDecision::secondHalf($match);
				}
				$homeRemovedBefore = count((array) $match->homeTeam->removedPlayers);
				$guestRemovedBefore = count((array) $match->guestTeam->removedPlayers);
				$match->substitutionInterval=(int)$match->minute===$firstHalfEnd+1
                    || ($match->extraTimeStarted && in_array((int)$match->minute,array(
                        (int)$match->regularTimeEndMinute+1,
                        (int)$match->regularTimeEndMinute+16+(int)$match->extraFirstHalfStoppageMinutes),true));
				SimulationHelper::checkAndExecuteSubstitutions($match, $match->homeTeam, $this->_observers);
				SimulationHelper::checkAndExecuteSubstitutions($match, $match->guestTeam, $this->_observers);
				$match->substitutionInterval=false;
				if((int)$match->minute===$firstHalfEnd+1)
					$this->periodBoundary($match,'second_half');
				$isFirstHalfAddedTime = (int) $match->minute > 45 && (int) $match->minute <= $firstHalfEnd;
				if (!$isFirstHalfAddedTime && method_exists($this->_simStrategy, 'applyAiMatchCoachMinute')) {
					$this->_simStrategy->applyAiMatchCoachMinute($match, $match->homeTeam, $match->guestTeam);
					$this->_simStrategy->applyAiMatchCoachMinute($match, $match->guestTeam, $match->homeTeam);
				}
				if (class_exists('MatchSimulationTraceService', false)) {
					MatchSimulationTraceService::substitutionCheck($match, $match->homeTeam, $homeRemovedBefore);
					MatchSimulationTraceService::substitutionCheck($match, $match->guestTeam, $guestRemovedBefore);
				}
			}

    		// Pro Minute: 1–2 Ballaktionen (Häufigkeit der Ecken vor allem in DefaultSimulationStrategy::simulateAmbientMinute / awardCornerKickIfRolled).
			$actionsThisMinute = 1;
			if (SimulationHelper::getMagicNumber(1, 100) <= 52) {
				$actionsThisMinute = 2;
			}
            if(method_exists($this->_simStrategy,'actionsPerMinute'))$actionsThisMinute=$this->_simStrategy->actionsPerMinute($match);
			for ($act = 0; $act < $actionsThisMinute; $act++) {
				$match->tickerPreShotDuel = FALSE;
				$match->tickerPreShotDuelWon = FALSE;
				$match->tickerPreShotDuelOpponent = '';
				$match->tickerZoneSwitch = FALSE;
				$match->tickerBlockedShotCounter = FALSE;
				$match->tickerShotOnTarget = FALSE;
				$actionName = $this->_simStrategy->nextAction($match);
				$traceBefore = class_exists('MatchSimulationTraceService', false)
					? MatchSimulationTraceService::beforeAction($match, $actionName, $act + 1)
					: array();
				$this->_simStrategy->$actionName($match);
                // An abandonment is not a normally completed sporting result:
                // no winner, cup advancement, awards or full-time callbacks.
                if(!empty($match->spatialState['abandonment']))return;
				if (class_exists('MatchSimulationTraceService', false)) {
					MatchSimulationTraceService::afterAction($match, $actionName, $traceBefore);
				}

				// Nach jeder Aktion: Ballkontakt für den Spieler mit Ball
				$pWithBall = $match->getPlayerWithBall();
				if ($pWithBall !== null) {
					$pWithBall->setBallContacts($pWithBall->getBallContacts() + 1);
					if ($pWithBall->position == PLAYER_POSITION_MIDFIELD && SimulationHelper::getMagicNumber(1, 100) <= 40) {
						$pWithBall->setBallContacts($pWithBall->getBallContacts() + 1);
					}
				}
			}
    		$this->applyDefensiveStructureBallContacts($match);
            if($this->_simStrategy instanceof DiscreteSpatialMatchStrategy)SpatialMatchRatings::updateLiveMarks($match);

			if (method_exists($this->_simStrategy, 'simulateAmbientMinute')) {
				$this->_simStrategy->simulateAmbientMinute($match);
			}
			$this->maybeExtendStoppageTime($match);

			if ($this->_db) TickerV2MatchPhaseTracker::tick($this->_db,$match);
    		// increase minutes played
    		$this->_increaseMinutesPlayed($match->homeTeam);
    		$this->_increaseMinutesPlayed($match->guestTeam);

			if (class_exists('MatchWeatherService')) {
                if ($this->_db) {
                    MatchWeatherService::onSimulatedMinute($this->_db, $this->_websoccer, $match);
                    MatchWeatherService::maybeTickerAmbient($this->_db, $match);
                }
				if (class_exists('MatchWeatherImpact')) {
					MatchWeatherImpact::applyMinuteFatigue($match);
				}
			}
			if((int)$match->minute===$firstHalfEnd) $this->periodBoundary($match,'half_time');
            if ($this->_simStrategy instanceof DiscreteSpatialMatchStrategy && !empty($match->livePresentationEnabled)
                    && $this->_db && $this->_db->connection instanceof mysqli && ($match->minute % 3 === 0 || (int) $match->minute === $firstHalfEnd)) {
                require_once __DIR__ . '/services/LivePlayerSnapshotService.class.php';
                LivePlayerSnapshotService::save($this->_db, $match);
            }

			if ((int) $match->minute === $firstHalfEnd && !empty($match->livePresentationEnabled)) {
				$match->livePauseUntil = time() + 50;
				break;
			}

			// match ended?
    		// two possibilities:
    		// a. Normal matches end after regular time
    		// b. if penalty shooting is enabled, play extension if there is no result after 90 minutes
			if ($this->shouldWhistleAfterLateDecider($match)) {
				$match->endedByLateDeciderWhistle = TRUE;
				// This completion branch bypasses the normal end-of-period assignment.
				// Preserve the calculated result, but publish its actual decision period.
				if ($match->decisionType === '') $match->decisionType = $match->extraTimeStarted ? 'extra_time' : 'regular';
				$this->completeMatch($match);
				break;
			}
    		$lastMinute = (int) $match->regularTimeEndMinute;
			if ($this->requiresDecider($match)) {
				if ((int) $match->minute === (int) $match->regularTimeEndMinute) {
					$match->homeGoalsAfter90 = (int) $match->homeTeam->getGoals();
					$match->guestGoalsAfter90 = (int) $match->guestTeam->getGoals();
					$extensionRequired = ($match->type === 'Pokalspiel')
						? SimulationCupMatchHelper::checkIfExtensionIsRequired($this->_websoccer, $this->_db, $match)
						: ($match->homeGoalsAfter90 === $match->guestGoalsAfter90);
					if (!$extensionRequired) {
						$match->decisionType = ($match->homeGoalsAfter90 === $match->guestGoalsAfter90) ? 'draw' : 'regular';
						$this->completeMatch($match);
						break;
					}
					$match->extraTimeStarted = TRUE;
					$match->extraTimeEndMinute = (int) $match->regularTimeEndMinute + 40;
					$this->periodBoundary($match,'extra_time');
				}
				$extraElapsed = (int) $match->minute - (int) $match->regularTimeEndMinute;
				if ($extraElapsed === 15 && (int) $match->extraFirstHalfStoppageMinutes < 1) {
					$match->extraFirstHalfStoppageMinutes = $this->announceStoppageTime(
						$match, 'extra_first', 1, 3,
						(int) $match->regularTimeEndMinute + 1, (int) $match->minute
					);
				}
				$extraBaseEnd = 30 + (int) $match->extraFirstHalfStoppageMinutes;
				if($extraElapsed===15+(int)$match->extraFirstHalfStoppageMinutes)
					$this->periodBoundary($match,'extra_time_half');
				if ($extraElapsed === $extraBaseEnd) {
					$added = $this->announceStoppageTime($match, 'extra_second', 1, 4,
						(int) $match->regularTimeEndMinute + 16 + (int) $match->extraFirstHalfStoppageMinutes,
						(int) $match->minute);
					$match->extraTimeEndMinute = (int) $match->minute + $added;
				}

				if ((int) $match->minute === (int) $match->extraTimeEndMinute) {
					$match->homeGoalsAfter120 = (int) $match->homeTeam->getGoals();
					$match->guestGoalsAfter120 = (int) $match->guestTeam->getGoals();
					$shootoutRequired = ($match->type === 'Pokalspiel')
						? SimulationCupMatchHelper::checkIfExtensionIsRequired($this->_websoccer, $this->_db, $match)
						: ($match->homeGoalsAfter120 === $match->guestGoalsAfter120);
					if (!$shootoutRequired) {
						$match->decisionType = 'extra_time';
						$this->completeMatch($match);
						break;
					}

					$this->periodBoundary($match,'extra_time_end');
					$this->periodBoundary($match,'shootout_start');
					$this->_simStrategy->penaltyShooting($match);
					$match->decisionType = 'penalties';
					if ($match->type === 'Pokalspiel') {
						$homeWon = ((int) $match->shootoutHomeGoals > (int) $match->shootoutGuestGoals);
						SimulationCupMatchHelper::createNextRoundMatchAndPayAwards(
							$this->_websoccer,
							$this->_db,
							$homeWon ? $match->homeTeam->id : $match->guestTeam->id,
							$homeWon ? $match->guestTeam->id : $match->homeTeam->id,
							$match->cupName,
							$match->cupRoundName, false, (int)$match->id
						);
					}
					$this->completeMatch($match);
					break;
				}

    			// regular match
    		} elseif ($match->minute >= $lastMinute) {
				if ($match->decisionType === '') $match->decisionType = 'regular';
    			$this->completeMatch($match);
    			break;
    		}

    	}

	}

	private function normalizeEndBoundaries(SimulationMatch $match) {
		if (empty($match->extraTimeStarted) && !$this->requiresDecider($match)) {
			$cap = $this->regularTimeHardEndMinute($match);
			if ((int) $match->regularTimeEndMinute > $cap) {
				$match->regularTimeEndMinute = $cap;
			}
		}
		if (!empty($match->extraTimeStarted)) {
			$cap = $this->extraTimeHardEndMinute($match);
			if ((int) $match->extraTimeEndMinute > $cap) {
				$match->extraTimeEndMinute = $cap;
			}
		}
	}

	private function shouldCompleteStaleRegularMatch(SimulationMatch $match, $includeCurrentMinute) {
		if ($this->requiresDecider($match) || !empty($match->extraTimeStarted)) {
			return FALSE;
		}
		$endMinute = max(90, (int) $match->regularTimeEndMinute);
		if ((bool) $includeCurrentMinute) {
			return (int) $match->minute >= $endMinute && (int) $match->minute >= 90;
		}
		return (int) $match->minute > $endMinute && (int) $match->minute > 90;
	}

	private function regularTimeHardEndMinute(SimulationMatch $match) {
		$regularBaseEnd = 90 + max(0, (int) $match->firstHalfStoppageMinutes);
		return $regularBaseEnd + $this->intConfig('sim_regular_late_stoppage_cap', 10, 8, 12);
	}

	private function extraTimeHardEndMinute(SimulationMatch $match) {
		$base = max((int) $match->regularTimeEndMinute + 30, 120);
		$base += max(0, (int) $match->extraFirstHalfStoppageMinutes);
		return $base + $this->intConfig('sim_extra_late_stoppage_cap', 6, 4, 8);
	}

	private function intConfig($key, $default, $min, $max) {
		$value = $default;
		try {
			$configValue = getConfig($key);
			if ($configValue !== null && $configValue !== '') {
				$value = (int) $configValue;
			}
		} catch (Exception $ignored) {
		}
		return max((int) $min, min((int) $max, (int) $value));
	}

	private function shiftSecondHalfSubstitutions(SimulationMatch $match, $addedMinutes) {
		if ((int) $addedMinutes < 1) return;
		foreach (array($match->homeTeam, $match->guestTeam) as $team) {
			foreach ((array) $team->substitutions as $substitution) {
				$minute = (int) ($substitution->minute ?? 0);
				if ($minute > 45 && $minute < SimulationHelper::SUB_MINUTE_DEFERRED) {
					$substitution->minute = min(
						SimulationHelper::SUB_MINUTE_DEFERRED - 1,
						$minute + (int) $addedMinutes
					);
				}
			}
		}
	}

	private function shouldWhistleAfterLateDecider(SimulationMatch $match) {
		if (empty($match->tickerLateDeciderGoal)) {
			return FALSE;
		}
		if ((int) ($match->tickerLateDeciderMinute ?? 0) !== (int) $match->minute) {
			return FALSE;
		}
		if ($this->requiresDecider($match)) {
			return FALSE;
		}
		// Kein vorzeitiger Abpfiff in Minute 88/89/90. Nur ein Treffer in der
		// tatsächlich ausgewiesenen letzten Minute darf direkt beenden.
		if ((int) $match->minute < max(90, (int) $match->regularTimeEndMinute)) {
			return FALSE;
		}
		$round = strtolower(trim((string) $match->cupRoundName));
		$isKnockout = ($this->requiresDecider($match)
			|| strpos($round, 'finale') !== FALSE
			|| strpos($round, 'halbfinale') !== FALSE
			|| strpos($round, 'viertelfinale') !== FALSE
			|| strpos($round, 'achtelfinale') !== FALSE
			|| strpos($round, 'releg') !== FALSE
			|| strpos($round, 'abstieg') !== FALSE
			|| strpos($round, 'aufstieg') !== FALSE);
		$isLeagueHotPhase = ((string) $match->type === 'Ligaspiel' && (int) $match->matchday >= 30);
		$hasLiveTableStakes = !empty($match->stakesTitleRace) || !empty($match->stakesPromotionRace) || !empty($match->stakesRelegationRace);
		if (!$isKnockout && !$isLeagueHotPhase && !$hasLiveTableStakes) {
			return FALSE;
		}
		return TRUE;
	}

	/**
	 * Prüft, ob die Mannschaft ein gespeichertes und aktiviertes Taktikdokument
	 * besitzt. Bewusst ohne TacticsV2Service::document(), weil das bei leerem
	 * Dokument einen KI-Matchplan erzeugt und damit die Standard-Engine sperren würde.
	 */
	private function hasActiveTacticsV2Document($team) {
		if (!$team || empty($team->tacticsV2)) {
			return false;
		}
		$document = $team->tacticsV2;
		if (is_string($document)) {
			try {
				$document = TacticsV2Catalog::normalize($document);
			} catch (Throwable $e) {
				return false;
			}
		}
		return is_array($document) && !empty($document['enabled']);
	}

	private function requiresDecider(SimulationMatch $match) {
		if ((string) $match->type === 'Pokalspiel') {
			return !SimulationCupMatchHelper::allowsDrawWithoutDecider($match);
		}
		return !empty($match->penaltyShootingEnabled);
	}

	private function announceStoppageTime(SimulationMatch $match, $period, $min, $max, $fromMinute, $toMinute) {
		if (!class_exists('MatchStoppageTimeService', false)) {
			$file = dirname(__FILE__) . '/services/MatchStoppageTimeService.class.php';
			if (is_file($file)) require_once $file;
		}
		$minutes = class_exists('MatchStoppageTimeService', false)
			? MatchStoppageTimeService::minutes($this->_db, $match, $fromMinute, $toMinute, $min, $max)
			: (int) $min;
		foreach ($this->_observers as $observer) {
			if (method_exists($observer, 'onStoppageTime')) {
				$observer->onStoppageTime($match, $period, $minutes);
			}
		}
		return $minutes;
	}

	private function maybeExtendStoppageTime(SimulationMatch $match) {
		$minute = (int) $match->minute;
		$isRegularAdded = empty($match->extraTimeStarted)
			&& $minute >= 91
			&& $minute === (int) $match->regularTimeEndMinute;
		$isExtraAdded = !empty($match->extraTimeStarted)
			&& $minute === (int) $match->extraTimeEndMinute;
		if (!$isRegularAdded && !$isExtraAdded) return;
		if (!class_exists('MatchStoppageTimeService', false)) {
			$file = dirname(__FILE__) . '/services/MatchStoppageTimeService.class.php';
			if (is_file($file)) require_once $file;
		}
		if (!class_exists('MatchStoppageTimeService', false)
				|| !MatchStoppageTimeService::hasLateExtensionTrigger($this->_db, $match, $minute)) return;
		if ($isRegularAdded) {
			$cap = $this->regularTimeHardEndMinute($match);
			if ((int) $match->regularTimeEndMinute >= $cap) return;
			$match->regularTimeEndMinute = min($cap, (int) $match->regularTimeEndMinute + 1);
		}
		if ($isExtraAdded) {
			$cap = $this->extraTimeHardEndMinute($match);
			if ((int) $match->extraTimeEndMinute >= $cap) return;
			$match->extraTimeEndMinute = min($cap, (int) $match->extraTimeEndMinute + 1);
		}
		foreach ($this->_observers as $observer) {
			if (method_exists($observer, 'onStoppageTime')) {
				$observer->onStoppageTime($match, 'extended', 1);
			}
		}
	}

    /**
     * called when match is considered as completed.
     *
     * @param SimulationMatch $match
     */
	private function periodBoundary(SimulationMatch $match,$stage) {
        if(method_exists($this->_simStrategy,'onPhysicalPeriodBoundary'))$this->_simStrategy->onPhysicalPeriodBoundary($match,$stage);
		if(!in_array($stage,array('coin_toss','kickoff'),true))StandardMatchEventService::recordBoundary($match,$stage);
		foreach($this->_observers as $observer)if(method_exists($observer,'onPeriodBoundary'))$observer->onPeriodBoundary($match,$stage);
	}
    private function completeMatch($match) {
    	$match->isCompleted = TRUE;
        if($this->_simStrategy instanceof DiscreteSpatialMatchStrategy)SpatialMatchRatings::apply($match);
		StandardMatchEventService::recordBoundary($match,'full_time');

    	foreach ($this->_observers as $observer) {
    		$observer->onMatchCompleted($match);
    	}
        if (!$this->_db) return;
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::finalizeMatch($match);
		}

    	// trigger plug-ins
    	$event = new MatchCompletedEvent($this->_websoccer, $this->_db, I18n::getInstance(getConfig('supported_languages')),
    			$match);
    	$event->withinSimulationTransaction = $this->_simStrategy instanceof DiscreteSpatialMatchStrategy && $this->_db->connection instanceof mysqli;
        if (!(defined('YOUTH_MATCH_TYPE') && $match->type===YOUTH_MATCH_TYPE)) PluginMediator::dispatchEvent($event);

		$completedMatch = MatchDomain::scheduled(
			(int) $match->id,
			(int) $match->homeTeam->id,
			(int) $match->guestTeam->id
		)->completed(
			(int) $match->homeTeam->getGoals(),
			(int) $match->guestTeam->getGoals(),
			(string) $match->decisionType
		);
		$matchPayload = $completedMatch->toArray();
		$matchPayload['match_id'] = (int) $match->id;
		$matchPayload['match_type'] = (string) $match->type;
		$matchPayload['home_team_id'] = (int) $match->homeTeam->id;
		$matchPayload['guest_team_id'] = (int) $match->guestTeam->id;
		$matchPayload['cup_name'] = (string) $match->cupName;
		$matchPayload['cup_round'] = (string) $match->cupRoundName;
        $matchPayload['museum_snapshot'] = ClubMuseumService::captureMatch($this->_db,$match);
		unset($matchPayload['id'], $matchPayload['home_club_id'], $matchPayload['guest_club_id']);
        if (defined('YOUTH_MATCH_TYPE') && $match->type===YOUTH_MATCH_TYPE) {
            CoreDomainEventPublisherService::storeRequired($this->_db,DomainEventTypes::MATCH_COMPLETED_V1,
                'youth_match',(int)$match->id,'youth-match-completed:'.(int)$match->id,$matchPayload);
            return;
        }
        if ($match->ticketSettlementInTransaction) {
            CoreDomainEventPublisherService::storeRequired($this->_db,DomainEventTypes::MATCH_COMPLETED_V1,
                'match',(int)$match->id,'match-completed:'.(int)$match->id,$matchPayload);
            return;
        }
		CoreDomainEventPublisherService::publishRequired(
			$this->_websoccer,
			$this->_db,
			DomainEventTypes::MATCH_COMPLETED_V1,
			'match',
			(int) $match->id,
			'match-completed:' . (int) $match->id,
			$matchPayload
		);
    }

    /**
     * Strukturelle Ballkontakte Abwehr (Klärungen, Umschaltposition) ohne extra Ticker-Zeile.
     */
    private function applyDefensiveStructureBallContacts(SimulationMatch $match) {
    	foreach (array($match->homeTeam, $match->guestTeam) as $team) {
    		if (!isset($team->positionsAndPlayers[PLAYER_POSITION_DEFENCE])) {
    			continue;
    		}
    		$pressBonus = (int) $team->pressDef + (int) $team->pressMid;
    		foreach ($team->positionsAndPlayers[PLAYER_POSITION_DEFENCE] as $df) {
    			$chance = 19;
    			if ($pressBonus >= 3) {
    				$chance += 5;
    			}
    			if (SimulationHelper::getMagicNumber(1, 100) <= $chance) {
    				$df->setBallContacts($df->getBallContacts() + 1);
    			}
    			if (SimulationHelper::getMagicNumber(1, 100) <= 7) {
    				$df->setBallContacts($df->getBallContacts() + 1);
    			}
    		}
    	}
    }

    // updates player statistics after each played minute (players loose freshness over time etc.)
    private function _increaseMinutesPlayed(SimulationTeam $team) {
    	foreach ($team->positionsAndPlayers as $position => $players) {
    		foreach ($players as $player) {
                if(!empty($player->medicalAbsence))continue;
    			$player->setMinutesPlayed($player->getMinutesPlayed() + 1,getConfig('sim_decrease_freshness'));
    		}
    	}
    }

    // determines whether team has enough players on pitch.
    private function _hasPlayers(SimulationTeam $team) {
    	if (!is_array($team->positionsAndPlayers) || count($team->positionsAndPlayers) == 0) {
    		return FALSE;
    	}

    	$noOfPlayers = 0;
    	foreach ($team->positionsAndPlayers as $position => $players) {
    		foreach ($players as $player) {
    			$noOfPlayers++;
    		}
    	}
    	return ($noOfPlayers > 5);
    }

}
?>
