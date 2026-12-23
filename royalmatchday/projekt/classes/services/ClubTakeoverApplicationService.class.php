<?php

/**
 * Vereinsübernahme 2.0: Regeln, Bewerbungen und Adminentscheidungen.
 *
 * Priorität der Vergabe:
 * 1) Einzelverein-Regel
 * 2) Liga-Regel
 * 3) Marktwert-Schwelle
 */
class ClubTakeoverApplicationService {

	const MODE_DIRECT = 'direct';
	const MODE_APPLICATION = 'application';
	const MODE_LOCKED = 'locked';

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `club_takeover_settings` (
			`setting_key` varchar(80) NOT NULL,
			`setting_value` text NULL,
			PRIMARY KEY (`setting_key`)
		) DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `club_takeover_league_rule` (
			`league_id` int(10) NOT NULL,
			`mode` varchar(24) NOT NULL DEFAULT 'direct',
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`league_id`)
		) DEFAULT CHARSET=utf8");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `club_takeover_club_rule` (
			`club_id` int(10) NOT NULL,
			`mode` varchar(24) NOT NULL DEFAULT 'direct',
			`deadline_at` int(11) NOT NULL DEFAULT 0,
			`updated_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`club_id`)
		) DEFAULT CHARSET=utf8");
		self::ensureColumn($db, 'club_takeover_club_rule', 'deadline_at', "`deadline_at` int(11) NOT NULL DEFAULT 0");

		@$db->connection->query("CREATE TABLE IF NOT EXISTS `club_takeover_application` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`club_id` int(10) NOT NULL,
			`league_id` int(10) NOT NULL DEFAULT 0,
			`user_id` int(10) NOT NULL,
			`motivation` text NULL,
			`activity_level` varchar(40) NOT NULL DEFAULT '',
			`status` varchar(24) NOT NULL DEFAULT 'pending',
			`created_at` int(11) NOT NULL DEFAULT 0,
			`decided_at` int(11) NOT NULL DEFAULT 0,
			`decided_by` int(10) NOT NULL DEFAULT 0,
			`admin_note` text NULL,
			`deadline_at` int(11) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_club_status` (`club_id`,`status`),
			KEY `idx_user_status` (`user_id`,`status`)
		) DEFAULT CHARSET=utf8");

		self::insertDefaultSetting($db, 'enabled', '1');
		self::insertDefaultSetting($db, 'marketvalue_threshold', '40000000');
		self::insertDefaultSetting($db, 'application_deadline_at', (string) (time() + 7 * 24 * 3600));
		self::insertDefaultSetting($db, 'nationalteam_default_mode', self::MODE_APPLICATION);
		self::insertDefaultSetting($db, 'nationalteam_vacancy_to_application', '1');
	}

	private static function insertDefaultSetting(DbConnection $db, $key, $value) {
		$keyEsc = $db->connection->real_escape_string((string) $key);
		$valueEsc = $db->connection->real_escape_string((string) $value);
		@$db->connection->query("INSERT IGNORE INTO `club_takeover_settings` (`setting_key`,`setting_value`) VALUES ('{$keyEsc}','{$valueEsc}')");
	}

	private static function ensureColumn(DbConnection $db, $table, $column, $definition) {
		$tableEsc = $db->connection->real_escape_string((string) $table);
		$columnEsc = $db->connection->real_escape_string((string) $column);
		$res = $db->connection->query("SHOW COLUMNS FROM `{$tableEsc}` LIKE '{$columnEsc}'");
		$exists = $res && $res->num_rows > 0;
		if ($res) {
			$res->free();
		}
		if (!$exists) {
			$db->connection->query("ALTER TABLE `{$tableEsc}` ADD COLUMN " . $definition);
		}
	}

	public static function getSettings(DbConnection $db) {
		self::ensureSchema($db);
		$settings = array(
			'enabled' => '1',
			'marketvalue_threshold' => '40000000',
			'application_deadline_at' => (string) (time() + 7 * 24 * 3600),
			'nationalteam_default_mode' => self::MODE_APPLICATION,
			'nationalteam_vacancy_to_application' => '1',
		);
		$res = $db->querySelect('setting_key, setting_value', 'club_takeover_settings', '1=1', array());
		while ($row = $res->fetch_array()) {
			$settings[(string) $row['setting_key']] = (string) $row['setting_value'];
		}
		$res->free();
		return $settings;
	}

	public static function saveSettings(DbConnection $db, array $settings) {
		self::ensureSchema($db);
		foreach ($settings as $key => $value) {
			$keyEsc = $db->connection->real_escape_string((string) $key);
			$valueEsc = $db->connection->real_escape_string((string) $value);
			@$db->connection->query("REPLACE INTO `club_takeover_settings` (`setting_key`,`setting_value`) VALUES ('{$keyEsc}','{$valueEsc}')");
		}
	}

	public static function parseDeadline($raw) {
		$raw = trim((string) $raw);
		if ($raw === '') {
			return time() + 7 * 24 * 3600;
		}
		if (ctype_digit($raw)) {
			return (int) $raw;
		}
		$ts = strtotime($raw);
		return $ts ? (int) $ts : (time() + 7 * 24 * 3600);
	}

	public static function formatDeadline($timestamp) {
		$ts = (int) $timestamp;
		if ($ts < 1) {
			return '';
		}
		return date('d.m.Y, H:i', $ts);
	}

	public static function getLeagueRules(DbConnection $db) {
		self::ensureSchema($db);
		$out = array();
		$res = $db->querySelect('league_id, mode', 'club_takeover_league_rule', '1=1', array());
		while ($row = $res->fetch_array()) {
			$out[(int) $row['league_id']] = self::normalizeMode($row['mode']);
		}
		$res->free();
		return $out;
	}

	public static function getClubRules(DbConnection $db) {
		self::ensureSchema($db);
		$out = array();
		$res = $db->querySelect('club_id, mode, deadline_at', 'club_takeover_club_rule', '1=1', array());
		while ($row = $res->fetch_array()) {
			$out[(int) $row['club_id']] = array(
				'mode' => self::normalizeMode($row['mode']),
				'deadline_at' => (int) ($row['deadline_at'] ?? 0),
			);
		}
		$res->free();
		return $out;
	}

	public static function setLeagueRule(DbConnection $db, $leagueId, $mode) {
		self::ensureSchema($db);
		$leagueId = (int) $leagueId;
		$mode = self::normalizeMode($mode);
		if ($leagueId < 1) {
			return;
		}
		$db->connection->query("REPLACE INTO `club_takeover_league_rule` (`league_id`,`mode`,`updated_at`) VALUES (" . $leagueId . ", '" . $db->connection->real_escape_string($mode) . "', " . time() . ")");
	}

	public static function setClubRule(DbConnection $db, $clubId, $mode, $deadlineAt = 0) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		$mode = self::normalizeMode($mode);
		$deadlineAt = (int) $deadlineAt;
		if ($clubId < 1) {
			return;
		}
		$db->connection->query("REPLACE INTO `club_takeover_club_rule` (`club_id`,`mode`,`deadline_at`,`updated_at`) VALUES (" . $clubId . ", '" . $db->connection->real_escape_string($mode) . "', " . $deadlineAt . ", " . time() . ")");
	}

	public static function normalizeMode($mode) {
		$mode = strtolower(trim((string) $mode));
		if ($mode === self::MODE_APPLICATION || $mode === self::MODE_LOCKED) {
			return $mode;
		}
		return self::MODE_DIRECT;
	}

	public static function getAvailability(DbConnection $db, array $club, $marketValue = null, $userId = 0) {
		self::ensureSchema($db);
		$settings = self::getSettings($db);
		$clubRules = self::getClubRules($db);
		$leagueRules = self::getLeagueRules($db);

		$clubId = (int) ($club['team_id'] ?? $club['club_id'] ?? $club['id'] ?? 0);
		$leagueId = (int) ($club['league_id'] ?? 0);
		$marketValue = $marketValue === null ? (int) ($club['squad_marketvalue'] ?? $club['marketvalue'] ?? 0) : (int) $marketValue;
		$isNationalTeam = ((string) ($club['nationalteam'] ?? '0') === '1');
		if (!$isNationalTeam && $clubId > 0) {
			$ntRes = $db->querySelect('nationalteam', 'verein', 'id = %d', $clubId, 1);
			$ntRow = $ntRes->fetch_array();
			$ntRes->free();
			$isNationalTeam = $ntRow && (string) ($ntRow['nationalteam'] ?? '0') === '1';
		}
		$threshold = max(0, (int) ($settings['marketvalue_threshold'] ?? 40000000));
		$deadline = self::parseDeadline($settings['application_deadline_at'] ?? '');

		$mode = self::MODE_DIRECT;
		$reason = 'direct';
		if ((int) ($settings['enabled'] ?? 1) === 1) {
			if (isset($clubRules[$clubId])) {
				$clubRule = is_array($clubRules[$clubId]) ? $clubRules[$clubId] : array('mode' => $clubRules[$clubId], 'deadline_at' => 0);
				$mode = self::normalizeMode($clubRule['mode'] ?? self::MODE_DIRECT);
				if (!empty($clubRule['deadline_at'])) {
					$deadline = (int) $clubRule['deadline_at'];
				}
				$reason = 'club';
			} elseif (isset($leagueRules[$leagueId])) {
				$mode = $leagueRules[$leagueId];
				$reason = 'league';
			} elseif ($isNationalTeam) {
				$mode = self::normalizeMode($settings['nationalteam_default_mode'] ?? self::MODE_APPLICATION);
				$reason = 'nationalteam_default';
			} elseif ($threshold > 0 && $marketValue >= $threshold) {
				$mode = self::MODE_APPLICATION;
				$reason = 'marketvalue';
			}
		}

		$pending = false;
		if ($userId > 0 && $clubId > 0) {
			$pending = self::hasPendingApplication($db, $clubId, $userId);
		}

		return array(
			'mode' => $mode,
			'reason' => $reason,
			'requires_application' => $mode === self::MODE_APPLICATION,
			'is_direct' => $mode === self::MODE_DIRECT,
			'is_locked' => $mode === self::MODE_LOCKED,
			'deadline_at' => $deadline,
			'deadline_label' => self::formatDeadline($deadline),
			'pending_by_user' => $pending,
			'is_nationalteam' => $isNationalTeam,
		);
	}

	public static function markNationalTeamVacant(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return;
		self::ensureSchema($db);
		$settings = self::getSettings($db);
		if ((int) ($settings['nationalteam_vacancy_to_application'] ?? 1) !== 1) return;
		$r = $db->querySelect('nationalteam', 'verein', 'id = %d', $teamId, 1);
		$row = $r->fetch_array();
		$r->free();
		if ($row && (string) ($row['nationalteam'] ?? '0') === '1') {
			self::setClubRule($db, $teamId, self::MODE_APPLICATION, self::parseDeadline($settings['application_deadline_at'] ?? ''));
		}
	}

	public static function hasPendingApplication(DbConnection $db, $clubId, $userId) {
		self::ensureSchema($db);
		$res = $db->querySelect('id', 'club_takeover_application', 'club_id = %d AND user_id = %d AND status = \'pending\'', array((int) $clubId, (int) $userId), 1);
		$row = $res->fetch_array();
		$res->free();
		return isset($row['id']);
	}

	public static function createApplication(DbConnection $db, $clubId, $userId, $motivation, $activityLevel) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		$userId = (int) $userId;
		if ($clubId < 1 || $userId < 1) {
			throw new Exception('Ungültige Bewerbung.');
		}
		if (self::hasPendingApplication($db, $clubId, $userId)) {
			throw new Exception('Für diesen Verein liegt bereits eine offene Bewerbung vor.');
		}
		$res = $db->querySelect('id, liga_id, user_id, interimmanager, status, nationalteam', 'verein', 'id = %d AND status = 1', $clubId, 1);
		$club = $res->fetch_array();
		$res->free();
		if (!$club || ((int) ($club['user_id'] ?? 0) > 0 && (string) ($club['interimmanager'] ?? '0') !== '1')) {
			throw new Exception('Dieser Verein ist nicht mehr frei.');
		}
		$isNationalTeam = ((string) ($club['nationalteam'] ?? '0') === '1');
        if (!$isNationalTeam && LeagueVisibilityService::isHiddenClub($db,$clubId)) {
            throw new RuntimeException('Dieser Verein ist nicht öffentlich freigegeben.');
        }
		if ($isNationalTeam) {
			$existingNt = $db->querySelect('id', 'verein', "user_id = %d AND status = 1 AND nationalteam = '1'", $userId, 1);
			$existingNtRow = $existingNt->fetch_array();
			$existingNt->free();
			if ($existingNtRow) throw new Exception('Du betreust bereits eine Nationalmannschaft.');
		} elseif (self::getUserClubCount($db, $userId, false) >= max(1, (int) getConfig('max_number_teams_per_user'))) {
			throw new Exception('Du hast bereits die maximale Anzahl an Vereinen erreicht.');
		}
		$marketValue = 0;
		$mvRes = $db->querySelect('COALESCE(SUM(marktwert),0) AS mv', 'spieler', 'verein_id = %d AND status = 1', $clubId, 1);
		$mvRow = $mvRes->fetch_array();
		$mvRes->free();
		if ($mvRow && isset($mvRow['mv'])) {
			$marketValue = (int) $mvRow['mv'];
		}
		$availability = self::getAvailability($db, array('team_id' => $clubId, 'league_id' => (int) $club['liga_id'], 'nationalteam' => $club['nationalteam']), $marketValue, $userId);
		if ($availability['is_locked']) {
			throw new Exception('Dieser Verein ist derzeit gesperrt.');
		}
        if ($availability['requires_application'] && !empty($availability['deadline_at'])
            && (int) $availability['deadline_at']<getNowAsTimestamp()) {
            throw new RuntimeException('Die Bewerbungsfrist ist abgelaufen.');
        }
		if (!$availability['requires_application']) {
			throw new Exception('Dieser Verein ist direkt übernehmbar. Eine Bewerbung ist nicht erforderlich.');
		}
		$db->queryInsert(array(
			'club_id' => (string) $clubId,
			'league_id' => (string) ((int) $club['liga_id']),
			'user_id' => (string) $userId,
			'motivation' => trim((string) $motivation),
			'activity_level' => trim((string) $activityLevel),
			'status' => 'pending',
			'created_at' => (string) time(),
			'deadline_at' => (string) (int) $availability['deadline_at'],
		), 'club_takeover_application');
	}

	public static function getUserClubCount(DbConnection $db, $userId, $includeNational = true) {
		$where = 'user_id = %d AND status = 1';
		if (!$includeNational) $where .= " AND nationalteam != '1'";
		$res = $db->querySelect('COUNT(*) AS cnt', 'verein', $where, (int) $userId, 1);
		$row = $res->fetch_array();
		$res->free();
		return (int) ($row['cnt'] ?? 0);
	}

	public static function listApplications(DbConnection $db, $status = 'pending') {
		self::ensureSchema($db);
		$status = trim((string) $status);
		$from = 'club_takeover_application AS A INNER JOIN verein AS C ON C.id = A.club_id INNER JOIN user AS U ON U.id = A.user_id LEFT JOIN liga AS L ON L.id = A.league_id';
		$where = '1=1';
		$params = array();
		if ($status !== 'all') {
			$where .= ' AND A.status = %s';
			$params[] = $status;
		}
		$where .= ' ORDER BY A.created_at DESC';
		$cols = array(
			'A.id' => 'id',
			'A.club_id' => 'club_id',
			'A.league_id' => 'league_id',
			'A.user_id' => 'user_id',
			'A.motivation' => 'motivation',
			'A.activity_level' => 'activity_level',
			'A.status' => 'status',
			'A.created_at' => 'created_at',
			'A.deadline_at' => 'deadline_at',
			'A.admin_note' => 'admin_note',
			'C.name' => 'club_name',
			'C.bild' => 'club_picture',
			'L.name' => 'league_name',
			'U.nick' => 'user_name',
			'U.highscore' => 'user_highscore',
			'U.datum_anmeldung' => 'registered_date',
		);
		$rows = array();
		$res = $db->querySelect($cols, $from, $where, $params, 500);
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function listUserApplications(DbConnection $db, $userId) {
		self::ensureSchema($db);
		$from = 'club_takeover_application AS A INNER JOIN verein AS C ON C.id = A.club_id LEFT JOIN liga AS L ON L.id = A.league_id';
		$cols = array(
			'A.id' => 'id',
			'A.club_id' => 'club_id',
			'A.status' => 'status',
			'A.created_at' => 'created_at',
			'A.deadline_at' => 'deadline_at',
			'C.name' => 'club_name',
			'L.name' => 'league_name',
		);
		$rows = array();
		$res = $db->querySelect($cols, $from, 'A.user_id = %d ORDER BY A.created_at DESC', (int) $userId, 30);
		while ($row = $res->fetch_array()) {
			$rows[] = $row;
		}
		$res->free();
		return $rows;
	}

	public static function decideApplication(DbConnection $db, $applicationId, $adminUserId, $decision, $note = '') {
		self::ensureSchema($db);
		$applicationId = (int) $applicationId;
		$decision = $decision === 'accept' ? 'accepted' : 'rejected';
		$res = $db->querySelect('A.id,A.club_id,A.user_id,A.status,C.nationalteam', 'club_takeover_application AS A INNER JOIN verein AS C ON C.id=A.club_id', 'A.id = %d', $applicationId, 1);
		$app = $res->fetch_array();
		$res->free();
		if (!$app || (string) $app['status'] !== 'pending') {
			throw new Exception('Bewerbung nicht gefunden oder bereits entschieden.');
		}
		$clubId = (int) $app['club_id'];
		$userId = (int) $app['user_id'];
		if ($decision === 'accepted') {
			$isNationalTeam = ((string) ($app['nationalteam'] ?? '0') === '1');
			if ($isNationalTeam) {
				$nt = $db->querySelect('id', 'verein', "user_id = %d AND status = 1 AND nationalteam = '1' AND id != %d", array($userId, $clubId), 1);
				$ntRow = $nt->fetch_array();
				$nt->free();
				if ($ntRow) throw new Exception('Der Bewerber betreut bereits eine Nationalmannschaft.');
			} elseif (self::getUserClubCount($db, $userId, false) >= max(1, (int) getConfig('max_number_teams_per_user'))) {
				throw new Exception('Der Bewerber hat bereits die maximale Anzahl an Vereinen erreicht.');
			}
			$db->queryUpdate(array('user_id' => (string) $userId, 'interimmanager' => '0'), 'verein', 'id = %d', $clubId);
			$db->queryUpdate(array('status' => 'rejected', 'decided_at' => (string) time(), 'decided_by' => (string) $adminUserId, 'admin_note' => 'Verein wurde anderweitig vergeben.'), 'club_takeover_application', 'club_id = %d AND status = \'pending\'', $clubId);
			CoreDomainEventPublisherService::publishRequired(
				WebSoccer::getInstance(),
				$db,
				DomainEventTypes::MANAGER_CHANGED_CLUB_V1,
				'manager',
				$userId,
				'manager-changed-club:application:' . $applicationId,
				array(
					'user_id' => $userId,
					'old_club_id' => 0,
					'new_club_id' => $clubId,
					'change_type' => 'application_accepted',
					'is_national_team' => $isNationalTeam
				)
			);
		}
		$db->queryUpdate(array(
			'status' => $decision,
			'decided_at' => (string) time(),
			'decided_by' => (string) $adminUserId,
			'admin_note' => trim((string) $note),
		), 'club_takeover_application', 'id = %d', $applicationId);
	}
}

?>
