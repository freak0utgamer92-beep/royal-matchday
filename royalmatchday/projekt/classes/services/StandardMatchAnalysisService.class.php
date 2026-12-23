<?php
require_once __DIR__.'/MatchEventMetrics.class.php';

/**
 * Builds the Match-Hub analysis from the same neutral events that feed the
 * productive standard ticker. It never re-simulates a result and never claims
 * a tactical effect without measured actions.
 */
class StandardMatchAnalysisService {

	public static function build(DbConnection $db, array $match) {
		$matchId = (int) ($match['match_id'] ?? $match['id'] ?? 0);
		$homeId = (int) ($match['match_home_id'] ?? 0);
		$guestId = (int) ($match['match_guest_id'] ?? 0);
		$empty = self::emptyAnalysis($match);
		if ($matchId < 1) {
			return $empty;
		}

		$ledgerEvents = self::loadLedgerEvents($db, $matchId);
		$legacyEvents = self::loadLegacyEvents($db, $matchId, $homeId, $guestId);
		$events = self::mergeEvents($ledgerEvents, $legacyEvents);
		$source = count($ledgerEvents)
			? (count($events) > count($ledgerEvents) ? 'event_ledger+matchreport' : 'event_ledger')
			: 'matchreport';
		if (!count($events)) {
			return $empty;
		}
		$totalEventCount = count($events);
		$currentMinute = max(0, (int) ($match['match_minutes'] ?? $match['minutes'] ?? 0));
		$isFinished = !empty($match['match_simulated']) || !empty($match['berechnet']);
		$isLivePresentation = !$isFinished && !empty($match['match_live_presentation']);
		$visiblePresentationEventIds = $isLivePresentation
			? self::visiblePresentationEventIds($db, $matchId)
			: array();
		$maxEventMinute = 0;
		foreach ($events as $event) {
			$maxEventMinute = max($maxEventMinute, max(0, (int) ($event['minute'] ?? 0)));
		}
		if (!$isFinished) {
			$events = array_values(array_filter($events, function ($event) use ($currentMinute, $isLivePresentation, $visiblePresentationEventIds) {
				$minute = max(0, (int) ($event['minute'] ?? 0));
				if ($minute < $currentMinute || (!$isLivePresentation && $minute <= $currentMinute)) {
					return true;
				}
				$eventId = (int) ($event['event_id'] ?? 0);
				return $minute === $currentMinute && $eventId > 0 && isset($visiblePresentationEventIds[$eventId]);
			}));
		}
		$visibleEventCount = count($events);
		$diagnostics = array(
			'current_minute' => $currentMinute,
			'event_count_total' => $totalEventCount,
			'event_count_visible' => $visibleEventCount,
			'future_event_count' => max(0, $totalEventCount - $visibleEventCount),
			'max_event_minute' => $maxEventMinute,
			'is_finished' => $isFinished,
		);
		if (!$visibleEventCount) {
			$empty['source'] = $source;
			$empty['diagnostics'] = $diagnostics;
			return $empty;
		}
		usort($events, function ($a, $b) {
			$minuteA = (int) ($a['minute'] ?? 0);
			$minuteB = (int) ($b['minute'] ?? 0);
			if ($minuteA !== $minuteB) {
				return $minuteA < $minuteB ? -1 : 1;
			}
			$eventA = (int) ($a['event_id'] ?? 0);
			$eventB = (int) ($b['event_id'] ?? 0);
			return $eventA <=> $eventB;
		});

		$teams = array(
			'home' => self::emptyTeam((string) ($match['match_home_name'] ?? 'Heim')),
			'guest' => self::emptyTeam((string) ($match['match_guest_name'] ?? 'Gast')),
		);
		$seenEvents = array();
		$seenAttacks = array('home' => array(), 'guest' => array());
		$zoneSamples = array('home' => array(), 'guest' => array());
		$recentZoneEvents = array('home' => array(), 'guest' => array());
		$latestZoneSnapshot = array();
		$latestAttackSnapshot = array();
		$plans = array('home' => array(), 'guest' => array());
		$initialPlans = array('home' => array(), 'guest' => array());
		$seenCounterAttacks = array('home' => array(), 'guest' => array());
		$recent = array();
		$momentum = array();
		$legacyMomentum = array('home' => 0.0, 'guest' => 0.0);
		$lastMomentumMinute = 0;

		foreach ($events as $event) {
			$eventId = (int) ($event['event_id'] ?? 0);
			if ($eventId > 0 && isset($seenEvents[$eventId])) {
				continue;
			}
			if ($eventId > 0) {
				$seenEvents[$eventId] = true;
			}
			$teamId = (int) ($event['team_id'] ?? 0);
			$key = $teamId === $homeId ? 'home' : ($teamId === $guestId ? 'guest' : '');
			if ($key === '') {
				continue;
			}
			$type = (string) ($event['event_type'] ?? '');
            if(!empty($event['flags']['penalty_shootout']))continue;
			$outcome = (string) ($event['outcome'] ?? '');
			$minute = max(0, (int) ($event['minute'] ?? 0));
			$attackId = (int) ($event['attack_id'] ?? 0);
			$quality = (int) ($event['chance_quality'] ?? ($event['flags']['chance_quality'] ?? 0));
			$importance = (int) ($event['importance'] ?? 0);
			$zone = self::normalizeZone((string) ($event['zone'] ?? 'MM'));

			$teams[$key]['events']++;
			$teams[$key]['zones'][$zone] = (int) ($teams[$key]['zones'][$zone] ?? 0) + 1;
			if (self::countsForAttackZone($type)) {
				$teams[$key]['attack_zones'][$zone] = (int) ($teams[$key]['attack_zones'][$zone] ?? 0) + 1;
				$recentZoneEvents[$key][] = $zone;
				if (count($recentZoneEvents[$key]) > 24) {
					array_shift($recentZoneEvents[$key]);
				}
			}
			if ($attackId > 0) {
				$seenAttacks[$key][$attackId] = true;
			}
			if (MatchEventMetrics::isCompletedPass($event)) {
				$teams[$key]['passes_completed']++;
			} elseif (MatchEventMetrics::isFailedPass($event)) {
				$passTeamId = MatchEventMetrics::passTeamId($event);
				$passKey = $passTeamId === $homeId ? 'home' : ($passTeamId === $guestId ? 'guest' : $key);
				$teams[$passKey]['passes_failed']++;
				if ($type === 'pass_intercepted') {
					$other = $key === 'home' ? 'guest' : 'home';
					$teams[$other]['interceptions']++;
				}
			}
			if ($type==='duel_ball_won') {
				$teams[$key]['duels_won']++;
			}
			if (MatchEventMetrics::isCornerOccurrence($event)) {
				$teams[$key]['corners']++;
			}
			if (in_array($type, array('yellow_card', 'second_yellow_card', 'red_card'), true)) {
				$teams[$key]['cards']++;
			}
			if ($type === 'duel_ball_won' && substr($zone, 0, 1) === 'A') {
				$teams[$key]['high_regains']++;
			}
			if (MatchEventMetrics::isAttempt($event)) {
				$teams[$key]['shots']++;
				$teams[$key]['chance_quality_total'] += $quality;
				if ($quality >= 61 || !empty($event['flags']['big_chance'])) {
					$teams[$key]['big_chances']++;
				}
				if ($outcome === 'blocked') {
					$teams[$key]['blocked_shots']++;
				} elseif ($outcome === 'saved') {
					$teams[$key]['saved_shots']++;
				}
			}
			if ($type === 'goal' || (in_array($type, array('free_kick', 'penalty'), true) && $outcome === 'goal')) {
				$teams[$key]['goals']++;
			}
			if (($event['flags']['physical_model']??'')==='discrete_pitch_v1'?!empty($event['flags']['counterattack']):(string) ($event['attack_type'] ?? '') === 'counter') {
				$teams[$key]['counter_events']++;
				if ($attackId > 0) {
					$seenCounterAttacks[$key][$event['flags']['transition_ball_win_event_id']??$attackId] = true;
				}
				if (MatchEventMetrics::isAttempt($event)) {
					$teams[$key]['counter_shots']++;
				}
				if ($type === 'goal' || (in_array($type, array('free_kick', 'penalty'), true) && $outcome === 'goal')) {
					$teams[$key]['counter_goals']++;
				}
			}
			$phase = (string) ($event['phase'] ?? '');
			if ($phase !== '') {
				$teams[$key]['phases'][$phase] = (int) ($teams[$key]['phases'][$phase] ?? 0) + 1;
			}
			foreach ((array) ($event['tactical_effects'] ?? array()) as $effect) {
				$effect = (string) $effect;
				if ($effect !== '') {
					$teams[$key]['effects'][$effect] = (int) ($teams[$key]['effects'][$effect] ?? 0) + 1;
				}
			}
			if (!empty($event['match_plan']) && is_array($event['match_plan'])) {
				if (!count($initialPlans[$key])) {
					$initialPlans[$key] = $event['match_plan'];
				}
				$plans[$key] = $event['match_plan'];
			}
			if (!empty($event['zone_snapshot']) && is_array($event['zone_snapshot'])) {
				$latestZoneSnapshot = self::sanitizeZoneSnapshot($event['zone_snapshot']);
			}
			if (!empty($event['attack_zones_snapshot']) && is_array($event['attack_zones_snapshot'])) {
				$latestAttackSnapshot = self::sanitizeAttackSnapshot($event['attack_zones_snapshot']);
			}
			/*
			 * Ältere Journale besitzen häufig noch keinen aussagekräftigen
			 * zone_control-Wert. In diesem Fall wird die tatsächlich ausgeführte
			 * Aktion bewertet, damit die Anzeige nicht bei 50:50 einfriert.
			 */
			$control = max(0, min(100, (int) ($event['zone_control'] ?? 50)));
			if (!isset($event['zone_control']) || $control === 50) {
				$actionImpact = 4 + min(15, (int) round($importance / 7));
				if (in_array($type, array('goal', 'penalty'), true)) {
					$actionImpact += 14;
				} elseif (in_array($type, array('shot', 'free_kick', 'corner'), true)) {
					$actionImpact += 9;
				} elseif (in_array($type, array('duel_ball_won', 'pass_intercepted', 'dribble_completed'), true)) {
					$actionImpact += 5;
				} elseif (in_array($type, array('pass_completed', 'long_pass_completed'), true)) {
					$actionImpact += 2;
				}
				if ($quality > 0) {
					$actionImpact += min(10, (int) round($quality / 10));
				}
				$control = max(51, min(88, 50 + $actionImpact));
			}
			if (!isset($zoneSamples[$key][$zone])) {
				$zoneSamples[$key][$zone] = array();
			}
			$zoneSamples[$key][$zone][] = $control;
			if (count($zoneSamples[$key][$zone]) > 6) {
				array_shift($zoneSamples[$key][$zone]);
			}
			$teams[$key]['zone_control_total'] += $control;
			$teams[$key]['zone_control_samples']++;

			/*
			 * Das Ereignisjournal bleibt die verlässliche Langzeitquelle. Ein
			 * Snapshot kann bei getrennten Cron-Aufrufen wieder nahe 50:50
			 * beginnen; deshalb wird er mit dem aus allen bisherigen Ereignissen
			 * rekonstruierten Momentum verbunden.
			 */
			$elapsed = max(1, $minute - $lastMomentumMinute);
			$legacyMomentum['home'] *= pow(.975, $elapsed);
			$legacyMomentum['guest'] *= pow(.975, $elapsed);
			$weight = self::momentumWeight($type, $importance, $quality);
			if ($type === 'pass_intercepted') {
				$legacyMomentum[$key] -= $weight;
				$legacyMomentum[$key === 'home' ? 'guest' : 'home'] += $weight;
			} elseif (in_array($type, array('yellow_card', 'second_yellow_card', 'red_card', 'injury'), true)) {
				$legacyMomentum[$key] -= $weight;
			} else {
				$legacyMomentum[$key] += $weight;
			}
			$eventHomePct = max(5, min(95, (int) round(
				50 + ($legacyMomentum['home'] - $legacyMomentum['guest']) * 3
			)));
			if (!empty($event['momentum_snapshot']) && is_array($event['momentum_snapshot'])) {
				$snapshotHomePct = max(5, min(95, (int) ($event['momentum_snapshot']['home_pct'] ?? 50)));
				$homePct = (int) round($snapshotHomePct * .4 + $eventHomePct * .6);
			} else {
				$homePct = $eventHomePct;
			}
			$momentum[] = array('minute' => $minute, 'home_pct' => $homePct, 'guest_pct' => 100 - $homePct);
			$lastMomentumMinute = $minute;
			if ($importance >= 45 || in_array($type, array(
				'goal', 'shot', 'duel_ball_won', 'pass_intercepted', 'corner',
				'free_kick', 'penalty', 'yellow_card', 'second_yellow_card',
				'red_card', 'injury', 'tactical_change',
			), true)) {
				$recent[] = self::recentEvent($event, $key);
			}
		}

		$discipline = MatchEventMetrics::cardCounts($events);
		foreach (array('home', 'guest') as $key) {
			$teamId = $key === 'home' ? $homeId : $guestId;
			$teams[$key]['cards'] = (int) ($discipline[$teamId]['cards'] ?? 0);
			$teams[$key]['attacks'] = count($seenAttacks[$key]);
			$teams[$key]['counter_attacks'] = count($seenCounterAttacks[$key]);
			$passTotal = $teams[$key]['passes_completed'] + $teams[$key]['passes_failed'];
			$teams[$key]['pass_accuracy'] = $passTotal > 0
				? (int) round(100 * $teams[$key]['passes_completed'] / $passTotal) : 0;
			$teams[$key]['average_chance_quality'] = $teams[$key]['shots'] > 0
				? (int) round($teams[$key]['chance_quality_total'] / $teams[$key]['shots']) : 0;
			$teams[$key]['xg'] = round($teams[$key]['chance_quality_total'] / 100, 2);
			$teams[$key]['average_zone_control'] = $teams[$key]['zone_control_samples'] > 0
				? (int) round($teams[$key]['zone_control_total'] / $teams[$key]['zone_control_samples']) : 50;
			$teams[$key]['dominant_phase'] = self::dominantLabel($teams[$key]['phases']);
		}

		$derivedZoneControl = self::buildZoneComparison($zoneSamples, $plans);
		$zoneControl = count($latestZoneSnapshot)
			? self::blendZoneSnapshots($latestZoneSnapshot, $derivedZoneControl, .25)
			: $derivedZoneControl;
		$recentZoneCounts = array('home' => array(), 'guest' => array());
		foreach (array('home', 'guest') as $key) {
			foreach ($recentZoneEvents[$key] as $recentZone) {
				$recentZoneCounts[$key][$recentZone] = (int) ($recentZoneCounts[$key][$recentZone] ?? 0) + 1;
			}
		}
		$derivedAttackZones = array(
			'home' => self::buildAttackZones($isFinished
				? $teams['home']['attack_zones']
				: (count($recentZoneCounts['home']) ? $recentZoneCounts['home'] : $teams['home']['attack_zones'])),
			'guest' => self::buildAttackZones($isFinished
				? $teams['guest']['attack_zones']
				: (count($recentZoneCounts['guest']) ? $recentZoneCounts['guest'] : $teams['guest']['attack_zones'])),
		);
		$attackZones = !$isFinished && count($latestAttackSnapshot)
			? self::blendAttackSnapshots($latestAttackSnapshot, $derivedAttackZones, .20)
			: $derivedAttackZones;
		$momentumBars = self::sampleMomentum($momentum, 36);
		usort($recent, function ($a, $b) {
			if ((int) $a['minute'] !== (int) $b['minute']) {
				return (int) $b['minute'] - (int) $a['minute'];
			}
			return (int) $b['event_id'] - (int) $a['event_id'];
		});

		$reportInterventions = self::loadReportInterventions($db, $matchId, $isLivePresentation);
		if (!$isFinished) {
			$reportInterventions = array_values(array_filter($reportInterventions, function ($row) use ($currentMinute) {
				return max(0, (int) ($row['minute'] ?? 0)) <= $currentMinute;
			}));
		}
		$explanation = self::buildTacticalExplanation(
			$match, $teams, $initialPlans, $plans, $events, $reportInterventions, $isFinished
		);

		return array(
			'available' => true,
			'source' => $source,
			'possession_ticks' => MatchEventMetrics::possessionTicks($events),
			'home' => $teams['home'],
			'guest' => $teams['guest'],
			'insights' => self::buildInsights($teams['home'], $teams['guest']),
			'verdict' => self::buildVerdict($teams['home'], $teams['guest']),
			'explanation' => $explanation,
			'zone_control' => $zoneControl,
			'attack_zones' => $attackZones,
			'tactics' => array(
				'home' => self::normalizePlan($plans['home']),
				'guest' => self::normalizePlan($plans['guest']),
				'comparison' => self::buildTacticComparison($plans),
			),
			'momentum' => $momentumBars,
			'recent_events' => array_slice($recent, 0, 8),
			'diagnostics' => $diagnostics,
		);
	}

