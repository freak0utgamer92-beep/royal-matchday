<?php

/**
 * Daten für modernisierte Match-Übersicht (Torjäger, Live-Spiele, Live-Tabelle).
 */
class MatchOverviewDataService {

	public static function build(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $match, array $goalEvents, array $liveMatches, array $liveTable, array $liveTableBaseline = array(), array $currentReportMessages = array()) {
		$ctx = self::competitionContext($websoccer, $db, $i18n, $match);
		$matchCards = self::buildLiveMatchCards($websoccer, $db, $i18n, $match, $liveMatches, $ctx);
		$options = array();
		foreach (array_merge(array($ctx), $matchCards) as $item) {
			$key = (string) ($item['competition_key'] ?? $item['key'] ?? 'all');
			$label = (string) ($item['competition_label'] ?? $item['label'] ?? '');
			if ($key !== '' && $label !== '' && !isset($options[$key])) {
				$options[$key] = array('key' => $key, 'label' => $label);
			}
		}
		$ctx['filter_options'] = array_values($options);
		$conference = self::buildConference($websoccer, $db, $i18n, $match, $matchCards, $currentReportMessages);
		foreach ($matchCards as &$matchCard) {
			unset($matchCard['details']);
		}
		unset($matchCard);
		return array(
			'competition' => $ctx,
			'goals' => self::buildGoalCards($db, $match, $goalEvents),
			'matches' => $matchCards,
			'table' => self::buildLiveTableRows($liveTable, $liveTableBaseline),
			'conference' => $conference,
		);
	}

	private static function competitionContext(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $match) {
		$type = (string) ($match['match_type'] ?? '');
		$label = '';
		$key = 'all';
		if ($type === 'league') {
			$leagueId = (int) ($match['match_league_id'] ?? 0);
			$label = self::fetchLeagueName($db, $leagueId);
			if ($label === '') {
				$label = $i18n->getMessage('matchtype_league');
			}
			$md = (int) ($match['match_matchday'] ?? 0);
			if ($md > 0) {
				$label .= ' · ' . $i18n->getMessage('match_details_matchday', $md);
			}
			$key = 'league_' . $leagueId;
		} elseif ($type === 'cup' || (string) ($match['match_spieltyp_raw'] ?? '') === 'Pokalspiel') {
			$label = trim((string) ($match['match_cup_name'] ?? ''));
			if ($label === '') {
				$label = $i18n->getMessage('matchtype_cup');
			}
			$round = trim((string) ($match['match_cup_round'] ?? ''));
			if ($round !== '') {
				$label .= ' · ' . $round;
			}
			$key = 'cup_' . md5($label);
		} else {
			$label = $i18n->getMessage('matchtype_' . $type);
			if ($label === 'matchtype_' . $type) {
				$label = (string) ($match['match_spieltyp_raw'] ?? $type);
			}
		}
		return array(
			'label' => $label,
			'key' => $key,
			'filter_options' => array(array('key' => $key, 'label' => $label)),
		);
	}

