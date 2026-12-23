<?php

/**
 * Auto-generates preview/review news for competitions when no manual editor is present.
 *
 * Scope:
 * - league: publishes into league_news (+ optional forum thread)
 * - cup/international (spieltyp='Pokalspiel', classified by pokalname): publishes into league_news
 *   (same block layout as league, cup_pokalname set) + optional forum thread
 */
class CompetitionAutoNewsService {
	const TABLE_CFG = 'competition_auto_news_cfg';
	const TABLE_LOG = 'competition_auto_news_log';

	const KIND_PREVIEW = 'preview';
	const KIND_REVIEW = 'review';

	const SCOPE_LEAGUE = 'league';
	const SCOPE_CUP = 'cup';
	const FORUM_THREAD_MODE_COMBINED = 'combined';
	const FORUM_THREAD_MODE_SEPARATE = 'separate';

	/** @var array<int,array<int,string>> */
	private static $_postgameDetailLinesCache = array();

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (class_exists('DatabaseMigrationService')
				&& DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
			return;
		}
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_CFG . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`scope` varchar(16) NOT NULL,
				`scope_id` int(10) NOT NULL DEFAULT 0,
				`scope_key` varchar(120) NOT NULL DEFAULT \'\',
				`enabled` tinyint(1) NOT NULL DEFAULT 1,
				`preview_hours_before` smallint(5) NOT NULL DEFAULT 24,
				`review_delay_minutes` smallint(5) NOT NULL DEFAULT 10,
				`forum_enabled` tinyint(1) NOT NULL DEFAULT 0,
				`forum_board_preview_id` int(10) NOT NULL DEFAULT 0,
				`forum_board_review_id` int(10) NOT NULL DEFAULT 0,
				`forum_thread_mode` varchar(16) NOT NULL DEFAULT \'combined\',
				`updated_at` int(11) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_scope` (`scope`,`scope_id`,`scope_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
		);
		@$db->connection->query(
			'CREATE TABLE IF NOT EXISTS `' . self::TABLE_LOG . '` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`scope` varchar(16) NOT NULL,
				`scope_id` int(10) NOT NULL DEFAULT 0,
				`scope_key` varchar(120) NOT NULL DEFAULT \'\',
				`season_id` int(10) NOT NULL DEFAULT 0,
				`round_key` varchar(120) NOT NULL,
				`kind` varchar(16) NOT NULL,
				`created_at` int(11) NOT NULL DEFAULT 0,
				`news_ref` varchar(64) NOT NULL DEFAULT \'\',
				`forum_thread_id` int(10) NOT NULL DEFAULT 0,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uq_once` (`scope`,`scope_id`,`scope_key`,`season_id`,`round_key`,`kind`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8'
		);
	}

	public static function processAutoGeneration(WebSoccer $websoccer, DbConnection $db) {
		self::ensureSchema($db);
		LeagueNewsDataService::ensureSchema($db);

		$now = getNowAsTimestamp();
		self::processLeagues($websoccer, $db, $now);
		self::processCups($websoccer, $db, $now);
	}

	/**
	 * @return array{leagues:array<int,array<string,mixed>>,cups:array<int,array<string,mixed>>}
	 */
	public static function getAdminOverview($websoccer, DbConnection $db) {
		self::ensureSchema($db);
		$leagues = array();
		$r = $db->querySelect('id,name,league_leader_user_id', 'liga', 'is_reserve = 0 ORDER BY name ASC');
		while ($row = $r->fetch_array()) {
			$ligaId = (int) ($row['id'] ?? 0);
			if ($ligaId < 1) {
				continue;
			}
			$cfg = self::getOrCreateCfg($db, self::SCOPE_LEAGUE, $ligaId, '');
			$row['cfg'] = $cfg;
			$row['has_league_leader'] = ((int) ($row['league_leader_user_id'] ?? 0) > 0) ? 1 : 0;
			$leagues[] = $row;
		}
		$r->free();

		$cups = array();
		$rc = $db->querySelect(
			'DISTINCT pokalname',
			'spiel',
			"spieltyp = 'Pokalspiel' AND pokalname IS NOT NULL AND pokalname != '' ORDER BY pokalname ASC"
		);
		while ($row = $rc->fetch_array()) {
			$cupName = trim((string) ($row['pokalname'] ?? ''));
			if ($cupName === '') {
				continue;
			}
			$cfg = self::getOrCreateCfg($db, self::SCOPE_CUP, 0, $cupName);
			$cups[] = array(
				'pokalname' => $cupName,
				'cfg' => $cfg,
			);
		}
		$rc->free();

		return array('leagues' => $leagues, 'cups' => $cups);
	}

	/**
	 * Returns the FTG forum board supplied for a known competition. Unknown
	 * competitions intentionally stay unassigned so that an admin can decide.
	 */
	public static function suggestedForumBoardId($scope, $competitionName) {
		$name = strtolower(trim((string) $competitionName));
		$name = str_replace(array('ä', 'ö', 'ü', 'ß'), array('ae', 'oe', 'ue', 'ss'), $name);
		$leagueBoards = array(
			'1. bundesliga' => 36, '2. bundesliga' => 37, 'premier league' => 38,
			'la liga' => 39, 'ligue 1' => 40, 'serie a' => 41, 'super lig' => 42, 'sueper lig' => 42,
		);
		$cupBoards = array(
			'dfb-pokal' => 46, 'dfb pokal' => 46, 'fa cup' => 47, 'copa del rey' => 48,
			'coupe de france' => 49, 'coppa italia' => 50, 'turkiye kupasi' => 51, 'tuerkiye kupasi' => 51,
			'champions league' => 43, 'europa league' => 44, 'conference league' => 45,
			'weltmeisterschaft' => 56, 'fifa wm' => 56, 'wm' => 56,
			'europameisterschaft' => 57, 'em' => 57,
		);
		$map = ((string) $scope === self::SCOPE_LEAGUE) ? $leagueBoards : $cupBoards;
		return isset($map[$name]) ? (int) $map[$name] : 0;
	}

	public static function saveConfigForScope(DbConnection $db, $scope, $scopeId, $scopeKey, array $input) {
		self::ensureSchema($db);
		$scope = trim((string) $scope);
		$scopeId = (int) $scopeId;
		$scopeKey = trim((string) $scopeKey);
		$cfg = self::getOrCreateCfg($db, $scope, $scopeId, $scopeKey);
		if (!$cfg) {
			return;
		}
		$enabled = !empty($input['enabled']) ? '1' : '0';
		$previewHours = (string) max(1, min(168, (int) ($input['preview_hours_before'] ?? 24)));
		$reviewDelay = (string) max(0, min(1440, (int) ($input['review_delay_minutes'] ?? 10)));
		$forumEnabled = !empty($input['forum_enabled']) ? '1' : '0';
		$boardPreview = (string) max(0, (int) ($input['forum_board_preview_id'] ?? 0));
		$boardReview = (string) max(0, (int) ($input['forum_board_review_id'] ?? 0));
		$forumThreadMode = self::normalizeForumThreadMode($input['forum_thread_mode'] ?? self::FORUM_THREAD_MODE_COMBINED);
		$db->queryUpdate(array(
			'enabled' => $enabled,
			'preview_hours_before' => $previewHours,
			'review_delay_minutes' => $reviewDelay,
			'forum_enabled' => $forumEnabled,
			'forum_board_preview_id' => $boardPreview,
			'forum_board_review_id' => $boardReview,
			'forum_thread_mode' => $forumThreadMode,
			'updated_at' => (string) getNowAsTimestamp(),
		), self::TABLE_CFG, 'id = %d', (int) ($cfg['id'] ?? 0));
	}

	private static function processLeagues(WebSoccer $websoccer, DbConnection $db, $now) {
		$r = $db->querySelect('id,name,league_leader_user_id', 'liga', 'is_reserve = 0 ORDER BY id ASC');
		while ($row = $r->fetch_array()) {
			$ligaId = (int) ($row['id'] ?? 0);
			if ($ligaId < 1) {
				continue;
			}
			$leaderUserId = (int) ($row['league_leader_user_id'] ?? 0);
			if ($leaderUserId > 0) {
				continue; // manual editor exists
			}
			$cfg = self::getOrCreateCfg($db, self::SCOPE_LEAGUE, $ligaId, '');
			if ((int) ($cfg['enabled'] ?? 1) !== 1) {
				continue;
			}
			$previewHours = max(1, min(168, (int) ($cfg['preview_hours_before'] ?? 24)));
			$reviewDelayMin = max(0, min(1440, (int) ($cfg['review_delay_minutes'] ?? 10)));
			$previewWindowEnd = $now + ($previewHours * 3600);

			// Preview: earliest not yet simulated matchday in window.
			$pre = $db->querySelect(
				'MIN(spieltag) AS md, saison_id',
				'spiel',
				"spieltyp = 'Ligaspiel' AND liga_id = %d AND berechnet != '1' AND datum >= %d AND datum <= %d GROUP BY saison_id ORDER BY saison_id DESC",
				array($ligaId, $now, $previewWindowEnd),
				1
			);
			$prow = $pre->fetch_array();
			$pre->free();
			if ($prow) {
				$seasonId = (int) ($prow['saison_id'] ?? 0);
				$md = (int) ($prow['md'] ?? 0);
				if ($seasonId > 0 && $md > 0) {
					$roundKey = 'md:' . $md;
					if (!self::logExists($db, self::SCOPE_LEAGUE, $ligaId, '', $seasonId, $roundKey, self::KIND_PREVIEW)) {
						$newsId = self::createLeaguePreview($websoccer, $db, $ligaId, (string) ($row['name'] ?? ('Liga ' . $ligaId)), $seasonId, $md);
						if ($newsId > 0) {
							$forumMsg = self::buildLeagueForumBbCode($websoccer, $db, $seasonId, $ligaId, $md, false, (string) ($row['name'] ?? ('Liga ' . $ligaId)), self::frontendLeagueNewsUrl($websoccer, $newsId));
							$threadId = self::publishForumIfEnabled($cfg, self::KIND_PREVIEW, 'Vorbericht | ' . (string) ($row['name'] ?? ('Liga ' . $ligaId)) . ' - ' . $md . '. Spieltag', $forumMsg);
							self::insertLog($db, self::SCOPE_LEAGUE, $ligaId, '', $seasonId, $roundKey, self::KIND_PREVIEW, 'league:' . $newsId, $threadId);
						}
					}
				}
			}

			// Review: fully simulated matchdays after delay (newest first). Do not break on logExists —
			// otherwise an already-logged newest MD hides older MDs that still need a review. On create
			// failure, continue so the next row can be tried instead of wedging the same row forever.
			$rev = $db->querySelect(
				'M.spieltag AS md, M.saison_id, MAX(M.datum) AS max_dt, SUM(CASE WHEN M.berechnet = \'1\' THEN 1 ELSE 0 END) AS c_done, COUNT(*) AS c_all',
				'spiel AS M',
				"M.spieltyp = 'Ligaspiel' AND M.liga_id = %d GROUP BY M.saison_id, M.spieltag ORDER BY M.saison_id DESC, M.spieltag DESC",
				$ligaId,
				40
			);
			$reviewsCreatedThisLeague = 0;
			while ($rr = $rev->fetch_array()) {
				$md = (int) ($rr['md'] ?? 0);
				$seasonId = (int) ($rr['saison_id'] ?? 0);
				$cAll = (int) ($rr['c_all'] ?? 0);
				$cDone = (int) ($rr['c_done'] ?? 0);
				$maxDt = (int) ($rr['max_dt'] ?? 0);
				if ($md < 1 || $seasonId < 1 || $cAll < 1 || $cDone < $cAll) {
					continue;
				}
				if ($maxDt > 0 && ($maxDt + ($reviewDelayMin * 60)) > $now) {
					continue;
				}
				$roundKey = 'md:' . $md;
				if (self::logExists($db, self::SCOPE_LEAGUE, $ligaId, '', $seasonId, $roundKey, self::KIND_REVIEW)) {
					continue;
				}
				$newsId = self::createLeagueReview($websoccer, $db, $ligaId, (string) ($row['name'] ?? ('Liga ' . $ligaId)), $seasonId, $md);
				if ($newsId > 0) {
					$forumMsg = self::buildLeagueForumBbCode($websoccer, $db, $seasonId, $ligaId, $md, true, (string) ($row['name'] ?? ('Liga ' . $ligaId)), self::frontendLeagueNewsUrl($websoccer, $newsId));
					$previewThreadId = self::forumThreadForReview($db, $cfg, self::SCOPE_LEAGUE, $ligaId, '', $seasonId, $roundKey);
					$threadId = self::publishForumIfEnabled($cfg, self::KIND_REVIEW, 'Nachbericht | ' . (string) ($row['name'] ?? ('Liga ' . $ligaId)) . ' - ' . $md . '. Spieltag', $forumMsg, $previewThreadId);
					self::insertLog($db, self::SCOPE_LEAGUE, $ligaId, '', $seasonId, $roundKey, self::KIND_REVIEW, 'league:' . $newsId, $threadId);
					$reviewsCreatedThisLeague++;
					if ($reviewsCreatedThisLeague >= 5) {
						break;
					}
				}
				continue;
			}
			$rev->free();
		}
		$r->free();
	}

	private static function processCups(WebSoccer $websoccer, DbConnection $db, $now) {
		// Includes domestic cups + international tournaments represented as Pokalspiel + pokalname.
		$r = $db->querySelect('DISTINCT pokalname', 'spiel', "spieltyp = 'Pokalspiel' AND pokalname IS NOT NULL AND pokalname != '' ORDER BY pokalname ASC");
		while ($row = $r->fetch_array()) {
			$cupName = trim((string) ($row['pokalname'] ?? ''));
			if ($cupName === '') {
				continue;
			}
			$cfg = self::getOrCreateCfg($db, self::SCOPE_CUP, 0, $cupName);
			if ((int) ($cfg['enabled'] ?? 1) !== 1) {
				continue;
			}
			$previewHours = max(1, min(168, (int) ($cfg['preview_hours_before'] ?? 24)));
			$reviewDelayMin = max(0, min(1440, (int) ($cfg['review_delay_minutes'] ?? 10)));
			$previewWindowEnd = $now + ($previewHours * 3600);

			$pre = $db->querySelect(
				'saison_id, pokalrunde, pokalgruppe, MIN(spieltag) AS md',
				'spiel',
				"spieltyp = 'Pokalspiel' AND pokalname = '%s' AND (berechnet IS NULL OR berechnet <> '1') AND datum >= %d AND datum <= %d GROUP BY saison_id, pokalrunde, pokalgruppe ORDER BY saison_id DESC, MIN(datum) ASC",
				array($cupName, $now, $previewWindowEnd),
				1
			);
			$prow = $pre->fetch_array();
			$pre->free();
			if ($prow) {
				$seasonId = (int) ($prow['saison_id'] ?? 0);
				$round = trim((string) ($prow['pokalrunde'] ?? 'Runde'));
				$grp = trim((string) ($prow['pokalgruppe'] ?? ''));
				$md = (int) ($prow['md'] ?? 0);
				$roundKey = self::cupRoundKey($round, $grp, $md);
				if ($seasonId > 0 && !self::logExists($db, self::SCOPE_CUP, 0, $cupName, $seasonId, $roundKey, self::KIND_PREVIEW)) {
					$anchorLigaId = self::resolveAnchorLigaIdForCup($db, $cupName, $seasonId, $round, $grp, $md);
					if ($anchorLigaId > 0) {
						$newsId = self::createCupPreview($websoccer, $db, $anchorLigaId, $cupName, $seasonId, $round, $grp, $md);
						if ($newsId > 0) {
							$detailUrl = self::frontendLeagueNewsUrl($websoccer, $newsId);
							$forumBb = self::buildCupForumBbCode($db, $cupName, $seasonId, $round, $grp, $md, false, $detailUrl);
							$threadId = self::publishForumIfEnabled($cfg, self::KIND_PREVIEW, 'Vorbericht | ' . $cupName . ' - ' . self::cupRoundLabel($round, $grp, $md), $forumBb);
							self::insertLog($db, self::SCOPE_CUP, 0, $cupName, $seasonId, $roundKey, self::KIND_PREVIEW, 'league:' . $newsId, $threadId);
						}
					}
				}
			}

			$rev = $db->querySelect(
				'saison_id, pokalrunde, pokalgruppe, MAX(datum) AS max_dt, MIN(spieltag) AS md, SUM(CASE WHEN berechnet = \'1\' THEN 1 ELSE 0 END) AS c_done, COUNT(*) AS c_all',
				'spiel',
				"spieltyp = 'Pokalspiel' AND pokalname = '%s' GROUP BY saison_id, pokalrunde, pokalgruppe ORDER BY saison_id DESC, MAX(datum) DESC",
				$cupName,
				30
			);
			$cupReviewsCreated = 0;
			while ($rr = $rev->fetch_array()) {
				$seasonId = (int) ($rr['saison_id'] ?? 0);
				$round = trim((string) ($rr['pokalrunde'] ?? 'Runde'));
				$grp = trim((string) ($rr['pokalgruppe'] ?? ''));
				$md = (int) ($rr['md'] ?? 0);
				$cAll = (int) ($rr['c_all'] ?? 0);
				$cDone = (int) ($rr['c_done'] ?? 0);
				$maxDt = (int) ($rr['max_dt'] ?? 0);
				if ($seasonId < 1 || $cAll < 1 || $cDone < $cAll) {
					continue;
				}
				if ($maxDt > 0 && ($maxDt + ($reviewDelayMin * 60)) > $now) {
					continue;
				}
				$roundKey = self::cupRoundKey($round, $grp, $md);
				if (self::logExists($db, self::SCOPE_CUP, 0, $cupName, $seasonId, $roundKey, self::KIND_REVIEW)) {
					continue;
				}
				$title = 'Nachbericht | ' . $cupName . ' - ' . self::cupRoundLabel($round, $grp, $md);
				$anchorLigaId = self::resolveAnchorLigaIdForCup($db, $cupName, $seasonId, $round, $grp, $md);
				if ($anchorLigaId < 1) {
					continue;
				}
				$newsId = self::createCupReview($websoccer, $db, $anchorLigaId, $cupName, $seasonId, $round, $grp, $md);
				if ($newsId > 0) {
					$detailUrl = self::frontendLeagueNewsUrl($websoccer, $newsId);
					$forumBb = self::buildCupForumBbCode($db, $cupName, $seasonId, $round, $grp, $md, true, $detailUrl);
					$previewThreadId = self::forumThreadForReview($db, $cfg, self::SCOPE_CUP, 0, $cupName, $seasonId, $roundKey);
					$threadId = self::publishForumIfEnabled($cfg, self::KIND_REVIEW, $title, $forumBb, $previewThreadId);
					self::insertLog($db, self::SCOPE_CUP, 0, $cupName, $seasonId, $roundKey, self::KIND_REVIEW, 'league:' . $newsId, $threadId);
					$cupReviewsCreated++;
					if ($cupReviewsCreated >= 5) {
						break;
					}
				}
				continue;
			}
			$rev->free();
		}
		$r->free();
	}

	private static function createLeaguePreview(WebSoccer $websoccer, DbConnection $db, $ligaId, $leagueName, $seasonId, $matchday) {
		$title = 'Vorbericht | ' . $leagueName . ' - ' . (int) $matchday . '. Spieltag';
		$blocks = array();
		$blocks[] = array(
			'type' => LeagueNewsDataService::BLK_TEXT,
			'content' => array(
				'body' => 'Der ' . (int) $matchday . '. Spieltag in ' . $leagueName . ' steht bevor. Die wichtigsten Duelle und Ausgangslagen im Überblick.',
			),
		);
		$matches = self::getLeagueMatches($db, $seasonId, $ligaId, $matchday, false);
		for ($i = 0; $i < count($matches); $i++) {
			$blocks[] = array(
				'type' => LeagueNewsDataService::BLK_MATCH,
				'content' => array('spiel_id' => (int) ($matches[$i]['id'] ?? 0), 'text' => ''),
			);
			$blocks[] = array(
				'type' => LeagueNewsDataService::BLK_TEXT,
				'content' => array('body' => self::buildLeagueMatchEditorial($matches[$i], false)),
			);
		}
		$authorUserId = self::pickLeagueArticleAuthorUserId($db, $ligaId);
		return LeagueNewsDataService::insertAutomatedNewsArticle($db, $ligaId, $title, LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU, $blocks, $authorUserId);
	}

	private static function createLeagueReview(WebSoccer $websoccer, DbConnection $db, $ligaId, $leagueName, $seasonId, $matchday) {
		$title = 'Nachbericht | ' . $leagueName . ' - ' . (int) $matchday . '. Spieltag';
		$blocks = array();
		$blocks[] = array(
			'type' => LeagueNewsDataService::BLK_TEXT,
			'content' => array(
				'body' => 'Der ' . (int) $matchday . '. Spieltag in ' . $leagueName . ' ist abgeschlossen. Hier die zentralen Ergebnisse des Spieltags.',
			),
		);
		$matches = self::getLeagueMatches($db, $seasonId, $ligaId, $matchday, true);
		for ($i = 0; $i < count($matches); $i++) {
			$blocks[] = array(
				'type' => LeagueNewsDataService::BLK_MATCH,
				'content' => array('spiel_id' => (int) ($matches[$i]['id'] ?? 0), 'text' => ''),
			);
			$blocks[] = array(
				'type' => LeagueNewsDataService::BLK_TEXT,
				'content' => array('body' => self::buildLeagueMatchEditorial($matches[$i], true)),
			);
		}
		$authorUserId = self::pickLeagueArticleAuthorUserId($db, $ligaId);
		return LeagueNewsDataService::insertAutomatedNewsArticle($db, $ligaId, $title, LeagueNewsDataService::CAT_SPIELTAG_BERICHT, $blocks, $authorUserId);
	}

	/**
	 * WHERE-Fragment für pokalgruppe: leerer $group entspricht in der DB NULL oder '' (häufig bei Pokalen ohne Gruppen).
	 *
	 * @param string $col qualifizierte Spalte, z. B. "pokalgruppe" oder "M.pokalgruppe"
	 * @return array{0:string,1:array<int,string|int>}
	 */
	private static function cupSqlPokalgruppeAnd($col, $group) {
		$g = trim((string) $group);
		if ($g === '') {
			return array(' AND (' . $col . ' IS NULL OR ' . $col . " = '')", array());
		}
		return array(' AND ' . $col . " = '%s'", array($g));
	}

	private static function resolveAnchorLigaIdForCup(DbConnection $db, $cupName, $seasonId, $round, $group, $matchday) {
		$where = "spieltyp = 'Pokalspiel' AND pokalname = '%s' AND saison_id = %d AND pokalrunde = '%s'";
		$params = array((string) $cupName, (int) $seasonId, (string) $round);
		list($gSql, $gPar) = self::cupSqlPokalgruppeAnd('M.pokalgruppe', $group);
		$where .= $gSql;
		$params = array_merge($params, $gPar);
		if ((int) $matchday > 0) {
			$where .= ' AND M.spieltag = %d';
			$params[] = (int) $matchday;
		}
		$where .= ' ORDER BY M.datum ASC';
		$r = $db->querySelect(
			'H.liga_id AS lid',
			'spiel AS M INNER JOIN verein AS H ON H.id = M.home_verein',
			$where,
			$params,
			1
		);
		$row = $r->fetch_array();
		$r->free();
		$lid = $row ? (int) ($row['lid'] ?? 0) : 0;
		if ($lid > 0) {
			return $lid;
		}
		$r2 = $db->querySelect('id', 'liga', 'is_reserve = 0 ORDER BY id ASC', array(), 1);
		$row2 = $r2->fetch_array();
		$r2->free();
		return $row2 ? (int) ($row2['id'] ?? 0) : 0;
	}

	private static function getCupMatchesForRound(DbConnection $db, $cupName, $seasonId, $round, $group, $matchday, $onlyComputed) {
		$where = "spieltyp = 'Pokalspiel' AND pokalname = '%s' AND saison_id = %d AND pokalrunde = '%s'";
		$params = array((string) $cupName, (int) $seasonId, (string) $round);
		list($gSql, $gPar) = self::cupSqlPokalgruppeAnd('pokalgruppe', $group);
		$where .= $gSql;
		$params = array_merge($params, $gPar);
		$md = (int) $matchday;
		if ($md > 0) {
			$where .= ' AND spieltag = %d';
			$params[] = $md;
		}
		if ($onlyComputed) {
			$where .= " AND berechnet = '1'";
		}
		$r = $db->querySelect('id', 'spiel', $where . ' ORDER BY datum ASC', $params);
		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = $row;
		}
		$r->free();
		return $out;
	}

	private static function buildLeagueMatchEditorial(array $match, $isReview) {
		$home = trim((string) ($match['home_name'] ?? 'Heimteam'));
		$away = trim((string) ($match['guest_name'] ?? 'Auswärtsteam'));
		$variant = ((int) ($match['id'] ?? 0)) % 3;
		if (!$isReview || (string) ($match['berechnet'] ?? '') !== '1') {
			if ($variant === 0) return $home . ' empfängt ' . $away . '. Beide Mannschaften wollen die Partie nutzen, um ihre Ausgangslage am Spieltag zu verbessern.';
			if ($variant === 1) return 'Im Duell zwischen ' . $home . ' und ' . $away . ' dürften Form, Tagesverfassung und die taktische Ausrichtung den Ausschlag geben.';
			return $home . ' und ' . $away . ' treffen in einer richtungsweisenden Begegnung aufeinander. Für beide Teams stehen wichtige Punkte auf dem Spiel.';
		}
		$hg = (int) ($match['home_tore'] ?? 0); $ag = (int) ($match['gast_tore'] ?? 0);
		if ($hg === $ag) return $home . ' und ' . $away . ' trennen sich ' . $hg . ':' . $ag . '. Keine Mannschaft kann das ausgeglichene Duell endgültig auf ihre Seite ziehen.';
		$winner = ($hg > $ag) ? $home : $away; $loser = ($hg > $ag) ? $away : $home; $diff = abs($hg - $ag);
		if ($diff >= 3) return $winner . ' setzt sich mit ' . $hg . ':' . $ag . ' deutlich gegen ' . $loser . ' durch und bestimmt damit eine der klarsten Geschichten des Spieltags.';
		if ($diff === 1) return $winner . ' gewinnt das enge Duell gegen ' . $loser . ' mit ' . $hg . ':' . $ag . '. Die Entscheidung fällt in einer bis zum Schluss umkämpften Partie.';
		return $winner . ' entscheidet die Begegnung gegen ' . $loser . ' mit ' . $hg . ':' . $ag . ' für sich und nimmt die Punkte verdient mit.';
	}

	/**
	 * Nächste ausgeloste Pokalrunde: frühestes Ansetzdatum unter noch nicht gewerteten Spielen (gleicher Pokal + Saison).
	 *
	 * @return array{pokalrunde:string,pokalgruppe:string,min_spieltag:int}|null
	 */
	private static function findCupNextDrawnRoundGroup(DbConnection $db, $cupName, $seasonId) {
		$cupName = trim((string) $cupName);
		$seasonId = (int) $seasonId;
		if ($cupName === '' || $seasonId < 1) {
			return null;
		}
		$r = $db->querySelect(
			'pokalrunde, pokalgruppe, MIN(spieltag) AS md, MIN(datum) AS dt0',
			'spiel',
			"spieltyp = 'Pokalspiel' AND pokalname = '%s' AND saison_id = %d AND (berechnet IS NULL OR berechnet <> '1') GROUP BY pokalrunde, pokalgruppe ORDER BY dt0 ASC, pokalrunde ASC, pokalgruppe ASC",
			array($cupName, $seasonId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		if (!$row) {
			return null;
		}
		$pr = trim((string) ($row['pokalrunde'] ?? ''));
		if ($pr === '') {
			return null;
		}
		return array(
			'pokalrunde' => $pr,
			'pokalgruppe' => trim((string) ($row['pokalgruppe'] ?? '')),
			'min_spieltag' => (int) ($row['md'] ?? 0),
		);
	}

	/**
	 * Alle noch offenen Partien einer Pokalrunde/-gruppe (alle Spieltage), für Auslosungs-Anzeige.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private static function getCupOpenMatchesForRoundGroup(DbConnection $db, $cupName, $seasonId, $round, $group) {
		$where = "spieltyp = 'Pokalspiel' AND pokalname = '%s' AND saison_id = %d AND pokalrunde = '%s'";
		$params = array((string) $cupName, (int) $seasonId, (string) $round);
		list($gSql, $gPar) = self::cupSqlPokalgruppeAnd('pokalgruppe', $group);
		$where .= $gSql;
		$params = array_merge($params, $gPar);
		$where .= ' AND (berechnet IS NULL OR berechnet <> \'1\')';
		$r = $db->querySelect('id', 'spiel', $where . ' ORDER BY spieltag ASC, datum ASC, id ASC', $params);
		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = $row;
		}
		$r->free();
		return $out;
	}

	/**
	 * Ältere Pokal-Auto-News ohne gespeicherte Match-Blöcke (SQL-NULL pokalgruppe / Spieltag): Blöcke aus competition_auto_news_log nachziehen.
	 *
	 * @param array<int,array{type:string,content:array<string,mixed>> $decodedBlocks
	 * @param array<string,mixed> $articleRow Rohzeile league_news
	 * @return array<int,array{type:string,content:array<string,mixed>>}
	 */
	public static function augmentCupNewsBlocksWithMatchesFromLog(WebSoccer $websoccer, DbConnection $db, $newsId, array $articleRow, array $decodedBlocks) {
		$newsId = (int) $newsId;
		if ($newsId < 1 || !class_exists('LeagueNewsDataService')) {
			return $decodedBlocks;
		}
		$cup = trim((string) ($articleRow['cup_pokalname'] ?? ''));
		if ($cup === '') {
			return $decodedBlocks;
		}
		$cat = (string) ($articleRow['category'] ?? '');
		if ($cat !== LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU && $cat !== LeagueNewsDataService::CAT_SPIELTAG_BERICHT) {
			return $decodedBlocks;
		}
		foreach ($decodedBlocks as $b) {
			if (is_array($b) && (string) ($b['type'] ?? '') === LeagueNewsDataService::BLK_MATCH) {
				return $decodedBlocks;
			}
		}
		$r = $db->querySelect(
			'season_id, round_key, scope_key',
			self::TABLE_LOG,
			"news_ref = '%s' AND scope = '%s'",
			array('league:' . $newsId, self::SCOPE_CUP),
			1
		);
		$log = $r->fetch_array();
		$r->free();
		if (!$log) {
			return $decodedBlocks;
		}
		$cupKey = trim((string) ($log['scope_key'] ?? ''));
		if ($cupKey === '') {
			$cupKey = $cup;
		}
		$seasonId = (int) ($log['season_id'] ?? 0);
		$rk = (string) ($log['round_key'] ?? '');
		if ($seasonId < 1 || $rk === '') {
			return $decodedBlocks;
		}
		$parts = explode('|', $rk, 3);
		$round = trim((string) ($parts[0] ?? ''));
		$group = trim((string) ($parts[1] ?? ''));
		$md = isset($parts[2]) ? (int) $parts[2] : 0;
		if ($round === '') {
			return $decodedBlocks;
		}
		$onlyComputed = ($cat === LeagueNewsDataService::CAT_SPIELTAG_BERICHT);
		foreach (self::getCupMatchesForRound($db, $cupKey, $seasonId, $round, $group, $md, $onlyComputed) as $m) {
			$mid = (int) ($m['id'] ?? 0);
			if ($mid > 0) {
				$decodedBlocks[] = LeagueNewsDataService::buildMatchHighlightBlockForView($websoccer, $db, $mid);
			}
		}
		return $decodedBlocks;
	}

	/**
	 * Pokal-Nachbericht: fehlende bzw. nachgetragene Auslosung (nächste Runde) zur Anzeige ergänzen, wenn die Partien
	 * erst nach Artikel-Erstellung in der DB lagen oder Blöcke fehlten.
	 *
	 * @param array<int,array{type:string,content:array<string,mixed>> $decodedBlocks
	 * @param array<string,mixed> $articleRow Rohzeile league_news
	 * @return array<int,array{type:string,content:array<string,mixed>>}
	 */
	public static function appendCupFollowupDrawBlocksForView(WebSoccer $websoccer, DbConnection $db, $newsId, array $articleRow, array $decodedBlocks) {
		$newsId = (int) $newsId;
		$cup = trim((string) ($articleRow['cup_pokalname'] ?? ''));
		$cat = (string) ($articleRow['category'] ?? '');
		if ($newsId < 1 || $cup === '' || $cat !== LeagueNewsDataService::CAT_SPIELTAG_BERICHT || !class_exists('LeagueNewsDataService')) {
			return $decodedBlocks;
		}
		$r = $db->querySelect(
			'season_id, scope_key',
			self::TABLE_LOG,
			"news_ref = '%s' AND scope = '%s'",
			array('league:' . $newsId, self::SCOPE_CUP),
			1
		);
		$log = $r->fetch_array();
		$r->free();
		if (!$log) {
			return $decodedBlocks;
		}
		$cupKey = trim((string) ($log['scope_key'] ?? ''));
		if ($cupKey === '') {
			$cupKey = $cup;
		}
		$seasonId = (int) ($log['season_id'] ?? 0);
		if ($seasonId < 1) {
			return $decodedBlocks;
		}
		$nextGrp = self::findCupNextDrawnRoundGroup($db, $cupKey, $seasonId);
		if ($nextGrp === null) {
			return $decodedBlocks;
		}
		$openNext = self::getCupOpenMatchesForRoundGroup($db, $cupKey, $seasonId, $nextGrp['pokalrunde'], $nextGrp['pokalgruppe']);
		if (!count($openNext)) {
			return $decodedBlocks;
		}
		$have = array();
		foreach ($decodedBlocks as $b) {
			if (!is_array($b) || (string) ($b['type'] ?? '') !== LeagueNewsDataService::BLK_MATCH) {
				continue;
			}
			$c = isset($b['content']) && is_array($b['content']) ? $b['content'] : array();
			$sid = (int) ($c['spiel_id'] ?? 0);
			if ($sid > 0) {
				$have[$sid] = TRUE;
			}
		}
		$addIds = array();
		foreach ($openNext as $m) {
			$nid = (int) ($m['id'] ?? 0);
			if ($nid > 0 && !isset($have[$nid])) {
				$addIds[] = $nid;
			}
		}
		if (!count($addIds)) {
			return $decodedBlocks;
		}
		$mdShow = (int) $nextGrp['min_spieltag'];
		if ($mdShow < 1) {
			$mdShow = 1;
		}
		$nextLbl = self::cupRoundLabel($nextGrp['pokalrunde'], $nextGrp['pokalgruppe'], $mdShow);
		$drawHint = hasMessage('league_news_cup_draw_followup_intro')
			? getMessage('league_news_cup_draw_followup_intro', $nextLbl)
			: ('Ausgelost: ' . $nextLbl . ' — folgende Partien.');
		$needHeader = TRUE;
		foreach ($decodedBlocks as $b) {
			if (!is_array($b) || (string) ($b['type'] ?? '') !== LeagueNewsDataService::BLK_TEXT) {
				continue;
			}
			$c = isset($b['content']) && is_array($b['content']) ? $b['content'] : array();
			$body = (string) ($c['body'] ?? '');
			if ($body !== '' && strpos($body, $nextLbl) !== FALSE) {
				$needHeader = FALSE;
				break;
			}
		}
		if ($needHeader) {
			$decodedBlocks[] = LeagueNewsDataService::buildDividerBlockForView($websoccer, $db);
			$decodedBlocks[] = LeagueNewsDataService::buildTextBlockForView($websoccer, $db, $drawHint);
		}
		foreach ($addIds as $nid) {
			$decodedBlocks[] = LeagueNewsDataService::buildMatchHighlightBlockForView($websoccer, $db, $nid);
		}
		return $decodedBlocks;
	}

	private static function createCupPreview(WebSoccer $websoccer, DbConnection $db, $anchorLigaId, $cupName, $seasonId, $round, $grp, $md) {
		$roundLbl = self::cupRoundLabel($round, $grp, $md);
		$title = 'Vorbericht | ' . $cupName . ' - ' . $roundLbl;
		$blocks = array();
		$blocks[] = array(
			'type' => LeagueNewsDataService::BLK_TEXT,
			'content' => array(
				'body' => 'Die Partien der Runde ' . $roundLbl . ' im Wettbewerb ' . $cupName . ' stehen bevor. Die wichtigsten Paarungen im Ueberblick.',
			),
		);
		foreach (self::getCupMatchesForRound($db, $cupName, $seasonId, $round, $grp, $md, false) as $m) {
			$mid = (int) ($m['id'] ?? 0);
			if ($mid > 0) {
				$blocks[] = array(
					'type' => LeagueNewsDataService::BLK_MATCH,
					'content' => array('spiel_id' => $mid, 'text' => ''),
				);
			}
		}
		$authorUserId = self::pickSystemAuthorUserId($db);
		return LeagueNewsDataService::insertAutomatedNewsArticle($db, $anchorLigaId, $title, LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU, $blocks, $authorUserId, $cupName);
	}

	private static function createCupReview(WebSoccer $websoccer, DbConnection $db, $anchorLigaId, $cupName, $seasonId, $round, $grp, $md) {
		$roundLbl = self::cupRoundLabel($round, $grp, $md);
		$title = 'Nachbericht | ' . $cupName . ' - ' . $roundLbl;
		$blocks = array();
		$blocks[] = array(
			'type' => LeagueNewsDataService::BLK_TEXT,
			'content' => array(
				'body' => 'Die Runde ' . $roundLbl . ' im Wettbewerb ' . $cupName . ' ist abgeschlossen. Hier die zentralen Ergebnisse des Spieltags.',
			),
		);
		foreach (self::getCupMatchesForRound($db, $cupName, $seasonId, $round, $grp, $md, true) as $m) {
			$mid = (int) ($m['id'] ?? 0);
			if ($mid > 0) {
				$blocks[] = array(
					'type' => LeagueNewsDataService::BLK_MATCH,
					'content' => array('spiel_id' => $mid, 'text' => ''),
				);
			}
		}
		$nextGrp = self::findCupNextDrawnRoundGroup($db, $cupName, $seasonId);
		if ($nextGrp !== null) {
			$openNext = self::getCupOpenMatchesForRoundGroup($db, $cupName, $seasonId, $nextGrp['pokalrunde'], $nextGrp['pokalgruppe']);
			if (count($openNext)) {
				$mdShow = (int) $nextGrp['min_spieltag'];
				if ($mdShow < 1) {
					$mdShow = 1;
				}
				$nextLbl = self::cupRoundLabel($nextGrp['pokalrunde'], $nextGrp['pokalgruppe'], $mdShow);
				$drawHint = getMessage('league_news_cup_draw_followup_intro', $nextLbl);
				$blocks[] = array('type' => LeagueNewsDataService::BLK_DIVIDER, 'content' => array());
				$blocks[] = array(
					'type' => LeagueNewsDataService::BLK_TEXT,
					'content' => array('body' => $drawHint),
				);
				foreach ($openNext as $m) {
					$nid = (int) ($m['id'] ?? 0);
					if ($nid > 0) {
						$blocks[] = array(
							'type' => LeagueNewsDataService::BLK_MATCH,
							'content' => array('spiel_id' => $nid, 'text' => ''),
						);
					}
				}
			}
		}
		$authorUserId = self::pickSystemAuthorUserId($db);
		return LeagueNewsDataService::insertAutomatedNewsArticle($db, $anchorLigaId, $title, LeagueNewsDataService::CAT_SPIELTAG_BERICHT, $blocks, $authorUserId, $cupName);
	}

	private static function getLeagueMatches(DbConnection $db, $seasonId, $ligaId, $matchday, $onlyComputed) {
		$where = "M.spieltyp = 'Ligaspiel' AND M.saison_id = %d AND M.liga_id = %d AND M.spieltag = %d";
		$params = array((int) $seasonId, (int) $ligaId, (int) $matchday);
		if ($onlyComputed) {
			$where .= " AND M.berechnet = '1'";
		}
		$r = $db->querySelect(
			'M.id,M.home_tore,M.gast_tore,M.berechnet,HOME.name AS home_name,GUEST.name AS guest_name',
			'spiel AS M INNER JOIN verein AS HOME ON HOME.id=M.home_verein INNER JOIN verein AS GUEST ON GUEST.id=M.gast_verein',
			$where . ' ORDER BY M.datum ASC',
			$params
		);
		$out = array();
		while ($row = $r->fetch_array()) {
			$out[] = $row;
		}
		$r->free();
		return $out;
	}

	private static function frontendLeagueNewsUrl($websoccer, $newsId) {
		$id = (int) $newsId;
		if ($id < 1) {
			return '';
		}
		return getInternalUrl('league-news-details', 'id=' . $id, true);
	}

	/**
	 * Legacy: escape brackets for embedding names inside BBCode (rarely used after plain-text forum posts).
	 */
	private static function forumBbEncodePlain($text) {
		return str_replace(
			array('[', ']'),
			array('&#91;', '&#93;'),
			htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8')
		);
	}

	/**
	 * Collapse whitespace for forum / league-news lines (no HTML escaping — escape full lines when emitting HTML).
	 */
	private static function collapseForumPlain($text) {
		$t = preg_replace('/\s+/u', ' ', str_replace(array("\r", "\n", "\t"), ' ', (string) $text));
		return trim($t);
	}

	/**
	 * Goal lines + MOTM for a finished match (plain text lines; escape when building HTML for the forum).
	 *
	 * @return array<int,string>
	 */
	public static function getMatchPostgameDetailLines(DbConnection $db, $matchId) {
		$matchId = (int) $matchId;
		if ($matchId < 1) {
			return array();
		}
		if (array_key_exists($matchId, self::$_postgameDetailLinesCache)) {
			return self::$_postgameDetailLinesCache[$matchId];
		}

		$out = array();

		$motmName = '';
		$mr = $db->querySelect(
			'M.motm_player_id, P.vorname, P.nachname, P.kunstname',
			'spiel AS M LEFT JOIN spieler AS P ON P.id = M.motm_player_id',
			'M.id = %d',
			$matchId,
			1
		);
		if ($mr) {
			$motmRow = $mr->fetch_array();
			$mr->free();
			if ($motmRow && (int) ($motmRow['motm_player_id'] ?? 0) > 0) {
				$pseudo = trim((string) ($motmRow['kunstname'] ?? ''));
				$fn = trim((string) ($motmRow['vorname'] ?? ''));
				$ln = trim((string) ($motmRow['nachname'] ?? ''));
				$motmName = ($pseudo !== '') ? $pseudo : trim($fn . ' ' . $ln);
			}
		}

		$res = $db->querySelect(
			'R.minute, R.playernames, T.aktion AS msgtype, T.nachricht AS message_template, R.active_home, R.id AS report_id',
			'matchreport AS R INNER JOIN spiel_text AS T ON R.message_id = T.id',
			'R.match_id = %d ORDER BY R.minute ASC, R.id ASC',
			$matchId
		);
		$candidates = array();
		while ($row = $res->fetch_array()) {
			$type = (string) ($row['msgtype'] ?? '');
			if (!class_exists('MatchTickerViewHelper') || !MatchTickerViewHelper::isGoalEventType($type)) {
				continue;
			}
			$parts = explode(';', (string) ($row['playernames'] ?? ''));
			$scorer = class_exists('MatchTickerViewHelper')
				? trim(MatchTickerViewHelper::extractScorerPlayerName($type, (string) ($row['playernames'] ?? ''), (string) ($row['message_template'] ?? '')))
				: '';
			if ($scorer === '') {
				$scorer = trim((string) ($parts[0] ?? ''));
			}
			$assist = class_exists('MatchTickerViewHelper')
				? MatchTickerViewHelper::extractAssistPlayerName($type, (string) ($row['playernames'] ?? ''))
				: '';
			$candidates[] = array(
				'minute' => (int) ($row['minute'] ?? 0),
				'report_id' => (int) ($row['report_id'] ?? 0),
				'scorer' => $scorer,
				'assist' => $assist,
				'is_home' => ((string) ($row['active_home'] ?? '0') === '1'),
			);
		}
		$res->free();

		usort($candidates, function ($a, $b) {
			if ($a['minute'] !== $b['minute']) {
				return ($a['minute'] < $b['minute']) ? -1 : 1;
			}
			if ($a['report_id'] !== $b['report_id']) {
				return ($a['report_id'] < $b['report_id']) ? -1 : 1;
			}
			return 0;
		});

		$home = 0;
		$guest = 0;
		if (count($candidates)) {
			$out[] = '  Tore:';
		}
		foreach ($candidates as $c) {
			if ($c['is_home']) {
				$home++;
			} else {
				$guest++;
			}
			$scoreStr = $home . ':' . $guest;
			$line = '  ' . (int) $c['minute'] . '. Minute ' . $scoreStr . ' ' . self::collapseForumPlain($c['scorer']);
			if ($c['assist'] !== '') {
				$line .= ' (Vorlage: ' . self::collapseForumPlain($c['assist']) . ')';
			}
			$out[] = $line;
		}

		if ($motmName !== '') {
			$out[] = '  Spieler des Spiels: ' . self::collapseForumPlain($motmName);
		}

		self::$_postgameDetailLinesCache[$matchId] = $out;
		return $out;
	}

	/**
	 * Basis-URL für Vereinslogos in Foren-HTML (absolut). Optional: forum_public_game_base_url; sonst homepage + context_root.
	 * HTTPS-Forum: http-URLs werden zu https umgewandelt (sonst „Blockierte Grafik“ / Mixed Content).
	 */
	public static function resolveForumAssetBase() {
		$o = trim((string) getConfig('forum_public_game_base_url', ''));
		$base = '';
		if ($o !== '') {
			$base = rtrim($o, '/');
		} else {
			$hp = trim((string) getConfig('homepage', ''));
			if ($hp === '') {
				return '';
			}
			$hp = rtrim($hp, '/');
			$cr = trim((string) getConfig('context_root', ''));
			if ($cr === '') {
				$base = $hp;
			} else {
				$cr = '/' . ltrim($cr, '/');
				$base = rtrim($hp . $cr, '/');
			}
		}
		return self::upgradeForumAssetBaseToHttps($base);
	}

	/**
	 * WoltLab (HTTPS) lädt http-Bilder aus fremden Domains oft nicht (Mixed Content / „Blockierte Grafik“).
	 */
	private static function upgradeForumAssetBaseToHttps($base) {
		$base = rtrim(trim((string) $base), '/');
		if ($base === '' || strncasecmp($base, 'http://', 7) !== 0) {
			return $base;
		}
		$host = (string) parse_url($base, PHP_URL_HOST);
		if ($host !== '' && preg_match('/^(localhost|127\\.0\\.0\\.1)$/i', $host)) {
			return $base;
		}
		return 'https://' . substr($base, 7);
	}

	/**
	 * WoltLab blockiert häufig Bilder von fremden Hosts (z. B. forum.* vs. Hauptdomain, DSGVO).
	 * Lokale Dateien aus uploads/club als data:-URI — dann kein „externes“ Laden.
	 *
	 * @return string Leer, data:image/…;base64,… oder https…-URL (nicht HTML-escaped)
	 */
	public static function forumClubLogoImgSrc($assetBase, $bildFile) {
		return self::resolveForumClubLogoImgSrc($assetBase, $bildFile);
	}

	private static function resolveForumClubLogoImgSrc($assetBase, $bildFile) {
		$f = trim((string) $bildFile);
		if ($f === '' || !preg_match('/^[A-Za-z0-9_.-]+$/', $f)) {
			return '';
		}
		$maxBytes = 250000;
		if ((int) getConfig('forum_woltlab_inline_club_logos', '1') === 1 && defined('BASE_FOLDER')) {
			$baseDir = rtrim(BASE_FOLDER, "\\/");
			$path = $baseDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'club' . DIRECTORY_SEPARATOR . $f;
			if (is_file($path) && is_readable($path)) {
				$sz = (int) @filesize($path);
				if ($sz > 0 && $sz <= $maxBytes) {
					$raw = @file_get_contents($path, false, null, 0, $maxBytes + 1);
					if ($raw !== false && strlen($raw) === $sz) {
						$ext = strtolower((string) pathinfo($f, PATHINFO_EXTENSION));
						$mime = 'image/png';
						if ($ext === 'jpg' || $ext === 'jpeg') {
							$mime = 'image/jpeg';
						} elseif ($ext === 'gif') {
							$mime = 'image/gif';
						} elseif ($ext === 'webp') {
							$mime = 'image/webp';
						}
						return 'data:' . $mime . ';base64,' . base64_encode($raw);
					}
				}
			}
		}
		if ($assetBase === '') {
			return '';
		}
		return $assetBase . '/uploads/club/' . str_replace('%2F', '/', rawurlencode($f));
	}

	/**
	 * Eine dunkelblaue Spiel-Kachel (Logos, Ergebnis / vs) für WoltLab-HTML.
	 *
	 * @param array<int,string> $postgamePlainLines
	 * @param string $narrativePlain optionaler Freitext (z. B. Liga-News-Block „text“) zwischen Ergebnis und Torzeilen
	 */
	public static function buildForumMatchCardHtml($assetBase, $homeName, $awayName, $homeBild, $awayBild, $isReview, $berechnet, $homeGoals, $guestGoals, array $postgamePlainLines, $narrativePlain = '') {
		$hn = self::collapseForumPlain($homeName);
		$an = self::collapseForumPlain($awayName);
		$img = function ($bildFile, $alt) use ($assetBase) {
			$src = self::resolveForumClubLogoImgSrc($assetBase, $bildFile);
			if ($src === '') {
				return '';
			}
			return '<img src="' . self::escapeHtml($src) . '" alt="' . self::escapeHtml($alt) . '" width="44" height="44" style="display:block;margin:6px auto 0;border-radius:8px;object-fit:contain;background:rgba(255,255,255,.08);padding:3px;" loading="lazy" referrerpolicy="no-referrer-when-downgrade" />';
		};
		$homeImg = $img($homeBild, $hn);
		$awayImg = $img($awayBild, $an);
		$showScore = $isReview && (string) $berechnet === '1';
		$scoreHtml = $showScore
			? ((int) $homeGoals . ':' . (int) $guestGoals)
			: '<span style="color:#9fb0c1;font-weight:700;font-size:18px;">VS</span>';
		$postBlock = '';
		$nar = trim((string) $narrativePlain);
		$narrativeBlock = '';
		if ($nar !== '') {
			$narrativeBlock = '<div style="padding:10px 16px 0;font-size:14px;line-height:1.55;color:#dce8f4;text-align:left;border-top:1px solid #29445f;">'
				. nl2br(self::escapeHtml($nar))
				. '</div>';
		}
		if ($showScore && count($postgamePlainLines)) {
			$postBlock = '<div style="border-top:1px solid #29445f;padding:12px 16px;background:rgba(6,19,33,.45);font-size:13px;line-height:1.55;color:#dce8f4;text-align:left;">';
			foreach ($postgamePlainLines as $ln) {
				$ln = trim((string) $ln);
				if ($ln === '') {
					continue;
				}
				$postBlock .= '<div style="margin:2px 0;">' . self::escapeHtml($ln) . '</div>';
			}
			$postBlock .= '</div>';
		}
		return '<div style="margin:0 auto 16px;max-width:580px;background:linear-gradient(135deg,#0b2038,#071524);border:1px solid #294866;border-left:4px solid #d4af37;border-radius:12px;box-shadow:0 6px 18px rgba(0,0,0,.2);font-family:Segoe UI,Roboto,Arial,sans-serif;color:#dce8f4;overflow:hidden;">'
			. '<div style="padding:16px 18px 14px;text-align:center;">'
			. ($homeImg !== '' ? $homeImg : '<div style="height:8px;"></div>')
			. '<div style="font-weight:700;font-size:15px;margin-top:6px;color:#ffffff;">' . self::escapeHtml($hn) . '</div>'
			. '<div style="padding:12px 0 10px;font-size:30px;font-weight:800;letter-spacing:1px;line-height:1;color:#efc55d;">' . $scoreHtml . '</div>'
			. ($awayImg !== '' ? $awayImg : '<div style="height:8px;"></div>')
			. '<div style="font-weight:700;font-size:15px;margin-top:6px;color:#ffffff;">' . self::escapeHtml($an) . '</div>'
			. '</div>'
			. $narrativeBlock
			. $postBlock
			. '</div>';
	}

	/**
	 * Foren-HTML: feste DE-Texte — im Cron/Bridge ist $msg oft ohne league_news-Modul (getMessage → ???).
	 *
	 * @return array<string,string>
	 */
	private static function forumLeagueStandingsLabelsDe($isReview, $matchday) {
		$md = (int) $matchday;
		$cap = $isReview
			? ('Zwischenstand nach dem ' . $md . '. Spieltag.')
			: ('Zwischenstand vor dem ' . $md . '. Spieltag (nur bereits ausgewertete Ligapartien).');
		return array(
			'title' => 'Tabelle',
			'caption' => $cap,
			'rank' => '#',
			'team' => 'Verein',
			'sp' => 'Sp',
			's' => 'S',
			'u' => 'U',
			'n' => 'N',
			'goals' => 'Tore',
			'diff' => '+/-',
			'pts' => 'Pkt',
		);
	}

	/**
	 * Zwischenstand-Tabelle für WoltLab-HTML (Schwarz, kompakt ohne horizontales Scrollen; Texte ohne Message-Cache).
	 *
	 * @param array<int,array<string,mixed>> $rows
	 */
	public static function buildForumStandingsTableHtml($assetBase, array $rows, $isReview, $matchday) {
		if (!count($rows)) {
			return '';
		}
		$L = self::forumLeagueStandingsLabelsDe($isReview, (int) $matchday);
		$thBase = 'padding:3px 2px;color:#111111 !important;border-bottom:2px solid #ccc;font-size:10px;font-weight:700;line-height:1.15;vertical-align:bottom;';
		$tdBase = 'padding:3px 2px;color:#111111 !important;border-bottom:1px solid #eee;font-size:10px;line-height:1.2;vertical-align:middle;';
		$tdc = $tdBase . 'text-align:center;';
		$tdTeam = $tdBase . 'text-align:left;word-wrap:break-word;overflow-wrap:break-word;hyphens:auto;';
		$b = '<div style="margin:18px auto 0;width:100%;max-width:100%;box-sizing:border-box;background:#ffffff;border:1px solid #e0e0e0;border-radius:12px;box-shadow:0 1px 3px rgba(0,0,0,.07);overflow:hidden;font-family:Segoe UI,Roboto,Arial,sans-serif;color:#111111 !important;">'
			. '<div style="padding:8px 10px;border-bottom:1px solid #ebebeb;background:#fafafa;color:#111111 !important;">'
			. '<div style="font-size:14px;font-weight:700;color:#111111 !important;">' . self::escapeHtml($L['title']) . '</div>'
			. '<div style="margin-top:4px;font-size:10px;line-height:1.35;color:#111111 !important;">' . self::escapeHtml($L['caption']) . '</div>'
			. '</div><div style="padding:4px 2px 8px;overflow:visible;">'
			. '<table style="table-layout:fixed;width:100%;max-width:100%;border-collapse:collapse;color:#111111 !important;font-size:10px;">'
			. '<colgroup><col style="width:5.5%" /><col style="width:38%" /><col style="width:7%" /><col style="width:6.5%" /><col style="width:6.5%" /><col style="width:6.5%" /><col style="width:11%" /><col style="width:7.5%" /><col style="width:7.5%" /></colgroup>'
			. '<thead><tr>'
			. '<th style="' . $thBase . 'text-align:center;">' . self::escapeHtml($L['rank']) . '</th>'
			. '<th style="' . $thBase . 'text-align:left;">' . self::escapeHtml($L['team']) . '</th>'
			. '<th style="' . $thBase . 'text-align:center;">' . self::escapeHtml($L['sp']) . '</th>'
			. '<th style="' . $thBase . 'text-align:center;">' . self::escapeHtml($L['s']) . '</th>'
			. '<th style="' . $thBase . 'text-align:center;">' . self::escapeHtml($L['u']) . '</th>'
			. '<th style="' . $thBase . 'text-align:center;">' . self::escapeHtml($L['n']) . '</th>'
			. '<th style="' . $thBase . 'text-align:center;">' . self::escapeHtml($L['goals']) . '</th>'
			. '<th style="' . $thBase . 'text-align:center;">' . self::escapeHtml($L['diff']) . '</th>'
			. '<th style="' . $thBase . 'text-align:center;">' . self::escapeHtml($L['pts']) . '</th>'
			. '</tr></thead><tbody>';
		foreach ($rows as $r) {
			$logoHtml = '';
			$lf = trim((string) ($r['logo_file'] ?? ''));
			if ($lf !== '') {
				$src = self::resolveForumClubLogoImgSrc($assetBase, $lf);
				if ($src !== '') {
					$logoHtml = '<img src="' . self::escapeHtml($src) . '" alt="" width="16" height="16" style="vertical-align:middle;border-radius:2px;margin-right:4px;object-fit:contain;" loading="lazy" />';
				}
			}
			$gd = (int) ($r['gd'] ?? 0);
			$gdStr = ($gd > 0 ? '+' : '') . (string) $gd;
			$b .= '<tr>'
				. '<td style="' . $tdc . 'font-weight:700;">' . (int) ($r['rank'] ?? 0) . '</td>'
				. '<td style="' . $tdTeam . '"><span style="color:#111111 !important;">' . $logoHtml . self::escapeHtml((string) ($r['name'] ?? '')) . '</span></td>'
				. '<td style="' . $tdc . '">' . (int) ($r['played'] ?? 0) . '</td>'
				. '<td style="' . $tdc . '">' . (int) ($r['wins'] ?? 0) . '</td>'
				. '<td style="' . $tdc . '">' . (int) ($r['draws'] ?? 0) . '</td>'
				. '<td style="' . $tdc . '">' . (int) ($r['losses'] ?? 0) . '</td>'
				. '<td style="' . $tdc . '">' . (int) ($r['gf'] ?? 0) . ':' . (int) ($r['ga'] ?? 0) . '</td>'
				. '<td style="' . $tdc . '">' . self::escapeHtml($gdStr) . '</td>'
				. '<td style="' . $tdc . '"><strong style="color:#111111 !important;">' . (int) ($r['pts'] ?? 0) . '</strong></td>'
				. '</tr>';
		}
		$b .= '</tbody></table></div></div>';
		return $b;
	}

	/**
	 * HTML für WoltLab: Vor-/Nachbericht Liga (Karten + absolute Logo-URLs).
	 *
	 * @param array<int,string> $matchNarrativeBySpielId Freitext aus Liga-News „match_highlight“-Blöcken (Schlüssel: spiel.id)
	 * @param bool $suppressDefaultIntroParagraph Wenn true: kein fest eingebauter „Der X. Spieltag…“-Absatz (z. B. wenn Textblöcke separat vorgeschaltet werden)
	 */
	private static function buildLeagueForumBbCode(WebSoccer $websoccer, DbConnection $db, $seasonId, $ligaId, $matchday, $isReview, $leagueName, $frontendDetailUrl = '', array $matchNarrativeBySpielId = array(), $suppressDefaultIntroParagraph = false) {
		$matches = $db->querySelect(
			'M.id, M.home_tore, M.gast_tore, M.berechnet, HOME.name AS home_name, HOME.bild AS home_bild, GUEST.name AS guest_name, GUEST.bild AS guest_bild',
			'spiel AS M INNER JOIN verein AS HOME ON HOME.id = M.home_verein INNER JOIN verein AS GUEST ON GUEST.id = M.gast_verein',
			"M.spieltyp = 'Ligaspiel' AND M.saison_id = %d AND M.liga_id = %d AND M.spieltag = %d ORDER BY M.datum ASC",
			array((int) $seasonId, (int) $ligaId, (int) $matchday)
		);
		$md = (int) $matchday;
		$ln = trim((string) $leagueName);
		if ($ln === '') {
			$ln = 'Liga';
		}
		$assetBase = self::resolveForumAssetBase();
		$head = $isReview ? 'Nachbericht' : 'Vorbericht';
		$sub = $isReview ? 'Spieltagsrückblick' : 'Spieltagsvorschau';
		$badge = $isReview ? 'Spieltagsbericht' : 'Spieltagsvorschau';
		$parts = array();
		$parts[] = '<div style="font-family:Segoe UI,Roboto,Arial,sans-serif;color:#2a2a2a;margin-bottom:14px;">'
			. '<span style="display:inline-block;background:#e67e22;color:#fff;padding:4px 12px;border-radius:4px;font-size:12px;font-weight:700;letter-spacing:.02em;">' . self::escapeHtml($badge) . '</span>'
			. '<div style="margin-top:10px;font-size:15px;font-weight:700;">' . self::escapeHtml($head . ' — ' . $sub) . '</div>';
		if (!$suppressDefaultIntroParagraph) {
			$parts[] = '<div style="margin-top:8px;font-size:13px;line-height:1.5;color:#444;">';
			if ($isReview) {
				$parts[] = self::escapeHtml('Der ' . $md . '. Spieltag in ' . $ln . ' ist abgeschlossen. Hier die zentralen Ergebnisse des Spieltags.');
			} else {
				$parts[] = self::escapeHtml('Der ' . $md . '. Spieltag in ' . $ln . ' steht bevor. Die Paarungen im Überblick.');
			}
			$parts[] = '</div>';
		}
		$parts[] = '</div>';
		if ($assetBase === '') {
			$parts[] = '<p style="color:#a94442;font-size:13px;"><strong>Hinweis:</strong> In den Spieleinstellungen „Homepage“ und ggf. „Öffentliche Spiel-URL für Foren-HTML (Logos)“ setzen, damit Vereinslogos im Forum geladen werden können.</p>';
		}
		while ($m = $matches->fetch_array()) {
			$postLines = array();
			$mid = (int) ($m['id'] ?? 0);
			if ($isReview && (string) ($m['berechnet'] ?? '') === '1') {
				if ($mid > 0) {
					$postLines = self::getMatchPostgameDetailLines($db, $mid);
				}
			}
			$narrative = ($mid > 0 && isset($matchNarrativeBySpielId[$mid])) ? (string) $matchNarrativeBySpielId[$mid] : '';
			if (trim($narrative) === '') {
				$narrative = self::buildLeagueMatchEditorial(array(
					'id' => $mid,
					'home_name' => (string) ($m['home_name'] ?? ''),
					'guest_name' => (string) ($m['guest_name'] ?? ''),
					'home_tore' => (int) ($m['home_tore'] ?? 0),
					'gast_tore' => (int) ($m['gast_tore'] ?? 0),
					'berechnet' => (string) ($m['berechnet'] ?? ''),
				), (bool) $isReview);
			}
			$parts[] = self::buildForumMatchCardHtml(
				$assetBase,
				(string) ($m['home_name'] ?? ''),
				(string) ($m['guest_name'] ?? ''),
				(string) ($m['home_bild'] ?? ''),
				(string) ($m['guest_bild'] ?? ''),
				$isReview,
				(string) ($m['berechnet'] ?? ''),
				(int) ($m['home_tore'] ?? 0),
				(int) ($m['gast_tore'] ?? 0),
				$postLines,
				$narrative
			);
		}
		$matches->free();
		$standMode = $isReview ? 'review' : 'preview';
		$standRows = LeagueNewsDataService::getLeagueNewsMatchdayStandings(
			$websoccer,
			$db,
			(int) $ligaId,
			(int) $seasonId,
			(int) $matchday,
			$standMode
		);
		if ($isReview) {
			$parts[] = LeagueNewsDataService::renderForumMatchdayWidgetsHtml($websoccer, $db, (int) $ligaId, (int) $seasonId, (int) $matchday, true, 'stats');
		}
		$parts[] = self::buildForumStandingsTableHtml($assetBase, $standRows, $isReview, (int) $matchday);
		if ($isReview) {
			$parts[] = LeagueNewsDataService::renderForumMatchdayWidgetsHtml($websoccer, $db, (int) $ligaId, (int) $seasonId, (int) $matchday, true, 'next');
		}
		$url = trim((string) $frontendDetailUrl);
		if ($url !== '') {
			$parts[] = '<p style="margin-top:8px;font-size:13px;"><a href="' . self::escapeHtml($url) . '">' . self::escapeHtml('Vollständiger Bericht im Spiel') . '</a></p>';
		}
		return implode("\n", $parts);
	}

	private static function buildCupForumHtmlBody(DbConnection $db, $cupName, $seasonId, $round, $group, $matchday, $isReview) {
		$where = "spieltyp = 'Pokalspiel' AND pokalname = '%s' AND saison_id = %d AND pokalrunde = '%s'";
		$params = array((string) $cupName, (int) $seasonId, (string) $round);
		list($gSql, $gPar) = self::cupSqlPokalgruppeAnd('M.pokalgruppe', $group);
		$where .= $gSql;
		$params = array_merge($params, $gPar);
		$where .= ' ORDER BY datum ASC';
		$r = $db->querySelect(
			'HOME.name AS home_name, GUEST.name AS guest_name, M.home_tore, M.gast_tore, M.berechnet',
			'spiel AS M INNER JOIN verein AS HOME ON HOME.id = M.home_verein INNER JOIN verein AS GUEST ON GUEST.id = M.gast_verein',
			$where,
			$params
		);
		$title = ($isReview ? 'Nachbericht: ' : 'Vorbericht: ') . $cupName . ' - ' . self::cupRoundLabel($round, $group, $matchday);
		$intro = $isReview
			? 'Der Spieltag ist in dieser Pokalrunde abgeschlossen. Hier die zentralen Ergebnisse im Überblick.'
			: 'Der nächste Spieltag in diesem Pokal steht bevor. Hier die Paarungen im Überblick.';
		$items = array();
		while ($m = $r->fetch_array()) {
			$pair = self::escapeHtml((string) ($m['home_name'] ?? '')) . ' - ' . self::escapeHtml((string) ($m['guest_name'] ?? ''));
			if ($isReview && (string) ($m['berechnet'] ?? '') === '1') {
				$pair .= ' (' . (int) ($m['home_tore'] ?? 0) . ':' . (int) ($m['gast_tore'] ?? 0) . ')';
			}
			$items[] = '<li>' . $pair . '</li>';
		}
		$r->free();
		return '<h2>' . self::escapeHtml($title) . '</h2>'
			. '<p>' . self::escapeHtml($intro) . '</p>'
			. '<ul>' . implode('', $items) . '</ul>';
	}

	/**
	 * Nach Pokal-Nachbericht: ausgeloste nächste Runde als Forum-HTML (Karten mit „vs“).
	 */
	private static function appendCupNextDrawForumHtml(DbConnection $db, $assetBase, $cupName, $seasonId, $completedRound, $completedGroup) {
		$nextGrp = self::findCupNextDrawnRoundGroup($db, $cupName, $seasonId);
		if ($nextGrp === null) {
			return '';
		}
		if (trim((string) $completedRound) === $nextGrp['pokalrunde'] && trim((string) $completedGroup) === $nextGrp['pokalgruppe']) {
			return '';
		}
		$openNext = self::getCupOpenMatchesForRoundGroup($db, $cupName, $seasonId, $nextGrp['pokalrunde'], $nextGrp['pokalgruppe']);
		if (!count($openNext)) {
			return '';
		}
		$mdShow = (int) $nextGrp['min_spieltag'];
		if ($mdShow < 1) {
			$mdShow = 1;
		}
		$nextLbl = self::cupRoundLabel($nextGrp['pokalrunde'], $nextGrp['pokalgruppe'], $mdShow);
		$titleDraw = hasMessage('league_news_cup_draw_followup_heading')
			? getMessage('league_news_cup_draw_followup_heading')
			: 'Auslosung';
		$intro = getMessage('league_news_cup_draw_followup_intro', $nextLbl);
		$html = '<div style="margin:22px auto 0;max-width:580px;border-top:2px dashed #d4af37;padding-top:16px;font-family:Segoe UI,Roboto,Arial,sans-serif;">'
			. '<span style="display:inline-block;background:#2c5282;color:#fff;padding:3px 10px;border-radius:4px;font-size:11px;font-weight:700;">' . self::escapeHtml($titleDraw) . '</span>'
			. '<div style="margin-top:10px;font-size:14px;font-weight:700;color:#111111;">' . self::escapeHtml($nextLbl) . '</div>'
			. '<p style="margin:8px 0 12px;font-size:12px;line-height:1.45;color:#333333;">' . self::escapeHtml($intro) . '</p>';
		foreach ($openNext as $m) {
			$mid = (int) ($m['id'] ?? 0);
			if ($mid < 1) {
				continue;
			}
			$rr = $db->querySelect(
				'M.berechnet, M.home_tore, M.gast_tore, HOME.name AS home_name, HOME.bild AS home_bild, GUEST.name AS guest_name, GUEST.bild AS guest_bild',
				'spiel AS M INNER JOIN verein AS HOME ON HOME.id = M.home_verein INNER JOIN verein AS GUEST ON GUEST.id = M.gast_verein',
				'M.id = %d',
				$mid,
				1
			);
			$row = $rr->fetch_array();
			$rr->free();
			if (!$row) {
				continue;
			}
			$html .= self::buildForumMatchCardHtml(
				$assetBase,
				(string) ($row['home_name'] ?? ''),
				(string) ($row['guest_name'] ?? ''),
				(string) ($row['home_bild'] ?? ''),
				(string) ($row['guest_bild'] ?? ''),
				false,
				(string) ($row['berechnet'] ?? '0'),
				(int) ($row['home_tore'] ?? 0),
				(int) ($row['gast_tore'] ?? 0),
				array()
			);
		}
		$html .= '</div>';
		return $html;
	}

	private static function buildCupForumBbCode(DbConnection $db, $cupName, $seasonId, $round, $group, $matchday, $isReview, $frontendDetailUrl = '') {
		$where = "spieltyp = 'Pokalspiel' AND pokalname = '%s' AND saison_id = %d AND pokalrunde = '%s'";
		$params = array((string) $cupName, (int) $seasonId, (string) $round);
		list($gSql, $gPar) = self::cupSqlPokalgruppeAnd('M.pokalgruppe', $group);
		$where .= $gSql;
		$params = array_merge($params, $gPar);
		$where .= ' ORDER BY datum ASC';
		$r = $db->querySelect(
			'M.id, M.home_tore, M.gast_tore, M.berechnet, HOME.name AS home_name, HOME.bild AS home_bild, GUEST.name AS guest_name, GUEST.bild AS guest_bild',
			'spiel AS M INNER JOIN verein AS HOME ON HOME.id = M.home_verein INNER JOIN verein AS GUEST ON GUEST.id = M.gast_verein',
			$where,
			$params
		);
		$cupNameTrim = trim((string) $cupName);
		$rLabel = self::cupRoundLabel($round, $group, $matchday);
		$assetBase = self::resolveForumAssetBase();
		$head = ($isReview ? 'Nachbericht' : 'Vorbericht') . ' — ' . self::collapseForumPlain($cupNameTrim) . ' — ' . self::collapseForumPlain($rLabel);
		$badge = $isReview ? 'Spieltagsbericht' : 'Spieltagsvorschau';
		$parts = array();
		$parts[] = '<div style="font-family:Segoe UI,Roboto,Arial,sans-serif;color:#2a2a2a;margin-bottom:14px;">'
			. '<span style="display:inline-block;background:#e67e22;color:#fff;padding:4px 12px;border-radius:4px;font-size:12px;font-weight:700;">' . self::escapeHtml($badge) . '</span>'
			. '<div style="margin-top:10px;font-size:15px;font-weight:700;">' . self::escapeHtml($head) . '</div>'
			. '<div style="margin-top:8px;font-size:13px;line-height:1.5;color:#444;">'
			. self::escapeHtml($isReview
				? 'Die Runde ist abgeschlossen. Ergebnisse und Spielverläufe pro Partie unten.'
				: 'Die anstehenden Partien dieser Runde im Überblick.')
			. '</div></div>';
		if ($assetBase === '') {
			$parts[] = '<p style="color:#a94442;font-size:13px;"><strong>Hinweis:</strong> „Homepage“ bzw. „Öffentliche Spiel-URL für Foren-HTML (Logos)“ in den Einstellungen setzen, damit Logos im Forum erreichbar sind.</p>';
		}
		while ($m = $r->fetch_array()) {
			$postLines = array();
			if ($isReview && (string) ($m['berechnet'] ?? '') === '1') {
				$mid = (int) ($m['id'] ?? 0);
				if ($mid > 0) {
					$postLines = self::getMatchPostgameDetailLines($db, $mid);
				}
			}
			$parts[] = self::buildForumMatchCardHtml(
				$assetBase,
				(string) ($m['home_name'] ?? ''),
				(string) ($m['guest_name'] ?? ''),
				(string) ($m['home_bild'] ?? ''),
				(string) ($m['guest_bild'] ?? ''),
				$isReview,
				(string) ($m['berechnet'] ?? ''),
				(int) ($m['home_tore'] ?? 0),
				(int) ($m['gast_tore'] ?? 0),
				$postLines
			);
		}
		$r->free();
		if ($isReview) {
			$drawHtml = self::appendCupNextDrawForumHtml($db, $assetBase, $cupNameTrim, (int) $seasonId, (string) $round, (string) $group);
			if ($drawHtml !== '') {
				$parts[] = $drawHtml;
			}
		}
		$url = trim((string) $frontendDetailUrl);
		if ($url !== '') {
			$parts[] = '<p style="margin-top:8px;font-size:13px;"><a href="' . self::escapeHtml($url) . '">' . self::escapeHtml('Vollständiger Bericht im Spiel') . '</a></p>';
		}
		return implode("\n", $parts);
	}

	private static function escapeHtml($value) {
		return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
	}

	private static function cupRoundLabel($round, $group, $matchday) {
		$label = trim((string) $round);
		if ($label === '') {
			$label = 'Runde';
		}
		$grp = trim((string) $group);
		if ($grp !== '') {
			$label .= ' - ' . $grp;
		}
		$md = (int) $matchday;
		if ($md > 0) {
			$label .= ' (' . $md . '. Spieltag)';
		}
		return $label;
	}

	private static function cupRoundKey($round, $group, $matchday) {
		return trim((string) $round) . '|' . trim((string) $group) . '|' . (int) $matchday;
	}

	private static function createGenericNews(DbConnection $db, $title, $body) {
		$db->queryInsert(array(
			'datum' => (string) getNowAsTimestamp(),
			'autor_id' => '0',
			'titel' => (string) $title,
			'nachricht' => (string) $body,
			'status' => '1',
			'c_br' => '1',
			'c_links' => '0',
			'c_smilies' => '0',
		), 'news');
		return (int) $db->getLastInsertedId();
	}

	private static function publishForumIfEnabled(array $cfg, $kind, $title, $message, $existingThreadId = 0) {
		if ((int) ($cfg['forum_enabled'] ?? 0) !== 1) {
			return 0;
		}
		if ($kind === self::KIND_REVIEW && $existingThreadId > 0 && class_exists('WoltLabForumBridgeService')) {
			$result = WoltLabForumBridgeService::replyToThread((int) $existingThreadId, (string) $message);
			if (!empty($result['ok'])) {
				return (int) $existingThreadId;
			}
		}
		$boardId = ($kind === self::KIND_PREVIEW)
			? (int) ($cfg['forum_board_preview_id'] ?? 0)
			: (int) ($cfg['forum_board_review_id'] ?? 0);
		if ($boardId < 1 || !class_exists('WoltLabForumBridgeService')) {
			return 0;
		}
		$payload = array(
			'boardId' => $boardId,
			'title' => (string) $title,
			'message' => (string) $message,
			'overwrite' => true,
		);
		$result = WoltLabForumBridgeService::publishSquadThread($payload);
		if (!empty($result['ok'])) {
			return isset($result['threadId']) ? (int) $result['threadId'] : 0;
		}
		return 0;
	}

	private static function normalizeForumThreadMode($mode) {
		return ((string) $mode === self::FORUM_THREAD_MODE_SEPARATE)
			? self::FORUM_THREAD_MODE_SEPARATE
			: self::FORUM_THREAD_MODE_COMBINED;
	}

	private static function forumThreadForReview(DbConnection $db, array $cfg, $scope, $scopeId, $scopeKey, $seasonId, $roundKey) {
		if (self::normalizeForumThreadMode($cfg['forum_thread_mode'] ?? self::FORUM_THREAD_MODE_COMBINED) !== self::FORUM_THREAD_MODE_COMBINED) {
			return 0;
		}
		$r = $db->querySelect(
			'forum_thread_id',
			self::TABLE_LOG,
			"scope = '%s' AND scope_id = %d AND scope_key = '%s' AND season_id = %d AND round_key = '%s' AND kind = '%s' AND forum_thread_id > 0",
			array((string) $scope, (int) $scopeId, (string) $scopeKey, (int) $seasonId, (string) $roundKey, self::KIND_PREVIEW),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return $row ? (int) ($row['forum_thread_id'] ?? 0) : 0;
	}

	private static function getOrCreateCfg(DbConnection $db, $scope, $scopeId, $scopeKey) {
		$scope = trim((string) $scope);
		$scopeId = (int) $scopeId;
		$scopeKey = trim((string) $scopeKey);
		$r = $db->querySelect('*', self::TABLE_CFG, "scope = '%s' AND scope_id = %d AND scope_key = '%s'", array($scope, $scopeId, $scopeKey), 1);
		$row = $r->fetch_array();
		$r->free();
		if ($row) {
			return $row;
		}
		$db->queryInsert(array(
			'scope' => $scope,
			'scope_id' => (string) $scopeId,
			'scope_key' => $scopeKey,
			'enabled' => '1',
			'preview_hours_before' => '24',
			'review_delay_minutes' => '10',
			'forum_enabled' => '0',
			'forum_board_preview_id' => '0',
			'forum_board_review_id' => '0',
			'forum_thread_mode' => self::FORUM_THREAD_MODE_COMBINED,
			'updated_at' => (string) getNowAsTimestamp(),
		), self::TABLE_CFG);
		$r = $db->querySelect('*', self::TABLE_CFG, "scope = '%s' AND scope_id = %d AND scope_key = '%s'", array($scope, $scopeId, $scopeKey), 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? $row : array();
	}

	private static function logExists(DbConnection $db, $scope, $scopeId, $scopeKey, $seasonId, $roundKey, $kind) {
		$r = $db->querySelect(
			'id',
			self::TABLE_LOG,
			"scope = '%s' AND scope_id = %d AND scope_key = '%s' AND season_id = %d AND round_key = '%s' AND kind = '%s'",
			array((string) $scope, (int) $scopeId, (string) $scopeKey, (int) $seasonId, (string) $roundKey, (string) $kind),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		return (bool) $row;
	}

	private static function insertLog(DbConnection $db, $scope, $scopeId, $scopeKey, $seasonId, $roundKey, $kind, $newsRef, $forumThreadId = 0) {
		$db->queryInsert(array(
			'scope' => (string) $scope,
			'scope_id' => (string) ((int) $scopeId),
			'scope_key' => (string) $scopeKey,
			'season_id' => (string) ((int) $seasonId),
			'round_key' => (string) $roundKey,
			'kind' => (string) $kind,
			'created_at' => (string) getNowAsTimestamp(),
			'news_ref' => (string) $newsRef,
			'forum_thread_id' => (string) ((int) $forumThreadId),
		), self::TABLE_LOG);
	}

	/**
	 * Foren-HTML für manuelle Liga-News (Spieltags-Vorschau/-Nachbericht): gleiche Karten + Tabelle wie Auto-News.
	 *
	 * @param string $frontendDetailUrl absolute URL zur Liga-News-Detailseite
	 * @param array<int,string> $matchNarrativeBySpielId optional: Freitext pro Spiel-ID (Liga-News-Editor)
	 * @param bool $suppressDefaultIntroParagraph optional: eingebauten Kurz-Intro-Satz im Karten-Header auslassen
	 */
	public static function renderLeagueMatchdayForumHtml(WebSoccer $websoccer, DbConnection $db, $seasonId, $ligaId, $matchday, $isReview, $leagueName, $frontendDetailUrl = '', array $matchNarrativeBySpielId = array(), $suppressDefaultIntroParagraph = false) {
		return self::buildLeagueForumBbCode(
			$websoccer,
			$db,
			(int) $seasonId,
			(int) $ligaId,
			(int) $matchday,
			(bool) $isReview,
			(string) $leagueName,
			(string) $frontendDetailUrl,
			$matchNarrativeBySpielId,
			(bool) $suppressDefaultIntroParagraph
		);
	}

	private static function pickSystemAuthorUserId(DbConnection $db) {
		$r = $db->querySelect('id', 'user', '1 ORDER BY id ASC', array(), 1);
		$row = $r->fetch_array();
		$r->free();
		return $row ? (int) ($row['id'] ?? 1) : 1;
	}

	private static function pickLeagueArticleAuthorUserId(DbConnection $db, $ligaId) {
		$r = $db->querySelect('league_leader_user_id', 'liga', 'id = %d', (int) $ligaId, 1);
		$row = $r->fetch_array(); $r->free();
		$leaderId = (int) ($row['league_leader_user_id'] ?? 0);
		return $leaderId > 0 ? $leaderId : self::pickSystemAuthorUserId($db);
	}
}

?>
