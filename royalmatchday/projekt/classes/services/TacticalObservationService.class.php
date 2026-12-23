<?php

/**
 * Converts measured match sequences into tactical ticker observations.
 *
 * The selected tactic only makes a category eligible. Recent events must
 * prove the described effect before the category can be emitted.
 */
class TacticalObservationService {
	const RECENT_WINDOW = 8;
	const MAX_OBSERVATIONS = 5;

	public static function allCategories() {
		return array(
			'Formation_Ballbesitzstruktur', 'Formation_Boxbesetzung', 'Formation_Defensivstruktur',
			'Formation_Mismatch_erkannt', 'Formation_Raum_hinter_Abwehr',
			'Formation_Restverteidigung_offen', 'Formation_Restverteidigung_stabil',
			'Formation_Startstruktur', 'Formation_Stuermer_isoliert',
			'Formation_Ueberzahl_Aussen', 'Formation_Ueberzahl_Zentrum',
			'Formation_Unterzahl_Aussen', 'Formation_Unterzahl_Zentrum',
			'Taktik_Abseitsfalle_funktioniert', 'Taktik_Abseitsfalle_gescheitert',
			'Taktik_Breite_ohne_Wirkung', 'Taktik_Breite_zieht_Gegner_auseinander',
			'Taktik_Distanzschuss_erzwungen', 'Taktik_Distanzschuss_ineffektiv',
			'Taktik_Distanzschuss_Raum', 'Taktik_Fluegelspiel_funktioniert',
			'Taktik_Fluegelspiel_gestoppt', 'Taktik_HoheLinie_ausgespielt',
			'Taktik_HoheLinie_funktioniert', 'Taktik_Konter_Abgebrochen',
			'Taktik_Konter_funktioniert', 'Taktik_Konter_keine_Raeume',
			'Taktik_Konter_Raum_erkannt', 'Taktik_Konter_schlecht_ausgespielt',
			'Taktik_Kurzpass_funktioniert', 'Taktik_Kurzpass_unter_Druck',
			'Taktik_Langball_funktioniert', 'Taktik_Langball_verloren',
			'Taktik_Manndeckung_funktioniert', 'Taktik_Manndeckung_herausgezogen',
			'Taktik_Pressing_funktioniert', 'Taktik_Pressing_hoher_Ballgewinn',
			'Taktik_Pressing_Kraefte_lassen_nach', 'Taktik_Pressing_Langball_erzwungen',
			'Taktik_Pressing_Rueckpass_erzwungen', 'Taktik_Pressing_teilweise',
			'Taktik_Pressing_ueberspielt', 'Taktik_Seitenverlagerung_erfolgreich',
			'Taktik_TieferBlock_funktioniert', 'Taktik_TieferBlock_zu_passiv',
			'Taktik_Ueberladung_Ballverlust', 'Taktik_Ueberladung_funktioniert',
			'Taktik_Zentrum_funktioniert', 'Taktik_Zentrum_geschlossen',
			'Taktik_Tempo_hoch', 'Taktik_Tempo_ruhig', 'Taktik_Aufbau_sicher',
			'Taktik_Aufbau_risiko_erfolg', 'Taktik_Aufbau_risiko_fehlpass',
			'Taktik_Ueberladung_links', 'Taktik_Ueberladung_rechts',
			'Taktik_Zentrum_ueberladen', 'Taktik_Seitenwechsel',
			'Taktik_Breite_angriff', 'Taktik_Eng_angriff',
			'Taktik_Defensiv_eng', 'Taktik_Defensiv_breit',
			'Taktik_Kontrollieren', 'Taktik_Alles_riskieren', 'Taktik_Risiko_bestraft',
			'Taktikaenderung_Wirkung_negativ', 'Taktikaenderung_Wirkung_neutral',
			'Taktikaenderung_Wirkung_positiv',
		);
	}

	public static function registerChange(SimulationMatch $match, SimulationTeam $team,
			SimulationTeam $opponent, array $before) {
		$teamId = (int) $team->id;
		$match->tacticalObservationChangeSnapshots[$teamId] = array(
			'minute' => (int) $match->minute,
			'before' => $before,
			'team_metrics' => self::historyMetrics($match, $teamId, 0),
			'opponent_metrics' => self::historyMetrics($match, (int) $opponent->id, 0),
			'team_goals' => (int) $team->getGoals(),
			'opponent_goals' => (int) $opponent->getGoals(),
		);
	}

