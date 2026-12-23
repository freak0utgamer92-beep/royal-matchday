<?php

/**
 * Resolves video reviews after the simulated football incident exists.
 * Target corridors are evaluated by the mass test and never force an event.
 */
class LivetickerVarReviewHelper {
	public static function reviewGoalDecision(SimulationMatch $match) {
		$match->tickerVarGoalDecision = 'not_reviewed';
		$match->tickerVarGoalReason = '';
		if (!self::_rollVideoIncident($match, 'goal', self::_cfg('sim_var_goal_review_pct', 8, 0, 60))) {
			return true;
		}

		self::_selectGoalReviewReason($match); // Retain legacy draw count, not its invented review motive.
		$reason='general';
		$overturnPct = self::_cfg('sim_var_goal_overturn_pct', 40, 0, 100);
		SimulationHelper::getMagicNumber(1, 100);
		$overturned=false; // No recorded invalidating incident exists in this legacy goal path.
		$match->tickerVarGoalReason = $reason;
		$match->tickerVarGoalDecision = $overturned ? 'overturned' : 'confirmed';
		if ($overturned) {
			$match->tickerVarNoGoalDecision = 'confirmed_no_goal';
			$match->varGoalOverturns++;
		}
		self::_registerReview($match, 'goal', $overturned ? 'changed' : 'confirmed', $reason);
		self::_traceDecision(
			$match,
			'triggered',
			'goal',
			$overturned ? 'goal_disallowed' : 'goal_confirmed',
			$overturned
				? 'Die sichtbare VAR-Pruefung hat die Feldentscheidung geaendert; der Treffer wird aberkannt.'
				: 'Die sichtbare VAR-Pruefung hat den Treffer bestaetigt.',
			array(
				'review_reason' => $reason,
				'overturn_probability_pct' => $overturnPct,
				'decision' => $overturned ? 'changed' : 'confirmed',
			)
		);
		return !$overturned;
	}

	/** @return array<string,int> */
	public static function maybeNarrowToVideoReviewWeights(DbConnection $db, SimulationMatch $match, array $weights, $withAssist = false) {
		if (!count($weights) || (string) ($match->tickerVarGoalDecision ?? '') !== 'confirmed'
				|| !class_exists('MatchTickerVariantService')) {
			return $weights;
		}
		return self::_videoWeightsOrFallback(
			$match,
			'goal_confirmed',
			MatchTickerVariantService::weightsForConfirmedGoalVar(
				(bool) $withAssist,
				(string) ($match->tickerVarGoalReason ?? '')
			),
			$weights
		);
	}

	/** @return array<string,int> */
	public static function maybeNarrowShootMissToVideoReview(DbConnection $db, SimulationMatch $match, array $weights) {
		if (!count($weights) || (string) ($match->tickerVarNoGoalDecision ?? '') !== 'confirmed_no_goal'
				|| !class_exists('MatchTickerVariantService')) {
			return $weights;
		}
		return self::_videoWeightsOrFallback(
			$match,
			'no_valid_goal',
			MatchTickerVariantService::weightsForNoGoalVar(),
			$weights
		);
	}

	/**
	 * Kept for compatibility. Ordinary saved shots are never turned into VAR
	 * scenes; a no-goal report is created only by an actual overturned goal.
	 */
	public static function reviewNoGoalDecision(SimulationMatch $match) {
		return (string) ($match->tickerVarGoalDecision ?? '') === 'overturned';
	}

	/** @return array<string,int> */
	public static function maybeNarrowPenaltyToVideoReview(DbConnection $db, SimulationMatch $match, array $weights) {
		if (!count($weights)) {
			return $weights;
		}
		$flavor = (string) ($match->tickerPenaltyFlavor ?? '');
		if (strpos($flavor, 'var') !== 0 || !class_exists('MatchTickerVariantService')) {
			return $weights;
		}
		$successful = strpos($flavor, '_miss') === false;
		$handball = strpos($flavor, 'var_hand') === 0;
		return self::_videoWeightsOrFallback(
			$match,
			'penalty_awarded',
			MatchTickerVariantService::weightsForPenaltyVar($successful, $handball),
			$weights
		);
	}

