<?php
require_once __DIR__.'/MatchEventMetrics.class.php';

/**
 * Turns persisted match events into explainable tactical feedback. The service
 * only uses measured actions and stored match plans; it never re-simulates.
 */
class MatchTacticalExplanationService {

	public static function build(array $match, array $teams, array $initialPlans, array $finalPlans, array $events, array $reportInterventions, $isFinished) {
		$homeId = (int) ($match['match_home_id'] ?? 0);
		$guestId = (int) ($match['match_guest_id'] ?? 0);
		$names = array('home' => (string) $teams['home']['name'], 'guest' => (string) $teams['guest']['name']);
		$metrics = array(
			'home' => self::metrics($events, $homeId),
			'guest' => self::metrics($events, $guestId),
		);
		$plans = array(
			'home' => self::plan($initialPlans['home'] ?? $finalPlans['home'] ?? array()),
			'guest' => self::plan($initialPlans['guest'] ?? $finalPlans['guest'] ?? array()),
		);
		$implementation = array(
			'home' => self::evaluateSide('home', $names, $plans, $metrics, $teams),
			'guest' => self::evaluateSide('guest', $names, $plans, $metrics, $teams),
		);
		$performance = self::performance($metrics, $implementation, $names);

		return array(
			'mode' => $isFinished ? 'post' : 'live',
			'eyebrow' => $isFinished ? 'Taktische Nachbetrachtung' : 'Live-Beobachtung',
			'title' => $isFinished ? 'Warum ist das Spiel so verlaufen?' : 'Was prägt das Spiel gerade?',
			'intro' => $isFinished
				? 'Matchplan, tatsächliche Umsetzung und gegnerische Reaktion werden getrennt bewertet.'
				: 'Die Hinweise beruhen ausschließlich auf den bis jetzt gespielten Szenen.',
			'plans' => $plans,
			'implementation' => $implementation,
			'decisive_factors' => self::decisiveFactors($implementation, $metrics, $performance, $names),
			'cause_chains' => self::causeChains($metrics, $plans, $names),
			'opponent_responses' => array(
				'home' => self::opponentResponse('home', $implementation, $names),
				'guest' => self::opponentResponse('guest', $implementation, $names),
			),
			'live_guidance' => $isFinished ? array() : self::liveGuidance($implementation, $names),
			'formation_duel' => self::formationDuel($plans, $metrics, $names),
			'tactical_field' => self::tacticalField($metrics, $names),
			'performance' => $performance,
			'key_matchups' => self::keyMatchups($performance, $metrics, $names),
			'timeline' => self::timeline($events, $homeId, $guestId, $names, $isFinished),
			'interventions' => self::interventions($events, $reportInterventions, $homeId, $guestId, $names),
			'result_assessment' => self::resultAssessment($match, $teams, $implementation, $metrics, $performance, $names, $isFinished),
		);
	}

	private static function metrics(array $events, $teamId, $from = 0, $to = 999) {
		$m = array(
			'events' => 0, 'passes' => 0, 'failed_passes' => 0, 'shots' => 0, 'goals' => 0,
			'quality' => 0, 'big_chances' => 0, 'high_regains' => 0, 'forced_backpasses' => 0,
			'forced_long_balls' => 0, 'pressing_beaten' => 0, 'turnovers' => 0, 'offsides' => 0,
			'crosses' => 0, 'central' => 0, 'wide' => 0, 'depth_actions' => 0,
			'counter_shots' => 0, 'counter_goals' => 0, 'counter_big_chances' => 0,
			'progressions' => 0, 'defensive_actions' => 0, 'duels' => 0, 'on_target' => 0,
			'attacks' => array(), 'counter_attacks' => array(), 'attack_routes' => array(),
			'final_third_attacks' => array(), 'observations' => array(),
			'zone_scores' => array('DL'=>0.0,'DM'=>0.0,'DR'=>0.0,'ML'=>0.0,'MM'=>0.0,'MR'=>0.0,'AL'=>0.0,'AM'=>0.0,'AR'=>0.0),
			'zone_events' => array('DL'=>0,'DM'=>0,'DR'=>0,'ML'=>0,'MM'=>0,'MR'=>0,'AL'=>0,'AM'=>0,'AR'=>0),
			'regains_by_third' => array('defensive'=>0,'middle'=>0,'high'=>0),
		);
		foreach ($events as $event) {
			$minute = (int) ($event['minute'] ?? 0);
			if ($minute < $from || $minute > $to || (int) ($event['team_id'] ?? 0) !== (int) $teamId) {
				continue;
			}
			$type = (string) ($event['event_type'] ?? '');
			$zone = strtoupper((string) ($event['zone'] ?? 'MM'));
			if (!preg_match('/^[DMA][LMR]$/', $zone)) $zone = 'MM';
			$attackId = (int) ($event['attack_id'] ?? 0);
			$flags = isset($event['flags']) && is_array($event['flags']) ? $event['flags'] : array();
			if (!empty($flags['penalty_shootout']) || in_array($flags['clock']['period'] ?? '', array('shootout','penalties','penalty_shootout'), true)
				|| in_array($type, array('match_boundary','weather','commentary','substitution_preparation'), true) || !empty($flags['ticker_v2_observation'])) continue;
			$m['events']++;
			$m['zone_events'][$zone]++;
			if ($attackId > 0) {
				$m['attacks'][$attackId] = true;
				if (!isset($m['attack_routes'][$attackId])) {
					$m['attack_routes'][$attackId] = array('lanes'=>array('left'=>0,'centre'=>0,'right'=>0),'shot'=>0,'goal'=>0,'big'=>0);
				}
				$lane = substr($zone, 1, 1) === 'L' ? 'left' : (substr($zone, 1, 1) === 'R' ? 'right' : 'centre');
				$m['attack_routes'][$attackId]['lanes'][$lane]++;
				if (substr($zone, 0, 1) === 'A') {
					$m['final_third_attacks'][$attackId] = true;
				}
				if ((string) ($event['attack_type'] ?? '') === 'counter') {
					$m['counter_attacks'][$attackId] = true;
				}
			}
			if (in_array($type, array('pass_completed', 'long_pass_completed'), true)) {
				$m['passes']++;
				$m['zone_scores'][$zone] += $type === 'long_pass_completed' ? 1.3 : 1.0;
				if (substr($zone, 0, 1) === 'A') $m['progressions']++;
			} elseif ($type === 'pass_intercepted') {
				$m['failed_passes']++;
				$m['turnovers']++;
				$m['zone_scores'][$zone] -= 1.4;
			}
			if ($type === 'dribble_completed') {
				$m['zone_scores'][$zone] += 1.7;
				if (substr($zone, 0, 1) === 'A') $m['progressions']++;
			}
			if (MatchEventMetrics::isAttempt($event)) {
				$m['shots']++;
				$q = (int) ($event['chance_quality'] ?? $flags['chance_quality'] ?? 0);
				$m['quality'] += $q;
				if ($q >= 61 || !empty($flags['big_chance'])) {
					$m['big_chances']++;
					if ($attackId > 0) $m['attack_routes'][$attackId]['big'] = 1;
				}
				$m['zone_scores'][$zone] += 2.5 + min(2.5, $q / 35);
				if (MatchEventMetrics::isOnTarget($event)) $m['on_target']++;
				if ($attackId > 0) $m['attack_routes'][$attackId]['shot'] = 1;
				if ((string) ($event['attack_type'] ?? '') === 'counter') {
					$m['counter_shots']++;
					if ($q >= 61 || !empty($flags['big_chance'])) $m['counter_big_chances']++;
				}
			}
			if ($type === 'goal' || (in_array($type, array('free_kick', 'penalty'), true) && (string) ($event['outcome'] ?? '') === 'goal')) {
				$m['goals']++;
				$m['zone_scores'][$zone] += 5.0;
				if ($attackId > 0) $m['attack_routes'][$attackId]['goal'] = 1;
				if ((string) ($event['attack_type'] ?? '') === 'counter') {
					$m['counter_goals']++;
				}
			}
			if ($type === 'duel_ball_won' && substr($zone, 0, 1) === 'A') {
				$m['high_regains']++;
			}
			if ($type === 'duel_ball_won') {
				$m['duels']++;
				$m['zone_scores'][$zone] += 1.5;
				$third = substr($zone, 0, 1) === 'A' ? 'high' : (substr($zone, 0, 1) === 'D' ? 'defensive' : 'middle');
				$m['regains_by_third'][$third]++;
				if ($third === 'defensive') $m['defensive_actions']++;
			}
			if ($type === 'cross') {
				$m['crosses']++;
			}
			if ($type === 'offside') {
				$m['offsides']++;
			}
			if (substr($zone, 1, 1) === 'M') {
				$m['central']++;
			} else {
				$m['wide']++;
			}
			if (!empty($flags['one_vs_one']) || in_array((string) ($flags['scene_category'] ?? ''), array('Taktik_HoheLinie_ausgespielt', 'Formation_Tiefenlauf_erfolgreich'), true)) {
				$m['depth_actions']++;
			}
			$scene = (string) ($flags['scene_category'] ?? '');
			if ($scene !== '') {
				$m['observations'][] = array('category' => $scene, 'minute' => $minute, 'evidence' => (array) ($flags['evidence'] ?? array()));
			}
			if (in_array($scene, array('Pressing_Rueckpass_erzwungen', 'Taktik_Pressing_Rueckpass_erzwungen'), true)) $m['forced_backpasses']++;
			if (in_array($scene, array('Pressing_Langball_erzwungen', 'Taktik_Pressing_Langball_erzwungen'), true)) $m['forced_long_balls']++;
			if (in_array($scene, array('Pressing_ueberspielt', 'Taktik_Pressing_ueberspielt'), true)) $m['pressing_beaten']++;
		}
		$m['attack_count'] = count($m['attacks']);
		$m['counter_count'] = count($m['counter_attacks']);
		$m['final_third_count'] = count($m['final_third_attacks']);
		$m['pass_accuracy'] = ($m['passes'] + $m['failed_passes']) > 0
			? (int) round(100 * $m['passes'] / ($m['passes'] + $m['failed_passes'])) : 0;
		$m['average_quality'] = $m['shots'] > 0 ? (int) round($m['quality'] / $m['shots']) : 0;
		$m['conversion'] = $m['shots'] > 0 ? (int) round(100 * $m['goals'] / $m['shots']) : 0;
		$m['routes'] = array('left'=>array('attacks'=>0,'shots'=>0,'big'=>0,'goals'=>0),'centre'=>array('attacks'=>0,'shots'=>0,'big'=>0,'goals'=>0),'right'=>array('attacks'=>0,'shots'=>0,'big'=>0,'goals'=>0));
		foreach ($m['attack_routes'] as $route) {
			$lane = 'centre'; $maxLane = -1;
			foreach ($route['lanes'] as $candidate => $count) if ($count > $maxLane) { $lane = $candidate; $maxLane = $count; }
			$m['routes'][$lane]['attacks']++;
			$m['routes'][$lane]['shots'] += (int) $route['shot'];
			$m['routes'][$lane]['big'] += (int) $route['big'];
			$m['routes'][$lane]['goals'] += (int) $route['goal'];
		}
		return $m;
	}