	/** Returns a recorded observation plus the state which must be restored. */
	public static function maybeObserve(SimulationMatch $match, SimulationTeam $team,
			SimulationTeam $opponent, array $flow = array()) {
		if ($match->editorialOutputPolicy === 'disabled') return null;
		$minute = (int) $match->minute;
		if ($minute < 2 || $minute > 120) {
			return null;
		}
		$teamId = (int) $team->id;
		$change = self::evaluatePendingChange($match, $team, $opponent);
		$forcedPriority = null;
		if (!$change && (int) $match->tacticalObservationCount >= self::MAX_OBSERVATIONS) {
			$candidates = self::eligibleCategories($match, $team, $opponent, $flow);
			$forcedPriority = count($candidates) ? self::priorityCandidate($match, $teamId, $candidates) : null;
			if (!$forcedPriority) {
				return null;
			}
		}
		$startKey = 'Formation_Startstruktur#' . $teamId;
		$startDue = $minute <= 3 && empty($match->tacticalObservationCategoryCounts[$startKey]);
		$cooldown = max(4, min(12, self::configInt('sim_tactical_commentary_cooldown', 6)));
		if (!$change && !$startDue && $minute - (int) $match->tacticalObservationLastMinute < $cooldown) {
			return null;
		}

		if ($change) {
			$choice = $change;
		} elseif ($startDue) {
			$choice = array('category' => 'Formation_Startstruktur', 'weight' => 100,
				'evidence' => array('formation_structure' => self::structure($team)));
			$match->tacticalObservationCategoryCounts[$startKey] = 1;
		} elseif ($forcedPriority) {
			$choice = $forcedPriority;
		} else {
			$candidates = self::eligibleCategories($match, $team, $opponent, $flow);
            $match->laboratoryCoverage?->tacticalCandidates($candidates);
            $eligible = [];
            $new = [];
            foreach ($candidates as $candidate) {
                $count = (int)($match->tacticalObservationCategoryCounts[$candidate['category'].'#'.$teamId]??0);
                if ($count<2) $eligible[]=$candidate;
                if ($count===0) $new[]=$candidate;
            }
            $candidates = $new ?: $eligible;
			if (!count($candidates)) return null;
			$priority = self::priorityCandidate($match, $teamId, $candidates);
			if ($priority) {
				$choice = $priority;
			} else {
			$visibility = max(1, min(100, self::configInt('sim_tactical_commentary_visibility_pct', 24)));
			if (EditorialRandom::number($match, 1, 100) > $visibility) return null;
			$choice = self::weightedChoice($match, $candidates);
			}
		}
		if (!$choice || empty($choice['category'])) return null;

		$category = (string) $choice['category'];
		$categoryKey = $category . '#' . $teamId;
		if (!$change && (int) ($match->tacticalObservationCategoryCounts[$categoryKey] ?? 0) >= 2) {
			return null;
		}
		// The message remains tied to the team structure, but supplied text variants
		// may name the player who currently carries the observed phase.
		$actor = $match->getPlayerWithBall();
		if (!($actor instanceof SimulationPlayer) || (int) $actor->team->id !== $teamId) {
			$actor = EditorialRandom::player($match, $team);
		}
		$receiver = $actor instanceof SimulationPlayer
			? EditorialRandom::player($match, $team, $actor) : null;
		$state = self::captureAttackState($match);
		$event = StandardMatchEventService::recordSpecialEvent(
			$match,
			StandardMatchEventType::TACTICAL_OBSERVATION,
			$team,
			array('actor' => $actor, 'receiver' => $receiver),
			'observed',
			array(
				'scene_category' => $category,
				'evidence' => (array) ($choice['evidence'] ?? array()),
				'formation_structure' => self::structure($team),
				'formation_shape' => (string)$team->setup,
				'tactic_def' => (string) $team->tacticDef,
				'tactic_mid' => (string) $team->tacticMid,
				'tactic_att' => (string) $team->tacticAtt,
				'is_key_event' => true,
			),
			false,
			false
		);
		$match->tacticalObservationLastMinute = $minute;
		$match->tacticalObservationCount++;
		$match->tacticalObservationCategoryCounts[$categoryKey] = 1
			+ (int) ($match->tacticalObservationCategoryCounts[$categoryKey] ?? 0);
		return array('category' => $category, 'team' => $team, 'actor' => $actor, 'receiver' => $receiver,
			'event' => $event, 'restore_state' => $state, 'evidence' => (array) ($choice['evidence'] ?? array()));
	}

	public static function restoreAfterObservation(SimulationMatch $match, array $observation) {
		if (!isset($observation['restore_state']) || !is_array($observation['restore_state'])) return;
		$state = $observation['restore_state'];
		foreach ($state as $property => $value) $match->$property = $value;
	}

