<?php

class CancellationResignTeamsModel implements IModel {
	private $_db;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return strlen((string) $this->_websoccer->getUser()->username) > 0;
	}

	public function getTemplateParameters() {
		$userId = (int) $this->_websoccer->getUser()->id;
		if (class_exists('UserCareerDataService')) { UserCareerDataService::ensureUserCareer($this->_db, $userId); }
		$user = $this->loadUser($userId);
		$club = null;
		$national = null;
		$res = $this->_db->querySelect('id,name,bild AS picture,nationalteam,liga_id,sa_spiele,sa_siege,sa_unentschieden,sa_niederlagen', 'verein', "user_id = %d AND status = '1' ORDER BY nationalteam ASC,id ASC", $userId);
		while ($row = $res->fetch_array()) {
			$office = $this->decorateOffice($row, $userId);
			if ((int) $row['nationalteam'] === 1) { $national = $office; }
			elseif ($club === null) { $club = $office; }
		}
		$res->free();

		return array(
			'suppress_global_sidebar' => true,
			'cancellation_user' => $user,
			'cancellation_club' => $club,
			'cancellation_national' => $national,
			'cancellation_club_state' => BoardManagementService::getResignationState($this->_db, $userId, false),
			'cancellation_national_state' => BoardManagementService::getResignationState($this->_db, $userId, true),
			'cancellation_history' => $this->loadHistory($userId),
			'cancellation_cooldown_hours' => max(1, (int) getConfig('board_takeover_ban_hours', 24))
		);
	}

	private function loadUser($userId) {
		$res = $this->_db->querySelect('id,nick,datum_anmeldung,picture,status', 'user', 'id = %d', $userId, 1);
		$row = $res ? $res->fetch_array() : array();
		if ($res) { $res->free(); }
		$row['member_since'] = (int) ($row['datum_anmeldung'] ?? 0) > 0 ? getFormattedDate((int) $row['datum_anmeldung']) : '–';
		return $row;
	}

	private function decorateOffice($row, $userId) {
		$teamId = (int) $row['id'];
		$start = $this->getCareerStart($userId, $teamId);
		$row = array_merge($row, $this->getMatchStats($teamId, $start, null));
		$row['date_from'] = $start;
		$row['date_from_label'] = getFormattedDate($start);
		if ((int) $row['nationalteam'] === 1) {
			$row['rank'] = $this->getNationalRank($teamId);
			$row['role'] = 'Nationaltrainer';
		} else {
			$row['rank'] = (int) TeamsDataService::getTableRankOfTeam($this->_websoccer, $this->_db, $teamId);
			$row['role'] = 'Cheftrainer';
		}
		return $row;
	}

	private function getCareerStart($userId, $teamId) {
		if (!class_exists('UserCareerDataService')) { return getNowAsTimestamp(); }
		$res = $this->_db->querySelect('date_from', UserCareerDataService::TABLE, 'user_id = %d AND team_id = %d AND date_to IS NULL ORDER BY id DESC', array($userId, $teamId), 1);
		$row = $res ? $res->fetch_array() : array();
		if ($res) { $res->free(); }
		$start = (int) ($row['date_from'] ?? 0);
		return $start > 0 ? $start : getNowAsTimestamp();
	}

	private function getMatchStats($teamId, $from, $to) {
		$where = "M.berechnet = '1' AND M.spieltyp <> 'Freundschaft' AND (M.home_verein = " . (int) $teamId . ' OR M.gast_verein = ' . (int) $teamId . ')';
		if ((int) $from > 0) { $where .= ' AND M.datum >= ' . (int) $from; }
		if ((int) $to > 0) { $where .= ' AND M.datum <= ' . (int) $to; }
		$sql = 'SELECT COUNT(*) matches,'
			. ' SUM(CASE WHEN (M.home_verein=' . (int) $teamId . ' AND M.home_tore>M.gast_tore) OR (M.gast_verein=' . (int) $teamId . ' AND M.gast_tore>M.home_tore) THEN 1 ELSE 0 END) wins,'
			. ' SUM(CASE WHEN M.home_tore=M.gast_tore THEN 1 ELSE 0 END) draws,'
			. ' SUM(CASE WHEN (M.home_verein=' . (int) $teamId . ' AND M.home_tore<M.gast_tore) OR (M.gast_verein=' . (int) $teamId . ' AND M.gast_tore<M.home_tore) THEN 1 ELSE 0 END) losses FROM spiel M WHERE ' . $where;
		$res = @$this->_db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : array();
		if ($res) { $res->free(); }
		return array('matches'=>(int)($row['matches']??0),'wins'=>(int)($row['wins']??0),'draws'=>(int)($row['draws']??0),'losses'=>(int)($row['losses']??0));
	}

	private function getNationalRank($teamId) {
		$sql = 'SELECT COUNT(*) + 1 AS rank_no FROM nationalteam_ranking A INNER JOIN nationalteam_ranking B ON B.team_id=' . (int) $teamId . ' WHERE A.points > B.points';
		$res = @$this->_db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : array();
		if ($res) { $res->free(); }
		return max(0, (int) ($row['rank_no'] ?? 0));
	}

	private function loadHistory($userId) {
		if (!class_exists('UserCareerDataService')) { return array(); }
		$entries = UserCareerDataService::getEntriesForUser($this->_db, $userId);
		$out = array();
		foreach ($entries as $entry) {
			if (empty($entry['date_to'])) { continue; }
			$teamId = (int) $entry['team_id'];
			$stats = $this->getMatchStats($teamId, (int) $entry['date_from'], (int) $entry['date_to']);
			$picRes = $this->_db->querySelect('bild AS picture', 'verein', 'id = %d', $teamId, 1);
			$pic = $picRes ? $picRes->fetch_array() : array();
			if ($picRes) { $picRes->free(); }
			$out[] = array_merge($entry, $stats, array('picture'=>(string)($pic['picture']??''),'date_from_label'=>getFormattedDate((int)$entry['date_from']),'date_to_label'=>getFormattedDate((int)$entry['date_to'])));
			if (count($out) >= 4) { break; }
		}
		return $out;
	}
}

?>