	private static function plan(array $plan) {
		$formation = (string) ($plan['formation'] ?? '4-4-2');
		$style = self::styleLabel($plan);
		$press = (int) ($plan['pressing_intensity'] ?? 50);
		$risk = (int) ($plan['risk_level'] ?? $plan['offensive'] ?? 50);
		$focus = (string) ($plan['focus_side'] ?? 'centre');
		$summary = self::planSummary($style, $focus, $press, (string) ($plan['defensive_line'] ?? 'medium'));
		return array(
			'formation' => $formation !== '' ? $formation : '4-4-2',
			'style' => $style,
			'summary' => $summary,
			'rows' => array(
				array('label' => 'Formation', 'value' => $formation),
				array('label' => 'Spielweise', 'value' => $style),
				array('label' => 'Defensive Linie', 'value' => self::label((string) ($plan['defensive_line'] ?? 'medium'))),
				array('label' => 'Pressing', 'value' => self::level($press)),
				array('label' => 'Aufbau', 'value' => self::label((string) ($plan['build_up_style'] ?? 'balanced'))),
				array('label' => 'Angriffsfokus', 'value' => self::label($focus)),
				array('label' => 'Risiko', 'value' => self::level($risk)),
			),
			'pressing' => $press, 'risk' => $risk, 'focus' => $focus,
			'defensive_line' => (string) ($plan['defensive_line'] ?? 'medium'),
			'build_up' => (string) ($plan['build_up_style'] ?? 'balanced'),
			'transition' => (string) ($plan['transition_attack'] ?? 'controlled'),
		);
	}

