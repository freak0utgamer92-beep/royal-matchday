<?php

/**
 * Statistical target corridors for long-running match-engine diagnostics.
 *
 * These values never influence an individual match. They only classify data
 * that has already been produced by a mass simulation.
 */
class MatchEngineCalibrationService {

    public static function journalGoalMix(DbConnection $db): array {
        $rows = $db->executeQuery("SELECT E.match_id,E.attack_id,E.team_id,E.event_id,E.event_type,E.attack_type,E.context_json
            FROM standard_match_event E
            INNER JOIN (SELECT id FROM spiel WHERE berechnet='1' ORDER BY datum DESC,id DESC LIMIT 200) recent
                ON recent.id=E.match_id
            WHERE E.event_type='goal'
                OR (E.event_type IN ('penalty','free_kick','indirect_free_kick','corner','throw_in') AND E.outcome='goal')
            ORDER BY E.match_id,E.event_id");
        $goals = $special = [];
        $standard = 0;
        try {
            foreach ($rows as $row) {
                $event = MatchEventContextCodec::decode($row['context_json']);
                $flags = $event['flags'] ?? [];
                if (!empty($flags['penalty_shootout'])) continue;
                $attack = (int)$row['attack_id'] > 0 ? $row['attack_id'] : 'event-'.$row['event_id'];
                $key = $row['match_id'].':'.$attack.':'.$row['team_id'];
                if ($row['event_type']!=='goal') {
                    $special[$key] = true;
                    continue;
                }
                $goals[$key] = ($goals[$key]??0)+1;
                $origin = $flags['origin_event_type'] ?? $flags['restart_type'] ?? '';
                if ($row['attack_type']==='set_piece' ||
                    in_array($origin,['corner','free_kick','direct_free_kick','indirect_free_kick','penalty','throw_in'],true)) $standard++;
            }
        } finally {
            $rows->free();
        }
        $onlySpecial = count(array_diff_key($special,$goals));
        return ['standard'=>$standard+$onlySpecial,'goals'=>array_sum($goals)+$onlySpecial];
    }

	public static function targets() {
		return array(
			'goals_per_match' => self::target('Grundwerte', 'Tore pro Spiel', 2.60, 2.85, 3.10, 'pro Spiel'),
			'shots_per_match' => self::target('Grundwerte', 'Schuesse beider Teams', 22.0, 26.0, 30.0, 'pro Spiel'),
			'shots_on_target_per_match' => self::target('Grundwerte', 'Schuesse aufs Tor', 7.0, 9.0, 11.0, 'pro Spiel'),
			'yellow_cards_per_match' => self::target('Grundwerte', 'Gelbe Karten', 3.0, 4.0, 5.0, 'pro Spiel'),
			'red_cards_per_match' => self::target('Grundwerte', 'Rote Karten', 0.10, 0.15, 0.20, 'pro Spiel'),
			'ticker_messages_per_match' => self::target('Grundwerte', 'Sichtbare Tickermeldungen', 55.0, 70.0, 85.0, 'pro Spiel'),
			'team_zero_shots_pct' => self::target('Stille Phasen', 'Team ohne Torschuss', 0.0, 1.0, 2.0, '% der Teamspiele'),
			'team_zero_shots_on_target_pct' => self::target('Stille Phasen', 'Team ohne Schuss aufs Tor', 5.0, 10.0, 15.0, '% der Teamspiele'),
			'team_zero_corners_pct' => self::target('Stille Phasen', 'Team ohne Ecke', 5.0, 8.5, 12.0, '% der Teamspiele'),
			'team_zero_fouls_pct' => self::target('Stille Phasen', 'Team ohne Foul', 1.0, 3.0, 5.0, '% der Teamspiele'),
			'match_zero_cards_pct' => self::target('Stille Phasen', 'Spiel ohne Karte', 10.0, 15.0, 20.0, '% aller Spiele'),
			'quiet_comments_per_match' => self::target('Stille Phasen', 'Ruhephasen-Kommentare', 0.0, 1.2, 3.0, 'pro Spiel'),
			'phase_comments_per_match' => self::target('Stille Phasen', 'Alle Spielphasen-Kommentare', 0.5, 2.0, 5.0, 'pro Spiel'),

			'open_play_goals_pct' => self::target('Torentstehung', 'Open-Play-Tore', 74.0, 78.0, 82.0, '% aller Tore'),
			'set_piece_goals_pct' => self::target('Torentstehung', 'Standardtore inkl. Elfmeter', 18.0, 22.0, 26.0, '% aller Tore'),
			'corner_goals_pct' => self::target('Torentstehung', 'Tore nach Ecke', 7.0, 9.5, 12.0, '% aller Tore'),
			'indirect_free_kick_goals_pct' => self::target('Torentstehung', 'Indirekte Freistosstore', 3.0, 4.5, 6.0, '% aller Tore'),
			'direct_free_kick_goals_pct' => self::target('Torentstehung', 'Direkte Freistosstore', 1.0, 2.0, 3.0, '% aller Tore'),
			'penalty_goals_pct' => self::target('Torentstehung', 'Elfmetertore', 5.0, 7.0, 9.0, '% aller Tore'),
			'throw_in_goals_pct' => self::target('Torentstehung', 'Einwurf-/sonstige Standardtore', 0.3, 1.0, 2.0, '% aller Tore'),
			'counter_goals_pct' => self::target('Torentstehung', 'Echte Kontertore', 8.0, 12.0, 16.0, '% aller Tore'),
			'high_cross_goals_pct' => self::target('Torentstehung', 'Klassische hohe Flanke', 8.0, 11.0, 14.0, '% aller Tore'),
			'low_cross_goals_pct' => self::target('Torentstehung', 'Flache/scharfe Hereingabe', 5.0, 7.5, 10.0, '% aller Tore'),
			'cutback_goals_pct' => self::target('Torentstehung', 'Cutback/Rueckpass', 6.0, 9.0, 12.0, '% aller Tore'),
			'wing_preparation_goals_pct' => self::target('Torentstehung', 'Fluegelvorbereitung insgesamt', 20.0, 26.0, 32.0, '% aller Tore'),
			'rebound_goals_pct' => self::target('Torentstehung', 'Abprallertore', 4.0, 6.0, 8.0, '% aller Tore'),
			'own_goals_pct' => self::target('Torentstehung', 'Eigentore', 1.5, 2.2, 3.0, '% aller Tore'),
			'defensive_error_goals_pct' => self::target('Torentstehung', 'Klare Abwehrfehler', 3.0, 5.0, 7.0, '% aller Tore'),
			'keeper_error_goals_pct' => self::target('Torentstehung', 'Torwart-/Stellungsfehler', 2.0, 4.0, 6.0, '% aller Tore'),
			'open_play_left_pct' => self::target('Angriffsweg', 'Open Play ueber links', 25.0, 29.5, 34.0, '% Open-Play-Tore'),
			'open_play_centre_pct' => self::target('Angriffsweg', 'Open Play durchs Zentrum', 32.0, 37.0, 42.0, '% Open-Play-Tore'),
			'open_play_right_pct' => self::target('Angriffsweg', 'Open Play ueber rechts', 25.0, 29.5, 34.0, '% Open-Play-Tore'),

			'inside_box_goals_pct' => self::target('Abschluss', 'Tore innerhalb des Strafraums', 85.0, 88.0, 91.0, '% aller Tore'),
			'outside_box_goals_pct' => self::target('Abschluss', 'Tore ausserhalb des Strafraums', 9.0, 12.0, 15.0, '% aller Tore'),
			'six_yard_box_goals_pct' => self::target('Abschluss', 'Tore im Fuenfmeterraum', 18.0, 22.5, 27.0, '% aller Tore'),
			'penalty_area_goals_pct' => self::target('Abschluss', 'Tore im uebrigen Strafraum', 58.0, 62.5, 67.0, '% aller Tore'),
			'goals_after_75_pct' => self::target('Abschluss', 'Tore nach Minute 75', 18.0, 23.0, 28.0, '% aller Tore'),
			'corner_conversion_pct' => self::target('Abschluss', 'Ecke wird in erster Angriffsphase zum Tor', 2.5, 3.5, 4.5, '% aller Ecken'),
			'penalty_conversion_pct' => self::target('Abschluss', 'Elfmeter verwandelt', 74.0, 77.0, 80.0, '% aller Elfmeter'),
			'header_goals_pct' => self::target('Abschluss', 'Kopfballtore', 15.0, 18.5, 22.0, '% aller Tore'),
			'volley_goals_pct' => self::target('Abschluss', 'Volley/Halbvolley', 4.0, 6.0, 8.0, '% aller Tore'),
			'lob_goals_pct' => self::target('Abschluss', 'Lupfer', 1.0, 2.0, 3.0, '% aller Tore'),
			'outside_foot_goals_pct' => self::target('Abschluss', 'Aussenristtore', 0.8, 1.5, 2.5, '% aller Tore'),
			'backheel_goals_pct' => self::target('Abschluss', 'Hackentore', 0.2, 0.5, 0.8, '% aller Tore'),
			'no_look_goals_pct' => self::target('Abschluss', 'No-Look-Tore', 0.1, 0.3, 0.6, '% aller Tore'),
			'bicycle_kick_goals_pct' => self::target('Abschluss', 'Fallrueckziehertore', 0.05, 0.12, 0.25, '% aller Tore'),
			'side_volley_goals_pct' => self::target('Abschluss', 'Seitfallziehertore', 0.1, 0.22, 0.4, '% aller Tore'),
			'own_half_goals_pct' => self::target('Abschluss', 'Tore aus eigener Haelfte', 0.0, 0.02, 0.05, '% aller Tore'),

			'scorer_st_ms_pct' => self::target('Torschuetzen', 'ST/MS', 35.0, 40.0, 45.0, '% Open-Play-Tore'),
			'scorer_la_ra_pct' => self::target('Torschuetzen', 'LA/RA', 20.0, 25.0, 30.0, '% Open-Play-Tore'),
			'scorer_om_hs_pct' => self::target('Torschuetzen', 'OM/HS', 10.0, 13.5, 17.0, '% Open-Play-Tore'),
			'scorer_zm_pct' => self::target('Torschuetzen', 'ZM', 7.0, 9.5, 12.0, '% Open-Play-Tore'),
			'scorer_dm_pct' => self::target('Torschuetzen', 'DM', 2.0, 3.5, 5.0, '% Open-Play-Tore'),
			'scorer_fullback_pct' => self::target('Torschuetzen', 'LV/RV/Wingbacks', 3.0, 5.0, 7.0, '% Open-Play-Tore'),
			'scorer_iv_pct' => self::target('Torschuetzen', 'IV', 3.0, 5.0, 7.0, '% Open-Play-Tore'),

			'assist_winger_pct' => self::target('Vorlagen', 'LA/RA', 28.0, 34.0, 40.0, '% Open-Play-Assists'),
			'assist_om_hs_pct' => self::target('Vorlagen', 'OM/HS', 15.0, 18.5, 22.0, '% Open-Play-Assists'),
			'assist_zm_pct' => self::target('Vorlagen', 'ZM', 12.0, 15.5, 19.0, '% Open-Play-Assists'),
			'assist_fullback_pct' => self::target('Vorlagen', 'LV/RV/Wingbacks', 13.0, 17.0, 21.0, '% Open-Play-Assists'),
			'assist_st_pct' => self::target('Vorlagen', 'ST', 8.0, 11.5, 15.0, '% Open-Play-Assists'),
			'assist_dm_pct' => self::target('Vorlagen', 'DM', 3.0, 5.0, 7.0, '% Open-Play-Assists'),
			'assist_iv_pct' => self::target('Vorlagen', 'IV', 1.0, 2.5, 4.0, '% Open-Play-Assists'),
			'assist_goalkeeper_pct' => self::target('Vorlagen', 'Torwart', 0.1, 0.5, 1.0, '% Open-Play-Assists'),

			'var_visible_per_match' => self::target('VAR', 'Sichtbare VAR-Pruefungen', 0.20, 0.27, 0.35, 'pro Spiel'),
			'var_matches_pct' => self::target('VAR', 'Spiele mit mindestens einer sichtbaren Pruefung', 18.0, 24.0, 30.0, '% aller Spiele'),
			'var_multiple_matches_pct' => self::target('VAR', 'Spiele mit mehreren sichtbaren Pruefungen', 3.0, 5.0, 8.0, '% aller Spiele'),
			'var_confirmed_pct' => self::target('VAR', 'Feldentscheidung bestaetigt', 45.0, 52.0, 60.0, '% sichtbarer Pruefungen'),
			'var_changed_pct' => self::target('VAR', 'Feldentscheidung geaendert', 40.0, 48.0, 55.0, '% sichtbarer Pruefungen'),
			'var_goal_cases_pct' => self::target('VAR', 'Torpruefungen', 50.0, 57.5, 65.0, '% sichtbarer Pruefungen'),
			'var_penalty_cases_pct' => self::target('VAR', 'Elfmeterpruefungen', 25.0, 30.0, 35.0, '% sichtbarer Pruefungen'),
			'var_red_cases_pct' => self::target('VAR', 'Pruefungen direkter Roter Karten', 8.0, 11.5, 15.0, '% sichtbarer Pruefungen'),
			'var_goal_offside_pct' => self::target('VAR', 'Abseits unter Torpruefungen', 45.0, 52.5, 60.0, '% der Torpruefungen'),
			'var_goal_handball_pct' => self::target('VAR', 'Handspiel unter Torpruefungen', 10.0, 15.0, 20.0, '% der Torpruefungen'),
			'valid_goals_var_confirmed_pct' => self::target('VAR', 'Gueltige Tore mit sichtbarer VAR-Bestaetigung', 2.0, 3.5, 5.0, '% aller gueltigen Tore'),
			'penalties_after_var_pct' => self::target('VAR', 'Elfmeter nach entscheidendem VAR', 15.0, 20.0, 25.0, '% aller Elfmeter'),
			'glt_goal_pct' => self::target('Torlinientechnik', 'Durch Technik bestaetigte Tore', 0.20, 0.40, 0.60, '% aller gueltigen Tore'),
			'glt_no_goal_on_target_pct' => self::target('Torlinientechnik', 'Durch Technik bestaetigte Nicht-Tore', 0.15, 0.30, 0.50, '% aller Schuesse aufs Tor'),
		);
	}

	public static function evaluate(array $metrics) {
		$evaluated = array();
		foreach (self::targets() as $key => $target) {
			$value = array_key_exists($key, $metrics) && is_numeric($metrics[$key])
				? (float) $metrics[$key] : null;
			$status = 'missing';
			if ($value !== null) {
				$status = $value < $target['min'] ? 'low' : ($value > $target['max'] ? 'high' : 'ok');
			}
			$evaluated[$key] = array_merge($target, array('value' => $value, 'status' => $status));
		}
		return $evaluated;
	}

	private static function target($group, $label, $min, $ideal, $max, $unit) {
		return array(
			'group' => (string) $group,
			'label' => (string) $label,
			'min' => (float) $min,
			'ideal' => (float) $ideal,
			'max' => (float) $max,
			'unit' => (string) $unit,
		);
	}
}
