<?php
/******************************************************
 * Reserve Teams bootstrap service.
 * Reserve-team schema, linking and lifecycle helpers.
 ******************************************************/

class ReserveTeamsDataService {

	private static $_schemaChecked = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaChecked) {
			return;
		}

		// leagues
		if (!self::_hasColumn($db, 'liga', 'is_reserve')) {
			$db->connection->query("ALTER TABLE `liga` ADD COLUMN `is_reserve` tinyint(1) NOT NULL DEFAULT 0");
		}
		if (!self::_hasColumn($db, 'liga', 'base_league_id')) {
			$db->connection->query("ALTER TABLE `liga` ADD COLUMN `base_league_id` smallint(5) NULL DEFAULT NULL");
		}
		if (!self::_hasIndex($db, 'liga', 'idx_liga_is_reserve')) {
			$db->connection->query("ALTER TABLE `liga` ADD INDEX `idx_liga_is_reserve` (`is_reserve`)");
		}
		if (!self::_hasIndex($db, 'liga', 'idx_liga_base')) {
			$db->connection->query("ALTER TABLE `liga` ADD INDEX `idx_liga_base` (`base_league_id`)");
		}

		// clubs
		if (!self::_hasColumn($db, 'verein', 'is_reserve')) {
			$db->connection->query("ALTER TABLE `verein` ADD COLUMN `is_reserve` tinyint(1) NOT NULL DEFAULT 0");
		}
		if (!self::_hasColumn($db, 'verein', 'parent_club_id')) {
			$db->connection->query("ALTER TABLE `verein` ADD COLUMN `parent_club_id` int(10) NULL DEFAULT NULL");
		}
		if (!self::_hasIndex($db, 'verein', 'idx_verein_is_reserve')) {
			$db->connection->query("ALTER TABLE `verein` ADD INDEX `idx_verein_is_reserve` (`is_reserve`)");
		}
		if (!self::_hasIndex($db, 'verein', 'idx_verein_parent')) {
			$db->connection->query("ALTER TABLE `verein` ADD INDEX `idx_verein_parent` (`parent_club_id`)");
		}

		// players
		if (!self::_hasColumn($db, 'spieler', 'last_team_change_date')) {
			$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `last_team_change_date` int(11) NOT NULL DEFAULT 0");
		}
		if (!self::_hasColumn($db, 'spieler', 'last_match_date')) {
			$db->connection->query("ALTER TABLE `spieler` ADD COLUMN `last_match_date` int(11) NOT NULL DEFAULT 0");
		}
		if (!self::_hasIndex($db, 'spieler', 'idx_spieler_last_team_change')) {
			$db->connection->query("ALTER TABLE `spieler` ADD INDEX `idx_spieler_last_team_change` (`last_team_change_date`)");
		}
		if (!self::_hasIndex($db, 'spieler', 'idx_spieler_last_match')) {
			$db->connection->query("ALTER TABLE `spieler` ADD INDEX `idx_spieler_last_match` (`last_match_date`)");
		}

		self::$_schemaChecked = true;
	}

	public static function ensureReserveLeagueForLeague(DbConnection $db, $leagueId) {
		self::ensureSchema($db);

		$result = $db->querySelect('*', 'liga', 'id = %d', $leagueId, 1);
		$league = $result->fetch_array();
		$result->free();
		if (!$league) {
			throw new Exception('illegal league ID for reserve setup');
		}
		if ((int) $league['is_reserve'] === 1) {
			return (int) $league['id'];
		}

		$result = $db->querySelect('id', 'liga', 'is_reserve = 1 AND base_league_id = %d', $leagueId, 1);
		$existing = $result->fetch_array();
		$result->free();
		if ($existing) {
			return (int) $existing['id'];
		}

		$short = isset($league['kurz']) ? trim((string) $league['kurz']) : '';
		$short = strlen($short) ? ('R' . substr($short, 0, 4)) : 'RES';
		$newCols = array(
			'name' => 'Reserve - ' . $league['name'],
			'kurz' => $short,
			'land' => $league['land'],
			'p_steh' => $league['p_steh'],
			'p_sitz' => $league['p_sitz'],
			'p_haupt_steh' => $league['p_haupt_steh'],
			'p_haupt_sitz' => $league['p_haupt_sitz'],
			'p_vip' => $league['p_vip'],
			'preis_steh' => $league['preis_steh'],
			'preis_sitz' => $league['preis_sitz'],
			'preis_vip' => $league['preis_vip'],
			'admin_id' => $league['admin_id'],
			'is_reserve' => '1',
			'base_league_id' => (string) $leagueId
		);
		$db->queryInsert($newCols, 'liga');
		return (int) $db->getLastInsertedId();
	}

	public static function createReserveTeamForClub(DbConnection $db, $clubId, string $sourceName = '') {
		self::ensureSchema($db);

		$result = $db->querySelect('*', 'verein', 'id = %d', $clubId, 1);
		$club = $result->fetch_array();
		$result->free();
		if (!$club) {
			throw new Exception('illegal club ID for reserve setup');
		}
		if ((int) $club['is_reserve'] === 1) {
			return (int) $club['id'];
		}

		$result = $db->querySelect('id', 'verein', 'is_reserve = 1 AND parent_club_id = %d', $clubId, 1);
		$existingReserve = $result->fetch_array();
		$result->free();
		if ($existingReserve) {
			self::syncChildTeamColorsByParent($db, (int) $clubId);
			return (int) $existingReserve['id'];
		}

		$baseName = $sourceName !== '' ? mb_substr($sourceName, 0, 45) : trim((string) $club['name']) . ' II';
		$reserveName = $baseName;
		$suffix = 2;
		while (self::_clubNameExists($db, $reserveName)) {
			$reserveName = $baseName . ' (' . $suffix . ')';
			$suffix++;
			if ($suffix > 50) {
				break;
			}
		}

		$reserveCols = array(
			'name' => $reserveName,
			'kurz' => substr((string) $club['kurz'], 0, 5),
			'bild' => $club['bild'],
			// Reserve teams exist immediately, but league participation is optional
			// and is assigned manually after an administrator creates the league.
			'liga_id' => null,
			'user_id' => null,
			'stadion_id' => $club['stadion_id'],
			'sponsor_id' => null,
			'training_id' => $club['training_id'],
			'finanz_budget' => '0',
			'preis_stehen' => $club['preis_stehen'],
			'preis_sitz' => $club['preis_sitz'],
			'preis_haupt_stehen' => $club['preis_haupt_stehen'],
			'preis_haupt_sitze' => $club['preis_haupt_sitze'],
			'preis_vip' => $club['preis_vip'],
			'status' => '1',
			'is_reserve' => '1',
			'parent_club_id' => (string) $clubId
		);
		if (array_key_exists('colors_raw', $club)) {
			$reserveCols['colors_raw'] = isset($club['colors_raw']) ? $club['colors_raw'] : null;
		}
		if (array_key_exists('color_primary', $club)) {
			$reserveCols['color_primary'] = isset($club['color_primary']) ? $club['color_primary'] : null;
		}
		if (array_key_exists('color_secondary', $club)) {
			$reserveCols['color_secondary'] = isset($club['color_secondary']) ? $club['color_secondary'] : null;
		}
        if ($sourceName !== '' && array_key_exists('team_type', $club)) {
            $reserveCols['team_type'] = 'reserve';
        }
		$db->queryInsert($reserveCols + TicketingService::defaultClubColumns(), 'verein');
        $reserveId = (int) $db->getLastInsertedId();
		self::syncChildTeamColorsByParent($db, (int) $clubId);
		return $reserveId;
	}

	public static function syncChildTeamColorsByParent(DbConnection $db, $parentClubId) {
		$parentClubId = (int) $parentClubId;
		if ($parentClubId < 1) {
			return;
		}
		$hasRaw = self::_hasColumn($db, 'verein', 'colors_raw');
		$hasPrimary = self::_hasColumn($db, 'verein', 'color_primary');
		$hasSecondary = self::_hasColumn($db, 'verein', 'color_secondary');
		if (!$hasRaw && !$hasPrimary && !$hasSecondary) {
			return;
		}
		$cols = array();
		if ($hasRaw) $cols[] = 'colors_raw';
		if ($hasPrimary) $cols[] = 'color_primary';
		if ($hasSecondary) $cols[] = 'color_secondary';

		$sel = implode(',', $cols);
		$r = $db->querySelect($sel, 'verein', 'id = %d', $parentClubId, 1);
		$parent = $r ? $r->fetch_array() : null;
		if ($r) { $r->free(); }
		if (!$parent) {
			return;
		}

		$update = array();
		foreach ($cols as $c) {
			$update[$c] = isset($parent[$c]) ? $parent[$c] : null;
		}
		$db->queryUpdate($update, 'verein', 'parent_club_id = %d', $parentClubId);
	}

	public static function syncAllChildTeamColors(DbConnection $db) {
		$hasRaw = self::_hasColumn($db, 'verein', 'colors_raw');
		$hasPrimary = self::_hasColumn($db, 'verein', 'color_primary');
		$hasSecondary = self::_hasColumn($db, 'verein', 'color_secondary');
		if (!$hasRaw && !$hasPrimary && !$hasSecondary) {
			return;
		}
		$r = $db->querySelect('id', 'verein', 'parent_club_id IS NULL OR parent_club_id = 0', array(), 5000);
		while ($row = $r->fetch_array()) {
			$pid = (int) ($row['id'] ?? 0);
			if ($pid > 0) {
				self::syncChildTeamColorsByParent($db, $pid);
			}
		}
		$r->free();
	}

	/**
	 * @return array<int,int>
	 */
	public static function getAllowedClubIdsForUser(DbConnection $db, $userClubId) {
		$linked = self::getLinkedClubsByClubId($db, (int) $userClubId);
		$ids = array((int) $linked['professional_club_id']);
		if ((int) $linked['reserve_club_id'] > 0) {
			$ids[] = (int) $linked['reserve_club_id'];
		}
		return $ids;
	}

	public static function isClubInUserStructure(DbConnection $db, $userClubId, $playerClubId) {
		return in_array((int) $playerClubId, self::getAllowedClubIdsForUser($db, $userClubId), true);
	}

	public static function getFinanceClubIdForUser(DbConnection $db, $userClubId) {
		$linked = self::getLinkedClubsByClubId($db, (int) $userClubId);
		return (int) $linked['professional_club_id'];
	}

	public static function getReturnPageForPlayerClub(DbConnection $db, $userClubId, $playerClubId) {
		$linked = self::getLinkedClubsByClubId($db, (int) $userClubId);
		if ((int) $playerClubId === (int) $linked['reserve_club_id']) {
			return 'reserve-squad';
		}
		return 'myteam';
	}

	public static function getLinkedClubsByClubId(DbConnection $db, $clubId) {
		self::ensureSchema($db);

		$result = $db->querySelect('id, is_reserve, parent_club_id, name', 'verein', 'id = %d', $clubId, 1);
		$club = $result->fetch_array();
		$result->free();
		if (!$club) {
			throw new Exception('illegal club ID for reserve pair lookup');
		}

		$professionalClubId = ((int) $club['is_reserve'] === 1) ? (int) $club['parent_club_id'] : (int) $club['id'];
		if ($professionalClubId < 1) {
			throw new Exception('illegal reserve parent relation');
		}

		$reserveClubId = 0;
		$reserveName = '';
		$result = $db->querySelect('id, name', 'verein', 'is_reserve = 1 AND parent_club_id = %d', $professionalClubId, 1);
		$reserve = $result->fetch_array();
		$result->free();
		if ($reserve) {
			$reserveClubId = (int) $reserve['id'];
			$reserveName = (string) $reserve['name'];
		}

		return array(
			'professional_club_id' => $professionalClubId,
			'reserve_club_id' => $reserveClubId,
			'reserve_club_name' => $reserveName,
			'current_is_reserve' => ((int) $club['is_reserve'] === 1) ? 1 : 0
		);
	}

	public static function movePlayerBetweenLinkedTeams(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userClubId, $playerId, $targetTeam) {
		self::ensureSchema($db);
		$linked = self::getLinkedClubsByClubId($db, $userClubId);

		$playerCols = 'id,verein_id,vorname,nachname,transfermarkt,lending_owner_id,last_team_change_date,last_match_date,status';
		$result = $db->querySelect($playerCols, 'spieler', 'id = %d', $playerId, 1);
		$player = $result->fetch_array();
		$result->free();
		if (!$player || (int) $player['status'] !== 1) {
			throw new Exception(getMessage('reserve_move_err_illegal_player'));
		}

		$playerClubId = (int) $player['verein_id'];
		$allowedClubs = array((int) $linked['professional_club_id']);
		if ((int) $linked['reserve_club_id'] > 0) {
			$allowedClubs[] = (int) $linked['reserve_club_id'];
		}
		if (!in_array($playerClubId, $allowedClubs)) {
			throw new Exception(getMessage('reserve_move_err_not_own_structure'));
		}
		$target = strtolower(trim((string) $targetTeam));
		if ((int) $player['transfermarkt'] === 1 && $target !== 'reserve') {
			throw new Exception(getMessage('reserve_move_err_player_on_market'));
		}
		if ((int) $player['lending_owner_id'] > 0) {
			throw new Exception(getMessage('reserve_move_err_player_on_loan'));
		}

		if ($target === 'reserve') {
			if ((int) $linked['reserve_club_id'] < 1) {
				$linked['reserve_club_id'] = self::createReserveTeamForClub($db, (int) $linked['professional_club_id']);
			}
			$targetClubId = (int) $linked['reserve_club_id'];
		} else {
			$targetClubId = (int) $linked['professional_club_id'];
		}

		if ($targetClubId === $playerClubId) {
			throw new Exception(getMessage('reserve_move_err_already_in_team'));
		}

		$today = self::_dayKey(getNowAsTimestamp());
		if ((int) $player['last_team_change_date'] === $today) {
			throw new Exception(getMessage('reserve_move_err_already_changed_today'));
		}
		if ((int) $player['last_match_date'] === $today) {
			throw new Exception(getMessage('reserve_move_err_played_today'));
		}

		$db->queryUpdate(array(
			'verein_id' => $targetClubId,
			'last_team_change_date' => $today
		), 'spieler', 'id = %d', $playerId);

		if (!class_exists('VeteranImpactService')) {
			$vi = dirname(__FILE__) . '/VeteranImpactService.class.php';
			if (file_exists($vi)) {
				require_once($vi);
			}
		}
		if (class_exists('VeteranImpactService')) {
			try {
				VeteranImpactService::onPlayerSquadScopeChanged($db, (int) $playerId, $playerClubId, $targetClubId);
			} catch (Throwable $e) {
				// fail open
			}
		}
	}

	public static function markPlayerMatchDay(DbConnection $db, $playerId, $ts = null) {
		self::ensureSchema($db);
		$day = self::_dayKey($ts ? $ts : getNowAsTimestamp());
		$db->queryUpdate(array('last_match_date' => $day), 'spieler', 'id = %d', $playerId);
	}

	public static function syncReserveLeagueByProfessionalClub(DbConnection $db, $professionalClubId, $targetProfessionalLeagueId) {
		// Reserve competitions are voluntary and administered independently.
		// A professional club's league change must not create a reserve league or
		// overwrite an existing manual reserve-league assignment.
		return;
	}

	private static function _dayKey($ts) {
		return (int) date('Ymd', (int) $ts);
	}

	private static function _hasColumn(DbConnection $db, $table, $column) {
		$res = $db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		if (!$res) {
			return false;
		}
		$exists = ($res->num_rows > 0);
		$res->free();
		return $exists;
	}

	private static function _hasIndex(DbConnection $db, $table, $index) {
		$res = $db->connection->query("SHOW INDEX FROM `" . $table . "` WHERE Key_name = '" . $index . "'");
		if (!$res) {
			return false;
		}
		$exists = ($res->num_rows > 0);
		$res->free();
		return $exists;
	}

	private static function _clubNameExists(DbConnection $db, $name) {
		$result = $db->querySelect('id', 'verein', 'name = \'%s\'', $name, 1);
		$row = $result->fetch_array();
		$result->free();
		return !!$row;
	}
}