	/**
	 * Reviews the referee's initial penalty decision.
	 *
	 * @return array{penalty:bool,flavor:string,reviewed:bool,changed:bool,reason:string}
	 */
	public static function reviewPenaltyDecision(SimulationMatch $match, $fieldPenalty) {
		$fieldPenalty = (bool) $fieldPenalty;
		$result = array(
			'penalty' => $fieldPenalty,
			'flavor' => '',
			'reviewed' => false,
			'changed' => false,
			'reason' => '',
			'decision' => $fieldPenalty ? 'penalty' : 'no_penalty',
		);
		$reviewPct = $fieldPenalty
			? self::_cfg('sim_var_penalty_review_pct', 20, 0, 60)
			: self::_cfg('sim_var_missed_penalty_review_pct', 5, 0, 30);
		if (!self::_rollVideoIncident($match, 'penalty', $reviewPct)) {
			return $result;
		}

		$handballPct = self::_cfg('sim_var_penalty_handball_pct', 30, 0, 100);
		SimulationHelper::getMagicNumber(1, 100); // Preserve draw count; never turn a tackle into a fabricated handball.
		$reason=($match->decisionIncident['action']??'')==='handball'?'handball':'foul';
		$changed = false;
		if ($fieldPenalty) {
			$changed = SimulationHelper::getMagicNumber(1, 100)
				<= self::_cfg('sim_var_penalty_overturn_pct', 28, 0, 100);
			$result['penalty'] = !$changed;
		} else {
			$awardPct = self::_cfg('sim_var_possible_penalty_award_pct', 35, 0, 100);
			$changed = SimulationHelper::getMagicNumber(1, 100) <= $awardPct;
			$result['penalty'] = $changed;
		}
		// The review may change the decision only when a stored physical fact disproves it.
		$physicalPenalty=$match->decisionIncident['penalty_area_fact']??$fieldPenalty;
		$result['penalty']=(bool)$physicalPenalty;
		$changed=$result['penalty']!==$fieldPenalty;
		if($changed && $fieldPenalty)$match->varPenaltyOverturns++;
		if($changed && !$fieldPenalty)$match->varPenaltyAwardsAfterReview++;
		if($match->decisionIncident) {
			$match->decisionIncident['review_type']='penalty';
			$match->decisionIncident['review_method']='not_recorded';
			$match->decisionIncident['reviewed_facts']=array('action'=>$match->decisionIncident['action'],'penalty_area_fact'=>$physicalPenalty);
			$match->decisionIncident['final_decision']=$physicalPenalty?'penalty':'free_kick';
			$match->decisionIncident['restart']=$physicalPenalty?'penalty':'free_kick';
		}
		$result['reviewed'] = true;
		$result['changed'] = $changed;
		$result['reason'] = $reason;
		$result['decision'] = $result['penalty']
			? 'penalty'
			: ($fieldPenalty && $changed ? 'penalty_withdrawn' : 'no_penalty');
		$result['flavor'] = $result['penalty'] ? ($reason === 'handball' ? 'var_hand' : 'var') : '';
		self::_registerReview($match, 'penalty', $changed ? 'changed' : 'confirmed', $reason);
		self::_traceDecision(
			$match,
			'triggered',
			$fieldPenalty ? 'penalty_awarded' : 'possible_penalty_missed',
			$result['penalty'] ? 'penalty' : 'no_penalty',
			$changed
				? 'Der VAR hat die urspruengliche Strafraumentscheidung geaendert.'
				: 'Der VAR hat die urspruengliche Strafraumentscheidung bestaetigt.',
			array('reason' => $reason, 'field_penalty' => $fieldPenalty, 'final_penalty' => $result['penalty'])
		);
		return $result;
	}

	/** Backwards-compatible wrapper. */
	public static function reviewPenaltyAwardDecision(SimulationMatch $match) {
		$result = self::reviewPenaltyDecision($match, true);
		return !empty($result['penalty']) ? (string) $result['flavor'] : '';
	}

