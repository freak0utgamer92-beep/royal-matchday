<?php

class DatacenterDataService {

	private static $_columns = array();
	private static $_tables = array();

	public static function buildOverview($db, $filter) {
		$tabs = self::tabs();
		$categories = self::categoriesForTab($filter['tab']);
		if (!isset($categories[$filter['category']])) {
			$keys = array_keys($categories);
			$filter['category'] = count($keys) ? $keys[0] : 'goals';
		}

		$leaderboard = self::leaderboard($db, $filter);
		$records = self::records($db);

		return array(
			'dc_tabs' => $tabs,
			'dc_filter' => $filter,
			'dc_categories' => $categories,
			'dc_periods' => self::periods(),
			'dc_top_options' => array(10, 25, 50, 100),
			'dc_leagues' => self::leagues($db),
			'dc_countries' => self::countries($db),
			'dc_leaderboard' => $leaderboard,
			'dc_quick_links' => self::quickLinks($filter['tab']),
			'dc_status' => self::status($db),
			'dc_records' => $records,
			'dc_popular' => self::popular(),
			'dc_section_cards' => self::sectionCards($filter['tab']),
			'dc_data_principle' => array(
				'primary' => 'Spiele und Spielerereignisse sind die Primärdaten.',
				'calculated' => 'Ranglisten werden aus der rebuildbaren Saisonaggregation gelesen.',
				'history' => 'Awards, Titel und Saisonabschlüsse bleiben unveränderliche Historieneinträge.'
			)
		);
	}

	private static function tabs() {
		return array(
			array('id' => 'players', 'label' => 'Spieler'),
			array('id' => 'clubs', 'label' => 'Vereine'),
			array('id' => 'managers', 'label' => 'Manager'),
			array('id' => 'nationalteams', 'label' => 'Nationalteams'),
			array('id' => 'competitions', 'label' => 'Wettbewerbe'),
			array('id' => 'records', 'label' => 'Rekorde'),
			array('id' => 'history', 'label' => 'Historie')
		);
	}

	private static function periods() {
		return array(
			'all' => 'Gesamt',
			'current' => 'Aktuelle Saison',
			'last' => 'Letzte Saison'
		);
	}

	private static function categoriesForTab($tab) {
		if ($tab === 'clubs') {
			return array(
				'club_points' => array('label' => 'Punkte', 'icon' => 'fa-line-chart'),
				'club_wins' => array('label' => 'Siege', 'icon' => 'fa-trophy'),
				'club_goals' => array('label' => 'Tore', 'icon' => 'fa-futbol-o'),
				'club_clean_sheets' => array('label' => 'Zu-null-Spiele', 'icon' => 'fa-shield'),
				'club_matches' => array('label' => 'Spiele', 'icon' => 'fa-calendar'),
				'club_value' => array('label' => 'Vereinswert', 'icon' => 'fa-eur')
			);
		}
		if ($tab === 'managers') {
			return array(
				'manager_clubs' => array('label' => 'Vereine betreut', 'icon' => 'fa-users')
			);
		}
		if ($tab === 'records' || $tab === 'history' || $tab === 'competitions' || $tab === 'nationalteams') {
			return array(
				'goals' => array('label' => 'Torjäger', 'icon' => 'fa-futbol-o'),
				'assists' => array('label' => 'Vorlagen', 'icon' => 'fa-magic'),
				'strength' => array('label' => 'Höchste Stärke', 'icon' => 'fa-star'),
				'market_value' => array('label' => 'Höchster Marktwert', 'icon' => 'fa-eur')
			);
		}
		return array(
			'goals' => array('label' => 'Torjäger', 'icon' => 'fa-futbol-o'),
			'assists' => array('label' => 'Vorlagen', 'icon' => 'fa-magic'),
			'scorers' => array('label' => 'Scorer', 'icon' => 'fa-star'),
			'average_grade' => array('label' => 'Durchschnittsnote', 'icon' => 'fa-line-chart'),
			'matches' => array('label' => 'Meiste Spiele', 'icon' => 'fa-calendar'),
			'yellow_cards' => array('label' => 'Gelbe Karten', 'icon' => 'fa-square'),
			'red_cards' => array('label' => 'Rote Karten', 'icon' => 'fa-square'),
			'strength' => array('label' => 'Höchste Stärke', 'icon' => 'fa-line-chart'),
			'market_value' => array('label' => 'Höchster Marktwert', 'icon' => 'fa-eur')
		);
	}

