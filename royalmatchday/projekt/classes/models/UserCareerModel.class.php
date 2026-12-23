<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Lists manager career stations (club and national team).
 */
class UserCareerModel implements IModel {
	private $_db;
	private $_websoccer;
	private $_userId = 0;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		$this->_userId = (int) $this->_websoccer->getRequestParameter('userid');
		return ($this->_userId > 0);
	}

	public function getTemplateParameters() {
		UserCareerDataService::ensureUserCareer($this->_db, $this->_userId);
		$items = UserCareerDataService::getEntriesForUser($this->_db, $this->_userId);
		foreach ($items as $idx => $item) {
			$teamId = (int) ($item['team_id'] ?? 0);
			$userId = (int) ($item['user_id'] ?? 0);
			$dateFrom = (int) ($item['date_from'] ?? 0);
			$dateTo = isset($item['date_to']) && (int) $item['date_to'] > 0 ? (int) $item['date_to'] : null;
			if ($teamId < 1 || $userId < 1 || $dateFrom < 1) {
				continue;
			}
			$stats = $this->getPeriodMatchStats($teamId, $dateFrom, $dateTo);
			$ach = $this->getPeriodAchievementInfo($teamId, $userId, $dateFrom, $dateTo);
			$detail = $this->getPeriodCompetitionDetails($teamId, $dateFrom, $dateTo);
			$items[$idx] = array_merge($item, $stats, $ach, array(
				'competition_details' => $detail
			));
			$items[$idx]['titles_count'] = (int) ($items[$idx]['titles_count'] ?? 0) + (int) ($items[$idx]['cup_titles'] ?? 0);
		}
		return array('careerItems' => $items);
	}

	private function getPeriodMatchStats($teamId, $dateFrom, $dateTo) {
		$teamId = (int) $teamId;
		$dateFrom = (int) $dateFrom;
		$dateTo = $dateTo ? (int) $dateTo : null;
		$whereTime = "M.datum >= " . $dateFrom;
		if ($dateTo) {
			$whereTime .= " AND M.datum <= " . $dateTo;
		}
		$sql = "SELECT
				COUNT(*) AS matches,
				SUM(CASE WHEN (M.home_verein = " . $teamId . " AND M.home_tore > M.gast_tore)
					OR (M.gast_verein = " . $teamId . " AND M.gast_tore > M.home_tore) THEN 1 ELSE 0 END) AS wins,
				SUM(CASE WHEN M.home_tore = M.gast_tore THEN 1 ELSE 0 END) AS draws,
				SUM(CASE WHEN (M.home_verein = " . $teamId . " AND M.home_tore < M.gast_tore)
					OR (M.gast_verein = " . $teamId . " AND M.gast_tore < M.home_tore) THEN 1 ELSE 0 END) AS losses,
				SUM(CASE WHEN M.home_verein = " . $teamId . " THEN COALESCE(M.home_tore,0) ELSE COALESCE(M.gast_tore,0) END) AS goals_for,
				SUM(CASE WHEN M.home_verein = " . $teamId . " THEN COALESCE(M.gast_tore,0) ELSE COALESCE(M.home_tore,0) END) AS goals_against,
				SUM(CASE
					WHEN M.spieltyp = 'Ligaspiel' AND (
						(M.home_verein = " . $teamId . " AND M.home_tore > M.gast_tore)
						OR (M.gast_verein = " . $teamId . " AND M.gast_tore > M.home_tore)
					) THEN 3
					WHEN M.spieltyp = 'Ligaspiel' AND M.home_tore = M.gast_tore THEN 1
					ELSE 0 END) AS league_points,
				SUM(CASE WHEN M.spieltyp = 'Pokalspiel'
					AND (
						(LOWER(COALESCE(M.pokalrunde,'')) LIKE '%final%' OR LOWER(COALESCE(M.pokalrunde,'')) LIKE '%endspiel%')
						AND (
							(M.home_verein = " . $teamId . " AND M.home_tore > M.gast_tore)
							OR (M.gast_verein = " . $teamId . " AND M.gast_tore > M.home_tore)
						)
					)
				THEN 1 ELSE 0 END) AS cup_titles
			FROM spiel AS M
			WHERE M.berechnet = '1'
				AND (M.home_verein = " . $teamId . " OR M.gast_verein = " . $teamId . ")
				AND M.spieltyp <> 'Freundschaft'
				AND " . $whereTime;
		$r = @$this->_db->connection->query($sql);
		$row = $r ? $r->fetch_assoc() : array();
		if ($r) { $r->free(); }
		return array(
			'matches' => (int) ($row['matches'] ?? 0),
			'wins' => (int) ($row['wins'] ?? 0),
			'draws' => (int) ($row['draws'] ?? 0),
			'losses' => (int) ($row['losses'] ?? 0),
			'goals_for' => (int) ($row['goals_for'] ?? 0),
			'goals_against' => (int) ($row['goals_against'] ?? 0),
			'league_points' => (int) ($row['league_points'] ?? 0),
			'cup_titles' => (int) ($row['cup_titles'] ?? 0)
		);
	}

	private function getPeriodCompetitionDetails($teamId, $dateFrom, $dateTo) {
		$teamId = (int) $teamId;
		$dateFrom = (int) $dateFrom;
		$dateTo = $dateTo ? (int) $dateTo : null;
		$whereTime = "M.datum >= " . $dateFrom;
		if ($dateTo) {
			$whereTime .= " AND M.datum <= " . $dateTo;
		}
		$sql = "SELECT
				CASE
					WHEN M.spieltyp = 'Ligaspiel' THEN CONCAT('L-', COALESCE(M.liga_id, 0))
					WHEN M.spieltyp = 'Pokalspiel' THEN CONCAT('P-', COALESCE(M.pokalname, 'Pokal'))
					ELSE CONCAT('X-', M.spieltyp)
				END AS comp_key,
				MAX(CASE
					WHEN M.spieltyp = 'Ligaspiel' THEN COALESCE(L.name, 'Liga')
					WHEN M.spieltyp = 'Pokalspiel' THEN COALESCE(M.pokalname, 'Pokal')
					ELSE M.spieltyp
				END) AS comp_name,
				COUNT(*) AS matches,
				SUM(CASE WHEN (M.home_verein = " . $teamId . " AND M.home_tore > M.gast_tore)
					OR (M.gast_verein = " . $teamId . " AND M.gast_tore > M.home_tore) THEN 1 ELSE 0 END) AS wins,
				SUM(CASE WHEN M.home_tore = M.gast_tore THEN 1 ELSE 0 END) AS draws,
				SUM(CASE WHEN (M.home_verein = " . $teamId . " AND M.home_tore < M.gast_tore)
					OR (M.gast_verein = " . $teamId . " AND M.gast_tore < M.home_tore) THEN 1 ELSE 0 END) AS losses,
				SUM(CASE WHEN M.home_verein = " . $teamId . " THEN COALESCE(M.home_tore,0) ELSE COALESCE(M.gast_tore,0) END) AS goals_for,
				SUM(CASE WHEN M.home_verein = " . $teamId . " THEN COALESCE(M.gast_tore,0) ELSE COALESCE(M.home_tore,0) END) AS goals_against,
				SUM(CASE
					WHEN M.spieltyp = 'Ligaspiel' AND (
						(M.home_verein = " . $teamId . " AND M.home_tore > M.gast_tore)
						OR (M.gast_verein = " . $teamId . " AND M.gast_tore > M.home_tore)
					) THEN 3
					WHEN M.spieltyp = 'Ligaspiel' AND M.home_tore = M.gast_tore THEN 1
					ELSE 0 END) AS points
			FROM spiel AS M
			LEFT JOIN liga AS L ON L.id = M.liga_id
			WHERE M.berechnet = '1'
				AND (M.home_verein = " . $teamId . " OR M.gast_verein = " . $teamId . ")
				AND M.spieltyp <> 'Freundschaft'
				AND " . $whereTime . "
			GROUP BY comp_key
			ORDER BY comp_name ASC";
		$out = array();
		$res = @$this->_db->connection->query($sql);
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$out[] = array(
					'comp_name' => (string) ($row['comp_name'] ?? ''),
					'matches' => (int) ($row['matches'] ?? 0),
					'wins' => (int) ($row['wins'] ?? 0),
					'draws' => (int) ($row['draws'] ?? 0),
					'losses' => (int) ($row['losses'] ?? 0),
					'goals_for' => (int) ($row['goals_for'] ?? 0),
					'goals_against' => (int) ($row['goals_against'] ?? 0),
					'points' => (int) ($row['points'] ?? 0)
				);
			}
			$res->free();
		}
		return $out;
	}

	private function getPeriodAchievementInfo($teamId, $userId, $dateFrom, $dateTo) {
		$teamId = (int) $teamId;
		$userId = (int) $userId;
		$dateFrom = (int) $dateFrom;
		$dateTo = $dateTo ? (int) $dateTo : null;
		$clName = (string) getConfig('intcomp_cl_name', 'Champions League');
		$elName = (string) getConfig('intcomp_el_name', 'Europa League');
		$scName = (string) getConfig('intcomp_supercup_name', 'Super Cup');
		$escCl = $this->_db->connection->real_escape_string($clName);
		$escEl = $this->_db->connection->real_escape_string($elName);
		$escSc = $this->_db->connection->real_escape_string($scName);
		$where = "A.user_id = " . $userId . " AND A.team_id = " . $teamId . " AND A.date_recorded >= " . $dateFrom;
		if ($dateTo) {
			$where .= " AND A.date_recorded <= " . $dateTo;
		}

		$rankSql = "SELECT GROUP_CONCAT(DISTINCT A.rank ORDER BY A.rank ASC SEPARATOR ', ') AS league_ranks,
				SUM(CASE WHEN A.rank = 1 THEN 1 ELSE 0 END) AS league_titles
			FROM achievement AS A
			WHERE " . $where . " AND A.season_id IS NOT NULL AND A.rank IS NOT NULL";
		$rr = @$this->_db->connection->query($rankSql);
		$rankRow = $rr ? $rr->fetch_assoc() : array();
		if ($rr) { $rr->free(); }

		$cupSql = "SELECT CR.name AS round_name
			FROM achievement AS A
			INNER JOIN cup_round AS CR ON CR.id = A.cup_round_id
			INNER JOIN cup AS C ON C.id = CR.cup_id
			WHERE " . $where . "
				AND C.name NOT IN ('" . $escCl . "','" . $escEl . "','" . $escSc . "')
			ORDER BY A.date_recorded DESC
			LIMIT 1";
		$cr = @$this->_db->connection->query($cupSql);
		$cupRow = $cr ? $cr->fetch_assoc() : array();
		if ($cr) { $cr->free(); }

		$intSql = "SELECT C.name AS comp_name, CR.name AS round_name, MAX(CASE WHEN CR.finalround = '1' THEN 1 ELSE 0 END) AS reached_final
			FROM achievement AS A
			INNER JOIN cup_round AS CR ON CR.id = A.cup_round_id
			INNER JOIN cup AS C ON C.id = CR.cup_id
			WHERE " . $where . "
				AND C.name IN ('" . $escCl . "','" . $escEl . "','" . $escSc . "')
			GROUP BY C.name, CR.name
			ORDER BY C.name ASC, reached_final DESC, CR.id DESC";
		$ir = @$this->_db->connection->query($intSql);
		$intComp = array();
		$seen = array();
		if ($ir) {
			while ($row = $ir->fetch_assoc()) {
				$name = trim((string) ($row['comp_name'] ?? ''));
				if ($name === '' || isset($seen[$name])) {
					continue;
				}
				$seen[$name] = true;
				$round = trim((string) ($row['round_name'] ?? ''));
				$intComp[] = $round !== '' ? ($name . ' (' . $round . ')') : $name;
			}
			$ir->free();
		}

		return array(
			'league_ranks' => trim((string) ($rankRow['league_ranks'] ?? '')),
			'cup_round' => trim((string) ($cupRow['round_name'] ?? '')),
			'international_competition' => implode(', ', $intComp),
			'titles_count' => (int) ($rankRow['league_titles'] ?? 0)
		);
	}
}

?>
