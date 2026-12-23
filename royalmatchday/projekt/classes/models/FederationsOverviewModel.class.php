<?php

class FederationsOverviewModel implements IModel {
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
		FederationDataService::bootstrap($this->_db);
		FederationDataService::ensureSeedData($this->_db);
		if (class_exists('LeagueVisibilityService')) {
			LeagueVisibilityService::ensureSchema($this->_db);
		}
		$user = $this->_websoccer->getUser();
		$isAdmin = ($user && method_exists($user, 'isAdmin') && $user->isAdmin())
			|| (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isAdminUser($this->_websoccer));

		$federations = FederationDataService::getFederations($this->_db);
		// If federation seed data is missing/broken, ensure the UI still shows a structure.
		// (This prevents an empty federation overview page.)
		if (!is_array($federations) || count($federations) < 1) {
			return array('federationTree' => $this->getFallbackFederationTree());
		}
		$nodes = array();
		$childrenByParent = array();
		foreach ($federations as $f) {
			$f['children'] = array();
			$f['leagues'] = array();
			$f['competitions'] = array();
			$f['rules'] = FederationDataService::getFederationRulesByFederationId($this->_db, (int) $f['id']);
			$f['logo_url'] = FederationDataService::getFederationLogoUrl($this->_websoccer, $f['logo'] ?? '');
			$nodes[(int) $f['id']] = $f;
			$parentId = (int) $f['parent_id'];
			if (!isset($childrenByParent[$parentId])) {
				$childrenByParent[$parentId] = array();
			}
			$childrenByParent[$parentId][] = (int) $f['id'];
		}

		$res = $this->_db->querySelect('id,name,land,federation_id,country_code,COALESCE(visibility_mode,\'active\') AS visibility_mode', 'liga', 'federation_id IS NOT NULL AND (is_reserve = 0 OR is_reserve IS NULL) ORDER BY name ASC');
		while ($row = $res->fetch_array()) {
			$fid = (int) $row['federation_id'];
			$mode = class_exists('LeagueVisibilityService')
				? LeagueVisibilityService::normalizeMode($row['visibility_mode'] ?? 'active')
				: (string) ($row['visibility_mode'] ?? 'active');
			if ($mode === 'disabled' || (!$isAdmin && $mode === 'background')) {
				continue;
			}
			if (isset($nodes[$fid])) {
				$row['is_background'] = ($mode === 'background');
				$nodes[$fid]['leagues'][] = $row;
			}
		}
		$res->free();

		$res = $this->_db->querySelect('*', 'federation_competition', '1=1 ORDER BY name ASC');
		while ($row = $res->fetch_array()) {
			$fid = (int) $row['federation_id'];
			if (isset($nodes[$fid])) {
				$nodes[$fid]['competitions'][] = $row;
			}
		}
		$res->free();