	/**
	 * This hook is called only for a direct-red outcome, never for a second
	 * yellow. A visible intervention represents no card/yellow upgraded to red.
	 */
	public static function reviewRedCardDecision(SimulationMatch $match) {
		if (!self::_rollVideoIncident($match, 'red_card', self::_cfg('sim_var_red_review_pct', 15, 0, 60))) {
			return false;
		}
		// The caller has ALREADY resolved a direct red. A review roll is not
		// evidence that a different on-field decision was changed by the VAR.
		if (($match->decisionIncident['initial_card_decision']??null)!=='red') return false;
		$match->decisionIncident['red_review']=array('review_type'=>'direct_red',
			'protocol_eligibility'=>VarRulePolicy::eligibility('direct_red'),
			'original_decision'=>'red','final_decision'=>'red','review_method'=>null,
			'incident_id'=>$match->decisionIncident['incident_id'],
			'review_subject'=>'qualification_of_existing_direct_red',
			'evidence_status'=>'insufficient_physical_detail',
			'evidence'=>'legacy_resolved_card_outcome_only_not_independent_review_finding',
			'missing_facts'=>$match->decisionIncident['unresolved_facts']??array('specific_offence'));
		if (!empty($match->decisionIncident['physical_contact'])) {
			$facts=$match->decisionIncident['physical_contact'];$decision=PhysicalContactResolution::adjudicate($facts);
			if ($decision['card']!=='red')throw new LogicException('Direct-red review contradicts preceding contact facts');
			$match->decisionIncident['red_review']=array_merge($match->decisionIncident['red_review'],array(
				'review_subject'=>$decision['red_basis'],'review_method'=>'simulated_on_field_review',
				'evidence_status'=>'explicit_discrete_adjudication_facts_not_biomechanics',
				'evidence'=>array('contact_quality'=>$facts['contact_quality'],'challenge_for_ball'=>$facts['challenge_for_ball'],
					'offender_id'=>$facts['offender_id'],'victim_id'=>$facts['victim_id'],'location'=>$facts['location'])));
		}
		self::_registerReview($match, 'red_card', 'confirmed', 'direct_red');
		self::_traceDecision($match, 'triggered', 'direct_red_confirmed', 'red_card',
			'Die bereits simulierte direkte Rote Karte wird bestaetigt; kein erfundener Entscheidungswechsel.',
			array('decision' => 'red_confirmed'));
		return true;
	}

	private static function _selectGoalReviewReason(SimulationMatch $match) {
		$weights = array(
			'offside' => self::_cfg('sim_var_goal_offside_weight', 52, 0, 100),
			'foul' => self::_cfg('sim_var_goal_foul_weight', 20, 0, 100),
			'handball' => self::_cfg('sim_var_goal_handball_weight', 14, 0, 100),
			'general' => 14,
		);
		$scorer = $match->getPlayerWithBall();
		$defendingTeam = $scorer instanceof SimulationPlayer
			? SimulationHelper::getOpponentTeam($scorer, $match) : null;
		if ($defendingTeam instanceof SimulationTeam
				&& in_array((string) $defendingTeam->tacticDef, array('offside_trap', 'high_line'), true)) {
			$weights['offside'] += 18;
		}
		if (!empty($match->tickerPreShotDuel)) {
			$weights['foul'] += 12;
		}
		if (in_array((string) ($match->tickerAssistType ?? ''), array(
			'cross', 'cross_high', 'cross_low', 'cutback', 'half_space_cross', 'counter_cross', 'overlap_cross'
		), true)) {
			$weights['handball'] += 8;
		}
		$total = max(1, array_sum($weights));
		$roll = SimulationHelper::getMagicNumber(1, $total);
		foreach ($weights as $reason => $weight) {
			$roll -= max(0, (int) $weight);
			if ($roll <= 0) {
				return $reason;
			}
		}
		return 'general';
	}