	private static function loadLedgerEvents(DbConnection $db, $matchId) {
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		if (!class_exists('StandardMatchEventLedgerService', false)) {
			$file = $base . '/classes/services/StandardMatchEventLedgerService.class.php';
			if (is_file($file)) {
				require_once $file;
			}
		}
		return class_exists('StandardMatchEventLedgerService', false)
			? StandardMatchEventLedgerService::loadEvents($db, $matchId, 10000) : array();
	}

	private static function mergeEvents(array $ledgerEvents, array $legacyEvents) {
		$events = array();
		$seenIds = array();
		$seenSignatures = array();
		$nextSyntheticId = 0;
		foreach (array_merge($ledgerEvents, $legacyEvents) as $event) {
			$nextSyntheticId = max($nextSyntheticId, (int) ($event['event_id'] ?? 0));
		}
		foreach (array($ledgerEvents, $legacyEvents) as $sourceEvents) {
			foreach ($sourceEvents as $event) {
				$eventId = (int) ($event['event_id'] ?? 0);
				$signature = implode('|', array(
					$eventId,
					(int) ($event['minute'] ?? 0),
					(int) ($event['team_id'] ?? 0),
					(string) ($event['event_type'] ?? ''),
					(int) ($event['attack_id'] ?? 0),
					(string) ($event['zone'] ?? ''),
					(string) ($event['outcome'] ?? ''),
				));
				if (isset($seenSignatures[$signature])) {
					continue;
				}
				$seenSignatures[$signature] = true;
				if ($eventId > 0) {
					/*
					 * Vor diesem Fix begann die Sequenz in jedem Cron-Prozess
					 * erneut. Solche älteren Matchreport-Zeilen dürfen trotz
					 * gleicher event_id nicht als Duplikat verschwinden.
					 */
					if (isset($seenIds[$eventId])) {
						$eventId = ++$nextSyntheticId;
						$event['event_id'] = $eventId;
					}
					$seenIds[$eventId] = true;
				}
				$events[] = $event;
			}
		}
		return $events;
	}

