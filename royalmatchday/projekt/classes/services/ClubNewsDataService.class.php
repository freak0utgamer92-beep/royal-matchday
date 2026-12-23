<?php
/**
 * Vereinsnews: modularer Editor, nur Vereinsmanager (+ Admin).
 */
class ClubNewsDataService {

	const T_NEWS = 'club_news';
	const T_BLOCK = 'club_news_block';

	const CAT_TRANSFER = 'transfer';
	const CAT_SPIEL_VORSCHAU = 'spiel_vorschau';
	const CAT_SPIEL_BERICHT = 'spielbericht';
	const CAT_STATEMENT = 'statement';
	const CAT_PRESSE = 'pressemitteilung';
	const CAT_SONDER = 'sonder';

	const BLK_TEXT = 'text';
	const BLK_HERO_IMAGE = 'hero_image';
	const BLK_META = 'article_meta';
	const BLK_IMAGE = 'image';
	const BLK_QUOTE = 'quote';
	const BLK_LIST = 'list';
	const BLK_DIVIDER = 'divider';
	const BLK_CLUB_LOGO = 'club_logo';
	const BLK_MATCH = 'match';

	const MAX_TEXT = 4000;
	const MAX_IMAGES_PER_ARTICLE = 5;
	const MAX_UPLOAD_BYTES = 5242880;
	const UPLOAD_SUBDIR = 'club_news';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_NEWS . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`verein_id` int(10) NOT NULL,
				`title` varchar(255) NOT NULL,
				`author_user_id` int(10) NOT NULL,
				`category` varchar(40) NOT NULL DEFAULT \'sonder\',
				`created_at` int(11) NOT NULL,
				`updated_at` int(11) NOT NULL DEFAULT 0,
				`published` tinyint(1) NOT NULL DEFAULT 1,
				PRIMARY KEY (`id`),
				KEY `idx_cn_verein_created` (`verein_id`,`published`,`created_at`),
				KEY `idx_cn_created` (`published`,`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);

		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::T_BLOCK . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`news_id` int(10) NOT NULL,
				`sort_order` smallint(5) NOT NULL DEFAULT 0,
				`block_type` varchar(32) NOT NULL,
				`content_json` mediumtext NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_cnb_news` (`news_id`,`sort_order`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
		);
	}

	public static function getCategoryKeys() {
		return array(
			self::CAT_TRANSFER,
			self::CAT_SPIEL_VORSCHAU,
			self::CAT_SPIEL_BERICHT,
			self::CAT_STATEMENT,
			self::CAT_PRESSE,
			self::CAT_SONDER,
		);
	}

	public static function pullFlash(WebSoccer $websoccer) {
		if (!isset($_SESSION['club_news_flash']) || !is_array($_SESSION['club_news_flash'])) {
			return;
		}
		$f = $_SESSION['club_news_flash'];
		unset($_SESSION['club_news_flash']);
		$type = isset($f['type']) ? (string) $f['type'] : 'success';
		if ($type !== 'info' && $type !== 'success' && $type !== 'warning' && $type !== 'error') {
			$type = 'success';
		}
		$websoccer->addFrontMessage(new FrontMessage($type, (string) ($f['title'] ?? ''), (string) ($f['message'] ?? '')));
	}

	public static function setFlash($type, $title, $message = '') {
		$_SESSION['club_news_flash'] = array('type' => $type, 'title' => $title, 'message' => $message);
	}


    public static function csrf(): string {
        return $_SESSION['rmd_club_news_csrf']??=bin2hex(random_bytes(32));
    }

    public static function checkCsrf(): void {
        $token=$_POST['club_news_csrf']??null;
        if (($_SERVER['REQUEST_METHOD']??'')!=='POST' || !is_string($token) || !hash_equals(self::csrf(),$token)) {
            throw new DomainException(getMessage('error_access_denied'));
        }
    }

    public static function studioSource(DbConnection $db,int $newsId): ?array {
        if (!$db->queryRows("SHOW TABLES LIKE 'club_news_studio'")) return null;
        return $db->queryRows("SELECT * FROM club_news_studio WHERE news_id=$newsId")[0]??null;
    }

    public static function assertStudioImported(DbConnection $db,int $newsId): void {
        $studio=self::studioSource($db,$newsId);
        if ($studio && empty($studio['legacy_imported'])) {
            throw new DomainException('Dieser Beitrag ist nach der Vereinsnews-Datenübernahme bearbeitbar.');
        }
    }

    public static function studioDocument(?array $source): array {
        return $source ? (json_decode((string)$source['document_json'],true)?:[]) : [];
    }

    private static function archivedBlockForView(WebSoccer $ws,DbConnection $db,array $block,int $club): array {
        $type=$block['type']??'';
        $ref=(int)($block['ref']??0);
        if (in_array($type,ClubPublishingObjects::TYPES,true)) {
            $snapshot=(array)($block['snapshot']??[]);
            if (!empty($snapshot) && !in_array($snapshot['visibility_mode']??'active',['background','disabled'],true) && ($block['source']??'')!=='archive') {
                return ['type'=>$type,'snapshot'=>$snapshot];
            }
            return [];
        }
        if (in_array($type,['text','question','callout','quote'],true)) {
            $html=$block['html']??htmlspecialchars($block['text']??'',ENT_QUOTES,'UTF-8');
            return ['type'=>$type,'html'=>PublicWebsiteService::cleanHtml($html,null,true),'attribution'=>$block['attribution']??''];
        }
        if ($type==='image' || $type==='gallery' || $type==='signature') {
            $media=$type==='signature'?[$block['signature_image']??[]]:($block['media']??[]);
            $urls=[];
            foreach ($media as $item) {
                if (!empty($item['file'])) $urls[]=self::uploadPublicPath($ws,$item['file']);
                elseif (($block['asset']??'')==='stadium' && !empty($item['url'])) $urls[]=$item['url'];
            }
            return ['type'=>$type,'urls'=>$urls,'caption'=>$block['caption']??'','signer'=>$block['signer']??'',
                'role'=>$block['signer_role']??'','strokes'=>$block['strokes']??[]];
        }
        return ['type'=>$type,'text'=>$block['text']??'','url'=>$block['url']??''];
    }

	public static function userCanManageClub(DbConnection $db, WebSoccer $websoccer, $vereinId) {
		if ($websoccer->getUser()->isAdmin()) {
			return TRUE;
		}
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		return $uid > 0 && class_exists('SocialFeedDataService') && SocialFeedDataService::userManagesClub($db, $uid, (int) $vereinId);
	}

