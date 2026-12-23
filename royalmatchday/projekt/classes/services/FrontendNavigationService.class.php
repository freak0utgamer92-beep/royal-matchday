<?php

class FrontendNavigationService {
	const T_NAV = 'frontend_nav_item';
	const RECOMMENDED_PRESET_MARKER = 'nav_preset_blue_gold_v2';
	const DETAIL_DEFAULTS_MARKER = 'nav_detail_defaults_v1';
	const TASK_STRUCTURE_MARKER = 'nav_task_structure_v1';

	private static $_schemaEnsured = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured) {
			return;
		}
		self::$_schemaEnsured = true;
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_NAV . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`item_type` VARCHAR(16) NOT NULL DEFAULT 'page',
				`page_id` VARCHAR(64) NULL,
				`custom_key` VARCHAR(64) NULL,
				`custom_url` VARCHAR(255) NULL,
				`label_override` VARCHAR(255) NULL,
				`parent_page_id` VARCHAR(64) NULL,
				`weight_override` DECIMAL(8,2) NULL,
				`icon_override` VARCHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
				`role_visibility` VARCHAR(64) NULL,
				`is_hidden` TINYINT(1) NOT NULL DEFAULT 0,
				`created_at` INT(10) UNSIGNED NOT NULL,
				`updated_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_page` (`page_id`),
				UNIQUE KEY `uniq_custom_key` (`custom_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::ensureColumn($db, 'icon_override', "VARCHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL AFTER `weight_override`");
		self::ensureColumn($db, 'role_visibility', "VARCHAR(64) NULL AFTER `icon_override`");
		self::ensureUtf8mb4IconColumn($db);
	}

	private static function ensureColumn(DbConnection $db, $column, $definition) {
		$result = @$db->connection->query(
			"SHOW COLUMNS FROM `" . self::T_NAV . "` LIKE '" . $db->connection->real_escape_string($column) . "'"
		);
		$exists = ($result && $result->num_rows > 0);
		if ($result) {
			$result->free();
		}
		if (!$exists) {
			@$db->connection->query(
				"ALTER TABLE `" . self::T_NAV . "` ADD COLUMN `" . $column . "` " . $definition
			);
		}
	}

	private static function ensureUtf8mb4IconColumn(DbConnection $db) {
		$result = @$db->connection->query(
			"SHOW FULL COLUMNS FROM `" . self::T_NAV . "` LIKE 'icon_override'"
		);
		$row = $result ? $result->fetch_assoc() : null;
		if ($result) {
			$result->free();
		}
		$collation = strtolower((string) ($row['Collation'] ?? ''));
		if (strpos($collation, 'utf8mb4_') !== 0) {
			@$db->connection->query(
				"ALTER TABLE `" . self::T_NAV . "` MODIFY `icon_override` VARCHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL"
			);
		}
	}

	public static function getPageOverridesMap(DbConnection $db) {
		self::ensureSchema($db);
		$r = $db->querySelect(
			'id,page_id,custom_url,label_override,parent_page_id,weight_override,icon_override,role_visibility,is_hidden',
			self::T_NAV,
			"item_type = 'page' AND COALESCE(page_id, '') <> ''"
		);
		$out = array();
		while ($row = $r->fetch_array()) {
			$pageId = trim((string) ($row['page_id'] ?? ''));
			if ($pageId === '') {
				continue;
			}
			if ($pageId === 'today-in-ftg') continue;
			if ($pageId === 'tickets') {
				$row['is_hidden'] = '1';
			}
			$out[$pageId] = $row;
		}
		$r->free();
		return $out;
	}

    public static function footballWorldNavigation(array $item): array {
        $label = trim((string)($item['label_override'] ?? ''));
        if (!in_array(mb_strtolower($label),['','heute in ftg','today in ftg','football world','rmd football world'],true)) return $item;
        $item['label_override'] = 'Royal Football Index';
        if (in_array($item['parent_page_id'] ?? '',['','nav_community'],true)) {
            $item['parent_page_id'] = '';
            $item['top_root'] = 1;
        }
        return $item;
    }

	public static function getCustomItems(DbConnection $db) {
		self::ensureSchema($db);
		$r = $db->querySelect(
			'id,custom_key,custom_url,label_override,parent_page_id,weight_override,icon_override,role_visibility,is_hidden',
			self::T_NAV,
			"item_type = 'custom' ORDER BY COALESCE(weight_override, 9999) ASC, id ASC"
		);
		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = $row;
		}
		$r->free();
		return $out;
	}

	public static function savePageOverride(DbConnection $db, $pageId, $labelOverride, $parentPageId, $weightOverride, $hidden, $iconOverride = '', $customUrl = '', $roleVisibility = '') {
		self::ensureSchema($db);
		$pageId = trim((string) $pageId);
		if ($pageId === '') {
			return;
		}
		$labelOverride = trim((string) $labelOverride);
		$parentPageId = trim((string) $parentPageId);
		$weightOverride = trim((string) $weightOverride);
		$iconOverride = self::normalizeIcon($iconOverride);
		$customUrl = trim((string) $customUrl);
		$roleVisibility = self::normalizeRoles($roleVisibility);
		$hidden = ((int) $hidden === 1) ? 1 : 0;
		if ($parentPageId === $pageId) {
			$parentPageId = '';
		}
		$now = (int) getNowAsTimestamp();
		$data = array(
			'item_type' => 'page',
			'page_id' => $pageId,
			'custom_key' => '',
			'custom_url' => $customUrl,
			'label_override' => $labelOverride,
			'parent_page_id' => $parentPageId,
			'weight_override' => (strlen($weightOverride) ? (string) ((float) $weightOverride) : null),
			'icon_override' => $iconOverride,
			'role_visibility' => $roleVisibility,
			'is_hidden' => (string) $hidden,
			'updated_at' => (string) $now
		);
		$existing = $db->querySelect('id', self::T_NAV, "item_type = 'page' AND page_id = '%s'", $pageId, 1);
		$row = $existing ? $existing->fetch_array() : null;
		if ($existing) {
			$existing->free();
		}
		if ($row) {
			$db->queryUpdate($data, self::T_NAV, "item_type = 'page' AND page_id = '%s'", $pageId);
		} else {
			$data['created_at'] = (string) $now;
			$db->queryInsert($data, self::T_NAV);
		}
	}

	public static function addCustomItem(DbConnection $db, $label, $url, $parentPageId, $weightOverride, $hidden, $iconOverride = '', $roleVisibility = '') {
		self::ensureSchema($db);
		$label = trim((string) $label);
		$url = trim((string) $url);
		$parentPageId = trim((string) $parentPageId);
		$weightOverride = trim((string) $weightOverride);
		if ($label === '') {
			throw new Exception('Bitte einen Namen für den Menüpunkt eingeben.');
		}
		if ($url === '') {
			$url = '#';
		}
		$now = (int) getNowAsTimestamp();
		$db->queryInsert(array(
			'item_type' => 'custom',
			'page_id' => '',
			'custom_key' => 'custom_' . $now . '_' . mt_rand(1000, 9999),
			'custom_url' => $url,
			'label_override' => $label,
			'parent_page_id' => $parentPageId,
			'weight_override' => (strlen($weightOverride) ? (string) ((float) $weightOverride) : null),
			'icon_override' => self::normalizeIcon($iconOverride),
			'role_visibility' => self::normalizeRoles($roleVisibility),
			'is_hidden' => ((int) $hidden === 1) ? '1' : '0',
			'created_at' => (string) $now,
			'updated_at' => (string) $now
		), self::T_NAV);
	}

	public static function updateCustomItem(DbConnection $db, $id, $label, $url, $parentPageId, $weightOverride, $hidden, $iconOverride = '', $roleVisibility = '') {
		self::ensureSchema($db);
		$id = (int) $id;
		if ($id < 1) {
			return;
		}
		$label = trim((string) $label);
		$url = trim((string) $url);
		$parentPageId = trim((string) $parentPageId);
		$weightOverride = trim((string) $weightOverride);
		if ($label === '') {
			throw new Exception('Custom-Menüpunkt benötigt mindestens einen Namen.');
		}
		if ($url === '') {
			$url = '#';
		}
		$r = $db->querySelect('custom_key', self::T_NAV, "id = %d AND item_type = 'custom'", $id, 1);
		$own = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		$ownKey = trim((string) ($own['custom_key'] ?? ''));
		if ($ownKey !== '' && $parentPageId === $ownKey) {
			$parentPageId = '';
		}
		$db->queryUpdate(array(
			'label_override' => $label,
			'custom_url' => $url,
			'parent_page_id' => $parentPageId,
			'weight_override' => (strlen($weightOverride) ? (string) ((float) $weightOverride) : null),
			'icon_override' => self::normalizeIcon($iconOverride),
			'role_visibility' => self::normalizeRoles($roleVisibility),
			'is_hidden' => ((int) $hidden === 1) ? '1' : '0',
			'updated_at' => (string) (int) getNowAsTimestamp()
		), self::T_NAV, "id = %d AND item_type = 'custom'", $id);
	}

	public static function deleteCustomItem(DbConnection $db, $id) {
		self::ensureSchema($db);
		$id = (int) $id;
		if ($id > 0) {
			$result = $db->querySelect('custom_key', self::T_NAV, "id = %d AND item_type = 'custom'", $id, 1);
			$row = $result ? $result->fetch_array() : null;
			if ($result) {
				$result->free();
			}
			$key = trim((string) ($row['custom_key'] ?? ''));
			if ($key !== '') {
				$db->queryUpdate(
					array('parent_page_id' => '', 'updated_at' => (string) (int) getNowAsTimestamp()),
					self::T_NAV,
					"parent_page_id = '%s'",
					$key
				);
			}
			$db->queryDelete(self::T_NAV, "id = %d AND item_type = 'custom'", $id);
		}
	}

	public static function applyRecommendedPreset(DbConnection $db, $availablePageIds) {
		self::ensureSchema($db);
		$categories = self::getRecommendedCategories();
		$pageGroups = self::getRecommendedPageGroups();
		$pageLabels = self::getRecommendedPageLabels();
		$pageOverrides = self::getPageOverridesMap($db);

		foreach ($categories as $categoryKey => $category) {
			self::upsertCustomItem(
				$db,
				$categoryKey,
				$category['label'],
				'#',
				'',
				$category['weight'],
				0,
				$category['icon'],
				''
			);
		}
		self::upsertCustomItem(
			$db,
			self::RECOMMENDED_PRESET_MARKER,
			'Navigation Blue/Gold v2',
			'#',
			'',
			99999,
			1,
			'',
			''
		);

		$available = array_fill_keys(array_values($availablePageIds), true);
		foreach ($pageGroups as $categoryKey => $pageIds) {
			$weight = 10;
			foreach ($pageIds as $pageId) {
				if (!isset($available[$pageId])) {
					continue;
				}
				$existing = isset($pageOverrides[$pageId]) ? $pageOverrides[$pageId] : array();
				$label = isset($pageLabels[$pageId])
					? $pageLabels[$pageId]
					: (string) ($existing['label_override'] ?? '');
				$parent = ($pageId === 'home') ? '' : $categoryKey;
				self::savePageOverride(
					$db,
					$pageId,
					$label,
					$parent,
					($pageId === 'home') ? 0 : $weight,
					(int) ($existing['is_hidden'] ?? 0),
					($pageId === 'home') ? '🏠' : (string) ($existing['icon_override'] ?? ''),
					(string) ($existing['custom_url'] ?? ''),
					(string) ($existing['role_visibility'] ?? '')
				);
				$weight += 10;
			}
		}

		// Detailseiten benötigen einen Datensatz in der URL und dürfen deshalb nie als
		// direkt anklickbarer Menüpunkt erscheinen. Vorhandene Admin-Overrides bleiben
		// zur Wiederherstellung erhalten, werden aber automatisch ausgeblendet.
		foreach (array('match', 'tickets') as $detailPageId) {
			if (!isset($available[$detailPageId])) {
				continue;
			}
			$existing = isset($pageOverrides[$detailPageId]) ? $pageOverrides[$detailPageId] : array();
			self::savePageOverride(
				$db,
				$detailPageId,
				(string) ($existing['label_override'] ?? ''),
				(string) ($existing['parent_page_id'] ?? ''),
				(string) ($existing['weight_override'] ?? ''),
				1,
				(string) ($existing['icon_override'] ?? ''),
				(string) ($existing['custom_url'] ?? ''),
				(string) ($existing['role_visibility'] ?? '')
			);
		}

		// Legacy folders without a target become empty after regrouping. Keep them in the
		// database for recovery, but hide them so the new navigation stays focused.
		$customItems = self::getCustomItems($db);
		$currentPageOverrides = self::getPageOverridesMap($db);
		$referencedParents = array();
		foreach ($currentPageOverrides as $override) {
			$parentKey = trim((string) ($override['parent_page_id'] ?? ''));
			if ($parentKey !== '') {
				$referencedParents[$parentKey] = true;
			}
		}
		foreach ($customItems as $item) {
			$parentKey = trim((string) ($item['parent_page_id'] ?? ''));
			if ($parentKey !== '') {
				$referencedParents[$parentKey] = true;
			}
		}
		foreach ($customItems as $item) {
			$key = trim((string) ($item['custom_key'] ?? ''));
			$url = trim((string) ($item['custom_url'] ?? ''));
			if ($key === '' || isset($categories[$key]) || isset($referencedParents[$key]) || ($url !== '' && $url !== '#')) {
				continue;
			}
			self::updateCustomItem(
				$db,
				(int) ($item['id'] ?? 0),
				(string) ($item['label_override'] ?? $key),
				$url,
				(string) ($item['parent_page_id'] ?? ''),
				(string) ($item['weight_override'] ?? '9999'),
				1,
				(string) ($item['icon_override'] ?? ''),
				(string) ($item['role_visibility'] ?? '')
			);
		}
	}

	public static function hasRecommendedPreset(DbConnection $db) {
		foreach (self::getCustomItems($db) as $item) {
			$key = trim((string) ($item['custom_key'] ?? ''));
			if ($key === self::RECOMMENDED_PRESET_MARKER) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Detailseiten sind im Editor bewusst vorhanden, starten aber ausgeblendet.
	 * Der Marker sorgt dafür, dass eine spätere bewusste Aktivierung im Admincenter
	 * nicht bei jedem Seitenaufruf wieder rückgängig gemacht wird.
	 */
	public static function ensureDetailPageDefaults(DbConnection $db, $availablePageIds) {
		self::ensureSchema($db);
		foreach (self::getCustomItems($db) as $item) {
			if (trim((string) ($item['custom_key'] ?? '')) === self::DETAIL_DEFAULTS_MARKER) {
				return;
			}
		}

		$available = array_fill_keys(array_values((array) $availablePageIds), true);
		$overrides = self::getPageOverridesMap($db);
		foreach (array('match') as $pageId) {
			if (!isset($available[$pageId])) {
				continue;
			}
			$existing = isset($overrides[$pageId]) ? $overrides[$pageId] : array();
			self::savePageOverride(
				$db,
				$pageId,
				(string) ($existing['label_override'] ?? ''),
				(string) ($existing['parent_page_id'] ?? 'results'),
				(string) ($existing['weight_override'] ?? '999'),
				1,
				(string) ($existing['icon_override'] ?? ''),
				(string) ($existing['custom_url'] ?? ''),
				(string) ($existing['role_visibility'] ?? '')
			);
		}

		self::upsertCustomItem(
			$db,
			self::DETAIL_DEFAULTS_MARKER,
			'Detailseiten-Standard',
			'#',
			'',
			99998,
			1,
			'',
			''
		);
	}

	/**
	 * Keeps the visible frontend navigation task based:
	 * one main category, one direct sublevel, technical detail pages hidden.
	 *
	 * Important: professional scouting belongs to Transfers. The existing
	 * youth scouting workflow remains below Jugend/Akademie and is not merged
	 * into the Scoutingzentrum.
	 */
	public static function ensureTaskStructureDefaults(DbConnection $db, $availablePageIds = array()) {
		self::ensureSchema($db);
		foreach (self::getCustomItems($db) as $item) {
			if (trim((string) ($item['custom_key'] ?? '')) === self::TASK_STRUCTURE_MARKER) {
				self::ensureDatacenterNavigation($db, $availablePageIds);
				self::ensureOfficeNavigation($db, $availablePageIds);
				self::ensureCommunityNavigation($db, $availablePageIds);
				self::ensureSquadNavigation($db);
				return;
			}
		}

		$available = array();
		foreach ((array) $availablePageIds as $pageId) {
			$pageId = trim((string) $pageId);
			if ($pageId !== '') {
				$available[$pageId] = true;
			}
		}
		$hasAvailabilityFilter = count($available) > 0;
		$overrides = self::getPageOverridesMap($db);
		$pageLabels = self::getRecommendedPageLabels();
		$categories = self::getRecommendedCategories();
		$pageGroups = self::getRecommendedPageGroups();

		foreach ($categories as $categoryKey => $category) {
			$categoryUrl = '#';
			self::upsertCustomItem(
				$db,
				$categoryKey,
				$category['label'],
				$categoryUrl,
				'',
				$category['weight'],
				0,
				$category['icon'],
				''
			);
		}

		foreach ($pageGroups as $parentKey => $pageIds) {
			$weight = 10;
			foreach ($pageIds as $pageId) {
				if ($hasAvailabilityFilter && !isset($available[$pageId])) {
					continue;
				}
				$existing = isset($overrides[$pageId]) ? $overrides[$pageId] : array();
				$label = isset($pageLabels[$pageId])
					? $pageLabels[$pageId]
					: (string) ($existing['label_override'] ?? '');
				$parent = ($pageId === 'home') ? '' : $parentKey;

				// Detailseiten brauchen Kontextparameter und bleiben im Editor sichtbar,
				// aber standardmäßig inaktiv.
				$hidden = in_array($pageId, self::getManagedDetailPages(), true)
					? 1
					: (int) ($existing['is_hidden'] ?? 0);
				if ($pageId === 'datacenter') {
					$label = 'Datencenter';
					$parent = 'nav_datacenter';
					$hidden = 0;
				}
				if ($pageId === 'office') {
					$label = 'Büro';
					$parent = 'nav_club';
					$hidden = 0;
				}

				self::savePageOverride(
					$db,
					$pageId,
					$label,
					$parent,
					($pageId === 'home') ? 0 : (($pageId === 'datacenter') ? 1 : $weight),
					$hidden,
					($pageId === 'home') ? '🏠' : (string) ($existing['icon_override'] ?? ''),
					($pageId === 'datacenter') ? '' : (string) ($existing['custom_url'] ?? ''),
					(string) ($existing['role_visibility'] ?? '')
				);
				$weight += 10;
			}
		}

		foreach (self::getManagedDetailPages() as $pageId) {
			if ($hasAvailabilityFilter && !isset($available[$pageId])) {
				continue;
			}
			$existing = isset($overrides[$pageId]) ? $overrides[$pageId] : array();
			self::savePageOverride(
				$db,
				$pageId,
				(string) ($existing['label_override'] ?? 'Spieldetails'),
				(string) ($existing['parent_page_id'] ?? 'nav_match_operations'),
				(string) ($existing['weight_override'] ?? '999'),
				1,
				(string) ($existing['icon_override'] ?? ''),
				(string) ($existing['custom_url'] ?? ''),
				(string) ($existing['role_visibility'] ?? '')
			);
		}

		self::upsertCustomItem(
			$db,
			self::TASK_STRUCTURE_MARKER,
			'Aufgabenstruktur v1',
			'#',
			'',
			99997,
			1,
			'',
			''
		);
		self::ensureOfficeNavigation($db, $availablePageIds);
		self::ensureCommunityNavigation($db, $availablePageIds);
		self::ensureSquadNavigation($db);
	}

	/** Keeps professional, reserve and youth squad destinations explicitly reachable. */
	private static function ensureSquadNavigation(DbConnection $db) {
		$overrides = self::getPageOverridesMap($db);
		if (!isset($overrides['myteam'])) self::savePageOverride($db, 'myteam', 'Mein Kader', 'nav_match_operations', '20', 0);
		if (!isset($overrides['reserve-squad'])) self::savePageOverride($db, 'reserve-squad', 'Reserve-Kader', 'nav_match_operations', '80', 0);
		if (!isset($overrides['reserve'])) self::savePageOverride($db, 'reserve', 'Reserve-Liga', 'nav_match_operations', '90', 0);
		foreach (array(
			'reserve-formation' => array('Reserve-Aufstellung', '85'),
			'youth-team' => array('Jugendteam', '10'),
			'youth-formation' => array('Jugend-Aufstellung', '20'),
			'youth-leagues' => array('Jugend-Ligen', '30')
		) as $pageId => $meta) {
			if (!isset($overrides[$pageId])) {
				self::savePageOverride($db, $pageId, $meta[0], strpos($pageId, 'youth-') === 0 ? 'nav_youth' : 'nav_match_operations', $meta[1], 0);
			}
		}
	}

	private static function ensureCommunityNavigation(DbConnection $db, $availablePageIds = array()) {
		$available = array_fill_keys(array_values((array) $availablePageIds), true);
		$pages = array(
			'community' => array('Übersicht', 1),
			'community-predictions' => array('Tippspiel', 2),
			'community-exchange' => array('Manager-Börse', 3),
			'community-wealth' => array('Privatvermögen', 4),
			'community-rankings' => array('Ranglisten', 5)
		);
		$category = self::getRecommendedCategories()['nav_community'];
		self::upsertCustomItem($db, 'nav_community', $category['label'], '#', '', $category['weight'], 0, $category['icon'], '');
		$overrides = self::getPageOverridesMap($db);
		foreach ($pages as $pageId => $meta) {
			if (count($available) > 0 && !isset($available[$pageId])) continue;
			if (!isset($overrides[$pageId])) self::savePageOverride($db, $pageId, $meta[0], 'nav_community', $meta[1], 0);
		}
	}

	private static function ensureDatacenterNavigation(DbConnection $db, $availablePageIds = array()) {
		$available = array();
		foreach ((array) $availablePageIds as $pageId) {
			$pageId = trim((string) $pageId);
			if ($pageId !== '') {
				$available[$pageId] = true;
			}
		}
		if (count($available) > 0 && !isset($available['datacenter'])) {
			return;
		}

		$categories = self::getRecommendedCategories();
		if (isset($categories['nav_datacenter'])) {
			$category = $categories['nav_datacenter'];
			self::upsertCustomItem(
				$db,
				'nav_datacenter',
				$category['label'],
				'#',
				'',
				$category['weight'],
				0,
				$category['icon'],
				''
			);
		}

		$overrides = self::getPageOverridesMap($db);
		if (!isset($overrides['datacenter'])) self::savePageOverride($db, 'datacenter', 'Datencenter', 'nav_datacenter', 1, 0);
	}

	private static function ensureOfficeNavigation(DbConnection $db, $availablePageIds = array()) {
		$available = array_fill_keys(array_values((array) $availablePageIds), true);
		if (count($available) > 0 && !isset($available['office'])) {
			return;
		}
		$overrides = self::getPageOverridesMap($db);
		if (!isset($overrides['office'])) self::savePageOverride($db, 'office', 'Büro', 'nav_club', 10, 0);
	}

	private static function getManagedDetailPages() {
		return array('match');
	}

	public static function getRecommendedCategories() {
		return array(
			'nav_news_media' => array('label' => 'News & Medien', 'icon' => '📰', 'weight' => 10),
			'nav_match_operations' => array('label' => 'Spielbetrieb', 'icon' => '⚽', 'weight' => 20),
			'nav_club' => array('label' => 'Verein', 'icon' => '🏟', 'weight' => 30),
			'nav_youth' => array('label' => 'Jugend', 'icon' => '🌱', 'weight' => 40),
			'nav_transfers' => array('label' => 'Transfers', 'icon' => '🔄', 'weight' => 50),
			'nav_competitions' => array('label' => 'Wettbewerbe', 'icon' => '🏆', 'weight' => 60),
			'nav_datacenter' => array('label' => 'Datencenter', 'icon' => '📊', 'weight' => 70),
			'nav_nationalteams' => array('label' => 'Nationalmannschaften', 'icon' => '🌍', 'weight' => 80),
			'nav_federations' => array('label' => 'Verbände', 'icon' => '🏛', 'weight' => 90),
			'nav_community' => array('label' => 'Community', 'icon' => '🌐', 'weight' => 100)
		);
	}

	public static function getRecommendedPageGroups() {
		return array(
			'' => array('home'),
			'nav_news_media' => array('news', 'media-center', 'league-news', 'newsmagazine', 'club-news-edit'),
			'nav_match_operations' => array(
				'formation', 'myteam', 'myschedule', 'training',
				'individual-training', 'trainingcamp', 'friendly-matches', 'injury-list',
				'myteam-hierarchy', 'reserve-squad', 'reserve-formation', 'reserve', 'results'
			),
			'nav_club' => array(
				'stadium', 'stadiumenvironment', 'mitarbeiter', 'sponsor', 'fanshop',
				'finances', 'stockmarket', 'fan-ecosystem',
				'messages', 'club-relations', 'help-center', 'absence',
				'cancellation', 'office'
			),
			'nav_youth' => array(
				'youth-academy', 'youth-camp', 'youth-team', 'youth-formation', 'youth-leagues',
				'youth-matches', 'youth-matchrequests', 'youth-marketplace', 'youth-scouting'
			),
			'nav_transfers' => array(
				'transfermarket', 'transferoffers', 'transfer-auctions', 'squad-offer',
				'transferforum', 'scouting-center', 'scouting-watchlist', 'scouting-search-orders',
				'scouting-scouts', 'scouting-reports', 'scouting-pool', 'scouting-regions'
			),
			'nav_competitions' => array(
				'leagues', 'nationalcup', 'international-competition', 'champions-league',
				'europa-league', 'conference-league', 'super-cup', 'alltimetable',
				'todaysmatches', 'topscorers', 'topstrikers', 'teamoftheday',
				'referees-directory', 'playerssearch'
			),
			'nav_datacenter' => array(
				'datacenter', 'halloffame', 'club-world-ranking', 'club-country-ranking',
				'manager-overview'
			),
			'nav_nationalteams' => array(
				'nationalteam', 'nominate-national-players', 'nationalmatches',
				'fifa-world-ranking', 'nationalteam-tournaments', 'nationalteam-u19',
				'nominate-national-players-u19', 'nationalformation-u19',
				'nationalmatches-u19', 'nationalteam-tournaments-u19'
			),
			'nav_federations' => array(
				'federations', 'federation-announcements', 'federation-funds',
				'sport-court', 'sport-court-judgments', 'federation-activity-check'
			),
			'nav_community' => array('community', 'community-predictions', 'community-exchange', 'community-wealth', 'community-rankings', 'managerworld', 'fanforum', 'highscore', 'freeclubs', 'register')
		);
	}

	private static function getRecommendedPageLabels() {
		return array('club-news-edit' => 'Vereinsnews schreiben',
			'today-in-ftg' => 'Royal Football Index',
			'datacenter' => 'Datencenter',
			'office' => 'Büro',
			'myteam' => 'Mein Kader',
			'myteam-hierarchy' => 'Team-Hierarchie',
			'reserve-squad' => 'Reserve-Kader',
			'reserve-formation' => 'Reserve-Aufstellung',
			'reserve' => 'Reserve-Liga',
			'youth-team' => 'Jugendteam',
			'youth-formation' => 'Jugend-Aufstellung',
			'youth-leagues' => 'Jugend-Ligen',
			'myschedule' => 'Spielplan',
			'results' => 'Ergebnisse',
			'stadiumenvironment' => 'Infrastruktur',
			'fan-ecosystem' => 'Fan-Zentrale',
			'community' => 'Übersicht',
			'community-predictions' => 'Tippspiel',
			'community-exchange' => 'Manager-Börse',
			'community-wealth' => 'Privatvermögen',
			'community-rankings' => 'Ranglisten',
			'club-relations' => 'Partner & Derbys',
			'messages' => 'Nachrichten',
			'help-center' => 'RMD Help Center',
			'international-competition' => 'International',
			'federations' => 'Verbandsübersicht'
		);
	}

	private static function upsertCustomItem(DbConnection $db, $key, $label, $url, $parent, $weight, $hidden, $icon, $roles) {
		$result = $db->querySelect('id', self::T_NAV, "item_type = 'custom' AND custom_key = '%s'", $key, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) {
			$result->free();
		}
		if ($row) {
			// This method installs defaults. Once an item exists, the AdminCenter owns
			// its label, order, visibility, roles and URL. Never overwrite those values
			// during a frontend request or an administrator cannot deactivate a group.
			return;
		}
		$now = (int) getNowAsTimestamp();
		$db->queryInsert(array(
			'item_type' => 'custom',
			'page_id' => '',
			'custom_key' => $key,
			'custom_url' => $url,
			'label_override' => $label,
			'parent_page_id' => $parent,
			'weight_override' => (string) ((float) $weight),
			'icon_override' => self::normalizeIcon($icon),
			'role_visibility' => self::normalizeRoles($roles),
			'is_hidden' => ((int) $hidden === 1) ? '1' : '0',
			'created_at' => (string) $now,
			'updated_at' => (string) $now
		), self::T_NAV);
	}

	private static function normalizeIcon($icon) {
		$icon = trim(strip_tags((string) $icon));
		if (function_exists('mb_substr')) {
			return mb_substr($icon, 0, 8, 'UTF-8');
		}
		return substr($icon, 0, 32);
	}

	private static function normalizeRoles($roles) {
		$allowed = array('guest', 'user', 'admin');
		$clean = array();
		foreach (explode(',', (string) $roles) as $role) {
			$role = strtolower(trim($role));
			if (in_array($role, $allowed, true) && !in_array($role, $clean, true)) {
				$clean[] = $role;
			}
		}
		return implode(',', $clean);
	}
}

?>