	private static function loadLegacyEvents(DbConnection $db, $matchId, $homeId, $guestId) {
		$events = array();
		try {
			$result = $db->querySelect(
				'minute, active_home, event_id, attack_id, event_type, event_context, chance_quality',
				'matchreport',
				'match_id = %d AND event_id > 0',
				array((int) $matchId),
				5000
			);
			while ($row = $result->fetch_array()) {
				$ctx = json_decode((string) ($row['event_context'] ?? ''), true);
				if (!is_array($ctx)) {
					$ctx = array();
				}
				$ctx['event_id'] = (int) ($row['event_id'] ?? $ctx['event_id'] ?? 0);
				$ctx['attack_id'] = (int) ($row['attack_id'] ?? $ctx['attack_id'] ?? 0);
				$ctx['event_type'] = (string) ($row['event_type'] ?? $ctx['event_type'] ?? '');
				$ctx['chance_quality'] = (int) ($row['chance_quality'] ?? $ctx['chance_quality'] ?? 0);
				$ctx['minute'] = (int) ($row['minute'] ?? $ctx['minute'] ?? 0);
				if ((int) ($ctx['team_id'] ?? 0) < 1) {
					$ctx['team_id'] = !empty($row['active_home']) ? (int) $homeId : (int) $guestId;
				}
				$events[] = $ctx;
			}
			$result->free();
		} catch (Throwable $e) {
			return array();
		}
		return $events;
	}

