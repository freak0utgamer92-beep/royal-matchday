<?php
class LeagueNewsHomeFeedModel implements IModel {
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
		LeagueNewsDataService::ensureSchema($this->_db);
		$items = LeagueNewsDataService::getLatestForHome($this->_db, 5);
		foreach ($items as &$row) {
			$ts = (int) ($row['created_at'] ?? 0);
			$row['meta_date'] = date('d.m.Y', $ts);
			$row['meta_time'] = date('H:i', $ts);
			$cup = trim((string) ($row['cup_pokalname'] ?? ''));
			if ($cup !== '') {
				$row['league_badge'] = function_exists('mb_substr')
					? mb_substr($cup, 0, 3, 'UTF-8')
					: substr($cup, 0, 3);
			} else {
				$row['league_badge'] = strlen((string) ($row['league_kurz'] ?? '')) ? $row['league_kurz'] : substr((string) ($row['league_name'] ?? ''), 0, 3);
			}
		}
		unset($row);

		$socialHomePosts = array();
		$socialHomeUserId = 0;
		if (class_exists('SocialFeedDataService')) {
			SocialFeedDataService::ensureSchema($this->_db);
			$ws = WebSoccer::getInstance();
			if ($ws->getUser()->id !== NULL) {
				$socialHomeUserId = (int) $ws->getUser()->id;
			}
			$socialHomePosts = SocialFeedDataService::getPosts($ws, $this->_db, 5, 0, NULL, NULL);
			$now = $ws->getNowAsTimestamp();
			foreach ($socialHomePosts as &$sp) {
				$sp['time_rel'] = SocialFeedDataService::formatRelativeTime($this->_i18n, $now, (int) $sp['created_at']);
			}
			unset($sp);
			$socialHomePosts = SocialFeedDataService::utf8Safe($socialHomePosts);
		}

		$clubNewsHomeItems = array();
		if (class_exists('ClubNewsDataService')) {
			ClubNewsDataService::ensureSchema($this->_db);
			$clubNewsHomeItems = ClubNewsDataService::getLatestForHome($this->_websoccer, $this->_db, 5);
			foreach ($clubNewsHomeItems as &$cn) {
				$ts = (int) ($cn['created_at'] ?? 0);
				$cn['meta_date'] = date('d.m.', $ts);
				$cn['meta_time'] = date('H:i', $ts);
			}
			unset($cn);
			$clubNewsHomeItems = LeagueNewsDataService::utf8SafeForView($clubNewsHomeItems);
		}

		$todayMatchGroups = $this->getTodayMatchGroups();