	public static function getNewsById(DbConnection $db, $newsId) {
		$r = $db->querySelect('*', self::T_NEWS, 'id = %d AND published = 1', (int) $newsId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : NULL;
	}

	public static function getNewsByIdIncludingUnpublished(DbConnection $db, $newsId) {
		$r = $db->querySelect('*', self::T_NEWS, 'id = %d', (int) $newsId, 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : NULL;
	}

	public static function userCanEditNews(DbConnection $db, WebSoccer $websoccer, array $newsRow) {
		if ($websoccer->getUser()->isAdmin()) {
			return TRUE;
		}
		$vid = (int) ($newsRow['verein_id'] ?? 0);
		return self::userCanManageClub($db, $websoccer, $vid);
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getBlocksForNews(DbConnection $db, $newsId) {
		$out = array();
		$r = $db->querySelect('*', self::T_BLOCK, 'news_id = %d ORDER BY sort_order ASC, id ASC', (int) $newsId);
		while ($row = $r->fetch_array()) {
			$out[] = $row;
		}
		$r->free();
		return $out;
	}

	/**
	 * @return array<int,string>
	 */
	public static function collectImageFilenamesFromBlockRows(array $blockRows) {
		$files = array();
		foreach ($blockRows as $row) {
			if (!in_array(($row['block_type'] ?? ''), array(self::BLK_IMAGE, self::BLK_HERO_IMAGE), TRUE)) {
				continue;
			}
			$data = json_decode((string) ($row['content_json'] ?? '{}'), TRUE);
			if (!is_array($data)) {
				continue;
			}
			$f = trim((string) ($data['file'] ?? ''));
			if (strlen($f) && preg_match('/^[a-zA-Z0-9_.-]+$/', $f)) {
				$files[] = $f;
			}
		}
		return $files;
	}

	public static function deleteNews(DbConnection $db, WebSoccer $websoccer, $newsId) {
		$newsId = (int) $newsId;
		require_once __DIR__.'/ClubPublishingService.class.php';
		if ($studio=ClubPublishingService::get($db,$newsId)) {ClubPublishingService::archive($db,(int)$studio['verein_id'],$newsId);return;}

		// Keep files that may have shared references.
		$db->queryDelete(self::T_BLOCK, 'news_id = %d', $newsId);
		$db->queryDelete(self::T_NEWS, 'id = %d', $newsId);
	}

	/**
	 * Letzte Artikel (Startseite, alle Vereine).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getLatestForHome(WebSoccer $websoccer, DbConnection $db, $limit = 5, bool $loadCovers = true) {
		self::ensureSchema($db);
		$limit = $limit > 0 ? min(20, (int)$limit) : null;
		$from = self::T_NEWS . ' AS N INNER JOIN verein AS V ON V.id = N.verein_id LEFT JOIN liga AS L ON L.id = V.liga_id';
		$cols = array(
			'N.id' => 'id',
			'N.title' => 'title',
			'N.category' => 'category',
			'N.created_at' => 'created_at',
			'N.verein_id' => 'verein_id',
			'V.name' => 'verein_name',
			'V.kurz' => 'verein_kurz',
			'V.bild' => 'verein_bild',
			'V.liga_id' => 'liga_id',
			'L.land' => 'league_country',
		);
		$channel=$db->queryRows("SHOW TABLES LIKE 'club_news_studio'")?' AND NOT EXISTS (SELECT 1 FROM club_news_studio S WHERE S.news_id=N.id AND S.channel_royal=0)':'';
		$r = $db->querySelect($cols, $from, "N.published = 1 AND COALESCE(L.visibility_mode,'active') = 'active'".$channel." ORDER BY N.created_at DESC,N.id DESC", array(), $limit);
		$rows = array();
		while ($row = $r->fetch_array()) {
			$row['logo_url'] = LeagueNewsDataService::getClubPictureUrl($websoccer, $row['verein_bild'] ?? '');
			if ($loadCovers) $row['hero_image'] = self::getHeroImageUrlForNews($websoccer,$db,(int)$row['id']);
			$rows[] = $row;
		}
		$r->free();
		return $rows;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getNewsForClub(WebSoccer $websoccer, DbConnection $db, $vereinId, $limit = 30) {
		self::ensureSchema($db);
		$vereinId = (int) $vereinId;
		$limit = max(1, min(100, (int) $limit));
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, $vereinId)) {
			return array();
		}
		$from = self::T_NEWS . ' AS N INNER JOIN `user` AS U ON U.id = N.author_user_id';
		$cols = array(
			'N.id' => 'id',
			'N.title' => 'title',
			'N.category' => 'category',
			'N.created_at' => 'created_at',
			'U.nick' => 'author_nick',
		);
		$channel=$db->queryRows("SHOW TABLES LIKE 'club_news_studio'")?' AND NOT EXISTS (SELECT 1 FROM club_news_studio S WHERE S.news_id=N.id AND S.channel_club=0)':'';
		$r = $db->querySelect($cols, $from, 'N.verein_id = %d AND N.published = 1'.$channel.' ORDER BY N.created_at DESC', $vereinId, $limit);
		$rows = array();
		while ($row = $r->fetch_array()) {
			$rows[] = $row;
		}
		$r->free();
		return $rows;
	}

	/**
	 * Für Social-Feed-Linkauswahl (eigener Verein).
	 *
	 * @return array<int,array{id:int,title:string,created_at:int}>
	 */
	public static function getRecentForClubComposer(DbConnection $db, $vereinId, $max = 15) {
		self::ensureSchema($db);
		$vereinId = (int) $vereinId;
		$max = max(1, min(30, (int) $max));
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, $vereinId)) {
			return array();
		}
		$cols = array('N.id' => 'id', 'N.title' => 'title', 'N.created_at' => 'created_at');
		$from = self::T_NEWS . ' AS N';
		$r = $db->querySelect($cols, $from, 'N.verein_id = %d AND N.published = 1 ORDER BY N.created_at DESC', $vereinId, $max);
		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = array(
				'id' => (int) $row['id'],
				'title' => (string) $row['title'],
				'created_at' => (int) $row['created_at'],
			);
		}
		$r->free();
		return $out;
	}

