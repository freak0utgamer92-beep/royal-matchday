<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

******************************************************/

class TeamOfTheDayModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return TRUE;
	}

	public function getTemplateParameters() {
		$players = array();
		$leagueId = (int) $this->_websoccer->getRequestParameter("leagueid");
		$seasonId = (int) $this->_websoccer->getRequestParameter("seasonid");
		$matchday = (int) $this->_websoccer->getRequestParameter("matchday");
		$maxMatchDay = 0;
		$openMatchesExist = FALSE;

		// leagues
		$leagues = array();
		$lres = $this->_db->querySelect('id AS league_id, land AS league_country, name AS league_name', 'liga', '1=1 ORDER BY land ASC, name ASC');
		while ($lrow = $lres->fetch_array()) {
			$leagues[] = $lrow;
		}
		$lres->free();

		// default league from current user's club
		if ($leagueId < 1) {
			$clubId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
			if ($clubId > 0) {
				$res = $this->_db->querySelect('liga_id', 'verein', 'id = %d', $clubId, 1);
				$row = $res->fetch_array();
				$res->free();
				if ($row) {
					$leagueId = (int) $row['liga_id'];
				}
			}
		}

		// seasons of selected league (navigation only)
		$seasons = array();
		if ($leagueId > 0) {
			$sres = $this->_db->querySelect('id,name,beendet', 'saison', 'liga_id = %d ORDER BY name ASC', $leagueId);
			while ($s = $sres->fetch_array()) {
				$seasons[] = $s;
				if ($seasonId < 1 && !(int) $s['beendet']) {
					$seasonId = (int) $s['id'];
				}
			}
			$sres->free();
			if ($seasonId < 1 && count($seasons)) {
				$seasonId = (int) $seasons[count($seasons) - 1]['id'];
			}
		}

		// max matchday league-wide (robust against bad saison_id values)
		if ($leagueId > 0) {
			$mres = $this->_db->querySelect(
				'MAX(M.spieltag) AS max_matchday',
				'spiel AS M INNER JOIN verein AS H ON H.id = M.home_verein INNER JOIN verein AS G ON G.id = M.gast_verein',
				"M.spieltyp = 'Ligaspiel' AND M.berechnet = '1' AND (H.liga_id = %d OR G.liga_id = %d)",
				array($leagueId, $leagueId),
				1
			);
			$mrow = $mres->fetch_array();
			$mres->free();
			$maxMatchDay = (int) ($mrow['max_matchday'] ?? 0);
		}

		if ($matchday === 0) {
			$matchday = $maxMatchDay;
		}

		if ($leagueId > 0 && $matchday > 0 && $maxMatchDay > 0) {
			// Block rendering only if same matchday has open matches that should already be started.
			$ores = $this->_db->querySelect(
				'COUNT(*) AS hits',
				'spiel AS M INNER JOIN verein AS H ON H.id = M.home_verein INNER JOIN verein AS G ON G.id = M.gast_verein',
				"M.spieltyp = 'Ligaspiel' AND M.spieltag = %d AND M.berechnet != '1' AND M.datum <= %d AND (H.liga_id = %d OR G.liga_id = %d)",
				array($matchday, (int) getNowAsTimestamp(), $leagueId, $leagueId),
				1
			);
			$orow = $ores->fetch_array();
			$ores->free();
			$openMatchesExist = ((int) ($orow['hits'] ?? 0)) > 0;

			if (!$openMatchesExist) {
				$this->buildTeam($leagueId, $matchday, $players, $seasonId);
			}
		}

		if ($leagueId > 0 && $matchday === -1) {
			$this->buildSeasonTeam($leagueId, $players);
		}

		return array(
			'leagues' => $leagues,
			'leagueId' => $leagueId,
			'seasons' => $seasons,
			'seasonId' => $seasonId,
			'maxMatchDay' => $maxMatchDay,
			'matchday' => $matchday,
			'openMatchesExist' => $openMatchesExist,
			'players' => $players
		);
	}

	/**
	 * Liefert die Spieler-IDs der „Elf des Spieltags“ (gleiche Logik wie Seitenansicht).
	 *
	 * @return int[]
	 */
	public static function getEliteSquadPlayerIdsForMatchday(DbConnection $db, $leagueId, $matchday, $seasonId = 0) {
		$players = self::computeTeamOfTheDay433($db, (int) $seasonId, (int) $leagueId, (int) $matchday);
		$ids = array();
		foreach ($players as $row) {
			if ($row && isset($row['player_id'])) {
				$ids[] = (int) $row['player_id'];
			}
		}
		return $ids;
	}

	public function buildTeam($leagueId, $matchday, &$players, $seasonId = 0) {
		// Matchday view must match Newsmagazin logic 1:1 (fixed 4-3-3).
		$slotRows = self::computeTeamOfTheDay433($this->_db, (int) $seasonId, (int) $leagueId, (int) $matchday);
		$players = array();
		foreach ($slotRows as $css => $row) {
			if ($row) {
				$row['slot_css'] = $css;
				$players[] = $row;
			}
		}
	}

	private function buildSeasonTeam($leagueId, &$players) {
		// Season XI: keep existing season aggregation, but render as fixed 4-3-3 (no dynamic reshuffling).
		$players = array();
		$this->pickByPos($leagueId, 0, array('T'), 1, $players, true);
		$this->pickByPos($leagueId, 0, array('LV'), 1, $players, true);
		$this->pickByPos($leagueId, 0, array('IV'), 2, $players, true);
		$this->pickByPos($leagueId, 0, array('RV'), 1, $players, true);
		$this->pickByPos($leagueId, 0, array('ZM','DM','OM'), 3, $players, true);
		$this->pickByPos($leagueId, 0, array('LS'), 1, $players, true);
		$this->pickByPos($leagueId, 0, array('MS'), 1, $players, true);
		$this->pickByPos($leagueId, 0, array('RS'), 1, $players, true);

		// Attach deterministic fixed pitch slots (4-3-3).
		$slotCss = array('T','LV','IV leftPos','IV rightPos','RV','ZM leftPos','ZM','ZM rightPos','LS','MS','RS');
		foreach ($players as $i => $p) {
			$players[$i]['slot_css'] = isset($slotCss[$i]) ? $slotCss[$i] : (isset($p['position_main']) ? $p['position_main'] : '');
		}
	}

	/**
	 * Fixed 4-3-3 Team of the Day selection, identical to Newsmagazin.
	 *
	 * @return array<string, array<string,mixed>|null> keyed by slot CSS class.
	 */
	private static function computeTeamOfTheDay433(DbConnection $db, $seasonId, $leagueId, $matchday) {
		$seasonId = (int) $seasonId;
		$leagueId = (int) $leagueId;
		$matchday = (int) $matchday;
		if ($seasonId < 1 || $leagueId < 1 || $matchday < 1) {
			return array();
		}

		$sql = "SELECT
				B.spieler_id,
				B.note,
				B.position_main,
				B.position,
				P.vorname,
				P.nachname,
				P.kunstname,
				P.picture,
				V.name AS club_name,
				V.bild AS club_logo
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id = B.spiel_id
			INNER JOIN spieler P ON P.id = B.spieler_id
			LEFT JOIN verein V ON V.id = B.team_id
			WHERE M.saison_id = " . $seasonId . " AND M.liga_id = " . $leagueId . " AND M.spieltag = " . $matchday . "
				AND M.spieltyp = 'Ligaspiel' AND M.berechnet = '1'
				AND COALESCE(B.minuten_gespielt,0) > 0 AND COALESCE(B.note,0) > 0
			ORDER BY B.note ASC, COALESCE(B.minuten_gespielt,0) DESC, B.spieler_id ASC";
		$res = @$db->connection->query($sql);
		$rows = array();
		if ($res) {
			while ($r = $res->fetch_assoc()) { $rows[] = $r; }
			$res->free();
		}

		$used = array();
		$pick = function(array $allowed) use (&$rows, &$used) {
			foreach ($rows as $r) {
				$pid = isset($r['spieler_id']) ? (int) $r['spieler_id'] : 0;
				if ($pid < 1 || isset($used[$pid])) { continue; }
				$pm = isset($r['position_main']) ? (string) $r['position_main'] : '';
				if (!in_array($pm, $allowed, true)) { continue; }
				$used[$pid] = true;
				$name = '';
				$pseudo = isset($r['kunstname']) ? trim((string) $r['kunstname']) : '';
				if (strlen($pseudo)) {
					$name = $pseudo;
				} else {
					$name = trim(((string) ($r['vorname'] ?? '')) . ' ' . ((string) ($r['nachname'] ?? '')));
				}
				return array(
					'player_id' => $pid,
					'player_name' => $name,
					'picture' => isset($r['picture']) ? (string) $r['picture'] : '',
					'position' => isset($r['position']) ? (string) $r['position'] : '',
					'position_main' => $pm,
					'grade' => isset($r['note']) ? (float) $r['note'] : 0.0,
					'goals' => 0,
					'assists' => 0,
					'memberoftopteam' => 1,
					'team_name' => isset($r['club_name']) ? (string) $r['club_name'] : '',
					'team_picture' => isset($r['club_logo']) ? (string) $r['club_logo'] : '',
				);
			}
			return null;
		};

		$slots = array(
			'T' => array('T'),
			'LV' => array('LV'),
			'IV leftPos' => array('IV'),
			'IV rightPos' => array('IV'),
			'RV' => array('RV'),
			'ZM leftPos' => array('ZM','DM','OM'),
			'ZM' => array('ZM','DM','OM'),
			'ZM rightPos' => array('ZM','DM','OM'),
			'LS' => array('LS','LM'),
			'MS' => array('MS','LS','RS'),
			'RS' => array('RS','RM'),
		);

		$out = array();
		foreach ($slots as $css => $allowed) {
			$out[$css] = $pick($allowed);
		}
		return $out;
	}

	private function pickByPos($leagueId, $matchday, $mainPositions, $limit, &$players, $seasonMode, $seasonId = 0) {
		$cols = array(
			'S.spieler_id' => 'player_id',
			'MIN(S.name)' => 'player_name',
			'MIN(P.picture)' => 'picture',
			'MIN(S.position)' => 'position',
			'MIN(COALESCE(NULLIF(S.position_main,\'\'), P.position_main))' => 'position_main',
			'AVG(S.note)' => 'grade',
			'SUM(S.tore)' => 'goals',
			'SUM(S.assists)' => 'assists',
			'COUNT(S.id)' => 'memberoftopteam',
			'MIN(T.name)' => 'team_name',
			'MIN(T.bild)' => 'team_picture'
		);

		$from = 'spiel_berechnung AS S';
		$from .= ' INNER JOIN spiel AS M ON M.id = S.spiel_id';
		$from .= ' INNER JOIN verein AS T ON T.id = S.team_id';
		$from .= ' LEFT JOIN spieler AS P ON P.id = S.spieler_id';

		$where = "M.spieltyp = 'Ligaspiel' AND M.berechnet = '1' AND S.minuten_gespielt > 0 AND T.liga_id = %d";
		$params = array((int) $leagueId);
		if (!$seasonMode) {
			$where .= ' AND M.spieltag = %d';
			$params[] = (int) $matchday;
			if ((int) $seasonId > 0) {
				$where .= ' AND M.saison_id = %d';
				$params[] = (int) $seasonId;
			}
		}

		$where .= " AND ((S.position_main = '";
		$where .= implode("' OR S.position_main = '", $mainPositions);
		$where .= "') OR ((S.position_main IS NULL OR S.position_main = '') AND (P.position_main = '";
		$where .= implode("' OR P.position_main = '", $mainPositions);
		$where .= "')))";

		foreach ($players as $found) {
			$where .= ' AND S.spieler_id != ' . (int) $found['player_id'];
		}

		$where .= ' GROUP BY S.spieler_id';
		$where .= $seasonMode
			? ' ORDER BY memberoftopteam DESC, grade ASC, goals DESC, assists DESC'
			: ' ORDER BY grade ASC, goals DESC, assists DESC, memberoftopteam DESC';

		$res = $this->_db->querySelect($cols, $from, $where, $params, (int) $limit);
		while ($row = $res->fetch_array()) {
			$players[] = $row;
		}
		$res->free();
	}
}

?>