	private static function leaderboard($db, $filter) {
		if ($filter['tab'] === 'clubs') {
			return self::clubLeaderboard($db, $filter);
		}
		if ($filter['tab'] === 'managers') {
			return self::managerLeaderboard($db, $filter);
		}
		return self::playerLeaderboard($db, $filter);
	}

	private static function playerLeaderboard($db, $filter) {
		if (class_exists('StatisticsAggregationService')
			&& StatisticsAggregationService::tableExists($db)
			&& isset(StatisticsAggregationService::definitions()[$filter['category']])) {
			return self::aggregatedPlayerLeaderboard($db, $filter);
		}
		$goalsExpr = self::numberExpr($db, 'spieler', 'P', 'sa_tore');
		$assistsExpr = self::numberExpr($db, 'spieler', 'P', 'sa_assists');
		$matchesExpr = self::numberExpr($db, 'spieler', 'P', 'sa_spiele');
		$marketValueExpr = self::numberExpr($db, 'spieler', 'P', 'marktwert');
		$strengthExpr = self::numberExpr($db, 'spieler', 'P', 'w_staerke');
		$pictureExpr = self::textExpr($db, 'spieler', 'P', 'picture');
		$positionExpr = self::textExpr($db, 'spieler', 'P', 'position');
		$positionMainExpr = self::textExpr($db, 'spieler', 'P', 'position_main');
		$map = array(
			'goals' => array('column' => 'sa_tore', 'label' => 'Tore'),
			'assists' => array('column' => 'sa_assists', 'label' => 'Vorlagen'),
			'scorers' => array('column' => null, 'expr' => $goalsExpr . ' + ' . $assistsExpr, 'label' => 'Scorer'),
			'matches' => array('column' => 'sa_spiele', 'label' => 'Spiele'),
			'yellow_cards' => array('column' => 'sa_karten_gelb', 'label' => 'Gelb'),
			'red_cards' => array('column' => 'sa_karten_rot', 'label' => 'Rot'),
			'strength' => array('column' => 'w_staerke', 'label' => 'Stärke'),
			'market_value' => array('column' => 'marktwert', 'label' => 'Marktwert')
		);
		$spec = isset($map[$filter['category']]) ? $map[$filter['category']] : $map['goals'];
		$expr = isset($spec['expr']) ? $spec['expr'] : (self::columnExists($db, 'spieler', $spec['column']) ? 'COALESCE(P.`' . $spec['column'] . '`, 0)' : '0');
		if (isset($spec['column']) && $spec['column'] && !self::columnExists($db, 'spieler', $spec['column'])) {
			$expr = '0';
		}

		$nameExpr = self::playerNameExpression($db, 'P');
		$teamJoin = self::columnExists($db, 'spieler', 'verein_id') ? 'LEFT JOIN verein V ON P.verein_id = V.id' : 'LEFT JOIN verein V ON 1=0';
		$hasLeagueJoin = self::tableExists($db, 'liga') && self::columnExists($db, 'verein', 'liga_id');
		$leagueJoin = $hasLeagueJoin ? 'LEFT JOIN liga L ON V.liga_id = L.id' : '';
		$leagueNameExpr = $hasLeagueJoin ? self::textExpr($db, 'liga', 'L', 'name') : "''";
		$countryExpr = $hasLeagueJoin ? self::textExpr($db, 'liga', 'L', 'land') : "''";
		$where = array('1=1');
		if (self::columnExists($db, 'spieler', 'status')) {
			$where[] = 'P.status = 1';
		}
		if ($filter['league'] > 0 && self::columnExists($db, 'verein', 'liga_id')) {
			$where[] = 'V.liga_id = ' . (int) $filter['league'];
		}
		if ($filter['country'] !== '' && $hasLeagueJoin && self::columnExists($db, 'liga', 'land')) {
			$where[] = "L.land = '" . self::escape($filter['country']) . "'";
		}

		$sql = "SELECT P.id, $nameExpr AS name,
				$pictureExpr AS picture, $positionExpr AS position, $positionMainExpr AS position_main,
				$matchesExpr AS matches, $goalsExpr AS goals, $assistsExpr AS assists,
				$marketValueExpr AS market_value, $strengthExpr AS strength,
				V.id AS team_id, V.name AS team_name, " . self::textExpr($db, 'verein', 'V', 'bild') . " AS team_picture,
				$leagueNameExpr AS league_name, $countryExpr AS country,
				($expr) AS stat_value
			FROM spieler P
			$teamJoin
			$leagueJoin
			WHERE " . implode(' AND ', $where) . "
			ORDER BY stat_value DESC, name ASC
			LIMIT " . (int) $filter['top'];
		$rows = self::fetchAll($db, $sql);
		return array('type' => 'players', 'title' => $spec['label'] . ' - Gesamt', 'value_label' => $spec['label'], 'rows' => $rows);
	}