	/**
	 * Abgeschlossene Spiele für Spiel-Block (Verein war beteiligt).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getFinishedMatchesForClubPicker(WebSoccer $websoccer, DbConnection $db, $vereinId, $limit = 35) {
		$vereinId = (int) $vereinId;
		$limit = max(1, min(80, (int) $limit));
		if ($vereinId < 1) {
			return array();
		}
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, $vereinId)) {
			return array();
		}
		$from = 'spiel AS M INNER JOIN verein AS HOME ON M.home_verein = HOME.id INNER JOIN verein AS GUEST ON M.gast_verein = GUEST.id';
		$cols = array(
			'M.id' => 'match_id',
			'M.datum' => 'match_date',
			'M.home_tore' => 'home_goals',
			'M.gast_tore' => 'guest_goals',
			'HOME.name' => 'home_name',
			'GUEST.name' => 'guest_name',
		);
		$r = $db->querySelect(
			$cols,
			$from,
			'M.berechnet = \'1\' AND (M.home_verein = %d OR M.gast_verein = %d) ORDER BY M.datum DESC',
			array($vereinId, $vereinId),
			$limit
		);
		$rows = array();
		while ($row = $r->fetch_array()) {
			$rows[] = $row;
		}
		$r->free();
		return $rows;
	}

	/**
	 * Spiele (inkl. Vorschau: noch nicht berechnet) für Spiel-Block (Verein war beteiligt).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getMatchesForClubPicker(WebSoccer $websoccer, DbConnection $db, $vereinId, $limit = 60) {
		$vereinId = (int) $vereinId;
		$limit = max(1, min(120, (int) $limit));
		if ($vereinId < 1) {
			return array();
		}
		$from = 'spiel AS M INNER JOIN verein AS HOME ON M.home_verein = HOME.id INNER JOIN verein AS GUEST ON M.gast_verein = GUEST.id';
		$cols = array(
			'M.id' => 'match_id',
			'M.datum' => 'match_date',
			'M.spieltag' => 'matchday',
			'M.berechnet' => 'berechnet',
			'M.home_tore' => 'home_goals',
			'M.gast_tore' => 'guest_goals',
			'HOME.name' => 'home_name',
			'GUEST.name' => 'guest_name',
		);
		$r = $db->querySelect(
			$cols,
			$from,
			"(M.home_verein = %d OR M.gast_verein = %d) ORDER BY M.datum DESC",
			array($vereinId, $vereinId),
			$limit
		);
		$rows = array();
		while ($row = $r->fetch_array()) {
			$rows[] = $row;
		}
		$r->free();
		return $rows;
	}

	public static function matchInvolvesClub(DbConnection $db, $spielId, $vereinId) {
		$spielId = (int) $spielId;
		$vereinId = (int) $vereinId;
		if ($spielId < 1 || $vereinId < 1) {
			return FALSE;
		}
		$r = $db->querySelect('id', 'spiel', 'id = %d AND (home_verein = %d OR gast_verein = %d) AND berechnet = \'1\'', array($spielId, $vereinId, $vereinId), 1);
		$ok = (bool) $r->fetch_array();
		$r->free();
		return $ok;
	}

	public static function uploadDirPhysical() {
		return BASE_FOLDER . '/uploads/' . self::UPLOAD_SUBDIR;
	}

	public static function uploadPublicPath(WebSoccer $websoccer, $basename) {
		$bn = basename((string) $basename);
		if (!strlen($bn)) {
			return '';
		}
		return rtrim($websoccer->getConfig('context_root'), '/') . '/uploads/' . self::UPLOAD_SUBDIR . '/' . $bn;
	}

	public static function ensureUploadDir() {
		$d = self::uploadDirPhysical();
		if (!is_dir($d)) {
			@mkdir($d, 0755, TRUE);
		}
	}

	/**
	 * @return string basename
	 */
	public static function processUploadedImage(WebSoccer $websoccer, $tmpPath, $originalName, bool $preserveTransparency = false) {
		if (!is_uploaded_file($tmpPath)) {
			throw new Exception(getMessage('club_news_err_upload'));
		}
		if (@filesize($tmpPath) > self::MAX_UPLOAD_BYTES) {
			throw new Exception(getMessage('club_news_err_file_too_big'));
		}
		$ext = strtolower(pathinfo((string) $originalName, PATHINFO_EXTENSION));
		if (!in_array($ext, array('jpg', 'jpeg', 'png', 'webp'), TRUE)) {
			throw new Exception(getMessage('club_news_err_file_type'));
		}
		$info = @getimagesize($tmpPath);
		$expectedMime=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'][$ext];
		if ($info === FALSE || ($info['mime']??'')!==$expectedMime || $info[0]*$info[1]>20000000) {
			throw new Exception(getMessage('club_news_err_file_type'));
		}
		self::ensureUploadDir();
		$usePng = $preserveTransparency && in_array($ext, ['png','webp'], true);
		$basename = 'cn_' . $websoccer->getNowAsTimestamp() . '_' . bin2hex(random_bytes(4)) . ($usePng ? '.png' : '.jpg');
		$target = self::uploadDirPhysical() . '/' . $basename;

		$im = NULL;
		if ($ext === 'png' && function_exists('imagecreatefrompng')) {
			$im = @imagecreatefrompng($tmpPath);
		} elseif ($ext === 'webp' && function_exists('imagecreatefromwebp')) {
			$im = @imagecreatefromwebp($tmpPath);
		} elseif (function_exists('imagecreatefromjpeg')) {
			$im = @imagecreatefromjpeg($tmpPath);
		}
		if ($im) {
			if ($usePng) imagesavealpha($im, true);
			$w = imagesx($im);
			$h = imagesy($im);
			$maxW = 1200;
			if ($w > $maxW && $w > 0) {
				$newW = $maxW;
				$newH = (int) round($h * ($maxW / $w));
				$dst = imagecreatetruecolor($newW, $newH);
				if ($dst) {
					if ($usePng) {
						imagealphablending($dst, false);
						imagesavealpha($dst, true);
					}
					imagecopyresampled($dst, $im, 0, 0, 0, 0, $newW, $newH, $w, $h);
					imagedestroy($im);
					$im = $dst;
				}
			}
			if (!($usePng ? imagepng($im, $target) : imagejpeg($im, $target, 85))) {
				imagedestroy($im);
				throw new Exception(getMessage('club_news_err_upload'));
			}
			imagedestroy($im);
			return $basename;
		}
		$storedExt = $ext === 'png' ? 'png' : ($ext === 'webp' ? 'webp' : 'jpg');
		$basename = 'cn_' . $websoccer->getNowAsTimestamp() . '_' . bin2hex(random_bytes(4)) . '.' . $storedExt;
		$target2 = self::uploadDirPhysical() . '/' . $basename;
		if (!@move_uploaded_file($tmpPath, $target2)) {
			throw new Exception(getMessage('club_news_err_upload'));
		}
		return $basename;
	}

	/**
	 * Roh-JSON aus dem Editor parsen (ohne Bild-Files).
	 *
	 * @return array<int,array<string,mixed>>|NULL
	 */
	public static function decodeRawBlocksJson($rawJson) {
		$raw = trim((string) $rawJson);
		if (!strlen($raw)) {
			return array();
		}
		$decoded = json_decode($raw, TRUE);
		if (!is_array($decoded)) {
			return NULL;
		}
		return $decoded;
	}

