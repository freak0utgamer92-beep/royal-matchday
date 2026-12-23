<?php
/** State, permission and audit service for manager absences. */
class AbsencesDataService {
	private static $_schemaAvailable = null;
	const STATUS_REQUESTED = 'requested';
	const STATUS_CONFIRMED = 'confirmed';
	const STATUS_ACTIVE = 'active';
	const STATUS_DECLINED = 'declined';
	const STATUS_CANCELLED = 'cancelled';
	const STATUS_COMPLETED = 'completed';

	public static function getCurrentAbsenceOfUser(WebSoccer $websoccer, DbConnection $db, $userId) {
		if (!self::isSchemaAvailable($db)) {
			$result = $db->querySelect('*', 'userabsence', 'user_id = %d ORDER BY from_date DESC', (int) $userId, 1);
			$row = $result->fetch_array(); $result->free(); return $row ?: null;
		}
		self::synchronize($websoccer, $db);
		$result = $db->querySelect('*', 'userabsence', "user_id = %d AND status = 'active' ORDER BY from_date DESC", (int) $userId, 1);
		$row = $result->fetch_array(); $result->free();
		return $row ?: null;
	}

	public static function getOpenAbsenceOfUser(DbConnection $db, $userId) {
		if (!self::isSchemaAvailable($db)) return null;
		$result = $db->querySelect('*', 'userabsence', "user_id = %d AND status IN ('requested','confirmed','active') ORDER BY id DESC", (int) $userId, 1);
		$row = $result->fetch_array(); $result->free();
		return $row ?: null;
	}

	public static function createRequest(WebSoccer $websoccer, DbConnection $db, $userId, $deputyId, $fromDate, $toDate, array $data) {
		if (!self::isSchemaAvailable($db)) throw new Exception('Bitte zuerst die Datenbankmigration 202609010002 ausführen.');
		self::synchronize($websoccer, $db);
		if (self::getOpenAbsenceOfUser($db, $userId)) throw new Exception(getMessage('absence_err_openrequest'));
		$now = getNowAsTimestamp();
		if ($fromDate < strtotime('today', $now) || $toDate <= $fromDate || ($toDate - $fromDate) > 31 * 86400) throw new Exception(getMessage('absence_err_invalidperiod'));
		$conflictSql = "SELECT id FROM userabsence WHERE status IN ('requested','confirmed','active') AND from_date<=" . (int) $toDate . ' AND to_date>=' . (int) $fromDate . ' AND (user_id=' . (int) $deputyId . ' OR deputy_id=' . (int) $deputyId . ') LIMIT 1';
		$conflict = @$db->connection->query($conflictSql);
		$unavailable = $conflict && $conflict->num_rows > 0;
		if ($conflict) $conflict->free();
		if ($unavailable) throw new Exception(getMessage('absence_err_deputyunavailable'));
		$profile = (string) ($data['permission_profile'] ?? 'standard');
		$permissions = self::normalizePermissions($profile, $data['permissions'] ?? array());
		$db->queryInsert(array(
			'user_id' => (int) $userId, 'deputy_id' => (int) $deputyId,
			'from_date' => (int) $fromDate, 'to_date' => (int) $toDate,
			'status' => self::STATUS_REQUESTED, 'reason' => substr((string) ($data['reason'] ?? 'vacation'), 0, 32),
			'private_note' => substr((string) ($data['private_note'] ?? ''), 0, 200),
			'deputy_note' => substr((string) ($data['deputy_note'] ?? ''), 0, 500),
			'permission_profile' => substr($profile, 0, 16), 'permissions_json' => json_encode($permissions),
			'requested_at' => $now
		), 'userabsence');
		$user = UsersDataService::getUserById($websoccer, $db, $userId);
		NotificationsDataService::createNotification($websoccer, $db, $deputyId, 'absence_request_notification', array('from' => $fromDate, 'until' => $toDate, 'user' => $user['nick']), 'absence', 'absence');
	}