	/**
	 * Deterministic eligibility list. Randomness is applied only after evidence
	 * has made a category eligible.
	 */
	public static function eligibleCategories(SimulationMatch $match, SimulationTeam $team,
			SimulationTeam $opponent, array $flow = array()) {
		$minute = (int) $match->minute;
		$from = max(0, $minute - self::RECENT_WINDOW);
		$m = self::historyMetrics($match, (int) $team->id, $from, true);
        $o = self::historyMetrics($match, (int) $opponent->id, $from, true);
		$allM = self::historyMetrics($match, (int) $team->id, 0);
		$allO = self::historyMetrics($match, (int) $opponent->id, 0);
		$s = self::structure($team);
		$os = self::structure($opponent);
		$def = (string) $team->tacticDef;
		$mid = (string) $team->tacticMid;
		$att = (string) $team->tacticAtt;
		$oppDef = (string) $opponent->tacticDef;
		$press = (int) $team->pressDef + (int) $team->pressMid + (int) $team->pressAtt;
		$c = array();
		$add = function($category, $weight, array $evidence) use (&$c) {
			$c[] = array('category' => $category, 'weight' => $weight, 'evidence' => $evidence);
		};

		if ($m['passes'] >= 3 && ($m['possession_events'] >= 1 || ($m['passes']>=8 && $m['turnovers']<=1)))
			$add('Formation_Ballbesitzstruktur', 5, array('passes' => $m['passes'], 'possession' => $m['possession_events']));
		if ($o['attacks'] >= 3 && $o['shots'] <= 1 && ($m['defensive_actions'] + $m['interceptions']) >= 1)
			$add('Formation_Defensivstruktur', 5, array('opponent_attacks' => $o['attacks'], 'opponent_shots' => $o['shots']));
		if ($s['central_density'] >= $os['central_density'] + 2 && $m['central_events'] >= 2)
			$add('Formation_Ueberzahl_Zentrum', 4, array('central_delta' => $s['central_density'] - $os['central_density'], 'central_events' => $m['central_events']));
		if ($s['central_density'] + 1 < $os['central_density'] && $o['central_events'] >= 2)
			$add('Formation_Unterzahl_Zentrum', 4, array('central_delta' => $s['central_density'] - $os['central_density'], 'opponent_central_events' => $o['central_events']));
		if ($s['width'] >= $os['wing_protection'] + 2 && $m['wide_events'] >= 2)
			$add('Formation_Ueberzahl_Aussen', 4, array('width_delta' => $s['width'] - $os['wing_protection'], 'wide_events' => $m['wide_events']));
		if ($s['wing_protection'] + 1 < $os['width'] && $o['wide_events'] >= 2)
			$add('Formation_Unterzahl_Aussen', 4, array('wing_delta' => $s['wing_protection'] - $os['width'], 'opponent_wide_events' => $o['wide_events']));
		if ($s['box_occupation'] >= 8 && ($m['final_third'] + $m['shots'] + $m['crosses']) >= 3)
			$add('Formation_Boxbesetzung', 5, array('box_occupation' => $s['box_occupation'], 'box_actions' => $m['final_third'] + $m['shots'] + $m['crosses']));
		if ($s['box_occupation'] <= 6 && $m['passes'] >= 3 && $m['shots'] === 0
				&& ($m['aborted'] >= 1 || $m['final_third'] <= 1))
			$add('Formation_Stuermer_isoliert', 5, array('box_occupation' => $s['box_occupation'], 'aborted' => $m['aborted']));
		if (in_array($def, array('high_line', 'offside_trap'), true) && ($o['long_passes'] + $o['counter_events'] + $o['one_vs_one']) >= 2)
			$add('Formation_Raum_hinter_Abwehr', 6, array('own_line' => $def, 'depth_actions' => $o['long_passes'] + $o['counter_events'] + $o['one_vs_one']));
		if ($s['rest_defense'] >= 8 && $o['counter_events'] >= 1 && $o['shots'] === 0)
			$add('Formation_Restverteidigung_stabil', 4, array('rest_defense' => $s['rest_defense'], 'stopped_counters' => $o['counter_events']));
		if ($s['rest_defense'] <= 4 && $m['turnovers'] >= 1 && ($o['counter_events'] + $o['shots']) >= 2)
			$add('Formation_Restverteidigung_offen', 6, array('rest_defense' => $s['rest_defense'], 'opponent_breaks' => $o['counter_events'] + $o['shots']));
		if (self::largestStructureDelta($s, $os) >= 3 && ($m['attacks'] + $o['attacks']) >= 5)
			$add('Formation_Mismatch_erkannt', 3, array('largest_structure_delta' => self::largestStructureDelta($s, $os)));

		if ($def === 'offside_trap' && $o['offsides'] >= 1)
			$add('Taktik_Abseitsfalle_funktioniert', 7, array('opponent_offsides' => $o['offsides']));
		if ($def === 'offside_trap' && $o['offsides'] === 0 && ($o['one_vs_one'] + $o['goals'] + $o['depth_actions']) >= 2)
			$add('Taktik_Abseitsfalle_gescheitert', 7, array('opponent_depth_actions' => $o['one_vs_one'] + $o['goals'] + $o['depth_actions']));
		if ($def === 'high_line' && ($m['press_wins'] + $m['interceptions'] + $o['offsides']) >= 2 && $o['shots'] <= 1)
			$add('Taktik_HoheLinie_funktioniert', 6, array('disruptions' => $m['press_wins'] + $m['interceptions'] + $o['offsides']));
		if ($def === 'high_line' && ($o['one_vs_one'] + $o['counter_events'] + $o['goals']) >= 2)
			$add('Taktik_HoheLinie_ausgespielt', 7, array('opponent_breaks' => $o['one_vs_one'] + $o['counter_events'] + $o['goals']));
		if ($def === 'deep_line' && $o['attacks'] >= 3 && $o['shots'] <= 1)
			$add('Taktik_TieferBlock_funktioniert', 6, array('opponent_attacks' => $o['attacks'], 'opponent_shots' => $o['shots']));
		if ($def === 'deep_line' && ($o['shots'] + $o['final_third']) >= 4 && $m['interceptions'] === 0)
			$add('Taktik_TieferBlock_zu_passiv', 6, array('opponent_pressure' => $o['shots'] + $o['final_third']));
		if ($def === 'man_marking' && ($m['duels'] + $m['defensive_actions']) >= 3 && $o['shots'] <= 1)
			$add('Taktik_Manndeckung_funktioniert', 5, array('defensive_duels' => $m['duels'] + $m['defensive_actions']));
		if ($def === 'man_marking' && ($o['one_vs_one'] + $o['wide_events'] + $o['depth_actions']) >= 3)
			$add('Taktik_Manndeckung_herausgezogen', 6, array('opponent_space_actions' => $o['one_vs_one'] + $o['wide_events'] + $o['depth_actions']));

		if ($mid === 'short_passing' && $m['passes'] >= 5 && $m['turnovers'] <= 1)
			$add('Taktik_Kurzpass_funktioniert', 6, array('passes' => $m['passes'], 'turnovers' => $m['turnovers']));
		if ($mid === 'short_passing' && $m['turnovers'] >= 2 && ($o['press_wins'] + $o['interceptions']) >= 1)
			$add('Taktik_Kurzpass_unter_Druck', 6, array('turnovers' => $m['turnovers'], 'opponent_press_wins' => $o['press_wins']));
		if ($mid === 'long_balls' && $m['long_passes'] >= 2 && ($m['final_third'] + $m['shots']) >= 2)
			$add('Taktik_Langball_funktioniert', 6, array('long_passes' => $m['long_passes'], 'progress' => $m['final_third'] + $m['shots']));
		if ($mid === 'long_balls' && $m['long_attempts'] >= 2 && $m['long_passes'] === 0)
			$add('Taktik_Langball_verloren', 6, array('failed_long_balls' => $m['long_attempts']));
		if ($mid === 'overload' && $m['central_events'] >= 3 && ($m['shots'] + $m['final_third']) >= 2)
			$add('Taktik_Ueberladung_funktioniert', 6, array('central_events' => $m['central_events'], 'progress' => $m['shots'] + $m['final_third']));
		if ($mid === 'overload' && $m['central_events'] >= 2 && $m['turnovers'] >= 2)
			$add('Taktik_Ueberladung_Ballverlust', 6, array('central_events' => $m['central_events'], 'turnovers' => $m['turnovers']));
		if (in_array($mid, array('wing_play', 'wide_play'), true) && $m['zone_switches'] >= 1 && $m['wide_events'] >= 2)
			$add('Taktik_Seitenverlagerung_erfolgreich', 5, array('zone_switches' => $m['zone_switches'], 'wide_events' => $m['wide_events']));

		if ($att === 'wings' && $m['crosses'] >= 1 && ($m['shots'] + $m['goals'] + $m['final_third']) >= 2)
			$add('Taktik_Fluegelspiel_funktioniert', 7, array('crosses' => $m['crosses'], 'shots' => $m['shots']));
		if ($att === 'wings' && $m['wide_events'] >= 3 && $m['crosses'] <= 1 && $m['shots'] === 0)
			$add('Taktik_Fluegelspiel_gestoppt', 6, array('wide_events' => $m['wide_events'], 'crosses' => $m['crosses']));
		if (in_array($att, array('wings'), true) && $m['wide_events'] >= 3 && $m['central_events'] >= 1)
			$add('Taktik_Breite_zieht_Gegner_auseinander', 5, array('wide_events' => $m['wide_events'], 'central_followups' => $m['central_events']));
		if ($att === 'wings' && $m['wide_events'] >= 3 && ($m['shots'] + $m['crosses']) === 0)
			$add('Taktik_Breite_ohne_Wirkung', 5, array('wide_events' => $m['wide_events']));
		if ($att === 'center' && $m['central_events'] >= 3 && ($m['shots'] + $m['final_third']) >= 2)
			$add('Taktik_Zentrum_funktioniert', 6, array('central_events' => $m['central_events'], 'progress' => $m['shots'] + $m['final_third']));
		if ($att === 'center' && $m['central_events'] >= 3 && $m['shots'] === 0 && $m['turnovers'] >= 1)
			$add('Taktik_Zentrum_geschlossen', 6, array('central_events' => $m['central_events'], 'turnovers' => $m['turnovers']));
		if ($att === 'long_shots' && $m['distance_shots'] >= 1 && $m['shots'] >= 1)
			$add('Taktik_Distanzschuss_Raum', 5, array('distance_shots' => $m['distance_shots']));
		if ($att === 'long_shots' && $m['distance_shots'] >= 2 && $m['goals'] === 0)
			$add('Taktik_Distanzschuss_ineffektiv', 6, array('distance_shots' => $m['distance_shots']));
		if ($att !== 'long_shots' && $m['distance_shots'] >= 2 && $m['final_third'] <= 1)
			$add('Taktik_Distanzschuss_erzwungen', 6, array('distance_shots' => $m['distance_shots'], 'final_third' => $m['final_third']));

		if ($att === 'counter') {
			if ($m['counter_events'] >= 2 && ($m['shots'] + $m['goals']) >= 1)
				$add('Taktik_Konter_funktioniert', 7, array('counters' => $m['counter_events'], 'shots' => $m['shots']));
			if ($m['counter_events'] >= 1 && $m['aborted'] >= 1)
				$add('Taktik_Konter_Abgebrochen', 5, array('counters' => $m['counter_events'], 'aborted' => $m['aborted']));
			$counterBlockedAllMatch = $minute >= 35
				&& $allM['goals'] === 0 && $allM['shots'] <= 2
				&& ($allM['counter_events'] <= 5 || $allM['depth_actions'] <= 3)
				&& ($allM['turnovers'] + $allM['aborted'] + $allO['defensive_actions'] + $allO['interceptions']) >= 4;
			$counterBlockedRecently = $m['counter_events'] <= 1 && $m['shots'] === 0 && $m['depth_actions'] <= 1
				&& (($m['turnovers'] + $m['aborted']) >= 2
					|| ($m['attacks'] >= 2 && ($o['defensive_actions'] + $o['interceptions']) >= 1));
			if ($counterBlockedRecently || $counterBlockedAllMatch)
				$add('Taktik_Konter_keine_Raeume', 7, array('turnovers' => $m['turnovers'],
					'aborted' => $m['aborted'], 'depth_actions' => $m['depth_actions'],
					'attacks' => $m['attacks'], 'opponent_defensive_actions' => $o['defensive_actions'],
					'all_match_blocked' => $counterBlockedAllMatch ? 1 : 0));
			if ($m['counter_events'] >= 1 && $m['depth_actions'] >= 1)
				$add('Taktik_Konter_Raum_erkannt', 5, array('counters' => $m['counter_events'], 'depth_actions' => $m['depth_actions']));
			if ($m['counter_events'] >= 2 && $m['shots'] === 0 && $m['turnovers'] >= 1)
				$add('Taktik_Konter_schlecht_ausgespielt', 6, array('counters' => $m['counter_events'], 'turnovers' => $m['turnovers']));
		}

		if ($press >= 2) {
			if (($m['press_wins'] + $m['interceptions']) >= 2)
				$add('Taktik_Pressing_funktioniert', 7, array('press_wins' => $m['press_wins'], 'interceptions' => $m['interceptions']));
			if ($m['high_press_wins'] >= 1 || ($press >= 3 && $m['press_wins'] >= 2)
					|| ($press >= 4 && $m['press_wins'] >= 1 && $m['final_third'] >= 1))
				$add('Taktik_Pressing_hoher_Ballgewinn', 7, array('high_press_wins' => $m['high_press_wins'], 'press_wins' => $m['press_wins']));
			if ($m['forced_long_balls'] >= 1)
				$add('Taktik_Pressing_Langball_erzwungen', 6, array('forced_long_balls' => $m['forced_long_balls']));
			if ($m['forced_backpasses'] >= 1)
				$add('Taktik_Pressing_Rueckpass_erzwungen', 6, array('forced_backpasses' => $m['forced_backpasses']));
			if ($o['pressing_beaten'] >= 1)
				$add('Taktik_Pressing_ueberspielt', 6, array('pressing_beaten' => $o['pressing_beaten']));
			if (($m['press_wins'] + $m['forced_backpasses'] + $m['forced_long_balls']) >= 1 && $o['pressing_beaten'] >= 1)
				$add('Taktik_Pressing_teilweise', 4, array('positive_pressing' => $m['press_wins'] + $m['forced_backpasses'] + $m['forced_long_balls'], 'beaten' => $o['pressing_beaten']));
			$pressHadEarlierImpact = ($allM['press_wins'] + $allM['high_press_wins']
				+ $allM['forced_backpasses'] + $allM['forced_long_balls']) >= 6
				|| ($press >= 5 && $allM['press_events'] >= 5);
			$recentPressDrop = $m['press_wins'] === 0
				&& $m['forced_backpasses'] === 0
				&& $m['forced_long_balls'] === 0
				&& $m['press_events'] <= 1;
			$opponentGettingThrough = (($o['attacks'] + $o['progress_events'] + $o['shots']) >= 5
					&& ($o['shots'] >= 1 || $o['final_third'] >= 2))
				|| $o['pressing_beaten'] >= 2
				|| (($allO['progress_events'] + $allO['shots']) >= 12 && $o['attacks'] >= 3);
			if ($minute >= 76 && $pressHadEarlierImpact && $recentPressDrop && $opponentGettingThrough)
				$add('Taktik_Pressing_Kraefte_lassen_nach', 7, array('minute' => $minute,
					'opponent_progress' => $o['progress_events'], 'opponent_shots' => $o['shots']));
		}

		// The behaviour profile only enables a commentary. Each entry still needs
		// measured actions in the recent window; no technical setting is narrated.
		if (!class_exists('MatchBehaviorService', false)) {
			$file = __DIR__ . '/MatchBehaviorService.class.php';
			if (is_file($file)) require_once $file;
		}
		$profile = class_exists('MatchBehaviorService', false)
			? MatchBehaviorService::getProfile($match, $team, $opponent) : array();
		$tempo = (string) ($profile['tempo'] ?? 'normal');
		$risk = (string) ($profile['buildup_risk'] ?? 'balanced');
		$focus = (string) ($profile['attack_focus'] ?? 'balanced');
		$attackWidth = (string) ($profile['attacking_width'] ?? 'normal');
		$defensiveWidth = (string) ($profile['defensive_width'] ?? 'normal');
		$mode = (string) ($profile['mode'] ?? 'planned');
		if ($tempo === 'high' && ($m['progress_events'] + $m['counter_events']) >= 3)
			$add('Taktik_Tempo_hoch', 5, array('progression' => $m['progress_events'], 'counters' => $m['counter_events']));
		if ($tempo === 'calm' && $m['passes'] >= 4 && $m['turnovers'] === 0)
			$add('Taktik_Tempo_ruhig', 5, array('passes' => $m['passes'], 'turnovers' => $m['turnovers']));
		if ($risk === 'safe' && $m['passes'] >= 4 && $m['turnovers'] === 0)
			$add('Taktik_Aufbau_sicher', 5, array('passes' => $m['passes']));
		if ($risk === 'risky' && $m['progress_events'] >= 3 && $m['turnovers'] <= 1)
			$add('Taktik_Aufbau_risiko_erfolg', 5, array('progression' => $m['progress_events']));
		if ($risk === 'risky' && $m['turnovers'] >= 2 && ($o['counter_events'] + $o['press_wins']) >= 1)
			$add('Taktik_Aufbau_risiko_fehlpass', 7, array('turnovers' => $m['turnovers'], 'opponent_breaks' => $o['counter_events']));
		if ($focus === 'left' && $m['left_events'] >= 3 && $m['left_events'] > $m['right_events'] && $m['progress_events'] >= 2)
			$add('Taktik_Ueberladung_links', 5, array('left_actions' => $m['left_events'], 'right_actions' => $m['right_events'], 'progression' => $m['progress_events']));
		if ($focus === 'right' && $m['right_events'] >= 3 && $m['right_events'] > $m['left_events'] && $m['progress_events'] >= 2)
			$add('Taktik_Ueberladung_rechts', 5, array('right_actions' => $m['right_events'], 'left_actions' => $m['left_events'], 'progression' => $m['progress_events']));
		if ($focus === 'center' && $m['central_events'] >= 3 && $m['progress_events'] >= 2)
			$add('Taktik_Zentrum_ueberladen', 5, array('central_actions' => $m['central_events'], 'progression' => $m['progress_events']));
		if ($m['zone_switches'] >= 1 && $m['wide_events'] >= 2)
			$add('Taktik_Seitenwechsel', 4, array('switches' => $m['zone_switches'], 'wide_actions' => $m['wide_events']));
		if ($attackWidth === 'wide' && $m['wide_events'] >= 3 && ($m['crosses'] + $m['final_third']) >= 2)
			$add('Taktik_Breite_angriff', 5, array('wide_actions' => $m['wide_events'], 'crosses' => $m['crosses']));
		if ($attackWidth === 'narrow' && $m['central_events'] >= 3 && $m['passes'] >= 3)
			$add('Taktik_Eng_angriff', 5, array('central_actions' => $m['central_events'], 'passes' => $m['passes']));
		if ($defensiveWidth === 'narrow' && $o['central_events'] >= 3 && $o['shots'] === 0)
			$add('Taktik_Defensiv_eng', 5, array('opponent_central_actions' => $o['central_events']));
		if ($defensiveWidth === 'wide' && $o['wide_events'] >= 3 && $o['crosses'] === 0)
			$add('Taktik_Defensiv_breit', 5, array('opponent_wide_actions' => $o['wide_events']));
		if ($mode === 'lead_control' && $m['passes'] >= 4 && $m['turnovers'] === 0)
			$add('Taktik_Kontrollieren', 6, array('passes' => $m['passes']));
		if ($mode === 'all_in' && ($m['final_third'] + $m['crosses'] + $m['shots']) >= 3)
			$add('Taktik_Alles_riskieren', 7, array('final_third' => $m['final_third'], 'crosses' => $m['crosses']));
		if ($mode === 'all_in' && $m['turnovers'] >= 1 && ($o['counter_events'] + $o['shots']) >= 2)
			$add('Taktik_Risiko_bestraft', 8, array('turnovers' => $m['turnovers'], 'opponent_breaks' => $o['counter_events'] + $o['shots']));
		return $c;
	}