	private static function aggregatedPlayerLeaderboard($db, $filter) {
		$definitions = StatisticsAggregationService::definitions();
		$spec = $definitions[$filter['category']];
		$period = in_array($filter['period'], array('all', 'current', 'last'), true) ? $filter['period'] : 'all';
		$where = array('1=1');
		if ($period === 'current') {
			$where[] = "SA.beendet='0'";
		} elseif ($period === 'last') {
			$where[] = "SA.name=(SELECT SX.name FROM saison SX WHERE SX.beendet='1' ORDER BY SX.id DESC LIMIT 1)";
		}
		if ((int) $filter['league'] > 0) {
			$where[] = 'S.league_id=' . (int) $filter['league'];
		}
		if ((string) $filter['country'] !== '') {
			$where[] = "L.land='" . self::escape($filter['country']) . "'";
		}
		$order = !empty($spec['higher_is_better']) ? 'DESC' : 'ASC';
		$pictureExpr = self::textExpr($db, 'spieler', 'P', 'picture');
		$positionExpr = self::textExpr($db, 'spieler', 'P', 'position');
		$positionMainExpr = self::textExpr($db, 'spieler', 'P', 'position_main');
		$sql = "SELECT P.id," . self::playerNameExpression($db, 'P') . " AS name,
				$pictureExpr AS picture,$positionExpr AS position,$positionMainExpr AS position_main,
				V.id AS team_id,V.name AS team_name," . self::textExpr($db, 'verein', 'V', 'bild') . " AS team_picture,
				L.name AS league_name,L.land AS country,
				SUM(S.matches) AS matches,SUM(S.goals) AS goals,SUM(S.assists) AS assists,
				CASE WHEN SUM(S.grade_count)>0 THEN SUM(S.grade_sum)/SUM(S.grade_count) ELSE 0 END AS average_grade,
				(" . $spec['expression'] . ") AS stat_value
			FROM `" . StatisticsAggregationService::TABLE . "` S
			INNER JOIN saison SA ON SA.id=S.season_id
			INNER JOIN spieler P ON P.id=S.player_id
			LEFT JOIN verein V ON V.id=P.verein_id
			LEFT JOIN liga L ON L.id=S.league_id
			WHERE " . implode(' AND ', $where) . "
			GROUP BY P.id,P.vorname,P.nachname,P.kunstname,P.picture,P.position,P.position_main,
				V.id,V.name,V.bild,L.name,L.land
			HAVING SUM(S.matches)>0
			ORDER BY stat_value $order,P.id ASC
			LIMIT " . (int) $filter['top'];
		$periodLabels = self::periods();
		return array(
			'type' => 'players',
			'title' => $spec['label'] . ' – ' . ($periodLabels[$period] ?? 'Gesamt'),
			'value_label' => $spec['label'],
			'rows' => self::fetchAll($db, $sql),
			'aggregated' => true
		);
	}

