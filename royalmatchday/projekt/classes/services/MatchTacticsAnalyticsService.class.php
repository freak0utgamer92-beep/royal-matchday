<?php

/** Read-only analysis of tactics that were actually stored by WebSoccer matches. */
class MatchTacticsAnalyticsService {

	private static function columns(DbConnection $db, $table) {
		$columns = array();
		$result = @$db->connection->query('SHOW COLUMNS FROM `' . $db->connection->real_escape_string($table) . '`');
		if ($result) {
			while ($row = $result->fetch_array()) $columns[(string) $row['Field']] = true;
			$result->free();
		}
		return $columns;
	}

	private static function add(&$bucket, $key, $goalsFor, $goalsAgainst) {
		$key = strlen(trim((string) $key)) ? trim((string) $key) : 'Unbekannt / nicht gespeichert';
		if (!isset($bucket[$key])) {
			$bucket[$key] = array('team_matches'=>0,'goals_for'=>0,'goals_against'=>0,'wins'=>0,'draws'=>0,'losses'=>0);
		}
		$bucket[$key]['team_matches']++;
		$bucket[$key]['goals_for'] += (int) $goalsFor;
		$bucket[$key]['goals_against'] += (int) $goalsAgainst;
		if ((int) $goalsFor > (int) $goalsAgainst) $bucket[$key]['wins']++;
		elseif ((int) $goalsFor === (int) $goalsAgainst) $bucket[$key]['draws']++;
		else $bucket[$key]['losses']++;
	}

	private static function finalize(array $bucket) {
		foreach ($bucket as &$row) {
			$n = max(1, (int) $row['team_matches']);
			$row['goals_for_per_match'] = $row['goals_for'] / $n;
			$row['goals_against_per_match'] = $row['goals_against'] / $n;
			$row['win_pct'] = $row['wins'] * 100 / $n;
			$row['draw_pct'] = $row['draws'] * 100 / $n;
			$row['loss_pct'] = $row['losses'] * 100 / $n;
		}
		unset($row);
		uasort($bucket, function ($a, $b) { return (int) $b['team_matches'] - (int) $a['team_matches']; });
		return $bucket;
	}

	public static function formationLabel($preset, $setup) {
		$preset = TacticalSystemService::canonicalPresetId(trim((string) $preset));
		if (strlen($preset) && TacticalSystemService::isValidPreset($preset)) return self::presetLabel($preset);
		$hits = TacticalSystemService::presetIdsForSetupString($setup);
		if (count($hits) === 1) return self::presetLabel($hits[0]);
		if (count($hits) > 1) return trim((string) $setup) . ' (historisch nicht eindeutig)';
		return strlen(trim((string) $setup)) ? trim((string) $setup) : 'Unbekannt / nicht gespeichert';
	}

	private static function presetLabel($preset) {
		if (method_exists('TacticalSystemService', 'getPresetLabel')) return TacticalSystemService::getPresetLabel($preset);
		$id = trim((string) $preset);
		$labels = array('f442'=>'4-4-2','f433'=>'4-3-3','f433_2'=>'4-3-3 (DM + 2 ZM)','f433_3'=>'4-3-3 (2 ZM + OM)','f352'=>'3-5-2','f4231'=>'4-2-3-1 (Doppel-DM)','f4231_2'=>'4-2-3-1 (breit)','f4231_3'=>'4-2-3-1 (Doppel-ZM)','f532'=>'5-3-2','f343'=>'3-4-3','f41311'=>'4-1-3-1-1','f4321'=>'4-3-2-1','f3412'=>'3-4-1-2','f361'=>'3-6-1','f451'=>'4-5-1','f541'=>'5-4-1');
		return isset($labels[$id]) ? $labels[$id] : ($id !== '' ? $id : 'Unbekannte Formation');
	}

	private static function tacticLabel($key) {
		if (method_exists('TacticalSystemService', 'getTacticLabel')) return TacticalSystemService::getTacticLabel($key);
		$key = trim((string) $key);
		$labels = array('deep_line'=>'Tiefe Abwehrlinie','high_line'=>'Hohe Abwehrlinie','offside_trap'=>'Abseitsfalle','man_marking'=>'Manndeckung','short_passing'=>'Kurzpassspiel','long_balls'=>'Lange Bälle','overload'=>'Überladung','wing_play'=>'Flügelspiel','wide_play'=>'Spiel breit machen','center_play'=>'Spiel durch die Mitte','wings'=>'Angriff über die Flügel','center'=>'Angriff durch das Zentrum','counter'=>'Konterspiel','long_shots'=>'Distanzschüsse');
		return isset($labels[$key]) ? $labels[$key] : ($key !== '' ? $key : 'Unbekannt');
	}