	public static function historyMetrics(SimulationMatch $match, $teamId, $fromMinute, $editorial=false) {
		$m = array_fill_keys(array(
			'events','passes','long_passes','long_attempts','turnovers','interceptions','crosses',
			'shots','distance_shots','goals','offsides','possession_events','defensive_actions',
			'duels','one_vs_one','aborted','second_balls','corners','attacks','central_events',
			'wide_events','left_events','right_events','final_third','counter_events','depth_actions','zone_switches','press_events',
			'press_wins','high_press_wins','forced_long_balls','forced_backpasses','pressing_beaten',
			'progress_events','importance_sum'
		), 0);
		foreach ((array) $match->standardEventHistory as $event) {
			if ((int) ($event['minute'] ?? 0) < (int) $fromMinute) continue;
            // A failed pass belongs to the passer. Credit the recovery to the interceptor.
            if ($editorial && ($event['event_type']??'')==='pass_intercepted'
                && !empty($event['roles']['interceptor']['id'])
                && (int)($event['roles']['interceptor']['team_id']??0)===(int)$teamId
                && empty($event['flags']['ticker_v2_observation'])) $m['interceptions']++;
            if ((int) ($event['team_id'] ?? 0) !== (int) $teamId) continue;
			$type = (string) ($event['event_type'] ?? '');
			if ($type === StandardMatchEventType::TACTICAL_OBSERVATION) continue;
			$flags = isset($event['flags']) && is_array($event['flags']) ? $event['flags'] : array();
			if(!empty($flags['ticker_v2_observation']))continue;
			$m['events']++; $m['importance_sum'] += (int) ($event['importance'] ?? 0);
			if (in_array($type, array(StandardMatchEventType::PASS_COMPLETED, StandardMatchEventType::LONG_PASS_COMPLETED), true)) $m['passes']++;
			if ($type === StandardMatchEventType::LONG_PASS_COMPLETED) { $m['long_passes']++; $m['long_attempts']++; }
			if ($type === StandardMatchEventType::PASS_INTERCEPTED) {
				$m['turnovers']++;
				if ((string) ($flags['pass_kind'] ?? '') === 'long_ball') $m['long_attempts']++;
			}
			if ($type === StandardMatchEventType::CROSS) $m['crosses']++;
            if ($editorial && in_array($type,['pass_completed','long_pass_completed','pass_intercepted'],true)) {
                if (in_array($flags['assist_type']??'',['cross','cross_high','cross_low','overlap_cross','counter_cross','half_space_cross'],true))
                    $m['crosses']++;
                if (empty($flags['zone_switch']) && ($flags['goal_flavor']??'')!=='zone_switch'
                    && TickerV2ContentBinding::contextMatchesCategory($event,'Seitenwechsel')) $m['zone_switches']++;
                if ($type==='pass_intercepted' && ($flags['pass_kind']??'')!=='long_ball'
                    && ($flags['assist_type']??'')==='long_ball') $m['long_attempts']++;
            }
			if ($type === StandardMatchEventType::SHOT || $type === StandardMatchEventType::GOAL) $m['shots']++;
			if ($type === StandardMatchEventType::GOAL) $m['goals']++;
			if ($type === StandardMatchEventType::OFFSIDE) $m['offsides']++;
			if (in_array($type, array(StandardMatchEventType::BUILD_UP, StandardMatchEventType::POSSESSION), true)) $m['possession_events']++;
			if ($type === StandardMatchEventType::DEFENSIVE_ACTION) $m['defensive_actions']++;
			if (in_array($type, array(StandardMatchEventType::DUEL_BALL_WON, StandardMatchEventType::DRIBBLE_COMPLETED), true)) $m['duels']++;
			if ($type === StandardMatchEventType::ONE_VS_ONE) $m['one_vs_one']++;
			if ($type === StandardMatchEventType::ATTACK_ABORTED) $m['aborted']++;
			if ($type === StandardMatchEventType::SECOND_BALL) $m['second_balls']++;
			if ($type === StandardMatchEventType::CORNER) $m['corners']++;
			if ((!$editorial || $type!==StandardMatchEventType::PASS_INTERCEPTED) && in_array($type, array(StandardMatchEventType::PRESSING, StandardMatchEventType::PASS_INTERCEPTED, StandardMatchEventType::DUEL_BALL_WON), true)) $m['interceptions']++;
			if ((int) ($event['importance'] ?? 0) >= 45 || !empty($flags['progresses_attack'])) $m['attacks']++;
			$zone = strtoupper((string) ($event['zone'] ?? ''));
			if (strlen($zone) > 1 && substr($zone, 1, 1) === 'M') $m['central_events']++;
			if (strlen($zone) > 1 && in_array(substr($zone, 1, 1), array('L','R'), true)) {
				$m['wide_events']++;
				if (substr($zone, 1, 1) === 'L') $m['left_events']++;
				if (substr($zone, 1, 1) === 'R') $m['right_events']++;
			}
			if (substr($zone, 0, 1) === 'A') $m['final_third']++;
			if ((string) ($event['attack_type'] ?? '') === 'counter' || !empty($flags['counterattack'])) $m['counter_events']++;
			if (in_array((string) ($event['attack_type'] ?? ''), array('counter','long_ball'), true)
					|| $type === StandardMatchEventType::ONE_VS_ONE) $m['depth_actions']++;
			if ((string) ($flags['goal_flavor'] ?? '') === 'zone_switch' || !empty($flags['zone_switch'])) $m['zone_switches']++;
			$finish = (string) ($flags['finish_type'] ?? '');
			if ($finish === 'distance' || (float) ($flags['shot_distance'] ?? 0) >= 20 || ($editorial && in_array($type,['shot','goal'],true) && ($flags['shot_distance_m']??0)>=20)) $m['distance_shots']++;
			$scene = (string) ($flags['scene_category'] ?? '');
			if ($type === StandardMatchEventType::PRESSING || strpos($scene, 'Pressing_') === 0 || $scene === 'pressing_interception') $m['press_events']++;
			$isPressWin = $scene === 'pressing_interception' || $scene === 'Angriff_Ballgewinn_Eingeleitet';
			if ($isPressWin) $m['press_wins']++;
			if ($isPressWin && substr($zone, 0, 1) === 'A') $m['high_press_wins']++;
			if ($scene === 'Pressing_Langball_erzwungen') $m['forced_long_balls']++;
			if ($scene === 'Pressing_Rueckpass_erzwungen') $m['forced_backpasses']++;
			if ($scene === 'Pressing_ueberspielt') $m['pressing_beaten']++;
			if (!empty($flags['progresses_attack']) || substr($zone, 0, 1) === 'A') $m['progress_events']++;
		}
		return $m;
	}

