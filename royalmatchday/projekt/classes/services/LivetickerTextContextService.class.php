<?php

/**
 * Context filtering for the productive spiel_text based standard ticker.
 *
 * Categories describe what happened. Optional hard/soft metadata on a text
 * row controls how that event may be narrated without inventing details.
 */
class LivetickerTextContextService {
	const SCHEMA_VERSION = 1;

	private static $_schemaAvailable = null;

	public static function textFingerprint($text) {
		$text = self::lowerText((string) $text);
		$text = preg_replace('/\{(?:sp[1-4]|ma[12]|team[12])\}/iu', '{role}', $text);
		$text = preg_replace('/\b\d+\s*:\s*\d+\b/u', '{score}', $text);
		$text = preg_replace('/[^\pL\pN{}]+/u', ' ', $text);
		return trim(preg_replace('/\s+/u', ' ', $text));
	}

	public static function textOpeningFingerprint($text, $wordLimit = 6) {
		$fingerprint = self::textFingerprint($text);
		if ($fingerprint === '') {
			return '';
		}
		$words = preg_split('/\s+/u', $fingerprint, -1, PREG_SPLIT_NO_EMPTY);
		return implode(' ', array_slice($words, 0, max(3, (int) $wordLimit)));
	}

	private static function lowerText($text) {
		return function_exists('mb_strtolower')
			? mb_strtolower((string) $text, 'UTF-8')
			: strtolower((string) $text);
	}

	public static function columnDefinitions() {
		return array(
			'context_hard' => "MEDIUMTEXT NULL",
			'context_soft' => "MEDIUMTEXT NULL",
			'variant_group' => "VARCHAR(80) NOT NULL DEFAULT ''",
			'length_type' => "VARCHAR(12) NOT NULL DEFAULT 'medium'",
			'intensity' => "VARCHAR(16) NOT NULL DEFAULT 'normal'",
			'selection_weight' => "SMALLINT UNSIGNED NOT NULL DEFAULT 100",
			'context_version' => "TINYINT UNSIGNED NOT NULL DEFAULT 1",
		);
	}

	public static function schemaAvailable(DbConnection $db) {
		if (self::$_schemaAvailable !== null) {
			return self::$_schemaAvailable;
		}
		self::$_schemaAvailable = true;
		foreach (array_keys(self::columnDefinitions()) as $column) {
			$result = @$db->connection->query(
				"SHOW COLUMNS FROM `spiel_text` LIKE '" . $db->connection->real_escape_string($column) . "'"
			);
			if (!$result || (int) $result->num_rows < 1) {
				self::$_schemaAvailable = false;
			}
			if ($result) {
				$result->free();
			}
			if (!self::$_schemaAvailable) {
				break;
			}
		}
		return self::$_schemaAvailable;
	}

	public static function resetSchemaCache() {
		self::$_schemaAvailable = null;
	}

