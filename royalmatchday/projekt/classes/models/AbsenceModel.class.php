<?php
class AbsenceModel implements IModel {
	private $_db; private $_i18n; private $_websoccer;
	public function __construct($db, $i18n, $websoccer) { $this->_db = $db; $this->_i18n = $i18n; $this->_websoccer = $websoccer; }
	public function renderView() { return true; }

	public function getTemplateParameters() {
		$userId = (int) $this->_websoccer->getUser()->id;
		if (!AbsencesDataService::isSchemaAvailable($this->_db)) {
			$today = strtotime('today', getNowAsTimestamp());
			return array('absenceMigrationRequired' => true, 'currentAbsence' => null, 'incomingRequests' => array(), 'absenceHistory' => array(), 'latestCompleted' => null, 'absenceClub' => null, 'absenceMatches' => array(), 'deputyCandidates' => array(), 'absenceActivities' => array(), 'defaultFrom' => date('Y-m-d', $today + 86400), 'defaultTo' => date('Y-m-d', $today + 11 * 86400), 'absenceNow' => getNowAsTimestamp());
		}
		AbsencesDataService::synchronize($this->_websoccer, $this->_db);
		$open = AbsencesDataService::getOpenAbsenceOfUser($this->_db, $userId);
		if ($open) $open = $this->decorateAbsence($open);
		$incoming = $this->loadIncoming($userId);
		$history = $this->loadHistory($userId);
		$latestCompleted = count($history) ? $history[0] : null;
		$club = $this->loadClub($userId);
		$matches = $club ? $this->loadMatches((int) $club['id']) : array();
		$managers = $this->loadManagers($userId);
		$activities = $open ? $this->loadActivities((int) $open['id']) : array();
		$today = strtotime('today', getNowAsTimestamp());
		return array(
			'currentAbsence' => $open, 'incomingRequests' => $incoming, 'absenceHistory' => $history,
			'latestCompleted' => $latestCompleted, 'absenceClub' => $club, 'absenceMatches' => $matches,
			'deputyCandidates' => $managers, 'absenceActivities' => $activities,
			'defaultFrom' => date('Y-m-d', $today + 86400), 'defaultTo' => date('Y-m-d', $today + 11 * 86400),
			'absenceNow' => getNowAsTimestamp(), 'absenceMigrationRequired' => false
		);
	}

	private function loadClub($userId) {
		$sql = "SELECT id,name,bild FROM verein WHERE nationalteam='0' AND status='1' AND (user_id=" . $userId . ' OR user_id_actual=' . $userId . ') ORDER BY id ASC LIMIT 1';
		$result = @$this->_db->connection->query($sql); $row = $result ? $result->fetch_assoc() : null; if ($result) $result->free();
		return $row ?: null;
	}

	private function loadManagers($userId) {
		$sql = "SELECT U.id,U.nick,U.lastonline,V.id team_id,V.name team_name,V.bild team_picture FROM user U LEFT JOIN verein V ON V.user_id=U.id AND V.status='1' AND V.nationalteam='0' WHERE U.status='1' AND U.id<>" . $userId . " GROUP BY U.id,U.nick,U.lastonline,V.id,V.name,V.bild ORDER BY U.lastonline DESC,U.nick ASC LIMIT 40";
		$result = @$this->_db->connection->query($sql); $rows = array();
		if ($result) { while ($row = $result->fetch_assoc()) { $row['is_online'] = (int) $row['lastonline'] >= getNowAsTimestamp() - 900; $row['lastonline_label'] = $this->relativeTime((int) $row['lastonline']); $rows[] = $row; } $result->free(); }
		return $rows;
	}

	private function loadMatches($clubId) {
		$now = getNowAsTimestamp();
		$sql = "SELECT M.id,M.datum,M.spieltyp,M.pokalname,H.id home_id,H.name home_name,H.bild home_picture,G.id guest_id,G.name guest_name,G.bild guest_picture,L.name league_name FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein LEFT JOIN liga L ON L.id=H.liga_id WHERE (M.home_verein=" . $clubId . ' OR M.gast_verein=' . $clubId . ") AND M.datum>=" . $now . " AND (M.berechnet IS NULL OR M.berechnet!='1') ORDER BY M.datum ASC LIMIT 60";
		$result = @$this->_db->connection->query($sql); $rows = array();
		if ($result) { while ($row = $result->fetch_assoc()) { $row['date_iso'] = date('Y-m-d', (int) $row['datum']); $row['date_short'] = date('d.m.', (int) $row['datum']); $row['weekday'] = strftime('%a', (int) $row['datum']); $row['competition'] = trim((string) $row['pokalname']) ?: (trim((string) $row['league_name']) ?: (string) $row['spieltyp']); $rows[] = $row; } $result->free(); }
		return $rows;
	}

