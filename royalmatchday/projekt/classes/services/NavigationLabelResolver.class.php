<?php

/**
 * Löst Menü-Bezeichnungen ({pageId}_navlabel) unabhängig von der aktuellen UI-Sprache auf,
 * damit die linke Navigation z. B. deutsch bleibt, auch wenn Nutzer/Browser englische Texte wählen.
 */
class NavigationLabelResolver {

	private static $_cache = array();
	private static $_deFallbackMap = array(
		'office' => 'Büro',
		'myteam' => 'Mein Team',
		'myschedule' => 'Spielplan',
		'injury-list' => 'Verletztenliste',
		'stadiumenvironment' => 'Infrastruktur',
		'stockmarket' => 'Aktienmarkt',
		'support-tickets' => 'Support Tickets',
		'club-relations' => 'Vereinsbeziehungen',
		'fan-ecosystem' => 'Fan-Ökosystem',
		'fanforum' => 'Fanforum',
		'newsmagazin' => 'Newsmagazin',
		'cancellation' => 'Kündigung',
		'transfermarket' => 'Transfers',
		'transferoffers' => 'Transferangebote',
		'player-auctions' => 'Transferauktionen',
		'youthteam' => 'Jugendteam',
		'youth-scouting' => 'Jugendscouting',
		'youth-camp' => 'Jugendcamp',
		'youth-matchrequests' => 'Jugendspiele-Anfragen',
		'youth-matches' => 'Jugendspiele',
		'youth-leagues-overview' => 'Jugendligen',
		'youth-marketplace' => 'Jugendmarktplatz',
		'federation-funds' => 'Verbandskasse',
		'sport-court' => 'Sportgericht',
		'sport-court-judgments' => 'Sportgerichtsurteile',
		'results' => 'Ergebnisse und Spielplan',
		'topstrikers' => 'Topstriker',
		'halloffame' => 'Hall of Fame',
		'datacenter' => 'Datencenter',
		'managerworld' => 'Managerwelt',
		'club-world-ranking' => 'Vereins-Weltrangliste',
		'club-country-ranking' => 'Vereins-Landesrangliste',
		'social-feed' => 'Social Feed',
		'teamoftheday' => 'Elf des Tages',
		'todaysmatches' => 'Heutige Spiele',
		'topscorers' => 'Top-Scorer',
		'club-news-edit' => 'Vereinsnews',
		'referees-directory' => 'Schiedsrichterverzeichnis',
		'playerssearch' => 'Spielersuche',
		'alltimetable' => 'Ewige Tabelle',
		'nationalcup' => 'Nationaler Pokal',
		'international_competitions' => 'Internationaler Wettbewerb',
		'champions-league' => 'Champions League',
		'europa-league' => 'Europa League',
		'conference-league' => 'Conference League',
		'super-cup' => 'Super Cup',
		'nationalteam' => 'Nationalmannschaft',
		'nominate-national-players' => 'Nationalspieler nominieren',
		'nationalmatches' => 'Nationalspiele',
		'fifa-world-ranking' => 'FIFA-Weltrangliste',
		'nationalteam-tournaments' => 'Nationalteam-Turniere',
		'nationalteam-u19' => 'Nationalteam U19',
		'freeclubs' => 'Freie Vereine'
	);