	private static function evaluateSide($side, array $names, array $plans, array $metrics, array $teams) {
		$other = $side === 'home' ? 'guest' : 'home';
		$m = $metrics[$side];
		$o = $metrics[$other];
		$p = $plans[$side];
		$rows = array();

		$pressScore = $m['high_regains'] + $m['forced_backpasses'] + $m['forced_long_balls'] - $m['pressing_beaten'] * 2;
		$pressState = $pressScore >= 5 ? 'success' : ($pressScore >= 1 ? 'balanced' : ($p['pressing'] >= 60 ? 'problem' : 'balanced'));
		$pressText = $p['pressing'] >= 66
			? $names[$side] . ' wollte den gegnerischen Aufbau früh stören. '
			: $names[$side] . ' presste aus einer kontrollierteren Grundordnung. ';
		$pressText .= 'Das führte zu ' . $m['high_regains'] . ' hohen Ballgewinnen und ' . ($m['forced_backpasses'] + $m['forced_long_balls'])
			. ' erzwungenen Ausweichaktionen; ' . $m['pressing_beaten'] . '-mal löste ' . $names[$other] . ' den Druck sauber.';
		$rows[] = self::evaluation('pressing', 'Pressingwirkung', $pressState, $pressText,
			array($m['high_regains'] . ' hohe Ballgewinne', $m['forced_backpasses'] . ' erzwungene Rückpässe', $m['forced_long_balls'] . ' erzwungene lange Bälle'));

		$buildState = $m['pass_accuracy'] >= 67 && $m['turnovers'] <= max(3, $o['turnovers']) ? 'success' : ($m['pass_accuracy'] >= 52 ? 'balanced' : 'problem');
		$rows[] = self::evaluation('build_up', 'Spielaufbau', $buildState,
			'Der gewählte Aufbau über ' . self::label($p['build_up']) . ' sollte kontrolliert Raum gewinnen. Mit ' . $m['pass_accuracy']
			. ' % erfolgreichen erfassten Pässen, ' . $m['turnovers'] . ' frühen Ballverlusten und ' . $m['final_third_count']
			. ' Vorstößen bis ins letzte Drittel ' . ($buildState === 'success' ? 'funktionierte diese Idee überwiegend.' : ($buildState === 'problem' ? 'kam diese Idee unter Gegnerdruck nicht wie geplant zur Geltung.' : 'blieb die Wirkung wechselhaft.')),
			array($m['pass_accuracy'] . ' % Passquote', $m['turnovers'] . ' frühe Ballverluste', $m['final_third_count'] . ' Vorstöße ins letzte Drittel'));

		$chanceState = ($m['big_chances'] > $o['big_chances'] || $m['average_quality'] >= $o['average_quality'] + 5) ? 'success'
			: (($m['shots'] + 2 < $o['shots']) ? 'problem' : 'balanced');
		$rows[] = self::evaluation('chances', 'Chancenkreation', $chanceState,
			'Aus ' . $m['attack_count'] . ' Angriffssequenzen entstanden ' . $m['shots'] . ' Abschlüsse und ' . $m['big_chances']
			. ' Großchancen. Die mittlere Chancenqualität von ' . $m['average_quality'] . ' zeigt, '
			. ($chanceState === 'success' ? 'dass die Angriffe häufiger in klaren Abschlussräumen endeten.' : ($chanceState === 'problem' ? 'dass der Ballbesitz zu selten in klare Abschlusspositionen übersetzt wurde.' : 'dass Kontrolle und Gefahr nur teilweise zusammenfanden.')),
			array($m['shots'] . ' Abschlüsse', $m['big_chances'] . ' Großchancen', $m['average_quality'] . ' mittlere Chancenqualität'));

		$centreShare = ($m['central'] + $m['wide']) > 0 ? (int) round(100 * $m['central'] / ($m['central'] + $m['wide'])) : 50;
		$otherCentre = ($o['central'] + $o['wide']) > 0 ? (int) round(100 * $o['central'] / ($o['central'] + $o['wide'])) : 50;
		$centreState = $centreShare >= $otherCentre + 8 ? 'success' : ($centreShare + 8 < $otherCentre ? 'problem' : 'balanced');
		$centreIntent = $p['focus'] === 'centre' || $p['focus'] === 'center';
		$rows[] = self::evaluation('centre', 'Zentrumskontrolle', $centreState,
			($centreIntent ? $names[$side] . ' wollte das Zentrum als Hauptweg nutzen. ' : 'Die Formation sollte im Zentrum stabile Anschlussoptionen schaffen. ')
			. $centreShare . ' % der eigenen Aktionen liefen dort, bei ' . $names[$other] . ' waren es ' . $otherCentre . ' %. '
			. ($centreState === 'success' ? 'Der geplante zentrale Zugriff entstand damit sichtbar.' : ($centreState === 'problem' ? 'Der erwartete strukturelle Vorteil entstand nicht; der Gegner fand zentral häufiger Lösungen.' : 'Keines der Teams konnte dort dauerhaft Kontrolle herstellen.')),
			array($centreShare . ' % zentrale Aktionen', $m['final_third_count'] . ' Angriffe im letzten Drittel'));

		$wideShare = 100 - $centreShare;
		$wingState = ($p['focus'] === 'wings' && $m['crosses'] < 2) ? 'problem' : ($m['crosses'] >= 4 && $m['routes']['left']['shots'] + $m['routes']['right']['shots'] >= 2 ? 'success' : 'balanced');
		$rows[] = self::evaluation('wings', 'Flügelwirkung', $wingState,
			($p['focus'] === 'wings' ? 'Der Matchplan suchte bewusst Breite und Durchbrüche über außen. ' : 'Die äußeren Zonen waren eine ergänzende Angriffsroute. ')
			. $wideShare . ' % der Aktionen lagen dort; daraus entstanden ' . $m['crosses'] . ' Hereingaben und '
			. ($m['routes']['left']['shots'] + $m['routes']['right']['shots']) . ' Abschlüsse. '
			. ($wingState === 'problem' ? 'Die Flügelorientierung erzeugte damit zu wenig konkrete Gefahr.' : ($wingState === 'success' ? 'Breite wurde erfolgreich in Abschlussgefahr übersetzt.' : 'Raumgewinn und tatsächliche Gefahr hielten sich die Waage.')),
			array($wideShare . ' % Außenanteil', $m['crosses'] . ' Hereingaben'));

		$lineState = ($p['defensive_line'] === 'high' && ($o['depth_actions'] >= 3 || $o['shots'] >= $m['shots'] + 4)) ? 'problem'
			: (($p['defensive_line'] === 'high' && $o['offsides'] >= 3) ? 'success' : 'balanced');
		$rows[] = self::evaluation('line', 'Defensive Linie', $lineState,
			'Die ' . self::label($p['defensive_line']) . 'e Linie sollte den Raum zwischen den Mannschaftsteilen kontrollieren. '
			. 'Sie stellte ' . $names[$other] . ' ' . $o['offsides'] . '-mal ins Abseits, ließ aber ' . $o['depth_actions'] . ' klare Tiefensituationen zu. '
			. ($lineState === 'success' ? 'Höhe und Druck auf den Ball waren damit gut abgestimmt.' : ($lineState === 'problem' ? 'Der Gegner konnte den Raum hinter der Abwehr zu häufig erreichen.' : 'Nutzen und Risiko der Linie blieben ausgeglichen.')),
			array($o['offsides'] . ' gegnerische Abseitsstellungen', $o['depth_actions'] . ' gegnerische Tiefensituationen'));

		$transitionState = ($o['counter_shots'] >= 4 || $o['counter_goals'] >= 2) ? 'problem' : (($o['counter_count'] <= 2) ? 'success' : 'balanced');
		$rows[] = self::evaluation('transition', 'Konterabsicherung', $transitionState,
			'Nach eigenen Ballverlusten sollte die Restverteidigung sofort Zugriff herstellen. ' . $names[$other] . ' leitete '
			. $o['counter_count'] . ' eigenständige Konter ein; ' . $o['counter_shots'] . ' führten zu einem Abschluss, '
			. $o['counter_big_chances'] . ' zu einer Großchance und ' . $o['counter_goals'] . ' zu einem Tor. '
			. ($transitionState === 'problem' ? 'Die Absicherung hinter dem Ball war damit eine klare Problemstelle.' : ($transitionState === 'success' ? 'Die meisten Umschaltversuche wurden rechtzeitig entschärft.' : 'Konterräume waren vorhanden, wurden aber nicht konstant gefährlich.')),
			array($o['counter_count'] . ' gegnerische Konter', $o['counter_shots'] . ' Konterabschlüsse', $o['counter_goals'] . ' Gegentore nach Kontern'));

		return array('team' => $names[$side], 'side' => $side, 'rows' => $rows, 'overall' => self::overall($rows));
	}