	public static function normalizeContextJson($raw) {
		$raw = trim((string) $raw);
		if ($raw === '' || $raw === '{}' || strtolower($raw) === 'null') {
			return '';
		}
		$data = json_decode($raw, true);
		if (!is_array($data)) {
			throw new InvalidArgumentException('Kontext muss ein gueltiges JSON-Objekt sein.');
		}
		$clean = array();
		foreach ($data as $key => $value) {
			$key = preg_replace('/[^a-z0-9_]/i', '', (string) $key);
			if ($key === '') {
				continue;
			}
			if (is_array($value)) {
				$value = array_values(array_unique(array_filter(array_map('strval', $value), 'strlen')));
			} elseif (is_bool($value) || is_numeric($value)) {
				// Keep native scalar values for strict boolean/numeric comparisons.
			} else {
				$value = trim((string) $value);
			}
			if ($value === '' || $value === array()) {
				continue;
			}
			$clean[$key] = $value;
		}
		ksort($clean);
		return count($clean)
			? json_encode($clean, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
			: '';
	}

	/**
	 * @return array{ids:array<int,int>,weights:array<int,int>,groups:array<int,string>,context:array,rejected:int,matched:int,fallback_level:string,scores:array<int,int>}
	 */
	public static function selectCandidates(
		SimulationMatch $match,
		$messageType,
		array $rows,
		array $allowedIds,
		$isHomeActive,
		array $playerNames = array()
	) {
		$allowed = array_fill_keys(array_map('intval', $allowedIds), true);
		$context = self::buildContext($match, $messageType, (bool) $isHomeActive);
		$matched = array();
		$generic = array();
		$rejected = 0;
		foreach ($rows as $row) {
			$id = (int) ($row['id'] ?? 0);
			if ($id < 1 || !isset($allowed[$id])) {
				continue;
			}
			if ($messageType === 'Auswechslung'
					&& preg_match('/(?:soliden?|starken?|schwachen?|guten?|schlechten?) (?:Leistung|Partie)/iu', (string) ($row['nachricht'] ?? ''))) {
				// No performance assessment was supplied by the substitution event.
				// Keep the library intact; select a neutral existing variant instead.
				$rejected++;
				continue;
			}
			if (preg_match('/^(?:Formation_|Taktik_)/', (string) $messageType)
					&& preg_match('/(?:die Mannschaft|ein einzelner Spieler)/iu', (string) ($row['nachricht'] ?? ''))
					&& !preg_match('/\{(?:ma[12]|sp[1-4])\}/', (string) ($row['nachricht'] ?? ''))) {
				// A one-sided observation without a named side/participant cannot
				// be presented as a concrete diagnosis. No invented prose added.
				$rejected++;
				continue;
			}
			if (!self::textRolesAvailable($row, $playerNames)) {
				$rejected++;
				continue;
			}
			if (self::textContradictsTemporalContext($row, $context)) {
				$rejected++;
				continue;
			}
			$hard = self::decodeContext($row['context_hard'] ?? '');
			$soft = self::decodeContext($row['context_soft'] ?? '');
			if (!self::conditionsMatch($hard, $context)) {
				$rejected++;
				continue;
			}
			$hardScore = count($hard) * 8;
			$softScore = self::matchingConditionCount($soft, $context) * 3;
			$score = $hardScore + $softScore;
			$weight = max(1, min(1000, (int) ($row['selection_weight'] ?? 100)));
			$item = array(
				'id' => $id,
				'score' => $score,
				'weight' => $weight,
				'group' => trim((string) ($row['variant_group'] ?? '')),
			);
			if (count($hard) || count($soft)) {
				$matched[] = $item;
			} else {
				$generic[] = $item;
			}
		}

		$pool = array();
		$fallbackLevel = 'generic';
		if (count($matched)) {
			$maxScore = max(array_column($matched, 'score'));
			foreach ($matched as $item) {
				if ((int) $item['score'] >= $maxScore - 2) {
					$pool[] = $item;
				}
			}
			$fallbackLevel = 'context';
		} elseif (count($generic)) {
			$pool = $generic;
		} else {
			// Hard conditions are invariants, not optional ranking preferences.
			// Empty means suppress; never resurrect incompatible candidates.
			$fallbackLevel = 'semantic_suppressed';
		}

		$ids = array();
		$weights = array();
		$scores = array();
		$groups = array();
		foreach ($pool as $item) {
			$id = (int) $item['id'];
			$ids[] = $id;
			$weights[$id] = (int) $item['weight'];
			$scores[$id] = (int) $item['score'];
			$groups[$id] = (string) ($item['group'] ?? '');
		}
		return array(
			'ids' => $ids,
			'weights' => $weights,
			'groups' => $groups,
			'context' => $context,
			'rejected' => $rejected,
			'matched' => count($pool),
			'fallback_level' => $fallbackLevel,
			'scores' => $scores,
		);
	}

	private static function textRolesAvailable(array $row, array $playerNames) {
		$text = (string) ($row['nachricht'] ?? ($row['message'] ?? ''));
		if ($text === '' || !preg_match_all('/\{sp([1-6])\}/i', $text, $matches)) {
			return true;
		}
		foreach (array_unique($matches[1]) as $slot) {
			$index = (int) $slot - 1;
			if (!isset($playerNames[$index]) || trim((string) $playerNames[$index]) === '') {
				return false;
			}
		}
		return true;
	}

	private static function textContradictsTemporalContext(array $row, array $context) {
		$text = (string) ($row['nachricht'] ?? ($row['message'] ?? ''));
		if ($text === '') {
			return false;
		}
		$phase = (string) ($context['minute_phase'] ?? '');
		if (preg_match('/kurz vor (?:Spielende|Schluss)|Schlussphase/iu', $text)
				&& !in_array($phase, array('late', 'stoppage'), true)) {
			return true;
		}
		if (preg_match('/Anfangsphase|fruehe Phase|frühe Phase/iu', $text)
				&& $phase !== 'early') {
			return true;
		}
		$scoreEffect = (string) ($context['score_effect'] ?? 'none');
		if (self::textImpliesFreshLead($text)
				&& !in_array($scoreEffect, array('opening_goal', 'lead_goal'), true)) {
			return true;
		}
		return false;
	}

	private static function textImpliesFreshLead($text) {
		return (bool) preg_match(
			'/\b(?:Führungstreffer|Führung ist erzielt|Die Führung ist erzielt|Das ist die Führung|sorgt für die Führung|zur Führung|Führung für|geht in Führung|geht in Front|bringt [^.!?]{0,60} in Führung|1\s*:\s*0[- ]Führung|eröffnet den Torreigen)\b/iu',
			(string) $text
		);
	}

	public static function buildContext(SimulationMatch $match, $messageType, $isHomeActive) {
		$event = class_exists('StandardMatchEventService')
			? StandardMatchEventService::currentContext($match) : array();
		$flags = isset($event['flags']) && is_array($event['flags']) ? $event['flags'] : array();
		// After a turnover the ball owner is no longer the team whose action
		// is being described. Prefer the recorded event, not current possession.
		$eventTeamId = (int) ($event['team_id'] ?? 0);
		if ($eventTeamId === (int) $match->homeTeam->id) {
			$isHomeActive = true;
		} elseif ($eventTeamId === (int) $match->guestTeam->id) {
			$isHomeActive = false;
		}
		$minute = max(0, (int) $match->minute);
		$homeGoals = (int) $match->homeTeam->getGoals();
		$guestGoals = (int) $match->guestTeam->getGoals();
		$isGoal = self::isGoalEvent($event, $messageType);
		$activeAfter = $isHomeActive ? $homeGoals : $guestGoals;
		$opponentAfter = $isHomeActive ? $guestGoals : $homeGoals;
		$activeBefore = max(0, $activeAfter - ($isGoal ? 1 : 0));
		$scoreEffect = self::scoreEffect($activeBefore, $opponentAfter, $activeAfter, $opponentAfter, $isGoal);
		$competition = class_exists('CompetitionContextService')
			? CompetitionContextService::contextFromSimulationMatch($match)
			: array('competition_type' => 'all', 'phase' => 'all');
		$hasStructuredEvent = !empty($event['event_type']);
		$finishType = (string) ($flags['finish_type'] ?? ($hasStructuredEvent ? '' : ($match->tickerFinishType ?? '')));
		$goalFlavor = (string) ($flags['goal_flavor'] ?? ($hasStructuredEvent ? '' : ($match->tickerGoalFlavor ?? '')));
		$shotOutcome = (string) ($flags['shot_outcome'] ?? ($hasStructuredEvent ? '' : ($match->tickerShotOutcome ?? '')));
		$varDecision = (string) ($flags['var_decision'] ?? ($hasStructuredEvent ? '' : ($match->tickerVarGoalDecision ?? '')));
		$goalLine = (string) ($flags['goal_line_decision'] ?? ($hasStructuredEvent ? '' : ($match->tickerGoalLineDecision ?? '')));
		$framePart = (string) ($flags['frame_part'] ?? ($hasStructuredEvent ? '' : ($match->tickerFramePart ?? '')));
		$assistType = (string) ($flags['assist_type'] ?? ($hasStructuredEvent ? '' : ($match->tickerAssistType ?? '')));
		$reboundSource = (string) ($flags['rebound_origin'] ?? ($hasStructuredEvent ? '' : ($match->tickerReboundOrigin ?? '')));
		$varReason = (string) ($flags['var_reason'] ?? ($hasStructuredEvent ? '' : ($match->tickerVarGoalReason ?? '')));

		return array(
			'minute' => $minute,
			'minute_phase' => self::minutePhase($minute),
			'period' => self::period($match, $minute),
			'event_team' => $isHomeActive ? 'home' : 'away',
			'score_effect' => $scoreEffect,
			'attack_side' => self::normalizeSide((string) ($flags['attack_side'] ?? '')),
			'assist_type' => $assistType,
			'restart_style' => (string) ($flags['restart_style'] ?? ''),
			'finish_type' => $finishType,
			'goal_flavor' => $goalFlavor,
			'shot_outcome' => $shotOutcome,
			'frame_part' => $framePart,
			'rebound_source' => $reboundSource,
			'keeper_action' => self::keeperAction($finishType, $goalFlavor, $shotOutcome),
			'defender_action' => self::defenderAction($goalFlavor, $shotOutcome),
			'after_trick' => !empty($flags['after_trick']),
			'var_reason' => $varReason,
			'var_result' => self::varResult($varDecision, $flags),
			'goal_line_result' => $goalLine,
			'weather' => (string) ($match->weatherType ?? 'sunny'),
			'competition_type' => (string) ($competition['competition_type'] ?? 'all'),
			'competition_phase' => (string) ($competition['phase'] ?? 'all'),
			'flow_phase' => (string) ($flags['flow_phase'] ?? ($match->tickerFlowPhase ?? 'controlled')),
			'quiet_reason' => (string) ($flags['quiet_reason'] ?? ($match->tickerFlowReason ?? 'slow_buildup')),
			'treatment_cause' => (string) ($flags['treatment_cause'] ?? ''),
			'treatment_state' => (string) ($flags['treatment_state'] ?? ''),
			'medical_mechanism' => (string) ($flags['medical_mechanism'] ?? ($match->tickerTreatmentMechanism ?? '')),
			'body_zone' => (string) ($flags['body_zone'] ?? ($match->tickerTreatmentBodyZone ?? '')),
			'contact_type' => (string) ($flags['contact_type'] ?? ($match->tickerTreatmentContactType ?? '')),
			'sprint_context' => self::normalizeSprintContext((string) ($flags['sprint_context'] ?? '')),
			'action_type' => (string) $messageType,
			'scene_category' => (string) ($flags['scene_category'] ?? ''),
		);
	}

	private static function normalizeSprintContext($context) {
		$context = strtolower(trim((string) $context));
		$map = array(
			'sprintduell_nach_konter' => 'counter',
			'sprintduell_nach_steilpass' => 'through_ball',
			'sprintduell_fluegel' => 'wing',
			'sprintduell' => 'generic',
		);
		return isset($map[$context]) ? $map[$context] : $context;
	}

	private static function decodeContext($raw) {
		if (is_array($raw)) {
			return $raw;
		}
		$raw = trim((string) $raw);
		if ($raw === '') {
			return array();
		}
		$data = json_decode($raw, true);
		return is_array($data) ? $data : array();
	}

	private static function conditionsMatch(array $conditions, array $context) {
		foreach ($conditions as $key => $expected) {
			if (!self::conditionMatches($expected, $context[$key] ?? null)) {
				return false;
			}
		}
		return true;
	}

	private static function matchingConditionCount(array $conditions, array $context) {
		$count = 0;
		foreach ($conditions as $key => $expected) {
			if (self::conditionMatches($expected, $context[$key] ?? null)) {
				$count++;
			}
		}
		return $count;
	}

	private static function conditionMatches($expected, $actual) {
		if (is_array($expected)) {
			foreach ($expected as $candidate) {
				if (self::conditionMatches($candidate, $actual)) {
					return true;
				}
			}
			return false;
		}
		if (is_bool($expected)) {
			return (bool) $actual === $expected;
		}
		if (is_numeric($expected) && is_numeric($actual)) {
			return (float) $actual === (float) $expected;
		}
		return strtolower(trim((string) $actual)) === strtolower(trim((string) $expected));
	}

	private static function isGoalEvent(array $event, $messageType) {
		if ((string) ($event['event_type'] ?? '') === 'goal') {
			return true;
		}
		if (!empty($event['event_type'])) return false;
		if (class_exists('MatchTickerViewHelper') && method_exists('MatchTickerViewHelper', 'isActualGoalType')) {
			return MatchTickerViewHelper::isActualGoalType((string) $messageType);
		}
		$type = (string) $messageType;
		return strpos($type, 'Tor') === 0 && strpos($type, 'kein_Tor') === false;
	}

	private static function scoreEffect($activeBefore, $opponentBefore, $activeAfter, $opponentAfter, $isGoal) {
		if (!$isGoal) {
			return 'none';
		}
		if ($activeBefore === 0 && $opponentBefore === 0) {
			return 'opening_goal';
		}
		if ($activeBefore < $opponentBefore && $activeAfter === $opponentAfter) {
			return 'equalizer';
		}
		if ($activeBefore === $opponentBefore && $activeAfter > $opponentAfter) {
			return 'lead_goal';
		}
		if ($activeBefore > $opponentBefore) {
			return 'extends_lead';
		}
		return 'comeback_goal';
	}

	private static function minutePhase($minute) {
		if ($minute <= 15) return 'early';
		if ($minute <= 45) return 'first_half';
		if ($minute <= 74) return 'second_half';
		if ($minute <= 89) return 'late';
		if ($minute <= 90) return 'late';
		return 'stoppage';
	}

	private static function period(SimulationMatch $match, $minute) {
		$regularEnd = max(90, (int) $match->regularTimeEndMinute);
		if (empty($match->extraTimeStarted) || $minute <= $regularEnd) {
			return 'regular';
		}
		$extraElapsed = $minute - $regularEnd;
		$firstExtraEnd = 15 + max(0, (int) $match->extraFirstHalfStoppageMinutes);
		return $extraElapsed <= $firstExtraEnd ? 'extra_time_first' : 'extra_time_second';
	}

	private static function normalizeSide($side) {
		$side = strtolower(trim((string) $side));
		if (strpos($side, 'left') !== false || strpos($side, 'links') !== false) return 'left';
		if (strpos($side, 'right') !== false || strpos($side, 'rechts') !== false) return 'right';
		if ($side !== '') return 'center';
		return '';
	}

	private static function keeperAction($finishType, $goalFlavor, $shotOutcome) {
		if ($finishType === 'nutmeg_goalkeeper') return 'nutmegged';
		if ($goalFlavor === 'keeper_error') return 'handling_error';
		if ($goalFlavor === 'keeper_positioning') return 'positioning_error';
		if ($shotOutcome === 'saved') return 'save';
		return '';
	}

	private static function defenderAction($goalFlavor, $shotOutcome) {
		if ($goalFlavor === 'defensive_pass_error') return 'failed_clearance';
		if ($shotOutcome === 'goal_line_clearance') return 'line_clearance';
		if ($shotOutcome === 'blocked') return 'block_attempt';
		return '';
	}

	private static function varResult($decision, array $flags) {
		$explicit = (string) ($flags['var_result'] ?? '');
		if ($explicit !== '') return $explicit;
		if ($decision === 'overturned') return 'overturned';
		if ($decision === 'confirmed' || $decision === 'confirmed_goal') return 'confirmed';
		if ((string) ($flags['var_decision'] ?? '') === 'no_penalty') return 'overturned';
		return '';
	}
}
