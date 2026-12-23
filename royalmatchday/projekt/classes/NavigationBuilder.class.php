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
 * Helps building the navigation bar.
 *
 * @author Ingo Hofmann
 */
class NavigationBuilder {

	/**
	 *
	 * @param WebSoccer $website Websoccer instance.
	 * @param I18n $i18n messages context.
	 * @param array $pages array of all pages configurations.
	 * @param string $currentPageId current page ID which will be tagged as active.
	 * @return array Sorted array of NavigationItem entries.
	 */
	public static function getNavigationItems($website, $i18n, $pages, $currentPageId) {

		$items = array();
		$addedItemsCache = array();
		$pageOverrides = array();
		$customItems = array();
		if (class_exists('FrontendNavigationService')) {
			try {
				$db = DbConnection::getInstance();
				FrontendNavigationService::ensureSchema($db);
				if (method_exists('FrontendNavigationService', 'hasRecommendedPreset')
						&& !FrontendNavigationService::hasRecommendedPreset($db)) {
					FrontendNavigationService::applyRecommendedPreset($db, array_keys($pages));
				}
				if (method_exists('FrontendNavigationService', 'ensureDetailPageDefaults')) {
					FrontendNavigationService::ensureDetailPageDefaults($db, array_keys($pages));
				}
				if (method_exists('FrontendNavigationService', 'ensureTaskStructureDefaults')) {
					FrontendNavigationService::ensureTaskStructureDefaults($db, array_keys($pages));
				}
				$pageOverrides = FrontendNavigationService::getPageOverridesMap($db);
				$customItems = FrontendNavigationService::getCustomItems($db);
			} catch (Throwable $e) {
				// keep default navigation if override loading fails
			}
		}

		// Build custom items first (cache by key for possible custom parents). Attach to tree only
		// after standard pages are registered — otherwise parents like "leagues" are missing from cache.
		$customByKey = array();
		foreach ($customItems as $row) {
			$isHidden = ((int) ($row['is_hidden'] ?? 0) === 1);
			if ($isHidden) {
				continue;
			}
			$visibleRoles = array_filter(array_map('trim', explode(',', (string) ($row['role_visibility'] ?? ''))));
			if (count($visibleRoles) && !in_array($website->getUser()->getRole(), $visibleRoles, true)) {
				continue;
			}
			$key = (string) ($row['custom_key'] ?? '');
			if ($key === '') {
				continue;
			}
			$label = trim((string) ($row['label_override'] ?? ''));
			if ($label === '') {
				continue;
			}
			$url = trim((string) ($row['custom_url'] ?? ''));
			if ($url === '') {
				$url = '#';
			}
			$weight = (string) ((isset($row['weight_override']) && strlen((string) $row['weight_override'])) ? $row['weight_override'] : '9999');
			$icon = trim((string) ($row['icon_override'] ?? ''));
			$item = new NavigationItem($key, $label, array(), false, $weight, $url, $icon);
			$customByKey[$key] = array(
				'item' => $item,
				'parent' => trim((string) ($row['parent_page_id'] ?? ''))
			);
			$addedItemsCache[$key] = $item;
		}

		foreach ($pages as $pageId => $pageJson) {
			self::_createItem($items, $addedItemsCache, $pageId, $pageJson, $website, $i18n, $currentPageId, $pages, $pageOverrides);
		}

		// Zweiter Durchlauf: Reihenfolge in $pages kann dazu führen, dass Kinder vor dem Parent verarbeitet werden.
		foreach ($pages as $pageId => $pageJson) {
			if (!isset($addedItemsCache[$pageId])) {
				self::_createItem($items, $addedItemsCache, $pageId, $pageJson, $website, $i18n, $currentPageId, $pages, $pageOverrides);
			}
		}
		self::_finalizeTreeLinks($items, $addedItemsCache, $pages, $pageOverrides);

		foreach ($customByKey as $key => $meta) {
			$item = $meta['item'];
			$parent = $meta['parent'];
			if ($parent !== '' && isset($addedItemsCache[$parent])) {
				$addedItemsCache[$parent]->children[] = $item;
			} else {
				$items[] = $item;
			}
		}

		self::_removeEmptyPlaceholderRoots($items);
		self::_flattenToTwoLevels($items);
		self::_resolveLeaguesMenuDuplicates($items, $addedItemsCache, $website);

		usort($items, array('NavigationBuilder', 'sortByWeight'));

		foreach ($items as $item) {
			self::_sortChildrenRecursive($item);
		}

		return $items;
	}