	private static function evaluation($key, $title, $state, $explanation, array $evidence) {
		$labels = array('success' => 'Funktioniert', 'balanced' => 'Ausgeglichen', 'problem' => 'Problematisch', 'critical' => 'Klar ausgehebelt');
		return array('key' => $key, 'title' => $title, 'state' => $state, 'status' => $labels[$state] ?? 'Ausgeglichen', 'explanation' => $explanation, 'evidence' => $evidence);
	}

	private static function overall(array $rows) {
		$score = 0;
		foreach ($rows as $row) $score += array('success' => 2, 'balanced' => 1, 'problem' => -1, 'critical' => -2)[$row['state']] ?? 0;
		if ($score >= 7) return array('state' => 'success', 'label' => 'Gut umgesetzt');
		if ($score <= 0) return array('state' => 'problem', 'label' => 'Nur teilweise umgesetzt');
		return array('state' => 'balanced', 'label' => 'Mit Licht und Schatten');
	}

	private static function performance(array $metrics, array $implementation, array $names) {
		$rows = array();
		foreach (array('home', 'guest') as $side) {
			$other = $side === 'home' ? 'guest' : 'home';
			$m = $metrics[$side];
			$o = $metrics[$other];
			$centreShare = ($m['central'] + $m['wide']) > 0 ? 100 * $m['central'] / ($m['central'] + $m['wide']) : 50;
			$wideShots = $m['routes']['left']['shots'] + $m['routes']['right']['shots'];
			$scores[$side] = array(
				'build_up' => self::clampScore(24 + $m['pass_accuracy'] * .58 + $m['final_third_count'] * .9 - $m['turnovers'] * 1.45),
				'pressing' => self::clampScore(30 + $m['high_regains'] * 4 + $m['forced_backpasses'] * 2.5 + $m['forced_long_balls'] * 2 - $m['pressing_beaten'] * 6),
				'centre' => self::clampScore(20 + $centreShare * .65 + $m['routes']['centre']['shots'] * 3 + $m['routes']['centre']['big'] * 4),
				'wings' => self::clampScore(26 + $m['crosses'] * 2.4 + $wideShots * 4 + ($m['routes']['left']['goals'] + $m['routes']['right']['goals']) * 6),
				'transition' => self::clampScore(25 + min(14, $m['counter_count']) * .8 + $m['counter_shots'] * 6 + $m['counter_big_chances'] * 7 + $m['counter_goals'] * 9),
				'rest_defence' => self::clampScore(82 - $o['counter_shots'] * 7 - $o['counter_big_chances'] * 8 - $o['counter_goals'] * 10 + $m['defensive_actions'] * 1.5),
				'defence' => self::clampScore(82 - $o['shots'] * 2.4 - $o['big_chances'] * 5 - $o['average_quality'] * .2 + $m['defensive_actions'] * 2),
				'compactness' => self::clampScore(62 + $o['offsides'] * 3 - $o['depth_actions'] * 7 - $o['final_third_count'] * .75 + $m['duels'] * .5),
			);
		}
		$labels = array(
			'build_up' => 'Aufbauspiel', 'pressing' => 'Pressingwirkung', 'centre' => 'Zentrumskontrolle',
			'wings' => 'Flügelwirkung', 'transition' => 'Umschaltspiel', 'rest_defence' => 'Restverteidigung',
			'defence' => 'Defensivstabilität', 'compactness' => 'Kompaktheit',
		);
		foreach ($labels as $key => $label) {
			$rows[] = array('key' => $key, 'label' => $label, 'home' => $scores['home'][$key], 'guest' => $scores['guest'][$key]);
		}
		$homeAverage = array_sum($scores['home']) / max(1, count($scores['home']));
		$guestAverage = array_sum($scores['guest']) / max(1, count($scores['guest']));
		return array(
			'rows' => $rows,
			'home_score' => (int) round($homeAverage),
			'guest_score' => (int) round($guestAverage),
			'home_grade' => number_format(1 + $homeAverage * .09, 1, ',', ''),
			'guest_grade' => number_format(1 + $guestAverage * .09, 1, ',', ''),
			'home_polygon' => self::radarPolygon($rows, 'home'),
			'guest_polygon' => self::radarPolygon($rows, 'guest'),
			'names' => $names,
		);
	}

	private static function tacticalField(array $metrics, array $names) {
		$pairs = array(
			array('DL', 'AR', 1, 1), array('DM', 'AM', 1, 2), array('DR', 'AL', 1, 3),
			array('ML', 'MR', 2, 1), array('MM', 'MM', 2, 2), array('MR', 'ML', 2, 3),
			array('AL', 'DR', 3, 1), array('AM', 'DM', 3, 2), array('AR', 'DL', 3, 3),
		);
		$rooms = array();
		foreach ($pairs as $pair) {
			$home = (float) $metrics['home']['zone_scores'][$pair[0]];
			$guest = (float) $metrics['guest']['zone_scores'][$pair[1]];
			$diff = $home - $guest;
			$winner = abs($diff) < 3 ? 'equal' : ($diff > 0 ? 'home' : 'guest');
			$confidence = min(78, 50 + (int) round(abs($diff) * 2.2));
			$events = (int) $metrics['home']['zone_events'][$pair[0]] + (int) $metrics['guest']['zone_events'][$pair[1]];
			$rooms[] = array(
				'row' => $pair[2], 'col' => $pair[3], 'winner' => $winner,
				'label' => $winner === 'equal' ? 'Ausgeglichen' : 'Vorteil ' . $names[$winner],
				'value' => $winner === 'equal' ? 50 : $confidence,
				'detail' => $events . ' bewertete Aktionen in diesem Raum',
			);
		}
		$pressing = array();
		foreach (array('high' => 'Hohes Drittel', 'middle' => 'Mittleres Drittel', 'defensive' => 'Defensives Drittel') as $key => $label) {
			$pressing[] = array('key' => $key, 'label' => $label, 'home' => $metrics['home']['regains_by_third'][$key], 'guest' => $metrics['guest']['regains_by_third'][$key]);
		}
		return array(
			'rooms' => $rooms,
			'pressing' => $pressing,
			'pressing_summary' => array(
				'home' => array('backpasses' => $metrics['home']['forced_backpasses'], 'long_balls' => $metrics['home']['forced_long_balls'], 'beaten' => $metrics['home']['pressing_beaten']),
				'guest' => array('backpasses' => $metrics['guest']['forced_backpasses'], 'long_balls' => $metrics['guest']['forced_long_balls'], 'beaten' => $metrics['guest']['pressing_beaten']),
			),
			'routes' => array('home' => array_values($metrics['home']['routes']), 'guest' => array_values($metrics['guest']['routes'])),
			'route_labels' => array('Links', 'Zentrum', 'Rechts'),
			'names' => $names,
		);
	}

	private static function keyMatchups(array $performance, array $metrics, array $names) {
		$rows = $performance['rows'];
		usort($rows, function ($a, $b) { return abs($b['home'] - $b['guest']) <=> abs($a['home'] - $a['guest']); });
		$out = array();
		foreach (array_slice($rows, 0, 3) as $row) {
			$diff = $row['home'] - $row['guest'];
			$winner = abs($diff) < 6 ? '' : ($diff > 0 ? 'home' : 'guest');
			if ($winner === '') {
				$out[] = array('state' => 'balanced', 'title' => $row['label'] . ' blieb ausgeglichen', 'text' => 'Beide Mannschaften lagen in der gemessenen Wirkung dieses Bereichs eng beieinander.');
			} else {
				$out[] = array('state' => 'success', 'title' => $names[$winner] . ': ' . $row['label'], 'text' => $names[$winner] . ' erreichte hier ' . $row[$winner] . ' Wirkungspunkte gegenüber ' . $row[$winner === 'home' ? 'guest' : 'home'] . '. Entscheidend waren nur tatsächlich beobachtete Aktionen dieses Spiels.');
			}
		}
		return $out;
	}