	private static function evaluatePendingChange(SimulationMatch $match, SimulationTeam $team, SimulationTeam $opponent) {
		$teamId = (int) $team->id;
		if (empty($match->tacticalObservationChangeSnapshots[$teamId])) return null;
		$snapshot = $match->tacticalObservationChangeSnapshots[$teamId];
		if ((int) $match->minute - (int) $snapshot['minute'] < 6) return null;
		$nowTeam = self::historyMetrics($match, $teamId, 0);
		$nowOpponent = self::historyMetrics($match, (int) $opponent->id, 0);
		$t = self::metricDelta($nowTeam, (array) $snapshot['team_metrics']);
		$o = self::metricDelta($nowOpponent, (array) $snapshot['opponent_metrics']);
		$goalDelta = (int) $team->getGoals() - (int) $snapshot['team_goals'];
		$oppGoalDelta = (int) $opponent->getGoals() - (int) $snapshot['opponent_goals'];
		$score = $goalDelta * 7 + $t['shots'] * 2 + $t['final_third'] + $t['press_wins'] * 2
			- $t['turnovers'] * 1.5 - $oppGoalDelta * 7 - $o['shots'] * 1.5 - $o['final_third'] * 0.5;
		unset($match->tacticalObservationChangeSnapshots[$teamId]);
		$category = $score >= 4 ? 'Taktikaenderung_Wirkung_positiv'
			: ($score <= -3 ? 'Taktikaenderung_Wirkung_negativ' : 'Taktikaenderung_Wirkung_neutral');
		return array('category' => $category, 'weight' => 100,
			'evidence' => array('evaluation_minutes' => (int) $match->minute - (int) $snapshot['minute'],
				'effect_score' => round($score, 2), 'team_delta' => $t, 'opponent_delta' => $o));
	}

