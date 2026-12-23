<?php
class HomeNewsBottomModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return true;
	}

	public function getTemplateParameters() {
		if (class_exists('HallOfFameService')) {
			HallOfFameService::migrateLegacyPublicAwardNews($this->_websoccer, $this->_db);
		}
		$topnews = array();
		$leagueNewsHomeItems = array();
		$clubNewsHomeItems = array();

		$result = $this->_db->querySelect('N.id, N.titel, N.datum', 'news N', 'N.status = 1'
			.FmtvService::drawNewsVisibilitySql($this->_db,'N').' ORDER BY N.datum DESC', array(), 6);
		while ($article = $result->fetch_array()) {
			$title = (string) $article['titel'];
			$topnews[] = array(
				'id' => $article['id'],
				'title' => $title,
				'date' => getFormattedDate($article['datum']),
				'badge' => self::_inferNewsBadge($title),
			);
		}
		$result->free();

		if (class_exists('LeagueNewsDataService')) {
			LeagueNewsDataService::ensureSchema($this->_db);
			$items = LeagueNewsDataService::getLatestForHomeWithLogos($this->_db, 6);
			foreach ($items as &$row) {
				$ts = (int) ($row['created_at'] ?? 0);
				$row['meta_date'] = date('d.m.Y', $ts);
				$row['meta_time'] = date('H:i', $ts);
				$row['logo_url'] = self::_competitionLogoUrl($row);
				$row['type_key'] = self::_leagueNewsTypeKey($row);
				$row['type_label'] = self::_leagueNewsTypeLabel($row['type_key']);
			}
			unset($row);
			$leagueNewsHomeItems = $items;
		}

		if (class_exists('ClubNewsDataService')) {
			ClubNewsDataService::ensureSchema($this->_db);
			$clubNewsHomeItems = ClubNewsDataService::getLatestForHome($this->_websoccer, $this->_db, 6);
			foreach ($clubNewsHomeItems as &$cn) {
				$ts = (int) ($cn['created_at'] ?? 0);
				$cn['meta_date'] = date('d.m.', $ts);
				$cn['meta_time'] = date('H:i', $ts);
			}
			unset($cn);
			if (class_exists('LeagueNewsDataService')) {
				$clubNewsHomeItems = LeagueNewsDataService::utf8SafeForView($clubNewsHomeItems);
			}
		}

		return array(
			'topnews' => $topnews,
			'leagueNewsHomeItems' => $leagueNewsHomeItems,
			'clubNewsHomeItems' => $clubNewsHomeItems,
		);
	}

	/**
	 * @param string $title
	 * @return string
	 */
	private static function _inferNewsBadge($title) {
		$t = function_exists('mb_strtolower') ? mb_strtolower((string) $title, 'UTF-8') : strtolower((string) $title);
		if (preg_match('/wartung|wichtig|kritisch|dringend|achtung|sicherheit/', $t)) {
			return 'important';
		}
		if (preg_match('/update|neu|feature|regel|saison|patch|version/', $t)) {
			return 'update';
		}
		return 'info';
	}

	/**
	 * @param array<string,mixed> $row
	 * @return string
	 */
	private static function _competitionLogoUrl(array $row) {
		$ctx = rtrim((string) getConfig('context_root'), '/');
		$logo = trim((string) ($row['league_logo'] ?? ''));
		if (strlen($logo)) {
			return $ctx . '/uploads/league/' . $logo;
		}
		$cup = trim((string) ($row['cup_logo'] ?? ''));
		if (strlen($cup)) {
			return $ctx . '/uploads/cup/' . $cup;
		}
		return '';
	}

	private static function _leagueNewsTypeKey(array $row) {
		$category = (string) ($row['category'] ?? '');
		$title = function_exists('mb_strtolower')
			? mb_strtolower((string) ($row['title'] ?? ''), 'UTF-8')
			: strtolower((string) ($row['title'] ?? ''));
		if (strpos($title, 'hall of fame') !== false) {
			return 'hall';
		}
		if ($category === 'spieltag_vorschau') {
			return 'preview';
		}
		if ($category === 'spieltag_bericht') {
			return 'review';
		}
		return 'info';
	}

	private static function _leagueNewsTypeLabel($key) {
		switch ((string) $key) {
			case 'preview': return 'Vorbericht';
			case 'review': return 'Nachbericht';
			case 'hall': return 'Hall of Fame';
			default: return 'Liga-Info';
		}
	}
}
