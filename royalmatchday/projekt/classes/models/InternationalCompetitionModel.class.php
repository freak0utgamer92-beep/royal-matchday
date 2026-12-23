<?php

class InternationalCompetitionModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;
	private $_competitionKey;

	public function __construct($db, $i18n, $websoccer, $competitionKey = 'cl') {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_competitionKey = $competitionKey;
	}

	public function renderView() {
		return TRUE;
	}

	protected function getCompetitionName() {
		if ($this->_competitionKey === 'el') return (string) getConfig('intcomp_el_name', 'Europa League');
		if ($this->_competitionKey === 'ecl') return (string) getConfig('intcomp_ecl_name', 'Conference League');
		if ($this->_competitionKey === 'sc') return (string) getConfig('intcomp_supercup_name', 'Super Cup');
		return (string) getConfig('intcomp_cl_name', 'Champions League');
	}

	public static function getCompetitionLogoPath($competitionKey) {
		$key = trim((string) $competitionKey);
		if ($key === 'el') $configured = trim((string) getConfig('intcomp_el_logo_path', ''));
		elseif ($key === 'ecl') $configured = trim((string) getConfig('intcomp_ecl_logo_path', ''));
		elseif ($key === 'sc') $configured = trim((string) getConfig('intcomp_supercup_logo_path', ''));
		else $configured = trim((string) getConfig('intcomp_cl_logo_path', ''));
		if ($configured !== '') return $configured;
		if ($key === 'ecl') return '/img/competition-trophies/conference-league-trophy.png';
		$files = array('cl'=>'ftg_champions_league.png','el'=>'ftg_europa_league.png','sc'=>'ftg_super_cup.png');
		return isset($files[$key]) ? rtrim((string) getConfig('context_root'), '/') . '/uploads/competitionlogo/' . $files[$key] : '';
	}

	public static function getCompetitionTrophyPath($competitionKey) {
		$files = array(
			'cl' => '/img/competition-trophies/champions-league-trophy.png',
			'el' => '/img/competition-trophies/europa-league-trophy.png',
			'ecl' => '/img/competition-trophies/conference-league-trophy.png',
			'sc' => '/img/verein_titel/supercup.png'
		);
		return isset($files[$competitionKey]) ? $files[$competitionKey] : '';
	}

	public function getTemplateParameters() {
		if (class_exists('InternationalCompetitionService')) {
			InternationalCompetitionService::ensureSchema($this->_db);
		}
		$seasonId = (int) $this->_websoccer->getRequestParameter('season');
		$cupName = $this->getCompetitionName();
		$currentPageId = trim((string) $this->_websoccer->getRequestParameter('page'));
		if (!strlen($currentPageId)) {
			if ($this->_competitionKey === 'el') $currentPageId = 'europa-league';
			elseif ($this->_competitionKey === 'ecl') $currentPageId = 'conference-league';
			elseif ($this->_competitionKey === 'sc') $currentPageId = 'super-cup';
			else $currentPageId = 'champions-league';
		}
		$isMainInternationalPage = ($currentPageId === 'international-competition');
		if ($seasonId < 1) {
			// Prefer the open season cycle that actually owns this competition's
			// fixtures. The newest technical season can belong to another (often
			// background) league and therefore used to produce a false "no schedule".
			$r = $this->_db->querySelect(
				'M.saison_id AS id',
				'spiel AS M INNER JOIN saison AS S ON S.id = M.saison_id',
				"S.beendet = '0' AND M.spieltyp = 'Pokalspiel' AND M.pokalname = '%s' ORDER BY M.datum DESC, M.id DESC",
				array($cupName),
				1
			);
			$row = $r->fetch_array();
			$r->free();
			$seasonId = (int) ($row['id'] ?? 0);
			if (FmtvService::ready($this->_db)) {
				$pending=FmtvService::rows($this->_db,"SELECT F.season_id FROM fmtv_show F JOIN saison S ON S.id=F.season_id
					WHERE F.competition=? AND F.mode='official' AND F.status IN ('scheduled','live') AND S.beendet='0'
					ORDER BY F.season_id DESC LIMIT 1",[$cupName])[0]['season_id']??0;
				if ((int)$pending>$seasonId) $seasonId=(int)$pending;
			}
			if ($seasonId < 1) {
				$r = $this->_db->querySelect('id', 'saison', 'beendet = 0 ORDER BY id DESC', array(), 1);
				$row = $r->fetch_array();
				$r->free();
				$seasonId = (int) ($row['id'] ?? 0);
			}
		}
		// Eine sichtbare Saison besteht aus mehreren technischen Liga-Saisons.
		// Internationale Spiele koennen deshalb an einer Schwester-ID derselben
		// Saison haengen. Fuer die Anzeige wird die passende ID je Wettbewerb
		// aufgeloest, statt nur die zuletzt gefundene Liga-ID zu verwenden.
		if (!FmtvService::competition($this->_db,(int)$seasonId,$cupName)) $seasonId=$this->resolveCompetitionSeasonId($seasonId,$cupName);
		$seasonLabel = (string) $seasonId;
		$hasSeasonCycle = false;
		$seasonCycleCheck = @$this->_db->connection->query("SHOW COLUMNS FROM saison LIKE 'season_cycle_id'");
		if ($seasonCycleCheck) {
			$hasSeasonCycle = $seasonCycleCheck->num_rows > 0;
			$seasonCycleCheck->free();
		}
		$seasonResult = $this->_db->querySelect($hasSeasonCycle ? 'name,season_cycle_id' : 'name', 'saison', 'id = %d', $seasonId, 1);
		$seasonRow = $seasonResult ? $seasonResult->fetch_array() : null;
		if ($seasonResult) $seasonResult->free();
		if (trim((string) ($seasonRow['name'] ?? '')) !== '') {
			$seasonLabel = trim((string) $seasonRow['name']);
		}
		$seasonSequence = $this->getSeasonSequence($seasonId, (int) ($seasonRow['season_cycle_id'] ?? 0), $seasonLabel);
		if ($seasonSequence > 0) $seasonLabel = (string) $seasonSequence;
		$pageTitle = $cupName;
		$data = class_exists('InternationalCompetitionService')
			? InternationalCompetitionService::getCompetitionOverview($this->_db, $seasonId, $cupName)
			: array('matches' => array(), 'table' => array());
		$tab = trim((string) $this->_websoccer->getRequestParameter('tab'));
		$magazinePage = max(1, min(5, (int) $this->_websoccer->getRequestParameter('p')));
		$magazineIssueKey = trim((string) $this->_websoccer->getRequestParameter('mag_issue'));
		if ($this->_competitionKey === 'sc') {
			if (!in_array($tab, array('overview', 'schedule', 'stats', 'archive'), true)) $tab = 'overview';
		} elseif (!in_array($tab, array('news', 'table', 'schedule', 'stats', 'archive', 'ko'), true)) {
			$tab = $isMainInternationalPage ? 'news' : 'table';
		}
		$statsTab = trim((string) $this->_websoccer->getRequestParameter('stats_tab'));
		if (!in_array($statsTab, array('overview', 'scorers', 'assists', 'points', 'cleansheets', 'cards', 'players', 'teams'), true)) {
			$statsTab = 'overview';
		}
		if ($this->_competitionKey === 'sc' && $statsTab === 'cleansheets') $statsTab = 'overview';
		$phase = trim((string) $this->_websoccer->getRequestParameter('phase'));
		$matchday = (int) $this->_websoccer->getRequestParameter('matchday');
		$filteredMatches = $data['matches'];
		$participantCount = count($data['table']);
		$formatPlan = class_exists('InternationalCompetitionService')
			? InternationalCompetitionService::getCompetitionFormatPlan($participantCount, (int) getConfig('intcomp_league_phase_matchdays', 8))
			: array('league_matchdays' => max(1, (int) getConfig('intcomp_league_phase_matchdays', 8)), 'knockout_size' => min(16, $participantCount), 'knockout_round' => 'Achtelfinale', 'eliminated_after_league' => max(0, $participantCount - min(16, $participantCount)));
		$liveFormat=FmtvService::round($this->_db,(int)$seasonId,$cupName,'Ligaphase');
		$withPlayoffs=$liveFormat && (int)$liveFormat['expected']>=108 && (!$participantCount || $participantCount===36);
		$leaguePhaseMatchdays=$withPlayoffs?intdiv((int)$liveFormat['expected'],18):(int)($formatPlan['league_matchdays']??0);
		foreach ($data['matches'] as $competitionMatch) {
			if (preg_match('/^Ligaphase Spieltag\s+(\d+)$/', trim((string) ($competitionMatch['pokalrunde'] ?? '')), $matchdayMatch)) {
				$leaguePhaseMatchdays = max($leaguePhaseMatchdays, (int) $matchdayMatch[1]);
			}
		}
		$directQualifierCount=$withPlayoffs?8:(int)($formatPlan['knockout_size']??min(16,$participantCount));
		$qualificationRules = array(
			'teams' => $withPlayoffs?36:$participantCount,
			'matchdays' => $leaguePhaseMatchdays,
			'direct' => $directQualifierCount,
			'direct_round' => (string) ($formatPlan['knockout_round'] ?? 'Achtelfinale'),
			'eliminated' => $withPlayoffs?12:(int)($formatPlan['eliminated_after_league']??max(0,$participantCount-$directQualifierCount)),
			'use_playoffs' => $withPlayoffs
		);
		if ($matchday > 0) {
			$filteredMatches = array_values(array_filter($filteredMatches, function ($m) use ($matchday) {
				$r = (string) ($m['pokalrunde'] ?? '');
				if (strpos($r, 'Ligaphase Spieltag ') === 0) {
					return ((int) trim(str_replace('Ligaphase Spieltag ', '', $r)) === $matchday);
				}
				return true;
			}));
		}
		if (strlen($phase)) {
			$filteredMatches = array_values(array_filter($filteredMatches, function ($m) use ($phase) {
				$r = (string) ($m['pokalrunde'] ?? '');
				$p = InternationalCompetitionModel::phaseFromRound($r);
				return $p === $phase;
			}));
		}
		$teamNames = array();
		foreach ($data['matches'] as $m) {
			$teamNames[(int) ($m['home_verein'] ?? 0)] = TRUE;
			$teamNames[(int) ($m['gast_verein'] ?? 0)] = TRUE;
		}
		$stats = in_array($tab, array('news', 'table', 'ko', 'stats'), true)
			? $this->computeStats($seasonId, $cupName, $tab === 'stats' || ($tab === 'news' && $magazinePage === 4))
			: array('scorers' => array(), 'assists' => array(), 'cleansheets' => array(), 'teams' => array(), 'summary' => array());
		$magazine = $this->buildInternationalMagazine($seasonId, $cupName, $data['matches'], $data['table'], $stats, $magazinePage, $magazineIssueKey);
		$competitionSwitchers = array(
			array('page_id' => 'champions-league', 'label' => (string) getConfig('intcomp_cl_name', 'Champions League'), 'enabled' => true, 'logo_path' => $this->getCompetitionLogoPath('cl')),
			array('page_id' => 'europa-league', 'label' => (string) getConfig('intcomp_el_name', 'Europa League'), 'enabled' => true, 'logo_path' => $this->getCompetitionLogoPath('el')),
			array('page_id' => 'conference-league', 'label' => (string) getConfig('intcomp_ecl_name', 'Conference League'), 'enabled' => (SeasonSchedulerService::conferenceLeagueEnabled($this->_db)), 'logo_path' => $this->getCompetitionLogoPath('ecl'))
		);
		$archiveRows = class_exists('InternationalCompetitionService')
			? InternationalCompetitionService::getArchiveRows($this->_db, $this->_competitionKey, 80)
			: array();

		$archiveSeasonId = (int) $this->_websoccer->getRequestParameter('archive_season');
		$archiveDetail = null;
		if ($archiveSeasonId > 0 && class_exists('InternationalCompetitionService')) {
			$archiveDetail = InternationalCompetitionService::getArchiveRow($this->_db, $archiveSeasonId, $this->_competitionKey);
		}

		// Extend team map with archive teams (winner/finalist), so names always resolve.
		$archiveTeamIds = array();
		$archivePlayerIds = array();
		foreach ($archiveRows as $ar) {
			$archiveTeamIds[(int) ($ar['winner_team_id'] ?? 0)] = true;
			$archiveTeamIds[(int) ($ar['finalist_team_id'] ?? 0)] = true;
			$archivePlayerIds[(int) ($ar['top_scorer_player_id'] ?? 0)] = true;
			$archivePlayerIds[(int) ($ar['top_assist_player_id'] ?? 0)] = true;
			$archivePlayerIds[(int) ($ar['best_player_id'] ?? 0)] = true;
		}
		if ($archiveDetail) {
			$archiveTeamIds[(int) ($archiveDetail['winner_team_id'] ?? 0)] = true;
			$archiveTeamIds[(int) ($archiveDetail['finalist_team_id'] ?? 0)] = true;
			$archivePlayerIds[(int) ($archiveDetail['top_scorer_player_id'] ?? 0)] = true;
			$archivePlayerIds[(int) ($archiveDetail['top_assist_player_id'] ?? 0)] = true;
			$archivePlayerIds[(int) ($archiveDetail['best_player_id'] ?? 0)] = true;
		}
		foreach (array_keys($archiveTeamIds) as $tid) {
			if ($tid > 0) $teamNames[$tid] = true;
		}

		// refresh team name map now including archive teams
		$nameMap = array();
		$teamInfoMap = array();
		$teamIds = array_values(array_filter(array_map('intval', array_keys($teamNames)), function ($id) { return $id > 0; }));
		if (count($teamIds)) {
			$teamResult = @$this->_db->connection->query('SELECT id,name,bild,liga_id FROM verein WHERE id IN (' . implode(',', $teamIds) . ')');
			if ($teamResult) {
				while ($teamRow = $teamResult->fetch_assoc()) {
					$teamId = (int) ($teamRow['id'] ?? 0);
					if ($teamId < 1) continue;
					$nameMap[$teamId] = (string) ($teamRow['name'] ?? ('#' . $teamId));
					$teamInfoMap[$teamId] = array(
						'id' => $teamId,
						'name' => (string) ($teamRow['name'] ?? ('#' . $teamId)),
						'logo' => (string) ($teamRow['bild'] ?? ''),
						'league_id' => (int) ($teamRow['liga_id'] ?? 0)
					);
				}
				$teamResult->free();
			}
		}
		$ownClub = $this->loadOwnClubInfo();
		$bracket = $this->buildKnockoutBracket($data['matches']);
		$tournamentTotals = $this->buildTournamentTotals($data['matches']);
		if (isset($stats['summary']) && is_array($stats['summary'])) {
			$tournamentTotals = array_merge($tournamentTotals, $stats['summary']);
		}

		// resolve archive player names
		$archivePlayerIds = array_filter(array_map('intval', array_keys($archivePlayerIds)), function ($x) { return $x > 0; });
		$archivePlayerNameMap = $this->loadPlayerNameMap($archivePlayerIds);
		$archivePlayerClubMap = $this->loadPlayerClubMap($archivePlayerIds);

		$archiveRowsEnriched = array();
		foreach ($archiveRows as $ar) {
			$ts = (int) ($ar['top_scorer_player_id'] ?? 0);
			$ta = (int) ($ar['top_assist_player_id'] ?? 0);
			$bp = (int) ($ar['best_player_id'] ?? 0);
			$ar['winner_team_name'] = $nameMap[(int) ($ar['winner_team_id'] ?? 0)] ?? '';
			$ar['finalist_team_name'] = $nameMap[(int) ($ar['finalist_team_id'] ?? 0)] ?? '';
			$ar['top_scorer_player_name'] = $archivePlayerNameMap[$ts] ?? '';
			$ar['top_scorer_club_name'] = $archivePlayerClubMap[$ts] ?? '';
			$ar['top_assist_player_name'] = $archivePlayerNameMap[$ta] ?? '';
			$ar['top_assist_club_name'] = $archivePlayerClubMap[$ta] ?? '';
			$ar['best_player_name'] = $archivePlayerNameMap[$bp] ?? '';
			$ar['best_player_club_name'] = $archivePlayerClubMap[$bp] ?? '';
			$archiveRowsEnriched[] = $ar;
		}

		if ($archiveDetail) {
			$ts = (int) ($archiveDetail['top_scorer_player_id'] ?? 0);
			$ta = (int) ($archiveDetail['top_assist_player_id'] ?? 0);
			$bp = (int) ($archiveDetail['best_player_id'] ?? 0);
			$archiveDetail['winner_team_name'] = $nameMap[(int) ($archiveDetail['winner_team_id'] ?? 0)] ?? '';
			$archiveDetail['finalist_team_name'] = $nameMap[(int) ($archiveDetail['finalist_team_id'] ?? 0)] ?? '';
			$archiveDetail['top_scorer_player_name'] = $archivePlayerNameMap[$ts] ?? '';
			$archiveDetail['top_scorer_club_name'] = $archivePlayerClubMap[$ts] ?? '';
			$archiveDetail['top_assist_player_name'] = $archivePlayerNameMap[$ta] ?? '';
			$archiveDetail['top_assist_club_name'] = $archivePlayerClubMap[$ta] ?? '';
			$archiveDetail['best_player_name'] = $archivePlayerNameMap[$bp] ?? '';
			$archiveDetail['best_player_club_name'] = $archivePlayerClubMap[$bp] ?? '';
		}
		$superCup = $this->_competitionKey === 'sc'
			? $this->buildSuperCupViewData($seasonId, $cupName, $seasonLabel)
			: array();

		return array(
			'competitionName' => $pageTitle,
			'seasonId' => $seasonId,
			'fmtv_draws' => FmtvService::competition($this->_db,(int)$seasonId,$cupName),
			'seasonLabel' => $seasonLabel,
			'matches' => $filteredMatches,
			'tableRows' => $data['table'],
			'teamNameMap' => $nameMap,
			'teamInfoMap' => $teamInfoMap,
			'ownClub' => $ownClub,
			'knockoutBracket' => $bracket,
			'tournamentTotals' => $tournamentTotals,
			'activeTab' => $tab,
			'activeStatsTab' => $statsTab,
			'filterMatchday' => $matchday,
			'filterPhase' => $phase,
			'leaguePhaseMatchdays' => $leaguePhaseMatchdays,
			'qualificationRules' => $qualificationRules,
			'stats' => $stats,
			'magazine' => $magazine,
			'magazinePage' => $magazinePage,
			'competitionKey' => $this->_competitionKey,
			'competitionSwitchers' => $competitionSwitchers,
			'competitionLogoPath' => $this->getCompetitionLogoPath($this->_competitionKey),
			'competitionTrophyPath' => $this->getCompetitionTrophyPath($this->_competitionKey),
			'archiveRows' => $archiveRowsEnriched,
			'archiveSeasonId' => $archiveSeasonId,
			'archiveDetail' => $archiveDetail,
			'superCup' => $superCup,
			'playerPageId' => 'player',
			'competitionPageId' => $currentPageId
		);
	}

	private function buildSuperCupViewData($seasonId, $cupName, $seasonLabel) {
		$seasonId = (int) $seasonId;
		$cupNameEsc = $this->_db->connection->real_escape_string((string) $cupName);
		$sql = "SELECT M.id,M.saison_id,M.datum,M.home_verein,M.gast_verein,M.home_tore,M.gast_tore,M.berechnet,M.elfmeter,M.zuschauer,M.winner_team_id,"
			. "H.name AS home_name,H.bild AS home_logo,G.name AS guest_name,G.bild AS guest_logo,"
			. "S.name AS season_name,ST.name AS stadium_name,ST.stadt AS stadium_city,ST.land AS stadium_country "
			. "FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein "
			. "LEFT JOIN saison S ON S.id=M.saison_id LEFT JOIN verein VH ON VH.id=M.home_verein "
			. "LEFT JOIN stadion ST ON ST.id=IF(M.stadion_id IS NOT NULL AND M.stadion_id>0,M.stadion_id,VH.stadion_id) "
			. "WHERE M.pokalname='" . $cupNameEsc . "' AND M.pokalrunde='Finale' ORDER BY M.datum DESC,M.id DESC LIMIT 100";
		$result = @$this->_db->connection->query($sql);
		$allFinals = array();
		$current = null;
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$row['id'] = (int) ($row['id'] ?? 0);
				$row['saison_id'] = (int) ($row['saison_id'] ?? 0);
				$row['datum'] = (int) ($row['datum'] ?? 0);
				$row['home_verein'] = (int) ($row['home_verein'] ?? 0);
				$row['gast_verein'] = (int) ($row['gast_verein'] ?? 0);
				$row['home_tore'] = (int) ($row['home_tore'] ?? 0);
				$row['gast_tore'] = (int) ($row['gast_tore'] ?? 0);
				$row['winner_team_id'] = (int) ($row['winner_team_id'] ?? 0);
				$row['zuschauer'] = (int) ($row['zuschauer'] ?? 0);
				$row['is_played'] = ((string) ($row['berechnet'] ?? '0') === '1');
				if ($row['is_played'] && $row['winner_team_id'] < 1) {
					if ($row['home_tore'] > $row['gast_tore']) $row['winner_team_id'] = $row['home_verein'];
					elseif ($row['gast_tore'] > $row['home_tore']) $row['winner_team_id'] = $row['gast_verein'];
				}
				$row['winner_name'] = $row['winner_team_id'] === $row['home_verein'] ? $row['home_name'] : ($row['winner_team_id'] === $row['gast_verein'] ? $row['guest_name'] : '');
				$row['winner_logo'] = $row['winner_team_id'] === $row['home_verein'] ? $row['home_logo'] : ($row['winner_team_id'] === $row['gast_verein'] ? $row['guest_logo'] : '');
				if ($row['saison_id'] === $seasonId && $current === null) $current = $row;
				if ($row['is_played']) $allFinals[] = $row;
			}
			$result->free();
		}

		$headToHead = array('matches' => 0, 'home_wins' => 0, 'draws' => 0, 'guest_wins' => 0, 'home_goals' => 0, 'guest_goals' => 0);
		if ($current && $current['home_verein'] > 0 && $current['gast_verein'] > 0) {
			$homeId = (int) $current['home_verein'];
			$guestId = (int) $current['gast_verein'];
			$h2hSql = "SELECT home_verein,gast_verein,home_tore,gast_tore,winner_team_id FROM spiel WHERE berechnet='1' AND ((home_verein=" . $homeId . " AND gast_verein=" . $guestId . ") OR (home_verein=" . $guestId . " AND gast_verein=" . $homeId . ")) ORDER BY datum DESC LIMIT 500";
			$h2hResult = @$this->_db->connection->query($h2hSql);
			if ($h2hResult) {
				while ($h = $h2hResult->fetch_assoc()) {
					$homeWasHome = ((int) ($h['home_verein'] ?? 0) === $homeId);
					$homeGoals = $homeWasHome ? (int) ($h['home_tore'] ?? 0) : (int) ($h['gast_tore'] ?? 0);
					$guestGoals = $homeWasHome ? (int) ($h['gast_tore'] ?? 0) : (int) ($h['home_tore'] ?? 0);
					$winner = (int) ($h['winner_team_id'] ?? 0);
					$headToHead['matches']++;
					$headToHead['home_goals'] += $homeGoals;
					$headToHead['guest_goals'] += $guestGoals;
					if ($winner === $homeId || ($winner < 1 && $homeGoals > $guestGoals)) $headToHead['home_wins']++;
					elseif ($winner === $guestId || ($winner < 1 && $guestGoals > $homeGoals)) $headToHead['guest_wins']++;
					else $headToHead['draws']++;
				}
				$h2hResult->free();
			}
		}

		$titleMap = array();
		foreach ($allFinals as $final) {
			$winnerId = (int) ($final['winner_team_id'] ?? 0);
			if ($winnerId < 1) continue;
			if (!isset($titleMap[$winnerId])) $titleMap[$winnerId] = array('team_id' => $winnerId, 'name' => (string) $final['winner_name'], 'logo' => (string) $final['winner_logo'], 'titles' => 0);
			$titleMap[$winnerId]['titles']++;
		}
		$titleRecords = array_values($titleMap);
		usort($titleRecords, function ($a, $b) {
			if ((int) $a['titles'] === (int) $b['titles']) return strcmp((string) $a['name'], (string) $b['name']);
			return (int) $b['titles'] - (int) $a['titles'];
		});

		return array(
			'current' => $current,
			'history' => $allFinals,
			'head_to_head' => $headToHead,
			'title_records' => $titleRecords,
			'season_label' => (string) $seasonLabel,
			'qualification_text' => 'Das Finale wird automatisch angelegt, sobald die Sieger der Champions League und Europa League der Vorsaison feststehen.'
		);
	}

	private function getSeasonSequence($seasonId, $cycleId, $fallbackName) {
		$seasonId = (int) $seasonId;
		$cycleId = (int) $cycleId;
		if ($cycleId > 0) {
			$res = @$this->_db->connection->query('SELECT COUNT(*) AS total FROM season_cycle WHERE id <= ' . $cycleId);
			$row = $res ? $res->fetch_assoc() : null;
			if ($res) $res->free();
			if ((int) ($row['total'] ?? 0) > 0) return (int) $row['total'];
		}
		if (preg_match('/^Saison\s+(\d+)$/i', trim((string) $fallbackName), $match)) {
			return (int) $match[1];
		}
		return $seasonId > 0 ? $seasonId : 0;
	}

	private function loadOwnClubInfo() {
		$user = $this->_websoccer->getUser();
		if (!$user || $user->getRole() === ROLE_GUEST) {
			return null;
		}
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) {
			return null;
		}
		$r = $this->_db->querySelect('V.id,V.name,V.bild,L.name AS league_name', 'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id', 'V.id = %d', $clubId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		if (!$row) {
			return null;
		}
		return array(
			'id' => (int) ($row['id'] ?? 0),
			'name' => (string) ($row['name'] ?? ''),
			'logo' => (string) ($row['bild'] ?? ''),
			'league_name' => (string) ($row['league_name'] ?? '')
		);
	}

	private function buildKnockoutBracket(array $matches) {
		$rounds = array(
			'r16' => array('label' => 'Achtelfinale', 'matches' => array()),
			'qf' => array('label' => 'Viertelfinale', 'matches' => array()),
			'sf' => array('label' => 'Halbfinale', 'matches' => array()),
			'final' => array('label' => 'Finale', 'matches' => array())
		);
		$roundOrder = array('r16' => 1, 'qf' => 2, 'sf' => 3, 'final' => 4);
		foreach ($matches as $match) {
			$phase = self::phaseFromRound((string) ($match['pokalrunde'] ?? ''));
			if (!isset($rounds[$phase])) {
				continue;
			}
			$key = $this->knockoutPairKey($match);
			if (!isset($rounds[$phase]['matches'][$key])) {
				$rounds[$phase]['matches'][$key] = array(
					'phase' => $phase,
					'round_label' => $rounds[$phase]['label'],
					'date' => (int) ($match['datum'] ?? 0),
					'home_id' => (int) ($match['home_verein'] ?? 0),
					'away_id' => (int) ($match['gast_verein'] ?? 0),
					'home_goals' => 0,
					'away_goals' => 0,
					'played' => false,
					'legs' => array(),
					'decision_label' => ''
				);
			}
			$item =& $rounds[$phase]['matches'][$key];
			$item['date'] = min((int) $item['date'], (int) ($match['datum'] ?? $item['date']));
			$played = ((string) ($match['berechnet'] ?? '0') === '1');
			if ($played) {
				$item['played'] = true;
				if ((int) ($match['home_verein'] ?? 0) === (int) $item['home_id']) {
					$item['home_goals'] += (int) ($match['home_tore'] ?? 0);
					$item['away_goals'] += (int) ($match['gast_tore'] ?? 0);
				} else {
					$item['home_goals'] += (int) ($match['gast_tore'] ?? 0);
					$item['away_goals'] += (int) ($match['home_tore'] ?? 0);
				}
			}
			$decision = (string) ($match['decision_type'] ?? '');
			if ($decision === 'penalties') {
				$item['decision_label'] = 'n. E.';
			} elseif ($decision === 'extra_time' || strpos((string) ($match['pokalrunde'] ?? ''), 'Entscheidung') !== false) {
				$item['decision_label'] = 'n. V.';
			}
			$item['legs'][] = $match;
			unset($item);
		}
		foreach ($rounds as $phase => $round) {
			$list = array_values($round['matches']);
			usort($list, function ($a, $b) use ($roundOrder) {
				$cmp = ((int) ($a['date'] ?? 0)) <=> ((int) ($b['date'] ?? 0));
				if ($cmp !== 0) return $cmp;
				return ((int) ($roundOrder[$a['phase']] ?? 9)) <=> ((int) ($roundOrder[$b['phase']] ?? 9));
			});
			$rounds[$phase]['matches'] = $list;
		}
		return $rounds;
	}

	private function knockoutPairKey(array $match) {
		$a = (int) ($match['home_verein'] ?? 0);
		$b = (int) ($match['gast_verein'] ?? 0);
		if ($a > $b) {
			$tmp = $a; $a = $b; $b = $tmp;
		}
		return $a . '-' . $b;
	}

	private function buildTournamentTotals(array $matches) {
		$played = 0;
		$goals = 0;
		$homeWins = 0;
		$awayWins = 0;
		$draws = 0;
		$shootouts = 0;
		$spectators = 0;
		foreach ($matches as $match) {
			if ((string) ($match['berechnet'] ?? '0') !== '1') {
				continue;
			}
			$played++;
			$homeGoals = (int) ($match['home_tore'] ?? 0);
			$awayGoals = (int) ($match['gast_tore'] ?? 0);
			$goals += $homeGoals + $awayGoals;
			if ($homeGoals > $awayGoals) $homeWins++;
			elseif ($awayGoals > $homeGoals) $awayWins++;
			else $draws++;
			if ((string) ($match['decision_type'] ?? '') === 'penalties' || (string) ($match['elfmeter'] ?? '0') === '1') $shootouts++;
			$spectators += (int) ($match['zuschauer'] ?? 0);
		}
		return array(
			'matches_total' => count($matches),
			'matches_played' => $played,
			'goals' => $goals,
			'goals_per_match' => $played > 0 ? round($goals / $played, 2) : 0,
			'home_wins' => $homeWins,
			'away_wins' => $awayWins,
			'draws' => $draws,
			'home_win_pct' => $played > 0 ? round(($homeWins / $played) * 100, 1) : 0,
			'away_win_pct' => $played > 0 ? round(($awayWins / $played) * 100, 1) : 0,
			'draw_pct' => $played > 0 ? round(($draws / $played) * 100, 1) : 0,
			'shootouts' => $shootouts,
			'spectators' => $spectators,
			'spectators_per_match' => $played > 0 ? (int) round($spectators / $played) : 0,
			'yellow_cards' => 0,
			'red_cards' => 0
		);
	}

	public static function phaseFromRound($round) {
		$r = strtolower(trim((string) $round));
		if (strpos($r, 'ligaphase') === 0) return 'league';
		if (strpos($r, 'playoff') === 0 || strpos($r, 'play-off') === 0) return 'playoff';
		if (strpos($r, 'achtel') !== false) return 'r16';
		if (strpos($r, 'viertel') !== false) return 'qf';
		if (strpos($r, 'halb') !== false) return 'sf';
		if (strpos($r, 'finale') !== false) return 'final';
		return 'other';
	}

	private function computeStats($seasonId, $cupName, $fullStats = false) {
		$out = array('scorers' => array(), 'assists' => array(), 'points' => array(), 'cleansheets' => array(), 'cards' => array(), 'players' => array(), 'teams' => array(), 'summary' => array());
		try {
			$seasonId = (int) $seasonId;
			$cupEscaped = $this->_db->connection->real_escape_string((string) $cupName);
			$limit = $fullStats ? 500 : 20;
			$sql = "SELECT B.spieler_id,B.team_id,P.vorname,P.nachname,P.kunstname,P.picture,V.name AS club_name,V.bild AS club_logo,
				COUNT(DISTINCT B.spiel_id) AS appearances,SUM(COALESCE(B.minuten_gespielt,0)) AS minutes,
				SUM(COALESCE(B.tore,0)) AS goals,SUM(COALESCE(B.assists,0)) AS assists,
				SUM(COALESCE(B.karte_gelb,0)) AS yellow,SUM(COALESCE(B.karte_rot,0)) AS red,
				AVG(NULLIF(B.note,0)) AS avg_rating
			FROM spiel_berechnung B
			INNER JOIN spiel M ON M.id=B.spiel_id
			INNER JOIN spieler P ON P.id=B.spieler_id
			LEFT JOIN verein V ON V.id=B.team_id
			WHERE M.saison_id={$seasonId} AND M.pokalname='{$cupEscaped}' AND M.berechnet='1'
			GROUP BY B.spieler_id,B.team_id,P.vorname,P.nachname,P.kunstname,P.picture,V.name,V.bild
			ORDER BY goals DESC,assists DESC,B.spieler_id ASC LIMIT {$limit}";
			$res = @$this->_db->connection->query($sql);
			$players = array();
			if ($res) {
				while ($row = $res->fetch_assoc()) {
					$name = trim((string) ($row['kunstname'] ?? ''));
					if ($name === '') $name = trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
					$row['player_id'] = (int) ($row['spieler_id'] ?? 0);
					$row['team_id'] = (int) ($row['team_id'] ?? 0);
					$row['player_name'] = $name !== '' ? $name : ('#' . $row['player_id']);
					$row['appearances'] = (int) ($row['appearances'] ?? 0);
					$row['minutes'] = (int) ($row['minutes'] ?? 0);
					$row['goals'] = (int) ($row['goals'] ?? 0);
					$row['assists'] = (int) ($row['assists'] ?? 0);
					$row['points'] = $row['goals'] + $row['assists'];
					$row['yellow'] = (int) ($row['yellow'] ?? 0);
					$row['yellow_red'] = 0;
					$row['red'] = (int) ($row['red'] ?? 0);
					$row['avg_rating'] = (float) ($row['avg_rating'] ?? 0);
					$row['goals_per_game'] = $row['appearances'] > 0 ? $row['goals'] / $row['appearances'] : 0;
					$row['assists_per_game'] = $row['appearances'] > 0 ? $row['assists'] / $row['appearances'] : 0;
					$row['minutes_per_goal'] = $row['goals'] > 0 ? (int) round($row['minutes'] / $row['goals']) : 0;
					$players[] = $row;
				}
				$res->free();
			}
			$out['scorers'] = array_values(array_filter($players, function ($row) { return (int) $row['goals'] > 0; }));
			if (!$fullStats) return $out;
			$out['players'] = $players;
			$out['assists'] = $players;
			usort($out['assists'], function ($a, $b) { return ($b['assists'] <=> $a['assists']) ?: ($b['goals'] <=> $a['goals']); });
			$out['assists'] = array_values(array_filter($out['assists'], function ($row) { return (int) $row['assists'] > 0; }));
			$out['points'] = $players;
			usort($out['points'], function ($a, $b) { return ($b['points'] <=> $a['points']) ?: ($b['goals'] <=> $a['goals']); });
			$out['cards'] = $players;
			usort($out['cards'], function ($a, $b) {
				$ac = $a['yellow'] + (3 * $a['red']); $bc = $b['yellow'] + (3 * $b['red']);
				return ($bc <=> $ac) ?: ($b['red'] <=> $a['red']);
			});
			$out['cards'] = array_values(array_filter($out['cards'], function ($row) { return ((int) $row['yellow'] + (int) $row['red']) > 0; }));
			$yellow = 0; $red = 0;
			foreach ($players as $player) { $yellow += $player['yellow']; $red += $player['red']; }
			$out['summary'] = array('yellow_cards' => $yellow, 'red_cards' => $red);

			$keeperSql = "SELECT B.spieler_id,B.team_id,P.vorname,P.nachname,P.kunstname,P.picture,V.name AS club_name,V.bild AS club_logo,
				COUNT(DISTINCT B.spiel_id) AS appearances,
				SUM(CASE WHEN (B.team_id=M.home_verein AND COALESCE(M.gast_tore,0)=0) OR (B.team_id=M.gast_verein AND COALESCE(M.home_tore,0)=0) THEN 1 ELSE 0 END) AS clean_sheets
			FROM spiel_berechnung B INNER JOIN spiel M ON M.id=B.spiel_id INNER JOIN spieler P ON P.id=B.spieler_id LEFT JOIN verein V ON V.id=B.team_id
			WHERE M.saison_id={$seasonId} AND M.pokalname='{$cupEscaped}' AND M.berechnet='1' AND B.position='Torwart'
			GROUP BY B.spieler_id,B.team_id,P.vorname,P.nachname,P.kunstname,P.picture,V.name,V.bild
			ORDER BY clean_sheets DESC,appearances DESC LIMIT 100";
			$keeperResult = @$this->_db->connection->query($keeperSql);
			if ($keeperResult) {
				while ($row = $keeperResult->fetch_assoc()) {
					$name = trim((string) ($row['kunstname'] ?? ''));
					if ($name === '') $name = trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
					$row['player_id'] = (int) ($row['spieler_id'] ?? 0);
					$row['team_id'] = (int) ($row['team_id'] ?? 0);
					$row['player_name'] = $name;
					$row['appearances'] = (int) ($row['appearances'] ?? 0);
					$row['clean_sheets'] = (int) ($row['clean_sheets'] ?? 0);
					$row['clean_sheet_pct'] = $row['appearances'] > 0 ? (100 * $row['clean_sheets'] / $row['appearances']) : 0;
					$out['cleansheets'][] = $row;
				}
				$keeperResult->free();
			}

			// Team statistics are derived from completed matches in one pass.
			$res = $this->_db->querySelect(
				'id,home_verein,gast_verein,home_tore,gast_tore,berechnet',
				'spiel',
				"saison_id = %d AND pokalname = '%s' AND berechnet = '1' ORDER BY id ASC",
				array((int) $seasonId, $cupName),
				5000
			);
			$t = array();
			while ($m = $res->fetch_array()) {
				$h = (int) ($m['home_verein'] ?? 0);
				$g = (int) ($m['gast_verein'] ?? 0);
				$ht = (int) ($m['home_tore'] ?? 0);
				$gt = (int) ($m['gast_tore'] ?? 0);
				if ($h < 1 || $g < 1) continue;
				if (!isset($t[$h])) $t[$h] = array('team_id' => $h, 'played' => 0, 'w' => 0, 'd' => 0, 'l' => 0, 'gf' => 0, 'ga' => 0, 'clean_sheets' => 0);
				if (!isset($t[$g])) $t[$g] = array('team_id' => $g, 'played' => 0, 'w' => 0, 'd' => 0, 'l' => 0, 'gf' => 0, 'ga' => 0, 'clean_sheets' => 0);
				$t[$h]['played']++; $t[$g]['played']++;
				$t[$h]['gf'] += $ht; $t[$h]['ga'] += $gt;
				$t[$g]['gf'] += $gt; $t[$g]['ga'] += $ht;
				if ($gt === 0) $t[$h]['clean_sheets']++;
				if ($ht === 0) $t[$g]['clean_sheets']++;
				if ($ht > $gt) { $t[$h]['w']++; $t[$g]['l']++; }
				elseif ($gt > $ht) { $t[$g]['w']++; $t[$h]['l']++; }
				else { $t[$h]['d']++; $t[$g]['d']++; }
			}
			$res->free();
			$teamNameMap = array();
			$teamIds = array_values(array_filter(array_map('intval', array_keys($t)), function ($id) { return $id > 0; }));
			if (count($teamIds)) {
				$teamsResult = @$this->_db->connection->query('SELECT id,name,bild FROM verein WHERE id IN (' . implode(',', $teamIds) . ')');
				if ($teamsResult) {
					while ($teamRow = $teamsResult->fetch_assoc()) {
						$teamNameMap[(int) $teamRow['id']] = $teamRow;
					}
					$teamsResult->free();
				}
			}
			foreach ($t as $row) {
				$info = $teamNameMap[(int) $row['team_id']] ?? array();
				$row['team_name'] = (string) ($info['name'] ?? ('#' . (int) $row['team_id']));
				$row['club_logo'] = (string) ($info['bild'] ?? '');
				$out['teams'][] = $row;
			}
			usort($out['teams'], function ($a, $b) { return ($b['w'] <=> $a['w']) ?: ($b['gf'] <=> $a['gf']); });
		} catch (\Throwable $e) {
			return $out;
		}
		return $out;
	}

	private function internationalNewsFeedStyle($category, $phaseKey) {
		$c = (string) $category;
		$pk = (string) $phaseKey;
		if ($pk === 'final' || $c === 'Finale') {
			return 'final';
		}
		if ($c === 'KO-Drama') {
			return 'ko';
		}
		if ($c === 'Torfestival') {
			return 'goals';
		}
		if ($c === 'Comebacks' || $c === 'Sensationen' || $c === 'Favoriten unter Druck') {
			return 'comeback';
		}
		return '';
	}

	private function goalsForTeamInMatch(array $row, $teamId) {
		$teamId = (int) $teamId;
		$h = (int) ($row['home_verein'] ?? 0);
		$g = (int) ($row['gast_verein'] ?? 0);
		if ($teamId === $h) {
			return (int) ($row['home_tore'] ?? 0);
		}
		if ($teamId === $g) {
			return (int) ($row['gast_tore'] ?? 0);
		}
		return 0;
	}

	private function buildTwoLegComebackFeedItems(array $playedMatchesAsc, array $teamNameMap) {
		$out = array();
		$hinByKey = array();
		foreach ($playedMatchesAsc as $m) {
			if ((string) ($m['berechnet'] ?? '0') !== '1') {
				continue;
			}
			$round = trim((string) ($m['pokalrunde'] ?? ''));
			if ($round === '') {
				continue;
			}
			if (preg_match('/^(.+)\s+\(Hin\)$/u', $round, $mm)) {
				$base = trim((string) ($mm[1] ?? ''));
				$h = (int) ($m['home_verein'] ?? 0);
				$g = (int) ($m['gast_verein'] ?? 0);
				if ($h < 1 || $g < 1) {
					continue;
				}
				$a = min($h, $g);
				$b = max($h, $g);
				$key = $a . '_' . $b . '|' . $base;
				$hinByKey[$key] = $m;
			} elseif (preg_match('/^(.+)\s+\(Rueck\)$/u', $round, $mm)) {
				$base = trim((string) ($mm[1] ?? ''));
				$h = (int) ($m['home_verein'] ?? 0);
				$g = (int) ($m['gast_verein'] ?? 0);
				if ($h < 1 || $g < 1) {
					continue;
				}
				$a = min($h, $g);
				$b = max($h, $g);
				$key = $a . '_' . $b . '|' . $base;
				if (!isset($hinByKey[$key])) {
					continue;
				}
				$hinM = $hinByKey[$key];
				$Ah = (int) ($hinM['home_verein'] ?? 0);
				$Bh = (int) ($hinM['gast_verein'] ?? 0);
				$gA1 = $this->goalsForTeamInMatch($hinM, $Ah);
				$gB1 = $this->goalsForTeamInMatch($hinM, $Bh);
				if ($gA1 === $gB1) {
					continue;
				}
				$gA2 = $this->goalsForTeamInMatch($m, $Ah);
				$gB2 = $this->goalsForTeamInMatch($m, $Bh);
				$totA = $gA1 + $gA2;
				$totB = $gB1 + $gB2;
				if ($totA === $totB) {
					continue;
				}
				$winnerId = ($totA > $totB) ? $Ah : $Bh;
				$loserId = ($totA > $totB) ? $Bh : $Ah;
				$winnerTrailed = ($winnerId === $Ah) ? ($gA1 < $gB1) : ($gB1 < $gA1);
				if (!$winnerTrailed) {
					continue;
				}
				$phaseKey = self::phaseFromRound($base);
				if ($phaseKey === 'league') {
					continue;
				}
				$wn = (string) ($teamNameMap[$winnerId] ?? ('#' . $winnerId));
				$ln = (string) ($teamNameMap[$loserId] ?? ('#' . $loserId));
				$title = 'Comeback nach Hinspiel: ' . $wn;
				$text = 'Nach dem Hinspiel (' . $gA1 . ':' . $gB1 . ') lag ' . $wn . ' hinten. Im Rückspiel (' . $gA2 . ':' . $gB2 . ') drehte die Mannschaft das Duell gegen ' . $ln . ' — Gesamtscore ' . $totA . ':' . $totB . '.';
				$out[] = array(
					'category' => 'Comebacks',
					'title' => $title,
					'text' => $text,
					'round' => $base . ' (Hin & Rück)',
					'date' => (int) ($m['datum'] ?? 0),
					'feed_style' => 'comeback'
				);
			}
		}
		return $out;
	}

	private function buildInternationalMagazine($seasonId, $cupName, array $matches, array $tableRows = array(), array $stats = array(), $pageNo = 1, $requestedIssueKey = '') {
		$pageNo = max(1, min(5, (int) $pageNo));
		$played = array_values(array_filter($matches, function ($match) { return (int) ($match['berechnet'] ?? 0) === 1; }));
		usort($played, function ($a, $b) { return ((int) ($a['datum'] ?? 0) <=> (int) ($b['datum'] ?? 0)) ?: ((int) ($a['id'] ?? 0) <=> (int) ($b['id'] ?? 0)); });

		$groups = array();
		foreach ($played as $match) {
			$round = trim((string) ($match['pokalrunde'] ?? ''));
			if ($round === '') $round = 'Internationaler Spieltag';
			if (!isset($groups[$round])) $groups[$round] = array();
			$groups[$round][] = $match;
		}
		$issues = array();
		foreach ($groups as $round => $roundMatches) {
			$last = $roundMatches[count($roundMatches) - 1];
			$issues[] = array('key' => substr(sha1($round), 0, 10), 'round' => $round, 'label' => $this->phaseToLabel(self::phaseFromRound($round)), 'date' => (int) ($last['datum'] ?? 0));
		}
		usort($issues, function ($a, $b) { return ($b['date'] <=> $a['date']); });
		$selectedRound = '';
		if ($requestedIssueKey !== '') {
			foreach ($issues as $issue) { if ((string) $issue['key'] === $requestedIssueKey) { $selectedRound = (string) $issue['round']; break; } }
		}
		if ($selectedRound === '' && count($issues)) $selectedRound = (string) $issues[0]['round'];
		$issueMatches = $selectedRound !== '' && isset($groups[$selectedRound]) ? $groups[$selectedRound] : array();
		$phaseKey = self::phaseFromRound($selectedRound);
		if ($phaseKey === 'other' || $phaseKey === '') $phaseKey = 'league';
		$phaseLabel = $this->phaseToLabel($phaseKey);
		$matchday = 0;
		if (preg_match('/Ligaphase Spieltag\s+(\d+)/i', $selectedRound, $mdMatch)) $matchday = (int) $mdMatch[1];

		$teamInfo = $this->loadTeamInfoMapFromMatches($matches);
		$phaseImportance = array('league' => 15, 'playoff' => 28, 'r16' => 35, 'qf' => 48, 'sf' => 62, 'final' => 80);
		$stories = array();
		$matchRows = array();
		foreach ($issueMatches as $match) {
			$homeId = (int) ($match['home_verein'] ?? 0); $guestId = (int) ($match['gast_verein'] ?? 0);
			$home = $teamInfo[$homeId] ?? array('name' => '#' . $homeId, 'logo' => '', 'strength' => 0, 'stadium_picture' => '');
			$guest = $teamInfo[$guestId] ?? array('name' => '#' . $guestId, 'logo' => '', 'strength' => 0, 'stadium_picture' => '');
			$hg = (int) ($match['home_tore'] ?? 0); $gg = (int) ($match['gast_tore'] ?? 0);
			$goals = $hg + $gg; $diff = abs($hg - $gg);
			$winner = $hg > $gg ? $home : ($gg > $hg ? $guest : null);
			$loser = $hg > $gg ? $guest : ($gg > $hg ? $home : null);
			$isUpset = $winner && $loser && ((int) $winner['strength'] + 7 < (int) $loser['strength']);
			$score = (int) ($phaseImportance[$phaseKey] ?? 15) + (int) round(((int) $home['strength'] + (int) $guest['strength']) / 5) + min(24, $goals * 4) + ($diff <= 1 ? 8 : 0) + ($isUpset ? 28 : 0) + (((string) ($match['elfmeter'] ?? '0') === '1') ? 18 : 0);
			if ($phaseKey === 'final') { $category = 'Finale'; $title = $winner ? $winner['name'] . ' krönt sich international' : 'Finale ohne Entscheidung'; }
			elseif ($isUpset) { $category = 'Überraschung'; $title = $winner['name'] . ' schockt ' . $loser['name']; }
			elseif ($diff >= 4 && $winner) { $category = 'Machtdemonstration'; $title = $winner['name'] . ' demontiert ' . $loser['name']; }
			elseif ($goals >= 6) { $category = 'Torfestival'; $title = 'Torspektakel zwischen ' . $home['name'] . ' und ' . $guest['name']; }
			elseif ($winner) { $category = $diff <= 1 ? 'Topspiel' : 'Spielbericht'; $title = $winner['name'] . ' bezwingt ' . $loser['name']; }
			else { $category = 'Topspiel'; $title = $home['name'] . ' und ' . $guest['name'] . ' teilen die Punkte'; }
			$text = $home['name'] . ' und ' . $guest['name'] . ' liefern beim ' . $hg . ':' . $gg . ' eine der prägenden Geschichten dieser internationalen Runde.';
			$story = array('match_id' => (int) ($match['id'] ?? 0), 'category' => $category, 'title' => $title, 'text' => $text, 'round' => $selectedRound, 'date' => (int) ($match['datum'] ?? 0), 'score' => $score, 'is_upset' => $isUpset, 'goals' => $goals, 'diff' => $diff, 'home_id' => $homeId, 'guest_id' => $guestId, 'home_name' => $home['name'], 'guest_name' => $guest['name'], 'home_logo' => $home['logo'], 'guest_logo' => $guest['logo'], 'home_goals' => $hg, 'guest_goals' => $gg, 'stadium_picture' => $home['stadium_picture']);
			$stories[] = $story; $matchRows[] = $story;
		}
		foreach ($stories as $index => $story) {
			$seed = (string) $cupName . '|' . (int) $seasonId . '|' . $selectedRound . '|' . (int) ($story['match_id'] ?? 0);
			$stories[$index] = NewsmagazineEditorialService::buildInternationalStory($story, $phaseLabel, $seed);
		}
		usort($stories, function ($a, $b) { return ($b['score'] <=> $a['score']) ?: ($b['date'] <=> $a['date']); });
		$featured = count($stories) ? $stories[0] : null;
		$insideLayout = NewsmagazineEditorialService::layoutForStories(array_slice($stories, 1, 5));

		$games = count($matchRows); $goals = 0; $homeWins = 0; $awayWins = 0; $draws = 0;
		foreach ($matchRows as $row) { $goals += $row['goals']; if ($row['home_goals'] > $row['guest_goals']) $homeWins++; elseif ($row['home_goals'] < $row['guest_goals']) $awayWins++; else $draws++; }
		$byGoals = $matchRows; usort($byGoals, function ($a, $b) { return ($b['goals'] <=> $a['goals']); });
		$byDiff = $matchRows; usort($byDiff, function ($a, $b) { return ($b['diff'] <=> $a['diff']); });
		$upsets = array_values(array_filter($matchRows, function ($row) { return !empty($row['is_upset']); }));
		usort($upsets, function ($a, $b) { return ($b['score'] <=> $a['score']); });

		$sideTeam = array();
		if ($pageNo === 4 && count($issueMatches)) {
			$matchIds = array_map(function ($match) { return (int) ($match['id'] ?? 0); }, $issueMatches);
			$sideTeam = $this->computeWeightedEleven($seasonId, $cupName, $matchIds, $phaseKey === 'final');
		}
		$starCandidates = $sideTeam; usort($starCandidates, function ($a, $b) { return ($b['score'] <=> $a['score']); });
		$starPlayer = count($starCandidates) ? $starCandidates[0] : null;
		$topScorers = $sideTeam; usort($topScorers, function ($a, $b) { return ((($b['goals'] ?? 0) + ($b['assists'] ?? 0)) <=> (($a['goals'] ?? 0) + ($a['assists'] ?? 0))); });
		$keepers = array_values(array_filter($sideTeam, function ($player) { return (string) ($player['position_main'] ?? '') === 'T'; }));

		$standings = array();
		foreach ($tableRows as $index => $row) {
			$teamId = (int) ($row['team_id'] ?? 0); $info = $teamInfo[$teamId] ?? array('name' => '#' . $teamId, 'logo' => '');
			$row['rank'] = $index + 1; $row['team_name'] = $info['name']; $row['club_logo'] = $info['logo']; $standings[] = $row;
		}
		$participantCount = count($standings);
		$magazinePlan = class_exists('InternationalCompetitionService')
			? InternationalCompetitionService::getCompetitionFormatPlan($participantCount, (int) getConfig('intcomp_league_phase_matchdays', 8))
			: array('knockout_size' => min(16, $participantCount));
		$directCount = (int) ($magazinePlan['knockout_size'] ?? min(16, $participantCount));
		$withPlayoffs=$participantCount===36 && (bool)FmtvService::round($this->_db,(int)$seasonId,$cupName,'Ligaphase');
		if ($withPlayoffs) $directCount=8;
		$playoffEnd=$withPlayoffs?24:$directCount;

		$selectedDate = 0; foreach ($issueMatches as $match) $selectedDate = max($selectedDate, (int) ($match['datum'] ?? 0));
		$upcoming = array();
		foreach ($matches as $match) {
			if ((int) ($match['berechnet'] ?? 0) === 1 || (int) ($match['datum'] ?? 0) < $selectedDate) continue;
			$homeId = (int) ($match['home_verein'] ?? 0); $guestId = (int) ($match['gast_verein'] ?? 0);
			$home = $teamInfo[$homeId] ?? array('name' => '#' . $homeId, 'logo' => ''); $guest = $teamInfo[$guestId] ?? array('name' => '#' . $guestId, 'logo' => '');
			$upcoming[] = array('id' => (int) ($match['id'] ?? 0), 'date' => (int) ($match['datum'] ?? 0), 'round' => (string) ($match['pokalrunde'] ?? ''), 'home_name' => $home['name'], 'home_logo' => $home['logo'], 'guest_name' => $guest['name'], 'guest_logo' => $guest['logo']);
		}
		usort($upcoming, function ($a, $b) { return ($a['date'] <=> $b['date']); }); $upcoming = array_slice($upcoming, 0, 3);

		$qualified = $this->buildMagazineQualifiedTeams($phaseKey, $matches, $selectedDate, $teamInfo);
		$trends = $this->buildMagazineTrends($matchRows, $teamInfo);
		$series = $this->buildMagazineSeries($played, $selectedDate, $teamInfo);
		$prefix = strtoupper($this->_competitionKey === 'ecl' ? 'ECL' : $this->_competitionKey);
		$issueCode = $prefix . '-' . ($matchday > 0 ? str_pad((string) $matchday, 2, '0', STR_PAD_LEFT) : strtoupper(substr($phaseKey, 0, 3)));

		return array(
			'phase_key' => $phaseKey, 'phase_label' => $phaseLabel, 'round_label' => $selectedRound, 'matchday' => $matchday,
			'issue_code' => $issueCode, 'issue_key' => $selectedRound !== '' ? substr(sha1($selectedRound), 0, 10) : '', 'issues' => $issues,
			'featured_title' => $featured ? $featured['title'] : 'Die nächste internationale Ausgabe entsteht',
			'featured_text' => $featured ? $featured['text'] : 'Sobald eine Runde abgeschlossen ist, bewertet die Redaktion Spiele, Überraschungen und herausragende Leistungen.',
			'featured_match' => $featured, 'news_feed' => array_slice($stories, 1, 5), 'inside_layout' => $insideLayout, 'matches' => $matchRows,
			'kpis' => array('games' => $games, 'goals' => $goals, 'goals_avg' => $games > 0 ? $goals / $games : 0, 'home_wins' => $homeWins, 'draws' => $draws, 'away_wins' => $awayWins),
			'highlights' => array('top' => $featured, 'upset' => count($upsets) ? $upsets[0] : null, 'goals' => count($byGoals) ? $byGoals[0] : null, 'win' => count($byDiff) ? $byDiff[0] : null),
			'side_title' => $phaseKey === 'final' ? 'Elf des Wettbewerbs' : 'Elf des Spieltags', 'side_team' => $sideTeam, 'star_player' => $starPlayer,
			'top_scorers' => array_slice($topScorers, 0, 3), 'best_goalkeepers' => array_slice($keepers, 0, 3), 'clean_sheets' => array_slice((array) ($stats['cleansheets'] ?? array()), 0, 3),
			'standings' => $standings, 'direct_count' => $directCount, 'playoff_end' => $playoffEnd, 'qualified' => $qualified, 'upcoming' => $upcoming,
			'trend_winner' => $trends['winner'], 'trend_loser' => $trends['loser'], 'series' => $series,
			'page_names' => array(1 => 'Titelstory', 2 => 'Spieltag', 3 => 'International Inside', 4 => 'Stars', 5 => 'Wettbewerb & Ausblick'),
			'is_final_done' => $phaseKey === 'final', 'published_at' => $selectedDate
		);
	}

	private function buildMagazineQualifiedTeams($phaseKey, array $matches, $selectedDate, array $teamInfo) {
		if ($phaseKey === 'league' || $phaseKey === 'playoff' && $selectedDate < 1) return array();
		$pairs = array();
		foreach ($matches as $match) {
			if ((int) ($match['berechnet'] ?? 0) !== 1 || self::phaseFromRound((string) ($match['pokalrunde'] ?? '')) !== $phaseKey || (int) ($match['datum'] ?? 0) > (int) $selectedDate) continue;
			$key = $this->knockoutPairKey($match);
			if (!isset($pairs[$key])) $pairs[$key] = array('teams' => array(), 'goals' => array(), 'legs' => 0, 'decided' => $phaseKey === 'final', 'penalty_winner' => 0);
			$homeId = (int) ($match['home_verein'] ?? 0); $guestId = (int) ($match['gast_verein'] ?? 0);
			$pairs[$key]['teams'][$homeId] = true; $pairs[$key]['teams'][$guestId] = true;
			$pairs[$key]['goals'][$homeId] = (int) ($pairs[$key]['goals'][$homeId] ?? 0) + (int) ($match['home_tore'] ?? 0);
			$pairs[$key]['goals'][$guestId] = (int) ($pairs[$key]['goals'][$guestId] ?? 0) + (int) ($match['gast_tore'] ?? 0);
			$pairs[$key]['legs']++;
			$round = strtolower((string) ($match['pokalrunde'] ?? ''));
			if (strpos($round, 'rück') !== false || strpos($round, 'entscheidung') !== false) $pairs[$key]['decided'] = true;
			if ((string) ($match['decision_type'] ?? '') === 'penalties') {
				$homePenalties = (int) ($match['home_penalty_goals'] ?? 0); $guestPenalties = (int) ($match['gast_penalty_goals'] ?? 0);
				if ($homePenalties !== $guestPenalties) $pairs[$key]['penalty_winner'] = $homePenalties > $guestPenalties ? $homeId : $guestId;
				$pairs[$key]['decided'] = true;
			}
		}
		$out = array();
		foreach ($pairs as $pair) {
			if (!$pair['decided'] && $pair['legs'] < 2) continue;
			$winnerId = (int) $pair['penalty_winner'];
			if ($winnerId < 1 && count($pair['goals'])) {
				arsort($pair['goals']); $ids = array_keys($pair['goals']);
				if (count($ids) && (count($ids) === 1 || $pair['goals'][$ids[0]] > $pair['goals'][$ids[1]])) $winnerId = (int) $ids[0];
			}
			if ($winnerId > 0 && isset($teamInfo[$winnerId])) $out[$winnerId] = $teamInfo[$winnerId];
		}
		return array_values($out);
	}

	private function buildMagazineTrends(array $matchRows, array $teamInfo) {
		$best = null;
		foreach ($matchRows as $row) {
			if ((int) $row['home_goals'] === (int) $row['guest_goals']) continue;
			$winnerId = (int) ($row['home_goals'] > $row['guest_goals'] ? $row['home_id'] : $row['guest_id']);
			$loserId = (int) ($winnerId === (int) $row['home_id'] ? $row['guest_id'] : $row['home_id']);
			$impact = (int) ($row['diff'] ?? 0) * 10 + (!empty($row['is_upset']) ? 35 : 0) + (int) round(((int) ($row['score'] ?? 0)) / 5);
			if ($best === null || $impact > $best['impact']) $best = array('impact' => $impact, 'winner_id' => $winnerId, 'loser_id' => $loserId, 'score' => (int) $row['home_goals'] . ':' . (int) $row['guest_goals']);
		}
		if ($best === null) return array('winner' => null, 'loser' => null);
		$winner = $teamInfo[$best['winner_id']] ?? array('name' => '#' . $best['winner_id'], 'logo' => '');
		$loser = $teamInfo[$best['loser_id']] ?? array('name' => '#' . $best['loser_id'], 'logo' => '');
		return array(
			'winner' => array('name' => $winner['name'], 'logo' => $winner['logo'], 'text' => 'Setzt mit dem ' . $best['score'] . ' das stärkste Zeichen dieser Runde.'),
			'loser' => array('name' => $loser['name'], 'logo' => $loser['logo'], 'text' => 'Muss nach dem ' . $best['score'] . ' die deutlichste Enttäuschung aufarbeiten.')
		);
	}

	private function buildMagazineSeries(array $playedMatches, $selectedDate, array $teamInfo) {
		$results = array();
		foreach ($playedMatches as $match) {
			if ((int) ($match['datum'] ?? 0) > (int) $selectedDate) continue;
			$homeId = (int) ($match['home_verein'] ?? 0); $guestId = (int) ($match['gast_verein'] ?? 0);
			$hg = (int) ($match['home_tore'] ?? 0); $gg = (int) ($match['gast_tore'] ?? 0);
			$results[$homeId][] = array('result' => $hg > $gg ? 'W' : ($hg < $gg ? 'L' : 'D'), 'scored' => $hg > 0);
			$results[$guestId][] = array('result' => $gg > $hg ? 'W' : ($gg < $hg ? 'L' : 'D'), 'scored' => $gg > 0);
		}
		$candidates = array();
		foreach ($results as $teamId => $teamResults) {
			$wins = 0; $losses = 0; $unbeaten = 0; $scoring = 0;
			for ($i = count($teamResults) - 1; $i >= 0; $i--) { if ($teamResults[$i]['result'] === 'W') $wins++; else break; }
			for ($i = count($teamResults) - 1; $i >= 0; $i--) { if ($teamResults[$i]['result'] === 'L') $losses++; else break; }
			for ($i = count($teamResults) - 1; $i >= 0; $i--) { if ($teamResults[$i]['result'] !== 'L') $unbeaten++; else break; }
			for ($i = count($teamResults) - 1; $i >= 0; $i--) { if ($teamResults[$i]['scored']) $scoring++; else break; }
			$label = ''; $value = 0;
			if ($wins >= 2) { $label = $wins . ' Siege in Folge'; $value = 400 + $wins; }
			elseif ($losses >= 2) { $label = $losses . ' Niederlagen in Folge'; $value = 350 + $losses; }
			elseif ($unbeaten >= 3) { $label = $unbeaten . ' Spiele ungeschlagen'; $value = 300 + $unbeaten; }
			elseif ($scoring >= 3) { $label = 'In ' . $scoring . ' Spielen in Folge getroffen'; $value = 200 + $scoring; }
			if ($label !== '') { $info = $teamInfo[(int) $teamId] ?? array('name' => '#' . $teamId, 'logo' => ''); $candidates[] = array('name' => $info['name'], 'logo' => $info['logo'], 'text' => $label, 'score' => $value); }
		}
		usort($candidates, function ($a, $b) { return $b['score'] <=> $a['score']; });
		return array_slice($candidates, 0, 4);
	}

	private function phaseToLabel($phaseKey) {
		switch ($phaseKey) {
			case 'playoff': return 'Playoff';
			case 'r16': return 'Achtelfinale';
			case 'qf': return 'Viertelfinale';
			case 'sf': return 'Halbfinale';
			case 'final': return 'Finale';
			case 'league':
			default: return 'Ligaphase';
		}
	}

	private function loadTeamNameMapFromMatches(array $matches) {
		$out = array();
		foreach ($this->loadTeamInfoMapFromMatches($matches) as $id => $info) $out[(int) $id] = (string) $info['name'];
		return $out;
	}

	private function loadTeamStrengthMapFromMatches(array $matches) {
		$out = array();
		foreach ($this->loadTeamInfoMapFromMatches($matches) as $id => $info) $out[(int) $id] = (int) $info['strength'];
		return $out;
	}

	private function loadTeamInfoMapFromMatches(array $matches) {
		$ids = array();
		foreach ($matches as $m) {
			$ids[(int) ($m['home_verein'] ?? 0)] = true;
			$ids[(int) ($m['gast_verein'] ?? 0)] = true;
		}
		$out = array();
		$teamIds = array_values(array_filter(array_map('intval', array_keys($ids)), function ($id) { return $id > 0; }));
		if (!count($teamIds)) return $out;
		$sql = 'SELECT V.id,V.name,V.bild,V.strength,S.picture AS stadium_picture FROM verein V LEFT JOIN stadion S ON S.id=V.stadion_id WHERE V.id IN (' . implode(',', $teamIds) . ')';
		$result = @$this->_db->connection->query($sql);
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$id = (int) $row['id'];
				$out[$id] = array('id' => $id, 'name' => (string) ($row['name'] ?? ('#' . $id)), 'logo' => (string) ($row['bild'] ?? ''), 'strength' => (int) ($row['strength'] ?? 0), 'stadium_picture' => (string) ($row['stadium_picture'] ?? ''));
			}
			$result->free();
		}
		return $out;
	}

	private function computeInternationalTeamOfDay($seasonId, $cupName, array $matches) {
		$played = array_values(array_filter($matches, function ($m) {
			return ((string) ($m['berechnet'] ?? '0') === '1');
		}));
		if (!count($played)) {
			return array();
		}
		usort($played, function ($a, $b) {
			return ((int) ($a['datum'] ?? 0)) <=> ((int) ($b['datum'] ?? 0));
		});
		$latest = $played[count($played) - 1];
		$latestRound = (string) ($latest['pokalrunde'] ?? '');
		$matchIds = array();
		foreach ($played as $m) {
			if ((string) ($m['pokalrunde'] ?? '') === $latestRound) {
				$matchIds[] = (int) ($m['id'] ?? 0);
			}
		}
		return $this->computeWeightedEleven($seasonId, $cupName, $matchIds, false);
	}

	private function computeInternationalBestEleven($seasonId, $cupName, array $matches) {
		$matchIds = array();
		foreach ($matches as $m) {
			if ((string) ($m['berechnet'] ?? '0') === '1') {
				$matchIds[] = (int) ($m['id'] ?? 0);
			}
		}
		return $this->computeWeightedEleven($seasonId, $cupName, $matchIds, true);
	}

	private function computeWeightedEleven($seasonId, $cupName, array $matchIds, $weightedPhases) {
		$matchIds = array_values(array_filter(array_unique(array_map('intval', $matchIds)), function ($id) { return $id > 0; }));
		if (!count($matchIds)) {
			return array();
		}
		$phaseWeights = array(
			'league' => 1.0,
			'playoff' => 1.2,
			'r16' => 1.5,
			'qf' => 2.0,
			'sf' => 2.5,
			'final' => 3.0,
			'other' => 1.0
		);
		$scoreByPlayer = array();
		$profileByPlayer = array();
		$whereIn = implode(',', $matchIds);
		$sql = "SELECT B.spieler_id,B.team_id,B.position_main,B.note,COALESCE(B.minuten_gespielt,0) AS minutes,COALESCE(B.tore,0) AS goals,COALESCE(B.assists,0) AS assists,M.pokalrunde
			 FROM spiel_berechnung AS B
			 INNER JOIN spiel AS M ON M.id = B.spiel_id
			 WHERE B.spiel_id IN (" . $whereIn . ")
			   AND M.saison_id = " . (int) $seasonId . "
			   AND M.berechnet = '1'";
		if ((string) $cupName !== '__all__') {
			$sql .= " AND M.pokalname = '" . $this->_db->connection->real_escape_string((string) $cupName) . "'";
		}
		$rows = @$this->_db->connection->query(
			$sql
		);
		if (!$rows) {
			return array();
		}
		while ($r = $rows->fetch_array()) {
			$pid = (int) ($r['spieler_id'] ?? 0);
			if ($pid < 1) continue;
			$note = (float) ($r['note'] ?? 4.0);
			$goals = (int) ($r['goals'] ?? 0);
			$assists = (int) ($r['assists'] ?? 0);
			$phase = self::phaseFromRound((string) ($r['pokalrunde'] ?? ''));
			$w = $weightedPhases ? (float) ($phaseWeights[$phase] ?? 1.0) : 1.0;
			$base = max(0.0, 10.0 - $note);
			$score = ($base + ($goals * 1.4) + ($assists * 1.0)) * $w;
			if (!isset($scoreByPlayer[$pid])) {
				$scoreByPlayer[$pid] = 0.0;
				$profileByPlayer[$pid] = array('team_id' => (int) ($r['team_id'] ?? 0), 'position_counts' => array(), 'note_total' => 0.0, 'note_count' => 0, 'goals' => 0, 'assists' => 0, 'minutes' => 0);
			}
			$scoreByPlayer[$pid] += $score;
			$position = trim((string) ($r['position_main'] ?? ''));
			if ($position !== '') $profileByPlayer[$pid]['position_counts'][$position] = (int) ($profileByPlayer[$pid]['position_counts'][$position] ?? 0) + 1;
			if ($note > 0) { $profileByPlayer[$pid]['note_total'] += $note; $profileByPlayer[$pid]['note_count']++; }
			$profileByPlayer[$pid]['goals'] += $goals; $profileByPlayer[$pid]['assists'] += $assists; $profileByPlayer[$pid]['minutes'] += (int) ($r['minutes'] ?? 0);
		}
		$rows->free();
		if (!count($scoreByPlayer)) {
			return array();
		}
		arsort($scoreByPlayer);
		$topIds = array_slice(array_keys($scoreByPlayer), 0, 40);
		$details = array();
		$sql = "SELECT P.id,P.vorname,P.nachname,P.kunstname,P.picture,V.name AS club_name,V.bild AS club_logo FROM spieler P LEFT JOIN verein V ON V.id=P.verein_id WHERE P.id IN (" . implode(',', array_map('intval', $topIds)) . ')';
		$detailResult = @$this->_db->connection->query($sql);
		if ($detailResult) { while ($row = $detailResult->fetch_assoc()) $details[(int) $row['id']] = $row; $detailResult->free(); }
		$candidates = array();
		foreach ($topIds as $pid) {
			$profile = $profileByPlayer[$pid]; $position = '';
			if (count($profile['position_counts'])) { arsort($profile['position_counts']); $position = (string) array_key_first($profile['position_counts']); }
			$detail = $details[$pid] ?? array(); $name = trim((string) ($detail['kunstname'] ?? ''));
			if ($name === '') $name = trim((string) ($detail['vorname'] ?? '') . ' ' . (string) ($detail['nachname'] ?? ''));
			$candidates[] = array('player_id' => (int) $pid, 'player_name' => $name !== '' ? $name : ('#' . $pid), 'picture' => (string) ($detail['picture'] ?? ''), 'club_name' => (string) ($detail['club_name'] ?? ''), 'club_logo' => (string) ($detail['club_logo'] ?? ''), 'position_main' => $position, 'note' => $profile['note_count'] > 0 ? $profile['note_total'] / $profile['note_count'] : 0, 'goals' => (int) $profile['goals'], 'assists' => (int) $profile['assists'], 'minutes' => (int) $profile['minutes'], 'score' => (float) ($scoreByPlayer[$pid] ?? 0.0));
		}
		$slotRules = array('GK' => array('T'), 'LB' => array('LV','IV'), 'CB1' => array('IV','LV','RV'), 'CB2' => array('IV','RV','LV'), 'RB' => array('RV','IV'), 'CM1' => array('DM','ZM','OM','LM','RM'), 'CM2' => array('ZM','DM','OM'), 'CM3' => array('OM','ZM','DM','RM','LM'), 'LW' => array('LS','LM','MS'), 'ST' => array('MS','LS','RS'), 'RW' => array('RS','RM','MS'));
		$out = array(); $used = array();
		foreach ($slotRules as $slot => $allowed) {
			$pick = null;
			foreach ($candidates as $candidate) { if (isset($used[$candidate['player_id']]) || !in_array($candidate['position_main'], $allowed, true)) continue; $pick = $candidate; break; }
			if ($pick === null) { foreach ($candidates as $candidate) { if (!isset($used[$candidate['player_id']])) { $pick = $candidate; break; } } }
			if ($pick !== null) { $pick['slot'] = $slot; $used[$pick['player_id']] = true; $out[] = $pick; }
		}
		return $out;
	}

	/**
	 * Findet innerhalb desselben Saisonzyklus die technische Saison-ID, an der
	 * die Spiele des gewaehlten internationalen Wettbewerbs gespeichert sind.
	 */
	private function resolveCompetitionSeasonId($baseSeasonId, $cupName) {
		$baseSeasonId = (int) $baseSeasonId;
		$cupName = trim((string) $cupName);
		if ($baseSeasonId < 1 || $cupName === '') {
			return $baseSeasonId;
		}

		$r = $this->_db->querySelect('name', 'saison', 'id = %d', array($baseSeasonId), 1);
		$baseRow = $r->fetch_array();
		$r->free();
		$seasonName = trim((string) ($baseRow['name'] ?? ''));
		if ($seasonName === '') {
			return $baseSeasonId;
		}

		$r = $this->_db->querySelect(
			'M.saison_id, M.datum, M.berechnet',
			'spiel AS M INNER JOIN saison AS S ON S.id = M.saison_id',
			"S.name = '%s' AND M.spieltyp = 'Pokalspiel' AND TRIM(COALESCE(M.pokalname,'')) = '%s' ORDER BY M.datum DESC, M.id DESC",
			array($seasonName, $cupName),
			5000
		);
		$candidates = array();
		while ($row = $r->fetch_array()) {
			$id = (int) ($row['saison_id'] ?? 0);
			if ($id < 1) continue;
			if (!isset($candidates[$id])) {
				$candidates[$id] = array('pending' => 0, 'latest' => 0);
			}
			if ((int) ($row['berechnet'] ?? 0) === 0) {
				$candidates[$id]['pending']++;
			}
			$candidates[$id]['latest'] = max($candidates[$id]['latest'], (int) ($row['datum'] ?? 0));
		}
		$r->free();
		if (!count($candidates)) {
			return $baseSeasonId;
		}

		$bestId = $baseSeasonId;
		$bestPending = -1;
		$bestLatest = -1;
		foreach ($candidates as $candidateId => $meta) {
			$pending = (int) $meta['pending'];
			$latest = (int) $meta['latest'];
			if ($pending > $bestPending
				|| ($pending === $bestPending && $latest > $bestLatest)
				|| ($pending === $bestPending && $latest === $bestLatest && $candidateId > $bestId)) {
				$bestId = (int) $candidateId;
				$bestPending = $pending;
				$bestLatest = $latest;
			}
		}
		return $bestId;
	}

	private function loadPlayerNameMap(array $playerIds) {
		$out = array();
		$ids = array_values(array_filter(array_unique(array_map('intval', $playerIds)), function ($id) { return $id > 0; }));
		if (!count($ids)) return $out;
		$sql = "SELECT id,CASE WHEN kunstname IS NOT NULL AND LENGTH(TRIM(kunstname)) > 0 THEN kunstname ELSE TRIM(CONCAT(IFNULL(vorname,''),' ',IFNULL(nachname,''))) END AS nm FROM spieler WHERE id IN (" . implode(',', $ids) . ')';
		$r = @$this->_db->connection->query($sql);
		if (!$r) return $out;
		while ($row = $r->fetch_assoc()) {
			$out[(int) $row['id']] = trim((string) ($row['nm'] ?? ''));
		}
		$r->free();
		return $out;
	}

	private function loadPlayerClubMap(array $playerIds) {
		$out = array();
		$ids = array_values(array_filter(array_unique(array_map('intval', $playerIds)), function ($id) { return $id > 0; }));
		if (!count($ids)) return $out;
		$sql = 'SELECT P.id,V.name AS club FROM spieler AS P LEFT JOIN verein AS V ON V.id = P.verein_id WHERE P.id IN (' . implode(',', $ids) . ')';
		$r = @$this->_db->connection->query($sql);
		if (!$r) return $out;
		while ($row = $r->fetch_assoc()) {
			$out[(int) $row['id']] = (string) ($row['club'] ?? '');
		}
		$r->free();
		return $out;
	}
}
?>
