<?php
/******************************************************
 * Öffentliche Schiedsrichter-Liste: Land → Liga → beste zuerst.
 ******************************************************/

class RefereeDirectoryService {

	/**
	 * @return array{enabled:bool,blocks:array<int,array{nation:string,league:string,rows:array<int,array<string,mixed>>}>}
	 */
	public static function getGroupedForWebsite(DbConnection $db, I18n $i18n) {
		if (!class_exists('RefereeDataService') || !RefereeDataService::isEnabled()) {
			return array('enabled' => FALSE, 'blocks' => array());
		}
		RefereeDataService::ensureSchema($db);
		$optionalColumns = array(
			'home_region' => "'' AS home_region",
			'national_status' => "'active' AS national_status",
			'international_category' => "'none' AS international_category",
			'international_since' => '0 AS international_since',
			'international_experience' => '0 AS international_experience',
			'min_rest_days' => '2 AS min_rest_days',
			'max_season_matches' => '40 AS max_season_matches',
			'available_national' => '1 AS available_national',
			'available_international' => '1 AS available_international',
			'available_cup' => '1 AS available_cup',
		);
		foreach ($optionalColumns as $column => $fallback) {
			$optionalColumns[$column] = self::hasRefereeColumn($db, $column)
				? 'R.' . $column
				: $fallback;
		}
		$nationalStatusWhere = self::hasRefereeColumn($db, 'national_status')
			? " AND R.national_status = 'active'"
			: '';

		$sql = 'SELECT R.id AS referee_id, R.name AS referee_name, R.career_level, R.matches_total,'
			. ' R.is_real,R.base_rating,R.top_match_suitability,R.derby_suitability,R.style_short_profile,'
			. ' R.nation, R.picture, R.age, R.attr_strenge, R.attr_kulanz, R.attr_laufstaerke,'
			. ' R.attr_autoritaet, R.attr_erfahrung_spiele, R.attr_stressresistenz,'
			. ' R.attr_var_kompetenz, R.attr_fairness, R.attr_entscheidungsqualitaet,'
			. ' ' . $optionalColumns['home_region'] . ',' . $optionalColumns['national_status'] . ',R.international_allowed,R.international_prestige,'
			. ' ' . $optionalColumns['international_category'] . ',' . $optionalColumns['international_since'] . ',' . $optionalColumns['international_experience'] . ','
			. ' ' . $optionalColumns['min_rest_days'] . ',' . $optionalColumns['max_season_matches'] . ',' . $optionalColumns['available_national'] . ',' . $optionalColumns['available_international'] . ',' . $optionalColumns['available_cup'] . ','
			. ' L.id AS league_id, L.name AS league_name, L.land AS league_land,L.logo AS league_logo,'
			. ' RS.avg_rating AS avg_rating,COALESCE(RS.rated_matches,0) AS rated_matches'
			. ' FROM referee R'
			. ' INNER JOIN liga L ON L.id = R.liga_id'
			. ' LEFT JOIN (SELECT referee_id,AVG(rating) AS avg_rating,COUNT(*) AS rated_matches'
			. ' FROM referee_match_rating GROUP BY referee_id) RS ON RS.referee_id = R.id'
			. " WHERE R.active = 1" . $nationalStatusWhere . " AND COALESCE(L.visibility_mode,'active') = 'active'"
			. ' ORDER BY L.land ASC, L.name ASC,'
			. ' COALESCE(RS.avg_rating,0) DESC,'
			. ' FIELD(R.career_level,\'A\',\'B\',\'C\',\'D\') ASC,'
			. ' R.name ASC';

		$r = @$db->connection->query($sql);
		if (!$r) {
			return array('enabled' => TRUE, 'blocks' => array());
		}

		$unknownLand = $i18n->getMessage('referee_directory_nation_other');

		$blocks = array();
		$lastLand = null;
		$lastLeague = null;
		$idx = -1;

		while ($row = $r->fetch_array()) {
			$land = trim((string) $row['league_land']);
			if (!strlen($land)) {
				$land = $unknownLand;
			}
			$league = (string) $row['league_name'];
			if ($land !== $lastLand || $league !== $lastLeague) {
				$blocks[] = array(
					'league_land' => $land,
					'league' => $league,
					'league_logo' => (string) ($row['league_logo'] ?? ''),
					'rows' => array(),
				);
				$idx++;
				$lastLand = $land;
				$lastLeague = $league;
			}
			$avg = $row['avg_rating'];
			$blocks[$idx]['rows'][] = array(
				'referee_id' => (int) $row['referee_id'],
				'referee_name' => $row['referee_name'],
				'career_level' => $row['career_level'],
				'matches_total' => (int) $row['matches_total'],
				'rated_matches' => (int) $row['rated_matches'],
				'avg_rating' => ($avg !== null && strlen((string) $avg)) ? round((float) $avg, 2) : null,
				'league_id' => (int) ($row['league_id'] ?? 0),
				'league_logo' => (string) ($row['league_logo'] ?? ''),
				'nation' => (string) ($row['nation'] ?? ''),
				'picture' => (string) ($row['picture'] ?? ''),
				'age' => (int) ($row['age'] ?? 0),
				'attr_strenge' => (int) ($row['attr_strenge'] ?? 50),
				'attr_kulanz' => (int) ($row['attr_kulanz'] ?? 50),
				'attr_laufstaerke' => (int) ($row['attr_laufstaerke'] ?? 50),
				'attr_autoritaet' => (int) ($row['attr_autoritaet'] ?? 50),
				'attr_erfahrung_spiele' => (int) ($row['attr_erfahrung_spiele'] ?? 0),
				'attr_stressresistenz' => (int) ($row['attr_stressresistenz'] ?? 50),
				'attr_var_kompetenz' => (int) ($row['attr_var_kompetenz'] ?? 50),
				'attr_fairness' => (int) ($row['attr_fairness'] ?? 50),
				'attr_entscheidungsqualitaet' => (int) ($row['attr_entscheidungsqualitaet'] ?? 50),
				'international_allowed' => (int) ($row['international_allowed'] ?? 0),
				'international_prestige' => (int) ($row['international_prestige'] ?? 0),
				'international_category' => (string) ($row['international_category'] ?? 'none'),
				'international_since' => (int) ($row['international_since'] ?? 0),
				'international_experience' => (int) ($row['international_experience'] ?? 0),
				'home_region' => (string) ($row['home_region'] ?? ''),
				'national_status' => (string) ($row['national_status'] ?? 'active'),
				'min_rest_days' => (int) ($row['min_rest_days'] ?? 2),
				'max_season_matches' => (int) ($row['max_season_matches'] ?? 40),
				'available_national' => (int) ($row['available_national'] ?? 1),
				'available_international' => (int) ($row['available_international'] ?? 1),
				'available_cup' => (int) ($row['available_cup'] ?? 1),
				'is_real' => (int) ($row['is_real'] ?? 0),
				'base_rating' => (float) ($row['base_rating'] ?? 6.0),
				'top_match_suitability' => (string) ($row['top_match_suitability'] ?? 'medium'),
				'derby_suitability' => (string) ($row['derby_suitability'] ?? 'medium'),
				'style_short_profile' => (string) ($row['style_short_profile'] ?? ''),
			);
		}
		$r->free();

		return array('enabled' => TRUE, 'blocks' => $blocks);
	}

	private static function hasRefereeColumn(DbConnection $db, $column) {
		$column = $db->connection->real_escape_string((string) $column);
		$result = @$db->connection->query("SHOW COLUMNS FROM `referee` LIKE '" . $column . "'");
		$exists = (bool) ($result && $result->num_rows > 0);
		if ($result) {
			$result->free();
		}
		return $exists;
	}
}