	private static function visiblePresentationEventIds(DbConnection $db, $matchId) {
		$ids = array();
		try {
			$result = $db->querySelect(
				'event_id',
				'matchreport',
				'match_id = %d AND event_id > 0 AND live_visible_at > 0 AND live_visible_at <= %d',
				array((int) $matchId, time()),
				5000
			);
			while ($row = $result->fetch_array()) {
				$ids[(int) ($row['event_id'] ?? 0)] = true;
			}
			$result->free();
		} catch (Throwable $e) {
			return array();
		}
		return $ids;
	}

	private static function loadReportInterventions(DbConnection $db, $matchId, $visibleOnly = false) {
		$rows = array();
		try {
			$where = "MR.match_id = %d AND ST.aktion = 'Auswechslung'";
			$params = array((int) $matchId);
			if ($visibleOnly) {
				$where .= ' AND MR.live_visible_at > 0 AND MR.live_visible_at <= %d';
				$params[] = time();
			}
			$result = $db->querySelect(
				'MR.minute, MR.active_home, MR.playernames, MR.event_type, MR.event_context',
				'matchreport MR INNER JOIN spiel_text ST ON ST.id = MR.message_id',
				$where,
				$params,
				50
			);
			while ($row = $result->fetch_array()) {
				$rows[] = $row;
			}
			$result->free();
		} catch (Throwable $e) {
			return array();
		}
		return $rows;
	}