		// Nationale Pokale werden aus den tatsächlich vorhandenen Pokalspielen abgeleitet.
		$internationalNames = array();
		foreach ($nodes as $node) {
			foreach ($node['competitions'] as $competition) {
				if ((string) ($competition['competition_type'] ?? '') !== 'cup') {
					$internationalNames[mb_strtolower(trim((string) ($competition['name'] ?? '')), 'UTF-8')] = true;
				}
			}
		}
		$cupVisibility = $isAdmin
			? " AND COALESCE(L.visibility_mode,'active') != 'disabled'"
			: " AND (L.visibility_mode IS NULL OR L.visibility_mode='' OR L.visibility_mode='active')";
		$cupRes = @$this->_db->connection->query("SELECT DISTINCT L.federation_id, TRIM(M.pokalname) AS cup_name
			FROM spiel AS M INNER JOIN verein AS V ON V.id=M.home_verein INNER JOIN liga AS L ON L.id=V.liga_id
			WHERE M.spieltyp='Pokalspiel' AND L.federation_id IS NOT NULL AND COALESCE(TRIM(M.pokalname),'')!=''
			" . $cupVisibility . " ORDER BY M.pokalname ASC");
		if ($cupRes) {
			while ($cup = $cupRes->fetch_array()) {
				$name = trim((string) ($cup['cup_name'] ?? ''));
				$fid = (int) ($cup['federation_id'] ?? 0);
				if ($name !== '' && isset($nodes[$fid]) && !isset($internationalNames[mb_strtolower($name, 'UTF-8')])) {
					$nodes[$fid]['national_cups'][$name] = $name;
				}
			}
			$cupRes->free();
		}
		foreach ($nodes as &$node) {
			$node['national_cups'] = isset($node['national_cups']) ? array_values($node['national_cups']) : array();
		}
		unset($node);

		$roots = array();
		if (isset($childrenByParent[0])) {
			foreach ($childrenByParent[0] as $rootId) {
				$node = $this->buildNode((int) $rootId, $nodes, $childrenByParent);
				if ($node) {
					$roots[] = $node;
				}
			}
		}

		// Fallback for inconsistent parent assignments:
		// if no root with parent_id=0 exists, treat parentless/invalid parent nodes as roots.
		if (!count($roots) && count($nodes)) {
			foreach ($nodes as $nodeId => $node) {
				$parentId = (int) $node['parent_id'];
				if ($parentId < 1 || !isset($nodes[$parentId]) || $parentId === (int) $nodeId) {
					$rootNode = $this->buildNode((int) $nodeId, $nodes, $childrenByParent);
					if ($rootNode) {
						$roots[] = $rootNode;
					}
				}
			}
		}

		// Last resort: render flat list so the structure does not disappear completely.
		if (!count($roots) && count($nodes)) {
			foreach ($nodes as $nodeId => $node) {
				$flatNode = $node;
				$flatNode['children'] = array();
				$roots[] = $flatNode;
			}
		}

		// If we still ended up with no roots, build a hardcoded tree as final fallback.
		if (!count($roots)) {
			$roots = $this->getFallbackFederationTree();
		}

		$globals = array();
		$continentals = array();
		$nationals = array();
		foreach ($nodes as $n) {
			if ($n['federation_type'] === 'global') {
				$globals[] = $n;
			} elseif ($n['federation_type'] === 'continental') {
				$continentals[] = $n;
			} elseif ($n['federation_type'] === 'national') {
				$nationals[] = $n;
			}
		}

		$globalRoot = null;
		$continents = array();
		foreach ($roots as $root) {
			if ((string) ($root['federation_type'] ?? '') === 'global') {
				$globalRoot = $root;
				foreach ($root['children'] as $child) {
					if ((string) ($child['federation_type'] ?? '') === 'continental') { $continents[] = $child; }
				}
				break;
			}
		}
		if ($globalRoot === null && count($roots)) { $globalRoot = $roots[0]; }
		if (!count($continents)) {
			foreach ($continentals as $continent) { $continents[] = $this->buildNode((int) $continent['id'], $nodes, $childrenByParent); }
		}
		foreach ($continents as &$continent) {
			$continent['national_count'] = 0;
			$continent['league_count'] = 0;
			$continent['cup_count'] = 0;
			foreach ($continent['children'] as $national) {
				if ((string) ($national['federation_type'] ?? '') !== 'national') { continue; }
				$continent['national_count']++;
				$continent['league_count'] += count($national['leagues'] ?? array());
				$continent['cup_count'] += count($national['national_cups'] ?? array());
			}
		}
		unset($continent);

		$selectedCode = strtoupper(trim((string) $this->_websoccer->getRequestParameter('continent')));
		$selected = null;
		foreach ($continents as $continent) {
			if ($selected === null && ($selectedCode === '' || strtoupper((string) ($continent['code'] ?? '')) === $selectedCode)) { $selected = $continent; }
		}
		if ($selected === null && count($continents)) { $selected = $continents[0]; }
		$selectedNationals = array();
		if ($selected) {
			foreach ($selected['children'] as $national) {
				if ((string) ($national['federation_type'] ?? '') !== 'national') { continue; }
				$selectedNationals[] = $national;
			}
		}

		$stats = $this->buildWorldStats($continents, $isAdmin);
		$nextInternationalMatch = $this->getNextInternationalMatch($internationalNames);
		$featuredCompetitions = array();
		if ($globalRoot) { foreach ($globalRoot['competitions'] as $competition) { $featuredCompetitions[] = $competition; } }
		foreach ($continents as $continent) { foreach ($continent['competitions'] as $competition) { $featuredCompetitions[] = $competition; } }
		return array(
			'federationTree' => $roots,
			'globalFederations' => $globals,
			'continentalFederations' => $continentals,
			'nationalFederations' => $nationals,
			'fedGlobal' => $globalRoot,
			'fedContinents' => $continents,
			'fedSelectedContinent' => $selected,
			'fedSelectedNationals' => $selectedNationals,
			'fedIsAdmin' => $isAdmin,
			'fedStats' => $stats,
			'fedFeaturedCompetitions' => $featuredCompetitions,
			'fedNextInternationalMatch' => $nextInternationalMatch
		);
	}

