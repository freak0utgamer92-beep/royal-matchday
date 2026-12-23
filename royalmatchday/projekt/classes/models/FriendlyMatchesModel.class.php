<?php

class FriendlyMatchesModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return !!getConfig('friendly_matches_enabled');
	}

	public function getTemplateParameters() {
		FriendlyMatchRequestService::ensureSchema($this->_db);
		FriendlyMatchRequestService::cleanupExpiredWithNotifications($this->_websoccer, $this->_db);
		if (class_exists('FriendlyTournamentService')) FriendlyTournamentService::ensureSchema($this->_db);

		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$linked = ReserveTeamsDataService::getLinkedClubsByClubId($this->_db, $clubId);
		$clubBaseId = (int) $linked['professional_club_id'];
		$reserveClubId = (int) $linked['reserve_club_id'];
		$nationalTeamId = class_exists('NationalteamsDataService') ? (int) NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, 'first') : 0;
		$nationalTeamIdU19 = class_exists('NationalteamsDataService') ? (int) NationalteamsDataService::getNationalTeamManagedByCurrentUser($this->_websoccer, $this->_db, 'u19') : 0;
		$scope = trim((string) $this->_websoccer->getRequestParameter('scope'));
		$hasAnyNationalTeam = ($nationalTeamId > 0 || $nationalTeamIdU19 > 0);
		if ($scope !== 'national' || !$hasAnyNationalTeam) $scope = 'club';
		$nationalTeamType = strtolower(trim((string) $this->_websoccer->getRequestParameter('nt_team_type')));
		if ($nationalTeamType !== 'u19') $nationalTeamType = 'first';
		if ($nationalTeamType === 'u19' && $nationalTeamIdU19 < 1) $nationalTeamType = 'first';
		if ($nationalTeamType === 'first' && $nationalTeamId < 1 && $nationalTeamIdU19 > 0) $nationalTeamType = 'u19';
		$selectedNationalId = $nationalTeamType === 'u19' ? $nationalTeamIdU19 : $nationalTeamId;
		$baseClubId = ($scope === 'national' && $selectedNationalId > 0) ? $selectedNationalId : $clubBaseId;
		$reserveClubId = $scope === 'national' ? 0 : $reserveClubId;

		$incoming = $this->loadRequests("R.status='pending' AND R.mode='direct' AND R.guest_base_club_id=%d ORDER BY R.match_ts ASC", $baseClubId);
		$myRequests = $this->loadRequests("(R.host_base_club_id=%d OR R.guest_base_club_id=%d) ORDER BY R.created_ts DESC", array($baseClubId, $baseClubId));
		$open = $this->loadRequests("R.status='pending' AND R.mode='open' AND R.host_base_club_id!=%d ORDER BY R.match_ts ASC", $baseClubId);

		$teamIds = array($baseClubId);
		if ($reserveClubId > 0) $teamIds[] = $reserveClubId;
		$matches = $this->loadFriendlyMatches($teamIds, false, 100);
		$history = $this->loadFriendlyMatches($teamIds, true, 50);
		$stats = $this->buildStatistics($history, $teamIds);
		$nextMatch = count($matches) ? $matches[0] : null;
		$opponents = $this->loadOpponentClubs($baseClubId, $scope, $nationalTeamType);

		$activeTab = trim((string) $this->_websoccer->getRequestParameter('tab'));
		if (!strlen($activeTab)) $activeTab = 'my';
		$allowedTabs = array('my', 'incoming', 'ai', 'matchmaking', 'tournaments', 'schedule', 'history', 'open');
		if (!in_array($activeTab, $allowedTabs, true)) $activeTab = 'my';
		if ($activeTab === 'open') $activeTab = 'matchmaking';
		if ($scope === 'national' && $activeTab === 'ai') $activeTab = 'my';
		$aiOpponents = $scope === 'club'
			? FriendlyMatchRequestService::getAvailableAiOpponents($this->_db, $clubBaseId, $clubBaseId, 'first')
			: array();
		$aiEarliestTs = FriendlyMatchRequestService::getAiEarliestMatchTimestamp();

		$tournaments = class_exists('FriendlyTournamentService') ? FriendlyTournamentService::getTournamentsForFrontend($this->_db, $clubBaseId) : array();
		$joinedTournaments = 0;
		foreach ($tournaments as $t) if (!empty($t['joined'])) $joinedTournaments++;
		$pendingOwn = 0;
		foreach ($myRequests as $r) if ($r['status'] === 'pending' && (int) $r['host_base_club_id'] === $baseClubId) $pendingOwn++;

		return array(
			'friendly_active_tab' => $activeTab,
			'friendly_scope' => $scope,
			'friendly_national_team_type' => $nationalTeamType,
			'friendly_base_club_id' => $baseClubId,
			'friendly_own_team' => TeamsDataService::getTeamById($this->_websoccer, $this->_db, $baseClubId),
			'friendly_my_requests' => $myRequests,
			'friendly_incoming_requests' => $incoming,
			'friendly_open_requests' => $open,
			'friendly_schedule' => $matches,
			'friendly_history' => $history,
			'friendly_next_match' => $nextMatch,
			'friendly_statistics' => $stats,
			'friendly_tournaments' => $tournaments,
			'friendly_opponents' => $opponents,
			'friendly_ai_opponents' => $aiOpponents,
			'friendly_ai_min_lead_minutes' => FriendlyMatchRequestService::getAiMinimumLeadMinutes(),
			'friendly_ai_min_date' => date('Y-m-d', $aiEarliestTs),
			'friendly_ai_min_time' => date('H:i', $aiEarliestTs),
			'friendly_has_reserve' => ($reserveClubId > 0),
			'friendly_has_national' => $hasAnyNationalTeam,
			'friendly_has_national_u19' => ($nationalTeamIdU19 > 0),
			'friendly_competition_buffer_minutes' => class_exists('CompetitionPlanningService')
				? CompetitionPlanningService::getFriendlyBufferMinutes()
				: 30,
			'friendly_dashboard' => array(
				'open_requests' => count($incoming),
				'sent_requests' => $pendingOwn,
				'tournaments' => $joinedTournaments,
				'matches' => count($matches) + count($history)
			)
		);
	}

	private function loadRequests($whereCondition, $parameters) {
		// DbConnection cannot alias R.* as one field, therefore use a raw, explicit SELECT.
		$sql = "SELECT R.*,HOST.name host_team_name,HOST.bild host_team_picture,HOST.strength host_strength,GUEST.name guest_team_name,GUEST.bild guest_team_picture,GUEST.strength guest_strength,HL.name host_league_name,HL.land host_country,GL.name guest_league_name,GL.land guest_country,HOSTUSER.nick host_user_nick,GUESTUSER.nick guest_user_nick FROM friendly_match_request R INNER JOIN verein HOST ON HOST.id=R.host_base_club_id LEFT JOIN verein GUEST ON GUEST.id=R.guest_base_club_id LEFT JOIN liga HL ON HL.id=HOST.liga_id LEFT JOIN liga GL ON GL.id=GUEST.liga_id LEFT JOIN user HOSTUSER ON HOSTUSER.id=R.created_by_user_id LEFT JOIN user GUESTUSER ON GUESTUSER.id=R.responded_by_user_id WHERE ";
		if (!is_array($parameters)) $parameters = array($parameters);
		foreach ($parameters as $parameter) $whereCondition = preg_replace('/%d/', (string) ((int) $parameter), $whereCondition, 1);
		$res = @$this->_db->connection->query($sql . $whereCondition);
		$list = array();
		if ($res) { while ($row = $res->fetch_assoc()) $list[] = $row; $res->free(); }
		return $list;
	}

	private function loadOpponentClubs($ownBaseClubId, $scope, $nationalTeamType) {
		$ownIsNational = FriendlyMatchRequestService::isNationalTeamClub($this->_db, $ownBaseClubId) ? 1 : 0;
		$sql = "SELECT C.id,C.name,C.bild picture,C.strength,L.name league_name,L.land country FROM verein C LEFT JOIN liga L ON L.id=C.liga_id WHERE C.status='1' AND C.is_reserve='0' AND C.id!=".(int)$ownBaseClubId." AND C.nationalteam='".$ownIsNational."' AND COALESCE(L.visibility_mode,'active')='active'";
		if (!$ownIsNational) $sql .= ' AND C.user_id IS NOT NULL';
		elseif ($scope === 'national' && $nationalTeamType === 'u19') $sql .= " AND (C.team_type='u19' OR C.name LIKE '% U19')";
		else $sql .= " AND (C.team_type IS NULL OR C.team_type='' OR C.team_type IN ('first','national','nationalteam')) AND C.name NOT LIKE '% U19'";
		$sql .= ' ORDER BY C.strength DESC,C.name ASC';
		$res = @$this->_db->connection->query($sql); $list = array();
		if ($res) { while ($row = $res->fetch_assoc()) $list[] = $row; $res->free(); }
		return $list;
	}

	private function loadFriendlyMatches(array $teamIds, $past, $limit) {
		$ids = implode(',', array_map('intval', $teamIds));
		$now = (int) getNowAsTimestamp();
		$whereTime = $past ? "M.berechnet='1'" : "M.berechnet='0' AND M.datum>=".$now;
		$order = $past ? 'M.datum DESC' : 'M.datum ASC';
		$sql = "SELECT M.id,M.datum,M.berechnet,M.home_verein,M.gast_verein,M.home_tore,M.gast_tore,M.zuschauer,H.name home_name,H.bild home_picture,G.name guest_name,G.bild guest_picture FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein WHERE M.spieltyp='Freundschaft' AND (M.home_verein IN ($ids) OR M.gast_verein IN ($ids)) AND $whereTime ORDER BY $order LIMIT ".(int)$limit;
		$res = @$this->_db->connection->query($sql); $list = array();
		if ($res) {
			while ($row = $res->fetch_assoc()) {
				$row['is_home'] = in_array((int)$row['home_verein'], $teamIds, true);
				$row['opponent_id'] = $row['is_home'] ? (int)$row['gast_verein'] : (int)$row['home_verein'];
				$row['opponent_name'] = $row['is_home'] ? $row['guest_name'] : $row['home_name'];
				$row['opponent_picture'] = $row['is_home'] ? $row['guest_picture'] : $row['home_picture'];
				if ($past) {
					$gf = $row['is_home'] ? (int)$row['home_tore'] : (int)$row['gast_tore'];
					$ga = $row['is_home'] ? (int)$row['gast_tore'] : (int)$row['home_tore'];
					$row['goals_for'] = $gf; $row['goals_against'] = $ga; $row['result_code'] = $gf > $ga ? 'W' : ($gf < $ga ? 'L' : 'D');
				}
				$list[] = $row;
			}
			$res->free();
		}
		return $list;
	}

	private function buildStatistics(array $history, array $teamIds) {
		$stats = array('matches'=>0,'wins'=>0,'draws'=>0,'losses'=>0,'goals_for'=>0,'goals_against'=>0,'win_rate'=>0,'form'=>array(),'opponents'=>array(),'best_opponents'=>array());
		$opponents = array();
		foreach ($history as $m) {
			$stats['matches']++; $stats['goals_for'] += (int)$m['goals_for']; $stats['goals_against'] += (int)$m['goals_against'];
			if ($m['result_code']==='W') $stats['wins']++; elseif ($m['result_code']==='D') $stats['draws']++; else $stats['losses']++;
			$id=(int)$m['opponent_id']; if(!isset($opponents[$id])) $opponents[$id]=array('id'=>$id,'name'=>$m['opponent_name'],'picture'=>$m['opponent_picture'],'matches'=>0,'wins'=>0,'losses'=>0);
			$opponents[$id]['matches']++; if($m['result_code']==='W')$opponents[$id]['wins']++; if($m['result_code']==='L')$opponents[$id]['losses']++;
		}
		$stats['win_rate'] = $stats['matches'] ? (int) round($stats['wins'] * 100 / $stats['matches']) : 0;
		$stats['form'] = array_reverse(array_slice(array_map(function($m){return $m['result_code'];},$history),0,6));
		$frequent = array_values($opponents); usort($frequent,function($a,$b){return $b['matches']-$a['matches'];}); $stats['opponents']=array_slice($frequent,0,5);
		$best = array_values($opponents); usort($best,function($a,$b){if($a['wins']===$b['wins'])return $a['losses']-$b['losses'];return $b['wins']-$a['wins'];}); $stats['best_opponents']=array_slice($best,0,5);
		return $stats;
	}
}

?>