	private static function buildTacticalExplanation(array $match, array $teams, array $initialPlans, array $plans, array $events, array $interventions, $isFinished) {
		$base = defined('BASE_FOLDER') ? rtrim(BASE_FOLDER, '/\\') : dirname(dirname(__DIR__));
		if (!class_exists('MatchTacticalExplanationService', false)) {
			$file = $base . '/classes/services/MatchTacticalExplanationService.class.php';
			if (is_file($file)) {
				require_once $file;
			}
		}
		return class_exists('MatchTacticalExplanationService', false)
			? MatchTacticalExplanationService::build($match, $teams, $initialPlans, $plans, $events, $interventions, $isFinished)
			: array();
	}

	private static function emptyAnalysis(array $match) {
		return array(
			'available' => false,
			'source' => '',
			'home' => self::emptyTeam((string) ($match['match_home_name'] ?? 'Heim')),
			'guest' => self::emptyTeam((string) ($match['match_guest_name'] ?? 'Gast')),
			'insights' => array(),
			'verdict' => '',
			'explanation' => array(),
			'zone_control' => self::neutralZones(),
			'attack_zones' => array('home' => array('left' => 33, 'centre' => 34, 'right' => 33), 'guest' => array('left' => 33, 'centre' => 34, 'right' => 33)),
			'tactics' => array('home' => self::normalizePlan(array()), 'guest' => self::normalizePlan(array()), 'comparison' => array()),
			'momentum' => array(),
			'recent_events' => array(),
			'diagnostics' => array(
				'current_minute' => max(0, (int) ($match['match_minutes'] ?? $match['minutes'] ?? 0)),
				'event_count_total' => 0,
				'event_count_visible' => 0,
				'future_event_count' => 0,
				'max_event_minute' => 0,
				'is_finished' => !empty($match['match_simulated']) || !empty($match['berechnet']),
			),
		);
	}

	private static function emptyTeam($name) {
		return array(
			'name' => $name, 'events' => 0, 'attacks' => 0, 'shots' => 0, 'goals' => 0,
			'corners' => 0, 'cards' => 0,
			'passes_completed' => 0, 'passes_failed' => 0, 'pass_accuracy' => 0,
			'duels_won' => 0, 'chance_quality_total' => 0, 'average_chance_quality' => 0,
			'xg' => 0.0, 'big_chances' => 0, 'blocked_shots' => 0, 'saved_shots' => 0,
			'interceptions' => 0, 'high_regains' => 0, 'counter_events' => 0,
			'counter_attacks' => 0, 'counter_shots' => 0, 'counter_goals' => 0,
			'zone_control_total' => 0, 'zone_control_samples' => 0,
			'average_zone_control' => 50, 'zones' => array(),
			'attack_zones' => array(), 'phases' => array(),
			'effects' => array(), 'dominant_phase' => 'Ausgeglichen',
		);
	}

	private static function normalizeZone($zone) {
		$zone = strtoupper(trim((string) $zone));
		return preg_match('/^[DMA][LMR]$/', $zone) ? $zone : 'MM';
	}

	private static function dominantLabel(array $phases) {
		if (!count($phases)) {
			return 'Ausgeglichen';
		}
		arsort($phases);
		$key = (string) key($phases);
		$labels = array(
			'ruhiger_spielaufbau' => 'Ruhiger Spielaufbau',
			'angriff_ueber_aussen' => 'Angriffe über außen',
			'hohes_pressing' => 'Hohes Pressing',
			'konter' => 'Konterspiel',
			'druckphase' => 'Offensive Druckphase',
			'tiefer_block' => 'Tiefer Abwehrblock',
			'schlussoffensive' => 'Schlussoffensive',
			'ergebnisverwaltung' => 'Ergebnisverwaltung',
		);
		return $labels[$key] ?? ucfirst(str_replace('_', ' ', $key));
	}

	private static function buildAttackZones(array $zones) {
		$counts = array('left' => 0, 'centre' => 0, 'right' => 0);
		foreach ($zones as $zone => $count) {
			$side = substr((string) $zone, 1, 1);
			if ($side === 'L') {
				$counts['left'] += (int) $count;
			} elseif ($side === 'R') {
				$counts['right'] += (int) $count;
			} else {
				$counts['centre'] += (int) $count;
			}
		}
		$total = array_sum($counts);
		if ($total < 1) {
			return array('left' => 33, 'centre' => 34, 'right' => 33);
		}
		$left = (int) round(100 * $counts['left'] / $total);
		$right = (int) round(100 * $counts['right'] / $total);
		return array('left' => $left, 'centre' => max(0, 100 - $left - $right), 'right' => $right);
	}

	private static function countsForAttackZone($eventType) {
		return in_array((string) $eventType, array(
			'pass_completed', 'long_pass_completed', 'cross', 'duel_ball_won', 'dribble_completed',
			'throw_in', 'corner', 'free_kick', 'penalty', 'shot', 'goal',
		), true);
	}

