<?php
require_once __DIR__.'/MatchEventMetrics.class.php';
require_once __DIR__.'/TacticsV2Statistics.class.php';
require_once __DIR__.'/MatchTacticalAnalysisV2Service.class.php';

/**
 * Daten für modernes Matchcenter (Header-Stats, Highlights, Momentum, Timeline-Metadaten).
 */
class MatchCenterDataService {

	public static function buildForMatch(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $match, $matchId, array $reportmessages, array $privateTeamIds = array(), ?array $analysisRange = null) {
		$matchId = (int) $matchId;
		$timelineMessages = self::enrichTimelineMessages($db, $match, $reportmessages);
		$isLivePresentation = !empty($match['match_live_presentation']) && empty($match['match_simulated']);
		// Completed reports are composed and omit routine actions too. Their
		// counters must use the same physical ledger as the live projection.
		$liveEventRows = self::visibleLedgerRows($db, $match, $matchId, $timelineMessages, $isLivePresentation);
		$hasNativeLedger = false;
		foreach ($liveEventRows as $ledgerRow) {
			if ((self::decodeEventContext($ledgerRow)['flags']['physical_model'] ?? '') === 'discrete_pitch_v1') {$hasNativeLedger = true; break;}
		}
		$visibleQuickStats = self::buildVisibleQuickStats(count($liveEventRows) ? $liveEventRows : $timelineMessages);
		$aggregateQuickStats = self::buildQuickStats($db, $match, $matchId);
		$quickStats = ($isLivePresentation || $hasNativeLedger)
			? $visibleQuickStats
			: $aggregateQuickStats;
		if (!$isLivePresentation && !$hasNativeLedger) {
			$quickStats = self::reconcileQuickStats($quickStats, $visibleQuickStats, $match);
		}
		$highlights = self::buildHighlights($timelineMessages);
		$analysis = self::buildAnalysis($db, $match);
		$spatial = self::buildVisibleSpatialStats($timelineMessages);
		$tactics = self::decorateLiveTactics(
			$websoccer,
			$db,
			$match,
			$matchId,
			(array) ($analysis['tactics'] ?? array()),
			$timelineMessages,
			$isLivePresentation
		);
		$momentum = !$isLivePresentation && !empty($analysis['momentum'])
			? $analysis['momentum']
			: self::buildMomentum(count($liveEventRows) ? $liveEventRows : $timelineMessages, 36);

		if (!$isLivePresentation && !$hasNativeLedger && !empty($analysis['available'])) {
			$quickStats['chances_home'] = (int) ($analysis['home']['big_chances'] ?? $quickStats['chances_home']);
			$quickStats['chances_guest'] = (int) ($analysis['guest']['big_chances'] ?? $quickStats['chances_guest']);
			$quickStats['xg_home'] = number_format((float) ($analysis['home']['xg'] ?? 0), 2, ',', '');
			$quickStats['xg_guest'] = number_format((float) ($analysis['guest']['xg'] ?? 0), 2, ',', '');
			$quickStats['passes_home'] = (int) ($analysis['home']['pass_accuracy'] ?? 0);
			$quickStats['passes_guest'] = (int) ($analysis['guest']['pass_accuracy'] ?? 0);
			$quickStats['duels_home'] = (int) ($analysis['home']['duels_won'] ?? 0);
			$quickStats['duels_guest'] = (int) ($analysis['guest']['duels_won'] ?? 0);
			$quickStats['attacks_home'] = (int) ($analysis['home']['attacks'] ?? 0);
			$quickStats['attacks_guest'] = (int) ($analysis['guest']['attacks'] ?? 0);
			$quickStats['corners_home'] = (int) ($analysis['home']['corners'] ?? $quickStats['corners_home']);
			$quickStats['corners_guest'] = (int) ($analysis['guest']['corners'] ?? $quickStats['corners_guest']);
			$quickStats['cards_home'] = (int) ($analysis['home']['cards'] ?? $quickStats['cards_home']);
			$quickStats['cards_guest'] = (int) ($analysis['guest']['cards'] ?? $quickStats['cards_guest']);
			$ticks=$analysis['possession_ticks']??array();$homeTicks=(int)($ticks[(int)$match['match_home_id']]??0);$guestTicks=(int)($ticks[(int)$match['match_guest_id']]??0);
			if($homeTicks+$guestTicks>0) {
				$quickStats['possession_home']=(int)round(100*$homeTicks/($homeTicks+$guestTicks));$quickStats['possession_guest']=100-$quickStats['possession_home'];
			}
		}
		$analysis = self::synchronizeAnalysisSummary($analysis, $quickStats);
		try {
			$analysisV2 = MatchTacticalAnalysisV2Service::build($match, $liveEventRows ?: $timelineMessages, $privateTeamIds, $tactics, $analysisRange);
			foreach ($timelineMessages as $message) {
				$playerId = (int)($message['mc_player_id'] ?? 0);
				$picture = (string)($message['mc_player_picture'] ?? '');
				if ($playerId > 0 && isset($analysisV2['players']->{$playerId}) && preg_match('/^[a-zA-Z0-9._ -]+\.(png|jpe?g|webp|gif)$/iD', $picture)) {
					$analysisV2['players']->{$playerId}['picture'] = rtrim((string)$websoccer->getConfig('context_root'), '/').'/uploads/player/'.rawurlencode($picture);
				}
			}
		} catch (Throwable $error) {
			// An unavailable optional analysis must not take down ticker, lineups or statistics.
			error_log('Tactical analysis V2 unavailable for match '.$matchId.' ('.get_class($error).', line '.$error->getLine().')');
			$analysisV2 = array('match_id'=>$matchId, 'available'=>false, 'error'=>'analysis_unavailable');
		}

		return array(
			'quick_stats' => $quickStats,
			'highlights' => $highlights,
			'momentum' => $momentum,
			'stadium_momentum_rows' => $liveEventRows ?: $timelineMessages,
			'timeline_messages' => $timelineMessages,
			'sidebar_stats' => self::buildSidebarStats($quickStats),
			'analysis' => $analysis,
			'analysis_v2' => $analysisV2,
			'tactics' => $tactics,
			'zone_control' => $isLivePresentation ? $spatial['zone_control'] : (array) ($analysis['zone_control'] ?? array()),
			'attack_zones' => $isLivePresentation ? $spatial['attack_zones'] : (array) ($analysis['attack_zones'] ?? array()),
			'recent_events' => $isLivePresentation ? array_values(array_filter(
				(array) ($analysis['recent_events'] ?? array()),
				function ($event) use ($match) { return (int) ($event['minute'] ?? 0) <= (int) ($match['match_minutes'] ?? 0); }
			)) : (array) ($analysis['recent_events'] ?? array()),
			'match_info' => self::buildMatchInfo($match, $i18n, $db, $matchId),
		);
	}