	private static function clubLeaderboard($db, $filter) {
		if ($filter['category'] === 'club_clean_sheets') {
			return self::cleanSheetLeaderboard($db, $filter);
		}
		if ($filter['category'] !== 'club_value' && self::tableExists($db, 'team_league_statistics')) {
			return self::aggregatedClubLeaderboard($db, $filter);
		}
		$matchesExpr = self::numberExpr($db, 'verein', 'V', 'sa_spiele');
		$goalsExpr = self::numberExpr($db, 'verein', 'V', 'sa_tore');
		$winsExpr = self::numberExpr($db, 'verein', 'V', 'sa_siege');
		$map = array(
			'club_points' => array('column' => 'sa_punkte', 'label' => 'Punkte'),
			'club_wins' => array('column' => 'sa_siege', 'label' => 'Siege'),
			'club_goals' => array('column' => 'sa_tore', 'label' => 'Tore'),
			'club_matches' => array('column' => 'sa_spiele', 'label' => 'Spiele'),
			'club_value' => array('column' => 'vereinwert', 'label' => 'Vereinswert')
		);
		$spec = isset($map[$filter['category']]) ? $map[$filter['category']] : $map['club_points'];
		$expr = self::columnExists($db, 'verein', $spec['column']) ? 'COALESCE(V.`' . $spec['column'] . '`, 0)' : '0';
		$hasLeagueJoin = self::tableExists($db, 'liga') && self::columnExists($db, 'verein', 'liga_id');
		$leagueJoin = $hasLeagueJoin ? 'LEFT JOIN liga L ON V.liga_id = L.id' : '';
		$leagueNameExpr = $hasLeagueJoin ? self::textExpr($db, 'liga', 'L', 'name') : "''";
		$countryExpr = $hasLeagueJoin ? self::textExpr($db, 'liga', 'L', 'land') : "''";
		$where = array('1=1');
		if ($filter['league'] > 0 && self::columnExists($db, 'verein', 'liga_id')) {
			$where[] = 'V.liga_id = ' . (int) $filter['league'];
		}
		if ($filter['country'] !== '' && $hasLeagueJoin && self::columnExists($db, 'liga', 'land')) {
			$where[] = "L.land = '" . self::escape($filter['country']) . "'";
		}
		$sql = "SELECT V.id AS team_id, V.name AS team_name, " . self::textExpr($db, 'verein', 'V', 'bild') . " AS team_picture,
				$leagueNameExpr AS league_name, $countryExpr AS country, ($expr) AS stat_value,
				$matchesExpr AS matches, $goalsExpr AS goals, $winsExpr AS wins
			FROM verein V
			$leagueJoin
			WHERE " . implode(' AND ', $where) . "
			ORDER BY stat_value DESC, V.name ASC
			LIMIT " . (int) $filter['top'];
		return array('type' => 'clubs', 'title' => $spec['label'] . ' - Vereine', 'value_label' => $spec['label'], 'rows' => self::fetchAll($db, $sql));
	}

	private static function cleanSheetLeaderboard($db, $filter) {
		$where = ["M.berechnet='1'", "M.spieltyp='Ligaspiel'", 'M.home_tore>=0', 'M.gast_tore>=0',
			'COALESCE(L.is_reserve,0)=0', LeagueVisibilityService::publicLeagueWhere('L')];
		$args = [];
		if ($filter['period'] === 'current') {
			$where[] = "SA.beendet='0'";
		} elseif ($filter['period'] === 'last') {
			$where[] = "SA.id=(SELECT MAX(SX.id) FROM saison SX WHERE SX.liga_id=L.id AND SX.beendet='1')";
		}
		if ($filter['league'] > 0) {
			$where[] = 'L.id=?';
			$args[] = (int)$filter['league'];
		}
		if ($filter['country'] !== '') {
			$where[] = 'L.land=?';
			$args[] = $filter['country'];
		}
		$sql = "SELECT V.id AS team_id,V.name AS team_name,V.bild AS team_picture,
			L.name AS league_name,L.land AS country,
			SUM(IF(V.id=M.home_verein,M.gast_tore,M.home_tore)=0) AS stat_value,
			COUNT(*) AS matches,SUM(IF(V.id=M.home_verein,M.home_tore,M.gast_tore)) AS goals,
			SUM(IF(V.id=M.home_verein,M.home_tore>M.gast_tore,M.gast_tore>M.home_tore)) AS wins
			FROM spiel M JOIN saison SA ON SA.id=M.saison_id JOIN liga L ON L.id=SA.liga_id
			JOIN verein V ON V.id IN (M.home_verein,M.gast_verein)
			WHERE ".implode(' AND ', $where)."
			GROUP BY V.id,V.name,V.bild,L.id,L.name,L.land ORDER BY stat_value DESC,V.name,L.id LIMIT ".(int)$filter['top'];
		return ['type'=>'clubs','title'=>'Zu-null-Spiele · '.self::periods()[$filter['period']],
			'value_label'=>'Zu-null-Spiele','rows'=>RmdSpotlightService::query($db,$sql,$args)];
	}