	private function buildWorldStats($continents, $isAdmin) {
		$stats = array('continentals' => count($continents), 'nationals' => 0, 'leagues' => 0, 'background_leagues' => 0, 'national_cups' => 0, 'national_teams' => 0);
		foreach ($continents as $continent) {
			foreach ($continent['children'] as $national) {
				if ((string) ($national['federation_type'] ?? '') !== 'national') { continue; }
				$stats['nationals']++;
				$stats['national_cups'] += count($national['national_cups'] ?? array());
				foreach ($national['leagues'] as $league) {
					$stats['leagues']++;
					if (!empty($league['is_background'])) { $stats['background_leagues']++; }
				}
			}
		}
		$res = @$this->_db->connection->query("SELECT COUNT(*) AS c FROM verein WHERE nationalteam='1' AND status='1' AND name NOT LIKE '% U19'");
		if ($res && ($row = $res->fetch_array())) { $stats['national_teams'] = (int) ($row['c'] ?? 0); }
		if ($res) { $res->free(); }
		if (!$isAdmin) { unset($stats['background_leagues']); }
		return $stats;
	}

	private function getNextInternationalMatch($internationalNames) {
		if (!count($internationalNames)) { return null; }
		$names = array();
		foreach (array_keys($internationalNames) as $name) { $names[] = "'" . $this->_db->connection->real_escape_string($name) . "'"; }
		$sql = "SELECT M.id,M.datum,M.pokalname,H.id AS home_id,H.name AS home_name,H.bild AS home_picture,G.id AS guest_id,G.name AS guest_name,G.bild AS guest_picture
			FROM spiel M INNER JOIN verein H ON H.id=M.home_verein INNER JOIN verein G ON G.id=M.gast_verein
			WHERE M.spieltyp='Pokalspiel' AND LOWER(TRIM(M.pokalname)) IN (" . implode(',', $names) . ")
			AND (M.berechnet IS NULL OR M.berechnet!='1') AND M.datum >= " . (int) getNowAsTimestamp() . " ORDER BY M.datum ASC,M.id ASC LIMIT 1";
		$res = @$this->_db->connection->query($sql);
		$row = $res ? $res->fetch_array() : null;
		if ($res) { $res->free(); }
		return $row ?: null;
	}

	private function buildNode($nodeId, $nodes, $childrenByParent, $visited = array()) {
		if (!isset($nodes[$nodeId])) {
			return null;
		}
		if (isset($visited[$nodeId])) {
			return null;
		}
		$visited[$nodeId] = true;
		$node = $nodes[$nodeId];
		$node['children'] = array();
		if (isset($childrenByParent[$nodeId])) {
			foreach ($childrenByParent[$nodeId] as $childId) {
				$childNode = $this->buildNode((int) $childId, $nodes, $childrenByParent, $visited);
				if ($childNode) {
					$node['children'][] = $childNode;
				}
			}
		}
		return $node;
	}