	/** Presentation data for the professional match page. */
	public static function buildStadiumPresentation(array $match, array $center) {
		$events = $center['timeline_messages'] ?? array();
		$firstAdded = (int) ($match['match_first_half_stoppage_minutes'] ?? 0);
		$regularEnd = max(90 + $firstAdded, (int) ($match['match_regular_time_end_minute'] ?? 0));
		$isExtraTime = in_array($match['match_decision_type'] ?? '', array('extra_time', 'penalties'), true)
			|| (($match['match_type'] ?? '') === 'cup' && (int) ($match['match_minutes'] ?? 0) > $regularEnd);
		$duration = $isExtraTime ? 120 : 90;
		$halfTime = false;
		$halfScore = array('home' => 0, 'guest' => 0);
		$seenGoals = array();
		foreach ($events as $goal) {
			$goalId = (int) ($goal['report_id'] ?? 0);
			if (empty($goal['mc_is_goal']) || (int) ($goal['minute'] ?? 0) > 45 + $firstAdded || ($goalId && isset($seenGoals[$goalId]))) continue;
			$halfScore[empty($goal['active_home']) ? 'guest' : 'home']++;
			$seenGoals[$goalId] = true;
		}
		$lastBoundaryFound = false;
		$seen = array();
		$presentationEvents = array();
		foreach ($events as $event) {
			$id = (int) ($event['report_id'] ?? 0);
			if ($id > 0 && isset($seen[$id])) continue;
			$seen[$id] = true;
			$event = self::stadiumEvent($event, $match, $firstAdded, $regularEnd);
			if ($event['mc_stadium_boundary'] === 'half_time' && $event['mc_stadium_text'] === '') {
				$recordedScore = (string) ($event['goals'] ?? '');
				if (preg_match('/^\d+\s*:\s*\d+$/D', $recordedScore)) $event['mc_stadium_text'] = 'Halbzeitstand ' . $recordedScore;
				elseif (array_sum($halfScore) > 0) $event['mc_stadium_text'] = 'Halbzeitstand ' . implode(':', $halfScore);
			}
			$presentationEvents[] = $event;
			if (!$lastBoundaryFound && in_array($event['mc_stadium_boundary'], array('half_time', 'second_half', 'full_time'), true)) {
				$halfTime = $event['mc_stadium_boundary'] === 'half_time'
					&& (int) ($match['match_minutes'] ?? 0) <= 45 + $firstAdded;
				$lastBoundaryFound = true;
			}
		}
		$names = array();
		$colors = array();
		foreach (array('home' => '#c8102e', 'guest' => '#8da2bc') as $side => $fallback) {
			$name = (string) ($match['match_' . $side . '_name'] ?? '');
			$words = preg_split('/[\s-]+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: array();
			$abbr = '';
			foreach ($words as $index => $word) {
				$abbr .= $index === 0 && in_array(strtoupper($word), array('FC','SC','SV','AC','CF'), true)
					? $word : mb_substr($word, 0, 1, 'UTF-8');
			}
			if (mb_strlen($abbr, 'UTF-8') < 3) $abbr = preg_replace('/\s+/u', '', $name);
			$names[$side] = mb_strtoupper(mb_substr($abbr, 0, 3, 'UTF-8'), 'UTF-8');
			$candidate = (string) ($match['match_' . $side . '_color_primary'] ?? '');
			$colors[$side] = preg_match('/^#[0-9a-f]{6}$/iD', $candidate) ? $candidate : $fallback;
		}

		$stats = $center['quick_stats'] ?? array();
		$misses = array('home' => 0, 'guest' => 0);
		$recordedShots = false;
		foreach (($center['stadium_momentum_rows'] ?? array()) as $row) {
			$context = self::decodeEventContext($row);
			if (empty($context['event_type']) || !MatchEventMetrics::isAttempt($context)) continue;
			$recordedShots = true;
			if (in_array($context['outcome'] ?? '', array('missed', 'wide', 'high', 'over', 'off_target', 'woodwork', 'post_off_target'), true)) {
				$misses[empty($row['active_home']) ? 'guest' : 'home']++;
			}
		}
		if ($recordedShots) {
			$stats['shots_off_target_home'] = $misses['home'];
			$stats['shots_off_target_guest'] = $misses['guest'];
		}
		if (isset($stats['possession_recorded']) && !$stats['possession_recorded']) {
			unset($stats['possession_home'], $stats['possession_guest']);
		}
		$momentum = $center['stadium_momentum_rows'] ?? array();
		foreach ($momentum as &$row) {
			$row['minute'] = self::stadiumChartMinute((int) ($row['minute'] ?? 0), $firstAdded, $regularEnd, $match);
		}
		unset($row);
		$segments = self::buildMomentum($momentum, $duration === 120 ? 48 : 36, $duration);
		return array(
			'mc_timeline_messages' => $presentationEvents,
			'mc_tactical_analysis_json' => json_encode(($center['analysis_v2'] ?? array()) + array('match_info'=>$center['match_info'] ?? array()), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR),
			'mc_tactical_result' => $center['analysis_v2']['score'] ?? array(),
			'mc_stadium_stats' => $stats,
            'mc_tactics_v2_stats' => TacticsV2Statistics::build($center['stadium_momentum_rows'] ?? array(), $match),
			'mc_team_abbr' => $names,
			'mc_home_color' => $colors['home'],
			'mc_guest_color' => $colors['guest'],
			'mc_halftime' => $halfTime,
			'mc_stadium_momentum' => array(
				'duration' => $duration,
				'axis' => range(0, $duration, 15),
				'values' => $momentum ? array_map(function ($segment) { return ($segment['home_pct'] - 50) / 50; }, $segments) : array(),
			),
		);
	}

	private static function stadiumChartMinute($minute, $firstAdded, $regularEnd, array $match) {
		if ($minute <= 45 + $firstAdded) return min(45, $minute);
		if ($minute <= $regularEnd) return min(90, $minute - $firstAdded);
		$extra = $minute - $regularEnd;
		$extraAdded = (int) ($match['match_extra_first_half_stoppage_minutes'] ?? 0);
		return $extra <= 15 + $extraAdded ? 90 + min(15, $extra) : min(120, 90 + $extra - $extraAdded);
	}

	private static function stadiumEvent(array $event, array $match, $firstAdded, $regularEnd) {
		$kind = (string) ($event['mc_kind'] ?? '');
		$type = (string) ($event['type'] ?? '');
		$subtype = (string) ($event['mc_event_subtype'] ?? '');
		$presentation = $event['mc_presentation'] ?? array();
		$team = (string) ($event['mc_team_name'] ?? '');
		$isGoal = !empty($event['mc_is_goal']);
		$isVar = !empty($event['mc_is_var']);
		$isPenalty = $kind === 'penalty' || ($event['mc_event_type'] ?? '') === 'penalty' || preg_match('/^Elfmeter(?!schiessen)/i', $type);
		$boundary = ($event['mc_event_type'] ?? '') === 'match_boundary' ? $subtype : '';
		if ($boundary === '') {
			$boundary = array('Abpfiff' => 'full_time', 'Schlusspfiff' => 'full_time', 'Halbzeit' => 'half_time', 'Anpfiff' => 'kickoff', 'Wiederanpfiff' => 'second_half')[$type] ?? '';
		}
		$woodwork = in_array($subtype, array('post_on_target', 'post_off_target', 'woodwork'), true) || preg_match('/Pfosten|Aluminium|Latte/i', $type);
		$isSave = preg_match('/Glanzparade|starke_Parade/i', $type)
			|| ((($event['mc_event_type'] ?? '') === 'save' || $subtype === 'saved') && (int) ($event['mc_importance'] ?? 0) >= 70);
		$bigChance = !$isGoal && ((int) ($event['mc_chance_quality'] ?? 0) >= 70 || preg_match('/Grosschance|Großchance/i', $type));
		$title = (string) ($presentation['label'] ?? '');
		$categories = array();
		if ($isGoal) {
			$title = ($title === 'EIGENTOR' ? 'Eigentor' : 'Tor') . ($team !== '' ? ' für ' . $team . '!' : '!');
			$categories[] = 'goal';
		} elseif ($kind === 'card' && $team !== '') {
			$title = array('red'=>'Rote Karte', 'second_yellow'=>'Gelb-Rote Karte', 'yellow'=>'Gelbe Karte')[$event['mc_card_variant'] ?? ''] ?? ($title ?: 'Karte');
			$title .= ' – ' . $team;
		} elseif ($kind === 'sub') {
			$title = $team === '' ? 'Wechsel' : 'Wechsel – ' . $team;
		} elseif ($woodwork) {
			$title = stripos($type, 'Latte') !== false ? 'Latte!' : (stripos($type, 'Pfosten') !== false || strpos($subtype, 'post_') === 0 ? 'Pfosten!' : 'Aluminiumtreffer!');
		} elseif ($isSave) {
			$title = 'Starke Parade!';
		} elseif (!empty($event['mc_is_glt']) || stripos((string)($event['message'] ?? ''), 'Torlinientechnik') !== false) {
			$title = 'Torlinientechnik!';
		} elseif ($bigChance && !$isVar && !$isPenalty) {
			$title = $team === '' ? 'Großchance!' : 'Großchance für ' . $team . '!';
		}
		$title = array('kickoff'=>'Anpfiff!', 'half_time'=>'Halbzeit!', 'second_half'=>'Wiederanpfiff!', 'full_time'=>'Abpfiff!',
			'extra_time'=>'Verlängerung', 'extra_time_half'=>'Pause der Verlängerung')[$boundary] ?? $title;
		if ($title === '' && ($presentation['level'] ?? '') === 'important') {
			$title = (string) ($event['mc_event_label'] ?? '');
		}
		if ($title === '') {
			$title = array('pass'=>'Pass', 'duel'=>'Zweikampf', 'cross'=>'Flanke', 'shot'=>'Abschluss', 'corner'=>'Ecke', 'offside'=>'Abseits', 'chance'=>'Torchance')[$kind] ?? '';
		}
		if ($kind === 'card') $categories[] = 'card';
		if ($isVar) $categories[] = 'var';
		if ($isPenalty) $categories[] = 'penalty';
		if ($bigChance || $woodwork) $categories[] = 'chance';
		$isHighlight = $categories || $isSave || !empty($presentation['highlight']);
		$rawMsg = (string) ($event['message'] ?? '');
		$rawMsg = preg_replace('/<br\s*\/?>/i', "\n", $rawMsg);
		$text = trim(html_entity_decode(strip_tags(html_entity_decode($rawMsg, ENT_QUOTES | ENT_HTML5, 'UTF-8')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
		if ($title !== '') {
			$escapedTitle = preg_quote($title, '/');
			$text = preg_replace('/^' . $escapedTitle . '[:\s!]*/iu', '', $text);
		}
		$text = preg_replace('/^(?:SPIELVORBERICHT|VORBERICHT|ANPFIFF|PLATZWAHL|ANSTOSSWAHL|HALBZEIT|ABPFIFF)[:\s!]*/iu', '', $text);
		$text = trim($text);
		if ($boundary === 'full_time' && !empty($match['match_simulated'])) {
			$home = (int) ($match['match_goals_home'] ?? 0);
			$guest = (int) ($match['match_goals_guest'] ?? 0);
			if (($match['match_decision_type'] ?? '') === 'penalties') {
				$summaryLine = sprintf('%s : %s · Elfmeterschießen %s : %s', $home, $guest, (int) ($match['match_penalty_goals_home'] ?? $match['match_home_penalty_goals'] ?? 0), (int) ($match['match_penalty_goals_guest'] ?? $match['match_guest_penalty_goals'] ?? 0));
			} elseif ($home === $guest) {
				$summaryLine = sprintf('Die Begegnung endet %d:%d unentschieden.', $home, $guest);
			} else {
				$summaryLine = sprintf('%s gewinnt mit %d:%d gegen %s!', $home > $guest ? $match['match_home_name'] : $match['match_guest_name'],
					max($home, $guest), min($home, $guest), $home > $guest ? $match['match_guest_name'] : $match['match_home_name']);
			}
			// Preserve the full SCHLUSSFAZIT editorial reportage instead of overwriting it with 1 line.
			if (mb_strlen($text, 'UTF-8') > 80) {
				$text = $summaryLine . "\n" . $text;
			} else {
				$text = $summaryLine;
			}
		} elseif ($text !== '' && in_array(mb_strtoupper(trim($text, "! ."), 'UTF-8'), array('ABPFIFF', 'HALBZEIT', 'ANPFIFF', 'ZWEITE HALBZEIT'), true) && $boundary !== '') {
			$text = '';
		}
		$event['mc_stadium_title'] = $title;
		$event['mc_stadium_text'] = $text;
		$event['mc_stadium_boundary'] = $boundary;
		$event['mc_stadium_highlight'] = (bool) $isHighlight;
		$event['mc_stadium_categories'] = $categories ? implode(' ', array_unique($categories)) : 'other';
		$event['mc_chart_minute'] = self::stadiumChartMinute((int) ($event['minute'] ?? 0), $firstAdded, $regularEnd, $match);
		return $event;
	}

	/** Live metrics include silent engine actions, bounded by the visible match clock. */
	private static function visibleLedgerRows(DbConnection $db, array $match, $matchId, array $published, $isLivePresentation) {
		if (!class_exists('StandardMatchEventLedgerService')) return array();
		$publishedReports = array();
		$latestPublishedEvent = 0;
		if ($isLivePresentation) {
			foreach ($published as $row) {
				$reportId = (int) ($row['report_id'] ?? 0);
				if ($reportId > 0) $publishedReports[$reportId] = true;
				$latestPublishedEvent = max($latestPublishedEvent, (int) ($row['mc_event_id'] ?? 0));
			}
		}
		$rows = array();
		$minute = (int) ($match['match_minutes'] ?? 0);
		foreach (StandardMatchEventLedgerService::loadEvents($db, $matchId, 10000, true) as $event) {
			$eventMinute = (int) ($event['minute'] ?? 0);
			if ($eventMinute > $minute) continue;
			if ($isLivePresentation) {
				$reportId = (int) ($event['report_id'] ?? 0);
				if ($reportId > 0 && !isset($publishedReports[$reportId])) continue;
				if ($reportId === 0 && $eventMinute === $minute && (int) ($event['event_id'] ?? 0) > $latestPublishedEvent) continue;
			}
			$type = (string) ($event['event_type'] ?? '');
			$category = (string) ($event['ticker_category'] ?? '');
			$kind = self::classifyStructuredEventKind($type, $event, self::classifyEventKind($category));
			$rows[] = array(
				'minute' => (int) ($event['minute'] ?? 0),
				'type' => $category,
				'active_home' => (int) ($event['team_id'] ?? 0) === (int) ($match['match_home_id'] ?? 0),
				'mc_kind' => $kind, 'mc_event_type' => $type,
				'mc_is_goal' => $type === 'goal' || $kind === 'goal',
				'mc_card_variant' => $type === 'second_yellow_card' ? 'second_yellow' : ($type === 'red_card' ? 'red' : 'yellow'),
				'mc_chance_quality' => (int) ($event['chance_quality'] ?? $event['flags']['chance_quality'] ?? 0),
				'mc_scene_id' => (int) ($event['scene_id'] ?? 0),
				'mc_zone' => (string) ($event['zone'] ?? ''),
				'event_context' => json_encode($event),
			);
		}
		return $rows;
	}

	private static function reconcileQuickStats(array $aggregate, array $timeline, array $match) {
		$countKeys = array(
			'shots', 'shots_on_target', 'chances', 'cards', 'yellow_cards', 'red_cards',
			'corners', 'attacks', 'duels', 'fouls', 'offsides', 'saves', 'blocks',
			'crosses', 'free_kicks', 'throw_ins', 'counterattacks', 'pass_attempts',
			'pass_completed'
		);
		foreach ($countKeys as $key) {
			foreach (array('home', 'guest') as $side) {
				$field = $key . '_' . $side;
				if (array_key_exists($field, $timeline)) {
					$aggregate[$field] = max((int) ($aggregate[$field] ?? 0), (int) $timeline[$field]);
				}
			}
		}
		$goalCount = (int) ($match['match_goals_home'] ?? 0) + (int) ($match['match_goals_guest'] ?? 0);
		$aggregateShots = (int) ($aggregate['shots_home'] ?? 0) + (int) ($aggregate['shots_guest'] ?? 0);
		$timelineShots = (int) ($timeline['shots_home'] ?? 0) + (int) ($timeline['shots_guest'] ?? 0);
		if ($aggregateShots < max($goalCount, $timelineShots)) {
			foreach (array('possession_recorded', 'possession_home', 'possession_guest', 'passes_home', 'passes_guest', 'duels_home', 'duels_guest') as $field) {
				if (array_key_exists($field, $timeline)) $aggregate[$field] = $timeline[$field];
			}
		}
		foreach (array('home', 'guest') as $side) {
			$field = 'xg_' . $side;
			if (($aggregate[$field] ?? '') === '' && ($timeline[$field] ?? '') !== '') $aggregate[$field] = $timeline[$field];
		}
		return $aggregate;
	}

	private static function mergeLiveQuickStats(array $visible, array $aggregate) {
		// Live-Tickertexte sind bewusst gefiltert. Routinepässe können
		// im Ticker fehlen, obwohl sie in spiel_berechnung bereits sauber vorliegen.
		// Für die Passquote übernimmt die Live-UI deshalb die belastbarere
		// Aggregatquelle. Zweikämpfe bleiben dagegen ticker-/zeitpunktbasiert,
		// damit nach wenigen Spielminuten keine Endspielwerte angezeigt werden.
		foreach (array('home', 'guest') as $side) {
			$aggregateAttempts = (int) ($aggregate['pass_attempts_' . $side] ?? 0);
			$visibleAttempts = (int) ($visible['pass_attempts_' . $side] ?? 0);
			if ($aggregateAttempts > $visibleAttempts) {
				$visible['pass_attempts_' . $side] = $aggregateAttempts;
				$visible['pass_completed_' . $side] = (int) ($aggregate['pass_completed_' . $side] ?? 0);
				$visible['passes_' . $side] = (int) ($aggregate['passes_' . $side] ?? 0);
			}
		}
		return $visible;
	}

	private static function synchronizeAnalysisSummary(array $analysis, array $quickStats) {
		if (empty($analysis['available'])) return $analysis;
		foreach (array('home', 'guest') as $side) {
			if (!isset($analysis[$side]) || !is_array($analysis[$side])) $analysis[$side] = array();
			$map = array(
				'shots' => 'shots_' . $side,
				'big_chances' => 'chances_' . $side,
				'corners' => 'corners_' . $side,
				'cards' => 'cards_' . $side,
				'pass_accuracy' => 'passes_' . $side,
				'duels_won' => 'duels_' . $side,
				'attacks' => 'attacks_' . $side,
			);
			foreach ($map as $analysisKey => $quickKey) {
				if (array_key_exists($quickKey, $quickStats)) $analysis[$side][$analysisKey] = $quickStats[$quickKey];
			}
			if (($quickStats['xg_' . $side] ?? '') !== '') {
				$analysis[$side]['xg'] = (float) str_replace(',', '.', (string) $quickStats['xg_' . $side]);
			}
		}
		return $analysis;
	}

	private static function decorateLiveTactics(WebSoccer $websoccer, DbConnection $db, array $match, $matchId, array $tactics, array $messages, $isLivePresentation) {
		foreach (array('home', 'guest') as $side) {
			if (!isset($tactics[$side]) || !is_array($tactics[$side])) {
				$tactics[$side] = array();
			}
			$teamId = (int) ($match['match_' . $side . '_id'] ?? 0);
			$visiblePlayerEvents = self::visiblePlayerEvents($messages, $side);
			$liveLayout = self::buildLiveTacticLayout(
				$websoccer,
				$db,
				$match,
				(int) $matchId,
				$teamId,
				$side,
				$visiblePlayerEvents,
				(bool) $isLivePresentation
			);
			if (count($liveLayout['layout'])) {
				$tactics[$side]['layout'] = $liveLayout['layout'];
			}
			if ($liveLayout['formation'] !== '') {
				$tactics[$side]['formation'] = $liveLayout['formation'];
			}
			$layout = isset($tactics[$side]['layout']) && is_array($tactics[$side]['layout'])
				? $tactics[$side]['layout'] : array();
			foreach ($layout as $index => $point) {
				if (!is_array($point)) {
					continue;
				}
				$layout[$index]['number'] = (int) ($point['number'] ?? ($index + 1));
				if (trim((string) ($point['position'] ?? '')) === '') {
					$layout[$index]['position'] = self::liveTacticPositionLabel((string) ($point['line'] ?? ''));
				}
			}
			$tactics[$side]['layout'] = $layout;
			$tactics[$side]['start_layout'] = $liveLayout['start_layout'] ?? array();
			$tactics[$side]['start_formation'] = $liveLayout['start_formation'] ?? '';
			$tactics[$side]['bench'] = $liveLayout['bench'] ?? array();
		}
		return $tactics;
	}

	private static function buildLiveTacticLayout(WebSoccer $websoccer, DbConnection $db, array $match, $matchId, $teamId, $side, array $visiblePlayerEvents, $isLivePresentation) {
		$empty = array('layout' => array(), 'formation' => '');
		if ($matchId < 1 || $teamId < 1 || !class_exists('MatchesDataService')) {
			return $empty;
		}
		try {
			if (!class_exists('MatchPitchReportService', false)) {
				require_once dirname(__FILE__) . '/MatchPitchReportService.class.php';
			}
			// Keep the live pitch independent from optional report-stat columns. A
			// missing extended statistic must never blank the whole formation.
			$players = self::loadLivePitchPlayers($db, $matchId, $teamId);
			if (!is_array($players) || !count($players)) {
				return $empty;
			}
			$originalPlayers = $players;
			if ($isLivePresentation) {
				$players = self::playersAtVisiblePresentationState(
					$db,
					$matchId,
					$side,
					$players,
					$visiblePlayerEvents
				);
			} else {
				$players = array_values(array_filter($players, function ($player) {
					$status = (string) ($player['playstatus'] ?? '');
					return $status !== 'Ersatzbank'
						&& $status !== 'Ausgewechselt'
						&& (int) ($player['redCard'] ?? 0) < 1;
				}));
			}
			$formationState = self::currentFormationState($db, $matchId, $side, $players, $isLivePresentation);
			$nodes = self::formationAlignedPitchNodes($players, (string) ($formationState['preset'] ?? ''));
			$numbers = self::loadSquadNumbers($db, $teamId);
			$layout = self::stadiumPitchPlayers($nodes, $numbers, $visiblePlayerEvents, $isLivePresentation);

			$starting = array();
			$bench = array();
			$startingLabel = '';
			try {
				$snapshot = MatchesDataService::getMatchFormationRow($db, $matchId, $teamId);
				$ordered = MatchPitchReportService::orderLineupFromFormationTable($snapshot, $originalPlayers, true);
				$starterIds = array_map('intval', array_column($ordered, 'id'));
				$activeIds = array_column($layout, 'id');
				$reserves = array_filter($originalPlayers, function ($player) use ($starterIds, $activeIds, $visiblePlayerEvents, $isLivePresentation) {
					$id = (int) $player['id'];
					if (in_array($id, $starterIds, true) || in_array($id, $activeIds, true)) return false;
					$status = $player['playstatus'] ?? '';
					if ($status === 'Ersatzbank') return true;
					// A precomputed change can already be stored while the live ticker still shows the reserve on the bench.
					return $isLivePresentation && $status === 'Eingewechselt'
						&& self::playerEventState($visiblePlayerEvents, self::pitchPlayerName($player))['subbed'] === '';
				});
				foreach (MatchPitchReportService::orderBenchFromFormationTable($snapshot, $reserves) as $reserve) {
					$bench[] = self::stadiumPlayer($reserve, $numbers, $visiblePlayerEvents, $isLivePresentation, self::livePlayerPositionCode($reserve, ''), true);
				}
				if (count($ordered) === 11) {
					$preset = MatchPitchReportService::resolvePresetForProSide($snapshot);
					$codes = MatchPitchReportService::getPitchPositionCodes($ordered, $preset, $snapshot);
					foreach ($ordered as $index => &$player) {
						if (!empty($codes[$index])) {
							$player['match_position'] = $codes[$index];
							$player['position_main'] = $codes[$index];
						}
					}
					unset($player);
					$startingLabel = MatchPitchReportService::formationDisplayLabelFromLineup($ordered, $preset, $snapshot);
					$starting = self::stadiumPitchPlayers(self::activePlayerPitchNodes($ordered), $numbers, $visiblePlayerEvents, $isLivePresentation);
				}
			} catch (Throwable $e) {
				// Historical matches can predate formation snapshots.
			}
			return array(
				'layout' => $layout,
				'formation' => (string) ($formationState['label'] ?? ''),
				'start_layout' => $starting,
				'start_formation' => $startingLabel,
				'bench' => $bench,
			);
		} catch (Throwable $e) {
			return $empty;
		}
	}

	private static function stadiumPitchPlayers(array $nodes, array $numbers, array $events, $isLivePresentation) {
		$layout = array();
		foreach ($nodes as $index => $node) {
			$code = (string) ($node['code'] ?? '');
			$point = self::stadiumPlayer($node['player'], $numbers, $events, $isLivePresentation, $code);
			$layout[] = $point + array(
				'x' => (float) ($node['x'] ?? 50),
				'y' => (float) ($node['y'] ?? 50),
				'line' => $code === 'T' ? 'goalkeeper' : self::lineForPosition($code),
				'number' => $point['shirt_number'] ?: $index + 1,
			);
		}
		return $layout;
	}

	private static function stadiumPlayer(array $player, array $numbers, array $events, $isLivePresentation, $position, $onBench = false) {
		$id = (int) ($player['id'] ?? 0);
		$name = self::pitchPlayerName($player);
		$key = self::playerNameKey($name);
		$state = self::playerEventState($events, $name);
		$reserve = $onBench || ($player['playstatus'] ?? '') === 'Ersatzbank';
		$goals = $isLivePresentation ? $state['goals'] : (int) ($player['goals'] ?? 0);
		$assists = $isLivePresentation ? $state['assists'] : (int) ($player['assists'] ?? 0);
		$yellow = $isLivePresentation ? (int) $state['yellow'] : (int) ($player['yellowCards'] ?? 0);
		$red = $isLivePresentation ? (int) $state['red'] : (int) ($player['redCard'] ?? 0);
		$stats = array();
		if ($isLivePresentation) {
			// Keep live cards on the same published timeline as the live ticker.
			if (!$reserve || isset($events[$key])) {
				$stats = array('Tore'=>$goals, 'Vorlagen'=>$assists, 'Gelbe Karten'=>$yellow, 'Rote Karten'=>$red);
			}
		} elseif (!$reserve) {
			foreach (array('minutesPlayed'=>'Spielminuten', 'shots'=>'Schüsse', 'passesCompleted'=>'Angekommene Pässe', 'duelsWon'=>'Gewonnene Zweikämpfe') as $field => $label) {
				if (isset($player[$field])) $stats[$label] = max(0, (int) $player[$field]);
			}
			$stats += array('Tore'=>$goals, 'Vorlagen'=>$assists, 'Gelbe Karten'=>$yellow, 'Rote Karten'=>$red);
		}

		$cleanLast = trim((string) ($player['lastName'] ?? ''));
		if ($cleanLast === '-' || $cleanLast === '–' || $cleanLast === '—') $cleanLast = '';
		$cleanPseudo = trim((string) ($player['pseudonym'] ?? ''));
		if ($cleanPseudo === '-' || $cleanPseudo === '–' || $cleanPseudo === '—') $cleanPseudo = '';
		$cleanName = MatchPlayerName::clean($name);
		return array(
			'position' => $position,
			'id' => $id,
			'shirt_number' => (int) ($numbers[$id] ?? 0),
			'name' => $cleanName,
			'short_name' => $cleanPseudo ?: ($cleanLast ?: $cleanName),
			'freshness' => max(0, min(100, (int) ($player['strength_freshness'] ?? 0))),
			'grade' => $isLivePresentation || $reserve ? 0 : (float) ($player['grade'] ?? 0),
			'yellow' => $yellow > 0,
			'red' => $red > 0,
			'goals' => $goals,
			'assists' => $assists,
			'subbed' => $isLivePresentation ? $state['subbed'] : (in_array($player['playstatus'] ?? '', array('Eingewechselt', 'Ausgewechselt'), true) ? $player['playstatus'] : ''),
			'player_stats' => $stats,
		);
	}

	private static function loadLivePitchPlayers(DbConnection $db, $matchId, $teamId) {
		$players = array();
		$result = $db->querySelect(
			'P.id AS id,P.vorname AS firstName,P.nachname AS lastName,P.kunstname AS pseudonym,'
				. 'M.position AS match_position,M.position_main AS position_main,M.note AS grade,M.tore AS goals,M.assists AS assists,'
				. 'M.karte_gelb AS yellowCards,M.karte_rot AS redCard,M.feld AS playstatus,M.w_frische AS strength_freshness,'
				. 'M.minuten_gespielt AS minutesPlayed,M.shoots AS shots,M.passes_successed AS passesCompleted,M.wontackles AS duelsWon',
			'spiel_berechnung AS M INNER JOIN spieler AS P ON P.id=M.spieler_id',
			"M.spiel_id = %d AND M.team_id = %d ORDER BY M.id ASC",
			array((int) $matchId, (int) $teamId)
		);
		while ($row = $result->fetch_array()) {
			$players[] = $row;
		}
		$result->free();
		return $players;
	}

	private static function currentFormationState(DbConnection $db, $matchId, $side, array $players, $isLivePresentation) {
		$column = $side === 'home' ? 'home_formation_preset' : 'gast_formation_preset';
		$setupColumn = $side === 'home' ? 'home_setup' : 'gast_setup';
		$label = '';
		$preset = '';
		try {
			$result = $db->connection->query('SELECT `' . $column . '` AS preset,`' . $setupColumn . '` AS setup FROM `spiel` WHERE `id`=' . (int) $matchId . ' LIMIT 1');
			$row = $result ? $result->fetch_assoc() : null;
			if ($result) $result->free();
			$preset = trim((string) ($row['preset'] ?? ''));
			// Older and manually assembled formations do not always persist the
			// preset ID. Their setup still contains the exact line structure, e.g.
			// 4-1-3-1-1-0. Resolve it before falling back to the coarse 4-5-1
			// player-position count used by the live pitch.
			if ($preset === '' && class_exists('TacticalSystemService')) {
				$preset = TacticalSystemService::presetIdFromSetupString(trim((string) ($row['setup'] ?? '')));
			}
			if ($preset !== '' && class_exists('TacticalSystemService')) {
				$label = (string) TacticalSystemService::getPresetLabel($preset);
			}
			if ($label === '') $label = $preset;
		} catch (Throwable $e) {
		}
		if ($isLivePresentation && class_exists('TacticalSystemService')) {
			$eventState = self::visibleFormationEventState($db, $matchId, $side);
			if (($eventState['preset'] ?? '') !== '') {
				$preset = (string) $eventState['preset'];
				$label = (string) $eventState['label'];
			}
		}
		$lines = array('defence' => 0, 'midfield' => 0, 'striker' => 0);
		foreach ($players as $player) {
			$position = self::livePlayerPositionCode($player);
			if ($position === 'T') continue;
			$line = self::lineForPosition($position);
			if (isset($lines[$line])) $lines[$line]++;
		}
		$derived = $lines['defence'] . '-' . $lines['midfield'] . '-' . $lines['striker'];
		$derivedLooksValid = $lines['defence'] > 0
			&& $lines['midfield'] > 0
			&& $lines['striker'] > 0;
		// Keep the tactical preset label whenever known.
		if ($label !== '') {
			return array('preset' => $preset, 'label' => $label);
		}
		if ($derivedLooksValid) {
			return array('preset' => '', 'label' => $derived);
		}
		return array('preset' => '', 'label' => '–');
	}

	private static function visibleFormationEventState(DbConnection $db, $matchId, $side) {
		$state = array('preset' => '', 'label' => '');
		try {
			$isHome = $side === 'home' ? 1 : 0;
			$sql = "SELECT R.playernames,R.live_visible_at FROM matchreport R "
				. "INNER JOIN spiel_text T ON T.id=R.message_id "
				. "WHERE R.match_id=" . (int) $matchId . " AND R.active_home=" . $isHome
				. " AND T.aktion='Formation_Geaendert' ORDER BY R.minute ASC,R.id ASC";
			$result = $db->connection->query($sql);
			$now = time();
			while ($result && ($row = $result->fetch_assoc())) {
				$parts = array_map('trim', explode(';', (string) ($row['playernames'] ?? '')));
				if ($state['preset'] === '' && ($parts[0] ?? '') !== '') {
					$state['preset'] = TacticalSystemService::presetIdFromLabel($parts[0]);
					$state['label'] = (string) $parts[0];
				}
				$visibleAt = (int) ($row['live_visible_at'] ?? 0);
				if ($visibleAt > 0 && $visibleAt <= $now && ($parts[1] ?? '') !== '') {
					$newPreset = TacticalSystemService::presetIdFromLabel($parts[1]);
					if ($newPreset !== '') {
						$state['preset'] = $newPreset;
						$state['label'] = (string) $parts[1];
					}
				}
			}
			if ($result) $result->free();
		} catch (Throwable $e) {
			return array('preset' => '', 'label' => '');
		}
		return $state;
	}

	private static function visiblePlayerEvents(array $messages, $side) {
		$events = array();
		foreach ($messages as $message) {
			$messageSide = !empty($message['active_home']) ? 'home' : 'guest';
			if ($messageSide !== $side) continue;
			if (($message['mc_kind'] ?? '') === 'sub') {
				foreach (array('mc_sub_in' => 'Eingewechselt', 'mc_sub_out' => 'Ausgewechselt') as $field => $status) {
					$key = self::playerNameKey((string) ($message[$field] ?? ''));
					if ($key !== '' && empty($events[$key]['subbed'])) {
						$events[$key] = $events[$key] ?? self::playerEventState(array(), '');
						$events[$key]['subbed'] = $status;
					}
				}
			}
			$name = trim((string) ($message['mc_player'] ?? ''));
			if ($name === '') continue;
			$key = self::playerNameKey($name);
			if (!isset($events[$key])) $events[$key] = array('goals' => 0, 'assists' => 0, 'yellow' => false, 'red' => false, 'subbed' => '');
			if (!empty($message['mc_is_goal'])) $events[$key]['goals']++;
			if ((string) ($message['mc_card_variant'] ?? '') === 'yellow') $events[$key]['yellow'] = true;
			if (in_array((string) ($message['mc_card_variant'] ?? ''), array('second-yellow', 'second_yellow', 'red'), true)) {
				$events[$key]['red'] = true;
			}
			$assist = trim((string) ($message['ticker_assist_name'] ?? ''));
			if ($assist !== '') {
				$assistKey = self::playerNameKey($assist);
				if (!isset($events[$assistKey])) $events[$assistKey] = array('goals' => 0, 'assists' => 0, 'yellow' => false, 'red' => false, 'subbed' => '');
				$events[$assistKey]['assists']++;
			}
		}
		return $events;
	}

	private static function playerEventState(array $events, $name) {
		$key = self::playerNameKey($name);
		return isset($events[$key]) ? $events[$key] : array('goals' => 0, 'assists' => 0, 'yellow' => false, 'red' => false, 'subbed' => '');
	}

	private static function playersAtVisiblePresentationState(DbConnection $db, $matchId, $side, array $players, array $visiblePlayerEvents) {
		$byId = array();
		$byName = array();
		$active = array();

		foreach ($players as $player) {
			$id = (int) ($player['id'] ?? 0);
			if ($id > 0) {
				$byId[$id] = $player;
			}
			$name = self::pitchPlayerName($player);
			if ($name !== '') {
				$byName[self::playerNameKey($name)] = $player;
			}
			// Starters: player is not on bench and not a substitute who came in
			$status = (string) ($player['playstatus'] ?? '');
			if ($status !== 'Ersatzbank' && $status !== 'Eingewechselt') {
				$active[$id > 0 ? $id : self::playerNameKey($name)] = $player;
			}
		}

		// If starter filtering returned less than 11, try matching snapshot or taking first 11
		if (count($active) < 11 && count($players) >= 11) {
			$teamId = (int) ($players[0]['team_id'] ?? 0);
			if ($teamId > 0 && class_exists('MatchesDataService')) {
				try {
					$snapshot = MatchesDataService::getMatchFormationRow($db, $matchId, $teamId);
					for ($i = 1; $i <= 11; $i++) {
						$pid = (int) ($snapshot['spieler' . $i] ?? 0);
						if ($pid > 0 && isset($byId[$pid])) {
							$active[$pid] = $byId[$pid];
						}
					}
				} catch (Throwable $e) {}
			}
			if (count($active) < 11) {
				foreach ($players as $p) {
					$pid = (int) ($p['id'] ?? 0);
					$k = $pid > 0 ? $pid : self::playerNameKey(self::pitchPlayerName($p));
					if (!isset($active[$k])) {
						$active[$k] = $p;
					}
					if (count($active) >= 11) break;
				}
			}
		}

		// Apply ONLY visible substitutions
		$substitutions = self::presentationSubstitutions($db, $matchId, $side);
		foreach ($substitutions as $substitution) {
			if (empty($substitution['visible'])) continue;
			$outId = (int) ($substitution['out_id'] ?? 0);
			$inId = (int) ($substitution['in_id'] ?? 0);
			$outKey = self::playerNameKey((string) ($substitution['out'] ?? ''));
			$inKey = self::playerNameKey((string) ($substitution['in'] ?? ''));
			$inPlayer = ($inId > 0 && isset($byId[$inId])) ? $byId[$inId] : ($byName[$inKey] ?? null);

			if ($outId > 0 && isset($active[$outId])) {
				unset($active[$outId]);
				if ($inPlayer) {
					$active[$inId > 0 ? $inId : $inKey] = $inPlayer;
				}
			} elseif (isset($active[$outKey])) {
				unset($active[$outKey]);
				if ($inPlayer) {
					$active[$inId > 0 ? $inId : $inKey] = $inPlayer;
				}
			}
		}

		// Remove players who received a visible red card
		foreach (array_keys($active) as $key) {
			$p = $active[$key];
			$pName = self::pitchPlayerName($p);
			$pNameKey = self::playerNameKey($pName);
			if (!empty($visiblePlayerEvents[$pNameKey]['red'])) {
				unset($active[$key]);
			}
		}
		return array_values($active);
	}

	private static function presentationSubstitutions(DbConnection $db, $matchId, $side) {
		$items = array();
		try {
			$isHome = $side === 'home' ? 1 : 0;
			$structured = class_exists('StandardMatchEventService') && StandardMatchEventService::storageColumnsAvailable($db);
			$extraColumns = $structured ? ',R.event_context' : '';
			$eventCondition = $structured ? " OR R.event_type='substitution'" : '';
			$sql = "SELECT R.playernames,R.live_visible_at" . $extraColumns . " FROM matchreport R "
				. "LEFT JOIN spiel_text T ON T.id=R.message_id "
				. "WHERE R.match_id=" . (int) $matchId . " AND R.active_home=" . $isHome
				. " AND (T.aktion LIKE '%Auswechslung%' OR T.aktion LIKE '%Wechsel%' " . $eventCondition . ") ORDER BY R.minute ASC,R.id ASC";
			$result = $db->connection->query($sql);
			$now = time();
			while ($result && ($row = $result->fetch_assoc())) {
				$context = self::decodeEventContext($row);
				$parts = array_map('trim', explode(';', (string) ($row['playernames'] ?? '')));
				$out = trim((string) ($context['roles']['sub_out']['name'] ?? $parts[0] ?? ''));
				$in = trim((string) ($context['roles']['sub_in']['name'] ?? $parts[1] ?? ''));
				$outId = (int) ($context['roles']['sub_out']['id'] ?? 0);
				$inId = (int) ($context['roles']['sub_in']['id'] ?? 0);
				if ($out === '' && $outId < 1) continue;
				$visibleAt = (int) ($row['live_visible_at'] ?? 0);
				$items[] = array(
					'out' => $out,
					'in' => $in,
					'out_id' => $outId,
					'in_id' => $inId,
					'visible' => ($visibleAt > 0 && $visibleAt <= $now)
				);
			}
			if ($result) $result->free();
		} catch (Throwable $e) {
			return array();
		}
		return $items;
	}

	private static function pitchPlayerName(array $player) {
		$name = trim((string) ($player['pseudonym'] ?? ''));
		if ($name !== '') return $name;
		return trim((string) ($player['firstName'] ?? '') . ' ' . (string) ($player['lastName'] ?? ''));
	}

	private static function playerNameKey($name) {
		$name = preg_replace('/\s+/u', ' ', trim((string) $name));
		return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
	}

	private static function formationAlignedPitchNodes(array $players, $preset) {
		if (count($players) !== 11 || $preset === '' || !class_exists('TacticalSystemService')) {
			return self::activePlayerPitchNodes($players);
		}
		$slots = TacticalSystemService::getSlotPositionCodesForPreset($preset);
		if (count($slots) !== count($players)) {
			return self::activePlayerPitchNodes($players);
		}
		$remaining = array_values($players);
		$aligned = array();
		foreach ($slots as $slotCode) {
			$slotCode = strtoupper((string) $slotCode);
			$bestIndex = 0;
			$bestScore = -1000;
			foreach ($remaining as $index => $candidate) {
				$playerCode = self::livePlayerPositionCode($candidate);
				$score = self::positionFitScore($playerCode, $slotCode);
				if ($score > $bestScore) {
					$bestScore = $score;
					$bestIndex = $index;
				}
			}
			$player = $remaining[$bestIndex];
			array_splice($remaining, $bestIndex, 1);
			$player['match_position'] = $slotCode;
			$player['position_main'] = $slotCode;
			$aligned[] = $player;
		}
		return self::activePlayerPitchNodes($aligned);
	}

	private static function positionFitScore($playerCode, $slotCode) {
		if ($playerCode === $slotCode) return 100;
		if ($slotCode === 'T' || $playerCode === 'T') return -500;
		$score = self::lineForPosition($playerCode) === self::lineForPosition($slotCode) ? 35 : 0;
		$left = array('LV', 'LM', 'LS');
		$right = array('RV', 'RM', 'RS');
		if (in_array($playerCode, $left, true) === in_array($slotCode, $left, true)) $score += 10;
		if (in_array($playerCode, $right, true) === in_array($slotCode, $right, true)) $score += 10;
		if (in_array($playerCode, array('DM', 'ZM', 'OM'), true)
				&& in_array($slotCode, array('DM', 'ZM', 'OM'), true)) $score += 25;
		return $score;
	}

	private static function activePlayerPitchNodes(array $players) {
		$rows = array();
		foreach ($players as $player) {
			$code = self::livePlayerPositionCode($player);
			$y = self::pitchYForPosition($code);
			$key = (string) $y;
			if (!isset($rows[$key])) $rows[$key] = array();
			$rows[$key][] = array('player' => $player, 'code' => $code, 'y' => $y);
		}
		$nodes = array();
		foreach ($rows as $row) {
			usort($row, function ($a, $b) {
				$order = array('LV' => 1, 'LS' => 1, 'LM' => 1, 'IV' => 2, 'DM' => 2, 'ZM' => 2, 'OM' => 2, 'MS' => 2, 'RV' => 3, 'RS' => 3, 'RM' => 3, 'T' => 2);
				return (int) ($order[$a['code']] ?? 2) - (int) ($order[$b['code']] ?? 2);
			});
			$count = count($row);
			foreach ($row as $index => $node) {
				$node['x'] = $count === 1 ? 50 : 12 + ($index * (76 / max(1, $count - 1)));
				$nodes[] = $node;
			}
		}
		return $nodes;
	}

	private static function pitchYForPosition($code) {
		if ($code === 'T') return 91;
		if (in_array($code, array('LV', 'IV', 'RV'), true)) return 75;
		if ($code === 'DM') return 62;
		if (in_array($code, array('LM', 'ZM', 'RM'), true)) return 49;
		if ($code === 'OM') return 35;
		return 18;
	}

	private static function buildVisibleSpatialStats(array $messages) {
		$zones = array('AL', 'AM', 'AR', 'ML', 'MM', 'MR', 'DL', 'DM', 'DR');
		$counts = array();
		$attacks = array('home' => array('left' => 1, 'centre' => 1, 'right' => 1),
			'guest' => array('left' => 1, 'centre' => 1, 'right' => 1));
		foreach ($zones as $zone) $counts[$zone] = array('home' => 2.0, 'guest' => 2.0);
		foreach ($messages as $message) {
			$side = !empty($message['active_home']) ? 'home' : 'guest';
			$kind = (string) ($message['mc_kind'] ?? '');
			if (in_array($kind, array('phase', 'weather', 'tactic', 'sub_preparation'), true)) continue;
			$rawZone = strtoupper((string) ($message['mc_zone'] ?? ''));
			$zone = isset($counts[$rawZone]) ? $rawZone : 'MM';
			$weight = in_array($kind, array('goal', 'chance', 'corner', 'cross'), true) ? 2.0 : 1.0;
			$counts[$zone][$side] += $weight;
			$attackSide = strtolower((string) ($message['mc_attack_side'] ?? ''));
			if ($attackSide === 'center') $attackSide = 'centre';
			$hasAttackSide = isset($attacks[$side][$attackSide]);
			if (!isset($attacks[$side][$attackSide])) {
				if (isset($counts[$rawZone])) {
					$attackSide = substr($rawZone, -1) === 'L' ? 'left' : (substr($rawZone, -1) === 'R' ? 'right' : 'centre');
					$hasAttackSide = true;
				}
			}
			if ($hasAttackSide && in_array($kind, array('attack', 'goal', 'chance', 'corner', 'cross', 'standard'), true)) {
				$attacks[$side][$attackSide] += $weight;
			}
		}
		$control = array();
		foreach ($counts as $zone => $pair) {
			$total = $pair['home'] + $pair['guest'];
			$home = (int) round(100 * $pair['home'] / max(1, $total));
			$control[$zone] = array('home' => $home, 'guest' => 100 - $home);
		}
		$attackZones = array();
		foreach (array('home', 'guest') as $side) {
			$total = array_sum($attacks[$side]);
			$left = (int) round(100 * $attacks[$side]['left'] / max(1, $total));
			$centre = (int) round(100 * $attacks[$side]['centre'] / max(1, $total));
			$attackZones[$side] = array('left' => $left, 'centre' => $centre, 'right' => max(0, 100 - $left - $centre));
		}
		return array('zone_control' => $control, 'attack_zones' => $attackZones);
	}

	private static function loadSquadNumbers(DbConnection $db, $teamId) {
		$numbers = array();
		try {
			$result = $db->querySelect('player_id,shirt_number', 'squad_number_assignment',
				'team_id = %d AND squad_scope = "%s"', array((int) $teamId, 'pro'));
			while ($row = $result->fetch_array()) {
				$numbers[(int) $row['player_id']] = (int) $row['shirt_number'];
			}
			$result->free();
		} catch (Throwable $e) {
			// Squad numbers are optional; slot numbers remain a safe fallback.
		}
		return $numbers;
	}

	private static function lineForPosition($position) {
		if (in_array($position, array('LV', 'IV', 'RV'), true)) return 'defence';
		if (in_array($position, array('LS', 'MS', 'RS'), true)) return 'striker';
		return 'midfield';
	}

	private static function livePlayerPositionCode(array $player, $fallback = 'ZM') {
		foreach (array('match_position', 'position_main') as $field) {
			$code = strtoupper(trim((string) ($player[$field] ?? '')));
			if (in_array($code, array('T', 'LV', 'IV', 'RV', 'DM', 'LM', 'ZM', 'RM', 'OM', 'LS', 'MS', 'RS'), true)) {
				return $code;
			}
		}
		return $fallback;
	}

	private static function liveTacticPositionLabel($line) {
		switch ($line) {
			case 'goalkeeper': return 'Tor';
			case 'defence': return 'Abwehr';
			case 'striker': return 'Angriff';
			default: return 'Mittelfeld';
		}
	}

	private static function buildVisibleQuickStats(array $messages) {
		$stats = array(
			'possession_home' => 50, 'possession_guest' => 50,
			'shots_home' => 0, 'shots_guest' => 0,
			'shots_on_target_home' => 0, 'shots_on_target_guest' => 0,
			'chances_home' => 0, 'chances_guest' => 0,
			'xg_home' => '', 'xg_guest' => '',
			'cards_home' => 0, 'cards_guest' => 0,
			'yellow_cards_home' => 0, 'yellow_cards_guest' => 0,
			'red_cards_home' => 0, 'red_cards_guest' => 0,
			'corners_home' => 0, 'corners_guest' => 0,
			'passes_home' => 0, 'passes_guest' => 0,
			'pass_attempts_home' => 0, 'pass_attempts_guest' => 0,
			'pass_completed_home' => 0, 'pass_completed_guest' => 0,
			'duels_home' => 0, 'duels_guest' => 0,
			'sprint_duels_home'=>0,'sprint_duels_guest'=>0,'dribbles_home'=>0,'dribbles_guest'=>0,
			'attacks_home' => 0, 'attacks_guest' => 0,
			'fouls_home' => 0, 'fouls_guest' => 0,
			'offsides_home' => 0, 'offsides_guest' => 0,
			'saves_home' => 0, 'saves_guest' => 0,
			'blocks_home' => 0, 'blocks_guest' => 0,
			'crosses_home' => 0, 'crosses_guest' => 0,
			'free_kicks_home' => 0, 'free_kicks_guest' => 0,
			'throw_ins_home' => 0, 'throw_ins_guest' => 0,
			'counterattacks_home' => 0, 'counterattacks_guest' => 0,
		);
		$activity = array('home' => 0, 'guest' => 0);
		$passAttempts = array('home' => 0, 'guest' => 0);
		$passSuccess = array('home' => 0, 'guest' => 0);
		$xg = array('home' => 0.0, 'guest' => 0.0);
		$cornerScenes = array();$cardEvents=array();$teamSides=array();$counterPhases=array();$seenAttacks=array();
		foreach ($messages as $rm) {
			$context = self::decodeEventContext($rm);
			if (!empty($context['flags']['penalty_shootout'])) continue;
			$side = !empty($rm['active_home']) ? 'home' : 'guest';
			$cardEvent=$context;
			$cardEvent['event_type']=($rm['mc_event_type']??'')?:($context['event_type']??'');
			$cardEvent['team_id']=(int)($context['team_id']??0)?:($side==='home'?1:2);
			$teamSides[$cardEvent['team_id']]=$side;$cardEvents[]=$cardEvent;
			$kind = (string) ($rm['mc_kind'] ?? '');
			$type = (string) ($rm['type'] ?? '');
			$eventType = (string) (($rm['mc_event_type'] ?? '') ?: ($context['event_type'] ?? ''));
			if (!in_array($kind, array('phase', 'weather', 'tactic'), true)) {
				$activity[$side]++;
			}
			if (MatchEventMetrics::isCompletedPass(array_merge($context, array('event_type' => $eventType)))) {
				$passAttempts[$side]++;
				$passSuccess[$side]++;
			} elseif (MatchEventMetrics::isFailedPass(array_merge($context, array('event_type' => $eventType)))
					|| stripos($type, 'Pass_daneben') !== false) {
				$passSide = $side;
				$passerTeam=(int)($context['roles']['passer']['team_id']??0);
				if($passerTeam>0 && (int)($context['team_id']??0)>0) {
					$passSide=$passerTeam===(int)$context['team_id']?$side:($side==='home'?'guest':'home');
				} elseif ($eventType === 'defensive_action' && ($context['outcome'] ?? '') === 'pass_deflected') {
					$passSide = $side === 'home' ? 'guest' : 'home';
				}
				$passAttempts[$passSide]++;
			}
			$isV2=!empty($context['ticker_v2']);
			if($isV2){
				$rm['mc_is_var']=$eventType==='var_review' || in_array($context['flags']['var_decision']??'',array('confirmed','overturned'),true);
				$rm['mc_is_glt']=$eventType==='goal_line_review' || in_array($context['flags']['goal_line_decision']??'',array('goal','no_goal'),true);
			}
			$goalExcluded = !$isV2 && (stripos($type, 'Torwart') === 0 || stripos($type, 'kein_Tor') !== false
				|| stripos($eventType, 'goalkeeper') !== false);
			$isGoal = !$goalExcluded && !empty($rm['mc_is_goal']);
			$isShot = !empty($context['event_type'])
				? MatchEventMetrics::isAttempt($context)
				: ($isGoal || $eventType === 'shot' || preg_match('/^(?:Torschuss_|Angriff_Abschluss_)/', $type));
			if ($isShot) {
				$stats['shots_' . $side]++;
				if(!empty($context['event_type'])) {
					$defendingSide=$side==='home'?'guest':'home';
					if(($context['outcome']??'')==='saved')$stats['saves_'.$defendingSide]++;
					if(($context['outcome']??'')==='blocked')$stats['blocks_'.$defendingSide]++;
				}
				$quality = max(4, min(95, (int) ($rm['mc_chance_quality'] ?? $context['chance_quality'] ?? 10)));
				$distance = (int)($context['flags']['shot_distance_m'] ?? 0);
				if ($eventType === 'penalty') {
					$shotXg = 0.78;
				} elseif ($quality >= 70) {
					$shotXg = 0.28 + min(0.35, ($quality - 70) * 0.008);
				} elseif ($distance >= 22) {
					$shotXg = 0.03 + ($quality / 100) * 0.04;
				} else {
					$shotXg = 0.07 + ($quality / 100) * 0.12;
				}
				$xg[$side] += $shotXg;
				if (!empty($context['event_type']) ? MatchEventMetrics::isOnTarget($context)
						: ($isGoal || stripos($type, 'auf_Tor') !== false
						|| stripos($type, 'TW_haelt') !== false || stripos($type, 'Torlinie') !== false)) {
					$stats['shots_on_target_' . $side]++;
				}
				if ($quality >= 65) $stats['chances_' . $side]++;
			}
			if ($kind === 'card' && empty($context['event_type'])) {
				$stats['cards_' . $side]++;
				if (in_array((string) ($rm['mc_card_variant'] ?? ''), array('red', 'second_yellow'), true) || preg_match('/Gelb[-_ ]?Rot|Rote?_?Karte|Karte_rot|red_card/i', $type)) {
					$stats['red_cards_' . $side]++;
				} else {
					$stats['yellow_cards_' . $side]++;
				}
			}
			if (!empty($context['event_type']) ? $eventType==='duel_ball_won' : $kind === 'duel') $stats['duels_' . $side]++;
			if($eventType==='sprint_duel')$stats['sprint_duels_'.$side]++;
			if($eventType==='dribble_completed') {
				$action = (string)($context['flags']['dribble_resolution']['action'] ?? '');
				if ($action !== 'close_control') {
					$stats['dribbles_'.$side]++;
				}
			}
			if (!empty($context['event_type']) ? $eventType === 'foul' : ($kind === 'foul' || preg_match('/(?:^|_)Foul(?:_|$)/i', $type))) $stats['fouls_' . $side]++;
			if (!empty($context['event_type']) ? $eventType === 'offside' : ($kind === 'offside' || stripos($type, 'Abseits') === 0)) $stats['offsides_' . $side]++;
			if (empty($context['event_type']) && ($kind === 'goalkeeper' || stripos($eventType, 'goalkeeper') !== false)
					&& preg_match('/Parade|pariert|gehalten|haelt|hält|TW_haelt/i', $type . ' ' . (string) ($rm['message'] ?? ''))) {
				$stats['saves_' . $side]++;
			}
			if (empty($context['event_type']) && preg_match('/Block|Geblockt|geblockt/i', $type . ' ' . (string) ($rm['message'] ?? ''))) $stats['blocks_' . $side]++;
			if (!empty($context['event_type']) ? (MatchEventMetrics::isCompletedPass($context) && !empty($context['flags']['delivery_resolution'])) : ($kind === 'cross' || preg_match('/Flanke|Hereingabe|Cutback/i', $type))) $stats['crosses_' . $side]++;
			if (!empty($context['event_type']) ? in_array($eventType,array('free_kick','indirect_free_kick'),true) : preg_match('/Freistoss|Freistoß/i', $type)) $stats['free_kicks_' . $side]++;
			if (!empty($context['event_type']) ? $eventType==='throw_in' : ($kind === 'throw_in' || stripos($type, 'Einwurf') === 0)) $stats['throw_ins_' . $side]++;
			if(!empty($context['flags']['counterattack']) && !empty($context['flags']['transition_ball_win_event_id'])) {
				$phaseKey=$side.':'.$context['flags']['transition_ball_win_event_id'];
				if(!isset($counterPhases[$phaseKey])){$counterPhases[$phaseKey]=true;$stats['counterattacks_'.$side]++;}
			} elseif(empty($context['event_type']) && stripos($type,'Konter')!==false)$stats['counterattacks_'.$side]++;
			$attackId = (int) ($rm['mc_attack_id'] ?? $context['attack_id'] ?? 0);
			if ($attackId > 0) {
				$attKey = $side . ':' . $attackId;
				if (!isset($seenAttacks[$attKey])) {
					$seenAttacks[$attKey] = true;
					$stats['attacks_' . $side]++;
				}
			} elseif (in_array($kind, array('attack', 'chance', 'cross', 'standard', 'corner'), true)) {
				$stats['attacks_' . $side]++;
			}
			if (!empty($context['event_type']) ? MatchEventMetrics::isCornerOccurrence($context) : $kind === 'corner') {
				$scene = (int) ($rm['mc_scene_id'] ?? 0);
				$key = $side . ':' . ($scene > 0 ? $scene : (int) ($rm['report_id'] ?? count($cornerScenes) + 1));
				if(($context['flags']['physical_model']??'')==='discrete_pitch_v1')$key=$side.':native:'.(int)$context['event_id'];
				if (!isset($cornerScenes[$key])) {
					$cornerScenes[$key] = true;
					$stats['corners_' . $side]++;
				}
			}
		}
		foreach(MatchEventMetrics::cardCounts($cardEvents) as $teamId=>$counts) {
			$side=$teamSides[$teamId]??null;if(!$side)continue;
			foreach($counts as $key=>$value)$stats[$key.'_'.$side]=$value;
		}
		$totalActivity = $activity['home'] + $activity['guest'];
		$stats['possession_recorded'] = $totalActivity > 0;
		if ($totalActivity > 0) {
			$stats['possession_home'] = (int) round(100 * $activity['home'] / $totalActivity);
			$stats['possession_guest'] = 100 - $stats['possession_home'];
		}
		$tickCounts=array('home'=>0,'guest'=>0);$unknownTickTeam=false;
		foreach(MatchEventMetrics::possessionTicks($cardEvents) as $teamId=>$count) {
			if(!isset($teamSides[$teamId])){$unknownTickTeam=true;break;}$tickCounts[$teamSides[$teamId]]+=$count;
		}
		if(!$unknownTickTeam && array_sum($tickCounts)>0) {
			$stats['possession_home']=(int)round(100*$tickCounts['home']/array_sum($tickCounts));$stats['possession_guest']=100-$stats['possession_home'];
		}
		foreach (array('home', 'guest') as $side) {
			$stats['pass_attempts_' . $side] = $passAttempts[$side];
			$stats['pass_completed_' . $side] = $passSuccess[$side];
			$stats['passes_' . $side] = $passAttempts[$side] > 0
				? (int) round(100 * $passSuccess[$side] / $passAttempts[$side]) : 0;
			$stats['xg_' . $side] = $xg[$side] > 0 ? number_format($xg[$side], 2, ',', '') : '0,00';
		}
		return $stats;
	}

	private static function buildAnalysis(DbConnection $db, array $match) {
		if (!class_exists('StandardMatchAnalysisService', false)) {
			$file = dirname(__FILE__) . '/StandardMatchAnalysisService.class.php';
			if (is_file($file)) {
				require_once $file;
			}
		}
		if (!class_exists('StandardMatchAnalysisService', false)) {
			return array('available' => false);
		}
		try {
			return StandardMatchAnalysisService::build($db, $match);
		} catch (Throwable $e) {
			$log = defined('BASE_FOLDER')
				? rtrim(BASE_FOLDER, '/\\') . '/generated/standard_match_analysis_errors.log'
				: dirname(dirname(__DIR__)) . '/generated/standard_match_analysis_errors.log';
			@file_put_contents($log, date('Y-m-d H:i:s') . ' ' . $e->getMessage() . PHP_EOL, FILE_APPEND);
			return array('available' => false);
		}
	}

	private static function buildQuickStats(DbConnection $db, array $match, $matchId) {
		$empty = array(
			'possession_home' => 50,
			'possession_guest' => 50,
			'shots_home' => 0,
			'shots_guest' => 0,
			'shots_on_target_home' => 0,
			'shots_on_target_guest' => 0,
			'chances_home' => 0,
			'chances_guest' => 0,
			'xg_home' => '',
			'xg_guest' => '',
			'cards_home' => 0,
			'cards_guest' => 0,
			'yellow_cards_home' => 0,
			'yellow_cards_guest' => 0,
			'red_cards_home' => 0,
			'red_cards_guest' => 0,
			'corners_home' => 0,
			'corners_guest' => 0,
			'passes_home' => 0, 'passes_guest' => 0,
			'pass_attempts_home' => 0, 'pass_attempts_guest' => 0,
			'pass_completed_home' => 0, 'pass_completed_guest' => 0,
			'duels_home' => 0, 'duels_guest' => 0,
			'attacks_home' => 0, 'attacks_guest' => 0,
			'fouls_home' => 0, 'fouls_guest' => 0,
			'offsides_home' => 0, 'offsides_guest' => 0,
			'saves_home' => 0, 'saves_guest' => 0,
			'blocks_home' => 0, 'blocks_guest' => 0,
			'crosses_home' => 0, 'crosses_guest' => 0,
			'free_kicks_home' => 0, 'free_kicks_guest' => 0,
			'throw_ins_home' => 0, 'throw_ins_guest' => 0,
			'counterattacks_home' => 0, 'counterattacks_guest' => 0,
		);
		if ($matchId < 1) {
			return $empty;
		}
		if (class_exists('SimulationStateHelper')) {
			SimulationStateHelper::ensureMatchAggregateSchema($db);
		}

		$cols = array(
			'SUM(shoots)' => 'shoots',
			'SUM(ballcontacts)' => 'ballcontacts',
			'SUM(tore)' => 'goals',
			'SUM(karte_gelb)' => 'yellowCards',
			'SUM(karte_rot)' => 'redCards',
			'SUM(COALESCE(shots_on_target,0))' => 'shotsOnTargetRaw',
			'SUM(COALESCE(big_chances_missed,0))' => 'bigChancesMissed',
			'SUM(COALESCE(goals_inside_box,0))' => 'goalsInsideBox',
			'SUM(COALESCE(passes_successed,0))' => 'passesSuccess',
			'SUM(COALESCE(passes_failed,0))' => 'passesFailed',
			'SUM(COALESCE(wontackles,0))' => 'tacklesWon',
		);
		$home = self::fetchTeamAgg($db, $cols, $matchId, (int) ($match['match_home_id'] ?? 0));
		$guest = self::fetchTeamAgg($db, $cols, $matchId, (int) ($match['match_guest_id'] ?? 0));

		$ballSum = (int) $home['ballcontacts'] + (int) $guest['ballcontacts'];
		$possHome = $ballSum > 0 ? (int) round(100 * (int) $home['ballcontacts'] / $ballSum) : 50;
		$possGuest = 100 - $possHome;

		$homeCorners = max(self::countTickerLike($db, $matchId, true, 'Ecke%'), (int) ($match['match_home_corners'] ?? 0));
		$guestCorners = max(self::countTickerLike($db, $matchId, false, 'Ecke%'), (int) ($match['match_guest_corners'] ?? 0));

		$homeChances = max(0, (int) $home['bigChancesMissed'] + (int) $home['goalsInsideBox']);
		$guestChances = max(0, (int) $guest['bigChancesMissed'] + (int) $guest['goalsInsideBox']);

		$homeCards = (int) $home['yellowCards'] + (int) $home['redCards'];
		$guestCards = (int) $guest['yellowCards'] + (int) $guest['redCards'];

		$xgHome = self::estimateXgLite($home);
		$xgGuest = self::estimateXgLite($guest);
		$homePassAttempts = (int) $home['passesSuccess'] + (int) $home['passesFailed'];
		$guestPassAttempts = (int) $guest['passesSuccess'] + (int) $guest['passesFailed'];

		return array_merge($empty, array(
			'possession_home' => $possHome,
			'possession_guest' => $possGuest,
			'possession_recorded' => $ballSum > 0,
			'shots_home' => (int) $home['shoots'],
			'shots_guest' => (int) $guest['shoots'],
			'shots_on_target_home' => (int) $home['shotsOnTargetRaw'],
			'shots_on_target_guest' => (int) $guest['shotsOnTargetRaw'],
			'chances_home' => $homeChances,
			'chances_guest' => $guestChances,
			'xg_home' => $xgHome > 0 ? number_format($xgHome, 2, ',', '') : '',
			'xg_guest' => $xgGuest > 0 ? number_format($xgGuest, 2, ',', '') : '',
			'cards_home' => $homeCards,
			'cards_guest' => $guestCards,
			'yellow_cards_home' => (int) $home['yellowCards'],
			'yellow_cards_guest' => (int) $guest['yellowCards'],
			'red_cards_home' => (int) $home['redCards'],
			'red_cards_guest' => (int) $guest['redCards'],
			'corners_home' => $homeCorners,
			'corners_guest' => $guestCorners,
			'passes_home' => $homePassAttempts > 0 ? (int) round(100 * (int) $home['passesSuccess'] / $homePassAttempts) : 0,
			'passes_guest' => $guestPassAttempts > 0 ? (int) round(100 * (int) $guest['passesSuccess'] / $guestPassAttempts) : 0,
			'pass_attempts_home' => $homePassAttempts,
			'pass_attempts_guest' => $guestPassAttempts,
			'pass_completed_home' => (int) $home['passesSuccess'],
			'pass_completed_guest' => (int) $guest['passesSuccess'],
			'duels_home' => (int) $home['tacklesWon'],
			'duels_guest' => (int) $guest['tacklesWon'],
		));
	}

	private static function fetchTeamAgg(DbConnection $db, array $cols, $matchId, $teamId) {
		$row = array(
			'shoots' => 0, 'ballcontacts' => 0, 'goals' => 0, 'yellowCards' => 0, 'redCards' => 0,
			'shotsOnTargetRaw' => 0, 'bigChancesMissed' => 0, 'goalsInsideBox' => 0,
			'passesSuccess' => 0, 'passesFailed' => 0, 'tacklesWon' => 0,
		);
		if ($teamId < 1) {
			return $row;
		}
		$res = $db->querySelect($cols, 'spiel_berechnung', 'spiel_id = %d AND team_id = %d', array($matchId, $teamId));
		$fetched = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$fetched) {
			return $row;
		}
		foreach ($row as $k => $v) {
			$row[$k] = isset($fetched[$k]) ? (int) $fetched[$k] : 0;
		}
		return $row;
	}

	private static function estimateXgLite(array $stats) {
		$shots = (int) ($stats['shoots'] ?? 0);
		$goals = (int) ($stats['goals'] ?? 0);
		$big = (int) ($stats['bigChancesMissed'] ?? 0) + (int) ($stats['goalsInsideBox'] ?? 0);
		if ($shots < 1 && $goals < 1) {
			return 0.0;
		}
		return round($goals * 0.72 + $shots * 0.06 + $big * 0.14, 2);
	}

	private static function countTickerLike(DbConnection $db, $matchId, $isHome, $actionPattern) {
		$col = $isHome ? 'active_home' : 'active_home';
		$val = $isHome ? '1' : '0';
		$sql = 'SELECT COUNT(*) AS c FROM matchreport AS R'
			. ' INNER JOIN spiel_text AS T ON T.id = R.message_id'
			. ' WHERE R.match_id = ' . (int) $matchId
			. ' AND R.' . $col . ' = \'' . $val . '\''
			. ' AND T.aktion LIKE \'' . $db->connection->real_escape_string($actionPattern) . '\'';
		$r = @$db->connection->query($sql);
		if (!$r) {
			return 0;
		}
		$row = $r->fetch_assoc();
		$r->free();
		return (int) ($row['c'] ?? 0);
	}

	private static function buildSidebarStats(array $quickStats) {
		$rows = array(
			array('key' => 'possession', 'home' => (int) $quickStats['possession_home'], 'guest' => (int) $quickStats['possession_guest'], 'percent' => true),
			array('key' => 'shots', 'home' => (int) $quickStats['shots_home'], 'guest' => (int) $quickStats['shots_guest']),
			array('key' => 'corners', 'home' => (int) $quickStats['corners_home'], 'guest' => (int) $quickStats['corners_guest']),
			array('key' => 'cards', 'home' => (int) $quickStats['cards_home'], 'guest' => (int) $quickStats['cards_guest']),
		);
		if (array_key_exists('passes_home', $quickStats)) {
			$rows[] = array('key' => 'passes', 'home' => (int) $quickStats['passes_home'], 'guest' => (int) $quickStats['passes_guest'], 'percent' => true);
		}
		if (array_key_exists('duels_home', $quickStats)) {
			$rows[] = array('key' => 'duels', 'home' => (int) $quickStats['duels_home'], 'guest' => (int) $quickStats['duels_guest']);
		}
		return $rows;
	}

	public static function buildMatchInfo(array $match, I18n $i18n, ?DbConnection $db = null, int $matchId = 0) {
		$type = (string) ($match['match_type'] ?? '');
		$competition = $type === 'league' ? (string) ($match['match_league_name'] ?? $match['match_league'] ?? '')
			: ($type === 'cup' ? (string) ($match['match_cup_name'] ?? '') : '');
		if ($competition === '') {
			$competition = $type !== '' ? $i18n->getMessage('matchtype_' . $type) : '–';
		}
		$weatherType = trim((string) ($match['match_weather_type'] ?? $match['match_temperature'] ?? ''));
		$weather = self::weatherLabel($weatherType);
		$temp = trim((string) ($match['match_weather_temp'] ?? ''));
		if ($temp !== '') {
			$weather = trim($temp . '°C' . ($weather !== '' ? ', ' . $weather : ''));
		}
		$audience = $match['match_audience'] ?? null;
		$sale = $db && $matchId > 0 && $audience !== null ? TicketingService::settled($db,$matchId) : null;
		$occupancy = $sale['occupancy_pct'] ?? null;
		return array(
			'competition' => $competition,
			'matchday' => (int) ($match['match_matchday'] ?? 0),
			'stadium' => (string) ($match['match_stadium_name'] ?? '–'),
			'audience' => $audience !== null ? number_format((int) $audience, 0, ',', '.') : '–',
			'occupancy' => $occupancy !== null ? number_format($occupancy, 1, ',', '.') . ' %' : null,
			'sold_out' => $sale && $sale['capacity'] > 0 && $sale['audience'] === $sale['capacity'],
			'referee' => (string) ($match['match_referee_name'] ?? $match['match_referee'] ?? '–'),
			'weather' => $weather !== '' ? $weather : '–',
		);
	}

	private static function weatherLabel($type) {
		$type = strtolower(trim((string) $type));
		if ($type === '') {
			return '';
		}
		$labels = array(
			'sunny' => 'Sonnig',
			'clear' => 'Klar',
			'cloudy' => 'Bewölkt',
			'overcast' => 'Bewölkt',
			'rain' => 'Leichter Regen',
			'heavy_rain' => 'Starker Regen',
			'snow' => 'Schnee',
			'storm' => 'Sturm',
			'fog' => 'Nebel',
			'windy' => 'Windig',
		);
		return $labels[$type] ?? ucfirst(str_replace('_', ' ', $type));
	}

	public static function buildHighlights(array $reportmessages) {
		$raw = array();
		$idx = 0;
		foreach ($reportmessages as $rm) {
			$type = (string) ($rm['type'] ?? '');
			$kind = self::classifyEventKind($type);
			if (!in_array($kind, array('goal', 'card'), true)) {
				continue;
			}
			$minute = (int) ($rm['minute'] ?? 0);
			$player = self::primaryPlayerName($rm);
			$assist = '';
			if ($kind === 'goal') {
				$assist = trim((string) ($rm['ticker_assist_name'] ?? ''));
				if ($assist === '' && class_exists('MatchTickerViewHelper')) {
					$assist = trim(MatchTickerViewHelper::extractAssistPlayerName(
						$type,
						(string) ($rm['playerNames'] ?? '')
					));
				}
			}
			$raw[] = array(
				'_idx' => $idx++,
				'minute' => $minute,
				'kind' => $kind,
				'is_home' => !empty($rm['active_home']),
				'label' => $player !== '' ? $player : self::fallbackLabel($kind, $type),
				'score' => '',
				'assist' => $assist,
				'card_variant' => $kind === 'card' ? self::classifyCardVariant($type) : '',
			);
		}
		// Compute scores from goal sequence (home:guest), independent from ticker-provided strings.
		usort($raw, function ($a, $b) {
			$ma = (int) ($a['minute'] ?? 0);
			$mb = (int) ($b['minute'] ?? 0);
			if ($ma !== $mb) {
				return ($ma < $mb) ? -1 : 1;
			}
			return (int) ($a['_idx'] ?? 0) - (int) ($b['_idx'] ?? 0);
		});
		$hg = 0;
		$gg = 0;
		foreach ($raw as $i => $row) {
			if (($row['kind'] ?? '') === 'goal') {
				if (!empty($row['is_home'])) {
					$hg++;
				} else {
					$gg++;
				}
				$raw[$i]['score'] = $hg . ':' . $gg;
			}
			unset($raw[$i]['_idx']);
		}
		usort($raw, function ($a, $b) {
			return (int) ($b['minute'] ?? 0) - (int) ($a['minute'] ?? 0);
		});
		return array_slice($raw, 0, 12);
	}

	private static function classifyCardVariant($type) {
		$type = (string) $type;
		if (preg_match('/^Karte_gelb_rot/', $type)) {
			return 'second_yellow';
		}
		if (preg_match('/^Karte_rot/', $type)) {
			return 'red';
		}
		return 'yellow';
	}

	public static function buildMomentum(array $reportmessages, $segments = 36, $duration = null) {
		$segments = max(12, min(48, (int) $segments));
		$home = array_fill(0, $segments, 0.0);
		$guest = array_fill(0, $segments, 0.0);
		$maxMinute = $duration ?? 90;
		foreach ($reportmessages as $rm) {
			$minute = (int) ($rm['minute'] ?? 0);
			if ($duration === null && $minute > $maxMinute) {
				$maxMinute = min(120, $minute);
			}
		}
		foreach ($reportmessages as $rm) {
			$minute = max(1, (int) ($rm['minute'] ?? 1));
			$idx = (int) min($segments - 1, floor(($minute - 1) / max(1, $maxMinute) * $segments));
			$eventType = (string) ($rm['mc_event_type'] ?? '');
			$weights = array('goal' => 5.0, 'shot' => 2.0, 'corner' => 1.0, 'pass_completed' => .3, 'long_pass_completed' => .4, 'duel_ball_won' => .5, 'pass_intercepted' => .5);
			$weight = $eventType !== '' ? (float) ($weights[$eventType] ?? 0) : self::momentumWeight((string) ($rm['type'] ?? ''));
			if ($weight < 0.01) {
				continue;
			}
			if (!empty($rm['active_home'])) {
				$home[$idx] += $weight;
			} else {
				$guest[$idx] += $weight;
			}
		}
		$bars = array();
		for ($i = 0; $i < $segments; $i++) {
			$total = $home[$i] + $guest[$i];
			$homePct = $total > 0 ? (int) round(100 * $home[$i] / $total) : 50;
			$bars[] = array('home_pct' => $homePct, 'guest_pct' => 100 - $homePct);
		}
		return $bars;
	}

	private static function momentumWeight($type) {
		if (class_exists('MatchTickerViewHelper') && MatchTickerViewHelper::isGoalEventType($type)) {
			return 5.0;
		}
		if (preg_match('/^Torschuss_auf_Tor/', $type)) {
			return 2.5;
		}
		if (preg_match('/^Torschuss_/', $type)) {
			return 1.2;
		}
		if (preg_match('/^Ecke/', $type)) {
			return 1.0;
		}
		if (preg_match('/^Karte_/', $type)) {
			return 0.5;
		}
		return 0.3;
	}

	public static function enrichTimelineMessages(DbConnection $db, array $match, array $reportmessages) {
		$homeId = (int) ($match['match_home_id'] ?? 0);
		$guestId = (int) ($match['match_guest_id'] ?? 0);
		$out = array();
		$openingFormationKeep = array();
		foreach ($reportmessages as $candidateIndex => $candidate) {
			if ((string) ($candidate['type'] ?? '') !== 'Formation_Startstruktur') {
				continue;
			}
			$sideKey = !empty($candidate['active_home']) ? 'home' : 'guest';
			$minute = (int) ($candidate['minute'] ?? 0);
			if (!isset($openingFormationKeep[$sideKey]) || $minute < $openingFormationKeep[$sideKey]['minute']) {
				$openingFormationKeep[$sideKey] = array('index' => $candidateIndex, 'minute' => $minute);
			}
		}
		foreach ($reportmessages as $rmIndex => $rm) {
			$type = (string) ($rm['type'] ?? '');
			if ($type === 'Formation_Startstruktur') {
				$sideKey = !empty($rm['active_home']) ? 'home' : 'guest';
				if (isset($openingFormationKeep[$sideKey]) && $openingFormationKeep[$sideKey]['index'] !== $rmIndex) {
					continue;
				}
			}
			$context = self::decodeEventContext($rm);
			$eventType = (string) ($rm['event_type'] ?? $context['event_type'] ?? '');
			$kind = self::classifyStructuredEventKind($eventType, $context, self::classifyEventKind($type));
			$isSubstitutionPreparation = strpos($type, 'Auswechslung_Vorbereitung') === 0;
			if ($isSubstitutionPreparation) {
				$eventType = 'substitution_preparation';
				$kind = 'sub_preparation';
			}
			$isStoppageTime = strpos($type, 'Nachspielzeit_') === 0;
			if ($isStoppageTime) {
				$eventType = 'match_phase';
				$kind = 'phase';
			}
			$isWeatherEvent = $kind === 'weather';
			$isTacticalObservation = self::isTacticalObservationType($type);
			if ($isTacticalObservation) {
				$kind = 'phase';
			}
			$teamId = !empty($rm['active_home']) ? $homeId : $guestId;
			$rm['mc_kind'] = $kind;
			$rm['mc_event_id'] = (int) ($rm['event_id'] ?? $context['event_id'] ?? 0);
			$rm['mc_attack_id'] = (int) ($rm['attack_id'] ?? $context['attack_id'] ?? 0);
			$rm['mc_scene_id'] = (int) ($rm['scene_id'] ?? $context['scene_id'] ?? 0);
			$rm['mc_importance'] = (int) ($rm['event_importance'] ?? $context['importance'] ?? 0);
			$rm['mc_chance_quality'] = (int) ($rm['chance_quality'] ?? $context['chance_quality'] ?? $context['flags']['chance_quality'] ?? 0);
			$rm['mc_event_type'] = $eventType;
			$rm['mc_event_subtype'] = (string)($context['outcome']??'');
			$rm['mc_clock']=$context['flags']['clock']??array();
			$rm['mc_shootout_attempt']=$context['flags']['shootout_attempt']??null;
			$rm['mc_attack_type'] = (string) ($context['attack_type'] ?? '');
			$rm['mc_zone'] = strtoupper((string) ($context['zone'] ?? $context['flags']['zone'] ?? ''));
			$rm['mc_attack_side'] = strtolower((string) ($context['attack_side'] ?? $context['flags']['attack_side'] ?? ''));
			$primaryPlayer = self::primaryPlayer($rm, $context, $eventType);
			$rm['mc_player'] = (string) ($primaryPlayer['name'] ?? '');
			$primaryTeamId = (int) ($primaryPlayer['team_id'] ?? 0);
			if ($isTacticalObservation || $isStoppageTime || $isWeatherEvent) {
				$rm['mc_player'] = '';
				$primaryPlayer['team_id'] = 0;
			}
			$eventTeam = strtolower(trim((string) ($context['event_team'] ?? '')));
			$isScoringEvent = $kind === 'goal' || $eventType === 'goal'
				|| (in_array($eventType,array('free_kick','penalty'),true) && ($context['outcome']??'')==='goal')
				|| (class_exists('MatchTickerViewHelper') && MatchTickerViewHelper::isGoalEventType($type));
			// Bei Eigentoren ist der angezeigte Hauptspieler der Verteidiger. Die
			// Mannschaft des Ereignisses (Logo, Seite und Zwischenstand) bleibt aber
			// zwingend die angreifende Mannschaft aus dem strukturierten Event.
			if ($isScoringEvent && in_array($eventTeam, array('home', 'away'), true)) {
				$rm['active_home'] = $eventTeam === 'home';
				$teamId = $rm['active_home'] ? $homeId : $guestId;
			}
			// The matchreport side is authoritative for ordinary actions. Resolving a
			// player can point at a transferred/duplicate player record and used to
			// move whole passages into the wrong team, corrupting live possession and
			// momentum. Only a structured scoring event may explicitly override it.
			$rm['mc_side'] = !empty($rm['active_home']) ? 'home' : 'guest';
			$pictureTeamId = $primaryTeamId > 0 ? $primaryTeamId : $teamId;
			$rm['mc_team_id'] = $teamId;
			$rm['mc_player_id'] = (int) ($primaryPlayer['id'] ?? 0);
			$rm['mc_player_picture'] = !empty($context['ticker_v2']) && $rm['mc_player_id']<1 ? ''
				: self::resolvePlayerPicture($db, $pictureTeamId, $rm['mc_player'], $rm['mc_player_id']);
			$rm['mc_team_logo'] = !empty($rm['active_home'])
				? (string) ($match['match_home_logo'] ?? $match['match_home_picture'] ?? '')
				: (string) ($match['match_guest_logo'] ?? $match['match_guest_picture'] ?? '');
			$rm['mc_team_name'] = !empty($rm['active_home'])
				? (string) ($match['match_home_name'] ?? '')
				: (string) ($match['match_guest_name'] ?? '');
			$rm['mc_neutral_event'] = $isStoppageTime || $isWeatherEvent;
			if ($isStoppageTime || $isWeatherEvent) {
				$rm['mc_team_logo'] = '';
				$rm['mc_team_name'] = '';
			}
			if ($kind === 'sub_preparation') {
				$rm['mc_event_icon'] = '↥';
				$rm['mc_event_label'] = 'Wechselvorbereitung';
			}
			$rm['mc_is_var'] = class_exists('MatchTickerVariantService')
				? MatchTickerVariantService::isVideoAssistantReviewKey($type)
				: (bool) preg_match('/^(?:Tor(?:_mit_vorlage)?_VAR|Elfmeter_.*VAR|Karte_rot_VAR)/i', $type);
			$rm['mc_is_glt'] = (bool) preg_match('/Torlinientechnik/i', $type)
				|| (string) ($context['flags']['goal_flavor'] ?? '') === 'goal_line_technology'
				|| (string) ($context['flags']['shot_outcome'] ?? '') === 'goal_line_technology_no_goal';
			$goalExcluded = !empty($context['flags']['penalty_shootout']) || stripos($type, 'Torwart') === 0 || stripos($type, 'kein_Tor') !== false
				|| stripos($eventType, 'goalkeeper') !== false;
			// Die strukturierte Engine-Klassifizierung ist genauso verbindlich wie
			// der alte Ticker-Typ. Sonst tauchen korrekt gezählte Tore im Filter
			// \"Tore\" nicht auf, wenn die historische Typbezeichnung abweicht.
			if ($isScoringEvent && !$goalExcluded) {
				$kind = 'goal';
				$rm['mc_kind'] = 'goal';
			}
			$rm['mc_is_goal'] = !$goalExcluded && $isScoringEvent;
			$rm['mc_card_variant'] = $kind === 'card' ? self::classifyCardVariant($type) : '';
			$showHeadline = self::shouldShowEventHeadline($kind);
			$rm['mc_event_icon'] = $showHeadline ? self::eventIcon($kind, $type) : '';
			$rm['mc_event_label'] = $showHeadline ? self::structuredEventLabel($kind, $eventType, $context, $type) : '';
			$rm['mc_medical_history_note'] = $kind === 'injury'
				? self::medicalHistoryNote((array) ($context['flags']['prior_medical_events'] ?? array()))
				: '';
			if ($isTacticalObservation) {
				$rm['mc_event_icon'] = '◇';
				$rm['mc_event_label'] = 'Taktische Beobachtung';
			}
			if ($isStoppageTime) {
				$rm['mc_event_icon'] = '◷';
				$rm['mc_event_label'] = 'Nachspielzeit';
			}
			if (!empty($rm['mc_is_var'])) {
				$rm['mc_event_icon'] = '📺';
				$rm['mc_event_label'] = self::varDecisionLabel($type);
			}
			if (!empty($rm['mc_is_glt'])) {
				$rm['mc_event_icon'] = '◉';
				$rm['mc_event_label'] = $kind === 'goal'
					? 'Torlinientechnik · Tor'
					: 'Torlinientechnik · Kein Tor';
			}
			// The action key is exclusively an internal selector for the text pool.
			// Only events with a dedicated stadium/event card expose an identity.
			$rm['mc_show_event_identity'] = in_array($kind, array('goal', 'card', 'injury', 'penalty'), true)
				|| !empty($rm['mc_is_var']) || !empty($rm['mc_is_glt']);
			require_once __DIR__ . '/BlueprintTickerPresentationService.class.php';
			$rm['mc_presentation'] = BlueprintTickerPresentationService::describe($rm, $context);
			$rm['mc_show_event_identity'] = $rm['mc_presentation']['level'] === 'special';
			$rm['mc_is_var']=$rm['mc_presentation']['is_var'];
			$rm['mc_is_glt']=$rm['mc_presentation']['is_goal_line'];
			$rm['mc_is_goal']=$rm['mc_presentation']['is_goal'];
			$rm['mc_card_variant']=$rm['mc_presentation']['is_card']?$rm['mc_presentation']['event']:'';
			// Ordinary labels remain internal. No generic category headline can
			// leak into either the initial timeline or an AJAX update.
			if(!$rm['mc_show_event_identity'])$rm['mc_event_label']='';
			$rm['mc_system_label']='';
			if($eventType==='match_boundary' && ($context['ticker_v2']['commentary_source']??'')==='event_metadata') {
				$rm['mc_system_label']=array('kickoff'=>'ANPFIFF','half_time'=>'HALBZEIT','second_half'=>'ZWEITE HALBZEIT',
					'full_time'=>'ABPFIFF','extra_time'=>'VERLÄNGERUNG','extra_time_half'=>'PAUSE DER VERLÄNGERUNG',
					'penalty_shootout'=>'ELFMETERSCHIESSEN','pre_match'=>'VOR DEM ANPFIFF',
					'stoppage_time'=>'NACHSPIELZEIT')[$context['outcome']??'']??'SPIELUNTERBRECHUNG';
			}
			$rm['mc_sub_out'] = '';
			$rm['mc_sub_in'] = '';
			if ($kind === 'sub') {
				if(!empty($context['ticker_v2'])) {
					$rm['mc_sub_out']=(string)($context['roles']['sub_out']['name']??'');
					$rm['mc_sub_in']=(string)($context['roles']['sub_in']['name']??'');
				} else {
					$parts = array_map('trim', explode(';', (string) ($rm['playerNames'] ?? '')));
					$rm['mc_sub_out'] = isset($parts[0]) ? $parts[0] : '';
					$rm['mc_sub_in'] = isset($parts[1]) ? $parts[1] : '';
				}
			}
			$out[] = $rm;
		}
		self::attachRunningScores($out);
		return $out;
	}

	private static function shouldShowEventHeadline($kind) {
		return in_array((string) $kind, array(
			'goal',
			'card',
			'sub',
			'sub_preparation',
			'chance',
			'var',
			'tactic',
			'injury',
			'corner',
			'standard',
			'offside',
			'foul',
			'phase',
			'goalkeeper',
			'throw_in',
			'cross',
		), true);
	}

	/** @param array<int,array<string,mixed>> $events */
	private static function medicalHistoryNote(array $events) {
		if (!count($events)) {
			return '';
		}
		$labels = array();
		foreach (array_slice($events, -3) as $event) {
			$minute = max(0, (int) ($event['minute'] ?? 0));
			$category = trim(str_replace('_', ' ', (string) ($event['category'] ?? 'Behandlung')));
			$labels[] = $minute . "' " . ($category !== '' ? $category : 'Behandlung');
		}
		return 'Vorherige medizinische Auffaelligkeit: ' . implode(' · ', $labels);
	}

	private static function decodeEventContext(array $rm) {
		$raw = (string) ($rm['event_context'] ?? '');
		if ($raw === '') {
			return array();
		}
		$context = json_decode($raw, true);
		return is_array($context) ? $context : array();
	}

	private static function classifyStructuredEventKind($eventType, array $context, $fallback) {
		if($eventType==='penalty' && !empty($context['flags']['penalty_shootout']))return 'shootout';
		switch ((string) $eventType) {
			case 'substitution': return 'sub';
			case 'substitution_preparation': return 'sub_preparation';
			case 'var_review': return 'var';
			case 'goal_line_review': return 'glt';
			case 'treatment': return 'treatment';
			case 'match_boundary': return 'system';
			case 'goal':
				return 'goal';
			case 'shot':
				return 'chance';
			case 'corner':
				return 'corner';
			case 'free_kick':
				return (string) ($context['outcome'] ?? '') === 'goal' ? 'goal' : 'standard';
			case 'penalty':
				return (string) ($context['outcome'] ?? '') === 'goal' ? 'goal' : 'penalty';
			case 'yellow_card':
			case 'second_yellow_card':
			case 'red_card':
				return 'card';
			case 'injury':
				return 'injury';
			case 'tactical_change':
				return 'tactic';
			case 'duel_ball_won':
			case 'dribble_completed':
				return 'duel';
			case 'pass_intercepted':
				return 'attack';
			case 'goalkeeper_sweep':
				return 'goalkeeper';
			case 'throw_in':
				return 'throw_in';
			case 'offside':
				return 'offside';
			case 'foul':
				return 'foul';
			case 'second_ball':
				return 'attack';
			case 'cross':
				return 'cross';
			case 'match_phase':
				return 'phase';
			case 'pass_completed':
			case 'long_pass_completed':
				return 'attack';
			default:
				return (string) $fallback;
		}
	}

	private static function structuredEventLabel($kind, $eventType, array $context, $fallbackType) {
		$eventType = (string) $eventType;
		if ($eventType === 'goal') {
			return 'Tor';
		}
		if ($eventType === 'shot') {
			return 'Abschluss';
		}
		if ($eventType === 'cross') {
			return 'Flanke abgefälscht';
		}
		if ($eventType === 'match_phase') {
			return 'Spielphase';
		}
		if ($eventType === 'duel_ball_won') {
			return 'Zweikampf gewonnen';
		}
		if ($eventType === 'dribble_completed') {
			return 'Dribbling';
		}
		if ($eventType === 'pass_intercepted') {
			return 'Ballgewinn';
		}
		if ($eventType === 'goalkeeper_sweep') {
			$outcome = (string) ($context['outcome'] ?? '');
			if ($outcome === 'punched') return 'Torwart faustet';
			if ($outcome === 'cleared') return 'Torwart klärt';
			return 'Torwart fängt ab';
		}
		if ($eventType === 'throw_in') {
			return 'Einwurf';
		}
		if ($eventType === 'offside') {
			return 'Abseits';
		}
		if ($eventType === 'foul') {
			return 'Foul';
		}
		if ($eventType === 'second_ball') {
			return 'Zweiter Ball';
		}
		if ($eventType === 'long_pass_completed') {
			return 'Langer Ball';
		}
		if ($eventType === 'pass_completed') {
			return (string) ($context['attack_type'] ?? '') === 'counter' ? 'Konter' : 'Angriff';
		}
		if ($eventType === 'corner') {
			$outcome = (string) ($context['outcome'] ?? '');
			if ($outcome === 'caught') return 'Ecke · Gefangen';
			if ($outcome === 'punched') return 'Ecke · Herausgefaustet';
			if ($outcome === 'cleared' || $outcome === 'intercepted') return 'Ecke · Geklärt';
			return 'Ecke';
		}
		if ($eventType === 'free_kick') {
			$outcome = (string) ($context['outcome'] ?? '');
			if ($outcome === 'goal') return 'Freistoßtor';
			if ($outcome === 'caught') return 'Freistoß · Gefangen';
			if ($outcome === 'punched') return 'Freistoß · Herausgefaustet';
			if ($outcome === 'cleared' || $outcome === 'intercepted') return 'Freistoß · Geklärt';
			return 'Freistoß';
		}
		if ($eventType === 'penalty') {
			return (string) ($context['outcome'] ?? '') === 'goal' ? 'Elfmetertor' : 'Elfmeter';
		}
		if ($eventType === 'yellow_card') {
			return 'Gelbe Karte';
		}
		if ($eventType === 'second_yellow_card') {
			return 'Gelb-Rote Karte';
		}
		if ($eventType === 'red_card') {
			return 'Rote Karte';
		}
		if ($eventType === 'injury') {
			return self::isTreatmentType($fallbackType) ? 'Behandlung' : 'Verletzung';
		}
		if ($eventType === 'tactical_change') {
			return 'Taktische Änderung';
		}
		return self::eventLabel($kind, $fallbackType);
	}

	private static function attachRunningScores(array &$messages) {
		$goalIndexes = array();
		$shootoutIndexes = array();
		foreach ($messages as $idx => $rm) {
			if ((string) ($rm['mc_kind'] ?? '') === 'goal') {
				$goalIndexes[] = $idx;
			}
			if ((string) ($rm['mc_kind'] ?? '') === 'shootout') {
				$shootoutIndexes[] = $idx;
			}
		}

		$sortChronologically = function ($a, $b) use ($messages) {
			$ma = (int) ($messages[$a]['minute'] ?? 0);
			$mb = (int) ($messages[$b]['minute'] ?? 0);
			if ($ma !== $mb) {
				return ($ma < $mb) ? -1 : 1;
			}
			$ra = (int) ($messages[$a]['report_id'] ?? 0);
			$rb = (int) ($messages[$b]['report_id'] ?? 0);
			if ($ra !== $rb) {
				return ($ra < $rb) ? -1 : 1;
			}
			return $a - $b;
		};
		usort($goalIndexes, $sortChronologically);
		usort($shootoutIndexes, $sortChronologically);

		$home = 0;
		$guest = 0;
		foreach ($goalIndexes as $idx) {
			if (!empty($messages[$idx]['active_home'])) {
				$home++;
			} else {
				$guest++;
			}
			$score = $home . ':' . $guest;
			$messages[$idx]['mc_score'] = $score;
			$messages[$idx]['goals'] = $score;
		}

		$penaltyHome = 0;
		$penaltyGuest = 0;
		foreach ($shootoutIndexes as $idx) {
			$shootContext=self::decodeEventContext($messages[$idx]);
			if ((string) ($messages[$idx]['type'] ?? '') === 'Elfmeterschiessen_Treffer'
				|| (!empty($shootContext['flags']['penalty_shootout']) && ($shootContext['outcome']??'')==='goal')) {
				if (!empty($messages[$idx]['active_home'])) {
					$penaltyHome++;
				} else {
					$penaltyGuest++;
				}
			}
			$score = $penaltyHome . ':' . $penaltyGuest;
			$messages[$idx]['mc_score'] = $score;
			$messages[$idx]['goals'] = $score;
		}
	}

	public static function classifyEventKind($type) {
		$type = (string) $type;
		if (class_exists('MatchTickerViewHelper')) {
			if (MatchTickerViewHelper::isPenaltyShootoutType($type)) {
				return 'shootout';
			}
			if (MatchTickerViewHelper::isGoalEventType($type)) {
				return 'goal';
			}
		}
		if (preg_match('/^Karte_gelb_rot|^Karte_rot/', $type)) {
			return 'card';
		}
		if (preg_match('/^Karte_gelb/', $type)) {
			return 'card';
		}
		if (strpos($type, 'Abseits') === 0) {
			return 'offside';
		}
		if ($type === 'Foul_ohne_Karte') {
			return 'foul';
		}
		if ($type === 'Auswechslung' || $type === 'ymreport_substitution') {
			return 'sub';
		}
		if (strpos($type, 'Auswechslung_Vorbereitung') === 0) {
			return 'sub_preparation';
		}
		$isVarDecision = class_exists('MatchTickerVariantService')
			? MatchTickerVariantService::isVideoAssistantReviewKey($type)
			: (bool) preg_match('/^(?:Tor(?:_mit_vorlage)?_VAR|Elfmeter_.*VAR|Karte_rot_VAR)/i', $type);
		if ($isVarDecision) {
			return 'var';
		}
		if ($type === 'Taktikaenderung' || self::isFormationChangeType($type)) {
			return 'tactic';
		}
		if (strpos($type, 'Nachspielzeit_') === 0) return 'phase';
		if (self::isFormationObservationType($type) || strpos($type, 'Taktik_') === 0) {
			return 'phase';
		}
		if (self::isMedicalTickerType($type)) {
			return 'injury';
		}
		if (strpos($type, 'Sprintduell') === 0) {
			return 'duel';
		}
		if (strpos($type, 'Spielphase_') === 0) {
			return 'phase';
		}
		if ($type === 'Wetter' || strpos($type, 'Wetter') === 0) {
			return 'weather';
		}
		if (strpos($type, 'Verletzung') === 0 || strpos($type, 'Behandlung_') === 0
				|| $type === 'Behandlungspause' || $type === 'ymreport_injury') {
			return 'injury';
		}
		if (strpos($type, 'Ecke') === 0) {
			return 'corner';
		}
		if (strpos($type, 'Flanke_') === 0) {
			return 'chance';
		}
		if (strpos($type, 'Einwurf_') === 0) {
			return 'throw_in';
		}
		if (strpos($type, 'Torwart_Auslaufen') === 0
				|| strpos($type, 'Torwart_Ball_abgelaufen') === 0
				|| strpos($type, 'Torwart_Klaerung') === 0) {
			return 'goalkeeper';
		}
		if (strpos($type, 'Elfmeter_') === 0) {
			return 'penalty';
		}
		if (strpos($type, 'Freistoss_') === 0 || strpos($type, 'Freisto') === 0) {
			return 'standard';
		}
		if (preg_match('/^Torschuss_auf_Tor/', $type)) {
			return 'chance';
		}
		if (preg_match('/^Torschuss_/', $type)) {
			return 'chance';
		}
		return 'default';
	}

	private static function primaryPlayerName(array $rm) {
		$type = (string) ($rm['type'] ?? '');
		if (strpos($type, 'Formation_') === 0 || strpos($type, 'Taktik_') === 0
				|| strpos($type, 'Nachspielzeit_') === 0) {
			return '';
		}
		$raw = (string) ($rm['playerNames'] ?? '');
		if ($raw === '') {
			return '';
		}
		if (class_exists('MatchTickerViewHelper')) {
			$scorer = MatchTickerViewHelper::extractScorerPlayerName($type, $raw, (string) ($rm['message'] ?? ''));
			if ($scorer !== '') {
				return $scorer;
			}
		}
		$parts = array_map('trim', explode(';', $raw));
		return isset($parts[0]) ? (string) $parts[0] : '';
	}

	private static function isFormationChangeType($type) {
		return in_array((string) $type, array(
			'Formation_Geaendert',
			'Formation_Position_Geaendert',
			'Formation_Mehrere_Positionen_Geaendert',
		), true);
	}

	private static function isFormationObservationType($type) {
		$type = (string) $type;
		return strpos($type, 'Formation_') === 0 && !self::isFormationChangeType($type);
	}

	private static function isTacticalObservationType($type) {
		return self::isFormationObservationType($type) || strpos((string) $type, 'Taktik_') === 0;
	}

	private static function primaryPlayer(array $rm, array $context, $eventType) {
		$roles = (array) ($context['roles'] ?? array());
		$preferred = array('actor', 'winner', 'shooter', 'passer');
		$outcome = (string) ($context['outcome'] ?? '');
		switch ((string) $eventType) {
			case 'yellow_card':
			case 'red_card':
			case 'second_yellow_card':
				$preferred=array('offender','actor');
				break;
			case 'injury':
			case 'treatment':
				$preferred=array('injured','actor','goalkeeper');
				break;
			case 'var_review':
				$preferred=array('offender','fouled','scorer','shooter','actor');
				break;
			case 'substitution':
				$preferred=array('sub_in','sub_out');
				break;
			case 'pass_intercepted':
				// Im Standard-Ticker ist dies ein Ballgewinn. Deshalb gehören
				// Überschrift, Bild, Vereinsfarbe und Logo zum Abfangenden und
				// nicht zum Spieler, dessen Pass misslungen ist.
				$preferred = array('interceptor', 'opponent', 'actor', 'passer');
				break;
			case 'goalkeeper_sweep':
				$preferred = array('goalkeeper', 'goalie', 'actor');
				break;
			case 'throw_in':
				$preferred = array('thrower', 'actor', 'receiver');
				break;
			case 'offside':
				$preferred = array('receiver', 'target', 'actor', 'passer');
				break;
			case 'foul':
				$preferred = array('actor', 'fouled', 'opponent');
				break;
			case 'duel_ball_won':
				$preferred = array('winner', 'actor', 'opponent');
				break;
			case 'goal':
			case 'shot':
				$preferred = array('scorer', 'shooter', 'actor');
				break;
			case 'free_kick':
			case 'corner':
				if ($outcome === 'goal') {
					$preferred = array('scorer', 'shooter', 'target', 'receiver', 'actor');
				} elseif (in_array($outcome, array('caught', 'punched'), true)) {
					$preferred = array('goalkeeper', 'goalie', 'defender', 'target', 'passer');
				} elseif (in_array($outcome, array('cleared', 'intercepted'), true)) {
					$preferred = array('defender', 'opponent', 'goalkeeper', 'target', 'passer');
				} else {
					$preferred = array('target', 'receiver', 'passer', 'actor');
				}
				break;
			case 'penalty':
				$preferred = array('shooter', 'scorer', 'actor', 'passer');
				break;
			case 'pass_completed':
			case 'long_pass_completed':
				$preferred = array('passer', 'actor', 'receiver');
				break;
		}
		foreach ($preferred as $role) {
			$player = (array) ($roles[$role] ?? array());
			if (!empty($player['name'])) {
				return $player;
			}
		}
		if(!empty($context['ticker_v2']))return array();
		return array(
			'name' => self::primaryPlayerName($rm),
			'team_id' => 0,
		);
	}

	private static function fallbackLabel($kind, $type = '') {
		switch ($kind) {
			case 'goal': return 'Tor';
			case 'shootout': return 'Elfmeterschießen';
			case 'card': return 'Karte';
			case 'sub': return 'Wechsel';
			case 'sub_preparation': return 'Wechselvorbereitung';
			case 'chance': return 'Abschluss';
			case 'var': return 'VAR';
			case 'tactic': return 'Taktische Änderung';
			case 'weather': return 'Wetter';
			case 'injury': return self::isTreatmentType($type) ? 'Behandlung' : 'Verletzung';
			case 'duel': return 'Duell';
			case 'corner': return 'Ecke';
			case 'penalty': return 'Elfmeter';
			case 'standard': return 'Freistoß';
			case 'cross': return 'Flanke';
			case 'goalkeeper': return 'Torwartaktion';
			case 'throw_in': return 'Einwurf';
			case 'offside': return 'Abseits';
			case 'foul': return 'Foul';
			case 'phase': return 'Spielphase';
			default: return '';
		}
	}

	private static function varDecisionLabel($type) {
		$type = (string) $type;
		if (preg_match('/^Karte_rot_VAR/', $type)) {
			return 'VAR · Rote Karte';
		}
		if (preg_match('/^Elfmeter_/', $type)) {
			if (strpos($type, 'erfolg_VAR') !== false) {
				return 'VAR · Elfmeter · Tor';
			}
			return 'VAR · Elfmeter · Kein Tor';
		}
		if (preg_match('/^Tor(_mit_vorlage)?_VAR|^Tor_VAR/', $type)) {
			return 'VAR · Tor bestätigt';
		}
		if (preg_match('/^Torschuss_auf_Tor_VAR_kein_Tor/', $type)) {
			return 'VAR · Kein gültiges Tor';
		}
		return 'VAR-Entscheidung';
	}

	private static function isMedicalTickerType($type) {
		$type = (string) $type;
		return strpos($type, 'Torwart_Verletzung') === 0
			|| strpos($type, 'Torwart_Zusammenprall_') === 0
			|| strpos($type, 'Torwart_Kollision_') === 0
			|| strpos($type, 'Torwart_ohne_Kontakt_') === 0
			|| in_array($type, array(
				'Sprintduell_Muskelproblem',
				'Sprintduell_Umgeknickt',
				'Sprintduell_nach_Kontakt',
				'Sprintduell_Sturz',
				'Sprintduell_Beschwerden_Entwarnung',
			), true);
	}

	private static function eventIcon($kind, $type) {
		$kind = (string) $kind;
		$type = (string) $type;
		if ($kind === 'goal') {
			return '⚽';
		}
		if ($kind === 'shootout') {
			return strpos($type, 'Treffer') !== false ? '⚽' : '🎯';
		}
		if ($kind === 'sub') {
			return '🔄';
		}
		if ($kind === 'sub_preparation') return '↥';
		if ($kind === 'card') {
			if ($type === 'second_yellow_card' || preg_match('/^Karte_gelb_rot/', $type)) {
				return '🟨🟥';
			}
			if ($type === 'red_card' || preg_match('/^Karte_rot/', $type)) {
				return '🟥';
			}
			return '🟨';
		}
		if ($kind === 'var') {
			return '📺';
		}
		if ($kind === 'tactic') {
			return '📋';
		}
		if ($kind === 'weather') {
			return '🌧';
		}
		if ($kind === 'injury') {
			return '⛑';
		}
		if ($kind === 'corner') {
			return '🚩';
		}
		if ($kind === 'penalty') {
			return '🎯';
		}
		if ($kind === 'standard') {
			return '🥅';
		}
		if ($kind === 'chance') {
			return '🎯';
		}
		if ($kind === 'attack') {
			return '↗';
		}
		if ($kind === 'duel') {
			return '⚔';
		}
		if ($kind === 'goalkeeper') {
			return '🧤';
		}
		if ($kind === 'throw_in') {
			return '↪';
		}
		if ($kind === 'offside') {
			return '⚑';
		}
		if ($kind === 'foul') {
			return '!';
		}
		if ($kind === 'phase') {
			return '…';
		}
		return '';
	}

	private static function eventLabel($kind, $type) {
		$kind = (string) $kind;
		$type = (string) $type;
		if ($kind === 'goal') {
			return 'Tor';
		}
		if ($kind === 'sub') {
			return 'Wechsel';
		}
		if ($kind === 'sub_preparation') return 'Wechselvorbereitung';
		if ($kind === 'card') {
			if (preg_match('/^Karte_gelb_rot/', $type)) {
				return 'Gelb-Rot';
			}
			if (preg_match('/^Karte_rot/', $type)) {
				return 'Rot';
			}
			return 'Gelb';
		}
		if ($kind === 'var') {
			return 'VAR';
		}
		if ($kind === 'tactic') {
			return 'Taktische Änderung';
		}
		if ($kind === 'weather') {
			return 'Wetter';
		}
		if ($kind === 'injury') {
			return self::isTreatmentType($type) ? 'Behandlung' : 'Verletzung';
		}
		if ($kind === 'corner') {
			return 'Ecke';
		}
		if ($kind === 'penalty') {
			return 'Elfmeter';
		}
		if ($kind === 'standard') {
			return 'Freistoß';
		}
		if ($kind === 'phase') {
			return 'Spielphase';
		}
		if ($kind === 'chance') {
			return 'Abschluss';
		}
		if ($kind === 'goalkeeper') {
			return 'Torwartaktion';
		}
		if ($kind === 'throw_in') {
			return 'Einwurf';
		}
		if ($kind === 'offside') {
			return 'Abseits';
		}
		if ($kind === 'foul') {
			return 'Foul';
		}
		return '';
	}

	private static function isTreatmentType($type) {
		$type = (string) $type;
		return $type === 'Behandlungspause'
			|| strpos($type, 'Behandlung_') === 0
			|| strpos($type, 'Torwart_Zusammenprall_') === 0
			|| strpos($type, 'Torwart_Kollision_') === 0
			|| strpos($type, 'Torwart_ohne_Kontakt_') === 0
			|| in_array($type, array(
				'Sprintduell_Muskelproblem',
				'Sprintduell_Umgeknickt',
				'Sprintduell_nach_Kontakt',
				'Sprintduell_Sturz',
				'Sprintduell_Beschwerden_Entwarnung',
			), true);
	}

	private static function resolvePlayerPicture(DbConnection $db, $teamId, $playerName, $playerId = 0) {
		if ((int) $playerId > 0) {
			$res = $db->querySelect('picture', 'spieler', 'id = %d', (int) $playerId, 1);
			$row = $res ? $res->fetch_array() : null;
			if ($res) $res->free();
			return (string) ($row['picture'] ?? '');
		}
		$playerName = trim((string) $playerName);
		$teamId = (int) $teamId;
		if ($playerName === '' || $teamId < 1) {
			return '';
		}
		$res = $db->querySelect(
			'picture',
			'spieler',
			'verein_id = %d AND status = \'1\' AND (kunstname = \'%s\' OR CONCAT(vorname,\' \',nachname) = \'%s\' OR nachname = \'%s\')',
			array($teamId, $playerName, $playerName, $playerName),
			1
		);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row && !empty($row['picture']) ? (string) $row['picture'] : '';
	}
}

