<?php

/**
 * Coherent event and attack-chain context for the productive standard ticker.
 *
 * This service does not generate prose and does not activate Commentary V2.
 * It records what actually happened so the existing spiel_text templates can
 * use the correct participants and the match centre can explain a sequence.
 */
class StandardMatchEventService {
	const SCHEMA_VERSION = 4;
	/** The sole physical history view. Prose must never enter simulation feedback. */
	public static function physicalHistory(SimulationMatch $match) {
		if ($match->physicalEventHistory) return $match->physicalEventHistory;
		return array_values(array_filter((array)$match->standardEventHistory, function($event) {
			return empty($event['flags']['ticker_v2_observation'])
				&& !in_array($event['event_type'] ?? '', array('match_phase','tactical_observation'), true);
		}));
	}

	public static function initializeMatch(SimulationMatch $match, ?DbConnection $db = null) {
		self::loadSupportClasses();
		if (!is_array($match->standardEventHistory)) {
			$match->standardEventHistory = array();
		}
		if (!is_array($match->standardAttackEvents)) {
			$match->standardAttackEvents = array();
		}
		$match->standardEventSequence = max(0, (int) $match->standardEventSequence);
		$match->standardAttackSequence = max(0, (int) $match->standardAttackSequence);
		$match->standardSceneSequence = max(0, (int) $match->standardSceneSequence);
		$match->standardCurrentEvent = array();
		$homePlan = self::buildLiveMatchPlan($match->homeTeam, $match->guestTeam, $match);
		$guestPlan = self::buildLiveMatchPlan($match->guestTeam, $match->homeTeam, $match);
		$zoneHome = self::initialZoneControl($match);
		$homePlan['zone_control'] = $zoneHome;
		$guestPlan['zone_control'] = self::oppositeZoneControl($zoneHome);
		$match->standardMatchPlans = array('home' => $homePlan, 'guest' => $guestPlan);
		$match->standardLiveState = array(
			'zone_home' => $zoneHome,
			'attack_weights' => array(
				(int) $match->homeTeam->id => self::initialAttackWeights($match->homeTeam),
				(int) $match->guestTeam->id => self::initialAttackWeights($match->guestTeam),
			),
			'momentum' => array(
				(int) $match->homeTeam->id => 0.0,
				(int) $match->guestTeam->id => 0.0,
			),
			'turnover_streak' => array(
				(int) $match->homeTeam->id => 0,
				(int) $match->guestTeam->id => 0,
			),
			'last_minute' => max(0, (int) $match->minute),
		);
		$match->standardTeamMetrics = array(
			(int) $match->homeTeam->id => self::emptyMetrics(),
			(int) $match->guestTeam->id => self::emptyMetrics(),
		);
		if ($db && class_exists('StandardMatchEventLedgerService')) {
			StandardMatchEventLedgerService::attach($db, $match);
		}
		self::updatePhase($match, true);
	}

	/**
	 * Explicitly closes the active attack at a real match interruption.
	 * This is intentionally separate from prose generation.
	 */
	public static function recordBoundary(SimulationMatch $match, $reason) {
		$reason = preg_replace('/[^a-z0-9_]/i', '', (string) $reason);
		if ($reason === '') {
			$reason = 'interruption';
		}
		self::endAttack($match, $reason);
		if(in_array($reason,array('half_time','full_time','extra_time_half','extra_time_end','shootout_start'),true)) {
			$match->possessionPhaseState['active_id']=0;$match->possessionPhaseState['last_ball_event_id']=0;
			$match->possessionPhaseState['end_reason']=$reason;
		}
	}

	public static function calculateTempoBias(SimulationMatch $match) {
		if (!is_array($match->standardMatchPlans) || !count($match->standardMatchPlans)) {
			self::initializeMatch($match);
		}
		$home = isset($match->standardMatchPlans['home']) ? $match->standardMatchPlans['home'] : array();
		$guest = isset($match->standardMatchPlans['guest']) ? $match->standardMatchPlans['guest'] : array();
		$tempo = ((int) ($home['tempo'] ?? 50) + (int) ($guest['tempo'] ?? 50)) / 2;
		$risk = ((int) ($home['risk_level'] ?? 50) + (int) ($guest['risk_level'] ?? 50)) / 2;
		$scorePressure = ((int) $match->minute >= 70 && $match->homeTeam->getGoals() === $match->guestTeam->getGoals()) ? 2 : 0;
		// Structure determines almost all variation; football randomness stays small.
		return max(-8, min(8, (int) round(($tempo - 50) / 8 + ($risk - 50) / 12 + $scorePressure)));
	}

	public static function updatePhase(SimulationMatch $match, $force = false) {
		$minute = (int) $match->minute;
		if (!$force && (int) $match->standardPhaseLastMinute === $minute) {
			return (string) $match->standardCurrentPhase;
		}
		$holder = $match->getPlayerWithBall();
		$team = ($holder instanceof SimulationPlayer) ? $holder->team : null;
		$phase = 'ruhiger_spielaufbau';
		if ($team) {
			if ($minute >= 80 && $team->getGoals() < SimulationHelper::getOpponentTeam($holder, $match)->getGoals()) {
				$phase = 'schlussoffensive';
			} elseif ($minute >= 75 && $team->getGoals() > SimulationHelper::getOpponentTeam($holder, $match)->getGoals()) {
				$phase = 'ergebnisverwaltung';
			} elseif (!empty($team->counterattacks)) {
				$phase = 'konter';
			} elseif (self::pressingValue($team->pressAtt) >= 65 || self::pressingValue($team->pressMid) >= 65) {
				$phase = 'hohes_pressing';
			} elseif ((string) $team->tacticAtt === 'wings') {
				$phase = 'angriff_ueber_aussen';
			} elseif ((int) $team->offensive >= 65) {
				$phase = 'druckphase';
			} elseif ((int) $team->offensive <= 35) {
				$phase = 'tiefer_block';
			}
		}
		$match->standardCurrentPhase = $phase;
		$match->standardPhaseLastMinute = $minute;
		return $phase;
	}

	public static function recordPass(SimulationMatch $match, SimulationPlayer $passer, $receiver, $interceptor, $successful, $longBall = false,$startZone=null) {
		self::loadSupportClasses();
		$roles = array(
			'actor' => self::player($passer),
			'passer' => self::player($passer),
			'receiver' => self::player($receiver),
			'interceptor' => self::player($interceptor),
			'opponent' => self::player($interceptor),
		);
		$type = $successful
			? ($longBall ? StandardMatchEventType::LONG_PASS_COMPLETED : StandardMatchEventType::PASS_COMPLETED)
			: StandardMatchEventType::PASS_INTERCEPTED;
		$assistType = (string) ($match->tickerAssistType ?? '');
		$zoneRow = substr(strtoupper((string) $match->zone), 0, 1);
		$receiverMain = $receiver instanceof SimulationPlayer ? strtoupper((string) $receiver->mainPosition) : '';
		$keeperPath=null;
		if($receiver instanceof SimulationPlayer && $receiver->position===PLAYER_POSITION_GOALY) {
			$keeperPath=array('version'=>1,'source_zone'=>$startZone??(string)$match->previousZone,
				'intended_receiver_zone'=>'DM','zone_reference_team_id'=>(int)$passer->team->id,
				'passer_id'=>(int)$passer->id,'receiver_id'=>(int)$receiver->id,
				'outcome'=>$successful?'received':'intercepted','interceptor_id'=>$interceptor instanceof SimulationPlayer?(int)$interceptor->id:null,
				'resolved_ball_zone'=>(string)$match->zone,'distance_m'=>null,'trajectory_recorded'=>false,
				'data_gaps'=>array('continuous_ball_path_not_simulated','travel_duration_not_resolved','individual_interceptor_position_not_tracked'));
			if ($match->discretePassResolution && (int)$match->discretePassResolution['passer_id'] === (int)$passer->id
				&& (int)$match->discretePassResolution['receiver_id'] === (int)$receiver->id)
				$keeperPath = DiscretePassResolver::facts($match->discretePassResolution);
		}
		$createsChance = (bool) $successful && (
			self::isCrossAssistType($assistType)
			|| $assistType === 'goalkeeper_long_ball'
			|| $assistType === 'through_ball'
			|| ($assistType === 'long_ball' && $zoneRow === 'A')
			|| ($zoneRow === 'A' && in_array($receiverMain, array('ST', 'MS', 'LS', 'RS', 'LA', 'RA', 'OM'), true))
		);
		$event = self::record($match, $type,
			$passer->team, $roles, $successful ? 'completed' : 'intercepted', array(
				'progresses_attack' => (bool) $successful,
				'causes_turnover' => !$successful,
				'is_key_event' => !$successful || $longBall,
				'pass_kind' => $longBall ? 'long_ball' : 'normal',
				'pass_failure_reason' => !$successful ? ($longBall ? 'overhit' : 'inaccurate') : null,
				'start_zone'=>$startZone,'end_zone'=>(string)$match->zone,
				'zone_reference_team_id'=>(int)$passer->team->id,
				'assist_type' => $assistType,
				'ball_delivery'=>MatchBallDelivery::describe($assistType,$longBall),
				'keeper_pass_path'=>$keeperPath,
				'creates_chance' => $createsChance,
                // For an intercepted pass the ball-state snapshot must reflect
                // the passer's possession at the moment of the pass, not the
                // interceptor's immediate recovery. The chain reader uses this
                // to keep the event in the correct possession phase.
                'ball_state_override' => !$successful ? array(
                    'carrier_id' => (int)$passer->id,
                    'possession_team_id' => (int)$passer->team->id,
                ) : null,
			), false);
		$match->discretePassResolution = null;
		if (!$successful) {
			self::endAttack($match, 'interception');
		}
		return $event;
	}

	public static function recordDuel(SimulationMatch $match, SimulationPlayer $winner, SimulationPlayer $loser, $possessionChanged) {
		self::loadSupportClasses();
		if ((int) $winner->id < 1
				|| (int) $winner->id === (int) $loser->id
				|| (int) $winner->team->id === (int) $loser->team->id) {
			// Ein Spieler kann weder gegen sich selbst noch gegen einen Mitspieler
			// einen gegnerischen Zweikampf gewinnen.
			return array();
		}
		$roles = array(
			'actor' => self::player($winner),
			'winner' => self::player($winner),
			'opponent' => self::player($loser),
			'loser' => self::player($loser),
		);
		if($possessionChanged)PossessionPhaseService::assignment($match,$loser,$winner,'resolved_duel_control_change');
		return self::record($match, $possessionChanged ? StandardMatchEventType::DUEL_BALL_WON : StandardMatchEventType::DRIBBLE_COMPLETED,
			$winner->team, $roles, 'won', array(
				'event_zone_override'=>$possessionChanged?strtr(strtoupper((string)$match->zone),array('D'=>'A','A'=>'D','L'=>'R','R'=>'L')):(string)$match->zone,
				'starts_attack' => (bool) $possessionChanged,
				'progresses_attack' => !$possessionChanged,
				'possession_changed' => (bool) $possessionChanged,
				'is_key_event' => true,
			), $possessionChanged);
	}

	public static function recordShot(SimulationMatch $match, SimulationPlayer $shooter, $defender, $goalkeeper, $outcome, $chanceQuality) {
		self::loadSupportClasses();
		$sequence = self::sequenceRoles($match, $shooter);
		$originEventType = self::sequenceOriginEventType($match);
		$finishType = (string) ($match->tickerFinishType ?? '');
		if ($finishType === '' || $match->tickerOwnGoalPlayer instanceof SimulationPlayer) {
			$finishType = self::finishType($match, $shooter, $originEventType, $sequence);
		}
		$defenderRole = self::opponentPlayer($defender, $shooter->team);
		$goalkeeperRole = self::opponentPlayer($goalkeeper, $shooter->team);
		$ownGoalRole = ($outcome === 'goal' && $match->tickerOwnGoalPlayer instanceof SimulationPlayer)
			? self::player($match->tickerOwnGoalPlayer) : array();
		$roles = array(
			'actor' => count($ownGoalRole) ? $ownGoalRole : self::player($shooter),
			'shooter' => self::player($shooter),
			'scorer' => count($ownGoalRole) ? $ownGoalRole : self::player($shooter),
			'creator' => isset($sequence['creator']) ? $sequence['creator'] : array(),
			'assist' => isset($sequence['creator']) ? $sequence['creator'] : array(),
			'originator' => isset($sequence['originator']) ? $sequence['originator'] : array(),
			'defender' => $defenderRole,
			'opponent' => $defenderRole,
			'goalkeeper' => $goalkeeperRole,
			'goalie' => $goalkeeperRole,
		);
		$event = self::record($match, $outcome === 'goal' ? StandardMatchEventType::GOAL : StandardMatchEventType::SHOT, $shooter->team, $roles, $outcome, array(
			'score_update_pending' => $outcome === 'goal',
			'creates_chance' => true,
			'assists_goal' => $outcome === 'goal' && !empty($roles['assist']),
			'is_key_event' => true,
			'chance_quality' => max(0, min(100, (int) $chanceQuality)),
			'big_chance' => (int) $chanceQuality >= 61,
			'inside_box' => !empty($match->tickerShotInsideBox),
			'counterattack' => !empty($match->tickerShotCounter),
			'origin_event_type' => $originEventType,
			'target_goal_team_id'=>$goalkeeper instanceof SimulationPlayer?(int)$goalkeeper->team->id:null,
			'defender_action_zone'=>$outcome==='goal_line_clearance'?'own_goal_line':null,
			'clearance_location_evidence'=>$outcome==='goal_line_clearance'?'resolved_physical_outcome_not_tracked_run':null,
			'finish_type' => $finishType,
			'incoming_ball_delivery'=>MatchBallDelivery::incoming($match,$shooter),
			'shot_outcome' => (string) ($match->tickerShotOutcome ?? $outcome),
			'frame_part' => (string) ($match->tickerFramePart ?? ''),
			'goal_flavor' => (string) ($match->tickerGoalFlavor ?? ''),
			'shot_distance_m' => (int) ($match->tickerShotDistanceM ?? 0),
			'rebound_origin' => (string) ($match->tickerReboundOrigin ?? ''),
			'v21_cause_event_id' => !empty($match->tickerCornerGoal)
				? (int)(self::currentContext($match)['event_id']??0)
				: (!empty($match->tickerReboundActive) ? (int)$match->v21ReboundSourceEventId : 0),
			'direct_rebound_finish' => !empty($match->tickerReboundActive) && (int)$match->v21ReboundRecipientId===(int)$shooter->id && self::sequencePassCount($match,$shooter->team)===0,
			'combination_passes' => self::sequencePassCount($match, $shooter->team),
			'zone_switch' => !empty($match->tickerZoneSwitch),
			'after_trick' => !empty($match->tickerDribbleCreatedSpace),
			'attack_side' => self::sequenceAttackSide($match),
			'assist_type' => (string) ($match->tickerAssistType ?? ''),
			'var_decision' => (string) ($match->tickerVarGoalDecision ?? ''),
			'var_reason' => (string) ($match->tickerVarGoalReason ?? ''),
			'goal_line_decision' => (string) ($match->tickerGoalLineDecision ?? ''),
			'one_vs_one' => !empty($match->tickerOneVsOne),
		), false);
		self::endAttack($match, $outcome === 'goal' ? 'goal' : 'shot_' . preg_replace('/[^a-z0-9_]/i', '', (string) $outcome));
		return $event;
	}