	/**
	 * Navigations-Label für eine Seiten-ID (ohne DB-Override für Menü-Verwaltung).
	 *
	 * @param I18n $i18n aktuelle Instanz (Fallback)
	 * @param string $pageId Seiten-ID
	 * @return string
	 */
	public static function getNavLabel(I18n $i18n, $pageId) {
		$pageId = trim((string) $pageId);
		if ($pageId === '') {
			return '';
		}
		if ($pageId==='today-in-ftg') return 'Royal Football Index';
		if ($pageId==='datacenter') return 'RMD Data Hub';
		$key = $pageId . PAGE_NAV_LABEL_SUFFIX;

		$lang = self::resolvePreferredNavLanguage();
		$text = self::getMessageFromCacheLanguage($lang, $key);
		if ($text !== null && $text !== '') {
			return $text;
		}

		$fallback = trim((string) $i18n->getNavigationLabel($pageId));
		if (isset(self::$_deFallbackMap[$pageId]) && self::resolvePreferredNavLanguage() === 'de') {
			$fallbackLower = strtolower($fallback);
			if ($fallback === '' || strpos($fallback, '???') === 0 || $fallbackLower === strtolower(str_replace('-', ' ', $pageId)) || $fallbackLower === strtolower(str_replace('_', ' ', $pageId))) {
				return self::$_deFallbackMap[$pageId];
			}
		}
		if ($fallback !== '' && strpos($fallback, '???') !== 0) {
			return $fallback;
		}

		$parts = array_map('trim', explode(',', getConfig('supported_languages')));
		$first = isset($parts[0]) ? strtolower(substr($parts[0], 0, 2)) : 'de';
		if ($first !== $lang) {
			$t2 = self::getMessageFromCacheLanguage($first, $key);
			if ($t2 !== null && $t2 !== '') {
				return $t2;
			}
		}
		if ($lang !== 'de' && $first !== 'de') {
			$t3 = self::getMessageFromCacheLanguage('de', $key);
			if ($t3 !== null && $t3 !== '') {
				return $t3;
			}
		}
		return $fallback;
	}

	/**
	 * Navigations-Label gezielt für eine Sprache laden (z. B. 'de' oder 'en').
	 */
	public static function getNavLabelForLanguage(I18n $i18n, $pageId, $lang) {
		$pageId = trim((string) $pageId);
		if ($pageId === '') {
			return '';
		}
		if ($pageId==='today-in-ftg') return 'Royal Football Index';
		if ($pageId==='datacenter') return 'RMD Data Hub';
		$key = $pageId . PAGE_NAV_LABEL_SUFFIX;
		$text = self::getMessageFromCacheLanguage($lang, $key);
		if ($text !== null && $text !== '') {
			return $text;
		}
		$fallback = trim((string) $i18n->getNavigationLabel($pageId));
		if (strtolower(substr((string) $lang, 0, 2)) === 'de' && isset(self::$_deFallbackMap[$pageId])) {
			$fallbackLower = strtolower($fallback);
			if ($fallback === '' || strpos($fallback, '???') === 0 || $fallbackLower === strtolower(str_replace('-', ' ', $pageId)) || $fallbackLower === strtolower(str_replace('_', ' ', $pageId))) {
				return self::$_deFallbackMap[$pageId];
			}
		}
		return ($fallback !== '' && strpos($fallback, '???') !== 0) ? $fallback : '';
	}

	private static function resolvePreferredNavLanguage() {
		$forced = '';
		if (function_exists('getConfig')) {
			$forced = trim((string) getConfig('navigation_label_language', ''));
		}
		if ($forced !== '') {
			return strtolower(substr($forced, 0, 2));
		}
		$parts = array_map('trim', explode(',', getConfig('supported_languages')));
		$hasDe = false;
		foreach ($parts as $p) {
			if (strtolower(substr((string) $p, 0, 2)) === 'de') {
				$hasDe = true;
				break;
			}
		}
		if ($hasDe) {
			return 'de';
		}
		return isset($parts[0]) ? strtolower(substr($parts[0], 0, 2)) : 'de';
	}

	/**
	 * @param string $lang z. B. de
	 * @param string $key Message-Key
	 * @return string|null
	 */
	private static function getMessageFromCacheLanguage($lang, $key) {
		$lang = strtolower(substr((string) $lang, 0, 2));
		if (!preg_match('/^[a-z]{2}$/', $lang)) {
			$lang = 'de';
		}
		if (!isset(self::$_cache[$lang])) {
			self::$_cache[$lang] = array();
			$file = defined('CONFIGCACHE_MESSAGES') ? sprintf(CONFIGCACHE_MESSAGES, $lang) : '';
			if ($file !== '' && is_file($file)) {
				global $msg;
				$saved = $msg;
				try {
					$msg = array();
					include $file;
					self::$_cache[$lang] = is_array($msg) ? $msg : array();
				} finally {
					$msg = $saved;
				}
			}
		}
		if (!isset(self::$_cache[$lang][$key])) {
			return null;
		}
		$out = stripslashes((string) self::$_cache[$lang][$key]);
		return ($out !== '') ? $out : null;
	}
}

?>