	private function loadIncoming($userId) {
		$sql = "SELECT A.*,U.nick owner_nick,V.name team_name,V.bild team_picture FROM userabsence A INNER JOIN user U ON U.id=A.user_id LEFT JOIN verein V ON V.user_id=A.user_id AND V.nationalteam='0' AND V.status='1' WHERE A.deputy_id=" . $userId . " AND A.status='requested' ORDER BY A.from_date ASC";
		$result = @$this->_db->connection->query($sql); $rows = array();
		if ($result) { while ($row = $result->fetch_assoc()) $rows[] = $this->decorateAbsence($row); $result->free(); }
		return $rows;
	}

	private function loadHistory($userId) {
		$sql = "SELECT A.*,U.nick deputy_nick FROM userabsence A LEFT JOIN user U ON U.id=A.deputy_id WHERE A.user_id=" . $userId . " AND A.status IN ('completed','cancelled','declined') ORDER BY A.to_date DESC,A.id DESC LIMIT 8";
		$result = @$this->_db->connection->query($sql); $rows = array();
		if ($result) { while ($row = $result->fetch_assoc()) { $row = $this->decorateAbsence($row); $row['report'] = $this->loadReport((int) $row['id'], (int) $row['user_id'], (int) $row['from_date'], (int) $row['to_date']); $rows[] = $row; } $result->free(); }
		return $rows;
	}

	private function loadActivities($absenceId) {
		$result = $this->_db->querySelect('*', 'userabsence_activity', 'absence_id = %d ORDER BY created_at DESC', $absenceId, 20); $rows = array();
		while ($row = $result->fetch_array()) { $row['date_label'] = date('d.m.Y, H:i', (int) $row['created_at']); $rows[] = $row; } $result->free(); return $rows;
	}

	private function loadReport($absenceId, $userId, $from, $to) {
		$club = $this->loadClub($userId); $report = array('matches' => 0, 'wins' => 0, 'draws' => 0, 'losses' => 0, 'goals_for' => 0, 'goals_against' => 0, 'actions' => 0);
		if ($club) {
			$id = (int) $club['id'];
			$sql = "SELECT home_verein,gast_verein,home_tore,gast_tore FROM spiel WHERE berechnet='1' AND datum BETWEEN " . (int) $from . ' AND ' . (int) $to . ' AND (home_verein=' . $id . ' OR gast_verein=' . $id . ')';
			$res = @$this->_db->connection->query($sql); if ($res) { while ($m = $res->fetch_assoc()) { $home = (int) $m['home_verein'] === $id; $gf = $home ? (int) $m['home_tore'] : (int) $m['gast_tore']; $ga = $home ? (int) $m['gast_tore'] : (int) $m['home_tore']; $report['matches']++; $report['goals_for'] += $gf; $report['goals_against'] += $ga; if ($gf > $ga) $report['wins']++; elseif ($gf === $ga) $report['draws']++; else $report['losses']++; } $res->free(); }
		}
		$res = @$this->_db->connection->query('SELECT COUNT(*) c FROM userabsence_activity WHERE absence_id=' . $absenceId); if ($res && ($r = $res->fetch_assoc())) $report['actions'] = (int) $r['c']; if ($res) $res->free();
		return $report;
	}

	private function decorateAbsence(array $row) {
		if (!isset($row['deputy_nick']) && !empty($row['deputy_id'])) { $res = $this->_db->querySelect('nick', 'user', 'id = %d', (int) $row['deputy_id'], 1); $u = $res->fetch_array(); $res->free(); $row['deputy_nick'] = $u ? $u['nick'] : ''; }
		$row['from_label'] = date('d.m.Y', (int) $row['from_date']); $row['to_label'] = date('d.m.Y', (int) $row['to_date']);
		$row['from_iso'] = date('Y-m-d', (int) $row['from_date']); $row['to_iso'] = date('Y-m-d', (int) $row['to_date']);
		$row['days'] = max(1, (int) floor(((int) $row['to_date'] - (int) $row['from_date']) / 86400));
		$row['remaining_days'] = max(0, (int) ceil(((int) $row['to_date'] - getNowAsTimestamp()) / 86400));
		$row['permissions'] = json_decode((string) ($row['permissions_json'] ?? ''), true) ?: array();
		return $row;
	}

	private function relativeTime($timestamp) {
		if ($timestamp < 1) return 'unbekannt'; $diff = max(0, getNowAsTimestamp() - $timestamp);
		if ($diff < 900) return 'gerade aktiv'; if ($diff < 86400) return 'heute, ' . date('H:i', $timestamp); if ($diff < 172800) return 'gestern, ' . date('H:i', $timestamp); return date('d.m.Y', $timestamp);
	}
}
?>