	/**
	 * Fixes the physical finishing technique before goal/miss is resolved.
	 */
	public static function prepareShotFinishType(SimulationMatch $match, SimulationPlayer $shooter) {
		self::loadSupportClasses();
		$match->tickerFinishType = self::finishType(
			$match,
			$shooter,
			self::sequenceOriginEventType($match),
			self::sequenceRoles($match, $shooter)
		);
		return $match->tickerFinishType;
	}

	/**
	 * Records a real standard-ticker event without generating any prose.
	 *
	 * Role values may be SimulationPlayer instances or null. Text selection
	 * remains entirely in MatchReportSimulationObserver/spiel_text.
	 */
	public static function recordSpecialEvent(
			SimulationMatch $match,
			$type,
			SimulationTeam $team,
			array $rolePlayers = array(),
			$outcome = '',
			array $flags = array(),
			$newAttack = false,
			$endAfter = false) {
		self::loadSupportClasses();
		$roles = array();
		foreach ($rolePlayers as $role => $player) {
			$roles[(string) $role] = self::player($player);
		}
		if (!isset($roles['actor'])) {
			$roles['actor'] = array();
		}
		$event = self::record(
			$match,
			(string) $type,
			$team,
			$roles,
			(string) $outcome,
			$flags,
			(bool) $newAttack
		);
		if ($endAfter) {
			self::endAttack($match, self::endReasonForEvent($type, $outcome));
		}
		return $event;
	}

	public static function currentContext(SimulationMatch $match) {
		return is_array($match->standardCurrentEvent) ? $match->standardCurrentEvent : array();
	}

	public static function namesForCategory(SimulationMatch $match, $category, array $fallback = array()) {
		// Compatibility API; V2 binds directly from its immutable scene.
		return TickerV2ContentBinding::namesForEvent(self::currentContext($match), $category);
	}

	/**
	 * A multi-player ticker sentence is only safe when all named roles really
	 * belong to the computed event and their teams are logically compatible.
	 */
	public static function canRenderCategory(SimulationMatch $match, $category) {
		return TickerV2ContentBinding::allowsEvent(self::currentContext($match), $category);
	}

	public static function isCornerFollowupCategory($category) {
		return in_array((string) $category, array(
			'Parade_zur_Ecke',
			'Schussblock_zur_Ecke',
			'Flankenblock_zur_Ecke',
			'Sprintduell_Notklaerung_Ecke',
			'Freistoss_Mauer_Ecke',
			'Abfaelschung_zur_Ecke',
		), true);
	}

	public static function contextMatchesCategory(array $context, $category) {
		return TickerV2ContentBinding::contextMatchesCategory($context, $category);
	}

	public static function categoryRequiresExactContext($category) {
		$category = (string) $category;
		if (strpos($category, 'Formation_') === 0
				|| strpos($category, 'Taktik_') === 0
				|| strpos($category, 'Taktikaenderung_Wirkung_') === 0) {
			return true;
		}
		return in_array($category, array(
			'Ecke_Tor', 'Tor_mit_vorlage_Ecke', 'Tor_mit_vorlage_Flanke',
			'Tor_Einwurf', 'Tor_Konter', 'Tor_mit_vorlage_Konter',
			'Tor_Ballverlagerung', 'Tor_mit_vorlage_Ballverlagerung',
			'Tor_Fehlpass_Abwehr', 'Tor_Eigentor', 'Tor_eigene_Haelfte', 'Tor_Abpraller',
			'Tor_TW_Fehler', 'Tor_TW_Stellungsfehler',
			'Tor_Torlinientechnik', 'Tor_mit_vorlage_Torlinientechnik',
			'Tor_Freistoss_Idee',
			'VAR_Elfmeter_zurueckgenommen',
			'VAR_Handspiel_Pruefung', 'VAR_Handspiel_Kein_Elfmeter',
			'VAR_Handspiel_Elfmeter_Keine_Karte', 'VAR_Handspiel_Elfmeter_Gelb',
			'VAR_Handspiel_Elfmeter_GelbRot', 'VAR_Handspiel_Elfmeter_Rot',
			'VAR_Handspiel_Elfmeter_Zurueckgenommen',
			'VAR_Foul_Pruefung_Elfmeter', 'VAR_Foul_Kein_Elfmeter',
			'VAR_Foul_Elfmeter_Keine_Karte', 'VAR_Foul_Elfmeter_Gelb',
			'VAR_Foul_Elfmeter_GelbRot', 'VAR_Foul_Elfmeter_Rot',
			'VAR_Foul_Elfmeter_Zurueckgenommen',
			'Torschuss_kein_Tor_Torlinientechnik',
			'Torschuss_kein_Tor_Aluminium', 'Torschuss_daneben_Aluminium',
			'Torschuss_auf_Tor_Linie_geklaert',
			'Parade_zur_Ecke', 'Schussblock_zur_Ecke', 'Flankenblock_zur_Ecke',
			'Sprintduell_Notklaerung_Ecke', 'Freistoss_Mauer_Ecke', 'Abfaelschung_zur_Ecke',
			'Freistoss_Hereingabe_Geklaert', 'Freistoss_Hereingabe_Gefangen',
			'Freistoss_Hereingabe_Herausgefaustet', 'Freistoss_Hereingabe_Abgefangen',
			'Ecke_Geklaert', 'Ecke_Gefangen', 'Ecke_Herausgefaustet',
			'Ecke_Abgefangen', 'Ecke_Abschluss_Daneben',
			'Flanke_Geklaert', 'Flanke_Gefangen', 'Flanke_Herausgefaustet', 'Flanke_Abgefangen',
			'Abseits', 'Abseits_Steilpass', 'Abseits_Flanke', 'Abseits_Freistoss',
			'Abseits_nach_Ecke', 'Abseits_Kombination', 'Abseits_Konter',
			'Abseits_Behinderung', 'Abseits_Abpraller', 'Foul_ohne_Karte',
		), true);
	}

