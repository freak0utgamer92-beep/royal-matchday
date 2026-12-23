<?php
/******************************************************
 * Vorstand / Managerentlassung: Metriken, Eskalation, Nachrichten, Freigabe des Vereins.
 ******************************************************/

class BoardManagementService {

	private static $_userBanColumnOk;
	private static $_userResignColumnsOk;
	private static $_userNationalResignColumnsOk;
	private static $_boardMembersPool;

	private static function _cfgInt($key, $default) {
		$v = getConfig($key);
		return strlen((string) $v) ? (int) $v : (int) $default;
	}

	private static function _cfgString($key, $default) {
		$v = getConfig($key);
		return strlen(trim((string) $v)) ? trim((string) $v) : $default;
	}

	public static function isEnabled() {
		return self::_cfgInt('board_system_enabled', 0) === 1;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !$db->connection) {
			return;
		}
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `verein_board_state` (
			`verein_id` int(10) NOT NULL,
			`last_sa_spiele` smallint(5) NOT NULL DEFAULT 0,
			`streak_fan` smallint(5) NOT NULL DEFAULT 0,
			`streak_rel` smallint(5) NOT NULL DEFAULT 0,
			`streak_budget` smallint(5) NOT NULL DEFAULT 0,
			`last_notified_level` tinyint(3) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`verein_id`),
			KEY `idx_board_updated` (`updated_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		self::ensureUserBanColumn($db);
		self::ensureUserResignColumns($db);
		self::ensureUserNationalResignColumns($db);
	}

	public static function ensureUserBanColumn(DbConnection $db) {
		if (!$db || !$db->connection || self::$_userBanColumnOk) {
			return;
		}
		$r = @$db->connection->query("SHOW COLUMNS FROM `user` LIKE 'club_takeover_banned_until'");
		if ($r && $r->num_rows > 0) {
			$r->free();
			self::$_userBanColumnOk = true;
			return;
		}
		if ($r) {
			$r->free();
		}
		@$db->connection->query("ALTER TABLE `user` ADD COLUMN `club_takeover_banned_until` int(11) NOT NULL DEFAULT 0");
		self::$_userBanColumnOk = true;
	}

	public static function ensureUserResignColumns(DbConnection $db) {
		if (!$db || !$db->connection || self::$_userResignColumnsOk) {
			return;
		}
		$r = @$db->connection->query("SHOW COLUMNS FROM `user` LIKE 'last_voluntary_resign_season'");
		$hasSeason = ($r && $r->num_rows > 0);
		if ($r) {
			$r->free();
		}
		if (!$hasSeason) {
			@$db->connection->query("ALTER TABLE `user` ADD COLUMN `last_voluntary_resign_season` varchar(64) NOT NULL DEFAULT ''");
		}
		$r = @$db->connection->query("SHOW COLUMNS FROM `user` LIKE 'last_voluntary_resign_at'");
		$hasAt = ($r && $r->num_rows > 0);
		if ($r) {
			$r->free();
		}
		if (!$hasAt) {
			@$db->connection->query("ALTER TABLE `user` ADD COLUMN `last_voluntary_resign_at` int(11) NOT NULL DEFAULT 0");
		}
		self::$_userResignColumnsOk = true;
	}

	public static function ensureUserNationalResignColumns(DbConnection $db) {
		if (!$db || !$db->connection || self::$_userNationalResignColumnsOk) {
			return;
		}
		self::ensureUserColumn($db, 'national_takeover_banned_until', 'int(11) NOT NULL DEFAULT 0 AFTER `club_takeover_banned_until`');
		self::ensureUserColumn($db, 'last_national_resign_season', "varchar(64) NOT NULL DEFAULT '' AFTER `last_voluntary_resign_at`");
		self::ensureUserColumn($db, 'last_national_resign_at', 'int(11) NOT NULL DEFAULT 0 AFTER `last_national_resign_season`');
		self::$_userNationalResignColumnsOk = true;
	}

	private static function ensureUserColumn(DbConnection $db, $column, $definition) {
		$escaped = $db->connection->real_escape_string((string) $column);
		$result = @$db->connection->query("SHOW COLUMNS FROM `user` LIKE '" . $escaped . "'");
		$exists = $result && $result->num_rows > 0;
		if ($result) { $result->free(); }
		if (!$exists) {
			@$db->connection->query("ALTER TABLE `user` ADD COLUMN `" . $escaped . "` " . $definition);
		}
	}

	private static function getCurrentSeasonName(DbConnection $db) {
		$r = $db->querySelect('name', 'saison', "name IS NOT NULL AND name != '' ORDER BY id DESC", array(), 1);
		$row = $r->fetch_array();
		$r->free();
		if ($row && strlen(trim((string) ($row['name'] ?? '')))) {
			return trim((string) $row['name']);
		}
		return '';
	}

	private static function loadBoardMembersPool() {
		if (self::$_boardMembersPool !== null) {
			return self::$_boardMembersPool;
		}
		self::$_boardMembersPool = array();
		$baseFolder = defined('BASE_FOLDER') ? BASE_FOLDER : dirname(dirname(__DIR__));
		$file = rtrim($baseFolder, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'install' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'board_members_50.json';
		$json = @file_get_contents($file);
		$members = $json ? json_decode($json, true) : null;
		if (!is_array($members)) {
			return self::$_boardMembersPool;
		}
		foreach ($members as $member) {
			$id = (int) ($member['id'] ?? 0);
			$name = trim((string) ($member['name'] ?? ''));
			$position = trim((string) ($member['position'] ?? ''));
			if ($id < 1 || $name === '' || $position === '') {
				continue;
			}
			$slug = preg_replace('/[^A-Za-z0-9]+/', '_', $name);
			self::$_boardMembersPool[] = array(
				'id' => $id,
				'name' => $name,
				'position' => $position,
				'portrait' => $id <= 15 ? sprintf('%02d_%s.png', $id, trim($slug, '_')) : '',
			);
		}
		return self::$_boardMembersPool;
	}

	private static function getBoardMembersForClub($teamId) {
		$pool = self::loadBoardMembersPool();
		if (count($pool) === 0) {
			return array(
				array('area' => 'president', 'name' => 'Klaus Berger', 'position' => 'Präsident', 'portrait' => '01_Klaus_Berger.png'),
				array('area' => 'sport', 'name' => 'Michael Hartmann', 'position' => 'Sportvorstand', 'portrait' => '02_Michael_Hartmann.png'),
				array('area' => 'finance', 'name' => 'Thomas Keller', 'position' => 'Finanzvorstand', 'portrait' => '03_Thomas_Keller.png'),
			);
		}
		$pick = function ($ids, $fallbackIndex) use ($pool, $teamId) {
			$candidates = array();
			foreach ($pool as $member) {
				if (in_array((int) $member['id'], $ids, true) && $member['portrait'] !== '') {
					$candidates[] = $member;
				}
			}
			if (count($candidates) === 0) {
				foreach ($pool as $member) {
					$candidates[] = $member;
				}
			}
			$member = $candidates[($teamId + $fallbackIndex) % count($candidates)];
			return $member;
		};
		$president = $pick(array(1, 5, 7, 11, 14, 15), 0);
		$sport = $pick(array(2, 9), 1);
		$finance = $pick(array(3, 6, 10), 2);
		return array(
			array('area' => 'president', 'name' => $president['name'], 'position' => $president['position'], 'portrait' => $president['portrait']),
			array('area' => 'sport', 'name' => $sport['name'], 'position' => $sport['position'], 'portrait' => $sport['portrait']),
			array('area' => 'finance', 'name' => $finance['name'], 'position' => $finance['position'], 'portrait' => $finance['portrait']),
		);
	}

	/**
	 * Titelinszenierung der Vorstandsetage. Die Anzeige wird ausschließlich aus
	 * der zentralen Titelhistorie aufgebaut; ein fehlender Titel bleibt unsichtbar.
	 *
	 * @return array{left:array<int,array<string,mixed>>,right:array<int,array<string,mixed>>}
	 */
	private static function getBoardTrophies(DbConnection $db, $teamId, $leagueId) {
		$empty = array('left' => array(), 'right' => array());
		if (!class_exists('TeamTitlesService')) {
			return $empty;
		}

		try {
			$titles = TeamTitlesService::getTitlesPresentation($db, (int) $teamId, false, (int) $leagueId);
		} catch (Throwable $e) {
			return $empty;
		}

		$summary = isset($titles['summary']) && is_array($titles['summary']) ? $titles['summary'] : array();

		$asset = function ($basename, $fallback) {
			$url = TeamTitlesService::resolveVereinTitelAssetWebPath($basename);
			return $url !== '' ? $url : $fallback;
		};
		$add = function (&$target, $key, $label, $count, $image) {
			$count = (int) $count;
			$image = trim((string) $image);
			$target[] = array(
				'key' => $key,
				'label' => $label,
				'count' => $count,
				'won' => $count > 0 && $image !== '',
				'asset' => $image,
			);
		};

		$meisterAsset = TeamTitlesService::resolveMeisterIconWebPath($db, (int) $leagueId);
		$pokalAsset = TeamTitlesService::resolveLandespokalIconWebPath($db, (int) $leagueId);
		$add($empty['left'], 'meister', 'Meister', $summary['league'] ?? 0, strpos($meisterAsset, '/meister_default.') === false ? $meisterAsset : '');
		$add($empty['left'], 'pokal', 'Pokal', $summary['pokal'] ?? 0, strpos($pokalAsset, '/pokal_default.') === false ? $pokalAsset : '');

		$clubOfYearCount = 0;
		$globalGroups = isset($titles['hof_global_groups']) && is_array($titles['hof_global_groups']) ? $titles['hof_global_groups'] : array();
		foreach ($globalGroups as $group) {
			if ((string) ($group['award_code'] ?? '') === 'klub_des_jahres') {
				$clubOfYearCount = (int) ($group['count'] ?? 0);
				break;
			}
		}
		$add($empty['left'], 'klub_des_jahres', 'Klub des Jahres', $clubOfYearCount, rtrim((string) getConfig('context_root'), '/') . '/img/assets/board/trophies/club-of-year.png');

		$add($empty['right'], 'champions_league', 'Champions League', $summary['cl'] ?? 0, $asset('cl', ''));
		$add($empty['right'], 'europa_league', 'Europa League', $summary['el'] ?? 0, $asset('el', ''));
		$add($empty['right'], 'super_cup', 'Super Cup', $summary['sc'] ?? 0, $asset('supercup', ''));

		return $empty;
	}

	/**
	 * @throws Exception wenn User wegen Vorstands-Entlassung noch gesperrt ist
	 */
	public static function assertUserMayTakeClub(DbConnection $db, $userId) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return;
		}
		self::ensureUserBanColumn($db);
		self::ensureUserResignColumns($db);
		$res = $db->querySelect('club_takeover_banned_until,last_voluntary_resign_at', 'user', 'id = %d', $userId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return;
		}
		$until = (int) $row['club_takeover_banned_until'];
		$voluntaryResignAt = (int) ($row['last_voluntary_resign_at'] ?? 0);
		$now = getNowAsTimestamp();
		if ($until > $now) {
			if ($voluntaryResignAt > 0) {
				throw new Exception(getMessage('board_takeover_after_resign_cooldown', getFormattedDatetime($until)));
			}
			throw new Exception(getMessage('board_takeover_banned', getFormattedDatetime($until)));
		}
		$currentSeason = self::getCurrentSeasonName($db);
		if ($currentSeason !== '') {
			$res = $db->querySelect('last_voluntary_resign_season', 'user', 'id = %d', $userId, 1);
			$urow = $res->fetch_array();
			$res->free();
			$lastSeason = trim((string) ($urow['last_voluntary_resign_season'] ?? ''));
			if ($lastSeason !== '' && $lastSeason === $currentSeason) {
				throw new Exception(getMessage('board_takeover_after_resign_season_lock'));
			}
		}
	}

	public static function assertUserMayResignClub(DbConnection $db, $userId) {
		$state = self::getResignationState($db, $userId, false);
		if (!$state['may_resign']) {
			throw new Exception(getMessage('cancellation_resign_once_per_season_error'));
		}
	}

	public static function assertUserMayTakeNationalTeam(DbConnection $db, $userId) {
		$state = self::getResignationState($db, $userId, true);
		$now = getNowAsTimestamp();
		if ($state['banned_until'] > $now) {
			throw new Exception(getMessage('cancellation_national_takeover_cooldown', getFormattedDatetime($state['banned_until'])));
		}
		if (!$state['may_resign']) {
			throw new Exception(getMessage('cancellation_national_takeover_season_lock'));
		}
	}

	public static function assertUserMayResignNationalTeam(DbConnection $db, $userId) {
		$state = self::getResignationState($db, $userId, true);
		if (!$state['may_resign']) {
			throw new Exception(getMessage('cancellation_national_resign_once_per_season_error'));
		}
	}

	public static function getResignationState(DbConnection $db, $userId, $nationalTeam = false) {
		$userId = (int) $userId;
		self::ensureUserBanColumn($db);
		self::ensureUserResignColumns($db);
		self::ensureUserNationalResignColumns($db);
		$prefix = $nationalTeam ? 'national' : 'voluntary';
		$banColumn = $nationalTeam ? 'national_takeover_banned_until' : 'club_takeover_banned_until';
		$seasonColumn = $nationalTeam ? 'last_national_resign_season' : 'last_voluntary_resign_season';
		$atColumn = $nationalTeam ? 'last_national_resign_at' : 'last_voluntary_resign_at';
		$res = $db->querySelect($banColumn . ',' . $seasonColumn . ',' . $atColumn, 'user', 'id = %d', $userId, 1);
		$row = $res ? $res->fetch_array() : array();
		if ($res) { $res->free(); }
		$currentSeason = self::getCurrentSeasonName($db);
		$lastSeason = trim((string) ($row[$seasonColumn] ?? ''));
		return array(
			'may_resign' => ($currentSeason === '' || $lastSeason === '' || $lastSeason !== $currentSeason),
			'banned_until' => (int) ($row[$banColumn] ?? 0),
			'last_resign_at' => (int) ($row[$atColumn] ?? 0),
			'current_season' => $currentSeason,
			'kind' => $prefix
		);
	}

	public static function userHasAnyManagedTeam(DbConnection $db, $userId) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return false;
		}
		$r = $db->querySelect('id', 'verein', "status = '1' AND user_id = %d", $userId, 1);
		$row = $r->fetch_array();
		$r->free();
		return ($row && isset($row['id']));
	}

	/**
	 * Aktive Vereine/Nationalteams, die der User als Manager führt (IDs aufsteigend).
	 *
	 * @return int[]
	 */
	public static function getManagedTeamIds(DbConnection $db, $userId) {
		$userId = (int) $userId;
		$ids = array();
		if ($userId < 1) {
			return $ids;
		}
		$r = $db->querySelect('id', 'verein', "status = '1' AND user_id = %d ORDER BY id ASC", $userId);
		while ($row = $r->fetch_array()) {
			if (isset($row['id'])) {
				$ids[] = (int) $row['id'];
			}
		}
		$r->free();
		return $ids;
	}

	/**
	 * Prüft, ob der User den angegebenen Verein als Manager führt.
	 */
	public static function userManagesTeamId(DbConnection $db, $userId, $teamId) {
		$userId = (int) $userId;
		$teamId = (int) $teamId;
		if ($userId < 1 || $teamId < 1) {
			return false;
		}
		$r = $db->querySelect('id', 'verein', "status = '1' AND user_id = %d AND id = %d", array($userId, $teamId), 1);
		$row = $r->fetch_array();
		$r->free();
		return ($row && isset($row['id']));
	}

	public static function registerVoluntaryResignation(DbConnection $db, $userId, $hours = 24) {
		$userId = (int) $userId;
		if ($userId < 1) {
			return;
		}
		self::ensureUserBanColumn($db);
		self::ensureUserResignColumns($db);
		$hours = max(1, (int) $hours);
		$until = getNowAsTimestamp() + $hours * 3600;
		$currentSeason = self::getCurrentSeasonName($db);
		$db->queryUpdate(
			array(
				'club_takeover_banned_until' => (string) $until,
				'last_voluntary_resign_season' => (string) $currentSeason,
				'last_voluntary_resign_at' => (string) getNowAsTimestamp(),
			),
			'user',
			'id = %d',
			$userId
		);
	}

	public static function registerNationalResignation(DbConnection $db, $userId, $hours = 24) {
		$userId = (int) $userId;
		if ($userId < 1) { return; }
		self::ensureUserNationalResignColumns($db);
		$hours = max(1, (int) $hours);
		$db->queryUpdate(array(
			'national_takeover_banned_until' => (string) (getNowAsTimestamp() + $hours * 3600),
			'last_national_resign_season' => (string) self::getCurrentSeasonName($db),
			'last_national_resign_at' => (string) getNowAsTimestamp()
		), 'user', 'id = %d', $userId);
	}

	/**
	 * Vorstandsvertrauen 0–100 für die Profil-Box (100 = entspannt, 0 = kritisch).
	 * Orientiert sich an Serien (verein_board_state), aktueller Fanlage, Tabelle, Budget und Mahnstufe.
	 *
	 * @return int|null null wenn Vorstandssystem aus oder kein passender Vereins-Manager-Posten
	 */
	public static function getBoardTrustPercent(WebSoccer $websoccer, DbConnection $db, $teamId, $userId) {
		if (!self::isEnabled()) {
			return null;
		}
		$teamId = (int) $teamId;
		$userId = (int) $userId;
		if ($teamId < 1 || $userId < 1 || !$db || !$db->connection) {
			return null;
		}
		self::ensureSchema($db);

		$res = $db->querySelect(
			'liga_id, sa_spiele, finanz_budget, min_target_rank, interimmanager, nationalteam, user_id',
			'verein',
			'id = %d AND status = \'1\'',
			$teamId,
			1
		);
		$v = $res->fetch_array();
		$res->free();
		if (!$v) {
			return null;
		}
		if ((int) $v['user_id'] !== $userId || $v['nationalteam'] === '1' || $v['interimmanager'] === '1') {
			return null;
		}

		$budget = isset($v['finanz_budget']) ? (int) $v['finanz_budget'] : 0;
		$instant = self::_cfgInt('board_budget_instant_fire', -2500000);
		if ($instant < 0 && $budget <= $instant) {
			return 0;
		}

		$ures = $db->querySelect('fanbeliebtheit', 'user', 'id = %d', $userId, 1);
		$urow = $ures->fetch_array();
		$ures->free();
		$pop = $urow ? (int) $urow['fanbeliebtheit'] : 50;

		$ligaId = (int) $v['liga_id'];
		$saSpiele = (int) $v['sa_spiele'];
		$fanMin = max(1, self::_cfgInt('board_fan_min_popularity', 30));
		$lowFan = ($pop < $fanMin);

		$teamCount = self::countLeagueTeams($db, $ligaId);
		$relPlaces = max(1, self::_cfgInt('board_relegation_places', 3));
		$rank = ($saSpiele > 0) ? TeamsDataService::getTableRankOfTeam($websoccer, $db, $teamId) : 0;
		$inRel = ($rank > 0 && $teamCount > $relPlaces && $rank > ($teamCount - $relPlaces));
		$targetRank = isset($v['min_target_rank']) ? (int) $v['min_target_rank'] : 0;
		$targetMiss = ($targetRank > 0 && $rank > 0 && $rank > $targetRank);

		$state = self::loadState($db, $teamId);
		$stFan = $state ? (int) $state['streak_fan'] : 0;
		$stRel = $state ? (int) $state['streak_rel'] : 0;
		$stBud = $state ? (int) $state['streak_budget'] : 0;

		$fireF = max(1, self::_cfgInt('board_fan_md_fire', 6));
		$fireR = max(1, self::_cfgInt('board_rel_md_fire', 7));
		$fireB = max(1, self::_cfgInt('board_budget_md_fire', 4));

		$stress = max(
			min(1.0, $stFan / $fireF),
			min(1.0, $stRel / $fireR),
			min(1.0, $stBud / $fireB)
		);

		if ($lowFan && $stFan < 1) {
			$stress = max($stress, min(1.0, ($fanMin - $pop) / (float) $fanMin * 0.38));
		}
		if ($inRel && $stRel < 1) {
			$stress = max($stress, 0.22);
		}
		if ($budget < 0 && $stBud < 1) {
			$stress = max($stress, 0.18);
		}
		if ($targetMiss) {
			$gap = max(1, $rank - $targetRank);
			$gapWeight = ($teamCount > 0) ? min(1.0, $gap / (float) $teamCount) : 0.25;
			$stress = max($stress, min(0.78, 0.25 + ($gapWeight * 0.7)));
		}

		if ($budget < 0 && $instant < 0) {
			$ratio = min(1.0, (float) $budget / (float) $instant);
			$stress = max($stress, 0.12 + 0.88 * $ratio);
		}

		$notified = $state ? (int) $state['last_notified_level'] : 0;
		if ($notified >= 2) {
			$stress = max($stress, 0.72);
		} elseif ($notified >= 1) {
			$stress = max($stress, 0.42);
		}

		$stress = max(0.0, min(1.0, $stress));
		return max(0, min(100, (int) round(100 * (1.0 - $stress))));
	}

	/**
	 * Read-only dashboard for the employee page. It exposes the already active
	 * board rules instead of inventing a second evaluation system in the UI.
	 */
	public static function getBoardDashboard(WebSoccer $websoccer, DbConnection $db, $teamId, $userId) {
		$empty = array(
			'available' => false,
			'enabled' => self::isEnabled(),
			'trust' => null,
			'objectives' => array(),
			'streaks' => array(),
			'trophies' => array('left' => array(), 'right' => array()),
		);
		$teamId = (int) $teamId;
		$userId = (int) $userId;
		if ($teamId < 1 || $userId < 1 || !$db || !$db->connection) {
			return $empty;
		}

		try {
			$res = $db->querySelect(
				'id,name,bild,stadion_id,liga_id,sa_spiele,sa_siege,sa_unentschieden,sa_niederlagen,finanz_budget,min_target_rank,interimmanager,nationalteam,user_id',
				'verein',
				"id = %d AND status = '1'",
				$teamId,
				1
			);
			$club = $res ? $res->fetch_array() : null;
			if ($res) {
				$res->free();
			}
			if (!$club || (int) $club['user_id'] !== $userId || $club['nationalteam'] === '1') {
				return $empty;
			}
			$club['stadiumPicture'] = '';
			$stadiumId = (int) ($club['stadion_id'] ?? 0);
			if ($stadiumId > 0) {
				$stadiumResult = @$db->connection->query(
					'SELECT picture FROM stadion WHERE id = ' . $stadiumId . ' LIMIT 1'
				);
				if ($stadiumResult) {
					$stadiumRow = $stadiumResult->fetch_assoc();
					$stadiumResult->free();
					$club['stadiumPicture'] = trim((string) ($stadiumRow['picture'] ?? ''));
				}
			}

			$fanResult = $db->querySelect('fanbeliebtheit', 'user', 'id = %d', $userId, 1);
			$fanRow = $fanResult ? $fanResult->fetch_array() : null;
			if ($fanResult) {
				$fanResult->free();
			}
			$fanPopularity = $fanRow ? (int) $fanRow['fanbeliebtheit'] : 50;
			$fanMinimum = max(1, self::_cfgInt('board_fan_min_popularity', 30));
			$budget = (int) ($club['finanz_budget'] ?? 0);
			$leagueId = (int) ($club['liga_id'] ?? 0);
			$matchesPlayed = (int) ($club['sa_spiele'] ?? 0);
			$rank = ($matchesPlayed > 0 && $leagueId > 0)
				? (int) TeamsDataService::getTableRankOfTeam($websoccer, $db, $teamId)
				: 0;
			$teamCount = self::countLeagueTeams($db, $leagueId);
			$targetRank = (int) ($club['min_target_rank'] ?? 0);
			$trust = self::isEnabled()
				? self::getBoardTrustPercent($websoccer, $db, $teamId, $userId)
				: null;

			$state = self::isEnabled() ? self::loadState($db, $teamId) : null;
			$stFan = $state ? (int) $state['streak_fan'] : 0;
			$stRel = $state ? (int) $state['streak_rel'] : 0;
			$stBud = $state ? (int) $state['streak_budget'] : 0;
			$relPlaces = max(1, self::_cfgInt('board_relegation_places', 3));
			$relegationStart = ($teamCount > $relPlaces) ? ($teamCount - $relPlaces + 1) : 0;

			$philosophy = 'balanced';
			$profileFound = false;
			$tableCheck = @$db->connection->query("SHOW TABLES LIKE 'ai_club_profiles'");
			$hasProfiles = ($tableCheck && $tableCheck->num_rows > 0);
			if ($tableCheck) {
				$tableCheck->free();
			}
			if ($hasProfiles) {
				$profileResult = @$db->connection->query(
					'SELECT philosophy FROM ai_club_profiles WHERE club_id = ' . $teamId . ' LIMIT 1'
				);
				$profileRow = $profileResult ? $profileResult->fetch_assoc() : null;
				if ($profileResult) {
					$profileResult->free();
				}
				if ($profileRow && isset($profileRow['philosophy'])) {
					$philosophy = (string) $profileRow['philosophy'];
					$profileFound = true;
				}
			}
			$squadSize = 0;
			$youthPlayers = 0;
			$averageAge = 0.0;
			$squadResult = @$db->connection->query(
				"SELECT COUNT(*) AS squad_size,"
				. " SUM(CASE WHEN age <= 21 THEN 1 ELSE 0 END) AS youth_players,"
				. " AVG(age) AS average_age"
				. " FROM spieler WHERE status = '1' AND verein_id = " . $teamId
			);
			if ($squadResult) {
				$squadRow = $squadResult->fetch_assoc();
				$squadResult->free();
				$squadSize = (int) ($squadRow['squad_size'] ?? 0);
				$youthPlayers = (int) ($squadRow['youth_players'] ?? 0);
				$averageAge = round((float) ($squadRow['average_age'] ?? 0), 1);
			}
			if (!$profileFound) {
				if ($budget < 3000000) {
					$philosophy = 'budget';
				} elseif ($squadSize > 0 && $youthPlayers >= 3 && $averageAge > 0 && $averageAge <= 24.5) {
					$philosophy = 'talent';
				} elseif ($budget > 50000000) {
					$philosophy = 'stars';
				}
			}
			$philosophyLabels = array(
				'balanced' => 'Ausgewogen',
				'talent' => 'Talentförderung',
				'stars' => 'Sportlicher Erfolg & Stars',
				'budget' => 'Wirtschaftlichkeit & Ausbildung',
			);
			$philosophyExplanations = array(
				'balanced' => 'Der Vorstand erwartet ein Gleichgewicht aus sportlicher Entwicklung, Jugend, Transfers und Finanzen.',
				'talent' => 'Jugendentwicklung, Nachwuchseinsätze und nachhaltige Transfers haben besonderes Gewicht.',
				'stars' => 'Tabellenziel, Kaderqualität und sportlicher Erfolg stehen im Vordergrund.',
				'budget' => 'Ein gesundes Budget, kontrollierte Gehälter und wertsteigernde Ausbildung sind besonders wichtig.',
			);
			if (!isset($philosophyLabels[$philosophy])) {
				$philosophy = 'balanced';
			}

			$trustLabel = 'System deaktiviert';
			$trustTone = 'info';
			if ($trust !== null) {
				if ($trust >= 75) {
					$trustLabel = 'Volles Vertrauen';
					$trustTone = 'ok';
				} elseif ($trust >= 50) {
					$trustLabel = 'Stabile Unterstützung';
					$trustTone = 'info';
				} elseif ($trust >= 25) {
					$trustLabel = 'Vorstand wird unruhig';
					$trustTone = 'warning';
				} else {
					$trustLabel = 'Akut gefährdet';
					$trustTone = 'danger';
				}
			}

			$objectives = array(
				array(
					'label' => 'Sportliches Ziel',
					'current' => $rank > 0 ? ('Platz ' . $rank) : 'Noch keine Wertung',
					'target' => $targetRank > 0 ? ('Mindestens Platz ' . $targetRank) : 'Kein festes Saisonziel',
					'status' => ($targetRank > 0 && $rank > $targetRank) ? 'warning' : 'ok',
					'explanation' => $relegationStart > 0
						? ('Die Abstiegszone beginnt aktuell ab Platz ' . $relegationStart . '.')
						: 'Die Tabelle wird nach den ersten Ligaspielen bewertet.',
				),
				array(
					'label' => 'Finanzen',
					'current' => number_format($budget, 0, ',', '.') . ' ' . self::_cfgString('game_currency', '€'),
					'target' => 'Budget mindestens 0',
					'status' => $budget < 0 ? 'danger' : 'ok',
					'explanation' => 'Ein negatives Budget erhöht den Druck nach jedem weiteren Spieltag.',
				),
				array(
					'label' => 'Fans',
					'current' => $fanPopularity . ' % Beliebtheit',
					'target' => 'Mindestens ' . $fanMinimum . ' %',
					'status' => $fanPopularity < $fanMinimum ? 'warning' : 'ok',
					'explanation' => 'Anhaltend niedrige Fanbeliebtheit belastet das Vorstandsvertrauen.',
				),
				array(
					'label' => 'Vereinsphilosophie',
					'current' => $philosophyLabels[$philosophy],
					'target' => 'Jugend, Transfers und Spielstil daran ausrichten',
					'status' => 'info',
					'explanation' => $philosophyExplanations[$philosophy],
				),
				array(
					'label' => 'Nachwuchs & Kader',
					'current' => $squadSize > 0
						? ($youthPlayers . ' U21-Spieler · Ø ' . str_replace('.', ',', (string) $averageAge) . ' Jahre')
						: 'Keine Kaderdaten',
					'target' => $philosophy === 'talent'
						? 'Mindestens drei U21-Spieler im Profikader'
						: 'Kaderstruktur passend zur Vereinsphilosophie',
					'status' => ($philosophy === 'talent' && $youthPlayers < 3) ? 'warning' : 'info',
					'explanation' => 'Diese Kennzahl macht die Nachwuchsausrichtung sichtbar. Sie löst aktuell allein keine Entlassung aus, beeinflusst aber die Einordnung der Vereinsarbeit.',
				),
			);

			if (FanCenterService::ready($db)) {
				$clubFans=FanCenterService::profile($db,$teamId);
				if ($clubFans) {
					$binding=FanCenterService::state($db,$teamId,$clubFans)['binding'];
					$objectives[]=[
						'label'=>'Fanstimmung und Fanbindung',
						'current'=>(int)$clubFans['fan_mood'].' % Stimmung · '.(int)$binding.' / 100 Bindung',
						'target'=>'Fanbeziehung langfristig stärken',
						'status'=>$clubFans['fan_mood']<55?'warning':'info',
						'explanation'=>'Der Vorstand verfolgt die Stimmung und die langfristige Bindung der Vereinsanhänger.',
					];
				}
			}

			$fireThresholds = array(
				'fan' => max(1, self::_cfgInt('board_fan_md_fire', 6)),
				'relegation' => max(1, self::_cfgInt('board_rel_md_fire', 7)),
				'budget' => max(1, self::_cfgInt('board_budget_md_fire', 4)),
			);
			$remaining = array(
				max(0, $fireThresholds['fan'] - $stFan),
				max(0, $fireThresholds['relegation'] - $stRel),
				max(0, $fireThresholds['budget'] - $stBud),
			);
			if (!self::isEnabled() || !$matchesPlayed) {
				$trust = null;
				$trustLabel = 'Nicht bewertet';
				$trustTone = 'info';
			}
			$seasonPolicy=[];
			if (ClubManagementService::ready($db)) {
				$seasonId=FanCenterService::currentSeason($db,$teamId);
				$fan=FanCenterService::profile($db,$teamId);
				$binding=$fan?(int)FanCenterService::state($db,$teamId,$fan)['binding']:null;
				$facility=FanCenterService::facilities($db,$teamId);
				$training=(int)($facility['training']['infra_level']??0);
				$youth=null;
				if ($seasonId && FanCenterDashboard::hasColumn($db,'transfer','transfer_youth_promotion')) {
					$youth=(int)ClubManagementService::query($db,"SELECT COUNT(DISTINCT P.id) n FROM transfer T
						JOIN spieler P ON P.id=T.spieler_id AND P.verein_id=T.buyer_club_id
						WHERE T.buyer_club_id=? AND T.seller_club_id=T.buyer_club_id
						AND T.transfer_youth_promotion='to_first' AND P.st_spiele>0 AND T.datum>=COALESCE(
						 (SELECT MIN(datum) FROM spiel WHERE saison_id=? AND spieltyp='Ligaspiel'),2147483647)",[$teamId,$seasonId])[0]['n'];
				}
				$seasonPolicy=ClubBoardPolicy::forClub($db,$teamId,$seasonId,[
					'targetRank'=>$targetRank,'defaultRank'=>max(1,(int)ceil($teamCount*.7)),
					'rank'=>$rank,'budget'=>$budget,'youth'=>$youth,'binding'=>$binding,'training'=>$training,
					'played'=>self::isEnabled() && $matchesPlayed>0,
				]);
				if ($trust!==null && isset($seasonPolicy['evaluation'])) {
					$trust=round(.85*$trust+.15*$seasonPolicy['evaluation'])+ClubManagementService::peak($db,$teamId,'board');
				}
			}
			$displayTrust = $trust === null ? null : max(0, min(100, (int) $trust));
			$mood = array('key' => 'neutral', 'label' => self::isEnabled() ? 'Noch keine Bewertung' : 'System deaktiviert', 'tone' => 'info', 'icon' => '–');
			if ($trust !== null) {
				if ($displayTrust >= 90) {
					$mood = array('key' => 'enthusiastic', 'label' => 'Begeistert', 'tone' => 'positive', 'icon' => '☺');
				} elseif ($displayTrust >= 75) {
					$mood = array('key' => 'very_satisfied', 'label' => 'Sehr zufrieden', 'tone' => 'positive', 'icon' => '☺');
				} elseif ($displayTrust >= 60) {
					$mood = array('key' => 'watchful', 'label' => 'Abwartend', 'tone' => 'warning', 'icon' => '•');
				} elseif ($displayTrust >= 40) {
					$mood = array('key' => 'tense', 'label' => 'Angespannt', 'tone' => 'warning', 'icon' => '!');
				} elseif ($displayTrust >= 20) {
					$mood = array('key' => 'dissatisfied', 'label' => 'Unzufrieden', 'tone' => 'danger', 'icon' => '!');
				} else {
					$mood = array('key' => 'crisis', 'label' => 'Krisensitzung', 'tone' => 'danger', 'icon' => '!');
				}
			}
			$seasonLabel = self::getCurrentSeasonName($db);
			if ($seasonLabel === '') {
				$seasonLabel = 'Aktuelle Saison';
			}
			$currency = self::_cfgString('game_currency', '€');
			$budgetLabel = number_format($budget / 1000000, 1, ',', '.') . ' Mio. ' . $currency;
			if (abs($budget) < 1000000) {
				$budgetLabel = number_format($budget, 0, ',', '.') . ' ' . $currency;
			}
			$seasonWins = (int) ($club['sa_siege'] ?? 0);
			$seasonDraws = (int) ($club['sa_unentschieden'] ?? 0);
			$seasonLosses = (int) ($club['sa_niederlagen'] ?? 0);
			$positiveSport = $targetRank > 0 && $rank > 0 && $rank <= $targetRank;
			$positiveFinance = $budget >= 0;
			$positiveFans = $fanPopularity >= $fanMinimum;
			$youthTarget = $philosophy === 'talent' ? 3 : 2;
			$positiveYouth = $youthPlayers >= $youthTarget;
			$formPositive = $matchesPlayed > 0 && ($seasonWins > $seasonLosses || ($seasonWins === $seasonLosses && $seasonWins > 0));
			$topics = array(
				array('key' => 'sport', 'label' => 'Sportliche Entwicklung', 'icon' => '↗', 'tone' => $positiveSport ? 'positive' : 'warning', 'statusLabel' => $positiveSport ? 'Positiv' : 'Beobachten', 'value' => $rank > 0 ? ('Platz ' . $rank . ' in der Liga') : 'Noch keine Tabellenwertung', 'detail' => $targetRank > 0 && $rank > 0 ? (($targetRank - $rank >= 0 ? '+' : '') . ($targetRank - $rank) . ' Plätze zum Ziel') : 'Saisonziel wird noch bewertet.'),
				array('key' => 'finance', 'label' => 'Finanzen', 'icon' => '€', 'tone' => $positiveFinance ? 'positive' : 'danger', 'statusLabel' => $positiveFinance ? 'Sehr gut' : 'Besorgt', 'value' => $budgetLabel . ' Budget', 'detail' => $positiveFinance ? 'Finanzlage stabil' : 'Budget im negativen Bereich'),
				array('key' => 'youth', 'label' => 'Nachwuchs & Kader', 'icon' => '♟', 'tone' => $positiveYouth ? 'positive' : 'warning', 'statusLabel' => $positiveYouth ? 'Erfüllt' : 'Beobachten', 'value' => $youthPlayers . ' U21-Spieler im Kader', 'detail' => $positiveYouth ? 'Integration entspricht der Ausrichtung' : 'Integration ausbaufähig'),
				array('key' => 'form', 'label' => 'Aktuelle Form', 'icon' => '⌁', 'tone' => $formPositive ? 'positive' : 'danger', 'statusLabel' => $formPositive ? 'Stabil' : 'Besorgt', 'value' => $matchesPlayed > 0 ? ($seasonWins . ' Siege aus ' . $matchesPlayed . ' Spielen') : 'Noch keine Saisonspiele', 'detail' => $matchesPlayed > 0 ? ($seasonWins . ' S · ' . $seasonDraws . ' U · ' . $seasonLosses . ' N') : 'Form wird nach dem ersten Spieltag bewertet.'),
			);
			$headline = $displayTrust >= 75
				? 'Die sportliche Entwicklung überzeugt. Besonders die jüngsten Ergebnisse haben die Position des Managers gestärkt.'
				: ($displayTrust >= 50
					? 'Der Vorstand beobachtet die Entwicklung aufmerksam und erwartet in den nächsten Spielen eine klare Reaktion.'
					: 'Die aktuelle Entwicklung bereitet dem Vorstand Sorgen. Eine kurzfristige sportliche Reaktion ist notwendig.');
			$voiceTone = $displayTrust >= 75 ? 'Zufrieden' : ($displayTrust >= 50 ? 'Abwartend' : 'Besorgt');
			$voices = array();
			foreach (self::getBoardMembersForClub($teamId) as $member) {
				if ($member['area'] === 'president') {
					$quote = $positiveSport ? 'Die Mannschaft entwickelt sich in die richtige Richtung. Diesen Weg wollen wir fortsetzen.' : 'Die sportliche Entwicklung entspricht noch nicht unseren Erwartungen. Wir erwarten eine Reaktion.';
					$tone = $voiceTone;
				} elseif ($member['area'] === 'sport') {
					$quote = $positiveYouth ? 'Mit der sportlichen Entwicklung und der Kaderstruktur sind wir zufrieden.' : 'Mit der sportlichen Entwicklung sind wir zufrieden. Bei der Kaderstruktur sehen wir noch Handlungsbedarf.';
					$tone = $positiveYouth ? 'Zufrieden' : 'Abwartend';
				} else {
					$quote = $positiveFinance ? 'Die wirtschaftliche Situation ist hervorragend. Der Verein verfügt über Spielraum für Investitionen.' : 'Die finanzielle Situation muss stabilisiert werden. Größere Ausgaben prüfen wir derzeit besonders kritisch.';
					$tone = $positiveFinance ? 'Sehr zufrieden' : 'Besorgt';
				}
				$initials = '';
				foreach (preg_split('/\s+/', trim($member['name'])) as $part) {
					$initials .= strtoupper(substr($part, 0, 1));
				}
				$voices[] = array('name' => $member['name'], 'role' => $member['position'], 'initials' => substr($initials, 0, 3), 'portrait' => $member['portrait'], 'tone' => $tone, 'quote' => $quote);
			}
			$chronicle = array();
			$historyResult = @$db->connection->query("SELECT datum, betreff FROM briefe WHERE empfaenger_id=" . $userId . " AND (betreff LIKE '%Vorstand%' OR betreff LIKE '%Board%') ORDER BY datum DESC LIMIT 5");
			if ($historyResult) {
				while ($historyRow = $historyResult->fetch_assoc()) {
					$chronicle[] = array('date' => date('d.m.y', (int) $historyRow['datum']), 'text' => (string) $historyRow['betreff'], 'tone' => 'warning');
				}
				$historyResult->free();
			}
			if (count($chronicle) === 0) {
				$chronicle[] = array('date' => date('d.m.y', getNowAsTimestamp()), 'text' => $positiveSport ? 'Vorstand bewertet die sportliche Entwicklung positiv' : 'Vorstand beobachtet die sportliche Entwicklung', 'tone' => $positiveSport ? 'positive' : 'warning');
			}
			$meetingItems = array(
				array('tone' => $positiveSport ? 'positive' : 'warning', 'text' => $positiveSport ? 'Sportliche Entwicklung positiv bewertet' : 'Sportliche Entwicklung wird weiter beobachtet'),
				array('tone' => $positiveFinance ? 'positive' : 'danger', 'text' => $positiveFinance ? 'Finanzielle Situation stabil' : 'Finanzielle Situation angespannt'),
				array('tone' => $positiveYouth ? 'positive' : 'warning', 'text' => $positiveYouth ? 'Nachwuchsentwicklung erfüllt die Erwartungen' : 'Nachwuchsentwicklung soll verbessert werden'),
				array('tone' => 'positive', 'text' => 'Vereinsphilosophie wird bei der Bewertung berücksichtigt'),
			);
			$patience = min($remaining);
			$patienceLabel = $patience >= 5 ? 'Sehr hoch' : ($patience >= 3 ? 'Hoch' : ($patience >= 2 ? 'Normal' : ($patience >= 1 ? 'Begrenzt' : 'Gering')));
			$riskActive = $stFan > 0 || $stRel > 0 || $stBud > 0;

			return array(
				'available' => true,
				'enabled' => self::isEnabled(),
				'clubName' => (string) ($club['name'] ?? ''),
				'trust' => $trust,
				'trustLabel' => $trustLabel,
				'trustTone' => $trustTone,
				'patienceMatchdays' => min($remaining),
				'seasonPolicy' => $seasonPolicy,
				'philosophy' => $philosophy,
				'philosophyLabel' => $philosophyLabels[$philosophy],
				'philosophyExplanation' => $philosophyExplanations[$philosophy],
				'objectives' => $objectives,
				'clubPicture' => (string) ($club['bild'] ?? ''),
				'stadiumPicture' => (string) ($club['stadiumPicture'] ?? ''),
				'trophies' => self::getBoardTrophies($db, $teamId, $leagueId),
				'evaluationDateLabel' => date('d.m.Y', getNowAsTimestamp()),
				'seasonLabel' => $seasonLabel,
				'displayTrust' => $displayTrust,
				'matchesPlayed' => $matchesPlayed,
				'mood' => $mood,
				'headline' => $headline,
				'topics' => $topics,
				'voices' => $voices,
				'meeting' => array('dateLabel' => date('d.m.Y', getNowAsTimestamp()), 'items' => $meetingItems, 'conclusion' => $displayTrust >= 60 ? 'Der Vorstand stärkt dem Manager weiterhin den Rücken. Weiterhin gute Arbeit und auf Kurs bleiben.' : 'Der Vorstand erwartet kurzfristig eine deutliche Verbesserung der Entwicklung.'),
				'chronicle' => $chronicle,
				'patienceLabel' => $patienceLabel,
				'riskActive' => $riskActive,
				'riskLabel' => $riskActive ? 'Entwicklung wird kritisch beobachtet' : 'Aktuell keine Gefahr',
				'streaks' => array(
					array('label' => 'Fanwarnung', 'value' => $stFan, 'limit' => $fireThresholds['fan']),
					array('label' => 'Abstiegsgefahr', 'value' => $stRel, 'limit' => $fireThresholds['relegation']),
					array('label' => 'Negatives Budget', 'value' => $stBud, 'limit' => $fireThresholds['budget']),
				),
			);
		} catch (Throwable $e) {
			$empty['error'] = $e->getMessage();
			return $empty;
		}
	}

	public static function runForAllClubs(WebSoccer $websoccer, DbConnection $db) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureSchema($db);

		$from = 'verein AS V INNER JOIN user AS U ON U.id = V.user_id';
		$where = "V.status = '1' AND V.nationalteam = '0' AND V.interimmanager = '0' AND V.user_id > 0";
		$res = $db->querySelect('V.id AS team_id, V.user_id, V.liga_id, V.sa_spiele, V.finanz_budget, V.min_target_rank, U.fanbeliebtheit', $from, $where, array());
		while ($row = $res->fetch_array()) {
			try {
				self::evaluateClub($websoccer, $db, $row);
			} catch (Exception $e) {
				// einzelner Verein darf den Job nicht abbrechen
			}
		}
		$res->free();
	}

	/**
	 * Convenience entry point: evaluate a single club after a league match.
	 * This makes board trust work even if cron/jobs are disabled.
	 */
	public static function evaluateClubByTeamId(WebSoccer $websoccer, DbConnection $db, $teamId) {
		if (!self::isEnabled()) {
			return;
		}
		$teamId = (int) $teamId;
		if ($teamId < 1 || !$db || !$db->connection) {
			return;
		}
		self::ensureSchema($db);
		$from = 'verein AS V INNER JOIN user AS U ON U.id = V.user_id';
		$where = "V.id = %d AND V.status = '1' AND V.nationalteam = '0' AND V.interimmanager = '0' AND V.user_id > 0";
		$res = $db->querySelect('V.id AS team_id, V.user_id, V.liga_id, V.sa_spiele, V.finanz_budget, V.min_target_rank, U.fanbeliebtheit', $from, $where, $teamId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) { $res->free(); }
		if (!$row) {
			return;
		}
		self::evaluateClub($websoccer, $db, $row);
	}

	/**
	 * @param array $clubRow team_id, user_id, liga_id, sa_spiele, finanz_budget, fanbeliebtheit
	 */
	public static function evaluateClub(WebSoccer $websoccer, DbConnection $db, array $clubRow) {
		$teamId = (int) $clubRow['team_id'];
		$userId = (int) $clubRow['user_id'];
		$ligaId = (int) $clubRow['liga_id'];
		$saSpiele = (int) $clubRow['sa_spiele'];
		$budget = isset($clubRow['finanz_budget']) ? (int) $clubRow['finanz_budget'] : 0;
		$pop = isset($clubRow['fanbeliebtheit']) ? (int) $clubRow['fanbeliebtheit'] : 50;

		if (!self::isEnabled() || $userId<1 || $saSpiele<max(2,(int)getConfig('club_board_min_matches',5))
			|| ClubBoardPolicy::protected($db,$teamId,$userId)) return;

		$state = self::loadState($db, $teamId);
		if (!$state) {
			self::saveState($db, $teamId, $saSpiele, 0, 0, 0, 0);
			return;
		}

		$lastMd = (int) $state['last_sa_spiele'];
		if ($saSpiele < $lastMd) {
			self::resetState($db, $teamId, $saSpiele);
			return;
		}
		if ($saSpiele <= $lastMd) {
			return;
		}

		$fanMin = self::_cfgInt('board_fan_min_popularity', 30);
		$lowFan = ($pop < $fanMin);

		$teamCount = self::countLeagueTeams($db, $ligaId);
		$relPlaces = max(1, self::_cfgInt('board_relegation_places', 3));
		$rank = ($saSpiele > 0) ? TeamsDataService::getTableRankOfTeam($websoccer, $db, $teamId) : 0;
		$inRel = ($rank > 0 && $teamCount > $relPlaces && $rank > ($teamCount - $relPlaces));
		$targetRank = isset($clubRow['min_target_rank']) ? (int) $clubRow['min_target_rank'] : 0;
		$missesSeasonTarget = ($targetRank > 0 && $rank > 0 && $rank > $targetRank);
		$sportingUnderperformance = ($inRel || $missesSeasonTarget);

		$negBudget = ($budget < 0);

		$stFan = (int) $state['streak_fan'];
		$stRel = (int) $state['streak_rel'];
		$stBud = (int) $state['streak_budget'];

		$stFan = $lowFan ? $stFan + 1 : 0;
		$stRel = $sportingUnderperformance ? $stRel + 1 : 0;
		$stBud = $negBudget ? $stBud + 1 : 0;

		$notified = (int) $state['last_notified_level'];
		self::saveState($db, $teamId, $saSpiele, $stFan, $stRel, $stBud, $notified);

		$level = self::computeLevel($stFan, $stRel, $stBud);
		self::applyLevelActions($db, $teamId, $userId, $level, $notified);
	}

	private static function countLeagueTeams(DbConnection $db, $ligaId) {
		if ($ligaId < 1) {
			return 0;
		}
		$res = $db->querySelect('COUNT(*) AS c', 'verein', "liga_id = %d AND status = '1' AND nationalteam = '0'", $ligaId, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ? (int) $row['c'] : 0;
	}

	private static function levelFromStreak($streak, $w1, $w2, $fire) {
		if ($streak >= $fire) {
			return 3;
		}
		if ($streak >= $w2) {
			return 2;
		}
		if ($streak >= $w1) {
			return 1;
		}
		return 0;
	}

	private static function computeLevel($stFan, $stRel, $stBud) {
		$lf = self::levelFromStreak(
			$stFan,
			self::_cfgInt('board_fan_md_warn1', 3),
			self::_cfgInt('board_fan_md_warn2', 5),
			self::_cfgInt('board_fan_md_fire', 6)
		);
		$lr = self::levelFromStreak(
			$stRel,
			self::_cfgInt('board_rel_md_warn1', 3),
			self::_cfgInt('board_rel_md_warn2', 5),
			self::_cfgInt('board_rel_md_fire', 7)
		);
		$lb = self::levelFromStreak(
			$stBud,
			self::_cfgInt('board_budget_md_warn1', 2),
			self::_cfgInt('board_budget_md_warn2', 3),
			self::_cfgInt('board_budget_md_fire', 4)
		);
		return max($lf, $lr, $lb);
	}

	private static function loadState(DbConnection $db, $teamId) {
		$res = $db->querySelect('*', 'verein_board_state', 'verein_id = %d', $teamId, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ? $row : null;
	}

	private static function saveState(DbConnection $db, $teamId, $saSpiele, $stFan, $stRel, $stBud, $notified) {
		$now = getNowAsTimestamp();
		$row = array(
			'verein_id' => (string) $teamId,
			'last_sa_spiele' => (string) $saSpiele,
			'streak_fan' => (string) $stFan,
			'streak_rel' => (string) $stRel,
			'streak_budget' => (string) $stBud,
			'last_notified_level' => (string) $notified,
			'updated_at' => (string) $now,
		);
		try {
			$db->queryInsert($row, 'verein_board_state');
		} catch (Exception $e) {
			$db->queryUpdate(array(
				'last_sa_spiele' => $row['last_sa_spiele'],
				'streak_fan' => $row['streak_fan'],
				'streak_rel' => $row['streak_rel'],
				'streak_budget' => $row['streak_budget'],
				'last_notified_level' => $row['last_notified_level'],
				'updated_at' => $row['updated_at'],
			), 'verein_board_state', 'verein_id = %d', $teamId);
		}
	}

	private static function resetState(DbConnection $db, $teamId, $saSpiele) {
		$now = getNowAsTimestamp();
		$db->queryUpdate(array(
			'last_sa_spiele' => (string) $saSpiele,
			'streak_fan' => '0',
			'streak_rel' => '0',
			'streak_budget' => '0',
			'last_notified_level' => '0',
			'updated_at' => (string) $now,
		), 'verein_board_state', 'verein_id = %d', $teamId);
	}

	private static function setNotifiedLevel(DbConnection $db, $teamId, $level) {
		$db->queryUpdate(array(
			'last_notified_level' => (string) $level,
			'updated_at' => (string) getNowAsTimestamp(),
		), 'verein_board_state', 'verein_id = %d', $teamId);
	}

	/**
	 * @param int $level 1–3
	 */
	private static function applyLevelActions(DbConnection $db, $teamId, $userId, $level, $lastNotified) {
		if ($level >= 3) {
			if ((int)getConfig('club_board_dismissals',0)) {
				self::fireManager($db, $teamId, $userId, 3);
				return;
			}
			$level=2;
		}
		if (!(int)getConfig('club_board_warnings',1)) return;
		if ($level < 1) {
			if ($lastNotified > 0) {
				self::setNotifiedLevel($db, $teamId, 0);
			}
			return;
		}
		if ($level > $lastNotified) {
			self::sendBoardMessage($db, $userId, $level, $teamId);
			self::setNotifiedLevel($db, $teamId, $level);
		} elseif ($level < $lastNotified) {
			self::setNotifiedLevel($db, $teamId, $level);
		}
	}

	/**
	 * @param int $messageLevel 3 = Entlassungstext
	 */
	public static function fireManager(DbConnection $db, $teamId, $userId, $messageLevel = 3, $departureReason = 'board_decision') {
		$teamId = (int) $teamId;
		$userId = (int) $userId;
		if ($teamId < 1 || $userId < 1) {
			return;
		}
		if (class_exists('ManagerDepartureForumPublisherService')) {
			ManagerDepartureForumPublisherService::publishDismissal($db, $userId, $teamId, $departureReason);
		}

		self::sendBoardMessage($db, $userId, $messageLevel, $teamId);

		ClubHistoryService::saveAdminClub($db, 'verein', array(
			'user_id' => '',
			'captain_id' => '',
			'interimmanager' => '1',
		), (int) $teamId);

		$hours = max(1, self::_cfgInt('board_takeover_ban_hours', 24));
		$until = getNowAsTimestamp() + $hours * 3600;
		self::ensureUserBanColumn($db);
		$db->queryUpdate(array('club_takeover_banned_until' => (string) $until), 'user', 'id = %d', $userId);

		@$db->connection->query('DELETE FROM verein_board_state WHERE verein_id = ' . (int) $teamId);
		if (class_exists('FreeClubsForumSyncService')) { try { FreeClubsForumSyncService::notifyVacancy($db, $teamId, $userId, $departureReason === 'voluntary_resignation' ? 'resignation' : 'dismissal'); FreeClubsForumSyncService::sync($db); } catch (Throwable $e) { error_log('Free clubs forum sync: ' . $e->getMessage()); } }
	}

	/**
	 * Texte unabhängig vom Admin-i18n-Cache (Job läuft im Admin); Sprache aus Profil des Empfängers.
	 *
	 * @param int $level 1|2|3
	 * @return array{0:string,1:string} subject, body
	 */
	private static function boardMailTextsForUser(DbConnection $db, $userId, $level) {
		$res = $db->querySelect('lang', 'user', 'id = %d', $userId, 1);
		$row = $res->fetch_array();
		$res->free();
		$lang = ($row && strlen((string) $row['lang'])) ? strtolower(substr((string) $row['lang'], 0, 2)) : 'de';
		$pack = array(
			'de' => array(
				1 => array(
					'Vorstand: erste Mahnung',
					'Der Vorstand ist mit der aktuellen Leistung unzufrieden. Die Trendwende muss sofort erfolgen!',
				),
				2 => array(
					'Vorstand: letzte Warnung',
					'Ihre Zukunft bei diesem Verein steht auf dem Spiel. Die nächsten Spiele entscheiden über Ihre Position!',
				),
				3 => array(
					'Vorstand: Entlassung',
					'Sie sind entlassen! Der Vorstand bedankt sich für Ihre Dienste, sieht jedoch keine Perspektive für eine weitere Zusammenarbeit.',
				),
			),
			'en' => array(
				1 => array(
					'Board: first warning',
					'The board is dissatisfied with current performance. A turnaround is required immediately.',
				),
				2 => array(
					'Board: final warning',
					'Your future at this club is at stake. The next matches will decide your position.',
				),
				3 => array(
					'Board: dismissal',
					'You have been dismissed with immediate effect. The board thanks you for your service but sees no prospect of further cooperation.',
				),
			),
		);
		if (!isset($pack[$lang])) {
			$lang = 'en';
		}
		if (!isset($pack[$lang][$level])) {
			$level = 1;
		}
		return $pack[$lang][$level];
	}

	public static function sendBoardMessage(DbConnection $db, $userId, $level, $teamId = null) {
		$userId = (int) $userId;
		if ($userId < 1 || !getConfig('messages_enabled')) {
			return;
		}
		$sender = self::_cfgString('board_sender_name', 'Vorstand');
		$pair = self::boardMailTextsForUser($db, $userId, $level);
		$subj = $pair[0];
		$body = $pair[1];
		$body = MessagesDataService::buildStructuredMessageContent($body, array(
			'category' => 'board',
			'priority' => ((int) $level >= 2 ? 'critical' : 'important'),
			'action_required' => ((int) $level >= 2),
			'facts' => [['label'=>'Vorstandsbeschluss','value'=>match ((int)$level) {
				1=>'Erste Mahnung',2=>'Letzte Warnung',3=>'Entlassung',default=>$subj,
			}]],
			'context' => array('title' => 'Vorstand', 'name' => $sender, 'subtitle' => 'Sportliche Bewertung'),
			'quick_links' => array(array('label' => 'Vereinsbüro', 'page' => 'office'))
		));
		$columns = array(
			'empfaenger_id' => (string) $userId,
			'absender_name' => $sender,
			'datum' => (string) getNowAsTimestamp(),
			'betreff' => $subj,
			'nachricht' => $body,
			'gelesen' => '0',
			'typ' => 'eingang',
		);
		$tid = (int) $teamId;
		MessagesDataService::mergeBriefeVereinId($db, $columns, $tid);
		try {
			$db->queryInsert($columns, 'briefe');
		} catch (Exception $e) {
		}
	}
}