	private static function fetchLeagueName(DbConnection $db, $leagueId) {
		$leagueId = (int) $leagueId;
		if ($leagueId < 1) {
			return '';
		}
		$res = $db->querySelect('name', 'liga', 'id = %d', $leagueId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row && !empty($row['name']) ? (string) $row['name'] : '';
	}

	public static function buildGoalCards(DbConnection $db, array $match, array $goalEvents) {
		$homeId = (int) ($match['match_home_id'] ?? 0);
		$guestId = (int) ($match['match_guest_id'] ?? 0);
		$homeName = (string) ($match['match_home_name'] ?? '');
		$guestName = (string) ($match['match_guest_name'] ?? '');
		$homePic = (string) ($match['match_home_picture'] ?? '');
		$guestPic = (string) ($match['match_guest_picture'] ?? '');

		$cards = array();
		foreach ($goalEvents as $g) {
			$isHome = !empty($g['is_home']);
			$teamId = $isHome ? $homeId : $guestId;
			$clubName = $isHome ? $homeName : $guestName;
			$scorer = trim((string) ($g['scorer'] ?? ''));
			$picture = '';
			if ($scorer !== '' && $teamId > 0 && class_exists('MatchCenterDataService')) {
				$picture = self::resolvePlayerPicture($db, $teamId, $scorer);
			}
			$cards[] = array(
				'minute' => (int) ($g['minute'] ?? 0),
				'report_id' => (int) ($g['report_id'] ?? 0),
				'scorer' => $scorer,
				'assist' => trim((string) ($g['assist'] ?? '')),
				'score' => (string) ($g['score'] ?? ''),
				'is_home' => $isHome,
				'club_name' => $clubName,
				'player_picture' => $picture,
				'scorer_club_picture' => $isHome ? $homePic : $guestPic,
				'opponent_club_picture' => $isHome ? $guestPic : $homePic,
				'home_picture' => $homePic,
				'guest_picture' => $guestPic,
				'home_name' => $homeName,
				'guest_name' => $guestName,
			);
		}
		usort($cards, function ($a, $b) {
			$minuteDiff = (int) $b['minute'] - (int) $a['minute'];
			if ($minuteDiff !== 0) {
				return $minuteDiff;
			}
			return (int) ($b['report_id'] ?? 0) - (int) ($a['report_id'] ?? 0);
		});
		return $cards;
	}

	public static function buildLiveMatchCards(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $match, array $liveMatches, array $competition) {
		$currentId = (int) ($match['match_id'] ?? 0);
		$compKey = (string) ($competition['key'] ?? 'all');
		$userClubId = 0;
		try {
			$userClubId = (int) $websoccer->getUser()->getClubId($websoccer, $db);
		} catch (Throwable $e) {
			$userClubId = 0;
		}
		$out = array();
		$hasCurrent = false;
		foreach ($liveMatches as $m) {
			$matchId = (int) ($m['id'] ?? 0);
			$details = $matchId === $currentId ? $match : array();
			if ($matchId > 0 && $matchId !== $currentId) {
				$details = MatchesDataService::getMatchById($websoccer, $db, $matchId, true, true);
				if (class_exists('LiveMatchPresentationService')) {
					$details = LiveMatchPresentationService::applyToMatchRecord($db, $details);
				}
			}
			$cardCompetition = $matchId === $currentId
				? $competition
				: (count($details) ? self::competitionContext($websoccer, $db, $i18n, $details) : $competition);
			$minutes = (int) ($details['match_minutes'] ?? $m['minutes'] ?? 0);
			$minuteLabel = (string) ($details['match_minute_label'] ?? $minutes);
			$simulated = !empty($details['match_simulated']) || (!empty($m['simulated']) && (string) $m['simulated'] !== '0');
			$isLive = !$simulated && $minutes > 0;
			if ($matchId === $currentId) {
				$hasCurrent = true;
			}
			$homeId = (int) ($m['home_id'] ?? $details['match_home_id'] ?? 0);
			$guestId = (int) ($m['guest_id'] ?? $details['match_guest_id'] ?? 0);
			$out[] = array(
				'is_simulated' => $simulated,
				'id' => $matchId,
				'home_id' => $homeId,
				'guest_id' => $guestId,
				'home_team' => (string) ($m['home_team'] ?? ''),
				'guest_team' => (string) ($m['guest_team'] ?? ''),
				'home_goals' => (int) ($details['match_goals_home'] ?? $m['home_goals'] ?? 0),
				'guest_goals' => (int) ($details['match_goals_guest'] ?? $m['guest_goals'] ?? 0),
				'home_team_picture' => (string) ($m['home_team_picture'] ?? ''),
				'guest_team_picture' => (string) ($m['guest_team_picture'] ?? ''),
				'minutes' => $minutes,
				'minute_label' => $minuteLabel,
				'is_live' => $isLive,
				'is_current' => ($matchId === $currentId),
				'is_own' => $userClubId > 0 && ($homeId === $userClubId || $guestId === $userClubId),
				'competition_key' => (string) ($cardCompetition['key'] ?? $compKey),
				'competition_label' => (string) ($cardCompetition['label'] ?? $competition['label'] ?? ''),
				'details' => $details,
			);
		}
		if (!$hasCurrent && $currentId > 0) {
			$minutes = (int) ($match['match_minutes'] ?? 0);
			$simulated = !empty($match['match_simulated']);
			array_unshift($out, array(
				'is_simulated' => $simulated,
				'id' => $currentId,
				'home_id' => (int) ($match['match_home_id'] ?? 0),
				'guest_id' => (int) ($match['match_guest_id'] ?? 0),
				'home_team' => (string) ($match['match_home_name'] ?? ''),
				'guest_team' => (string) ($match['match_guest_name'] ?? ''),
				'home_goals' => (int) ($match['match_goals_home'] ?? 0),
				'guest_goals' => (int) ($match['match_goals_guest'] ?? 0),
				'home_team_picture' => (string) ($match['match_home_picture'] ?? ''),
				'guest_team_picture' => (string) ($match['match_guest_picture'] ?? ''),
				'minutes' => $minutes,
				'minute_label' => (string) ($match['match_minute_label'] ?? $minutes),
				'is_live' => !$simulated && $minutes > 0,
				'is_current' => true,
				'is_own' => $userClubId > 0 && ((int) ($match['match_home_id'] ?? 0) === $userClubId || (int) ($match['match_guest_id'] ?? 0) === $userClubId),
				'competition_key' => $compKey,
				'competition_label' => (string) ($competition['label'] ?? ''),
				'details' => $match,
			));
		}
		return $out;
	}

	private static function buildConference(WebSoccer $websoccer, DbConnection $db, I18n $i18n, array $currentMatch, array $matchCards, array $currentReportMessages) {
		$currentId = (int) ($currentMatch['match_id'] ?? 0);
		$events = array();
		$started = 0;
		$finished = 0;
		foreach ($matchCards as $card) {
			$matchId = (int) ($card['id'] ?? 0);
			if ($matchId < 1) {
				continue;
			}
			$details = isset($card['details']) && is_array($card['details']) ? $card['details'] : array();
			$messages = $matchId === $currentId
				? $currentReportMessages
				: MatchesDataService::getMatchReportMessages($websoccer, $db, $i18n, $matchId);
			$messages = self::hydrateConferenceScores($messages);
			if ((int) ($card['minutes'] ?? 0) > 0 || !empty($card['is_simulated'])) {
				$started++;
				$kickoff = self::systemConferenceEvent($card, 'kickoff', 'ANPFIFF', 'Das Spiel ist angepfiffen.', 0, '0', false);
				$kickoff['score'] = '0:0';
				$events[] = $kickoff;
			}

			foreach ($messages as $row) {
				$event = self::conferenceEventFromReport($row, $card, $details);
				if ($event !== null) {
					$events[] = $event;
				}
			}
			if (!empty($card['is_simulated'])) {
				$finished++;
				$hasFinalWhistle = false;
				foreach ($events as $event) {
					if ((int) ($event['match_id'] ?? 0) === $matchId && (string) ($event['system_type'] ?? '') === 'final') {
						$hasFinalWhistle = true;
						break;
					}
				}
				if (!$hasFinalWhistle) {
					$events[] = self::systemConferenceEvent(
						$card,
						'final',
						'ENDE',
						'Die Partie ist beendet.',
						(int) ($card['minutes'] ?? 90),
						(string) ($card['minute_label'] ?? $card['minutes'] ?? 90),
						true
					);
				}
			}
		}

		usort($events, function ($a, $b) {
			$at = (int) ($a['visible_at'] ?? 0);
			$bt = (int) ($b['visible_at'] ?? 0);
			if ($at > 0 && $bt > 0 && $at !== $bt) {
				return $bt <=> $at;
			}
			$am = (int) ($a['minute'] ?? 0);
			$bm = (int) ($b['minute'] ?? 0);
			if ($am !== $bm) {
				return $bm <=> $am;
			}
			return (int) ($b['report_id'] ?? 0) <=> (int) ($a['report_id'] ?? 0);
		});

		return array(
			'events' => $events,
			'match_count' => count($matchCards),
			'started_count' => $started,
			'finished_count' => $finished,
			'is_finished' => count($matchCards) > 0 && $finished === count($matchCards),
		);
	}

	private static function conferenceEventFromReport(array $row, array $card, array $matchDetails) {
		$type = trim((string) ($row['type'] ?? ''));
		if ($type === '') {
			return null;
		}
		$class = self::classifyConferenceEvent($row);
		$minute = (int) ($row['minute'] ?? 0);
		$minuteLabel = class_exists('LiveMatchPresentationService')
			? LiveMatchPresentationService::minuteLabel($minute, $matchDetails)
			: (string) $minute;
		$score = trim((string) ($row['_conference_score'] ?? $row['goals'] ?? ''));
		if (!preg_match('/^\d+\s*:\s*\d+$/', $score)) {
			$score = (int) ($card['home_goals'] ?? 0) . ':' . (int) ($card['guest_goals'] ?? 0);
		}
		$message = trim(strip_tags((string) ($row['message'] ?? '')));
		$activeHome = (string) ($row['active_home'] ?? '0') === '1';
		$systemType = '';
		$lower = strtolower($type);
		if (strpos($lower, 'schlusspfiff') !== false || strpos($lower, 'spielende') !== false) {
			$systemType = 'final';
		} elseif (strpos($lower, 'halbzeit') !== false) {
			$systemType = 'halftime';
		}
		return array(
			'match_id' => (int) ($card['id'] ?? 0),
			'report_id' => (int) ($row['report_id'] ?? 0),
			'minute' => $minute,
			'minute_label' => $minuteLabel,
			'visible_at' => (int) ($row['live_visible_at'] ?? 0),
			'kind' => $class['kind'],
			'label' => $class['label'],
			'icon' => $class['icon'],
			'priority' => $class['priority'],
			'is_important' => $class['important'],
			'system_type' => $systemType,
			'home_team' => (string) ($card['home_team'] ?? ''),
			'guest_team' => (string) ($card['guest_team'] ?? ''),
			'home_team_picture' => (string) ($card['home_team_picture'] ?? ''),
			'guest_team_picture' => (string) ($card['guest_team_picture'] ?? ''),
			'score' => $score,
			'message' => $message,
			'active_team' => $activeHome ? (string) ($card['home_team'] ?? '') : (string) ($card['guest_team'] ?? ''),
			'is_own' => !empty($card['is_own']),
			'is_current' => !empty($card['is_current']),
			'competition_key' => (string) ($card['competition_key'] ?? 'all'),
			'competition_label' => (string) ($card['competition_label'] ?? ''),
		);
	}

	private static function hydrateConferenceScores(array $messages) {
		$homeGoals = 0;
		$guestGoals = 0;
		$chronological = array_reverse($messages);

		foreach ($chronological as &$row) {
			$reportedScore = trim((string) ($row['goals'] ?? ''));
			if (preg_match('/^(\d+)\s*:\s*(\d+)$/', $reportedScore, $matches)) {
				$homeGoals = (int) $matches[1];
				$guestGoals = (int) $matches[2];
			}
			$row['_conference_score'] = $homeGoals . ':' . $guestGoals;
		}
		unset($row);

		return array_reverse($chronological);
	}

	private static function classifyConferenceEvent(array $row) {
		$type = strtolower(trim((string) ($row['type'] ?? '')));
		$eventType = strtolower(trim((string) ($row['event_type'] ?? '')));
		$message = strtolower(strip_tags((string) ($row['message'] ?? '')));
		$importance = (int) ($row['event_importance'] ?? 0);
		$chanceQuality = (float) ($row['chance_quality'] ?? 0);
		$eventContext = array();
		if (!empty($row['event_context'])) {
			$decodedContext = json_decode((string) $row['event_context'], true);
			if (is_array($decodedContext)) {
				$eventContext = $decodedContext;
			}
		}
		$outcome = strtolower(trim((string) ($eventContext['outcome'] ?? '')));
		$isGoal = $eventType === 'goal'
			|| (($eventType === 'free_kick' || $eventType === 'penalty') && $outcome === 'goal')
			|| (class_exists('MatchTickerViewHelper') && MatchTickerViewHelper::isGoalEventType($row['type'] ?? ''));
		$isNoGoal = strpos($type, 'kein_tor') !== false || strpos($type, 'aberkannt') !== false || strpos($type, 'verschossen') !== false;

		if (strpos($type, 'torlinientechnik') !== false || strpos($type, 'goal_line') !== false) {
			return self::conferenceClass('glt', 'TORLINIE', 'icon-screenshot', 'critical', true);
		}
		if (strpos($type, 'var') !== false) {
			return self::conferenceClass('var', strpos($type, 'entscheidung') !== false ? 'VAR-ENTSCHEIDUNG' : 'VAR', 'icon-eye-open', 'critical', true);
		}
		if ($isGoal && !$isNoGoal) {
			return self::conferenceClass('goal', 'TOR', 'icon-star', 'critical', true);
		}
		if (strpos($type, 'gelb_rot') !== false || strpos($type, 'gelbrot') !== false || strpos($type, 'rote_karte') !== false || strpos($type, 'karte_rot') !== false || strpos($message, 'rote karte') !== false) {
			return self::conferenceClass('red', 'PLATZVERWEIS', 'icon-warning-sign', 'critical', true);
		}
		if (strpos($type, 'elfmeter') !== false || $eventType === 'penalty') {
			return self::conferenceClass('penalty', 'ELFMETER', 'icon-bullseye', 'critical', true);
		}
		if (strpos($type, 'schlusspfiff') !== false || strpos($type, 'spielende') !== false || strpos($type, 'halbzeit') !== false || strpos($type, 'nachspielzeit') === 0 || strpos($type, 'verlaengerung') === 0) {
			$label = strpos($type, 'halbzeit') !== false ? 'HALBZEIT' : (strpos($type, 'schlusspfiff') !== false || strpos($type, 'spielende') !== false ? 'ENDE' : 'SPIELSTATUS');
			return self::conferenceClass('status', $label, 'icon-time', 'critical', true);
		}
		if (strpos($type, 'aluminium') !== false || strpos($message, 'pfosten') !== false || strpos($message, 'latte') !== false) {
			return self::conferenceClass('chance', 'ALUMINIUM', 'icon-bullseye', 'high', true);
		}
		if (strpos($type, 'grosschance') !== false || strpos($type, 'großchance') !== false || $chanceQuality >= 0.4 || $importance >= 7) {
			return self::conferenceClass('chance', 'GROSSCHANCE', 'icon-bullseye', 'high', true);
		}
		if (strpos($type, 'verletzung') !== false && (strpos($type, 'auswechslung') !== false || strpos($type, 'wechsel') !== false || strpos($type, 'schwer') !== false)) {
			return self::conferenceClass('medical', 'VERLETZUNG', 'icon-medkit', 'high', true);
		}
		if ($type === 'auswechslung' || strpos($type, 'doppelwechsel') !== false || strpos($type, 'dreifachwechsel') !== false) {
			return self::conferenceClass('sub', 'WECHSEL', 'icon-exchange', 'high', true);
		}
		if (strpos($type, 'formation_geaendert') === 0 || $type === 'taktikaenderung' || strpos($type, 'taktikaenderung_wirkung') === 0) {
			return self::conferenceClass('tactic', 'TAKTIK', 'icon-random', 'high', true);
		}
		if (strpos($type, 'gelb') !== false || strpos($type, 'karte_') === 0 || strpos($message, 'gelbe karte') !== false) {
			return self::conferenceClass('yellow', 'KARTE', 'icon-bookmark', 'medium', true);
		}
		if (strpos($type, 'spielphase_') === 0) {
			$interesting = preg_match('/(schlussdruck|wild|hektisch|druck|dominanz)/', $type) || $importance >= 6;
			return self::conferenceClass('phase', 'SPIELPHASE', 'icon-time', 'medium', (bool) $interesting);
		}
		if (strpos($type, 'behandlung') !== false || strpos($type, 'medizin') !== false || strpos($type, 'krampf') !== false) {
			return self::conferenceClass('medical', 'MEDIZIN', 'icon-medkit', 'medium', false);
		}
		if (strpos($type, 'taktik_') === 0 || strpos($type, 'formation_') === 0) {
			return self::conferenceClass('tactic', 'TAKTIK', 'icon-random', 'medium', false);
		}
		if (strpos($type, 'torschuss') !== false || strpos($type, 'abschluss') !== false || strpos($type, 'chance') !== false) {
			return self::conferenceClass('chance', 'CHANCE', 'icon-bullseye', 'medium', $importance >= 6 || $chanceQuality >= 0.3);
		}
		if (strpos($type, 'abseits') === 0) {
			return self::conferenceClass('offside', 'ABSEITS', 'icon-flag', 'low', false);
		}
		return self::conferenceClass('routine', 'AKTION', 'icon-info-sign', 'low', false);
	}

	private static function conferenceClass($kind, $label, $icon, $priority, $important) {
		return array('kind' => $kind, 'label' => $label, 'icon' => $icon, 'priority' => $priority, 'important' => (bool) $important);
	}

	private static function systemConferenceEvent(array $card, $systemType, $label, $message, $minute, $minuteLabel, $important) {
		return array(
			'match_id' => (int) ($card['id'] ?? 0), 'report_id' => 0, 'minute' => (int) $minute,
			'minute_label' => (string) $minuteLabel, 'visible_at' => 0, 'kind' => 'status',
			'label' => $label, 'icon' => 'icon-time', 'priority' => $important ? 'critical' : 'low',
			'is_important' => (bool) $important, 'system_type' => (string) $systemType,
			'home_team' => (string) ($card['home_team'] ?? ''), 'guest_team' => (string) ($card['guest_team'] ?? ''),
			'home_team_picture' => (string) ($card['home_team_picture'] ?? ''), 'guest_team_picture' => (string) ($card['guest_team_picture'] ?? ''),
			'score' => (int) ($card['home_goals'] ?? 0) . ':' . (int) ($card['guest_goals'] ?? 0), 'message' => $message,
			'active_team' => '', 'is_own' => !empty($card['is_own']), 'is_current' => !empty($card['is_current']),
			'competition_key' => (string) ($card['competition_key'] ?? 'all'),
			'competition_label' => (string) ($card['competition_label'] ?? ''),
		);
	}

	private static function clubShortCode($name) {
		$name = trim((string) $name);
		if ($name === '') {
			return '';
		}
		$skip = array('fc', 'sc', 'sv', 'vfl', 'vfb', 'tsv', 'fk', 'ac', 'as', 'rc', 'cf', 'cd', 'ud', 'real', 'borussia');
		$sig = array();
		foreach (preg_split('/\s+/', $name) as $part) {
			$low = strtolower($part);
			if (in_array($low, $skip, true)) {
				continue;
			}
			$sig[] = $part;
		}
		if (count($sig) >= 2) {
			return strtoupper(substr($sig[0], 0, 1) . substr($sig[1], 0, 2));
		}
		if (count($sig) === 1) {
			return strtoupper(substr($sig[0], 0, 3));
		}
		return strtoupper(substr($name, 0, 3));
	}

	public static function buildLiveTableRows(array $liveTable, array $liveTableBaseline = array()) {
		$prevRanks = array();
		$baselineRank = 0;
		foreach ($liveTableBaseline as $bt) {
			$baselineRank++;
			$tid = (int) ($bt['id'] ?? 0);
			if ($tid > 0) {
				$prevRanks[$tid] = $baselineRank;
			}
		}

		$total = count($liveTable);
		$rows = array();
		$rank = 0;
		foreach ($liveTable as $t) {
			$rank++;
			$tid = (int) ($t['id'] ?? 0);
			$movement = 'same';
			if ($tid > 0 && isset($prevRanks[$tid])) {
				$delta = (int) $prevRanks[$tid] - $rank;
				if ($delta > 0) {
					$movement = 'up';
				} elseif ($delta < 0) {
					$movement = 'down';
				}
			}
			$rows[] = array(
				'rank' => $rank,
				'id' => $tid,
				'name' => (string) ($t['name'] ?? ''),
				'picture' => (string) ($t['picture'] ?? ''),
				'played' => (int) ($t['played'] ?? 0),
				'goals' => (int) ($t['goals'] ?? 0),
				'goals_received' => (int) ($t['goals_received'] ?? 0),
				'goals_diff' => (int) ($t['goals_diff'] ?? 0),
				'score' => (int) ($t['score'] ?? 0),
				'is_match_home' => !empty($t['is_match_home']),
				'is_match_guest' => !empty($t['is_match_guest']),
				'zone' => self::tableZoneClass($rank, $total),
				'movement' => $movement,
			);
		}
		return $rows;
	}

	private static function tableZoneClass($rank, $totalTeams) {
		$rank = (int) $rank;
		$totalTeams = (int) $totalTeams;
		if ($rank < 1) {
			return '';
		}
		if ($rank === 1) {
			return 'promo';
		}
		if ($rank === 2) {
			return 'europa';
		}
		if ($rank <= 5) {
			return 'quali';
		}
		if ($totalTeams > 2 && $rank >= $totalTeams - 1) {
			return 'releg';
		}
		return '';
	}

	private static function resolvePlayerPicture(DbConnection $db, $teamId, $playerName) {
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