	private static function _rollVideoIncident(SimulationMatch $match, $kind, $probability) {
		if ((int) getConfig('sim_var_enabled', 1) !== 1) {
			self::_traceRoll($match, $kind, false, 0, 0, 'Der VAR ist deaktiviert.');
			return false;
		}
		$maxVisible = self::_cfg('sim_var_max_visible_per_match', 2, 1, 6);
		if ((int) ($match->varVisibleReviews ?? 0) >= $maxVisible) {
			self::_traceRoll($match, $kind, false, 0, (int) $probability,
				'Das sichtbare VAR-Limit dieses Spiels ist erreicht; stille Standardpruefungen laufen weiter.');
			return false;
		}
		$probability = max(0, min(100, (int) $probability));
		if ($probability < 1) {
			self::_traceRoll($match, $kind, false, 0, 0, 'Die Pruefquote fuer diesen Vorgang ist 0.');
			return false;
		}
		$roll = SimulationHelper::getMagicNumber(1, 100);
		$triggered = $roll <= $probability;
		self::_traceRoll($match, $kind, $triggered, $roll, $probability,
			$triggered
				? 'Ein regelrelevanter Vorfall wurde fuer eine sichtbare VAR-Pruefung angenommen.'
				: 'Die Szene blieb bei der stillen Routinepruefung.');
		return $triggered;
	}

	private static function _registerReview(SimulationMatch $match, $kind, $decision, $reason) {
		$match->varVisibleReviews++;
		MatchStoppageTimeService::register($match,'var','var:'.$match->varVisibleReviews,55,true);
		if ($decision === 'changed') {
			$match->varChangedDecisions++;
		} else {
			$match->varConfirmedDecisions++;
		}
		if (!isset($match->varReviewKinds[$kind])) {
			$match->varReviewKinds[$kind] = 0;
		}
		$match->varReviewKinds[$kind]++;
		if ($kind === 'goal') {
			if (!isset($match->varGoalReasons[$reason])) {
				$match->varGoalReasons[$reason] = 0;
			}
			$match->varGoalReasons[$reason]++;
		}
	}

	private static function _cfg($key, $fallback, $min, $max) {
		return max((int) $min, min((int) $max, (int) getConfig($key, (string) $fallback)));
	}

	private static function _videoWeightsOrFallback(SimulationMatch $match, $kind, array $reviewWeights, array $fallbackWeights = array()) {
		$f = MatchTickerVariantService::filterWeightsVideoReviewKeys($reviewWeights);
		if (count($f) > 0) {
			self::_traceResolution($match, $kind, 'triggered', 'var_ticker_variant',
				'Passende VAR-Spielberichtstexte stehen fuer die simulierte Pruefung bereit.', $f);
			return $f;
		}
		self::_traceResolution($match, $kind, 'fallback', 'normal_ticker_variant',
			'Der Vorfall wurde geprueft, aber der Textbestand enthaelt keine passende VAR-Kategorie.', $reviewWeights);
		return count($fallbackWeights) ? $fallbackWeights : $reviewWeights;
	}

	private static function _traceRoll(SimulationMatch $match, $kind, $triggered, $roll, $probability, $reason) {
		if (!class_exists('MatchSimulationTraceService', false)) {
			return;
		}
		MatchSimulationTraceService::record(
			$match,
			'var',
			'video_review_roll',
			$triggered ? 'triggered' : 'suppressed',
			(string) $kind,
			$triggered ? 'visible_review' : 'silent_check',
			(string) $reason,
			array('roll' => (int) $roll, 'probability_pct' => (int) $probability)
		);
	}

	private static function _traceResolution(SimulationMatch $match, $kind, $status, $resolved, $reason, array $weights) {
		if (!class_exists('MatchSimulationTraceService', false)) {
			return;
		}
		MatchSimulationTraceService::record(
			$match,
			'var',
			'video_review_text_resolution',
			(string) $status,
			(string) $kind,
			(string) $resolved,
			(string) $reason,
			array('weights' => $weights)
		);
	}

	private static function _traceDecision(SimulationMatch $match, $status, $requested, $resolved, $reason, array $payload) {
		if (!class_exists('MatchSimulationTraceService', false)) {
			return;
		}
		MatchSimulationTraceService::record(
			$match,
			'var',
			'video_review_decision',
			(string) $status,
			(string) $requested,
			(string) $resolved,
			(string) $reason,
			$payload
		);
	}
}