	private static function neutralZones() {
		$out = array();
		foreach (array('DL', 'DM', 'DR', 'ML', 'MM', 'MR', 'AL', 'AM', 'AR') as $zone) {
			$out[$zone] = array('home' => 50, 'guest' => 50);
		}
		return $out;
	}

	private static function buildZoneComparison(array $samples, array $plans) {
		$result = self::neutralZones();
		foreach ($result as $zone => $neutral) {
			$homeSamples = isset($samples['home'][$zone]) ? (array) $samples['home'][$zone] : array();
			$guestSamples = isset($samples['guest'][$zone]) ? (array) $samples['guest'][$zone] : array();
			$homeCount = count($homeSamples);
			$guestCount = count($guestSamples);
			$home = $homeCount
				? array_sum($homeSamples) / $homeCount
				: (float) ($plans['home']['zone_control'][$zone] ?? 50);
			$guestPerspective = $guestCount
				? array_sum($guestSamples) / $guestCount
				: (float) ($plans['guest']['zone_control'][$zone] ?? 50);
			$homeFromGuest = 100 - $guestPerspective;
			$qualityHome = ($home + $homeFromGuest) / 2;
			$activityTotal = $homeCount + $guestCount;
			$activityHome = $activityTotal > 0
				? 100 * $homeCount / $activityTotal
				: 50;
			$homePlan = (float) ($plans['home']['zone_control'][$zone] ?? 50);
			$guestPlan = (float) ($plans['guest']['zone_control'][$zone] ?? 50);
			$planHome = ($homePlan + (100 - $guestPlan)) / 2;
			$homePct = (int) round(
				$qualityHome * .50
				+ $activityHome * .40
				+ $planHome * .10
			);
			$homePct = max(10, min(90, $homePct));
			$result[$zone] = array('home' => $homePct, 'guest' => 100 - $homePct);
		}
		return $result;
	}

	private static function blendZoneSnapshots(array $snapshot, array $derived, $snapshotWeight) {
		$out = array();
		$snapshotWeight = max(0.0, min(1.0, (float) $snapshotWeight));
		foreach (self::neutralZones() as $zone => $neutral) {
			$snapshotHome = (int) ($snapshot[$zone]['home'] ?? 50);
			$derivedHome = (int) ($derived[$zone]['home'] ?? 50);
			$home = (int) round(
				$snapshotHome * $snapshotWeight + $derivedHome * (1 - $snapshotWeight)
			);
			$home = max(5, min(95, $home));
			$out[$zone] = array('home' => $home, 'guest' => 100 - $home);
		}
		return $out;
	}

	private static function blendAttackSnapshots(array $snapshot, array $derived, $snapshotWeight) {
		$out = array();
		$snapshotWeight = max(0.0, min(1.0, (float) $snapshotWeight));
		foreach (array('home', 'guest') as $side) {
			$left = (int) round(
				(int) ($snapshot[$side]['left'] ?? 33) * $snapshotWeight
				+ (int) ($derived[$side]['left'] ?? 33) * (1 - $snapshotWeight)
			);
			$right = (int) round(
				(int) ($snapshot[$side]['right'] ?? 33) * $snapshotWeight
				+ (int) ($derived[$side]['right'] ?? 33) * (1 - $snapshotWeight)
			);
			$left = max(0, min(100, $left));
			$right = max(0, min(100 - $left, $right));
			$out[$side] = array(
				'left' => $left,
				'centre' => max(0, 100 - $left - $right),
				'right' => $right,
			);
		}
		return $out;
	}

	private static function sanitizeZoneSnapshot(array $snapshot) {
		$out = array();
		foreach (self::neutralZones() as $zone => $neutral) {
			$value = isset($snapshot[$zone]) && is_array($snapshot[$zone]) ? $snapshot[$zone] : $neutral;
			$home = max(5, min(95, (int) ($value['home'] ?? 50)));
			$out[$zone] = array('home' => $home, 'guest' => 100 - $home);
		}
		return $out;
	}

	private static function sanitizeAttackSnapshot(array $snapshot) {
		$out = array();
		foreach (array('home', 'guest') as $key) {
			$values = isset($snapshot[$key]) && is_array($snapshot[$key]) ? $snapshot[$key] : array();
			$left = max(0, (int) ($values['left'] ?? 33));
			$centre = max(0, (int) ($values['centre'] ?? 34));
			$right = max(0, (int) ($values['right'] ?? 33));
			$total = $left + $centre + $right;
			if ($total < 1) {
				$out[$key] = array('left' => 33, 'centre' => 34, 'right' => 33);
				continue;
			}
			$left = (int) round(100 * $left / $total);
			$right = (int) round(100 * $right / $total);
			$out[$key] = array('left' => $left, 'centre' => max(0, 100 - $left - $right), 'right' => $right);
		}
		return $out;
	}

