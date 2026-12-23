<?php

/**
 * Stable event codes for the productive standard match engine.
 *
 * Text categories remain editable in spiel_text. These constants describe
 * what actually happened and must therefore never depend on a German label.
 */
final class StandardMatchEventType {
	const PASS_COMPLETED = 'pass_completed';
	const LONG_PASS_COMPLETED = 'long_pass_completed';
	const PASS_INTERCEPTED = 'pass_intercepted';
	const CROSS = 'cross';
	const GOALKEEPER_SWEEP = 'goalkeeper_sweep';
	const THROW_IN = 'throw_in';
	const DUEL_BALL_WON = 'duel_ball_won';
	const DRIBBLE_COMPLETED = 'dribble_completed';
	const SPRINT_DUEL = 'sprint_duel';
	const BUILD_UP = 'build_up';
	const POSSESSION = 'possession';
	const PRESSING = 'pressing';
	const DEFENSIVE_ACTION = 'defensive_action';
	const ATTACK_ABORTED = 'attack_aborted';
	const ONE_VS_ONE = 'one_vs_one';
	const OFFSIDE = 'offside';
	const SECOND_BALL = 'second_ball';
	const FOUL = 'foul';
	const SHOT = 'shot';
	const GOAL = 'goal';
	const CORNER = 'corner';
	const FREE_KICK = 'free_kick';
	const PENALTY = 'penalty';
	const VAR_REVIEW = 'var_review';
	const YELLOW_CARD = 'yellow_card';
	const SECOND_YELLOW_CARD = 'second_yellow_card';
	const RED_CARD = 'red_card';
	const INJURY = 'injury';
	const TREATMENT = 'treatment';
	const TACTICAL_CHANGE = 'tactical_change';
	const TACTICAL_OBSERVATION = 'tactical_observation';
	const MATCH_PHASE = 'match_phase';
	const MATCH_BOUNDARY = 'match_boundary';

	public static function group($type) {
		switch ((string) $type) {
			case self::PASS_COMPLETED:
			case self::LONG_PASS_COMPLETED:
			case self::PASS_INTERCEPTED:
			case self::CROSS:
				return 'pass';
			case self::GOALKEEPER_SWEEP:
				return 'goalkeeper';
			case self::THROW_IN:
				return 'restart';
			case self::DUEL_BALL_WON:
			case self::DRIBBLE_COMPLETED:
			case self::ONE_VS_ONE:
			case self::SPRINT_DUEL:
				return 'duel';
			case self::BUILD_UP:
			case self::POSSESSION:
			case self::ATTACK_ABORTED:
				return 'possession';
			case self::PRESSING:
			case self::DEFENSIVE_ACTION:
				return 'defence';
			case self::OFFSIDE:
				return 'offside';
			case self::SECOND_BALL:
				return 'chance';
			case self::FOUL:
				return 'discipline';
			case self::SHOT:
			case self::GOAL:
			case self::FREE_KICK:
			case self::PENALTY:
				return 'chance';
			case self::VAR_REVIEW:
				return 'review';
			case self::CORNER:
				return 'standard';
			case self::YELLOW_CARD:
			case self::SECOND_YELLOW_CARD:
			case self::RED_CARD:
				return 'card';
			case self::INJURY:
			case self::TREATMENT:
				return 'injury';
			case self::TACTICAL_CHANGE:
			case self::TACTICAL_OBSERVATION:
				return 'tactic';
			case self::MATCH_PHASE:
				return 'phase';
			case self::MATCH_BOUNDARY:
				return 'system';
			default:
				return 'other';
		}
	}

	public static function importance($type, array $flags = array(), $outcome = '') {
		$type = (string) $type;
		$outcome = (string) $outcome;
		if ($type === self::GOAL || $outcome === 'goal') {
			return 100;
		}
		if ($type === self::SHOT) {
			if (!empty($flags['big_chance'])) {
				return 85;
			}
			return $outcome === 'saved' || $outcome === 'blocked' ? 70 : 58;
		}
		if ($type === self::PENALTY) {
			return 92;
		}
		if ($type === self::VAR_REVIEW) {
			return 88;
		}
		if ($type === self::FREE_KICK) {
			return $outcome === 'goal' ? 100 : 70;
		}
		if ($type === self::RED_CARD || $type === self::SECOND_YELLOW_CARD) {
			return 90;
		}
		if ($type === self::YELLOW_CARD || $type === self::INJURY) {
			return 75;
		}
		if ($type === self::TREATMENT) {
			return 42;
		}
		if ($type === self::FOUL) {
			return 45;
		}
		if ($type === self::SPRINT_DUEL) {
			return !empty($flags['medical_follow_up']) ? 55 : 46;
		}
		if ($type === self::CROSS) {
			return $outcome === 'deflected_for_corner' ? 42 : 35;
		}
		if ($type === self::OFFSIDE) {
			return 48;
		}
		if ($type === self::SECOND_BALL) {
			return 58;
		}
		if ($type === self::ONE_VS_ONE) {
			return 66;
		}
		if ($type === self::PRESSING || $type === self::DEFENSIVE_ACTION) {
			return 40;
		}
		if ($type === self::BUILD_UP || $type === self::POSSESSION || $type === self::ATTACK_ABORTED) {
			return 28;
		}
		if ($type === self::TACTICAL_CHANGE) {
			return 68;
		}
		if ($type === self::TACTICAL_OBSERVATION) {
			return 36;
		}
		if ($type === self::MATCH_PHASE) {
			return 25;
		}
		if ($type === self::CORNER) {
			return 52;
		}
		if ($type === self::PASS_INTERCEPTED || $type === self::DUEL_BALL_WON) {
			return !empty($flags['starts_attack']) ? 62 : 48;
		}
		if ($type === self::GOALKEEPER_SWEEP) {
			return 58;
		}
		if ($type === self::THROW_IN) {
			return !empty($flags['creates_chance']) ? 55 : 30;
		}
		if ($type === self::LONG_PASS_COMPLETED) {
			return 52;
		}
		if ($type === self::DRIBBLE_COMPLETED) {
			return 45;
		}
		if ($type === self::MATCH_BOUNDARY) {
			return 80;
		}
		return !empty($flags['is_key_event']) ? 45 : 20;
	}

	public static function isPass($type) {
		return in_array((string) $type, array(
			self::PASS_COMPLETED,
			self::LONG_PASS_COMPLETED,
			self::PASS_INTERCEPTED,
		), true);
	}

	public static function isDuel($type) {
		return in_array((string) $type, array(
			self::DUEL_BALL_WON,
			self::DRIBBLE_COMPLETED,
			self::SPRINT_DUEL,
		), true);
	}

	public static function isShot($type) {
		return in_array((string) $type, array(
			self::SHOT,
			self::GOAL,
			self::FREE_KICK,
			self::PENALTY,
		), true);
	}
}

?>