	public static function respondToRequest(WebSoccer $websoccer, DbConnection $db, $absenceId, $deputyId, $accepted) {
		$result = $db->querySelect('*', 'userabsence', "id = %d AND deputy_id = %d AND status = 'requested'", array((int) $absenceId, (int) $deputyId), 1);
		$absence = $result->fetch_array(); $result->free();
		if (!$absence) throw new Exception(getMessage('absence_err_requestmissing'));
		if ($accepted) {
			$sql = "SELECT id FROM userabsence WHERE id<>" . (int) $absenceId . " AND status IN ('confirmed','active') AND from_date<=" . (int) $absence['to_date'] . ' AND to_date>=' . (int) $absence['from_date'] . ' AND (user_id=' . (int) $deputyId . ' OR deputy_id=' . (int) $deputyId . ') LIMIT 1';
			$conflict = @$db->connection->query($sql); $unavailable = $conflict && $conflict->num_rows > 0; if ($conflict) $conflict->free();
			if ($unavailable) throw new Exception(getMessage('absence_err_deputyunavailable'));
		}
		$status = $accepted ? self::STATUS_CONFIRMED : self::STATUS_DECLINED;
		$db->queryUpdate(array('status' => $status, 'responded_at' => getNowAsTimestamp()), 'userabsence', 'id = %d', (int) $absenceId);
		$deputy = UsersDataService::getUserById($websoccer, $db, $deputyId);
		NotificationsDataService::createNotification($websoccer, $db, (int) $absence['user_id'], $accepted ? 'absence_request_accepted_notification' : 'absence_request_declined_notification', array('user' => $deputy['nick']), 'absence', 'absence');
		self::synchronize($websoccer, $db);
	}

	public static function cancelRequest(WebSoccer $websoccer, DbConnection $db, $absenceId, $userId) {
		$result = $db->querySelect('*', 'userabsence', "id = %d AND user_id = %d AND status IN ('requested','confirmed')", array((int) $absenceId, (int) $userId), 1);
		$absence = $result->fetch_array(); $result->free();
		if (!$absence) throw new Exception(getMessage('absence_err_requestmissing'));
		$db->queryUpdate(array('status' => self::STATUS_CANCELLED, 'completed_at' => getNowAsTimestamp()), 'userabsence', 'id = %d', (int) $absenceId);
		NotificationsDataService::createNotification($websoccer, $db, (int) $absence['deputy_id'], 'absence_request_cancelled_notification', array(), 'absence', 'absence');
	}

	public static function confirmComeback(WebSoccer $websoccer, DbConnection $db, $userId) {
		$absence = self::getOpenAbsenceOfUser($db, $userId);
		if (!$absence || $absence['status'] !== self::STATUS_ACTIVE) return;
		self::restoreTeams($db, (int) $userId);
		$db->queryUpdate(array('status' => self::STATUS_COMPLETED, 'completed_at' => getNowAsTimestamp()), 'userabsence', 'id = %d', (int) $absence['id']);
		if ((int) $absence['deputy_id'] > 0) {
			$user = UsersDataService::getUserById($websoccer, $db, $userId);
			NotificationsDataService::createNotification($websoccer, $db, (int) $absence['deputy_id'], 'absence_comeback_notification', array('user' => $user['nick']), 'absence', 'absence');
		}
	}

	public static function synchronize(WebSoccer $websoccer, DbConnection $db) {
		if (!self::isSchemaAvailable($db)) return;
		$now = getNowAsTimestamp();
		$result = $db->querySelect('*', 'userabsence', "status IN ('confirmed','active') ORDER BY from_date ASC");
		while ($row = $result->fetch_array()) {
			if ((int) $row['to_date'] < $now) {
				if ($row['status'] === self::STATUS_ACTIVE) self::restoreTeams($db, (int) $row['user_id']);
				$db->queryUpdate(array('status' => self::STATUS_COMPLETED, 'completed_at' => $now), 'userabsence', 'id = %d', (int) $row['id']);
			} elseif ($row['status'] === self::STATUS_CONFIRMED && (int) $row['from_date'] <= $now) {
				$db->queryUpdate(array('user_id' => (int) $row['deputy_id'], 'user_id_actual' => (int) $row['user_id']), 'verein', "user_id = %d AND nationalteam = '0'", (int) $row['user_id']);
				$db->queryUpdate(array('status' => self::STATUS_ACTIVE, 'activated_at' => $now), 'userabsence', 'id = %d', (int) $row['id']);
			}
		}
		$result->free();
	}

	private static function restoreTeams(DbConnection $db, $userId) {
		$db->queryUpdate(array('user_id' => $userId, 'user_id_actual' => null), 'verein', 'user_id_actual = %d', $userId);
	}

	public static function normalizePermissions($profile, array $custom = array()) {
		$keys = array('lineup','tactics','training','friendlies','squad','loans','contracts','release_players','transfer_offers','accept_offers','sell_players','auctions','sponsors','stadium','fanshop','large_expenses');
		$enabled = array();
		if ($profile === 'standard') $enabled = array('lineup','tactics','training','friendlies','squad','loans');
		if ($profile === 'extended') $enabled = array('lineup','tactics','training','friendlies','squad','loans','contracts','transfer_offers','accept_offers','sponsors','fanshop');
		$out = array(); foreach ($keys as $key) $out[$key] = $profile === 'individual' ? !empty($custom[$key]) : in_array($key, $enabled, true);
		return $out;
	}