	private static function normalizePlan(array $plan) {
		$formation = (string) ($plan['formation'] ?? '4-4-2');
		$layout = self::ensureFormationLayout(
			!empty($plan['formation_layout']) && is_array($plan['formation_layout'])
				? $plan['formation_layout'] : array(),
			$formation
		);
		return array(
			'formation' => $formation !== '' ? $formation : '4-4-2',
			// These are the three explicit choices made in the formation screen.
			// Keep the derived style only for internal analysis compatibility; it is
			// deliberately not shown as a fourth, invisible manager instruction.
			'instructions' => self::instructionLabels($plan),
			'offensive' => (int) ($plan['offensive'] ?? 50),
			'pressing' => (int) ($plan['pressing_intensity'] ?? 50),
			'compactness' => (int) ($plan['compactness'] ?? 50),
			'counter' => (string) ($plan['transition_attack'] ?? '') === 'counter' ? 80 : 35,
			'width' => (int) ($plan['width_value'] ?? 50),
			'tempo' => (int) ($plan['tempo'] ?? 50),
			'fitness' => (int) ($plan['fitness'] ?? 50),
			'morale' => (int) ($plan['morale'] ?? 50),
			'layout' => $layout,
		);
	}

	private static function instructionLabels(array $plan) {
		$def = array('deep_line' => 'Tief stehen', 'high_line' => 'Hohe Linie', 'offside_trap' => 'Abseitsfalle', 'man_marking' => 'Manndeckung');
		$mid = array('short_passing' => 'Kurzpassspiel', 'long_balls' => 'Lange Bälle', 'overload' => 'Überladung', 'wing_play' => 'Flügelspiel', 'wide_play' => 'Breites Spiel', 'center_play' => 'Spiel durch die Mitte');
		$att = array('wings' => 'Flügelspiel', 'center' => 'Durch die Mitte', 'counter' => 'Konter', 'long_shots' => 'Distanzschüsse');
		return array(
			'def' => $def[(string) ($plan['tactic_def'] ?? '')] ?? 'Tief stehen',
			'mid' => $mid[(string) ($plan['tactic_mid'] ?? '')] ?? 'Kurzpassspiel',
			'att' => $att[(string) ($plan['tactic_att'] ?? '')] ?? 'Flügelspiel',
		);
	}

	private static function fallbackFormationLayout($formation) {
		$digits = preg_split('/[^0-9]+/', (string) $formation, -1, PREG_SPLIT_NO_EMPTY);
		if (count($digits) < 3) {
			$digits = array(4, 4, 2);
		}
		$rows = array_map('intval', $digits);
		if (array_sum($rows) !== 10) {
			$rows = array(4, 4, 2);
		}
		$layout = array(array('x' => 50, 'y' => 91, 'line' => 'goalkeeper'));
		$levels = count($rows);
		foreach ($rows as $index => $count) {
			$y = 75 - (int) round($index * (54 / max(1, $levels - 1)));
			for ($i = 0; $i < $count; $i++) {
				$x = $count === 1 ? 50 : 12 + (76 * $i / max(1, $count - 1));
				$layout[] = array(
					'x' => (int) round($x),
					'y' => $y,
					'line' => $index === 0 ? 'defence' : ($index === $levels - 1 ? 'striker' : 'midfield'),
				);
			}
		}
		return array_slice($layout, 0, 11);
	}

	private static function ensureFormationLayout(array $layout, $formation) {
		$clean = array();
		$hasGoalkeeper = false;
		foreach ($layout as $point) {
			if (!is_array($point)) {
				continue;
			}
			$line = (string) ($point['line'] ?? '');
			$x = max(6, min(94, (int) round($point['x'] ?? 50)));
			$y = max(6, min(94, (int) round($point['y'] ?? 50)));
			if ($line === 'goalkeeper' || $y >= 86) {
				$line = 'goalkeeper';
				$hasGoalkeeper = true;
			}
			$clean[] = array('x' => $x, 'y' => $y, 'line' => $line);
		}
		if (!$hasGoalkeeper) {
			array_unshift($clean, array('x' => 50, 'y' => 91, 'line' => 'goalkeeper'));
		}
		$fallback = self::fallbackFormationLayout($formation);
		foreach ($fallback as $point) {
			if (count($clean) >= 11) {
				break;
			}
			$clean[] = $point;
		}
		return array_slice($clean, 0, 11);
	}

	private static function styleLabel(array $plan) {
		if (($plan['transition_attack'] ?? '') === 'counter') {
			return 'Konter';
		}
		if (($plan['build_up_style'] ?? '') === 'long_ball') {
			return 'Direkt';
		}
		if (($plan['build_up_style'] ?? '') === 'short_pass') {
			return 'Ballbesitz';
		}
		return (int) ($plan['offensive'] ?? 50) >= 65 ? 'Offensiv' : 'Ausgewogen';
	}

	private static function buildTacticComparison(array $plans) {
		$home = self::normalizePlan($plans['home']);
		$guest = self::normalizePlan($plans['guest']);
		$rows = array();
		foreach (array(
			'offensive' => 'Offensivverhalten',
			'pressing' => 'Pressingverhalten',
			'compactness' => 'Kompaktheit',
			'counter' => 'Konterverhalten',
			'width' => 'Breite',
			'tempo' => 'Spieltempo',
		) as $key => $label) {
			$diff = (int) $home[$key] - (int) $guest[$key];
			$rows[] = array(
				'key' => $key, 'label' => $label,
				'home' => (int) $home[$key], 'guest' => (int) $guest[$key],
				'trend' => $diff > 6 ? 'home' : ($diff < -6 ? 'guest' : 'equal'),
			);
		}
		return $rows;
	}

	private static function momentumWeight($type, $importance, $quality) {
		if ($type === 'goal') {
			return 7.0;
		}
		if (in_array($type, array('shot', 'free_kick', 'penalty'), true)) {
			return max(1.5, min(4.0, $quality / 22));
		}
		if ($type === 'duel_ball_won' || $type === 'pass_intercepted') {
			return 1.2;
		}
		return max(.2, min(1.0, $importance / 100));
	}