	/**
	 * @param array<int,array<string,mixed>>|NULL $files cn_images[] from $_FILES
	 * @return int news id
	 */
	public static function saveNewsWithBlocks(DbConnection $db, WebSoccer $websoccer, $vereinId, $newsId, $title, $category, array $rawBlocks, $files, $heroFile = NULL, $existingHero = '', $removeHero = FALSE, $published = 1, $publishTimestamp = 0, $tags = '') {
		self::ensureSchema($db);
		$vereinId = (int) $vereinId;
		$newsId = (int) $newsId;
		$uid = (int) ($websoccer->getUser()->id ?? 0);
		$source=$newsId>0?self::studioSource($db,$newsId):null;
		if ($source && empty($source['legacy_imported'])) self::assertStudioImported($db,$newsId);
		if ($uid < 1) {
			throw new Exception(getMessage('error_access_denied'));
		}
		if (!self::userCanManageClub($db, $websoccer, $vereinId)) {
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

		$oldRows=$newsId>0?self::getBlocksForNews($db,$newsId):[];
		if ($newsId>0) {
			$existing=self::getNewsByIdIncludingUnpublished($db,$newsId);
			if (!$existing || (int)$existing['verein_id']!==$vereinId || !self::userCanEditNews($db,$websoccer,$existing)) {
				throw new DomainException(getMessage('error_access_denied'));
			}
		}
		$oldFiles=self::collectImageFilenamesFromBlockRows($oldRows);
		$legacyIndexes=[];
		foreach ($oldRows as $oldRow) {
			if ($oldRow['block_type']==='studio_legacy') {
				$oldContent=json_decode($oldRow['content_json'],true);
				$legacyIndexes[(int)($oldContent['index']??-1)]=true;
			}
		}
		$studioBlocks=self::studioDocument($source)['blocks']??[];
		$existingHero = basename(trim((string) $existingHero));
		$heroBasename = '';
		if (!$removeHero && strlen($existingHero) && preg_match('/^[a-zA-Z0-9_.-]+$/', $existingHero) && in_array($existingHero,$oldFiles,true)) {
			$heroBasename = $existingHero;
		}
		if ($heroFile !== NULL && isset($heroFile['error']) && (int) $heroFile['error'] === UPLOAD_ERR_OK) {
			$heroBasename = self::processUploadedImage($websoccer, $heroFile['tmp_name'], isset($heroFile['name']) ? $heroFile['name'] : '');
		}

		$imageSlot = 0;
		$merged = array();
		if (strlen($heroBasename)) {
			$merged[] = array('type' => self::BLK_HERO_IMAGE, 'content' => array('file' => $heroBasename));
		}
		$tags = substr(trim((string) $tags), 0, 500);
		$merged[] = array('type' => self::BLK_META, 'content' => array('tags' => $tags));
		foreach ($rawBlocks as $index=>$row) {
			if (!is_array($row)) {
				continue;
			}
			$type = isset($row['type']) ? (string) $row['type'] : '';
			$content = isset($row['content']) && is_array($row['content']) ? $row['content'] : array();
			if ($type === self::BLK_IMAGE) {
				$caption = isset($content['caption']) ? trim((string) $content['caption']) : '';
				if (strlen($caption) > 500) {
					$caption = substr($caption, 0, 500);
				}
				$existingFile = isset($content['file']) ? trim((string) $content['file']) : '';
				$basename = '';
				if ($files !== NULL && isset($files['tmp_name']) && is_array($files['tmp_name'])) {
					$tmpArr = $files['tmp_name'];
					$errArr = isset($files['error']) && is_array($files['error']) ? $files['error'] : array();
					$nameArr = isset($files['name']) && is_array($files['name']) ? $files['name'] : array();
					if (isset($tmpArr[$imageSlot]) && isset($errArr[$imageSlot]) && (int) $errArr[$imageSlot] === UPLOAD_ERR_OK) {
						$basename = self::processUploadedImage($websoccer, $tmpArr[$imageSlot], isset($nameArr[$imageSlot]) ? $nameArr[$imageSlot] : '');
					}
				}
				$imageSlot++;
				if (!strlen($basename)) {
					if (strlen($existingFile) && preg_match('/^[a-zA-Z0-9_.-]+$/', $existingFile) && in_array($existingFile,$oldFiles,true)) {
						$basename = $existingFile;
					} else {
						continue;
					}
				}
				$merged[] = array('type' => $type, 'content' => array('file' => $basename, 'caption' => $caption));
				continue;
			}
			if ($type==='gallery') {
				$previousGalleryFiles=[];
				foreach ($oldRows as $oldRow) {
					if ($oldRow['block_type']!=='gallery') continue;
					foreach (json_decode($oldRow['content_json'],true)['images']??[] as $image) {
						$previousGalleryFiles[(string)($image['file']??'')]=true;
					}
				}
				$uploads=$_FILES['cn_gallery_images_'.(int)$index]??[];
				$images=[];
				$slot=0;
				foreach (array_slice((array)($content['images']??[]),0,10) as $image) {
					$file=$image['file']??'';
					if ($file==='__upload__') {
						$file=($uploads['error'][$slot]??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK
							? self::processUploadedImage($websoccer,$uploads['tmp_name'][$slot],$uploads['name'][$slot]) : '';
						$slot++;
					} elseif (!isset($previousGalleryFiles[$file])) {
						$file='';
					}
					if ($file!=='') $images[]=['file'=>$file,'caption'=>$image['caption']??''];
				}
				$content['images']=$images;
			}
			if ($type==='studio_legacy') {
				$index=(int)($content['index']??-1);
				if (!isset($legacyIndexes[$index],$studioBlocks[$index])) throw new DomainException('Unbekannter übernommener Inhalt.');
				$block=$studioBlocks[$index];
				$ref=(int)($block['ref']??0);
				if ($published && $ref && in_array($block['type'],ClubPublishingObjects::TYPES,true)
					&& !ClubPublishingObjects::find($db,$websoccer,$vereinId,$block['type'],'',$ref,['scope'=>'world','source'=>$block['source']??''])
					&& empty($existing['published'])) {
					throw new DomainException('Ein übernommenes Spielweltobjekt ist nicht zur Veröffentlichung freigegeben.');
				}
				$merged[]=['type'=>$type,'content'=>['index'=>$index]];
				continue;
			}
			$norm = self::normalizeBlockContent($type, $content, $vereinId, $db, $category);
			if ($type===self::BLK_TEXT && isset($norm['body'])) {
				foreach ($oldRows as $oldRow) {
					if ($oldRow['block_type']!==self::BLK_TEXT) continue;
					$previous=json_decode($oldRow['content_json'],true);
					if (($previous['body']??null)===$norm['body'] && !empty($previous['studio_html'])) {
						$norm['studio_html']=$previous['studio_html'];
						break;
					}
				}
			}
			if ($norm !== NULL) {
				$merged[] = array('type' => $type, 'content' => $norm);
			}
		}

		$imgBlocks = 0;
		foreach ($merged as $m) {
			if ($m['type'] === self::BLK_IMAGE) {
				$imgBlocks++;
			}
		}
		if ($imgBlocks > self::MAX_IMAGES_PER_ARTICLE) {
			throw new Exception(getMessage('club_news_err_too_many_images'));
		}

		if (count($merged) <= (strlen($heroBasename) ? 2 : 1)) {
			throw new Exception(getMessage('club_news_error_no_blocks'));
		}

		$now = $websoccer->getNowAsTimestamp();
		$publishTimestamp = (int) $publishTimestamp > 0 ? (int) $publishTimestamp : $now;
		$published = (int) $published === 1 ? 1 : 0;
		$db->connection->begin_transaction();
		try {
			$db->queryRows('SELECT id FROM verein WHERE id='.$vereinId.' FOR UPDATE');
			if (!self::userCanManageClub($db,$websoccer,$vereinId)) {
				throw new DomainException(getMessage('error_access_denied'));
			}
			if ($newsId > 0) {
				$existing = self::getNewsByIdIncludingUnpublished($db, $newsId);
				if (!$existing || (int) $existing['verein_id'] !== $vereinId) {
					throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
				}
				if (!self::userCanEditNews($db, $websoccer, $existing)) {
					throw new Exception(getMessage('error_access_denied'));
				}
				$oldRows = self::getBlocksForNews($db, $newsId);
				$oldFiles = self::collectImageFilenamesFromBlockRows($oldRows);
				$db->queryDelete(self::T_BLOCK, 'news_id = %d', $newsId);
				$db->queryUpdate(array(
					'title' => $title,
					'category' => $category,
					'created_at' => (string) $publishTimestamp,
					'updated_at' => (string) $now,
					'published' => (string) $published,
				), self::T_NEWS, 'id = %d', $newsId);
			} else {
				$db->queryInsert(array(
					'verein_id' => (string) $vereinId,
					'title' => $title,
					'author_user_id' => (string) $uid,
					'category' => $category,
					'created_at' => (string) $publishTimestamp,
					'updated_at' => (string) $now,
					'published' => (string) $published,
				), self::T_NEWS);
				$newsId = (int) $db->getLastInsertedId();
			}
	
			$sort = 0;
			foreach ($merged as $block) {
				$type = $block['type'];
				$payload = $block['content'];
				$db->queryInsert(array(
					'news_id' => (string) $newsId,
					'sort_order' => (string) $sort,
					'block_type' => $type,
					'content_json' => LeagueNewsDataService::encodeJsonForDbColumn($payload),
				), self::T_BLOCK);
				$sort++;
			}
	
			$db->connection->commit();
			return $newsId;
		} catch (Throwable $e) {
			$db->connection->rollback();
			throw $e;
		}
	}

	/**
	 * @param array<string,mixed> $content
	 * @return array<string,mixed>|NULL
	 */
	private static function normalizeBlockContent($type, array $content, $vereinId, DbConnection $db, $category) {
		switch ($type) {
			case self::BLK_TEXT:
				$body = isset($content['body']) ? trim((string) $content['body']) : '';
				if (!strlen($body)) {
					return NULL;
				}
				if (strlen($body) > self::MAX_TEXT) {
					$body = substr($body, 0, self::MAX_TEXT);
				}
				return array('body' => $body);

			case self::BLK_QUOTE:
				$body = isset($content['body']) ? trim((string) $content['body']) : '';
				if (!strlen($body)) {
					return NULL;
				}
				if (strlen($body) > 1500) {
					$body = substr($body, 0, 1500);
				}
				$attr = isset($content['attribution']) ? trim((string) $content['attribution']) : '';
				$personName = isset($content['person_name']) ? trim((string) $content['person_name']) : $attr;
				if (!strlen($personName)) {
					$personName = $attr;
				}
				if (strlen($attr) > 200) {
					$attr = substr($attr, 0, 200);
				}
				if (strlen($personName) > 200) {
					$personName = substr($personName, 0, 200);
				}
				$personType = isset($content['person_type']) ? trim((string) $content['person_type']) : 'default';
				if (!in_array($personType, array('trainer', 'player', 'goalkeeper', 'board', 'default'), TRUE)) {
					$personType = 'default';
				}
				return array(
					'body' => $body,
					'attribution' => $attr,
					'person_name' => $personName,
					'role' => substr(trim((string) ($content['role'] ?? '')), 0, 200),
					'person_type' => $personType,
					'player_id' => (int) ($content['player_id'] ?? 0),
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

			case self::BLK_CLUB_LOGO:
				return array('verein_id' => (int) $vereinId);

			case self::BLK_MATCH:
				$sid = isset($content['spiel_id']) ? (int) $content['spiel_id'] : 0;
				if ($sid < 1 || !self::matchInvolvesClubByCategory($db, $sid, $vereinId, $category)) {
					return NULL;
				}
				return array('spiel_id' => $sid);

			case 'player_card':
				$players = isset($content['players']) && is_array($content['players']) ? $content['players'] : array();
				$clean = array();
				foreach ($players as $p) {
					if (!is_array($p)) continue;
					$name = trim((string) ($p['name'] ?? ''));
					if (!strlen($name)) continue;
					$playerId=(int)($p['player_id']??0);
					if ($playerId && !RmdSpotlightService::query($db,"SELECT P.id FROM spieler P
                        LEFT JOIN verein V ON V.id=P.verein_id LEFT JOIN liga L ON L.id=V.liga_id
                        WHERE P.id=? AND ".LeagueVisibilityService::publicPlayerLeagueWhere(),[$playerId])) {
                        throw new DomainException('Der ausgewählte Spieler ist nicht öffentlich verfügbar.');
                    }
					$transferId=(int)($p['transfer_id']??0);
					if ($transferId) {
						$transfer=RmdSpotlightService::query($db,"SELECT T.id,T.datum,T.buyer_club_id,T.seller_club_id,B.name buyer,S.name seller
                            FROM transfer T LEFT JOIN verein B ON B.id=T.buyer_club_id LEFT JOIN verein S ON S.id=T.seller_club_id
                            LEFT JOIN liga BL ON BL.id=B.liga_id LEFT JOIN liga SL ON SL.id=S.liga_id
                            WHERE T.id=? AND T.spieler_id=? AND (B.id=? OR S.id=?) AND T.datum BETWEEN 1 AND UNIX_TIMESTAMP()
                            AND ".LeagueVisibilityService::publicLeagueWhere('BL').' AND '.LeagueVisibilityService::publicLeagueWhere('SL'),
                            [$transferId,$playerId,$vereinId,$vereinId])[0]??null;
						if (!$transfer) throw new DomainException('Der ausgewählte Transfer ist nicht öffentlich verfügbar.');
						$p['transfer_direction']=(int)$transfer['buyer_club_id']===$vereinId?'in':'out';
						$p['other_club']=$p['transfer_direction']==='in'?$transfer['seller']:$transfer['buyer'];
						$p['transfer_date']=(int)$transfer['datum'];
					}
					$direction = isset($p['transfer_direction']) ? trim((string) $p['transfer_direction']) : '';
					if ($direction !== 'in' && $direction !== 'out') {
						$direction = '';
					}
					$label = substr(trim((string) ($p['label'] ?? '')), 0, 80);
					if (!strlen($label) && $direction === 'in') {
						$label = 'Neuzugang';
					} elseif (!strlen($label) && $direction === 'out') {
						$label = 'Abgang';
					}
					$otherClub = substr(trim((string) ($p['other_club'] ?? $p['prev_club'] ?? '')), 0, 120);
					$clean[] = array(
						'player_id'   => $playerId,
						'transfer_id' => $transferId,
						'transfer_date' => $transferId?(int)$p['transfer_date']:0,
						'name'        => substr($name, 0, 100),
						'number'      => (string) ($p['number'] ?? ''),
						'position'    => substr(trim((string) ($p['position'] ?? '')), 0, 40),
						'nationality' => substr(trim((string) ($p['nationality'] ?? '')), 0, 40),
						'age'         => (string) ($p['age'] ?? ''),
						'market_value'=> (string) ($p['market_value'] ?? ''),
						'strength'    => (string) ($p['strength'] ?? ''),
						'contract_end'=> substr(trim((string) ($p['contract_end'] ?? '')), 0, 20),
						'label'       => $label,
						'transfer_direction' => $direction,
						'other_club'  => $otherClub,
						'prev_club'   => ($direction === 'in') ? $otherClub : '',
					);
					if (count($clean) >= 2) break;
				}
				if (!count($clean)) return NULL;
				$blockLabel = substr(trim((string) ($content['label'] ?? '')), 0, 80);
				return array('players' => $clean, 'label' => $blockLabel);

			case 'heading':
				$text = substr(trim((string) ($content['text'] ?? '')), 0, 300);
				if (!strlen($text)) return NULL;
				$level = in_array((int) ($content['level'] ?? 3), array(2, 3)) ? (int) $content['level'] : 3;
				return array('text' => $text, 'level' => $level);

			case 'gallery':
				$images = isset($content['images']) && is_array($content['images']) ? $content['images'] : array();
				$clean_imgs = array();
				foreach ($images as $img) {
					if (!is_array($img)) continue;
					$file = trim((string) ($img['file'] ?? ''));
					if (!strlen($file) || !preg_match('/^[a-zA-Z0-9_.-]+$/D', $file)) continue;
					$clean_imgs[] = array('file' => $file, 'caption' => substr(trim((string) ($img['caption'] ?? '')), 0, 300));
					if (count($clean_imgs) >= 12) break;
				}
				if (!count($clean_imgs)) return NULL;
				return array('images' => $clean_imgs);

			default:
				return NULL;
		}
	}

	private static function matchInvolvesClubByCategory(DbConnection $db, $spielId, $vereinId, $category) {
		$spielId = (int) $spielId;
		$vereinId = (int) $vereinId;
		$category = (string) $category;
		if ($spielId < 1 || $vereinId < 1) {
			return FALSE;
		}
		$where = 'id = %d AND (home_verein = %d OR gast_verein = %d)';
		$params = array($spielId, $vereinId, $vereinId);
		if ($category === self::CAT_SPIEL_BERICHT) {
			$where .= " AND berechnet = '1'";
		} elseif ($category === self::CAT_SPIEL_VORSCHAU) {
			$where .= " AND berechnet != '1'";
		}
		$r = $db->querySelect('id', 'spiel', $where, $params, 1);
		$ok = (bool) $r->fetch_array();
		$r->free();
		return $ok;
	}

	/**
	 * @return array<int,array{type:string,content:array<string,mixed>}>
	 */
	public static function decodeBlocksFromRows(WebSoccer $websoccer, DbConnection $db, array $blockRows, $contextVereinId = 0) {
		$out = array();
		$sourceBlocks=null;
		foreach ($blockRows as $row) {
			$type = (string) ($row['block_type'] ?? '');
			$json = isset($row['content_json']) ? (string) $row['content_json'] : '{}';
			$data = json_decode($json, TRUE);
			if (!is_array($data)) {
				$data = array();
			}
			if ($type==='studio_legacy') {
				$sourceBlocks??=self::studioDocument(self::studioSource($db,(int)$row['news_id']))['blocks']??[];
				$data=self::archivedBlockForView($websoccer,$db,$sourceBlocks[(int)($data['index']??-1)]??[],(int)$contextVereinId);
			}
			$out[] = self::enrichBlockForView($websoccer, $db, $type, $data, (int) $contextVereinId);
		}
		return $out;
	}

	/**
	 * @param array<string,mixed> $content
	 * @return array{type:string,content:array<string,mixed>}
	 */
	private static function enrichBlockForView(WebSoccer $websoccer, DbConnection $db, $type, array $content, $contextVereinId) {
		switch ($type) {
			case self::BLK_TEXT:
				if (!empty($content['studio_html'])) $content['studio_html']=PublicWebsiteService::cleanHtml($content['studio_html'],null,true);
				break;
			case self::BLK_IMAGE:
				if (!empty($content['file'])) {
					$content['url'] = self::uploadPublicPath($websoccer, $content['file']);
				}
				break;
			case self::BLK_CLUB_LOGO:
				$vid = (int) ($content['verein_id'] ?? $contextVereinId);
				if ($vid > 0) {
					$t = TeamsDataService::getTeamById($websoccer, $db, $vid);
					$content['club_name'] = isset($t['team_name']) ? $t['team_name'] : '';
					$content['logo_url'] = LeagueNewsDataService::getClubPictureUrl($websoccer, $t['team_logo'] ?? '');
				}
				break;
			case self::BLK_MATCH:
				$sid = isset($content['spiel_id']) ? (int) $content['spiel_id'] : 0;
				if ($sid > 0) {
					$content = array_merge($content, self::buildMatchBlockView($websoccer, $db, $sid));
				}
				break;
			case 'gallery':
				foreach ($content['images']??[] as $i=>$image) {
					if (!empty($image['file'])) $content['images'][$i]['url']=self::uploadPublicPath($websoccer,$image['file']);
				}
				break;
			case self::BLK_QUOTE:
				$content = self::enrichQuoteBlockForView($websoccer, $db, $content, $contextVereinId);
				break;
			case 'player_card':
				$players = isset($content['players']) && is_array($content['players']) ? $content['players'] : array();
				$enrichedPlayers = array();
				foreach ($players as $pl) {
					if (!is_array($pl)) {
						continue;
					}
					$enrichedPlayers[] = self::enrichPlayerCardEntryForView($websoccer, $db, $pl, $contextVereinId);
				}
				$content['players'] = $enrichedPlayers;
				break;
			default:
				break;
		}
		return array('type' => $type, 'content' => $content);
	}

	public static function getPlayerPictureUrl(WebSoccer $websoccer, $pictureFile) {
		$f = trim((string) $pictureFile);
		if (!strlen($f)) {
			return '';
		}
		return rtrim($websoccer->getConfig('context_root'), '/') . '/uploads/player/' . $f;
	}

	private static function isBrokenPlayerPictureUrl($url) {
		$url = trim((string) $url);
		return $url !== '' && strpos($url, '/uploads/player_pictures/') !== FALSE;
	}

	private static function resolvePlayerPictureFile(DbConnection $db, $vereinId, $playerId = 0, $playerName = '') {
		$playerId = (int) $playerId;
		$vereinId = (int) $vereinId;
		if ($playerId > 0) {
			$r = $db->querySelect('picture', 'spieler', 'id = %d', $playerId, 1);
			$row = $r->fetch_array();
			$r->free();
			return $row && !empty($row['picture']) ? (string) $row['picture'] : '';
		}
		$playerName = trim((string) $playerName);
		if ($playerName === '' || $vereinId < 1) {
			return '';
		}
		$r = $db->querySelect(
			'picture',
			'spieler',
			'verein_id = %d AND status = \'1\' AND (kunstname = \'%s\' OR CONCAT(vorname,\' \',nachname) = \'%s\' OR nachname = \'%s\')',
			array($vereinId, $playerName, $playerName, $playerName),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return $row && !empty($row['picture']) ? (string) $row['picture'] : '';
	}

	/**
	 * @param array<string,mixed> $content
	 * @return array<string,mixed>
	 */
	private static function enrichQuoteBlockForView(WebSoccer $websoccer, DbConnection $db, array $content, $vereinId) {
		$playerId = (int) ($content['player_id'] ?? 0);
		$personName = trim((string) ($content['person_name'] ?? $content['attribution'] ?? ''));
		$storedImage = trim((string) ($content['person_image'] ?? $content['person_picture'] ?? $content['person_bild'] ?? ''));
		if (self::isBrokenPlayerPictureUrl($storedImage)) {
			$storedImage = '';
		}
		$pictureFile = self::resolvePlayerPictureFile($db, $vereinId, $playerId, $personName);
		if ($pictureFile !== '') {
			$content['person_image'] = self::getPlayerPictureUrl($websoccer, $pictureFile);
		} elseif ($storedImage !== '' && !self::isBrokenPlayerPictureUrl($storedImage)) {
			$content['person_image'] = $storedImage;
		} else {
			$content['person_image'] = '';
		}
		if ($personName !== '' && empty($content['person_name'])) {
			$content['person_name'] = $personName;
		}
		return $content;
	}

	/**
	 * @param array<string,mixed> $pl
	 * @return array<string,mixed>
	 */
	private static function enrichPlayerCardEntryForView(WebSoccer $websoccer, DbConnection $db, array $pl, $vereinId) {
		$playerId = (int) ($pl['player_id'] ?? 0);
		if (!empty($pl['transfer_id'])) {
			$transfers = TransfermarketFeedService::getFeedTransfers($websoccer,$db,[
				'transfer_id'=>(int)$pl['transfer_id'], 'season_end'=>$websoccer->getNowAsTimestamp()
			],0,1);
			if ($transfers && (int)$transfers[0]['player_id'] === $playerId) {
				$pl['transfer_card'] = $transfers[0];
			}
		}
		$storedImage = trim((string) ($pl['image_url'] ?? ''));
		if (self::isBrokenPlayerPictureUrl($storedImage)) {
			$storedImage = '';
		}

		if ($playerId>0 && !LeagueVisibilityService::canUserSeePlayer($db,$playerId,null)) {
			return self::applyPlayerCardTransferMeta($pl);
		}
		if ($playerId > 0 && class_exists('PlayersDataService')) {
			$p = PlayersDataService::getPlayerById($websoccer, $db, $playerId);
			if (!empty($p['player_id'])) {
				$pic = trim((string) ($p['player_picture'] ?? ''));
				if ($pic !== '') {
					$pl['image_url'] = self::getPlayerPictureUrl($websoccer, $pic);
				} elseif ($storedImage !== '') {
					$pl['image_url'] = $storedImage;
				} else {
					$pl['image_url'] = '';
				}

				if (empty($pl['name'])) {
					$pseudo = trim((string) ($p['player_pseudonym'] ?? ''));
					$pl['name'] = strlen($pseudo) ? $pseudo : trim((string) ($p['player_firstname'] ?? '') . ' ' . (string) ($p['player_lastname'] ?? ''));
				}
				if (empty($pl['position']) && !empty($p['player_position'])) {
					$pl['position'] = (string) $p['player_position'];
				}
				if (empty($pl['nationality']) && !empty($p['player_nationality'])) {
					$pl['nationality'] = (string) $p['player_nationality'];
				}
				if (empty($pl['age']) && isset($p['player_age'])) {
					$pl['age'] = (string) (int) $p['player_age'];
				}
				if (empty($pl['strength']) && isset($p['player_strength'])) {
					$pl['strength'] = (string) round((float) $p['player_strength']);
				}
				if (empty($pl['market_value'])) {
					$mv = PlayersDataService::getMarketValue($websoccer, $p);
					if ($mv > 0) {
						$pl['market_value'] = MarketValuePresentationService::format($mv, getConfig('game_currency', '€'));
					}
				}
				$flag = PlayersDataService::getFlagFilename($p['player_nationality'] ?? '');
				if ($flag !== '') {
					$pl['flag_url'] = rtrim($websoccer->getConfig('context_root'), '/') . '/img/flags/players/' . $flag . '.png';
				}
				if (empty($pl['transfer_id'])) {
					$pl['club_name'] = $p['team_name'] ?? '';
					$pl['club_id'] = (int)($p['team_id'] ?? 0);
					$pl['club_logo'] = LeagueNewsDataService::getClubPictureUrl($websoccer,$p['team_logo'] ?? '');
					$config = PlayerProfilePolicyService::load($db);
					$public = ['logged'=>true,'own'=>false,'admin'=>false];
					if (!PlayerProfilePolicyService::allowed('overall',$config,$public)) unset($pl['strength']);
					if (!PlayerProfilePolicyService::allowed('market_value',$config,$public)) unset($pl['market_value']);
					if (!PlayerProfilePolicyService::allowed('contract_length',$config,$public)) unset($pl['contract_end']);
					if (PlayerProfilePolicyService::allowed('overall',$config,$public) && isset($p['player_strength'])) {
						$pl['strength'] = number_format((float)$p['player_strength'], 1, ',', '.');
					}
				}
				return self::applyPlayerCardTransferMeta($pl);
			}
		}

		$pictureFile = self::resolvePlayerPictureFile($db, $vereinId, $playerId, (string) ($pl['name'] ?? ''));
		if ($pictureFile === '' && $playerId > 0) {
			$pictureFile = self::resolvePlayerPictureFile($db, 0, $playerId, '');
		}
		if ($pictureFile !== '') {
			$pl['image_url'] = self::getPlayerPictureUrl($websoccer, $pictureFile);
		} elseif ($storedImage !== '') {
			$pl['image_url'] = $storedImage;
		} else {
			$pl['image_url'] = '';
		}
		return self::applyPlayerCardTransferMeta($pl);
	}

	/**
	 * @param array<string,mixed> $pl
	 * @return array<string,mixed>
	 */
	private static function applyPlayerCardTransferMeta(array $pl) {
		$direction = trim((string) ($pl['transfer_direction'] ?? ''));
		if ($direction === 'in' && empty($pl['label'])) {
			$pl['label'] = 'Neuzugang';
		} elseif ($direction === 'out' && empty($pl['label'])) {
			$pl['label'] = 'Abgang';
		}
		if ($direction === 'in' && empty($pl['prev_club']) && !empty($pl['other_club'])) {
			$pl['prev_club'] = (string) $pl['other_club'];
		}
		return $pl;
	}

	public static function enrichClubForView(WebSoccer $websoccer, DbConnection $db, array $team) {
		if (!count($team)) {
			return $team;
		}
		$team['logo_url'] = LeagueNewsDataService::getClubPictureUrl($websoccer, $team['team_logo'] ?? '');
		$teamId = (int) ($team['team_id'] ?? 0);
		if ($teamId > 0 && class_exists('StadiumsDataService')) {
			$stadium = StadiumsDataService::getStadiumByTeamId($websoccer, $db, $teamId);
			$pic = trim((string) ($stadium['picture'] ?? ''));
			if ($pic !== '') {
				$team['stadium_image'] = rtrim($websoccer->getConfig('context_root'), '/') . '/uploads/stadium/' . $pic;
			}
		}
		return $team;
	}

	public static function getHeroImageUrlForNews(WebSoccer $websoccer, DbConnection $db, $newsId, $fallbackUrl = '') {
		$newsId = (int) $newsId;
		if ($newsId < 1) {
			return '';
		}

		$rows = self::getBlocksForNews($db, $newsId);
		foreach ($rows as $row) {
			if (($row['block_type'] ?? '') !== self::BLK_HERO_IMAGE) {
				continue;
			}
			$data = json_decode((string) ($row['content_json'] ?? '{}'), TRUE);
			if (is_array($data) && !empty($data['file'])) {
				return self::uploadPublicPath($websoccer, $data['file']);
			}
		}
		foreach ($rows as $row) {
			if (($row['block_type'] ?? '') !== self::BLK_IMAGE) {
				continue;
			}
			$data = json_decode((string) ($row['content_json'] ?? '{}'), TRUE);
			if (!is_array($data) || empty($data['file'])) {
				continue;
			}
			return self::uploadPublicPath($websoccer, $data['file']);
		}
		$fallbackUrl = trim((string) $fallbackUrl);
		return $fallbackUrl;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function getFurtherNewsForClub(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $vereinId, $excludeNewsId, $limit = 4) {
		self::ensureSchema($db);
		$vereinId = (int) $vereinId;
		$excludeNewsId = (int) $excludeNewsId;
		$limit = max(1, min(8, (int) $limit));
		if ($vereinId < 1) {
			return array();
		}
		$cols = array(
			'N.id' => 'id',
			'N.title' => 'title',
			'N.category' => 'category',
			'N.created_at' => 'created_at',
			'N.verein_id' => 'verein_id',
		);
		$r = $db->querySelect(
			$cols,
			self::T_NEWS . ' AS N',
			'N.verein_id = %d AND N.published = 1 AND N.id != %d ORDER BY N.created_at DESC',
			array($vereinId, $excludeNewsId),
			$limit
		);
		$out = array();
		while ($row = $r->fetch_array()) {
			$ts = (int) ($row['created_at'] ?? 0);
			$out[] = array(
				'id' => (int) $row['id'],
				'title' => (string) $row['title'],
				'category' => (string) $row['category'],
				'verein_id' => (int) $row['verein_id'],
				'created_at' => $ts,
				'date_formatted' => $websoccer->getFormattedDatetime($ts, $i18n),
				'hero_image' => self::getHeroImageUrlForNews($websoccer, $db, (int) $row['id']),
			);
		}
		$r->free();
		return $out;
	}

	/**
	 * @return array<string,mixed>
	 */
	public static function buildMatchBlockView(WebSoccer $websoccer, DbConnection $db, $spielId) {
		$visibility=LeagueVisibilityService::publicFixtureWhere($db);
		if (!RmdSpotlightService::query($db,"SELECT M.id FROM spiel M JOIN verein H ON H.id=M.home_verein
            JOIN verein G ON G.id=M.gast_verein LEFT JOIN liga L ON L.id=COALESCE(NULLIF(M.liga_id,0),H.liga_id)
            WHERE M.id=? AND $visibility",[(int)$spielId])) return ['unavailable'=>true];
		$m = MatchesDataService::getMatchById($websoccer, $db, $spielId, TRUE, TRUE);
		if (empty($m['match_id'])) {
			return array('unavailable' => TRUE);
		}
		$homeId = (int) $m['match_home_id'];
		$guestId = (int) $m['match_guest_id'];
		$out = array(
			'spiel_id' => (int)$spielId,
			'home_name' => (string) ($m['match_home_name'] ?? ''),
			'guest_name' => (string) ($m['match_guest_name'] ?? ''),
			'home_logo_url' => LeagueNewsDataService::getClubPictureUrl($websoccer, $m['match_home_picture'] ?? ''),
			'guest_logo_url' => LeagueNewsDataService::getClubPictureUrl($websoccer, $m['match_guest_picture'] ?? ''),
			'score' => ((int) ($m['match_goals_home'] ?? 0)) . ':' . ((int) ($m['match_goals_guest'] ?? 0)),
			'date_label' => isset($m['match_date']) ? date('d.m.Y H:i', (int) $m['match_date']) : '',
			'scorers_home' => array(),
			'scorers_guest' => array(),
			'best_home' => '',
			'best_guest' => '',
		);
		if (!MediaCenterDataService::isPublicMatchFinished($db,$spielId)) {
			$out['score']='–';
			return $out;
		}
		$i18n = I18n::getInstance(getConfig('supported_languages'));
		$events = MatchesDataService::getMatchReportMessages($websoccer, $db, $i18n, $spielId);
		$goals = (new MatchDetailsModel($db, $i18n, $websoccer))->extractGoalEvents($events, $m);
		foreach ($goals as &$goal) {
			$goal['minute_label'] = LiveMatchPresentationService::minuteLabel($goal['minute'], $m);
		}
		unset($goal);
		$out['goal_events'] = $goals;
		if ($events) {
			$center = MatchCenterDataService::buildForMatch($websoccer, $db, $i18n, $m, $spielId, $events);
			$stats = $center['quick_stats'] ?? [];
			if (!empty($stats['possession_recorded'])) {
				$out['stats']['Ballbesitz'] = [$stats['possession_home'].' %', $stats['possession_guest'].' %'];
			}
			foreach (['shots'=>'Torschüsse','shots_on_target'=>'Schüsse aufs Tor','xg'=>'Expected Goals'] as $key=>$label) {
				if (isset($stats[$key.'_home'], $stats[$key.'_guest'])) {
					$out['stats'][$label] = [$stats[$key.'_home'], $stats[$key.'_guest']];
				}
			}
		}
		$out['finished'] = true;
		$out['venue'] = $m['match_stadium_name'] ?? '';
		$q = 'SELECT S.tore, S.assists, S.note, S.team_id, P.vorname, P.nachname, P.kunstname AS pseudonym '
			. 'FROM spiel_berechnung S INNER JOIN spieler P ON P.id = S.spieler_id '
			. 'WHERE S.spiel_id = ' . (int) $spielId . ' AND S.minuten_gespielt > 0 '
			. 'ORDER BY S.tore DESC, S.assists DESC, S.note DESC';
		$r = @$db->connection->query($q);
		$bestH = array('n' => 0.0, 'name' => '');
		$bestG = array('n' => 0.0, 'name' => '');
		if ($r) {
			while ($row = $r->fetch_array()) {
				$tid = (int) $row['team_id'];
				$name = self::_playerName($row);
				$tore = (int) $row['tore'];
				if ($tore > 0) {
					$line = $name . ($tore > 1 ? ' (' . $tore . ')' : '');
					if ($tid === $homeId) {
						$out['scorers_home'][] = $line;
					} elseif ($tid === $guestId) {
						$out['scorers_guest'][] = $line;
					}
				}
				$note = (float) $row['note'];
				if ($note > 0) {
					if ($tid === $homeId && $note > $bestH['n']) {
						$bestH = array('n' => $note, 'name' => $name);
					}
					if ($tid === $guestId && $note > $bestG['n']) {
						$bestG = array('n' => $note, 'name' => $name);
					}
				}
			}
			$r->free();
		}
		if ($bestH['name'] !== '') {
			$out['best_home'] = $bestH['name'] . ' (' . round($bestH['n'], 1) . ')';
		}
		if ($bestG['name'] !== '') {
			$out['best_guest'] = $bestG['name'] . ' (' . round($bestG['n'], 1) . ')';
		}
		return $out;
	}

	private static function _playerName(array $row) {
		$p = isset($row['pseudonym']) ? trim((string) $row['pseudonym']) : '';
		if (strlen($p)) {
			return $p;
		}
		return trim((string) ($row['vorname'] ?? '') . ' ' . (string) ($row['nachname'] ?? ''));
	}

public static function getSquadPlayersForPicker(DbConnection $db, $vereinId) {
    $vereinId = (int) $vereinId;
    if ($vereinId < 1) return array();
    if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, $vereinId)) return array();
    $q = 'SELECT S.id, S.vorname, S.nachname, S.kunstname, S.position, S.picture'
       . ' FROM spieler S'
       . ' WHERE S.verein_id = ' . $vereinId
       . ' ORDER BY S.position ASC, S.nachname ASC, S.vorname ASC';
    $r = @$db->connection->query($q);
    if (!$r) return array();
    $out = array();
    while ($row = $r->fetch_array()) {
        $pseudo = isset($row['kunstname']) ? trim((string) $row['kunstname']) : '';
        $first  = isset($row['vorname'])   ? trim((string) $row['vorname'])   : '';
        $last   = isset($row['nachname'])  ? trim((string) $row['nachname'])  : '';
        $name   = strlen($pseudo) ? $pseudo : trim($first . ' ' . $last);
        if (!strlen($name)) continue;
        $pos = isset($row['position']) ? (string) $row['position'] : '';
        $out[] = array(
            'id'       => (int) $row['id'],
            'name'     => $name,
            'position' => $pos,
            'picture'  => isset($row['picture']) ? (string) $row['picture'] : '',
        );
    }
    $r->free();
    return $out;
}

public static function getTransferPlayersForPicker(WebSoccer $websoccer, DbConnection $db, $vereinId, $limit = 50) {
    $vereinId = (int) $vereinId;
    $limit = max(1, min(120, (int) $limit));
    if ($vereinId < 1) return array();
    if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, $vereinId)) return array();
    $now = $websoccer->getNowAsTimestamp();
    $departureCutoff = $now - (3 * 86400);
    $q = 'SELECT P.id AS player_id, P.vorname AS firstname, P.nachname AS lastname,'
       . ' P.kunstname AS pseudonym, P.position AS position, P.picture AS picture,'
       . ' SELLER.id AS seller_id, SELLER.name AS seller_name,'
       . ' BUYER.id AS buyer_id, BUYER.name AS buyer_name,'
       . ' T.id AS transfer_id, T.datum AS transfer_date'
       . ' FROM transfer T'
       . ' INNER JOIN spieler P ON P.id = T.spieler_id'
       . ' LEFT JOIN verein SELLER ON SELLER.id = T.seller_club_id'
       . ' LEFT JOIN verein BUYER ON BUYER.id = T.buyer_club_id'
       . ' LEFT JOIN liga SELLER_L ON SELLER_L.id = SELLER.liga_id'
       . ' LEFT JOIN liga BUYER_L ON BUYER_L.id = BUYER.liga_id'
       . ' WHERE (T.buyer_club_id = ' . $vereinId
       . ' OR (T.seller_club_id = ' . $vereinId . ' AND T.datum >= ' . (int) $departureCutoff . '))'
       . " AND (SELLER.id IS NULL OR COALESCE(SELLER_L.visibility_mode,'active') = 'active')"
       . " AND (BUYER.id IS NULL OR COALESCE(BUYER_L.visibility_mode,'active') = 'active')"
       . ' AND T.datum BETWEEN 1 AND ' . (int)$now
       . ' ORDER BY T.datum DESC'
       . ' LIMIT ' . $limit;
    $r = @$db->connection->query($q);
    if (!$r) return array();
    $out = array();
    $seen = array();
    while ($row = $r->fetch_array()) {
        $pid = (int) $row['player_id'];
        if (isset($seen[$pid])) continue;
        $seen[$pid] = true;
        $pseudo = isset($row['pseudonym']) ? trim((string) $row['pseudonym']) : '';
        $first  = isset($row['firstname']) ? trim((string) $row['firstname']) : '';
        $last   = isset($row['lastname'])  ? trim((string) $row['lastname'])  : '';
        $name   = strlen($pseudo) ? $pseudo : trim($first . ' ' . $last);
        if (!strlen($name)) continue;
        $isIncoming = (int) $row['buyer_id'] === $vereinId;
        $out[] = array(
            'id'         => $pid,
            'name'       => $name,
            'position'   => isset($row['position']) ? (string) $row['position'] : '',
            'picture'    => isset($row['picture']) ? (string) $row['picture'] : '',
            'direction'  => $isIncoming ? 'in' : 'out',
            'other_club' => $isIncoming
                ? (isset($row['seller_name']) ? (string) $row['seller_name'] : '')
                : (isset($row['buyer_name'])  ? (string) $row['buyer_name']  : ''),
            'transfer_id' => (int)$row['transfer_id'],
            'transfer_date' => (int) ($row['transfer_date'] ?? 0),
        );
    }
    $r->free();
    return $out;
}

}