		return array(
			'leagueNewsHomeItems' => $items,
			'socialHomePosts' => $socialHomePosts,
			'socialHomeUserId' => $socialHomeUserId,
			'clubNewsHomeItems' => $clubNewsHomeItems,
			'todayMatchGroups' => $todayMatchGroups,
		);
	}

	private function getTodayMatchGroups() {
		if (class_exists('ReserveTeamsDataService')) {
			ReserveTeamsDataService::ensureSchema($this->_db);
		}

		$now = $this->_websoccer->getNowAsTimestamp();
		$dayStart = strtotime(date('Y-m-d 00:00:00', $now));
		$dayEnd = strtotime(date('Y-m-d 23:59:59', $now));
		$clName = (string) getConfig('intcomp_cl_name', 'Champions League');
		$elName = (string) getConfig('intcomp_el_name', 'Europa League');

		$sql = 'SELECT M.id, M.datum, M.spieltyp, IFNULL(M.pokalname, \'\') AS pokalname,'
			. ' H.id AS home_id, H.name AS home_name, IFNULL(H.bild, \'\') AS home_picture, IFNULL(H.nationalteam, 0) AS home_national,'
			. ' G.id AS guest_id, G.name AS guest_name, IFNULL(G.bild, \'\') AS guest_picture, IFNULL(G.nationalteam, 0) AS guest_national,'
			. ' IFNULL(L.logo, \'\') AS league_logo,'
			. ' IFNULL(C.logo, \'\') AS cup_logo,'
			. ' IFNULL(H.is_reserve, 0) AS home_is_reserve, IFNULL(G.is_reserve, 0) AS guest_is_reserve'
			. ' FROM spiel AS M'
			. ' INNER JOIN verein AS H ON H.id = M.home_verein'
			. ' INNER JOIN verein AS G ON G.id = M.gast_verein'
			. ' LEFT JOIN liga AS L ON L.id = H.liga_id'
			. ' LEFT JOIN cup AS C ON C.name = M.pokalname'
			. ' WHERE M.datum >= ' . (int) $now . ' AND M.datum <= ' . (int) $dayEnd
			. " AND (M.spieltyp != 'Ligaspiel' OR L.visibility_mode IS NULL OR L.visibility_mode = '' OR L.visibility_mode = 'active')"
			. ' ORDER BY M.datum ASC, M.id ASC';
		$res = $this->_db->executeQuery($sql);

		$groups = array(
			'league' => array('key' => 'league', 'title_key' => 'home_today_matches_league', 'view_all_type' => 'league', 'matches' => array()),
			'cup' => array('key' => 'cup', 'title_key' => 'home_today_matches_cup', 'view_all_type' => 'cup', 'matches' => array()),
			'cl' => array('key' => 'cl', 'title_key' => 'home_today_matches_cl', 'view_all_type' => 'cl', 'matches' => array()),
			'el' => array('key' => 'el', 'title_key' => 'home_today_matches_el', 'view_all_type' => 'el', 'matches' => array()),
			'friendly' => array('key' => 'friendly', 'title_key' => 'home_today_matches_friendly', 'view_all_type' => 'friendly', 'matches' => array()),
			'national' => array('key' => 'national', 'title_key' => 'home_today_matches_national', 'view_all_type' => 'national', 'matches' => array()),
		);

		while ($row = $res->fetch_array()) {
			$type = (string) ($row['spieltyp'] ?? '');
			$pokal = (string) ($row['pokalname'] ?? '');
			$homeNational = (int) ($row['home_national'] ?? 0) === 1;
			$guestNational = (int) ($row['guest_national'] ?? 0) === 1;
			$bucket = '';

			if ($homeNational || $guestNational) {
				$bucket = 'national';
			} else if ($type === 'Freundschaft') {
				$bucket = 'friendly';
			} else if ($type === 'Ligaspiel') {
				$bucket = 'league';
			} else if ($type === 'Pokalspiel') {
				$isCl = (strlen($clName) && stripos($pokal, $clName) !== false) || stripos($pokal, 'champions') !== false;
				$isEl = (strlen($elName) && stripos($pokal, $elName) !== false) || stripos($pokal, 'europa') !== false;
				if ($isCl) {
					$bucket = 'cl';
				} else if ($isEl) {
					$bucket = 'el';
				} else {
					$bucket = 'cup';
				}
			}
			if ($bucket === '' || !isset($groups[$bucket])) {
				continue;
			}
			$maxInBucket = ($bucket === 'friendly') ? 32 : 6;
			if (count($groups[$bucket]['matches']) >= $maxInBucket) {
				continue;
			}
			$homeR = (int) ($row['home_is_reserve'] ?? 0) === 1;
			$guestR = (int) ($row['guest_is_reserve'] ?? 0) === 1;
			$squadTierKey = '';
			if ($homeR && $guestR) {
				$squadTierKey = 'home_club_matches_reserve';
			} elseif (!$homeR && !$guestR) {
				$squadTierKey = 'home_club_matches_pro';
			} else {
				$squadTierKey = 'home_today_match_squad_mixed';
			}
			$competitionLogo = '';
			$competitionLogoType = '';
			if ($bucket === 'league') {
				$competitionLogo = (string) ($row['league_logo'] ?? '');
				$competitionLogoType = 'league';
			} elseif ($bucket === 'cup' || $bucket === 'cl' || $bucket === 'el') {
				$competitionLogo = (string) ($row['cup_logo'] ?? '');
				$competitionLogoType = 'cup';
			}
			$groups[$bucket]['matches'][] = array(
				'match_id' => (int) ($row['id'] ?? 0),
				'sort_ts' => (int) ($row['datum'] ?? 0),
				'time_label' => date('H:i', (int) ($row['datum'] ?? 0)),
				'competition_logo' => $competitionLogo,
				'competition_logo_type' => $competitionLogoType,
				'home_name' => (string) ($row['home_name'] ?? ''),
				'home_picture' => (string) ($row['home_picture'] ?? ''),
				'guest_name' => (string) ($row['guest_name'] ?? ''),
				'guest_picture' => (string) ($row['guest_picture'] ?? ''),
				'is_youth' => FALSE,
				'squad_tier_key' => $squadTierKey,
			);
		}
		$res->free();

		if (getConfig('youth_enabled')) {
			$youthSql = 'SELECT M.id, M.matchdate, IFNULL(M.youth_league_match, 0) AS youth_league_match, H.name AS home_name, IFNULL(H.bild, \'\') AS home_picture,'
				. ' G.name AS guest_name, IFNULL(G.bild, \'\') AS guest_picture'
				. ' FROM youthmatch AS M'
				. ' INNER JOIN verein AS H ON H.id = M.home_team_id'
				. ' INNER JOIN verein AS G ON G.id = M.guest_team_id'
				. ' WHERE M.simulated != \'1\' AND M.matchdate >= ' . (int) $now . ' AND M.matchdate <= ' . (int) $dayEnd
				. ' ORDER BY M.matchdate ASC, M.id ASC';
			$yRes = $this->_db->executeQuery($youthSql);
			while ($yRow = $yRes->fetch_array()) {
				$homeN = (string) ($yRow['home_name'] ?? '');
				$guestN = (string) ($yRow['guest_name'] ?? '');
				if (class_exists('YouthPlayersDataService')) {
					$homeN = YouthPlayersDataService::appendYouthTeamLabel($homeN);
					$guestN = YouthPlayersDataService::appendYouthTeamLabel($guestN);
				}
				$ts = (int) ($yRow['matchdate'] ?? 0);
				$youthBucket = ((int) ($yRow['youth_league_match'] ?? 0) === 1) ? 'league' : 'friendly';
				$groups[$youthBucket]['matches'][] = array(
					'match_id' => (int) ($yRow['id'] ?? 0),
					'sort_ts' => $ts,
					'time_label' => date('H:i', $ts),
					'competition_logo' => '',
					'competition_logo_type' => '',
					'home_name' => $homeN,
					'home_picture' => (string) ($yRow['home_picture'] ?? ''),
					'guest_name' => $guestN,
					'guest_picture' => (string) ($yRow['guest_picture'] ?? ''),
					'is_youth' => TRUE,
					'squad_tier_key' => 'home_club_matches_youth',
				);
			}
			$yRes->free();
		}

		foreach ($groups as $groupKey => &$groupData) {
			if (!isset($groupData['matches']) || !count($groupData['matches'])) {
				continue;
			}
			usort($groupData['matches'], function ($a, $b) {
				$ta = isset($a['sort_ts']) ? (int) $a['sort_ts'] : 0;
				$tb = isset($b['sort_ts']) ? (int) $b['sort_ts'] : 0;
				if ($ta === $tb) {
					return ((int) ($a['match_id'] ?? 0)) <=> ((int) ($b['match_id'] ?? 0));
				}
				return $ta <=> $tb;
			});
			$limitPerGroup = ($groupKey === 'friendly') ? 10 : 6;
			$groupData['matches'] = array_slice($groupData['matches'], 0, $limitPerGroup);
		}
		unset($groupData);

		return array_values($groups);
	}
}