	private static function normalizeMomentum(array $segments) {
		$out = array();
		foreach ($segments as $segment) {
			$total = (float) $segment['home'] + (float) $segment['guest'];
			$home = $total > 0 ? (int) round(100 * (float) $segment['home'] / $total) : 50;
			$out[] = array('home_pct' => $home, 'guest_pct' => 100 - $home);
		}
		return $out;
	}

	private static function sampleMomentum(array $points, $limit) {
		if (!count($points)) {
			return array(array('minute' => 0, 'home_pct' => 50, 'guest_pct' => 50));
		}
		$points = array_values($points);
		if (count($points) <= $limit) {
			return $points;
		}
		$out = array();
		$last = count($points) - 1;
		for ($i = 0; $i < $limit; $i++) {
			$index = (int) round($i * $last / max(1, $limit - 1));
			$out[] = $points[$index];
		}
		return $out;
	}

	private static function recentEvent(array $event, $key) {
		$type = (string) ($event['event_type'] ?? '');
		$labels = array(
			'goal' => 'Tor',
			'shot' => 'Chance',
			'duel_ball_won' => 'Zweikampf gewonnen',
			'dribble_completed' => 'Dribbling',
			'pass_intercepted' => 'Ballgewinn',
			'long_pass_completed' => 'Langer Ball',
			'pass_completed' => 'Angriff',
			'corner' => 'Ecke',
			'free_kick' => 'Freistoß',
			'penalty' => 'Elfmeter',
			'yellow_card' => 'Gelbe Karte',
			'second_yellow_card' => 'Gelb-Rote Karte',
			'red_card' => 'Rote Karte',
			'injury' => 'Verletzung',
			'tactical_change' => 'Taktische Änderung',
		);
		$roles = isset($event['roles']) && is_array($event['roles']) ? $event['roles'] : array();
		return array(
			'event_id' => (int) ($event['event_id'] ?? 0),
			'attack_id' => (int) ($event['attack_id'] ?? 0),
			'scene_id' => (int) ($event['scene_id'] ?? 0),
			'minute' => (int) ($event['minute'] ?? 0),
			'side' => $key,
			'type' => $type,
			'label' => (string) ($labels[$type] ?? ucfirst(str_replace('_', ' ', $type))),
			'player' => (string) ($roles['actor']['name'] ?? $event['flags']['team_name'] ?? ''),
			'chance_quality' => (int) ($event['chance_quality'] ?? ($event['flags']['chance_quality'] ?? 0)),
		);
	}

	private static function buildInsights(array $home, array $guest) {
		$insights = array();
		$attackDiff = $home['attacks'] - $guest['attacks'];
		if (abs($attackDiff) >= 2) {
			$leader = $attackDiff > 0 ? $home : $guest;
			$insights[] = $leader['name'] . ' erzeugte mit ' . $leader['attacks'] . ' zusammenhängenden Angriffen häufiger kontrollierte Vorstöße.';
		}
		$qualityDiff = $home['average_chance_quality'] - $guest['average_chance_quality'];
		if (abs($qualityDiff) >= 6) {
			$leader = $qualityDiff > 0 ? $home : $guest;
			$insights[] = $leader['name'] . ' kam im Durchschnitt zu den klareren Abschlusspositionen.';
		}
		if ($home['high_regains'] >= 3 || $guest['high_regains'] >= 3) {
			$leader = $home['high_regains'] >= $guest['high_regains'] ? $home : $guest;
			$insights[] = 'Das hohe Pressing von ' . $leader['name'] . ' zeigte messbare Wirkung: ' . $leader['high_regains'] . ' hohe Ballgewinne.';
		}
		if ($home['counter_attacks'] >= 3 || $guest['counter_attacks'] >= 3) {
			$leader = $home['counter_attacks'] >= $guest['counter_attacks'] ? $home : $guest;
			$insights[] = $leader['name'] . ' war im Umschalten besonders präsent: ' . $leader['counter_attacks'] . ' Konter wurden eingeleitet, ' . $leader['counter_shots'] . ' endeten mit einem Abschluss.';
		}
		if (!count($insights)) {
			$insights[] = 'Die messbaren Spielphasen waren weitgehend ausgeglichen; einzelne Abschlüsse und deren Verwertung entschieden stärker als ein dauerhaftes taktisches Übergewicht.';
		}
		return array_slice($insights, 0, 5);
	}

	private static function buildVerdict(array $home, array $guest) {
		$homeScore = $home['big_chances'] * 12 + $home['average_chance_quality'] + $home['attacks'] * 2;
		$guestScore = $guest['big_chances'] * 12 + $guest['average_chance_quality'] + $guest['attacks'] * 2;
		if (abs($homeScore - $guestScore) < 10) {
			return 'Die Spielanteile und Abschlusspositionen lagen nahe beieinander. Das Ergebnis entstand vor allem aus der Effizienz in den entscheidenden Szenen.';
		}
		$leader = $homeScore > $guestScore ? $home : $guest;
		$other = $homeScore > $guestScore ? $guest : $home;
		return $leader['name'] . ' besaß gemessen an Angriffsketten und Abschlusspositionen die besseren Voraussetzungen. '
			. $other['name'] . ' blieb durch Umschaltmomente, Abwehraktionen und kontrollierten Fußballzufall im Spiel.';
	}
}

?>
