<?php

/**
 * Converts the existing standard-engine event ledger into Blueprint scenes.
 *
 * This service never selects prose and never creates a parallel category
 * system. It stores canonical actions plus context next to the legacy event,
 * so the new renderer can group an attack into one or several ticker lines.
 */
final class BlueprintLiveSceneService {
	const SCHEMA_VERSION = 1;

	public static function enrich(SimulationMatch $match, array $event) {
		$flags = isset($event['flags']) && is_array($event['flags']) ? $event['flags'] : array();
		$roles = isset($event['roles']) && is_array($event['roles']) ? $event['roles'] : array();
		$type = (string) ($event['event_type'] ?? '');
		$outcome = (string) ($event['outcome'] ?? '');
		$modern = array();

		// Future engine mechanics may pass an explicit semantic action. This is
		// the preferred route; the compatibility rules below only enrich today’s
		// productive engine without changing its match results.
		foreach ((array) ($flags['blueprint_events'] ?? array()) as $candidate) {
			if (!is_array($candidate) || empty($candidate['type'])) continue;
			$modern[] = self::event((string) $candidate['type'], (array) ($candidate['attributes'] ?? array()), (string) ($candidate['outcome'] ?? ''));
		}

		$assistType = (string) ($flags['assist_type'] ?? '');
		$channel = self::channel((string) ($event['fine_zone'] ?? ''), (string) ($event['zone'] ?? ''));
		if ($assistType === 'cutback') {
			$modern[] = self::event(BlueprintLiveEventType::CUTBACK, array('origin' => 'byline', 'channel' => $channel, 'target_zone' => !empty($flags['inside_box']) ? 'penalty_spot' : 'edge_box'), $outcome === 'goal' ? 'goal' : 'completed');
		}
		if ($assistType === 'overlap_cross') {
			$modern[] = self::event(BlueprintLiveEventType::OVERLAP, array('channel' => $channel, 'runner' => self::role($roles, 'passer'), 'ball_carrier' => self::role($roles, 'actor')), 'used');
		}
		if (in_array($assistType, array('cross_high', 'cross_low', 'counter_cross', 'half_space_cross', 'overlap_cross'), true)) {
			$crossType = $assistType === 'cross_low' ? 'driven' : ($assistType === 'cross_high' ? 'high' : ($assistType === 'half_space_cross' ? 'deep' : 'early'));
			$modern[] = self::event(BlueprintLiveEventType::CROSS, array('channel' => $channel, 'cross_type' => $crossType), $outcome);
		}
		if ($type === 'goalkeeper_sweep') {
			$modern[] = self::event(BlueprintLiveEventType::SWEEPER_KEEPER, array('goalkeeper' => self::role($roles, 'goalkeeper'), 'receiver' => self::role($roles, 'receiver')), $outcome);
		}
		if (in_array($type, array('pass_completed', 'long_pass_completed'), true)) {
			if (self::rolePosition($roles, 'passer') === 'TW') {
				$modern[] = self::event(BlueprintLiveEventType::GK_DISTRIBUTION, array('target' => self::role($roles, 'receiver'), 'distribution' => $type === 'long_pass_completed' ? 'long_target' : 'short'), 'completed');
			}
			if ($assistType === 'through_ball') {
				$modern[] = self::event(BlueprintLiveEventType::RUN_IN_BEHIND, array('runner' => self::role($roles, 'receiver'), 'passer' => self::role($roles, 'passer'), 'channel' => $channel), 'found');
			}
			if ($type === 'long_pass_completed' && !empty($flags['zone_switch'])) {
				$modern[] = self::event(BlueprintLiveEventType::SWITCH_OF_PLAY, array('to_channel' => $channel), 'progresses');
			}
		}
		if (in_array($type, array('shot', 'goal'), true)) {
			if (!empty($flags['inside_box'])) {
				$modern[] = self::event(BlueprintLiveEventType::BOX_ENTRY, array('via' => self::boxEntryVia($assistType), 'channel' => $channel), $outcome === 'blocked' ? 'cleared' : ($outcome === 'goal' ? 'shot_created' : 'controlled'));
			}
			if ((int) ($flags['combination_passes'] ?? 0) >= 2) {
				$modern[] = self::event(BlueprintLiveEventType::THIRD_MAN_COMBINATION, array('originator' => self::role($roles, 'originator'), 'creator' => self::role($roles, 'creator')), 'progressed');
			}
			if (!empty($flags['zone_switch'])) {
				$modern[] = self::event(BlueprintLiveEventType::ISOLATION_CREATED, array('channel' => $channel), 'created_space');
			}
			if ($outcome === 'blocked') {
				$modern[] = self::event(BlueprintLiveEventType::BOX_DEFENDING, array('defender' => self::role($roles, 'defender')), 'shot_block');
			}
		}
		if ($type === 'dribble_completed' && !empty($flags['progresses_attack'])) {
			$modern[] = self::event(BlueprintLiveEventType::PROGRESSIVE_CARRY, array('channel' => $channel, 'carrier' => self::role($roles, 'actor')), 'progressed');
		}
		if ((string) ($event['attack_type'] ?? '') === 'counter') {
			$modern[] = self::event(BlueprintLiveEventType::ATTACKING_TRANSITION, array('tempo' => 'fast', 'channel' => $channel), 'direct_counter');
		}

		$modern = self::unique($modern);
		$tickerCategories = self::tickerCategories($modern);
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'scene_id' => (int) ($event['scene_id'] ?? 0),
			'attack_id' => (int) ($event['attack_id'] ?? 0),
			'primary_event' => array('type' => $type, 'outcome' => $outcome),
			'events' => $modern,
			// Database action keys are intentionally kept separate from engine
			// event ids. The renderer can select one of these only when the
			// corresponding structured event was actually generated.
			'ticker_categories' => $tickerCategories,
			'context' => array(
				'channel' => $channel,
				'tempo' => (string) ($event['attack_type'] ?? '') === 'counter' ? 'fast' : 'controlled',
				'defensive_block' => (string) ($event['phase'] ?? ''),
				'roles' => self::semanticRoles($roles),
			),
		);
	}

	private static function event($type, array $attributes, $outcome) {
		if (!in_array($type, BlueprintLiveEventType::all(), true)) return array();
		return array('type' => $type, 'family' => BlueprintLiveEventType::family($type), 'attributes' => $attributes, 'outcome' => (string) $outcome);
	}

	private static function unique(array $events) {
		$out = array(); $seen = array();
		foreach ($events as $event) {
			if (!is_array($event) || empty($event['type'])) continue;
			$key = (string) $event['type'] . ':' . md5(json_encode($event['attributes'] ?? array()));
			if (isset($seen[$key])) continue;
			$seen[$key] = true; $out[] = $event;
		}
		return $out;
	}

	private static function tickerCategories(array $events) {
		$map = array(
			BlueprintLiveEventType::CUTBACK => array('completed' => 'Cutback_erreicht_Abnehmer', 'intercepted' => 'Cutback_abgefangen', 'blocked' => 'Cutback_geblockt', 'missed' => 'Cutback_verpasst'),
			BlueprintLiveEventType::OVERLAP => array('default' => 'Overlap'),
			BlueprintLiveEventType::UNDERLAP => array('default' => 'Underlap'),
			BlueprintLiveEventType::PROGRESSIVE_CARRY => array('default' => 'Progressive_Carry'),
			BlueprintLiveEventType::LINE_BREAKING_PASS => array('default' => 'Line_Breaking_Pass'),
			BlueprintLiveEventType::BETWEEN_LINES_RECEPTION => array('default' => 'Between_Lines_Reception'),
			BlueprintLiveEventType::BOX_ENTRY => array('default' => 'Box_Entry'),
			BlueprintLiveEventType::COUNTERPRESS => array('recovery' => 'Gegenpressing_Ballgewinn', 'bypassed' => 'Gegenpressing_ueberspielt', 'failed' => 'Gegenpressing_ueberspielt'),
			BlueprintLiveEventType::PRESSING_TRAP => array('success' => 'Pressingfalle_funktioniert', 'bypassed' => 'Pressingfalle_ueberspielt'),
			BlueprintLiveEventType::PRESSING_ESCAPE => array('default' => 'Pressing_Resistenz'),
			BlueprintLiveEventType::RECOVERY_RUN => array('default' => 'Recovery_Run'),
			BlueprintLiveEventType::DEFENSIVE_TRANSITION => array('default' => 'Defensive_Transition'),
			BlueprintLiveEventType::ATTACKING_TRANSITION => array('default' => 'Attacking_Transition'),
			BlueprintLiveEventType::RUN_IN_BEHIND => array('default' => 'Run_In_Behind'),
			BlueprintLiveEventType::THIRD_MAN_COMBINATION => array('default' => 'Third_Man_Combination'),
			BlueprintLiveEventType::ISOLATION_CREATED => array('default' => 'Isolation_1gegen1_erzeugt'),
			BlueprintLiveEventType::GK_DISTRIBUTION => array('default' => 'Keeper_Spieleroeffnung'),
			BlueprintLiveEventType::SWEEPER_KEEPER => array('default' => 'Sweeper_Keeper'),
			BlueprintLiveEventType::GK_PRESSURE => array('default' => 'Keeper_unter_Pressing'),
			BlueprintLiveEventType::DEFENSIVE_SHIFT => array('default' => 'Defensive_Shift'),
			BlueprintLiveEventType::BOX_DEFENDING => array('default' => 'Box_Defending'),
			BlueprintLiveEventType::RUNNER_TRACKING => array('default' => 'Runner_Tracking'),
			BlueprintLiveEventType::DECOY_RUN => array('default' => 'Decoy_Run'),
			BlueprintLiveEventType::PRE_ASSIST => array('default' => 'Pre_Assist'),
		);
		$out = array();
		foreach ($events as $event) {
			$type = (string) ($event['type'] ?? '');
			$outcome = (string) ($event['outcome'] ?? '');
			if (!isset($map[$type])) continue;
			$category = $map[$type][$outcome] ?? ($map[$type]['default'] ?? '');
			if ($category !== '' && !in_array($category, $out, true)) $out[] = $category;
		}
		return $out;
	}

	private static function channel($fineZone, $zone) {
		$text = strtolower($fineZone . ' ' . $zone);
		if (strpos($text, 'halbraum') !== false && strpos($text, 'link') !== false) return 'left_halfspace';
		if (strpos($text, 'halbraum') !== false && strpos($text, 'recht') !== false) return 'right_halfspace';
		if (strpos($text, 'link') !== false || strpos($text, '_l') !== false) return 'left';
		if (strpos($text, 'recht') !== false || strpos($text, '_r') !== false) return 'right';
		return 'center';
	}

	private static function boxEntryVia($assistType) {
		if ($assistType === 'cutback') return 'cutback';
		if ($assistType === 'through_ball') return 'through_ball';
		if (strpos($assistType, 'cross') !== false) return 'cross';
		return 'pass';
	}

	private static function role(array $roles, $key) { return isset($roles[$key]['id']) ? (int) $roles[$key]['id'] : 0; }
	private static function rolePosition(array $roles, $key) { return strtoupper((string) ($roles[$key]['main_position'] ?? $roles[$key]['position'] ?? '')); }
	private static function semanticRoles(array $roles) {
		$map = array('actor' => 'attacker', 'passer' => 'creator', 'receiver' => 'support_player', 'creator' => 'assister', 'defender' => 'defender', 'goalkeeper' => 'goalkeeper', 'opponent' => 'defender');
		$out = array(); foreach ($map as $from => $to) { $id = self::role($roles, $from); if ($id) $out[$to] = $id; } return $out;
	}
}

?>