	private static function aggregatedClubLeaderboard($db, $filter) {
		$map = array(
			'club_points' => array('expression' => 'SUM(TS.total_points)', 'label' => 'Punkte'),
			'club_wins' => array('expression' => 'SUM(TS.total_wins)', 'label' => 'Siege'),
			'club_goals' => array('expression' => 'SUM(TS.total_goals)', 'label' => 'Tore'),
			'club_matches' => array(
				'expression' => 'SUM(TS.total_wins+TS.total_draws+TS.total_losses)',
				'label' => 'Spiele'
			)
		);
		$spec = $map[$filter['category']] ?? $map['club_points'];
		$where = array('1=1');
		if ($filter['period'] === 'current') {
			$where[] = "SA.beendet='0'";
		} elseif ($filter['period'] === 'last') {
			$where[] = "SA.name=(SELECT SX.name FROM saison SX WHERE SX.beendet='1' ORDER BY SX.id DESC LIMIT 1)";
		}
		if ((int) $filter['league'] > 0) $where[] = 'SA.liga_id=' . (int) $filter['league'];
		if ((string) $filter['country'] !== '') {
			$where[] = "L.land='" . self::escape($filter['country']) . "'";
		}
		$sql = "SELECT V.id AS team_id,V.name AS team_name,"
			. self::textExpr($db, 'verein', 'V', 'bild') . " AS team_picture,
				L.name AS league_name,L.land AS country,
				(" . $spec['expression'] . ") AS stat_value,
				SUM(TS.total_wins+TS.total_draws+TS.total_losses) AS matches,
				SUM(TS.total_goals) AS goals,SUM(TS.total_wins) AS wins
			FROM team_league_statistics TS
			INNER JOIN saison SA ON SA.id=TS.season_id
			INNER JOIN verein V ON V.id=TS.team_id
			LEFT JOIN liga L ON L.id=SA.liga_id
			WHERE " . implode(' AND ', $where) . "
			GROUP BY V.id,V.name,V.bild,L.name,L.land
			ORDER BY stat_value DESC,V.id ASC
			LIMIT " . (int) $filter['top'];
		$labels = self::periods();
		return array(
			'type' => 'clubs',
			'title' => $spec['label'] . ' – ' . ($labels[$filter['period']] ?? 'Gesamt'),
			'value_label' => $spec['label'],
			'rows' => self::fetchAll($db, $sql),
			'aggregated' => true
		);
	}