	/**
	 * „Ligabetrieb“ / „Ligen“: oft gibt es einen Custom-Ordner (URL #) UND die Seite leagues.
	 * Der Custom-Eintrag ohne Kinder blockiert dann den Klick von der Startseite (href #).
	 */
	private static function _resolveLeaguesMenuDuplicates(&$items, &$addedItemsCache, $website) {
		if (!isset($addedItemsCache['leagues'])) {
			return;
		}
		$leaguesLabel = strtolower(trim((string) $addedItemsCache['leagues']->label));
		$leagueAliases = array('ligabetrieb', 'ligen', 'leagues');
		$leaguesInTop = false;
		foreach ($items as $item) {
			if ($item->pageId === 'leagues') {
				$leaguesInTop = true;
				break;
			}
		}

		foreach ($items as $idx => $item) {
			if (strpos($item->pageId, 'custom_') !== 0) {
				continue;
			}
			$url = trim((string) ($item->url ?? ''));
			if ($url !== '' && $url !== '#') {
				continue;
			}
			if (is_array($item->children) && count($item->children) > 0) {
				continue;
			}
			$customLabel = strtolower(trim((string) $item->label));
			$isLeaguesFolder = ($customLabel === $leaguesLabel)
				|| in_array($customLabel, $leagueAliases, true);
			if (!$isLeaguesFolder) {
				continue;
			}
			if ($leaguesInTop) {
				array_splice($items, $idx, 1);
				unset($addedItemsCache[$item->pageId]);
				return self::_resolveLeaguesMenuDuplicates($items, $addedItemsCache, $website);
			}
			$item->url = $website->getInternalUrl('leagues');
		}
	}

	private static function _sortChildrenRecursive($item) {
		if ($item->children === null || !count($item->children)) {
			return;
		}
		usort($item->children, array('NavigationBuilder', 'sortByWeight'));
		foreach ($item->children as $child) {
			self::_sortChildrenRecursive($child);
		}
	}

	/**
	 * The frontend deliberately supports one category level and one link level.
	 * Older module definitions and saved overrides may still contain deeper trees;
	 * promote those descendants into the same main category instead of rendering a
	 * second accordion inside the first.
	 */
	private static function _flattenToTwoLevels(&$items) {
		foreach ($items as $rootItem) {
			if (!is_array($rootItem->children) || !count($rootItem->children)) {
				continue;
			}
			$flat = array();
			$seen = array();
			foreach ($rootItem->children as $child) {
				self::_appendFlatChild($flat, $seen, $child);
			}
			$rootItem->children = $flat;
		}
	}

	private static function _removeEmptyPlaceholderRoots(&$items) {
		$filtered = array();
		foreach ($items as $item) {
			$isCustomFolder = (strpos($item->pageId, 'custom_') === 0 || strpos($item->pageId, 'nav_') === 0)
				&& (trim((string) ($item->url ?? '')) === '' || trim((string) ($item->url ?? '')) === '#');
			if ($isCustomFolder && (!is_array($item->children) || !count($item->children))) {
				continue;
			}
			$filtered[] = $item;
		}
		$items = $filtered;
	}

	private static function _appendFlatChild(&$flat, &$seen, $item) {
		if (!isset($seen[$item->pageId])) {
			$descendants = is_array($item->children) ? $item->children : array();
			$isPlaceholderFolder = count($descendants)
				&& (strpos($item->pageId, 'custom_') === 0 || strpos($item->pageId, 'nav_') === 0)
				&& (trim((string) ($item->url ?? '')) === '' || trim((string) ($item->url ?? '')) === '#');
			$item->children = array();
			$seen[$item->pageId] = true;
			if (!$isPlaceholderFolder) {
				$flat[] = $item;
			}
			foreach ($descendants as $descendant) {
				self::_appendFlatChild($flat, $seen, $descendant);
			}
		}
	}