	private static function metricDelta(array $now, array $before) {
		$out = array();
		foreach ($now as $key => $value) $out[$key] = (int) $value - (int) ($before[$key] ?? 0);
		return $out;
	}

	private static function structure(SimulationTeam $team) {
		if (!class_exists('TacticalSystemService', false)) {
			$file = __DIR__ . '/TacticalSystemService.class.php';
			if (is_file($file)) require_once $file;
		}
		if (class_exists('TacticalSystemService', false)) return TacticalSystemService::getTeamFormationStructure($team);
		return array('width'=>6,'central_density'=>6,'box_occupation'=>6,'rest_defense'=>6,
			'counter_potential'=>6,'pressing_structure'=>6,'buildup_stability'=>6,'wing_protection'=>6);
	}

	private static function largestStructureDelta(array $a, array $b) {
		$largest = 0;
		foreach ($a as $key => $value) $largest = max($largest, abs((int) $value - (int) ($b[$key] ?? 0)));
		return $largest;
	}

	private static function weightedChoice(SimulationMatch $match, array $candidates) {
		$total = 0;
		foreach ($candidates as $candidate) $total += max(1, (int) ($candidate['weight'] ?? 1));
		$roll = EditorialRandom::number($match, 1, max(1, $total));
		$cursor = 0;
		foreach ($candidates as $candidate) {
			$cursor += max(1, (int) ($candidate['weight'] ?? 1));
			if ($roll <= $cursor) return $candidate;
		}
		return end($candidates);
	}