	private static function managerLeaderboard($db, $filter) {
		$rows = [];
		if (self::tableExists($db, 'club_manager_eras')) {
			$where = [LeagueVisibilityService::publicLeagueWhere('L'), 'COALESCE(L.is_reserve,0)=0'];
			$args = [];
			if ($filter['period'] === 'current') $where[] = 'E.ended_at=0';
			if ($filter['period'] === 'last') {
				$where[] = "(E.start_season_id=0 OR E.start_season_id<=S.id)
					AND (E.end_season_id=0 OR E.end_season_id>=S.id)";
			}
			if ($filter['league'] > 0) {
				$where[] = 'L.id=?';
				$args[] = (int)$filter['league'];
			}
			if ($filter['country'] !== '') {
				$where[] = 'L.land=?';
				$args[] = $filter['country'];
			}
			$season = $filter['period'] === 'last'
				? "JOIN saison S ON S.id=(SELECT MAX(SX.id) FROM saison SX WHERE SX.liga_id=L.id AND SX.beendet='1')" : '';
			$sql = "SELECT U.id,U.nick AS name,COUNT(DISTINCT E.club_id) AS stat_value
				FROM club_manager_eras E JOIN user U ON U.id=E.manager_id
				JOIN verein V ON V.id=E.club_id JOIN liga L ON L.id=V.liga_id $season
				WHERE ".implode(' AND ', $where)."
				GROUP BY U.id,U.nick ORDER BY stat_value DESC,U.nick,U.id LIMIT ".(int)$filter['top'];
			$rows = RmdSpotlightService::query($db,$sql,$args);
		}
		return ['type'=>'managers','title'=>'Betreute Vereine','value_label'=>'Vereine','rows'=>$rows];
	}

