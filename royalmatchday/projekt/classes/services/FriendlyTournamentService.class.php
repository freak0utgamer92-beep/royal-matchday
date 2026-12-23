<?php

class FriendlyTournamentService {
	private static $_schemaChecked = false;

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaChecked) {
			return;
		}
		$c = $db->connection;
		if (!$c) {
			return;
		}
		@$c->query("CREATE TABLE IF NOT EXISTS `friendly_tournament` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`name` varchar(150) NOT NULL,
			`start_ts` int(11) NOT NULL,
			`signup_deadline_ts` int(11) NOT NULL,
			`created_ts` int(11) NOT NULL,
			`created_by_user_id` int(10) DEFAULT NULL,
			`max_participants` smallint(5) NOT NULL DEFAULT 32,
			`prize_money` int(11) NOT NULL DEFAULT 0,
			`scope_label` varchar(80) NOT NULL DEFAULT 'International',
			`is_active` tinyint(1) NOT NULL DEFAULT 1,
			PRIMARY KEY (`id`),
			KEY `idx_ft_active_deadline` (`is_active`,`signup_deadline_ts`),
			KEY `idx_ft_start` (`start_ts`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		foreach (array(
			'max_participants' => "smallint(5) NOT NULL DEFAULT 32",
			'prize_money' => "int(11) NOT NULL DEFAULT 0",
			'scope_label' => "varchar(80) NOT NULL DEFAULT 'International'"
		) as $column => $definition) {
			$cr = @$c->query("SHOW COLUMNS FROM `friendly_tournament` LIKE '".$column."'");
			$exists = $cr && $cr->num_rows > 0; if ($cr) $cr->free();
			if (!$exists) @$c->query("ALTER TABLE `friendly_tournament` ADD COLUMN `".$column."` ".$definition);
		}

		@$c->query("CREATE TABLE IF NOT EXISTS `friendly_tournament_participant` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`tournament_id` int(10) NOT NULL,
			`club_id` int(10) NOT NULL,
			`user_id` int(10) DEFAULT NULL,
			`confirmed_ts` int(11) NOT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_ftp_tournament_club` (`tournament_id`,`club_id`),
			KEY `idx_ftp_tournament` (`tournament_id`),
			KEY `idx_ftp_club` (`club_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");

		self::$_schemaChecked = true;
	}

	public static function getTournamentsForFrontend(DbConnection $db, $clubId) {
		self::ensureSchema($db);
		$clubId = (int) $clubId;
		$now = (int) getNowAsTimestamp();
		$list = array();
		$sql = "SELECT T.id, T.name, T.start_ts, T.signup_deadline_ts, T.is_active,T.max_participants,T.prize_money,T.scope_label,
				(CASE WHEN TP.club_id IS NULL THEN 0 ELSE 1 END) AS joined
			FROM friendly_tournament T
			LEFT JOIN friendly_tournament_participant TP ON TP.tournament_id = T.id AND TP.club_id = " . $clubId . "
			WHERE T.is_active = 1
			ORDER BY T.start_ts ASC, T.id ASC";
		$res = @$db->connection->query($sql);
		if (!$res) {
			return $list;
		}
		while ($row = $res->fetch_array()) {
			$tid = (int) ($row['id'] ?? 0);
			if ($tid < 1) {
				continue;
			}
			$participants = self::getParticipantsByTournamentId($db, $tid);
			$deadlineTs = (int) ($row['signup_deadline_ts'] ?? 0);
			$list[] = array(
				'id' => $tid,
				'name' => (string) ($row['name'] ?? ''),
				'start_ts' => (int) ($row['start_ts'] ?? 0),
				'signup_deadline_ts' => $deadlineTs,
				'joined' => ((int) ($row['joined'] ?? 0) === 1),
				'signup_open' => ($deadlineTs > $now && count($participants) < max(2, (int) ($row['max_participants'] ?? 32))),
				'participants' => $participants,
				'participants_count' => count($participants),
				'max_participants' => (int) ($row['max_participants'] ?? 32),
				'prize_money' => (int) ($row['prize_money'] ?? 0),
				'scope_label' => (string) ($row['scope_label'] ?? 'International'),
			);
		}
		$res->free();
		return $list;
	}

	public static function getParticipantsByTournamentId(DbConnection $db, $tournamentId) {
		self::ensureSchema($db);
		$tournamentId = (int) $tournamentId;
		if ($tournamentId < 1) {
			return array();
		}
		$list = array();
		$columns = array(
			'TP.club_id' => 'club_id',
			'TP.confirmed_ts' => 'confirmed_ts',
			'C.name' => 'club_name',
			'C.bild' => 'club_picture',
		);
		$from = 'friendly_tournament_participant AS TP INNER JOIN verein AS C ON C.id = TP.club_id';
		$res = $db->querySelect($columns, $from, 'TP.tournament_id = %d ORDER BY C.name ASC', $tournamentId);
		while ($row = $res->fetch_array()) {
			$list[] = $row;
		}
		$res->free();
		return $list;
	}

	public static function getTournamentById(DbConnection $db, $id) {
		self::ensureSchema($db);
		$res = $db->querySelect('*', 'friendly_tournament', 'id = %d', (int) $id, 1);
		$row = $res->fetch_array();
		$res->free();
		return $row ?: null;
	}

	public static function joinTournament(DbConnection $db, $tournamentId, $clubId, $userId) {
		$t = self::getTournamentById($db, $tournamentId);
		if (!$t || (int) ($t['is_active'] ?? 0) !== 1) {
			throw new Exception(getMessage('friendlytournament_err_not_found'));
		}
		$now = (int) getNowAsTimestamp();
		if ((int) ($t['signup_deadline_ts'] ?? 0) <= $now) {
			throw new Exception(getMessage('friendlytournament_err_deadline_passed'));
		}
		$countRes = $db->querySelect('COUNT(*) AS n', 'friendly_tournament_participant', 'tournament_id = %d', (int) $tournamentId, 1);
		$countRow = $countRes->fetch_array(); $countRes->free();
		if ((int) ($countRow['n'] ?? 0) >= max(2, (int) ($t['max_participants'] ?? 32))) {
			throw new Exception(getMessage('friendlytournament_err_full'));
		}
		$db->queryInsert(array(
			'tournament_id' => (int) $tournamentId,
			'club_id' => (int) $clubId,
			'user_id' => (int) $userId,
			'confirmed_ts' => $now
		), 'friendly_tournament_participant');
	}

	public static function leaveTournament(DbConnection $db, $tournamentId, $clubId) {
		$t = self::getTournamentById($db, $tournamentId);
		if (!$t || (int) ($t['is_active'] ?? 0) !== 1) {
			throw new Exception(getMessage('friendlytournament_err_not_found'));
		}
		$now = (int) getNowAsTimestamp();
		if ((int) ($t['signup_deadline_ts'] ?? 0) <= $now) {
			throw new Exception(getMessage('friendlytournament_err_deadline_passed'));
		}
		$db->queryDelete('friendly_tournament_participant', 'tournament_id = %d AND club_id = %d', array((int) $tournamentId, (int) $clubId));
	}
}

?>