	private static function decisiveFactors(array $implementation, array $metrics, array $performance, array $names) {
		$byKey = array();
		foreach ($performance['rows'] as $row) $byKey[$row['key']] = $row;
		$items = array();
		$centre = $byKey['centre'];
		$centreWinner = abs($centre['home'] - $centre['guest']) < 6 ? '' : ($centre['home'] > $centre['guest'] ? 'home' : 'guest');
		$items[] = array(
			'team' => $centreWinner === '' ? 'Beide Mannschaften' : $names[$centreWinner],
			'state' => $centreWinner === '' ? 'balanced' : 'success',
			'title' => $centreWinner === '' ? 'Das Zentrum blieb umkämpft.' : $names[$centreWinner] . ' kontrollierte das Zentrum.',
			'text' => $centreWinner === '' ? 'Keine Mannschaft konnte den zentralen Raum dauerhaft für sich öffnen.' : $names[$centreWinner] . ' gewann dort mehr wirksame Aktionen und erreichte häufiger Anschlussräume für den Weg ins letzte Drittel.',
			'badge' => $centreWinner === '' ? 'Ausgeglichen' : 'Klarer Vorteil',
			'stats' => array(
				array('value' => $centre['home'], 'label' => $names['home']),
				array('value' => $centre['guest'], 'label' => $names['guest']),
			),
		);
		$counterSide = $metrics['home']['counter_count'] >= $metrics['guest']['counter_count'] ? 'home' : 'guest';
		$c = $metrics[$counterSide];
		$counterState = $c['counter_big_chances'] > 0 || $c['counter_goals'] > 0 ? 'success' : ($c['counter_shots'] > 0 ? 'balanced' : 'problem');
		$items[] = array(
			'team' => $names[$counterSide], 'state' => $counterState,
			'title' => $names[$counterSide] . 's Kontertaktik war vorhanden, ' . ($counterState === 'success' ? 'und erzeugte Gefahr.' : 'aber nicht effizient.'),
			'text' => $names[$counterSide] . ' leitete ' . $c['counter_count'] . ' Umschaltangriffe ein. Entscheidend ist die Wirkung: ' . $c['counter_shots'] . ' endeten mit einem Abschluss, ' . $c['counter_big_chances'] . ' mit einer Großchance und ' . $c['counter_goals'] . ' mit einem Tor.',
			'badge' => $counterState === 'success' ? 'Wirkungsvoll' : ($counterState === 'balanced' ? 'Vorhanden' : 'Ohne Wirkung'),
			'stats' => array(array('value' => $c['counter_count'], 'label' => 'eingeleitet'), array('value' => $c['counter_shots'], 'label' => 'Abschlüsse'), array('value' => $c['counter_big_chances'], 'label' => 'Großchancen')),
		);
		$press = $byKey['pressing'];
		$pressSide = $press['home'] >= $press['guest'] ? 'home' : 'guest';
		$p = $metrics[$pressSide];
		$items[] = array(
			'team' => $names[$pressSide], 'state' => $press[$pressSide] >= 55 ? 'success' : 'balanced',
			'title' => $names[$pressSide] . 's Pressing ' . ($press[$pressSide] >= 55 ? 'griff effektiv.' : 'blieb wechselhaft.'),
			'text' => $names[$pressSide] . ' gewann ' . $p['high_regains'] . ' Bälle in hohen Zonen und erzwang ' . $p['forced_backpasses'] . ' Rückpässe sowie ' . $p['forced_long_balls'] . ' lange Bälle. ' . $p['pressing_beaten'] . '-mal wurde die erste Linie überspielt.',
			'badge' => $press[$pressSide] >= 55 ? 'Wirkungsvoll' : 'Wechselhaft',
			'stats' => array(array('value' => $p['high_regains'], 'label' => 'hohe Ballgewinne'), array('value' => $p['forced_backpasses'], 'label' => 'Rückpässe'), array('value' => $p['forced_long_balls'], 'label' => 'lange Bälle')),
		);
		$efficientSide = $metrics['home']['conversion'] >= $metrics['guest']['conversion'] ? 'home' : 'guest';
		$e = $metrics[$efficientSide];
		$items[] = array(
			'team' => $names[$efficientSide], 'state' => $e['goals'] > 0 ? 'success' : 'balanced',
			'title' => $e['goals'] > 0 ? $names[$efficientSide] . ' nutzte seine Chancen konsequenter.' : 'Die Chancenverwertung blieb auf beiden Seiten aus.',
			'text' => $e['goals'] > 0 ? $names[$efficientSide] . ' erzielte aus ' . $e['shots'] . ' Abschlüssen ' . $e['goals'] . ' Tore. Das Resultat entstand damit nicht nur aus Struktur, sondern auch aus der Verwertung.' : 'Taktische Vorteile führten nicht zu einem Treffer; Abschlussqualität und Torwartaktionen prägten das Resultat.',
			'badge' => $e['goals'] > 0 ? 'Effizient' : 'Unverwertet',
			'stats' => array(array('value' => $e['big_chances'], 'label' => 'Großchancen'), array('value' => $e['goals'], 'label' => 'Tore'), array('value' => $e['conversion'] . '%', 'label' => 'Verwertung')),
		);
		return $items;
	}

	private static function clampScore($value) {
		return max(10, min(95, (int) round($value)));
	}

	private static function radarPolygon(array $rows, $side) {
		$points = array();
		$count = max(1, count($rows));
		foreach ($rows as $index => $row) {
			$angle = -M_PI / 2 + (2 * M_PI * $index / $count);
			$radius = 72 * ((int) $row[$side] / 100);
			$points[] = round(100 + cos($angle) * $radius, 1) . ',' . round(100 + sin($angle) * $radius, 1);
		}
		return implode(' ', $points);
	}

	private static function causeChains(array $metrics, array $plans, array $names) {
		$chains = array();
		foreach (array('home', 'guest') as $side) {
			$other = $side === 'home' ? 'guest' : 'home';
			$observed = array();
			foreach ($metrics[$side]['observations'] as $observation) {
				$category = (string) ($observation['category'] ?? '');
				if (isset($observed[$category])) continue;
				$observed[$category] = true;
				$mapped = self::observationChain($category, $names[$side], $names[$other], (array) ($observation['evidence'] ?? array()));
				if (count($mapped)) $chains[] = $mapped;
				if (count($chains) >= 4) break 2;
			}
			if ($metrics[$side]['high_regains'] + $metrics[$side]['forced_backpasses'] >= 4) {
				$chains[] = self::chain($names[$side], 'success', 'Das Pressing griff',
					'Hohe Pressingintensität', 'Der Gegner wurde früh angelaufen.',
					'Erzwungene Reaktion', $metrics[$side]['forced_backpasses'] . ' Rückpässe und ' . $metrics[$side]['forced_long_balls'] . ' lange Bälle.',
					'Folge', $metrics[$side]['high_regains'] . ' Ballgewinne in hohen Zonen.');
			}
			if ($metrics[$other]['counter_shots'] >= 3) {
				$chains[] = self::chain($names[$side], 'problem', 'Offene Räume nach Ballverlust',
					'Eigene Struktur', 'Der Matchplan band viele Spieler in den Angriff ein.',
					'Gegnerische Reaktion', $names[$other] . ' schaltete nach Ballgewinnen direkt um.',
					'Folge', $metrics[$other]['counter_shots'] . ' gegnerische Konterabschlüsse.');
			}
		}
		return array_slice($chains, 0, 4);
	}