	private static function records($db) {
		$records = array();
		$playerPicture = self::textExpr($db, 'spieler', 'P', 'picture');
		$clubPicture = self::textExpr($db, 'verein', 'V', 'bild');
		$goals = class_exists('StatisticsAggregationService') && StatisticsAggregationService::tableExists($db)
			? self::recordPlayerFromAggregation($db, 'goals', $playerPicture)
			: self::recordPlayerByColumn($db, 'sa_tore', $playerPicture);
		$assists = class_exists('StatisticsAggregationService') && StatisticsAggregationService::tableExists($db)
			? self::recordPlayerFromAggregation($db, 'assists', $playerPicture)
			: self::recordPlayerByColumn($db, 'sa_assists', $playerPicture);
		$club = null;
		if (self::columnExists($db, 'verein', 'sa_siege')) {
			$club = self::firstRow($db, "SELECT V.id AS team_id, V.name AS name, V.sa_siege AS value, $clubPicture AS team_picture
				FROM verein V WHERE V.sa_siege IS NOT NULL ORDER BY V.sa_siege DESC LIMIT 1");
		}
		$strength = self::recordPlayerByColumn($db, 'w_staerke', $playerPicture);
		$records[] = self::record('Rekordtorjäger', $goals, 'Tore', 'fa-futbol-o');
		$records[] = self::record('Rekordvorlagengeber', $assists, 'Vorlagen', 'fa-magic');
		$records[] = self::record('Erfolgreichster Verein', $club, 'Siege', 'fa-shield');
		$records[] = self::record('Stärkster Spieler', $strength, 'Stärke', 'fa-star');
		return $records;
	}

	private static function recordPlayerFromAggregation($db, $column, $pictureExpr) {
		if (!in_array($column, array('goals', 'assists', 'matches'), true)) return null;
		return self::firstRow($db, "SELECT P.id," . self::playerNameExpression($db, 'P') . " AS name,
				SUM(S.`$column`) AS value,$pictureExpr AS picture
			FROM `" . StatisticsAggregationService::TABLE . "` S
			INNER JOIN spieler P ON P.id=S.player_id
			GROUP BY P.id,P.vorname,P.nachname,P.kunstname,P.picture
			ORDER BY value DESC,P.id ASC LIMIT 1");
	}

	private static function record($label, $row, $suffix, $icon) {
		return array(
			'label' => $label,
			'name' => $row && isset($row['name']) ? $row['name'] : 'Noch keine Daten',
			'value' => $row && isset($row['value']) ? $row['value'] : '-',
			'id' => $row && isset($row['id']) ? $row['id'] : 0,
			'team_id' => $row && isset($row['team_id']) ? $row['team_id'] : 0,
			'picture' => $row && isset($row['picture']) ? $row['picture'] : '',
			'team_picture' => $row && isset($row['team_picture']) ? $row['team_picture'] : '',
			'suffix' => $suffix,
			'icon' => $icon
		);
	}

	private static function quickLinks($tab) {
		if ($tab === 'clubs') {
			return array(
				array('category' => 'club_points', 'label' => 'Punkte', 'icon' => 'fa-line-chart'),
				array('category' => 'club_wins', 'label' => 'Siege', 'icon' => 'fa-trophy'),
				array('category' => 'club_goals', 'label' => 'Tore', 'icon' => 'fa-futbol-o'),
				array('category' => 'club_clean_sheets', 'label' => 'Zu-null-Spiele', 'icon' => 'fa-shield'),
				array('category' => 'club_matches', 'label' => 'Spiele', 'icon' => 'fa-calendar'),
				array('category' => 'club_value', 'label' => 'Vereinswert', 'icon' => 'fa-eur')
			);
		}
		if ($tab === 'managers') {
			return array(
				array('category' => 'manager_clubs', 'label' => 'Vereine betreut', 'icon' => 'fa-users')
			);
		}
		if ($tab === 'records' || $tab === 'history' || $tab === 'competitions' || $tab === 'nationalteams') {
			return array(
				array('category' => 'goals', 'label' => 'Torjäger', 'icon' => 'fa-futbol-o'),
				array('category' => 'assists', 'label' => 'Vorlagen', 'icon' => 'fa-magic'),
				array('category' => 'strength', 'label' => 'Höchste Stärke', 'icon' => 'fa-line-chart'),
				array('category' => 'market_value', 'label' => 'Höchster Marktwert', 'icon' => 'fa-eur')
			);
		}
		return array(
			array('category' => 'goals', 'label' => 'Torjäger', 'icon' => 'fa-futbol-o'),
			array('category' => 'assists', 'label' => 'Vorlagen', 'icon' => 'fa-magic'),
			array('category' => 'scorers', 'label' => 'Scorer', 'icon' => 'fa-star'),
			array('category' => 'average_grade', 'label' => 'Durchschnittsnote', 'icon' => 'fa-line-chart'),
			array('category' => 'matches', 'label' => 'Meiste Spiele', 'icon' => 'fa-calendar'),
			array('category' => 'strength', 'label' => 'Höchste Stärke', 'icon' => 'fa-line-chart'),
			array('category' => 'market_value', 'label' => 'Höchster Marktwert', 'icon' => 'fa-eur')
		);
	}

	private static function sectionCards($tab) {
		$common = array(
			array('title' => 'Offensive', 'items' => 'Torjäger, Vorlagen, Scorer, Hattricks'),
			array('title' => 'Qualität', 'items' => 'Stärke, Marktwert, Form, Durchschnittsnote'),
			array('title' => 'Fairplay', 'items' => 'Gelbe Karten, Rote Karten, Fouls'),
			array('title' => 'Historie', 'items' => 'Saisonsieger, Rekorde, Titel')
		);
		if ($tab === 'clubs') {
			return array(
				array('title' => 'Erfolge', 'items' => 'Meisterschaften, Pokale, internationale Titel'),
				array('title' => 'Leistung', 'items' => 'Siege, Tore, Gegentore, Serien'),
				array('title' => 'Finanzen', 'items' => 'Vereinswert, Transferbilanz, Einnahmen'),
				array('title' => 'Fans', 'items' => 'Zuschauer, Fanwachstum, Rekorde')
			);
		}
		return $common;
	}

	private static function status($db) {
		$projectionUpdated = 0;
		if (class_exists('StatisticsAggregationService') && StatisticsAggregationService::tableExists($db)) {
			$row = self::firstRow($db, 'SELECT MAX(updated_at) AS ts FROM `' . StatisticsAggregationService::TABLE . '`');
			$projectionUpdated = (int) ($row['ts'] ?? 0);
		}
		return array(
			'updated' => date('d.m.Y H:i'),
			'projection_updated' => $projectionUpdated > 0 ? date('d.m.Y H:i', $projectionUpdated) : 'Migration ausstehend',
			'players' => self::countTable($db, 'spieler'),
			'clubs' => self::countTable($db, 'verein'),
			'managers' => self::countTable($db, 'user')
		);
	}

	private static function popular() {
		return array(
			array('label' => 'Torjäger', 'value' => 'Live'),
			array('label' => 'Spieler des Tages', 'value' => 'Bald'),
			array('label' => 'Meiste Titel', 'value' => 'Bald')
		);
	}

	private static function leagues($db) {
		if (!self::tableExists($db, 'liga')) {
			return array();
		}
		$landExpr = self::textExpr($db, 'liga', 'L', 'land');
		return self::fetchAll($db, "SELECT L.id, L.name, $landExpr AS land FROM liga L ORDER BY land ASC, L.name ASC");
	}

	private static function countries($db) {
		if (!self::tableExists($db, 'liga') || !self::columnExists($db, 'liga', 'land')) {
			return array();
		}
		return self::fetchAll($db, "SELECT DISTINCT land AS name FROM liga WHERE land IS NOT NULL AND land <> '' ORDER BY land ASC");
	}

	private static function playerNameExpression($db, $alias) {
		$parts = array();
		if (self::columnExists($db, 'spieler', 'vorname')) {
			$parts[] = $alias . '.vorname';
		}
		if (self::columnExists($db, 'spieler', 'nachname')) {
			$parts[] = $alias . '.nachname';
		}
		$base = count($parts) ? "TRIM(CONCAT_WS(' ', " . implode(', ', $parts) . "))" : $alias . '.id';
		if (self::columnExists($db, 'spieler', 'kunstname')) {
			return "CASE WHEN " . $alias . ".kunstname IS NOT NULL AND " . $alias . ".kunstname <> '' THEN " . $alias . ".kunstname ELSE $base END";
		}
		return $base;
	}

	private static function recordPlayerByColumn($db, $column, $pictureExpr) {
		if (!self::columnExists($db, 'spieler', $column)) {
			return null;
		}
		return self::firstRow($db, "SELECT P.id, " . self::playerNameExpression($db, 'P') . " AS name, P.`$column` AS value, $pictureExpr AS picture
			FROM spieler P WHERE P.`$column` IS NOT NULL ORDER BY P.`$column` DESC LIMIT 1");
	}

	private static function numberExpr($db, $table, $alias, $column) {
		return self::columnExists($db, $table, $column) ? 'COALESCE(' . $alias . '.`' . $column . '`, 0)' : '0';
	}

	private static function textExpr($db, $table, $alias, $column) {
		return self::columnExists($db, $table, $column) ? $alias . '.`' . $column . '`' : "''";
	}

	private static function countTable($db, $table) {
		if (!self::tableExists($db, $table)) {
			return 0;
		}
		$row = self::firstRow($db, "SELECT COUNT(*) AS c FROM `$table`");
		return $row ? (int) $row['c'] : 0;
	}

	private static function tableExists($db, $table) {
		if (isset(self::$_tables[$table])) {
			return self::$_tables[$table];
		}
		$rows = self::fetchAll($db, "SHOW TABLES LIKE '" . self::escape($table) . "'");
		self::$_tables[$table] = count($rows) > 0;
		return self::$_tables[$table];
	}

	private static function columnExists($db, $table, $column) {
		$key = $table . '.' . $column;
		if (isset(self::$_columns[$key])) {
			return self::$_columns[$key];
		}
		if (!self::tableExists($db, $table)) {
			self::$_columns[$key] = false;
			return false;
		}
		$rows = self::fetchAll($db, "SHOW COLUMNS FROM `$table` LIKE '" . self::escape($column) . "'");
		self::$_columns[$key] = count($rows) > 0;
		return self::$_columns[$key];
	}

	private static function firstRow($db, $sql) {
		$rows = self::fetchAll($db, $sql);
		return count($rows) ? $rows[0] : null;
	}

	private static function fetchAll($db, $sql) {
		$out = array();
		try {
			$result = $db->executeQuery($sql);
			if (!$result) {
				return $out;
			}
			while ($row = $result->fetch_array()) {
				$out[] = $row;
			}
		} catch (Exception $e) {
			return array();
		}
		return $out;
	}

	private static function escape($value) {
		return str_replace(array("\\", "'"), array("\\\\", "\\'"), (string) $value);
	}
}

?>