	public static function assertDeputyActionAllowed(WebSoccer $websoccer, DbConnection $db, $actionId) {
		if (!self::isSchemaAvailable($db)) return;
		$absence = self::getSelectedDeputyAbsence($websoccer, $db); if (!$absence) return;
		if (in_array($actionId, array('respond-absence-request','logout','send-message','mark-notification-read'), true)) return;
		$permissions = json_decode((string) $absence['permissions_json'], true);
		if (!is_array($permissions)) $permissions = self::normalizePermissions((string) $absence['permission_profile']);
		$key = self::permissionForAction($actionId);
		if (!$key || empty($permissions[$key])) throw new AccessDeniedException(getMessage('absence_err_permission_denied'));
	}

	public static function logDeputyAction(WebSoccer $websoccer, DbConnection $db, $actionId) {
		if (!self::isSchemaAvailable($db)) return;
		$absence = self::getSelectedDeputyAbsence($websoccer, $db); if (!$absence) return;
		$labels = array('save-formation' => 'Aufstellung geändert', 'save-live-formation' => 'Live-Aufstellung geändert', 'training-center-update' => 'Training angepasst', 'select-team-training' => 'Trainingsplan angepasst', 'execute-training' => 'Training durchgeführt');
		$summary = $labels[$actionId] ?? str_replace('-', ' ', ucfirst($actionId));
		$db->queryInsert(array('absence_id' => (int) $absence['id'], 'deputy_id' => (int) $websoccer->getUser()->id, 'action_id' => substr($actionId, 0, 96), 'summary' => substr($summary, 0, 255), 'created_at' => getNowAsTimestamp()), 'userabsence_activity');
	}

	private static function getSelectedDeputyAbsence(WebSoccer $websoccer, DbConnection $db) {
		$user = $websoccer->getUser(); if (!$user || !(int) $user->id) return null;
		$clubId = (int) $user->getClubId($websoccer, $db); if ($clubId < 1) return null;
		$sql = "SELECT A.* FROM userabsence A INNER JOIN verein V ON V.user_id_actual=A.user_id WHERE A.deputy_id=" . (int) $user->id . " AND A.status='active' AND V.id=" . $clubId . ' LIMIT 1';
		$result = @$db->connection->query($sql); $row = $result ? $result->fetch_assoc() : null; if ($result) $result->free();
		return $row ?: null;
	}

	public static function isSchemaAvailable(DbConnection $db) {
		if (self::$_schemaAvailable !== null) return self::$_schemaAvailable;
		$result = @$db->connection->query("SHOW COLUMNS FROM `userabsence` LIKE 'status'");
		self::$_schemaAvailable = $result && $result->num_rows > 0;
		if ($result) $result->free();
		return self::$_schemaAvailable;
	}

	private static function permissionForAction($actionId) {
		if (in_array($actionId, array('save-formation','save-live-formation','save-youth-formation'), true)) return 'lineup';
		if (strpos($actionId, 'training') !== false || $actionId === 'choose-trainer') return 'training';
		if (strpos($actionId, 'friendly') !== false) return 'friendlies';
		if (strpos($actionId, 'loan') !== false) return 'loans';
		if (strpos($actionId, 'contract') !== false) return 'contracts';
		if (strpos($actionId, 'auction') !== false) return 'auctions';
		if (strpos($actionId, 'sponsor') !== false) return 'sponsors';
		if (strpos($actionId, 'stadium') !== false || strpos($actionId, 'building') !== false || strpos($actionId, 'campus') !== false) return 'stadium';
		if (strpos($actionId, 'fanshop') !== false) return 'fanshop';
		if (strpos($actionId, 'accept') !== false && strpos($actionId, 'transfer') !== false) return 'accept_offers';
		if ($actionId === 'sell-player' || strpos($actionId, 'sell') !== false) return 'sell_players';
		if (strpos($actionId, 'transfer') !== false || strpos($actionId, 'bid') !== false) return 'transfer_offers';
		if (strpos($actionId, 'formation') !== false || strpos($actionId, 'tactic') !== false) return 'tactics';
		if (strpos($actionId, 'player') !== false || strpos($actionId, 'squad') !== false) return 'squad';
		return null;
	}
}
?>