	private static function observationChain($category, $team, $opponent, array $evidence) {
		$map = array(
			'Formation_Restverteidigung_offen' => array('problem', 'Restverteidigung war offen', 'Offensive Staffelung', 'Viele Spieler waren vor dem Ball.', 'Gegnerische Reaktion', $opponent . ' griff den freien Raum nach Ballgewinn an.', 'Folge', 'Gefährliche Umschaltsituationen wurden zugelassen.'),
			'Formation_Restverteidigung_stabil' => array('success', 'Restverteidigung hielt', 'Absicherung', 'Genügend Spieler blieben hinter dem Ball.', 'Gegnerische Reaktion', $opponent . ' fand nach Ballgewinnen wenig Raum.', 'Folge', 'Konter wurden früh verlangsamt oder beendet.'),
			'Taktik_HoheLinie_ausgespielt' => array('problem', 'Die hohe Linie wurde überspielt', 'Hohe Abwehr', 'Die letzte Linie stand weit vor dem eigenen Tor.', 'Gegnerische Reaktion', $opponent . ' suchte gezielt Läufe in die Tiefe.', 'Folge', 'Angriffe gelangten hinter die Abwehr.'),
			'Taktik_HoheLinie_funktioniert' => array('success', 'Die hohe Linie griff', 'Hohe Abwehr', 'Die Mannschaft hielt die Abstände nach vorne eng.', 'Gegnerische Reaktion', $opponent . ' fand kaum saubere Tiefenpässe.', 'Folge', 'Angriffe wurden früh gestört.'),
			'Taktik_Zentrum_funktioniert' => array('success', 'Das Zentrum trug den Matchplan', 'Zentrale Staffelung', 'Im Mittelfeld standen wiederholt freie Anspielstationen bereit.', 'Fortschritt', 'Der Ball konnte kontrolliert zwischen die Linien gebracht werden.', 'Folge', 'Angriffe erreichten gefährliche zentrale Räume.'),
			'Taktik_Zentrum_geschlossen' => array('problem', 'Der Weg durchs Zentrum war geschlossen', 'Angriffsfokus', 'Der Matchplan suchte zentrale Verbindungen.', 'Gegnerische Reaktion', $opponent . ' verdichtete genau diese Räume.', 'Folge', 'Vertikalpässe und Fortschritt wurden erschwert.'),
			'Taktik_Fluegelspiel_funktioniert' => array('success', 'Das Flügelspiel erzeugte Wirkung', 'Breite Staffelung', 'Außenspieler wurden in offenen Räumen gefunden.', 'Fortsetzung', 'Hereingaben und Rückpässe erreichten gefährliche Zonen.', 'Folge', 'Abschlüsse entstanden nach Angriffen über außen.'),
			'Taktik_Pressing_ueberspielt' => array('problem', 'Das Pressing wurde überspielt', 'Frühes Anlaufen', 'Die erste Linie rückte aggressiv nach vorne.', 'Gegnerische Lösung', $opponent . ' löste den Druck mit direkten Pässen.', 'Folge', 'Hinter der ersten Linie öffnete sich Raum.'),
			'Taktik_Konter_funktioniert' => array('success', 'Das Umschaltspiel funktionierte', 'Ballgewinn', 'Nach der Eroberung wurde sofort nach vorne gespielt.', 'Raumnutzung', 'Ungeordnete gegnerische Positionen wurden attackiert.', 'Folge', 'Der Konter führte in eine gefährliche Abschlusszone.'),
		);
		if (!isset($map[$category])) return array();
		$v = $map[$category];
		return self::chain($team, $v[0], $v[1], $v[2], $v[3], $v[4], $v[5], $v[6], $v[7]);
	}

	private static function chain($team, $state, $title, $l1, $t1, $l2, $t2, $l3, $t3) {
		return array('team' => $team, 'state' => $state, 'title' => $title, 'steps' => array(
			array('label' => $l1, 'text' => $t1), array('label' => $l2, 'text' => $t2), array('label' => $l3, 'text' => $t3),
		));
	}

	private static function opponentResponse($side, array $implementation, array $names) {
		$other = $side === 'home' ? 'guest' : 'home';
		$rows = $implementation[$other]['rows'];
		usort($rows, function ($a, $b) {
			$order = array('success' => 0, 'balanced' => 1, 'problem' => 2, 'critical' => 3);
			return ($order[$a['state']] ?? 4) <=> ($order[$b['state']] ?? 4);
		});
		$out = array();
		foreach (array_slice($rows, 0, 3) as $row) {
			$out[] = array('state' => $row['state'], 'title' => $row['title'], 'text' => $row['explanation']);
		}
		return array('team' => $names[$side], 'opponent' => $names[$other], 'rows' => $out);
	}

	private static function formationDuel(array $plans, array $metrics, array $names) {
		$rows = array();
		$definitions = array(
			array('title' => 'Zentrum', 'home' => $metrics['home']['central'], 'guest' => $metrics['guest']['central'], 'text' => 'zentrale Aktionen'),
			array('title' => 'Außen', 'home' => $metrics['home']['wide'], 'guest' => $metrics['guest']['wide'], 'text' => 'Aktionen in äußeren Zonen'),
			array('title' => 'Konterraum', 'home' => $metrics['home']['counter_shots'], 'guest' => $metrics['guest']['counter_shots'], 'text' => 'Konterabschlüsse'),
			array('title' => 'Letztes Drittel', 'home' => $metrics['home']['final_third_count'], 'guest' => $metrics['guest']['final_third_count'], 'text' => 'Angriffe bis ins letzte Drittel'),
		);
		foreach ($definitions as $d) {
			$diff = $d['home'] - $d['guest'];
			$winner = abs($diff) < 3 ? 'equal' : ($diff > 0 ? 'home' : 'guest');
			$label = $winner === 'equal' ? 'Ausgeglichen' : 'Vorteil ' . $names[$winner];
			$rows[] = array('title' => $d['title'], 'winner' => $winner, 'label' => $label, 'text' => $d['home'] . ':' . $d['guest'] . ' ' . $d['text']);
		}
		return array('title' => $plans['home']['formation'] . ' gegen ' . $plans['guest']['formation'], 'rows' => $rows);
	}

