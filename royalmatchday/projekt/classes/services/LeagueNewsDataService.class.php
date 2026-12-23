<?php
/**
 * Offizielle Liga-News (redaktionell, Ligaleiter).
 */
class LeagueNewsDataService {

	const TABLE_NEWS = 'league_news';
	const TABLE_BLOCK = 'league_news_block';

	const CAT_SPIELTAG_VORSCHAU = 'spieltag_vorschau';
	const CAT_SPIELTAG_BERICHT = 'spieltag_bericht';
	const CAT_TRANSFER_ANALYSE = 'transfer_analyse';
	const CAT_SAISON_ANALYSE = 'saison_analyse';
	const CAT_SONDER = 'sonder';

	const BLK_TEXT = 'text';
	const BLK_HERO_IMAGE = 'hero_image';
	const BLK_TEAM_ROW = 'team_row';
	const BLK_MATCH = 'match_highlight';
	const BLK_LIST = 'list';
	const BLK_DIVIDER = 'divider';
	const HERO_UPLOAD_SUBDIR = 'league_news';
	const HERO_UPLOAD_MAX_BYTES = 5242880;

    public static function editToken(): string {
        return $_SESSION['rmd_league_news_token']??=bin2hex(random_bytes(24));
    }

    public static function requireEditToken(): void {
        $token=$_POST['league_news_csrf']??null;
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !is_string($token) || !hash_equals(self::editToken(),$token)) {
            throw new DomainException('Bitte das Formular erneut öffnen. Die Sicherheitsbestätigung ist ungültig.');
        }
    }

	/**
	 * Spiele für Match-Picker im Editor (aktuelle oder letzte Saison der Liga).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getMatchesForLeaguePicker(DbConnection $db, $ligaId, $limit = 600, int $seasonId=0) {
		$ligaId = (int) $ligaId;
		$limit = max(20, min(600, (int) $limit));
		if ($ligaId < 1) {
			return array();
		}

		$seasonId = $seasonId?:self::_pickSeasonIdForLeague($db, $ligaId);
		if ($seasonId < 1) {
			return array();
		}

		$from = 'spiel AS M INNER JOIN verein AS HOME ON M.home_verein = HOME.id INNER JOIN verein AS GUEST ON M.gast_verein = GUEST.id';
		$cols = array(
			'M.id' => 'match_id',
			'M.home_verein' => 'home_club_id',
			'M.gast_verein' => 'guest_club_id',
			'M.spieltag' => 'matchday',
            'M.spieltyp'=>'spieltyp','M.pokalname'=>'pokalname','M.pokalrunde'=>'pokalrunde','M.pokalgruppe'=>'pokalgruppe',
			'M.datum' => 'match_date',
			'M.berechnet' => 'berechnet',
			'M.home_tore' => 'home_goals',
			'M.gast_tore' => 'guest_goals',
			'HOME.name' => 'home_name',
			'GUEST.name' => 'guest_name',
		);
		$r = $db->querySelect(
			$cols,
			$from,
			"M.spieltyp IN ('Ligaspiel','Pokalspiel') AND M.saison_id = %d AND M.liga_id = %d ORDER BY M.spieltag ASC,M.datum ASC,M.id ASC",
			[$seasonId,$ligaId],
			$limit
		);
		$rows = array();
		while ($row = $r->fetch_array()) {
			$rows[] = $row;
		}
		$r->free();
		return $rows;
	}

	private static function _pickSeasonIdForLeague(DbConnection $db, $ligaId) {
		$ligaId = (int) $ligaId;
		if ($ligaId < 1) {
			return 0;
		}
		// Prefer a season that actually contains league matches.
		$r = $db->querySelect(
			'S.id AS id',
			'saison AS S INNER JOIN spiel AS M ON M.saison_id = S.id',
			"S.liga_id = %d AND M.spieltyp = 'Ligaspiel' GROUP BY S.id ORDER BY S.beendet ASC, S.id DESC",
			$ligaId,
			1
		);
		$row = $r->fetch_array();
		$r->free();
		if ($row) {
			return (int) $row['id'];
		}
		// Fallback: newest season for this league.
		$r = $db->querySelect('id', 'saison', "liga_id = %d ORDER BY beendet ASC, id DESC", $ligaId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? (int) $row['id'] : 0;
	}

	/**
	 * JSON für <script type="application/json">: vermeidet Abbruch durch </script>, fehlerhafte UTF-8-Zeichen u. ä.
	 */
	/**
	 * JSON für DB-Spalte content_json (NOT NULL) — immer gültiger String, kein false/NULL durch DEFAULT.
	 */
	/**
	 * Ungültige UTF-8-Sequenzen entfernen (Twig |e wirft sonst u. U. Runtime-Fehler → HTTP 500).
	 *
	 * @param mixed $value
	 * @return mixed
	 */
	public static function utf8SafeForView($value) {
		if (is_string($value)) {
			if ($value === '') {
				return $value;
			}
			if (function_exists('iconv')) {
				$clean = @iconv('UTF-8', 'UTF-8//IGNORE', $value);
				return ($clean !== false) ? $clean : '';
			}
			return $value;
		}
		if (is_array($value)) {
			foreach ($value as $k => $v) {
				$value[$k] = self::utf8SafeForView($v);
			}
		}
		return $value;
	}

	public static function encodeJsonForDbColumn($value) {
		$flags = JSON_UNESCAPED_UNICODE;
		if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
			$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
		}
		$json = @json_encode($value, $flags);
		if ($json !== FALSE && strlen($json)) {
			return $json;
		}
		if (defined('JSON_INVALID_UTF8_IGNORE')) {
			$json = @json_encode($value, $flags | JSON_INVALID_UTF8_IGNORE);
			if ($json !== FALSE && strlen($json)) {
				return $json;
			}
		}
		return is_array($value) ? '[]' : '{}';
	}

	public static function jsonEncodeForInlineScript($data) {
		$flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
			$flags |= JSON_INVALID_UTF8_SUBSTITUTE;
		} elseif (defined('JSON_INVALID_UTF8_IGNORE')) {
			$flags |= JSON_INVALID_UTF8_IGNORE;
		}
		$json = @json_encode($data, $flags);
		if ($json !== FALSE && strlen($json)) {
			return $json;
		}
		if (defined('JSON_INVALID_UTF8_IGNORE')) {
			$json = @json_encode($data, $flags | JSON_INVALID_UTF8_IGNORE);
			if ($json !== FALSE && strlen($json)) {
				return $json;
			}
		}
		return is_array($data) ? '[]' : '{}';
	}

	public static function pullFlashMessage(WebSoccer $websoccer) {
		if (!isset($_SESSION['league_news_flash']) || !is_array($_SESSION['league_news_flash'])) {
			return;
		}
		$f = $_SESSION['league_news_flash'];
		unset($_SESSION['league_news_flash']);
		// Literalwerte: MESSAGE_TYPE_* stehen nur in FrontMessage.class.php — vor Autoload der Klasse oft noch undefiniert (PHP 8 → Fatal).
		$type = isset($f['type']) ? (string) $f['type'] : 'success';
		if ($type !== 'info' && $type !== 'success' && $type !== 'warning' && $type !== 'error') {
			$type = 'success';
		}
		$title = isset($f['title']) ? (string) $f['title'] : '';
		$message = isset($f['message']) ? (string) $f['message'] : '';
		$websoccer->addFrontMessage(new FrontMessage($type, $title, $message));
	}

	/**
	 * Tabellen + Spalte liga.league_leader_user_id.
	 */
	public static function ensureSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_NEWS . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`liga_id` smallint(5) NOT NULL,
				`title` varchar(255) NOT NULL,
				`author_user_id` int(10) NOT NULL,
				`category` varchar(40) NOT NULL DEFAULT \'sonder\',
				`matchday_phase` varchar(120) DEFAULT NULL,
				`created_at` int(11) NOT NULL,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				`published` tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				KEY `idx_ln_liga_created` (`liga_id`,`published`,`created_at`),
				KEY `idx_ln_created` (`published`,`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_BLOCK . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`news_id` int(10) NOT NULL,
				`sort_order` smallint(5) NOT NULL DEFAULT 0,
				`block_type` varchar(32) NOT NULL,
				`content_json` mediumtext NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_lnb_news` (`news_id`,`sort_order`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
		);

		$res = @$db->connection->query("SHOW COLUMNS FROM `liga` LIKE 'league_leader_user_id'");
		if ($res && $res->num_rows < 1) {
			@$db->connection->query('ALTER TABLE `liga` ADD COLUMN `league_leader_user_id` INT(10) NULL DEFAULT NULL');
		}
		if ($res) {
			$res->free();
		}

		$resCup = @$db->connection->query('SHOW COLUMNS FROM `' . self::TABLE_NEWS . "` LIKE 'cup_pokalname'");
		if ($resCup && $resCup->num_rows < 1) {
			@$db->connection->query(
				'ALTER TABLE `' . self::TABLE_NEWS . "` ADD COLUMN `cup_pokalname` varchar(120) NOT NULL DEFAULT '' AFTER `published`"
			);
		}
		if ($resCup) {
			$resCup->free();
		}
	}

	public static function getCategoryKeys() {
		return array(
			self::CAT_SPIELTAG_VORSCHAU,
			self::CAT_SPIELTAG_BERICHT,
			self::CAT_TRANSFER_ANALYSE,
			self::CAT_SAISON_ANALYSE,
			self::CAT_SONDER,
		);
	}

	public static function userIsLeagueLeader(DbConnection $db, $userId, $ligaId) {
		if ((int) $userId < 1 || (int) $ligaId < 1) {
			return FALSE;
		}
        if (RmdMatchdayTask::ready($db)) return in_array((int)$userId,array_map('intval',array_column(RmdMatchdayTask::editors($db,(int)$ligaId,time()),'user_id')),true);
        $r = $db->querySelect('league_leader_user_id', 'liga', 'id = %d', (int) $ligaId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row && (int) ($row['league_leader_user_id'] ?? 0) === (int) $userId;
	}

	/**
	 * Ligen, für die der User Ligaleiter ist.
	 *
	 * @return array<int,array{id:int,name:string,kurz:string}>
	 */
	public static function getLedLeaguesForUser(DbConnection $db, $userId) {
		$out = array();
		if ((int) $userId < 1) {
			return $out;
		}
        if (RmdMatchdayTask::ready($db)) return RmdSpotlightService::query($db,"SELECT DISTINCT L.id,L.name,L.kurz FROM liga L JOIN rmd_team_assignment A ON A.league_id=L.id JOIN user U ON U.id=A.user_id AND U.status='1' WHERE A.user_id=? AND A.team_role='league_editor' AND (A.country='' OR A.country=L.land) AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?) AND A.revoked_at=0 AND COALESCE(NULLIF(L.visibility_mode,''),'active')='active' ORDER BY L.name",[(int)$userId,time(),time()]);
        if (self::isManualLeagueSelectionModeEnabled() && self::userLeadsAnyLeague($db, (int) $userId)) {
			$rAll = $db->querySelect('id, name, kurz', 'liga', '1 ORDER BY name ASC');
			while ($row = $rAll->fetch_array()) {
				$out[] = array(
					'id' => (int) $row['id'],
					'name' => (string) $row['name'],
					'kurz' => (string) ($row['kurz'] ?? ''),
				);
			}
			$rAll->free();
			return $out;
		}
		$r = $db->querySelect('id, name, kurz', 'liga', 'league_leader_user_id = %d ORDER BY name ASC', (int) $userId);
		while ($row = $r->fetch_array()) {
			$out[] = array(
				'id' => (int) $row['id'],
				'name' => (string) $row['name'],
				'kurz' => (string) ($row['kurz'] ?? ''),
			);
		}
		$r->free();
		return $out;
	}

	public static function userCanEditNews(DbConnection $db, WebSoccer $websoccer, array $newsRow) {
		if ($websoccer->getUser()->isAdmin()) {
			return TRUE;
		}
		$uid = (int) $websoccer->getUser()->id;
		if ($uid < 1) {
			return FALSE;
		}
		$ligaId = isset($newsRow['liga_id']) ? (int) $newsRow['liga_id'] : 0;
		return self::userIsLeagueLeader($db, $uid, $ligaId);
	}

	public static function userCanManageLeague(DbConnection $db, WebSoccer $websoccer, $ligaId) {
		if ($websoccer->getUser()->isAdmin()) {
			return TRUE;
		}
		$uid = (int) $websoccer->getUser()->id;
		$lid = (int) $ligaId;
		if (self::userIsLeagueLeader($db, $uid, $lid)) {
			return TRUE;
		}
        if (RmdMatchdayTask::ready($db)) return false;
		// Optional "manual league editor" mode:
		// if enabled and user is league leader in any league, he may publish for other leagues as well.
		if (self::isManualLeagueSelectionModeEnabled() && self::userLeadsAnyLeague($db, $uid)) {
			return TRUE;
		}
		return FALSE;
	}

	private static function userLeadsAnyLeague(DbConnection $db, $userId) {
		$uid = (int) $userId;
		if ($uid < 1) {
			return FALSE;
		}
		$r = $db->querySelect('id', 'liga', 'league_leader_user_id = %d', $uid, 1);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	private static function isManualLeagueSelectionModeEnabled() {
		// Default enabled to support manually managed league-leader workflows.
		return ((int) getConfig('league_news_manual_league_selection_mode', 1) === 1);
	}

	public static function getNewsById(DbConnection $db, $newsId) {
		$r = $db->querySelect('*', self::TABLE_NEWS, 'id = %d AND published = 1', (int) $newsId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : NULL;
	}

	public static function getNewsByIdIncludingUnpublished(DbConnection $db, $newsId) {
		$r = $db->querySelect('*', self::TABLE_NEWS, 'id = %d', (int) $newsId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : NULL;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getBlocksForNews(DbConnection $db, $newsId) {
		$out = array();
		$r = $db->querySelect('*', self::TABLE_BLOCK, 'news_id = %d ORDER BY sort_order ASC, id ASC', (int) $newsId);
		while ($row = $r->fetch_array()) {
			$out[] = $row;
		}
		$r->free();
		return $out;
	}

	public static function deleteNews(DbConnection $db, $newsId) {
		$heroImage = self::getHeroImageFilename($db, $newsId);
		$db->queryDelete(self::TABLE_BLOCK, 'news_id = %d', (int) $newsId);
		$db->queryDelete(self::TABLE_NEWS, 'id = %d', (int) $newsId);
		if ($heroImage !== '') {
			self::deleteHeroImageFile($heroImage);
		}
	}

	/**
	 * Letzte News systemweit (Startseite).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getLatestForHome(DbConnection $db, $limit = 10) {
		$limit = max(1, min(30, (int) $limit));
		$from = self::TABLE_NEWS . ' AS N';
		$from .= ' INNER JOIN liga AS L ON L.id = N.liga_id';
		$from .= ' INNER JOIN `user` AS U ON U.id = N.author_user_id';
		$cols = array(
			'N.id' => 'id',
			'N.title' => 'title',
			'N.category' => 'category',
			'N.matchday_phase' => 'matchday_phase',
			'N.cup_pokalname' => 'cup_pokalname',
			'N.created_at' => 'created_at',
			'L.name' => 'league_name',
			'L.kurz' => 'league_kurz',
			'L.id' => 'liga_id',
			'U.nick' => 'author_nick',
		);
		$where = "N.published = 1 AND N.created_at<=" . time() . " AND (L.visibility_mode IS NULL OR L.visibility_mode = '' OR L.visibility_mode = 'active') AND "
            .LeagueVisibilityService::nationalCupVisibilitySql($db,'N.cup_pokalname').' ORDER BY N.created_at DESC,N.id DESC';
		$r = $db->querySelect($cols, $from, $where, array(), $limit);
		$rows = array();
		while ($row = $r->fetch_array()) {
			$rows[] = $row;
		}
		$r->free();
		return $rows;
	}

	/**
	 * Startseite: Liga-News inkl. Wettbewerbslogo.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getLatestForHomeWithLogos(DbConnection $db, $limit = 10, bool $officialOnly = false) {
		$limit = $limit > 0 ? min(30, (int)$limit) : null;
		$from = self::TABLE_NEWS . ' AS N';
		$from .= ' INNER JOIN liga AS L ON L.id = N.liga_id';
		$from .= ' INNER JOIN `user` AS U ON U.id = N.author_user_id';
		$from .= " LEFT JOIN cup AS C ON C.id = (SELECT MIN(C2.id) FROM cup AS C2 WHERE C2.name = NULLIF(N.cup_pokalname,''))";
		$cols = array(
			'N.id' => 'id',
			'N.title' => 'title',
			'N.category' => 'category',
            'N.matchday_phase'=>'matchday_phase',
			'N.cup_pokalname' => 'cup_pokalname',
			'N.created_at' => 'created_at',
			'L.name' => 'league_name',
			'L.id' => 'liga_id',
			'L.land' => 'league_country',
			'L.kurz' => 'league_kurz',
			'L.logo' => 'league_logo',
			'C.logo' => 'cup_logo',
		);
		$condition = $officialOnly
			? " AND (N.category IN ('".self::CAT_SPIELTAG_VORSCHAU."','".self::CAT_SPIELTAG_BERICHT."') OR (N.category='" . self::CAT_SONDER . "'" . (self::hasEditorialOrigin($db) ? " AND N.editorial_origin='manual'" : " AND COALESCE(N.matchday_phase,'') NOT LIKE 'hof|%'")."))"
			: "";
		$where = "N.published = 1 AND N.created_at<=" . time() . " AND (L.visibility_mode IS NULL OR L.visibility_mode = '' OR L.visibility_mode = 'active')"
            . " AND ".LeagueVisibilityService::nationalCupVisibilitySql($db,'N.cup_pokalname')
            . " AND (COALESCE(N.cup_pokalname,'')='' OR N.category NOT IN ('".self::CAT_SPIELTAG_VORSCHAU."','".self::CAT_SPIELTAG_BERICHT."')
                OR NOT EXISTS (SELECT 1 FROM league_news_block B JOIN spiel M ON M.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(B.content_json,'$.spiel_id')) AS UNSIGNED)
                    WHERE B.news_id=N.id AND B.block_type='match_highlight')
                OR EXISTS (SELECT 1 FROM league_news_block B JOIN spiel M ON M.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(B.content_json,'$.spiel_id')) AS UNSIGNED)
                    LEFT JOIN verein H ON H.id=M.home_verein LEFT JOIN liga HL ON HL.id=H.liga_id
                    LEFT JOIN verein G ON G.id=M.gast_verein LEFT JOIN liga GL ON GL.id=G.liga_id
                    WHERE B.news_id=N.id AND B.block_type='match_highlight'
                    AND (COALESCE(NULLIF(HL.visibility_mode,''),'active')='active' OR COALESCE(NULLIF(GL.visibility_mode,''),'active')='active')))"
			. $condition . " ORDER BY N.created_at DESC,N.id DESC";
		$r = $db->querySelect($cols, $from, $where, array(), $limit);
		$rows = array();
		while ($row = $r->fetch_array()) {
			$rows[] = $row;
		}
		$r->free();
		return $rows;
	}

	private static function hasEditorialOrigin(DbConnection $db): bool {
		return (bool)$db->queryRows("SHOW COLUMNS FROM league_news LIKE 'editorial_origin'");
	}

	public static function getClubPictureUrl(WebSoccer $websoccer, $bildFile) {
		$f = trim((string) $bildFile);
		if (!strlen($f)) {
			return '';
		}
		return rtrim((string) $websoccer->getConfig('context_root'), '/') . '/uploads/club/' . $f;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getNewsForLeague(DbConnection $db, $ligaId, $limit = 40, $offset = 0, $filter = '') {
		$limit = max(1, min(100, (int) $limit));
		$offset = max(0, (int) $offset);
		$from = self::TABLE_NEWS . ' AS N';
		$from .= ' INNER JOIN `user` AS U ON U.id = N.author_user_id';
		$cols = array(
			'N.id' => 'id',
			'N.title' => 'title',
			'N.category' => 'category',
			'N.matchday_phase' => 'matchday_phase',
			'N.cup_pokalname' => 'cup_pokalname',
			'N.created_at' => 'created_at',
			'U.nick' => 'author_nick',
		);
		$filter = trim((string) $filter);
		$where = 'N.liga_id = %d AND N.published = 1 AND '.LeagueVisibilityService::nationalCupVisibilitySql($db,'N.cup_pokalname');
		if ($filter === 'bericht') {
			$where .= " AND N.category = '" . self::CAT_SPIELTAG_BERICHT . "' AND N.cup_pokalname = ''";
		} elseif ($filter === 'vorschau') {
			$where .= " AND N.category = '" . self::CAT_SPIELTAG_VORSCHAU . "' AND N.cup_pokalname = ''";
		} elseif ($filter === 'tabelle') {
			$where .= " AND N.category IN ('" . self::CAT_SAISON_ANALYSE . "','" . self::CAT_TRANSFER_ANALYSE . "') AND N.cup_pokalname = ''";
		} elseif ($filter === 'pokal') {
			$where .= " AND N.cup_pokalname <> ''";
		}
		$where .= ' ORDER BY N.created_at DESC LIMIT ' . $offset . ', ' . $limit;
		$r = $db->querySelect($cols, $from, $where, (int) $ligaId);
		$rows = array();
		while ($row = $r->fetch_array()) {
			$rows[] = $row;
		}
		$r->free();
		return $rows;
	}

	/**
	 * Vereine für Logo-Auswahl (Editor).
	 *
	 * @return array<int,array{id:int,name:string,bild:string,logo_url:string}>
	 */
	public static function getClubsForPicker(WebSoccer $websoccer, DbConnection $db, $max = 600) {
		$max = max(50, min(2000, (int) $max));
		$cols = array('id' => 'id', 'name' => 'name', 'bild' => 'bild', 'liga_id' => 'liga_id');
		$r = $db->querySelect($cols, 'verein', 'status = 1 AND nationalteam = \'0\' ORDER BY name ASC', array(), $max);
		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = array(
				'id' => (int) $row['id'],
				'name' => (string) $row['name'],
				'bild' => (string) ($row['bild'] ?? ''),
				'liga_id' => (int) ($row['liga_id'] ?? 0),
				'logo_url' => self::getClubPictureUrl($websoccer, $row['bild'] ?? ''),
			);
		}
		$r->free();
		return $out;
	}

	/**
	 * @param array<int,array{type:string,content:array<string,mixed>}> $blocks
	 * @return int news id
	 */
	public static function saveNewsWithBlocks(DbConnection $db, WebSoccer $websoccer, $ligaId, $newsId, $title, $category, $matchdayPhase, array $blocks, $heroFile = NULL, $existingHero = '', $removeHero = FALSE, bool $publish = true) {
		self::ensureSchema($db);
		$ligaId = (int) $ligaId;
		$newsId = (int) $newsId;
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		if ($uid < 1) {
			throw new Exception('invalid user');
		}
		if (!self::userCanManageLeague($db, $websoccer, $ligaId)) {
			throw new Exception(getMessage('error_access_denied'));
		}
		$title = trim((string) $title);
		if (strlen($title) < 2) {
			throw new Exception(getMessage('validation_error_required'));
		}
		if (strlen($title) > 255) {
			$title = substr($title, 0, 255);
		}
		$category = trim((string) $category);
		if (!in_array($category, self::getCategoryKeys(), TRUE)) {
			$category = self::CAT_SONDER;
		}
		$matchdayPhase = trim((string) $matchdayPhase);
		if (strlen($matchdayPhase) > 120) {
			$matchdayPhase = substr($matchdayPhase, 0, 120);
		}
        $validated=[];
        foreach ($blocks as $block) {
            $type=(string)($block['type']??'');$content=(array)($block['content']??[]);
            if ($type===self::BLK_MATCH && !empty($content['spiel_id']) && !self::matchIsAllowedForCategory($db,(int)$content['spiel_id'],$ligaId,$category)) {
                throw new DomainException('Die gewählte Begegnung gehört nicht zur freigegebenen Liga und Berichtsart.');
            }
            if (self::normalizeBlockContent($type,$content)!==null) $validated[]=$block;
        }
        if (!$validated) throw new DomainException('Bitte mindestens einen gültigen Inhaltsblock hinzufügen.');
        $cupName='';
        if (MatchdayReport::isMatchday($category)) {
            $fixtureIds=[];
            foreach ($validated as $block) if ($block['type']===self::BLK_MATCH && !empty($block['content']['spiel_id'])) $fixtureIds[]=(int)$block['content']['spiel_id'];
            if ($fixtureIds) {
                $fixtures=array_column(MatchdayReport::fixtures($db,$fixtureIds[0]),null,'id');
                if (array_diff($fixtureIds,array_keys($fixtures))) throw new DomainException('Alle Begegnungen müssen zum selben Spieltag gehören.');
                if (count($fixtureIds)!==count(array_unique($fixtureIds))) throw new DomainException('Bitte jede Begegnung nur einmal hinzufügen.');
                $first=reset($fixtures);
                $cupName=(string)($first['pokalname']??'');
                $matchdayPhase=MatchdayReport::roundLabel($first);
            }
        }
        $blocks=$validated;
		$now = $websoccer->getNowAsTimestamp();
		$oldHero = '';
		if ($newsId > 0) {
			$oldHero = self::getHeroImageFilename($db, $newsId);
		}
		$heroBasename = '';
		$existingHero = basename(trim((string) $existingHero));
		if (!$removeHero && strlen($existingHero) && preg_match('/^[a-zA-Z0-9_.-]+$/', $existingHero) && $newsId > 0) {
			$heroBasename = $existingHero;
		}
		if ($heroFile !== NULL && isset($heroFile['error']) && (int) $heroFile['error'] === UPLOAD_ERR_OK) {
			$heroBasename = self::processHeroUpload($websoccer, $heroFile);
		}

		if ($newsId > 0) {
			$existing = self::getNewsByIdIncludingUnpublished($db, $newsId);
			if (!$existing || (int) $existing['liga_id'] !== $ligaId) {
				throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
			}
			if (!self::userCanEditNews($db, $websoccer, $existing)) {
				throw new Exception(getMessage('error_access_denied'));
			}
			$db->queryDelete(self::TABLE_BLOCK, 'news_id = %d', $newsId);
			$db->queryUpdate(array(
				'title' => $title,
				'category' => $category,
				'matchday_phase' => $matchdayPhase,
                'cup_pokalname'=>$cupName,
				'updated_at' => (string) $now,
                'published' => ($publish || !empty($existing['published']))?'1':'0',
			), self::TABLE_NEWS, 'id = %d', $newsId);
		} else {
			$db->queryInsert(array(
				'liga_id' => (string) $ligaId,
				'title' => $title,
				'author_user_id' => (string) $uid,
				'category' => $category,
				'matchday_phase' => strlen($matchdayPhase) ? $matchdayPhase : '',
                'cup_pokalname'=>$cupName,
				'created_at' => (string) $now,
				'updated_at' => (string) $now,
				'published' => $publish?'1':'0',
			), self::TABLE_NEWS);
			$newsId = (int) $db->getLastInsertedId();
		}

		$sort = 0;
		if (strlen($heroBasename)) {
			$db->queryInsert(array(
				'news_id' => (string) $newsId,
				'sort_order' => (string) $sort,
				'block_type' => self::BLK_HERO_IMAGE,
				'content_json' => self::encodeJsonForDbColumn(array('file' => $heroBasename)),
			), self::TABLE_BLOCK);
			$sort++;
		}
		$contentBlocks = 0;
		foreach ($blocks as $block) {
			$type = isset($block['type']) ? (string) $block['type'] : '';
			$content = isset($block['content']) && is_array($block['content']) ? $block['content'] : array();
			if ($type === self::BLK_MATCH && isset($content['spiel_id'])) {
				$sid = (int) $content['spiel_id'];
				if (!self::matchIsAllowedForCategory($db, $sid, $ligaId, $category)) {
					continue;
				}
			}
			$payload = self::normalizeBlockContent($type, $content);
			if ($payload === NULL) {
				continue;
			}
			$db->queryInsert(array(
				'news_id' => (string) $newsId,
				'sort_order' => (string) $sort,
				'block_type' => $type,
				'content_json' => self::encodeJsonForDbColumn($payload),
			), self::TABLE_BLOCK);
			$sort++;
			$contentBlocks++;
		}
		if ($contentBlocks < 1) {
			throw new Exception(getMessage('league_news_error_no_blocks'));
		}
		if (strlen($oldHero) && $oldHero !== $heroBasename) {
			self::deleteHeroImageFile($oldHero);
		}

		return $newsId;
	}

	public static function getHeroImageFilename(DbConnection $db, $newsId) {
		foreach (self::getBlocksForNews($db, (int) $newsId) as $row) {
			if ((string) ($row['block_type'] ?? '') !== self::BLK_HERO_IMAGE) continue;
			$data = json_decode((string) ($row['content_json'] ?? '{}'), TRUE);
			$file = is_array($data) ? basename((string) ($data['file'] ?? '')) : '';
			return preg_match('/^[a-zA-Z0-9_.-]+$/', $file) ? $file : '';
		}
		return '';
	}

	public static function getHeroImageUrl(WebSoccer $websoccer, DbConnection $db, $newsId) {
		$file = self::getHeroImageFilename($db, $newsId);
		return strlen($file) ? rtrim((string) $websoccer->getConfig('context_root'), '/') . '/uploads/' . self::HERO_UPLOAD_SUBDIR . '/' . $file : '';
	}

	private static function processHeroUpload(WebSoccer $websoccer, array $file) {
		$tmp = isset($file['tmp_name']) ? (string) $file['tmp_name'] : '';
		if (!is_uploaded_file($tmp) || (int) ($file['size'] ?? 0) > self::HERO_UPLOAD_MAX_BYTES) {
			throw new Exception('Das Titelbild ist ungültig oder größer als 5 MB.');
		}
		$ext = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
		if (!in_array($ext, array('jpg', 'jpeg', 'png', 'webp'), TRUE) || @getimagesize($tmp) === FALSE) {
			throw new Exception('Erlaubt sind Titelbilder als JPG, PNG oder WEBP.');
		}
		$dir = BASE_FOLDER . '/uploads/' . self::HERO_UPLOAD_SUBDIR;
		if (!is_dir($dir) && !@mkdir($dir, 0755, TRUE)) {
			throw new Exception('Das Upload-Verzeichnis konnte nicht erstellt werden.');
		}
		$storedExt = $ext === 'jpeg' ? 'jpg' : $ext;
		$basename = 'ln_' . $websoccer->getNowAsTimestamp() . '_' . bin2hex(random_bytes(4)) . '.' . $storedExt;
		if (!@move_uploaded_file($tmp, $dir . '/' . $basename)) {
			throw new Exception('Das Titelbild konnte nicht gespeichert werden.');
		}
		return $basename;
	}

	private static function deleteHeroImageFile($basename) {
		$file = BASE_FOLDER . '/uploads/' . self::HERO_UPLOAD_SUBDIR . '/' . basename((string) $basename);
		if (is_file($file)) @unlink($file);
	}

	public static function upsertAutomatedAwardNewsArticle(DbConnection $db, $ligaId, $title, $category, $body, $authorUserId, $bundleKey) {
		self::ensureSchema($db); $ligaId=(int)$ligaId; $authorUserId=(int)$authorUserId; if($ligaId<1||$authorUserId<1)return 0;
		$bundleKey=substr(trim((string)$bundleKey),0,120); $esc=method_exists($db->connection,'real_escape_string')?$db->connection->real_escape_string($bundleKey):addslashes($bundleKey);
		$r=@$db->connection->query("SELECT id FROM `".self::TABLE_NEWS."` WHERE matchday_phase='".$esc."' LIMIT 1"); $row=$r?$r->fetch_assoc():null; if($r)$r->free();
		if($row){$id=(int)$row['id'];$t=method_exists($db->connection,'real_escape_string')?$db->connection->real_escape_string(substr((string)$title,0,255)):addslashes(substr((string)$title,0,255));@$db->connection->query("UPDATE `".self::TABLE_NEWS."` SET title='".$t."',category='".self::CAT_SAISON_ANALYSE."',updated_at=".(int)getNowAsTimestamp().",published=1 WHERE id=".$id);$db->queryDelete(self::TABLE_BLOCK,'news_id = %d',$id);}else{$id=self::insertAutomatedNewsArticle($db,$ligaId,$title,$category,array(array('type'=>self::BLK_TEXT,'content'=>array('body'=>(string)$body))),$authorUserId,'');if($id<1)return 0;@$db->connection->query("UPDATE `".self::TABLE_NEWS."` SET matchday_phase='".$esc."' WHERE id=".$id);return $id;}
		$db->queryInsert(array('news_id'=>(string)$id,'sort_order'=>'0','block_type'=>self::BLK_TEXT,'content_json'=>self::encodeJsonForDbColumn(array('body'=>(string)$body))),self::TABLE_BLOCK); return $id;
	}

	/**
	 * Automatischer Ligamagazin-Artikel ohne Berechtigungsprüfung (z. B. Hall of Fame).
	 *
	 * @param array<int,array{type:string,content:array<string,mixed>}> $blocks
	 * @param string $cupPokalname Wenn gesetzt: Pokal-/Turnier-Artikel (erscheint nur in der Startseiten-Spalte, nicht in der Liga-spezifischen Liste).
	 * @return int news id oder 0
	 */
	public static function insertAutomatedNewsArticle(DbConnection $db, $ligaId, $title, $category, array $blocks, $authorUserId, $cupPokalname = '', bool $schemaReady = false, bool $manualSubmission = false) {
		if (!$schemaReady) self::ensureSchema($db);
		$ligaId = (int) $ligaId;
		$authorUserId = (int) $authorUserId;
		if ($ligaId < 1 || $authorUserId < 1) {
			return 0;
		}
		$cupPokalname = trim((string) $cupPokalname);
		if (strlen($cupPokalname) > 120) {
			$cupPokalname = substr($cupPokalname, 0, 120);
		}
		$title = trim((string) $title);
		if (strlen($title) < 2) {
			return 0;
		}
		if (strlen($title) > 255) {
			$title = substr($title, 0, 255);
		}
		$category = trim((string) $category);
		if (!in_array($category, self::getCategoryKeys(), TRUE)) {
			$category = self::CAT_SONDER;
		}
		$now = getNowAsTimestamp();
		$db->queryInsert(array(
			'liga_id' => (string) $ligaId,
			'title' => $title,
			'author_user_id' => (string) $authorUserId,
			'category' => $category,
			'matchday_phase' => '',
			'created_at' => (string) $now,
			'updated_at' => (string) $now,
			'published' => '1',
			'cup_pokalname' => $cupPokalname,
		) + (self::hasEditorialOrigin($db) ? array('editorial_origin'=>$manualSubmission ? 'manual' : 'automated') : array()), self::TABLE_NEWS);
		$newsId = (int) $db->getLastInsertedId();
		$sort = 0;
		foreach ($blocks as $block) {
			$type = isset($block['type']) ? (string) $block['type'] : '';
			$content = isset($block['content']) && is_array($block['content']) ? $block['content'] : array();
			$payload = self::normalizeBlockContent($type, $content);
			if ($payload === NULL) {
				continue;
			}
			$db->queryInsert(array(
				'news_id' => (string) $newsId,
				'sort_order' => (string) $sort,
				'block_type' => $type,
				'content_json' => self::encodeJsonForDbColumn($payload),
			), self::TABLE_BLOCK);
			$sort++;
		}
		if ($sort < 1) {
			$db->queryDelete(self::TABLE_NEWS, 'id = %d', $newsId);
			return 0;
		}
		return $newsId;
	}

    private static function matchIsAllowedForCategory(DbConnection $db,$spielId,$ligaId,$category): bool {
        return (bool)RmdSpotlightService::query($db,"SELECT id FROM spiel WHERE id=? AND liga_id=? AND spieltyp IN ('Ligaspiel','Pokalspiel')",[(int)$spielId,(int)$ligaId]);
    }


	/**
	 * @param array<string,mixed> $content
	 * @return array<string,mixed>|NULL
	 */
	private static function normalizeBlockContent($type, array $content) {
		switch ($type) {
			case self::BLK_TEXT:
				$body = isset($content['body']) ? trim((string) $content['body']) : '';
				if (!strlen($body)) {
					return NULL;
				}
				return array('body' => $body);

			case self::BLK_TEAM_ROW:
				$cid = isset($content['club_id']) ? (int) $content['club_id'] : 0;
				$txt = isset($content['text']) ? trim((string) $content['text']) : '';
				if ($cid < 1) {
					return NULL;
				}
				return array('club_id' => $cid, 'text' => $txt);

			case self::BLK_MATCH:
				// Neuer Modus: DB-Spielauswahl
				$sid = isset($content['spiel_id']) ? (int) $content['spiel_id'] : 0;
				$txt = isset($content['text']) ? trim((string) $content['text']) : '';
				if ($sid > 0) {
					return array(
						'spiel_id' => $sid,
						'heading' => mb_substr(trim((string)($content['heading']??'')),0,240),
                        'auto_text'=>!empty($content['auto_text']),
						'text' => $txt,
					);
				}

				// Backwards compatibility: altes Home/Away-Highlight
				$h = isset($content['home_club_id']) ? (int) $content['home_club_id'] : 0;
				$a = isset($content['away_club_id']) ? (int) $content['away_club_id'] : 0;
				if ($h < 1 || $a < 1) {
					return NULL;
				}
				return array(
					'home_club_id' => $h,
					'away_club_id' => $a,
					'score' => isset($content['score']) ? substr(trim((string) $content['score']), 0, 20) : '',
					'text' => $txt,
				);

			case self::BLK_LIST:
				$items = isset($content['items']) && is_array($content['items']) ? $content['items'] : array();
				$clean = array();
				foreach ($items as $it) {
					$s = trim((string) $it);
					if (strlen($s)) {
						$clean[] = $s;
					}
					if (count($clean) >= 50) {
						break;
					}
				}
				if (!count($clean)) {
					return NULL;
				}
				return array('items' => $clean);

			case self::BLK_DIVIDER:
				return array();

			default:
				return NULL;
		}
	}

	/**
	 * @return array<int,array{type:string,content:array<string,mixed>}>
	 */
	public static function decodeBlocksFromRows(WebSoccer $websoccer, DbConnection $db, array $blockRows) {
		$out = array();
		foreach ($blockRows as $row) {
			$type = (string) ($row['block_type'] ?? '');
			$json = isset($row['content_json']) ? (string) $row['content_json'] : '{}';
			$data = json_decode($json, TRUE);
			if (!is_array($data)) {
				$data = array();
			}
			$out[] = self::enrichBlockForView($websoccer, $db, $type, $data);
		}
		return $out;
	}

	/**
	 * Einzelner Match-Highlight-Block für die View (z. B. Pokal-Artikel-Backfill).
	 *
	 * @return array{type:string,content:array<string,mixed>}
	 */
	public static function buildMatchHighlightBlockForView(WebSoccer $websoccer, DbConnection $db, $spielId) {
		return self::enrichBlockForView($websoccer, $db, self::BLK_MATCH, array('spiel_id' => (int) $spielId));
	}

	public static function buildTextBlockForView(WebSoccer $websoccer, DbConnection $db, $body) {
		return self::enrichBlockForView($websoccer, $db, self::BLK_TEXT, array('body' => (string) $body));
	}

	public static function buildDividerBlockForView(WebSoccer $websoccer, DbConnection $db) {
		return self::enrichBlockForView($websoccer, $db, self::BLK_DIVIDER, array());
	}

	/**
	 * Saison und Spieltag aus dem ersten Match-Block mit Ligaspiel-ID.
	 *
	 * @param array<int,array{type:string,content:array<string,mixed>}> $decodedBlocks
	 * @return array{season_id:int,matchday:int}|null
	 */
	public static function inferLeagueSeasonMatchdayFromMatchBlocks(DbConnection $db, array $decodedBlocks) {
		foreach ($decodedBlocks as $b) {
			if (!is_array($b) || (string) ($b['type'] ?? '') !== self::BLK_MATCH) {
				continue;
			}
			$c = isset($b['content']) && is_array($b['content']) ? $b['content'] : array();
			$spielId = isset($c['spiel_id']) ? (int) $c['spiel_id'] : 0;
			if ($spielId < 1) {
				continue;
			}
			$r = $db->querySelect('saison_id, spieltag', 'spiel', "id = %d AND spieltyp = 'Ligaspiel'", $spielId, 1);
			$row = $r->fetch_array();
			$r->free();
			if ($row) {
				$seasonId = (int) ($row['saison_id'] ?? 0);
				$md = (int) ($row['spieltag'] ?? 0);
				if ($seasonId > 0 && $md > 0) {
					return array('season_id' => $seasonId, 'matchday' => $md);
				}
			}
		}
		return null;
	}

	/**
	 * Zwischenstand für Spieltags-Vorschau/Rückblick (nur ausgewertete Ligaspiele).
	 *
	 * @param string $mode preview = vor diesem Spieltag (ältere Spieltage), review = inkl. dieses Spieltags
	 * @return array<int,array<string,mixed>>
	 */
	public static function getLeagueNewsMatchdayStandings(WebSoccer $websoccer, DbConnection $db, $ligaId, $seasonId, $matchday, $mode) {
		$ligaId = (int) $ligaId;
		$seasonId = (int) $seasonId;
		$matchday = (int) $matchday;
		if ($ligaId < 1 || $seasonId < 1 || $matchday < 1) {
			return array();
		}
		$preview = ($mode === 'preview');
		$teams = array();
        $rTeams = $db->querySelect('id,name,bild','verein',"id IN (SELECT home_verein FROM spiel WHERE saison_id=%d AND liga_id=%d AND spieltyp='Ligaspiel'
            UNION SELECT gast_verein FROM spiel WHERE saison_id=%d AND liga_id=%d AND spieltyp='Ligaspiel') ORDER BY name,id",[$seasonId,$ligaId,$seasonId,$ligaId]);
		while ($row = $rTeams->fetch_array()) {
			$tid = (int) ($row['id'] ?? 0);
			if ($tid < 1) {
				continue;
			}
			$teams[$tid] = array(
				'id' => $tid,
				'name' => (string) ($row['name'] ?? ''),
				'logo_file' => (string) ($row['bild'] ?? ''),
				'played' => 0,
				'wins' => 0,
				'draws' => 0,
				'losses' => 0,
				'gf' => 0,
				'ga' => 0,
				'pts' => 0,
				'form' => [],
			);
		}
		$rTeams->free();
		if (!count($teams)) {
			return array();
		}
		$cond = "saison_id = %d AND liga_id = %d AND spieltyp = 'Ligaspiel' AND berechnet = '1'";
		$params = array($seasonId, $ligaId);
		if ($preview) {
			$cond .= " AND spieltag < %d AND datum < (SELECT MIN(F.datum) FROM spiel F WHERE F.spieltyp='Ligaspiel' AND F.saison_id=%d AND F.liga_id=%d AND F.spieltag=%d AND F.datum>0)";
			array_push($params,$matchday,$seasonId,$ligaId,$matchday);
		} else {
			$cond .= ' AND spieltag <= %d';
			$params[] = $matchday;
		}
		$rMatches = $db->querySelect('home_verein,gast_verein,home_tore,gast_tore', 'spiel', $cond.' ORDER BY datum,id', $params);
		while ($m = $rMatches->fetch_array()) {
			self::_accumulateLeagueNewsStandingMatch(
				$teams,
				(int) ($m['home_verein'] ?? 0),
				(int) ($m['gast_verein'] ?? 0),
				(int) ($m['home_tore'] ?? 0),
				(int) ($m['gast_tore'] ?? 0)
			);
		}
		$rMatches->free();

		$rows = array_values($teams);
		usort($rows, function ($a, $b) {
			if ((int) $a['pts'] !== (int) $b['pts']) {
				return ((int) $b['pts']) <=> ((int) $a['pts']);
			}
			$gda = (int) $a['gf'] - (int) $a['ga'];
			$gdb = (int) $b['gf'] - (int) $b['ga'];
			if ($gda !== $gdb) {
				return $gdb <=> $gda;
			}
			if ((int) $a['gf'] !== (int) $b['gf']) {
				return ((int) $b['gf']) <=> ((int) $a['gf']);
			}
			return strcasecmp((string) $a['name'], (string) $b['name']);
		});
		$rank = 1;
		$out = array();
		foreach ($rows as $rw) {
			$gf = (int) $rw['gf'];
			$ga = (int) $rw['ga'];
			$out[] = array(
				'rank' => $rank++,
				'team_id' => (int) $rw['id'],
				'name' => (string) $rw['name'],
				'logo_file' => (string) $rw['logo_file'],
				'logo_url' => self::getClubPictureUrl($websoccer, $rw['logo_file']),
				'played' => (int) $rw['played'],
				'wins' => (int) $rw['wins'],
				'draws' => (int) $rw['draws'],
				'losses' => (int) $rw['losses'],
				'gf' => $gf,
				'ga' => $ga,
				'gd' => $gf - $ga,
				'pts' => (int) $rw['pts'],
				'form' => array_slice($rw['form'], -5),
			);
		}
		return $out;
	}

	/**
	 * @param array<int,array<string,mixed>> $teams
	 */
	private static function _accumulateLeagueNewsStandingMatch(array &$teams, $homeId, $guestId, $homeGoals, $guestGoals) {
		$h = (int) $homeId;
		$g = (int) $guestId;
		if (!isset($teams[$h]) || !isset($teams[$g])) {
			return;
		}
		$hg = (int) $homeGoals;
		$gg = (int) $guestGoals;
		$teams[$h]['played']++;
		$teams[$g]['played']++;
		$teams[$h]['form'][] = $hg > $gg ? 'S' : ($hg === $gg ? 'U' : 'N');
		$teams[$g]['form'][] = $gg > $hg ? 'S' : ($hg === $gg ? 'U' : 'N');
		$teams[$h]['gf'] += $hg;
		$teams[$h]['ga'] += $gg;
		$teams[$g]['gf'] += $gg;
		$teams[$g]['ga'] += $hg;
		if ($hg > $gg) {
			$teams[$h]['pts'] += 3;
			$teams[$h]['wins']++;
			$teams[$g]['losses']++;
		} elseif ($hg < $gg) {
			$teams[$g]['pts'] += 3;
			$teams[$g]['wins']++;
			$teams[$h]['losses']++;
		} else {
			$teams[$h]['pts'] += 1;
			$teams[$g]['pts'] += 1;
			$teams[$h]['draws']++;
			$teams[$g]['draws']++;
		}
	}

	/**
	 * @param array<string,mixed> $content
	 * @return array{type:string,content:array<string,mixed>}
	 */
	private static function enrichBlockForView(WebSoccer $websoccer, DbConnection $db, $type, array $content) {
		switch ($type) {
			case self::BLK_TEAM_ROW:
				if (!empty($content['club_id'])) {
					$t = TeamsDataService::getTeamById($websoccer, $db, (int) $content['club_id']);
					$content['club_name'] = isset($t['team_name']) ? $t['team_name'] : '';
					$content['logo_url'] = self::getClubPictureUrl($websoccer, $t['team_logo'] ?? '');
				}
				break;
			case self::BLK_MATCH:
				// Neuer Modus: DB-Spiel
				if (!empty($content['spiel_id'])) {
					$mid = (int) $content['spiel_id'];
					$from = 'spiel AS M INNER JOIN verein AS HOME ON M.home_verein = HOME.id INNER JOIN verein AS GUEST ON M.gast_verein = GUEST.id LEFT JOIN stadion AS ST ON ST.id = COALESCE(NULLIF(M.stadion_id, 0), HOME.stadion_id)';
					$cols = array(
						'M.id' => 'match_id',
						'M.home_verein' => 'home_team_id',
						'M.gast_verein' => 'away_team_id',
						'M.spieltag' => 'matchday',
						'M.datum' => 'match_date',
						'M.berechnet' => 'berechnet',
						'M.home_tore' => 'home_goals',
						'M.gast_tore' => 'guest_goals',
						'HOME.name' => 'home_name',
						'GUEST.name' => 'guest_name',
						'HOME.bild' => 'home_logo',
						'GUEST.bild' => 'guest_logo',
						'ST.name' => 'stadium_name',
					);
					$r = $db->querySelect($cols, $from, 'M.id = %d', $mid, 1);
					$m = $r->fetch_array();
					$r->free();
					if ($m) {
						$content['home_name'] = (string) ($m['home_name'] ?? '');
						$content['away_name'] = (string) ($m['guest_name'] ?? '');
						$content['home_logo_url'] = self::getClubPictureUrl($websoccer, $m['home_logo'] ?? '');
						$content['away_logo_url'] = self::getClubPictureUrl($websoccer, $m['guest_logo'] ?? '');
						$content['score'] = ((string) ($m['berechnet'] ?? '') === '1')
							? ((int) ($m['home_goals'] ?? 0) . ':' . (int) ($m['guest_goals'] ?? 0))
							: '';
						$content['matchday'] = (int) ($m['matchday'] ?? 0);
						$content['match_id'] = $mid;
						$content['home_team_id'] = (int) ($m['home_team_id'] ?? 0);
						$content['away_team_id'] = (int) ($m['away_team_id'] ?? 0);
						$content['match_timestamp'] = (int) ($m['match_date'] ?? 0);
						$content['match_datetime'] = ((int) ($m['match_date'] ?? 0) > 0) ? date('d.m.Y · H:i', (int) $m['match_date']) : '';
						$content['stadium_name'] = trim((string) ($m['stadium_name'] ?? ''));
						$content['home_form'] = self::getCompactTeamForm($db, (int) ($m['home_team_id'] ?? 0), (int) ($m['match_date'] ?? 0));
						$content['away_form'] = self::getCompactTeamForm($db, (int) ($m['away_team_id'] ?? 0), (int) ($m['match_date'] ?? 0));
						$content['head_to_head'] = self::getCompactHeadToHead($db, (int) ($m['home_team_id'] ?? 0), (int) ($m['away_team_id'] ?? 0), (int) ($m['match_date'] ?? 0));
						$content['postgame_detail_lines'] = array();
						if ((string) ($m['berechnet'] ?? '') === '1' && $mid > 0 && class_exists('CompetitionAutoNewsService')) {
							$content['postgame_detail_lines'] = CompetitionAutoNewsService::getMatchPostgameDetailLines($db, $mid);
						}
					}
					break;
				}

				foreach (array('home_club_id' => 'home', 'away_club_id' => 'away') as $fid => $pfx) {
					if (!empty($content[$fid])) {
						$t = TeamsDataService::getTeamById($websoccer, $db, (int) $content[$fid]);
						$content[$pfx . '_name'] = isset($t['team_name']) ? $t['team_name'] : '';
						$content[$pfx . '_logo_url'] = self::getClubPictureUrl($websoccer, $t['team_logo'] ?? '');
					}
				}
				break;
			default:
				break;
		}
		return array('type' => $type, 'content' => $content);
	}

	private static function getCompactTeamForm(DbConnection $db, $teamId, $beforeTimestamp) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return array();
		$where = "M.berechnet = '1' AND (M.home_verein = %d OR M.gast_verein = %d)";
		$params = array($teamId, $teamId);
		if ((int) $beforeTimestamp > 0) {
			$where .= ' AND M.datum < %d';
			$params[] = (int) $beforeTimestamp;
		}
		$where .= ' ORDER BY M.datum DESC, M.id DESC';
		$r = $db->querySelect('M.home_verein,M.gast_verein,M.home_tore,M.gast_tore', 'spiel AS M', $where, $params, 5);
		$out = array();
		while ($m = $r->fetch_array()) {
			$isHome = ((int) ($m['home_verein'] ?? 0) === $teamId);
			$own = $isHome ? (int) ($m['home_tore'] ?? 0) : (int) ($m['gast_tore'] ?? 0);
			$opp = $isHome ? (int) ($m['gast_tore'] ?? 0) : (int) ($m['home_tore'] ?? 0);
			$out[] = ($own > $opp) ? 'S' : (($own < $opp) ? 'N' : 'U');
		}
		$r->free();
		return array_reverse($out);
	}

	private static function getCompactHeadToHead(DbConnection $db, $homeId, $awayId, $beforeTimestamp) {
		$homeId = (int) $homeId; $awayId = (int) $awayId;
		$out = array('home_wins' => 0, 'draws' => 0, 'away_wins' => 0, 'matches' => 0);
		if ($homeId < 1 || $awayId < 1) return $out;
		$where = "M.berechnet = '1' AND ((M.home_verein = %d AND M.gast_verein = %d) OR (M.home_verein = %d AND M.gast_verein = %d))";
		$params = array($homeId, $awayId, $awayId, $homeId);
		if ((int) $beforeTimestamp > 0) { $where .= ' AND M.datum < %d'; $params[] = (int) $beforeTimestamp; }
		$where .= ' ORDER BY M.datum DESC, M.id DESC';
		$r = $db->querySelect('M.home_verein,M.home_tore,M.gast_tore', 'spiel AS M', $where, $params, 5);
		while ($m = $r->fetch_array()) {
			$out['matches']++;
			$hg = (int) ($m['home_tore'] ?? 0); $gg = (int) ($m['gast_tore'] ?? 0);
			if ($hg === $gg) { $out['draws']++; continue; }
			$winner = ($hg > $gg) ? (int) ($m['home_verein'] ?? 0) : (((int) ($m['home_verein'] ?? 0) === $homeId) ? $awayId : $homeId);
			if ($winner === $homeId) $out['home_wins']++; else $out['away_wins']++;
		}
		$r->free();
		return $out;
	}

	/** Gemeinsame Faktenbasis für WebSoccer-Artikel und lineare Forum-Bridge. */
	public static function getMatchdayArticleContext(WebSoccer $websoccer, DbConnection $db, $ligaId, $seasonId, $matchday, $isReview) {
		$ligaId = (int) $ligaId; $seasonId = (int) $seasonId; $matchday = (int) $matchday;
		$ctx = array(
			'metrics' => array('matches' => 0, 'goals' => null, 'audience' => null, 'yellow_cards' => null, 'red_cards' => null, 'penalties' => null, 'var_decisions' => null),
			'next_matchday' => 0,
			'next_matches' => array(),
		);
		if ($ligaId < 1 || $seasonId < 1 || $matchday < 1) return $ctx;
		$r = $db->querySelect('M.id,M.berechnet,M.home_tore,M.gast_tore,M.zuschauer', 'spiel AS M', "M.spieltyp = 'Ligaspiel' AND M.liga_id = %d AND M.saison_id = %d AND M.spieltag = %d", array($ligaId, $seasonId, $matchday));
		$ids = array(); $goals = 0; $audience = 0; $allDone = true;
		while ($m = $r->fetch_array()) {
			$ctx['metrics']['matches']++; $ids[] = (int) ($m['id'] ?? 0);
			if ((string) ($m['berechnet'] ?? '') === '1') {
				$goals += (int) ($m['home_tore'] ?? 0) + (int) ($m['gast_tore'] ?? 0);
				$audience += (int) ($m['zuschauer'] ?? 0);
			} else $allDone = false;
		}
		$r->free();
		if ($allDone && count($ids)) {
			$ctx['metrics']['goals'] = $goals; $ctx['metrics']['audience'] = $audience;
			$counts = array('yellow_cards' => 0, 'red_cards' => 0, 'penalties' => 0, 'var_decisions' => 0);
			$idSql = implode(',', array_map('intval', $ids));
			$er = $db->querySelect('T.aktion', 'matchreport AS R INNER JOIN spiel_text AS T ON T.id = R.message_id', 'R.match_id IN (' . $idSql . ')');
			while ($e = $er->fetch_array()) {
				$type = strtolower((string) ($e['aktion'] ?? ''));
				if (strpos($type, 'gelb') !== false && strpos($type, 'gelbrot') === false && strpos($type, 'gelb_rot') === false) $counts['yellow_cards']++;
				if (strpos($type, 'rote_karte') !== false || strpos($type, 'rot_karte') !== false || strpos($type, 'gelbrot') !== false || strpos($type, 'gelb_rot') !== false) $counts['red_cards']++;
				if (strpos($type, 'elfmeter') !== false) $counts['penalties']++;
				if (strpos($type, 'var') !== false) $counts['var_decisions']++;
			}
			$er->free();
			foreach ($counts as $k => $v) $ctx['metrics'][$k] = $v;
		}
		$nr = $db->querySelect('MIN(spieltag) AS md', 'spiel', "spieltyp = 'Ligaspiel' AND liga_id = %d AND saison_id = %d AND spieltag > %d", array($ligaId, $seasonId, $matchday), 1);
		$nrow = $nr->fetch_array(); $nr->free(); $nextMd = (int) ($nrow['md'] ?? 0); $ctx['next_matchday'] = $nextMd;
		if ($nextMd > 0) {
			$fr = $db->querySelect('M.id,M.datum,HOME.name AS home_name,HOME.bild AS home_logo,GUEST.name AS away_name,GUEST.bild AS away_logo', 'spiel AS M INNER JOIN verein AS HOME ON HOME.id=M.home_verein INNER JOIN verein AS GUEST ON GUEST.id=M.gast_verein', "M.spieltyp = 'Ligaspiel' AND M.liga_id = %d AND M.saison_id = %d AND M.spieltag = %d ORDER BY M.datum ASC, M.id ASC", array($ligaId, $seasonId, $nextMd));
			while ($f = $fr->fetch_array()) {
				$f['date_label'] = ((int) ($f['datum'] ?? 0) > 0) ? date('d.m. H:i', (int) $f['datum']) : '';
				$f['home_logo_url'] = self::getClubPictureUrl($websoccer, (string) ($f['home_logo'] ?? ''));
				$f['away_logo_url'] = self::getClubPictureUrl($websoccer, (string) ($f['away_logo'] ?? ''));
				$ctx['next_matches'][] = $f;
			}
			$fr->free();
		}
		return $ctx;
	}

	public static function renderForumMatchdayWidgetsHtml(WebSoccer $websoccer, DbConnection $db, $ligaId, $seasonId, $matchday, $isReview, $section = 'all') {
		$ctx = self::getMatchdayArticleContext($websoccer, $db, $ligaId, $seasonId, $matchday, $isReview);
		$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
		$m = $ctx['metrics']; $dash = '–';
		$val = function ($v) use ($dash) { return $v === null ? $dash : number_format((int) $v, 0, ',', '.'); };
		$html = '';
		if ($section === 'all' || $section === 'stats') $html .= '<div style="margin-top:22px;background:#fff;border:1px solid #d9d9d9;border-radius:8px;padding:15px 18px;color:#202020;font-family:Segoe UI,Arial,sans-serif;">'
			. '<div style="font-weight:800;color:#9b6a00;text-transform:uppercase;margin-bottom:10px;">Spieltag in Zahlen</div>'
			. '<div>Spiele: <strong>' . $val($m['matches']) . '</strong></div><div>Tore: <strong>' . $val($m['goals']) . '</strong></div>'
			. '<div>Zuschauer: <strong>' . $val($m['audience']) . '</strong></div><div>Gelbe Karten: <strong>' . $val($m['yellow_cards']) . '</strong></div>'
			. '<div>Rote Karten: <strong>' . $val($m['red_cards']) . '</strong></div><div>Elfmeter: <strong>' . $val($m['penalties']) . '</strong></div>'
			. '<div>VAR-Entscheidungen: <strong>' . $val($m['var_decisions']) . '</strong></div></div>';
		if (($section === 'all' || $section === 'next') && count($ctx['next_matches'])) {
			$html .= '<div style="margin-top:16px;background:#fff;border:1px solid #d9d9d9;border-radius:8px;padding:15px 18px;color:#202020;font-family:Segoe UI,Arial,sans-serif;"><div style="font-weight:800;color:#9b6a00;text-transform:uppercase;margin-bottom:10px;">Nächster Spieltag · ' . (int) $ctx['next_matchday'] . '. Spieltag</div>';
			foreach ($ctx['next_matches'] as $f) $html .= '<div style="padding:7px 0;border-top:1px solid #eee;">' . $e($f['date_label']) . ' · <strong>' . $e($f['home_name']) . '</strong> – <strong>' . $e($f['away_name']) . '</strong></div>';
			$html .= '</div>';
		}
		return $html;
	}

	/**
	 * @return array<int,array{type:string,content:array<string,mixed>}>|NULL
	 */
	public static function decodeBlocksJsonPayload($rawJson) {
		$raw = trim((string) $rawJson);
		if (!strlen($raw)) {
			return array();
		}
		$decoded = json_decode($raw, TRUE);
		if (!is_array($decoded)) {
			return NULL;
		}
		$out = array();
		foreach ($decoded as $row) {
			if (!is_array($row)) {
				continue;
			}
			$type = isset($row['type']) ? (string) $row['type'] : '';
			$content = isset($row['content']) && is_array($row['content']) ? $row['content'] : array();
			$norm = self::normalizeBlockContent($type, $content);
			if ($norm !== NULL) {
				$out[] = array('type' => $type, 'content' => $norm);
			}
		}
		return $out;
	}

	/**
	 * Foren-HTML in derselben Block-Reihenfolge wie league-news-details.twig (WebSoccer).
	 *
	 * @param array<int,array{type:string,content:array<string,mixed>}> $blocks
	 * @param array<string,mixed> $opts category, league_name, author_nick, matchday_phase, detail_url, liga_id, season_id, matchday, is_review
	 */
	public static function renderBlocksForumHtml(WebSoccer $websoccer, DbConnection $db, array $blocks, array $opts = array()) {
		if (!class_exists('CompetitionAutoNewsService')) {
			return '';
		}
		$esc = function ($s) {
			return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
		};
		$category = trim((string) ($opts['category'] ?? ''));
		$leagueName = trim((string) ($opts['league_name'] ?? ''));
		$authorNick = trim((string) ($opts['author_nick'] ?? ''));
		$phase = trim((string) ($opts['matchday_phase'] ?? ''));
		$isReview = !empty($opts['is_review']);
		$ligaId = (int) ($opts['liga_id'] ?? 0);
		$seasonId = (int) ($opts['season_id'] ?? 0);
		$matchday = (int) ($opts['matchday'] ?? 0);
		$detailUrl = trim((string) ($opts['detail_url'] ?? ''));

		$catLabel = self::forumCategoryLabel($category);
		$parts = array();
		$parts[] = '<div style="font-family:Segoe UI,Roboto,Arial,sans-serif;color:#2a2a2a;margin-bottom:18px;">'
			. '<span style="display:inline-block;background:#7a0f0f;color:#d4af37;font-size:11px;padding:2px 10px;border-radius:3px;font-weight:700;">'
			. $esc($catLabel) . '</span>';
		if ($leagueName !== '') {
			$parts[] = '<div style="margin-top:8px;font-size:13px;line-height:1.45;color:#444;">'
				. '<strong>Wettbewerb:</strong> ' . $esc($leagueName) . '</div>';
		}
		if ($authorNick !== '') {
			$parts[] = '<div style="font-size:13px;line-height:1.45;color:#444;">'
				. '<strong>Ligaleiter:</strong> ' . $esc($authorNick) . '</div>';
		}
		if ($phase !== '') {
			$parts[] = '<div style="font-size:13px;line-height:1.45;color:#444;">'
				. '<strong>Spieltag / Phase:</strong> ' . $esc($phase) . '</div>';
		}
		$parts[] = '</div>';

		$assetBase = CompetitionAutoNewsService::resolveForumAssetBase();
		if ($assetBase === '') {
			$parts[] = '<p style="color:#a94442;font-size:13px;"><strong>Hinweis:</strong> „Homepage“ bzw. „Öffentliche Spiel-URL für Foren-HTML (Logos)“ in den Einstellungen setzen, damit Vereinslogos im Forum geladen werden.</p>';
		}

		foreach ($blocks as $b) {
			if (!is_array($b)) {
				continue;
			}
			$type = (string) ($b['type'] ?? '');
			$c = isset($b['content']) && is_array($b['content']) ? $b['content'] : array();

			if ($type === self::BLK_TEXT) {
				$body = trim((string) ($c['body'] ?? ''));
				if ($body === '') {
					continue;
				}
				$parts[] = '<div style="margin-bottom:16px;font-size:14px;line-height:1.55;color:#222;">'
					. nl2br($esc($body)) . '</div>';
				continue;
			}

			if ($type === self::BLK_MATCH) {
				$homeName = trim((string) ($c['home_name'] ?? ''));
				$awayName = trim((string) ($c['away_name'] ?? ''));
				$score = trim((string) ($c['score'] ?? ''));
				$text = trim((string) ($c['text'] ?? ''));
				$matchDatetime = trim((string) ($c['match_datetime'] ?? ''));
				$stadiumName = trim((string) ($c['stadium_name'] ?? ''));
				$postLines = (isset($c['postgame_detail_lines']) && is_array($c['postgame_detail_lines']))
					? $c['postgame_detail_lines'] : array();

				$homeBild = '';
				$awayBild = '';
				if (!empty($c['home_logo_url'])) {
					$homeBild = basename(parse_url((string) $c['home_logo_url'], PHP_URL_PATH) ?: '');
				}
				if (!empty($c['away_logo_url'])) {
					$awayBild = basename(parse_url((string) $c['away_logo_url'], PHP_URL_PATH) ?: '');
				}
				if (($homeBild === '' || $awayBild === '') && !empty($c['spiel_id'])) {
					$mid = (int) $c['spiel_id'];
					$rr = $db->querySelect('HOME.bild AS hb, GUEST.bild AS gb',
						'spiel AS M INNER JOIN verein AS HOME ON HOME.id = M.home_verein INNER JOIN verein AS GUEST ON GUEST.id = M.gast_verein',
						'M.id = %d', $mid, 1);
					$mr = $rr ? $rr->fetch_array() : null;
					if ($rr) {
						$rr->free();
					}
					if ($mr) {
						if ($homeBild === '') {
							$homeBild = (string) ($mr['hb'] ?? '');
						}
						if ($awayBild === '') {
							$awayBild = (string) ($mr['gb'] ?? '');
						}
					}
				}

				$forumLogoSrc = function ($bildFile, $logoUrl) use ($assetBase) {
					$bild = trim((string) $bildFile);
					if ($bild !== '' && class_exists('CompetitionAutoNewsService')) {
						$src = CompetitionAutoNewsService::forumClubLogoImgSrc($assetBase, $bild);
						if ($src !== '') {
							return $src;
						}
					}
					$url = trim((string) $logoUrl);
					if ($url === '') {
						return '';
					}
					if (preg_match('#^https?://#i', $url)) {
						return $url;
					}
					if ($assetBase !== '') {
						return rtrim($assetBase, '/') . '/' . ltrim($url, '/');
					}
					return $url;
				};
				$homeSrc = $forumLogoSrc($homeBild, $c['home_logo_url'] ?? '');
				$awaySrc = $forumLogoSrc($awayBild, $c['away_logo_url'] ?? '');

				$blockHtml = '<div style="background:linear-gradient(135deg,#0b2038,#071524);border:1px solid #294866;border-left:4px solid #d4af37;border-radius:10px;padding:12px 14px;margin-bottom:16px;font-family:Segoe UI,Roboto,Arial,sans-serif;color:#dce8f4;box-shadow:0 6px 18px rgba(0,0,0,.2);">';
				$blockHtml .= '<div style="display:flex;flex-direction:column;align-items:center;gap:8px;text-align:center;padding:8px 4px;">';
				$blockHtml .= '<div style="display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-width:0;">';
				if ($homeSrc !== '') {
					$blockHtml .= '<img src="' . $esc($homeSrc) . '" alt="" width="36" height="36" style="flex-shrink:0;max-width:36px;max-height:36px;object-fit:contain;" />';
				}
				$blockHtml .= '<span style="font-weight:700;color:#ffffff;font-size:14px;line-height:1.3;word-break:break-word;">' . $esc($homeName) . '</span></div>';
				if ($score !== '') {
					$blockHtml .= '<div style="font-weight:800;font-size:20px;color:#efc55d;letter-spacing:.04em;">' . $esc($score) . '</div>';
				} else {
					$blockHtml .= '<div style="font-weight:700;font-size:15px;color:#9fb0c1;">VS</div>';
				}
				$blockHtml .= '<div style="display:flex;align-items:center;justify-content:center;gap:8px;width:100%;min-width:0;">';
				if ($awaySrc !== '') {
					$blockHtml .= '<img src="' . $esc($awaySrc) . '" alt="" width="36" height="36" style="flex-shrink:0;max-width:36px;max-height:36px;object-fit:contain;" />';
				}
				$blockHtml .= '<span style="font-weight:700;color:#ffffff;font-size:14px;line-height:1.3;word-break:break-word;">' . $esc($awayName) . '</span></div>';
				$blockHtml .= '</div>';
				if ($matchDatetime !== '' || $stadiumName !== '') {
					$meta = array();
					if ($matchDatetime !== '') {
						$meta[] = $matchDatetime . ' Uhr';
					}
					if ($stadiumName !== '') {
						$meta[] = $stadiumName;
					}
					$blockHtml .= '<div style="margin:2px 0 8px;text-align:center;font-size:12px;color:#9fb0c1;">'
						. $esc(implode(' · ', $meta)) . '</div>';
				}
				if ($text !== '') {
					$blockHtml .= '<p style="margin-top:10px;font-size:14px;line-height:1.55;color:#dce8f4;">' . nl2br($esc($text)) . '</p>';
				}
				if (count($postLines)) {
					$blockHtml .= '<div style="margin-top:12px;padding-top:10px;border-top:1px solid #29445f;text-align:left;width:100%;font-size:13px;line-height:1.45;color:#dce8f4;">';
					foreach ($postLines as $ln) {
						$ln = trim((string) $ln);
						if ($ln === '') {
							continue;
						}
						$blockHtml .= '<div style="margin:2px 0;">' . $esc($ln) . '</div>';
					}
					$blockHtml .= '</div>';
				}
				$blockHtml .= '</div>';
				$parts[] = $blockHtml;
				continue;
			}

			if ($type === self::BLK_TEAM_ROW) {
				$name = trim((string) ($c['club_name'] ?? ''));
				$txt = trim((string) ($c['text'] ?? ''));
				if ($name === '') {
					continue;
				}
				$logo = '';
				if (!empty($c['logo_url'])) {
					$logo = '<img src="' . $esc((string) $c['logo_url']) . '" alt="" width="48" height="48" style="vertical-align:middle;margin-right:10px;object-fit:contain;" />';
				}
				$parts[] = '<div style="margin-bottom:14px;">' . $logo
					. '<strong style="font-size:15px;color:#3b0606;">' . $esc($name) . '</strong>'
					. ($txt !== '' ? '<p style="margin:6px 0 0;font-size:13px;line-height:1.45;color:#333;">' . nl2br($esc($txt)) . '</p>' : '')
					. '</div>';
				continue;
			}

			if ($type === self::BLK_LIST) {
				$items = isset($c['items']) && is_array($c['items']) ? $c['items'] : array();
				if (!count($items)) {
					continue;
				}
				$lis = '';
				foreach ($items as $it) {
					$s = trim((string) $it);
					if ($s !== '') {
						$lis .= '<li>' . $esc($s) . '</li>';
					}
				}
				if ($lis !== '') {
					$parts[] = '<ul style="margin:0 0 16px 18px;font-size:14px;line-height:1.5;color:#222;">' . $lis . '</ul>';
				}
				continue;
			}

			if ($type === self::BLK_DIVIDER) {
				$parts[] = '<hr style="border:0;border-top:1px solid #d4af37;margin:22px 0;" />';
			}
		}

		if ($ligaId > 0 && $seasonId > 0 && $matchday > 0
			&& in_array($category, array(self::CAT_SPIELTAG_BERICHT, self::CAT_SPIELTAG_VORSCHAU), true)) {
			$standMode = $isReview ? 'review' : 'preview';
			$standRows = self::getLeagueNewsMatchdayStandings($websoccer, $db, $ligaId, $seasonId, $matchday, $standMode);
			if ($isReview) {
				$parts[] = self::renderForumMatchdayWidgetsHtml($websoccer, $db, $ligaId, $seasonId, $matchday, true, 'stats');
			}
			$parts[] = CompetitionAutoNewsService::buildForumStandingsTableHtml($assetBase, $standRows, $isReview, $matchday);
			if ($isReview) {
				$parts[] = self::renderForumMatchdayWidgetsHtml($websoccer, $db, $ligaId, $seasonId, $matchday, true, 'next');
			}
		}

		if ($detailUrl !== '') {
			$parts[] = '<p style="margin-top:14px;font-size:13px;"><a href="' . $esc($detailUrl) . '">Vollständiger Bericht im Spiel</a></p>';
		}

		return implode("\n", $parts);
	}

	private static function forumCategoryLabel($category) {
		$category = trim((string) $category);
		$key = 'league_news_cat_' . $category;
		if (function_exists('hasMessage') && hasMessage($key)) {
			return getMessage($key);
		}
		$labels = array(
			self::CAT_SPIELTAG_VORSCHAU => 'Spieltagsvorschau',
			self::CAT_SPIELTAG_BERICHT => 'Spieltagsbericht',
			self::CAT_TRANSFER_ANALYSE => 'Transferanalyse',
			self::CAT_SAISON_ANALYSE => 'Saisonanalyse',
			self::CAT_SONDER => 'Sondermeldung',
		);
		return isset($labels[$category]) ? $labels[$category] : $category;
	}

	public static function publishToForumIfConfigured(DbConnection $db, WebSoccer $websoccer, $newsId) {
		$newsId = (int) $newsId;
		if ($newsId < 1) {
			return;
		}
        $nativeNews=self::getNewsByIdIncludingUnpublished($db,$newsId);
        if ($nativeNews && MatchdayReport::isMatchday($nativeNews['category'])) {
            try {RmdForumStructure::publishReport($db,$websoccer,$newsId);}
            catch (Throwable $error) {error_log('RMD Forumbericht '.$newsId.': '.$error->getMessage());}
            return;
        }
		if (!class_exists('WoltLabForumBridgeService')) {
			return;
		}
		$news = self::getNewsByIdIncludingUnpublished($db, $newsId);
		if (!$news || (int) ($news['published'] ?? 0) !== 1) {
			return;
		}
		$ligaId = (int) ($news['liga_id'] ?? 0);
		$category = trim((string) ($news['category'] ?? ''));
		$boardId = self::resolveForumBoardIdForLeagueNews($db, $ligaId, $category);
		if ($boardId < 1) {
			return;
		}
		$leagueName = '';
		if ($ligaId > 0) {
			$lr = $db->querySelect('name', 'liga', 'id = %d', $ligaId, 1);
			$lrow = $lr->fetch_array();
			$lr->free();
			$leagueName = (string) ($lrow['name'] ?? '');
		}

		$title = trim((string) ($news['title'] ?? 'Liga-News'));
		$topicTitle = $leagueName !== '' ? ('[' . $leagueName . '] ' . $title) : $title;
		if (strlen($topicTitle) > 140) {
			$topicTitle = substr($topicTitle, 0, 140);
		}

		$blocks = self::decodeBlocksFromRows($websoccer, $db, self::getBlocksForNews($db, $newsId));
		$detailUrl = $websoccer->getInternalUrl('league-news-details', 'id=' . $newsId, TRUE);

		$isReview = ($category === self::CAT_SPIELTAG_BERICHT);
		$useRichForum = $ligaId > 0
			&& class_exists('CompetitionAutoNewsService')
			&& ($category === self::CAT_SPIELTAG_BERICHT || $category === self::CAT_SPIELTAG_VORSCHAU);

		$seasonId = 0;
		$md = 0;
		$inf = self::inferLeagueSeasonMatchdayFromMatchBlocks($db, $blocks);
		if ($inf) {
			$seasonId = (int) $inf['season_id'];
			$md = (int) $inf['matchday'];
		}
		if ($md < 1) {
			$phase = trim((string) ($news['matchday_phase'] ?? ''));
			if (preg_match('/^(\d+)$/', $phase, $mm)) {
				$md = (int) $mm[1];
			} elseif (preg_match('/(\d+)/', $phase, $mm2)) {
				$md = (int) $mm2[1];
			}
		}
		if ($seasonId < 1 && $ligaId > 0) {
			$seasonId = self::_pickSeasonIdForLeague($db, $ligaId);
		}

		// Nur der tatsächlich hinterlegte Ligaleiter darf im Bericht als Ligaleiter erscheinen.
		// Bei automatisch erzeugten Berichten ohne Ligaleiter bleibt der optionale Block leer.
		$authorNick = '';
		$leaderUserId = 0;
		if ($ligaId > 0) {
			$lr = $db->querySelect('league_leader_user_id', 'liga', 'id = %d', $ligaId, 1);
			$lrow = $lr ? $lr->fetch_array() : null;
			if ($lr) {
				$lr->free();
			}
			$leaderUserId = (int) ($lrow['league_leader_user_id'] ?? 0);
		}
		if ($leaderUserId > 0) {
			$ur = $db->querySelect('nick', 'user', 'id = %d', $leaderUserId, 1);
			$urow = $ur ? $ur->fetch_array() : null;
			if ($ur) {
				$ur->free();
			}
			$authorNick = trim((string) ($urow['nick'] ?? ''));
		}

		$message = $useRichForum?MatchdayReport::fromNews($websoccer,$db,$newsId):'';
		if ($message==='' && $useRichForum && count($blocks)) {
			$message = self::renderBlocksForumHtml($websoccer, $db, $blocks, array(
				'category' => $category,
				'league_name' => $leagueName,
				'author_nick' => $authorNick,
				'matchday_phase' => trim((string) ($news['matchday_phase'] ?? '')),
				'detail_url' => $detailUrl,
				'liga_id' => $ligaId,
				'season_id' => $seasonId,
				'matchday' => $md,
				'is_review' => $isReview,
			));
		}
		if ($message === '' && count($blocks)) {
			$message = self::renderBlocksForumHtml($websoccer, $db, $blocks, array(
				'category' => $category,
				'league_name' => $leagueName,
				'author_nick' => $authorNick,
				'matchday_phase' => trim((string) ($news['matchday_phase'] ?? '')),
				'detail_url' => $detailUrl,
				'liga_id' => $ligaId,
				'season_id' => $seasonId,
				'matchday' => $md,
				'is_review' => $isReview,
			));
		}
		if ($message === '') {
			$excerptLines = self::renderForumMessageFromBlocks($blocks, $title);
			$htmlParts = array();
			foreach ($excerptLines as $ln) {
				$htmlParts[] = htmlspecialchars((string) $ln, ENT_QUOTES, 'UTF-8');
			}
			$message = implode('<br />', $htmlParts) . '<br /><br />'
				. '<a href="' . htmlspecialchars($detailUrl, ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($detailUrl, ENT_QUOTES, 'UTF-8') . '</a>';
		}

		try {
			WoltLabForumBridgeService::publishSquadThread(array(
				'boardId' => $boardId,
				'title' => $topicTitle,
				'message' => $message,
			));
		} catch (Exception $e) {
			// Silent: forum bridge should not block saving league news.
		}
	}

	/**
	 * Resolve target board for manual league-news forum publishing.
	 * Priority:
	 * 1) League-specific auto-news config board (preview/review) if present
	 * 2) woltlab_forum_board_id_league_news
	 * 3) woltlab_forum_board_id
	 */
	private static function resolveForumBoardIdForLeagueNews(DbConnection $db, $ligaId, $category) {
		$ligaId = (int) $ligaId;
		$category = trim((string) $category);

		if ($ligaId > 0) {
			// Reuse the same per-league forum board config as auto-news (if configured),
			// so manual and automatic league news land in the same board.
			$res = @$db->querySelect(
				'forum_board_preview_id, forum_board_review_id',
				'competition_auto_news_cfg',
				"scope = 'league' AND scope_id = %d",
				$ligaId,
				1
			);
			if ($res) {
				$row = $res->fetch_array();
				$res->free();
				if ($row) {
					$previewId = (int) ($row['forum_board_preview_id'] ?? 0);
					$reviewId = (int) ($row['forum_board_review_id'] ?? 0);
					if ($category === self::CAT_SPIELTAG_BERICHT && $reviewId > 0) {
						return $reviewId;
					}
					if ($category === self::CAT_SPIELTAG_VORSCHAU && $previewId > 0) {
						return $previewId;
					}
					// Fallback for other categories (or partially configured rows).
					if ($previewId > 0) {
						return $previewId;
					}
					if ($reviewId > 0) {
						return $reviewId;
					}
				}
			}
		}

		$boardId = (int) getConfig('woltlab_forum_board_id_league_news', 0);
		if ($boardId > 0) {
			return $boardId;
		}
		return (int) getConfig('woltlab_forum_board_id', 0);
	}

	/**
	 * Render league-news blocks into a readable BBCode-ish forum message.
	 *
	 * @param array<int,array{type:string,content:array<string,mixed>}> $blocks
	 * @return array<int,string> lines
	 */
	private static function renderForumMessageFromBlocks(array $blocks, $fallbackTitle) {
		$lines = array();
		foreach ($blocks as $b) {
			$t = (string) ($b['type'] ?? '');
			$c = (array) ($b['content'] ?? array());
			switch ($t) {
				case self::BLK_TEXT:
					$body = trim((string) ($c['body'] ?? ''));
					if ($body !== '') {
						$lines[] = $body;
						$lines[] = '';
					}
					break;
				case self::BLK_TEAM_ROW:
					$name = trim((string) ($c['club_name'] ?? ''));
					if ($name === '') {
						$name = !empty($c['club_id']) ? ('Team #' . (int) $c['club_id']) : 'Team';
					}
					$txt = trim((string) ($c['text'] ?? ''));
					$lines[] = $name . ($txt !== '' ? (': ' . $txt) : '');
					break;
				case self::BLK_MATCH:
					$home = trim((string) ($c['home_name'] ?? ''));
					$away = trim((string) ($c['away_name'] ?? ''));
					$score = trim((string) ($c['score'] ?? ''));
					$txt = trim((string) ($c['text'] ?? ''));
					$s = ($home !== '' && $away !== '') ? ($home . ' vs ' . $away) : 'Match';
					if ($score !== '') {
						$s .= ' (' . $score . ')';
					}
					if ($txt !== '') {
						$s .= ' – ' . $txt;
					}
					$lines[] = $s;
					if (!empty($c['postgame_detail_lines']) && is_array($c['postgame_detail_lines'])) {
						foreach ($c['postgame_detail_lines'] as $dl) {
							$dl = trim((string) $dl);
							if ($dl !== '') {
								$lines[] = $dl;
							}
						}
						$lines[] = '';
					}
					break;
				case self::BLK_LIST:
					if (!empty($c['items']) && is_array($c['items'])) {
						foreach ($c['items'] as $it) {
							$s = trim((string) $it);
							if ($s !== '') {
								$lines[] = '- ' . $s;
							}
						}
					}
					$lines[] = '';
					break;
				case self::BLK_DIVIDER:
					$lines[] = '------------------------------';
					break;
				default:
					break;
			}
		}
		// Trim trailing empty lines
		while (count($lines) && trim((string) $lines[count($lines) - 1]) === '') {
			array_pop($lines);
		}
		if (!count($lines)) {
			$lines[] = (string) $fallbackTitle;
		}
		return $lines;
	}
}
