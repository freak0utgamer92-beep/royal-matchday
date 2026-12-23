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
 * Observer which creates match report texts for each event.
 *
 * @author Ingo Hofmann
 */
class MatchReportSimulationObserver implements ISimulationObserver {
	/** @var array<string, array<int, array<string,mixed>>> Content only. */
	private $_textRowsByAction;
	private $_websoccer;
	private $_db;

	function __construct(WebSoccer $websoccer, DbConnection $db, bool $readOnly = false) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
		if (!$readOnly && class_exists('CompetitionContextService')) {
			CompetitionContextService::ensureSpielTextContextColumns($db);
		}
		if (!$readOnly && class_exists('LivetickerBundledTextSeeder')) {
			LivetickerBundledTextSeeder::ensureActiveColumn($db);
		}
		// No seeding, weighting, selection history or usage queries in the observer.
		$this->_textRowsByAction = TickerV2Output::library($db);
	}
	private function _emitReport(SimulationMatch $match, array $weights, $fallbackType, $playerNames = null, $isHomeActive = TRUE, $focusPlayer = null) {
		return TickerV2Output::emit($this->_db,$match,$this->_textRowsByAction);
	}
	public function onTickerMinute(SimulationMatch $match) { return TickerV2MatchPhaseTracker::tick($this->_db,$match); }
	/**
	 * When weighted/fallback action has no DB texts, try a sensible parent type (e.g. Tor_mit_vorlage → Tor).
	 */




	public function onVarPenaltyWithdrawn(SimulationMatch $match, SimulationPlayer $fouled, SimulationPlayer $offender, $reason = 'foul') {
		return $this->onVarPenaltyDecision($match, $fouled, $offender, $reason, 'penalty_withdrawn', 'none');
	}

	public function onVarPenaltyReview(SimulationMatch $match, SimulationPlayer $fouled, SimulationPlayer $offender, $reason = 'foul') {
		TickerV2Output::decision($this->_db, $match, 'var_review', $fouled->team,
			array('actor'=>$fouled, 'fouled'=>$fouled, 'offender'=>$offender, 'opponent'=>$offender),
			'checking', array('var_reason'=>(string)$reason, 'var_stage'=>'review', 'is_key_event'=>true));
		return true;
	}

	public function onVarPenaltyDecision(SimulationMatch $match, SimulationPlayer $fouled, SimulationPlayer $offender,
			$reason = 'foul', $decision = 'penalty', $cardOutcome = 'none') {
		TickerV2Output::decision($this->_db, $match, 'var_review', $fouled->team,
			array('actor'=>$fouled, 'fouled'=>$fouled, 'offender'=>$offender, 'opponent'=>$offender),
			(string)$decision, array('var_reason'=>(string)$reason, 'var_decision'=>(string)$decision,
				'card_outcome'=>(string)$cardOutcome, 'is_key_event'=>true));
		return true;
	}

	private function _clearPreShotDuelContext(SimulationMatch $match) {
		$match->tickerPreShotDuel = FALSE;
		$match->tickerPreShotDuelWon = FALSE;
		$match->tickerPreShotDuelOpponent = '';
	}



	/**
	 * @see ISimulationObserver::onGoal()
	 */
	public function onGoal(SimulationMatch $match, SimulationPlayer $scorer, SimulationPlayer $goaly) {
		$this->_clearPreShotDuelContext($match);
		$this->_emitReport($match, array(), 'v2_event');
	}



	/**
	 * @see ISimulationObserver::onShootFailure()
	 */
	public function onShootFailure(SimulationMatch $match, SimulationPlayer $scorer, SimulationPlayer $goaly) {
		$this->_clearPreShotDuelContext($match);
		$match->tickerGoalyRushPendingGoal = FALSE;
		$this->_emitReport($match, array(), 'v2_event');
	}

	/**
	 * Provide extra attacker names for rebound templates ({sp3}/{sp4}),
	 * so legacy texts never fall back to goalkeeper names.
	 *
	 * @return array{0:string,1:string}
	 */

	/**
	 * @see ISimulationObserver::onAfterTackle()
	 */
	public function onAfterTackle(SimulationMatch $match, SimulationPlayer $winner, SimulationPlayer $looser) {
		$this->_emitReport($match, array(), 'v2_event');
	}

	public function onBallPassSuccess(SimulationMatch $match, SimulationPlayer $player) {
		$this->_emitReport($match, array(), 'v2_event');
	}

	/**
	 * @see ISimulationObserver::onBallPassFailure()
	 */
	public function onBallPassFailure(SimulationMatch $match, SimulationPlayer $player) {
		$this->_emitReport($match, array(), 'v2_event');
	}

	/**
	 * @see ISimulationObserver::onInjury()
	 */
	public function onInjury(SimulationMatch $match, SimulationPlayer $player, $numberOfMatches) {
		$category = (string) ($match->tickerTreatmentCategory ?? '');
		if ($category === '' || (strpos($category, 'Verletzung') !== 0
				&& strpos($category, 'Torwart_Verletzung') !== 0)) {
			$category = 'Verletzung';
		}
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::INJURY,
				$player->team,
				array('actor' => $player, 'injured' => $player),
				'injured',
				array('matches_out' => max(0, (int) $numberOfMatches), 'is_key_event' => true,
					'prior_medical_events' => array_values((array) ($match->tickerInjuryPriorMedicalEvents ?? array())),
					'prior_medical_event_count' => count((array) ($match->tickerInjuryPriorMedicalEvents ?? array())),
					'treatment_cause' => (string) ($match->tickerTreatmentCause ?? ''),
					'treatment_state' => (string) ($match->tickerTreatmentState ?? 'sub_required'),
				'substitution_required' => (string)($match->tickerTreatmentState ?? '') === 'sub_required',
					'medical_mechanism' => (string) ($match->tickerTreatmentMechanism ?? ''),
					'body_zone' => (string) ($match->tickerTreatmentBodyZone ?? ''),
					'contact_type' => (string) ($match->tickerTreatmentContactType ?? ''),
					'impact_severity' => (int) ($match->tickerTreatmentImpactSeverity ?? 0)),
				false,
				true
			);
		}
		$this->_emitReport($match, array(), 'v2_event');
	}

	public function onTreatmentPause(SimulationMatch $match, SimulationPlayer $player, $cause,
			?SimulationPlayer $opponent = null) {
		$category = (string) ($match->tickerTreatmentCategory ?? '');
		if ($category === '' || !$this->_isMedicalTickerCategory($category)) {
			$category = 'Behandlungspause';
		}
		$this->_emitReport(
			$match,
			array($category => 100),
			$category,
			array($player->name, $opponent instanceof SimulationPlayer ? $opponent->name : ''),
			(int) $player->team->id === (int) $match->homeTeam->id,
			$player
		);
	}

	private function _isMedicalTickerCategory($category) {
		$category = (string) $category;
		return $category === 'Behandlungspause'
			|| strpos($category, 'Behandlung_') === 0
			|| strpos($category, 'Torwart_Verletzung') === 0
			|| strpos($category, 'Torwart_Zusammenprall_') === 0
			|| strpos($category, 'Torwart_Kollision_') === 0
			|| strpos($category, 'Torwart_ohne_Kontakt_') === 0
			|| in_array($category, array(
				'Sprintduell_Muskelproblem',
				'Sprintduell_Umgeknickt',
				'Sprintduell_nach_Kontakt',
				'Sprintduell_Sturz',
				'Sprintduell_Beschwerden_Entwarnung',
			), true);
	}

	public function onSprintDuel(SimulationMatch $match, SimulationPlayer $attacker,
			SimulationPlayer $defender, $category) {
		$category = (string) $category;
		if ($category === '' || strpos($category, 'Sprintduell') !== 0) {
			$category = 'Sprintduell';
		}
		$this->_emitReport(
			$match,
			array($category => 100),
			$category,
			array($attacker->name, $defender->name),
			(int) $attacker->team->id === (int) $match->homeTeam->id,
			$attacker
		);
	}

	/**
	 * @see ISimulationObserver::onYellowCard()
	 */
	public function onYellowCard(SimulationMatch $match, SimulationPlayer $player) {
		$this->_emitReport($match, array(), 'v2_event');
	}

	/**
	 * @see ISimulationObserver::onRedCard()
	 */
	public function onRedCard(SimulationMatch $match, SimulationPlayer $player, $matchesBlocked) {
		$this->_emitReport($match, array(), 'v2_event');
	}

	public function onFoul(SimulationMatch $match, SimulationPlayer $offender, SimulationPlayer $fouled) {
		$this->_emitReport($match, array('Foul_ohne_Karte' => 100), 'Foul_ohne_Karte',
			array($offender->name, $fouled->name),
			($offender->team->id == $match->homeTeam->id), $offender);
	}

	public function onOffside(SimulationMatch $match, SimulationPlayer $passer,
			SimulationPlayer $target, SimulationPlayer $defender, $context) {
		$this->_emitReport($match, array(), 'v2_event');
	}

	/**
	 * @see ISimulationObserver::onPenaltyShoot()
	 */
	public function onPenaltyAward(SimulationMatch $match, SimulationPlayer $shooter, $fouled, $offender, $review='') {
		$roles=array('actor'=>$shooter,'shooter'=>$shooter);
		if($fouled instanceof SimulationPlayer)$roles['fouled']=$fouled;
		if($offender instanceof SimulationPlayer)$roles['offender']=$offender;
		$out=TickerV2Output::decision($this->_db,$match,'penalty',$shooter->team,$roles,'awarded',
			array('is_key_event'=>true,'ticker_v2_observation'=>true,'v21_physical_foul_branch'=>true,'penalty_review'=>$review));
		$match->v21PenaltyAwardEventId=(int)($out['event_id']??StandardMatchEventService::currentContext($match)['event_id']??0);
	}
	public function onPenaltyShoot(SimulationMatch $match, SimulationPlayer $player, SimulationPlayer $goaly, $successful) {
		$roles=array('actor'=>$player,'shooter'=>$player,'scorer'=>$player,'goalkeeper'=>$goaly,'goalie'=>$goaly);
		$flavor=(string)($match->tickerPenaltyFlavor??'');
		if(empty($match->isPenaltyShootout) && strpos($flavor,'var')!==0 && !$match->v21PenaltyAwardEventId)
			TickerV2Output::decision($this->_db,$match,'penalty',$player->team,$roles,'awarded',array('is_key_event'=>true));
		$outcome=$successful?'goal':(array('tw_haelt'=>'saved','wide'=>'wide','aluminium'=>'woodwork')[$flavor]??'missed');
		$shootout=!empty($match->isPenaltyShootout);
		TickerV2Output::decision($this->_db,$match,'penalty',$player->team,$roles,$outcome,
			array('penalty_flavor'=>$flavor,'is_key_event'=>true,'penalty_shootout'=>!empty($match->isPenaltyShootout),
				'shootout_attempt'=>$shootout?(int)$match->shootoutAttempt:null,
				'shootout_team_attempt'=>$shootout?((int)$player->team->id===(int)$match->homeTeam->id?$match->shootoutAttemptsHome:$match->shootoutAttemptsGuest):null,
				'shootout_score'=>$shootout?array('home'=>(int)$match->shootoutHomeGoals,'away'=>(int)$match->shootoutGuestGoals):null,
				'frame_part'=>(string)($match->tickerFramePart??''),'chance_quality'=>76,'v21_cause_event_id'=>$shootout?0:$match->v21PenaltyAwardEventId));
		$match->v21PenaltyAwardEventId=0;
	}

	public function onCorner(SimulationMatch $match, SimulationPlayer $concededByPlayer, SimulationPlayer $targetPlayer) {
		$attackTeam = $concededByPlayer->team;
		$defendTeam = SimulationHelper::getOpponentTeam($concededByPlayer, $match);
		$cornerGoaly = $match->tickerCornerGoalkeeper instanceof SimulationPlayer
			? $match->tickerCornerGoalkeeper
			: null;
		$cornerDefender = $match->tickerCornerDefender instanceof SimulationPlayer
			? $match->tickerCornerDefender
			: null;
		$outcome = (string) ($match->tickerCornerOutcome ?? 'wide');
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::CORNER,
				$concededByPlayer->team,
				array(
					'actor' => $concededByPlayer,
					'passer' => $concededByPlayer,
					'creator' => $concededByPlayer,
					'receiver' => $targetPlayer,
					'target' => $targetPlayer,
					'defender' => $cornerDefender,
					'opponent' => $cornerDefender,
					'goalkeeper' => $cornerGoaly,
					'goalie' => $cornerGoaly,
				),
				$outcome,
				array(
					'set_piece' => true,
					'progresses_attack' => $outcome === 'goal_delivery',
					'creates_chance' => in_array($outcome, array('goal_delivery', 'wide'), true),
					'shot_outcome' => $outcome,
					'is_key_event' => true,
				),
				true,
				$outcome !== 'goal_delivery' && empty($match->tickerSecondBallPending)
			);
		}
		if (!empty($match->tickerGoalyRushSetPiece) && strlen((string) $match->tickerGoalyRushName)) {
			$this->_emitReport($match, array('Torwart bei Standard vorne' => 100), 'Torwart bei Standard vorne',
				array($match->tickerGoalyRushName), ($concededByPlayer->team->id == $match->homeTeam->id), $targetPlayer);
			$match->tickerGoalyRushPendingGoal = TRUE;
		}
		if ($outcome === 'goal_delivery') {
			return;
		}
		$cornerGoalyName = $cornerGoaly instanceof SimulationPlayer ? (string) $cornerGoaly->name : '';
		$cornerDefenderName = $cornerDefender instanceof SimulationPlayer ? (string) $cornerDefender->name : '';
		$categoryMap = array(
			'cleared' => 'Ecke_Geklaert',
			'caught' => 'Ecke_Gefangen',
			'punched' => 'Ecke_Herausgefaustet',
			'intercepted' => 'Ecke_Abgefangen',
			'wide' => 'Ecke_Abschluss_Daneben',
		);
		$category = isset($categoryMap[$outcome]) ? $categoryMap[$outcome] : 'Ecke_kein_Tor';
		$actor = in_array($outcome, array('caught', 'punched'), true) ? $cornerGoaly : $cornerDefender;
		$this->_emitReport(
			$match,
			array($category => 100),
			$category,
			array($concededByPlayer->name, $targetPlayer->name, $cornerDefenderName, $cornerGoalyName),
			($concededByPlayer->team->id == $match->homeTeam->id),
			$actor instanceof SimulationPlayer ? $actor : $targetPlayer
		);
	}

	public function onQuickFreeKick(SimulationMatch $match, SimulationPlayer $player, SimulationPlayer $target) {
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::FREE_KICK,
				$player->team,
				array(
					'actor' => $player,
					'passer' => $player,
					'receiver' => $target,
					'target' => $target,
				),
				'quick_restart',
				array(
					'indirect' => true,
					'restart_style' => 'quick',
					'assist_type' => 'short_pass',
					'creates_chance' => false,
					'is_key_event' => false,
				),
				true,
				false
			);
		}
		$this->_emitReport(
			$match,
			array('Freistoss_Schnell_Ausgefuehrt' => 100),
			'Freistoss_Schnell_Ausgefuehrt',
			array($player->name, $target->name),
			($player->team->id == $match->homeTeam->id),
			$player
		);
	}

	public function onFreeKick(SimulationMatch $match, SimulationPlayer $player, SimulationPlayer $goaly, $successful) {
		$flavor = (string) ($match->tickerFreeKickFlavor ?? '');
		if (strpos($flavor, 'delivery_') === 0) {
			$outcome = substr($flavor, strlen('delivery_'));
			$target = $match->tickerFreeKickTarget instanceof SimulationPlayer
				? $match->tickerFreeKickTarget : null;
			$defender = $match->tickerFreeKickDefender instanceof SimulationPlayer
				? $match->tickerFreeKickDefender : null;
			if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
				StandardMatchEventService::recordSpecialEvent(
					$match,
					$outcome === 'offside' ? StandardMatchEventType::OFFSIDE : StandardMatchEventType::FREE_KICK,
					$player->team,
					array(
						'actor' => $outcome === 'offside' ? $target : $player,
						'passer' => $player,
						'receiver' => $target,
						'target' => $target,
						'defender' => $defender,
						'opponent' => $defender,
						'goalkeeper' => $goaly,
						'goalie' => $goaly,
					),
					$outcome,
					array(
						'free_kick_flavor' => $flavor,
						'indirect' => true,
						'assist_type' => 'indirect_free_kick',
						'shot_outcome' => $outcome,
						'offside_context' => $outcome === 'offside' ? 'free_kick' : '',
						'creates_chance' => false,
						'is_key_event' => true,
					),
					true,
					$outcome === 'offside' || empty($match->tickerSecondBallPending)
				);
			}
			$categoryMap = array(
				'cleared' => 'Freistoss_Hereingabe_Geklaert',
				'caught' => 'Freistoss_Hereingabe_Gefangen',
				'punched' => 'Freistoss_Hereingabe_Herausgefaustet',
				'intercepted' => 'Freistoss_Hereingabe_Abgefangen',
				'offside' => 'Abseits_Freistoss',
			);
			$category = isset($categoryMap[$outcome]) ? $categoryMap[$outcome] : 'Freistoss_daneben';
			$actor = $outcome === 'offside' ? $target
				: (in_array($outcome, array('caught', 'punched'), true) ? $goaly : $defender);
			$this->_emitReport(
				$match,
				array($category => 100),
				$category,
				array(
					$outcome === 'offside' && $target instanceof SimulationPlayer ? $target->name : $player->name,
					$outcome === 'offside' ? $player->name : ($target instanceof SimulationPlayer ? $target->name : ''),
					$defender instanceof SimulationPlayer ? $defender->name : '',
					$goaly->name,
				),
				($player->team->id == $match->homeTeam->id),
				$actor instanceof SimulationPlayer ? $actor : $player
			);
			return;
		}
		$isAssistFkGoal = (!empty($match->tickerFreeKickAssistGoal) && !empty($match->tickerFreeKickAssistScorer)
			&& $match->tickerFreeKickAssistScorer instanceof SimulationPlayer);
		$scorer = $isAssistFkGoal ? $match->tickerFreeKickAssistScorer : $player;
		$isGoalyScorer = ($scorer instanceof SimulationPlayer) && ($scorer->position == PLAYER_POSITION_GOALY || $scorer->mainPosition === 'T');
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::FREE_KICK,
				$player->team,
				array(
					'actor' => $player,
					'passer' => $isAssistFkGoal ? $player : null,
					'assist' => $isAssistFkGoal ? $player : null,
					'shooter' => $scorer,
					'scorer' => $scorer,
					'goalkeeper' => $goaly,
					'goalie' => $goaly,
				),
				$successful ? 'goal' : 'missed',
				array(
					'chance_quality' => $successful ? 58 : 34,
					'big_chance' => (bool) $successful,
					'inside_box' => (bool) $isAssistFkGoal,
					'free_kick_flavor' => (string) ($match->tickerFreeKickFlavor ?? ''),
					'frame_part' => (string) ($match->tickerFramePart ?? ''),
					'indirect' => (bool) $isAssistFkGoal,
					'assists_goal' => (bool) ($successful && $isAssistFkGoal),
					'assist_type' => $isAssistFkGoal ? 'indirect_free_kick' : '',
					'shot_outcome' => $successful ? 'goal' : (string) ($match->tickerFreeKickFlavor ?? 'missed'),
					'creates_chance' => true,
					'is_key_event' => true,
				),
				true,
				true
			);
		}

		$this->_emitReport($match, array(), 'v2_event');
	}

	/**
	 * @param SimulationPlayer|null $focusPlayer Spieler für Spielstil-Ticker
	 */

	/**
	 * Explains an actually quiet match phase without inventing a football action.
	 */
	public function onQuietPhase(SimulationMatch $match, SimulationTeam $team, $reason) {
		$this->onMatchPhase($match, $team, 'Spielphase_ruhig', 'quiet', $reason);
	}

	/**
	 * Explains a measured match-flow phase without inventing a football action.
	 */
	public function onMatchPhase(SimulationMatch $match, SimulationTeam $team, $category, $phase, $reason) {
		TickerV2MatchPhaseTracker::tick($this->_db, $match);
		$category = trim((string) $category);
		if ($category === '') {
			return;
		}
		if (class_exists('StandardMatchEventService') && class_exists('StandardMatchEventType')) {
			StandardMatchEventService::recordSpecialEvent(
				$match,
				StandardMatchEventType::MATCH_PHASE,
				$team,
				array('actor' => null),
				(string) $phase,
				array(
					'flow_phase' => (string) $phase,
					'quiet_reason' => (string) $reason,
					'phase_evidence' => true,
					'match_phase_type' => (string) $phase,
					'scene_category' => $category,
					'is_key_event' => false,
				),
				false,
				false
			);
		}
		if (class_exists('TickerV2Output')) {
			TickerV2Output::decision(
				$this->_db,
				$match,
				'match_phase',
				$team,
				array(),
				(string) $phase,
				array(
					'flow_phase' => (string) $phase,
					'quiet_reason' => (string) $reason,
					'phase_evidence' => true,
					'match_phase_type' => (string) $phase,
					'scene_category' => $category,
					'is_key_event' => false,
				)
			);
		}
	}


	/**
	 * @see ISimulationObserver::onAmbientMinuteChurn()
	 */
	public function onAmbientMinuteChurn(SimulationMatch $match, $eventCode, array $ctx = array()) {
		$this->_emitReport($match, array(), 'v2_event');
	}

	/**
	 * @see ISimulationObserver::onTacticalChange()
	 */
	public function onTacticalChange(SimulationMatch $match, SimulationTeam $team) {
		if ((int) ($match->tickerFormationChangedMinute ?? 0) === (int) $match->minute) return;
		$change=isset($match->tickerV2TacticalChange) && (int)$match->tickerV2TacticalChange['team_id']===(int)$team->id
			&& (int)$match->tickerV2TacticalChange['minute']===(int)$match->minute?$match->tickerV2TacticalChange:array();
		TickerV2Output::decision($this->_db,$match,'tactical_change',$team,array(),'changed',
			array('is_key_event'=>true,'tactical_change'=>$change));
	}

	public function onFormationChanged(SimulationMatch $match, SimulationTeam $team, $oldPreset, $newPreset, array $positionChanges = array()) {
		$change = array('team_id'=>(int)$team->id,'minute'=>(int)$match->minute,
			'before'=>array('formation_preset'=>$oldPreset),'after'=>array('formation_preset'=>$newPreset),
			'changed_fields'=>$oldPreset!==$newPreset?array('formation_preset'):array(),
			'position_changes'=>$positionChanges);
		if(isset($match->tickerV2TacticalChange) && (int)$match->tickerV2TacticalChange['team_id']===(int)$team->id
			&& (int)$match->tickerV2TacticalChange['minute']===(int)$match->minute) {
			$change=$match->tickerV2TacticalChange;
			$change['position_changes']=$positionChanges;
		}
		TickerV2Output::decision($this->_db,$match,'tactical_change',$team,array(),'formation_changed',
			array('is_key_event'=>true,'tactical_change'=>$change));
	}

	/**
	 * Mark an event as visible in the standard match event ledger.
	 */
	public static function markEventVisible(DbConnection $db, $matchId, $eventId, $reportId, $tickerCategory) {
		if (class_exists('StandardMatchEventLedgerService')) {
			StandardMatchEventLedgerService::markVisible($db, $matchId, $eventId, $reportId, $tickerCategory);
		}
	}

	/**
	 * Usage rotation helper query for global text distribution.
	 */
	public static function getGlobalMessageUsage(DbConnection $db) {
		$sql = "SELECT message_id,COUNT(*) AS usage_count,MAX(id) AS last_used FROM spiel_bericht WHERE message_id > 0 GROUP BY message_id"; if (method_exists($db, "queryRows")) return $db->queryRows($sql); $rows = []; if (isset($db->connection) && $db->connection instanceof mysqli) { $res = $db->connection->query($sql); if ($res instanceof mysqli_result) { while ($row = $res->fetch_array()) $rows[] = $row; $res->free(); } } return $rows; // old: return $db->queryRows('SELECT message_id,COUNT(*) AS usage_count,MAX(id) AS last_used FROM spiel_bericht WHERE message_id > 0 GROUP BY message_id');
	}
}