	private static function timeline(array $events, $homeId, $guestId, array $names, $isFinished) {
		$periods = array(array(1, 20), array(21, 45), array(46, 60), array(61, 130));
		$out = array();
		foreach ($periods as $period) {
			$h = self::metrics($events, $homeId, $period[0], $period[1]);
			$g = self::metrics($events, $guestId, $period[0], $period[1]);
			if ($h['events'] + $g['events'] < 1) continue;
			$homeValue = $h['shots'] * 3 + $h['big_chances'] * 4 + $h['final_third_count'] + $h['high_regains'] * 1.5 + $h['progressions'] * .35 - $h['turnovers'] * .7;
			$guestValue = $g['shots'] * 3 + $g['big_chances'] * 4 + $g['final_third_count'] + $g['high_regains'] * 1.5 + $g['progressions'] * .35 - $g['turnovers'] * .7;
			$leader = abs($homeValue - $guestValue) < 4 ? '' : ($homeValue > $guestValue ? 'home' : 'guest');
			$trailer = $leader === 'home' ? 'guest' : 'home';
			$lm = $leader === 'home' ? $h : $g;
			$tm = $leader === 'home' ? $g : $h;
			if ($leader === '') {
				$bullets = array('Beide Teams hielten das Kräfteverhältnis eng.', 'Gefahr und Kontrolle wechselten ohne dauerhaften Vorteil.');
				$text = 'Abschlüsse, Vorstöße und Pressingwirkung lagen in dieser Phase nahe beieinander.';
			} else {
				$bullets = array(
					$names[$leader] . ' erreichte ' . $lm['final_third_count'] . ' Angriffe bis ins letzte Drittel.',
					$lm['high_regains'] . ' hohe Ballgewinne und ' . $lm['shots'] . ' Abschlüsse erhöhten den Druck.',
				);
				$text = $names[$leader] . ' verband mehr Raumgewinn mit höherer Abschlussgefahr; ' . $names[$trailer] . ' kam in diesen Bereichen auf ' . $tm['final_third_count'] . ' Vorstöße und ' . $tm['shots'] . ' Abschlüsse.';
			}
			$out[] = array(
				'label' => $period[0] . '.–' . min($period[1], 90) . '. Minute', 'start' => $period[0], 'end' => min($period[1], 90),
				'winner' => $leader, 'state' => $leader === '' ? 'balanced' : 'success',
				'title' => $leader === '' ? 'Ausgeglichen' : 'Vorteil ' . $names[$leader], 'text' => $text,
				'bullets' => $bullets,
				'stats' => array('shots' => $h['shots'] . ' | ' . $g['shots'], 'possession' => $h['events'] + $g['events'] > 0 ? round(100 * $h['events'] / ($h['events'] + $g['events'])) . '% | ' . round(100 * $g['events'] / ($h['events'] + $g['events'])) . '%' : '50% | 50%'),
				'evidence' => $h['shots'] . ':' . $g['shots'] . ' Abschlüsse · ' . $h['high_regains'] . ':' . $g['high_regains'] . ' hohe Ballgewinne',
			);
		}
		return $out;
	}

