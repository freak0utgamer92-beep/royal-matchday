<?php

class FederationAnnouncementsModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() { return TRUE; }

	public function getTemplateParameters() {
		FederationDataService::bootstrap($this->_db);
		FederationDataService::ensureSeedData($this->_db);
		if (class_exists('LeagueVisibilityService')) { LeagueVisibilityService::ensureSchema($this->_db); }
		$seasons = $this->loadSeasons();
		$requestedSeason = isset($_GET['season_cycle_id']) ? (int) $_GET['season_cycle_id'] : -1;
		$seasonId = $this->selectSeasonId($seasons, $requestedSeason);
		$season = $this->findSeason($seasons, $seasonId);

		$country = strtoupper(trim((string) $this->_websoccer->getRequestParameter('country')));
		$category = strtolower(trim((string) $this->_websoccer->getRequestParameter('category')));
		$categoryMeta = $this->getCategoryMeta();
		if (!isset($categoryMeta[$category])) { $category = ''; }
		$filter = array();
		$filter['season_cycle_id'] = $seasonId;
		if ($country !== '') { $filter['country_code'] = $country; }
		if ($category !== '') { $filter['category'] = $category; }

		$perPage = 20;
		$total = $this->countEvents($filter);
		$pages = max(1, (int) ceil($total / $perPage));
		$page = max(1, min($pages, (int) $this->_websoccer->getRequestParameter('fa_page')));
		$offset = ($page - 1) * $perPage;

		$federationMap = array();
		foreach (FederationDataService::getFederations($this->_db) as $federation) {
			$federationMap[(int) $federation['id']] = $federation;
		}
		$countries = FederationDataService::getFederationCountriesForSelect($this->_db);
		$countryNames = array();
		foreach ($countries as $item) { $countryNames[strtoupper((string) $item['country_code'])] = (string) $item['name']; }

		$announcements = array();
		foreach (FederationDataService::getFederationEventLog($this->_db, $filter, $perPage, $offset) as $row) {
			$announcements[] = $this->decorateRow($row, $federationMap, $countryNames, $categoryMeta);
		}

		$important = array();
		$importantResult = @$this->_db->connection->query("SELECT * FROM `federation_event_log` WHERE `season_cycle_id`=" . $seasonId . " AND `category` IN ('competition','sportgericht','insolvency') ORDER BY `id` DESC LIMIT 3");
		if ($importantResult) {
			while ($row = $importantResult->fetch_assoc()) { $important[] = $this->decorateRow($row, $federationMap, $countryNames, $categoryMeta); }
			$importantResult->free();
		}

		$selectedEvent = null;
		$eventId = max(0, (int) $this->_websoccer->getRequestParameter('event_id'));
		if ($eventId > 0) {
			$result = @$this->_db->connection->query('SELECT * FROM `federation_event_log` WHERE `id` = ' . $eventId . ' AND `season_cycle_id` = ' . $seasonId . ' LIMIT 1');
			if ($result && ($row = $result->fetch_assoc())) { $selectedEvent = $this->decorateRow($row, $federationMap, $countryNames, $categoryMeta); }
			if ($result) { $result->free(); }
		}

		$isAdmin = class_exists('LeagueVisibilityService') && LeagueVisibilityService::isAdminUser($this->_websoccer);
		return array(
			'announcements' => $announcements,
			'announcementSeasons' => $seasons,
			'announcementSeasonId' => $seasonId,
			'announcementSeason' => $season,
			'countries' => $countries,
			'selectedCountry' => $country,
			'selectedCategory' => $category,
			'announcementCategories' => $this->buildCategoryStats($categoryMeta, $seasonId, $country),
			'announcementImportant' => $important,
			'announcementSelected' => $selectedEvent,
			'announcementStats' => $this->buildFederationStats($isAdmin),
			'announcementPagination' => array('page' => $page, 'pages' => $pages, 'per_page' => $perPage, 'total' => $total, 'from' => $total > 0 ? $offset + 1 : 0, 'to' => min($offset + $perPage, $total)),
			'announcementFilterQuery' => 'season_cycle_id=' . $seasonId . '&country=' . rawurlencode($country) . '&category=' . rawurlencode($category)
		);
	}

	private function getCategoryMeta() {
		return array(
			'tax' => array('label' => 'Abgaben / Steuern', 'icon' => '€', 'tone' => 'tax'),
			'sportgericht' => array('label' => 'Sanktionen', 'icon' => '⚖', 'tone' => 'sanction'),
			'insolvency' => array('label' => 'Finanzen', 'icon' => '◆', 'tone' => 'finance'),
			'infrastructure' => array('label' => 'Infrastruktur / Lizenz', 'icon' => '⌂', 'tone' => 'infrastructure'),
			'competition' => array('label' => 'Wettbewerbe', 'icon' => '♜', 'tone' => 'competition'),
			'social' => array('label' => 'Informationen', 'icon' => 'i', 'tone' => 'information'),
			'general' => array('label' => 'Sonstiges', 'icon' => '•', 'tone' => 'general')
		);
	}

	private function decorateRow($row, $federationMap, $countryNames, $categoryMeta) {
		$category = strtolower(trim((string) ($row['category'] ?? 'general')));
		$meta = isset($categoryMeta[$category]) ? $categoryMeta[$category] : array('label' => ucfirst($category), 'icon' => '•', 'tone' => 'general');
		$countryCode = strtoupper(trim((string) ($row['country_code'] ?? '')));
		$federation = $federationMap[(int) ($row['federation_id'] ?? 0)] ?? array();
		$row['created_date'] = date('d.m.Y', (int) ($row['created_at'] ?? 0));
		$row['created_time'] = date('H:i', (int) ($row['created_at'] ?? 0));
		$row['category_label'] = $meta['label'];
		$row['category_icon'] = $meta['icon'];
		$row['category_tone'] = $meta['tone'];
		$row['country_name'] = $countryNames[$countryCode] ?? $countryCode;
		$row['flag_key'] = $this->flagKey($row['country_name']);
		$row['flag_available'] = defined('BASE_FOLDER') && is_file(BASE_FOLDER . '/img/flags/players/' . $row['flag_key'] . '.png');
		$row['flag_emoji'] = $this->countryEmoji($countryCode);
		$row['federation_logo_url'] = FederationDataService::getFederationLogoUrl($this->_websoccer, $federation['logo'] ?? '');
		$row['context_page'] = '';
		$row['context_query'] = '';
		if ((int) ($row['match_id'] ?? 0) > 0) { $row['context_page'] = 'match'; $row['context_query'] = 'id=' . (int) $row['match_id']; }
		elseif ((int) ($row['league_id'] ?? 0) > 0) { $row['context_page'] = 'leagues'; $row['context_query'] = 'id=' . (int) $row['league_id']; }
		elseif ((int) ($row['club_id'] ?? 0) > 0) { $row['context_page'] = 'team'; $row['context_query'] = 'id=' . (int) $row['club_id']; }
		return $row;
	}

	private function flagKey($name) {
		$name = trim((string) $name);
		return str_replace(array('Österreich', ' '), array('Oesterreich', ''), $name);
	}

	private function countryEmoji($countryCode) {
		$code = strtoupper(trim((string) $countryCode));
		if ($code === 'EN' || $code === 'ENG') { $code = 'GB'; }
		if (strlen($code) !== 2 || !function_exists('mb_chr')) { return '🌐'; }
		return mb_chr(0x1F1E6 + ord($code[0]) - 65, 'UTF-8') . mb_chr(0x1F1E6 + ord($code[1]) - 65, 'UTF-8');
	}

	private function countEvents($filter) {
		$where = array('1=1');
		if (!empty($filter['country_code'])) { $where[] = "`country_code`='" . $this->_db->connection->real_escape_string($filter['country_code']) . "'"; }
		if (!empty($filter['category'])) { $where[] = "`category`='" . $this->_db->connection->real_escape_string($filter['category']) . "'"; }
		if (isset($filter['season_cycle_id'])) { $where[] = '`season_cycle_id`=' . max(0, (int) $filter['season_cycle_id']); }
		$result = @$this->_db->connection->query('SELECT COUNT(*) AS c FROM `federation_event_log` WHERE ' . implode(' AND ', $where));
		$count = ($result && ($row = $result->fetch_assoc())) ? (int) $row['c'] : 0;
		if ($result) { $result->free(); }
		return $count;
	}

	private function buildCategoryStats($categoryMeta, $seasonId, $country) {
		$stats = array();
		foreach ($categoryMeta as $key => $meta) { $stats[$key] = array_merge($meta, array('key' => $key, 'count' => 0)); }
		$where = '`season_cycle_id`=' . max(0, (int) $seasonId);
		if ($country !== '') { $where .= " AND `country_code`='" . $this->_db->connection->real_escape_string($country) . "'"; }
		$result = @$this->_db->connection->query('SELECT `category`,COUNT(*) AS c FROM `federation_event_log` WHERE ' . $where . ' GROUP BY `category`');
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				$key = strtolower((string) $row['category']);
				if (isset($stats[$key])) { $stats[$key]['count'] = (int) $row['c']; }
			}
			$result->free();
		}
		return array_values($stats);
	}

	private function loadSeasons() {
		$seasons = array();
		$result = @$this->_db->connection->query("SELECT C.id,C.name,C.status,C.start_date,C.planned_end_date,COUNT(S.id) AS season_count FROM `season_cycle` C INNER JOIN `saison` S ON S.season_cycle_id=C.id GROUP BY C.id,C.name,C.status,C.start_date,C.planned_end_date ORDER BY FIELD(C.status,'active','setup','completed'),C.id DESC");
		if ($result) { while ($row = $result->fetch_assoc()) { $seasons[] = $row; } $result->free(); }
		$result = @$this->_db->connection->query('SELECT COUNT(*) AS c FROM `federation_event_log` WHERE `season_cycle_id`=0');
		$row = $result ? $result->fetch_assoc() : null; if ($result) { $result->free(); }
		if ((int) ($row['c'] ?? 0) > 0) { $seasons[] = array('id' => 0, 'name' => 'Archiv (vor Saisonzuordnung)', 'status' => 'archive'); }
		return $seasons;
	}

	private function selectSeasonId($seasons, $requested) {
		foreach ($seasons as $season) { if ((int) $season['id'] === $requested && ($requested > 0 || (string) $season['status'] === 'archive')) { return $requested; } }
		foreach ($seasons as $season) { if ((string) $season['status'] === 'active') { return (int) $season['id']; } }
		return count($seasons) ? (int) $seasons[0]['id'] : 0;
	}

	private function findSeason($seasons, $id) { foreach ($seasons as $season) { if ((int) $season['id'] === (int) $id) { return $season; } } return array('id' => $id, 'name' => 'Archiv', 'status' => 'archive'); }

	private function buildFederationStats($isAdmin) {
		$stats = array('continentals' => 0, 'nationals' => 0, 'leagues' => 0, 'national_cups' => 0, 'national_teams' => 0);
		$result = @$this->_db->connection->query("SELECT `federation_type`,COUNT(*) AS c FROM `federation` GROUP BY `federation_type`");
		if ($result) {
			while ($row = $result->fetch_assoc()) {
				if ($row['federation_type'] === 'continental') { $stats['continentals'] = (int) $row['c']; }
				if ($row['federation_type'] === 'national') { $stats['nationals'] = (int) $row['c']; }
			}
			$result->free();
		}
		$visibility = $isAdmin ? "COALESCE(`visibility_mode`,'active')!='disabled'" : "COALESCE(`visibility_mode`,'active')='active'";
		$result = @$this->_db->connection->query("SELECT COUNT(*) AS c FROM `liga` WHERE (`is_reserve`=0 OR `is_reserve` IS NULL) AND " . $visibility);
		if ($result && ($row = $result->fetch_assoc())) { $stats['leagues'] = (int) $row['c']; }
		if ($result) { $result->free(); }
		$result = @$this->_db->connection->query("SELECT COUNT(*) AS c FROM `verein` WHERE `nationalteam`='1' AND `status`='1' AND `name` NOT LIKE '% U19'");
		if ($result && ($row = $result->fetch_assoc())) { $stats['national_teams'] = (int) $row['c']; }
		if ($result) { $result->free(); }
		$result = @$this->_db->connection->query("SELECT COUNT(DISTINCT TRIM(`pokalname`)) AS c FROM `spiel` WHERE `spieltyp`='Pokalspiel' AND COALESCE(TRIM(`pokalname`),'')!=''");
		if ($result && ($row = $result->fetch_assoc())) { $stats['national_cups'] = (int) $row['c']; }
		if ($result) { $result->free(); }
		return $stats;
	}
}

?>
