<?php
if (!class_exists('MatchPlayerStatsConsistencyService', false)) {
	require_once dirname(__FILE__) . '/MatchPlayerStatsConsistencyService.class.php';
}

/**
 * Spielerprofil: Saison- und Karriere-Statistik pro Wettbewerb (Tabellenansicht).
 */
class PlayerProfileStatsService {

	/**
	 * @return bool
	 */
	public static function isGoalkeeperRow(array $player) {
		$pm = isset($player['player_position_main']) ? (string) $player['player_position_main'] : '';
		$pg = isset($player['player_position']) ? (string) $player['player_position'] : '';
		return ($pm === 'T') || (strcasecmp($pg, 'Torwart') === 0);
	}

	/**
	 * @param DbConnection $db
	 * @param int $playerId
	 * @param bool $currentSeasonOnly true: nur Saisons mit saison.beendet = '0'
	 * @return array{rows: array<int,array<string,mixed>>, totals: array<string,mixed>}
	 */
	public static function getCompetitionStats(DbConnection $db, $playerId, $currentSeasonOnly) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return array('rows' => array(), 'totals' => self::_emptyTotals());
		}
		if (class_exists('MatchPlayerStatsConsistencyService')) {
			MatchPlayerStatsConsistencyService::syncCompletedMatchesForPlayer($db, $playerId, $currentSeasonOnly);
		}

		$subIn = self::_buildSubSumExpr('rein', $playerId);
		$subOut = self::_buildSubSumExpr('raus', $playerId);
		$motmExpr = '0';
		if (class_exists('MatchAwardsService') && MatchAwardsService::ensureSchema($db)) {
			$motmExpr = 'COUNT(DISTINCT CASE WHEN M.motm_player_id = S.spieler_id THEN M.id ELSE NULL END)';
		}

		$seasonFilter = '';
		if ($currentSeasonOnly) {
			$seasonFilter = " AND M.saison_id IN (SELECT id FROM saison WHERE beendet = '0') ";
		}

		$sql = '
			SELECT
				CASE
					WHEN M.spieltyp = \'Ligaspiel\' THEN CONCAT(\'L-\', COALESCE(L.id, 0))
					WHEN M.spieltyp = \'Pokalspiel\' AND M.pokalname IS NOT NULL AND M.pokalname != \'\' THEN CONCAT(\'P-\', M.pokalname)
					ELSE \'F\'
				END AS comp_key,
				MAX(
					CASE
						WHEN M.spieltyp = \'Ligaspiel\' AND M.saison_id IS NOT NULL THEN COALESCE(L.name, \'Liga\')
						WHEN M.spieltyp = \'Pokalspiel\' AND M.pokalname IS NOT NULL AND M.pokalname != \'\' THEN M.pokalname
						ELSE \'Freundschaftsspiele\'
					END
				) AS comp_label,
				MAX(COALESCE(NULLIF(TRIM(LP.logo), \'\'), NULLIF(TRIM(L.logo), \'\'))) AS league_logo,
				GROUP_CONCAT(DISTINCT NULLIF(TRIM(TEAM.bild), \'\') SEPARATOR \'|\') AS team_logos,
				COUNT(*) AS matches,
				SUM(S.tore) AS goals,
				SUM(S.assists) AS assists,
				SUM(S.karte_gelb) AS yellow,
				SUM(S.karte_rot) AS red,
				SUM(S.minuten_gespielt) AS minutes,
				AVG(CASE WHEN S.note > 0 THEN S.note ELSE NULL END) AS grade_avg,
				SUM(' . $subIn . ') AS sub_in,
				SUM(' . $subOut . ') AS sub_out,
				SUM(
					CASE
						WHEN (S.position_main = \'T\' OR S.position = \'Torwart\')
						THEN IF(S.team_id = M.home_verein, M.gast_tore, M.home_tore)
						ELSE 0
					END
				) AS goals_against,
				SUM(
					CASE
						WHEN (S.position_main = \'T\' OR S.position = \'Torwart\')
							AND IF(S.team_id = M.home_verein, M.gast_tore, M.home_tore) = 0
						THEN 1 ELSE 0
					END
				) AS clean_sheets,
				' . $motmExpr . ' AS spieler_des_spiels,
				COUNT(DISTINCT CASE
					WHEN M.spieltyp = \'Ligaspiel\' AND TOD.player_id IS NOT NULL
					THEN CONCAT(M.saison_id, \'-\', M.spieltag)
					ELSE NULL
				END) AS elf_des_tages,
				(
					SELECT COUNT(*)
					FROM teamoftheday TY
					WHERE TY.player_id = S.spieler_id AND COALESCE(TY.statistic_id, 1) = 2
				) AS elf_des_jahres
			FROM spiel_berechnung AS S
			INNER JOIN spiel AS M ON M.id = S.spiel_id
			INNER JOIN verein AS TEAM ON TEAM.id = S.team_id
			LEFT JOIN teamoftheday AS TOD
				ON TOD.season_id = M.saison_id
				AND TOD.matchday = M.spieltag
				AND TOD.player_id = S.spieler_id
			LEFT JOIN saison AS SEAS ON SEAS.id = M.saison_id
			LEFT JOIN liga AS L ON L.id = SEAS.liga_id
			LEFT JOIN liga AS LP ON LP.id = L.base_league_id AND (L.is_reserve = 1 OR L.is_reserve = \'1\')
			WHERE S.spieler_id = ' . $playerId . "
				AND S.minuten_gespielt > 0
				AND M.berechnet = '1'
				AND (M.spieltyp != 'Freundschaft' OR TEAM.nationalteam = '1')
				" . $seasonFilter . '
			GROUP BY comp_key
			ORDER BY comp_label ASC';

		$rows = array();
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$rows[] = self::_normalizeRow($db, $row);
			}
			$res->free();
		}

		return array(
			'rows' => $rows,
			'totals' => self::_computeTotals($rows),
		);
	}

	public static function getAvailableSeasonIds(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) {
			return array();
		}
		$ids = array();
		$sql = "SELECT DISTINCT M.saison_id AS sid
			FROM spiel_berechnung S
			INNER JOIN spiel M ON M.id = S.spiel_id
			WHERE S.spieler_id = " . $playerId . "
				AND S.minuten_gespielt > 0
				AND M.berechnet = '1'
				AND M.saison_id IS NOT NULL AND M.saison_id > 0
			ORDER BY M.saison_id DESC";
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$ids[] = (int) ($row['sid'] ?? 0);
			}
			$res->free();
		}
		return $ids;
	}

	public static function getCurrentSeasonId(DbConnection $db) {
		$res = $db->querySelect('id', 'saison', "beendet = '0' ORDER BY id DESC", array(), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) { $res->free(); }
		return $row ? (int) $row['id'] : 0;
	}

	public static function getSeasonMatchData(DbConnection $db, $playerId, $seasonId, $scope, $compKey = '') {
		$playerId = (int) $playerId;
		$seasonId = (int) $seasonId;
		$scope = (string) $scope;
		$compKey = trim((string) $compKey);
		if ($playerId < 1 || $seasonId < 1) {
			return self::_emptyMatchData();
		}
		$where = self::_buildMatchDataWhere($db, $playerId, $seasonId, $scope, $compKey);

		$sql = "SELECT
			COUNT(*) AS matches,
			SUM(COALESCE(S.minuten_gespielt,0)) AS minutes,
			SUM(COALESCE(S.tore,0)) AS goals,
			SUM(COALESCE(S.assists,0)) AS assists,
			AVG(CASE WHEN S.note > 0 THEN S.note ELSE NULL END) AS grade_avg,
			SUM(COALESCE(S.shoots,0)) AS shoots,
			SUM(COALESCE(S.shots_on_target,0)) AS shots_on_target,
			SUM(COALESCE(S.big_chances_missed,0)) AS big_chances_missed,
			SUM(COALESCE(S.goals_inside_box,0)) AS goals_inside_box,
			SUM(COALESCE(S.goals_outside_box,0)) AS goals_outside_box,
			SUM(COALESCE(S.dribbles_won,0)) AS dribbles_won,
			SUM(COALESCE(S.passes_successed,0)) AS passes_successed,
			SUM(COALESCE(S.passes_failed,0)) AS passes_failed,
			SUM(COALESCE(S.wontackles,0)) AS wontackles,
			SUM(COALESCE(S.losttackles,0)) AS losttackles,
			SUM(COALESCE(S.interceptions,0)) AS interceptions,
			SUM(COALESCE(S.fouls_committed,0)) AS fouls_committed,
			SUM(COALESCE(S.fouls_suffered,0)) AS fouls_suffered,
			SUM(COALESCE(S.ball_losses,0)) AS ball_losses,
			SUM(COALESCE(S.blocked_shots,0)) AS blocked_shots,
			SUM(COALESCE(S.errors_leading_to_shots,0)) AS errors_leading_to_shots,
			SUM(COALESCE(S.errors_leading_to_goals,0)) AS errors_leading_to_goals,
			SUM(COALESCE(S.ball_wins_final_third,0)) AS ball_wins_final_third,
			SUM(COALESCE(S.recoveries,0)) AS recoveries,
			SUM(COALESCE(S.sprint_duels_won,0)) AS sprint_duels_won,
			SUM(COALESCE(S.run_distance_m,0)) AS run_distance_m,
			SUM(COALESCE(S.saves,0)) AS saves,
			SUM(COALESCE(S.saves_inside_box,0)) AS saves_inside_box,
			SUM(COALESCE(S.saves_outside_box,0)) AS saves_outside_box,
			SUM(COALESCE(S.goalkeeper_catches,0)) AS goalkeeper_catches,
			SUM(COALESCE(S.goalkeeper_parries,0)) AS goalkeeper_parries,
			SUM(COALESCE(S.goals_conceded_inside_box,0)) AS goals_conceded_inside_box,
			SUM(COALESCE(S.goals_conceded_outside_box,0)) AS goals_conceded_outside_box
			FROM spiel_berechnung S
			INNER JOIN spiel M ON M.id = S.spiel_id
			INNER JOIN verein TEAM ON TEAM.id = S.team_id
			LEFT JOIN saison SEAS ON SEAS.id = M.saison_id
			LEFT JOIN liga L ON L.id = SEAS.liga_id
			WHERE " . $where . " LIMIT 1";
		$res = @$db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : null;
		if ($res) { $res->free(); }
		if (!$row) {
			return self::_emptyMatchData();
		}
		return self::_buildMatchDataPayload($row);
	}

	public static function getSeasonCompetitionOptions(DbConnection $db, $playerId, $seasonId, $scope) {
		$playerId = (int) $playerId;
		$seasonId = (int) $seasonId;
		if ($playerId < 1 || $seasonId < 1) {
			return array();
		}
		$where = self::_buildMatchDataWhere($db, $playerId, $seasonId, (string) $scope, '');
		$sql = "SELECT
			CASE
				WHEN M.spieltyp = 'Ligaspiel' THEN CONCAT('L-', COALESCE(L.id, 0))
				WHEN M.spieltyp = 'Pokalspiel' AND M.pokalname IS NOT NULL AND M.pokalname != '' THEN CONCAT('P-', M.pokalname)
				ELSE 'F'
			END AS comp_key,
			MAX(
				CASE
					WHEN M.spieltyp = 'Ligaspiel' AND M.saison_id IS NOT NULL THEN COALESCE(L.name, 'Liga')
					WHEN M.spieltyp = 'Pokalspiel' AND M.pokalname IS NOT NULL AND M.pokalname != '' THEN M.pokalname
					ELSE 'Freundschaftsspiele'
				END
			) AS comp_label
			FROM spiel_berechnung S
			INNER JOIN spiel M ON M.id = S.spiel_id
			INNER JOIN verein TEAM ON TEAM.id = S.team_id
			LEFT JOIN saison SEAS ON SEAS.id = M.saison_id
			LEFT JOIN liga L ON L.id = SEAS.liga_id
			WHERE " . $where . "
			GROUP BY comp_key
			ORDER BY comp_label ASC";
		$options = array();
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$key = isset($row['comp_key']) ? (string) $row['comp_key'] : '';
				$label = isset($row['comp_label']) ? trim((string) $row['comp_label']) : '';
				if ($key !== '' && $label !== '') {
					$options[] = array('key' => $key, 'label' => $label);
				}
			}
			$res->free();
		}
		return $options;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getSeasonMatchList(DbConnection $db, $playerId, $seasonId, $scope, $compKey = '', $limit = 20) {
		$playerId = (int) $playerId;
		$seasonId = (int) $seasonId;
		$limit = max(1, min(50, (int) $limit));
		$compKey = trim((string) $compKey);
		if ($playerId < 1 || $seasonId < 1) {
			return array();
		}
		$where = self::_buildMatchDataWhere($db, $playerId, $seasonId, (string) $scope, $compKey);
		$sql = "SELECT
			M.id AS match_id,
			M.datum AS match_ts,
			M.home_verein AS home_team_id,
			M.gast_verein AS guest_team_id,
			M.home_tore AS home_goals,
			M.gast_tore AS guest_goals,
			S.team_id AS player_team_id,
			S.minuten_gespielt AS minutes,
			S.tore AS goals,
			S.assists AS assists,
			S.note AS grade,
			S.position AS player_position,
			S.position_main AS player_position_main,
			CASE
				WHEN M.spieltyp = 'Ligaspiel' THEN CONCAT('L-', COALESCE(L.id, 0))
				WHEN M.spieltyp = 'Pokalspiel' AND M.pokalname IS NOT NULL AND M.pokalname != '' THEN CONCAT('P-', M.pokalname)
				ELSE 'F'
			END AS comp_key,
			CASE
				WHEN M.spieltyp = 'Ligaspiel' AND M.saison_id IS NOT NULL THEN COALESCE(L.name, 'Liga')
				WHEN M.spieltyp = 'Pokalspiel' AND M.pokalname IS NOT NULL AND M.pokalname != '' THEN M.pokalname
				ELSE 'Freundschaft'
			END AS comp_label,
			MAX(COALESCE(NULLIF(TRIM(LP.logo), ''), NULLIF(TRIM(L.logo), ''))) AS league_logo,
			OH.name AS home_name,
			OG.name AS guest_name,
			OH.bild AS home_logo,
			OG.bild AS guest_logo
			FROM spiel_berechnung S
			INNER JOIN spiel M ON M.id = S.spiel_id
			INNER JOIN verein TEAM ON TEAM.id = S.team_id
			INNER JOIN verein OH ON OH.id = M.home_verein
			INNER JOIN verein OG ON OG.id = M.gast_verein
			LEFT JOIN saison SEAS ON SEAS.id = M.saison_id
			LEFT JOIN liga L ON L.id = SEAS.liga_id
			LEFT JOIN liga LP ON LP.id = L.base_league_id AND (L.is_reserve = 1 OR L.is_reserve = '1')
			WHERE " . $where . "
			GROUP BY M.id
			ORDER BY M.datum DESC
			LIMIT " . $limit;
		$rows = array();
		$res = @$db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$rows[] = self::_normalizeMatchListRow($db, $row);
			}
			$res->free();
		}
		return $rows;
	}

	/** Detail modal for the player profile statistics tables. */
	public static function getDetailSeasonOptions(DbConnection $db, $playerId) {
		$out = array();
		$sql = "SELECT DISTINCT M.saison_id AS id,COALESCE(NULLIF(SE.name,''),CONCAT('Saison ',M.saison_id)) AS label
			FROM spiel_berechnung S INNER JOIN spiel M ON M.id=S.spiel_id
			LEFT JOIN saison SE ON SE.id=M.saison_id
			WHERE S.spieler_id=" . (int) $playerId . " AND S.minuten_gespielt>0 AND M.berechnet='1' AND M.saison_id>0
			ORDER BY M.saison_id DESC";
		$res = @$db->connection->query($sql);
		while ($res && ($row = $res->fetch_assoc())) $out[] = array('id'=>(int)$row['id'],'label'=>(string)$row['label']);
		if ($res) $res->free();
		return $out;
	}

	public static function getDetailTeamOptions(DbConnection $db, $playerId, $seasonId = 0) {
		$where = self::_detailWhere($db, $playerId, $seasonId, 0, '');
		$out = array();
		$res = @$db->connection->query("SELECT DISTINCT TEAM.id,TEAM.name,TEAM.bild FROM spiel_berechnung S INNER JOIN spiel M ON M.id=S.spiel_id INNER JOIN verein TEAM ON TEAM.id=S.team_id WHERE " . $where . " ORDER BY TEAM.name");
		while ($res && ($row = $res->fetch_assoc())) $out[] = array('id'=>(int)$row['id'],'name'=>(string)$row['name'],'logo'=>(string)$row['bild']);
		if ($res) $res->free();
		return $out;
	}

	public static function getDetailCompetitionOptions(DbConnection $db, $playerId, $seasonId = 0, $teamId = 0) {
		$where = self::_detailWhere($db, $playerId, $seasonId, $teamId, '');
		$sql = "SELECT " . self::_competitionKeySql() . " AS comp_key," . self::_competitionLabelSql() . " AS comp_label
			FROM spiel_berechnung S INNER JOIN spiel M ON M.id=S.spiel_id LEFT JOIN saison SE ON SE.id=M.saison_id LEFT JOIN liga L ON L.id=SE.liga_id
			WHERE " . $where . " GROUP BY comp_key,comp_label ORDER BY comp_label";
		$out=array(); $res=@$db->connection->query($sql);
		while ($res && ($row=$res->fetch_assoc())) $out[]=array('key'=>(string)$row['comp_key'],'label'=>(string)$row['comp_label']);
		if ($res) $res->free(); return $out;
	}

	public static function getDetailPayload(DbConnection $db, $playerId, $seasonId = 0, $teamId = 0, $compKey = '') {
		$where=self::_detailWhere($db,$playerId,$seasonId,$teamId,$compKey);
		$from = 'FROM spiel_berechnung S INNER JOIN spiel M ON M.id=S.spiel_id INNER JOIN verein TEAM ON TEAM.id=S.team_id LEFT JOIN saison SE ON SE.id=M.saison_id LEFT JOIN liga L ON L.id=SE.liga_id';
		$base = $from.' WHERE '.$where;
		$columns = array_column($db->connection->query('SHOW COLUMNS FROM spiel_berechnung')->fetch_all(MYSQLI_ASSOC), 'Field');
		$select = self::performanceSelect($columns);
		$res=@$db->connection->query("SELECT ".$select." ".$base); $total=$res?$res->fetch_assoc():array(); if($res)$res->free();
		$rows=array();
		$sql="SELECT ".self::_competitionKeySql()." comp_key,".self::_competitionLabelSql()." comp_label,".$select." ".$base." GROUP BY comp_key,comp_label ORDER BY comp_label";
		$res=@$db->connection->query($sql); while($res&&($row=$res->fetch_assoc()))$rows[]=self::_detailNormalize($row); if($res)$res->free();
		$positions=array();
		$res=@$db->connection->query("SELECT COALESCE(NULLIF(S.position,''),NULLIF(S.position_main,''),'–') position,COUNT(*) matches,SUM(S.minuten_gespielt) minutes,SUM(S.tore) goals,SUM(S.assists) assists,AVG(CASE WHEN S.note>0 THEN S.note ELSE NULL END) grade_avg ".$base." GROUP BY 1 ORDER BY minutes DESC");
		while($res&&($row=$res->fetch_assoc()))$positions[]=self::_detailNormalize($row); if($res)$res->free();
		$careerBase = $from.' WHERE '
			.self::_detailWhere($db, $playerId, 0, 0, '')." AND M.spieltyp IN ('Ligaspiel','Pokalspiel')";
		$career = [];
		$result = $db->connection->query("SELECT COALESCE(NULLIF(SE.name,''),'') AS season_name,
			TEAM.id AS team_id, TEAM.name AS team_name, TEAM.bild AS crest,
			COUNT(*) AS matches, SUM(S.tore) AS goals, SUM(S.assists) AS assists,
			SUM(S.minuten_gespielt) AS minutes,SUM(S.karte_gelb) AS yellow,SUM(S.karte_rot) AS red,
			AVG(CASE WHEN S.note BETWEEN 1 AND 6 THEN S.note END) AS grade_avg
			".$careerBase." GROUP BY season_name, TEAM.id, TEAM.name, TEAM.bild
			ORDER BY MAX(M.datum) DESC, TEAM.name ASC");
		if ($result) {
			$career = $result->fetch_all(MYSQLI_ASSOC);
			$result->free();
		}
		return ['totals'=>self::_detailNormalize(is_array($total)?$total:[]),'competitions'=>$rows,
			'positions'=>$positions,'career'=>$career];
	}

    private static function performanceSelect(array $columns = null): string {
        $select = "COUNT(*) matches,SUM(COALESCE(S.tore,0)) goals,SUM(COALESCE(S.assists,0)) assists,SUM(COALESCE(S.karte_gelb,0)) yellow,SUM(COALESCE(S.karte_rot,0)) red,SUM(COALESCE(S.minuten_gespielt,0)) minutes,AVG(CASE WHEN S.note>0 THEN S.note ELSE NULL END) grade_avg,SUM(COALESCE(S.shoots,0)) shoots,SUM(COALESCE(S.shots_on_target,0)) shots_on_target,SUM(COALESCE(S.dribbles_won,0)) dribbles_won,SUM(COALESCE(S.passes_successed,0)) passes_successed,SUM(COALESCE(S.passes_failed,0)) passes_failed,SUM(COALESCE(S.wontackles,0)) wontackles,SUM(COALESCE(S.losttackles,0)) losttackles,SUM(COALESCE(S.interceptions,0)) interceptions,SUM(COALESCE(S.blocked_shots,0)) blocked_shots,SUM(COALESCE(S.fouls_committed,0)) fouls_committed,SUM(COALESCE(S.fouls_suffered,0)) fouls_suffered,SUM(COALESCE(S.saves,0)) saves";
        if ($columns === null) {
            return $select;
        }
        $select = str_replace('AVG(CASE WHEN S.note>0 THEN S.note ELSE NULL END)', 'AVG(CASE WHEN S.note BETWEEN 1 AND 6 THEN S.note END)', $select);
        $select = preg_replace('/SUM\(COALESCE\(S\.(\w+),0\)\)/', 'SUM(S.$1)', $select);
        $select .= ',COUNT(CASE WHEN S.note BETWEEN 1 AND 6 THEN 1 END) rated';
        foreach (['passes_successed','passes_failed','wontackles','losttackles'] as $field) {
            if (in_array($field, $columns, true)) {
                $select .= ',COUNT(S.'.$field.') '.$field.'_coverage';
            }
        }
        return preg_replace_callback('/SUM\(S\.(\w+)\)/', static function ($match) use ($columns) {
            return in_array($match[1], $columns, true)
                ? 'CASE WHEN COUNT(S.'.$match[1].')=COUNT(*) THEN '.$match[0].' END' : 'NULL';
        }, $select);
    }

    /** Canonical, completed senior appearances, including previous clubs. The newest saved row replaces older snapshots. */
    public static function getOfficePerformance(DbConnection $db, array $playerIds, bool $recent = false, bool $youth = false, ?array $detail = null): array {
        $ids = implode(',', array_unique(array_filter(array_map('intval', $playerIds))));
        if ($ids === '') {
            return [];
        }
        $source = $youth ? 'youthmatch_player' : 'spiel_berechnung';
        $columns = array_column($db->connection->query('SHOW COLUMNS FROM '.$source)->fetch_all(MYSQLI_ASSOC), 'Field');
        $published = '';
        if ($youth) {
            $fields = ['player_id'=>'spieler_id','match_id'=>'spiel_id','minutes_played'=>'minuten_gespielt','grade'=>'note','goals'=>'tore','card_yellow'=>'karte_gelb','card_red'=>'karte_rot'];
            $selectFields = ['Y.*'];
            foreach ($fields as $original=>$alias) {
                if (!in_array($original,$columns,true)) return [];
                $columns[] = $alias;
                $selectFields[] = 'Y.'.$original.' '.$alias;
            }
            $base = ' FROM (SELECT '.implode(',',$selectFields)." FROM youthmatch_player Y WHERE player_id IN ($ids)) S
                JOIN (SELECT Y.*,Y.youth_saison_id saison_id,Y.matchdate datum,Y.home_team_id home_verein,Y.guest_team_id gast_verein,
                    Y.home_goals home_tore,Y.guest_goals gast_tore,Y.simulated berechnet FROM youthmatch Y) M ON M.id=S.spiel_id
                LEFT JOIN saison SE ON SE.id=M.saison_id LEFT JOIN youth_league L ON L.id=M.youth_league_id";
            $key = "IF(M.youth_league_match=1,CONCAT('YL-',COALESCE(L.id,0)),'F')";
            $label = "IF(M.youth_league_match=1,COALESCE(L.name,'Jugendliga'),'Jugendfreundschaftsspiele')";
        } else {
            if (class_exists('LiveMatchPresentationService') && LiveMatchPresentationService::isEnabled()
                && $db->connection->query("SHOW COLUMNS FROM spiel LIKE 'live_presentation_started_at'")->num_rows
                && $db->connection->query("SHOW COLUMNS FROM spiel LIKE 'live_presentation_finished'")->num_rows) {
                $published = ' AND (COALESCE(M.live_presentation_finished,0)=1 OR (COALESCE(M.live_presentation_started_at,0)=0 AND M.datum<='.(int)getNowAsTimestamp().'))';
            }
            $base = " FROM spiel_berechnung S
                JOIN (SELECT MAX(id) id FROM spiel_berechnung WHERE spieler_id IN ($ids) GROUP BY spieler_id,spiel_id) Latest ON Latest.id=S.id
                JOIN spiel M ON M.id=S.spiel_id
                LEFT JOIN saison SE ON SE.id=M.saison_id LEFT JOIN liga L ON L.id=SE.liga_id";
            $key = self::_competitionKeySql();
            $label = self::_competitionLabelSql();
        }
        $matchColumns = array_column($db->connection->query('SHOW COLUMNS FROM '.($youth?'youthmatch':'spiel'))->fetch_all(MYSQLI_ASSOC), 'Field');
        $where = " WHERE S.minuten_gespielt>0 AND M.berechnet='1'".$published;
        foreach (['cancelled','is_cancelled','abgesagt'] as $field) {
            if (in_array($field,$matchColumns,true)) $where .= ' AND COALESCE(M.'.$field.',0)=0';
        }
        if (in_array('status',$matchColumns,true)) $where .= " AND LOWER(COALESCE(M.status,'')) NOT IN ('cancelled','canceled','abgesagt')";
        if ($detail !== null) {
            if (str_contains($ids, ',')) throw new InvalidArgumentException('Spielerdetails benötigen genau einen Spieler.');
            return self::officeDetail($db, $columns, $base, $where, $key, $label, $youth, $detail);
        }
        if ($recent) {
            $assists = in_array('assists', $columns, true) ? 'S.assists' : 'NULL';
            $sql = "SELECT * FROM (SELECT M.id match_id,M.datum match_ts,COALESCE(M.saison_id,0) season_id,$key comp_key,$label comp_label,
                S.team_id=M.home_verein is_home,S.minuten_gespielt minutes,S.tore goals,$assists assists,
                CASE WHEN S.note BETWEEN 1 AND 6 THEN S.note END grade,
                IF(S.team_id=M.home_verein,G.name,H.name) opponent_name,
                IF(S.team_id=M.home_verein,G.bild,H.bild) opponent_logo,
                M.home_tore home_goals,M.gast_tore guest_goals,
                ROW_NUMBER() OVER(PARTITION BY M.saison_id ORDER BY M.datum DESC,M.id DESC) season_rank,
                ROW_NUMBER() OVER(PARTITION BY M.saison_id,$key ORDER BY M.datum DESC,M.id DESC) comp_rank
                $base JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
                $where) recent WHERE season_rank<=5 OR comp_rank<=5 ORDER BY match_ts DESC,match_id DESC";
            return $db->connection->query($sql)->fetch_all(MYSQLI_ASSOC);
        }
        $select = self::performanceSelect($columns);
        $starts = self::officeStartField($base,$youth);
        $select .= ",CASE WHEN COUNT($starts)=COUNT(*) THEN SUM($starts) END starts";
        $select .= self::officeExtraMetrics($columns);
        $prefix = 'SELECT S.spieler_id player_id,COALESCE(M.saison_id,0) season_id,MAX(SE.name) season_label,';
        $all = "$prefix '' comp_key,'' comp_label,NULL league_logo,$select $base $where GROUP BY S.spieler_id,season_id";
        $logo = !$youth && $db->connection->query("SHOW COLUMNS FROM liga LIKE 'logo'")->num_rows ? 'MAX(L.logo)' : 'NULL';
        $competitions = "$prefix $key comp_key,$label comp_label,$logo league_logo,$select $base $where GROUP BY S.spieler_id,season_id,comp_key,comp_label";
        $result = [];
        $competitionLogos = [];
        foreach ($db->connection->query($all.' UNION ALL '.$competitions)->fetch_all(MYSQLI_ASSOC) as $row) {
            $row = self::officeRatios($row);
            if (str_starts_with($row['comp_key'], 'P-')) {
                $competitionLogos[$row['comp_key']] ??= self::_lookupCupLogoFile($db,$row['comp_label']);
                $row['league_logo'] = $competitionLogos[$row['comp_key']];
                $row['logo_folder'] = 'cup';
            }
            $row['logo_folder'] ??= 'league';
            $result[(int)$row['player_id']][] = $row;
        }
        return $result;
    }

    private static function officeExtraMetrics(array $columns): string {
        $select = '';
        foreach (['recoveries','goals_conceded_inside_box','goals_conceded_outside_box','key_passes','clearances',
                  'progressive_passes','crosses','crosses_successed','dribbles_attempted','chances_created',
                  'clean_sheets','penalties_saved','ballcontacts'] as $field) {
            if (in_array($field,$columns,true)) $select .= ",CASE WHEN COUNT(S.$field)=COUNT(*) THEN SUM(S.$field) END $field";
        }
        foreach (['karte_gelb_rot'=>'yellow_red','card_yellow_red'=>'yellow_red'] as $field=>$alias) {
            if (in_array($field,$columns,true)) { $select .= ",CASE WHEN COUNT(S.$field)=COUNT(*) THEN SUM(S.$field) END $alias"; break; }
        }
        return $select;
    }

    private static function officeRatios(array $row): array {
        foreach (['pass'=>['passes_successed','passes_failed'],'tackle'=>['wontackles','losttackles']] as $name=>[$won,$lost]) {
            $attempts = ($row[$won] ?? 0)+($row[$lost] ?? 0);
            $covered = ($row[$won.'_coverage'] ?? 0)==$row['matches'] && ($row[$lost.'_coverage'] ?? 0)==$row['matches'];
            $row[$name.'_quote'] = $covered && $attempts ? 100*$row[$won]/$attempts : null;
        }
        return $row;
    }

    private static function officeStartField(string &$base, bool $youth): string {
        // Youth shirt slots start at 1 for both the starting XI and the bench.
        if ($youth) return 'NULL';
        // Match-report formation snapshot. An incomplete XI cannot establish bench status.
        $slots = array_map(static fn($n)=>'A.spieler'.$n,range(1,11));
        $base .= ' LEFT JOIN aufstellung A ON A.id=(SELECT MAX(F.id) FROM aufstellung F WHERE F.match_id=M.id AND F.verein_id=S.team_id)';
        $complete = implode(' AND ',array_map(static fn($slot)=>$slot.'>0',$slots));
        return 'CASE WHEN '.$complete.' THEN S.spieler_id IN ('.implode(',',$slots).') END';
    }

    private static function officeDetail(DbConnection $db, array $columns, string $base, string $where, string $key, string $label, bool $youth, array $selection): array {
        $teamColumns = array_column($db->connection->query('SHOW COLUMNS FROM verein')->fetch_all(MYSQLI_ASSOC),'Field');
        $competitionTable = $youth ? 'youth_league' : 'liga';
        $leagueColumns = array_column($db->connection->query('SHOW COLUMNS FROM '.$competitionTable)->fetch_all(MYSQLI_ASSOC),'Field');
        $logo = in_array('logo',$leagueColumns,true) ? "CASE WHEN $key <> 'F' AND $key NOT LIKE 'P-%' THEN L.logo END" : 'NULL';
        $tier = "'youth'";
        if (!$youth) {
            $reserve = ['TEAM.id='.(int)($selection['reserve_club']??0)];
            if (in_array('is_reserve',$teamColumns,true)) $reserve[] = 'TEAM.is_reserve=1';
            if (in_array('team_type',$teamColumns,true)) $reserve[] = "TEAM.team_type IN ('u23','reserve')";
            $tier = "CASE WHEN TEAM.id IS NULL THEN 'unknown' WHEN ".implode(' OR ',$reserve)." THEN 'reserve' ELSE 'pro' END";
        }
        $positionFields = [];
        foreach (['position_main','position'] as $field) if (in_array($field,$columns,true)) $positionFields[]="NULLIF(TRIM(S.$field),'')";
        $position = $positionFields ? "COALESCE(".implode(',',$positionFields).",'')" : "''";
        $base .= ' LEFT JOIN verein TEAM ON TEAM.id=S.team_id';
        $metadata = "SELECT M.id match_id,M.datum match_ts,COALESCE(M.saison_id,0) season_id,SE.name season_label,
            $key comp_key,$label comp_label,$logo league_logo,$tier tier,S.team_id,TEAM.name team_name,TEAM.bild team_logo,
            $position position,CASE WHEN S.note BETWEEN 1 AND 6 THEN S.note END grade,
            S.minuten_gespielt minutes,S.tore goals,".(in_array('assists',$columns,true)?'S.assists':'NULL')." assists,
            M.home_verein home_id,H.name home_name,H.bild home_logo,M.gast_verein guest_id,G.name guest_name,G.bild guest_logo,
            M.home_tore home_goals,M.gast_tore guest_goals
            $base LEFT JOIN verein H ON H.id=M.home_verein LEFT JOIN verein G ON G.id=M.gast_verein $where
            ORDER BY M.datum DESC,M.id DESC";
        $matches = $db->connection->query($metadata)->fetch_all(MYSQLI_ASSOC);
        $seasons = $seasonAliases = $seasonCalendar = $teams = $tiers = [];
        if (isset($selection['current_scope'])) $tiers[$selection['current_scope']]=true;
        foreach ($matches as &$row) {
            $row['season_id'] = (int)$row['season_id'];
            $row['team_id'] = (int)$row['team_id'];
            $row['season_label'] = $row['season_label'] ?: ($row['season_id'] ? 'Saison '.$row['season_id'] : 'Ohne Saisonzuordnung');
            // Leagues keep separate season IDs. A recorded calendar season can span several clubs.
            if ($row['season_id'] && preg_match('~^(?:Saison\s+)?(\d{4})\s*[/–-]\s*(\d{2}|\d{4})$~u',trim($row['season_label']),$calendar)) {
                $next=(int)$calendar[1]+1;
                if ((int)$calendar[2] === (strlen($calendar[2])===2 ? $next%100 : $next)) {
                    $primary=$seasonCalendar[$calendar[1]]??= $row['season_id'];
                    $seasonAliases[$row['season_id']]=$primary;
                    $row['season_id']=$primary;
                    $row['season_label']=$calendar[1].'/'.substr((string)$next,-2);
                }
            }
            $row['position'] = preg_replace('/\.[A-Za-z]+$/','',trim((string)$row['position']));
            $seasons[$row['season_id']] = $row['season_label'];
            $tiers[$row['tier']] = true;
            if ($row['team_name']) $teams[$row['tier'].':'.$row['team_id']] = ['name'=>$row['team_name'],'tier'=>$row['tier']];
        }
        unset($row);
        $season = $selection['season'] ?? ($matches[0]['season_id'] ?? 'all');
        $season = $seasonAliases[$season] ?? $season;
        $season = array_key_exists($season,$seasons) ? (string)$season : 'all';
        $team = $selection['team'] ?? 'all';
        if ($team !== 'all' && !isset($tiers[$team]) && !isset($teams[$team])) $team = 'all';
        $teamRows = array_values(array_filter($matches,static fn($r)=>$team==='all'||$r['tier']===$team||$r['tier'].':'.$r['team_id']===$team));
        $seasonRows = array_values(array_filter($teamRows,static fn($r)=>$season==='all'||(string)$r['season_id']===$season));
        $period = $selection['period'] ?? 'all';
        $from = $selection['from'] ?? '';
        $to = $selection['to'] ?? '';
        $dateFilter = static function($row) use ($period,$from,$to) {
            if ($period!=='custom') return true;
            if ((int)$row['match_ts']<=0) return false;
            $date=date('Y-m-d',(int)$row['match_ts']);
            return ($from===''||$date>=$from)&&($to===''||$date<=$to);
        };
        $options = [];
        foreach ($seasonRows as $row) $options[$row['comp_key']] = $row['comp_label'];
        $comp = $selection['competition'] ?? '';
        if ($comp !== '@official' && !isset($options[$comp])) $comp = '';
        $compFilter = static fn($r)=>$comp===''||($comp==='@official'?$r['comp_key']!=='F':$r['comp_key']===$comp);
        $baseline = array_values(array_filter($seasonRows,$compFilter));
        $applyPeriod = static function(array $rows) use($period,$dateFilter): array {
            if ($period==='last5'||$period==='last10') return array_slice($rows,0,$period==='last5'?5:10);
            return array_values(array_filter($rows,$dateFilter));
        };
        $selected = $applyPeriod($baseline);
        $history = [];
        foreach (array_filter($teamRows,$compFilter) as $row) $history[$row['season_id']][] = $row;
        $history = array_merge(...array_values(array_map($applyPeriod,$history)));
        $ratedRows = array_values(array_filter($selected,static fn($r)=>$r['grade']!==null));

        // Use the same SQL metrics and grade weights as the contracts table, across all requested groupings.
        $starts = self::officeStartField($base,$youth);

        $scopes = ['total'=>[$selected,"''"],'competition'=>[$selected,'S.office_comp'],'position'=>[$selected,'S.office_position'],
            'season'=>[$history,'CAST(S.office_season AS CHAR)'],'club'=>[$history,"CONCAT(S.office_tier,':',S.team_id)"],
            'season_position'=>[$history,"CONCAT(S.office_season,':',S.office_position)"],
            'season_competition'=>[$history,"CONCAT(S.office_season,':',S.office_comp)"],
            'baseline'=>[$baseline,"''"],'last5'=>[array_slice($ratedRows,0,5),"''"],'last10'=>[array_slice($ratedRows,0,10),"''"],
            'last5_matches'=>[array_slice($selected,0,5),"''"],'last10_matches'=>[array_slice($selected,0,10),"''"]];
        $stats = [];
        $parts = [];
        foreach ($scopes as $scope=>[$rows,$dimension]) {
            if (!$rows) continue;
            $matchIds = implode(',',array_map(static fn($r)=>(int)$r['match_id'],$rows));
            $parts[] = "SELECT '$scope' bucket,CONVERT($dimension USING utf8mb4) COLLATE utf8mb4_bin bucket_key,".self::performanceSelect($columns).self::officeExtraMetrics($columns)
                .",CASE WHEN COUNT(S.office_starts)=COUNT(*) THEN SUM(S.office_starts) END starts,
                MIN(NULLIF(S.office_date,0)) first_ts,MAX(NULLIF(S.office_date,0)) last_ts
                FROM appearances S WHERE S.spiel_id IN ($matchIds) GROUP BY bucket,bucket_key";
        }
        if ($parts) {
            $positionCode = "CASE WHEN LOCATE('.', $position)>0 THEN SUBSTRING_INDEX($position,'.',1) ELSE $position END";
            $rawSeason='COALESCE(M.saison_id,0)';
            $seasonCases='';
            foreach ($seasonAliases as $fromId=>$toId) if ($fromId!==$toId) $seasonCases.=" WHEN $fromId THEN $toId";
            $seasonField=$seasonCases?"CASE $rawSeason$seasonCases ELSE $rawSeason END":$rawSeason;
            $sql = "WITH appearances AS (SELECT S.*,$key office_comp,$tier office_tier,$seasonField office_season,
                $positionCode office_position,$starts office_starts,M.datum office_date $base $where) ".implode(' UNION ALL ',$parts);
            foreach ($db->connection->query($sql)->fetch_all(MYSQLI_ASSOC) as $row) {
                $stats[$row['bucket']][$row['bucket_key']] = self::officeRatios($row);
            }
        }
        $competitions = [];
        foreach (array_merge($baseline,$selected) as $row) {
            $code = $row['comp_key'];
            if (isset($competitions[$code])) continue;
            $cup = str_starts_with($code,'P-');
            $competitions[$code] = ['key'=>$code,'name'=>$row['comp_label'],'file'=>$cup?self::_lookupCupLogoFile($db,$row['comp_label']):$row['league_logo'],
                'folder'=>$cup?'cup':'league','stats'=>$stats['competition'][$code]??null];
        }
        // Career charts also need labels from seasons that are outside the current view.
        foreach ($history as $row) {
            $code = $row['comp_key'];
            $competitions[$code] ??= ['key'=>$code,'name'=>$row['comp_label'],'file'=>null,'folder'=>'league','stats'=>null];
        }
        $appearances = static fn($rows)=>array_slice($rows,0,10);
        return [
            'filters'=>compact('season','team','period','from','to','comp'),
            'seasons'=>$seasons,'tiers'=>array_keys($tiers),'teams'=>$teams,'competition_options'=>$options,
            'totals'=>$stats['total']['']??['matches'=>0],
            'competitions'=>array_values($competitions),'positions'=>$stats['position']??[],
            'history'=>$stats['season']??[],'history_clubs'=>$stats['club']??[],
            'history_positions'=>$stats['season_position']??[],'history_competitions'=>$stats['season_competition']??[],
            'baseline'=>$stats['baseline']['']??null,'last5'=>$stats['last5']['']??null,'last10'=>$stats['last10']['']??null,
            'last5_matches'=>$stats['last5_matches']['']??null,'last10_matches'=>$stats['last10_matches']['']??null,
            'recent'=>$appearances($selected),
        ];
    } 

    public static function rfiCyclePerformance(DbConnection $db,int $player,int $cycle): array {
        $columns=array_column(RmdSpotlightService::query($db,'SHOW COLUMNS FROM spiel_berechnung'),'Field');
        $select=self::performanceSelect($columns);
        $where=self::_detailWhere($db,$player,0,0,'');
        $visibility=LeagueVisibilityService::publicFixtureWhere($db);
        $row=RmdSpotlightService::query($db,"SELECT $select FROM spiel_berechnung S
            JOIN spiel M ON M.id=S.spiel_id JOIN saison SE ON SE.id=M.saison_id
            JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
            LEFT JOIN liga L ON L.id=M.liga_id
            WHERE $where AND SE.season_cycle_id=? AND M.spieltyp IN ('Ligaspiel','Pokalspiel') AND $visibility",[$cycle])[0]??[];
        return $row?self::_detailNormalize($row):[];
    }

	private static function _detailWhere(DbConnection $db,$playerId,$seasonId,$teamId,$compKey) {
		$where="S.spieler_id=".(int)$playerId." AND S.id=(SELECT MAX(C.id) FROM spiel_berechnung C WHERE C.spieler_id=S.spieler_id AND C.spiel_id=S.spiel_id) AND S.minuten_gespielt>0 AND M.berechnet='1'";
		if((int)$seasonId>0)$where.=" AND M.saison_id=".(int)$seasonId;
		if((int)$teamId>0)$where.=" AND S.team_id=".(int)$teamId;
		if(trim((string)$compKey)!=='')$where.=" AND (".self::_competitionKeySql().")='".$db->connection->real_escape_string((string)$compKey)."'";
		return $where;
	}
	private static function _competitionKeySql(){return "CASE WHEN M.spieltyp='Ligaspiel' THEN CONCAT('L-',COALESCE(L.id,0)) WHEN M.spieltyp='Pokalspiel' AND M.pokalname IS NOT NULL AND M.pokalname!='' THEN CONCAT('P-',M.pokalname) ELSE 'F' END";}
	private static function _competitionLabelSql(){return "CASE WHEN M.spieltyp='Ligaspiel' THEN COALESCE(L.name,'Liga') WHEN M.spieltyp='Pokalspiel' AND M.pokalname IS NOT NULL AND M.pokalname!='' THEN M.pokalname ELSE 'Freundschaftsspiele' END";}
	private static function _detailNormalize(array $r){$pass=(int)($r['passes_successed']??0)+(int)($r['passes_failed']??0);$duel=(int)($r['wontackles']??0)+(int)($r['losttackles']??0);return array('comp_key'=>(string)($r['comp_key']??''),'comp_label'=>(string)($r['comp_label']??''),'position'=>(string)($r['position']??''),'matches'=>(int)($r['matches']??0),'goals'=>(int)($r['goals']??0),'assists'=>(int)($r['assists']??0),'yellow'=>(int)($r['yellow']??0),'red'=>(int)($r['red']??0),'minutes'=>(int)($r['minutes']??0),'grade_avg'=>(float)($r['grade_avg']??0),'shoots'=>(int)($r['shoots']??0),'shots_on_target'=>(int)($r['shots_on_target']??0),'dribbles_won'=>(int)($r['dribbles_won']??0),'passes'=>(int)($r['passes_successed']??0),'pass_quote'=>$pass?round(((int)($r['passes_successed']??0))*100/$pass,1):0,'tackles'=>(int)($r['wontackles']??0),'tackle_quote'=>$duel?round(((int)($r['wontackles']??0))*100/$duel,1):0,'interceptions'=>(int)($r['interceptions']??0),'blocked_shots'=>(int)($r['blocked_shots']??0),'fouls_committed'=>(int)($r['fouls_committed']??0),'fouls_suffered'=>(int)($r['fouls_suffered']??0),'saves'=>(int)($r['saves']??0));}

	private static function _buildMatchDataWhere(DbConnection $db, $playerId, $seasonId, $scope, $compKey = '') {
		$where = "S.spieler_id = " . (int) $playerId
			. " AND S.minuten_gespielt > 0 AND M.berechnet = '1' AND M.saison_id = " . (int) $seasonId;
		$scope = (string) $scope;
		if ($scope === 'national') {
			$where .= " AND (M.spieltyp = 'Ligaspiel' OR (M.spieltyp = 'Pokalspiel' AND " . self::_sqlIsInternationalCup('M.pokalname', false) . "))";
		} elseif ($scope === 'international') {
			$where .= " AND (M.spieltyp = 'Pokalspiel' AND " . self::_sqlIsInternationalCup('M.pokalname', true) . ")";
		} elseif ($scope === 'nationalteam') {
			$where .= " AND TEAM.nationalteam = '1'";
		}
		$compKey = trim((string) $compKey);
		if ($compKey !== '') {
			$esc = $compKey;
			if ($db->connection) {
				$esc = $db->connection->real_escape_string($compKey);
			}
			$where .= " AND (CASE
				WHEN M.spieltyp = 'Ligaspiel' THEN CONCAT('L-', COALESCE(L.id, 0))
				WHEN M.spieltyp = 'Pokalspiel' AND M.pokalname IS NOT NULL AND M.pokalname != '' THEN CONCAT('P-', M.pokalname)
				ELSE 'F'
			END) = '" . $esc . "'";
		}
		return $where;
	}

	private static function _normalizeMatchListRow(DbConnection $db, array $row) {
		$playerTeamId = (int) ($row['player_team_id'] ?? 0);
		$homeId = (int) ($row['home_team_id'] ?? 0);
		$guestId = (int) ($row['guest_team_id'] ?? 0);
		$homeGoals = (int) ($row['home_goals'] ?? 0);
		$guestGoals = (int) ($row['guest_goals'] ?? 0);
		$isHome = ($playerTeamId === $homeId);
		$oppId = $isHome ? $guestId : $homeId;
		$oppName = $isHome ? (string) ($row['guest_name'] ?? '') : (string) ($row['home_name'] ?? '');
		$oppLogo = $isHome ? (string) ($row['guest_logo'] ?? '') : (string) ($row['home_logo'] ?? '');
		$gf = $isHome ? $homeGoals : $guestGoals;
		$ga = $isHome ? $guestGoals : $homeGoals;
		$resultClass = 'is-draw';
		$resultSuffix = 'Unentschieden';
		if ($gf > $ga) {
			$resultClass = 'is-win';
			$resultSuffix = 'Sieg';
		} elseif ($gf < $ga) {
			$resultClass = 'is-loss';
			$resultSuffix = 'Niederlage';
		}
		$compKey = isset($row['comp_key']) ? (string) $row['comp_key'] : '';
		$compLabel = isset($row['comp_label']) ? trim((string) $row['comp_label']) : '';
		$logoMeta = self::_resolveCompetitionLogoMeta($db, $compKey, $compLabel, $row);
		$grade = isset($row['grade']) ? (float) $row['grade'] : 0.0;
		$gradeClass = 'is-mid';
		if ($grade > 0) {
			if ($grade <= 2.0) {
				$gradeClass = 'is-good';
			} elseif ($grade > 3.5) {
				$gradeClass = 'is-bad';
			}
		}
		$pos = (string) ($row['player_position_main'] ?? '');
		if ($pos === '') {
			$pos = (string) ($row['player_position'] ?? '');
		}
		return array(
			'match_id' => (int) ($row['match_id'] ?? 0),
			'match_ts' => (int) ($row['match_ts'] ?? 0),
			'comp_key' => $compKey,
			'comp_label' => $compLabel,
			'comp_logo_file' => $logoMeta['file'],
			'comp_logo_folder' => $logoMeta['folder'],
			'opponent_id' => $oppId,
			'opponent_name' => $oppName,
			'opponent_logo' => $oppLogo,
			'goals_for' => $gf,
			'goals_against' => $ga,
			'result_text' => $gf . ':' . $ga . ' ' . $resultSuffix,
			'result_class' => $resultClass,
			'minutes' => (int) ($row['minutes'] ?? 0),
			'goals' => (int) ($row['goals'] ?? 0),
			'assists' => (int) ($row['assists'] ?? 0),
			'grade' => $grade,
			'grade_class' => $gradeClass,
			'position' => $pos,
		);
	}

	private static function _sqlIsInternationalCup($field, $positive) {
		$f = (string) $field;
		$cond = "(LOWER(COALESCE(" . $f . ", '')) LIKE '%champion%' OR LOWER(COALESCE(" . $f . ", '')) LIKE '%europa%' OR LOWER(COALESCE(" . $f . ", '')) LIKE '%conference%' OR LOWER(COALESCE(" . $f . ", '')) LIKE '%supercup%' OR LOWER(COALESCE(" . $f . ", '')) LIKE '%uefa%')";
		return $positive ? $cond : ("NOT " . $cond);
	}

	private static function _buildMatchDataPayload(array $row) {
		$minutes = max(0, (int) ($row['minutes'] ?? 0));
		$per90 = function ($v) use ($minutes) {
			$v = (float) $v;
			if ($minutes < 1) { return 0.0; }
			return round(($v / $minutes) * 90.0, 2);
		};
		$passesOk = (int) ($row['passes_successed'] ?? 0);
		$passesFail = (int) ($row['passes_failed'] ?? 0);
		$passesTotal = max(1, $passesOk + $passesFail);
		$tackleWon = (int) ($row['wontackles'] ?? 0);
		$tackleLost = (int) ($row['losttackles'] ?? 0);
		$tackleTotal = max(1, $tackleWon + $tackleLost);
		$shoots = max(0, (int) ($row['shoots'] ?? 0));
		$goals = max(0, (int) ($row['goals'] ?? 0));
		$conv = ($shoots > 0) ? min(100.0, round(($goals * 100.0) / $shoots, 1)) : 0.0;

		$categories = array(
			'angriff' => array(
				array('label' => 'Schüsse', 'value' => $shoots, 'per90' => $per90($shoots)),
				array('label' => 'Schüsse aufs Tor', 'value' => (int) ($row['shots_on_target'] ?? 0), 'per90' => $per90((int) ($row['shots_on_target'] ?? 0))),
				array('label' => 'Großchancen vergeben', 'value' => (int) ($row['big_chances_missed'] ?? 0), 'per90' => $per90((int) ($row['big_chances_missed'] ?? 0))),
				array('label' => 'Tor-Verwertung', 'value_text' => number_format($conv, 1, ',', '.') . '%'),
				array('label' => 'Tore (Strafraum / außerhalb)', 'value_text' => ((int) ($row['goals_inside_box'] ?? 0)) . ' / ' . ((int) ($row['goals_outside_box'] ?? 0))),
				array('label' => 'Erfolgreiche Dribblings', 'value' => (int) ($row['dribbles_won'] ?? 0), 'per90' => $per90((int) ($row['dribbles_won'] ?? 0))),
			),
			'paesse' => array(
				array('label' => 'Passquote', 'value_text' => number_format(($passesOk * 100.0) / $passesTotal, 1, ',', '.') . '% (' . $passesOk . '/' . ($passesOk + $passesFail) . ')'),
				array('label' => 'Ballverluste', 'value' => (int) ($row['ball_losses'] ?? 0), 'per90' => $per90((int) ($row['ball_losses'] ?? 0))),
				array('label' => 'Fehler zu Schüssen', 'value' => (int) ($row['errors_leading_to_shots'] ?? 0), 'per90' => $per90((int) ($row['errors_leading_to_shots'] ?? 0))),
				array('label' => 'Fehler zu Toren', 'value' => (int) ($row['errors_leading_to_goals'] ?? 0), 'per90' => $per90((int) ($row['errors_leading_to_goals'] ?? 0))),
			),
			'verteidigung' => array(
				array('label' => 'Gew. Zweikämpfe', 'value_text' => $tackleWon . '/' . ($tackleWon + $tackleLost) . ' (' . number_format(($tackleWon * 100.0) / $tackleTotal, 1, ',', '.') . '%)'),
				array('label' => 'Abgefangene Bälle', 'value' => (int) ($row['interceptions'] ?? 0), 'per90' => $per90((int) ($row['interceptions'] ?? 0))),
				array('label' => 'Geblockte Schüsse', 'value' => (int) ($row['blocked_shots'] ?? 0), 'per90' => $per90((int) ($row['blocked_shots'] ?? 0))),
				array('label' => 'Ballgewinne letztes Drittel', 'value' => (int) ($row['ball_wins_final_third'] ?? 0), 'per90' => $per90((int) ($row['ball_wins_final_third'] ?? 0))),
				array('label' => 'Zurückgewonnene Bälle', 'value' => (int) ($row['recoveries'] ?? 0), 'per90' => $per90((int) ($row['recoveries'] ?? 0))),
				array('label' => 'Fouls (begangen / erlitten)', 'value_text' => ((int) ($row['fouls_committed'] ?? 0)) . ' / ' . ((int) ($row['fouls_suffered'] ?? 0))),
			),
			'torhueter' => array(
				array('label' => 'Paraden', 'value' => (int) ($row['saves'] ?? 0), 'per90' => $per90((int) ($row['saves'] ?? 0))),
				array('label' => 'Paraden (Strafraum / außerhalb)', 'value_text' => ((int) ($row['saves_inside_box'] ?? 0)) . ' / ' . ((int) ($row['saves_outside_box'] ?? 0))),
				array('label' => 'Gefangene / parierte Bälle', 'value_text' => ((int) ($row['goalkeeper_catches'] ?? 0)) . ' / ' . ((int) ($row['goalkeeper_parries'] ?? 0))),
				array('label' => 'Gegentore (Strafraum / außerhalb)', 'value_text' => ((int) ($row['goals_conceded_inside_box'] ?? 0)) . ' / ' . ((int) ($row['goals_conceded_outside_box'] ?? 0))),
			),
		);
		return array(
			'matches' => max(0, (int) ($row['matches'] ?? 0)),
			'minutes' => $minutes,
			'goals' => $goals,
			'assists' => max(0, (int) ($row['assists'] ?? 0)),
			'grade_avg' => isset($row['grade_avg']) ? (float) $row['grade_avg'] : 0.0,
			'run_distance_m' => max(0, (int) ($row['run_distance_m'] ?? 0)),
			'run_distance_per90_m' => $per90((int) ($row['run_distance_m'] ?? 0)),
			'sprint_duels_won' => max(0, (int) ($row['sprint_duels_won'] ?? 0)),
			'categories' => $categories
		);
	}

	private static function _emptyMatchData() {
		return array(
			'matches' => 0, 'minutes' => 0, 'goals' => 0, 'assists' => 0, 'grade_avg' => 0.0,
			'run_distance_m' => 0, 'run_distance_per90_m' => 0.0, 'sprint_duels_won' => 0,
			'categories' => array('angriff' => array(), 'paesse' => array(), 'verteidigung' => array(), 'torhueter' => array())
		);
	}

	private static function _buildSubSumExpr($kind, $playerId) {
		$playerId = (int) $playerId;
		$parts = array();
		for ($i = 1; $i <= 5; $i++) {
			$parts[] = '(M.home_w' . $i . '_' . $kind . ' = ' . $playerId . ')';
			$parts[] = '(M.gast_w' . $i . '_' . $kind . ' = ' . $playerId . ')';
		}
		return '(' . implode(' + ', $parts) . ')';
	}

	private static function _normalizeRow(DbConnection $db, array $row) {
		$teamLogosRaw = isset($row['team_logos']) ? (string) $row['team_logos'] : '';
		$teamLogos = array();
		if (strlen($teamLogosRaw)) {
			$parts = explode('|', $teamLogosRaw);
			foreach ($parts as $p) {
				$p = trim((string) $p);
				if ($p !== '') {
					$teamLogos[$p] = $p;
				}
			}
			$teamLogos = array_values($teamLogos);
		}

		$compKey = isset($row['comp_key']) ? (string) $row['comp_key'] : '';
		$compLabel = isset($row['comp_label']) ? trim((string) $row['comp_label']) : '';
		$logoMeta = self::_resolveCompetitionLogoMeta($db, $compKey, $compLabel, $row);
		$leagueLogo = $logoMeta['file'];

		return array(
			'comp_key' => $compKey,
			'comp_label' => $compLabel,
			'league_logo' => $leagueLogo,
			'comp_logo_file' => $leagueLogo,
			'comp_logo_folder' => $logoMeta['folder'],
			'team_logos' => $teamLogos,
			'matches' => (int) ($row['matches'] ?? 0),
			'goals' => (int) ($row['goals'] ?? 0),
			'assists' => (int) ($row['assists'] ?? 0),
			'yellow' => (int) ($row['yellow'] ?? 0),
			'yellow_red' => 0,
			'red' => (int) ($row['red'] ?? 0),
			'sub_in' => (int) ($row['sub_in'] ?? 0),
			'sub_out' => (int) ($row['sub_out'] ?? 0),
			'minutes' => (int) ($row['minutes'] ?? 0),
			'grade_avg' => isset($row['grade_avg']) ? (float) $row['grade_avg'] : 0.0,
			'goals_against' => (int) ($row['goals_against'] ?? 0),
			'clean_sheets' => (int) ($row['clean_sheets'] ?? 0),
			'elf_des_tages' => isset($row['elf_des_tages']) ? (int) $row['elf_des_tages'] : null,
			'elf_des_jahres' => isset($row['elf_des_jahres']) ? (int) $row['elf_des_jahres'] : null,
			'spieler_des_spiels' => isset($row['spieler_des_spiels']) ? (int) $row['spieler_des_spiels'] : null,
		);
	}

	/**
	 * Leere Summenzeile (für Templates / Fallback).
	 *
	 * @return array<string,mixed>
	 */
	public static function getEmptyTotals() {
		return self::_emptyTotals();
	}

	private static function _emptyTotals() {
		return array(
			'comp_label' => '',
			'matches' => 0,
			'goals' => 0,
			'assists' => 0,
			'yellow' => 0,
			'yellow_red' => 0,
			'red' => 0,
			'sub_in' => 0,
			'sub_out' => 0,
			'minutes' => 0,
			'grade_avg' => 0.0,
			'goals_against' => 0,
			'clean_sheets' => 0,
			'elf_des_tages' => 0,
			'elf_des_jahres' => 0,
			'spieler_des_spiels' => 0,
		);
	}

	private static function _computeTotals(array $rows) {
		if (!count($rows)) {
			return self::_emptyTotals();
		}
		$t = self::_emptyTotals();
		$t['comp_label'] = 'Σ';
		$gradeNum = 0.0;
		$gradeDen = 0;
		foreach ($rows as $r) {
			$t['matches'] += (int) $r['matches'];
			$t['goals'] += (int) $r['goals'];
			$t['assists'] += (int) $r['assists'];
			$t['yellow'] += (int) $r['yellow'];
			$t['yellow_red'] += (int) $r['yellow_red'];
			$t['red'] += (int) $r['red'];
			$t['sub_in'] += (int) $r['sub_in'];
			$t['sub_out'] += (int) $r['sub_out'];
			$t['minutes'] += (int) $r['minutes'];
			$t['goals_against'] += (int) $r['goals_against'];
			$t['clean_sheets'] += (int) $r['clean_sheets'];
			$t['elf_des_tages'] += (isset($r['elf_des_tages']) ? (int) $r['elf_des_tages'] : 0);
			$t['elf_des_jahres'] = max((int) $t['elf_des_jahres'], (isset($r['elf_des_jahres']) ? (int) $r['elf_des_jahres'] : 0));
			$t['spieler_des_spiels'] += (isset($r['spieler_des_spiels']) ? (int) $r['spieler_des_spiels'] : 0);
			$m = (int) $r['matches'];
			if ($m > 0 && isset($r['grade_avg']) && (float) $r['grade_avg'] > 0) {
				$gradeNum += (float) $r['grade_avg'] * $m;
				$gradeDen += $m;
			}
		}
		if ($gradeDen > 0) {
			$t['grade_avg'] = $gradeNum / $gradeDen;
		}
		return $t;
	}

	/**
	 * @return array{file: string, folder: string}
	 */
	private static function _resolveCompetitionLogoMeta(DbConnection $db, $compKey, $compLabel, array $row) {
		$compKey = (string) $compKey;
		$compLabel = trim((string) $compLabel);
		$leagueFile = isset($row['league_logo']) ? trim((string) $row['league_logo']) : '';

		if (strpos($compKey, 'P-') === 0 && $compLabel !== '') {
			$cupLogo = self::_lookupCupLogoFile($db, $compLabel);
			if ($cupLogo !== '') {
				return array('file' => $cupLogo, 'folder' => 'cup');
			}
		}

		if ($leagueFile !== '') {
			return array('file' => $leagueFile, 'folder' => 'league');
		}

		return array('file' => '', 'folder' => 'league');
	}

	private static function _lookupCupLogoFile(DbConnection $db, $cupName) {
		$cupName = trim((string) $cupName);
		if ($cupName === '' || !self::_dbHasTable($db, 'cup')) {
			return '';
		}

		$candidates = array($cupName);
		if (preg_match('/^(.+?)\s+Saison\s+\d+/iu', $cupName, $m)) {
			$base = trim($m[1]);
			if ($base !== '' && !in_array($base, $candidates, true)) {
				$candidates[] = $base;
			}
		}

		foreach ($candidates as $candidate) {
			$res = $db->querySelect('logo', 'cup', 'name = \'%s\'', $candidate, 1);
			$row = $res->fetch_array();
			$res->free();
			if ($row && !empty($row['logo'])) {
				return trim((string) $row['logo']);
			}
		}

		$likeBase = isset($candidates[1]) ? $candidates[1] : $cupName;
		if ($db->connection && $likeBase !== '') {
			$esc = $db->connection->real_escape_string($likeBase);
			$res = @$db->connection->query(
				"SELECT logo FROM cup WHERE name LIKE '" . $esc . "%' ORDER BY CHAR_LENGTH(name) ASC LIMIT 1"
			);
		} else {
			$res = false;
		}
		if ($res) {
			$row = $res->fetch_assoc();
			$res->free();
			if ($row && !empty($row['logo'])) {
				return trim((string) $row['logo']);
			}
		}

		return '';
	}

	private static function _dbHasTable(DbConnection $db, $table) {
		$table = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $table));
		if ($table === '') {
			return false;
		}
		$res = @$db->connection->query("SHOW TABLES LIKE '" . $table . "'");
		if (!$res) {
			return false;
		}
		$ok = $res->num_rows > 0;
		$res->free();
		return $ok;
	}
}
