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
 * The default simulation strategy simulates actions by probabilities, depending on the teams' tactic and players' strength.
 *
 * @author Ingo Hofmann
 */
class DefaultSimulationStrategy implements ISimulationStrategy {

	private $_websoccer;
	private $_passTargetProbPerPosition;
	private $_opponentPositions;
	private $_shootStrengthPerPosition;
	private $_shootProbPerPosition;
	private $_observers;

	/**
	 * @param WebSoccer $websoccer context.
	 */
	public function __construct(WebSoccer $websoccer) {
		$this->_websoccer = $websoccer;

		$this->_setPassTargetProbabilities();

		$this->_setOpponentPositions();

		$this->_setShootStrengthPerPosition();

		$this->_setShootProbPerPosition();

		$this->_observers = array();
	}

	private function _mentalityEnabled() {
		return ((int) getConfig('sim_mentality_enabled', 1) === 1);
	}

	private function _mentalCapPctPoints($v) {
		$cap = max(0, min(30, (int) getConfig('sim_mentality_combined_cap_pct', 10)));
		return max(-$cap, min($cap, (int) round($v)));
	}

	private function _pressure01(SimulationMatch $match, SimulationPlayer $player) {
		$min = (int) $match->minute;
		$minuteFactor = max(0.0, min(1.0, ($min - 75) / 20.0));

		$opp = SimulationHelper::getOpponentTeam($player, $match);
		$diff = (int) $player->team->getGoals() - (int) $opp->getGoals();
		$abs = abs($diff);
		$scoreFactor = ($abs === 0) ? 1.0 : (($abs === 1) ? 0.7 : 0.25);

		$importance = 0.7;
		if (strlen((string) $match->cupName)) $importance = 1.0;
		if (!empty($match->stakesTitleRace) || !empty($match->stakesPromotionRace) || !empty($match->stakesRelegationRace)) {
			$importance = 1.0;
		}
		// Friendlies are lower stakes.
		if ((string) $match->type === 'Freundschaft') {
			$importance = min($importance, 0.6);
		}
		$homeRelief = ($player->team === $match->homeTeam) ? 0.92 : 1.0;
		return max(0.0, min(1.0, $minuteFactor * $scoreFactor * $importance * $homeRelief));
	}

	private function _nervesAdjPctPoints(SimulationMatch $match, SimulationPlayer $player) {
		$max = max(0, min(15, (int) getConfig('sim_mentality_pressure_max_pct', 5)));
		$n = isset($player->nervesStrength) ? (int) $player->nervesStrength : 50;
		$z = max(-1.0, min(1.0, ($n - 50) / 50.0));
		$p = $this->_pressure01($match, $player);
		return $z * $max * $p;
	}

	private function _fearAdjPctPoints(SimulationMatch $match, SimulationPlayer $player) {
		$max = max(0, min(15, (int) getConfig('sim_mentality_fear_max_pct', 5)));
		$opp = SimulationHelper::getOpponentTeam($player, $match);
		$sum = 0; $cnt = 0;
		foreach ((array) $opp->positionsAndPlayers as $pos => $pl) {
			foreach ((array) $pl as $p) {
				if (!($p instanceof SimulationPlayer)) {
					continue;
				}
				$sum += $p->strength;
				$cnt++;
			}
		}
		$oppAvg = $cnt ? ($sum / $cnt) : 50;
		$delta = $oppAvg - $player->strength;
		$f01 = max(0.0, min(1.0, $delta / 20.0));
		return -$max * $f01;
	}

	private function _relationAdjPctPoints(SimulationPlayer $from, SimulationPlayer $to) {
		$max = max(0, min(15, (int) getConfig('sim_mentality_relation_max_pct', 4)));
		$m = isset($from->team->relationMap) ? $from->team->relationMap : null;
		$pct = 0.0;
		if (is_array($m) && isset($m[(int) $from->id]) && isset($m[(int) $from->id][(int) $to->id])) {
			$pct = (float) $m[(int) $from->id][(int) $to->id]; // -1..+1
		}
		return $max * $pct;
	}

	/**
	 * Attaches event oberservers which will be called on appropriate events.
	 *
	 * @param ISimulationObserver $observer observer instance.
	 */
	public function attachObserver(ISimulationObserver $observer) {
		$this->_observers[] = $observer;
	}

	/**
	 * @see ISimulationStrategy::kickoff()
	 */
	public function kickoff(SimulationMatch $match) {
		// A restored opening decision must not consume the gameplay draw again.
		if (!empty($match->v21PrematchDecision)) return;
		$pHomeTeam[TRUE] = 50;
		$pHomeTeam[FALSE]  = 50;

		$team = SimulationHelper::selectItemFromProbabilities($pHomeTeam) ? $match->homeTeam : $match->guestTeam;
		$coinWinner=$team;
		if(TickerV21PrematchDecision::choice($match)==='direction')$team=$team===$match->homeTeam?$match->guestTeam:$match->homeTeam;

		$kickoffPlayer = SimulationHelper::selectPlayer($team, PLAYER_POSITION_DEFENCE, null);
		TickerV21PrematchDecision::capture($match,$team,$kickoffPlayer,$coinWinner);
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::recordBoundary($match, 'kickoff');
		}
		$match->setPlayerWithBall($kickoffPlayer, 'opening_kickoff');
		$match->zone = class_exists('MatchSimulationDynamicsService')
			? MatchSimulationDynamicsService::initialZoneForPlayer($kickoffPlayer) : 'DM';
		$match->previousZone = $match->zone;
		// Tempo follows the actual match plans; only a small football-randomness
		// component remains. This avoids arbitrary structure swings between
		// otherwise identical matches.
		$match->paceShootBias = class_exists('StandardMatchEventService')
			? StandardMatchEventService::calculateTempoBias($match) + SimulationHelper::getMagicNumber(-2, 2)
			: SimulationHelper::getMagicNumber(-6, 6);
	}

	/**
	 * @see ISimulationStrategy::nextAction()
	 */
	public function nextAction(SimulationMatch $match) {
		$player = $match->getPlayerWithBall();
		if (!($player instanceof SimulationPlayer)) {
			$player = $this->_restorePlayerWithBall($match);
			if (!($player instanceof SimulationPlayer)) {
				return 'simulateAmbientMinute';
			}
		}
		if ($match->paceShootBias === null) {
			$match->paceShootBias = class_exists('StandardMatchEventService')
				? StandardMatchEventService::calculateTempoBias($match)
				: (int) (($match->id * 17 + 7) % 13) - 6;
		}

		// goalies can only pass the ball
		if ($player->position == PLAYER_POSITION_GOALY) {
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::record($match, 'goalkeeper', 'action_constraint', 'suppressed',
					'weighted_action', 'passBall', 'Torhueter duerfen in diesem Engine-Zustand nur einen Pass ausloesen.',
					array('player_id' => (int) $player->id, 'player' => (string) $player->name));
			}
			return 'passBall';
		}

		// Probability of attack depends on opponent's formation
		$opponentTeam = SimulationHelper::getOpponentTeam($player, $match);
		$flow = $this->_resolveMatchFlow($match, $player->team, $opponentTeam);
		$match->tickerFlowPhase = $flow['phase'];
		$match->tickerFlowReason = $flow['reason'];
		$noEventPct = $this->_noRelevantEventPct($match, $player, $flow['phase']);
		if (SimulationHelper::getMagicNumber(1, 100) <= $noEventPct) {
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::record(
					$match,
					'match_flow',
					'no_relevant_event',
					'suppressed',
					'weighted_action',
					'quiet_possession',
					'Der Ballbesitz erzeugte keinen tickerrelevanten Fortschritt.',
					array('flow_phase' => $flow['phase'], 'quiet_reason' => $flow['reason'], 'no_event_pct' => $noEventPct, 'zone' => (string) $match->zone)
				);
			}
			return 'simulateQuietPossession';
		}
		$opponentPosition = $this->_opponentPositions[$player->position];

		$noOfOwnPlayersInPosition = $this->_countPlayersAtPosition($player->team, $player->position);

		if (isset($opponentTeam->positionsAndPlayers[$opponentPosition]) && is_array($opponentTeam->positionsAndPlayers[$opponentPosition])) {
			$noOfOpponentPlayersInPosition = count($opponentTeam->positionsAndPlayers[$opponentPosition]);
		} else {
			$noOfOpponentPlayersInPosition = 0;
		}

		$pTackle = 10;
		if ($noOfOpponentPlayersInPosition == $noOfOwnPlayersInPosition) {
			$pTackle += 10;
		} else if ($noOfOpponentPlayersInPosition > $noOfOwnPlayersInPosition) {
			$pTackle += 10 + 20 * ($noOfOpponentPlayersInPosition - $noOfOwnPlayersInPosition);
		}
		if (class_exists('TacticalSystemService')) {
			$midfieldBonus = TacticalSystemService::getMidfieldTackleProbBonus($player->team, $opponentTeam);
			$pTackle += $midfieldBonus;
		}
		$pAction['tackle'] = min($pTackle, 50);

		// probability of shooting depends on position + tactic
		$pShoot = $this->_shootProbPerPosition[$player->position];
		$legacyTacticInfluenceRaw = ($this->_getOffensiveStrength($player->team, $match) - $this->_getDefensiveStrength($opponentTeam, $match)) / 10;
		// A formation is a matchup and never a +/- 40 strength replacement.
		$tacticInfluenceCap = $this->_simCfgInt('sim_tactic_influence_cap', '15', 5, 20);
		// Compress the legacy line-strength delta before the safety cap. This keeps
		// meaningful small matchup differences while preventing stacked formation
		// and OWS effects from saturating the cap on routine actions.
		$tacticInfluenceSoftScale = $this->_simCfgInt('sim_tactic_influence_soft_scale', '26', 12, 60);

		// Tactical System: Integrate formation matchup modifier and player tactic fit
		$formationMatchupBonus = 0.0;
		if (class_exists('TacticalSystemService', false)) {
			$formationMatchupBonus = TacticalSystemService::formationMatchupModifier($player->team, $opponentTeam);
			$fit = TacticalSystemService::playerTacticFit($player);
			$formationMatchupBonus += ($fit - 0.5) * 5.0;
		}

		$rawTacticInfluence = tanh(($legacyTacticInfluenceRaw + $formationMatchupBonus * 0.8) / $tacticInfluenceSoftScale) * $tacticInfluenceCap;
		$tacticInfluence = max(-$tacticInfluenceCap, min($tacticInfluenceCap, $rawTacticInfluence));
		if (!empty($match->collectTacticTelemetry)) {
			$match->tacticTelemetry[] = array(
				'raw' => (float) $rawTacticInfluence,
				'legacy_raw' => (float) $legacyTacticInfluenceRaw,
				'capped' => (float) $tacticInfluence,
				'formation' => (string) $player->team->setup,
				'tactic_def' => (string) $player->team->tacticDef,
				'tactic_mid' => (string) $player->team->tacticMid,
				'tactic_att' => (string) $player->team->tacticAtt,
				'zone' => (string) $match->zone,
				'pressing' => (string) ($player->team->pressing ?? ''),
			);
		}

		// Counter teams select fewer routine attempts, but the old 0.3 multiplier
		// made the tactic structurally unplayable even when transitions succeeded.
		if ($player->team->counterattacks) {
			$pShoot = round($pShoot * 0.70);
		}

		// also consider current result
		$resultInfluence = ($player->team->getGoals() - $opponentTeam->getGoals()) * (0 - 3);

		// if team is in deficit, the morale can push up to additional 5%
		if ($player->team->getGoals() < $opponentTeam->getGoals() && $player->team->morale) {
			$resultInfluence += floor($player->team->morale / 100 * 5);
		}
		$isProtectivePlan = isset($player->team->offensive) && (int) $player->team->offensive < 40;
		if ($isProtectivePlan && $resultInfluence > 4) {
			$resultInfluence = 4 + (int) floor(($resultInfluence - 4) * 0.35);
		}

		// forwards/midfielders have a minimum shoot probability >5% for better shot spread
		if ($player->position == PLAYER_POSITION_STRIKER || $player->position == PLAYER_POSITION_MIDFIELD) {
			$minShootProb = 7;
		} else {
			$minShootProb = 1;
		}
		if ($player->mainPosition == 'OM' || $player->mainPosition == 'LM' || $player->mainPosition == 'RM'
			|| $player->mainPosition == 'LS' || $player->mainPosition == 'RS' || $player->mainPosition == 'MS') {
			$minShootProb += 2;
		}
		// Give defensive main roles (especially AV/DM) a bit more attacking presence
		// in realistic contexts (chasing game / wings / final phase).
		if ($player->mainPosition == 'LV' || $player->mainPosition == 'RV'
			|| $player->mainPosition == 'IV' || $player->mainPosition == 'DM') {
			if ($player->team->getGoals() < $opponentTeam->getGoals()) {
				$minShootProb += 1;
			}
			if ($player->team->tacticAtt === 'wings' && ($player->mainPosition == 'LV' || $player->mainPosition == 'RV')) {
				$minShootProb += 1;
			}
			if ($match->minute >= 70) {
				$minShootProb += 1;
			}
		}
		if ($tacticInfluence > 1.5 && $player->team->getGoals() <= $opponentTeam->getGoals()
			&& ($player->position == PLAYER_POSITION_STRIKER || $player->position == PLAYER_POSITION_MIDFIELD)) {
			$minShootProb += 1;
		}

		$shootProbability = $this->_simCfgInt('sim_shootprobability', '95', 1, 100);
		$pAction['shoot'] = round(max($minShootProb, min($pShoot + $tacticInfluence + $resultInfluence, 48)) * $shootProbability / 100);
		$mainPosition = strtoupper((string) $player->mainPosition);
		if (in_array($mainPosition, array('ST', 'MS'), true)) {
			$pAction['shoot'] = (int) round($pAction['shoot'] * 1.25);
		} elseif (in_array($mainPosition, array('LA', 'RA', 'LS', 'RS'), true)) {
			$pAction['shoot'] = (int) round($pAction['shoot'] * 1.10);
		} elseif ($mainPosition === 'OM') {
			$pAction['shoot'] = (int) round($pAction['shoot'] * 1.18);
		} elseif (in_array($mainPosition, array('LM', 'RM'), true)) {
			$pAction['shoot'] = (int) round($pAction['shoot'] * 1.05);
		} elseif ($mainPosition === 'DM') {
			$pAction['shoot'] = (int) round($pAction['shoot'] * 0.65);
		} elseif ($mainPosition === 'IV') {
			$pAction['shoot'] = (int) round($pAction['shoot'] * 0.55);
		} elseif (in_array($mainPosition, array('LV', 'RV', 'LAV', 'RAV'), true)) {
			$pAction['shoot'] = (int) round($pAction['shoot'] * 0.70);
		}
		if (class_exists('MatchSimulationDynamicsService')) {
			$dyn = MatchSimulationDynamicsService::getTeamActionBonus($match, $player->team, $opponentTeam);
			$strengthGapAttackModifier = MatchSimulationDynamicsService::getStrengthGapAttackModifier(
				$this->_websoccer, $match, $player->team, $opponentTeam
			);
			$pAction['shoot'] = max(1, min(56, $pAction['shoot'] + $dyn + $strengthGapAttackModifier));
			$pAction['tackle'] = max(5, min(70, $pAction['tackle'] + (int) round($dyn * 0.3)));
		}
		if (class_exists('TacticsV2Service', false)) {
			$shootTendency = TacticsV2Service::tendency($player, 'shoot');
			$pAction['shoot'] = max(1, min(60, (int) round($pAction['shoot'] * $shootTendency)));
			if (isset($pAction['dribble'])) {
				$dribbleTendency = TacticsV2Service::tendency($player, 'dribble');
				$pAction['dribble'] = max(1, min(60, (int) round($pAction['dribble'] * $dribbleTendency)));
			}
			if (isset($pAction['tackle'])) {
				$pressTendency = TacticsV2Service::tendency($player, 'press');
				$pAction['tackle'] = max(5, min(70, (int) round($pAction['tackle'] * $pressTendency)));
			}
		}

		$teamShotsSoFar = $this->_teamShots($player->team);
		$isTrailingLate = (int) $match->minute >= 68
			&& (int) $player->team->getGoals() < (int) $opponentTeam->getGoals();
		$passiveTeam = (int) $player->team->offensive <= 38;
		$strengthGap = $this->_getDefensiveStrength($opponentTeam, $match) - $this->_getOffensiveStrength($player->team, $match);
		if ($teamShotsSoFar === 0 && !$isTrailingLate && $passiveTeam && $strengthGap >= 14) {
			$pAction['shoot'] = max(1, (int) floor($pAction['shoot'] * 0.55));
		}

		$paceJitter = (int) round($match->paceShootBias / 3.5) + SimulationHelper::getMagicNumber(-2, 2);
		$pAction['shoot'] = max(1, min(62, $pAction['shoot'] + $paceJitter));
		// Reduce "same scorer every match" effect:
		// players with multiple goals become slightly less shot-dominant and look for teammates more often.
		$alreadyGoals = (int) $player->getGoals();
		if ($alreadyGoals >= 1) {
			$pAction['shoot'] = max(1, (int) round($pAction['shoot'] * (1.0 - min(0.28, 0.08 * $alreadyGoals))));
		}

		// Der Matchplan bestimmt die Art der nächsten Aktion. Die Werte sind
		// bewusst Richtungsgeber und kein starrer Bonus: Kurzpassspiel erzeugt
		// mehr Verbindungen, Flügel-/Zentrumsspiel belohnt passende Rollen und
		// eine beherrschte Zone erlaubt etwas mehr Abschlussrisiko.
		$midTactic = strtolower((string) $player->team->tacticMid);
		$attackTactic = strtolower((string) $player->team->tacticAtt);
		if ($midTactic === 'short_passing') {
			$pAction['shoot'] = max(1, (int) round($pAction['shoot'] * .82));
			$pAction['tackle'] = max(5, (int) round($pAction['tackle'] * .92));
		} elseif ($midTactic === 'long_balls' || !empty($player->team->longPasses)) {
			// Direct play should trade control for a different route to shots, not
			// be a blanket attack penalty.
			$pAction['shoot'] = max(1, $pAction['shoot'] + 1);
			$pAction['tackle'] = max(5, (int) round($pAction['tackle'] * .94));
		}
		if ($attackTactic === 'long_shots' && in_array(substr(strtoupper((string) $match->zone), 0, 1), array('M', 'A'), true)) {
			// Long shots create second balls and corners in addition to the shot itself.
			$pAction['shoot'] += 2;
		}
		$mainPosition = strtoupper((string) $player->mainPosition);
		$isWideRole = in_array($mainPosition, array('LV', 'RV', 'LM', 'RM', 'LA', 'RA', 'LS', 'RS'), true);
		$isCentralRole = in_array($mainPosition, array('DM', 'ZM', 'OM', 'MS'), true);
		if (in_array($attackTactic, array('wings', 'wing_play', 'wide_play'), true) && $isWideRole) {
			$pAction['shoot'] += 3;
		} elseif (in_array($attackTactic, array('center', 'center_play'), true) && $isCentralRole) {
			$pAction['shoot'] += 3;
		}
		$planKey = (int) $player->team->id === (int) $match->homeTeam->id ? 'home' : 'guest';
		$zoneControl = (int) ($match->standardMatchPlans[$planKey]['zone_control'][$match->zone] ?? 50);
		if ($zoneControl >= 60) {
			$pAction['shoot'] += min(4, (int) floor(($zoneControl - 55) / 5));
		} elseif ($zoneControl <= 44) {
			$pAction['shoot'] = max(1, $pAction['shoot'] - min(4, (int) floor((50 - $zoneControl) / 5)));
		}
		$styleBehavior = array('long_shot' => 0, 'dribble' => 0, 'safe_pass' => 0);
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$styleBehavior['long_shot'] = PlayerPlayingStyleService::behaviorAdjustPercent($player, 'attempt_long_shot');
			$styleBehavior['dribble'] = max(
				PlayerPlayingStyleService::behaviorAdjustPercent($player, 'attempt_dribble'),
				PlayerPlayingStyleService::behaviorAdjustPercent($player, 'attempt_take_on')
			);
			$styleBehavior['safe_pass'] = PlayerPlayingStyleService::behaviorAdjustPercent($player, 'safe_pass');
			if (in_array(substr(strtoupper((string) $match->zone), 0, 1), array('M', 'A'), true)) {
				$pAction['shoot'] += (int) round($styleBehavior['long_shot'] * 0.45);
			}
			$pAction['tackle'] += (int) round($styleBehavior['dribble'] * 0.45);
			$pAction['shoot'] = max(1, $pAction['shoot'] - (int) round($styleBehavior['safe_pass'] * 0.20));
		}
		$pAction['shoot'] = max(1, min(62, (int) $pAction['shoot']));
		$pAction['tackle'] = max(5, min(70, (int) $pAction['tackle']));
		$occupiedProbability = $pAction['shoot'] + $pAction['tackle'];
		if ($occupiedProbability > 99) {
			$pAction['shoot'] = max(1, (int) floor(99 * $pAction['shoot'] / $occupiedProbability));
			$pAction['tackle'] = 99 - $pAction['shoot'];
		}
		$pAction['passBall'] = max(1, 100 - $pAction['tackle'] - $pAction['shoot']);
		$selectedAction = SimulationHelper::selectItemFromProbabilities($pAction);
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record(
				$match,
				'tactics',
				'action_weights',
				'triggered',
				'weighted_action',
				$selectedAction,
				'Formation, Matchplan, Spielstand, Rolle und Zone ergaben diese Aktionswahl.',
				array(
					'weights' => $pAction,
					'player_id' => (int) $player->id,
					'player' => (string) $player->name,
					'main_position' => (string) $player->mainPosition,
					'formation' => (string) $player->team->setup,
					'tactic_def' => (string) $player->team->tacticDef,
					'tactic_mid' => (string) $player->team->tacticMid,
					'tactic_att' => (string) $player->team->tacticAtt,
					'zone' => (string) $match->zone,
					'zone_control' => $zoneControl,
					'tactic_influence' => $tacticInfluence,
					'tactic_influence_raw' => $rawTacticInfluence,
					'tactic_influence_legacy_raw' => $legacyTacticInfluenceRaw,
					'tactic_influence_soft_scale' => $tacticInfluenceSoftScale,
					'tactic_influence_cap' => $tacticInfluenceCap,
					'result_influence' => $resultInfluence,
					'pace_bias' => (int) $match->paceShootBias,
					'playstyle_behavior' => $styleBehavior,
				)
			);
		}

		return $selectedAction;
	}

	/**
	 * Zusätzliche Spielphasen pro Minute ohne Liveticker: implizite Pässe, Micro-Zweikämpfe,
	 * stille Eck-/Freistoß-Statistik (Klärung, Block, Foul ohne Meldung).
	 *
	 * @param SimulationMatch $match
	 */
	public function simulateAmbientMinute(SimulationMatch $match) {
		if (!empty($match->isCompleted)) {
			return;
		}
		$holder = $match->getPlayerWithBall();
		if ($holder === null || !isset($holder->team)) {
			return;
		}
		$attackTeam = $holder->team;
		$defTeam = SimulationHelper::getOpponentTeam($holder, $match);
		if ($defTeam === null) {
			return;
		}
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::updatePhase($match);
		}
		$this->_maybeEmitTreatmentFollowUp($match);
		$flow = $this->_resolveMatchFlow($match, $attackTeam, $defTeam);
		$match->tickerFlowPhase = $flow['phase'];
		$match->tickerFlowReason = $flow['reason'];

		$nonContactRollPct = 3.0;
		if (class_exists('InjuriesDataService')) {
			$nonContactRollPct = InjuriesDataService::getConfigOrDefaultFloat('injury_match_noncontact_minute_roll_pct', 3.0);
			$nonContactRollPct = min($nonContactRollPct,
				InjuriesDataService::getConfigOrDefaultFloat('injury_match_noncontact_minute_roll_cap_pct', 4.0));
		}
		if (SimulationHelper::getMagicNumber(1, 100) <= $nonContactRollPct) {
			$outcome = $this->_tryMatchPlayerInjury($match, $holder, 'noncontact');
			$this->_applyMatchInjuryOutcome($match, $holder, $outcome);
			if (empty($outcome['injured'])) {
				$this->_maybeTreatmentPause($match, $holder, 'sprint');
			}
		}
		if (in_array((string) $flow['phase'], array('open', 'hectic', 'pressure'), true)) {
			$this->_maybeTreatmentPause($match, $holder, 'sprint');
		}

		$this->_maybeEmitTacticalObservation($match, $attackTeam, $defTeam, $flow);

		$ambientNoEventPct = $this->_ambientNoEventPct($match, $flow['phase']);
		if (SimulationHelper::getMagicNumber(1, 100) <= $ambientNoEventPct) {
			$this->_maybeEmitMatchPhaseComment($match, $attackTeam, $flow);
			return;
		}

		$pmin = $this->_simCfgInt('sim_ambient_pulse_min', '2', 1, 9);
		$pmax = $this->_simCfgInt('sim_ambient_pulse_max', '4', $pmin, 9);
		$pulses = SimulationHelper::getMagicNumber($pmin, $pmax);
		if ($flow['phase'] === 'quiet' || $flow['phase'] === 'management') {
			$pulses = min(1, $pulses);
		} elseif ($flow['phase'] === 'controlled' || $flow['phase'] === 'probing') {
			$pulses = min(2, $pulses);
		} elseif (in_array((string) $flow['phase'], array('hectic', 'pressure', 'late_pressure', 'dominance', 'wild'), true)) {
			$pulses++;
			if ($flow['phase'] === 'wild' || $flow['phase'] === 'late_pressure') {
				$pulses++;
			}
		}
		// Nachspielzeit ist reguläre Spielzeit. Sie wird nicht pauschal gedrosselt;
		// nur bei bereits klar entschiedenem Spiel und kontrollierter Phase sinkt
		// die Aktivität leicht.
		if ($match->minute > 90
				&& abs((int) $match->homeTeam->getGoals() - (int) $match->guestTeam->getGoals()) >= 3
				&& !in_array((string) $flow['phase'], array('late_pressure', 'wild', 'hectic'), true)) {
			$pulses = max(1, $pulses - 1);
		}
		$offTh = $this->_simCfgInt('sim_ambient_pulse_offensive_thresh', '64', 1, 99);
		if (!in_array((string) $flow['phase'], array('quiet', 'management'), true) && $attackTeam->offensive >= $offTh) {
			$pulses++;
		}
		$pressSum = min(4, $this->_simCfgInt('sim_ambient_pulse_press_sum', '3', 1, 10));
		if (!in_array((string) $flow['phase'], array('quiet', 'management'), true)
				&& (int) $defTeam->pressMid + (int) $defTeam->pressDef >= $pressSum) {
			$pulses++;
		}
		$pcap = $this->_simCfgInt('sim_ambient_pulse_cap', '7', 1, 15);
		$pulses = min($pcap, $this->_softDensityGuard($match, $pulses));

		$br = $this->_getAmbientBranchCutoffs();
		for ($i = 0; $i < $pulses; $i++) {
			// A previous pulse may have changed control. Never reuse the old
			// attacking team for another pass, foul or corner in this minute.
			$holder=$match->getPlayerWithBall();
			if(!($holder instanceof SimulationPlayer))break;
			$attackTeam=$holder->team;$defTeam=SimulationHelper::getOpponentTeam($holder,$match);
			$auditId=PhysicalActionAudit::begin($match,'ambient_pulse');
			try {
			// Einwürfe ersetzen einen kleinen Teil der Hintergrundaktionen.
			// Sie werden als echte Neustarts gespeichert und können den
			// folgenden Angriff, Zweikampf oder Ballverlust einleiten.
			if (SimulationHelper::getMagicNumber(1, 100) <= 5) {
				$this->_ambientThrowIn($match, $attackTeam, $defTeam);
				continue;
			}
			$r = SimulationHelper::getMagicNumber(1, 100);
			if ($r <= $br[0]) {
				$this->_ambientImpliedPass($match, $attackTeam, $defTeam);
			} elseif ($r <= $br[1]) {
				$this->_ambientTurnoverError($match, $attackTeam, $defTeam);
			} elseif ($r <= $br[2]) {
				$this->_ambientMicroDuel($match, $attackTeam, $defTeam);
			} elseif ($r <= $br[3]) {
				$this->_ambientSilentSetPiece($match, $attackTeam, $defTeam);
			} else {
				if ($this->_ambientPressingPickup($match, $defTeam)) {
					break;
				}
			}
			} finally { PhysicalActionAudit::end($match,$auditId); }
		}
		$this->_maybeEmitMatchPhaseComment($match, $attackTeam, $flow);
	}

	/**
	 * A safe pass or circulation step which deliberately creates no reportable event.
	 */
	public function simulateQuietPossession(SimulationMatch $match) {
		$auditId=PhysicalActionAudit::begin($match,'quiet_possession');try {
		$startZone=$match->zone;
		$holder = $match->getPlayerWithBall();
		if (!($holder instanceof SimulationPlayer)) {
			return false;
		}
		$targetPosition = SimulationHelper::getMagicNumber(1, 100) <= 64
			? PLAYER_POSITION_MIDFIELD : PLAYER_POSITION_DEFENCE;
		$receiver = SimulationHelper::selectPlayer($holder->team, $targetPosition, $holder);
		if (!($receiver instanceof SimulationPlayer)) {
			$receiver = SimulationHelper::selectPlayer($holder->team, $holder->position, $holder);
		}
		if ($receiver instanceof SimulationPlayer) {
			$match->setPlayerWithBall($receiver, 'quiet_completed_pass');
		}
		if($receiver instanceof SimulationPlayer && $receiver->position===PLAYER_POSITION_GOALY) {
			$match->previousZone=$match->zone;$match->zone='DM';
		}
		$zone = strtoupper((string) $match->zone);
		$side = strlen($zone) > 1 ? substr($zone, 1, 1) : 'M';
		if (!in_array($side, array('L', 'M', 'R'), true)) {
			$side = 'M';
		}
		$wasAttacking = substr($zone, 0, 1) === 'A';
		if ($wasAttacking && SimulationHelper::getMagicNumber(1, 100) <= 68) {
			$match->previousZone = $match->zone;
			$match->zone = 'M' . $side;
		}
		$match->tickerQuietPossessionCount++;
		if ($receiver instanceof SimulationPlayer) {
			$this->_emitPossessionScene($match, $holder, $receiver, $wasAttacking, $startZone);
		}
		return true;
		} finally { PhysicalActionAudit::end($match,$auditId); }
	}

	private function _emitPossessionScene(SimulationMatch $match, SimulationPlayer $holder,
			SimulationPlayer $receiver, $wasAttacking, $startZone) {
		$team = $holder->team;
		$opponent = SimulationHelper::getOpponentTeam($holder, $match);
		$leading = (int) $team->getGoals() > (int) $opponent->getGoals();
		$pressure = (int) $opponent->pressAtt + (int) $opponent->pressMid;
		$roll = SimulationHelper::getMagicNumber(1, 100);
		if ($wasAttacking) {
			$category = !empty($match->tickerShotCounter) ? 'Konter_Abgebrochen' : 'Angriff_Abgebrochen';
			$type = StandardMatchEventType::ATTACK_ABORTED;
			$outcome = 'aborted';
		} elseif ($pressure >= 3 && $roll <= 30) {
			$category = 'Spielaufbau_Gegnerdruck';
			$type = StandardMatchEventType::BUILD_UP;
			$outcome = 'under_pressure';
		} elseif (!empty($team->longPasses) && $roll <= 34) {
			$category = 'Spielaufbau_Langer_Ball';
			$type = StandardMatchEventType::BUILD_UP;
			$outcome = 'long_ball';
		} elseif ((string) $match->previousZone !== (string) $match->zone && $roll <= 48) {
			$category = 'Spielaufbau_Seitenverlagerung';
			$type = StandardMatchEventType::BUILD_UP;
			$outcome = 'switch';
		} elseif ($leading && (int) $match->minute >= 60 && $roll <= 62) {
			$category = 'Ballbesitz_Tempo_herausgenommen';
			$type = StandardMatchEventType::POSSESSION;
			$outcome = 'slow_down';
		} else {
			$options = array(
				'Spielaufbau_Neuaufbau', 'Spielaufbau_Rueckpass',
				'Spielaufbau_Kein_Zielspieler', 'Ballbesitz_Kontrolle', 'Ballbesitz_Geduld',
			);
			$category = $options[SimulationHelper::getMagicNumber(0, count($options) - 1)];
			$type = strpos($category, 'Ballbesitz_') === 0
				? StandardMatchEventType::POSSESSION : StandardMatchEventType::BUILD_UP;
			$outcome = strtolower($category);
		}
		StandardMatchEventService::recordSpecialEvent(
			$match,
			$type,
			$team,
			array('actor' => $holder, 'passer' => $holder, 'receiver' => $receiver),
			$outcome,
			array('scene_category' => $category, 'flow_phase' => (string) $match->tickerFlowPhase,
				'keeper_pass_path'=>DiscretePassResolver::completedKeeperFacts($match,$holder,$receiver,$startZone),
				'v21_completed_circulation' => (int)$holder->id !== (int)$receiver->id,
				'quiet_reason' => (string) $match->tickerFlowReason, 'progresses_attack' => false),
			false,
			false
		);
		$this->_notifyAmbient($match, 'scene_event', array(
			'category' => $category, 'actor' => $holder, 'receiver' => $receiver,
		));
	}

	/**
	 * @see ISimulationStrategy::passBall()
	 */
	public function passBall(SimulationMatch $match) {
		$auditId=PhysicalActionAudit::begin($match,'pass');try {
		$passStartZone=(string)$match->zone;
		$player = $match->getPlayerWithBall();
		if (!($player instanceof SimulationPlayer)) {
			$player = $this->_restorePlayerWithBall($match);
			if (!($player instanceof SimulationPlayer)) {
				return FALSE;
			}
		}
		$opponentTeamForBehavior = SimulationHelper::getOpponentTeam($player, $match);
		$behavior = $opponentTeamForBehavior instanceof SimulationTeam
			? MatchBehaviorService::getProfile($match, $player->team, $opponentTeamForBehavior)
			: array('tempo' => 'normal', 'buildup_risk' => 'balanced', 'attacking_width' => 'normal', 'attack_focus' => 'balanced', 'mode' => 'planned', 'box_commitment' => 0);

		$styleSafePass = 0;
		$styleProgressivePass = 0;
		$styleCross = 0;
		$styleCutback = 0;
		$styleThroughBall = 0;
		$styleLongBall = 0;
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$styleSafePass = PlayerPlayingStyleService::behaviorAdjustPercent($player, 'safe_pass');
			$styleProgressivePass = PlayerPlayingStyleService::behaviorAdjustPercent($player, 'progressive_pass');
			$styleCross = PlayerPlayingStyleService::behaviorAdjustPercent($player, 'attempt_cross');
			$styleCutback = PlayerPlayingStyleService::behaviorAdjustPercent($player, 'attempt_cutback');
			$styleThroughBall = PlayerPlayingStyleService::behaviorAdjustPercent($player, 'attempt_through_ball');
			$styleLongBall = PlayerPlayingStyleService::behaviorAdjustPercent($player, 'attempt_long_ball');
		}

		// compute probabilities for target position (preselect so relationships can influence success)
		$pTarget[PLAYER_POSITION_GOALY] = $this->_passTargetProbPerPosition[$player->position][PLAYER_POSITION_GOALY];
		$pTarget[PLAYER_POSITION_DEFENCE] = $this->_passTargetProbPerPosition[$player->position][PLAYER_POSITION_DEFENCE];
		$pTarget[PLAYER_POSITION_STRIKER] = $this->_passTargetProbPerPosition[$player->position][PLAYER_POSITION_STRIKER];
		if ($player->team->longPasses) {
			$pTarget[PLAYER_POSITION_STRIKER] += 10;
		}
		$pTarget[PLAYER_POSITION_STRIKER] += (int) round($styleProgressivePass * 0.8);
		$pTarget[PLAYER_POSITION_MIDFIELD] = (int) ($pTarget[PLAYER_POSITION_MIDFIELD] ?? 0) + $styleSafePass;
		$pTarget[PLAYER_POSITION_DEFENCE] += (int) round($styleSafePass * 0.45);
		// Team behaviour alters the decision tree, never the player's base strength.
		if ($behavior['tempo'] === 'calm') {
			$pTarget[PLAYER_POSITION_DEFENCE] += 9;
			$pTarget[PLAYER_POSITION_MIDFIELD] = (int) ($pTarget[PLAYER_POSITION_MIDFIELD] ?? 0) + 12;
			$pTarget[PLAYER_POSITION_STRIKER] = max(0, $pTarget[PLAYER_POSITION_STRIKER] - 8);
		} elseif ($behavior['tempo'] === 'high') {
			$pTarget[PLAYER_POSITION_STRIKER] += 9;
		}
		if ($behavior['buildup_risk'] === 'safe') {
			$pTarget[PLAYER_POSITION_GOALY] += 5;
			$pTarget[PLAYER_POSITION_DEFENCE] += 13;
			$pTarget[PLAYER_POSITION_MIDFIELD] = (int) ($pTarget[PLAYER_POSITION_MIDFIELD] ?? 0) + 7;
			$pTarget[PLAYER_POSITION_STRIKER] = max(0, $pTarget[PLAYER_POSITION_STRIKER] - 13);
		} elseif ($behavior['buildup_risk'] === 'risky') {
			$pTarget[PLAYER_POSITION_STRIKER] += 15;
			$pTarget[PLAYER_POSITION_DEFENCE] = max(0, $pTarget[PLAYER_POSITION_DEFENCE] - 6);
		}
		if ((string) $player->team->tacticMid === 'short_passing') {
			$pTarget[PLAYER_POSITION_MIDFIELD] = isset($pTarget[PLAYER_POSITION_MIDFIELD])
				? $pTarget[PLAYER_POSITION_MIDFIELD] + 14 : 14;
			$pTarget[PLAYER_POSITION_DEFENCE] = max(0, $pTarget[PLAYER_POSITION_DEFENCE] - 5);
			$pTarget[PLAYER_POSITION_STRIKER] = max(0, $pTarget[PLAYER_POSITION_STRIKER] - 4);
		}
		if (in_array((string) $player->team->tacticAtt, array('wings', 'counter'), true)) {
			$pTarget[PLAYER_POSITION_STRIKER] += 8;
		}
		if ((string) $match->weatherType === 'rain') {
			$pTarget[PLAYER_POSITION_STRIKER] += 8;
			$pTarget[PLAYER_POSITION_DEFENCE] = max(0, $pTarget[PLAYER_POSITION_DEFENCE] - 4);
		}
		$offensiveInfluence = round(10 - $player->team->offensive * 0.2);
		$pTarget[PLAYER_POSITION_DEFENCE] = $pTarget[PLAYER_POSITION_DEFENCE] + $offensiveInfluence;
		if (!isset($pTarget[PLAYER_POSITION_MIDFIELD])) {
			$pTarget[PLAYER_POSITION_MIDFIELD] = 0;
		}
		$passerRole = strtoupper((string) $player->mainPosition);
		$passerZone = strtoupper((string) $match->zone);
		if (in_array(substr($passerZone, 0, 1), array('M', 'A'), true)) {
			if (in_array($passerRole, array('LM', 'RM', 'LA', 'RA', 'LS', 'RS'), true)) {
				$pTarget[PLAYER_POSITION_STRIKER] += 650;
			} elseif (in_array($passerRole, array('LV', 'RV', 'LAV', 'RAV'), true)) {
				$pTarget[PLAYER_POSITION_STRIKER] += 90;
			}
		}
		if (strtoupper((string) $player->mainPosition) === 'IV') {
			$ivTargetCap = !empty($player->team->longPasses) ? 8 : 3;
			$buildUpShift = max(0, $pTarget[PLAYER_POSITION_STRIKER] - $ivTargetCap);
			$pTarget[PLAYER_POSITION_STRIKER] = max(0, $pTarget[PLAYER_POSITION_STRIKER] - $buildUpShift);
			$pTarget[PLAYER_POSITION_MIDFIELD] += $buildUpShift;
		} elseif (strtoupper((string) $player->mainPosition) === 'DM' && $pTarget[PLAYER_POSITION_STRIKER] > 14) {
			$buildUpShift = $pTarget[PLAYER_POSITION_STRIKER] - 14;
			$pTarget[PLAYER_POSITION_STRIKER] -= $buildUpShift;
			$pTarget[PLAYER_POSITION_MIDFIELD] += $buildUpShift;
		}
		if (strtoupper((string) $player->mainPosition) === 'OM'
				&& in_array(substr(strtoupper((string) $match->zone), 0, 1), array('M', 'A'), true)) {
			$pTarget[PLAYER_POSITION_STRIKER] += 180;
		} elseif (strtoupper((string) $player->mainPosition) === 'ZM'
				&& in_array(substr(strtoupper((string) $match->zone), 0, 1), array('M', 'A'), true)) {
			$pTarget[PLAYER_POSITION_STRIKER] += 85;
		}
		$totalWithoutMidfield = $pTarget[PLAYER_POSITION_STRIKER] + $pTarget[PLAYER_POSITION_DEFENCE] + $pTarget[PLAYER_POSITION_GOALY];
		$pTarget[PLAYER_POSITION_MIDFIELD] += max(1, 100 - $totalWithoutMidfield - $pTarget[PLAYER_POSITION_MIDFIELD]);
		$targetPosition = $this->_selectWeightedKey($pTarget);
		$targetPlayer = $this->_selectTacticalPlayer($player->team, $targetPosition, $player, $match, 'pass');
		if (!($targetPlayer instanceof SimulationPlayer)) {
			return FALSE;
		}

		// pass success based on global attributes:
		// (Passen * 0.5) + (Passgenauigkeit * 0.3) + (Übersicht * 0.2)
		$catPassen = $this->getWeightedCategoryValue($player, 'passen', round(($player->getTotalStrength($this->_websoccer, $match) + $player->strengthTech) / 2));
		$passAccuracy = $this->getWeightedAttributeValue($player, 'passen', 'passgenauigkeit', $player->strengthTech);
		$vision = $this->getWeightedAttributeValue($player, 'passen', 'uebersicht', $player->strengthTech);
		$passSuccess = (int) round($catPassen * 0.5 + $passAccuracy * 0.3 + $vision * 0.2);
		$executionQuality = (int) round(($catPassen + $passAccuracy + $vision + (int) $player->strengthTech) / 4);
		// Fast/risky play only becomes safer for players who actually have the
		// technical and decision-making attributes to execute it.
		if ($behavior['buildup_risk'] === 'risky') {
			$passSuccess -= max(0, (int) ceil((72 - $executionQuality) / 11));
		}
		if ($behavior['tempo'] === 'high') {
			$passSuccess -= max(0, (int) ceil((68 - $executionQuality) / 16));
		}
		$pFailed[FALSE] = max(1, min(99, $passSuccess));

		// probability of failure increases if long passes are activated
		if ($player->team->longPasses) {
			$pFailed[FALSE] = round($pFailed[FALSE] * 0.7);
		}

		// more pass failures when midfield is outnumbered (e.g. 4-2-4 vs 4-5-1)
		if (class_exists('TacticalSystemService')) {
			$opponentTeam = SimulationHelper::getOpponentTeam($player, $match);
			$midfieldFailBonus = TacticalSystemService::getMidfieldPassFailBonus($player->team, $opponentTeam);
			$pFailed[FALSE] = max(5, min(95, $pFailed[FALSE] - $midfieldFailBonus));
		}
		if (class_exists('MatchSimulationDynamicsService')) {
			$opponentTeam = SimulationHelper::getOpponentTeam($player, $match);
			$zoneBlock = MatchSimulationDynamicsService::getZonePressBlockModifier($match, $player->team, $opponentTeam, 'pass');
			$pFailed[FALSE] = max(5, min(95, $pFailed[FALSE] - $zoneBlock));
		}

		$pFailed[TRUE] = 100 - $pFailed[FALSE];
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$adj = PlayerPlayingStyleService::probabilityAdjustPercent($player, 'pass_fail');
			$risk = PlayerPlayingStyleService::riskAdjustPercent($player, 'pass_turnover');
			$pFailed[FALSE] = max(1, min(99, $pFailed[FALSE] + $adj - $risk));
			$pFailed[TRUE] = 100 - $pFailed[FALSE];
		}
		if (class_exists('MatchWeatherImpact')) {
			MatchWeatherImpact::adjustPass($pFailed, $match);
		}
		if (class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled()) {
			$adj = PlayerConfidenceService::probabilityModifierPercent($player->confidenceEffective);
			$adj += PlayerConfidenceService::crisisPassFailExtra($player);
			$adj += PlayerConfidenceService::hotStreakPassBonus($player);
			$pFailed[FALSE] = max(1, min(99, $pFailed[FALSE] + $adj));
			$pFailed[TRUE] = 100 - $pFailed[FALSE];
		}

		// Mental factors: relationships + pressure/fear (subtle)
		if ($this->_mentalityEnabled() && $targetPlayer) {
			$adj = 0.0;
			$adj += -1.0 * $this->_relationAdjPctPoints($player, $targetPlayer);
			$adj += -0.35 * $this->_nervesAdjPctPoints($match, $player);
			$adj += -0.25 * $this->_fearAdjPctPoints($match, $player);
			$adj = $this->_mentalCapPctPoints($adj);
			$pFailed[FALSE] = max(1, min(99, (int) round($pFailed[FALSE] + $adj)));
			$pFailed[TRUE] = 100 - $pFailed[FALSE];
		}

		$match->tickerPassFlavor = $this->_detectPassFlavor($match, $player);
		$match->tickerAssistType = '';
		$passerMainPosition = strtoupper((string) $player->mainPosition);
		$targetMainPosition = strtoupper((string) $targetPlayer->mainPosition);
		$zoneBeforePass = strtoupper((string) $match->zone);
		$isWidePasser = in_array($passerMainPosition, array('LV', 'RV', 'LM', 'RM', 'LA', 'RA', 'LS', 'RS'), true);
		$isCentralTarget = (string) $targetPlayer->position === (string) PLAYER_POSITION_STRIKER
			|| in_array($targetMainPosition, array('ZM', 'OM', 'MS'), true);
		$isWideZone = strlen($zoneBeforePass) > 1 && in_array(substr($zoneBeforePass, 1, 1), array('L', 'R'), true);
		$isWingTactic = in_array(strtolower((string) $player->team->tacticAtt), array('wings', 'wing_play', 'wide_play'), true);
		$isWideBehavior = ($behavior['attacking_width'] === 'wide');
		$isNarrowBehavior = ($behavior['attacking_width'] === 'narrow');
		$zoneRowBeforePass = strlen($zoneBeforePass) > 0 ? substr($zoneBeforePass, 0, 1) : '';
		$isAttackingZone = $zoneRowBeforePass === 'A'
			|| ($zoneRowBeforePass === 'M' && ($isWidePasser || $isWideZone));
		if ((string) $player->position === (string) PLAYER_POSITION_GOALY
				&& (string) $targetPlayer->position === (string) PLAYER_POSITION_STRIKER
				&& !empty($player->team->longPasses)) {
			$match->tickerAssistType = 'goalkeeper_long_ball';
		} elseif ($isCentralTarget && $isAttackingZone && ($isWidePasser || $isWideZone || $isWingTactic || $isWideBehavior)) {
			$crossChance = 60 + (int) round(((int) $player->strengthTech - 50) * 0.35);
			$crossChance += $isWidePasser ? 20 : 0;
			$crossChance += $isWideZone ? 12 : 0;
			$crossChance += $isWingTactic ? 12 : 0;
			$crossChance += $isWideBehavior ? 12 : 0;
			$crossChance -= $isNarrowBehavior ? 10 : 0;
			$crossChance += $styleCross;
			$isFullbackPasser = in_array($passerMainPosition, array('LV', 'RV', 'LAV', 'RAV'), true);
			$minimumCrossChance = $isFullbackPasser ? 62 : 82;
			if (SimulationHelper::getMagicNumber(1, 100) <= max($minimumCrossChance, min(96, $crossChance))) {
				if (!empty($match->tickerShotCounter)) {
					$match->tickerAssistType = 'counter_cross';
				} else {
					$crossTypes = array(
						'cutback' => 30 + $styleCutback * 2,
						'cross_low' => 31 + (int) round($styleCutback * 0.5),
						'cross_high' => 38,
						'half_space_cross' => 18,
					);
					if (in_array($passerMainPosition, array('LV', 'RV', 'LAV', 'RAV'), true)
							&& ($isWingTactic || $isWideZone)) {
						$crossTypes['overlap_cross'] = 28;
					}
					$match->tickerAssistType = $this->_selectWeightedKey($crossTypes);
				}
			}
		} elseif ((string) $targetPlayer->position === (string) PLAYER_POSITION_STRIKER
				&& in_array($passerMainPosition, array('OM', 'ZM'), true)
				&& in_array($zoneRowBeforePass, array('M', 'A'), true)
				&& SimulationHelper::getMagicNumber(1, 100) <= min(98, ($passerMainPosition === 'OM' ? 84 : 66) + $styleThroughBall + ($isNarrowBehavior ? 8 : 0))) {
			$match->tickerAssistType = 'through_ball';
		} elseif (!empty($player->team->longPasses)
				|| ($styleLongBall > 0 && SimulationHelper::getMagicNumber(1, 100) <= $styleLongBall)) {
			$match->tickerAssistType = 'long_ball';
		}
		$isCrossPass = in_array((string) $match->tickerAssistType, array(
			'cross', 'cross_high', 'cross_low', 'cutback', 'half_space_cross',
			'counter_cross', 'overlap_cross'
		), true);
		$this->_maybeTreatmentPause($match, $player, $isCrossPass ? 'cross' : 'pass');
		if ($this->_resolveOffsideDecision($match, $player, $targetPlayer, $isCrossPass)) {
			$match->tickerPassFlavor = '';
			$match->tickerDribbleCreatedSpace = FALSE;
			$match->tickerAssistType = '';
			return FALSE;
		}
		$passFailed = SimulationHelper::selectItemFromProbabilities($pFailed) == TRUE;
		$match->discretePassResolution = null;
		if ($targetPlayer->position === PLAYER_POSITION_GOALY) {
			$match->discretePassResolution = DiscretePassResolver::keeperReturn($player, $targetPlayer,
				SimulationHelper::getOpponentTeam($player, $match), $passStartZone, $passFailed);
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record(
				$match,
				'passing',
				'pass_result',
				'triggered',
				'pass',
				$passFailed ? 'failed' : 'completed',
				'Die finale Passwahrscheinlichkeit wurde nach Attributen, Formation, Taktik, Wetter, Stil, Confidence und Mentalitaet aufgeloest.',
				array(
					'weights' => $pFailed,
					'false_key_means' => 'completed',
					'true_key_means' => 'failed',
					'passer_id' => (int) $player->id,
					'passer' => (string) $player->name,
					'target_id' => (int) $targetPlayer->id,
					'target' => (string) $targetPlayer->name,
					'target_position' => (int) $targetPosition,
					'match_behavior' => $behavior,
					'midfield_outnumbered_penalty' => isset($midfieldFailBonus) ? (int) $midfieldFailBonus : 0,
					'passer_instruction_tendency' => class_exists('TacticsV2Service') ? TacticsV2Service::tendency($player, 'pass') : 0.0,
				)
			);
		}
		if ($passFailed) {
			if (($match->discretePassResolution['outcome']??'')==='loose_ball') {
				return $this->_resolveLooseKeeperReturn($match,$player,$targetPlayer,$match->discretePassResolution);
			}
			$opponentTeam = SimulationHelper::getOpponentTeam($player, $match);
			$keeperSweep = false;
			$sweepOutcome = '';
			$interceptor = $match->discretePassResolution['interceptor'] ?? null;
			$zoneCode = strtoupper((string) $match->zone);
			$isFinalThirdPass = strlen($zoneCode) > 0 && substr($zoneCode, 0, 1) === 'A';
			// Older/resumed matches can temporarily have no persisted zone although
			// the pass is clearly aimed at an attacking player. Do not suppress the
			// dedicated keeper-sweep event solely because that presentation field
			// is empty.
			$isAttackingPass = $isFinalThirdPass && in_array((string) $match->tickerAssistType,
				array('through_ball', 'long_ball', 'cross', 'cross_high', 'cross_low',
					'half_space_cross', 'counter_cross', 'overlap_cross'), true);
		$isDepthTarget = $targetPlayer instanceof SimulationPlayer
				&& in_array((string) $targetPlayer->position, array((string) PLAYER_POSITION_STRIKER, (string) PLAYER_POSITION_MIDFIELD), true);
			$possibleSweeper = SimulationHelper::selectPlayer($opponentTeam, PLAYER_POSITION_GOALY, null);
			$sweepChance = 14;
			if ($possibleSweeper instanceof SimulationPlayer && class_exists('PlayerPlayingStyleService')) {
				$sweepChance += PlayerPlayingStyleService::behaviorAdjustPercent($possibleSweeper, 'sweep_attempt');
			}
			if ($player->position != PLAYER_POSITION_GOALY && $isAttackingPass && $isDepthTarget
					&& SimulationHelper::getMagicNumber(1, 100) <= min(38, $sweepChance)) {
				$interceptor = $possibleSweeper;
				$keeperSweep = $interceptor instanceof SimulationPlayer;
			}
			if (!$keeperSweep && !$interceptor) {
				$failPos = $this->_opponentPositions[$player->position];
				$interceptor = $this->_selectLogicalOpponent($opponentTeam, $failPos, $player, $match);
			}
			if (!($interceptor instanceof SimulationPlayer)) {
				$interceptor = SimulationHelper::selectPlayer($opponentTeam, PLAYER_POSITION_MIDFIELD, null);
			}
			if (!($interceptor instanceof SimulationPlayer)) {
				return FALSE;
			}
			// Book statistical pass failure independently of commentary. Decide
			// the physical restart while the original attacking chain is active.
			foreach ($this->_observers as $observer) {
				if (!($observer instanceof MatchReportSimulationObserver)) {
					$observer->onBallPassFailure($match, $player);
				}
			}
			if ($isCrossPass && !$keeperSweep) {
				$crossCornerPct = (string) $player->team->tacticAtt === 'wings' ? 19 : 14;
				if ($this->_maybeGoalLineRestartAfterDefensiveTouch($match, $player, $interceptor,
						'Flankenblock_zur_Ecke', $crossCornerPct,
						array('actor' => $player, 'receiver' => $targetPlayer, 'defender' => $interceptor))) {
					$match->tickerPassLongBall = FALSE;
					$match->tickerPassFlavor = '';
					$match->tickerDribbleCreatedSpace = FALSE;
					$match->tickerAssistType = '';
					return FALSE;
				}
			}
			$match->setPlayerWithBall($interceptor, $keeperSweep ? 'goalkeeper_sweep_assignment' : 'pass_interception');
			if ($match->discretePassResolution) {
				$match->previousZone = $passStartZone;
				$match->zone = $match->discretePassResolution['resolved_ball_zone'];
			}
			if ((int) ($match->tickerPressingChainTeamId ?? 0) > 0
					&& (int) $match->tickerPressingChainTeamId !== (int) $interceptor->team->id) {
				$match->tickerPressingChainTeamId = 0;
			}
			if (class_exists('StandardMatchEventService')) {
				if ($keeperSweep && class_exists('StandardMatchEventType')) {
					$sweepRoll = SimulationHelper::getMagicNumber(1, 100);
					$sweepOutcome = $sweepRoll <= 52 ? 'caught' : ($sweepRoll <= 76 ? 'punched' : 'cleared');
					$cover = $this->_selectLogicalOpponent($opponentTeam, PLAYER_POSITION_DEFENCE, $player, $match);
					StandardMatchEventService::recordSpecialEvent(
						$match,
						StandardMatchEventType::GOALKEEPER_SWEEP,
						$opponentTeam,
						array(
							'actor' => $interceptor,
							'goalkeeper' => $interceptor,
							'goalie' => $interceptor,
							'passer' => $player,
							'receiver' => $targetPlayer,
							'opponent' => $cover,
						),
						$sweepOutcome,
						array(
							'causes_turnover' => true,
							'is_key_event' => true,
							'through_ball' => (string) $match->tickerAssistType === 'through_ball',
							'assist_type' => (string) $match->tickerAssistType,
							'starts_attack' => true,
						),
						true,
						false
					);
				} else {
					StandardMatchEventService::recordPass($match, $player, $targetPlayer, $interceptor, false, $player->team->longPasses,$passStartZone);
				}
			}
			// Der Fehlpass gehört noch zur Angriffszone des Passgebers. Erst
			// danach wird der Ballbesitz und damit die Ausgangszone für die
			// folgende Szene gedreht.
			if (class_exists('MatchSimulationDynamicsService')) {
				MatchSimulationDynamicsService::onTurnover($match);
			}

			$match->tickerPassLongBall = $player->team->longPasses ? TRUE : FALSE;
			foreach ($this->_observers as $observer) {
				if ($observer instanceof MatchReportSimulationObserver) {
					$observer->onBallPassFailure($match, $player);
				}
			}
			if ($isCrossPass && in_array($sweepOutcome, array('punched', 'cleared'), true)) {
				$this->_prepareSecondBall($match, $player->team, $opponentTeam, 'cross', $sweepOutcome);
				if ($this->_playPreparedSecondBall($match, $player->team, $opponentTeam)) {
					$match->tickerPassLongBall = FALSE;
					$match->tickerPassFlavor = '';
					$match->tickerDribbleCreatedSpace = FALSE;
					$match->tickerAssistType = '';
					return FALSE;
				}
			}
			if ($keeperSweep && $interceptor instanceof SimulationPlayer) {
				$this->_maybeGoalkeeperMedical($match, $interceptor, 'sweep_collision', $targetPlayer);
			}
			$match->tickerPassLongBall = FALSE;
			$match->tickerPassFlavor = '';
			$match->tickerDribbleCreatedSpace = FALSE;
			$match->tickerAssistType = '';

			return FALSE;
		}

		$match->setPlayerWithBall($targetPlayer, 'completed_pass');
		if (class_exists('MatchSimulationDynamicsService')) {
			MatchSimulationDynamicsService::onSuccessfulPass($match, $player, $targetPosition, $targetPlayer);
		}
		if ($match->discretePassResolution) {
			$match->previousZone = $passStartZone;
			$match->zone = $match->discretePassResolution['resolved_ball_zone'];
		}
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::recordPass($match, $player, $targetPlayer, null, true, $player->team->longPasses,$passStartZone);
		}
		foreach ($this->_observers as $observer) {
			$observer->onBallPassSuccess($match, $player);
		}
		$sprintDefender = $this->_selectLogicalOpponent(
			SimulationHelper::getOpponentTeam($targetPlayer, $match),
			isset($this->_opponentPositions[$targetPlayer->position])
				? $this->_opponentPositions[$targetPlayer->position] : PLAYER_POSITION_DEFENCE,
			$targetPlayer,
			$match
		);
		$this->_maybeSprintDuelFromPass($match, $player, $targetPlayer, $sprintDefender, true, $isCrossPass, false);
		$match->tickerPassFlavor = '';
		return TRUE;
		} finally { PhysicalActionAudit::end($match,$auditId); }
	}

	/**
	 * Computes a tackle between the player with ball and an opponent player who will be picked by this implementation.
	 * Also triggers yellow/red cards, as well as injuries and penalties.
	 *
	 * @see ISimulationStrategy::tackle()
	 */
	public function tackle(SimulationMatch $match) {
		$auditId=PhysicalActionAudit::begin($match,'tackle');try {
		$player = $match->getPlayerWithBall();
		if (!($player instanceof SimulationPlayer)) {
			$player = $this->_restorePlayerWithBall($match);
			if (!($player instanceof SimulationPlayer)) {
				return FALSE;
			}
		}

		$opponentTeam = SimulationHelper::getOpponentTeam($player, $match);
		$targetPosition = $this->_opponentPositions[$player->position];
		// Keeper possession is distribution, not a generic attacking dribble.
		// Sweeper actions have their own explicitly resolved pass-interception path.
		if($player->position===PLAYER_POSITION_GOALY)return $this->passBall($match);
		$opponent = $this->_selectLogicalOpponent($opponentTeam, $targetPosition, $player, $match);
		if (!($opponent instanceof SimulationPlayer)) {
			if (class_exists('MatchSimulationTraceService')) {
				MatchSimulationTraceService::record(
					$match,
					'duel',
					'opponent_selection',
					'replaced',
					(string) $targetPosition,
					'passBall',
					'Fuer den Zweikampf wurde kein gueltiger Feldspieler gefunden; die Aktion wird durch einen Pass ersetzt.',
					array(
						'actor_id' => (int) $player->id,
						'actor_position' => (string) $player->position,
						'actor_main_position' => (string) $player->mainPosition,
					)
				);
			}
			return $this->passBall($match);
		}

		// Dribbling-Erfolg (Ballhalter) vs. Zweikampf-Erfolg (Verteidiger)
		$dribbleCategory = $this->getWeightedCategoryValue($player, 'dribbling', $player->strengthTech);
		$tempoCategory = $this->getWeightedCategoryValue($player, 'tempo', $player->strength);
		$technik = $this->getWeightedAttributeValue($player, 'dribbling', 'technik', $player->strengthTech);
		$dribbleScore = $dribbleCategory * 0.4 + $tempoCategory * 0.3 + $technik * 0.3;

		$defCategory = $this->getWeightedCategoryValue($opponent, 'defensive', $opponent->strength);
		$duel = $this->getWeightedAttributeValue($opponent, 'defensive', 'zweikampf', $opponent->strength);
		$physisCategory = $this->getWeightedCategoryValue($opponent, 'physis', $opponent->strengthStamina);
		$defScore = $defCategory * 0.5 + $duel * 0.3 + $physisCategory * 0.2;

		$diff = (int) round(MatchSimulationDynamicsService::effectiveQualityGap($dribbleScore - $defScore) * 0.72);
		if (class_exists('PlayerAttributeSimulationBridge')) {
			$diff += PlayerAttributeSimulationBridge::tackleDuelModifier($player, $opponent);
		}
		if (class_exists('TacticalSystemService')) {
			$diff -= TacticalSystemService::getMidfieldTackleBonus($player->team, $opponentTeam);
		}
		$pWin[TRUE] = max(1, min(50 + $diff, 99));
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$pWin[TRUE] = max(1, min(99, $pWin[TRUE] + PlayerPlayingStyleService::probabilityAdjustPercent($player, 'tackle_win')));
			$pWin[TRUE] = max(1, min(99, $pWin[TRUE] - PlayerPlayingStyleService::probabilityAdjustPercent($opponent, 'tackle_lose')));
		}
		$pWin[FALSE] = 100 - $pWin[TRUE];
		if (class_exists('MatchWeatherImpact')) {
			MatchWeatherImpact::adjustDribbleTackle($pWin, $match);
		}
		if (class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled()) {
			$a = PlayerConfidenceService::probabilityModifierPercent($player->confidenceEffective);
			$d = PlayerConfidenceService::probabilityModifierPercent($opponent->confidenceEffective);
			$pWin[TRUE] = max(1, min(99, $pWin[TRUE] + $a - $d));
			$pWin[FALSE] = 100 - $pWin[TRUE];
		}

		$result = SimulationHelper::selectItemFromProbabilities($pWin);
		$match->tickerDribbleCreatedSpace = $result == TRUE
			&& $technik >= 55
			&& SimulationHelper::getMagicNumber(1, 100) <= max(5, min(20, (int) round(($technik - 35) / 3)));
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::recordDuel(
				$match,
				($result) ? $player : $opponent,
				($result) ? $opponent : $player,
				!$result
			);
		}

		foreach ($this->_observers as $observer) {
			$observer->onAfterTackle($match, ($result) ? $player : $opponent, ($result) ? $opponent : $player);
		}

		// player can keep the ball.
		if ($result == TRUE) {
			$foulPct = 22;
			try {
				$foulPct = (int) getConfig('sim_card_foul_check_pct', 22);
			} catch (Exception $e) {
				$foulPct = 22;
			}
			// Older installations stored 0 because this setting was previously unused.
			if ($foulPct <= 0) {
				$foulPct = 22;
			}
			$styleFoulRisk = 0;
			$styleCardRisk = 0;
			if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
				// In diesem Zweig hat der Ballhalter das Dribbling gewonnen; der
				// gegnerische Zweikämpfer verursacht den möglichen Regelverstoß.
				$styleFoulRisk = PlayerPlayingStyleService::riskAdjustPercent($opponent, 'foul');
						$styleCardRisk = PlayerPlayingStyleService::riskAdjustPercent($opponent, 'card');
				$foulPct += $styleFoulRisk;
			}
			$physicalityMoodPct = $this->_matchPhysicalityMoodPct($match);
			$disciplineMoodPct = $this->_matchDisciplineMoodPct($match);
			$foulPct = (int) round($foulPct * $physicalityMoodPct / 100);
			$foulFloor = $physicalityMoodPct <= 72 ? 4 : ($physicalityMoodPct <= 90 ? 6 : 8);
			$foulPct = max($foulFloor, min(40, $foulPct));

			$cardsProbPct = 65;
			try {
				$cardsProbPct = (int) getConfig('sim_cardsprobability');
			} catch (Exception $e) {
				$cardsProbPct = 65;
			}
			if ($cardsProbPct < 40) {
				$cardsProbPct = 40;
			}
			if ($cardsProbPct > 100) {
				$cardsProbPct = 100;
			}

			// Karten nach gewonnenem Zweikampf (realistisch, aber nicht null)
			$pTackle['yellow'] = (int) round(max(5, min(22, round((100 - $opponent->strengthTech) / 3)))
				* $cardsProbPct / 100);
			$pTackle['yellow'] = (int) round($pTackle['yellow'] * $disciplineMoodPct / 100);

			if ($opponent->yellowCards > 0) {
				$pTackle['yellow'] = (int) round($pTackle['yellow'] / 12);
			}

			$pTackle['red'] = 2;
			if ($pTackle['yellow'] > 16) {
				$pTackle['red'] = 3;
			}
			if ($styleCardRisk > 0) {
				$pTackle['yellow'] += max(1, (int) round($styleCardRisk * 0.75));
				$pTackle['red'] += (int) floor($styleCardRisk / 5);
			}
			$pTackle['fair'] = max(1, 100 - (int) $pTackle['yellow'] - (int) $pTackle['red']);

			if (class_exists('RefereeSimulationBridge')) {
				RefereeSimulationBridge::adjustTackleCardProbabilities($pTackle, $match, $opponent);
			}
			$redScale = $this->_simCfgInt('sim_red_card_scale_pct', '20', 0, 100);
			$scaledRed = ((int) $pTackle['red']) * $redScale;
			$pTackle['red'] = (int) floor($scaledRed / 100);
			if (($scaledRed % 100) > 0
					&& SimulationHelper::getMagicNumber(1, 100) <= ($scaledRed % 100)) {
				$pTackle['red']++;
			}

			$maxCards = max(0, (int) getConfig('sim_max_cards_per_match', 0));
			if ($maxCards > 0 && (int) $match->cardsEmittedThisMatch >= $maxCards) {
				$pTackle['yellow'] = 0;
				$pTackle['red'] = 0;
			}
			$cardTotal = (int) $pTackle['yellow'] + (int) $pTackle['red'];
			if ($cardTotal > $foulPct) {
				$scale = $foulPct / $cardTotal;
				$pTackle['yellow'] = (int) floor($pTackle['yellow'] * $scale);
				$pTackle['red'] = (int) floor($pTackle['red'] * $scale);
				$cardTotal = (int) $pTackle['yellow'] + (int) $pTackle['red'];
			}
			$pTackle['foul'] = max(0, $foulPct - $cardTotal);
			$pTackle['fair'] = max(1, 100 - $foulPct);

			$physicalContact=null;
			if ((int)getConfig('sim_physical_contact_v21',0)===1) {
				$physicalContact=PhysicalContactResolution::sample($match,$player,$opponent,$foulPct);
				$tackled=$physicalContact['adjudication']['card'];
				$incident=array('outcome'=>$tackled,'flavor'=>'');
			} else {
				$tackled = SimulationHelper::selectItemFromProbabilities($pTackle);
				$incident = $this->_simulateDisciplineIncident($match, $tackled, $maxCards > 0 && (int) $match->cardsEmittedThisMatch >= $maxCards);
			}
			if (!empty($incident['outcome'])) {
				$tackled = (string) $incident['outcome'];
			}
			$match->decisionIncident=array();
			if(in_array($tackled,array('foul','yellow','red'),true))
				MatchIncidentService::begin($match,$player,$opponent,$tackled,(string)($incident['flavor']??''),$physicalContact);
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::record(
					$match,
					'discipline',
					'foul_card_roll',
					$tackled === 'fair' ? 'suppressed' : 'triggered',
					'foul_or_card',
					(string) $tackled,
					$tackled === 'fair'
						? 'Der Zweikampf blieb nach Foul- und Kartenpruefung fair.'
						: 'Die Foul- und Kartenpruefung hat einen Regelverstoss ausgeloest.',
					array(
						'weights' => $pTackle,
						'foul_limit_pct' => $foulPct,
						'playstyle_foul_risk_pct' => $styleFoulRisk,
						'playstyle_card_risk_pct' => $styleCardRisk,
						'card_probability_setting_pct' => $cardsProbPct,
						'physicality_mood_pct' => $physicalityMoodPct,
						'discipline_mood_pct' => $disciplineMoodPct,
						'offender_id' => (int) $opponent->id,
						'offender' => (string) $opponent->name,
						'fouled_id' => (int) $player->id,
						'fouled' => (string) $player->name,
					)
				);
			}
			if ($tackled == 'fair') {
				$sprintRollPct = 2.0;
				if (class_exists('InjuriesDataService')) {
					$sprintRollPct = InjuriesDataService::getConfigOrDefaultFloat('injury_match_noncontact_sprint_roll_pct', 2.0);
					$sprintRollPct = min($sprintRollPct,
						InjuriesDataService::getConfigOrDefaultFloat('injury_match_noncontact_sprint_roll_cap_pct', 2.5));
				}
				if (SimulationHelper::getMagicNumber(1, 100) <= $sprintRollPct) {
					$sprintOutcome = $this->_tryMatchPlayerInjury($match, $player, 'noncontact_sprint');
					$this->_applyMatchInjuryOutcome($match, $player, $sprintOutcome);
				}
			}
			if ($tackled == 'yellow' || $tackled == 'red' || $tackled == 'foul') {
				$injuryOutcome = $this->_tryMatchPlayerInjury($match, $player, 'contact');
				$injured = !empty($injuryOutcome['injured']);
				$blockedMatches = (int) ($injuryOutcome['blockedMatches'] ?? 0);
				if (!$injured) {
					$this->_maybeTreatmentPause($match, $player, 'foul', $opponent);
				}
				if ($tackled === 'foul') {
					$opponent->setFoulsCommitted($opponent->getFoulsCommitted() + 1);
					$player->setFoulsSuffered($player->getFoulsSuffered() + 1);
					// The restart is intentionally published only after the final
					// penalty/VAR decision below. Publishing it here used to create a
					// "Freistoss" ticker event before the same foul became a penalty.
				} else {
					$match->cardsEmittedThisMatch++;
				}
				$blockedMatchesRedCard = 0;
				$match->tickerCardFlavor = (string) ($incident['flavor'] ?? '');
				if ($tackled == 'yellow') {
					// A tactical foul is only valid while stopping an actual counter.
					if ($match->tickerCardFlavor === '' && !empty($match->tickerShotCounter)) {
						$match->tickerCardFlavor = 'taktikfoul';
					}
				} elseif ($tackled == 'red') {
					$isVarRedCard = class_exists('LivetickerVarReviewHelper')
						&& LivetickerVarReviewHelper::reviewRedCardDecision($match);
					// Keep the physical offence; VAR confirmation is separate provenance.
					$maxMatchesBlocked = max(0, (int) getConfig('sim_maxmatches_blocked'));
					$blockedMatchesRedCard = $maxMatchesBlocked > 0
						? SimulationHelper::getMagicNumber(1, $maxMatchesBlocked)
						: 0;
				}
				if (class_exists('MatchSimulationTraceService', false) && $tackled !== 'foul') {
					MatchSimulationTraceService::record(
						$match,
						'discipline',
						'card_cause',
						'triggered',
						(string) $tackled,
						$match->tickerCardFlavor !== '' ? (string) $match->tickerCardFlavor : 'foul_card',
						'Die Kartenkategorie wurde aus der simulierten Ursache abgeleitet.'
					);
				}

				foreach ($this->_observers as $observer) {
					if ($tackled == 'yellow') {
						$observer->onYellowCard($match, $opponent);
					} elseif ($tackled == 'red') {
						$observer->onRedCard($match, $opponent, $blockedMatchesRedCard);
					}

					if ($injured) {
						$previousCause = (string) $match->tickerTreatmentCause;
						$previousState = (string) $match->tickerTreatmentState;
						$previousCategory = (string) $match->tickerTreatmentCategory;
						$previousMechanism = (string) $match->tickerTreatmentMechanism;
						$previousBodyZone = (string) $match->tickerTreatmentBodyZone;
						$previousContactType = (string) $match->tickerTreatmentContactType;
						$previousImpactSeverity = (int) $match->tickerTreatmentImpactSeverity;
						$medicalContext = (array) ($injuryOutcome['medical_context'] ?? array());
						$match->tickerTreatmentCause = (string) ($injuryOutcome['cause'] ?? 'foul');
						$match->tickerTreatmentState = 'sub_required';
						$match->tickerTreatmentCategory = 'Verletzung_Auswechslung_noetig';
						$this->_applyMedicalContextToMatch($match, $medicalContext);
						$match->tickerInjuryPriorMedicalEvents = $this->_medicalHistoryForPlayer($match, $player);
						$observer->onInjury($match, $player, $blockedMatches);
						$match->tickerTreatmentCause = $previousCause;
						$match->tickerTreatmentState = $previousState;
						$match->tickerTreatmentCategory = $previousCategory;
						$match->tickerTreatmentMechanism = $previousMechanism;
						$match->tickerTreatmentBodyZone = $previousBodyZone;
						$match->tickerTreatmentContactType = $previousContactType;
						$match->tickerTreatmentImpactSeverity = $previousImpactSeverity;
						$match->tickerInjuryPriorMedicalEvents = array();
						$match->setPlayerWithBall(SimulationHelper::selectPlayer($player->team, PLAYER_POSITION_MIDFIELD), 'injury_restart_replacement');
					}
				}
				$match->tickerCardFlavor = '';
				$advantageReturned = false;
				if ($tackled !== 'red') {
					$advantageGoal = $this->_tryAdvantageContinuation($match, $player, $opponent);
					if ($advantageGoal) {
						return TRUE;
					}
					$advantageReturned = !empty($match->tickerAdvantagePendingRestart);
				}

				$penaltyAwarded = FALSE;
				// A foul on a striker can be inside the box; otherwise play restarts with a free kick.
				if ($physicalContact!==null || $player->position == PLAYER_POSITION_STRIKER) {
					$pPenalty[TRUE] = $this->_simCfgInt('sim_penalty_area_foul_pct', '17', 5, 35);
					$pPenalty[FALSE] = 100 - $pPenalty[TRUE];
					if (class_exists('RefereeSimulationBridge')) {
						RefereeSimulationBridge::adjustPenaltyAfterCardFoul($pPenalty, $match);
					}
					$fieldPenalty = $physicalContact!==null ? $physicalContact['location']['inside_penalty_area']
						: (bool) SimulationHelper::selectItemFromProbabilities($pPenalty);
					if($physicalContact===null)$fieldPenalty=$fieldPenalty && substr(strtoupper((string)$match->zone),0,1)==='A';
					$isPenalty = $fieldPenalty;
					if($match->decisionIncident) {
						$match->decisionIncident['original_decision']=$fieldPenalty?'penalty':'free_kick';
						$match->decisionIncident['penalty_area_fact']=(bool)$fieldPenalty;
						$match->decisionIncident['final_decision']=$fieldPenalty?'penalty':'free_kick';
						$match->decisionIncident['restart']=$fieldPenalty?'penalty':'free_kick';
						$match->decisionIncident['location_source']=$physicalContact!==null
							?'discrete_action_subregion_before_adjudication':'legacy_area_resolution_not_player_coordinates';
					}
					$penaltyReview = '';
					$penaltyVarDecision = array();
					if (!$advantageReturned && class_exists('LivetickerVarReviewHelper')) {
						$penaltyVarDecision = LivetickerVarReviewHelper::reviewPenaltyDecision($match, $fieldPenalty);
						$isPenalty = !empty($penaltyVarDecision['penalty']);
						$penaltyReview = (string) ($penaltyVarDecision['flavor'] ?? '');
					} elseif ($advantageReturned && $isPenalty) {
						$penaltyReview = 'nach_vorteil';
					}
					if (class_exists('MatchSimulationTraceService', false)) {
						MatchSimulationTraceService::record(
							$match,
							'standards',
							'penalty_or_free_kick',
							$isPenalty ? 'triggered' : 'replaced',
							'penalty',
							$isPenalty ? 'penalty' : 'free_kick',
							$isPenalty ? 'Das Foul wurde nach Feld- und gegebenenfalls VAR-Entscheidung als Strafraumfoul gewertet.' : 'Die finale Regelentscheidung fuehrt zum Freistoss.',
							array(
								'weights' => $pPenalty,
								'fouled_player' => (string) $player->name,
								'field_penalty' => $fieldPenalty,
								'final_penalty' => $isPenalty,
								'var_reviewed' => !empty($penaltyVarDecision['reviewed']),
								'var_changed' => !empty($penaltyVarDecision['changed']),
							)
						);
					}
					$varPenaltyDecisionEmitted = false;
					$varPenaltyCardOutcome = 'none';
					if (!$advantageReturned && !empty($penaltyVarDecision['reviewed'])) {
						$varReason = (string) ($penaltyVarDecision['reason'] ?? 'foul');
						$varDecision = (string) ($penaltyVarDecision['decision'] ?? ($isPenalty ? 'penalty' : 'no_penalty'));
						$varPenaltyCardOutcome = $varDecision === 'penalty'
							? $this->_resolveVarPenaltyCardOutcome($match, $opponent, $varReason, $tackled)
							: 'none';
						foreach ($this->_observers as $observer) {
							if (method_exists($observer, 'onVarPenaltyReview')) {
								$observer->onVarPenaltyReview($match, $player, $opponent, $varReason);
							}
						}
						$skipVarPenaltyDecisionText = $varDecision === 'penalty' && $varPenaltyCardOutcome === 'existing_card';
						if (!$skipVarPenaltyDecisionText) {
							foreach ($this->_observers as $observer) {
								if (method_exists($observer, 'onVarPenaltyDecision')) {
									$varPenaltyDecisionEmitted = (bool) $observer->onVarPenaltyDecision(
										$match,
										$player,
										$opponent,
										$varReason,
										$varDecision,
										$varPenaltyCardOutcome
									) || $varPenaltyDecisionEmitted;
								}
							}
						}
						if ($varDecision === 'penalty' && $tackled === 'foul'
								&& in_array($varPenaltyCardOutcome, array('yellow', 'second_yellow', 'red'), true)) {
							$this->_applyVarPenaltyCardOutcome($match, $opponent, $player, $varPenaltyCardOutcome);
						}
					}
					if (!$advantageReturned
							&& $fieldPenalty
							&& !$isPenalty
							&& !empty($penaltyVarDecision['reviewed'])
							&& !empty($penaltyVarDecision['changed'])
							&& !$varPenaltyDecisionEmitted) {
						$varReason = (string) ($penaltyVarDecision['reason'] ?? 'foul');
						if (class_exists('StandardMatchEventService')) {
							StandardMatchEventService::recordSpecialEvent(
								$match,
								StandardMatchEventType::VAR_REVIEW,
								$player->team,
								array(
									'actor' => $player,
									'fouled' => $player,
									'offender' => $opponent,
									'opponent' => $opponent,
								),
								'no_penalty',
								array(
									'var_reason' => $varReason,
									'var_result' => 'overturned',
									'var_decision' => 'no_penalty',
									'field_decision' => 'penalty',
								),
								false,
								false
							);
						}
						foreach ($this->_observers as $observer) {
							if (method_exists($observer, 'onVarPenaltyWithdrawn')) {
								$observer->onVarPenaltyWithdrawn($match, $player, $opponent, $varReason);
							}
						}
					}
					if ($isPenalty) {
						$this->foulPenalty($match, $player->team, $penaltyReview, $player, $opponent);
						$penaltyAwarded = TRUE;
					}
				}

				if (!$penaltyAwarded) {
					if($match->decisionIncident) {
						$match->decisionIncident['final_decision']='free_kick';$match->decisionIncident['restart']='free_kick';
					}
					// This is now known to be a genuine free kick. Do not emit this
					// event before the penalty decision, otherwise a penalty can be
					// accompanied by a contradictory free-kick message.
					if ($tackled === 'foul') {
						if (class_exists('StandardMatchEventService')) {
							StandardMatchEventService::recordSpecialEvent(
								$match,
								class_exists('StandardMatchEventType') ? StandardMatchEventType::FOUL : 'foul',
								$opponent->team,
								array('actor' => $opponent, 'fouled' => $player, 'opponent' => $player),
								'free_kick',
								array('foul' => true, 'discipline_outcome' => 'foul'),
								false,
								true
							);
						}
						foreach ($this->_observers as $observer) {
							if (method_exists($observer, 'onFoul')) {
								$observer->onFoul($match, $opponent, $player);
							}
						}
					}

					// select player who will shoot
					$leftSide = (SimulationHelper::getMagicNumber(0, 1) === 0);
					$fkPreferred = $leftSide ? $player->team->freeKickLeftPlayer : $player->team->freeKickRightPlayer;
					$fkSelectionSource = $leftSide ? 'configured_left' : 'configured_right';
					if ($this->_isActiveTeamPlayer($player->team, $fkPreferred)) {
						$freeKickScorer = $fkPreferred;
					} else if ($this->_isActiveTeamPlayer($player->team, $player->team->freeKickPlayer)) {
						$freeKickScorer = $player->team->freeKickPlayer;
						$fkSelectionSource = 'configured_general';
					} else {
						$freeKickScorer = SimulationHelper::selectPlayer($player->team, PLAYER_POSITION_MIDFIELD);
						$fkSelectionSource = 'formation_fallback';
					}

					$opponentTeam = SimulationHelper::getOpponentTeam($freeKickScorer, $match);
					// Distance misconduct only exists once a real free kick has been awarded.
					$maxCards = max(0, (int) getConfig('sim_max_cards_per_match', 0));
					if (($maxCards < 1 || (int) $match->cardsEmittedThisMatch < $maxCards)
							&& SimulationHelper::getMagicNumber(1, 100) <= 3) {
						$distanceOffender = SimulationHelper::selectPlayer($opponentTeam, PLAYER_POSITION_DEFENCE, null);
						if ($distanceOffender instanceof SimulationPlayer) {
							$restartIncident=$match->decisionIncident;
							MatchIncidentService::distanceMisconduct($match,$distanceOffender,$freeKickScorer);
							$match->tickerCardFlavor = 'abstand';
							$match->cardsEmittedThisMatch++;
							if (class_exists('MatchSimulationTraceService', false)) {
								MatchSimulationTraceService::record($match, 'discipline', 'free_kick_distance_incident', 'triggered',
									'free_kick', 'abstand', 'Der Spieler haelt bei einem realen Freistoss den vorgeschriebenen Abstand nicht ein.',
									array('offender_id' => (int) $distanceOffender->id, 'offender' => (string) $distanceOffender->name));
							}
							foreach ($this->_observers as $observer) {
								$observer->onYellowCard($match, $distanceOffender);
							}
							$match->tickerCardFlavor = '';
							$match->decisionIncident=$restartIncident;
						}
					}
					// get goaly influence
					$goaly = SimulationHelper::selectPlayer($opponentTeam, PLAYER_POSITION_GOALY, null);
					$goalyInfluence = (int)getConfig('sim_goaly_influence');
					$shootReduction = round($goaly->getTotalStrength($this->_websoccer, $match) * $goalyInfluence/100);

					$match->tickerFreeKickAssistGoal = FALSE;
					$match->tickerFreeKickAssistScorer = null;
					$match->tickerFreeKickTarget = null;
					$match->tickerFreeKickDefender = null;
					$match->tickerGoalyRushConcededGoal = FALSE;
					$match->tickerGoalyRushConcededDistanceM = 0;
					$isTrailingLate = ((int) $match->minute >= 88 && (int) $freeKickScorer->team->getGoals() < (int) $opponentTeam->getGoals());
					$goalDiff = max(0, (int) $opponentTeam->getGoals() - (int) $freeKickScorer->team->getGoals());
					// Only fouls in a realistic shooting position become direct attempts.
					$directChance = $this->_simCfgInt('sim_direct_free_kick_position_pct', '24', 5, 55);
					if ($player->position == PLAYER_POSITION_STRIKER) {
						$directChance += 7;
					}
					if ((string) $freeKickScorer->team->tacticAtt === 'wings') {
						$directChance -= 5;
					}
					if ($isTrailingLate) {
						$directChance -= 8;
					}
					$directChance += (int) round(((int) $freeKickScorer->strengthTech - 55) / 12);
					$directChance = max(5, min(55, $directChance));
					$useIndirectFk = SimulationHelper::getMagicNumber(1, 100) > $directChance;
					$fkScoringPlayer = $freeKickScorer;
					$fkTargetPlayer = null;
					$fkDefender = SimulationHelper::selectPlayer($opponentTeam, PLAYER_POSITION_DEFENCE, null);
					$deliveryOutcome = '';
					$deliveryReachedTarget = true;

					if ($useIndirectFk) {
						$targetPosRoll = SimulationHelper::getMagicNumber(1, 100);
						$targetPos = PLAYER_POSITION_STRIKER;
						if ($targetPosRoll <= 25) {
							$targetPos = PLAYER_POSITION_MIDFIELD;
						} elseif ($targetPosRoll <= 32) {
							$targetPos = PLAYER_POSITION_DEFENCE;
						}
						$fkTargetPlayer = SimulationHelper::selectPlayer($freeKickScorer->team, $targetPos, $freeKickScorer);
						if ($fkTargetPlayer === null) {
							$fkTargetPlayer = SimulationHelper::selectPlayer($freeKickScorer->team, PLAYER_POSITION_STRIKER, $freeKickScorer);
						}
						if ($fkTargetPlayer === null) {
							$fkTargetPlayer = SimulationHelper::selectPlayer($freeKickScorer->team, PLAYER_POSITION_MIDFIELD, $freeKickScorer);
						}
						// A goalkeeper only joins when one or two goals behind. At three or
						// more down, an additional goal has no sporting upside and used to
						// create implausible automatic empty-net counters.
						if ($isTrailingLate && $goalDiff <= 2) {
							$gkJoinChance = 10 + max(0, ((int) $match->minute - 90) * 3) + ($goalDiff === 2 ? 3 : 0);
							$gkJoinChance = max(0, min(28, $gkJoinChance));
							$gkJoinScale = $this->_simCfgInt('sim_goalkeeper_rush_frequency_pct', '45', 0, 100);
							$gkJoinChance = (int) round($gkJoinChance * $gkJoinScale / 100);
							if (SimulationHelper::getMagicNumber(1, 100) <= $gkJoinChance) {
								$attGoaly = SimulationHelper::selectPlayer($freeKickScorer->team, PLAYER_POSITION_GOALY, null);
								if ($attGoaly !== null) {
									$fkTargetPlayer = $attGoaly;
									$match->tickerGoalyRushSetPiece = TRUE;
									$match->tickerGoalyRushName = (string) $attGoaly->name;
								}
							}
						}
						if ($fkTargetPlayer !== null) {
							$fkScoringPlayer = $fkTargetPlayer;
							$match->tickerFreeKickTarget = $fkTargetPlayer;
							$match->tickerFreeKickDefender = $fkDefender;
							$quickRestartPct = $this->_simCfgInt('sim_quick_free_kick_pct', '14', 0, 45);
							if (empty($match->tickerGoalyRushSetPiece)
									&& SimulationHelper::getMagicNumber(1, 100) <= $quickRestartPct) {
								if (class_exists('MatchSimulationTraceService', false)) {
									MatchSimulationTraceService::record(
										$match,
										'standards',
										'quick_free_kick',
										'triggered',
										'indirect_free_kick',
										'quick_restart',
										'Der Freistoss wurde schnell ausgefuehrt; die anschliessende Aktion wird separat aufgeloest.',
										array(
											'taker_id' => (int) $freeKickScorer->id,
											'taker' => (string) $freeKickScorer->name,
											'target_id' => (int) $fkTargetPlayer->id,
											'target' => (string) $fkTargetPlayer->name,
											'visibility_pct' => $quickRestartPct,
										)
									);
								}
								foreach ($this->_observers as $observer) {
									if (method_exists($observer, 'onQuickFreeKick')) {
										$observer->onQuickFreeKick($match, $freeKickScorer, $fkTargetPlayer);
									}
								}
							}
							$offsidePct = $this->_offsideProbability($match, $freeKickScorer, $fkTargetPlayer, false, 'free_kick');
							if (SimulationHelper::getMagicNumber(1, 100) <= $offsidePct) {
								$deliveryReachedTarget = false;
								$deliveryOutcome = 'offside';
							} else {
								$deliverySuccessPct = 42
									+ (int) round(((int) $freeKickScorer->strengthTech - 55) * 0.22)
									+ (int) round(($fkTargetPlayer->strength - 55) * 0.10);
								$deliverySuccessPct = max(28, min(62, $deliverySuccessPct));
								$deliveryReachedTarget = SimulationHelper::getMagicNumber(1, 100) <= $deliverySuccessPct;
							}
							if (!$deliveryReachedTarget && $deliveryOutcome === '') {
								$deliveryOutcome = $this->_selectWeightedKey(array(
									'cleared' => 38,
									'caught' => 24,
									'punched' => 18,
									'intercepted' => 20,
								));
							} else {
								if ($deliveryReachedTarget) {
									$match->tickerFreeKickAssistGoal = TRUE;
									$match->tickerFreeKickAssistScorer = $fkTargetPlayer;
								}
							}
						}
					}

					// do not consider position dependent shoot strength here
					$shootStrength = $fkScoringPlayer->getTotalStrength($this->_websoccer, $match);
					if ($useIndirectFk) {
						$shootStrength += 4;
					}

					// Most fouls are ordinary restarts; direct free-kick goals stay rare.
					$freeKickFactor = $useIndirectFk ? 0.12 : 0.13;
					$freeKickCap = $useIndirectFk ? 7 : 8;
					$pGoal[TRUE] = max(1, min((int) round(($shootStrength - $shootReduction + 0.15*($freeKickScorer->preparedSkill('standard_freekick',(int)$freeKickScorer->standardFreekick)-50)) * $freeKickFactor), $freeKickCap));
					$setPieceBoost = isset($freeKickScorer->team->trainingStandardsBoostPct) ? (float) $freeKickScorer->team->trainingStandardsBoostPct : 0.0;
					if ($setPieceBoost > 0.0 && SimulationHelper::getMagicNumber(1, 100) <= 20) {
						$pGoal[TRUE] = (int) round($pGoal[TRUE] * (1.0 + ($setPieceBoost / 100.0)));
					}
					if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
						$pGoal[TRUE] = max(1, min(99, $pGoal[TRUE] + PlayerPlayingStyleService::probabilityAdjustPercent($freeKickScorer, 'fk')));
					}
					$pGoal[TRUE] = max(1, min(95, (int) $pGoal[TRUE]));
					$pGoal[FALSE] = 100 - $pGoal[TRUE];

					$freeKickResult = $deliveryReachedTarget
						? SimulationHelper::selectItemFromProbabilities($pGoal)
						: FALSE;
					if (class_exists('MatchSimulationTraceService', false)) {
						MatchSimulationTraceService::record(
							$match,
							'standards',
							'free_kick_result',
							'triggered',
							$useIndirectFk ? 'indirect_free_kick' : 'direct_free_kick',
							$freeKickResult ? 'goal' : ($deliveryOutcome !== '' ? $deliveryOutcome : 'missed'),
							$deliveryOutcome !== ''
								? 'Die indirekte Freistoss-Hereingabe wurde vor einem Abschluss verteidigt.'
								: 'Der Freistoss wurde mit den finalen Abschlusswerten aufgeloest.',
							array(
								'weights' => $pGoal,
								'shooter_id' => (int) $freeKickScorer->id,
								'shooter' => (string) $freeKickScorer->name,
								'shooter_position' => (string) $freeKickScorer->mainPosition,
								'taker_selection' => $fkSelectionSource,
								'side' => $leftSide ? 'left' : 'right',
								'goalkeeper_id' => (int) $goaly->id,
								'goalkeeper' => (string) $goaly->name,
								'goalkeeper_position' => (string) $goaly->mainPosition,
								'target_id' => $fkScoringPlayer instanceof SimulationPlayer ? (int) $fkScoringPlayer->id : 0,
								'target' => $fkScoringPlayer instanceof SimulationPlayer ? (string) $fkScoringPlayer->name : '',
								'target_position' => $fkScoringPlayer instanceof SimulationPlayer ? (string) $fkScoringPlayer->mainPosition : '',
								'indirect' => (bool) $useIndirectFk,
								'delivery_reached_target' => (bool) $deliveryReachedTarget,
								'delivery_outcome' => (string) $deliveryOutcome,
								'training_boost_pct' => $setPieceBoost,
							)
						);
					}
					// Set free kick variant only after the result exists. This
					// avoids carrying a stale outcome from a previous action.
					$match->tickerFramePart = '';
					$match->tickerFreeKickFlavor = $deliveryOutcome !== ''
						? 'delivery_' . $deliveryOutcome
						: ($advantageReturned ? 'nach_vorteil' : '');
					if ($deliveryOutcome === '' && !$advantageReturned && $freeKickResult) {
						$fkFlavorRoll = SimulationHelper::getMagicNumber(1, 100);
						if (!$useIndirectFk && $fkFlavorRoll <= 10) {
							$match->tickerFreeKickFlavor = 'idea';
						} elseif (!$useIndirectFk && $fkFlavorRoll <= 35) {
							$match->tickerFreeKickFlavor = 'per_direkt';
						} elseif (!$useIndirectFk && $fkFlavorRoll <= 50) {
							$match->tickerFreeKickFlavor = 'mauer_um';
						}
					} elseif ($deliveryOutcome === '' && !$advantageReturned) {
						$fkOutcomeRoll = SimulationHelper::getMagicNumber(1, 100);
						if (!$useIndirectFk && $fkOutcomeRoll <= 24) {
							$match->tickerFreeKickFlavor = 'wall';
						} elseif ($fkOutcomeRoll <= ($useIndirectFk ? 38 : 46)) {
							$match->tickerFreeKickFlavor = 'saved';
						} elseif ($fkOutcomeRoll <= ($useIndirectFk ? 50 : 56)) {
							$match->tickerFreeKickFlavor = 'post';
							$match->tickerFramePart = SimulationHelper::getMagicNumber(1, 100) <= 64 ? 'post' : 'crossbar';
						} elseif ($fkOutcomeRoll <= 78) {
							$match->tickerFreeKickFlavor = 'wide';
						} else {
							$match->tickerFreeKickFlavor = 'over';
						}
					}
					if (class_exists('MatchSimulationTraceService', false)) {
						MatchSimulationTraceService::record(
							$match,
							'standards',
							'free_kick_physical_outcome',
							'triggered',
							$useIndirectFk ? 'indirect_free_kick' : 'direct_free_kick',
							$match->tickerFreeKickFlavor !== ''
								? (string) $match->tickerFreeKickFlavor
								: ($freeKickResult ? 'direct' : 'missed'),
							'Das Freistossergebnis wurde vor der Liveticker-Kategorie festgelegt.',
							array(
								'frame_part' => (string) $match->tickerFramePart,
								'indirect' => (bool) $useIndirectFk,
							)
						);
					}
					if (in_array($deliveryOutcome, array('cleared', 'punched'), true)) {
						$this->_prepareSecondBall($match, $freeKickScorer->team, $opponentTeam, 'free_kick', $deliveryOutcome);
					}
					foreach ($this->_observers as $observer) {
						$observer->onFreeKick($match, $freeKickScorer, $goaly, $freeKickResult);
					}
					$freeKickCornerAwarded = false;
					if (!$freeKickResult && !$advantageReturned && $deliveryOutcome === '') {
						if ((string) $match->tickerFreeKickFlavor === 'wall') {
							$wallDefender = $fkDefender instanceof SimulationPlayer
								? $fkDefender
								: SimulationHelper::selectPlayer($opponentTeam, PLAYER_POSITION_DEFENCE, null);
							if ($wallDefender instanceof SimulationPlayer) {
								$freeKickCornerAwarded = $this->_maybeGoalLineRestartAfterDefensiveTouch(
									$match,
									$freeKickScorer,
									$wallDefender,
									'Freistoss_Mauer_Ecke',
									24,
									array('actor' => $freeKickScorer, 'receiver' => $wallDefender, 'defender' => $wallDefender)
								);
							}
						} elseif ((string) $match->tickerFreeKickFlavor === 'saved') {
							$freeKickCornerAwarded = $this->_maybeGoalLineRestartAfterDefensiveTouch(
								$match,
								$freeKickScorer,
								$goaly,
								'Parade_zur_Ecke',
								18,
								array('actor' => $goaly, 'receiver' => $freeKickScorer, 'goalkeeper' => $goaly)
							);
						}
					}
					$match->tickerFreeKickFlavor = '';
					$match->tickerFramePart = '';
					$this->_clearAdvantageContext($match);

					$secondBallPlayed = !$freeKickResult && !$freeKickCornerAwarded
						&& $this->_playPreparedSecondBall($match, $freeKickScorer->team, $opponentTeam);
					if ($freeKickResult) {
						$this->_kickoff($match, $freeKickScorer);
					} elseif (!$freeKickCornerAwarded && !$secondBallPlayed) {
						if ($deliveryOutcome === 'caught' || $deliveryOutcome === 'punched') {
							$match->setPlayerWithBall($goaly, 'free_kick_goalkeeper_recovery');
						} elseif (($deliveryOutcome === 'cleared' || $deliveryOutcome === 'intercepted')
								&& $fkDefender instanceof SimulationPlayer) {
							$match->setPlayerWithBall($fkDefender, 'free_kick_defender_recovery');
						} else {
							$match->setPlayerWithBall($goaly, 'free_kick_goal_kick_restart');
						}
						$match->previousZone=$match->zone;
						$match->zone=$match->getPlayerWithBall()->position===PLAYER_POSITION_GOALY?'DM':
							strtr($match->zone,array('A'=>'D','D'=>'A','L'=>'R','R'=>'L'));
						if (!empty($match->tickerGoalyRushSetPiece) && !empty($match->tickerGoalyRushName)) {
							// An empty goal is dangerous, but a cleared standard is not an
							// automatic goal. Keep this deliberately below normal high-quality
							// finishing so late scorelines are not inflated by this branch.
							$emptyGoalPunish = 16 + max(0, ((int) $match->minute - 90) * 2)
								+ ($goalDiff === 2 ? 3 : 0);
							$emptyGoalPunish = max(8, min(32, $emptyGoalPunish));
							if (SimulationHelper::getMagicNumber(1, 100) <= $emptyGoalPunish) {
								$counterScorer = SimulationHelper::selectPlayer($opponentTeam,
									SimulationHelper::getMagicNumber(1, 100) <= 70 ? PLAYER_POSITION_STRIKER : PLAYER_POSITION_MIDFIELD,
									null);
								$attGoaly = SimulationHelper::selectPlayer($freeKickScorer->team, PLAYER_POSITION_GOALY, null);
								if ($counterScorer !== null && $attGoaly !== null) {
									$match->tickerGoalyRushConcededGoal = TRUE;
									$match->tickerGoalyRushConcededDistanceM = SimulationHelper::getMagicNumber(38, 68);
									foreach ($this->_observers as $observer) {
										$observer->onGoal($match, $counterScorer, $attGoaly);
									}
									$this->_kickoff($match, $counterScorer);
								}
							}
						}
					}
					$match->tickerGoalyRushSetPiece = FALSE;
					$match->tickerGoalyRushName = '';
					$match->tickerFreeKickAssistGoal = FALSE;
					$match->tickerFreeKickAssistScorer = null;
					$match->tickerFreeKickTarget = null;
					$match->tickerFreeKickDefender = null;
					$match->tickerGoalyRushConcededGoal = FALSE;
					$match->tickerGoalyRushConcededDistanceM = 0;

				}

			}

			// player lost the ball
		} else {

			$match->setPlayerWithBall($opponent, 'tackle_control_won');
			if (class_exists('MatchSimulationDynamicsService')) {
				MatchSimulationDynamicsService::onTurnover($match);
			}

			// try a counterattack if player who lost the ball was an attacking player and if team is supposed to focus on counterattacks.
			if ($player->position == PLAYER_POSITION_STRIKER && $opponent->team->counterattacks) {

				// actual attempt depends also on tactic of other team
				$counterAttempt[TRUE] = max(7, min(28, (int) round($player->team->offensive * 0.30)));
				$counterAttempt[FALSE] = 100 - $counterAttempt[TRUE];
				if (SimulationHelper::selectItemFromProbabilities($counterAttempt)) {
					// first pass to a striker if player is defender
					if ($opponent->position == PLAYER_POSITION_DEFENCE) {
						$receiver=SimulationHelper::selectPlayer($opponent->team, PLAYER_POSITION_STRIKER);
						$this->_resolveExistingTransfer($match,$opponent,$receiver,'counter_outlet_pass',true);
					}
					$match->tickerShotCounter = TRUE;
					$this->shoot($match);
				}
			}

		}

		return $result;
		} finally { PhysicalActionAudit::end($match,$auditId); }
	}

	/**
	 * @see ISimulationStrategy::shoot()
	 */
	public function shoot(SimulationMatch $match) {
		$auditId=PhysicalActionAudit::begin($match,'shot');try {
		$player = $match->getPlayerWithBall();
		if(substr(strtoupper((string)$match->zone),0,1)==='D') {
			// Resolve an actual build-up pass instead of routinely shooting from our own third.
			$rareAttempt=$this->_simCfgInt('sim_own_third_shot_attempt_pct','1',0,5);
			if(SimulationHelper::getMagicNumber(1,100)>$rareAttempt)return $this->passBall($match);
		}
		if ((int) ($match->tickerPressingChainTeamId ?? 0) > 0) {
			$pressingChainFresh = (int) $match->minute - (int) ($match->tickerPressingChainMinute ?? 0) <= 1
				&& (int) $match->physicalEventSequence - (int) ($match->tickerPressingChainEventSequence ?? 0) <= 4;
			if ($pressingChainFresh && (int) $match->tickerPressingChainTeamId === (int) $player->team->id) {
				$match->tickerShotCounter = TRUE;
			} else {
				$match->tickerPressingChainTeamId = 0;
				$match->tickerPressingChainMinute = 0;
				$match->tickerPressingChainEventSequence = 0;
			}
		}
		$goaly = SimulationHelper::selectPlayer(SimulationHelper::getOpponentTeam($player, $match), PLAYER_POSITION_GOALY, null);
		$opponentTeam = SimulationHelper::getOpponentTeam($player, $match);
		$match->tickerShotInsideBox = FALSE;
		$match->tickerBigChance = FALSE;
		$match->tickerShotOutcome = '';
		$match->tickerGoalFlavor = '';

		// Dangerous attacks must win at least one duel first.
		$defender = SimulationHelper::selectPlayer($opponentTeam, PLAYER_POSITION_DEFENCE, null);
		$attackerOffensive = $this->getWeightedCategoryValue($player, 'offensive', $player->getTotalStrength($this->_websoccer, $match));
		$attackerFinishing = $this->getWeightedAttributeValue($player, 'offensive', 'abschluss', $player->strengthTech);
		$attackerPositioning = $this->getWeightedAttributeValue($player, 'offensive', 'stellungsspiel', $player->strengthTech);
		$defenderDefensive = $this->getWeightedCategoryValue($defender, 'defensive', $defender->strength);
		$defenderTackling = $this->getWeightedAttributeValue($defender, 'defensive', 'zweikampf', $defender->strength);
		$defenderAnticipation = $this->getWeightedAttributeValue($defender, 'defensive', 'antizipation', $defender->strengthTech);
		$attackScore = (int) round(
			$attackerOffensive * 0.4
			+ $attackerFinishing * 0.3
			+ $attackerPositioning * 0.3
		);
		$defScore = (int) round(
			$defenderDefensive * 0.45
			+ $defenderTackling * 0.35
			+ $defenderAnticipation * 0.2
		);
		// Formation matchup effect on pre-shot duel:
		// If opponent has a 5-man defense against a lone striker, the striker is heavily isolated in the box.
		$boxIsolationPenalty = 0;
		if (class_exists('TacticalSystemService', false)) {
			$oppStructure = TacticalSystemService::getTeamFormationStructure($opponentTeam);
			$ownStructure = TacticalSystemService::getTeamFormationStructure($player->team);
			$strikersCount = $this->_countPlayersAtPosition($player->team, PLAYER_POSITION_STRIKER);
			$defendersCount = $this->_countPlayersAtPosition($opponentTeam, PLAYER_POSITION_DEFENCE);
			if ($defendersCount >= 5 && $strikersCount === 1) {
				$boxIsolationPenalty = 18;
			} elseif ($defendersCount > $strikersCount + 2) {
				$boxIsolationPenalty = (int) round(($defendersCount - $strikersCount - 2) * 5);
			}
			if ($ownStructure['box_occupation'] >= 8 && $oppStructure['rest_defense'] <= 5) {
				$boxIsolationPenalty -= 10;
			}
		}
		$duelGap = MatchSimulationDynamicsService::effectiveQualityGap($attackScore - $defScore);
		$duelWin = max(10, min(92, 58 + (int) round($duelGap * 0.6) - $boxIsolationPenalty));
		$strengthGapAttackModifier = class_exists('MatchSimulationDynamicsService')
			? MatchSimulationDynamicsService::getStrengthGapAttackModifier($this->_websoccer, $match, $player->team, $opponentTeam)
			: 0;
		$strengthGapAttackModifier = max(-14, min(14, (int) $strengthGapAttackModifier));
		// Team quality already affects the frequency of attacks. Use only a
		// small supporting contribution once the attacker faces a defender.
		$strengthGapAttackModifier = (int) round($strengthGapAttackModifier * 0.35);
		$duelWin += $strengthGapAttackModifier;
		$insideBoxChance = 30;
		if ($player->position == PLAYER_POSITION_STRIKER) {
			$insideBoxChance += 25;
		} elseif ($player->position == PLAYER_POSITION_MIDFIELD) {
			$insideBoxChance += 5;
		} elseif ($player->position == PLAYER_POSITION_DEFENCE) {
			$insideBoxChance -= 10;
		}
		if ($player->team->tacticAtt === 'wings') {
			$insideBoxChance += 6;
		}
		if (!empty($match->tickerShotCounter)) {
			$insideBoxChance += 18;
		}
		$longShotIntent = 0;
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$longShotIntent = PlayerPlayingStyleService::behaviorAdjustPercent($player, 'attempt_long_shot');
			$insideBoxChance -= (int) round($longShotIntent * 0.75);
			$blockIntent = PlayerPlayingStyleService::behaviorAdjustPercent($defender, 'block_attempt');
			$duelWin -= (int) round($blockIntent * 0.45);
		}
		if (in_array((string) $match->tickerAssistType, array(
				'cross', 'cross_high', 'cross_low', 'cutback', 'half_space_cross',
				'counter_cross', 'overlap_cross'
			), true)) {
			$insideBoxChance += 24;
		}
		$insideBoxChance += (int) round(((int) $attackerPositioning - 50) * 0.15);
		$insideBoxChance += (int) round($strengthGapAttackModifier * 0.6);
		$insideBoxChance = max(10, min(88, $insideBoxChance));
		$duelWin = max(8, min(92, $duelWin));
		$match->tickerShotInsideBox = (SimulationHelper::getMagicNumber(1, 100) <= $insideBoxChance);
		$zoneRow = substr(strtoupper((string) $match->zone), 0, 1);
		// A sampled close-range finish cannot teleport a shooter out of D/M into the box.
		if($zoneRow!=='A')$match->tickerShotInsideBox=FALSE;
		if (!empty($match->tickerShotInsideBox)) {
			$match->tickerShotDistanceM = SimulationHelper::getMagicNumber(6, 18);
		} elseif ($zoneRow === 'D') {
			$match->tickerShotDistanceM = SimulationHelper::getMagicNumber(60, 85);
		} elseif ($zoneRow === 'M') {
			$match->tickerShotDistanceM = SimulationHelper::getMagicNumber(23, 46);
		} else {
			$match->tickerShotDistanceM = SimulationHelper::getMagicNumber(17, 31);
		}
		if (!empty($match->tickerReboundActive)
				&& ((int) $match->tickerReboundTeamId !== (int) $player->team->id
					|| (int) $match->minute - (int) $match->tickerReboundMinute > 2)) {
			$this->_clearReboundContext($match);
		}
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::prepareShotFinishType($match, $player);
		}
		$bigChanceChance = 14;
		if ($match->tickerShotInsideBox) {
			$bigChanceChance += 26;
		}
		$scoreGap = $attackScore - $defScore;
		$bigChanceChance += max(-8, min(14, (int) round($scoreGap * 0.16)));
		$bigChanceChance += (int) round($strengthGapAttackModifier * 0.5);
		$bigChanceChance = max(2, min(65, $bigChanceChance));
		$match->tickerBigChance = (SimulationHelper::getMagicNumber(1, 100) <= $bigChanceChance);
		$match->tickerOneVsOne = !empty($match->tickerShotInsideBox)
			&& !empty($match->tickerBigChance)
			&& (in_array((string) $match->tickerAssistType, array(
				'through_ball', 'long_ball', 'goalkeeper_long_ball', 'cutback', 'counter_cross'
			), true) || !empty($match->tickerShotCounter))
			&& SimulationHelper::getMagicNumber(1, 100) <= 68;

		$effectivePlayerGap = $player->getTotalStrength($this->_websoccer, $match)
			- $defender->getTotalStrength($this->_websoccer, $match);
		$chanceQuality = max(8, min(92,
			24
			+ ($match->tickerShotInsideBox ? 24 : 0)
			+ ($match->tickerBigChance ? 20 : 0)
			+ (int) round($scoreGap * 0.50)
			+ ($match->tickerShotCounter ? 7 : 0)
		));
		if ((string) $match->weatherType === 'rain') {
			$duelWin = max(8, min(92, $duelWin - 3));
		}
		if ($opponentTeam->pressAtt > $player->team->pressAtt) {
			$duelWin = max(8, min(92, $duelWin - 4));
		}
		$pDuel = array(TRUE => $duelWin, FALSE => 100 - $duelWin);
		$shotDiagnostic = array(
			'attacker' => $this->_tracePlayerDiagnostics($player, $match),
			'defender' => $this->_tracePlayerDiagnostics($defender, $match),
			'goalkeeper' => $this->_tracePlayerDiagnostics($goaly, $match),
			'pre_shot_calculation' => array(
				'attacker_offensive' => $attackerOffensive,
				'attacker_finishing' => $attackerFinishing,
				'attacker_positioning' => $attackerPositioning,
				'defender_defensive' => $defenderDefensive,
				'defender_tackling' => $defenderTackling,
				'defender_anticipation' => $defenderAnticipation,
				'attack_score' => $attackScore,
				'defence_score' => $defScore,
				'box_isolation_penalty' => $boxIsolationPenalty,
				'formation_matchup_influence' => class_exists('TacticalSystemService')
                    ? TacticalSystemService::formationMatchupModifier($player->team,$opponentTeam) : 0,
				'instruction_shooting_tendency' => class_exists('TacticsV2Service') ? TacticsV2Service::tendency($player, 'shoot') : 0.0,
				'instruction_dribbling_tendency' => class_exists('TacticsV2Service') ? TacticsV2Service::tendency($player, 'dribble') : 0.0,
				'instruction_pressing_tendency' => class_exists('TacticsV2Service') ? TacticsV2Service::tendency($player, 'press') : 0.0,
				'pre_shot_duel_win_pct' => $pDuel[TRUE],
				'inside_box_roll_pct' => $insideBoxChance,
				'big_chance_roll_pct' => $bigChanceChance,
				'long_shot_intent' => $longShotIntent,
				'team_strength_gap_modifier' => $strengthGapAttackModifier,
				'effective_player_strength_gap' => $effectivePlayerGap,
			),
		);
		$match->tickerPreShotDuel = TRUE;
		$match->tickerPreShotDuelOpponent = (string) $defender->name;
		if (!SimulationHelper::selectItemFromProbabilities($pDuel)) {
			$match->tickerPreShotDuelWon = FALSE;
			$defender->setBlockedShots($defender->getBlockedShots() + 1);
			$defender->setRecoveries($defender->getRecoveries() + 1);
			$match->tickerBlockedShotCounter = !empty($opponentTeam->counterattacks)
				&& SimulationHelper::getMagicNumber(1, 100) <= 8;
			if (class_exists('StandardMatchEventService')) {
				// Persist the attacking zone before possession and zone are
				// flipped to the defending team.
				StandardMatchEventService::recordShot($match, $player, $defender, $goaly, 'blocked', max(5, $chanceQuality - 18));
			}
			if (class_exists('MatchSimulationTraceService', false)) {
				$blockedReason = $boxIsolationPenalty > 0
					? ('Der Abschluss wurde durch gegnerische Überzahl/Box-Isolation (' . $boxIsolationPenalty . '% Malus) im Verteidigerduell geblockt.')
					: 'Der Abschluss wurde vor dem Torabschluss im Verteidigerduell geblockt; alle Eingabewerte sind beigefuegt.';
				MatchSimulationTraceService::record(
					$match,
					'shooting',
					'shot_diagnostics',
					'triggered',
					'shot',
					'blocked_pre_shot_duel',
					$blockedReason,
					$shotDiagnostic
				);
			}
			$this->_clearReboundContext($match);
			foreach ($this->_observers as $observer) {
				$observer->onShootFailure($match, $player, $goaly);
			}
			$this->_maybeTreatmentPause($match, $player, 'shot');
			$preCornerPct = min(64, (int) round(17 + $player->strength * 0.34));
			if ($player->team->tacticAtt === 'wings') {
				$preCornerPct += 7;
			}
			$cornerAwarded=$this->_maybeGoalLineRestartAfterDefensiveTouch(
				$match,
				$player,
				$defender,
				'Schussblock_zur_Ecke',
				$preCornerPct,
				array('actor' => $defender, 'receiver' => $player, 'defender' => $defender)
			);
			if(!$cornerAwarded) {
				$match->setPlayerWithBall($defender,'blocked_shot_recovery');
				MatchSimulationDynamicsService::onTurnover($match);
			}
			$match->tickerFinishType = '';
			$match->tickerDribbleCreatedSpace = FALSE;
			$match->tickerAssistType = '';
			return FALSE;
		}
		$match->tickerPreShotDuelWon = TRUE;

		// get goaly influence from settings. 20 = 20%
		$goalyInfluence = (int)getConfig('sim_goaly_influence');
		if ($goalyInfluence <= 0) $goalyInfluence = 22;
		$goalyStrength = $goaly->getTotalStrength($this->_websoccer, $match);
		$shootReduction = round($goalyStrength * $goalyInfluence / 100);
		if (!empty($match->tickerShotInsideBox) && !empty($match->tickerBigChance)) {
			$oneOnOne=PlayerAttributeSimulationBridge::goalkeeperSkill($goaly,'eins_gegen_eins',$goaly->strength);
			$shootReduction+=(int)round(max(-4,min(4,($oneOnOne-$goaly->strength)*.12)));
		}
		// Elite goalkeepers provide extra stability against weak/routine attempts
		if ($goalyStrength >= 78) {
			$shootReduction += (int) round(($goalyStrength - 74) * 0.35);
		}

		// goal probability based on:
		// (Offensive * 0.4) + (Abschluss * 0.4) + (Selbstvertrauen/Zufriedenheit * 0.2)
		$offensive = $this->getWeightedCategoryValue($player, 'offensive', $player->getTotalStrength($this->_websoccer, $match));
		$finishing = $this->getWeightedAttributeValue($player, 'offensive', 'abschluss', $player->strengthTech);
		$selfConfidence = (class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled())
			? (int) $player->confidenceEffective
			: (int) $player->strengthSatisfaction;
		$shootStrength = (int) round($offensive * 0.4 + $finishing * 0.4 + $selfConfidence * 0.2);

		// Subtle adjustment for match context: tighter defending against multiple goalscorers
		$alreadyGoals = (int) $player->getGoals();
		if ($alreadyGoals >= 2) {
			$markingFactor = max(0.75, 1.0 - ($alreadyGoals - 1) * 0.10);
			$shootStrength = (int) round($shootStrength * $markingFactor);
		}

		// Scale only open-play conversion. Set pieces use their own outcome models.
		$finishingGap = ($offensive + $finishing) / 2 - $goalyStrength;
		$conversionAdjustment = ($finishingGap - MatchSimulationDynamicsService::effectiveQualityGap($finishingGap));
		$baseGoalChance = max(1, min($shootStrength - $shootReduction - $conversionAdjustment, 68));
		$openPlayGoalScale = $this->_simCfgInt('sim_open_play_goal_scale_pct', '85', 25, 100);
		$baseGoalChance = (int) round($baseGoalChance * $openPlayGoalScale / 100);
		$pGoal[TRUE] = max(1, min($baseGoalChance, 68));
		$goalChanceAfterBaseScale = $pGoal[TRUE];
		if (!empty($match->tickerShotInsideBox)) {
			$pGoal[TRUE] += 8;
		}
		if (!empty($match->tickerBigChance)) {
			$pGoal[TRUE] += 10;
		}
		if (empty($match->tickerShotInsideBox)) {
			$outsideScale = $this->_simCfgInt('sim_outside_box_goal_scale_pct', '48', 15, 100);
			$pGoal[TRUE] = (int) round($pGoal[TRUE] * $outsideScale / 100);
		}
		$finishAdjustments = array(
			'bicycle_kick' => 4, 'side_volley' => 3, 'backheel' => -2,
			'outside_foot' => -2, 'no_look' => -5, 'knuckleball' => -3,
			'nutmeg_goalkeeper' => -2, 'body_finish' => -1, 'toe_poke' => 1,
			'rabona' => -7, 'curled' => 2, 'trick' => -4, 'special_finish' => -4,
		);
		if (isset($finishAdjustments[(string) $match->tickerFinishType])) {
			$pGoal[TRUE] += $finishAdjustments[(string) $match->tickerFinishType];
		}
		if (class_exists('MatchSimulationDynamicsService')) {
			$pGoal[TRUE] = max(1, min(95, $pGoal[TRUE] + MatchSimulationDynamicsService::getShootZoneModifier($match, $player)));
			$zoneBlock = MatchSimulationDynamicsService::getZonePressBlockModifier($match, $player->team, $opponentTeam, 'shoot');
			$pGoal[TRUE] = max(1, min(95, $pGoal[TRUE] - $zoneBlock));
		}
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$pGoal[TRUE] = max(1, min(99, $pGoal[TRUE] + PlayerPlayingStyleService::probabilityAdjustPercent($player, 'shoot_goal')));
			$keeperContext = (!empty($match->tickerShotInsideBox) && !empty($match->tickerBigChance))
				? 'keeper_one_on_one' : 'keeper_save';
			$pGoal[TRUE] = max(1, min(99, $pGoal[TRUE] - PlayerPlayingStyleService::probabilityAdjustPercent($goaly, $keeperContext)));
		}
		// The scene/player quality already drives diagnostics and goal flavour.
		// Feed a deliberately small, bounded part into conversion as well: a
		// quality-80 chance is more dangerous than a quality-25 routine shot,
		// without globally inflating scoring or removing underdog moments.
		$chanceQualityConversionCap = $this->_simCfgInt('sim_chance_quality_conversion_cap', '7', 0, 12);
		$chanceQualityConversionAdjustment = (int) round((((int) $chanceQuality - 50) / 50) * $chanceQualityConversionCap);
		$pGoal[TRUE] = max(1, min(99, $pGoal[TRUE] + $chanceQualityConversionAdjustment));
		$minOpenPlayGoal = 5;
		if ($player->position == PLAYER_POSITION_STRIKER) {
			$minOpenPlayGoal = 10;
		} elseif ($player->position == PLAYER_POSITION_MIDFIELD) {
			$minOpenPlayGoal = 7;
		}
		if (!empty($match->tickerShotInsideBox)) {
			$minOpenPlayGoal += 3;
		}
		if (!empty($match->tickerBigChance)) {
			$minOpenPlayGoal += 4;
		}
		$pGoal[TRUE] = max($minOpenPlayGoal, min(99, (int) $pGoal[TRUE]));
		$goalChanceBeforeWeather = $pGoal[TRUE];
		if (class_exists('MatchWeatherImpact')) {
			MatchWeatherImpact::adjustShootGoal($pGoal, $match, $player);
		}
		$goalChanceAfterWeather = $pGoal[TRUE];
		if (class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled()) {
			$pGoal[TRUE] = max(1, min(99, $pGoal[TRUE] + PlayerConfidenceService::probabilityModifierPercent($player->confidenceEffective)));
		}

		// Mental factors (subtle): pressure/nerves + respect/fear
		if ($this->_mentalityEnabled()) {
			$adj = 0.0;
			$adj += $this->_nervesAdjPctPoints($match, $player);
			$adj += $this->_fearAdjPctPoints($match, $player);
			$adj = $this->_mentalCapPctPoints($adj);
			$pGoal[TRUE] = max(1, min(99, (int) round($pGoal[TRUE] + $adj)));
		}
		$isOwnHalfAttempt = (int) $match->tickerShotDistanceM >= 50
			&& substr(strtoupper((string) $match->zone), 0, 1) === 'D';
		$pGoal[FALSE] = 100 - $pGoal[TRUE];
		$shotDiagnostic['conversion_calculation'] = array(
			'goalkeeper_influence_pct' => $goalyInfluence,
			'goalkeeper_reduction' => $shootReduction,
			'attacker_offensive' => $offensive,
			'attacker_finishing' => $finishing,
			'attacker_confidence_or_satisfaction' => $selfConfidence,
			'shoot_strength_after_attempt_history' => $shootStrength,
			'open_play_goal_scale_pct' => $openPlayGoalScale,
			'goal_pct_after_base_scale' => $goalChanceAfterBaseScale,
			'inside_box' => (bool) $match->tickerShotInsideBox,
			'big_chance' => (bool) $match->tickerBigChance,
			'shot_distance_m' => (int) $match->tickerShotDistanceM,
			'finish_type' => (string) $match->tickerFinishType,
			'chance_quality' => (int) $chanceQuality,
			'chance_quality_conversion_cap' => $chanceQualityConversionCap,
			'chance_quality_conversion_adjustment' => $chanceQualityConversionAdjustment,
			'weather_type' => (string) $match->weatherType,
			'weather_wind_kmh' => (int) $match->weatherWindKmh,
			'goal_pct_before_weather' => $goalChanceBeforeWeather,
			'goal_pct_after_weather' => $goalChanceAfterWeather,
			'role_minimum_goal_pct' => $minOpenPlayGoal,
			'final_goal_pct' => $pGoal[TRUE],
			'final_no_goal_pct' => $pGoal[FALSE],
			'own_half_attempt' => (bool) $isOwnHalfAttempt,
		);

		$result = SimulationHelper::selectItemFromProbabilities($pGoal);
		if ($isOwnHalfAttempt) {
			$basisPoints = $this->_simCfgInt('sim_own_half_goal_basis_points', '3', 0, 100);
			$result = SimulationHelper::getMagicNumber(1, 10000) <= $basisPoints;
		}
		$match->tickerVarGoalDecision = '';
		$match->tickerVarGoalReason = '';
		$match->tickerVarNoGoalDecision = '';
		$match->tickerGoalLineDecision = '';
		$match->tickerFramePart = '';
		if ($result) {
			$this->_maybeGoalLineTechnologyDecision($match, true);
		}
		if ($result && class_exists('LivetickerVarReviewHelper')) {
			$result = LivetickerVarReviewHelper::reviewGoalDecision($match);
		}

		// missed
		if ($result == FALSE) {
			$goalOverturned = (string) ($match->tickerVarGoalDecision ?? '') === 'overturned';
			if ($goalOverturned) {
				// The ball entered the goal, but a prior rule offence invalidated it.
				$match->tickerShotOnTarget = TRUE;
				$match->tickerShotOutcome = 'var_disallowed_goal';
			} else {
				$onTargetChance = 28;
				if ($player->position == PLAYER_POSITION_STRIKER) {
					$onTargetChance += 10;
				} else if ($player->position == PLAYER_POSITION_MIDFIELD) {
					$onTargetChance += 5;
				} else if ($player->position == PLAYER_POSITION_DEFENCE) {
					$onTargetChance -= 10;
				}
				$onTargetChance += (int) round(((int) $finishing - 50) * 0.28);
				$onTargetChance += (int) round(((int) $selfConfidence - 50) * 0.12);
				if ((string) $match->weatherType === 'rain' || (string) $match->weatherType === 'snow') {
					$onTargetChance -= 10;
				}
				if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
					$onTargetChance += (int) round(PlayerPlayingStyleService::probabilityAdjustPercent($player, 'shoot_miss') * 0.6);
				}
				$onTargetChance = (int) round($onTargetChance
					* $this->_simCfgInt('sim_shot_on_target_scale_pct', '128', 80, 140) / 100);
				$onTargetChance = max(12, min(78, (int) $onTargetChance));
				$match->tickerShotOnTarget = (SimulationHelper::getMagicNumber(1, 100) <= $onTargetChance);
				$shotOutcomeRoll = SimulationHelper::getMagicNumber(1, 100);
				if ($match->tickerShotOnTarget) {
					if ($this->_maybeGoalLineTechnologyDecision($match, false)) {
						$match->tickerShotOutcome = 'goal_line_technology_no_goal';
					} elseif ($shotOutcomeRoll <= 12) {
						$match->tickerShotOutcome = 'goal_line_clearance';
					} elseif ($shotOutcomeRoll <= 18) {
						$match->tickerShotOutcome = 'post_on_target';
						$match->tickerFramePart = SimulationHelper::getMagicNumber(1, 100) <= 62 ? 'post' : 'crossbar';
					} else {
						$match->tickerShotOutcome = 'saved';
					}
				} else {
					if ($shotOutcomeRoll <= 9) {
						$match->tickerShotOutcome = 'post_off_target';
						$match->tickerFramePart = SimulationHelper::getMagicNumber(1, 100) <= 68 ? 'post' : 'crossbar';
					} elseif ($shotOutcomeRoll <= 68) {
						$match->tickerShotOutcome = 'wide';
					} else {
					$match->tickerShotOutcome = 'over';
					}
				}
			}
			$shotDiagnostic['resolution'] = array(
				'goal_selected' => false,
				'on_target_roll_pct' => isset($onTargetChance) ? (int) $onTargetChance : null,
				'on_target' => (bool) $match->tickerShotOnTarget,
				'outcome' => (string) $match->tickerShotOutcome,
			);
			if (class_exists('StandardMatchEventService')) {
				StandardMatchEventService::recordShot(
					$match,
					$player,
					$defender,
					$goaly,
					(string) $match->tickerShotOutcome,
					$chanceQuality
				);
			}
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::record(
					$match,
					'shooting',
					'shot_physical_outcome',
					'triggered',
					'shot',
					(string) $match->tickerShotOutcome,
					'Das physische Schussergebnis wurde vor der Liveticker-Kategorie festgelegt.',
					array(
						'on_target' => (bool) $match->tickerShotOnTarget,
						'chance_quality' => (int) $chanceQuality,
						'shooter_id' => (int) $player->id,
						'shooter' => (string) $player->name,
						'shooter_position' => (string) $player->mainPosition,
						'defender_id' => $defender instanceof SimulationPlayer ? (int) $defender->id : 0,
						'defender' => $defender instanceof SimulationPlayer ? (string) $defender->name : '',
						'defender_position' => $defender instanceof SimulationPlayer ? (string) $defender->mainPosition : '',
						'goalkeeper_id' => (int) $goaly->id,
						'goalkeeper' => (string) $goaly->name,
						'goalkeeper_position' => (string) $goaly->mainPosition,
						'frame_part' => (string) $match->tickerFramePart,
						'diagnostics' => $shotDiagnostic,
					)
				);
			}
			foreach ($this->_observers as $observer) {
				$observer->onShootFailure($match, $player, $goaly);
			}
			$this->_maybeTreatmentPause($match, $player, 'shot');
			if ((string) $match->tickerShotOutcome === 'saved') {
				$this->_maybeGoalkeeperMedical($match, $goaly, 'save', $player);
			} elseif (in_array((string) $match->tickerShotOutcome, array('post_on_target', 'post_off_target'), true)) {
				$this->_maybeGoalkeeperMedical($match, $goaly, 'post', $player);
			}

			// A rebound is a physical continuation, not merely a different text.
			$setToGoaly = TRUE;
			$reboundChance = 0;
			$reboundOrigin = '';
			if ((string) $match->tickerShotOutcome === 'saved') {
				$reboundChance = $this->_simCfgInt('sim_rebound_save_pct', '65', 0, 80);
				$reboundOrigin = 'goalkeeper';
			} elseif (in_array((string) $match->tickerShotOutcome, array('post_on_target', 'post_off_target'), true)) {
				$reboundChance = $this->_simCfgInt('sim_rebound_post_pct', '75', 0, 90);
				$reboundOrigin = 'post';
			} elseif ((string) $match->tickerShotOutcome === 'goal_line_clearance') {
				$reboundChance = $this->_simCfgInt('sim_rebound_block_pct', '68', 0, 80);
				$reboundOrigin = 'block';
			}
			if ((string) $match->weatherType === 'rain') {
				$reboundChance += 10;
			}
			if ($reboundChance > 0 && SimulationHelper::getMagicNumber(1, 100) <= min(70, $reboundChance)) {
				$reboundPlayer = $this->_selectTacticalPlayer($player->team, PLAYER_POSITION_STRIKER, $player, $match, 'pass');
				if (!($reboundPlayer instanceof SimulationPlayer)) {
					$reboundPlayer = $player;
				}
				$reboundOffside = false;
				if ((int) $reboundPlayer->id !== (int) $player->id
						&& SimulationHelper::getMagicNumber(1, 100) <= 2) {
					$offsideDefender = SimulationHelper::selectPlayer($goaly->team, PLAYER_POSITION_DEFENCE, null);
					if ($offsideDefender instanceof SimulationPlayer) {
						$this->_emitOffside($match, $player, $reboundPlayer, $offsideDefender, 'rebound');
						$reboundOffside = true;
						$setToGoaly = FALSE;
					}
				}
				if ($reboundOffside) {
					$this->_clearReboundContext($match);
				} else {
					$match->tickerReboundActive = TRUE;
					$match->tickerReboundOrigin = $reboundOrigin;
					$match->tickerReboundTeamId = (int) $player->team->id;
					$match->tickerReboundMinute = (int) $match->minute;
					$reboundSource=StandardMatchEventService::currentContext($match);
					$match->v21ReboundSourceEventId=($reboundSource['event_type']??'')==='shot'?(int)$reboundSource['event_id']:0;
					$match->v21ReboundRecipientId=(int)$reboundPlayer->id;
					$match->setPlayerWithBall($reboundPlayer, 'physical_rebound_recipient');
					$setToGoaly = FALSE;
					if (class_exists('MatchSimulationTraceService', false)) {
						MatchSimulationTraceService::record($match, 'event_chain', 'rebound_created', 'triggered',
							(string) $match->tickerShotOutcome, $reboundOrigin, 'Der physische Abpraller bleibt fuer den Folgeangriff im Spiel.',
							array('team_id' => (int) $player->team->id, 'rebound_player_id' => (int) $reboundPlayer->id));
					}
				}
			}
			if ($setToGoaly) {
				$this->_clearReboundContext($match);
			}

			// Eck nach verworfenem Schuss (Einstellungen: sim_corner_miss_*).
			$restartAwarded=false;
			if ($setToGoaly && !$goalOverturned) {
				$cornerPct = $this->_cornerPctAfterMissedShot($match, $player);
				if ((string) $match->tickerShotOutcome === 'saved') {
					$restartAwarded=$this->_maybeGoalLineRestartAfterDefensiveTouch(
						$match,
						$player,
						$goaly,
						'Parade_zur_Ecke',
						$cornerPct,
						array('actor' => $goaly, 'receiver' => $player, 'goalkeeper' => $goaly)
					);
				} elseif ((string) $match->tickerShotOutcome === 'goal_line_clearance'
						&& $defender instanceof SimulationPlayer) {
					$restartAwarded=$this->_maybeGoalLineRestartAfterDefensiveTouch(
						$match,
						$player,
						$defender,
						'Schussblock_zur_Ecke',
						$cornerPct,
						array('actor' => $defender, 'receiver' => $player, 'defender' => $defender)
					);
				}
			}
			if($setToGoaly && !$restartAwarded) {
				$match->setPlayerWithBall($goaly,'shot_goalkeeper_recovery');
				$match->previousZone=$match->zone;$match->zone='DM';
			}

		// scored
		} else {
			$match->tickerOwnGoalPlayer = null;
			$ownGoalChance = 3;
			if (in_array((string) $match->tickerAssistType, array(
					'cross', 'cross_high', 'cross_low', 'cutback', 'half_space_cross',
					'counter_cross', 'overlap_cross'
				), true)) {
				$ownGoalChance += 2;
			}
			if (!empty($match->tickerReboundActive)) {
				$ownGoalChance += 2;
			}
			if (!empty($match->tickerShotInsideBox) && $defender instanceof SimulationPlayer
					&& SimulationHelper::getMagicNumber(1, 100) <= min(12, $ownGoalChance)) {
				$match->tickerOwnGoalPlayer = $defender;
			}
			$match->tickerGoalFlavor = $this->_classifyGoalFlavor($match, $player, $goaly, $chanceQuality);
			$shotDiagnostic['resolution'] = array(
				'goal_selected' => true,
				'on_target' => true,
				'outcome' => 'goal',
				'goal_flavor' => (string) $match->tickerGoalFlavor,
			);
			if (class_exists('StandardMatchEventService')) {
				$eventDefender = $defender;
				if ($match->tickerGoalFlavor === 'defensive_pass_error'
						&& $match->tickerLastDefErrorPlayer instanceof SimulationPlayer) {
					$eventDefender = $match->tickerLastDefErrorPlayer;
				}
				StandardMatchEventService::recordShot($match, $player, $eventDefender, $goaly, 'goal', $chanceQuality);
			}
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::record(
					$match,
					'shooting',
					'shot_physical_outcome',
					'triggered',
					'shot',
					'goal',
					'Der Treffer wurde mit vollstaendiger Attribut- und Wahrscheinlichkeitsdiagnose aufgeloest.',
					array(
						'chance_quality' => (int) $chanceQuality,
						'own_goal_player' => $match->tickerOwnGoalPlayer instanceof SimulationPlayer
							? array('id' => (int) $match->tickerOwnGoalPlayer->id, 'name' => (string) $match->tickerOwnGoalPlayer->name)
							: null,
						'diagnostics' => $shotDiagnostic
					)
				);
			}
			foreach ($this->_observers as $observer) {
				$observer->onGoal($match, $player, $goaly);
			}
			$this->_maybeTreatmentPause($match, $player, 'shot');
			$this->_kickoff($match, $player);
		}
		if (!empty($match->tickerReboundActive)
				&& (int) $match->getPlayerWithBall()->team->id !== (int) $match->tickerReboundTeamId) {
			$this->_clearReboundContext($match);
		}
		$match->tickerShotCounter = FALSE;
		$match->tickerShotOnTarget = FALSE;
		$match->tickerShotInsideBox = FALSE;
		$match->tickerBigChance = FALSE;
		$match->tickerShotOutcome = '';
		$match->tickerFramePart = '';
		$match->tickerFinishType = '';
		$match->tickerAssistType = '';
		$match->tickerShotDistanceM = 0;
		$match->tickerGoalFlavor = '';
		$match->tickerDribbleCreatedSpace = FALSE;
		$match->tickerOwnGoalPlayer = null;
		$match->tickerVarGoalDecision = '';
		$match->tickerVarGoalReason = '';
		$match->tickerVarNoGoalDecision = '';
		$match->tickerGoalLineDecision = '';
		$match->tickerOneVsOne = FALSE;
		$match->tickerPressingChainTeamId = 0;
		$match->tickerPressingChainMinute = 0;
		$match->tickerPressingChainEventSequence = 0;
		return $result;
		} finally { PhysicalActionAudit::end($match,$auditId); }
	}

	private function _maybeGoalLineTechnologyDecision(SimulationMatch $match, $goal) {
		if (empty($match->tickerShotInsideBox) || empty($match->tickerBigChance)
				|| (int) $match->tickerShotDistanceM > 12) {
			return false;
		}
		$basisPoints = $goal
			? $this->_simCfgInt('sim_glt_goal_incident_basis_points', '70', 0, 1000)
			: $this->_simCfgInt('sim_glt_no_goal_incident_basis_points', '120', 0, 1000);
		$roll = SimulationHelper::getMagicNumber(1, 10000);
		$triggered = $roll <= $basisPoints;
		if (!$triggered) {
			return false;
		}
		$match->tickerGoalLineDecision = $goal ? 'goal' : 'no_goal';
		$match->goalLineVisibleDecisions++;
		if ($goal) {
			$match->goalLineGoalDecisions++;
		} else {
			$match->goalLineNoGoalDecisions++;
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record(
				$match,
				'goal_line_technology',
				'near_goal_line_incident',
				'triggered',
				'close_range_intervention',
				$goal ? 'goal' : 'no_goal',
				'Die Technik entscheidet erst nach einem simulierten knappen Eingriff an der Torlinie.',
				array(
					'roll' => $roll,
					'basis_points' => $basisPoints,
					'shot_distance_m' => (int) $match->tickerShotDistanceM,
					'big_chance' => !empty($match->tickerBigChance),
				)
			);
		}
		return true;
	}

	private function _classifyGoalFlavor(SimulationMatch $match, SimulationPlayer $scorer, SimulationPlayer $goaly, $chanceQuality) {
		$flavor = '';
		if ((string) ($match->tickerGoalLineDecision ?? '') === 'goal') {
			$flavor = 'goal_line_technology';
		} elseif (!empty($match->tickerAdvantageActive)
				&& (int) $match->tickerAdvantageTeamId === (int) $scorer->team->id
				&& (int) $match->minute - (int) $match->tickerAdvantageMinute <= 1) {
			$flavor = 'advantage';
		} elseif ($match->tickerOwnGoalPlayer instanceof SimulationPlayer) {
			$flavor = 'own_goal';
		} elseif (!empty($match->tickerReboundActive)
				&& (int) $match->tickerReboundTeamId === (int) $scorer->team->id
				&& (int) $match->minute - (int) $match->tickerReboundMinute <= 2) {
			$flavor = 'rebound';
		} elseif ((int) $match->tickerShotDistanceM >= 50 && substr(strtoupper((string) $match->zone), 0, 1) === 'D') {
			$flavor = 'own_half';
		} elseif (!empty($match->tickerLastDefErrorPlayerId)
				&& (int) $match->tickerLastDefErrorTeamId === (int) $goaly->team->id
				&& ((int) $match->minute - (int) $match->tickerLastDefErrorMinute) <= 2) {
			$flavor = 'defensive_pass_error';
		} elseif (!empty($match->tickerShotCounter)) {
			$flavor = 'counter';
		} elseif (!empty($match->tickerOneVsOne)) {
			$flavor = 'one_vs_one';
		} elseif (!empty($match->tickerBigChance) && !empty($match->tickerPreShotDuelWon)
				&& ((!empty($match->tickerDribbleCreatedSpace)
						&& SimulationHelper::getMagicNumber(1, 100) <= 35)
					|| ($this->_completedAttackPasses($match, $scorer->team) >= 2
						&& SimulationHelper::getMagicNumber(1, 100) <= 24))) {
			$flavor = 'game_situation';
		} elseif (!empty($match->tickerZoneSwitch) || $this->_attackHadZoneSwitch($match, $scorer->team)) {
			$flavor = 'zone_switch';
		} elseif ((string) ($match->tickerFinishType ?? '') === 'distance'
				&& (int) $chanceQuality <= 52
				&& SimulationHelper::getMagicNumber(1, 100) <= 42) {
			$flavor = 'distance_haltable';
		} elseif ((string) ($match->tickerFinishType ?? '') === 'trick') {
			$flavor = 'trick';
		} else {
			$keeperStrength = $goaly->getTotalStrength($this->_websoccer, $match);
			$errorChance = max(3, min(12, 9 + (int) round((55 - $keeperStrength) / 12)));
			if ((int) $chanceQuality < 70 && SimulationHelper::getMagicNumber(1, 100) <= $errorChance) {
				$flavor = !empty($match->tickerShotInsideBox) ? 'keeper_error' : 'keeper_positioning';
			}
		}
		if ($flavor === 'rebound') {
			$this->_clearReboundContext($match);
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record(
				$match,
				'shooting',
				'goal_cause',
				$flavor === '' ? 'suppressed' : 'triggered',
				'goal',
				$flavor === '' ? 'normal_goal' : $flavor,
				$flavor === ''
					? 'Keine besondere Torursache lag vor; neutrale Tortexte bleiben zulaessig.'
					: 'Die Torursache wurde vor der Auswahl des Livetickertextes festgelegt.',
				array(
					'scorer_id' => (int) $scorer->id,
					'scorer' => (string) $scorer->name,
					'scorer_position' => (string) $scorer->mainPosition,
					'goalkeeper_id' => (int) $goaly->id,
					'goalkeeper' => (string) $goaly->name,
					'goalkeeper_position' => (string) $goaly->mainPosition,
				)
			);
		}
		return $flavor;
	}

	private function _attackHadZoneSwitch(SimulationMatch $match, SimulationTeam $team) {
		$lastColumn = '';
		foreach ((array) $match->standardAttackEvents as $event) {
			if ((int) ($event['team_id'] ?? 0) !== (int) $team->id) {
				continue;
			}
			$zone = strtoupper((string) ($event['zone'] ?? ''));
			if (strlen($zone) < 2) {
				continue;
			}
			$column = substr($zone, 1, 1);
			if ($lastColumn !== '' && $column !== $lastColumn) {
				return true;
			}
			$lastColumn = $column;
		}
		return false;
	}

	private function getGlobalAttribute(SimulationPlayer $player, $key, $fallback = 50) {
		$dbKey = 'ga_' . (string) $key;
		if (isset($player->globalAttributes[$dbKey])) {
			return $player->preparedSkill($dbKey,(int)$player->globalAttributes[$dbKey]);
		}
		return (int) max(1, min(99, $fallback));
	}

	private function getGlobalCategoryAverage(SimulationPlayer $player, $category, $fallback = 50) {
		if (!class_exists('PlayerGlobalAttributeService')) {
			return (int) max(1, min(99, $fallback));
		}
		$keys = PlayerGlobalAttributeService::getCategoryAttributes($category);
		if (!count($keys)) {
			return (int) max(1, min(99, $fallback));
		}
		$sum = 0;
		$count = 0;
		foreach ($keys as $key) {
			$sum += $this->getGlobalAttribute($player, $key, $fallback);
			$count++;
		}
		if ($count < 1) {
			return (int) max(1, min(99, $fallback));
		}
		return (int) max(1, min(99, round($sum / $count)));
	}

	/**
	 * Complete player snapshot for opt-in match-engine traces. This is deliberately
	 * verbose: an enabled trace must make a disputed simulation reproducible.
	 */
	private function _tracePlayerDiagnostics(SimulationPlayer $player, SimulationMatch $match) {
		$globalAttributes = is_array($player->globalAttributes) ? $player->globalAttributes : array();
		ksort($globalAttributes);
		return array(
			'id' => (int) $player->id,
			'name' => (string) $player->name,
			'current_position' => (string) $player->position,
			'main_position' => (string) $player->mainPosition,
			'second_position' => (string) $player->secondPosition,
			'third_position' => (string) $player->thirdPosition,
			'base_strength' => $player->strength,
			'technical_strength' => (int) $player->strengthTech,
			'stamina_strength' => (int) $player->strengthStamina,
			'freshness_strength' => (int) $player->strengthFreshness,
			'satisfaction_strength' => (int) $player->strengthSatisfaction,
			'confidence_effective' => isset($player->confidenceEffective) ? (int) $player->confidenceEffective : null,
			'match_rating' => (float) $player->getMark(),
			'effective_total_strength' => $player->getTotalStrength($this->_websoccer, $match),
			'effective_strength_trace' => is_array($player->effectiveStrengthTrace) ? $player->effectiveStrengthTrace : array(),
			'global_attributes' => $globalAttributes,
		);
	}

	private function getWeightedCategoryValue(SimulationPlayer $player, $category, $fallback = 50) {
		$base = $this->_calibrateAttributeForStrength($player, $this->getGlobalCategoryAverage($player, $category, $fallback));
		$weight = 0.0;
		if (class_exists('PlayerGlobalAttributeService')) {
			$weight = (float) PlayerGlobalAttributeService::getPositionCompositeWeight(
				$player->mainPosition,
				$player->secondPosition,
				$player->thirdPosition,
				$category
			);
		}
		$factor = 0.9 + min(0.2, max(0.0, $weight * 0.2));
		return (int) max(1, min(99, round($base * $factor)));
	}

	private function getWeightedAttributeValue(SimulationPlayer $player, $category, $key, $fallback = 50) {
		$base = $this->_calibrateAttributeForStrength($player, $this->getGlobalAttribute($player, $key, $fallback), $key);
		$weight = 0.0;
		if (class_exists('PlayerGlobalAttributeService')) {
			$weight = (float) PlayerGlobalAttributeService::getPositionCompositeWeight(
				$player->mainPosition,
				$player->secondPosition,
				$player->thirdPosition,
				$category,
				$key
			);
		}
		$factor = 0.9 + min(0.2, max(0.0, $weight * 0.2));
		return (int) max(1, min(99, round($base * $factor)));
	}

	/** Keeps generated speciality attributes plausible for the player's GES band. */
	private function _calibrateAttributeForStrength(SimulationPlayer $player, $value, $key = '') {
		$baseStrength = max(1, min(99, $player->strength));
		$value = max(1, min(99, (int) $value));
		if ($baseStrength >= 90) {
			return $value;
		}
		$isPaceSpeciality = in_array((string) $key, array('antritt', 'beschleunigung', 'schnelligkeit', 'tempowechsel'), true);
		if ($baseStrength < 60) {
			$ceiling = $baseStrength + ($isPaceSpeciality ? 16 : 12);
		} elseif ($baseStrength < 70) {
			$ceiling = $baseStrength + ($isPaceSpeciality ? 16 : 14);
		} elseif ($baseStrength < 80) {
			$ceiling = $baseStrength + 15;
		} else {
			$ceiling = $baseStrength + 13;
		}
		return min($value, min(99, $ceiling));
	}

	/**
	 * @see ISimulationStrategy::penaltyShooting()
	 */
	public function penaltyShooting(SimulationMatch $match) {
		if(empty($match->extraTimeStarted) || (int)$match->minute<(int)$match->extraTimeEndMinute)
			throw new LogicException('Shootout requires completed extra time.');
		$playersHome = SimulationHelper::getPlayersForPenaltyShooting($match->homeTeam);
		$playersGuest = SimulationHelper::getPlayersForPenaltyShooting($match->guestTeam);
		$playersHome = $this->_moveDesignatedPenaltyTakerFirst($match->homeTeam, $playersHome);
		$playersGuest = $this->_moveDesignatedPenaltyTakerFirst($match->guestTeam, $playersGuest);
		if (!count($playersHome) || !count($playersGuest)) {
			return FALSE;
		}

		$match->isPenaltyShootout = TRUE;
		$match->shootoutAttempt=0;$match->shootoutAttemptsHome=0;$match->shootoutAttemptsGuest=0;
		StandardMatchEventService::recordBoundary($match,'shootout_start');
		$match->shootoutHomeGoals = 0;
		$match->shootoutGuestGoals = 0;
		$homeAttempts = 0;
		$guestAttempts = 0;
		$playerIndexHome = 0;
		$playerIndexGuest = 0;
		while (($homeAttempts + $guestAttempts) < 50) {
			$this->_shootPenalty($match, $playersHome[$playerIndexHome]);
			$homeAttempts++;
			$playerIndexHome = ($playerIndexHome + 1) % count($playersHome);
			$remainingGuest = max(0, 5 - $guestAttempts);
			if ($homeAttempts <= 5
					&& $match->shootoutHomeGoals > $match->shootoutGuestGoals + $remainingGuest) {
				break;
			}

			$this->_shootPenalty($match, $playersGuest[$playerIndexGuest]);
			$guestAttempts++;
			$playerIndexGuest = ($playerIndexGuest + 1) % count($playersGuest);
			$remainingHome = max(0, 5 - $homeAttempts);
			$remainingGuest = max(0, 5 - $guestAttempts);
			if ($guestAttempts <= 5
					&& ($match->shootoutHomeGoals > $match->shootoutGuestGoals + $remainingGuest
						|| $match->shootoutGuestGoals > $match->shootoutHomeGoals + $remainingHome)) {
				break;
			}

			if ($homeAttempts >= 5 && $guestAttempts >= 5
					&& $homeAttempts === $guestAttempts
					&& $match->shootoutHomeGoals !== $match->shootoutGuestGoals) {
				break;
			}
		}
		$match->isPenaltyShootout = FALSE;
		return $match->shootoutHomeGoals !== $match->shootoutGuestGoals;
	}

	private function _moveDesignatedPenaltyTakerFirst(SimulationTeam $team, array $players) {
		if (!$this->_isActiveTeamPlayer($team, $team->penaltyPlayer)) {
			return $players;
		}
		$out = array($team->penaltyPlayer);
		foreach ($players as $player) {
			if ((int) $player->id !== (int) $team->penaltyPlayer->id) {
				$out[] = $player;
			}
		}
		return $out;
	}

	private function _offsideProbability(SimulationMatch $match, SimulationPlayer $passer,
			SimulationPlayer $target, $isCross, $forcedContext = '') {
		if ((string) $target->position === (string) PLAYER_POSITION_GOALY
				|| (int) $passer->team->id !== (int) $target->team->id) {
			return 0;
		}
		$zone = strtoupper((string) $match->zone);
		$isAttackingPass = substr($zone, 0, 1) === 'A'
			|| (string) $target->position === (string) PLAYER_POSITION_STRIKER
			|| in_array((string) $match->tickerAssistType, array('through_ball', 'long_ball', 'goalkeeper_long_ball'), true);
		if (!$isAttackingPass && $forcedContext === '') {
			return 0;
		}
		$defendingTeam = SimulationHelper::getOpponentTeam($passer, $match);
		$pct = 1;
		if ((string) $target->position === (string) PLAYER_POSITION_STRIKER) $pct += 2;
		if ((string) $match->tickerAssistType === 'through_ball') $pct += 3;
		if (in_array((string) $match->tickerAssistType, array('long_ball', 'goalkeeper_long_ball'), true)) $pct += 1;
		if ($isCross) $pct += 1;
		if (!empty($match->tickerShotCounter)) $pct += 1;
		if ($forcedContext === 'free_kick') $pct += 2;
		if ((string) $defendingTeam->tacticDef === 'offside_trap') $pct += 3;
		elseif ((string) $defendingTeam->tacticDef === 'high_line') $pct += 2;
		$pct -= max(0, (int) floor(((int) $passer->strengthTech - 70) / 15));
		return max(0, min(11, $pct));
	}

	private function _resolveOffsideDecision(SimulationMatch $match, SimulationPlayer $passer,
			SimulationPlayer $target, $isCross) {
		$pct = $this->_offsideProbability($match, $passer, $target, $isCross);
		if ($pct < 1 || SimulationHelper::getMagicNumber(1, 100) > $pct) {
			return false;
		}
		$defendingTeam = SimulationHelper::getOpponentTeam($passer, $match);
		$defender = SimulationHelper::selectPlayer($defendingTeam, PLAYER_POSITION_DEFENCE, null);
		if (!($defender instanceof SimulationPlayer)) {
			$defender = SimulationHelper::selectPlayer($defendingTeam, PLAYER_POSITION_GOALY, null);
		}
		if (!($defender instanceof SimulationPlayer)) {
			return false;
		}
		// A controlled, deliberate play by the defender can reset offside. A block,
		// deflection or save never does.
		$deliberatePlayPct = max(3, min(16, 5 + (int) round(((int) $defender->strengthTech - 50) / 8)));
		if (SimulationHelper::getMagicNumber(1, 100) <= $deliberatePlayPct) {
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::record($match, 'offside', 'deliberate_defender_play', 'suppressed',
					'offside_position', 'play_continues', 'Ein kontrolliertes absichtliches Spielen des Verteidigers hebt die Abseitsposition auf.',
					array('defender_id' => (int) $defender->id, 'defender' => (string) $defender->name));
			}
			return false;
		}
		$context = $this->_offsideContext($match, $isCross);
		if (substr(strtoupper((string) $match->zone), 0, 1) === 'A'
				&& SimulationHelper::getMagicNumber(1, 100) <= 6) {
			$context = 'goal_disallowed';
		}
		$this->_emitOffside($match, $passer, $target, $defender, $context);
		return true;
	}

	private function _offsideContext(SimulationMatch $match, $isCross) {
		if ((string) $match->tickerSecondBallOrigin === 'corner') return 'after_corner';
		if ((string) $match->tickerSecondBallOrigin === 'free_kick') return 'free_kick';
		if ($isCross) return 'cross';
		if (!empty($match->tickerShotCounter)) return 'counter';
		$passes = 0;
		foreach ((array) $match->standardAttackEvents as $event) {
			if (in_array((string) ($event['event_type'] ?? ''), array(
					StandardMatchEventType::PASS_COMPLETED,
					StandardMatchEventType::LONG_PASS_COMPLETED,
			), true)) {
				$passes++;
			}
		}
		if ($passes >= 2) return 'combination';
		if (in_array((string) $match->tickerAssistType, array('through_ball', 'long_ball', 'goalkeeper_long_ball'), true)) {
			return 'through_ball';
		}
		return SimulationHelper::getMagicNumber(1, 100) <= 7 ? 'interfering' : 'general';
	}

	private function _emitOffside(SimulationMatch $match, SimulationPlayer $passer,
			SimulationPlayer $target, SimulationPlayer $defender, $context) {
		$defendingTeam = $defender->team;
		$goalkeeper = SimulationHelper::selectPlayer($defendingTeam, PLAYER_POSITION_GOALY, null);
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::OFFSIDE,
				$passer->team,
				array(
					'actor' => $target,
					'passer' => $passer,
					'receiver' => $target,
					'target' => $target,
					'defender' => $defender,
					'opponent' => $defender,
					'goalkeeper' => $goalkeeper,
				),
				'offside',
				array(
					'offside_context' => (string) $context,
					'assist_type' => (string) $match->tickerAssistType,
					'attack_ended' => true,
					'is_key_event' => true,
				),
				false,
				true
			);
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record($match, 'offside', 'offside_decision', 'triggered',
				'pass', (string) $context, 'Der Zielspieler greift aus einer simulierten Abseitsposition aktiv ins Spiel ein.',
				array('passer_id' => (int) $passer->id, 'target_id' => (int) $target->id, 'defender_id' => (int) $defender->id));
		}
		foreach ($this->_observers as $observer) {
			if (method_exists($observer, 'onOffside')) {
				$observer->onOffside($match, $passer, $target, $defender, (string) $context);
			}
		}
		$this->_clearReboundContext($match);
		$match->setPlayerWithBall($defender, 'offside_restart');
		if (class_exists('MatchSimulationDynamicsService')) {
			MatchSimulationDynamicsService::onTurnover($match);
		}
	}

	private function _prepareSecondBall(SimulationMatch $match, SimulationTeam $attackTeam,
			$defendingTeam, $origin, $outcome) {
		$match->tickerSecondBallPending = FALSE;
		$match->tickerSecondBallOrigin = '';
		$match->tickerSecondBallPlayer = null;
		if (!($defendingTeam instanceof SimulationTeam) || !in_array((string) $outcome, array('cleared', 'punched'), true)) {
			return;
		}
		$base = array('corner' => 27, 'free_kick' => 23, 'cross' => 19);
		$pct = isset($base[$origin]) ? $base[$origin] : 18;
		if ($outcome === 'punched') $pct += 7;
		if ((string) $match->weatherType === 'rain') $pct += 4;
		if (SimulationHelper::getMagicNumber(1, 100) > min(42, $pct)) {
			return;
		}
		$positionRoll = SimulationHelper::getMagicNumber(1, 100);
		$position = $positionRoll <= 58 ? PLAYER_POSITION_MIDFIELD
			: ($positionRoll <= 82 ? PLAYER_POSITION_STRIKER : PLAYER_POSITION_DEFENCE);
		$player = SimulationHelper::selectPlayer($attackTeam, $position, null);
		if (!($player instanceof SimulationPlayer)) {
			$player = SimulationHelper::selectPlayer($attackTeam, PLAYER_POSITION_MIDFIELD, null);
		}
		if ($player instanceof SimulationPlayer) {
			$match->tickerSecondBallPending = TRUE;
			$match->tickerSecondBallOrigin = (string) $origin;
			$match->tickerSecondBallPlayer = $player;
		}
	}

	private function _playPreparedSecondBall(SimulationMatch $match, SimulationTeam $attackTeam, $defendingTeam) {
		if (empty($match->tickerSecondBallPending)
				|| !($match->tickerSecondBallPlayer instanceof SimulationPlayer)
				|| !($defendingTeam instanceof SimulationTeam)) {
			return false;
		}
		$player = $match->tickerSecondBallPlayer;
		$origin = (string) $match->tickerSecondBallOrigin;
		$defender = SimulationHelper::selectPlayer($defendingTeam,
			SimulationHelper::getMagicNumber(1, 100) <= 64 ? PLAYER_POSITION_DEFENCE : PLAYER_POSITION_MIDFIELD, null);
		$attackWon = SimulationHelper::getMagicNumber(1, 100) <= 64;
		if (!($defender instanceof SimulationPlayer)) {
			$attackWon = true;
		}
		$offensive = $attackWon && SimulationHelper::getMagicNumber(1, 100) <= 46;
		$category = $attackWon ? ($offensive ? 'ZweiterBall_Offensiv' : 'ZweiterBall_gewonnen') : 'ZweiterBall_verloren';
		$match->setPlayerWithBall($attackWon ? $player : $defender, 'second_ball_duel_result');
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			$originEventType = $origin === 'corner' ? StandardMatchEventType::CORNER
				: ($origin === 'free_kick' ? StandardMatchEventType::FREE_KICK : 'cross');
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::SECOND_BALL,
				$attackTeam,
				array('actor' => $attackWon ? $player : $defender, 'winner' => $attackWon ? $player : $defender,
					'loser' => $attackWon ? $defender : $player, 'receiver' => $player, 'opponent' => $defender),
				$attackWon ? 'won' : 'lost',
				array('origin_event_type' => $originEventType, 'second_ball' => true,
					'creates_chance' => $offensive, 'scene_category' => $category),
				false,
				false
			);
		}
		$this->_notifyAmbient($match, 'scene_event', array(
			'category' => $category,
			'actor' => $attackWon ? $player : $defender,
			'receiver' => $player,
			'opponent' => $defender,
		));
		if (!$attackWon || !($defender instanceof SimulationPlayer)) {
			$this->_clearSecondBall($match);
			return true;
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record($match, 'event_chain', 'second_ball_recovered', 'triggered',
				$origin, 'attack_continues', 'Nach der ersten Abwehraktion gewinnt die angreifende Mannschaft den zweiten Ball.',
				array('player_id' => (int) $player->id, 'player' => (string) $player->name));
		}
		$target = SimulationHelper::selectPlayer($attackTeam, PLAYER_POSITION_STRIKER, $player);
		if ($target instanceof SimulationPlayer && SimulationHelper::getMagicNumber(1, 100) <= 7) {
			$defender = SimulationHelper::selectPlayer($defendingTeam, PLAYER_POSITION_DEFENCE, null);
			if ($defender instanceof SimulationPlayer) {
				$context = $origin === 'corner' ? 'after_corner' : 'second_ball';
				$this->_emitOffside($match, $player, $target, $defender, $context);
				$this->_clearSecondBall($match);
				return true;
			}
		}
		$match->tickerReboundActive = TRUE;
		$match->tickerReboundOrigin = 'second_ball_' . $origin;
		$match->tickerReboundTeamId = (int) $attackTeam->id;
		$match->tickerReboundMinute = (int) $match->minute;
		$match->tickerAssistType = '';
		if ($offensive || SimulationHelper::getMagicNumber(1, 100) <= 54) {
			$this->shoot($match);
		}
		$this->_clearSecondBall($match);
		return true;
	}

	private function _clearSecondBall(SimulationMatch $match) {
		$match->tickerSecondBallPending = FALSE;
		$match->tickerSecondBallOrigin = '';
		$match->tickerSecondBallPlayer = null;
	}

	private function _resolveVarPenaltyCardOutcome(SimulationMatch $match, SimulationPlayer $offender, $reason, $currentTackle) {
		$currentTackle = (string) $currentTackle;
		if (!empty($match->decisionIncident['physical_contact'])) {
			$decision=PhysicalContactResolution::adjudicate($match->decisionIncident['physical_contact']);
			return in_array($decision['card'],array('red','yellow'),true)?'existing_card':'none';
		}
		if ($currentTackle === 'red' || $currentTackle === 'yellow' || (int) $offender->redCard > 0) {
			return 'existing_card';
		}
		$maxCards = max(0, (int) getConfig('sim_max_cards_per_match', 0));
		if ($maxCards > 0 && (int) $match->cardsEmittedThisMatch >= $maxCards) {
			return 'none';
		}
		$alreadyBooked = (int) $offender->yellowCards > 0;
		$redPct = (string) $reason === 'handball'
			? $this->_simCfgInt('sim_var_handball_red_card_pct', '1', 0, 8)
			: $this->_simCfgInt('sim_var_foul_red_card_pct', '1', 0, 10);
		$yellowPct = (string) $reason === 'handball'
			? $this->_simCfgInt('sim_var_handball_yellow_card_pct', '8', 0, 40)
			: $this->_simCfgInt('sim_var_foul_yellow_card_pct', '12', 0, 45);
		if (SimulationHelper::getMagicNumber(1, 100) <= $redPct) {
			return 'red';
		}
		if (SimulationHelper::getMagicNumber(1, 100) <= $yellowPct) {
			return $alreadyBooked ? 'second_yellow' : 'yellow';
		}
		return 'none';
	}

	private function _applyVarPenaltyCardOutcome(SimulationMatch $match, SimulationPlayer $offender,
			SimulationPlayer $fouled, $cardOutcome) {
		$cardOutcome = (string) $cardOutcome;
		if (!in_array($cardOutcome, array('yellow', 'second_yellow', 'red'), true)) {
			return;
		}
		if ((int) $offender->redCard > 0 || !$this->_isActiveTeamPlayer($offender->team, $offender)) {
			return;
		}
		$maxCards = max(0, (int) getConfig('sim_max_cards_per_match', 0));
		if ($maxCards > 0 && (int) $match->cardsEmittedThisMatch >= $maxCards) {
			return;
		}
		$previousCardFlavor = (string) ($match->tickerCardFlavor ?? '');
		$previousPlayerWithBall = $match->getPlayerWithBall();
		$match->tickerCardFlavor = 'var';
		$match->setPlayerWithBall($fouled, 'discipline_context_only');
		$match->cardsEmittedThisMatch++;
		foreach ($this->_observers as $observer) {
			if ($cardOutcome === 'red') {
				$maxMatchesBlocked = max(0, (int) getConfig('sim_maxmatches_blocked'));
				$observer->onRedCard($match, $offender, $maxMatchesBlocked > 0 ? SimulationHelper::getMagicNumber(1, $maxMatchesBlocked) : 0);
			} else {
				$observer->onYellowCard($match, $offender);
			}
		}
		$match->tickerCardFlavor = $previousCardFlavor;
		if ($previousPlayerWithBall instanceof SimulationPlayer) {
			$match->setPlayerWithBall($previousPlayerWithBall, 'discipline_context_restore');
		}
	}

	private function foulPenalty(SimulationMatch $match, SimulationTeam $team, $penaltyReview = '', $fouled = null, $offender = null) {
		// select player to shoot (strongest)
		$players = SimulationHelper::getPlayersForPenaltyShooting($team);
		$player = isset($players[0]) ? $players[0] : null;
		if ($this->_isActiveTeamPlayer($team, $team->penaltyPlayer)) {
			$player = $team->penaltyPlayer;
		}
		if ($player === null) {
			return;
		}

		$match->setPlayerWithBall($player, 'penalty_taker_restart');

		// The awarded decision is recorded BEFORE execution with the real foul
		// participants from this physical branch, not reconstructed from names.
		foreach($this->_observers as $observer)if(method_exists($observer,'onPenaltyAward'))
			$observer->onPenaltyAward($match,$player,$fouled,$offender,$penaltyReview);
		// execute shoot
		if ($this->_shootPenalty($match, $player, $penaltyReview)) {
			// Score, player goal and grades are updated by DefaultSimulationObserver.
		} else {
			// choose goaly as next player
			$goaly = SimulationHelper::selectPlayer(SimulationHelper::getOpponentTeam($player, $match), PLAYER_POSITION_GOALY, null);
			$match->setPlayerWithBall($goaly, 'penalty_goalkeeper_recovery');
			$match->previousZone=$match->zone;$match->zone='DM';
		}
	}

	private function _setPassTargetProbabilities() {
		$this->_passTargetProbPerPosition[PLAYER_POSITION_GOALY][PLAYER_POSITION_GOALY] = 0;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_GOALY][PLAYER_POSITION_DEFENCE] = 69;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_GOALY][PLAYER_POSITION_MIDFIELD] = 30;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_GOALY][PLAYER_POSITION_STRIKER] = 1;

		$this->_passTargetProbPerPosition[PLAYER_POSITION_DEFENCE][PLAYER_POSITION_GOALY] = 10;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_DEFENCE][PLAYER_POSITION_DEFENCE] = 20;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_DEFENCE][PLAYER_POSITION_MIDFIELD] = 65;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_DEFENCE][PLAYER_POSITION_STRIKER] = 8;

		$this->_passTargetProbPerPosition[PLAYER_POSITION_MIDFIELD][PLAYER_POSITION_GOALY] = 1;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_MIDFIELD][PLAYER_POSITION_DEFENCE] = 24;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_MIDFIELD][PLAYER_POSITION_MIDFIELD] = 55;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_MIDFIELD][PLAYER_POSITION_STRIKER] = 20;

		$this->_passTargetProbPerPosition[PLAYER_POSITION_STRIKER][PLAYER_POSITION_GOALY] = 0;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_STRIKER][PLAYER_POSITION_DEFENCE] = 10;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_STRIKER][PLAYER_POSITION_MIDFIELD] = 60;
		$this->_passTargetProbPerPosition[PLAYER_POSITION_STRIKER][PLAYER_POSITION_STRIKER] = 30;
	}

	private function _setOpponentPositions() {
		$this->_opponentPositions[PLAYER_POSITION_GOALY] = PLAYER_POSITION_STRIKER;
		$this->_opponentPositions[PLAYER_POSITION_DEFENCE] = PLAYER_POSITION_STRIKER;
		$this->_opponentPositions[PLAYER_POSITION_MIDFIELD] = PLAYER_POSITION_MIDFIELD;
		$this->_opponentPositions[PLAYER_POSITION_STRIKER] = PLAYER_POSITION_DEFENCE;
	}

	private function _countPlayersAtPosition(SimulationTeam $team, $position) {
		if (!isset($team->positionsAndPlayers[$position]) || !is_array($team->positionsAndPlayers[$position])) {
			return 0;
		}
		return count($team->positionsAndPlayers[$position]);
	}

	private function _teamShots(SimulationTeam $team) {
		$shots = 0;
		foreach ((array) $team->positionsAndPlayers as $players) {
			foreach ((array) $players as $player) {
				if ($player instanceof SimulationPlayer) {
					$shots += (int) $player->getShoots();
				}
			}
		}
		return $shots;
	}

	private function _isActiveTeamPlayer(SimulationTeam $team, $player) {
		if (!($player instanceof SimulationPlayer) || (int) $player->team->id !== (int) $team->id) {
			return false;
		}
		foreach ((array) $team->positionsAndPlayers as $players) {
			foreach ((array) $players as $activePlayer) {
				if ($activePlayer instanceof SimulationPlayer && (int) $activePlayer->id === (int) $player->id) {
					return true;
				}
			}
		}
		return false;
	}

	private function _restorePlayerWithBall(SimulationMatch $match) {
		$preferredTeam = ((int) $match->minute + (int) $match->id) % 2 === 0 ? $match->homeTeam : $match->guestTeam;
		$fallbackTeam = $preferredTeam === $match->homeTeam ? $match->guestTeam : $match->homeTeam;
		foreach (array($preferredTeam, $fallbackTeam) as $team) {
			foreach (array(PLAYER_POSITION_MIDFIELD, PLAYER_POSITION_DEFENCE, PLAYER_POSITION_STRIKER, PLAYER_POSITION_GOALY) as $position) {
				$player = SimulationHelper::selectPlayer($team, $position, null);
				if ($player instanceof SimulationPlayer) {
					$match->setPlayerWithBall($player, 'ball_holder_recovery');
					return $player;
				}
			}
		}
		return null;
	}

	private function _setShootProbPerPosition() {
		$this->_shootProbPerPosition[PLAYER_POSITION_GOALY] = 0;
		$this->_shootProbPerPosition[PLAYER_POSITION_DEFENCE] = 6;
		$this->_shootProbPerPosition[PLAYER_POSITION_MIDFIELD] = 18;
		$this->_shootProbPerPosition[PLAYER_POSITION_STRIKER] = 32;
	}

	/**
	 * Selects a receiver from the requested line, but respects the actual
	 * formation role and the team's match plan. This keeps short passing in
	 * connected central roles and makes wing/counter play use the fitting
	 * wide or advanced players more often.
	 */
	private function _selectTacticalPlayer(SimulationTeam $team, $position, $excludePlayer, SimulationMatch $match, $purpose) {
		$candidates = array();
		if (isset($team->positionsAndPlayers[$position]) && is_array($team->positionsAndPlayers[$position])) {
			foreach ($team->positionsAndPlayers[$position] as $candidate) {
				if ($candidate instanceof SimulationPlayer
					&& (!$excludePlayer || (int) $candidate->id !== (int) $excludePlayer->id)) {
					$candidates[] = $candidate;
				}
			}
		}
		if (!count($candidates)) {
			return SimulationHelper::selectPlayer($team, $position, $excludePlayer);
		}

		$currentSide = substr(strtoupper((string) $match->zone), 1, 1);
		$tacticMid = (string) $team->tacticMid;
		$tacticAtt = (string) $team->tacticAtt;
		$opponent = $team->id == $match->homeTeam->id ? $match->guestTeam : $match->homeTeam;
		$behavior = MatchBehaviorService::getProfile($match, $team, $opponent);
		$weights = array();
		foreach ($candidates as $index => $candidate) {
			$main = strtoupper((string) $candidate->mainPosition);
			$side = $this->_mainPositionSide($main);
			$weight = 20 + (int) round(max(0, $candidate->strength) / 12);

			if ($purpose === 'pass') {
				if ($main === 'OM') {
					$weight += 140;
				} elseif ($main === 'ZM') {
					$weight += 30;
				} elseif ($main === 'DM') {
					$weight = max(1, $weight - 6);
				}
				if (in_array($tacticMid, array('short_passing', 'center_play'), true)) {
					$weight += in_array($main, array('DM', 'ZM', 'OM', 'MS'), true) ? 25 : 3;
				}
				if (in_array($tacticMid, array('wing_play', 'wide_play'), true) || $tacticAtt === 'wings') {
					$weight += $side !== '' ? 30 : 2;
				}
				if ($behavior['attacking_width'] === 'wide') {
					$weight += $side !== '' ? 24 : -4;
				} elseif ($behavior['attacking_width'] === 'narrow') {
					$weight += in_array($main, array('DM', 'ZM', 'OM', 'MS', 'LS', 'RS'), true) && $side === '' ? 24 : -5;
				}
				// A focus creates more instances of a matchup; it does not make that
				// matchup stronger. The opposing flank stays available, just less used.
				$focus = (string) ($behavior['attack_focus'] ?? 'balanced');
				if (($focus === 'left' && $side === 'L') || ($focus === 'right' && $side === 'R')) {
					$weight += 32;
				} elseif ($focus === 'center' && $side === '' && in_array($main, array('DM', 'ZM', 'OM', 'MS'), true)) {
					$weight += 32;
				} elseif ($focus !== 'balanced') {
					$weight = max(1, $weight - 5);
				}
				if ((int) $behavior['box_commitment'] > 0 && in_array($main, array('LV', 'RV', 'LAV', 'RAV', 'IV'), true)
						&& in_array(substr(strtoupper((string) $match->zone), 0, 1), array('M', 'A'), true)) {
					$weight += (int) $behavior['box_commitment'] * 8;
				}
				if ($tacticMid === 'overload') {
					$weight += ($side !== '' && $side === $currentSide) ? 34 : 4;
				}
				if ($team->longPasses || $tacticMid === 'long_balls') {
					$weight += in_array($main, array('LS', 'MS', 'RS', 'OM'), true) ? 24 : 4;
				}
				if ($team->counterattacks || $tacticAtt === 'counter') {
					$weight += in_array($main, array('LS', 'MS', 'RS', 'LM', 'RM'), true) ? 28 : 3;
				}
				if (($currentSide === 'L' || $currentSide === 'R') && $side === $currentSide) {
					$weight += 16;
				}
			}
			$weights[$index] = max(1, $weight);
		}
		return $this->_pickWeightedCandidate($candidates, $weights);
	}

	/**
	 * Chooses a positionally plausible direct opponent. Left-sided attackers
	 * meet right-sided defenders, central creators meet holding midfielders,
	 * and centre forwards primarily meet centre-backs.
	 */
	private function _selectLogicalOpponent(SimulationTeam $team, $position, SimulationPlayer $actor, SimulationMatch $match) {
		$candidates = array();
		$seen = array();
		foreach ((array) $team->positionsAndPlayers as $linePlayers) {
			foreach ((array) $linePlayers as $candidate) {
				if (!($candidate instanceof SimulationPlayer)
						|| (int) $candidate->id === (int) $actor->id
						|| isset($seen[(int) $candidate->id])
						|| (string) $candidate->position === (string) PLAYER_POSITION_GOALY
						|| in_array(strtoupper((string) $candidate->mainPosition), array('T', 'TW'), true)) {
					continue;
				}
				$seen[(int) $candidate->id] = true;
				$candidates[] = $candidate;
			}
		}
		if (!count($candidates)) {
			foreach (array($position, PLAYER_POSITION_DEFENCE, PLAYER_POSITION_MIDFIELD, PLAYER_POSITION_STRIKER) as $fallbackPosition) {
				if ((string) $fallbackPosition === (string) PLAYER_POSITION_GOALY) {
					continue;
				}
				$fallback = SimulationHelper::selectPlayer($team, $fallbackPosition, null);
				if ($fallback instanceof SimulationPlayer
						&& (string) $fallback->position !== (string) PLAYER_POSITION_GOALY
						&& !in_array(strtoupper((string) $fallback->mainPosition), array('T', 'TW'), true)) {
					return $fallback;
				}
			}
			return null;
		}

		$actorMain = strtoupper((string) $actor->mainPosition);
		$zoneCode = strtoupper((string) $match->zone);
		$zoneSide = strlen($zoneCode) > 1 ? substr($zoneCode, 1, 1) : 'M';
		// Aus Sicht des Angreifers rechts bedeutet für den Gegner dessen linke Abwehrseite.
		$wantedSide = $zoneSide === 'L' ? 'R' : ($zoneSide === 'R' ? 'L' : '');
		$direct = array();
		$cover = array();
		$unusual = array();
		foreach ($candidates as $index => $candidate) {
			$main = strtoupper((string) $candidate->mainPosition);
			$side = $this->_mainPositionSide($main);
			$isDirect = false;
			if ($wantedSide !== '') {
				$isDirect = $side === $wantedSide
					&& in_array($main, array('LV', 'RV', 'LM', 'RM', 'IV', 'DM', 'ZM'), true);
			} elseif (in_array($actorMain, array('OM', 'ZOM', 'ZM'), true)) {
				$isDirect = in_array($main, array('DM', 'ZDM', 'ZM', 'IV'), true);
			} elseif (in_array($actorMain, array('MS', 'ST'), true)) {
				$isDirect = $main === 'IV';
			} elseif (in_array($actorMain, array('DM', 'ZDM'), true)) {
				$isDirect = in_array($main, array('OM', 'ZOM', 'ZM'), true);
			}
			if ($isDirect) {
				$direct[] = $index;
			} elseif (in_array($main, array('IV', 'DM', 'ZDM', 'ZM', 'LV', 'RV'), true)) {
				$cover[] = $index;
			} else {
				$unusual[] = $index;
			}
		}
		// Fehlt ein idealer Zonengegner, wird die angeforderte Mannschaftslinie
		// als direkter Pool verwendet, statt einen unpassenden Spieler zu erzwingen.
		if (!count($direct)) {
			foreach ($candidates as $index => $candidate) {
				if ((string) $candidate->position === (string) $position) {
					$direct[] = $index;
					$cover = array_values(array_diff($cover, array($index)));
					$unusual = array_values(array_diff($unusual, array($index)));
				}
			}
		}

		$weights = array();
		foreach ($candidates as $index => $candidate) {
			/*
			 * 70 % direkter Zonen-/Positionsgegner, 20 % absichernder
			 * Spieler, 10 % ungewöhnliche Spielsituation. Innerhalb eines
			 * Pools entscheiden Stärke und Zufall über den konkreten Spieler.
			 */
			if (in_array($index, $direct, true)) {
				$weight = (int) round(700 / max(1, count($direct)));
			} elseif (in_array($index, $cover, true)) {
				$weight = (int) round(200 / max(1, count($cover)));
			} else {
				$weight = (int) round(100 / max(1, count($unusual)));
			}
			$weights[$index] = max(1, $weight + (int) round(max(0, $candidate->strength) / 20));
		}
		return $this->_pickWeightedCandidate($candidates, $weights);
	}

	private function _pickWeightedCandidate(array $candidates, array $weights) {
		$total = array_sum($weights);
		if ($total < 1 || !count($candidates)) {
			return count($candidates) ? $candidates[0] : null;
		}
		$roll = SimulationHelper::getMagicNumber(1, $total);
		$cursor = 0;
		foreach ($candidates as $index => $candidate) {
			$cursor += (int) ($weights[$index] ?? 1);
			if ($roll <= $cursor) {
				return $candidate;
			}
		}
		return end($candidates);
	}

	private function _selectWeightedKey(array $weights) {
		$normalized = array();
		foreach ($weights as $key => $weight) {
			$normalized[$key] = max(0, (int) round($weight));
		}
		$total = array_sum($normalized);
		if ($total < 1) {
			return key($weights);
		}
		$roll = SimulationHelper::getMagicNumber(1, $total);
		$cursor = 0;
		foreach ($normalized as $key => $weight) {
			$cursor += $weight;
			if ($roll <= $cursor) {
				return $key;
			}
		}
		end($normalized);
		return key($normalized);
	}

	private function _mainPositionSide($mainPosition) {
		if (in_array($mainPosition, array('LV', 'LM', 'LS', 'LA'), true)) {
			return 'L';
		}
		if (in_array($mainPosition, array('RV', 'RM', 'RS', 'RA'), true)) {
			return 'R';
		}
		return '';
	}

	private function _resolveMatchFlow(SimulationMatch $match, SimulationTeam $attackTeam, SimulationTeam $defTeam) {
		$minute = max(0, (int) $match->minute);
		$recent = array('shots' => 0, 'major' => 0, 'duels' => 0, 'turnovers' => 0, 'attack' => 0, 'defence' => 0,
			'fouls' => 0, 'second_balls' => 0, 'counter_events' => 0);
		foreach (array_reverse(StandardMatchEventService::physicalHistory($match)) as $event) {
			$eventMinute = (int) ($event['minute'] ?? 0);
			if ($eventMinute < $minute - 6) {
				break;
			}
			$type = (string) ($event['event_type'] ?? '');
			$attackType = (string) ($event['attack_type'] ?? '');
			if (in_array($type, array('shot', 'goal', 'free_kick', 'penalty'), true)) $recent['shots']++;
			if ((int) ($event['importance'] ?? 0) >= 58) $recent['major']++;
			if (in_array($type, array('duel_ball_won', 'duel_ball_lost', 'foul'), true)) $recent['duels']++;
			if (in_array($type, array('pass_intercepted', 'duel_ball_won'), true)) $recent['turnovers']++;
			if ($type === 'foul') $recent['fouls']++;
			if ($type === 'second_ball') $recent['second_balls']++;
			if ($attackType === 'counter') $recent['counter_events']++;
			if ((int) ($event['team_id'] ?? 0) === (int) $attackTeam->id) $recent['attack']++;
			if ((int) ($event['team_id'] ?? 0) === (int) $defTeam->id) $recent['defence']++;
		}
		$shotless = max(0, $minute - (int) $match->tickerLastShotMinute);
		$attackGoals = (int) $attackTeam->getGoals();
		$defGoals = (int) $defTeam->getGoals();
		$press = (int) $attackTeam->pressMid + (int) $attackTeam->pressAtt
			+ (int) $defTeam->pressMid + (int) $defTeam->pressAtt;
		$bothTeamsActive = $recent['attack'] >= 2 && $recent['defence'] >= 2;
		$phase = $minute <= 18 && $recent['major'] <= 1 ? 'probing' : 'controlled';
		if ($minute >= 75 && $attackGoals < $defGoals && (int) $attackTeam->offensive >= 50) {
			$phase = 'late_pressure';
		} elseif ($minute >= 68 && $attackGoals > $defGoals && $recent['shots'] <= 1 && $recent['major'] <= 4) {
			$phase = 'management';
		} elseif ($shotless >= 7 && $recent['major'] <= 1 && $minute >= 12
				&& !($minute >= 75 && $attackGoals !== $defGoals)) {
			$phase = 'quiet';
		} elseif ($recent['attack'] >= 4 && $recent['attack'] >= $recent['defence'] + 3
				&& ($recent['major'] >= 2 || ($recent['shots'] >= 1 && substr(strtoupper((string) $match->zone), 0, 1) === 'A'))) {
			$phase = 'dominance';
		} elseif (($minute >= 65 && $attackGoals < $defGoals && (int) $attackTeam->offensive >= 48)
				|| ($recent['attack'] >= 3 && $recent['attack'] > $recent['defence'] && ($recent['shots'] >= 1 || $recent['major'] >= 2))) {
			$phase = 'pressure';
		} elseif (($bothTeamsActive && $recent['shots'] >= 2 && $recent['turnovers'] >= 4)
				|| ($bothTeamsActive && $recent['shots'] >= 2 && $recent['major'] >= 5)
				|| ($recent['counter_events'] >= 3 && $recent['duels'] + $recent['turnovers'] >= 6
					&& $recent['shots'] >= 2)) {
			$phase = 'wild';
		} elseif ($recent['duels'] + $recent['turnovers'] >= 6 || $recent['fouls'] >= 3) {
			$phase = 'hectic';
		} elseif ($recent['shots'] >= 2 || ((int) $attackTeam->offensive >= 67 && (int) $defTeam->offensive >= 62)) {
			$phase = 'open';
		}

		$reason = 'slow_buildup';
		if ($phase === 'wild') {
			$reason = 'transition_chaos';
		} elseif ($phase === 'hectic') {
			$reason = $recent['fouls'] >= 2 ? 'many_interruptions' : 'duel_pressure';
		} elseif ($phase === 'dominance') {
			$reason = 'territorial_dominance';
		} elseif ($phase === 'late_pressure') {
			$reason = 'late_chasing';
		} elseif ($phase === 'management' || ($minute >= 78 && $attackGoals !== $defGoals)) {
			$reason = 'late_game_management';
		} elseif ($attackGoals > $defGoals && $phase !== 'open'
				&& $minute >= 6 && $recent['attack'] >= 6
				&& $recent['attack'] >= 2 * max(1, $recent['defence'])
				&& $recent['turnovers'] <= 1 && $recent['shots'] <= 1
				&& $recent['major'] <= 3 && (int) $attackTeam->offensive <= 55) {
			$reason = 'leading_team_controls';
		} elseif ((int) $attackTeam->offensive <= 46 && (int) $defTeam->offensive <= 46) {
			$reason = 'low_risk';
		} elseif ((int) $attackTeam->pressDef <= 1 && (int) $defTeam->pressDef <= 1) {
			$reason = 'deep_defenses';
		} elseif ($press >= 8 && $recent['shots'] === 0) {
			$reason = 'high_press_stalemate';
		} elseif (abs((int) $attackTeam->offensive - (int) $defTeam->offensive) >= 16
				&& (int) $attackTeam->offensive < (int) $defTeam->offensive) {
			$reason = 'underdog_pinned_back';
		} elseif ($recent['turnovers'] >= 3 && $recent['shots'] === 0) {
			$reason = 'poor_final_pass';
		} elseif ($recent['attack'] >= 4 && $recent['shots'] === 0) {
			$reason = 'dominant_no_chances';
		} elseif ($recent['duels'] >= 3 || (($minute + (int) $match->id) % 2 === 0)) {
			$reason = 'midfield_stalemate';
		}
		return array('phase' => $phase, 'reason' => $reason, 'shotless' => $shotless, 'recent' => $recent);
	}

	private function _noRelevantEventPct(SimulationMatch $match, SimulationPlayer $player, $phase) {
		$pct = $this->_simCfgInt('sim_flow_no_event_pct', '12', 3, 80);
		$phaseMods = array('quiet' => 15, 'controlled' => 5, 'probing' => 9, 'management' => 12,
			'open' => -12, 'hectic' => -10, 'pressure' => -16, 'dominance' => -14,
			'late_pressure' => -18, 'wild' => -18);
		$pct += (int) ($phaseMods[$phase] ?? 0);
		$team = $player->team;
		$opponent = SimulationHelper::getOpponentTeam($player, $match);
		$teamOffensive = isset($team->offensive) ? (int) $team->offensive : 50;
		$isTrailingLate = $opponent instanceof SimulationTeam
			&& (int) $match->minute >= 68
			&& (int) $team->getGoals() < (int) $opponent->getGoals();
		if (in_array($phase, array('quiet', 'controlled', 'probing', 'management'), true)) {
			if ($teamOffensive <= 38) $pct += 7;
			elseif ($teamOffensive <= 46) $pct += 4;
			if ((string) $team->tacticAtt === 'counter' && !$isTrailingLate) $pct += 3;
		}
		if ($isTrailingLate) {
			$pct -= 7;
		}
		if ($opponent instanceof SimulationTeam) {
			$behavior = MatchBehaviorService::getProfile($match, $team, $opponent);
			if ($behavior['tempo'] === 'calm') $pct += 7;
			elseif ($behavior['tempo'] === 'high') $pct -= 4;
			if ($behavior['mode'] === 'all_in') $pct -= 7;
			elseif ($behavior['mode'] === 'lead_protect') $pct += 5;
		}
		$zone = substr(strtoupper((string) $match->zone), 0, 1);
		if ($zone === 'D') $pct += 12;
		elseif ($zone === 'M') $pct += 3;
		elseif ($zone === 'A') $pct -= 22;
		$chainLength = count((array) $match->standardAttackEvents);
		if ($chainLength >= 1) $pct -= 10;
		if ($chainLength >= 2) $pct -= 8;
		if ($chainLength >= 3) $pct -= 8;
		if ((string) $player->position === (string) PLAYER_POSITION_STRIKER && $zone === 'A') $pct -= 8;
		return max(8, min(80, $pct));
	}

	private function _ambientNoEventPct(SimulationMatch $match, $phase) {
		$pct = $this->_simCfgInt('sim_flow_ambient_no_event_pct', '34', 10, 90);
		$mods = array('quiet' => 12, 'controlled' => 4, 'probing' => 8, 'management' => 12,
			'open' => -12, 'hectic' => -10, 'pressure' => -16, 'dominance' => -14,
			'late_pressure' => -18, 'wild' => -18);
		$pct += (int) ($mods[$phase] ?? 0);
		$dense = $this->_recentMajorEventCount($match, 2);
		if ($dense >= $this->_simCfgInt('sim_flow_event_soft_cap', '5', 2, 10)) {
			$pct += 15;
		}
		return max(12, min(88, $pct));
	}

	private function _recentMajorEventCount(SimulationMatch $match, $minutes) {
		$count = 0;
		$threshold = max(0, (int) $match->minute - max(1, (int) $minutes));
		foreach (array_reverse(StandardMatchEventService::physicalHistory($match)) as $event) {
			if ((int) ($event['minute'] ?? 0) < $threshold) break;
			if ((int) ($event['importance'] ?? 0) >= 58) $count++;
		}
		return $count;
	}

	private function _softDensityGuard(SimulationMatch $match, $pulses) {
		$cap = $this->_simCfgInt('sim_flow_event_soft_cap', '5', 2, 10);
		$dense = $this->_recentMajorEventCount($match, 2);
		if ($dense >= $cap + 2) return 0;
		if ($dense >= $cap) return min(1, (int) $pulses);
		return max(0, (int) $pulses);
	}

	private function _maybeEmitMatchPhaseComment(SimulationMatch $match, SimulationTeam $team, array $flow) {
		$minute = (int) $match->minute;
		$phase = (string) ($flow['phase'] ?? 'controlled');
		$category = $this->_matchPhaseCategory($phase, $minute);
		if ($category === '') return;
		$contextPhase = ($category === 'Spielphase_abtasten' && $phase === 'controlled') ? 'probing' : $phase;
		$shotless = max(0, $minute - (int) $match->tickerLastShotMinute);
		$matchCap = $this->_simCfgInt('sim_flow_phase_comment_match_cap', '6', 1, 8);
		if ((int) $match->tickerPhaseCommentCount >= $matchCap) return;
		if ($category === 'Spielphase_ruhig') {
			$minimum = $this->_simCfgInt('sim_flow_quiet_shotless_min', '8', 5, 15);
			if ($minute < 9 || $shotless < $minimum || (int) $match->tickerQuietCommentCount >= 3) return;
		} elseif ($minute < 5) {
			return;
		}
		$baseCooldown = $category === 'Spielphase_ruhig'
			? $this->_simCfgInt('sim_flow_quiet_comment_cooldown', '12', 6, 18)
			: $this->_simCfgInt('sim_flow_phase_comment_cooldown', '10', 5, 18);
		$cooldown = $baseCooldown + ((int) $match->id + (int) $match->tickerPhaseCommentCount) % 4;
		$lastCategoryMinute = (int) ($match->tickerPhaseCommentLastByCategory[$category] ?? -30);
		if ($minute - (int) $match->tickerLastPhaseCommentMinute < max(4, $cooldown - 3)
				|| $minute - $lastCategoryMinute < $cooldown) return;
		$chanceByCategory = array(
			'Spielphase_abtasten' => 28,
			'Spielphase_dominanz' => 14,
			'Spielphase_druck' => 32,
			'Spielphase_hektisch' => 11,
			'Spielphase_ruhig' => $this->_simCfgInt('sim_flow_quiet_comment_pct', '22', 8, 42),
			'Spielphase_schlussdruck' => 40,
			'Spielphase_verwaltung' => 35,
			'Spielphase_wild' => 8,
		);
		$chance = (int) ($chanceByCategory[$category] ?? 25);
		if ($category === 'Spielphase_ruhig' && $phase === 'quiet') $chance = min(30, $chance + 6);
		if (EditorialRandom::number($match, 1, 100) > $chance) return;

		$actor = $match->getPlayerWithBall();
		$reason = (string) ($flow['reason'] ?? 'slow_buildup');
		foreach ($this->_observers as $observer) {
			if (method_exists($observer, 'onMatchPhase')) {
				$observer->onMatchPhase($match, $team, $category, $contextPhase, $reason);
			} elseif ($category === 'Spielphase_ruhig' && method_exists($observer, 'onQuietPhase')) {
				$observer->onQuietPhase($match, $team, $reason);
			}
		}
		$match->tickerLastPhaseCommentMinute = $minute;
		$match->tickerPhaseCommentLastByCategory[$category] = $minute;
		$match->tickerPhaseCommentCount++;
		if ($category === 'Spielphase_ruhig') {
			$match->tickerLastQuietCommentMinute = $minute;
			$match->tickerQuietCommentCount++;
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record($match, 'match_flow', 'match_phase_comment', 'triggered',
				$contextPhase, $category,
				'Eine Spielphase wurde aus dem echten Spielzustand erkannt und sparsam kommentiert.',
				array('reason' => $reason, 'shotless_minutes' => $shotless, 'cooldown' => $cooldown,
					'recent' => (array) ($flow['recent'] ?? array())));
		}
	}

	private function _matchPhaseCategory($phase, $minute) {
		switch ((string) $phase) {
			case 'quiet': return 'Spielphase_ruhig';
			case 'probing': return 'Spielphase_abtasten';
			case 'dominance': return 'Spielphase_dominanz';
			case 'pressure': return 'Spielphase_druck';
			case 'hectic': return 'Spielphase_hektisch';
			case 'late_pressure': return 'Spielphase_schlussdruck';
			case 'management': return 'Spielphase_verwaltung';
			case 'wild': return 'Spielphase_wild';
			case 'controlled':
				return (int) $minute <= 18 ? 'Spielphase_abtasten' : '';
		}
		return '';
	}

	/**
	 * Eckball nach verworfenem Abschluss / Block – höhere Basischance + Taktik/Wetter.
	 *
	 * @param SimulationMatch $match
	 * @param SimulationPlayer $player schießender Spieler (Angreifer)
	 * @param int $cornerPct Rohwahrscheinlichkeit (Kappung: sim_corner_after_miss_min_p / sim_corner_after_miss_max_p)
	 */
	private function _notifyAmbient(SimulationMatch $match, $code, array $ctx) {
		foreach ($this->_observers as $observer) {
			$observer->onAmbientMinuteChurn($match, $code, $ctx);
		}
	}

	private function _maybeGoalLineRestartAfterDefensiveTouch(SimulationMatch $match,
			SimulationPlayer $attacker, ?SimulationPlayer $lastTouchPlayer = null, $category = '',
			$cornerPct = 0, array $roles = array()) {
		$category = (string) $category;
		if ($category === '' || !($lastTouchPlayer instanceof SimulationPlayer)
				|| !class_exists('StandardMatchEventService') || !class_exists('StandardMatchEventType')) {
			return false;
		}
		if ((int) $attacker->team->id === (int) $lastTouchPlayer->team->id) {
			return false;
		}
		$minP = $this->_simCfgInt('sim_corner_after_miss_min_p', '4', 1, 50);
		$maxP = $this->_simCfgInt('sim_corner_after_miss_max_p', '40', 5, 95);
		$pTrue = max($minP, min($maxP, (int) $cornerPct));
		if (SimulationHelper::getMagicNumber(1, 100) > $pTrue) {
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::record(
					$match,
					'restart',
					'goal_line_exit_check',
					'suppressed',
					$category,
					'ball_stays_playable',
					'Nach defensivem Kontakt entsteht kein Toraus-Restart.',
					array(
						'roll_pct' => $pTrue,
						'attacker_id' => (int) $attacker->id,
						'last_touch_player_id' => (int) $lastTouchPlayer->id,
					)
				);
			}
			return false;
		}

		$actor = isset($roles['actor']) && $roles['actor'] instanceof SimulationPlayer
			? $roles['actor'] : $attacker;
		$receiver = isset($roles['receiver']) && $roles['receiver'] instanceof SimulationPlayer
			? $roles['receiver'] : $lastTouchPlayer;
		$passer = isset($roles['passer']) && $roles['passer'] instanceof SimulationPlayer
			? $roles['passer'] : $attacker;
		$defender = isset($roles['defender']) && $roles['defender'] instanceof SimulationPlayer
			? $roles['defender'] : $lastTouchPlayer;
		$goalkeeper = isset($roles['goalkeeper']) && $roles['goalkeeper'] instanceof SimulationPlayer
			? $roles['goalkeeper'] : SimulationHelper::selectPlayer($lastTouchPlayer->team, PLAYER_POSITION_GOALY, null);
		$recordedCause = StandardMatchEventService::currentContext($match);
		$shotCauseId = ($recordedCause['event_type'] ?? '') === 'shot'
			&& (int)($recordedCause['roles']['shooter']['id'] ?? 0) === (int)$attacker->id
			&& in_array((int)$lastTouchPlayer->id,array((int)($recordedCause['roles']['defender']['id']??0),(int)($recordedCause['roles']['goalkeeper']['id']??0)),true)
			? (int)$recordedCause['event_id'] : 0;
		if($shotCauseId>0) {
			// The block/save already flipped possession. The restart belongs to the shooter's frame.
			$match->previousZone=$match->zone;$match->zone=(string)$recordedCause['zone'];
		}

		StandardMatchEventService::recordSpecialEvent(
			$match,
			StandardMatchEventType::CORNER,
			$attacker->team,
			array(
				'actor' => $actor,
				'receiver' => $receiver,
				'shooter' => $attacker,
				'passer' => $passer,
				'defender' => $defender,
				'opponent' => $defender,
				'goalkeeper' => $goalkeeper,
				'last_touch_player' => $lastTouchPlayer,
			),
			'deflected_for_corner',
			array(
				'scene_category' => $category,
				'restart_type' => 'corner',
				'exit_line' => 'goal_line',
				'last_touch_team' => 'defending',
				'last_touch_player_id' => (int) $lastTouchPlayer->id,
				'last_touch_player_name' => (string) $lastTouchPlayer->name,
				'v21_cause_event_id' => $shotCauseId,
				'is_key_event' => true,
			),
			false,
			false
		);
		$this->_notifyAmbient($match, 'scene_event', array(
			'category' => $category,
			'actor' => $actor,
			'receiver' => $receiver,
			'opponent' => $defender,
		));
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record(
				$match,
				'restart',
				'goal_line_exit_check',
				'triggered',
				$category,
				'corner',
				'Defensiver letzter Kontakt ueber die eigene Torauslinie erzeugt einen Eckball.',
				array(
					'attacking_team_id' => (int) $attacker->team->id,
					'defending_team_id' => (int) $lastTouchPlayer->team->id,
					'attacker_id' => (int) $attacker->id,
					'last_touch_player_id' => (int) $lastTouchPlayer->id,
					'last_touch_player' => (string) $lastTouchPlayer->name,
				)
			);
		}
		$this->awardCornerKickIfRolled($match, $attacker, 100, true);
		return true;
	}

	private function _maybeEmitTacticalObservation(SimulationMatch $match, SimulationTeam $team,
			SimulationTeam $opponent, array $flow) {
		if (!class_exists('TacticalObservationService', false)) {
			$file = dirname(__FILE__) . '/services/TacticalObservationService.class.php';
			if (is_file($file)) require_once $file;
		}
		if (!class_exists('TacticalObservationService', false)) return;
		$observation = TacticalObservationService::maybeObserve($match, $team, $opponent, $flow);
		if (!is_array($observation)) return;
		try {
			$this->_notifyAmbient($match, 'tactical_observation', array(
				'category' => (string) $observation['category'],
				'team' => $team,
				'actor' => $observation['actor'] ?? null,
				'evidence' => (array) ($observation['evidence'] ?? array()),
			));
		} finally {
			TacticalObservationService::restoreAfterObservation($match, $observation);
		}
	}

	private function _ambientTurnoverError(SimulationMatch $match, SimulationTeam $attackTeam, SimulationTeam $defTeam) {
		$defender = SimulationHelper::selectPlayer($defTeam,
			SimulationHelper::getMagicNumber(1, 100) <= 72 ? PLAYER_POSITION_DEFENCE : PLAYER_POSITION_MIDFIELD, null);
		$thief = SimulationHelper::selectPlayer($attackTeam,
			SimulationHelper::getMagicNumber(1, 100) <= 58 ? PLAYER_POSITION_STRIKER : PLAYER_POSITION_MIDFIELD, null);
		if ($defender === null || $thief === null) {
			return;
		}
		$this->_notifyAmbient($match, 'turnover_error', array(
			'defender' => $defender,
			'thief' => $thief,
		));
	}

	private function _ambientImpliedPass(SimulationMatch $match, SimulationTeam $attackTeam, SimulationTeam $defTeam) {
		$passer = SimulationHelper::selectPlayer($attackTeam,
			SimulationHelper::getMagicNumber(1, 100) <= 62 ? PLAYER_POSITION_MIDFIELD : PLAYER_POSITION_DEFENCE, null);
		if ($passer === null) {
			$passer = SimulationHelper::selectPlayer($attackTeam, PLAYER_POSITION_STRIKER, null);
		}
		if ($passer === null) {
			return;
		}
		$receiver = SimulationHelper::selectPlayer($attackTeam, $passer->position, $passer);
		if ($receiver === null || (isset($receiver->id, $passer->id) && $receiver->id === $passer->id)) {
			$altPos = ($passer->position === PLAYER_POSITION_STRIKER) ? PLAYER_POSITION_MIDFIELD : PLAYER_POSITION_STRIKER;
			$receiver = SimulationHelper::selectPlayer($attackTeam, $altPos, $passer);
		}
		if ($receiver === null) {
			return;
		}
		$successPct = 74;
		$successPct += (int) round(($passer->getTotalStrength($this->_websoccer, $match) - 52) * 0.22);
		$successPct += $attackTeam->longPasses ? -5 : 3;
		if ((string) $match->weatherType === 'rain' || (string) $match->weatherType === 'snow') {
			$successPct -= 9;
		}
		$successPct = max(38, min(94, $successPct));
		$success = SimulationHelper::getMagicNumber(1, 100) <= $successPct;
		$this->_notifyAmbient($match, 'implied_pass', array(
			'passer' => $passer,
			'receiver' => $receiver,
			'success' => $success,
		));
	}

	private function _ambientMicroDuel(SimulationMatch $match, SimulationTeam $attackTeam, SimulationTeam $defTeam) {
		$att = SimulationHelper::selectPlayer($attackTeam,
			SimulationHelper::getMagicNumber(1, 100) <= 55 ? PLAYER_POSITION_STRIKER : PLAYER_POSITION_MIDFIELD, null);
		$def = SimulationHelper::selectPlayer($defTeam,
			SimulationHelper::getMagicNumber(1, 100) <= 60 ? PLAYER_POSITION_DEFENCE : PLAYER_POSITION_MIDFIELD, null);
		// The duel must involve the actual ball carrier, not a newly sampled teammate.
		$holder=$match->getPlayerWithBall();
		if(!($holder instanceof SimulationPlayer) || (int)$holder->team->id!==(int)$attackTeam->id)return;
		$att=$holder;
		if($att->position===PLAYER_POSITION_GOALY) {
			$this->passBall($match);return;
		}
		if ($att === null || $def === null) {
			return;
		}
		$aStr = $att->getTotalStrength($this->_websoccer, $match);
		$dStr = $def->getTotalStrength($this->_websoccer, $match);
		$pAttWin = 48 + (int) round(($aStr - $dStr) * 0.38);
		if ($attackTeam->tacticAtt === 'wings') {
			$pAttWin += 5;
		}
		if ((int) $defTeam->pressDef + (int) $defTeam->pressMid >= 4) {
			$pAttWin -= 6;
		}
		if ($attackTeam->tacticAtt === 'wings' || (string) $match->weatherType === 'rain') {
			$pAttWin += (int) round(($this->_headerValue($att) - $this->_headerValue($def)) / 18);
		}
		$pAttWin = max(16, min(84, $pAttWin));
		if (SimulationHelper::getMagicNumber(1, 100) <= 22) {
			$category = SimulationHelper::getMagicNumber(1, 100) <= 54
				? 'Defensive_Passweg_geschlossen' : 'Defensive_Angriff_verzoegert';
			$target = $category === 'Defensive_Passweg_geschlossen'
				? SimulationHelper::selectPlayer($attackTeam, PLAYER_POSITION_STRIKER, $att)
				: null;
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::DEFENSIVE_ACTION,
				$defTeam,
				array('actor' => $def, 'defender' => $def, 'opponent' => $att,
					'receiver' => $target instanceof SimulationPlayer ? $target : null),
				'delayed',
				array('scene_category' => $category, 'possession_changed' => false),
				false,
				false
			);
			$this->_notifyAmbient($match, 'scene_event', array(
				'category' => $category, 'actor' => $def, 'receiver' => $att,
				'opponent' => $target,
			));
			return;
		}
		$foulPct = max(3, min(12, 6 + (int) round(((int) $defTeam->pressDef - 1) * 1.5)));
		$foulPct = (int) round($foulPct * $this->_matchPhysicalityMoodPct($match) / 100);
		$foul = SimulationHelper::getMagicNumber(1, 100) <= $foulPct;
		$attWins = SimulationHelper::getMagicNumber(1, 100) <= $pAttWin;
		if($foul && (int)getConfig('sim_physical_contact_v21',0)===1) {
			$match->setPlayerWithBall($att,'foul_retained_control');
			$this->_resolvePhysicalAmbientFoul($match,$att,$def,null);return;
		}
		$category = $foul ? 'Dribbling_1gegen1_Foul'
			: ($attWins ? 'Dribbling_1gegen1_gewonnen' : 'Dribbling_1gegen1_verloren');
		if ($foul) {
			$attWins = true;
		}
		$winner = $attWins ? $att : $def;
		$loser = $attWins ? $def : $att;
		$match->setPlayerWithBall($winner, 'micro_duel_result');
		if(!$attWins && class_exists('MatchSimulationDynamicsService'))MatchSimulationDynamicsService::onTurnover($match);
		if($foul)MatchIncidentService::begin($match,$att,$def,'foul','');
		StandardMatchEventService::recordSpecialEvent(
			$match,
			$foul ? StandardMatchEventType::FOUL : StandardMatchEventType::ONE_VS_ONE,
			$foul ? $defTeam : $winner->team,
			array('actor' => $foul ? $def : $att, 'offender' => $foul ? $def : null, 'winner' => $winner, 'loser' => $loser,
				'opponent' => $def, 'fouled' => $att, 'defender' => $def),
			$foul ? 'foul' : ($attWins ? 'won' : 'lost'),
			array('scene_category' => $category, 'one_vs_one' => true,
				'possession_changed' => !$attWins, 'discipline_outcome' => $foul ? 'foul' : ''),
			false,
			false
		);
		$this->_notifyAmbient($match, 'scene_event', array(
			'category' => $category, 'actor' => $att, 'opponent' => $def,
		));
		if ($foul) {
			$def->setFoulsCommitted($def->getFoulsCommitted() + 1);
			$att->setFoulsSuffered($att->getFoulsSuffered() + 1);
			$this->_maybeTreatmentPause($match, $att, 'foul', $def);
			$this->_resolveShortFoulRestart($match,$att,null);
		}
		$ctx = array('winner' => $winner, 'loser' => $loser);
		if (!$attWins && SimulationHelper::getMagicNumber(1, 100) <= 42) {
			$ctx['interception'] = TRUE;
		}
		$this->_notifyAmbient($match, 'micro_duel', $ctx);
	}

	private function _ambientSilentSetPiece(SimulationMatch $match, SimulationTeam $attackTeam, SimulationTeam $defTeam) {
		$cornerWeight = $this->_simCfgInt('sim_corner_silent_weight_base', '27', 0, 100);
		if ($attackTeam->tacticAtt === 'wings') {
			$cornerWeight += $this->_simCfgInt('sim_corner_silent_wings_bonus', '5', 0, 30);
		}
		if ($defTeam->longPasses) {
			$cornerWeight += $this->_simCfgInt('sim_corner_silent_longpass_def_mod', '-5', -30, 30);
		}
		$cornerWeight += (int) round(($this->_teamBestHeaderValue($attackTeam) - $this->_teamBestHeaderValue($defTeam)) / 14);
		if ((string) $match->weatherType === 'rain') {
			$cornerWeight += (int) round(($this->_teamBestHeaderValue($attackTeam) - 50) / 18);
		}
		if ((int) $match->weatherWindKmh >= 30) {
			$cornerWeight -= 5;
		}
		$flowMods = array('quiet' => -16, 'controlled' => -7, 'open' => 5, 'hectic' => 3, 'pressure' => 12);
		$cornerWeight += (int) ($flowMods[(string) $match->tickerFlowPhase] ?? 0);
		if (substr(strtoupper((string) $match->zone), 0, 1) === 'D') {
			$cornerWeight = 0;
		}
		$cornerWeight = (int) round($cornerWeight * 0.72);
		$rollCap = $this->_simCfgInt('sim_corner_silent_roll_cap', '70', 1, 100);
		if (SimulationHelper::getMagicNumber(1, 100) <= min($rollCap, max(1, $cornerWeight))) {
			$crossingPlayer = $this->_selectTacticalPlayer($attackTeam, PLAYER_POSITION_MIDFIELD, null, $match, 'pass');
			// Keep the legacy selection draw, but do not teleport possession to it.
			$crossingPlayer=$match->getPlayerWithBall();
			$clearingPlayer = SimulationHelper::selectPlayer($defTeam, PLAYER_POSITION_DEFENCE, null);
			if ($crossingPlayer instanceof SimulationPlayer) {
				if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
					StandardMatchEventService::recordSpecialEvent(
						$match,
						StandardMatchEventType::CROSS,
						$attackTeam,
						array('actor' => $crossingPlayer, 'passer' => $crossingPlayer, 'defender' => $clearingPlayer, 'opponent' => $clearingPlayer),
						'deflected_for_corner',
						array('assist_type' => 'cross', 'defender_action' => 'deflection', 'progresses_attack' => true, 'creates_chance' => false),
						false,
						false
					);
				}
				$this->awardCornerKickIfRolled($match, $crossingPlayer, 100, true);
			}
		} else {
			$duelFoulPct = 72;
			if ((string) $match->tickerFlowPhase === 'quiet') $duelFoulPct -= 20;
			elseif ((string) $match->tickerFlowPhase === 'controlled') $duelFoulPct -= 8;
			elseif ((string) $match->tickerFlowPhase === 'hectic') $duelFoulPct += 12;
			elseif ((string) $match->tickerFlowPhase === 'pressure') $duelFoulPct += 8;
			$duelFoulPct = (int) round($duelFoulPct * $this->_matchPhysicalityMoodPct($match) / 100);
			if (SimulationHelper::getMagicNumber(1, 100) > max(25, min(90, $duelFoulPct))) {
				return;
			}
			$fouled = SimulationHelper::selectPlayer(
				$attackTeam,
				SimulationHelper::getMagicNumber(1, 100) <= 65 ? PLAYER_POSITION_MIDFIELD : PLAYER_POSITION_STRIKER,
				null
			);
			$fouler = SimulationHelper::selectPlayer(
				$defTeam,
				SimulationHelper::getMagicNumber(1, 100) <= 58 ? PLAYER_POSITION_MIDFIELD : PLAYER_POSITION_DEFENCE,
				null
			);
			$restartReceiver=$fouled;
			$fouled=$match->getPlayerWithBall();
			if ($fouled instanceof SimulationPlayer && $fouler instanceof SimulationPlayer) {
				if((int)getConfig('sim_physical_contact_v21',0)===1) {
					$this->_resolvePhysicalAmbientFoul($match,$fouled,$fouler,$restartReceiver);return;
				}
				$match->setPlayerWithBall($fouled, 'ambient_foul_current_carrier');
				$cardsSetting = max(0, min(100, (int) getConfig('sim_cardsprobability', 100)));
				$friendlyFactor = (string) $match->type === 'Freundschaft' ? 0.78 : 1.0;
				$disciplineMoodPct = $this->_matchDisciplineMoodPct($match);
				$yellowPct = max(1, (int) round(8 * ($cardsSetting / 65.0) * $friendlyFactor * $disciplineMoodPct / 100));
				if ((int) $fouler->yellowCards > 0) {
					$yellowPct = max(0, (int) round($yellowPct / 8));
				}
				$redPct = max(0, (int) round(0.8 * ($cardsSetting / 65.0) * $friendlyFactor * min(130, $disciplineMoodPct) / 100));
				$redScale = $this->_simCfgInt('sim_red_card_scale_pct', '20', 0, 100);
				if ($redPct > 0 && SimulationHelper::getMagicNumber(1, 100) > $redScale) {
					$redPct = 0;
				}
				$maxCards = max(0, (int) getConfig('sim_max_cards_per_match', 0));
				if ($maxCards > 0 && (int) $match->cardsEmittedThisMatch >= $maxCards) {
					$yellowPct = 0;
					$redPct = 0;
				}
				$disciplineWeights = array(
					'yellow' => $yellowPct,
					'red' => $redPct,
					'foul' => max(1, 100 - $yellowPct - $redPct),
				);
				$discipline = SimulationHelper::selectItemFromProbabilities($disciplineWeights);
				MatchIncidentService::begin($match,$fouled,$fouler,$discipline,'');
				if ($discipline === 'yellow' || $discipline === 'red') {
					$match->cardsEmittedThisMatch++;
					$match->tickerCardFlavor = '';
					if ($discipline === 'red' && class_exists('LivetickerVarReviewHelper')
							&& LivetickerVarReviewHelper::reviewRedCardDecision($match)) {
						$match->tickerCardFlavor = 'var';
					}
					foreach ($this->_observers as $observer) {
						if ($discipline === 'yellow') {
							$observer->onYellowCard($match, $fouler);
						} else {
							$maxBlocked = max(0, (int) getConfig('sim_maxmatches_blocked', 0));
							$observer->onRedCard($match, $fouler, $maxBlocked > 0 ? SimulationHelper::getMagicNumber(1, $maxBlocked) : 0);
						}
					}
					$match->tickerCardFlavor = '';
				} else {
					$fouler->setFoulsCommitted($fouler->getFoulsCommitted() + 1);
					$fouled->setFoulsSuffered($fouled->getFoulsSuffered() + 1);
				}
				if (class_exists('StandardMatchEventService')) {
					StandardMatchEventService::recordSpecialEvent(
						$match,
						class_exists('StandardMatchEventType') ? StandardMatchEventType::FOUL : 'foul',
						$defTeam,
						array('actor' => $fouler, 'fouled' => $fouled, 'opponent' => $fouled),
						'free_kick',
						array('foul' => true, 'ambient' => true, 'card' => (string) $discipline),
						false,
						true
					);
				}
				if ($discipline === 'foul') {
					foreach ($this->_observers as $observer) {
						if (method_exists($observer, 'onFoul')) {
							$observer->onFoul($match, $fouler, $fouled);
						}
					}
				}
				if (class_exists('MatchSimulationTraceService', false)) {
					MatchSimulationTraceService::record(
						$match,
						'discipline',
						'ambient_foul_card_roll',
						'triggered',
						'ambient_foul',
						(string) $discipline,
						'Der stille Freistoss wurde als echtes Foul mit Disziplinarpruefung gespeichert.',
						array(
							'weights' => $disciplineWeights,
							'physicality_mood_pct' => (int) $match->tickerPhysicalityMoodPct,
							'discipline_mood_pct' => $disciplineMoodPct,
							'offender_id' => (int) $fouler->id,
							'offender' => (string) $fouler->name,
							'fouled_id' => (int) $fouled->id,
							'fouled' => (string) $fouled->name,
						)
					);
				}
			}
			$this->_notifyAmbient($match, 'silent_freekick_stat', array(
				'forTeam' => $attackTeam,
				'fouled' => $fouled,
				'fouler' => $fouler,
			));
			// The old path stopped at a foul statistic. Resolve the actual restart
			// before another pulse can generate a new duel/foul in this minute.
			$this->_resolveShortFoulRestart($match,$fouled,$restartReceiver);
		}
	}

	private function _ambientPressingPickup(SimulationMatch $match, SimulationTeam $defTeam) {
		$loser = $match->getPlayerWithBall();
		$p = SimulationHelper::selectPlayer($defTeam,
			SimulationHelper::getMagicNumber(1, 100) <= 65 ? PLAYER_POSITION_MIDFIELD : PLAYER_POSITION_DEFENCE, null);
		if ($p === null || !($loser instanceof SimulationPlayer) || $loser->team->id == $p->team->id) {
			return false;
		}
		$outcome = $this->_selectWeightedKey(array(
			'interception' => 52,
			'forced_backpass' => 17,
			'forced_long_ball' => 14,
			'played_through' => 17,
		));
		if ($outcome !== 'interception') {
			$map = array(
				'forced_backpass' => 'Pressing_Rueckpass_erzwungen',
				'forced_long_ball' => 'Pressing_Langball_erzwungen',
				'played_through' => 'Pressing_ueberspielt',
			);
			$category = $map[$outcome];
			$relief = SimulationHelper::selectPlayer(
				$loser->team,
				$outcome === 'forced_long_ball' ? PLAYER_POSITION_STRIKER : PLAYER_POSITION_DEFENCE,
				$loser
			);
			$eventActor = $outcome === 'played_through' ? $loser : $p;
			$eventOpponent = $outcome === 'played_through' ? $p : $loser;
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::PRESSING,
				$outcome === 'played_through' ? $loser->team : $defTeam,
				array('actor' => $eventActor, 'presser' => $p, 'opponent' => $eventOpponent,
					'receiver' => $relief),
				$outcome,
				array('scene_category' => $category, 'possession_changed' => false),
				false,
				false
			);
			$this->_notifyAmbient($match, 'scene_event', array(
				'category' => $category, 'actor' => $eventActor,
				'receiver' => $eventOpponent, 'opponent' => $relief,
			));
			// Resolve the already selected forced release physically. Previously the
			// reporter named a pass while possession stayed with its supposed passer.
			// No extra RNG: this is the resolution of the sampled pressing outcome,
			// not a newly invented successful pass or a second success roll.
			if ($outcome !== 'played_through' && $relief instanceof SimulationPlayer) {
				$startZone = $match->zone;
				$row = substr($startZone, 0, 1);
				$endRow = $outcome === 'forced_backpass'
					? ($row === 'A' ? 'M' : 'D') : ($row === 'D' ? 'M' : 'A');
				$match->previousZone = $startZone;
				$match->zone = $relief->position===PLAYER_POSITION_GOALY?'DM':$endRow . substr($startZone, 1, 1);
				$match->setPlayerWithBall($relief, 'pressing_forced_release');
				StandardMatchEventService::recordSpecialEvent($match,
					$outcome === 'forced_long_ball' ? 'long_pass_completed' : 'pass_completed',
					$loser->team, array('actor'=>$loser, 'passer'=>$loser, 'receiver'=>$relief), 'completed',
					array('forced_by_pressing'=>true, 'presser_id'=>(int)$p->id,
						'keeper_pass_path'=>DiscretePassResolver::completedKeeperFacts($match,$loser,$relief,$startZone),
						'start_zone'=>$startZone, 'end_zone'=>$match->zone, 'resolution'=>'sampled_forced_release'), false, false);
				foreach ($this->_observers as $observer) $observer->onBallPassSuccess($match, $loser);
			}
			return false;
		}
		$controlZoneBefore=$match->zone;
		$keeperUnderPressure=$loser->position===PLAYER_POSITION_GOALY;
		$match->setPlayerWithBall($p, 'pressing_interception');
		MatchSimulationDynamicsService::onTurnover($match);
		$startsCounter = SimulationHelper::getMagicNumber(1, 100)
			<= (!empty($p->team->counterattacks) ? 65 : 25);
		$match->tickerPressingChainTeamId = $startsCounter ? (int) $p->team->id : 0;
		$match->tickerPressingChainMinute = $startsCounter ? (int) $match->minute : 0;
		$match->tickerPressingChainEventSequence = $startsCounter ? (int) $match->physicalEventSequence : 0;
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				$keeperUnderPressure?StandardMatchEventType::PRESSING:StandardMatchEventType::DUEL_BALL_WON,
				$p->team,
				array('actor' => $p, 'presser'=>$p, 'winner' => $p, 'loser' => $loser, 'opponent' => $loser),
					$keeperUnderPressure?'keeper_dispossessed':'won',
					array(
						'keeper_under_pressure'=>$keeperUnderPressure,
						'source_control_zone'=>$controlZoneBefore,
						'source_control_team_id'=>(int)$loser->team->id,
						'scene_category' => 'pressing_interception',
						'starts_attack' => true,
						'possession_changed' => true,
						'progresses_attack' => (bool) $startsCounter,
						'pressing' => true,
						'counterattack' => $startsCounter,
						'is_key_event' => true,
				),
				true,
				false
			);
		}
		$this->_notifyAmbient($match, 'pressing_interception', array(
			'player' => $p,
			'loser' => $loser,
			'counterattack' => $startsCounter,
		));
		return true;
	}

	private function _ambientThrowIn(SimulationMatch $match, SimulationTeam $attackTeam, SimulationTeam $defTeam) {
		$thrower = SimulationHelper::selectPlayer(
			$attackTeam,
			SimulationHelper::getMagicNumber(1, 100) <= 62 ? PLAYER_POSITION_DEFENCE : PLAYER_POSITION_MIDFIELD,
			null
		);
		if (!($thrower instanceof SimulationPlayer)) {
			$thrower = SimulationHelper::selectPlayer($attackTeam, PLAYER_POSITION_MIDFIELD, null);
		}
		if (!($thrower instanceof SimulationPlayer)) {
			$thrower = SimulationHelper::selectPlayer($attackTeam, PLAYER_POSITION_DEFENCE, null);
		}
		if (!($thrower instanceof SimulationPlayer)) {
			$thrower = SimulationHelper::selectPlayer($attackTeam, PLAYER_POSITION_STRIKER, null);
		}
		if (!($thrower instanceof SimulationPlayer)) {
			return;
		}
		$receiverPosition = SimulationHelper::getMagicNumber(1, 100) <= 68
			? PLAYER_POSITION_MIDFIELD : PLAYER_POSITION_STRIKER;
		$receiver = $this->_selectTacticalPlayer($attackTeam, $receiverPosition, $thrower, $match, 'pass');
		if (!($receiver instanceof SimulationPlayer) || (int) $receiver->id === (int) $thrower->id) {
			$fallbackPosition = $receiverPosition === PLAYER_POSITION_STRIKER
				? PLAYER_POSITION_MIDFIELD : PLAYER_POSITION_STRIKER;
			$receiver = SimulationHelper::selectPlayer($attackTeam, $fallbackPosition, $thrower);
		}
		if (!($receiver instanceof SimulationPlayer) || (int) $receiver->id === (int) $thrower->id) {
			$receiver = SimulationHelper::selectPlayer($attackTeam, PLAYER_POSITION_DEFENCE, $thrower);
		}
		if (!($receiver instanceof SimulationPlayer) || (int) $receiver->id === (int) $thrower->id) {
			return;
		}
		$opponent = $this->_selectLogicalOpponent($defTeam, $receiver->position, $receiver, $match);
		if (!($opponent instanceof SimulationPlayer)) {
			$opponent = SimulationHelper::selectPlayer($defTeam, PLAYER_POSITION_MIDFIELD, null);
		}
		if (!($opponent instanceof SimulationPlayer)) {
			$opponent = SimulationHelper::selectPlayer($defTeam, PLAYER_POSITION_DEFENCE, null);
		}
		if (!($opponent instanceof SimulationPlayer)) {
			$opponent = SimulationHelper::selectPlayer($defTeam, PLAYER_POSITION_STRIKER, null);
		}
		if (!($opponent instanceof SimulationPlayer)) {
			return;
		}
		$supportPosition = $receiver->position == PLAYER_POSITION_STRIKER
			? PLAYER_POSITION_MIDFIELD : PLAYER_POSITION_STRIKER;
		$support = SimulationHelper::selectPlayer($attackTeam, $supportPosition, $receiver);
		$outcome = $this->_selectWeightedKey(array(
			'retained' => 35,
			'quick' => 18,
			'long' => 12,
			'duel_won' => 17,
			'duel_lost' => 10,
			'lost' => 8,
		));
		$lost = in_array($outcome, array('duel_lost', 'lost'), true);
		$match->setPlayerWithBall($lost ? $opponent : $receiver, 'throw_in_result');
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			// Der Einwurf ist eine Hereingabe wie jeder andere Pass. Ohne die
			// Auflösung am Passereignis blieb die Einwurf-Familie ungebunden.
			$throwEvent = StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::THROW_IN,
				$attackTeam,
				array(
					'actor' => $thrower,
					'thrower' => $thrower,
					'passer' => $thrower,
					'receiver' => $receiver,
					'opponent' => $opponent,
					'support' => $support,
				),
				$outcome,
				array(
					'restart' => true,
					'progresses_attack' => !$lost,
					'causes_turnover' => $lost,
					'creates_chance' => $outcome === 'long',
					'is_key_event' => in_array($outcome, array('long', 'duel_won', 'duel_lost', 'lost'), true),
				),
				true,
				$lost
			);
			$restartId = (int) ($throwEvent['event_id'] ?? 0);
			if ($restartId > 0) {
				$quickThrow = ($outcome === 'quick');
				$longThrow = ($outcome === 'long');
				$contested = in_array($outcome, array('duel_won', 'duel_lost'), true);
				$resolution = array(
					'retained' => !$lost,
					'contested' => $contested,
					'quick' => $quickThrow,
					'distance_cells' => $longThrow ? 4 : ($quickThrow ? 1 : 2),
					'restart_event_id' => $restartId,
					'opponent_id' => (int) $opponent->id,
				);
				$throwRoles = array(
					'actor' => $thrower,
					'passer' => $thrower,
					'thrower' => $thrower,
					'receiver' => $receiver,
					'opponent' => $opponent,
					'support' => $support,
				);
				if ($lost) {
					$throwRoles['interceptor'] = $opponent;
				}
				StandardMatchEventService::recordSpecialEvent(
					$match,
					$lost ? StandardMatchEventType::PASS_INTERCEPTED : StandardMatchEventType::PASS_COMPLETED,
					$attackTeam,
					$throwRoles,
					$lost ? 'intercepted' : 'completed',
					array(
						'assist_type' => 'throw_in',
						'v21_cause_event_id' => $restartId,
						'throw_in_resolution' => $resolution,
						'progresses_attack' => !$lost,
						'causes_turnover' => $lost,
						'is_key_event' => $contested || $longThrow,
					),
					false,
					false
				);
			}
		}
		if (class_exists('MatchSimulationDynamicsService')) {
			if ($lost) {
				MatchSimulationDynamicsService::onTurnover($match);
			} else {
				MatchSimulationDynamicsService::onSuccessfulPass($match, $thrower, $receiver->position, $receiver);
			}
		}
		$this->_notifyAmbient($match, 'throw_in', array(
			'thrower' => $thrower,
			'receiver' => $receiver,
			'opponent' => $opponent,
			'support' => $support,
			'outcome' => $outcome,
		));
	}

	private function awardCornerKickIfRolled(SimulationMatch $match, SimulationPlayer $player, $cornerPct, $force = false) {
		$minP = $this->_simCfgInt('sim_corner_after_miss_min_p', '4', 1, 50);
		$maxP = $this->_simCfgInt('sim_corner_after_miss_max_p', '40', 5, 95);
		$pTrue = max($minP, min($maxP, (int) $cornerPct));
		$opponentTeam = SimulationHelper::getOpponentTeam($player, $match);
		if ($opponentTeam !== null) {
			$pTrue += (int) round(($this->_teamBestHeaderValue($player->team) - $this->_teamBestHeaderValue($opponentTeam)) / 16);
		}
		if ((string) $match->weatherType === 'rain') {
			$pTrue += (int) round(($this->_teamBestHeaderValue($player->team) - 50) / 20);
		}
		if ((int) $match->weatherWindKmh >= 30) {
			$pTrue -= 5;
		}
		$pTrue = max($minP, min($maxP, (int) round($pTrue * 0.78)));
		$pCorner = array(TRUE => $pTrue, FALSE => 100 - $pTrue);
		if (class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled()) {
			$cadj = (int) round(PlayerConfidenceService::probabilityModifierPercent($player->confidenceEffective) / 2);
			$pCorner[TRUE] = max($minP, min($maxP, $pCorner[TRUE] + $cadj));
			$pCorner[FALSE] = 100 - $pCorner[TRUE];
		}
		if (!$force && !SimulationHelper::selectItemFromProbabilities($pCorner)) {
			return;
		}
		$cornerCause=StandardMatchEventService::currentContext($match);
		$previousRestartCause=(int)$match->v21RestartCauseEventId;
		if(($cornerCause['outcome']??'')==='deflected_for_corner')$match->v21RestartCauseEventId=(int)$cornerCause['event_id'];
		else {
			$award=StandardMatchEventService::recordSpecialEvent($match,'corner',$player->team,array('actor'=>$player),'awarded',
				array('ticker_v2_observation'=>true,'v21_restart_decision'=>true,'decision_source_event_id'=>(int)($cornerCause['event_id']??0)));
			$match->v21RestartCauseEventId=(int)$award['event_id'];
		}

		$leftSide = (SimulationHelper::getMagicNumber(0, 1) === 0);
		// A corner restarts at the opponent's goal line, not at the previous
		// blocked shot's midfield location. Clear the previous shot/rebound too.
		$match->previousZone = $match->zone;
		$match->zone = $leftSide ? 'AL' : 'AR';
		$this->_clearReboundContext($match);
		$match->tickerShotDistanceM = 0; // Not resolved for this set-piece model.
		$cornerPreferred = $leftSide ? $player->team->cornerLeftPlayer : $player->team->cornerRightPlayer;
		$cornerSelectionSource = $leftSide ? 'configured_left' : 'configured_right';
		if ($this->_isActiveTeamPlayer($player->team, $cornerPreferred)) {
			$passingPlayer = $cornerPreferred;
		} else if ($this->_isActiveTeamPlayer($player->team, $player->team->freeKickPlayer)) {
			$passingPlayer = $player->team->freeKickPlayer;
			$cornerSelectionSource = 'configured_free_kick_fallback';
		} else {
			$passingPlayer = SimulationHelper::selectPlayer($player->team, PLAYER_POSITION_MIDFIELD);
			$cornerSelectionSource = 'formation_fallback';
		}

		$match->tickerGoalyRushSetPiece = FALSE;
		$match->tickerGoalyRushName = '';
		$targetPlayer = $this->_selectCornerTarget($player->team, $passingPlayer);
		$opponent = SimulationHelper::getOpponentTeam($player, $match);
		$goalyForwardChance = 0;
		if ($opponent !== null && $match->minute >= 88 && $player->team->getGoals() < $opponent->getGoals()) {
			$goalDiff = max(1, (int) $opponent->getGoals() - (int) $player->team->getGoals());
			// Do not throw the keeper forward at three or more goals down: it
			// cannot change the result and makes a fourth/fifth counter too easy.
			if ($goalDiff <= 2) {
				$goalyForwardChance = 18 + ($goalDiff === 2 ? 3 : 0);
				$goalyForwardChance += max(0, ((int) $match->minute - 90) * 3);
				$goalyForwardChance = max(0, min(32, $goalyForwardChance));
				$gkRushScale = $this->_simCfgInt('sim_goalkeeper_rush_frequency_pct', '45', 0, 100);
				$goalyForwardChance = (int) round($goalyForwardChance * $gkRushScale / 100);
			}
		}
		if ($goalyForwardChance > 0 && SimulationHelper::getMagicNumber(1, 100) <= $goalyForwardChance) {
			$attGoaly = SimulationHelper::selectPlayer($player->team, PLAYER_POSITION_GOALY, null);
			if ($attGoaly !== null) {
				$targetPlayer = $attGoaly;
				$match->tickerGoalyRushSetPiece = TRUE;
				$match->tickerGoalyRushName = (string) $attGoaly->name;
			}
		}
		$match->setPlayerWithBall($passingPlayer, 'corner_restart_taker');
		$goaly = ($opponent !== null) ? SimulationHelper::selectPlayer($opponent, PLAYER_POSITION_GOALY, null) : null;
		$cornerDefender = ($opponent !== null)
			? SimulationHelper::selectPlayer($opponent, PLAYER_POSITION_DEFENCE, null) : null;
		$match->tickerCornerGoalkeeper = $goaly;
		$match->tickerCornerTaker = $passingPlayer;
		$match->tickerCornerDefender = $cornerDefender;
		$cornerGoalPct = $goaly !== null
			? $this->_cornerGoalPct($match, $passingPlayer, $targetPlayer, $goaly) : 0;
		$cornerIsGoal = $goaly !== null
			&& SimulationHelper::getMagicNumber(1, 100) <= $cornerGoalPct;
		if ($cornerIsGoal) {
			$match->tickerCornerOutcome = 'goal_delivery';
		} else {
			$cornerOutcomeWeights = array(
				'cleared' => 30,
				'caught' => 18,
				'punched' => 14,
				'intercepted' => 16,
				'wide' => 22,
			);
			if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
				$claim = $goaly instanceof SimulationPlayer
					? PlayerPlayingStyleService::behaviorAdjustPercent($goaly, 'claim_cross') : 0;
				$block = $cornerDefender instanceof SimulationPlayer
					? PlayerPlayingStyleService::behaviorAdjustPercent($cornerDefender, 'block_attempt') : 0;
				$cornerOutcomeWeights['caught'] += $claim;
				$cornerOutcomeWeights['punched'] += (int) round($claim * 0.65);
				$cornerOutcomeWeights['cleared'] += $block;
				$cornerOutcomeWeights['intercepted'] += (int) round($block * 0.5);
			}
			$match->tickerCornerOutcome = $this->_selectWeightedKey($cornerOutcomeWeights);
		}
		if (!$cornerIsGoal && in_array($match->tickerCornerOutcome, array('cleared', 'punched'), true)) {
			$this->_prepareSecondBall($match, $passingPlayer->team, $opponent, 'corner', $match->tickerCornerOutcome);
		}
		foreach ($this->_observers as $observer) {
			$observer->onCorner($match, $passingPlayer, $targetPlayer);
		}
		if (class_exists('MatchSimulationTraceService', false) && $goaly !== null) {
			MatchSimulationTraceService::record(
				$match,
				'standards',
				'corner_roles',
				'triggered',
				'corner',
				'roles_selected',
				'Eckballschuetze, Zielspieler und gegnerischer Torwart wurden festgelegt.',
				array(
					'taker_selection' => $cornerSelectionSource,
					'side' => $leftSide ? 'left' : 'right',
					'taker_id' => (int) $passingPlayer->id,
					'taker' => (string) $passingPlayer->name,
					'taker_position' => (string) $passingPlayer->mainPosition,
					'target_id' => (int) $targetPlayer->id,
					'target' => (string) $targetPlayer->name,
					'target_position' => (string) $targetPlayer->mainPosition,
					'goalkeeper_id' => (int) $goaly->id,
					'goalkeeper' => (string) $goaly->name,
					'goalkeeper_position' => (string) $goaly->mainPosition,
				)
			);
		}
		if ($goaly !== null) {
			if ($cornerIsGoal) {
				$match->tickerCornerGoal = TRUE;
				$isDirectCornerGoal = ($passingPlayer instanceof SimulationPlayer && (int) $passingPlayer->id === (int) $targetPlayer->id);
				$match->tickerCornerAssistGoal = !$isDirectCornerGoal;
				$match->tickerShotInsideBox = TRUE;
				$match->tickerBigChance = TRUE;
				$match->tickerFinishType = 'header';
				$match->tickerAssistType = 'corner';
				if ($targetPlayer->position == PLAYER_POSITION_GOALY || (string) $targetPlayer->mainPosition === 'T') {
					$match->tickerGoalyRushPendingGoal = TRUE;
				}
				if (class_exists('StandardMatchEventService')) {
					StandardMatchEventService::recordShot(
						$match,
						$targetPlayer,
						$isDirectCornerGoal ? null : $passingPlayer,
						$goaly,
						'goal',
						max(64, min(88, 62 + (int) round($cornerGoalPct / 3)))
					);
				}
				foreach ($this->_observers as $observer) {
					$observer->onGoal($match, $targetPlayer, $goaly);
				}
				$match->tickerCornerGoal = FALSE;
				$match->tickerCornerAssistGoal = FALSE;
				$match->tickerShotInsideBox = FALSE;
				$match->tickerBigChance = FALSE;
				$match->tickerFinishType = '';
				$this->_kickoff($match, $targetPlayer);
				$match->tickerGoalyRushSetPiece = FALSE;
				$match->tickerGoalyRushName = '';
				$match->tickerCornerOutcome = '';
				$match->tickerCornerTaker = null;
				$match->tickerCornerDefender = null;
				$match->tickerCornerGoalkeeper = null;
				return;
			}
		}
		if ($this->_playPreparedSecondBall($match, $passingPlayer->team, $opponent)) {
			$match->tickerGoalyRushSetPiece = FALSE;
			$match->tickerGoalyRushName = '';
			$match->tickerGoalyRushPendingGoal = FALSE;
			$match->tickerCornerOutcome = '';
			$match->tickerCornerTaker = null;
			$match->tickerCornerDefender = null;
			$match->tickerCornerGoalkeeper = null;
			return;
		}
		if ($match->tickerCornerOutcome === 'caught' || $match->tickerCornerOutcome === 'punched') {
			$match->setPlayerWithBall($goaly, 'corner_goalkeeper_recovery');
		} elseif ($cornerDefender instanceof SimulationPlayer) {
			$match->setPlayerWithBall($cornerDefender, 'corner_defender_recovery');
		} else {
			$match->setPlayerWithBall($targetPlayer, 'corner_target_recovery');
		}
		$afterCorner=$match->getPlayerWithBall();
		if($afterCorner instanceof SimulationPlayer && (int)$afterCorner->team->id!==(int)$passingPlayer->team->id)
			MatchSimulationDynamicsService::onTurnover($match);
		if($afterCorner instanceof SimulationPlayer && $afterCorner->position===PLAYER_POSITION_GOALY)$match->zone='DM';
		if (!empty($match->tickerGoalyRushSetPiece) && !empty($match->tickerGoalyRushName)
				&& $opponent !== null && $goaly !== null) {
			$goalDiff = max(1, (int) $opponent->getGoals() - (int) $player->team->getGoals());
			$emptyGoalPunish = 16 + max(0, ((int) $match->minute - 90) * 2)
				+ ($goalDiff === 2 ? 3 : 0);
			$emptyGoalPunish = max(8, min(32, $emptyGoalPunish));
			if (SimulationHelper::getMagicNumber(1, 100) <= $emptyGoalPunish) {
				$counterScorer = SimulationHelper::selectPlayer(
					$opponent,
					SimulationHelper::getMagicNumber(1, 100) <= 70 ? PLAYER_POSITION_STRIKER : PLAYER_POSITION_MIDFIELD,
					null
				);
				$attGoaly = SimulationHelper::selectPlayer($player->team, PLAYER_POSITION_GOALY, null);
				if ($counterScorer !== null && $attGoaly !== null) {
					if (class_exists('StandardMatchEventService')) {
						StandardMatchEventService::recordBoundary($match, 'corner_cleared_for_counter');
					}
					$match->tickerGoalyRushConcededGoal = TRUE;
					$match->tickerGoalyRushConcededDistanceM = SimulationHelper::getMagicNumber(38, 68);
					$match->tickerShotCounter = TRUE;
					$match->tickerShotInsideBox = FALSE;
					$match->tickerGoalFlavor = 'counter';
					if (class_exists('StandardMatchEventService')) {
						StandardMatchEventService::recordShot($match, $counterScorer, null, $attGoaly, 'goal', 82);
					}
					foreach ($this->_observers as $observer) {
						$observer->onGoal($match, $counterScorer, $attGoaly);
					}
					$this->_kickoff($match, $counterScorer);
					$match->tickerGoalyRushConcededGoal = FALSE;
					$match->tickerGoalyRushConcededDistanceM = 0;
					$match->tickerShotCounter = FALSE;
					$match->tickerGoalFlavor = '';
				}
			}
		}
		$match->tickerGoalyRushSetPiece = FALSE;
		$match->tickerGoalyRushName = '';
		$match->tickerGoalyRushPendingGoal = FALSE;
		$match->tickerCornerOutcome = '';
		$match->tickerCornerTaker = null;
		$match->tickerCornerDefender = null;
		$match->tickerCornerGoalkeeper = null;
		$match->v21RestartCauseEventId=$previousRestartCause;
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::recordBoundary($match, 'corner_finished');
		}
	}

	private function _headerValue(SimulationPlayer $player) {
		if (class_exists('KopfballStaerkeService')) {
			return (int) KopfballStaerkeService::valueForSimulationPlayer($player);
		}
		return max(1, min(100, $player->strength));
	}

	private function _teamBestHeaderValue(SimulationTeam $team) {
		$best = 50;
		foreach (array(PLAYER_POSITION_STRIKER, PLAYER_POSITION_DEFENCE, PLAYER_POSITION_MIDFIELD) as $pos) {
			if (!isset($team->positionsAndPlayers[$pos]) || !is_array($team->positionsAndPlayers[$pos])) {
				continue;
			}
			foreach ($team->positionsAndPlayers[$pos] as $candidate) {
				if (!($candidate instanceof SimulationPlayer)) {
					continue;
				}
				$best = max($best, $this->_headerValue($candidate));
			}
		}
		return (int) $best;
	}

	private function _selectCornerTarget(SimulationTeam $team, ?SimulationPlayer $exclude = null) {
		$candidates = array();
		foreach (array(PLAYER_POSITION_STRIKER, PLAYER_POSITION_DEFENCE, PLAYER_POSITION_MIDFIELD) as $pos) {
			if (!isset($team->positionsAndPlayers[$pos]) || !is_array($team->positionsAndPlayers[$pos])) {
				continue;
			}
			foreach ($team->positionsAndPlayers[$pos] as $candidate) {
				if (!($candidate instanceof SimulationPlayer)) {
					continue;
				}
				if ($exclude !== null && (int) $candidate->id === (int) $exclude->id) {
					continue;
				}
				$value = $this->_headerValue($candidate);
				if ($pos === PLAYER_POSITION_STRIKER) {
					$value += 8;
				} elseif ($pos === PLAYER_POSITION_DEFENCE) {
					$value += 4;
				}
				$candidates[] = array('player' => $candidate, 'value' => $value);
			}
		}
		if (!count($candidates)) {
			return SimulationHelper::selectPlayer($team, PLAYER_POSITION_MIDFIELD, $exclude);
		}
		usort($candidates, function($a, $b) {
			if ($a['value'] == $b['value']) {
				return 0;
			}
			return ($a['value'] > $b['value']) ? -1 : 1;
		});
		$limit = min(5, count($candidates));
		$weights = array();
		for ($i = 0; $i < $limit; $i++) {
			$weights[$i] = max(1, (int) $candidates[$i]['value']);
		}
		$idx = SimulationHelper::selectItemFromProbabilities($weights);
		return $candidates[(int) $idx]['player'];
	}

	private function _cornerGoalPct(SimulationMatch $match, SimulationPlayer $taker, SimulationPlayer $target, SimulationPlayer $goaly) {
		$opponentTeam = SimulationHelper::getOpponentTeam($target, $match);
		$teamHeader = $this->_teamBestHeaderValue($target->team);
		$oppHeader = ($opponentTeam !== null) ? $this->_teamBestHeaderValue($opponentTeam) : 50;
		$p = 3;
		$p += (int) round(($this->_headerValue($target) - 58) / 11);
		$p += (int) round(($teamHeader - $oppHeader) / 24);
		$p += (int) round(((int) $taker->strengthTech - 55) / 18);
		if ($target->position == PLAYER_POSITION_STRIKER || $target->position == PLAYER_POSITION_DEFENCE) {
			$p += 1;
		}
		if ((string) $match->weatherType === 'rain') {
			$p += 1;
		}
		if ((int) $match->weatherWindKmh >= 30) {
			$p -= 1;
		}
		$atk = isset($target->team->cornerAttack) ? (string) $target->team->cornerAttack : '';
		if ($atk === 'near_post') {
			$p += 1;
		} elseif ($atk === 'short_corner') {
			$p -= 1;
		}
		$def = ($opponentTeam !== null && isset($opponentTeam->cornerDefend)) ? (string) $opponentTeam->cornerDefend : '';
		if ($def === 'man_mark') {
			$p -= 1;
		} elseif ($def === 'zonal') {
			$p -= 1;
		}
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$p += (int) round(PlayerPlayingStyleService::probabilityAdjustPercent($target, 'corner_finish') * 0.20);
			$p += (int) round(PlayerPlayingStyleService::probabilityAdjustPercent($taker, 'corner_delivery') * 0.12);
		}
		$scale = $this->_simCfgInt('sim_corner_goal_scale_pct', '48', 25, 125);
		$p = (int) round($p * $scale / 100);
		return max(1, min(9, $p));
	}

	private function _setShootStrengthPerPosition() {
		$this->_shootStrengthPerPosition[PLAYER_POSITION_GOALY] = 10;
		$this->_shootStrengthPerPosition[PLAYER_POSITION_DEFENCE] = getConfig('sim_shootstrength_defense');
		$this->_shootStrengthPerPosition[PLAYER_POSITION_MIDFIELD] = getConfig('sim_shootstrength_midfield');
		$this->_shootStrengthPerPosition[PLAYER_POSITION_STRIKER] = getConfig('sim_shootstrength_striker');
	}

	private function _getOffensiveStrength($team, $match) {

		$strength = 0;

		// midfield
		if (isset($team->positionsAndPlayers[PLAYER_POSITION_MIDFIELD]) && is_array($team->positionsAndPlayers[PLAYER_POSITION_MIDFIELD])) {

			$omPlayers = 0;
			foreach ($team->positionsAndPlayers[PLAYER_POSITION_MIDFIELD] as $player) {
				if (!($player instanceof SimulationPlayer)) {
					continue;
				}
				$mfStrength = $player->getTotalStrength($this->_websoccer, $match);

				// add 30% for attacking midfielders, reduce 30% if defensive
				if ($player->mainPosition == 'OM') {
					$omPlayers++;
					// only up to 3 OMs are effective. Else, players in defense are missing for building attacks
					if ($omPlayers <= 3) {
						$mfStrength = $mfStrength * 1.3;
					} else {
						$mfStrength = $mfStrength * 0.5;
					}

				} else if ($player->mainPosition == 'DM') {
					$mfStrength = $mfStrength * 0.7;
				}

				$strength += $mfStrength;
			}
		}

		// strikers (count only first two doubled since too many strikers are inefficient)
		$noOfStrikers = 0;
		if (isset($team->positionsAndPlayers[PLAYER_POSITION_STRIKER]) && is_array($team->positionsAndPlayers[PLAYER_POSITION_STRIKER])) {
			foreach ($team->positionsAndPlayers[PLAYER_POSITION_STRIKER] as $player) {
				if (!($player instanceof SimulationPlayer)) {
					continue;
				}
				$noOfStrikers++;

				if ($noOfStrikers < 3) {
					$strength += $player->getTotalStrength($this->_websoccer, $match) * 1.5;
				} else {
					$strength += $player->getTotalStrength($this->_websoccer, $match) * 0.5;
				}
			}
		}

		$offensiveFactor = (80 + $team->offensive * 0.4) / 100;
		$strength = $strength * $offensiveFactor;

		return $strength;
	}

	private function _getDefensiveStrength(SimulationTeam $team, $match) {

		$strength = 0;

		// midfield
		$midfieldPlayers = (isset($team->positionsAndPlayers[PLAYER_POSITION_MIDFIELD]) && is_array($team->positionsAndPlayers[PLAYER_POSITION_MIDFIELD]))
			? $team->positionsAndPlayers[PLAYER_POSITION_MIDFIELD] : array();
		foreach ($midfieldPlayers as $player) {
			if (!($player instanceof SimulationPlayer)) {
				continue;
			}
			$mfStrength = $player->getTotalStrength($this->_websoccer, $match);

			// add 30% for defensive midfielders, reduce 30% if attacking
			if ($player->mainPosition == 'OM') {
				$mfStrength = $mfStrength * 0.7;
			} else if ($player->mainPosition == 'DM') {
				$mfStrength = $mfStrength * 1.3;
			}

			// A counter plan keeps a little more midfield cover, but it must not
			// become a universal defensive-strength buff.
			if ($team->counterattacks) {
				$mfStrength = $mfStrength * 1.04;
			}

			$strength += $mfStrength;
		}

		// defense
		$noOfDefence = 0;
		$defencePlayers = (isset($team->positionsAndPlayers[PLAYER_POSITION_DEFENCE]) && is_array($team->positionsAndPlayers[PLAYER_POSITION_DEFENCE]))
			? $team->positionsAndPlayers[PLAYER_POSITION_DEFENCE] : array();
		foreach ($defencePlayers as $player) {
			if (!($player instanceof SimulationPlayer)) {
				continue;
			}
			$noOfDefence++;
			$strength += $player->getTotalStrength($this->_websoccer, $match);
		}

		// less than 3 defence players would be extra risky
		if ($noOfDefence < 3) {
			$strength = $strength * 0.5;

			// but more than 4 extra secure
		} else if ($noOfDefence > 4) {
			// Formation ratings, zone control and rest defence already reward a
			// back five. The historic x1.5 multiplier counted that benefit twice.
			$strength += min(8, ($noOfDefence - 4) * 4);
		} else if ($noOfDefence === 3 && class_exists('TacticalSystemService')) {
			$btSupport = TacticalSystemService::backThreeStructuralSupport($team->setup);
			if ($btSupport > 0) {
				foreach ($midfieldPlayers as $mfPlayer) {
					if (!($mfPlayer instanceof SimulationPlayer)) {
						continue;
					}
					if (in_array($mfPlayer->mainPosition, array('LM', 'RM'), true)) {
						$strength += $mfPlayer->getTotalStrength($this->_websoccer, $match) * 0.32 * $btSupport;
					} elseif ($mfPlayer->mainPosition === 'DM' && $btSupport >= 0.75) {
						$strength += $mfPlayer->getTotalStrength($this->_websoccer, $match) * 0.18 * $btSupport;
					}
				}
				if ($btSupport >= 0.95) {
					$strength *= 1.08;
				} elseif ($btSupport >= 0.75) {
					$strength *= 1.04;
				} elseif ($btSupport < 0.55) {
					$strength *= 0.94;
				}
			}
		}

		// tactic
		$offensiveFactor = (130 - $team->offensive * 0.5) / 100;
		$strength = $strength * $offensiveFactor;

		return $strength;
	}

	private function _shootPenalty(SimulationMatch $match, SimulationPlayer $player, $penaltyReview = '') {

		$goaly = SimulationHelper::selectPlayer(SimulationHelper::getOpponentTeam($player, $match), PLAYER_POSITION_GOALY, null);

		// get goaly influence from settings. 20 = 20%
		$goalyInfluence = (int)getConfig('sim_goaly_influence');
		$shooterElf = $this->getWeightedAttributeValue($player, 'offensive', 'elfmeter', $player->strength);
		$penTrain = max(1, min(99, $player->preparedSkill('standard_penalty',(int)$player->standardPenalty)));
		$shooterPower = (int) round(0.38 * $player->strength + 0.40 * $shooterElf + 0.22 * $penTrain);
		$gkElf = $this->getWeightedAttributeValue($goaly, 'defensive', 'elfmeter_halten', $goaly->strength);
		$goalyPower = (int) round(0.52 * $goaly->getTotalStrength($this->_websoccer, $match) + 0.48 * $gkElf);
		$shootReduction = round($goalyPower * $goalyInfluence/100);

		$penaltyQuality = $shooterPower - $shootReduction;
		$pGoal[TRUE] = 79 + (int) round(($penaltyQuality - 50) * 0.30);
		$pGoal[TRUE] = !empty($match->isPenaltyShootout)
			? max(54, min($pGoal[TRUE] - 3, 84))
			: max(58, min($pGoal[TRUE], 86));
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$pGoal[TRUE] = max(1, min(99, $pGoal[TRUE] + PlayerPlayingStyleService::probabilityAdjustPercent($player, 'penalty_shoot')));
			$pGoal[TRUE] = max(1, min(99, $pGoal[TRUE] - PlayerPlayingStyleService::probabilityAdjustPercent($goaly, 'penalty_save')));
		}
		$pGoal[FALSE] = 100 - $pGoal[TRUE];
		if (class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled()) {
			$pGoal[TRUE] = max(1, min(99, $pGoal[TRUE] + PlayerConfidenceService::probabilityModifierPercent($player->confidenceEffective)));
			$pGoal[FALSE] = 100 - $pGoal[TRUE];
		}

		// Mental factors: nerves under pressure (esp. late penalty / shootout) + respect/fear
		if ($this->_mentalityEnabled()) {
			$adj = 0.0;
			// penalties are always high-pressure situations; use a stronger pressure baseline
			$adj += $this->_nervesAdjPctPoints($match, $player) * 1.25;
			$adj += $this->_fearAdjPctPoints($match, $player) * 0.75;
			$adj = $this->_mentalCapPctPoints($adj);
			$pGoal[TRUE] = max(1, min(99, (int) round($pGoal[TRUE] + $adj)));
			$pGoal[FALSE] = 100 - $pGoal[TRUE];
		}

		$result = SimulationHelper::selectItemFromProbabilities($pGoal);

		$match->tickerPenaltyFlavor = '';
		$match->tickerFramePart = '';
		if (!empty($match->isPenaltyShootout)) {
			$match->shootoutAttempt++;
			if((int)$player->team->id===(int)$match->homeTeam->id)$match->shootoutAttemptsHome++;
			else $match->shootoutAttemptsGuest++;
			if ($result) {
				if ((int) $player->team->id === (int) $match->homeTeam->id) {
					$match->shootoutHomeGoals++;
				} else {
					$match->shootoutGuestGoals++;
				}
			}
			$match->tickerPenaltyFlavor = $result ? 'shootout_goal' : 'shootout_miss';
		} elseif ($penaltyReview === 'nach_vorteil') {
			$match->tickerPenaltyFlavor = 'nach_vorteil';
		} elseif ($penaltyReview === 'var' || $penaltyReview === 'var_hand') {
			$match->tickerPenaltyFlavor = $result ? $penaltyReview : $penaltyReview . '_miss';
		} else {
			$flavorRoll = SimulationHelper::getMagicNumber(1, 100);
			if ($flavorRoll <= 24) {
				$match->tickerPenaltyFlavor = $result ? 'anlauf_erfolg' : 'anlauf_miss';
			} elseif ($flavorRoll <= 52 && !$result) {
				$match->tickerPenaltyFlavor = 'tw_haelt';
			} elseif ($flavorRoll <= 68 && !$result) {
				$match->tickerPenaltyFlavor = 'aluminium';
				$match->tickerFramePart = SimulationHelper::getMagicNumber(1, 100) <= 62 ? 'post' : 'crossbar';
			} elseif ($flavorRoll <= 78 && $result) {
				$match->tickerPenaltyFlavor = 'getroffen';
			} elseif (!$result) {
				$match->tickerPenaltyFlavor = 'wide';
			}
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record(
				$match,
				'standards',
				'penalty_result',
				'triggered',
				'penalty',
				$result ? 'goal' : 'missed',
				'Der Elfmeter wurde mit Schuetzen-, Torwart-, Stil-, Confidence- und Mentalitaetswerten aufgeloest.',
				array(
					'weights' => $pGoal,
					'shooter_id' => (int) $player->id,
					'shooter' => (string) $player->name,
					'shooter_position' => (string) $player->mainPosition,
					'taker_selection' => ($player->team->penaltyPlayer instanceof SimulationPlayer
						&& (int) $player->team->penaltyPlayer->id === (int) $player->id)
						? 'configured_penalty_taker'
						: (!empty($match->isPenaltyShootout) ? 'shootout_order' : 'formation_fallback'),
					'goalkeeper_id' => (int) $goaly->id,
					'goalkeeper' => (string) $goaly->name,
					'goalkeeper_position' => (string) $goaly->mainPosition,
					'flavor' => (string) $match->tickerPenaltyFlavor,
					'frame_part' => (string) $match->tickerFramePart,
					'penalty_shootout' => !empty($match->isPenaltyShootout),
				)
			);
			if (strpos((string) $match->tickerPenaltyFlavor, 'var') === 0) {
				MatchSimulationTraceService::record(
					$match,
					'var',
					'penalty_review',
					'triggered',
					'penalty_review',
					(string) $match->tickerPenaltyFlavor,
					'Der Elfmeter wurde nach einer zuvor ausgeloesten VAR-Regelentscheidung ausgefuehrt.'
				);
			}
		}

		foreach ($this->_observers as $observer) {
			$observer->onPenaltyShoot($match, $player, $goaly, $result);
		}
		$match->tickerPenaltyFlavor = '';
		$match->tickerFramePart = '';
		if (class_exists('PlayerConfidenceService') && PlayerConfidenceService::isEnabled() && !$result) {
			$player->penaltyMissesThisMatch++;
		}

		return $result;
	}

	/**
	 * Eck-Chance nach verworfenem Schuss (sim_corner_miss_*).
	 *
	 * @return int
	 */
	private function _cornerPctAfterMissedShot(SimulationMatch $match, SimulationPlayer $player) {
		$base = $this->_simCfgInt('sim_corner_miss_base', '9', 0, 100);
		$per = $this->_simCfgInt('sim_corner_miss_strength_per', '18', 0, 100);
		$cap = $this->_simCfgInt('sim_corner_miss_cap', '40', 1, 100);
		$cornerPct = min($cap, (int) round($base + $player->strength * ($per / 100)));
		if ($player->team->tacticAtt === 'wings') {
			$cornerPct += $this->_simCfgInt('sim_corner_miss_wings', '3', 0, 30);
		}
		if ($player->team->longPasses) {
			$cornerPct += $this->_simCfgInt('sim_corner_miss_longpass', '2', 0, 30);
		}
		if ((string) $match->weatherType === 'rain' || (string) $match->weatherType === 'snow') {
			$cornerPct += $this->_simCfgInt('sim_corner_miss_weather', '2', 0, 30);
		}
		$setPieceBoost = isset($player->team->trainingStandardsBoostPct) ? (float) $player->team->trainingStandardsBoostPct : 0.0;
		if ($setPieceBoost > 0.0) {
			$cornerPct += (int) round($setPieceBoost * 0.35);
		}
		return $cornerPct + (int)round(0.04*($player->preparedSkill('standard_corner',(int)$player->standardCorner)-50));
	}

	private function _matchPhysicalityMoodPct(SimulationMatch $match) {
		if ($match->tickerPhysicalityMoodPct !== null) {
			return (int) $match->tickerPhysicalityMoodPct;
		}
		$roll = SimulationHelper::getMagicNumber(1, 100);
		if ($roll <= 20) {
			$pct = SimulationHelper::getMagicNumber(45, 65);
		} elseif ($roll <= 68) {
			$pct = SimulationHelper::getMagicNumber(90, 105);
		} elseif ($roll <= 92) {
			$pct = SimulationHelper::getMagicNumber(120, 145);
		} else {
			$pct = SimulationHelper::getMagicNumber(155, 190);
		}
		if ((string) $match->type === 'Freundschaft') {
			$pct = (int) round($pct * 0.92);
		}
		$match->tickerPhysicalityMoodPct = max(55, min(180, (int) $pct));
		return (int) $match->tickerPhysicalityMoodPct;
	}

	private function _matchDisciplineMoodPct(SimulationMatch $match) {
		if ($match->tickerDisciplineMoodPct !== null) {
			return (int) $match->tickerDisciplineMoodPct;
		}
		$physicality = $this->_matchPhysicalityMoodPct($match);
		$roll = SimulationHelper::getMagicNumber(1, 100);
		if ($roll <= 25) {
			$base = SimulationHelper::getMagicNumber(25, 50);
		} elseif ($roll <= 65) {
			$base = SimulationHelper::getMagicNumber(88, 105);
		} elseif ($roll <= 90) {
			$base = SimulationHelper::getMagicNumber(135, 175);
		} else {
			$base = SimulationHelper::getMagicNumber(220, 300);
		}
		$variation = SimulationHelper::getMagicNumber(-6, 10);
		$pct = (int) round($base + (($physicality - 100) * 0.25) + $variation);
		if ((string) $match->type === 'Freundschaft') {
			$pct = (int) round($pct * 0.95);
		}
		$match->tickerDisciplineMoodPct = max(20, min(300, $pct));
		return (int) $match->tickerDisciplineMoodPct;
	}

	/**
	 * @param string $key
	 * @param string $default
	 * @param int|null $min
	 * @param int|null $max
	 * @return int
	 */
	private function _simCfgInt($key, $default, $min = null, $max = null) {
		$v = (int) getConfig($key, (string) $default);
		if ($min !== null) {
			$v = max($min, $v);
		}
		if ($max !== null) {
			$v = min($max, $v);
		}
		return $v;
	}

	/**
	 * Schwellen für Ambient-Würfel (1–100): impliziter Pass, Ballverlust, Micro-Duell, stille Standards, Pressing.
	 *
	 * @return array{0:int,1:int,2:int,3:int}
	 */
	private function _getAmbientBranchCutoffs() {
		$defaults = array('30', '47', '84', '90');
		$keys = array('sim_ambient_branch_1', 'sim_ambient_branch_2', 'sim_ambient_branch_3', 'sim_ambient_branch_4');
		$b = array();
		for ($i = 0; $i < 4; $i++) {
			$b[$i] = (int) getConfig($keys[$i], $defaults[$i]);
		}
		$b[0] = max(1, min(96, $b[0]));
		$b[1] = max($b[0], min(97, $b[1]));
		$b[2] = max($b[1], min(98, $b[2]));
		$b[3] = max($b[2], min(100, $b[3]));
		return $b;
	}

	private function _clearReboundContext(SimulationMatch $match) {
		$match->v21ReboundSourceEventId=0;
		$match->v21ReboundRecipientId=0;
		$match->tickerReboundActive = FALSE;
		$match->tickerReboundOrigin = '';
		$match->tickerReboundTeamId = 0;
		$match->tickerReboundMinute = 0;
	}

	private function _simulateDisciplineIncident(SimulationMatch $match, $baseOutcome, $cardCapReached) {
		$result = array('outcome' => (string) $baseOutcome, 'flavor' => '');
		if ($baseOutcome === 'fair') {
			return $result;
		}
		if ($baseOutcome === 'red') {
			$roll = SimulationHelper::getMagicNumber(1, 100);
			if ($roll <= 18) $result['flavor'] = 'taetlichkeit';
			elseif ($roll <= 28) $result['flavor'] = 'beleidigung';
			elseif ($roll <= 36) $result['flavor'] = 'schwere_taetlichkeit';
			elseif ($roll <= 39) $result['flavor'] = 'taetlichkeit_extrem';
		} elseif (!$cardCapReached && SimulationHelper::getMagicNumber(1, 100) <= 18) {
			$flavors = array('taktikfoul' => 45, 'meckern' => 25, 'ballwegschieben' => 20, 'rudelbildung' => 10);
			$result['flavor'] = (string) $this->_selectWeightedKey($flavors);
			$result['outcome'] = 'yellow';
		}
		if ($result['flavor'] !== '' && class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record($match, 'discipline', 'discipline_incident', 'triggered',
				(string) $baseOutcome, (string) $result['flavor'],
				'Die Kartenursache wurde als eigenes Verhalten nach dem Zweikampf simuliert.',
				array('card_outcome' => (string) $result['outcome']));
		}
		return $result;
	}

	private function _tryAdvantageContinuation(SimulationMatch $match, SimulationPlayer $fouled, SimulationPlayer $offender) {
		$chance = 8;
		if (!empty($match->refereeProfile['tend_advantage'])) {
			$chance += 8;
		}
		if ((int) $match->minute >= 75 && $fouled->team->getGoals() <= $offender->team->getGoals()) {
			$chance += 3;
		}
		if (SimulationHelper::getMagicNumber(1, 100) > min(22, $chance)) {
			return false;
		}
		$runner = $this->_selectTacticalPlayer($fouled->team, PLAYER_POSITION_STRIKER, null, $match, 'pass');
		if (!($runner instanceof SimulationPlayer)) {
			$runner = $fouled;
		}
		$match->tickerAdvantageActive = TRUE;
		$match->tickerAdvantageTeamId = (int) $fouled->team->id;
		$match->tickerAdvantageMinute = (int) $match->minute;
		$match->tickerAdvantagePendingRestart = FALSE;
		$this->_resolveExistingTransfer($match,$fouled,$runner,'advantage_outlet_pass',false);
		$beforeGoals = (int) $fouled->team->getGoals();
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record($match, 'event_chain', 'advantage_played', 'triggered',
				'foul', 'advantage', 'Der Schiedsrichter laesst eine echte unmittelbare Angriffschance weiterlaufen.',
				array('fouled_id' => (int) $fouled->id, 'offender_id' => (int) $offender->id, 'runner_id' => (int) $runner->id));
		}
		if (SimulationHelper::getMagicNumber(1, 100) <= 24) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::FOUL,
				$fouled->team,
				array('actor' => $fouled, 'fouled' => $fouled, 'receiver' => $runner,
					'opponent' => $offender, 'offender' => $offender),
				'advantage_continued',
				array('scene_category' => 'Vorteil_weitergespielt', 'advantage_played' => true,
					'creates_chance' => false, 'discipline_outcome' => 'foul'),
				false,
				false
			);
			$this->_notifyAmbient($match, 'scene_event', array(
				'category' => 'Vorteil_weitergespielt', 'actor' => $fouled,
				'receiver' => $runner, 'opponent' => $offender,
			));
			$this->_clearAdvantageContext($match);
			return true;
		}
		$this->shoot($match);
		if ((int) $fouled->team->getGoals() > $beforeGoals) {
			$this->_clearAdvantageContext($match);
			return true;
		}
		$match->tickerAdvantageActive = FALSE;
		$match->tickerAdvantagePendingRestart = TRUE;
		$match->setPlayerWithBall($fouled, 'advantage_recalled_restart');
		return false;
	}

	private function _clearAdvantageContext(SimulationMatch $match) {
		$match->tickerAdvantageActive = FALSE;
		$match->tickerAdvantageTeamId = 0;
		$match->tickerAdvantageMinute = 0;
		$match->tickerAdvantagePendingRestart = FALSE;
	}

	public function applyAiMatchCoachMinute(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		return $this->_maybeApplyAiTacticalChange($match, $team, $opponent);
	}

	private function _displayMatchMinute(SimulationMatch $match) {
		$raw = (int) $match->minute;
		$firstAdded = max(0, (int) ($match->firstHalfStoppageMinutes ?? 0));
		if ($raw > 45 + $firstAdded) {
			$raw -= $firstAdded;
		}
		return $raw;
	}

	private function _maybeApplyAiTacticalChange(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		if (!empty($team->humanManaged)) {
			return false;
		}
		$minute = $this->_displayMatchMinute($match);
		$minimumMinute = $this->_simCfgInt('sim_ai_tactical_change_minute', '25', 12, 70);
		if ($minute < $minimumMinute) return false;

		$teamId = (int) $team->id;
		$personality = $this->_aiCoachPersonality($match, $team);
		$lastDecision = (int) ($match->lastAiCoachDecisionMinuteByTeam[$teamId] ?? 0);
		$decisionInterval = 4 + (int) floor((100 - $personality['flexibility']) / 28);
		if ($lastDecision > 0 && $minute - $lastDecision < $decisionInterval) return false;
		$match->lastAiCoachDecisionMinuteByTeam[$teamId] = $minute;

		$cooldown = $this->_simCfgInt('sim_ai_tactical_change_cooldown', '18', 8, 40);
		$changeCount = (int) ($match->tacticalChangeCountByTeam[$teamId] ?? 0);
		$maxChanges = $this->_competitionTypeForMatchCoach($match) === 'friendly' ? 3 : 2;
		if ($changeCount >= $maxChanges) return false;
		$lastMinute = (int) ($match->lastTacticalChangeMinuteByTeam[$teamId] ?? 0);
		if ($lastMinute > 0 && $minute - $lastMinute < $cooldown) return false;

		$goalDiff = (int) $team->getGoals() - (int) $opponent->getGoals();
		$sentOffDiff = $this->_teamSentOffCount($team) - $this->_teamSentOffCount($opponent);
		$reason = 'control';
		$urgency = 0;
		if ($minute >= 46) $urgency += 5;
		if ($minute >= 60) $urgency += 8;
		if ($minute >= 75) $urgency += 12;
		if ($minute >= 85) $urgency += 10;
		if ($sentOffDiff > 0) {
			$urgency += 24 + min(18, $sentOffDiff * 8);
			$reason = $goalDiff < 0 ? 'down_to_ten_chasing' : 'down_to_ten_compact';
		} elseif ($sentOffDiff < 0 && $minute >= 35) {
			$urgency += 10;
			$reason = 'opponent_down_to_ten';
		}
		if ($goalDiff < 0) {
			if ($sentOffDiff <= 0) $reason = 'chasing';
			$urgency += abs($goalDiff) * 14 + ($minute >= 65 ? 10 : 4);
		} elseif ($goalDiff > 0 && $minute >= 70) {
			if ($sentOffDiff <= 0) $reason = 'protecting_lead';
			$urgency += 10 + min(10, $goalDiff * 4);
		} elseif ($this->_competitionTypeForMatchCoach($match) === 'friendly' && $minute >= 55) {
			if ($sentOffDiff === 0) $reason = 'friendly_experiment';
			$urgency += 8 + (int) round($personality['experimentation'] / 8);
		}
		$ownRecent = $this->_aiCoachHistoryMetrics($match, $teamId, max(0, $minute - 15));
		$oppRecent = $this->_aiCoachHistoryMetrics($match, (int) $opponent->id, max(0, $minute - 15));
		if ((int) ($ownRecent['shots'] ?? 0) === 0 && $goalDiff <= 0 && $minute >= 55) {
			$urgency += 10;
			$reason = $goalDiff < 0 ? 'chasing_no_chances' : 'stale_attack';
		}
		if ((int) ($oppRecent['shots'] ?? 0) >= 3 && $goalDiff >= 0 && $minute >= 60) {
			$urgency += 8;
			$reason = $goalDiff > 0 ? 'protecting_under_pressure' : 'stabilize_pressure';
		}
		$urgency += (int) round(($personality['risk'] - 50) / 7);
		$urgency += (int) round(($personality['flexibility'] - 50) / 8);
		$coachPressureScore = max(0, min(100, $urgency));
		$subOnlyPlanned = $this->_maybeScheduleAiCoachSubstitution($match, $team, $opponent, $reason, $goalDiff, $personality, 'coach_review');
		if ($coachPressureScore < 30 && !($this->_competitionTypeForMatchCoach($match) === 'friendly' && $minute >= 60)) {
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::record($match, 'tactics', 'ai_matchcoach_check', 'suppressed',
					$reason, $subOnlyPlanned ? 'substitution_only' : 'micro_adjustment_only',
					'Die KI-Coachbewertung blieb unter der Schwelle fuer eine sichtbare Taktikaenderung.',
					array('team_id' => $teamId, 'team' => (string) $team->name, 'coach_pressure_score' => $coachPressureScore,
						'goal_diff' => $goalDiff, 'substitution_planned' => $subOnlyPlanned));
			}
			return $subOnlyPlanned;
		}
		$rollTarget = max(5, min(54, $coachPressureScore - 14));
		if (SimulationHelper::getMagicNumber(1, 100) > $rollTarget) {
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::record($match, 'tactics', 'ai_matchcoach_check', 'suppressed',
					$reason, 'no_change', 'Die KI-Coachbewertung sah keinen zwingenden Eingriff.',
					array('team_id' => $teamId, 'team' => (string) $team->name, 'urgency' => $urgency,
						'coach_pressure_score' => $coachPressureScore, 'roll_target' => $rollTarget,
						'goal_diff' => $goalDiff, 'substitution_planned' => $subOnlyPlanned));
			}
			return $subOnlyPlanned;
		}

		$before = array(
			'offensive' => (int) $team->offensive,
			'tactic_def' => (string) $team->tacticDef,
			'tactic_mid' => (string) $team->tacticMid,
			'tactic_att' => (string) $team->tacticAtt,
			'pressing' => array((int) $team->pressDef, (int) $team->pressMid, (int) $team->pressAtt),
			'formation_preset' => (string) ($team->formationPreset ?? ''),
			'setup' => (string) $team->setup,
		);
		if ($sentOffDiff > 0 && $goalDiff >= 0) {
			$team->offensive = max(22, (int) $team->offensive - ($minute >= 70 ? 13 : 8));
			$team->tacticDef = 'deep_line';
			$team->pressAtt = max(0, (int) $team->pressAtt - 1);
			$team->pressMid = max(0, (int) $team->pressMid - ($minute >= 60 ? 1 : 0));
			$team->tacticMid = 'short_passing';
			$team->tacticAtt = $goalDiff > 0 ? 'center' : 'counter';
			if (SimulationHelper::getMagicNumber(1, 100) <= 58) {
				$this->_applyAiFormationPreset($team, SimulationHelper::getMagicNumber(1, 100) <= 50 ? 'f4141w' : 'f451');
			}
		} elseif ($sentOffDiff > 0 && $goalDiff < 0) {
			$team->offensive = min(88, max(42, (int) $team->offensive + ($minute >= 75 ? 9 : 5)));
			$team->tacticDef = $minute >= 75 ? 'high_line' : 'man_marking';
			$team->pressMid = min(2, (int) $team->pressMid + 1);
			$team->tacticAtt = 'counter';
			if ($minute >= 72 && SimulationHelper::getMagicNumber(1, 100) <= 45) {
				$this->_applyAiFormationPreset($team, 'f4231_3');
			}
		} elseif ($goalDiff < 0) {
			$team->offensive = min(94, max(38, (int) $team->offensive + ($minute >= 75 ? 14 : 9)));
			$team->pressMid = min(2, (int) $team->pressMid + 1);
			$team->pressAtt = min(2, (int) $team->pressAtt + 1);
			if ($minute >= 78) $team->tacticDef = 'high_line';
			if ($minute >= 70 && SimulationHelper::getMagicNumber(1, 100) <= 55) $team->tacticMid = 'wide_play';
			$team->tacticAtt = $minute >= 75
				? (SimulationHelper::getMagicNumber(1, 100) <= 58 ? 'wings' : 'center')
				: (SimulationHelper::getMagicNumber(1, 100) <= 45 ? 'counter' : 'center');
			if ($goalDiff <= -2 && $minute >= 72) {
				$this->_applyAiFormationPreset($team, SimulationHelper::getMagicNumber(1, 100) <= 62 ? 'f424' : 'f4213');
			} elseif ($minute >= 58 && SimulationHelper::getMagicNumber(1, 100) <= 55) {
				$this->_applyAiFormationPreset($team, SimulationHelper::getMagicNumber(1, 100) <= 50 ? 'f4231_3' : 'f442');
			}
		} elseif ($goalDiff > 0 && $minute >= 70) {
			$team->offensive = max(25, (int) $team->offensive - 9);
			$team->tacticDef = 'deep_line';
			$team->pressAtt = max(0, (int) $team->pressAtt - 1);
			if ($minute >= 78 && SimulationHelper::getMagicNumber(1, 100) <= 42) {
				$this->_applyAiFormationPreset($team, SimulationHelper::getMagicNumber(1, 100) <= 50 ? 'f4141w' : 'f451');
			}
		} else {
			$team->tacticMid = (string) $team->tacticMid === 'short_passing' ? 'wing_play' : 'short_passing';
			$team->tacticAtt = (string) $team->tacticAtt === 'wings' ? 'center' : 'wings';
			if ($this->_competitionTypeForMatchCoach($match) === 'friendly'
					&& SimulationHelper::getMagicNumber(1, 100) <= max(18, (int) round($personality['experimentation'] / 2))) {
				$this->_applyAiFormationPreset($team, SimulationHelper::getMagicNumber(1, 100) <= 50 ? 'f4231_2' : 'f4312');
			}
		}
		$team->longPasses = (string) $team->tacticMid === 'long_balls';
		$team->counterattacks = (string) $team->tacticAtt === 'counter';
		$subPlanned = $subOnlyPlanned
			|| $this->_maybeScheduleAiCoachSubstitution($match, $team, $opponent, $reason, $goalDiff, $personality, 'tactical_change');
		$match->lastTacticalChangeMinuteByTeam[$teamId] = $minute;
		$match->tacticalChangeCountByTeam[$teamId] = $changeCount + 1;
		if (!class_exists('TacticalObservationService', false)) {
			$file = dirname(__FILE__) . '/services/TacticalObservationService.class.php';
			if (is_file($file)) require_once $file;
		}
		if (class_exists('TacticalObservationService', false)) {
			TacticalObservationService::registerChange($match, $team, $opponent, $before);
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record($match, 'tactics', 'ai_tactical_change', 'triggered',
				$reason, 'team_tactics_changed', 'Die KI hat Spielstand, Spielphase und Matchverlauf eigenstaendig bewertet.',
				array('team_id' => $teamId, 'team' => (string) $team->name, 'before' => $before,
					'after' => array('offensive' => (int) $team->offensive, 'tactic_def' => (string) $team->tacticDef,
						'tactic_mid' => (string) $team->tacticMid, 'tactic_att' => (string) $team->tacticAtt,
						'pressing' => array((int) $team->pressDef, (int) $team->pressMid, (int) $team->pressAtt),
						'formation_preset' => (string) ($team->formationPreset ?? ''), 'setup' => (string) $team->setup),
					'urgency' => $urgency, 'coach_pressure_score' => $coachPressureScore,
					'substitution_planned' => $subPlanned));
		}
		$afterFormation = (string) ($team->formationPreset ?? '');
		$formationChanged = $afterFormation !== (string) $before['formation_preset'];
		$match->tickerFormationChangedMinute = $formationChanged ? (int) $match->minute : 0;
		$after=array('offensive'=>(int)$team->offensive,'tactic_def'=>(string)$team->tacticDef,
			'tactic_mid'=>(string)$team->tacticMid,'tactic_att'=>(string)$team->tacticAtt,
			'pressing'=>array((int)$team->pressDef,(int)$team->pressMid,(int)$team->pressAtt),
			'formation_preset'=>(string)$team->formationPreset,'setup'=>(string)$team->setup);
		$changed=array();foreach($after as $field=>$value)if(array_key_exists($field,$before) && $before[$field]!==$value)$changed[]=$field;
		$match->tickerV2TacticalChange=array('team_id'=>$teamId,'minute'=>(int)$match->minute,'before'=>$before,'after'=>$after,'changed_fields'=>$changed);
		foreach ($this->_observers as $observer) {
			$observer->onTacticalChange($match, $team);
			if ($formationChanged && method_exists($observer, 'onFormationChanged')) {
				$observer->onFormationChanged(
					$match,
					$team,
					(string) $before['formation_preset'],
					$afterFormation,
					$this->_formationPositionChanges($team, (string) $before['formation_preset'], $afterFormation)
				);
			}
		}
		return true;
	}

	private function _aiCoachHistoryMetrics(SimulationMatch $match, $teamId, $fromMinute) {
		if (!class_exists('TacticalObservationService', false)) {
			$file = dirname(__FILE__) . '/services/TacticalObservationService.class.php';
			if (is_file($file)) require_once $file;
		}
		if (class_exists('TacticalObservationService', false)) {
			return TacticalObservationService::historyMetrics($match, $teamId, $fromMinute);
		}
		return array('shots' => 0);
	}

	private function _aiCoachPersonality(SimulationMatch $match, SimulationTeam $team) {
		$teamId = (int) $team->id;
		if (!isset($match->aiCoachPersonalityByTeam[$teamId])) {
			$seed = abs(((int) $match->id * 37) + ($teamId * 13));
			$match->aiCoachPersonalityByTeam[$teamId] = array(
				'risk' => 35 + ($seed % 45),
				'patience' => 35 + (($seed >> 2) % 45),
				'experimentation' => 30 + (($seed >> 4) % 55),
				'flexibility' => 35 + (($seed >> 6) % 50),
				'sub_eagerness' => 30 + (($seed >> 8) % 55),
			);
		}
		return $match->aiCoachPersonalityByTeam[$teamId];
	}

	private function _competitionTypeForMatchCoach(SimulationMatch $match) {
		if (class_exists('CompetitionContextService')) {
			$ctx = CompetitionContextService::contextFromSimulationMatch($match);
			return (string) ($ctx['competition_type'] ?? 'all');
		}
		return '';
	}

	private function _teamSentOffCount(SimulationTeam $team) {
		$count = 0;
		foreach ((array) $team->removedPlayers as $player) {
			if ($player instanceof SimulationPlayer
					&& ((int) $player->redCard > 0 || (int) $player->yellowCards >= 2 || !empty($player->injured))) {
				$count++;
			}
		}
		return $count;
	}

	private function _applyAiFormationPreset(SimulationTeam $team, $presetId) {
		if (!class_exists('TacticalSystemService', false)) {
			$file = dirname(__FILE__) . '/services/TacticalSystemService.class.php';
			if (is_file($file)) require_once $file;
		}
		if (!class_exists('TacticalSystemService', false) || !TacticalSystemService::isValidPreset($presetId)) return false;
		$team->formationPreset = TacticalSystemService::canonicalPresetId($presetId);
		$team->setup = TacticalSystemService::setupForPreset($team->formationPreset);
		return true;
	}

	private function _formationPositionChanges(SimulationTeam $team, $oldPreset, $newPreset) {
		if (!class_exists('TacticalSystemService', false)) return array();
		$oldSlots = TacticalSystemService::getSlotPositionCodesForPreset($oldPreset);
		$newSlots = TacticalSystemService::getSlotPositionCodesForPreset($newPreset);
		$players = array();
		foreach ((array) $team->positionsAndPlayers as $group) {
			foreach ((array) $group as $player) {
				if ($player instanceof SimulationPlayer) $players[] = $player;
			}
		}
		$changes = array();
		$limit = min(count($players), count($oldSlots), count($newSlots));
		for ($i = 0; $i < $limit; $i++) {
			$old = (string) $oldSlots[$i];
			$new = (string) $newSlots[$i];
			if ($old !== $new) {
				$changes[] = array('player' => (string) $players[$i]->name, 'old' => $old, 'new' => $new);
			}
		}
		return $changes;
	}

	private function _maybeScheduleAiCoachSubstitution(SimulationMatch $match, SimulationTeam $team,
			SimulationTeam $opponent, $reason, $goalDiff, array $personality, $source = 'coach_review') {
		$teamId = (int) $team->id;
		if ($match->spatialState && MatchSubstitutionPolicy::allowance($match,$team,'scheduled:'.$match->minute)!==null) return false;
		if (isset($team->substitutionsExecuted) && $team->substitutionsExecuted >= $team->substitutionMaximum) return false;
		if ((int) ($match->aiCoachSubstitutionCountByTeam[$teamId] ?? 0) >= $team->substitutionMaximum) return false;
		if (count((array) $team->playersOnBench) < 1) return false;
		$minuteNow = (int) $match->minute;
		if ($minuteNow < 46) return false;
		foreach ((array) $team->substitutions as $pendingSubstitution) {
			if (!isset($pendingSubstitution->playerOut->id, $pendingSubstitution->playerIn->id)) continue;
			if ((int) $pendingSubstitution->minute < $minuteNow) continue;
			if (isset($team->removedPlayers[(int) $pendingSubstitution->playerOut->id])) continue;
			if (!isset($team->playersOnBench[(int) $pendingSubstitution->playerIn->id])) continue;
			// A preparation that is about to happen must not be scheduled again.
			// A later pre-match plan must still allow the match coach to react now.
			if ((int) $pendingSubstitution->minute <= $minuteNow + 4) return false;
		}
		$lastSubReview = (int) ($match->aiCoachLastSubstitutionReviewMinuteByTeam[$teamId] ?? 0);
		if ($lastSubReview > 0 && $minuteNow - $lastSubReview < 7) return false;
		$match->aiCoachLastSubstitutionReviewMinuteByTeam[$teamId] = $minuteNow;
		$chance = 8 + (int) round($personality['sub_eagerness'] / 3);
		if ($minuteNow >= 55) $chance += 12;
		if ($minuteNow >= 68) $chance += 10;
		if ($goalDiff < 0) $chance += $minuteNow >= 65 ? 24 : 10;
		if ($goalDiff > 0 && $minuteNow >= 72) $chance += 14;
		if ($this->_competitionTypeForMatchCoach($match) === 'friendly') $chance += 22;
		if (in_array((string) $reason, array('friendly_experiment', 'chasing_no_chances', 'protecting_under_pressure',
				'stabilize_pressure', 'down_to_ten_compact', 'down_to_ten_chasing'), true)) {
			$chance += 12;
		}
		if (SimulationHelper::getMagicNumber(1, 100) > min(88, max(12, $chance))) return false;
		$plan = $this->_selectAiCoachSubstitutionPlan($team, $reason, $goalDiff);
		if (!$plan) return false;
		$minute = (int) $match->minute + SimulationHelper::getMagicNumber(1, 3);
		$sub = new SimulationSubstitution($minute, $plan['in'], $plan['out'], null, $plan['position']);
		$sub->source = 'tactical';
		$sub->reason = (string)$reason;
		$ok = SimulationHelper::scheduleUnplannedSubstitution($minute, $sub);
		if ($ok) {
			$match->aiCoachSubstitutionCountByTeam[$teamId] = 1 + (int) ($match->aiCoachSubstitutionCountByTeam[$teamId] ?? 0);
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::record($match, 'substitutions', 'ai_matchcoach_substitution_planned', 'triggered',
					(string) $reason, 'substitution_scheduled', 'Die KI plant einen unsymmetrischen Wechsel passend zur Spielsituation.',
					array('team_id' => $teamId, 'team' => (string) $team->name, 'minute' => $minute,
						'player_out' => (string) $plan['out']->name, 'player_in' => (string) $plan['in']->name,
						'target_position' => (string) $plan['position'], 'substitution_source' => (string) $source,
						'score_state' => (int) $team->getGoals() . ':' . (int) $opponent->getGoals()));
			}
		}
		return $ok;
	}

    /** Deterministic emergency plan using the existing role/formation catalogue. */
    public function injuryReplacementPlan(SimulationTeam $team,SimulationPlayer $out) {
        $available=clone $team;$available->playersOnBench=array_filter($team->playersOnBench,function($p)use($team,$out){
            return $p instanceof SimulationPlayer && !$p->injured && !isset($team->removedPlayers[$p->id])
                && (($p->position===PLAYER_POSITION_GOALY)===($out->position===PLAYER_POSITION_GOALY));
        });
        $preferred=SimulationHelper::selectInjuryReplacementFromBench($available,$out);
        if(!$preferred)return null;
        $matches=function($p,$code){foreach(array($p->mainPosition,$p->secondPosition,$p->thirdPosition) as $role)
            if(SimulationHelper::arePositionsEquivalent($role,$code))return true;return false;};
        if($matches($preferred,$out->mainPosition))return array('in'=>$preferred,'assignments'=>array($preferred->id=>$out->mainPosition),'stage'=>'direct','preset'=>null);
        // Human teams retain their formation and receive only the existing
        // emergency replacement; broader coaching is CPU-only.
        if($team->humanManaged)return array('in'=>$preferred,'assignments'=>array($preferred->id=>$out->mainPosition),'stage'=>'emergency','preset'=>null);
        $pitch=array();foreach($team->positionsAndPlayers as $line)foreach($line as $p)if($p->id!==$out->id)$pitch[$p->id]=$p;
        $presets=array($team->formationPreset);
        foreach(TacticalSystemService::getPresetIds() as $preset)if(!in_array($preset,$presets,true))$presets[]=$preset;
        $bench=$available->playersOnBench;uasort($bench,fn($a,$b)=>($b->strength<=>$a->strength)?:($a->id<=>$b->id));
        foreach($presets as $presetIndex=>$preset) {
            if(!TacticalSystemService::isValidPreset($preset))continue;
            $slots=TacticalSystemService::getSlotPositionCodesForPreset($preset);
            foreach($bench as $incoming) {
                $players=$pitch+array($incoming->id=>$incoming);if(count($players)!==count($slots))continue;
                $owners=array();
                $place=function($id,&$seen)use(&$place,&$owners,$players,$slots,$matches){
                    foreach($slots as $slot=>$code)if(!isset($seen[$slot]) && $matches($players[$id],$code)) {
                        $seen[$slot]=true;
                        if(!isset($owners[$slot]) || $place($owners[$slot],$seen)){$owners[$slot]=$id;return true;}
                    }return false;
                };
                foreach($players as $id=>$player){$seen=array();if(!$place($id,$seen))continue 2;}
                $assignments=array();foreach($owners as $slot=>$id)$assignments[$id]=$slots[$slot];
                return array('in'=>$incoming,'assignments'=>$assignments,'stage'=>$presetIndex===0?'position_shift':'formation','preset'=>$preset);
            }
        }
        // Playing out of one's preferred role is lawful; use the existing
        // emergency fallback with its normal position strength deduction.
        return array('in'=>$preferred,'assignments'=>array($preferred->id=>$out->mainPosition),'stage'=>'emergency','preset'=>null);
    }
	private function _selectAiCoachSubstitutionPlan(SimulationTeam $team, $reason, $goalDiff) {
		$incomingPrefs = $goalDiff < 0
			? array(PLAYER_POSITION_STRIKER, PLAYER_POSITION_MIDFIELD)
			: ($goalDiff > 0 ? array(PLAYER_POSITION_DEFENCE, PLAYER_POSITION_MIDFIELD) : array(PLAYER_POSITION_MIDFIELD, PLAYER_POSITION_STRIKER, PLAYER_POSITION_DEFENCE));
		$outgoingPrefs = $goalDiff < 0
			? array(PLAYER_POSITION_DEFENCE, PLAYER_POSITION_MIDFIELD)
			: ($goalDiff > 0 ? array(PLAYER_POSITION_STRIKER, PLAYER_POSITION_MIDFIELD) : array(PLAYER_POSITION_MIDFIELD, PLAYER_POSITION_STRIKER, PLAYER_POSITION_DEFENCE));
		$playerIn = $this->_bestBenchPlayerForLines($team, $incomingPrefs);
		$playerOut = $this->_weakestPitchPlayerForLines($team, $outgoingPrefs);
		if (!($playerIn instanceof SimulationPlayer) || !($playerOut instanceof SimulationPlayer)) return null;
		$position = strlen((string) $playerIn->mainPosition) && (string) $playerIn->mainPosition !== '-'
			? (string) $playerIn->mainPosition : null;
		return array('in' => $playerIn, 'out' => $playerOut, 'position' => $position);
	}

	private function _bestBenchPlayerForLines(SimulationTeam $team, array $lines) {
		$used = array();
		foreach ((array) $team->substitutions as $sub) if (isset($sub->playerIn->id)) $used[(int) $sub->playerIn->id] = true;
		$best = null; $bestScore = -9999;
		foreach ((array) $team->playersOnBench as $player) {
			if (!($player instanceof SimulationPlayer) || isset($used[(int) $player->id])) continue;
			if (!in_array((string) $player->position, $lines, true)) continue;
			$score = $player->strength + (int) round(((int) $player->strengthFreshness - 50) / 4);
			if ($score > $bestScore) { $best = $player; $bestScore = $score; }
		}
		return $best;
	}

	private function _weakestPitchPlayerForLines(SimulationTeam $team, array $lines) {
		$alreadyOut = array();
		foreach ((array) $team->substitutions as $sub) if (isset($sub->playerOut->id)) $alreadyOut[(int) $sub->playerOut->id] = true;
		$worst = null; $worstScore = 9999;
		foreach ((array) $team->positionsAndPlayers as $line => $players) {
			if (!in_array((string) $line, $lines, true)) continue;
			foreach ((array) $players as $player) {
				if (!($player instanceof SimulationPlayer) || isset($alreadyOut[(int) $player->id])) continue;
				if (isset($team->removedPlayers[(int) $player->id])) continue;
				$score = $player->strength + (int) round(((int) $player->strengthFreshness - 50) / 3)
					+ (int) round(((int) $player->strengthStamina - 50) / 5);
				if ($score < $worstScore) { $worst = $player; $worstScore = $score; }
			}
		}
		return $worst;
	}

	private function _detectPassFlavor(SimulationMatch $match, SimulationPlayer $player) {
		if (!empty($player->team->longPasses)) {
			return 'long_ball';
		}
		if (!empty($match->tickerDribbleCreatedSpace)) {
			return 'dribbling';
		}
		$completed = 0;
		foreach ((array) $match->standardAttackEvents as $event) {
			if ((int) ($event['team_id'] ?? 0) === (int) $player->team->id
					&& (string) ($event['event_type'] ?? '') === 'pass_completed') {
				$completed++;
			}
		}
		if ($completed >= 2 && (string) $player->team->tacticMid === 'short_passing') {
			return 'combination';
		}
		$technique = max(1, min(99, (int) $player->strengthTech));
		if ($technique >= 58 && SimulationHelper::getMagicNumber(1, 100) <= max(2, min(9, (int) round(($technique - 45) / 6)))) {
			return 'trick';
		}
		return '';
	}

	private function _completedAttackPasses(SimulationMatch $match, SimulationTeam $team) {
		$count = 0;
		foreach ((array) $match->standardAttackEvents as $event) {
			if ((int) ($event['team_id'] ?? 0) === (int) $team->id
					&& (string) ($event['event_type'] ?? '') === 'pass_completed') {
				$count++;
			}
		}
		return $count;
	}

	private function _kickoff(SimulationMatch $match, SimulationPlayer $scorer) {
		if (class_exists('StandardMatchEventService')) {
			StandardMatchEventService::recordBoundary($match, 'restart_after_goal');
		}
		// let kick-off the opponent
		$kickoffPlayer = SimulationHelper::selectPlayer(
			SimulationHelper::getOpponentTeam($scorer, $match), PLAYER_POSITION_DEFENCE, null);
		$match->setPlayerWithBall($kickoffPlayer, 'kickoff_after_goal');
		$match->zone = class_exists('MatchSimulationDynamicsService')
			? MatchSimulationDynamicsService::initialZoneForPlayer($kickoffPlayer) : 'DM';
		$match->previousZone = $match->zone;
		PhysicalActionAudit::restart($match,'kickoff_after_goal');
	}

	private function _maybeSprintDuelFromPass(SimulationMatch $match, SimulationPlayer $passer,
			SimulationPlayer $runner, ?SimulationPlayer $defender = null, $passCompleted = true,
			$isCrossPass = false, $keeperSweep = false) {
		if (!class_exists('StandardMatchEventService') || !class_exists('StandardMatchEventType')
				|| $keeperSweep || (int) $runner->injured > 0
				|| (string) $runner->position === (string) PLAYER_POSITION_GOALY) {
			return false;
		}
		$assistType = (string) ($match->tickerAssistType ?? '');
		$zoneCode = strtoupper((string) ($match->zone ?? ''));
		$zoneRow = strlen($zoneCode) > 0 ? substr($zoneCode, 0, 1) : '';
		$runnerRole = strtoupper((string) $runner->mainPosition);
		$isDepthRunner = (string) $runner->position === (string) PLAYER_POSITION_STRIKER
			|| in_array($runnerRole, array('LA', 'RA', 'LS', 'RS', 'MS', 'OM'), true);
		$isWideRunner = in_array($runnerRole, array('LV', 'RV', 'LAV', 'RAV', 'LM', 'RM', 'LA', 'RA', 'LS', 'RS'), true)
			|| (strlen($zoneCode) > 1 && in_array(substr($zoneCode, 1, 1), array('L', 'R'), true));
		$isCounter = (string) $match->standardCurrentAttackStartReason === 'duel_win'
			|| (int) ($match->tickerPressingChainTeamId ?? 0) === (int) $passer->team->id;
		$isDepthPass = in_array($assistType, array('through_ball', 'long_ball', 'goalkeeper_long_ball'), true);
		if (!$isDepthPass && !$isCrossPass && !$isCounter && !$isWideRunner) {
			return false;
		}

		$chance = $passCompleted ? 1450 : 950;
		if ($isDepthPass) $chance += 850;
		if ($isCrossPass || $isWideRunner) $chance += 550;
		if ($isCounter) $chance += 900;
		if ((int) $match->minute >= 75) $chance += 220;
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			$chance += (int) round(PlayerPlayingStyleService::behaviorAdjustPercent($runner, 'deep_run') * 55);
			$chance += (int) round(PlayerPlayingStyleService::behaviorAdjustPercent($runner, 'counter_run') * 55);
			$chance += (int) round(PlayerPlayingStyleService::behaviorAdjustPercent($runner, 'carry') * 28);
		}
		if (SimulationHelper::getMagicNumber(1, 10000) > min(4200, max(250, $chance))) {
			return false;
		}

		$contextCategory = 'Sprintduell';
		if ($isCounter) {
			$contextCategory = 'Sprintduell_nach_Konter';
		} elseif ($isDepthPass) {
			$contextCategory = 'Sprintduell_nach_Steilpass';
		} elseif ($isCrossPass || $isWideRunner) {
			$contextCategory = 'Sprintduell_Fluegel';
		}
		$category = $contextCategory;
		if (SimulationHelper::getMagicNumber(1, 100) > 42) {
			$attackerScore = (int) round($runner->strength * 0.38
				+ (int) $runner->strengthFreshness * 0.27
				+ (int) $runner->strengthStamina * 0.18
				+ (int) $runner->strengthTech * 0.17);
			$defenderScore = $defender instanceof SimulationPlayer
				? (int) round($defender->strength * 0.42
					+ (int) $defender->strengthFreshness * 0.18
					+ (int) $defender->strengthStamina * 0.15
					+ (int) $defender->strengthTech * 0.25)
				: 48;
			$diff = $attackerScore - $defenderScore + SimulationHelper::getMagicNumber(-12, 12);
			if (!$passCompleted) {
				$category = $diff >= 18 ? 'Sprintduell_Ball_erreicht'
					: ($diff >= 2 ? 'Sprintduell_Ball_verpasst' : 'Sprintduell_Verteidiger_gewonnen');
			} elseif ($diff >= 18) {
				$category = 'Sprintduell_Angreifer_gewonnen';
			} elseif ($diff >= 5) {
				$category = 'Sprintduell_Ball_erreicht';
			} elseif ($diff >= -5) {
				$category = 'Sprintduell_Gleichauf';
			} else {
				// The pass has already physically reached the attacker. This
				// optional observation must not invent a defensive win, clearance
				// or attack abortion without resolving a new physical action.
				return false;
			}
		}

		$contextKey = $contextCategory === 'Sprintduell_nach_Konter' ? 'counter'
			: ($contextCategory === 'Sprintduell_nach_Steilpass' ? 'through_ball'
				: ($contextCategory === 'Sprintduell_Fluegel' ? 'wing' : 'generic'));
		if ($category === 'Sprintduell_Notklaerung' && $defender instanceof SimulationPlayer
				&& $this->_maybeGoalLineRestartAfterDefensiveTouch(
					$match,
					$runner,
					$defender,
					'Sprintduell_Notklaerung_Ecke',
					24,
					array('actor' => $runner, 'receiver' => $defender, 'passer' => $passer, 'defender' => $defender)
				)) {
			$this->_maybeSprintDuelMedical($match, $runner, $defender, 'Sprintduell_Notklaerung_Ecke', $contextCategory);
			return true;
		}
		$this->_emitSprintDuel($match, $passer, $runner, $defender, $category, $contextKey, $passCompleted);
		$this->_maybeSprintDuelMedical($match, $runner, $defender, $category, $contextCategory);
		return true;
	}

	private function _emitSprintDuel(SimulationMatch $match, SimulationPlayer $passer, SimulationPlayer $runner,
			?SimulationPlayer $defender = null, $category = 'Sprintduell', $contextCategory = 'Sprintduell',
			$passCompleted = true) {
		$outcome = strtolower((string) $category);
		StandardMatchEventService::recordSpecialEvent(
			$match,
			StandardMatchEventType::SPRINT_DUEL,
			$runner->team,
			array(
				'actor' => $runner,
				'receiver' => $runner,
				'runner' => $runner,
				'passer' => $passer,
				'opponent' => $defender,
				'defender' => $defender,
			),
			$outcome,
			array(
				'scene_category' => (string) $category,
            'sprint_context' => (string) $contextCategory,
				'assist_type' => (string) ($match->tickerAssistType ?? ''),
				'pass_completed' => (bool) $passCompleted,
				'medical_follow_up' => false,
				'is_key_event' => in_array($category, array('Sprintduell_Angreifer_gewonnen',
					'Sprintduell_Notklaerung', 'Sprintduell_nach_Konter', 'Sprintduell_nach_Steilpass'), true),
			),
			false,
			false
		);
		foreach ($this->_observers as $observer) {
			if (method_exists($observer, 'onSprintDuel')) {
				$observer->onSprintDuel($match, $runner, $defender, (string) $category);
			}
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record($match, 'duel', 'sprint_duel', 'triggered',
				(string) $contextCategory, (string) $category,
				'Ein Laufduell wurde aus der konkreten Pass-/Umschaltsituation erzeugt.',
				array(
					'runner_id' => (int) $runner->id,
					'runner' => (string) $runner->name,
					'defender_id' => $defender instanceof SimulationPlayer ? (int) $defender->id : 0,
					'defender' => $defender instanceof SimulationPlayer ? (string) $defender->name : '',
					'assist_type' => (string) ($match->tickerAssistType ?? ''),
				)
			);
		}
	}

	private function _maybeSprintDuelMedical(SimulationMatch $match, SimulationPlayer $runner,
			?SimulationPlayer $defender = null, $duelCategory = '', $contextCategory = '') {
		if ((int) getConfig('sim_treatment_pause_enabled', 1) !== 1 || (int) $runner->injured > 0) {
			return false;
		}
		$chance = 55;
		if ((int) $match->minute >= 70) $chance += 38;
		if ((int) $runner->strengthFreshness < 55) $chance += 42;
		if ((int) $runner->strengthStamina < 55) $chance += 26;
		if ($contextCategory === 'Sprintduell_nach_Konter') $chance += 22;
		if (in_array($duelCategory, array('Sprintduell_Gleichauf', 'Sprintduell_Aufgeholt'), true)) $chance += 18;
		if (SimulationHelper::getMagicNumber(1, 10000) > min(210, max(20, $chance))) {
			return false;
		}
		$weights = array(
			'Sprintduell_Muskelproblem' => 36,
			'Sprintduell_Umgeknickt' => 18,
			'Sprintduell_nach_Kontakt' => $defender instanceof SimulationPlayer ? 20 : 8,
			'Sprintduell_Sturz' => 14,
			'Sprintduell_Beschwerden_Entwarnung' => 24,
		);
		$category = $this->_selectWeightedKey($weights);
		$context = $this->_medicalContextForSprintCategory($category);
		$state = $category === 'Sprintduell_Beschwerden_Entwarnung' ? 'resolved' : 'temporary_discomfort';
		$this->_emitTreatmentCategory($match, $runner, $category,
			(string) ($context['cause'] ?? 'sprint'), $context, $defender, $state,
			$category !== 'Sprintduell_Beschwerden_Entwarnung', false);
		return true;
	}

	private function _medicalContextForSprintCategory($category) {
		$category = (string) $category;
		if ($category === 'Sprintduell_Umgeknickt') {
			return array('cause' => 'joint', 'mechanism' => 'TWIST',
				'body_zone' => 'ANKLE',
				'contact_type' => 'LIGHT_CONTACT', 'impact_severity' => SimulationHelper::getMagicNumber(32, 68));
		}
		if ($category === 'Sprintduell_nach_Kontakt') {
			return array('cause' => 'collision', 'mechanism' => 'COLLISION',
				'body_zone' => $this->_weightedMedicalPick(array('THIGH' => 30, 'HIP' => 24,
					'SHOULDER' => 22, 'CHEST' => 14, 'ANKLE' => 10), 'THIGH'),
				'contact_type' => 'LIGHT_CONTACT', 'impact_severity' => SimulationHelper::getMagicNumber(35, 74));
		}
		if ($category === 'Sprintduell_Sturz') {
			return array('cause' => 'landing', 'mechanism' => 'FALL',
				'body_zone' => $this->_weightedMedicalPick(array('KNEE' => 28, 'SHOULDER' => 24,
					'HAND' => 20, 'ANKLE' => 18, 'HIP' => 10), 'KNEE'),
				'contact_type' => 'FALL', 'impact_severity' => SimulationHelper::getMagicNumber(34, 76));
		}
		return array('cause' => 'muscle', 'mechanism' => 'SPRINT',
			'body_zone' => 'THIGH',
			'contact_type' => 'NONE', 'impact_severity' => SimulationHelper::getMagicNumber(24, 66));
	}

	private function _maybeGoalkeeperMedical(SimulationMatch $match, SimulationPlayer $goalkeeper, $cause,
			?SimulationPlayer $opponent = null) {
		if ((string) $goalkeeper->position !== (string) PLAYER_POSITION_GOALY
				|| (int) getConfig('sim_treatment_pause_enabled', 1) !== 1
				|| (int) $goalkeeper->injured > 0) {
			return false;
		}
		$cause = (string) $cause;
		$chance = 42;
		if ($cause === 'save') $chance = 72;
		if ($cause === 'landing') $chance = 82;
		if ($cause === 'sweep_collision') $chance = 92;
		if ($cause === 'post') $chance = 48;
		if ((int) $match->minute >= 75) $chance += 12;
		if ((int) $goalkeeper->strengthFreshness < 55) $chance += 18;
		if (SimulationHelper::getMagicNumber(1, 10000) > min(180, max(10, $chance))) {
			return false;
		}
		$weights = array('Behandlung_Torwart' => 18);
		if ($cause === 'save') {
			$weights += array(
				'Behandlung_Torwart_nach_Parade' => 34,
				'Behandlung_Torwart_Hand_Finger' => 32,
				'Behandlung_Torwart_nach_Landung' => 16,
				'Torwart_ohne_Kontakt_Beschwerden' => 4,
			);
		} elseif ($cause === 'sweep_collision') {
			$weights += array(
				'Behandlung_Torwart_Zusammenprall' => 40,
				'Behandlung_Torwart_Kopf' => 18,
				'Torwart_Zusammenprall_Mitspieler' => 8,
			);
		} elseif ($cause === 'post') {
			$weights += array('Torwart_Kollision_Pfosten' => 60, 'Behandlung_Torwart_Kopf' => 10);
		} else {
			$weights += array('Behandlung_Torwart_nach_Landung' => 42,
				'Torwart_ohne_Kontakt_Beschwerden' => 14);
		}
		$category = $this->_selectWeightedKey($weights);
		$context = $this->_medicalContextForGoalkeeperCategory($category);
		$this->_emitTreatmentCategory($match, $goalkeeper, $category,
			(string) ($context['cause'] ?? 'goalkeeper'), $context, $opponent,
			'temporary_discomfort', true, false);
		return true;
	}

	private function _medicalContextForGoalkeeperCategory($category) {
		$category = (string) $category;
		if ($category === 'Behandlung_Torwart_Hand_Finger') {
			return array('cause' => 'keeper_hand', 'mechanism' => 'SHOT_BLOCK',
				'body_zone' => 'HAND',
				'contact_type' => 'LIGHT_CONTACT', 'impact_severity' => SimulationHelper::getMagicNumber(24, 62));
		}
		if ($category === 'Behandlung_Torwart_Kopf' || $category === 'Torwart_Zusammenprall_Mitspieler') {
			return array('cause' => 'head', 'mechanism' => 'COLLISION',
				'body_zone' => 'HEAD', 'contact_type' => 'COLLISION',
				'impact_severity' => SimulationHelper::getMagicNumber(36, 76));
		}
		if ($category === 'Behandlung_Torwart_Zusammenprall') {
			return array('cause' => 'collision', 'mechanism' => 'COLLISION',
				'body_zone' => $this->_weightedMedicalPick(array('SHOULDER' => 24, 'CHEST' => 22,
					'HIP' => 18, 'KNEE' => 14, 'HEAD' => 12, 'ARM' => 10), 'SHOULDER'),
				'contact_type' => 'COLLISION', 'impact_severity' => SimulationHelper::getMagicNumber(34, 78));
		}
		if ($category === 'Torwart_Kollision_Pfosten') {
			return array('cause' => 'post_collision', 'mechanism' => 'COLLISION',
				'body_zone' => $this->_weightedMedicalPick(array('SHOULDER' => 28, 'HEAD' => 24,
					'ARM' => 18, 'CHEST' => 18, 'HAND' => 12), 'SHOULDER'),
				'contact_type' => 'COLLISION', 'impact_severity' => SimulationHelper::getMagicNumber(38, 82));
		}
		if ($category === 'Torwart_ohne_Kontakt_Beschwerden') {
			return array('cause' => 'non_contact', 'mechanism' => 'NON_CONTACT',
				'body_zone' => $this->_weightedMedicalPick(array('THIGH' => 36, 'CALF' => 24,
					'GROIN' => 22, 'KNEE' => 10, 'ANKLE' => 8), 'THIGH'),
				'contact_type' => 'NONE', 'impact_severity' => SimulationHelper::getMagicNumber(28, 66));
		}
		if ($category === 'Behandlung_Torwart_nach_Landung') {
			return array('cause' => 'landing', 'mechanism' => 'LANDING',
				'body_zone' => $this->_weightedMedicalPick(array('SHOULDER' => 34, 'HIP' => 20,
					'KNEE' => 18, 'ANKLE' => 14, 'ARM' => 14), 'SHOULDER'),
				'contact_type' => 'FALL', 'impact_severity' => SimulationHelper::getMagicNumber(28, 70));
		}
		return array('cause' => 'keeper_save', 'mechanism' => 'GK_DIVE',
			'body_zone' => $this->_weightedMedicalPick(array('SHOULDER' => 30, 'ARM' => 24,
				'HAND' => 22, 'HIP' => 14, 'KNEE' => 10), 'SHOULDER'),
			'contact_type' => 'FALL', 'impact_severity' => SimulationHelper::getMagicNumber(24, 62));
	}

	private function _emitTreatmentCategory(SimulationMatch $match, SimulationPlayer $player, $category,
			$cause, array $medicalContext, ?SimulationPlayer $opponent = null, $state = 'temporary_discomfort',
			$scheduleFollowUp = true, $subRecommended = false) {
		if ((int) getConfig('sim_treatment_pause_enabled', 1) !== 1
				|| (int) $match->tickerTreatmentCount >= 3
				|| (int) $match->minute - (int) $match->tickerLastTreatmentMinute < 9
				|| (int) $player->injured > 0) {
			return false;
		}
		$previousCause = (string) $match->tickerTreatmentCause;
		$previousState = (string) $match->tickerTreatmentState;
		$previousCategory = (string) $match->tickerTreatmentCategory;
		$previousMechanism = (string) $match->tickerTreatmentMechanism;
		$previousBodyZone = (string) $match->tickerTreatmentBodyZone;
		$previousContactType = (string) $match->tickerTreatmentContactType;
		$previousImpactSeverity = (int) $match->tickerTreatmentImpactSeverity;
		$match->tickerTreatmentCount++;
		$match->tickerLastTreatmentMinute = (int) $match->minute;
		$match->tickerTreatmentCause = (string) $cause;
		$match->tickerTreatmentState = (string) $state;
		$match->tickerTreatmentCategory = (string) $category;
		$this->_applyMedicalContextToMatch($match, $medicalContext);
		$this->_rememberMedicalEvent($match, $player, (string) $category, (string) $state,
			(string) $cause, $medicalContext);
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			$roles = array('actor' => $player, 'injured' => $player, 'opponent' => $opponent);
			if ((string) $player->position === (string) PLAYER_POSITION_GOALY) {
				$roles['goalkeeper'] = $player;
				$roles['goalie'] = $player;
			}
			$flags = array('scene_category' => (string) $category,
				'treatment_cause' => (string) $cause,
				'treatment_state' => (string) $state,
				'medical_mechanism' => (string) ($medicalContext['mechanism'] ?? ''),
				'body_zone' => (string) ($medicalContext['body_zone'] ?? ''),
				'contact_type' => (string) ($medicalContext['contact_type'] ?? ''),
				'impact_severity' => (int) ($medicalContext['impact_severity'] ?? 0),
				'continues_playing' => !$subRecommended,
				'is_key_event' => (bool) $subRecommended,
				'medical_follow_up' => true);
			if ((string) $player->position === (string) PLAYER_POSITION_GOALY) {
				$flags['medical_actor'] = 'goalkeeper';
			}
			if ((string) $category === 'Torwart_Kollision_Pfosten') {
				$flags['collision_with'] = 'post';
			} elseif ((string) $category === 'Torwart_Zusammenprall_Mitspieler') {
				$flags['collision_with'] = 'teammate';
			}
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::TREATMENT,
				$player->team,
				$roles,
				(string) $state,
				$flags,
				false,
				false
			);
		}
		foreach ($this->_observers as $observer) {
			if (method_exists($observer, 'onTreatmentPause')) {
				$observer->onTreatmentPause($match, $player, (string) $cause, $opponent);
			}
		}
		if ($scheduleFollowUp && (string) $state !== 'fit') {
			$match->tickerTreatmentFollowUps[] = array(
				'minute' => (int) $match->minute + SimulationHelper::getMagicNumber(4, 9),
				'player' => $player,
				'cause' => (string) $cause,
				'state' => (string) $state,
				'medical_context' => $medicalContext,
			);
		}
		if (!empty($subRecommended)) {
			SimulationHelper::createUnplannedSubstitutionForPlayer((int) $match->minute + 1, $player);
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record($match, 'injuries', 'context_medical_event', 'triggered',
				(string) $cause, (string) $category,
				'Eine medizinische Szene wurde aus Sprintduell- oder Torwartkontext erzeugt.',
				array('player_id' => (int) $player->id, 'player' => (string) $player->name,
					'category' => (string) $category, 'state' => (string) $state,
					'medical_context' => $medicalContext));
		}
		$match->tickerTreatmentCause = $previousCause;
		$match->tickerTreatmentState = $previousState;
		$match->tickerTreatmentCategory = $previousCategory;
		$match->tickerTreatmentMechanism = $previousMechanism;
		$match->tickerTreatmentBodyZone = $previousBodyZone;
		$match->tickerTreatmentContactType = $previousContactType;
		$match->tickerTreatmentImpactSeverity = $previousImpactSeverity;
		return true;
	}

	private function _injuryCategoryForPlayer(SimulationPlayer $player) {
		return (string) $player->position === (string) PLAYER_POSITION_GOALY
			? 'Torwart_Verletzung_Wechsel_noetig' : 'Verletzung_Auswechslung_noetig';
	}

	/**
	 * @param SimulationMatch $match
	 * @param SimulationPlayer $player
	 * @param string $context contact|noncontact|noncontact_sprint
	 * @return array{injured:bool,blockedMatches:int}
	 */
	private function _tryMatchPlayerInjury(SimulationMatch $match, SimulationPlayer $player, $context = 'contact') {
		$empty = array('injured' => false, 'blockedMatches' => 0);
		if ((int) $player->injured > 0) {
			return $empty;
		}

		$freshnessDivisor = 3.25;
		$freshnessWeight = 0.9;
		$staminaFactor = 1.0;
		$loadFactor = 1.0;
		$nonContactBase = 2.8;
		$nonContactLuck = 2.2;
		$nonContactMult = 0.38;
		if (class_exists('InjuriesDataService')) {
			$freshnessDivisor = max(0.5, InjuriesDataService::getConfigOrDefaultFloat('injury_match_freshness_risk_divisor', 3.25));
			$freshnessWeight = max(0.0, InjuriesDataService::getConfigOrDefaultFloat('injury_match_freshness_risk_weight', 0.9));
			$staminaFactor = max(0.0, InjuriesDataService::getConfigOrDefaultFloat('injury_match_stamina_factor', 1.0));
			$loadFactor = max(0.0, InjuriesDataService::getConfigOrDefaultFloat('injury_match_load_factor', 1.0));
			$nonContactBase = max(0.0, InjuriesDataService::getConfigOrDefaultFloat('injury_match_noncontact_base_risk', 2.8));
			$nonContactLuck = max(0.0, InjuriesDataService::getConfigOrDefaultFloat('injury_match_noncontact_luck_floor', 2.2));
			$nonContactMult = max(0.05, InjuriesDataService::getConfigOrDefaultFloat('injury_match_noncontact_risk_multiplier', 0.38));
		}

		$freshness = (float) $player->strengthFreshness;
		$staminaRiskBase = max(0.0, (100.0 - (float) $player->strengthStamina) / 2.0);
		$loadMinutes = max((int) $match->minute, (int) $player->getMinutesPlayed());
		$loadNorm = min(1.0, max(0.0, (float) $loadMinutes / 90.0));
		$loadRisk = 20.0 * $loadNorm * $loadFactor;

		$ctx = (string) $context;
		if ($ctx === 'contact') {
			$freshnessRisk = max(0.0, (100.0 - $freshness) / $freshnessDivisor) * $freshnessWeight;
			// loadRisk constant 20.0 was calibrated for the noncontact formula which multiplies by $nonContactMult (0.38).
			// Without this multiplier in the contact path, late-game load contribution is 2.6x too large,
			// causing 3-5 injuries/match instead of 0-1. Fix: scale loadRisk by $nonContactMult here too.
			$extendedRisk = $freshnessRisk + ($staminaRiskBase * $staminaFactor) + ($loadRisk * $nonContactMult);
		} else {
			// Eigenverletzung: auch bei hoher Frische möglich (Pech/Überlastung), erschöpft deutlich riskanter.
			$freshnessRisk = max(0.0, (100.0 - $freshness) / max(1.0, $freshnessDivisor + 0.75));
			$extendedRisk = $nonContactBase + $nonContactLuck + $freshnessRisk + ($staminaRiskBase * $staminaFactor) + $loadRisk;
			$extendedRisk *= $nonContactMult;
			if ($ctx === 'noncontact_sprint') {
				$extendedRisk *= 0.55;
			}
		}

		$injuryBase = $extendedRisk * (float) getConfig('sim_injuredprobability') / 100.0;
		$teamExtra = 0.0;
		if (isset($player->team->trainingInjuryRiskPct) && (float) $player->team->trainingInjuryRiskPct > 0.0) {
			// Weekly load modifies this single roll; it is not added as direct
			// percentage points to every tackle and every ambient minute.
			$teamExtra = (float) $player->team->trainingInjuryRiskPct * ($ctx === 'contact' ? 0.12 : 0.05);
		}
		$perCheckCap = $ctx === 'contact' ? 5.0 : ($ctx === 'noncontact_sprint' ? 2.0 : 1.5);
		$pInjured = array(TRUE => min($perCheckCap, round($injuryBase + $teamExtra, 1)), FALSE => 0);
		$pInjured[FALSE] = 100 - $pInjured[TRUE];
		if (class_exists('MatchWeatherImpact')) {
			MatchWeatherImpact::adjustInjuryRisk($pInjured, $match);
		}
		$injured = (bool) SimulationHelper::selectItemFromProbabilities($pInjured);
		$previousMedicalEvents = $this->_medicalHistoryForPlayer($match, $player);
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record(
				$match,
				'injuries',
				'injury_roll',
				$injured ? 'triggered' : 'suppressed',
				(string) $context,
				$injured ? 'injured' : 'not_injured',
				$injured ? 'Die Verletzungspruefung war positiv.' : 'Die Verletzungspruefung lief, loeste aber keine Verletzung aus.',
				array(
					'weights' => $pInjured,
					'player_id' => (int) $player->id,
					'player' => (string) $player->name,
					'freshness' => $freshness,
					'stamina' => (int) $player->strengthStamina,
					'load_minutes' => $loadMinutes,
					'base_risk_pct' => round($injuryBase, 2),
					'training_modifier_pct' => round($teamExtra, 2),
					'per_check_cap_pct' => $perCheckCap,
					'previous_medical_events' => $previousMedicalEvents,
					'previous_medical_event_count' => count($previousMedicalEvents),
				)
			);
		}
		if (!$injured) {
			return $empty;
		}
		$medicalContext = $this->_medicalContextForTreatmentScene(
			$match,
			$player,
			$ctx === 'contact' ? 'foul' : 'sprint',
			null,
			SimulationHelper::getMagicNumber($ctx === 'contact' ? 50 : 40, $ctx === 'contact' ? 88 : 76)
		);

		return array(
			'injured' => true,
			'blockedMatches' => $this->_rollMatchInjuryBlockedMatches(),
			'cause' => (string) ($medicalContext['cause'] ?? $context),
			'medical_context' => $medicalContext,
		);
	}

	/**
	 * @return int
	 */
	private function _rollMatchInjuryBlockedMatches() {
		$maxMatchesInjured = (int) getConfig('sim_maxmatches_injured');
		$pInjuredMatches = array(
			1 => 5, 2 => 25, 3 => 30, 4 => 20, 5 => 5, 6 => 5, 7 => 5,
			8 => 1, 9 => 1, 10 => 1, 11 => 1
		);
		$pInjuredMatches[$maxMatchesInjured] = 1;
		$blockedMatches = SimulationHelper::selectItemFromProbabilities($pInjuredMatches);
		return min($maxMatchesInjured, (int) $blockedMatches);
	}

	/**
	 * @param SimulationMatch $match
	 * @param SimulationPlayer $player
	 * @param array{injured?:bool,blockedMatches?:int} $outcome
	 */
	private function _applyMatchInjuryOutcome(SimulationMatch $match, SimulationPlayer $player, array $outcome) {
		if (empty($outcome['injured'])) {
			return;
		}
		$blockedMatches = (int) ($outcome['blockedMatches'] ?? 0);
		$previousCause = (string) $match->tickerTreatmentCause;
		$previousState = (string) $match->tickerTreatmentState;
		$previousCategory = (string) $match->tickerTreatmentCategory;
		$previousMechanism = (string) $match->tickerTreatmentMechanism;
		$previousBodyZone = (string) $match->tickerTreatmentBodyZone;
		$previousContactType = (string) $match->tickerTreatmentContactType;
		$previousImpactSeverity = (int) $match->tickerTreatmentImpactSeverity;
		$match->tickerTreatmentCause = (string) ($outcome['cause'] ?? 'injury');
		$match->tickerTreatmentState = 'sub_required';
		$match->tickerTreatmentCategory = $this->_injuryCategoryForPlayer($player);
		$this->_applyMedicalContextToMatch($match, (array) ($outcome['medical_context'] ?? array()));
		$match->tickerInjuryPriorMedicalEvents = $this->_medicalHistoryForPlayer($match, $player);
		foreach ($this->_observers as $observer) {
			$observer->onInjury($match, $player, $blockedMatches);
		}
		$match->tickerTreatmentCause = $previousCause;
		$match->tickerTreatmentState = $previousState;
		$match->tickerTreatmentCategory = $previousCategory;
		$match->tickerTreatmentMechanism = $previousMechanism;
		$match->tickerTreatmentBodyZone = $previousBodyZone;
		$match->tickerTreatmentContactType = $previousContactType;
		$match->tickerTreatmentImpactSeverity = $previousImpactSeverity;
		$match->tickerInjuryPriorMedicalEvents = array();
		$match->setPlayerWithBall(SimulationHelper::selectPlayer($player->team, PLAYER_POSITION_MIDFIELD), 'injury_restart_replacement');
	}

	/** Resolve an unsuccessful return without inventing an out-of-range opponent. */
	private function _resolveLooseKeeperReturn(SimulationMatch $match, SimulationPlayer $passer,
			SimulationPlayer $keeper, array $resolution) {
		foreach ($this->_observers as $observer) if (!($observer instanceof MatchReportSimulationObserver))
			$observer->onBallPassFailure($match,$passer);
		$match->previousZone=$resolution['source_zone'];$match->zone=$resolution['resolved_ball_zone'];
		$match->setPlayerWithBall(null,'incomplete_return_loose_ball');
		$event=StandardMatchEventService::recordSpecialEvent($match,'pass_incomplete',$passer->team,
			array('actor'=>$passer,'passer'=>$passer,'receiver'=>$keeper),'loose_ball',
			array('keeper_pass_path'=>DiscretePassResolver::facts($resolution),'possession_uncontrolled'=>true));
		$this->_notifyAmbient($match,'scene_event',array());
		// The target cell has no opposing coverage. The intended keeper may collect
		// the loose ball there; this is NOT recorded as an opponent interception.
		$match->setPlayerWithBall($keeper,'unopposed_keeper_loose_ball_recovery');
		StandardMatchEventService::recordSpecialEvent($match,'second_ball',$keeper->team,
			array('actor'=>$keeper,'winner'=>$keeper),'unopposed_recovery',
			array('v21_cause_event_id'=>$event['event_id'],'recovery_zone'=>$match->zone,
				'coverage_model'=>'nine_cell_role_coverage_v1','eligible_opponents'=>0));
		$this->_notifyAmbient($match,'scene_event',array());
		$match->discretePassResolution=null;$match->tickerAssistType='';$match->tickerPassFlavor='';
		return false;
	}
	/** A sampled ambient contact is adjudicated before card/VAR/restart publication. */
	private function _resolvePhysicalAmbientFoul(SimulationMatch $match,SimulationPlayer $victim,
			SimulationPlayer $offender,$preferred) {
		$physical=PhysicalContactResolution::sample($match,$victim,$offender,100);
		$d=$physical['adjudication'];
		MatchIncidentService::begin($match,$victim,$offender,$d['card'],'',$physical);
		StandardMatchEventService::recordSpecialEvent($match,'foul',$offender->team,
			array('actor'=>$offender,'offender'=>$offender,'fouled'=>$victim),$d['restart'],
			array('physical_contact'=>$physical,'ambient'=>true,'discipline_outcome'=>$d['card']),false,false);
		$this->_notifyAmbient($match,'scene_event',array());
		if(in_array($d['card'],array('yellow','red'),true)) {
			$match->cardsEmittedThisMatch++;
			if($d['card']==='red')LivetickerVarReviewHelper::reviewRedCardDecision($match);
			foreach($this->_observers as $observer) {
				if($d['card']==='yellow')$observer->onYellowCard($match,$offender);
				else $observer->onRedCard($match,$offender,0);
			}
		} else {
			$offender->setFoulsCommitted($offender->getFoulsCommitted()+1);
			$victim->setFoulsSuffered($victim->getFoulsSuffered()+1);
		}
		$review=LivetickerVarReviewHelper::reviewPenaltyDecision($match,$physical['location']['inside_penalty_area']);
		if(!empty($review['reviewed']))foreach($this->_observers as $observer) {
			if(method_exists($observer,'onVarPenaltyReview'))$observer->onVarPenaltyReview($match,$victim,$offender,$review['reason']);
			if(method_exists($observer,'onVarPenaltyDecision'))$observer->onVarPenaltyDecision($match,$victim,$offender,
				$review['reason'],$review['decision'],in_array($d['card'],array('red','yellow'),true)?'existing_card':'none');
		}
		if(!empty($review['penalty']))$this->foulPenalty($match,$victim->team,$review['flavor'],$victim,$offender);
		else $this->_resolveShortFoulRestart($match,$victim,$preferred);
	}
	/** Resolve an existing engine outlet, not a narrator-invented intermediary. */
	private function _resolveExistingTransfer(SimulationMatch $match,SimulationPlayer $from,$to,$reason,$long) {
		if(!($to instanceof SimulationPlayer) || (int)$to->team->id!==(int)$from->team->id)return false;
		if((int)$from->id===(int)$to->id)return true;
		$start=$match->zone;$row=substr($start,0,1);
		$keeperPath=$to->position===PLAYER_POSITION_GOALY
			?DiscretePassResolver::facts(DiscretePassResolver::keeperReturn($from,$to,
				SimulationHelper::getOpponentTeam($from,$match),$start,false)):null;
		$match->previousZone=$start;
		$match->zone=$to->position===PLAYER_POSITION_GOALY?'DM':($row==='D'?'M':'A').substr($start,1,1);
		$match->setPlayerWithBall($to,$reason);
		StandardMatchEventService::recordSpecialEvent($match,$long?'long_pass_completed':'pass_completed',$from->team,
			array('actor'=>$from,'passer'=>$from,'receiver'=>$to),'completed',
			array('start_zone'=>$start,'end_zone'=>$match->zone,'physical_resolution'=>$reason,'keeper_pass_path'=>$keeperPath),false,false);
		return true;
	}

	/** Real short restart of the already resolved ambient foul, before live play resumes. */
	private function _resolveShortFoulRestart(SimulationMatch $match,SimulationPlayer $taker,$preferred) {
		if(!$this->_isActiveTeamPlayer($taker->team,$taker))return false;
		$receiver=$preferred;
		if(!($receiver instanceof SimulationPlayer) || $receiver->id===$taker->id || !$this->_isActiveTeamPlayer($taker->team,$receiver)) {
			$receiver=null;
			foreach((array)$taker->team->positionsAndPlayers as $line)foreach((array)$line as $candidate)
				if(!$receiver && $candidate instanceof SimulationPlayer && $candidate->id!==$taker->id
					&& $candidate->position!==PLAYER_POSITION_GOALY && $this->_isActiveTeamPlayer($taker->team,$candidate))$receiver=$candidate;
		}
		if(!($receiver instanceof SimulationPlayer))return false;
		if($match->decisionIncident) {
			$match->decisionIncident['original_decision']='free_kick';
			$match->decisionIncident['final_decision']='free_kick';$match->decisionIncident['restart']='free_kick';
		}
		$start=$match->zone;
		if($receiver->position===PLAYER_POSITION_GOALY){$match->previousZone=$start;$match->zone='DM';}
		$match->setPlayerWithBall($receiver,'short_free_kick_restart');
		StandardMatchEventService::recordSpecialEvent($match,'free_kick',$taker->team,
			array('actor'=>$taker,'passer'=>$taker,'receiver'=>$receiver),'short_pass',
			array('physical_restart'=>true,'possession_retained'=>true,'start_zone'=>$start,'end_zone'=>$match->zone,
				'keeper_pass_path'=>DiscretePassResolver::completedKeeperFacts($match,$taker,$receiver,$start)),false,false);
		foreach($this->_observers as $observer)$observer->onBallPassSuccess($match,$taker);
		return true;
	}

	private function _maybeTreatmentPause(SimulationMatch $match, SimulationPlayer $player, $cause,
			?SimulationPlayer $opponent = null) {
		if ((int) getConfig('sim_treatment_pause_enabled', 1) !== 1
				|| (int) $match->tickerTreatmentCount >= 2
				|| (int) $match->minute - (int) $match->tickerLastTreatmentMinute < 12
				|| (int) $player->injured > 0) {
			return false;
		}
		$playerLastMinute = (int) ($match->tickerTreatmentLastMinuteByPlayer[(int) $player->id] ?? -40);
		if ((int) $match->minute - $playerLastMinute < 22) {
			return false;
		}
		$basisPoints = array('foul' => 300, 'sprint' => 80, 'shot' => 125, 'cross' => 90, 'pass' => 30);
		$cause = isset($basisPoints[$cause]) ? (string) $cause : 'sprint';
		$scale = $this->_simCfgInt('sim_treatment_pause_scale_pct', '100', 0, 250);
		$chance = (int) round($basisPoints[$cause] * $scale / 100);
		if (SimulationHelper::getMagicNumber(1, 10000) > $chance) {
			return false;
		}
		$scene = $this->_classifyTreatmentScene($match, $player, $cause, $opponent);
		$match->tickerTreatmentCount++;
		$match->tickerLastTreatmentMinute = (int) $match->minute;
		$match->tickerTreatmentLastMinuteByPlayer[(int) $player->id] = (int) $match->minute;
		$match->tickerTreatmentCause = (string) $scene['cause'];
		$match->tickerTreatmentState = (string) $scene['state'];
		$match->tickerTreatmentCategory = (string) $scene['category'];
		$this->_applyMedicalContextToMatch($match, (array) ($scene['medical_context'] ?? array()));
		$this->_rememberMedicalEvent($match, $player, (string) $scene['category'], (string) $scene['state'],
			(string) $scene['cause'], (array) ($scene['medical_context'] ?? array()));
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			$roles = array('actor' => $player, 'injured' => $player, 'opponent' => $opponent);
			if ((string) $player->position === (string) PLAYER_POSITION_GOALY) {
				$roles['goalkeeper'] = $player;
				$roles['goalie'] = $player;
			}
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::TREATMENT,
				$player->team,
				$roles,
				(string) $scene['state'],
				array('scene_category' => (string) $scene['category'],
					'treatment_cause' => (string) $scene['cause'],
					'treatment_state' => (string) $scene['state'],
					'medical_mechanism' => (string) ($scene['medical_context']['mechanism'] ?? ''),
					'body_zone' => (string) ($scene['medical_context']['body_zone'] ?? ''),
					'contact_type' => (string) ($scene['medical_context']['contact_type'] ?? ''),
					'impact_severity' => (int) ($scene['medical_context']['impact_severity'] ?? 0),
					'continues_playing' => empty($scene['substitution_recommended']),
					'is_key_event' => !empty($scene['substitution_recommended'])),
				false,
				false
			);
		}
		foreach ($this->_observers as $observer) {
			if (method_exists($observer, 'onTreatmentPause')) {
				$observer->onTreatmentPause($match, $player, (string) $scene['cause'], $opponent);
			}
		}
		if (!empty($scene['schedule_follow_up'])
				&& (int) ($match->tickerTreatmentFollowUpCountByPlayer[(int) $player->id] ?? 0) < 1) {
			$match->tickerTreatmentFollowUpCountByPlayer[(int) $player->id] =
				1 + (int) ($match->tickerTreatmentFollowUpCountByPlayer[(int) $player->id] ?? 0);
			$match->tickerTreatmentFollowUps[] = array(
				'minute' => (int) $match->minute + SimulationHelper::getMagicNumber(6, 12),
				'player' => $player,
				'cause' => (string) $scene['cause'],
				'state' => (string) $scene['state'],
				'medical_context' => (array) ($scene['medical_context'] ?? array()),
			);
		}
		if (!empty($scene['substitution_recommended'])) {
			$subChance = $this->_competitionTypeForMatchCoach($match) === 'friendly' ? 78 : 52;
			if ((int) $match->minute >= 80) {
				$subChance = max(25, $subChance - 18);
			}
			if (SimulationHelper::getMagicNumber(1, 100) <= $subChance) {
				SimulationHelper::createUnplannedSubstitutionForPlayer((int) $match->minute + 1, $player);
			}
		}
		if (class_exists('MatchSimulationTraceService', false)) {
			MatchSimulationTraceService::record($match, 'injuries', 'treatment_pause', 'triggered',
				(string) $scene['cause'], (string) $scene['state'],
				'Der Spieler wird behandelt; die medizinische Folge wurde nach Schweregrad bestimmt.',
				array('player_id' => (int) $player->id, 'player' => (string) $player->name,
					'chance_basis_points' => $chance, 'category' => (string) $scene['category'],
					'severity' => (int) $scene['severity']));
		}
		$match->tickerTreatmentState = '';
		$match->tickerTreatmentCategory = '';
		$match->tickerTreatmentCause = '';
		$match->tickerTreatmentMechanism = '';
		$match->tickerTreatmentBodyZone = '';
		$match->tickerTreatmentContactType = '';
		$match->tickerTreatmentImpactSeverity = 0;
		return true;
	}

	private function _applyMedicalContextToMatch(SimulationMatch $match, array $context) {
		$match->tickerTreatmentMechanism = (string) ($context['mechanism'] ?? '');
		$match->tickerTreatmentBodyZone = (string) ($context['body_zone'] ?? '');
		$match->tickerTreatmentContactType = (string) ($context['contact_type'] ?? '');
		$match->tickerTreatmentImpactSeverity = (int) ($context['impact_severity'] ?? 0);
	}

	/** Speichert nur sichtbare medizinische Szenen; reine negative Verletzungswuerfe bleiben bewusst unsichtbar. */
	private function _rememberMedicalEvent(SimulationMatch $match, SimulationPlayer $player, $category, $state,
			$cause, array $context) {
		$playerId = (int) $player->id;
		if ($playerId < 1) {
			return;
		}
		if (!isset($match->tickerMedicalHistoryByPlayer[$playerId])
				|| !is_array($match->tickerMedicalHistoryByPlayer[$playerId])) {
			$match->tickerMedicalHistoryByPlayer[$playerId] = array();
		}
		$match->tickerMedicalHistoryByPlayer[$playerId][] = array(
			'minute' => (int) $match->minute,
			'category' => (string) $category,
			'state' => (string) $state,
			'cause' => (string) $cause,
			'body_zone' => (string) ($context['body_zone'] ?? ''),
			'severity' => (int) ($context['impact_severity'] ?? 0),
		);
		$match->tickerMedicalHistoryByPlayer[$playerId] = array_slice(
			$match->tickerMedicalHistoryByPlayer[$playerId], -3
		);
	}

	/** @return array<int,array<string,mixed>> */
	private function _medicalHistoryForPlayer(SimulationMatch $match, SimulationPlayer $player) {
		$history = $match->tickerMedicalHistoryByPlayer[(int) $player->id] ?? array();
		return is_array($history) ? array_values($history) : array();
	}

	private function _weightedMedicalPick(array $weights, $fallback) {
		if (!count($weights)) {
			return (string) $fallback;
		}
		$picked = SimulationHelper::selectItemFromProbabilities($weights);
		return (string) ($picked !== null ? $picked : $fallback);
	}

	private function _medicalContextForTreatmentScene(SimulationMatch $match, SimulationPlayer $player, $cause,
			?SimulationPlayer $opponent = null, $severity = 45) {
		$cause = (string) $cause;
		$severity = max(1, min(100, (int) $severity));
		$mechanism = 'OVERLOAD';
		$bodyZone = 'THIGH';
		$contactType = 'NONE';
		$effectiveCause = $cause;

		if ($cause === 'head') {
			$mechanism = 'HEADER';
			$bodyZone = 'HEAD';
			$contactType = 'COLLISION';
		} elseif ($cause === 'collision') {
			$mechanism = 'COLLISION';
			$bodyZone = $this->_weightedMedicalPick(array('HEAD' => 16, 'SHOULDER' => 18, 'CHEST' => 14,
				'HIP' => 16, 'THIGH' => 18, 'BACK' => 10, 'ARM' => 8), 'THIGH');
			$contactType = 'COLLISION';
		} elseif ($cause === 'cramp') {
			$mechanism = 'OVERLOAD';
			$bodyZone = $this->_weightedMedicalPick(array('CALF' => 48, 'THIGH' => 42, 'GROIN' => 10), 'CALF');
			$contactType = 'NONE';
		} elseif ($cause === 'landing') {
			$mechanism = 'LANDING';
			$bodyZone = $this->_weightedMedicalPick(array('ANKLE' => 38, 'KNEE' => 34, 'SHOULDER' => 16,
				'BACK' => 8, 'FOOT' => 4), 'ANKLE');
			$contactType = 'FALL';
		} elseif ($cause === 'twist' || $cause === 'joint') {
			$mechanism = 'TWIST';
			$bodyZone = $this->_weightedMedicalPick(array('ANKLE' => 42, 'KNEE' => 38, 'GROIN' => 12,
				'FOOT' => 8), 'ANKLE');
			$contactType = 'LIGHT_CONTACT';
			$effectiveCause = $cause === 'joint' ? 'joint' : 'twist';
		} elseif ($cause === 'muscle' || $cause === 'sprint' || $cause === 'non_contact') {
			$mechanism = $cause === 'sprint' ? 'SPRINT' : 'NON_CONTACT';
			$bodyZone = $this->_weightedMedicalPick(array('THIGH' => 48, 'CALF' => 24, 'GROIN' => 16,
				'HEEL' => 8, 'BACK' => 4), 'THIGH');
			$contactType = 'NONE';
			$effectiveCause = $cause === 'sprint'
				? (SimulationHelper::getMagicNumber(1, 100) <= 30 ? 'non_contact' : 'muscle')
				: $cause;
		} elseif ($cause === 'shot') {
			$mechanism = 'SHOT_BLOCK';
			$bodyZone = $this->_weightedMedicalPick(array('FOOT' => 30, 'ANKLE' => 24, 'THIGH' => 22,
				'SHIN' => 16, 'HAND' => 8), 'FOOT');
			$contactType = 'LIGHT_CONTACT';
		} elseif ($cause === 'cross' || $cause === 'pass') {
			if ($severity >= 72) {
				$mechanism = 'LANDING';
				$bodyZone = $this->_weightedMedicalPick(array('ANKLE' => 34, 'KNEE' => 27,
					'FOOT' => 18, 'SHOULDER' => 12, 'BACK' => 9), 'ANKLE');
				$contactType = 'FALL';
				$effectiveCause = 'landing';
			} else {
				$mechanism = $severity >= 58 ? 'TWIST' : 'SPRINT';
				$bodyZone = $this->_weightedMedicalPick(array('THIGH' => 35, 'ANKLE' => 24, 'KNEE' => 18,
					'GROIN' => 14, 'FOOT' => 9), 'THIGH');
				$contactType = $mechanism === 'SPRINT' ? 'NONE' : 'LIGHT_CONTACT';
				if ($mechanism === 'TWIST') {
					$effectiveCause = in_array($bodyZone, array('KNEE', 'ANKLE', 'FOOT'), true) ? 'joint' : 'twist';
				} else {
					$effectiveCause = SimulationHelper::getMagicNumber(1, 100) <= 25 ? 'non_contact' : 'muscle';
				}
			}
		} else {
			$mechanism = 'TACKLE';
			$bodyZone = $this->_weightedMedicalPick(array('ANKLE' => 30, 'FOOT' => 20, 'KNEE' => 18,
				'SHIN' => 16, 'THIGH' => 12, 'HIP' => 4), 'ANKLE');
			$contactType = 'TACKLE';
			$effectiveCause = 'foul';
		}

		if ($cause === 'foul' && $severity >= 72) {
			$effectiveCause = 'hard_foul';
		}

		return array(
			'cause' => $effectiveCause,
			'mechanism' => $mechanism,
			'body_zone' => $bodyZone,
			'contact_type' => $contactType,
			'impact_severity' => $severity,
		);
	}

	private function _classifyTreatmentScene(SimulationMatch $match, SimulationPlayer $player, $cause,
			?SimulationPlayer $opponent = null) {
		$minute = max(1, (int) $match->minute);
		$freshness = max(0, min(100, (int) $player->strengthFreshness));
		$stamina = max(0, min(100, (int) $player->strengthStamina));
		$severity = SimulationHelper::getMagicNumber(1, 100);
		if ($minute >= 70) $severity += 5;
		if ($freshness < 45) $severity += 7;
		if ($stamina < 55) $severity += 4;
		if ($cause === 'foul') $severity += 6;
		if ($cause === 'sprint') $severity += 3;
		$severity = max(1, min(100, $severity));

		$effectiveCause = (string) $cause;
		if ($cause === 'sprint' && $minute >= 70 && ($freshness < 68 || SimulationHelper::getMagicNumber(1, 100) <= 45)) {
			$effectiveCause = 'cramp';
		} elseif ($cause === 'foul' && $opponent instanceof SimulationPlayer) {
			$roll = SimulationHelper::getMagicNumber(1, 100);
			if ($roll <= 5) {
				$effectiveCause = 'head';
			} elseif ($roll <= 31) {
				$effectiveCause = 'collision';
			}
		}
		$medicalContext = $this->_medicalContextForTreatmentScene($match, $player, $effectiveCause, $opponent, $severity);
		$effectiveCause = (string) ($medicalContext['cause'] ?? $effectiveCause);
		$mechanism = (string) ($medicalContext['mechanism'] ?? '');
		$bodyZone = (string) ($medicalContext['body_zone'] ?? '');

		$outcomeRoll = SimulationHelper::getMagicNumber(1, 100);
		$fitLimit = 74;
		if ($severity >= 72) $fitLimit -= 16;
		elseif ($severity >= 58) $fitLimit -= 8;
		if (in_array($effectiveCause, array('hard_foul', 'head'), true)) $fitLimit -= 8;
		if ($effectiveCause === 'cramp') $fitLimit -= 5;
		$fitLimit = max(48, min(78, $fitLimit));
		$tempLimit = min(92, $fitLimit + 14);
		$hurtLimit = min(97, $tempLimit + 6);

		$category = 'Behandlung_Entwarnung';
		$state = 'fit';
		$scheduleFollowUp = false;
		$subRecommended = false;
		if ($outcomeRoll <= $fitLimit) {
			$category = ($effectiveCause === 'head' && SimulationHelper::getMagicNumber(1, 100) <= 45)
				? 'Behandlung_Kopf' : 'Behandlung_Entwarnung';
			$state = 'fit';
		} elseif ($effectiveCause === 'head') {
			$category = 'Behandlung_Kopf';
			$state = 'head_check';
			$scheduleFollowUp = $outcomeRoll > $tempLimit || $severity >= 66;
		} elseif ($effectiveCause === 'cramp') {
			$category = 'Behandlung_Krampf';
			$state = 'temporary_discomfort';
			$scheduleFollowUp = $outcomeRoll > $tempLimit - 4;
		} elseif ($effectiveCause === 'hard_foul') {
			$category = 'Behandlung_nach_hartem_Foul';
			$state = $outcomeRoll > $tempLimit ? 'playing_hurt' : 'temporary_discomfort';
			$scheduleFollowUp = $state === 'playing_hurt';
		} elseif ($effectiveCause === 'collision' && $severity >= 42) {
			$category = 'Behandlung_Zusammenprall';
			$state = 'temporary_discomfort';
			$scheduleFollowUp = $outcomeRoll > $tempLimit;
		} elseif ($mechanism === 'LANDING') {
			$category = 'Behandlung_nach_Landung';
			$state = 'temporary_discomfort';
			$scheduleFollowUp = $outcomeRoll > $tempLimit;
		} elseif ($mechanism === 'TWIST') {
			$category = in_array($bodyZone, array('KNEE', 'ANKLE', 'FOOT'), true)
				? 'Behandlung_Gelenkproblem' : 'Behandlung_Verdrehung';
			$state = $outcomeRoll > $tempLimit ? 'playing_hurt' : 'temporary_discomfort';
			$scheduleFollowUp = $outcomeRoll > $fitLimit + 8;
		} elseif (in_array($effectiveCause, array('muscle', 'non_contact'), true)) {
			$category = $effectiveCause === 'non_contact'
				? 'Behandlung_ohne_Gegnerkontakt' : 'Behandlung_Muskelproblem';
			$state = $outcomeRoll > $tempLimit ? 'playing_hurt' : 'temporary_discomfort';
			$scheduleFollowUp = $outcomeRoll > $fitLimit + 6;
		} elseif ($outcomeRoll <= $tempLimit) {
			$category = SimulationHelper::getMagicNumber(1, 100) <= 45 ? 'Behandlungspause' : 'Behandlung_weiterspielen';
			$state = $category === 'Behandlungspause' ? 'pause' : 'temporary_discomfort';
			$scheduleFollowUp = $category !== 'Behandlungspause';
		} elseif ($outcomeRoll <= $hurtLimit) {
			$category = 'Behandlung_weiter_angeschlagen';
			$state = 'playing_hurt';
			$scheduleFollowUp = true;
		} else {
			$category = SimulationHelper::getMagicNumber(1, 100) <= 42
				? 'Behandlung_Belastungstest' : 'Behandlung_Wechsel_empfohlen';
			$state = 'sub_recommended';
			$subRecommended = true;
		}

		return array(
			'category' => $category,
			'state' => $state,
			'cause' => $effectiveCause,
			'severity' => $severity,
			'medical_context' => $medicalContext,
			'schedule_follow_up' => $scheduleFollowUp,
			'substitution_recommended' => $subRecommended,
		);
	}

	private function _medicalPrecautionSubstitutionMinute(SimulationMatch $match) {
		$minute = (int) $match->minute;
		if ($minute >= 40 && $minute <= 45) {
			return 46;
		}
		return min(120, $minute + 1);
	}

	private function _maybeEmitTreatmentFollowUp(SimulationMatch $match) {
		if (empty($match->tickerTreatmentFollowUps) || !is_array($match->tickerTreatmentFollowUps)) {
			return false;
		}
		$remaining = array();
		$emitted = false;
		foreach ($match->tickerTreatmentFollowUps as $followUp) {
			$dueMinute = (int) ($followUp['minute'] ?? 0);
			$player = isset($followUp['player']) ? $followUp['player'] : null;
			if ($dueMinute > (int) $match->minute || !($player instanceof SimulationPlayer)
					|| (int) $player->injured > 0) {
				$remaining[] = $followUp;
				continue;
			}
			if ($emitted) {
				$remaining[] = $followUp;
				continue;
			}
			$previousCause = (string) $match->tickerTreatmentCause;
			$previousState = (string) $match->tickerTreatmentState;
			$previousCategory = (string) $match->tickerTreatmentCategory;
			$previousMechanism = (string) $match->tickerTreatmentMechanism;
			$previousBodyZone = (string) $match->tickerTreatmentBodyZone;
			$previousContactType = (string) $match->tickerTreatmentContactType;
			$previousImpactSeverity = (int) $match->tickerTreatmentImpactSeverity;
			$cause = (string) ($followUp['cause'] ?? '');
			$oldState = (string) ($followUp['state'] ?? '');
			$medicalContext = (array) ($followUp['medical_context'] ?? array());
			$stateKey = (int) $player->id . ':' . $oldState;
			$lastSameState = (int) ($match->tickerTreatmentLastStateMinute[$stateKey] ?? -40);
			if ((int) $match->minute - $lastSameState < 16) {
				$remaining[] = $followUp;
				continue;
			}
			$match->tickerTreatmentLastStateMinute[$stateKey] = (int) $match->minute;
			$resolvedChance = $oldState === 'playing_hurt' ? 74 : 88;
			if ($oldState === 'head_check') $resolvedChance = 84;
			$resolved = SimulationHelper::getMagicNumber(1, 100) <= $resolvedChance;
			$category = $resolved ? 'Behandlung_Beschwerden_verschwunden'
				: ($oldState === 'playing_hurt' && SimulationHelper::getMagicNumber(1, 100) <= 65
					? 'Behandlung_Beschwerden_kehren_zurueck' : 'Behandlung_weiter_angeschlagen');
			$state = $resolved ? 'resolved' : 'playing_hurt';
			$match->tickerTreatmentCause = $cause;
			$match->tickerTreatmentState = $state;
			$match->tickerTreatmentCategory = $category;
			$this->_applyMedicalContextToMatch($match, $medicalContext);
			$this->_rememberMedicalEvent($match, $player, $category, $state, $cause, $medicalContext);
			if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
				StandardMatchEventService::recordSpecialEvent(
					$match,
					StandardMatchEventType::TREATMENT,
					$player->team,
					array('actor' => $player, 'injured' => $player),
					$state,
					array('treatment_cause' => $cause, 'treatment_state' => $state,
						'medical_mechanism' => (string) ($medicalContext['mechanism'] ?? ''),
						'body_zone' => (string) ($medicalContext['body_zone'] ?? ''),
						'contact_type' => (string) ($medicalContext['contact_type'] ?? ''),
						'impact_severity' => (int) ($medicalContext['impact_severity'] ?? 0),
						'continues_playing' => true, 'is_key_event' => false),
					false,
					false
				);
			}
			foreach ($this->_observers as $observer) {
				if (method_exists($observer, 'onTreatmentPause')) {
					$observer->onTreatmentPause($match, $player, $cause, null);
				}
			}
			$precautionSub = false;
			if (!$resolved && $category === 'Behandlung_Beschwerden_kehren_zurueck') {
				$precautionSub = SimulationHelper::getMagicNumber(1, 100) <= 82;
				if ($precautionSub) {
					SimulationHelper::createUnplannedSubstitutionForPlayer(
						$this->_medicalPrecautionSubstitutionMinute($match),
						$player
					);
				}
			}
			if (!$resolved && !$precautionSub && $oldState === 'playing_hurt'
					&& SimulationHelper::getMagicNumber(1, 100) <= 10) {
				$remaining[] = array(
					'minute' => (int) $match->minute + SimulationHelper::getMagicNumber(5, 10),
					'player' => $player,
					'cause' => $cause,
					'state' => 'playing_hurt',
					'medical_context' => $medicalContext,
				);
			}
			if (class_exists('MatchSimulationTraceService', false)) {
				MatchSimulationTraceService::record($match, 'injuries', 'treatment_follow_up', 'triggered',
					$cause, $state, 'Die vorherige Behandlung wurde erneut bewertet.',
					array('player_id' => (int) $player->id, 'player' => (string) $player->name,
						'category' => $category, 'resolved' => $resolved,
						'precaution_substitution_planned' => $precautionSub));
			}
			$match->tickerTreatmentCause = $previousCause;
			$match->tickerTreatmentState = $previousState;
			$match->tickerTreatmentCategory = $previousCategory;
			$match->tickerTreatmentMechanism = $previousMechanism;
			$match->tickerTreatmentBodyZone = $previousBodyZone;
			$match->tickerTreatmentContactType = $previousContactType;
			$match->tickerTreatmentImpactSeverity = $previousImpactSeverity;
			$emitted = true;
		}
		$match->tickerTreatmentFollowUps = $remaining;
		return $emitted;
	}

}
?>