	private static function _resolveEffectiveParentId($pageId, &$pages, &$pageOverrides) {
		if (!isset($pages[$pageId])) {
			return null;
		}
		$pageConfig = json_decode($pages[$pageId], TRUE);
		if (!is_array($pageConfig)) {
			return null;
		}
		$override = isset($pageOverrides[$pageId]) ? $pageOverrides[$pageId] : null;
		$effectiveParent = (isset($pageConfig['parentItem']) && strlen($pageConfig['parentItem']))
			? $pageConfig['parentItem'] : null;
		if ($override) {
			if ((int) ($override['is_hidden'] ?? 0) === 1) {
				return null;
			}
			if (array_key_exists('parent_page_id', $override) && $override['parent_page_id'] !== null) {
				$parentOverride = trim((string) $override['parent_page_id']);
				$effectiveParent = ($parentOverride !== '') ? $parentOverride : null;
			}
		}
		return $effectiveParent;
	}

	private static function _markParentChainActive(&$addedItemsCache, $pageId, &$pages, &$pageOverrides) {
		$visited = array();
		$parentId = self::_resolveEffectiveParentId($pageId, $pages, $pageOverrides);
		while ($parentId !== null && strlen($parentId) && isset($addedItemsCache[$parentId])) {
			if (isset($visited[$parentId])) {
				break;
			}
			$visited[$parentId] = true;
			$addedItemsCache[$parentId]->isActive = TRUE;
			$parentId = self::_resolveEffectiveParentId($parentId, $pages, $pageOverrides);
		}
	}

	private static function _finalizeTreeLinks(&$items, &$addedItemsCache, &$pages, &$pageOverrides) {
		foreach ($pages as $pageId => $pageJson) {
			if (!isset($addedItemsCache[$pageId])) {
				continue;
			}
			$item = $addedItemsCache[$pageId];
			$parentId = self::_resolveEffectiveParentId($pageId, $pages, $pageOverrides);
			if ($parentId === null || $parentId === '') {
				continue;
			}
			if (!isset($addedItemsCache[$parentId])) {
				continue;
			}
			$parent = $addedItemsCache[$parentId];
			if (!is_array($parent->children)) {
				$parent->children = array();
			}
			$alreadyChild = false;
			foreach ($parent->children as $child) {
				if ($child->pageId === $pageId) {
					$alreadyChild = true;
					break;
				}
			}
			if (!$alreadyChild) {
				$parent->children[] = $item;
			}
			self::_removeTopLevelItem($items, $pageId);
		}
	}

	private static function _removeTopLevelItem(&$items, $pageId) {
		foreach ($items as $index => $rootItem) {
			if ($rootItem->pageId === $pageId) {
				array_splice($items, $index, 1);
				return;
			}
		}
	}