	private static function interventions(array $events, array $reports, $homeId, $guestId, array $names) {
		$out = array();
		$lastPlan = array();
		foreach ($events as $event) {
			$teamId = (int) ($event['team_id'] ?? 0);
			if (!empty($event['match_plan']) && is_array($event['match_plan'])) {
				$current = $event['match_plan'];
				if ((string) ($event['event_type'] ?? '') === 'tactical_change') {
					$side = $teamId === $homeId ? 'home' : ($teamId === $guestId ? 'guest' : '');
					if ($side !== '') {
						$before = self::plan($lastPlan[$teamId] ?? array());
						$after = self::plan($current);
						$changes = self::planChanges($before, $after);
						$impact = self::tacticalChangeImpact($events, $teamId, (int) ($event['minute'] ?? 0));
						$out[] = array_merge(array('team' => $names[$side], 'minute' => (int) ($event['minute'] ?? 0), 'type' => 'Taktikänderung', 'title' => count($changes) ? implode(' · ', $changes) : 'Matchplan angepasst'), $impact);
					}
				}
				$lastPlan[$teamId] = $current;
			}
		}
		foreach ($reports as $report) {
			$side = !empty($report['active_home']) ? 'home' : 'guest';
			$teamId = $side === 'home' ? $homeId : $guestId;
			$namesRaw = preg_split('/\s*;\s*/', (string) ($report['playernames'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
			$impact = self::interventionImpact($events, $teamId, (int) ($report['minute'] ?? 0));
			$out[] = array_merge(array('team' => $names[$side], 'minute' => (int) ($report['minute'] ?? 0), 'type' => 'Wechsel', 'title' => count($namesRaw) >= 2 ? $namesRaw[0] . ' / ' . $namesRaw[1] : 'Personeller Wechsel'), $impact);
		}
		usort($out, function ($a, $b) { return $a['minute'] <=> $b['minute']; });
		return $out;
	}

	private static function tacticalChangeImpact(array $events, $teamId, $minute) {
		$impact = self::interventionImpact($events, $teamId, $minute);
		foreach ($events as $event) {
			$eventMinute = (int) ($event['minute'] ?? 0);
			if ((int) ($event['team_id'] ?? 0) !== (int) $teamId || $eventMinute <= $minute || $eventMinute > $minute + 25) continue;
			$flags = isset($event['flags']) && is_array($event['flags']) ? $event['flags'] : array();
			$category = (string) ($flags['scene_category'] ?? '');
			if (strpos($category, 'Taktikaenderung_Wirkung_') !== 0) continue;
			$state = substr($category, -7) === 'positiv' ? 'success' : (substr($category, -7) === 'negativ' ? 'problem' : 'balanced');
			$label = $state === 'success' ? 'Die Umstellung verbesserte die gemessene Spielwirkung.' : ($state === 'problem' ? 'Die Umstellung verschlechterte die gemessene Spielwirkung zunächst.' : 'Die Umstellung veränderte die gemessene Spielwirkung nur geringfügig.');
			$evidence = (array) ($flags['evidence'] ?? array());
			$impact['state'] = $state;
			$impact['label'] = $state === 'success' ? 'Eingriff wirkte' : ($state === 'problem' ? 'Negativer Effekt' : 'Wirkung nicht eindeutig');
			$impact['text'] = $label . ' Bewertungsfenster: ' . (int) ($evidence['evaluation_minutes'] ?? ($eventMinute - $minute)) . ' Minuten. ' . $impact['comparison'];
			return $impact;
		}
		return $impact;
	}

	private static function interventionImpact(array $events, $teamId, $minute) {
		$before = self::metrics($events, $teamId, max(1, $minute - 12), max(1, $minute - 1));
		$after = self::metrics($events, $teamId, $minute + 1, $minute + 12);
		$beforeValue = $before['shots'] * 3 + $before['final_third_count'] + $before['high_regains'] - $before['turnovers'];
		$afterValue = $after['shots'] * 3 + $after['final_third_count'] + $after['high_regains'] - $after['turnovers'];
		$diff = $afterValue - $beforeValue;
		$state = $diff >= 4 ? 'success' : ($diff <= -4 ? 'problem' : 'balanced');
		if ($state === 'success') {
			$lead = 'Die Mannschaft gewann nach dem Eingriff sichtbar an Wirkung.';
		} elseif ($state === 'problem') {
			$lead = 'Die folgende Phase brachte zunächst keinen taktischen Fortschritt.';
		} else {
			$lead = 'Die Spielwirkung blieb in der folgenden Phase weitgehend stabil.';
		}
		return array(
			'state' => $state,
			'label' => $state === 'success' ? 'Eingriff wirkte' : ($state === 'problem' ? 'Negativer Effekt' : 'Wirkung nicht eindeutig'),
			'before' => array('shots' => $before['shots'], 'progressions' => $before['final_third_count'], 'regains' => $before['high_regains'], 'big_chances' => $before['big_chances']),
			'after' => array('shots' => $after['shots'], 'progressions' => $after['final_third_count'], 'regains' => $after['high_regains'], 'big_chances' => $after['big_chances']),
			'comparison' => 'Vorher ' . $before['shots'] . ' Abschlüsse, ' . $before['final_third_count'] . ' Vorstöße und ' . $before['high_regains'] . ' hohe Ballgewinne; nachher ' . $after['shots'] . ', ' . $after['final_third_count'] . ' und ' . $after['high_regains'] . '.',
			'text' => $lead . ' Vorher: ' . $before['shots'] . ' Abschlüsse und ' . $before['final_third_count']
				. ' Vorstöße ins letzte Drittel. Nachher: ' . $after['shots'] . ' Abschlüsse und '
				. $after['final_third_count'] . ' Vorstöße. Die zeitliche Veränderung ist ein Indiz, kein alleiniger Kausalbeweis.',
		);
	}

	private static function liveGuidance(array $implementation, array $names) {
		$hints = array();
		$approaches = array(
			'pressing' => 'Pressingabstände und den Druck auf den gegnerischen Passgeber beobachten.',
			'build_up' => 'Aufbauwege und sichere Anspielstationen unter Gegnerdruck überprüfen.',
			'chances' => 'Besetzung der gefährlichen Zonen und Auswahl der Abschlüsse beobachten.',
			'centre' => 'Zentrumsbesetzung, Abstände und Kompaktheit überprüfen.',
			'wings' => 'Breite, Überzahlsituationen und Qualität der Hereingaben beobachten.',
			'line' => 'Abwehrhöhe und den Druck auf gegnerische Tiefenpassgeber überprüfen.',
			'transition' => 'Absicherung hinter dem Ball und Restverteidigung beobachten.',
		);
		foreach (array('home', 'guest') as $side) {
			foreach ($implementation[$side]['rows'] as $row) {
				if (!in_array($row['state'], array('problem', 'critical'), true)) continue;
				$hints[] = array('team' => $names[$side], 'title' => $row['title'], 'problem' => $row['explanation'], 'approach' => $approaches[$row['key']] ?? 'Die betroffene Struktur im weiteren Verlauf beobachten.');
				break;
			}
		}
		return $hints;
	}

	private static function planChanges(array $before, array $after) {
		$out = array();
		if ($before['formation'] !== $after['formation']) $out[] = $before['formation'] . ' → ' . $after['formation'];
		if ($before['style'] !== $after['style']) $out[] = $before['style'] . ' → ' . $after['style'];
		if ($before['rows'][2]['value'] !== $after['rows'][2]['value']) $out[] = 'Linie ' . $after['rows'][2]['value'];
		if ($before['rows'][3]['value'] !== $after['rows'][3]['value']) $out[] = 'Pressing ' . $after['rows'][3]['value'];
		return $out;
	}

	private static function resultAssessment(array $match, array $teams, array $implementation, array $metrics, array $performance, array $names, $isFinished) {
		if (!$isFinished) return array('state' => 'balanced', 'label' => 'Zwischenstand', 'title' => 'Noch keine abschließende Bewertung', 'text' => 'Eine taktische Tendenz ist sichtbar, das Ergebnis und spätere Eingriffe können die Einordnung noch verändern.', 'grade' => '–');
		$homeGoals = (int) ($match['match_goals_home'] ?? $teams['home']['goals'] ?? 0);
		$guestGoals = (int) ($match['match_goals_guest'] ?? $teams['guest']['goals'] ?? 0);
		$winner = $homeGoals === $guestGoals ? '' : ($homeGoals > $guestGoals ? 'home' : 'guest');
		$homeGood = $implementation['home']['overall']['state'] === 'success';
		$guestGood = $implementation['guest']['overall']['state'] === 'success';
		if ($winner === '') {
			$text = 'Das Remis entstand aus einem engen taktischen Duell. Einzelne Vorteile bei Aufbau, Pressing oder Umschalten reichten keiner Mannschaft für dauerhafte Kontrolle und eine klar bessere Chancenbilanz.';
		} elseif (($winner === 'home' && $homeGood) || ($winner === 'guest' && $guestGood)) {
			$loser = $winner === 'home' ? 'guest' : 'home';
			$text = $names[$winner] . ' verband das Resultat mit einer insgesamt überzeugenden Umsetzung des Matchplans. Aus ' . $metrics[$winner]['shots'] . ' Abschlüssen entstanden ' . $metrics[$winner]['big_chances'] . ' Großchancen und ' . $metrics[$winner]['goals'] . ' Tore; ' . $names[$loser] . ' kam auf ' . $metrics[$loser]['big_chances'] . ' Großchancen.';
		} else {
			$loser = $winner === 'home' ? 'guest' : 'home';
			$text = $names[$winner] . ' gewann, obwohl die taktische Ausführung nicht in allen Bereichen überlegen war. Die Chancenverwertung von ' . $metrics[$winner]['conversion'] . ' % gegenüber ' . $metrics[$loser]['conversion'] . ' % zeigt, dass Effizienz und Einzelaktionen erheblichen Anteil am Ergebnis hatten.';
		}
		$gradeSide = $winner === '' ? ($performance['home_score'] >= $performance['guest_score'] ? 'home' : 'guest') : $winner;
		return array('state' => $winner === '' ? 'balanced' : 'success', 'label' => 'Ergebnis und Taktik getrennt', 'title' => $homeGoals . ':' . $guestGoals . ' · ' . ($winner === '' ? 'ausgeglichenes Resultat' : 'Sieg ' . $names[$winner]), 'text' => $text, 'grade' => $performance[$gradeSide . '_grade'], 'grade_team' => $names[$gradeSide]);
	}

	private static function styleLabel(array $plan) {
		if (($plan['transition_attack'] ?? '') === 'counter') return 'Konter';
		if (($plan['build_up_style'] ?? '') === 'long_ball') return 'Direktspiel';
		if (($plan['build_up_style'] ?? '') === 'short_pass') return 'Ballbesitz';
		return (int) ($plan['offensive'] ?? 50) >= 65 ? 'Offensiv' : 'Ausgewogen';
	}

	private static function planSummary($style, $focus, $press, $line) {
		return $style . ' mit ' . self::label($focus) . ' als Angriffsschwerpunkt, ' . self::level($press) . 'em Pressing und ' . self::label($line) . 'er Defensivlinie.';
	}

	private static function level($value) {
		$value = (int) $value;
		return $value >= 66 ? 'Hoch' : ($value <= 39 ? 'Niedrig' : 'Mittel');
	}

	private static function label($value) {
		$labels = array('high' => 'Hoch', 'deep' => 'Tief', 'medium' => 'Mittel', 'short_pass' => 'Kurzpass', 'long_ball' => 'Lange Bälle', 'balanced' => 'Ausgewogen', 'wings' => 'Flügel', 'centre' => 'Zentrum', 'center' => 'Zentrum', 'left' => 'Links', 'right' => 'Rechts');
		return $labels[$value] ?? ucfirst(str_replace('_', ' ', (string) $value));
	}
}

?>
