<?php
/**
 * Phase 2 MVP: Fanclub banners + magazine reactions.
 */
class FanclubReactionsService {
	const T_TEMPLATE = 'fanclub_banner_template';
	const T_LOG = 'fanclub_reaction_log';
	const T_RULE = 'fanclub_reaction_rule';
	const TRIGGER_STAR_SALE = 'star_sale';
	const TRIGGER_DERBY_LOSS = 'derby_loss';
	const TRIGGER_LATE_WIN = 'late_winner';
	const TRIGGER_UPSET_WIN = 'upset_win';
	const DEFAULT_COOLDOWN_HOURS = 72;

	public static function ensureSchema(DbConnection $db) {
		if (ClubCultureService::ready($db)) return true;
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		self::installSchema($db);
	}

	public static function installSchema(DbConnection $db): void {
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_TEMPLATE . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`trigger_key` varchar(32) NOT NULL,
				`banner_text` varchar(255) NOT NULL,
				`visibility` varchar(16) NOT NULL DEFAULT 'both',
				`active` tinyint(1) NOT NULL DEFAULT 1,
				`created_ts` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_fbt_trigger` (`trigger_key`,`active`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_LOG . "` (
				`id` int(10) NOT NULL AUTO_INCREMENT,
				`club_id` int(10) NOT NULL,
				`fanclub_id` int(10) NOT NULL DEFAULT 0,
				`trigger_key` varchar(32) NOT NULL,
				`player_id` int(10) NOT NULL DEFAULT 0,
				`match_id` int(10) NOT NULL DEFAULT 0,
				`context_text` varchar(255) NOT NULL DEFAULT '',
				`created_ts` int(11) NOT NULL,
				PRIMARY KEY (`id`),
				KEY `idx_frl_club_trigger` (`club_id`,`trigger_key`,`created_ts`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_RULE . "` (
				`trigger_key` varchar(32) NOT NULL,
				`chance_percent` tinyint(3) NOT NULL DEFAULT 20,
				`cooldown_hours` int(11) NOT NULL DEFAULT 72,
				PRIMARY KEY (`trigger_key`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
		self::ensureLogColumns($db);
		self::seedDefaults($db);
		self::seedRuleDefaults($db);
	}

	private static function ensureLogColumns(DbConnection $db) {
		$hasMatchId = false;
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . self::T_LOG . "` LIKE 'match_id'");
		if ($res) {
			$hasMatchId = ($res->num_rows > 0);
			$res->free();
		}
		if (!$hasMatchId) {
			@$db->connection->query("ALTER TABLE `" . self::T_LOG . "` ADD COLUMN `match_id` int(10) NOT NULL DEFAULT 0 AFTER `player_id`");
		}
	}

	private static function seedDefaults(DbConnection $db) {
		$r = $db->querySelect('COUNT(*) AS hits', self::T_TEMPLATE, "trigger_key = '%s'", self::TRIGGER_STAR_SALE, 1);
		$row = $r->fetch_array();
		$r->free();
		if ((int) ($row['hits'] ?? 0) > 0) {
			return;
		}
		$now = getNowAsTimestamp();
		$defaults = array(
			'Wir sind enttaeuscht! Warum verkauft ihr {player}?',
			'Fanprotest: {player} darf nicht ersetzt werden!',
			'Der Verkauf von {player} tut weh - wir erwarten Antworten!',
		);
		foreach ($defaults as $t) {
			$db->queryInsert(array(
				'trigger_key' => self::TRIGGER_STAR_SALE,
				'banner_text' => $t,
				'visibility' => 'both',
				'active' => '1',
				'created_ts' => $now,
			), self::T_TEMPLATE);
		}
		self::insertDefaultTemplatesIfMissing($db, self::TRIGGER_DERBY_LOSS, array(
			'Derby verloren gegen {opponent} ({score}) - das schmerzt im Fanblock.',
			'Das Derby gegen {opponent} ging mit {score} verloren. Wir erwarten eine Reaktion.',
		));
		self::insertDefaultTemplatesIfMissing($db, self::TRIGGER_LATE_WIN, array(
			'Was fuer ein Finish! {club} siegt spaet mit {score} gegen {opponent}.',
			'Last-Minute-Ekstase: {club} dreht das in der Schlussphase ({score}).',
		));
		self::insertDefaultTemplatesIfMissing($db, self::TRIGGER_UPSET_WIN, array(
			'Ueberraschungssieg! {club} bezwingt Favorit {opponent} ({score}).',
			'Starker Auftritt: {club} holt als Underdog ein {score} gegen {opponent}.',
		));
	}

	private static function insertDefaultTemplatesIfMissing(DbConnection $db, $triggerKey, array $templates) {
		$r = $db->querySelect('COUNT(*) AS hits', self::T_TEMPLATE, "trigger_key = '%s'", (string) $triggerKey, 1);
		$row = $r->fetch_array();
		$r->free();
		if ((int) ($row['hits'] ?? 0) > 0) {
			return;
		}
		$now = getNowAsTimestamp();
		foreach ($templates as $t) {
			$db->queryInsert(array(
				'trigger_key' => (string) $triggerKey,
				'banner_text' => (string) $t,
				'visibility' => 'both',
				'active' => '1',
				'created_ts' => $now,
			), self::T_TEMPLATE);
		}
	}

	private static function seedRuleDefaults(DbConnection $db) {
		foreach ([self::TRIGGER_STAR_SALE=>[45,72],self::TRIGGER_DERBY_LOSS=>[28,72],
			self::TRIGGER_LATE_WIN=>[22,48],self::TRIGGER_UPSET_WIN=>[18,48]] as $key=>[$chance,$cooldown]) {
			FanCenterService::query($db,'INSERT IGNORE INTO fanclub_reaction_rule (trigger_key,chance_percent,cooldown_hours) VALUES (?,?,?)',
				[$key,$chance,$cooldown]);
		}
	}

	public static function triggerStarSale(WebSoccer $websoccer, DbConnection $db, $sellerClubId, $playerId, $fee) {
		self::ensureSchema($db);
		$sellerClubId = (int) $sellerClubId;
		$playerId = (int) $playerId;
		$fee = (int) $fee;
		if ($sellerClubId < 1 || $playerId < 1 || $fee < 1) {
			return;
		}
		$player = PlayersDataService::getPlayerById($websoccer, $db, $playerId);
		$strength = (int) ($player['player_strength'] ?? 0);
		$threshold = (int) getConfig('fanclub_star_sale_strength_threshold', 72);
		if ($strength < $threshold) {
			return;
		}

		$fanclub = self::getLargestFanclub($db, $sellerClubId);
		if (!$fanclub) {
			return;
		}
		$template = self::pickTemplate($db, self::TRIGGER_STAR_SALE);
		if (!$template) {
			return;
		}
		$rule = self::getRule($db, self::TRIGGER_STAR_SALE, 45, 72);
		if (!self::shouldTriggerByChance((int) $rule['chance_percent'])) {
			return;
		}
		if (self::isInCooldown($db, $sellerClubId, self::TRIGGER_STAR_SALE, (int) $rule['cooldown_hours'])) {
			return;
		}
		$playerName = (strlen((string) ($player['player_pseudonym'] ?? '')) > 0)
			? (string) $player['player_pseudonym']
			: trim((string) ($player['player_firstname'] ?? '') . ' ' . (string) ($player['player_lastname'] ?? ''));
		if (!strlen($playerName)) {
			$playerName = 'Spieler #' . $playerId;
		}
		$banner = str_replace('{player}', $playerName, (string) $template['banner_text']);
		$banner = substr($banner, 0, 250);

		$now = getNowAsTimestamp();
		$db->queryInsert(array(
			'club_id' => $sellerClubId,
			'fanclub_id' => (int) ($fanclub['id'] ?? 0),
			'trigger_key' => self::TRIGGER_STAR_SALE,
			'player_id' => $playerId,
			'match_id' => 0,
			'context_text' => $banner,
			'created_ts' => $now,
		), self::T_LOG);

		$visibility = isset($template['visibility']) ? (string) $template['visibility'] : 'both';
		$allowMagazine = ($visibility === 'magazine' || $visibility === 'both');
		// Magazine integration (club news) for "magazine"/"both".
		if ($allowMagazine && class_exists('ClubNewsDataService')) {
			ClubNewsDataService::ensureSchema($db);
			$title = 'Fanreaktion: ' . $playerName;
			$club = TeamsDataService::getTeamSummaryById($websoccer, $db, $sellerClubId);
			$clubName = isset($club['team_name']) ? (string) $club['team_name'] : 'Verein';
			$db->queryInsert(array(
				'verein_id' => (string) $sellerClubId,
				'title' => $title,
				'author_user_id' => (string) ((int) ($club['user_id'] ?? 0)),
				'category' => ClubNewsDataService::CAT_STATEMENT,
				'created_at' => (string) $now,
				'updated_at' => (string) $now,
				'published' => '1',
			), ClubNewsDataService::T_NEWS);
			$newsId = (int) $db->getLastInsertedId();
			$body = $banner . ' (Fanclub: ' . (string) ($fanclub['name'] ?? 'Fans') . ', Verein: ' . $clubName . ', Abloese: ' . number_format($fee, 0, ',', ' ') . ' ' . getConfig('game_currency') . ')';
			$db->queryInsert(array(
				'news_id' => (string) $newsId,
				'sort_order' => '0',
				'block_type' => ClubNewsDataService::BLK_TEXT,
				'content_json' => LeagueNewsDataService::encodeJsonForDbColumn(array('body' => $body)),
			), ClubNewsDataService::T_BLOCK);
		}
		if ($visibility === 'ticker' || $visibility === 'both') {
			self::publishLeagueReaction($db, $sellerClubId, 'Fanreaktion Transfer', $banner);
		}
	}

	public static function triggerMatchOutcome(WebSoccer $websoccer, DbConnection $db, $matchId, $homeClubId, $guestClubId, $homeGoals, $guestGoals, $isLateDecider) {
		self::ensureSchema($db);
		$matchId = (int) $matchId;
		$homeClubId = (int) $homeClubId;
		$guestClubId = (int) $guestClubId;
		$homeGoals = (int) $homeGoals;
		$guestGoals = (int) $guestGoals;
		$isLateDecider = (bool) $isLateDecider;
		if ($matchId < 1 || $homeClubId < 1 || $guestClubId < 1 || $homeClubId === $guestClubId) {
			return;
		}

		$homeStrength = self::getClubStrength($db, $homeClubId);
		$guestStrength = self::getClubStrength($db, $guestClubId);
		$homeName = self::getClubName($db, $homeClubId);
		$guestName = self::getClubName($db, $guestClubId);
		$score = $homeGoals . ':' . $guestGoals;
		$isDerby = class_exists('ClubRelationsService')
			? ClubRelationsService::isAcceptedDerbyBetween($db, $homeClubId, $guestClubId)
			: false;
		$winnerId = 0;
		$loserId = 0;
		if ($homeGoals > $guestGoals) {
			$winnerId = $homeClubId;
			$loserId = $guestClubId;
		} elseif ($guestGoals > $homeGoals) {
			$winnerId = $guestClubId;
			$loserId = $homeClubId;
		}

		if ($isDerby && $loserId > 0) {
			self::emitMatchReaction($db, $matchId, $loserId, self::TRIGGER_DERBY_LOSS, array(
				'club' => ($loserId === $homeClubId) ? $homeName : $guestName,
				'opponent' => ($loserId === $homeClubId) ? $guestName : $homeName,
				'score' => $score,
			), 28, 72);
		}
		if ($isLateDecider && $winnerId > 0) {
			self::emitMatchReaction($db, $matchId, $winnerId, self::TRIGGER_LATE_WIN, array(
				'club' => ($winnerId === $homeClubId) ? $homeName : $guestName,
				'opponent' => ($winnerId === $homeClubId) ? $guestName : $homeName,
				'score' => $score,
			), 22, 48);
		}

		$strengthGap = abs($homeStrength - $guestStrength);
		if ($winnerId > 0 && $strengthGap >= (int) getConfig('fanclub_reaction_upset_gap', 8)) {
			$winnerStrength = ($winnerId === $homeClubId) ? $homeStrength : $guestStrength;
			$loserStrength = ($winnerId === $homeClubId) ? $guestStrength : $homeStrength;
			if ($winnerStrength < $loserStrength) {
				self::emitMatchReaction($db, $matchId, $winnerId, self::TRIGGER_UPSET_WIN, array(
					'club' => ($winnerId === $homeClubId) ? $homeName : $guestName,
					'opponent' => ($winnerId === $homeClubId) ? $guestName : $homeName,
					'score' => $score,
				), 18, 48);
			}
		}
	}

	public static function getTemplates(DbConnection $db, $triggerKey = '') {
		self::ensureSchema($db);
		$where = '1=1';
		$params = array();
		if (strlen((string) $triggerKey)) {
			$where = "trigger_key = '%s'";
			$params = (string) $triggerKey;
		}
		$res = $db->querySelect('*', self::T_TEMPLATE, $where . ' ORDER BY id DESC', $params, 500);
		$rows = array();
		while ($row = $res->fetch_array()) $rows[] = $row;
		$res->free();
		return $rows;
	}

	private static function emitMatchReaction(DbConnection $db, $matchId, $clubId, $triggerKey, array $ctx, $defaultChancePercent, $defaultCooldownHours) {
		$clubId = (int) $clubId;
		$matchId = (int) $matchId;
		if ($clubId < 1 || $matchId < 1) {
			return;
		}
		if (!self::isFirstTeamClub($db, $clubId)) {
			return;
		}
		$rule = self::getRule($db, (string) $triggerKey, (int) $defaultChancePercent, (int) $defaultCooldownHours);
		if (!self::shouldTriggerByChance((int) $rule['chance_percent'])) {
			return;
		}
		if (self::isInCooldown($db, $clubId, $triggerKey, (int) $rule['cooldown_hours'])) {
			return;
		}
		if (self::alreadyTriggeredForMatch($db, $clubId, $triggerKey, $matchId)) {
			return;
		}

		$fanclub = self::getLargestFanclub($db, $clubId);
		if (!$fanclub) {
			return;
		}
		$template = self::pickTemplate($db, $triggerKey);
		if (!$template) {
			return;
		}
		$banner = self::renderTemplate((string) $template['banner_text'], $ctx);
		$banner = substr($banner, 0, 250);
		$now = getNowAsTimestamp();
		$db->queryInsert(array(
			'club_id' => $clubId,
			'fanclub_id' => (int) ($fanclub['id'] ?? 0),
			'trigger_key' => (string) $triggerKey,
			'player_id' => 0,
			'match_id' => $matchId,
			'context_text' => $banner,
			'created_ts' => $now,
		), self::T_LOG);

		$visibility = isset($template['visibility']) ? (string) $template['visibility'] : 'both';
		if ($visibility === 'ticker' || $visibility === 'both') {
			self::publishLeagueReaction($db, $clubId, 'Fanreaktion Spiel', $banner);
		}
		if (($visibility === 'magazine' || $visibility === 'both') && class_exists('ClubNewsDataService')) {
			$clubName = self::getClubName($db, $clubId);
			$title = 'Fanreaktion: ' . $clubName;
			$res = $db->querySelect('user_id', 'verein', 'id = %d', (int) $clubId, 1);
			$row = $res->fetch_array();
			$res->free();
			$author = (int) ($row['user_id'] ?? 0);
			if ($author > 0) {
				ClubNewsDataService::ensureSchema($db);
				$db->queryInsert(array(
					'verein_id' => (string) $clubId,
					'title' => $title,
					'author_user_id' => (string) $author,
					'category' => ClubNewsDataService::CAT_STATEMENT,
					'created_at' => (string) $now,
					'updated_at' => (string) $now,
					'published' => '1',
				), ClubNewsDataService::T_NEWS);
				$newsId = (int) $db->getLastInsertedId();
				$db->queryInsert(array(
					'news_id' => (string) $newsId,
					'sort_order' => '0',
					'block_type' => ClubNewsDataService::BLK_TEXT,
					'content_json' => LeagueNewsDataService::encodeJsonForDbColumn(array('body' => $banner)),
				), ClubNewsDataService::T_BLOCK);
			}
		}
	}

	public static function createTemplate(DbConnection $db, $triggerKey, $text, $visibility) {
		self::ensureSchema($db);
		$triggerKey = trim((string) $triggerKey);
		$text = trim((string) $text);
		$visibility = trim((string) $visibility);
		if (!strlen($triggerKey) || strlen($text) < 5) {
			return;
		}
		if (!in_array($visibility, array('ticker', 'magazine', 'both'), true)) {
			$visibility = 'both';
		}
		$db->queryInsert(array(
			'trigger_key' => $triggerKey,
			'banner_text' => substr($text, 0, 255),
			'visibility' => $visibility,
			'active' => '1',
			'created_ts' => getNowAsTimestamp(),
		), self::T_TEMPLATE);
	}

	public static function deleteTemplate(DbConnection $db, $id) {
		$db->queryDelete(self::T_TEMPLATE, 'id = %d', (int) $id);
	}

	private static function getLargestFanclub(DbConnection $db, $clubId) {
		$active=ClubCultureService::ready($db)?" AND culture_status<>'dissolved' AND members_count>0":'';
		$res = $db->querySelect('*', ClubRelationsService::T_FAN, "club_id = %d$active ORDER BY members_count DESC, id ASC", (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ?: null;
	}

	private static function getClubStrength(DbConnection $db, $clubId) {
		$res = $db->querySelect('strength', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['strength'] ?? 0);
	}

	private static function getClubName(DbConnection $db, $clubId) {
		$res = $db->querySelect('name', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		return (string) ($row['name'] ?? ('#' . (int) $clubId));
	}

	private static function isFirstTeamClub(DbConnection $db, $clubId) {
		$res = $db->querySelect('team_type, nationalteam', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return false;
		}
		return ((string) ($row['team_type'] ?? '') === 'first' && (string) ($row['nationalteam'] ?? '0') === '0');
	}

	private static function shouldTriggerByChance($chancePercent) {
		$chancePercent = max(0, min(100, (int) $chancePercent));
		if ($chancePercent < 1) {
			return false;
		}
		return (mt_rand(1, 100) <= $chancePercent);
	}

	public static function getRules(DbConnection $db) {
		self::ensureSchema($db);
		$rows = array();
		$res = $db->querySelect('*', self::T_RULE, '1=1 ORDER BY trigger_key ASC', array(), 50);
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function upsertRule(DbConnection $db, $triggerKey, $chancePercent, $cooldownHours) {
		$triggerKey = trim((string) $triggerKey);
		if (!strlen($triggerKey)) {
			return;
		}
		$chancePercent = max(0, min(100, (int) $chancePercent));
		$cooldownHours = max(1, min(24 * 90, (int) $cooldownHours));
		$res = $db->querySelect('trigger_key', self::T_RULE, "trigger_key = '%s'", $triggerKey, 1);
		$row = $res->fetch_array();
		$res->free();
		if ($row) {
			$db->queryUpdate(
				array('chance_percent' => $chancePercent, 'cooldown_hours' => $cooldownHours),
				self::T_RULE,
				"trigger_key = '%s'",
				$triggerKey
			);
		} else {
			$db->queryInsert(
				array('trigger_key' => $triggerKey, 'chance_percent' => $chancePercent, 'cooldown_hours' => $cooldownHours),
				self::T_RULE
			);
		}
	}

	private static function getRule(DbConnection $db, $triggerKey, $defaultChance, $defaultCooldownHours) {
		$res = $db->querySelect(
			array('chance_percent', 'cooldown_hours'),
			self::T_RULE,
			"trigger_key = '%s'",
			(string) $triggerKey,
			1
		);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return array('chance_percent' => (int) $defaultChance, 'cooldown_hours' => (int) $defaultCooldownHours);
		}
		return array(
			'chance_percent' => (int) ($row['chance_percent'] ?? $defaultChance),
			'cooldown_hours' => (int) ($row['cooldown_hours'] ?? $defaultCooldownHours),
		);
	}

	private static function alreadyTriggeredForMatch(DbConnection $db, $clubId, $triggerKey, $matchId) {
		$res = $db->querySelect(
			'id',
			self::T_LOG,
			"club_id = %d AND trigger_key = '%s' AND match_id = %d",
			array((int) $clubId, (string) $triggerKey, (int) $matchId),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return (bool) $row;
	}

	private static function renderTemplate($tpl, array $ctx) {
		$out = (string) $tpl;
		$replace = array(
			'{player}' => isset($ctx['player']) ? (string) $ctx['player'] : '',
			'{club}' => isset($ctx['club']) ? (string) $ctx['club'] : '',
			'{opponent}' => isset($ctx['opponent']) ? (string) $ctx['opponent'] : '',
			'{score}' => isset($ctx['score']) ? (string) $ctx['score'] : '',
		);
		return strtr($out, $replace);
	}

	private static function pickTemplate(DbConnection $db, $triggerKey) {
		$res = $db->querySelect('*', self::T_TEMPLATE, "trigger_key = '%s' AND active = '1' ORDER BY id DESC", (string) $triggerKey, 20);
		$rows = array();
		while ($row = $res->fetch_array()) $rows[] = $row;
		$res->free();
		if (!count($rows)) return null;
		return $rows[array_rand($rows)];
	}

	private static function isInCooldown(DbConnection $db, $clubId, $triggerKey, $cooldownHours) {
		$clubId = (int) $clubId;
		$triggerKey = (string) $triggerKey;
		$minTs = getNowAsTimestamp() - ((int) $cooldownHours * 3600);
		$res = $db->querySelect(
			'id',
			self::T_LOG,
			"club_id = %d AND trigger_key = '%s' AND created_ts >= %d",
			array($clubId, $triggerKey, (int) $minTs),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		return (bool) $row;
	}

	private static function publishLeagueReaction(DbConnection $db, $clubId, $titlePrefix, $text) {
		if (!class_exists('LeagueNewsDataService')) {
			return;
		}
		$res = $db->querySelect('liga_id, user_id', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $res->fetch_array();
		$res->free();
		$leagueId = (int) ($row['liga_id'] ?? 0);
		$authorUserId = (int) ($row['user_id'] ?? 0);
		if ($leagueId < 1 || $authorUserId < 1) {
			return;
		}
		LeagueNewsDataService::insertAutomatedNewsArticle(
			$db,
			$leagueId,
			$titlePrefix,
			LeagueNewsDataService::CAT_STATEMENT,
			array(array('type' => LeagueNewsDataService::BLK_TEXT, 'content' => array('body' => (string) $text))),
			$authorUserId
		);
	}
}

?>
