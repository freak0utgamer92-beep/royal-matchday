<?php

/**
 * Resolves the manager's structural match behaviour into a live profile.
 *
 * This service deliberately does not touch player strength, chance quality or
 * goal probabilities. Consumers use the profile for pass targets, zone usage,
 * defensive coverage and the amount of quiet possession instead.
 */
class MatchBehaviorService {
	public static function normalizeTempo($value) {
		return self::normalize($value, array('calm', 'normal', 'high'), 'normal');
	}

	public static function normalizeBuildUpRisk($value) {
		return self::normalize($value, array('safe', 'balanced', 'risky'), 'balanced');
	}

	public static function normalizeWidth($value) {
		return self::normalize($value, array('narrow', 'normal', 'wide'), 'normal');
	}

	/** Spatial priority only: it changes target/zone selection, never player strength. */
	public static function normalizeAttackFocus($value) {
		return self::normalize($value, array('balanced', 'left', 'center', 'right'), 'balanced');
	}

	public static function normalizeLeadManagement($value) {
		return self::normalize($value, array('planned', 'control', 'protect'), 'planned');
	}

	public static function normalizeTrailingManagement($value) {
		return self::normalize($value, array('planned', 'attack', 'all_in'), 'planned');
	}

	/** @return array<string,mixed> Effective values for the current score and minute. */
	public static function getProfile(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		$profile = array(
			'tempo' => self::normalizeTempo($team->tempo),
			'buildup_risk' => self::normalizeBuildUpRisk($team->buildupRisk),
			'defensive_width' => self::normalizeWidth($team->defensiveWidth),
			'attacking_width' => self::normalizeWidth($team->attackingWidth),
			'attack_focus' => self::normalizeAttackFocus($team->attackFocus),
			'mode' => 'planned',
			'box_commitment' => 0,
			'rest_defense' => 0,
		);
		$minute = (int) $match->minute;
		$goalDelta = (int) $team->getGoals() - (int) $opponent->getGoals();
		if ($goalDelta > 0 && $minute >= 70) {
			$lead = self::normalizeLeadManagement($team->managementLead);
			if ($lead === 'control') {
				$profile['tempo'] = 'calm';
				$profile['buildup_risk'] = 'safe';
				$profile['mode'] = 'lead_control';
				$profile['rest_defense'] = 1;
			} elseif ($lead === 'protect') {
				$profile['tempo'] = 'calm';
				$profile['buildup_risk'] = 'safe';
				$profile['defensive_width'] = 'narrow';
				$profile['mode'] = 'lead_protect';
				$profile['rest_defense'] = 2;
				$profile['box_commitment'] = -1;
			}
		} elseif ($goalDelta < 0) {
			$setting = $minute >= 85
				? self::normalizeTrailingManagement($team->managementTrailing85)
				: ($minute >= 70 ? self::normalizeTrailingManagement($team->managementTrailing70) : 'planned');
			if ($setting === 'attack') {
				$profile['tempo'] = 'high';
				$profile['buildup_risk'] = 'risky';
				$profile['mode'] = 'chasing';
				$profile['box_commitment'] = 1;
				$profile['rest_defense'] = -1;
			} elseif ($setting === 'all_in') {
				$profile['tempo'] = 'high';
				$profile['buildup_risk'] = 'risky';
				$profile['attacking_width'] = 'wide';
				$profile['mode'] = 'all_in';
				$profile['box_commitment'] = 2;
				$profile['rest_defense'] = -2;
			}
		}
        $v2=TacticsV2Service::team($team);
        if($v2) {
            foreach(array('tempo','buildup_risk','defensive_width','attacking_width','attack_focus') as $key)$profile[$key]=$v2[$key];
            if($profile['attacking_width']==='very_narrow')$profile['attacking_width']='narrow';
            if($profile['attacking_width']==='very_wide')$profile['attacking_width']='wide';
            $profile['box_commitment']=0;$profile['rest_defense']=0;$profile['mode']='tactics_v2';
        }
		return $profile;
	}

	private static function normalize($value, array $allowed, $default) {
		$value = strtolower(trim((string) $value));
		return in_array($value, $allowed, true) ? $value : $default;
	}
}