	private static function priorityCandidate(SimulationMatch $match, $teamId, array $candidates) {
		$priorityCategories = array(
			'Taktik_Konter_keine_Raeume' => true,
			'Taktik_Pressing_Kraefte_lassen_nach' => true,
		);
		foreach ($candidates as $candidate) {
			$category = (string) ($candidate['category'] ?? '');
			if ($category === '' || empty($priorityCategories[$category])) {
				continue;
			}
			$key = $category . '#' . (int) $teamId;
			if (!empty($match->tacticalObservationCategoryCounts[$key])) {
				continue;
			}
			if ($category === 'Taktik_Pressing_Kraefte_lassen_nach'
					&& EditorialRandom::number($match, 1, 100) > 8) {
				continue;
			}
			return $candidate;
		}
		return null;
	}

	private static function captureAttackState(SimulationMatch $match) {
		return array(
			'standardCurrentAttackId' => $match->standardCurrentAttackId,
			'standardCurrentAttackTeamId' => $match->standardCurrentAttackTeamId,
			'standardCurrentSceneId' => $match->standardCurrentSceneId,
			'standardCurrentAttackStartReason' => $match->standardCurrentAttackStartReason,
			'standardAttackEvents' => $match->standardAttackEvents,
			'standardCurrentEvent' => $match->standardCurrentEvent,
			'standardCurrentPhase' => $match->standardCurrentPhase,
			'standardPhaseLastMinute' => $match->standardPhaseLastMinute,
		);
	}

	private static function configInt($key, $default) {
		return function_exists('getConfig') ? (int) getConfig($key, (string) $default) : (int) $default;
	}
}

?>
