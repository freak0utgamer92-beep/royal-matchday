<?php
/******************************************************
 * Admin overview: managed clubs, manager inactivity, free club action.
 ******************************************************/

class ClubManagerAdminService {

	/**
	 * @return array<int,array<string,mixed>>
	 */
	public static function listManagedClubs(DbConnection $db, array $options = array()) {
		$now = function_exists('getNowAsTimestamp') ? (int) getNowAsTimestamp() : time();
		$minDays = isset($options['min_days_inactive']) ? max(0, (int) $options['min_days_inactive']) : 0;
		$includeNational = !empty($options['include_national']);
		$includeReserve = !empty($options['include_reserve']);
		$search = isset($options['search']) ? trim((string) $options['search']) : '';
		$onlyInactive = !empty($options['only_inactive']);

		$hasActual = self::hasColumn($db, 'verein', 'user_id_actual');
		$hasUi = self::tableExists($db, 'user_inactivity');

		$mgrExpr = $hasActual
			? 'COALESCE(NULLIF(v.user_id_actual, 0), NULLIF(v.user_id, 0))'
			: 'NULLIF(v.user_id, 0)';

		$cols = 'v.id AS verein_id, v.name AS verein_name, v.user_id, v.interimmanager, v.nationalteam,'
			. ' v.team_type, v.is_reserve, v.liga_id,'
			. ' u.id AS manager_user_id, u.nick, u.email, u.status AS user_status,'
			. ' u.lastonline, u.lastaction, u.datum_anmeldung, u.ip';
		if ($hasActual) {
			$cols .= ', v.user_id_actual';
		}
		if ($hasUi) {
			$cols .= ', ui.login AS inactivity_login';
		}

		$from = 'verein AS v INNER JOIN user AS u ON u.id = ' . $mgrExpr;
		if ($hasUi) {
			$from .= ' LEFT JOIN user_inactivity AS ui ON ui.user_id = u.id';
		}

		$where = array('v.status = \'1\'', '(' . $mgrExpr . ') > 0', 'v.interimmanager = \'0\'');
		$params = array();

		if (!$includeNational) {
			$where[] = 'v.nationalteam != \'1\'';
		}
		if (!$includeReserve) {
			$where[] = '(v.is_reserve IS NULL OR v.is_reserve = 0 OR v.is_reserve = \'0\')';
		}

		if (strlen($search)) {
			$where[] = '(v.name LIKE \'%s\' OR u.nick LIKE \'%s\' OR u.email LIKE \'%s\')';
			$like = '%' . $search . '%';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$sqlWhere = implode(' AND ', $where);

		$rows = array();
		$res = $db->querySelect($cols, $from, $sqlWhere, $params, 5000);
		if (!$res) {
			return array();
		}

		while ($row = $res->fetch_array()) {
			$lastOnline = (int) ($row['lastonline'] ?? 0);
			$daysInactive = ($lastOnline > 0) ? (int) floor(($now - $lastOnline) / 86400) : 9999;

			if ($onlyInactive && $minDays > 0 && $daysInactive < $minDays) {
				continue;
			}

			$row['days_inactive'] = $daysInactive;
			$row['is_national'] = ((string) ($row['nationalteam'] ?? '0') === '1');
			$row['is_reserve_team'] = ((int) ($row['is_reserve'] ?? 0) === 1);
			$row['has_deputy'] = ($hasActual && (int) ($row['user_id_actual'] ?? 0) > 0
				&& (int) ($row['user_id_actual'] ?? 0) !== (int) ($row['user_id'] ?? 0));
			$rows[] = $row;
		}
		$res->free();

		return $rows;
	}

	/**
	 * @return array{freed:int,errors:array<int,string>}
	 */
	public static function freeClub(DbConnection $db, $vereinId, $managerUserId = 0) {
		$vereinId = (int) $vereinId;
		$managerUserId = (int) $managerUserId;
		$out = array('freed' => 0, 'errors' => array());

		if ($vereinId < 1) {
			$out['errors'][] = 'invalid_club';
			return $out;
		}

		$cols = 'id, user_id, user_id_actual, nationalteam, interimmanager';
		$res = $db->querySelect($cols, 'verein', 'id = %d', $vereinId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			$out['errors'][] = 'club_not_found';
			return $out;
		}

		if ((string) ($row['interimmanager'] ?? '0') === '1' || (int) ($row['user_id'] ?? 0) < 1) {
			$out['errors'][] = 'already_free';
			return $out;
		}

		$hasActual = self::hasColumn($db, 'verein', 'user_id_actual');
		$effectiveUserId = (int) ($row['user_id'] ?? 0);
		if ($hasActual && (int) ($row['user_id_actual'] ?? 0) > 0) {
			$effectiveUserId = (int) $row['user_id_actual'];
		}
		if ($managerUserId > 0 && $managerUserId !== $effectiveUserId) {
			$out['errors'][] = 'user_mismatch';
			return $out;
		}
		$userId = ($managerUserId > 0) ? $managerUserId : $effectiveUserId;
		if ($userId < 1) {
			$out['errors'][] = 'no_manager';
			return $out;
		}

		$isNational = ((string) ($row['nationalteam'] ?? '0') === '1');

		if ($isNational) {
			$update = array(
				'user_id' => '',
				'captain_id' => '',
				'interimmanager' => '1',
			);
			if ($hasActual) {
				$update['user_id_actual'] = null;
			}
			$db->queryUpdate($update, 'verein', 'id = %d', $vereinId);
		} elseif (class_exists('BoardManagementService')) {
			BoardManagementService::fireManager($db, $vereinId, $userId, 3);
			if ($hasActual) {
				self::clearDeputyManager($db, $vereinId);
			}
		} else {
			$update = array(
				'user_id' => '',
				'captain_id' => '',
				'interimmanager' => '1',
			);
			if ($hasActual) {
				$update['user_id_actual'] = null;
			}
			$db->queryUpdate($update, 'verein', 'id = %d', $vereinId);
		}

		$out['freed'] = 1;
		return $out;
	}

	/**
	 * @param array<int,int> $vereinIds map verein_id => manager_user_id (0 = auto)
	 * @return array{freed:int,skipped:int,errors:array<int,string>}
	 */
	public static function freeClubsBulk(DbConnection $db, array $vereinIds) {
		$freed = 0;
		$skipped = 0;
		$errors = array();
		foreach ($vereinIds as $vereinId => $userId) {
			$r = self::freeClub($db, (int) $vereinId, (int) $userId);
			if ((int) ($r['freed'] ?? 0) > 0) {
				$freed++;
			} elseif (count($r['errors'] ?? array())) {
				$err = (string) $r['errors'][0];
				if ($err === 'already_free') {
					$skipped++;
				} else {
					$errors[] = 'Verein #' . (int) $vereinId . ': ' . $err;
				}
			}
		}
		return array('freed' => $freed, 'skipped' => $skipped, 'errors' => $errors);
	}

	public static function formatTimestamp($ts) {
		$ts = (int) $ts;
		if ($ts < 1) {
			return '–';
		}
		if (function_exists('getFormattedDatetime')) {
			return getFormattedDatetime($ts);
		}
		return date('d.m.Y H:i', $ts);
	}

	public static function formatDaysInactive($days) {
		$days = (int) $days;
		if ($days >= 9999) {
			return '–';
		}
		return (string) $days;
	}

	/**
	 * Stellvertreter-Referenz löschen (NULL, nicht 0 — FK user_id_actual → user.id).
	 */
	private static function clearDeputyManager(DbConnection $db, $vereinId) {
		$db->queryUpdate(array('user_id_actual' => null), 'verein', 'id = %d', (int) $vereinId);
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		$table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		$column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
		if (!strlen($table) || !strlen($column)) {
			return false;
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
		if (!$res) {
			return false;
		}
		$ok = $res->num_rows > 0;
		$res->free();
		return $ok;
	}

	private static function tableExists(DbConnection $db, $table) {
		$table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		if (!strlen($table)) {
			return false;
		}
		$res = @$db->connection->query("SHOW TABLES LIKE '{$table}'");
		if (!$res) {
			return false;
		}
		$ok = $res->num_rows > 0;
		$res->free();
		return $ok;
	}
}