	/**
	 * Minimal hardcoded federation hierarchy.
	 * Used only when DB seed data is missing so the overview never becomes empty.
	 *
	 * @return array<int,array>
	 */
	private function getFallbackFederationTree(): array {
		$fifa = array(
			'id' => 1,
			'name' => 'FIFA',
			'code' => 'FIFA',
			'federation_type' => 'global',
			'country_name' => null,
			'leagues' => array(),
			'competitions' => array(),
			'rules' => array(),
			'children' => array(),
		);

		$uefa = array(
			'id' => 2,
			'name' => 'UEFA',
			'code' => 'UEFA',
			'federation_type' => 'continental',
			'country_name' => 'Europa',
			'leagues' => array(),
			'competitions' => array(),
			'rules' => array(),
			'children' => array(),
		);
		$conmebol = array(
			'id' => 3,
			'name' => 'CONMEBOL',
			'code' => 'CONMEBOL',
			'federation_type' => 'continental',
			'country_name' => 'Suedamerika',
			'leagues' => array(),
			'competitions' => array(),
			'rules' => array(),
			'children' => array(),
		);
		$concacaf = array(
			'id' => 4,
			'name' => 'CONCACAF',
			'code' => 'CONCACAF',
			'federation_type' => 'continental',
			'country_name' => 'Nord-/Mittelamerika',
			'leagues' => array(),
			'competitions' => array(),
			'rules' => array(),
			'children' => array(),
		);
		$afc = array(
			'id' => 5,
			'name' => 'AFC',
			'code' => 'AFC',
			'federation_type' => 'continental',
			'country_name' => 'Asien',
			'leagues' => array(),
			'competitions' => array(),
			'rules' => array(),
			'children' => array(),
		);

		$uefa['children'] = array(
			array('id' => 6, 'name' => 'DFB', 'code' => 'DFB', 'federation_type' => 'national', 'country_name' => 'Deutschland', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
			array('id' => 7, 'name' => 'FA', 'code' => 'FA', 'federation_type' => 'national', 'country_name' => 'England', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
			array('id' => 8, 'name' => 'RFEF', 'code' => 'RFEF', 'federation_type' => 'national', 'country_name' => 'Spanien', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
			array('id' => 9, 'name' => 'FIGC', 'code' => 'FIGC', 'federation_type' => 'national', 'country_name' => 'Italien', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
			array('id' => 10, 'name' => 'FFF', 'code' => 'FFF', 'federation_type' => 'national', 'country_name' => 'Frankreich', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
			array('id' => 11, 'name' => 'KNVB', 'code' => 'KNVB', 'federation_type' => 'national', 'country_name' => 'Niederlande', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
			array('id' => 12, 'name' => 'TFF', 'code' => 'TFF', 'federation_type' => 'national', 'country_name' => 'Tuerkei', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
			array('id' => 13, 'name' => 'FPF', 'code' => 'FPF', 'federation_type' => 'national', 'country_name' => 'Portugal', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
		);

		$conmebol['children'] = array(
			array('id' => 14, 'name' => 'CBF', 'code' => 'CBF', 'federation_type' => 'national', 'country_name' => 'Brasilien', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
			array('id' => 15, 'name' => 'AFA', 'code' => 'AFA', 'federation_type' => 'national', 'country_name' => 'Argentinien', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
		);

		$concacaf['children'] = array(
			array('id' => 16, 'name' => 'USSF', 'code' => 'USSF', 'federation_type' => 'national', 'country_name' => 'USA', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
		);

		$afc['children'] = array(
			array('id' => 17, 'name' => 'SAFF', 'code' => 'SAFF', 'federation_type' => 'national', 'country_name' => 'Saudi Arabien', 'leagues' => array(), 'competitions' => array(), 'rules' => array(), 'children' => array()),
		);

		$fifa['children'] = array($uefa, $conmebol, $concacaf, $afc);
		return array($fifa);
	}
}

?>