	public static function roleHelp() {
		return array(
			'Abseits' => array('sp1' => 'Spieler im Abseits', 'sp2' => 'Passgeber', 'sp3' => 'Verteidiger an der Abseitslinie', 'sp4' => 'Torwart'),
			'Abseits_Steilpass' => array('sp1' => 'zu früh gestarteter Zielspieler', 'sp2' => 'Passgeber', 'sp3' => 'Verteidiger an der Abseitslinie', 'sp4' => 'Torwart'),
			'Abseits_Flanke' => array('sp1' => 'Zielspieler im Abseits', 'sp2' => 'Flankengeber', 'sp3' => 'Verteidiger an der Abseitslinie', 'sp4' => 'Torwart'),
			'Abseits_Freistoss' => array('sp1' => 'Zielspieler im Abseits', 'sp2' => 'Freistoßschütze', 'sp3' => 'Verteidiger an der Abseitslinie', 'sp4' => 'Torwart'),
			'Abseits_nach_Ecke' => array('sp1' => 'Zielspieler im Abseits', 'sp2' => 'Passgeber nach der Ecke', 'sp3' => 'Verteidiger an der Abseitslinie', 'sp4' => 'Torwart'),
			'Abseits_Kombination' => array('sp1' => 'Zielspieler im Abseits', 'sp2' => 'letzter Passgeber', 'sp3' => 'Verteidiger an der Abseitslinie', 'sp4' => 'Torwart'),
			'Abseits_Konter' => array('sp1' => 'zu früh gestarteter Angreifer', 'sp2' => 'Passgeber im Konter', 'sp3' => 'Verteidiger an der Abseitslinie', 'sp4' => 'Torwart'),
			'Abseits_Behinderung' => array('sp1' => 'strafbar eingreifender Spieler', 'sp2' => 'Passgeber/Schütze', 'sp3' => 'Verteidiger', 'sp4' => 'behinderter Torwart'),
			'Abseits_Abpraller' => array('sp1' => 'Angreifer im Abseits', 'sp2' => 'ursprünglicher Schütze/Passgeber', 'sp3' => 'Verteidiger', 'sp4' => 'parierender Torwart'),
			'Foul_ohne_Karte' => array('sp1' => 'foulender Spieler', 'sp2' => 'gefoulter Spieler', 'sp3' => 'direkter Gegenspieler', 'sp4' => 'weiterer Verteidiger'),
			'VAR_Handspiel_Pruefung' => array('sp1' => 'Spieler, dessen mögliches Handspiel geprüft wird', 'sp2' => 'beteiligter Angreifer/Schütze', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Handspiel_Kein_Elfmeter' => array('sp1' => 'geprüfter Verteidiger', 'sp2' => 'beteiligter Angreifer', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Handspiel_Elfmeter_Keine_Karte' => array('sp1' => 'Handspiel-Verursacher', 'sp2' => 'beteiligter Angreifer', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Handspiel_Elfmeter_Gelb' => array('sp1' => 'Handspiel-Verursacher', 'sp2' => 'beteiligter Angreifer', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Handspiel_Elfmeter_GelbRot' => array('sp1' => 'bereits verwarnter Handspiel-Verursacher', 'sp2' => 'beteiligter Angreifer', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Handspiel_Elfmeter_Rot' => array('sp1' => 'Handspiel-Verursacher bei Tor-/Chancenverhinderung', 'sp2' => 'beteiligter Angreifer', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Handspiel_Elfmeter_Zurueckgenommen' => array('sp1' => 'zunächst beschuldigter Verteidiger', 'sp2' => 'beteiligter Angreifer', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Foul_Pruefung_Elfmeter' => array('sp1' => 'möglicher Foulspieler', 'sp2' => 'gefoulter/geprüfter Angreifer', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Foul_Kein_Elfmeter' => array('sp1' => 'geprüfter Verteidiger', 'sp2' => 'betroffener Angreifer', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Foul_Elfmeter_Keine_Karte' => array('sp1' => 'foulender Spieler', 'sp2' => 'gefoulter Spieler', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Foul_Elfmeter_Gelb' => array('sp1' => 'foulender Spieler', 'sp2' => 'gefoulter Spieler', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Foul_Elfmeter_GelbRot' => array('sp1' => 'bereits verwarnter Foulspieler', 'sp2' => 'gefoulter Spieler', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Foul_Elfmeter_Rot' => array('sp1' => 'rotwürdig foulender Spieler', 'sp2' => 'gefoulter Spieler', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'VAR_Foul_Elfmeter_Zurueckgenommen' => array('sp1' => 'zunächst beschuldigter Verteidiger', 'sp2' => 'betroffener Angreifer', 'sp3' => 'weiterer Beteiligter', 'sp4' => 'weiterer Gegenspieler'),
			'Freistoss_Hereingabe_Geklaert' => array('sp1' => 'Freistoßschütze', 'sp2' => 'Zielspieler', 'sp3' => 'klärender Verteidiger', 'sp4' => 'Torwart'),
			'Freistoss_Hereingabe_Gefangen' => array('sp1' => 'Freistoßschütze', 'sp2' => 'Zielspieler', 'sp3' => 'Verteidiger', 'sp4' => 'fangender Torwart'),
			'Parade_zur_Ecke' => array('sp1' => 'Torwart, der den Ball zur Ecke lenkt', 'sp2' => 'Schütze', 'sp3' => 'weiterer Verteidiger', 'sp4' => 'Ziel-/Anschluss-Spieler'),
			'Schussblock_zur_Ecke' => array('sp1' => 'blockender Verteidiger', 'sp2' => 'Schütze', 'sp3' => 'vorbereitender Spieler', 'sp4' => 'Torwart'),
			'Flankenblock_zur_Ecke' => array('sp1' => 'Flankengeber', 'sp2' => 'blockender Verteidiger/Torwart', 'sp3' => 'Zielspieler', 'sp4' => 'Torwart'),
			'Sprintduell_Notklaerung_Ecke' => array('sp1' => 'druckmachender Angreifer', 'sp2' => 'klärender Verteidiger', 'sp3' => 'Passgeber', 'sp4' => 'Torwart'),
			'Freistoss_Mauer_Ecke' => array('sp1' => 'Freistoßschütze', 'sp2' => 'Mauerspieler/Verteidiger', 'sp3' => 'Torwart', 'sp4' => 'Ziel-/Anschluss-Spieler'),
			'Abfaelschung_zur_Ecke' => array('sp1' => 'angreifender Spieler', 'sp2' => 'abfälschender Verteidiger', 'sp3' => 'Torwart', 'sp4' => 'Ziel-/Anschluss-Spieler'),
			'Ecke_Geklaert' => array('sp1' => 'Eckballschütze', 'sp2' => 'Zielspieler', 'sp3' => 'klärender Verteidiger', 'sp4' => 'Torwart'),
			'Ecke_Gefangen' => array('sp1' => 'Eckballschütze', 'sp2' => 'Zielspieler', 'sp3' => 'Verteidiger', 'sp4' => 'fangender Torwart'),
			'Flanke_Abgefangen' => array('sp1' => 'Flankengeber', 'sp2' => 'Zielspieler', 'sp3' => 'abfangender Verteidiger', 'sp4' => 'Torwart'),
			'Flanke_Gefangen' => array('sp1' => 'Flankengeber', 'sp2' => 'Zielspieler', 'sp3' => 'Verteidiger', 'sp4' => 'fangender Torwart'),
			'VAR_Elfmeter_zurueckgenommen' => array('sp1' => 'zunächst gefoulter Spieler', 'sp2' => 'beteiligter Verteidiger', 'sp3' => 'zunächst gefoulter Spieler', 'sp4' => 'beteiligter Verteidiger'),
			'Angriff_Ballgewinn_Eingeleitet' => array('sp1' => 'Ballgewinner', 'sp2' => 'Spieler mit Ballverlust', 'sp3' => 'erster Passempfänger', 'sp4' => 'weiterer Gegenspieler'),
			'Angriff_Pass_Abgefangen' => array('sp1' => 'Passgeber', 'sp2' => 'beabsichtigter Empfänger', 'sp3' => 'abfangender Gegenspieler', 'sp4' => 'weiterer Gegenspieler'),
			'Torwart_Auslaufen' => array('sp1' => 'Passgeber', 'sp2' => 'startender Angreifer', 'sp3' => 'herauslaufender Torwart', 'sp4' => 'absichernder Verteidiger'),
			'Torwart_Ball_abgelaufen' => array('sp1' => 'Passgeber', 'sp2' => 'startender Angreifer', 'sp3' => 'Torwart', 'sp4' => 'absichernder Verteidiger'),
			'Torwart_Klaerung' => array('sp1' => 'Passgeber', 'sp2' => 'startender Angreifer', 'sp3' => 'klärender Torwart', 'sp4' => 'absichernder Verteidiger'),
			'Einwurf_Sicher' => array('sp1' => 'Einwerfender', 'sp2' => 'Passempfänger', 'sp3' => 'direkter Gegenspieler', 'sp4' => 'Anschluss-Spieler'),
			'Einwurf_Schnell' => array('sp1' => 'Einwerfender', 'sp2' => 'Passempfänger', 'sp3' => 'direkter Gegenspieler', 'sp4' => 'Anschluss-Spieler'),
			'Einwurf_Lang' => array('sp1' => 'Einwerfender', 'sp2' => 'Zielspieler', 'sp3' => 'direkter Gegenspieler', 'sp4' => 'Anschluss-Spieler'),
			'Einwurf_Ballverlust' => array('sp1' => 'Einwerfender', 'sp2' => 'Zielspieler', 'sp3' => 'Ballgewinner des Gegners', 'sp4' => 'Anschluss-Spieler'),
			'Einwurf_Zweikampf_gewonnen' => array('sp1' => 'Einwerfender', 'sp2' => 'Zweikampfgewinner', 'sp3' => 'Zweikampfverlierer', 'sp4' => 'Anschluss-Spieler'),
			'Einwurf_Zweikampf_verloren' => array('sp1' => 'Einwerfender', 'sp2' => 'Zweikampfverlierer', 'sp3' => 'Zweikampfgewinner', 'sp4' => 'Anschluss-Spieler'),
			'Angriff_Abschluss_Gehalten' => array('sp1' => 'Angriffsauslöser', 'sp2' => 'Chancenvorbereiter', 'sp3' => 'Schütze', 'sp4' => 'Torwart'),
			'Angriff_Abschluss_Daneben' => array('sp1' => 'Angriffsauslöser', 'sp2' => 'Chancenvorbereiter', 'sp3' => 'Schütze', 'sp4' => 'Torwart'),
			'Angriff_Abschluss_Geblockt' => array('sp1' => 'Angriffsauslöser', 'sp2' => 'Chancenvorbereiter', 'sp3' => 'Schütze', 'sp4' => 'blockender Verteidiger'),
			'Angriff_Tor_Kombination' => array('sp1' => 'Angriffsauslöser', 'sp2' => 'Vorlagengeber', 'sp3' => 'Torschütze', 'sp4' => 'Torwart'),
			'Tor_mit_vorlage' => array('sp1' => 'Torschütze', 'sp2' => 'Vorlagengeber', 'sp3' => 'Torwart', 'sp4' => 'direkter Verteidiger'),
			'Tor_Einwurf' => array('sp1' => 'Torschütze', 'sp2' => 'Vorlagengeber/Einwerfender', 'sp3' => 'Torwart', 'sp4' => 'direkter Verteidiger'),
			'Tor_nach_Einwurf' => array('sp1' => 'Torschütze', 'sp2' => 'Vorlagengeber/Einwerfender', 'sp3' => 'Torwart', 'sp4' => 'direkter Verteidiger'),
			'Zweikampf_gewonnen' => array('sp1' => 'Zweikampfgewinner', 'sp2' => 'Zweikampfverlierer', 'sp3' => 'möglicher Anschluss-Spieler', 'sp4' => 'weiterer Gegenspieler'),
			'Zweikampf_verloren' => array('sp1' => 'Zweikampfverlierer', 'sp2' => 'Zweikampfgewinner', 'sp3' => 'möglicher Anschluss-Spieler', 'sp4' => 'weiterer Gegenspieler'),
		);
	}

	public static function storageColumnsAvailable(DbConnection $db) {
		static $ready = null;
		if ($ready !== null) {
			return $ready;
		}
		$ready = true;
		foreach (array('event_context', 'event_id', 'previous_event_id', 'next_event_id', 'parent_event_id', 'attack_id', 'scene_id', 'event_type', 'event_importance', 'chance_quality') as $column) {
			$result = @$db->connection->query("SHOW COLUMNS FROM `matchreport` LIKE '" . $db->connection->real_escape_string($column) . "'");
			if (!$result || (int) $result->num_rows < 1) {
				$ready = false;
			}
			if ($result) {
				$result->free();
			}
			if (!$ready) {
				break;
			}
		}
		return $ready;
	}

	/**
	 * Builds a scene-specific ticker sentence from the computed event. The
	 * database category still decides whether an event may be emitted; this
	 * method only makes the selected report reflect the actual zone, movement,
	 * player role, opponent role, tactic, attack type and match situation.
	 */
	public static function buildContextualTickerText(SimulationMatch $match, $messageType, array $fallbackNames = array()) {
		$event = self::currentContext($match);
		if (!$event || !self::contextMatchesCategory($event, $messageType)) {
			return '';
		}
		$type = (string) ($event['event_type'] ?? '');
		$roles = isset($event['roles']) && is_array($event['roles']) ? $event['roles'] : array();
		$scene = isset($event['scene_context']) && is_array($event['scene_context']) ? $event['scene_context'] : array();
		$name = function ($role, $fallbackIndex = -1) use ($roles, $fallbackNames) {
			$value = trim((string) ($roles[$role]['name'] ?? ''));
			if ($value === '' && $fallbackIndex >= 0) {
				$value = trim((string) ($fallbackNames[$fallbackIndex] ?? ''));
			}
			return $value;
		};
		$actor = $name('actor', 0);
		$passer = $name('passer', 0);
		$receiver = $name('receiver', 1);
		$interceptor = $name('interceptor', 2);
		$winner = $name('winner', 0);
		$loser = $name('loser', 1);
		$shooter = $name('shooter', 0);
		$creator = $name('creator', 1);
		$defender = $name('defender', 1);
		$goalkeeper = $name('goalkeeper', 1);
		$thrower = $name('thrower', 0);
		$support = $name('support', 3);
		$opponent = $name('opponent', 2);
		$teamName = trim((string) ($scene['team_name'] ?? ''));
		$zonePhrase = self::fineZonePhrase((string) ($scene['fine_zone'] ?? 'Zentrum'));
		$movement = self::movementText((string) ($scene['movement_reason'] ?? ''), $actor !== '' ? $actor : $passer);
		$family = (string) ($scene['tactical_family'] ?? 'balanced');
		$outcome = (string) ($event['outcome'] ?? '');
		$originEventType = (string) ($event['flags']['origin_event_type'] ?? '');
		$chanceQuality = (int) ($event['flags']['chance_quality'] ?? 0);

		if (in_array($type, array(StandardMatchEventType::PASS_COMPLETED, StandardMatchEventType::LONG_PASS_COMPLETED), true)
				&& $passer !== '' && $receiver !== '') {
			if ($family === 'counter') {
				return 'Nach dem Ballgewinn treibt ' . $passer . ' den Konter ' . $zonePhrase
					. ' an. ' . $receiver . ' startet sofort in den offenen Raum.';
			}
			if ($family === 'long_ball') {
				return $passer . ' schlägt einen langen Ball ' . $zonePhrase . '. '
					. $receiver . ' löst sich hinter der gegnerischen Linie und nimmt die Ablage auf.';
			}
			if ($family === 'overload') {
				return ($teamName !== '' ? $teamName : 'Die angreifende Mannschaft') . ' schafft ' . $zonePhrase
					. ' eine Überzahl. ' . $passer . ' und ' . $receiver . ' kombinieren sich dort auf engem Raum durch.';
			}
			if ($family === 'wing_play') {
				return $passer . ' öffnet das Spiel ' . $zonePhrase . '. ' . $receiver
					. ' hält die Breite und setzt die Aktion entlang der Seite fort.';
			}
			if ($family === 'centre_play') {
				return $passer . ' findet ' . $receiver . ' ' . $zonePhrase
					. '. Der zentrale Spieler dreht auf und sucht den vertikalen Weg zwischen den Linien.';
			}
			return $passer . ' bindet ' . $receiver . ' ' . $zonePhrase
				. ' ein. Mit dem kurzen Zuspiel setzt sich die Kombination fort.';
		}

		if ($type === StandardMatchEventType::PASS_INTERCEPTED && $passer !== '' && $interceptor !== '') {
			$target = $receiver !== '' ? ' ' . $receiver : ' einen Mitspieler';
			return $passer . ' sucht' . $target . ' ' . $zonePhrase . ', doch ' . $interceptor
				. ' verschiebt in die Ballzone, liest den Pass und geht dazwischen.';
		}

		if ($type === StandardMatchEventType::GOALKEEPER_SWEEP
				&& $passer !== '' && $receiver !== '' && $goalkeeper !== '') {
			$variants = $outcome === 'cleared'
				? array(
					$passer . ' schickt ' . $receiver . ' mit einem Ball hinter die letzte Linie. '
						. $goalkeeper . ' erkennt die Gefahr früh, sprintet aus seinem Strafraum und schlägt den Ball entschlossen ins Seitenaus.',
					$receiver . ' startet ' . $zonePhrase . ' in die Tiefe, doch ' . $goalkeeper
						. ' ist weit vor seinem Tor. Der Keeper kommt zuerst an den Pass von ' . $passer . ' und klärt kompromisslos.',
					'Der Steilpass von ' . $passer . ' öffnet kurz den Weg zum Tor. ' . $goalkeeper
						. ' verlässt rechtzeitig seine Linie und bereinigt die Szene mit einem langen Befreiungsschlag.',
				)
				: array(
					$passer . ' sucht den Lauf von ' . $receiver . ' hinter die Abwehr. ' . $goalkeeper
						. ' liest die Situation, kommt mutig aus seinem Tor und nimmt den Ball unmittelbar vor dem Angreifer auf.',
					$receiver . ' setzt zum Tiefenlauf an, aber ' . $goalkeeper . ' reagiert aufmerksam. '
						. 'Der Keeper läuft den Pass von ' . $passer . ' ab und sichert den Ball, bevor es gefährlich wird.',
					'Für einen Moment scheint ' . $receiver . ' frei durch zu sein. ' . $goalkeeper
						. ' verkürzt den Weg energisch und wirft sich auf das Zuspiel von ' . $passer . '.',
				);
			return self::contextVariant($match, 'goalkeeper_sweep:' . $outcome, $variants);
		}

		if ($type === StandardMatchEventType::THROW_IN && $thrower !== '' && $receiver !== '') {
			$opponentText = $opponent !== '' ? $opponent : 'sein Gegenspieler';
			$variantsByOutcome = array(
				'retained' => array(
					$thrower . ' führt den Einwurf ' . $zonePhrase . ' kontrolliert aus. ' . $receiver
						. ' löst sich kurz, nimmt den Ball sauber an und hält den Angriff am Leben.',
					$receiver . ' bietet sich an der Linie an. ' . $thrower
						. ' findet ihn mit einem sicheren Einwurf, anschließend wird der Ball unter Druck behauptet.',
				),
				'quick' => array(
					$thrower . ' wartet nicht auf die gegnerische Ordnung und wirft schnell auf ' . $receiver
						. ' ein. Der nimmt sofort Tempo auf und nutzt den freien Raum.',
					'Schnell ausgeführt: ' . $thrower . ' erkennt die Lücke, ' . $receiver
						. ' startet im richtigen Moment und setzt die Szene direkt fort.',
				),
				'long' => array(
					$thrower . ' nimmt Anlauf und schleudert den Einwurf weit in die Gefahrenzone. '
						. $receiver . ' geht unter Bedrängnis von ' . $opponentText . ' zum Ball.',
					'Der lange Einwurf von ' . $thrower . ' wird beinahe zu einer Flanke. ' . $receiver
						. ' verlängert die hohe Hereingabe, während die Abwehr um die Zuordnung kämpft.',
				),
				'duel_won' => array(
					$thrower . ' bringt den Ball auf ' . $receiver . '. Gegen ' . $opponentText
						. ' setzt sich der Zielspieler robust durch und sichert den zweiten Ball für seine Mannschaft.',
					'Nach dem Einwurf von ' . $thrower . ' entsteht sofort ein enger Zweikampf. '
						. $receiver . ' behauptet sich gegen ' . $opponentText . ' und kann die Aktion fortsetzen.',
				),
				'duel_lost' => array(
					$thrower . ' sucht ' . $receiver . ' mit dem Einwurf, doch ' . $opponentText
						. ' antizipiert die Ablage und gewinnt den Zweikampf an der Seitenlinie.',
					'Der Einwurf erreicht ' . $receiver . ' unter starkem Druck. ' . $opponentText
						. ' bleibt eng am Mann, setzt sich durch und erobert den Ball.',
				),
				'lost' => array(
					$thrower . ' findet mit dem Einwurf keine saubere Anschlusslösung. ' . $opponentText
						. ' geht dazwischen und leitet unmittelbar den Ballbesitzwechsel ein.',
					'Der Einwurf von ' . $thrower . ' gerät zu ungenau. ' . $receiver
						. ' kommt nicht an den Ball, weil ' . $opponentText . ' aufmerksam vor ihm klärt.',
				),
			);
			$variants = isset($variantsByOutcome[$outcome]) ? $variantsByOutcome[$outcome] : $variantsByOutcome['retained'];
			return self::contextVariant($match, 'throw_in:' . $outcome, $variants);
		}

		if ($type === StandardMatchEventType::DRIBBLE_COMPLETED && $winner !== '' && $loser !== '') {
			$lead = $movement !== '' ? $movement . ' ' : $winner . ' nimmt ' . $zonePhrase . ' Tempo auf. ';
			return $lead . $winner . ' stellt ' . $loser . ' zum direkten Duell, setzt sich durch und öffnet den nächsten Raum.';
		}

		if ($type === StandardMatchEventType::DUEL_BALL_WON && $winner !== '' && $loser !== '') {
			return $winner . ' rückt ' . $zonePhrase . ' aus der Ordnung, stellt ' . $loser
				. ' und gewinnt den Ball für seine Mannschaft.';
		}

		if (in_array($type, array(StandardMatchEventType::SHOT, StandardMatchEventType::GOAL), true) && $shooter !== '') {
			$setup = $family === 'distance_shot'
				? $shooter . ' besetzt den Rückraum und zieht aus der zweiten Reihe ab.'
				: $shooter . ' kommt ' . $zonePhrase . ' zum Abschluss.';
			if ($type === StandardMatchEventType::GOAL || $outcome === 'goal') {
				$keeperText = $goalkeeper !== '' ? ' ' . $goalkeeper . ' ist ohne Abwehrchance.' : '';
				$assistText = $creator !== '' ? ' nach der Vorbereitung von ' . $creator : '';
				if ($originEventType === StandardMatchEventType::THROW_IN) {
					return self::contextVariant($match, 'goal:throw_in', array(
						'Der Einwurf wird schnell verlängert und landet bei ' . $shooter . ' ' . $zonePhrase
							. '. Der Angreifer verarbeitet den Ball mit dem ersten Kontakt und trifft' . $assistText . '.',
						'Aus dem Einwurf entwickelt sich eine überraschend direkte Angriffskette. ' . $shooter
							. ' nutzt die ungeordnete Abwehr und schließt präzise zum Tor ab.' . $keeperText,
						'Die Defensive bekommt den langen Einwurf nicht aus der Gefahrenzone. ' . $shooter
							. ' reagiert auf den zweiten Ball am schnellsten und vollendet entschlossen.',
					));
				}
				if ($originEventType === StandardMatchEventType::CORNER) {
					return self::contextVariant($match, 'goal:corner', array(
						'Die Ecke fällt genau in die gefährliche Zone. ' . $shooter
							. ' löst sich von seinem Gegenspieler und bringt den Ball wuchtig im Tor unter.' . $keeperText,
						'Nach dem Eckball bleibt der zweite Ball im Strafraum. ' . $shooter
							. ' reagiert schneller als die Abwehr und trifft aus kurzer Distanz.',
						'Der Standard ist sauber vorbereitet: ' . $shooter . ' startet im richtigen Moment ein und verwertet die Hereingabe kompromisslos.',
					));
				}
				if ($family === 'counter' || !empty($event['flags']['counterattack'])) {
					return self::contextVariant($match, 'goal:counter', array(
						'Nach dem Ballgewinn geht es mit wenigen Kontakten nach vorne. ' . $shooter
							. ' stößt in den offenen Raum, bleibt im Abschluss ruhig und vollendet den Konter.',
						'Die gegnerische Restverteidigung ist unsortiert. ' . $shooter
							. ' trägt den schnellen Gegenstoß bis in die Abschlusszone und trifft' . $assistText . '.',
						'Ein vertikaler Umschaltmoment öffnet die gesamte Hälfte. ' . $shooter
							. ' nutzt das hohe Tempo und setzt den Ball an ' . ($goalkeeper !== '' ? $goalkeeper : 'dem Torwart') . ' vorbei ins Netz.',
					));
				}
				if ($family === 'wing_play') {
					return self::contextVariant($match, 'goal:wing', array(
						'Der Angriff wird konsequent über die Seite ausgespielt. ' . $shooter
							. ' besetzt im richtigen Moment die Abschlusszone und verwertet die Hereingabe.' . $keeperText,
						'Die Breite zieht die Abwehr auseinander, anschließend kommt der Ball scharf ins Zentrum. '
							. $shooter . ' läuft ein und vollendet mit einem direkten Abschluss.',
						'Über den Flügel entsteht der entscheidende Raum. ' . $shooter
							. ' setzt sich am letzten Gegenspieler vorbei und trifft aus spitzem Winkel.',
					));
				}
				if ($family === 'distance_shot') {
					return self::contextVariant($match, 'goal:distance', array(
						$shooter . ' wird im Rückraum nicht angegriffen und fasst sich ein Herz. Der Distanzschuss schlägt unhaltbar im Eck ein.',
						'Der zweite Ball springt vor die Füße von ' . $shooter
							. '. Ohne lange zu zögern zieht er aus der zweiten Reihe ab und trifft sehenswert.' . $keeperText,
						$shooter . ' erkennt die freie Schussbahn aus der Distanz. Der Ball fliegt mit viel Tempo durch die Abwehr und landet im Netz.',
					));
				}
				$qualityText = $chanceQuality >= 70 ? 'eine große Chance' : 'den kleinen freien Raum';
				return self::contextVariant($match, 'goal:' . $family, array(
					$shooter . ' erhält den Ball' . $assistText . ' ' . $zonePhrase
						. ', löst sich mit einer kurzen Bewegung und schiebt kontrolliert ins lange Eck.' . $keeperText,
					'Die Kombination öffnet ' . $qualityText . '. ' . $shooter
						. ' nimmt Maß und setzt den Abschluss präzise neben den Pfosten.',
					$shooter . ' behauptet den Ball ' . $zonePhrase
						. ' trotz engem Gegnerdruck. Mit dem nächsten Kontakt zieht er ab und trifft wuchtig unter die Latte.',
					'Ein kurzer Doppelpass bringt die Abwehr aus dem Tritt. ' . $shooter
						. ' steht plötzlich frei und lässt dem Torwart mit seinem platzierten Abschluss keine Chance.',
					$shooter . ' dreht sich in der Abschlusszone geschickt vom Gegenspieler weg. Der Schuss wird spät sichtbar und schlägt im Tor ein.',
					'Geduldig wird die Lücke vorbereitet, dann beschleunigt die Szene. ' . $shooter
						. ' kommt zum Abschluss und vollendet die Angriffskette konsequent.',
				));
			}
			if ($outcome === 'blocked' && $defender !== '') {
				return $setup . ' ' . $defender . ' sichert die Zone ab und wirft sich in die Schussbahn.';
			}
			if ($outcome === 'saved' && $goalkeeper !== '') {
				return $setup . ' ' . $goalkeeper . ' liest die Situation und hält den Ball.';
			}
			return $setup . ' Der Versuch verfehlt das Ziel.';
		}
		return '';
	}

	private static function buildSceneContext(
			SimulationMatch $match,
			SimulationTeam $team,
			array $roles,
			$type,
			$outcome,
			$attackType, $zoneOverride=null) {
		$zone = self::normalizeZoneCode((string) ($zoneOverride??$match->zone));
		$actor = self::firstScenePlayer($roles, array('actor', 'passer', 'winner', 'shooter', 'scorer'));
		$position = strtoupper((string) ($actor['position'] ?? ''));
		$startZone = self::typicalZoneForPosition($position);
		$family = self::tacticalFamily($team, $match, $type, $zone, $attackType);
		// Formation and tactics do not establish a movement or a penalty-box location.
		$movement = '';
		$fineZone = array('DL'=>'linker Defensivbereich','DM'=>'defensives Zentrum','DR'=>'rechter Defensivbereich',
			'ML'=>'linkes Mittelfeld','MM'=>'Zentrum','MR'=>'rechtes Mittelfeld',
			'AL'=>'linker Angriffsbereich','AM'=>'offensives Zentrum','AR'=>'rechter Angriffsbereich')[$zone]??'Zentrum';
		$sceneRoles = array();
		foreach ($roles as $role => $player) {
			if (!is_array($player) || empty($player['id'])) {
				continue;
			}
			$sceneRoles[(string) $role] = self::sceneRoleForKey((string) $role, (string) $type);
		}
		return array(
			'current_zone' => $zone,
			'location_evidence'=>'resolved_action_zone_not_individual_player_positions',
			'movement_evidence'=>'not_recorded',
			'fine_zone' => $fineZone,
			'zone_side' => self::zoneSide($zone),
			'start_zone' => $startZone,
			'movement_reason' => $movement,
			'tactical_family' => $family,
			'attack_type' => (string) $attackType,
			'situation' => self::sceneSituation($match, $type, $attackType),
			'team_name' => (string) $team->name,
			'team_tactic_mid' => (string) $team->tacticMid,
			'team_tactic_att' => (string) $team->tacticAtt,
			'roles' => $sceneRoles,
		);
	}

	private static function enrichSceneRoles(array $roles, array $scene, $type) {
		foreach ($roles as $role => $player) {
			if (!is_array($player) || empty($player['id'])) {
				continue;
			}
			$position = strtoupper((string) ($player['position'] ?? ''));
			$roles[$role]['formation_zone'] = self::typicalZoneForPosition($position);
			$roles[$role]['start_zone'] = null;
			$roles[$role]['current_zone'] = null;
			$roles[$role]['action_zone'] = (string) ($scene['current_zone'] ?? 'MM');
			$roles[$role]['location_evidence']='role_in_action_not_tracked_individual_position';
			$roles[$role]['fine_zone'] = null;
			$roles[$role]['scene_role'] = self::sceneRoleForKey((string) $role, (string) $type);
			$roles[$role]['movement_reason'] = null;
		}
		return $roles;
	}

	private static function firstScenePlayer(array $roles, array $keys) {
		foreach ($keys as $key) {
			if (!empty($roles[$key]) && is_array($roles[$key])) {
				return $roles[$key];
			}
		}
		return array();
	}

	private static function tacticalFamily(SimulationTeam $team, SimulationMatch $match, $type, $zone, $attackType) {
		if (in_array($type, array(StandardMatchEventType::SHOT, StandardMatchEventType::GOAL), true)
				&& substr($zone, 0, 1) === 'M') {
			return 'distance_shot';
		}
		if ($attackType === 'counter' || $team->counterattacks) {
			return 'counter';
		}
		if ($attackType === 'long_ball' || $team->longPasses || (string) $team->tacticMid === 'long_balls') {
			return 'long_ball';
		}
		if ((string) $team->tacticMid === 'overload') {
			return 'overload';
		}
		if ((string) $team->tacticAtt === 'wings'
				|| in_array((string) $team->tacticMid, array('wing_play', 'wide_play'), true)) {
			return 'wing_play';
		}
		if (in_array((string) $team->tacticAtt, array('center', 'center_play'), true)) {
			return 'centre_play';
		}
		if ((string) $team->tacticMid === 'short_passing') {
			return 'short_pass';
		}
		return 'balanced';
	}

	private static function typicalZoneForPosition($position) {
		$map = array(
			'LV' => 'DL', 'IV' => 'DM', 'RV' => 'DR',
			'DM' => 'DM', 'ZDM' => 'DM',
			'LM' => 'ML', 'ZM' => 'MM', 'RM' => 'MR',
			'OM' => 'AM', 'ZOM' => 'AM',
			'LA' => 'AL', 'LF' => 'AL', 'LS' => 'AL',
			'RA' => 'AR', 'RF' => 'AR', 'RS' => 'AR',
			'MS' => 'AM', 'ST' => 'AM',
			'T' => 'DM', 'TW' => 'DM', 'GK'=>'DM',
		);
		return isset($map[$position]) ? $map[$position] : 'MM';
	}

	private static function movementReason($position, $startZone, $currentZone, $family, $type) {
		if ($family === 'counter') {
			return 'counter_run';
		}
		$startSide = substr($startZone, 1, 1);
		$currentSide = substr($currentZone, 1, 1);
		if (in_array($position, array('LV', 'RV'), true) && substr($currentZone, 0, 1) === 'A') {
			return 'overlap';
		}
		if ($family === 'overload') {
			return 'overload_move';
		}
		if ($startSide !== 'M' && $currentSide !== 'M' && $startSide !== $currentSide) {
			return 'cross_field_run';
		}
		if ($startSide === 'M' && $currentSide !== 'M') {
			return 'drift_half_space';
		}
		if ($family === 'wing_play' && $currentSide !== 'M') {
			return 'hold_width';
		}
		if ($startZone !== $currentZone) {
			return 'support_run';
		}
		return 'holds_position';
	}

	private static function roleMovementReason($role, $position, $startZone, $currentZone, $defaultReason) {
		if (in_array($role, array('opponent', 'interceptor', 'defender', 'loser'), true)) {
			return $startZone !== $currentZone ? 'cover_shift' : 'direct_marking';
		}
		if (in_array($role, array('receiver', 'creator', 'assist'), true)) {
			return $startZone !== $currentZone ? 'support_run' : 'offers_support';
		}
		return $defaultReason !== '' ? $defaultReason : 'holds_position';
	}

	private static function fineZoneLabel($zone, $position, $family, $type) {
		$row = substr($zone, 0, 1);
		$side = substr($zone, 1, 1);
		$isWidePosition = in_array($position, array('LV', 'RV', 'LM', 'RM', 'LA', 'RA', 'LF', 'RF', 'LS', 'RS'), true);
		if (in_array($type, array(StandardMatchEventType::SHOT, StandardMatchEventType::GOAL), true) && $row === 'M') {
			return 'Rückraum';
		}
		if ($row === 'A' && $side === 'M') {
			return 'Strafraum';
		}
		if ($side === 'L') {
			return ($isWidePosition || $family === 'wing_play') ? 'linker Flügel' : 'linker Halbraum';
		}
		if ($side === 'R') {
			return ($isWidePosition || $family === 'wing_play') ? 'rechter Flügel' : 'rechter Halbraum';
		}
		if ($row === 'D') {
			return 'defensives Zentrum';
		}
		if ($row === 'A') {
			return 'offensives Zentrum';
		}
		return 'Zentrum';
	}

	private static function sceneSituation(SimulationMatch $match, $type, $attackType) {
		if (in_array($type, array(StandardMatchEventType::CORNER, StandardMatchEventType::FREE_KICK, StandardMatchEventType::PENALTY), true)) {
			return 'set_piece';
		}
		if ($type === StandardMatchEventType::THROW_IN) {
			return 'throw_in_restart';
		}
		if ($type === StandardMatchEventType::GOALKEEPER_SWEEP) {
			return 'goalkeeper_sweep';
		}
		if ($attackType === 'counter') {
			return 'transition';
		}
		if ((int) $match->minute >= 80) {
			return 'late_game';
		}
		return substr(self::normalizeZoneCode((string) $match->zone), 0, 1) === 'A' ? 'final_third' : 'open_play';
	}

	private static function sceneRoleForKey($role, $type) {
		$map = array(
			'actor' => 'ball_carrier',
			'passer' => 'distributor',
			'thrower' => 'throw_in_taker',
			'receiver' => 'receiver',
			'interceptor' => 'interceptor',
			'opponent' => 'direct_opponent',
			'winner' => $type === StandardMatchEventType::DRIBBLE_COMPLETED ? 'dribbler' : 'ball_winner',
			'loser' => 'beaten_player',
			'shooter' => 'finisher',
			'scorer' => 'finisher',
			'creator' => 'creator',
			'assist' => 'creator',
			'originator' => 'attack_originator',
			'defender' => 'covering_defender',
			'goalkeeper' => 'goalkeeper',
			'goalie' => 'goalkeeper',
			'support' => 'support_runner',
		);
		return isset($map[$role]) ? $map[$role] : $role;
	}

	private static function fineZonePhrase($fineZone) {
		$phrases = array(
			'linker Flügel' => 'auf dem linken Flügel',
			'rechter Flügel' => 'auf dem rechten Flügel',
			'linker Halbraum' => 'im linken Halbraum',
			'rechter Halbraum' => 'im rechten Halbraum',
			'defensives Zentrum' => 'im defensiven Zentrum',
			'offensives Zentrum' => 'im offensiven Zentrum',
			'Rückraum' => 'aus dem Rückraum',
			'Strafraum' => 'im Strafraum',
			'Zentrum' => 'im Zentrum',
		);
		return isset($phrases[$fineZone]) ? $phrases[$fineZone] : 'im Zentrum';
	}

	private static function contextVariant(SimulationMatch $match, $key, array $variants) {
		if (!count($variants)) {
			return '';
		}
		$event = self::currentContext($match);
		$seed = sprintf(
			'%d:%d:%d:%s',
			(int) $match->id,
			(int) $match->minute,
			(int) ($event['event_id'] ?? 0),
			(string) $key
		);
		$unsigned = sprintf('%u', crc32($seed));
		$index = (int) ((float) $unsigned % count($variants));
		return (string) $variants[$index];
	}

	private static function movementText($reason, $playerName) {
		if ($playerName === '') {
			return '';
		}
		$phrases = array(
			'counter_run' => $playerName . ' bricht nach dem Ballgewinn aus seiner Grundposition aus.',
			'overlap' => $playerName . ' schiebt weit nach vorne und überläuft auf der Außenseite.',
			'overload_move' => $playerName . ' rückt gezielt in die überladene Zone.',
			'cross_field_run' => $playerName . ' wechselt für diese Szene auf die ungewohnte Seite.',
			'drift_half_space' => $playerName . ' weicht aus dem Zentrum in den freien Halbraum aus.',
			'hold_width' => $playerName . ' bleibt breit und gibt der Aktion Raum.',
			'support_run' => $playerName . ' stößt aus seiner Grundposition in die nächste Linie.',
		);
		return isset($phrases[$reason]) ? $phrases[$reason] : '';
	}

	private static function record(SimulationMatch $match, $type, SimulationTeam $team, array $roles, $outcome, array $flags, $newAttack) {
		self::loadSupportClasses();
		$observational = !empty($flags['ticker_v2_observation'])
			|| in_array($type, array('match_phase','tactical_observation'), true);
		if ($observational) $flags['ticker_v2_observation'] = true;
		if(!empty($match->isPenaltyShootout) && !in_array($type,array('penalty','match_boundary','simulation_checkpoint'),true))
			throw new LogicException('Normal play cannot be recorded during a penalty shootout.');
		$flags['clock']=MatchClockService::snapshot($match);
		if($type==='match_boundary' && $outcome==='shootout_start') {
			$flags['clock']['period']='shootout';$flags['clock']['label']='Elfmeterschießen';
		}
		$incident=MatchIncidentService::context($match,$type,$roles);
		if($incident)$flags['decision_incident']=$incident;
		if($incident && $type==='foul' && !empty($incident['possession_context_event_id']))
			$flags['v21_cause_event_id']=(int)$incident['possession_context_event_id'];
		if($incident && $type==='free_kick') {
			// A restart belongs to its own whistle/review, never an older ball action.
			foreach(array_reverse($match->standardEventHistory) as $prior) {
				if(($prior['flags']['decision_incident']['incident_id']??null)!==$incident['incident_id'])continue;
				if($prior['event_type']==='foul' || ($prior['event_type']==='var_review' && $prior['outcome']!=='checking')) {
					$flags['v21_cause_event_id']=(int)$prior['event_id'];break;
				}
			}
		}
        if($incident && ($incident['action']??'')==='restart_distance_misconduct') {
			unset($roles['fouled'],$roles['opponent']);
		}
		if(in_array($type,array('yellow_card','second_yellow_card','red_card'),true))
			$flags['card_history']=MatchIncidentService::card($match,$type,$roles,(int)$match->standardEventSequence+1);
		$directPhysicalRoles=$roles;
		$nativeSpatial=($flags['physical_model']??'')==='discrete_pitch_v1';
		if (!$observational) {
			$match->standardCurrentPhase = $nativeSpatial?(!empty($flags['counterattack'])?'konter':'open_play'):self::phaseForTeam($match, $team);
			$match->standardPhaseLastMinute = (int) $match->minute;
		}
		$teamId = (int) $team->id;
		$attackStartReason = '';
		if (!$observational && ($newAttack || (int) $match->standardCurrentAttackTeamId !== $teamId || (int) $match->standardCurrentAttackId < 1)) {
			$match->standardAttackSequence++;
			$match->standardSceneSequence++;
			$match->standardCurrentAttackId = (int) $match->standardAttackSequence;
			$match->standardCurrentAttackTeamId = $teamId;
			$match->standardCurrentSceneId = (int) $match->standardSceneSequence;
			$match->standardAttackEvents = array();
			if ($newAttack && $type === StandardMatchEventType::DUEL_BALL_WON) {
				$attackStartReason = 'duel_win';
			} elseif ($type === StandardMatchEventType::PASS_INTERCEPTED) {
				$attackStartReason = 'possession';
			} elseif ($nativeSpatial?!empty($flags['counterattack']):(string) self::attackType($team, $match) === 'counter') {
				$attackStartReason = 'counter';
			} else {
				$attackStartReason = 'controlled_possession';
			}
			$match->standardCurrentAttackStartReason = $attackStartReason;
		}
		$match->standardEventSequence++;
		if (!$observational) $match->physicalEventSequence++;
		$previous = count($match->standardAttackEvents) ? end($match->standardAttackEvents) : array();
		$eventGroup = StandardMatchEventType::group($type);
		$importance = StandardMatchEventType::importance($type, $flags, $outcome);
		$live = $observational ? array() : self::updateLiveState($match, $team, $type, $outcome, $flags);
		$attackType = $nativeSpatial?(!empty($flags['counterattack'])?'counter':
            (in_array($type,array('corner','free_kick','indirect_free_kick','penalty'),true)?'set_piece':'possession')):self::attackType($team, $match);
		$sceneContext = self::buildSceneContext($match, $team, $roles, $type, $outcome, $attackType,$flags['event_zone_override']??null);
		if (!$observational) $roles = self::enrichSceneRoles($roles, $sceneContext, $type);
		$ball = $match->getPlayerWithBall();
		$previousBall = $match->getPreviousPlayerWithBall();
		$scoreBefore=array('home'=>(int)$match->homeTeam->getGoals(),'away'=>(int)$match->guestTeam->getGoals());
		$scoreAfter=$scoreBefore;
		// recordShot runs before DefaultSimulationObserver increments the score.
		if (!empty($flags['score_update_pending']) && $type === StandardMatchEventType::GOAL)
			$scoreAfter[$teamId === (int)$match->homeTeam->id ? 'home' : 'away']++;
		$event = array(
			'schema_version' => self::SCHEMA_VERSION,
			'event_id' => (int) $match->standardEventSequence,
			'physical_ordinal' => $observational ? null : (int)$match->physicalEventSequence,
			'previous_event_id' => isset($previous['event_id']) ? (int) $previous['event_id'] : 0,
			'next_event_id' => 0,
			'parent_event_id' => count($match->standardAttackEvents) ? (int) $match->standardAttackEvents[0]['event_id'] : 0,
			'attack_id' => (int) $match->standardCurrentAttackId,
			'chain_id' => (int) $match->standardCurrentAttackId,
			'scene_id' => (int) $match->standardCurrentSceneId,
			'event_type' => (string) $type,
			'event_group' => $eventGroup,
			'importance' => $importance,
			'minute' => (int) $match->minute,
			'match_snapshot' => array_merge(TickerSceneContext::snapshot($match), array(
				'score' => $scoreAfter, 'score_before' => $scoreBefore,
				'possession_team_id' => $ball instanceof SimulationPlayer ? (int)$ball->team->id : null,
				'previous_possession_team_id' => $previousBall instanceof SimulationPlayer ? (int)$previousBall->team->id : null)),
			'team_id' => $teamId,
			'zone' => (string) ($sceneContext['current_zone'] ?? $match->zone),
			'zone_reference_team_id'=>$flags['zone_reference_team_id']
				??($flags['decision_incident']['zone_reference_team_id']??$teamId),
			'fine_zone' => (string) ($sceneContext['fine_zone'] ?? ''),
			'phase' => (string) $match->standardCurrentPhase,
			'attack_type' => $attackType,
			'outcome' => (string) $outcome,
			'roles' => $roles,
			'scene_roles' => (array) ($sceneContext['roles'] ?? array()),
			'movement_reason' => (string) ($sceneContext['movement_reason'] ?? ''),
			'tactical_family' => (string) ($sceneContext['tactical_family'] ?? ''),
			'situation' => (string) ($sceneContext['situation'] ?? ''),
			'scene_context' => $sceneContext,
			'flags' => $flags,
			'attack_start_reason' => $attackStartReason !== '' ? $attackStartReason : (string) $match->standardCurrentAttackStartReason,
			'attack_end_reason' => self::endReasonForEvent($type, $outcome),
			'ball_state' => !empty($flags['ball_state_override'])
                ? array_merge(array(
                    'zone'=>$flags['physical_ball_zone']??(string)$match->zone,
                    'zone_reference'=>isset($flags['physical_ball_zone'])?'explicit_team':'current_possession_team',
                    'zone_reference_team_id'=>$flags['zone_reference_team_id']??($ball instanceof SimulationPlayer?(int)$ball->team->id:null)),
                    $flags['ball_state_override'])
                : array('carrier_id'=>$ball instanceof SimulationPlayer?(int)$ball->id:null,
				'possession_team_id'=>$ball instanceof SimulationPlayer?(int)$ball->team->id:null,
                'zone'=>$flags['physical_ball_zone']??(string)$match->zone,
                'zone_reference'=>isset($flags['physical_ball_zone'])?'explicit_team':'current_possession_team',
                'zone_reference_team_id'=>$flags['zone_reference_team_id']??($ball instanceof SimulationPlayer?(int)$ball->team->id:null)),
			'decision_checkpoint'=>array('cards'=>$match->cardEventHistory,'incident'=>$match->decisionIncident),
			'tactical_intent' => self::tacticalCauses($team, $match),
			'tactical_effects' => array(),
			'tactical_causes' => self::tacticalCauses($team, $match),
			'zone_control' => (int) ($live['zone_for_team'] ?? 50),
			'zone_snapshot' => (array) ($live['zone_snapshot'] ?? array()),
			'attack_zones_snapshot' => (array) ($live['attack_zones_snapshot'] ?? array()),
			'momentum_snapshot' => (array) ($live['momentum_snapshot'] ?? array()),
			'match_plan' => self::planForTeam($team, $match),
		);
		PossessionPhaseService::stamp($match,$event,$observational);
		// Commentary must not drain physical action receipts waiting for the next fact.
		if (!$observational) PhysicalActionAudit::stamp($match,$event);
		// Only explicit causal pointers and actual named event roles. No invented
		// 2D coordinates or numerical overloads from nominal lineup positions.
		if(!$observational) {
			$event['completed_contact_resolutions']=$match->pendingPhysicalContacts;
			$match->pendingPhysicalContacts=array();
			$event['ball_transitions']=$match->v21PendingBallTransitions;
			$event['ball_transition_audit']=array('dropped'=>$match->v21DroppedBallTransitions,
				'coverage'=>'assignments_since_previous_physical_record_not_action_reconstruction');
			$match->v21PendingBallTransitions=array();$match->v21DroppedBallTransitions=0;
			$event['spatial_scene']=isset($flags['physical_occupancy_snapshot'])
				?SpatialSceneContext::certifyOccupancy($match,$event,$flags['physical_occupancy_snapshot'])
				:SpatialSceneContext::observe($match,$event,$directPhysicalRoles);
		}
		if(!empty($match->v21PrematchDecision))$event['flags']['prematch_decision']=$match->v21PrematchDecision;
		$event['v21_cause_event_id']=(int)($flags['v21_cause_event_id']??0);
		if(!empty($flags['v21_restart_decision']))$event['v21_cause_event_id']=(int)($flags['decision_source_event_id']??0);
		if(!$observational && $type==='corner' && $outcome!=='deflected_for_corner' && $match->v21RestartCauseEventId>0)
			$event['v21_cause_event_id']=(int)$match->v21RestartCauseEventId;
		$event['v21_participants']=array();
		foreach($roles as $role=>$person)if(!empty($person['id'])) {
			$id=(int)$person['id'];
			if(!isset($event['v21_participants'][$id]))$event['v21_participants'][$id]=array('id'=>$id,'name'=>$person['name']??'',
				'team_id'=>(int)($person['team_id']??0),'position'=>$person['position']??'','roles'=>array(),
				'location_evidence'=>'event_zone_only_not_individual_coordinates');
			$event['v21_participants'][$id]['roles'][]=$role;
		}
		if (StandardMatchEventType::isShot($type)) {
			$match->tickerLastShotMinute = (int) $match->minute;
		}
		if (!$observational && $type !== StandardMatchEventType::MATCH_PHASE && $importance >= 58) {
			$match->tickerLastMajorEventMinute = (int) $match->minute;
		}
		if (!$event['parent_event_id']) {
			$event['parent_event_id'] = (int) $event['event_id'];
		}
		if (!$observational && count($match->standardAttackEvents)) {
			$lastIndex = count($match->standardAttackEvents) - 1;
			$match->standardAttackEvents[$lastIndex]['next_event_id'] = (int) $event['event_id'];
		}
		if (!$observational) self::updateMetrics($match, $team, $event);
		if (!$observational) MatchStoppageTimeService::observe($match,$event);
		$event['tactical_effects'] = self::measuredTacticalEffects($match, $team);
		// Blueprint stores the semantic scene alongside the legacy ledger event.
		// The existing text categories remain the renderer for now; no match result
		// or commentary selection changes merely because this context is recorded.
		if (class_exists('BlueprintLiveSceneService')) {
			$event['blueprint_scene'] = BlueprintLiveSceneService::enrich($match, $event);
		}
		if (!$observational) $match->standardAttackEvents[] = $event;
		MatchEditorialContext::ingest($match,$event);
		// Bounded checkpoints, not a recursively growing history in every row.
		if ((int)$event['event_id'] % 50 === 0 || $type === 'match_boundary')
			$event['editorial_checkpoint']=$match->matchEditorialState;
		$match->standardEventHistory[] = $event;
        if ($match->laboratoryEventObserver) ($match->laboratoryEventObserver)($event);
		$historyCap = function_exists('getConfig') ? (int) getConfig('sim_standard_event_history_cap', 1000) : 1000;
		$historyCap = max(300, min(3000, $historyCap));
		if (!$observational) {
			$match->physicalEventHistory[] = $event;
			if (count($match->physicalEventHistory) > $historyCap)
				$match->physicalEventHistory = array_slice($match->physicalEventHistory, -$historyCap);
		}
		if (count($match->standardEventHistory) > $historyCap) {
			$match->standardEventHistory = array_slice($match->standardEventHistory, -$historyCap);
		}
		$match->standardCurrentEvent = $event;
		if (class_exists('StandardMatchEventLedgerService')) {
			StandardMatchEventLedgerService::persist($match, $event);
		}
		return $event;
	}

	private static function endAttack(SimulationMatch $match, $reason) {
		$reason = substr((string) $reason, 0, 40);
		if (is_array($match->standardCurrentEvent) && count($match->standardCurrentEvent)) {
			$match->standardCurrentEvent['attack_end_reason'] = $reason;
		}
		$match->standardCurrentAttackTeamId = 0;
		$match->standardCurrentAttackId = 0;
		$match->standardCurrentSceneId = 0;
		$match->standardCurrentAttackStartReason = '';
		$match->standardAttackEvents = array();
	}

	private static function endReasonForEvent($type, $outcome) {
		if ($type === StandardMatchEventType::PASS_INTERCEPTED) {
			return 'interception';
		}
		if ($type === StandardMatchEventType::GOALKEEPER_SWEEP) {
			return 'goalkeeper_sweep';
		}
		if ($type === StandardMatchEventType::THROW_IN) {
			return 'throw_in_' . preg_replace('/[^a-z0-9_]/i', '', (string) $outcome);
		}
		if ($type === StandardMatchEventType::GOAL || (string) $outcome === 'goal') {
			return 'goal';
		}
		if ($type === StandardMatchEventType::SHOT) {
			return 'shot_' . preg_replace('/[^a-z0-9_]/i', '', (string) $outcome);
		}
		if ($type === StandardMatchEventType::FREE_KICK) {
			return 'free_kick_' . preg_replace('/[^a-z0-9_]/i', '', (string) $outcome);
		}
		if ($type === StandardMatchEventType::PENALTY) {
			return 'penalty_' . preg_replace('/[^a-z0-9_]/i', '', (string) $outcome);
		}
		if (in_array($type, array(
				StandardMatchEventType::YELLOW_CARD,
				StandardMatchEventType::SECOND_YELLOW_CARD,
				StandardMatchEventType::RED_CARD,
			), true)) {
			return 'card';
		}
		if ($type === StandardMatchEventType::INJURY) {
			return 'injury';
		}
		if ($type === StandardMatchEventType::CORNER) {
			return 'corner';
		}
		if ($type === StandardMatchEventType::TACTICAL_CHANGE) {
			return 'tactical_change';
		}
		return '';
	}

	private static function phaseForTeam(SimulationMatch $match, SimulationTeam $team) {
		$opponent = ($team === $match->homeTeam) ? $match->guestTeam : $match->homeTeam;
		if ((int) $match->minute >= 80 && $team->getGoals() < $opponent->getGoals()) {
			return 'schlussoffensive';
		}
		if ((int) $match->minute >= 75 && $team->getGoals() > $opponent->getGoals()) {
			return 'ergebnisverwaltung';
		}
		if (!empty($match->tickerShotCounter) || !empty($team->counterattacks)) {
			return 'konter';
		}
		if (self::pressingValue($team->pressAtt) >= 65 || self::pressingValue($team->pressMid) >= 65) {
			return 'hohes_pressing';
		}
		if ((string) $team->tacticAtt === 'wings') {
			return 'angriff_ueber_aussen';
		}
		if ((int) $team->offensive >= 65) {
			return 'druckphase';
		}
		if ((int) $team->offensive <= 35) {
			return 'tiefer_block';
		}
		return 'ruhiger_spielaufbau';
	}

	private static function sequenceRoles(SimulationMatch $match, SimulationPlayer $shooter) {
		$originator = array();
		$creator = array();
		if ((int) $match->standardCurrentAttackTeamId !== (int) $shooter->team->id) {
			return array('originator' => array(), 'creator' => array());
		}
		$attackEvents = array_values((array) $match->standardAttackEvents);
		foreach ($attackEvents as $event) {
			if ((int) ($event['team_id'] ?? 0) !== (int) $shooter->team->id) {
				continue;
			}
			if (!$originator
					&& !empty($event['roles']['actor'])
					&& (int) ($event['roles']['actor']['id'] ?? 0) !== (int) $shooter->id) {
				$originator = $event['roles']['actor'];
			}
		}
		for ($i = count($attackEvents) - 1; $i >= 0; $i--) {
			$event = $attackEvents[$i];
			if ((int) ($event['team_id'] ?? 0) !== (int) $shooter->team->id) continue;
			$type = (string) ($event['event_type'] ?? '');
			if (!in_array($type, array(StandardMatchEventType::PASS_COMPLETED, StandardMatchEventType::LONG_PASS_COMPLETED), true)) {
				continue;
			}
			if ((int) ($event['roles']['receiver']['id'] ?? 0) === (int) $shooter->id
					&& !empty($event['roles']['passer'])) {
				$creator = $event['roles']['passer'];
			}
			break;
		}
		if (!empty($creator['position'])
				&& in_array(strtoupper((string) $creator['position']), array('T', 'TW', 'GK'), true)
				&& (string) ($match->tickerAssistType ?? '') !== 'goalkeeper_long_ball') {
			$creator = array();
		}
		if (!empty($creator['position'])
				&& strtoupper((string) $creator['position']) === 'IV'
				&& (string) ($match->tickerAssistType ?? '') !== 'long_ball') {
			$creator = array();
		}
		if (!$creator && (string) ($match->tickerAssistType ?? '') !== '') {
			$previous = $match->getPreviousPlayerWithBall();
			if ($previous instanceof SimulationPlayer && (int) $previous->team->id === (int) $shooter->team->id
					&& (int) $previous->id !== (int) $shooter->id
					&& (strtoupper((string) $previous->mainPosition) !== 'IV'
						|| (string) ($match->tickerAssistType ?? '') === 'long_ball')
					&& ($previous->position != PLAYER_POSITION_GOALY
						|| (string) ($match->tickerAssistType ?? '') === 'goalkeeper_long_ball')) {
				$creator = self::player($previous);
			}
		}
		if (!empty($originator['id']) && !empty($creator['id'])
				&& (int) $originator['id'] === (int) $creator['id']) {
			// Für eine vierteilige Kette werden zwei echte, unterschiedliche
			// Stationen vor dem Schützen benötigt.
			$originator = array();
		}
		return array('originator' => $originator, 'creator' => $creator);
	}

	private static function sequenceOriginEventType(SimulationMatch $match) {
		$events = array_values((array) $match->standardAttackEvents);
		$maxActions = function_exists('getConfig') ? (int) getConfig('sim_standard_origin_max_actions', 0) : 0;
		$maxActions = max(0, min(6, $maxActions));
		foreach ($events as $index => $event) {
			$type = (string) ($event['event_type'] ?? '');
			if ($type === StandardMatchEventType::SECOND_BALL) {
				$secondBallOrigin = (string) ($event['flags']['origin_event_type'] ?? '');
				if (in_array($secondBallOrigin, array(
						StandardMatchEventType::CORNER,
						StandardMatchEventType::FREE_KICK,
					), true)) {
					$subsequentActions = count($events) - $index - 1;
					if ($subsequentActions <= $maxActions) {
						return $secondBallOrigin;
					}
					continue;
				}
			}
			if (in_array($type, array(
					StandardMatchEventType::THROW_IN,
					StandardMatchEventType::CORNER,
					StandardMatchEventType::FREE_KICK,
				), true)) {
				if ($type === StandardMatchEventType::THROW_IN
						&& (string) ($event['outcome'] ?? '') !== 'long'
						&& empty($event['flags']['creates_chance'])) {
					continue;
				}
				$subsequentActions = count($events) - $index - 1;
				if ($subsequentActions <= $maxActions) {
					return $type;
				}
			}
		}
		return '';
	}

	private static function finishType(
			SimulationMatch $match,
			SimulationPlayer $shooter,
			$originEventType,
			array $sequence) {
		if ($match->tickerOwnGoalPlayer instanceof SimulationPlayer) {
			return 'own_goal';
		}
		if ((string) $originEventType === StandardMatchEventType::THROW_IN) {
			return 'throw_in';
		}
		if ((string) $originEventType === StandardMatchEventType::CORNER) {
			// A corner several actions ago is not proof of an aerial ball NOW.
			$delivery=MatchBallDelivery::incoming($match,$shooter);
			if($delivery && $delivery['height']==='aerial')return 'header';
		}
		if (!empty($match->tickerShotCounter)) {
			return 'counter';
		}
		$hasCreator = !empty($sequence['creator']);
		$mainPosition = strtoupper((string) $shooter->mainPosition);
		$technique = max(1, min(99, (int) $shooter->strengthTech));
		if (self::isCrossAssistType((string) ($match->tickerAssistType ?? ''))) {
			$crossFinishRoll = SimulationHelper::getMagicNumber(1, 100);
			$delivery=MatchBallDelivery::incoming($match,$shooter);
			if(!$delivery || $delivery['height']!=='aerial')return 'placed';
			if ($crossFinishRoll <= 1) return 'bicycle_kick';
			if ($crossFinishRoll <= 2) return 'side_volley';
			if ($crossFinishRoll <= 22) return 'volley';
			if ($crossFinishRoll <= 78) {
				$delivery=MatchBallDelivery::incoming($match,$shooter);
				return $delivery && $delivery['height']==='aerial'?'header':'placed';
			}
			if ($crossFinishRoll <= 84) return 'body_finish';
			return 'placed';
		}
		$specialRoll = SimulationHelper::getMagicNumber(1, 1000);
		$specialWindow = max(35, min(150, 45 + ($technique - 45) * 2));
		if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
			// Technische/kreative Stile erhöhen nur die Versuchsrate. Ob der
			// Abschluss gelingt, entscheidet anschließend weiterhin die Schusslogik.
			$specialWindow += PlayerPlayingStyleService::behaviorAdjustPercent($shooter, 'attempt_dribble') * 2;
			$specialWindow = min(190, $specialWindow);
		}
		if (empty($match->tickerShotInsideBox)) {
			if ($specialRoll <= (int) round($specialWindow * 0.42)) {
				return SimulationHelper::getMagicNumber(1, 100) <= 62 ? 'knuckleball' : 'curled';
			}
			return 'distance';
		}
		if ($specialRoll <= $specialWindow) {
			$relative = (int) ceil($specialRoll * 100 / $specialWindow);
			$delivery=MatchBallDelivery::incoming($match,$shooter);
			if($relative<=6 && (!$delivery || $delivery['height']!=='aerial'))return 'placed';
			if ($relative <= 1 || ($hasCreator && $relative <= 4)) return 'bicycle_kick';
			if ($relative <= 3 || ($hasCreator && $relative <= 6)) return 'side_volley';
			if ($relative <= 20) return 'backheel';
			if ($relative <= 43) return 'outside_foot';
			if ($relative <= 47) return 'no_look';
			if ($relative <= 56) return 'body_finish';
			if ($relative <= 66) return 'toe_poke';
			if ($hasCreator && $relative <= 75) return 'rabona';
			if ($relative <= 82) return 'curled';
			if ($relative <= 88) return 'trick';
			if ($relative <= 94) return 'special_finish';
			return 'nutmeg_goalkeeper';
		}
		$roll = SimulationHelper::getMagicNumber(1, 100);
		$delivery=MatchBallDelivery::incoming($match,$shooter);
		if ($hasCreator && $roll <= 13 && $delivery && $delivery['height']==='aerial') {
			return 'volley';
		}
		if ($roll <= 9 && in_array($mainPosition, array('MS', 'ST', 'LS', 'RS', 'OM'), true)) {
			return 'lob';
		}
		if ($roll <= 43) {
			return 'power';
		}
		return 'placed';
	}

	private static function isCrossAssistType($assistType) {
		return in_array((string) $assistType, array(
			'cross', 'cross_high', 'cross_low', 'cutback', 'half_space_cross',
			'counter_cross', 'overlap_cross'
		), true);
	}

	private static function sequencePassCount(SimulationMatch $match, SimulationTeam $team) {
		$count = 0;
		foreach ((array) $match->standardAttackEvents as $event) {
			if ((int) ($event['team_id'] ?? 0) !== (int) $team->id) {
				continue;
			}
			if ((string) ($event['event_type'] ?? '') === StandardMatchEventType::PASS_COMPLETED) {
				$count++;
			}
		}
		return $count;
	}

	private static function sequenceAttackSide(SimulationMatch $match) {
		$counts = array('L' => 0, 'M' => 0, 'R' => 0);
		foreach ((array) $match->standardAttackEvents as $event) {
			$zone = strtoupper((string) ($event['zone'] ?? ''));
			$side = strlen($zone) > 1 ? substr($zone, 1, 1) : 'M';
			if (isset($counts[$side])) $counts[$side]++;
		}
		$lateralMax = max($counts['L'], $counts['R']);
		if ($lateralMax < 1) {
			$zone = strtoupper((string) $match->zone);
			$side = strlen($zone) > 1 ? substr($zone, 1, 1) : 'M';
			return isset($counts[$side]) ? $side : 'M';
		}
		$candidates = array();
		if ($counts['L'] === $lateralMax) $candidates[] = 'L';
		if ($counts['R'] === $lateralMax) $candidates[] = 'R';
		if (count($candidates) === 1) return $candidates[0];
		foreach (array_reverse((array) $match->standardAttackEvents) as $event) {
			$zone = strtoupper((string) ($event['zone'] ?? ''));
			$side = strlen($zone) > 1 ? substr($zone, 1, 1) : 'M';
			if (in_array($side, $candidates, true)) return $side;
		}
		return 'M';
	}

	private static function player($player) {
		if (!($player instanceof SimulationPlayer)) {
			return array();
		}
		$mark = method_exists($player, 'getMark') ? $player->getMark() : 0;
		return array(
			'id' => (int) $player->id,
			'name' => MatchPlayerName::clean($player->name),
			'team_id' => (int) $player->team->id,
			'position' => (string) ($player->position ?: $player->mainPosition),
			'mark' => $mark > 0 ? round($mark, 1) : null,
			'yellow_cards' => (int) ($player->yellowCards ?? 0),
			'injured' => !empty($player->injured),
			'goals' => (int) (method_exists($player, 'getGoals') ? $player->getGoals() : ($player->goals ?? 0)),
		);
	}

	private static function opponentPlayer($player, SimulationTeam $attackingTeam) {
		if (!($player instanceof SimulationPlayer)
				|| (int) $player->team->id === (int) $attackingTeam->id) {
			return array();
		}
		return self::player($player);
	}

	private static function roleHasTeam(array $roles, $key, $teamId) {
		return !empty($roles[$key]['id'])
			&& (int) ($roles[$key]['team_id'] ?? 0) === (int) $teamId;
	}

	private static function roleHasOpponentTeam(array $roles, $key, $teamId) {
		return !empty($roles[$key]['id'])
			&& (int) ($roles[$key]['team_id'] ?? 0) > 0
			&& (int) $roles[$key]['team_id'] !== (int) $teamId;
	}

	private static function rolesAreDistinct(array $roles, array $keys) {
		$ids = array();
		foreach ($keys as $key) {
			$id = (int) ($roles[$key]['id'] ?? 0);
			if ($id < 1 || isset($ids[$id])) {
				return false;
			}
			$ids[$id] = true;
		}
		return true;
	}

	private static function buildMatchPlan(SimulationTeam $team) {
		$press = (int) round((
			self::pressingValue($team->pressDef)
			+ self::pressingValue($team->pressMid)
			+ self::pressingValue($team->pressAtt)
		) / 3);
		return array(
			'formation' => self::formationLabel($team),
			// Persist the actual manager choices as well as their derived metrics.
			// The match centre must not present a hidden "style" as if it were a
			// separate instruction that the manager could select.
			'tactic_def' => (string) $team->tacticDef,
			'tactic_mid' => (string) $team->tacticMid,
			'tactic_att' => (string) $team->tacticAtt,
			'offensive' => max(0, min(100, (int) $team->offensive)),
			'build_up_style' => $team->longPasses ? 'long_ball' : ((string) $team->tacticMid === 'short_passing' ? 'short_pass' : 'balanced'),
			'defensive_line' => $press >= 65 ? 'high' : ($press <= 35 ? 'deep' : 'medium'),
			'width' => (string) $team->tacticAtt === 'wings' ? 'wide' : 'balanced',
			'width_value' => (string) $team->tacticAtt === 'wings' ? 75 : 50,
			'tempo' => max(20, min(80, 35 + (int) round($team->offensive * 0.35) + ($team->counterattacks ? 10 : 0))),
			'risk_level' => max(10, min(90, (int) $team->offensive + ($team->longPasses ? 5 : 0))),
			'pressing_intensity' => $press,
			'compactness' => max(20, min(85, 70 - abs(50 - (int) $team->offensive) / 2 + ($press <= 50 ? 5 : 0))),
			'transition_attack' => $team->counterattacks ? 'counter' : 'controlled',
			'transition_defence' => $press >= 65 ? 'counterpress' : 'regroup',
			'focus_side' => (string) $team->tacticAtt === 'wings' ? 'wings' : 'centre',
		);
	}

	/**
	 * Effective match plan at the current simulated minute. It preserves the
	 * manager's instructions but also reflects fatigue, score, cards and the
	 * current phase instead of showing kickoff values for the whole match.
	 */
	private static function buildLiveMatchPlan(SimulationTeam $team, SimulationTeam $opponent, SimulationMatch $match) {
		$plan = self::buildMatchPlan($team);
		$fitness = self::teamAverage($team, 'strengthFreshness', 50);
		$satisfaction = self::teamAverage($team, 'strengthSatisfaction', 50);
		$minute = max(0, (int) $match->minute);
		$goalDiff = (int) $team->getGoals() - (int) $opponent->getGoals();
		$chasing = $minute >= 55 && $goalDiff < 0;
		$protecting = $minute >= 70 && $goalDiff > 0;
		$cardPenalty = min(18, max(0, 11 - self::activePlayerCount($team)) * 9);
		$fatiguePenalty = max(0, (50 - $fitness) * .32);
		$morale = max(0, min(100, (int) $team->morale));
		$momentum = self::teamMomentum($match, $team);

		$plan['offensive'] = self::clampValue(
			$plan['offensive'] + ($chasing ? 12 : 0) - ($protecting ? 8 : 0) - $cardPenalty / 3 + $momentum / 8,
			10,
			92
		);
		$plan['pressing_intensity'] = self::clampValue(
			$plan['pressing_intensity'] - $fatiguePenalty - $cardPenalty / 2 + ($chasing ? 9 : 0) + $momentum / 10,
			10,
			92
		);
		$plan['tempo'] = self::clampValue(
			$plan['tempo'] - $fatiguePenalty / 2 + ($chasing ? 12 : 0) - ($protecting ? 7 : 0) + $momentum / 12,
			15,
			92
		);
		$plan['risk_level'] = self::clampValue(
			$plan['risk_level'] + ($chasing ? 15 : 0) - ($protecting ? 12 : 0) + $momentum / 10,
			8,
			95
		);
		$plan['compactness'] = self::clampValue(
			$plan['compactness'] + ($protecting ? 9 : 0) - ($chasing ? 5 : 0) - $cardPenalty / 3,
			20,
			90
		);
		$plan['fitness'] = (int) round($fitness);
		$plan['morale'] = (int) round(($morale + $satisfaction) / 2);
		$plan['momentum'] = (int) round($momentum);
		$plan['effective_minute'] = $minute;
		$plan['defensive_line'] = $plan['pressing_intensity'] >= 65
			? 'high' : ($plan['pressing_intensity'] <= 35 || $protecting ? 'deep' : 'medium');
		$plan['formation_layout'] = self::buildFormationLayout($team, $plan);
		return $plan;
	}

	private static function formationLabel(SimulationTeam $team) {
		$preset = trim((string) $team->formationPreset);
		$setup = trim((string) $team->setup);
		if ($preset !== '') {
			$clean = preg_replace('/^f/', '', $preset);
			$parts = explode('_', $clean, 2);
			$digits = preg_replace('/[^0-9]/', '', $parts[0]);
			if (strlen($digits) >= 3 && strlen($digits) <= 6) {
				return implode('-', str_split($digits));
			}
			return $preset;
		}
		if ($setup !== '') {
			$lines = array_values(array_filter(array_map('intval', explode('-', $setup))));
			return count($lines) ? implode('-', $lines) : $setup;
		}
		return '4-4-2';
	}

	private static function buildFormationLayout(SimulationTeam $team, array $plan) {
		$parts = array_map('intval', explode('-', (string) $team->setup));
		while (count($parts) < 6) {
			$parts[] = 0;
		}
		$parts = array_slice($parts, 0, 6);
		if (array_sum($parts) !== 10) {
			$parts = self::formationPartsFromPlayers($team);
		}

		$width = max(35, min(90, (int) ($plan['width_value'] ?? 50)));
		$lineShift = ($plan['defensive_line'] ?? 'medium') === 'high'
			? -8 : ((($plan['defensive_line'] ?? 'medium') === 'deep') ? 7 : 0);
		$attackShift = (int) round(((int) ($plan['offensive'] ?? 50) - 50) / 8);
		$layout = array(array('x' => 50, 'y' => 91, 'line' => 'goalkeeper'));
		$rows = array(
			array('count' => $parts[0], 'y' => 74 + $lineShift, 'line' => 'defence'),
			array('count' => $parts[1], 'y' => 62 + (int) round($lineShift * .7), 'line' => 'holding'),
			array('count' => $parts[2], 'y' => 49 + (int) round($lineShift * .45) - $attackShift, 'line' => 'midfield'),
			array('count' => $parts[3], 'y' => 35 - $attackShift, 'line' => 'attacking_midfield'),
			array('count' => $parts[4], 'y' => 20 - max(0, $attackShift), 'line' => 'striker'),
			array('count' => $parts[5], 'y' => 25 - max(0, $attackShift), 'line' => 'wide_forward'),
		);
		foreach ($rows as $row) {
			$count = max(0, (int) $row['count']);
			if ($count < 1) {
				continue;
			}
			$xs = self::rowCoordinates($count, $width, $row['line'] === 'wide_forward');
			foreach ($xs as $x) {
				$layout[] = array(
					'x' => max(6, min(94, (int) round($x))),
					'y' => max(7, min(88, (int) round($row['y']))),
					'line' => $row['line'],
				);
			}
		}
		return array_slice($layout, 0, 11);
	}

	private static function formationPartsFromPlayers(SimulationTeam $team) {
		$defenders = count((array) ($team->positionsAndPlayers[PLAYER_POSITION_DEFENCE] ?? array()));
		$midfielders = count((array) ($team->positionsAndPlayers[PLAYER_POSITION_MIDFIELD] ?? array()));
		$strikers = count((array) ($team->positionsAndPlayers[PLAYER_POSITION_STRIKER] ?? array()));
		$total = $defenders + $midfielders + $strikers;
		if ($total !== 10) {
			return array(4, 0, 4, 0, 2, 0);
		}
		return array($defenders, 0, $midfielders, 0, $strikers, 0);
	}

	private static function rowCoordinates($count, $widthValue, $forceWide) {
		if ($count <= 1) {
			return array(50);
		}
		$spread = $forceWide ? 82 : max(48, min(86, 44 + ($widthValue - 35) * .72));
		$left = (100 - $spread) / 2;
		$step = $spread / max(1, $count - 1);
		$out = array();
		for ($i = 0; $i < $count; $i++) {
			$out[] = $left + $step * $i;
		}
		return $out;
	}

	private static function planForTeam(SimulationTeam $team, SimulationMatch $match) {
		$key = ($team === $match->homeTeam) ? 'home' : 'guest';
		return isset($match->standardMatchPlans[$key]) && is_array($match->standardMatchPlans[$key])
			? $match->standardMatchPlans[$key] : array();
	}

	private static function attackType(SimulationTeam $team, SimulationMatch $match) {
		if (!empty($match->tickerShotCounter) || $team->counterattacks) {
			return 'counter';
		}
		if ($team->longPasses) {
			return 'long_ball';
		}
		if ((string) $team->tacticAtt === 'wings') {
			return 'wing_attack';
		}
		return 'positional_attack';
	}

	private static function tacticalCauses(SimulationTeam $team, SimulationMatch $match) {
		$causes = array();
		if ($team->longPasses) { $causes[] = 'long_balls'; }
		if ($team->counterattacks) { $causes[] = 'counterattack'; }
		if ((string) $team->tacticAtt === 'wings') { $causes[] = 'wide_attack'; }
		if (self::pressingValue($team->pressAtt) >= 65) { $causes[] = 'high_press'; }
		if ((int) $team->offensive >= 65) { $causes[] = 'high_risk'; }
		if ((int) $match->minute >= 80 && $team->getGoals() < ($team === $match->homeTeam ? $match->guestTeam : $match->homeTeam)->getGoals()) {
			$causes[] = 'late_chase';
		}
		return $causes;
	}

	private static function emptyMetrics() {
		return array(
			'events' => 0,
			'pass_completed' => 0,
			'pass_failed' => 0,
			'duel_wins' => 0,
			'high_regains' => 0,
			'shots' => 0,
			'big_chances' => 0,
			'counter_events' => 0,
			'zones' => array(),
			'recent' => array(),
		);
	}

	private static function updateMetrics(SimulationMatch $match, SimulationTeam $team, array $event) {
		$teamId = (int) $team->id;
		if (!isset($match->standardTeamMetrics[$teamId]) || !is_array($match->standardTeamMetrics[$teamId])) {
			$match->standardTeamMetrics[$teamId] = self::emptyMetrics();
		}
		$m = $match->standardTeamMetrics[$teamId];
		$type = (string) ($event['event_type'] ?? '');
		$m['events']++;
		if ($type === StandardMatchEventType::PASS_COMPLETED || $type === StandardMatchEventType::LONG_PASS_COMPLETED) {
			$m['pass_completed']++;
		} elseif ($type === StandardMatchEventType::PASS_INTERCEPTED) {
			$m['pass_failed']++;
		} elseif ($type === StandardMatchEventType::DUEL_BALL_WON) {
			$m['duel_wins']++;
			if (strpos((string) ($event['zone'] ?? ''), 'A') === 0) {
				$m['high_regains']++;
			}
		}
		if (StandardMatchEventType::isShot($type)) {
			$m['shots']++;
			if (!empty($event['flags']['big_chance'])) {
				$m['big_chances']++;
			}
		}
		if ((string) ($event['attack_type'] ?? '') === 'counter') {
			$m['counter_events']++;
		}
		$zone = strtoupper((string) ($event['zone'] ?? 'MM'));
		$m['zones'][$zone] = (int) ($m['zones'][$zone] ?? 0) + 1;
		$m['recent'][] = array(
			'minute' => (int) ($event['minute'] ?? 0),
			'type' => $type,
			'zone' => $zone,
			'attack_type' => (string) ($event['attack_type'] ?? ''),
			'outcome' => (string) ($event['outcome'] ?? ''),
		);
		$cutoff = (int) ($event['minute'] ?? 0) - 15;
		$m['recent'] = array_values(array_filter($m['recent'], function ($row) use ($cutoff) {
			return (int) ($row['minute'] ?? 0) >= $cutoff;
		}));
		$match->standardTeamMetrics[$teamId] = $m;
	}

	/**
	 * Describes only effects that are measurable in computed actions.
	 * Tactical intent is stored separately and never presented as proof.
	 */
	private static function measuredTacticalEffects(SimulationMatch $match, SimulationTeam $team) {
		$teamId = (int) $team->id;
		$m = isset($match->standardTeamMetrics[$teamId]) ? $match->standardTeamMetrics[$teamId] : self::emptyMetrics();
		$effects = array();
		$recentHighRegains = 0;
		$recentCounterEvents = 0;
		$recentPassOk = 0;
		$recentPassFail = 0;
		foreach ((array) ($m['recent'] ?? array()) as $row) {
			if ((string) ($row['type'] ?? '') === StandardMatchEventType::DUEL_BALL_WON
					&& strpos((string) ($row['zone'] ?? ''), 'A') === 0) {
				$recentHighRegains++;
			}
			if ((string) ($row['attack_type'] ?? '') === 'counter') {
				$recentCounterEvents++;
			}
			if (in_array((string) ($row['type'] ?? ''), array(StandardMatchEventType::PASS_COMPLETED, StandardMatchEventType::LONG_PASS_COMPLETED), true)) {
				$recentPassOk++;
			} elseif ((string) ($row['type'] ?? '') === StandardMatchEventType::PASS_INTERCEPTED) {
				$recentPassFail++;
			}
		}
		if ($recentHighRegains >= 3) {
			$effects[] = 'high_press_effective';
		}
		if ($recentCounterEvents >= 3) {
			$effects[] = 'counterattacks_effective';
		}
		$recentPassTotal = $recentPassOk + $recentPassFail;
		if ($recentPassTotal >= 8 && ($recentPassOk / $recentPassTotal) >= .75) {
			$effects[] = 'build_up_control';
		}
		$left = 0;
		$right = 0;
		$centre = 0;
		foreach ((array) ($m['recent'] ?? array()) as $row) {
			$side = substr((string) ($row['zone'] ?? 'MM'), 1, 1);
			if ($side === 'L') { $left++; }
			elseif ($side === 'R') { $right++; }
			else { $centre++; }
		}
		$sideTotal = $left + $right + $centre;
		if ($sideTotal >= 6 && max($left, $right) / $sideTotal >= .55) {
			$effects[] = 'side_overload_effective';
		}
		return $effects;
	}

	private static function loadSupportClasses() {
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		if (!class_exists('StandardMatchEventType', false)) {
			$path = $base . '/classes/constants/StandardMatchEventType.class.php';
			if (is_file($path)) {
				require_once $path;
			}
		}
		if (!class_exists('StandardMatchEventLedgerService', false)) {
			$path = $base . '/classes/services/StandardMatchEventLedgerService.class.php';
			if (is_file($path)) {
				require_once $path;
			}
		}
		if (!class_exists('BlueprintLiveEventType', false)) {
			$path = $base . '/classes/constants/BlueprintLiveEventType.class.php';
			if (is_file($path)) {
				require_once $path;
			}
		}
		if (!class_exists('BlueprintLiveSceneService', false)) {
			$path = $base . '/classes/services/BlueprintLiveSceneService.class.php';
			if (is_file($path)) {
				require_once $path;
			}
		}
	}

	private static function updateLiveState(SimulationMatch $match, SimulationTeam $team, $type, $outcome, array $flags) {
		if (!is_array($match->standardLiveState) || empty($match->standardLiveState['zone_home'])) {
			$match->standardLiveState = array(
				'zone_home' => self::initialZoneControl($match),
				'attack_weights' => array(
					(int) $match->homeTeam->id => self::initialAttackWeights($match->homeTeam),
					(int) $match->guestTeam->id => self::initialAttackWeights($match->guestTeam),
				),
				'momentum' => array(
					(int) $match->homeTeam->id => 0.0,
					(int) $match->guestTeam->id => 0.0,
				),
				'turnover_streak' => array(
					(int) $match->homeTeam->id => 0,
					(int) $match->guestTeam->id => 0,
				),
				'last_minute' => max(0, (int) $match->minute),
			);
		}

		$state = $match->standardLiveState;
		$minute = max(0, (int) $match->minute);
		$minuteDelta = max(0, $minute - (int) ($state['last_minute'] ?? $minute));
		$baseline = self::initialZoneControl($match);
		// Several actions can happen in the same simulated minute. They must
		// accumulate instead of fading each other immediately.
		$decay = pow(.985, $minuteDelta);
		foreach ($baseline as $zoneKey => $baseValue) {
			$current = (float) ($state['zone_home'][$zoneKey] ?? $baseValue);
			$state['zone_home'][$zoneKey] = $baseValue + ($current - $baseValue) * $decay;
		}

		$teamId = (int) $team->id;
		$homeId = (int) $match->homeTeam->id;
		$guestId = (int) $match->guestTeam->id;
		$opponentId = $teamId === $homeId ? $guestId : $homeId;
		$zone = self::normalizeZoneCode((string) $match->zone);
		$impact = self::zoneEventImpact($type, $outcome, $flags);
		$teamSign = $teamId === $homeId ? 1 : -1;
		if ($type === StandardMatchEventType::PASS_INTERCEPTED
				|| in_array($type, array(StandardMatchEventType::YELLOW_CARD, StandardMatchEventType::SECOND_YELLOW_CARD, StandardMatchEventType::RED_CARD, StandardMatchEventType::INJURY), true)) {
			$teamSign *= -1;
		}
		self::applyZoneImpact($state['zone_home'], $zone, $impact * $teamSign);

		foreach ((array) ($state['attack_weights'] ?? array()) as $id => $weights) {
			$fade = pow(.992, $minuteDelta);
			foreach (array('left', 'centre', 'right') as $side) {
				$seed = self::initialAttackWeights((int) $id === $homeId ? $match->homeTeam : $match->guestTeam);
				$weights[$side] = $seed[$side] + ((float) ($weights[$side] ?? $seed[$side]) - $seed[$side]) * $fade;
			}
			$state['attack_weights'][$id] = $weights;
		}
		$attackValue = self::attackEventImpact($type, $outcome, $flags);
		if ($attackValue > 0 && $type !== StandardMatchEventType::PASS_INTERCEPTED) {
			$side = self::zoneSide($zone);
			if (!isset($state['attack_weights'][$teamId])) {
				$state['attack_weights'][$teamId] = self::initialAttackWeights($team);
			}
			$state['attack_weights'][$teamId][$side] += $attackValue;
		}

		foreach (array($homeId, $guestId) as $id) {
			$state['momentum'][$id] = (float) ($state['momentum'][$id] ?? 0) * pow(.975, $minuteDelta);
			$state['turnover_streak'][$id] = (int) ($state['turnover_streak'][$id] ?? 0);
		}
		$momentumValue = self::momentumEventImpact($type, $outcome, $flags);
		if ($type === StandardMatchEventType::PASS_INTERCEPTED) {
			$state['momentum'][$teamId] -= 2;
			$state['momentum'][$opponentId] += 2;
			$state['turnover_streak'][$teamId]++;
			$state['turnover_streak'][$opponentId] = 0;
			if ($state['turnover_streak'][$teamId] >= 3) {
				$state['momentum'][$teamId] -= 5;
				$state['turnover_streak'][$teamId] = 0;
			}
		} else {
			$state['momentum'][$teamId] += $momentumValue;
			if ($momentumValue >= 0) {
				$state['turnover_streak'][$teamId] = 0;
			}
		}
		foreach (array($homeId, $guestId) as $id) {
			$state['momentum'][$id] = max(-35, min(35, (float) $state['momentum'][$id]));
		}
		$state['last_minute'] = $minute;
		$match->standardLiveState = $state;

		$homePlan = self::buildLiveMatchPlan($match->homeTeam, $match->guestTeam, $match);
		$guestPlan = self::buildLiveMatchPlan($match->guestTeam, $match->homeTeam, $match);
		$homePlan['zone_control'] = self::roundedZoneControl($state['zone_home']);
		$guestPlan['zone_control'] = self::oppositeZoneControl($homePlan['zone_control']);
		$match->standardMatchPlans = array('home' => $homePlan, 'guest' => $guestPlan);

		$zoneSnapshot = self::zoneSnapshot($state['zone_home']);
		$attackSnapshot = array(
			'home' => self::attackPercentages((array) ($state['attack_weights'][$homeId] ?? array())),
			'guest' => self::attackPercentages((array) ($state['attack_weights'][$guestId] ?? array())),
		);
		$momentumSnapshot = self::momentumSnapshot($state['momentum'], $homeId, $guestId);
		$homeControl = (int) ($zoneSnapshot[$zone]['home'] ?? 50);
		return array(
			'zone_for_team' => $teamId === $homeId ? $homeControl : 100 - $homeControl,
			'zone_snapshot' => $zoneSnapshot,
			'attack_zones_snapshot' => $attackSnapshot,
			'momentum_snapshot' => $momentumSnapshot,
		);
	}

	private static function initialZoneControl(SimulationMatch $match) {
		$home = self::buildZoneControl($match->homeTeam, $match->guestTeam);
		$guest = self::buildZoneControl($match->guestTeam, $match->homeTeam);
		$result = array();
		$windFactor = (int) $match->weatherWindKmh >= 30 ? .85 : 1.0;
		foreach (array('DL', 'DM', 'DR', 'ML', 'MM', 'MR', 'AL', 'AM', 'AR') as $zone) {
			$raw = (((float) ($home[$zone] ?? 50)) + (100 - (float) ($guest[$zone] ?? 50))) / 2;
			$value = 50 + (($raw - 50) * $windFactor) + 1.5;
			$result[$zone] = max(15, min(85, $value));
		}
		return $result;
	}

	private static function oppositeZoneControl(array $home) {
		$out = array();
		foreach ($home as $zone => $value) {
			$out[$zone] = 100 - (int) round($value);
		}
		return $out;
	}

	private static function roundedZoneControl(array $values) {
		$out = array();
		foreach ($values as $zone => $value) {
			$out[$zone] = max(10, min(90, (int) round($value)));
		}
		return $out;
	}

	private static function zoneSnapshot(array $homeValues) {
		$out = array();
		foreach (self::roundedZoneControl($homeValues) as $zone => $home) {
			$out[$zone] = array('home' => $home, 'guest' => 100 - $home);
		}
		return $out;
	}

	private static function applyZoneImpact(array &$values, $zone, $impact) {
		$row = substr($zone, 0, 1);
		$side = substr($zone, 1, 1);
		$rows = array('D', 'M', 'A');
		$sides = array('L', 'M', 'R');
		foreach ($rows as $candidateRow) {
			foreach ($sides as $candidateSide) {
				$key = $candidateRow . $candidateSide;
				$factor = 0.0;
				if ($candidateRow === $row && $candidateSide === $side) {
					$factor = 1.0;
				} elseif ($candidateRow === $row || $candidateSide === $side) {
					$factor = .34;
				} else {
					$factor = .12;
				}
				$values[$key] = max(15, min(85, (float) ($values[$key] ?? 50) + $impact * $factor));
			}
		}
	}

	private static function zoneEventImpact($type, $outcome, array $flags) {
		if ($type === StandardMatchEventType::GOAL || (string) $outcome === 'goal') {
			return 7.0;
		}
		if (in_array($type, array(StandardMatchEventType::SHOT, StandardMatchEventType::PENALTY, StandardMatchEventType::FREE_KICK), true)) {
			return !empty($flags['big_chance']) ? 5.5 : 3.0;
		}
		if ($type === StandardMatchEventType::DUEL_BALL_WON) {
			return 3.2;
		}
		if ($type === StandardMatchEventType::DRIBBLE_COMPLETED) {
			return 2.8;
		}
		if ($type === StandardMatchEventType::LONG_PASS_COMPLETED) {
			return 2.5;
		}
		if ($type === StandardMatchEventType::PASS_COMPLETED) {
			return 1.4;
		}
		if ($type === StandardMatchEventType::PASS_INTERCEPTED) {
			return 3.8;
		}
		if ($type === StandardMatchEventType::CORNER) {
			return 3.0;
		}
		if ($type === StandardMatchEventType::RED_CARD || $type === StandardMatchEventType::INJURY) {
			return 4.0;
		}
		if ($type === StandardMatchEventType::YELLOW_CARD || $type === StandardMatchEventType::SECOND_YELLOW_CARD) {
			return 1.5;
		}
		return .4;
	}

	private static function attackEventImpact($type, $outcome, array $flags) {
		if ($type === StandardMatchEventType::GOAL || (string) $outcome === 'goal') {
			return 10.0;
		}
		if (in_array($type, array(StandardMatchEventType::SHOT, StandardMatchEventType::PENALTY, StandardMatchEventType::FREE_KICK), true)) {
			return !empty($flags['big_chance']) ? 8.0 : 5.0;
		}
		if ($type === StandardMatchEventType::CORNER) {
			return 4.0;
		}
		if ($type === StandardMatchEventType::LONG_PASS_COMPLETED) {
			return 4.0;
		}
		if (in_array($type, array(StandardMatchEventType::PASS_COMPLETED, StandardMatchEventType::DRIBBLE_COMPLETED, StandardMatchEventType::DUEL_BALL_WON), true)) {
			return 2.3;
		}
		return 0.0;
	}

	private static function momentumEventImpact($type, $outcome, array $flags) {
		if ($type === StandardMatchEventType::GOAL || (string) $outcome === 'goal') {
			return 18.0;
		}
		if (!empty($flags['woodwork'])) {
			return 8.0;
		}
		if (!empty($flags['big_chance'])) {
			return 6.0;
		}
		if (in_array($type, array(StandardMatchEventType::SHOT, StandardMatchEventType::PENALTY, StandardMatchEventType::FREE_KICK), true)) {
			return 3.0;
		}
		if ($type === StandardMatchEventType::DUEL_BALL_WON) {
			return 3.0;
		}
		if ($type === StandardMatchEventType::CORNER || $type === StandardMatchEventType::DRIBBLE_COMPLETED) {
			return 2.2;
		}
		if ($type === StandardMatchEventType::YELLOW_CARD) {
			return -2.0;
		}
		if ($type === StandardMatchEventType::SECOND_YELLOW_CARD || $type === StandardMatchEventType::RED_CARD) {
			return -8.0;
		}
		if ($type === StandardMatchEventType::INJURY) {
			return -6.0;
		}
		return .5;
	}

	private static function initialAttackWeights(SimulationTeam $team) {
		if ((string) $team->tacticAtt === 'wings') {
			return array('left' => 1.8, 'centre' => 1.0, 'right' => 1.8);
		}
		if ((string) $team->tacticMid === 'short_passing') {
			return array('left' => 1.0, 'centre' => 1.8, 'right' => 1.0);
		}
		return array('left' => 1.0, 'centre' => 1.2, 'right' => 1.0);
	}

	private static function attackPercentages(array $weights) {
		$left = max(.1, (float) ($weights['left'] ?? 1));
		$centre = max(.1, (float) ($weights['centre'] ?? 1));
		$right = max(.1, (float) ($weights['right'] ?? 1));
		$total = $left + $centre + $right;
		$leftPct = (int) round(100 * $left / $total);
		$rightPct = (int) round(100 * $right / $total);
		return array('left' => $leftPct, 'centre' => max(0, 100 - $leftPct - $rightPct), 'right' => $rightPct);
	}

	private static function momentumSnapshot(array $momentum, $homeId, $guestId) {
		$home = (float) ($momentum[$homeId] ?? 0);
		$guest = (float) ($momentum[$guestId] ?? 0);
		$homePct = max(5, min(95, (int) round(50 + ($home - $guest) * 1.35)));
		return array(
			'home' => round($home, 2),
			'guest' => round($guest, 2),
			'home_pct' => $homePct,
			'guest_pct' => 100 - $homePct,
		);
	}

	private static function teamMomentum(SimulationMatch $match, SimulationTeam $team) {
		return is_array($match->standardLiveState)
			? (float) ($match->standardLiveState['momentum'][(int) $team->id] ?? 0)
			: 0.0;
	}

	private static function teamAverage(SimulationTeam $team, $property, $fallback) {
		$sum = 0.0;
		$count = 0;
		$seen = array();
		foreach ((array) $team->positionsAndPlayers as $players) {
			foreach ((array) $players as $player) {
				$id = (int) ($player->id ?? 0);
				if ($id < 1 || isset($seen[$id])) {
					continue;
				}
				$seen[$id] = true;
				$sum += isset($player->$property) ? (float) $player->$property : (float) $fallback;
				$count++;
			}
		}
		return $count > 0 ? $sum / $count : (float) $fallback;
	}

	private static function activePlayerCount(SimulationTeam $team) {
		$ids = array();
		foreach ((array) $team->positionsAndPlayers as $players) {
			foreach ((array) $players as $player) {
				$id = (int) ($player->id ?? 0);
				if ($id > 0 && empty($player->medicalAbsence)) {
					$ids[$id] = true;
				}
			}
		}
		return count($ids);
	}

	private static function normalizeZoneCode($zone) {
		$zone = strtoupper(trim((string) $zone));
		return preg_match('/^[DMA][LMR]$/', $zone) ? $zone : 'MM';
	}

	private static function zoneSide($zone) {
		$side = substr(self::normalizeZoneCode($zone), 1, 1);
		return $side === 'L' ? 'left' : ($side === 'R' ? 'right' : 'centre');
	}

	private static function clampValue($value, $min, $max) {
		return (int) round(max($min, min($max, (float) $value)));
	}

	private static function pressingValue($value) {
		$value = (int) $value;
		// The productive engine stores pressing as 0/1/2. Some imported or
		// future configurations already use percentages, so both are accepted.
		if ($value <= 2) {
			$levels = array(0 => 20, 1 => 50, 2 => 80);
			return $levels[max(0, $value)];
		}
		return max(0, min(100, $value));
	}

	private static function buildZoneControl(SimulationTeam $team, SimulationTeam $opponent) {
		$rows = array('D' => PLAYER_POSITION_DEFENCE, 'M' => PLAYER_POSITION_MIDFIELD, 'A' => PLAYER_POSITION_STRIKER);
		$opponentRows = array('D' => PLAYER_POSITION_STRIKER, 'M' => PLAYER_POSITION_MIDFIELD, 'A' => PLAYER_POSITION_DEFENCE);
		$result = array();
		foreach ($rows as $row => $position) {
			$own = self::positionScore($team, $position);
			$against = self::positionScore($opponent, $opponentRows[$row]);
			foreach (array('L', 'M', 'R') as $side) {
				$sideBonus = 0;
				if ((string) $team->tacticAtt === 'wings' && $side !== 'M') {
					$sideBonus += 5;
				}
				if ((string) $team->tacticAtt !== 'wings' && $side === 'M') {
					$sideBonus += 3;
				}
				$result[$row . $side] = max(10, min(90, (int) round(50 + ($own - $against) / 4 + $sideBonus)));
			}
		}
		return $result;
	}

	private static function positionScore(SimulationTeam $team, $position) {
		$players = isset($team->positionsAndPlayers[$position]) && is_array($team->positionsAndPlayers[$position])
			? $team->positionsAndPlayers[$position] : array();
		if (!count($players)) {
			return 20;
		}
		$total = 0;
		foreach ($players as $player) {
			$strength = (float) $player->strength;
			$freshness = isset($player->strengthFreshness) ? (float) $player->strengthFreshness : 50;
			$satisfaction = isset($player->strengthSatisfaction) ? (float) $player->strengthSatisfaction : 50;
			$total += $strength * .72 + $freshness * .18 + $satisfaction * .10;
		}
		$average = $total / max(1, count($players));
		return $average + min(18, max(0, count($players) - 1) * 4);
	}

	private static function zoneControlForEvent(SimulationTeam $team, SimulationMatch $match) {
		$key = ($team === $match->homeTeam) ? 'home' : 'guest';
		$zone = strtoupper((string) $match->zone);
		if (strlen($zone) < 2) {
			$zone = 'MM';
		}
		$plan = isset($match->standardMatchPlans[$key]) ? $match->standardMatchPlans[$key] : array();
		return isset($plan['zone_control'][$zone]) ? (int) $plan['zone_control'][$zone] : 50;
	}
}

?>