	private static function _createItem(&$items, &$addedItemsCache, $pageId, $pageJson, $website, $i18n, $currentPageId, &$pages, &$pageOverrides) {
		// already created?
		if (isset($addedItemsCache[$pageId])) {
			return;
		}

		$pageConfig = json_decode($pageJson, TRUE);
		$override = isset($pageOverrides[$pageId]) ? $pageOverrides[$pageId] : null;

		// Verbände: immer eigener Hauptpunkt direkt über „Ligen“ (page id leagues).
		// Alte Cache-Versionen können noch parentItem=leagues enthalten — das würde Verbände ins Ligen-Untermenü schieben.
		if ($pageId === 'federations') {
			unset($pageConfig['parentItem']);
			$pageConfig['navweight'] = '2.99';
		}

		// check permissions
		$requiredRoles = explode(',', $pageConfig['role']);
		if (!in_array($website->getUser()->getRole(), $requiredRoles)) {
			return;
		}
		if ($override) {
			$visibleRoles = array_filter(array_map('trim', explode(',', (string) ($override['role_visibility'] ?? ''))));
			if (count($visibleRoles) && !in_array($website->getUser()->getRole(), $visibleRoles, true)) {
				return;
			}
		}

		if ($pageId === 'club-news-edit') {
			$db = DbConnection::getInstance();
			$clubId = (int)$website->getUser()->getClubId($website, $db);
			if (!$clubId || !ClubNewsDataService::userCanManageClub($db, $website, $clubId)) return;
			$pageConfig['navitem'] = 'true';
			if (!$override) $pageConfig['parentItem'] = 'nav_news_media';
		}

		// create parent item first
		$effectiveParent = (isset($pageConfig['parentItem']) && strlen($pageConfig['parentItem'])) ? $pageConfig['parentItem'] : null;
		if ($override) {
			if ((int) ($override['is_hidden'] ?? 0) === 1) {
				return;
			}
			if (array_key_exists('parent_page_id', $override) && $override['parent_page_id'] !== null) {
				$parentOverride = trim((string) $override['parent_page_id']);
				$effectiveParent = ($parentOverride !== '') ? $parentOverride : null;
			}
		}

		if ($effectiveParent !== null && !isset($addedItemsCache[$effectiveParent])) {
			if (isset($pages[$effectiveParent])) {
				self::_createItem($items, $addedItemsCache, $effectiveParent, $pages[$effectiveParent], $website, $i18n, $currentPageId, $pages, $pageOverrides);
			}
		}

		// parent page not in navigation (e.g. disabled by config) — skip this item
		if ($effectiveParent !== null && strlen($effectiveParent)
				&& !isset($addedItemsCache[$effectiveParent])) {
			return;
		}

		$isTransferRoomEntry = ($pageId === 'transfermarket'
				&& $currentPageId === 'transferroom'
				&& getConfig('transferroom_enabled'));
		$isActive = ($currentPageId == $pageId) || $isTransferRoomEntry;

		if ($isActive) {
			self::_markParentChainActive($addedItemsCache, $pageId, $pages, $pageOverrides);
		}

		$isManagedDetailPage = in_array($pageId, array('match'), true);
		if ((!isset($pageConfig['navitem']) || $pageConfig['navitem'] != 'true') && !$isManagedDetailPage) {
			return;
		}

		// dependent on config parameter
		if (isset($pageConfig['navitemOnlyForConfigEnabled']) && !getConfig($pageConfig['navitemOnlyForConfigEnabled'])) {
			return;
		}

		$itemWeight = (isset($pageConfig['navweight']) && strlen($pageConfig['navweight'])) ? $pageConfig['navweight'] : 0;
		$itemLabel = class_exists('NavigationLabelResolver')
			? NavigationLabelResolver::getNavLabel($i18n, $pageId)
			: $i18n->getNavigationLabel($pageId);
		if ($override) {
			$ovLabel = trim((string) ($override['label_override'] ?? ''));
			if ($ovLabel !== '') {
				// Keep existing custom labels, but auto-heal stale english defaults to german live labels.
				if (class_exists('NavigationLabelResolver')) {
					$deLabel = trim((string) NavigationLabelResolver::getNavLabelForLanguage($i18n, $pageId, 'de'));
					$enLabel = trim((string) NavigationLabelResolver::getNavLabelForLanguage($i18n, $pageId, 'en'));
					if ($deLabel !== '' && $enLabel !== '' && strcasecmp($deLabel, $enLabel) !== 0 && strcasecmp($ovLabel, $enLabel) === 0) {
						$itemLabel = $deLabel;
					} else {
						$itemLabel = $ovLabel;
					}
				} else {
					$itemLabel = $ovLabel;
				}
			}
			if (isset($override['weight_override']) && strlen((string) $override['weight_override'])) {
				$itemWeight = (string) $override['weight_override'];
			}
		}

		$itemUrl = ($pageId === 'transfermarket' && getConfig('transferroom_enabled'))
				? $website->getInternalUrl('transferroom')
				: null;
		if ($override && trim((string) ($override['custom_url'] ?? '')) !== '') {
			$itemUrl = trim((string) $override['custom_url']);
		}
		$itemIcon = $override ? trim((string) ($override['icon_override'] ?? '')) : '';
		$item = new NavigationItem($pageId, $itemLabel, array(), $isActive, $itemWeight, $itemUrl, $itemIcon);

		$itemParent = $effectiveParent;

		self::_addToItems($items, $addedItemsCache, $item, $itemWeight, $itemParent);
	}

	private static function _addToItems(&$items, &$addedItemsCache, $item, $itemWeight, $itemParent) {
		$listToAdd = &$items;
		if ($itemParent != null) {
			if (!isset($addedItemsCache[$itemParent]) || !is_array($addedItemsCache[$itemParent]->children)) {
				$addedItemsCache[$itemParent]->children = array();
			}
			$listToAdd = &$addedItemsCache[$itemParent]->children;
		}

		$addedItemsCache[$item->pageId] = $item;
		$listToAdd[] = $item;
	}

	/**
	 *
	 * @param NavigationItem $a navigation item
	 * @param NavigationItem $b another navigation item to compare with a
	 * @return number sort weight
	 */
	static function sortByWeight($a, $b) {
		return (float) $a->weight <=> (float) $b->weight;
	}

}

?>
