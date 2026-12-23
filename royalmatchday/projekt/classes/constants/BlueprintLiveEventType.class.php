<?php

/**
 * Canonical Blueprint FM event IDs.
 *
 * These IDs deliberately describe football actions, not German ticker copy.
 * A single scene can contain several of them; the text renderer decides which
 * parts become visible.  Existing spiel_text categories stay untouched.
 */
final class BlueprintLiveEventType {
	const CUTBACK = 'cutback';
	const OVERLAP = 'overlap';
	const UNDERLAP = 'underlap';
	const PROGRESSIVE_CARRY = 'progressive_carry';
	const LINE_BREAKING_PASS = 'line_breaking_pass';
	const BETWEEN_LINES_RECEPTION = 'between_lines_reception';
	const BOX_ENTRY = 'box_entry';
	const COUNTERPRESS = 'counterpress';
	const PRESSING_TRAP = 'pressing_trap';
	const PRESSING_ESCAPE = 'pressing_escape';
	const RECOVERY_RUN = 'recovery_run';
	const REST_DEFENCE_STATE = 'rest_defence_state';
	const DEFENSIVE_TRANSITION = 'defensive_transition';
	const ATTACKING_TRANSITION = 'attacking_transition';
	const RUN_IN_BEHIND = 'run_in_behind';
	const THIRD_MAN_COMBINATION = 'third_man_combination';
	const OVERLOAD = 'overload';
	const ISOLATION_CREATED = 'isolation_created';
	const CROSS = 'cross';
	const GK_DISTRIBUTION = 'gk_distribution';
	const SWEEPER_KEEPER = 'sweeper_keeper';
	const GK_PRESSURE = 'gk_pressure';
	const BLOCK_SHAPE = 'block_shape';
	const DEFENSIVE_SHIFT = 'defensive_shift';
	const BOX_DEFENDING = 'box_defending';
	const RUNNER_TRACKING = 'runner_tracking';
	const DECOY_RUN = 'decoy_run';
	const PRE_ASSIST = 'pre_assist';
	const SWITCH_OF_PLAY = 'switch_of_play';

	public static function all() {
		return array(
			self::CUTBACK, self::OVERLAP, self::UNDERLAP, self::PROGRESSIVE_CARRY,
			self::LINE_BREAKING_PASS, self::BETWEEN_LINES_RECEPTION, self::BOX_ENTRY,
			self::COUNTERPRESS, self::PRESSING_TRAP, self::PRESSING_ESCAPE,
			self::RECOVERY_RUN, self::REST_DEFENCE_STATE, self::DEFENSIVE_TRANSITION,
			self::ATTACKING_TRANSITION, self::RUN_IN_BEHIND, self::THIRD_MAN_COMBINATION,
			self::OVERLOAD, self::ISOLATION_CREATED, self::CROSS, self::GK_DISTRIBUTION,
			self::SWEEPER_KEEPER, self::GK_PRESSURE, self::BLOCK_SHAPE,
			self::DEFENSIVE_SHIFT, self::BOX_DEFENDING, self::RUNNER_TRACKING,
			self::DECOY_RUN, self::PRE_ASSIST, self::SWITCH_OF_PLAY,
		);
	}

	public static function family($type) {
		$type = (string) $type;
		if (in_array($type, array(self::CUTBACK, self::CROSS, self::OVERLAP, self::UNDERLAP, self::ISOLATION_CREATED, self::SWITCH_OF_PLAY), true)) return 'wing_play';
		if (in_array($type, array(self::PROGRESSIVE_CARRY, self::LINE_BREAKING_PASS, self::BETWEEN_LINES_RECEPTION, self::RUN_IN_BEHIND, self::THIRD_MAN_COMBINATION, self::BOX_ENTRY), true)) return 'progression';
		if (in_array($type, array(self::COUNTERPRESS, self::PRESSING_TRAP, self::PRESSING_ESCAPE, self::RECOVERY_RUN, self::DEFENSIVE_TRANSITION, self::BLOCK_SHAPE, self::DEFENSIVE_SHIFT, self::BOX_DEFENDING, self::RUNNER_TRACKING, self::REST_DEFENCE_STATE), true)) return 'defensive_transition';
		if (in_array($type, array(self::ATTACKING_TRANSITION, self::OVERLOAD, self::DECOY_RUN, self::PRE_ASSIST), true)) return 'attacking_transition';
		if (in_array($type, array(self::GK_DISTRIBUTION, self::SWEEPER_KEEPER, self::GK_PRESSURE), true)) return 'goalkeeper';
		return 'other';
	}
}

?>
