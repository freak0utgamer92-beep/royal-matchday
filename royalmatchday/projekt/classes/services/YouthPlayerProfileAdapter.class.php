<?php

/**
 * Maps youthplayer rows to the pro profile view shape (player.* keys) for shared Twig partials.
 */
class YouthPlayerProfileAdapter {

	/**
	 * @param array<string,mixed> $youth Raw youthplayer row (+ enriched fields from YouthPlayersDataService)
	 * @param array<string,mixed> $extras team_name, team_logo, nationality_filename, salary_season, marketvalue, position_slug
	 * @return array<string,mixed>
	 */
	public static function toProfilePlayer(array $youth, array $extras = array()) {
		$positionSlug = isset($extras['position_slug']) ? (string) $extras['position_slug'] : 'striker';
		if ($positionSlug === '' && class_exists('PlayersDataService')) {
			$dbPos = isset($youth['position']) ? (string) $youth['position'] : 'Mittelfeld';
			$positionSlug = PlayersDataService::_convertPosition($dbPos);
		}

		$portrait = trim((string) ($youth['portrait_url'] ?? ''));
		$picture = '';
		if ($portrait !== '' && strpos($portrait, '/uploads/player/') !== false) {
			$parts = explode('/uploads/player/', $portrait, 2);
			$picture = isset($parts[1]) ? basename($parts[1]) : '';
		}

		$strength = (float) ($youth['strength'] ?? 0);
		if ($strength < 1 && class_exists('YouthPlayersDataService')) {
			$strength = YouthPlayersDataService::resolveYouthStrengthFromDerived($youth);
		}
		$age = (int) ($youth['age'] ?? 0);
		if ($age < 1 && class_exists('YouthPlayersDataService')) {
			$age = YouthPlayersDataService::ageFromBirthdayField(isset($youth['geburtstag']) ? (string) $youth['geburtstag'] : '');
		}
		$freshness = (int) ($youth['w_frische'] ?? 0);
		if ($freshness < 1) {
			$freshness = (int) getConfig('youth_professionalmove_freshness', 100);
		}
		$satisfaction = (int) ($youth['w_zufriedenheit'] ?? 0);
		if ($satisfaction < 1) {
			$satisfaction = (int) getConfig('youth_professionalmove_satisfaction', 100);
		}
		$confidence = (int) ($youth['w_selbstvertrauen'] ?? 50);
		$marketValue = (int) ($extras['marketvalue'] ?? ($youth['marketvalue'] ?? ($youth['marktwert'] ?? 0)));
		if (class_exists('YouthPlayersDataService')) {
			$marketValue = YouthPlayersDataService::roundMarketValueForDisplay($marketValue);
		}
		$potenzial = (float) ($youth['potenzial'] ?? 0);
		$potenzialBandMin = (float) ($youth['potenzial_band_min'] ?? 0);
		$potenzialBandMax = (float) ($youth['potenzial_band_max'] ?? 0);
		if ($potenzialBandMin < $strength || $potenzialBandMax < $strength || $potenzialBandMax < $potenzialBandMin) {
			$potenzialBandMin = max(1, $strength);
			$potenzialBandMax = min(100, max($potenzialBandMin + 4, $strength + 8));
		}
		if ($potenzial < $potenzialBandMin || $potenzial > $potenzialBandMax) {
			$potenzial = min($potenzialBandMax, max($potenzialBandMin, $potenzial));
		}

		$mapped = array(
			'player_id' => (int) ($youth['id'] ?? 0),
			'player_firstname' => (string) ($youth['firstname'] ?? ''),
			'player_lastname' => (string) ($youth['lastname'] ?? ''),
			'player_pseudonym' => '',
			'player_identity_full_name' => (string) ($youth['identity_full_name'] ?? ''),
			'player_picture' => $picture,
			'portrait_url' => $portrait,
			'player_position' => $positionSlug,
			'player_position_main' => (string) ($youth['position_main'] ?? ''),
			'player_position_second' => (string) ($youth['position_second'] ?? ''),
			'player_position_third' => (string) ($youth['position_third'] ?? ''),
			'player_nationality_filename' => (string) ($extras['nationality_filename'] ?? ''),
			'player_nationality' => (string) ($youth['nation'] ?? ''),
			'player_age' => $age,
			'player_groesse' => (int) ($youth['groesse'] ?? 0),
			'player_starker_fuss' => (string) ($youth['starker_fuss'] ?? ''),
			'team_id' => (int) ($youth['team_id'] ?? 0),
			'team_name' => (string) ($extras['team_name'] ?? ''),
			'player_marketvalue' => $marketValue,
			'player_contract_matches' => 0,
			'player_contract_salary' => (int) ($extras['salary_season'] ?? ($strength * (int) getConfig('youth_salary_per_strength', 50))),
			'player_contract_goalbonus' => 0,
			'player_contract_release_clause' => (int) ($youth['transfer_fee'] ?? 0),
			'player_strength' => $strength,
			'player_potenzial' => $potenzial,
			'player_potenzial_band_min' => $potenzialBandMin,
			'player_potenzial_band_max' => $potenzialBandMax,
			'player_potenzial_trend' => (int) ($youth['potenzial_trend'] ?? 0),
			'player_potenzial_trait' => (string) ($youth['potenzial_trait'] ?? ''),
			'player_form_rating' => (float) ($youth['form_rating'] ?? 0),
			'player_talent_factor' => (float) ($youth['talent_factor'] ?? 1),
			'player_development_rate' => (int) ($youth['development_rate'] ?? 100),
			'player_strength_freshness' => max(1, min(100, $freshness)),
			'player_strength_satisfaction' => max(1, min(100, $satisfaction)),
			'player_self_confidence' => max(1, min(100, $confidence)),
			'player_confidence_effective' => max(1, min(100, $confidence)),
			'player_confidence_effects_rows' => array(),
			'player_matches_injured' => (int) ($youth['verletzt'] ?? 0),
			'player_matches_blocked' => 0,
			'player_matches_blocked_cups' => 0,
			'player_matches_blocked_nationalteam' => 0,
			'player_transfermarket' => ((int) ($youth['transfer_fee'] ?? 0) > 0) ? 1 : 0,
			'player_unsellable' => 0,
			'lending_owner_id' => 0,
			'lending_fee' => 0,
			'lending_matches' => 0,
			'player_language_mother' => (string) ($youth['language_mother'] ?? ''),
			'player_language_foreign1' => (string) ($youth['language_foreign1'] ?? ''),
			'player_language_foreign1_level' => (int) ($youth['language_foreign1_level'] ?? 0),
			'player_language_foreign2' => (string) ($youth['language_foreign2'] ?? ''),
			'player_language_foreign2_level' => (int) ($youth['language_foreign2_level'] ?? 0),
			'player_language_foreign3' => (string) ($youth['language_foreign3'] ?? ''),
			'player_language_foreign3_level' => (int) ($youth['language_foreign3_level'] ?? 0),
			'player_language_foreign4' => (string) ($youth['language_foreign4'] ?? ''),
			'player_language_foreign4_level' => (int) ($youth['language_foreign4_level'] ?? 0),
			'player_language_foreign5' => (string) ($youth['language_foreign5'] ?? ''),
			'player_language_foreign5_level' => (int) ($youth['language_foreign5_level'] ?? 0),
			'language_course_slot' => (int) ($youth['language_course_slot'] ?? 0),
			'language_course_weeks_remaining' => (int) ($youth['language_course_weeks_remaining'] ?? 0),
			'language_course_weeks_total' => (int) ($youth['language_course_weeks_total'] ?? 0),
			'language_course_months_total' => (int) ($youth['language_course_months_total'] ?? 0),
			'language_course_months_remaining' => (int) ($youth['language_course_months_remaining'] ?? 0),
			'language_course_months_done' => (int) ($youth['language_course_months_done'] ?? 0),
			'player_language_course_slot' => (int) ($youth['language_course_slot'] ?? 0),
			'player_language_course_weeks_remaining' => (int) ($youth['language_course_weeks_remaining'] ?? 0),
			'player_language_course_weeks_total' => (int) ($youth['language_course_weeks_total'] ?? 0),
			'player_language_course_months_total' => (int) ($youth['language_course_months_total'] ?? 0),
			'player_language_course_months_remaining' => (int) ($youth['language_course_months_remaining'] ?? 0),
			'player_language_course_months_done' => (int) ($youth['language_course_months_done'] ?? 0),
			'player_standard_corner' => (int) ($youth['standard_corner'] ?? 50),
			'player_standard_freekick' => (int) ($youth['standard_freekick'] ?? 50),
			'player_standard_penalty' => (int) ($youth['standard_penalty'] ?? 50),
			'player_attribute_rows' => isset($youth['player_attribute_rows']) ? $youth['player_attribute_rows'] : array(),
			'player_global_attribute_categories' => isset($youth['player_global_attribute_categories']) ? $youth['player_global_attribute_categories'] : array(),
			'player_playstyles' => isset($youth['player_playstyles']) ? $youth['player_playstyles'] : array(),
			'is_youth_profile' => true,
		);

		return array_merge($youth, $mapped);
	}
}