	public static function analyze(DbConnection $db, $limit = 5000) {
		$limit = max(100, min(50000, (int) $limit));
		$cols = self::columns($db, 'spiel');
		$required = array('id','berechnet','home_tore','gast_tore','home_setup','gast_setup','home_tactic_def','home_tactic_mid','home_tactic_att','gast_tactic_def','gast_tactic_mid','gast_tactic_att','home_verein','gast_verein');
		foreach ($required as $column) {
			if (!isset($cols[$column])) return array('available'=>false,'reason'=>'Spalte spiel.' . $column . ' fehlt.');
		}
		$homePreset = isset($cols['home_formation_preset']) ? 'S.home_formation_preset' : "''";
		$guestPreset = isset($cols['gast_formation_preset']) ? 'S.gast_formation_preset' : "''";
		$sql = "SELECT S.id,S.home_tore,S.gast_tore,S.home_setup,S.gast_setup,"
			. "S.home_tactic_def,S.home_tactic_mid,S.home_tactic_att,S.gast_tactic_def,S.gast_tactic_mid,S.gast_tactic_att,"
			. $homePreset . " AS home_preset," . $guestPreset . " AS gast_preset,"
			. "COALESCE(H.user_id,0) AS home_user_id,COALESCE(G.user_id,0) AS gast_user_id "
			. "FROM spiel S LEFT JOIN verein H ON H.id=S.home_verein LEFT JOIN verein G ON G.id=S.gast_verein "
			. "WHERE S.berechnet='1' ORDER BY S.id DESC LIMIT " . $limit;
		$result = @$db->connection->query($sql);
		if (!$result) return array('available'=>false,'reason'=>'WebSoccer-Spiele konnten nicht gelesen werden: ' . $db->connection->error);
		$scopes = array();
		foreach (array('all','ai','managed') as $scope) {
			$scopes[$scope] = array('team_matches'=>0,'by_formation'=>array(),'by_attack_tactic'=>array(),'by_midfield_tactic'=>array(),'by_defensive_tactic'=>array());
		}
		$matches = 0; $newestId = 0; $oldestId = 0;
		while ($row = $result->fetch_array()) {
			$matches++; $id = (int) $row['id'];
			if ($newestId < 1) $newestId = $id; $oldestId = $id;
			$sides = array(
				array('home',(int)$row['home_tore'],(int)$row['gast_tore'],(int)$row['home_user_id']),
				array('gast',(int)$row['gast_tore'],(int)$row['home_tore'],(int)$row['gast_user_id'])
			);
			foreach ($sides as $side) {
				$prefix = $side[0]; $scope = $side[3] > 0 ? 'managed' : 'ai';
				$formation = self::formationLabel($row[$prefix . '_preset'], $row[$prefix . '_setup']);
				foreach (array('all',$scope) as $scopeKey) {
					$scopes[$scopeKey]['team_matches']++;
					self::add($scopes[$scopeKey]['by_formation'], $formation, $side[1], $side[2]);
					self::add($scopes[$scopeKey]['by_defensive_tactic'], self::tacticLabel($row[$prefix . '_tactic_def']), $side[1], $side[2]);
					self::add($scopes[$scopeKey]['by_midfield_tactic'], self::tacticLabel($row[$prefix . '_tactic_mid']), $side[1], $side[2]);
					self::add($scopes[$scopeKey]['by_attack_tactic'], self::tacticLabel($row[$prefix . '_tactic_att']), $side[1], $side[2]);
				}
			}
		}
		$result->free();
		foreach ($scopes as &$scope) {
			foreach (array('by_formation','by_attack_tactic','by_midfield_tactic','by_defensive_tactic') as $group) $scope[$group] = self::finalize($scope[$group]);
		}
		unset($scope);
		return array('available'=>true,'matches'=>$matches,'newest_match_id'=>$newestId,'oldest_match_id'=>$oldestId,'limit'=>$limit,'scopes'=>$scopes,'preset_columns'=>isset($cols['home_formation_preset']) && isset($cols['gast_formation_preset']));
	}
}
