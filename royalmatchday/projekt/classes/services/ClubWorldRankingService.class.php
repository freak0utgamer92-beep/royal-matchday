<?php

/**
 * Weltrangliste Profi-Vereine (alle Saisons): Ligaspiel & Pokalspiel (inkl. international), keine Freundschaftsspiele.
 * Länderrangliste (Saison): nur internationale Pokal-/UEFA-Wettbewerbe (Koeffizient-ähnlich), keine Liga-/nationalen Pokale.
 * Nationalmannschaften ausgeschlossen.
 */
class ClubWorldRankingService {

	const T_WORLD = 'pro_club_world_ranking';
	const T_SEASON = 'pro_club_season_ranking';
	const T_LOG = 'pro_club_ranking_match_log';

	private static $_schemaDone = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaDone) {
			return;
		}
		$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_WORLD . '` (
				`club_id` int(10) NOT NULL,
				`points` int(11) NOT NULL DEFAULT 0,
				`played` int(11) NOT NULL DEFAULT 0,
				`wins` int(11) NOT NULL DEFAULT 0,
				`draws` int(11) NOT NULL DEFAULT 0,
				`losses` int(11) NOT NULL DEFAULT 0,
				`goals_for` int(11) NOT NULL DEFAULT 0,
				`goals_against` int(11) NOT NULL DEFAULT 0,
				`rank_num` int(11) NOT NULL DEFAULT 0,
				`rank_num_prev` int(11) NOT NULL DEFAULT 0,
				`updated_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`club_id`),
				KEY `idx_pcwr_pts` (`points`,`goals_for`,`goals_against`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
		);
		$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_SEASON . '` (
				`club_id` int(10) NOT NULL,
				`saison_id` int(10) NOT NULL,
				`points` int(11) NOT NULL DEFAULT 0,
				`played` int(11) NOT NULL DEFAULT 0,
				`wins` int(11) NOT NULL DEFAULT 0,
				`draws` int(11) NOT NULL DEFAULT 0,
				`losses` int(11) NOT NULL DEFAULT 0,
				`goals_for` int(11) NOT NULL DEFAULT 0,
				`goals_against` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`club_id`,`saison_id`),
				KEY `idx_pcsr_season` (`saison_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
		);
		$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_LOG . '` (
				`match_id` int(10) NOT NULL,
				`processed_ts` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`match_id`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
		);
		self::$_schemaDone = true;
	}

	public static function isEnabled() {
		return (int) getConfig('club_world_ranking_enabled', 1) === 1;
	}

	public static function getCurrentSeasonId(DbConnection $db) {
		$r = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['id'] ?? 0);
	}

	/**
	 * Direkt nach dem Speichern des Spiels in der DB (SimulationStateHelper::updateMatch).
	 * Wichtig: nicht im onMatchCompleted-Observer aufrufen — der läuft vor dem DB-Update.
	 */
	public static function processAfterMatchSaved(WebSoccer $websoccer, DbConnection $db, SimulationMatch $match) {
		if (!self::isEnabled() || !$match->isCompleted) {
			return;
		}
		self::ensureSchema($db);
		$type = (string) $match->type;
		if ($type === 'Freundschaft') {
			return;
		}
		if ($type !== 'Ligaspiel' && $type !== 'Pokalspiel') {
			return;
		}
		$homeId = (int) $match->homeTeam->id;
		$awayId = (int) $match->guestTeam->id;
		if ($homeId < 1 || $awayId < 1) {
			return;
		}
		if (!self::_isEligibleForWorldRanking($db, $homeId) || !self::_isEligibleForWorldRanking($db, $awayId)) {
			return;
		}
		$matchId = (int) $match->id;
		$ins = @$db->connection->query('INSERT IGNORE INTO `' . self::T_LOG . '` (match_id, processed_ts) VALUES (' . $matchId . ', ' . (int) getNowAsTimestamp() . ')');
		if ($ins instanceof mysqli_result) {
			$ins->free();
		}
		if (!isset($db->connection->affected_rows) || (int) $db->connection->affected_rows < 1) {
			return;
		}
		$hg = (int) $match->homeTeam->getGoals();
		$gg = (int) $match->guestTeam->getGoals();
		$sr = $db->querySelect('saison_id', 'spiel', 'id = %d', $matchId, 1);
		$srow = $sr->fetch_array();
		$sr->free();
		$seasonId = (int) ($srow['saison_id'] ?? 0);
		if ($seasonId < 1) {
			$seasonId = self::getCurrentSeasonId($db);
		}
		$intlCup = ($type === 'Pokalspiel' && self::_isInternationalPokalCup($db, (string) $match->cupName));
		self::_applyPair($db, $homeId, $awayId, $hg, $gg, $seasonId, $intlCup);
		self::recomputeWorldRanks($db);
	}

	private static $_hasFederationCompetitionTable = null;

	private static function _hasFederationCompetitionTable(DbConnection $db) {
		if (self::$_hasFederationCompetitionTable !== null) {
			return self::$_hasFederationCompetitionTable;
		}
		$res = @$db->connection->query("SHOW TABLES LIKE 'federation_competition'");
		self::$_hasFederationCompetitionTable = ($res && $res->num_rows > 0);
		if ($res) {
			$res->free();
		}
		return (bool) self::$_hasFederationCompetitionTable;
	}

	/**
	 * True wenn das Pokalspiel einem in federation_competition hinterlegten internationalen Wettbewerb zugeordnet ist
	 * (oder der Name eindeutig auf CL/EL/Conference o. ä. hindeutet).
	 */
	private static function _isInternationalPokalCup(DbConnection $db, $pokalname) {
		$pokalname = trim((string) $pokalname);
		if ($pokalname === '') {
			return false;
		}
		if (self::_hasFederationCompetitionTable($db)) {
			$esc = $db->connection->real_escape_string($pokalname);
			$res = @$db->connection->query(
				"SELECT id FROM federation_competition WHERE competition_type = 'international' AND name = '" . $esc . "' LIMIT 1"
			);
			if ($res && $res->num_rows > 0) {
				$res->free();
				return true;
			}
			if ($res) {
				$res->free();
			}
		}
		$ln = mb_strtolower($pokalname, 'UTF-8');
		$needles = array(
			'champions league',
			'europa league',
			'conference league',
			'uefa youth league',
			'copa libertadores',
			'libertadores',
			'afc champions',
		);
		foreach ($needles as $n) {
			if (mb_strpos($ln, $n, 0, 'UTF-8') !== false) {
				return true;
			}
		}
		return false;
	}

	private static function _isProClub(DbConnection $db, $clubId) {
		$r = $db->querySelect('nationalteam', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return false;
		}
		return (string) ($row['nationalteam'] ?? '') !== '1';
	}

	/**
	 * Profi-Verein, aber keine Reserveteams / keine Reserveliga.
	 */
	private static function _isEligibleForWorldRanking(DbConnection $db, $clubId) {
		if (!self::_isProClub($db, $clubId)) {
			return false;
		}
		$r = $db->querySelect(
			'V.is_reserve AS v_is_res, V.team_type AS v_team_type, L.is_reserve AS l_is_res',
			'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id',
			'V.id = %d',
			(int) $clubId,
			1
		);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return false;
		}
		if ((int) ($row['v_is_res'] ?? 0) === 1) {
			return false;
		}
		if ((string) ($row['v_team_type'] ?? '') === 'reserve') {
			return false;
		}
		if ((int) ($row['l_is_res'] ?? 0) === 1) {
			return false;
		}
		return true;
	}

	private static function _applyPair(DbConnection $db, $homeId, $awayId, $hg, $gg, $seasonId, $updateSeasonCountryCoeff) {
		if ($hg > $gg) {
			self::_bumpClub($db, $homeId, 3, 1, 1, 0, 0, $hg, $gg, $seasonId, $updateSeasonCountryCoeff);
			self::_bumpClub($db, $awayId, 0, 1, 0, 0, 1, $gg, $hg, $seasonId, $updateSeasonCountryCoeff);
		} elseif ($hg < $gg) {
			self::_bumpClub($db, $awayId, 3, 1, 1, 0, 0, $gg, $hg, $seasonId, $updateSeasonCountryCoeff);
			self::_bumpClub($db, $homeId, 0, 1, 0, 0, 1, $hg, $gg, $seasonId, $updateSeasonCountryCoeff);
		} else {
			self::_bumpClub($db, $homeId, 1, 1, 0, 1, 0, $hg, $gg, $seasonId, $updateSeasonCountryCoeff);
			self::_bumpClub($db, $awayId, 1, 1, 0, 1, 0, $gg, $hg, $seasonId, $updateSeasonCountryCoeff);
		}
	}

	private static function _bumpClub(DbConnection $db, $clubId, $pts, $pl, $w, $d, $l, $gf, $ga, $seasonId, $updateSeasonCountryCoeff) {
		$clubId = (int) $clubId;
		$ts = (int) getNowAsTimestamp();
		self::_mergeWorld($db, $clubId, $pts, $pl, $w, $d, $l, $gf, $ga, $ts);
		if ($seasonId > 0 && $updateSeasonCountryCoeff) {
			self::_mergeSeason($db, $clubId, $seasonId, $pts, $pl, $w, $d, $l, $gf, $ga);
		}
	}

	private static function _mergeWorld(DbConnection $db, $clubId, $pts, $pl, $w, $d, $l, $gf, $ga, $ts) {
		$r = $db->querySelect(
			'points,played,wins,draws,losses,goals_for,goals_against',
			self::T_WORLD,
			'club_id = %d',
			$clubId,
			1
		);
		$row = $r->fetch_array();
		$r->free();
		if ($row) {
			$db->queryUpdate(array(
				'points' => (string) ((int) $row['points'] + $pts),
				'played' => (string) ((int) $row['played'] + $pl),
				'wins' => (string) ((int) $row['wins'] + $w),
				'draws' => (string) ((int) $row['draws'] + $d),
				'losses' => (string) ((int) $row['losses'] + $l),
				'goals_for' => (string) ((int) $row['goals_for'] + $gf),
				'goals_against' => (string) ((int) $row['goals_against'] + $ga),
				'updated_ts' => (string) $ts,
			), self::T_WORLD, 'club_id = %d', $clubId);
		} else {
			$db->queryInsert(array(
				'club_id' => (string) $clubId,
				'points' => (string) $pts,
				'played' => (string) $pl,
				'wins' => (string) $w,
				'draws' => (string) $d,
				'losses' => (string) $l,
				'goals_for' => (string) $gf,
				'goals_against' => (string) $ga,
				'rank_num' => '0',
				'rank_num_prev' => '0',
				'updated_ts' => (string) $ts,
			), self::T_WORLD);
		}
	}

	private static function _mergeSeason(DbConnection $db, $clubId, $seasonId, $pts, $pl, $w, $d, $l, $gf, $ga) {
		$r = $db->querySelect(
			'points,played,wins,draws,losses,goals_for,goals_against',
			self::T_SEASON,
			'club_id = %d AND saison_id = %d',
			array($clubId, $seasonId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		if ($row) {
			$db->queryUpdate(array(
				'points' => (string) ((int) $row['points'] + $pts),
				'played' => (string) ((int) $row['played'] + $pl),
				'wins' => (string) ((int) $row['wins'] + $w),
				'draws' => (string) ((int) $row['draws'] + $d),
				'losses' => (string) ((int) $row['losses'] + $l),
				'goals_for' => (string) ((int) $row['goals_for'] + $gf),
				'goals_against' => (string) ((int) $row['goals_against'] + $ga),
			), self::T_SEASON, 'club_id = %d AND saison_id = %d', array($clubId, $seasonId));
		} else {
			$db->queryInsert(array(
				'club_id' => (string) $clubId,
				'saison_id' => (string) $seasonId,
				'points' => (string) $pts,
				'played' => (string) $pl,
				'wins' => (string) $w,
				'draws' => (string) $d,
				'losses' => (string) $l,
				'goals_for' => (string) $gf,
				'goals_against' => (string) $ga,
			), self::T_SEASON);
		}
	}

	public static function recomputeWorldRanks(DbConnection $db) {
		self::ensureSchema($db);
		@$db->connection->query('UPDATE `' . self::T_WORLD . '` SET rank_num_prev = rank_num');
		$res = $db->connection->query(
			'SELECT club_id FROM `' . self::T_WORLD . '` ORDER BY points DESC, (goals_for - goals_against) DESC, goals_for DESC, club_id ASC'
		);
		if (!$res) {
			return;
		}
		$rank = 1;
		while ($row = $res->fetch_array()) {
			$cid = (int) ($row['club_id'] ?? 0);
			if ($cid > 0) {
				$db->queryUpdate(array('rank_num' => (string) $rank), self::T_WORLD, 'club_id = %d', $cid);
				$rank++;
			}
		}
		$res->free();
	}

	/**
	 * Vollständiger Neuaufbau aus allen gewerteten Spielen (Admin).
	 */
	public static function rebuildAllFromMatches(DbConnection $db) {
		self::ensureSchema($db);
		$db->connection->query('TRUNCATE TABLE `' . self::T_WORLD . '`');
		$db->connection->query('TRUNCATE TABLE `' . self::T_SEASON . '`');
		$db->connection->query('TRUNCATE TABLE `' . self::T_LOG . '`');
		$res = $db->querySelect(
			'id,spieltyp,saison_id,home_verein,gast_verein,home_tore,gast_tore,pokalname',
			'spiel',
			"berechnet = '1' AND spieltyp IN ('Ligaspiel','Pokalspiel') ORDER BY id ASC",
			array()
		);
		$defaultSeason = self::getCurrentSeasonId($db);
		while ($m = $res->fetch_array()) {
			$type = (string) ($m['spieltyp'] ?? '');
			if ($type !== 'Ligaspiel' && $type !== 'Pokalspiel') {
				continue;
			}
			$homeId = (int) ($m['home_verein'] ?? 0);
			$awayId = (int) ($m['gast_verein'] ?? 0);
			if ($homeId < 1 || $awayId < 1) {
				continue;
			}
			if (!self::_isEligibleForWorldRanking($db, $homeId) || !self::_isEligibleForWorldRanking($db, $awayId)) {
				continue;
			}
			$hg = (int) ($m['home_tore'] ?? 0);
			$gg = (int) ($m['gast_tore'] ?? 0);
			$seasonId = (int) ($m['saison_id'] ?? 0);
			if ($seasonId < 1) {
				$seasonId = $defaultSeason;
			}
			$intlCup = ($type === 'Pokalspiel' && self::_isInternationalPokalCup($db, (string) ($m['pokalname'] ?? '')));
			self::_applyPair($db, $homeId, $awayId, $hg, $gg, $seasonId, $intlCup);
			$mid = (int) ($m['id'] ?? 0);
			if ($mid > 0) {
				$db->queryInsert(array(
					'match_id' => (string) $mid,
					'processed_ts' => (string) getNowAsTimestamp(),
				), self::T_LOG);
			}
		}
		$res->free();
		self::recomputeWorldRanks($db);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getWorldRankingRows(DbConnection $db, $countryLandFilter = '') {
		self::ensureSchema($db);
		$countryLandFilter = trim((string) $countryLandFilter);
		$hasCc = self::_hasColumn($db, 'liga', 'country_code');
		$ccCol = $hasCc ? 'L.country_code' : 'NULL';
		$where = "V.status = '1' AND V.nationalteam != '1'"
			. " AND COALESCE(V.is_reserve,0) = 0 AND COALESCE(L.is_reserve,0) = 0"
			. " AND COALESCE(V.team_type,'first') != 'reserve'";
		if (strlen($countryLandFilter)) {
			$where .= " AND L.land = '" . $db->connection->real_escape_string($countryLandFilter) . "'";
		}
		$sql = 'SELECT V.id AS club_id, V.name AS club_name, V.bild AS club_picture, L.land AS land, ' . $ccCol . ' AS league_country_code,
			COALESCE(R.points,0) AS points, COALESCE(R.played,0) AS played,
			COALESCE(R.wins,0) AS wins, COALESCE(R.draws,0) AS draws, COALESCE(R.losses,0) AS losses,
			COALESCE(R.goals_for,0) AS goals_for, COALESCE(R.goals_against,0) AS goals_against,
			COALESCE(R.rank_num,0) AS rank_num, COALESCE(R.rank_num_prev,0) AS rank_num_prev,
			COALESCE(R.updated_ts,0) AS updated_ts
			FROM verein AS V
			LEFT JOIN liga AS L ON L.id = V.liga_id
			LEFT JOIN `' . self::T_WORLD . '` AS R ON R.club_id = V.id
			WHERE ' . $where . '
			ORDER BY points DESC, (COALESCE(R.goals_for,0)-COALESCE(R.goals_against,0)) DESC, COALESCE(R.goals_for,0) DESC, V.name ASC';
		$res = @$db->connection->query($sql);
		if (!$res) {
			return array();
		}
		$rows = array();
		$pos = 1;
		while ($row = $res->fetch_array()) {
			$storedRank = (int) ($row['rank_num'] ?? 0);
			$row['display_rank'] = $storedRank > 0 ? $storedRank : $pos;
			$prev = (int) ($row['rank_num_prev'] ?? 0);
			$cur = (int) ($row['rank_num'] ?? 0);
			if ($prev > 0 && $cur > 0) {
				$row['rank_delta'] = $prev - $cur;
			} else {
				$row['rank_delta'] = 0;
			}
			$rows[] = $row;
			$pos++;
		}
		$res->free();
		return $rows;
	}

	/**
	 * Letzte fünf gewertete Pflichtspiele je Verein, neuestes Spiel zuerst.
	 *
	 * @param DbConnection $db
	 * @param array<int,int> $clubIds
	 * @return array<int,array<int,string>> Werte: W, D oder L
	 */
	public static function getRecentFormByClubIds(DbConnection $db, array $clubIds) {
		$ids = array();
		foreach ($clubIds as $clubId) {
			$clubId = (int) $clubId;
			if ($clubId > 0) {
				$ids[$clubId] = $clubId;
			}
		}
		if (!count($ids)) {
			return array();
		}
		$idList = implode(',', $ids);
		$sql = "SELECT id,datum,home_verein,gast_verein,home_tore,gast_tore
			FROM spiel
			WHERE berechnet = '1'
			AND spieltyp IN ('Ligaspiel','Pokalspiel')
			AND (home_verein IN (" . $idList . ") OR gast_verein IN (" . $idList . "))
			ORDER BY datum DESC,id DESC
			LIMIT 5000";
		$res = @$db->connection->query($sql);
		$form = array();
		foreach ($ids as $clubId) {
			$form[$clubId] = array();
		}
		if (!$res) {
			return $form;
		}
		$complete = 0;
		while ($row = $res->fetch_array()) {
			$homeId = (int) ($row['home_verein'] ?? 0);
			$awayId = (int) ($row['gast_verein'] ?? 0);
			$homeGoals = (int) ($row['home_tore'] ?? 0);
			$awayGoals = (int) ($row['gast_tore'] ?? 0);
			foreach (array($homeId, $awayId) as $clubId) {
				if (!isset($form[$clubId]) || count($form[$clubId]) >= 5) {
					continue;
				}
				if ($homeGoals === $awayGoals) {
					$result = 'D';
				} else {
					$isHome = ($clubId === $homeId);
					$won = ($isHome && $homeGoals > $awayGoals) || (!$isHome && $awayGoals > $homeGoals);
					$result = $won ? 'W' : 'L';
				}
				$form[$clubId][] = $result;
				if (count($form[$clubId]) === 5) {
					$complete++;
				}
			}
			if ($complete >= count($form)) {
				break;
			}
		}
		$res->free();
		return $form;
	}

	/**
	 * Lesbare Bezeichnung der global aktuellen Saison.
	 */
	public static function getCurrentSeasonLabel(DbConnection $db) {
		$seasonId = self::getCurrentSeasonId($db);
		if ($seasonId < 1) {
			return '';
		}
		$res = $db->querySelect('name', 'saison', 'id = %d', $seasonId, 1);
		$row = $res->fetch_array();
		$res->free();
		$label = trim((string) ($row['name'] ?? ''));
		return preg_replace('/^Saison\s+/i', '', $label);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getCountryRankingRows(DbConnection $db, $seasonId) {
		self::ensureSchema($db);
		$seasonId = (int) $seasonId;
		if ($seasonId < 1) {
			return array();
		}
		$hasCc = self::_hasColumn($db, 'liga', 'country_code');
		$ccField = $hasCc ? 'MIN(L.country_code)' : "''";
		$sql = 'SELECT L.land AS land, ' . $ccField . ' AS country_code,
			SUM(S.points) AS sum_points,
			SUM(S.played) AS sum_played,
			SUM(S.wins) AS sum_wins,
			SUM(S.draws) AS sum_draws,
			SUM(S.losses) AS sum_losses,
			SUM(S.goals_for) AS sum_gf,
			SUM(S.goals_against) AS sum_ga,
			COUNT(DISTINCT S.club_id) AS club_count
			FROM `' . self::T_SEASON . '` AS S
			INNER JOIN verein AS V ON V.id = S.club_id AND V.nationalteam != \'1\'
				AND COALESCE(V.is_reserve,0) = 0 AND COALESCE(V.team_type,\'first\') != \'reserve\'
			INNER JOIN liga AS L ON L.id = V.liga_id AND COALESCE(L.is_reserve,0) = 0
			WHERE S.saison_id = ' . $seasonId . "
			AND L.land IS NOT NULL AND L.land != ''
			GROUP BY L.land
			ORDER BY sum_points DESC, (sum_gf - sum_ga) DESC, sum_gf DESC, L.land ASC";
		$res = $db->connection->query($sql);
		$rows = array();
		$grandPts = 0;
		if ($res) {
			$tmp = array();
			while ($row = $res->fetch_array()) {
				$tmp[] = $row;
				$grandPts += (int) ($row['sum_points'] ?? 0);
			}
			$res->free();
			$pos = 1;
			foreach ($tmp as $row) {
				$row['display_rank'] = $pos++;
				$sp = (int) ($row['sum_points'] ?? 0);
				$row['pct_total'] = ($grandPts > 0) ? round(100.0 * $sp / $grandPts, 2) : 0.0;
				$ccnt = max(1, (int) ($row['club_count'] ?? 1));
				$row['avg_pts_per_club'] = round($sp / $ccnt, 2);
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Länderranking über alle Profi-Ligen mit identischem Saisonnamen (z. B. "2026").
	 *
	 * @param DbConnection $db
	 * @param string $seasonName
	 * @return array<int,array<string,mixed>>
	 */
	public static function getCountryRankingRowsBySeasonName(DbConnection $db, $seasonName) {
		self::ensureSchema($db);
		$seasonName = trim((string) $seasonName);
		if ($seasonName === '') {
			return array();
		}
		$hasCc = self::_hasColumn($db, 'liga', 'country_code');
		$ccField = $hasCc ? 'MIN(L.country_code)' : "''";
		$sql = 'SELECT L.land AS land, ' . $ccField . ' AS country_code,
			SUM(S.points) AS sum_points,
			SUM(S.played) AS sum_played,
			SUM(S.wins) AS sum_wins,
			SUM(S.draws) AS sum_draws,
			SUM(S.losses) AS sum_losses,
			SUM(S.goals_for) AS sum_gf,
			SUM(S.goals_against) AS sum_ga,
			COUNT(DISTINCT S.club_id) AS club_count
			FROM `' . self::T_SEASON . '` AS S
			INNER JOIN saison AS SA ON SA.id = S.saison_id AND SA.name = \'' . $db->connection->real_escape_string($seasonName) . '\'
			INNER JOIN liga AS SA_L ON SA_L.id = SA.liga_id AND COALESCE(SA_L.is_reserve,0) = 0
			INNER JOIN verein AS V ON V.id = S.club_id AND V.nationalteam != \'1\'
				AND COALESCE(V.is_reserve,0) = 0 AND COALESCE(V.team_type,\'first\') != \'reserve\'
			INNER JOIN liga AS L ON L.id = V.liga_id AND COALESCE(L.is_reserve,0) = 0
			WHERE L.land IS NOT NULL AND L.land != \'\'
			GROUP BY L.land
			ORDER BY sum_points DESC, (sum_gf - sum_ga) DESC, sum_gf DESC, L.land ASC';
		$res = $db->connection->query($sql);
		$rows = array();
		$grandPts = 0;
		if ($res) {
			$tmp = array();
			while ($row = $res->fetch_array()) {
				$tmp[] = $row;
				$grandPts += (int) ($row['sum_points'] ?? 0);
			}
			$res->free();
			$pos = 1;
			foreach ($tmp as $row) {
				$row['display_rank'] = $pos++;
				$sp = (int) ($row['sum_points'] ?? 0);
				$row['pct_total'] = ($grandPts > 0) ? round(100.0 * $sp / $grandPts, 2) : 0.0;
				$ccnt = max(1, (int) ($row['club_count'] ?? 1));
				$row['avg_pts_per_club'] = round($sp / $ccnt, 2);
				$rows[] = $row;
			}
		}
		return $rows;
	}

	/**
	 * Anzahl der tatsächlich angesetzten internationalen Pokalwettbewerbe einer Saison.
	 * Verwendet bewusst dieselbe Klassifizierung wie die Jahreswertung selbst.
	 */
	public static function getInternationalCompetitionCountBySeasonName(DbConnection $db, $seasonName) {
		$seasonName = trim((string) $seasonName);
		if ($seasonName === '') {
			return 0;
		}
		$esc = $db->connection->real_escape_string($seasonName);
		$sql = "SELECT DISTINCT TRIM(M.pokalname) AS cup_name
			FROM spiel AS M
			INNER JOIN saison AS S ON S.id = M.saison_id AND S.name = '" . $esc . "'
			INNER JOIN liga AS L ON L.id = S.liga_id AND COALESCE(L.is_reserve,0) = 0
			WHERE M.spieltyp = 'Pokalspiel' AND COALESCE(TRIM(M.pokalname),'') != ''";
		$res = @$db->connection->query($sql);
		$count = 0;
		if ($res) {
			while ($row = $res->fetch_array()) {
				if (self::_isInternationalPokalCup($db, (string) ($row['cup_name'] ?? ''))) {
					$count++;
				}
			}
			$res->free();
		}
		return $count;
	}

	/**
	 * @return array<int,string>
	 */
	public static function getDistinctLandsForFilter(DbConnection $db) {
		$res = $db->querySelect(
			'DISTINCT L.land AS land',
			'verein AS V INNER JOIN liga AS L ON L.id = V.liga_id',
			"V.status = '1' AND V.nationalteam != '1' AND COALESCE(V.is_reserve,0) = 0 AND COALESCE(L.is_reserve,0) = 0 AND COALESCE(V.team_type,'first') != 'reserve' AND L.land IS NOT NULL AND L.land != '' ORDER BY L.land ASC",
			array()
		);
		$out = array();
		while ($row = $res->fetch_array()) {
			$l = trim((string) ($row['land'] ?? ''));
			if (strlen($l)) {
				$out[] = $l;
			}
		}
		$res->free();
		return $out;
	}

	private static function _hasColumn(DbConnection $db, $table, $column) {
		$res = $db->connection->query('SHOW COLUMNS FROM `' . $table . "` LIKE '" . $db->connection->real_escape_string($column) . "'");
		if (!$res) {
			return false;
		}
		$ok = ($res->num_rows > 0);
		$res->free();
		return $ok;
	}
}
