<?php
/** Reserve squad request queue. Schema is installed solely by the database migration. */
class ReserveSquadApplicationService {
	const TABLE = 'reserve_squad_application';

	public static function tableAvailable(DbConnection $db) {
		$result = @$db->connection->query("SHOW TABLES LIKE '" . self::TABLE . "'");
		$available = $result && $result->num_rows > 0;
		if ($result) { $result->free(); }
		return $available;
	}

	public static function getForClub(DbConnection $db, $clubId) {
		if (!self::tableAvailable($db) || (int) $clubId < 1) return null;
		$result = $db->querySelect('*', self::TABLE, 'parent_club_id = %d ORDER BY id DESC', (int) $clubId, 1);
		$row = $result ? $result->fetch_array() : null;
		if ($result) { $result->free(); }
		return $row ?: null;
	}

	public static function create(DbConnection $db, $clubId, $userId) {
		if (!self::tableAvailable($db)) {
			throw new RuntimeException('Die Datenbank-Migration „Reservekader-Anmeldungen“ muss zuerst im AdminCenter ausgeführt werden.');
		}
		$clubId = (int) $clubId; $userId = (int) $userId;
		if ($clubId < 1 || $userId < 1) throw new RuntimeException('Eine Reserveanmeldung benötigt einen aktiven Verein.');
		$existing = self::getForClub($db, $clubId);
		if ($existing && (string) $existing['status'] === 'pending') return (int) $existing['id'];
		$db->queryInsert(array('parent_club_id' => (string) $clubId, 'requested_by_user_id' => (string) $userId, 'status' => 'pending', 'requested_at' => (string) time()), self::TABLE);
		return (int) $db->getLastInsertedId();
	}

	public static function listAll(DbConnection $db) {
		if (!self::tableAvailable($db)) return array();
		$rows = array();
		$sql = self::TABLE . ' AS A INNER JOIN verein AS V ON V.id = A.parent_club_id LEFT JOIN user AS U ON U.id = A.requested_by_user_id';
		$result = $db->querySelect(array('A.id'=>'id','A.parent_club_id'=>'parent_club_id','A.requested_by_user_id'=>'requested_by_user_id','A.status'=>'status','A.requested_at'=>'requested_at','A.processed_at'=>'processed_at','A.admin_note'=>'admin_note','V.name'=>'club_name','U.nick'=>'user_name'), $sql, '1=1 ORDER BY CASE WHEN A.status = \'pending\' THEN 0 ELSE 1 END, A.requested_at DESC', array(), 500);
		while ($row = $result->fetch_array()) $rows[] = $row;
		$result->free();
		return $rows;
	}

	public static function approve(DbConnection $db, $applicationId, $adminNote = '') {
		$applicationId = (int) $applicationId;
		$result = $db->querySelect('*', self::TABLE, 'id = %d', $applicationId, 1);
		$app = $result ? $result->fetch_array() : null;
		if ($result) { $result->free(); }
		if (!$app || (string) $app['status'] !== 'pending') throw new RuntimeException('Die Reserveanmeldung ist nicht mehr offen.');
		$reserveId = ReserveTeamsDataService::createReserveTeamForClub($db, (int) $app['parent_club_id']);
		$db->queryUpdate(array('status'=>'approved','processed_at'=>(string) time(),'admin_note'=>trim((string) $adminNote)), self::TABLE, 'id = %d', $applicationId);
		return $reserveId;
	}

	public static function reject(DbConnection $db, $applicationId, $adminNote = '') {
		$db->queryUpdate(array('status'=>'rejected','processed_at'=>(string) time(),'admin_note'=>trim((string) $adminNote)), self::TABLE, 'id = %d AND status = \'pending\'', (int) $applicationId);
	}
}
