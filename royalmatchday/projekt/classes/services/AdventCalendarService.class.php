<?php

/**
 * Annual, real-time Advent calendar with idempotent user claims.
 */
class AdventCalendarService {
	const CALENDAR = 'advent_calendar';
	const REWARD = 'advent_calendar_reward';
	const CLAIM = 'advent_calendar_claim';
	const BALANCE = 'advent_calendar_reward_balance';

	public static function getSchemaSql() {
		return <<<'SQL'
CREATE TABLE IF NOT EXISTS `advent_calendar` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `calendar_year` smallint(5) unsigned NOT NULL,
  `day` tinyint(3) unsigned NOT NULL,
  `available_date` date NOT NULL,
  `title` varchar(120) NOT NULL DEFAULT '',
  `subtitle` varchar(255) NOT NULL DEFAULT '',
  `before_text` text NOT NULL,
  `after_text` text NOT NULL,
  `highlight` tinyint(1) NOT NULL DEFAULT 0,
  `sort_order` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `created_at` int(11) unsigned NOT NULL DEFAULT 0,
  `updated_at` int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_advent_calendar_year_day` (`calendar_year`,`day`),
  KEY `idx_advent_calendar_date` (`calendar_year`,`available_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `advent_calendar_reward` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `calendar_id` bigint(20) unsigned NOT NULL,
  `reward_order` tinyint(3) unsigned NOT NULL DEFAULT 0,
  `effect_type` varchar(48) NOT NULL DEFAULT '',
  `reward_type` varchar(32) NOT NULL DEFAULT 'fixed',
  `value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `fallback_effect_type` varchar(48) NOT NULL DEFAULT '',
  `fallback_reward_type` varchar(32) NOT NULL DEFAULT 'fixed',
  `fallback_value` decimal(14,2) NOT NULL DEFAULT 0.00,
  `label` varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  KEY `idx_advent_reward_calendar` (`calendar_id`,`reward_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `advent_calendar_claim` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `user_id` int(10) unsigned NOT NULL,
  `calendar_year` smallint(5) unsigned NOT NULL,
  `day` tinyint(3) unsigned NOT NULL,
  `claimed_at` int(11) unsigned NOT NULL DEFAULT 0,
  `reward_snapshot` mediumtext NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_advent_claim_user_year_day` (`user_id`,`calendar_year`,`day`),
  KEY `idx_advent_claim_user_year` (`user_id`,`calendar_year`,`claimed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `advent_calendar_reward_balance` (
  `user_id` int(10) unsigned NOT NULL,
  `reward_key` varchar(64) NOT NULL,
  `amount` decimal(14,2) NOT NULL DEFAULT 0.00,
  `expires_at` int(11) unsigned NOT NULL DEFAULT 0,
  `source_claim_id` bigint(20) unsigned NOT NULL DEFAULT 0,
  `updated_at` int(11) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY (`user_id`,`reward_key`),
  KEY `idx_advent_balance_expiry` (`user_id`,`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;
	}

	public static function ensureSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return true;
		$statements = preg_split('/;\s*(?:\r?\n|$)/', self::getSchemaSql());
		foreach ($statements as $sql) {
			$sql = trim((string) $sql);
			if ($sql !== '' && !$db->connection->query($sql)) {
				throw new RuntimeException('Adventskalender-Schema konnte nicht angelegt werden: ' . $db->connection->error);
			}
		}
		return true;
	}

	public static function getTimezone() {
		$name = trim((string) getConfig('advent_calendar_timezone', 'Europe/Berlin'));
		try { return new DateTimeZone($name ?: 'Europe/Berlin'); }
		catch (Exception $e) { return new DateTimeZone('Europe/Berlin'); }
	}

	public static function getClock() {
		return new DateTimeImmutable('now', self::getTimezone());
	}

	public static function getCurrentDate() {
		$now = self::getClock();
		return array('year' => (int) $now->format('Y'), 'day' => ((int) $now->format('n') === 12 ? (int) $now->format('j') : 0), 'now' => $now);
	}

	public static function ensureCalendarForYear(DbConnection $db, $year) {
		$year = max(2000, min(2200, (int) $year));
		self::ensureSchema($db);
		$countResult = @$db->connection->query('SELECT COUNT(*) AS c FROM `' . self::CALENDAR . '` WHERE calendar_year=' . $year);
		$countRow = $countResult ? $countResult->fetch_assoc() : array('c' => 0);
		if ($countResult) $countResult->free();
		if ((int) ($countRow['c'] ?? 0) === 24) return;

		$defaults = self::defaultDoors($year);
		foreach ($defaults as $door) {
			$existing = @$db->connection->query('SELECT id FROM `' . self::CALENDAR . '` WHERE calendar_year=' . $year . ' AND day=' . (int) $door['day'] . ' LIMIT 1');
			$existingRow = $existing ? $existing->fetch_assoc() : null;
			if ($existing) $existing->free();
			if ($existingRow) continue;
			$db->queryInsert(array(
				'calendar_year' => $year, 'day' => $door['day'], 'available_date' => sprintf('%04d-12-%02d', $year, $door['day']),
				'title' => $door['title'], 'subtitle' => $door['subtitle'], 'before_text' => $door['before_text'],
				'after_text' => $door['after_text'], 'highlight' => $door['highlight'], 'sort_order' => $door['day'],
				'created_at' => time(), 'updated_at' => time()
			), self::CALENDAR);
			$calendarId = (int) $db->connection->insert_id;
			foreach ($door['rewards'] as $order => $reward) {
				$reward['calendar_id'] = $calendarId;
				$reward['reward_order'] = $order;
				$db->queryInsert($reward, self::REWARD);
			}
		}
	}

	public static function getCalendarView(WebSoccer $websoccer, DbConnection $db, $userId, $selectedDay = 0) {
		self::ensureSchema($db);
		$clock = self::getClock();
		$year = (int) $clock->format('Y');
		self::ensureCalendarForYear($db, $year);
		$current = self::getCurrentDate();
		$enabled = (int) getConfig('advent_calendar_enabled', 1) === 1;
		$allowCatchup = (int) getConfig('advent_calendar_allow_catchup', 1) === 1;
		$rows = self::loadDoors($db, $year, (int) $userId);
		$opened = 0; $available = array();
		foreach ($rows as &$row) {
			$day = (int) $row['day'];
			$row['state'] = 'locked';
			$row['is_opened'] = !empty($row['claim_id']);
			if ($row['is_opened']) { $row['state'] = 'opened'; $opened++; }
			elseif ($current['day'] >= 1 && $current['day'] <= 24 && $day <= $current['day'] && ($allowCatchup || $day === $current['day'])) {
				$row['state'] = 'available'; $available[] = $day;
			} elseif ($current['day'] > 24 && $allowCatchup) {
				$row['state'] = 'expired';
			}
			$row['position'] = self::positionForDay($year, $day);
			$row['date_label'] = sprintf('%02d.12.%04d', $day, $year);
		}
		unset($row);
		$selectedDay = (int) $selectedDay;
		$calendarIsOpen = $enabled && $current['day'] >= 1 && $current['day'] <= 24;
		if (!$calendarIsOpen) {
			$selected = array(
				'day' => 0,
				'state' => 'inactive',
				'is_opened' => false,
				'title' => $current['day'] > 24 ? 'Adventskalender abgeschlossen' : 'Adventskalender noch nicht aktiv',
				'subtitle' => $current['day'] > 24 ? 'Der Kalender für dieses Jahr ist beendet.' : 'Die erste Tür wird am 01.12. freigeschaltet.',
				'rewards' => array(),
				'date_label' => sprintf('01.12.%04d', $year)
			);
		} else {
			if ($selectedDay < 1 || $selectedDay > 24) $selectedDay = !empty($available) ? end($available) : max(1, min(24, $current['day'] ?: 1));
			$selected = isset($rows[$selectedDay - 1]) && (int) $rows[$selectedDay - 1]['day'] === $selectedDay ? $rows[$selectedDay - 1] : ($rows[0] ?? array());
			foreach ($rows as $row) if ((int) $row['day'] === $selectedDay) { $selected = $row; break; }
		}
		$nextDay = 0; foreach ($rows as $row) if ($row['state'] === 'available') { $nextDay = (int) $row['day']; break; }
		$recent = array();
		$res = @$db->connection->query("SELECT C.day,C.claimed_at,C.reward_snapshot,A.title FROM `" . self::CLAIM . "` C INNER JOIN `" . self::CALENDAR . "` A ON A.calendar_year=C.calendar_year AND A.day=C.day WHERE C.user_id=" . (int) $userId . " AND C.calendar_year=" . $year . ' ORDER BY C.claimed_at DESC LIMIT 5');
		if ($res) { while ($r = $res->fetch_assoc()) { $r['date_label'] = sprintf('%02d.12.%04d', (int) $r['day'], $year); $r['snapshot'] = json_decode((string) $r['reward_snapshot'], true) ?: array(); $recent[] = $r; } $res->free(); }
		return array(
			'calendar_year' => $year, 'calendar_doors' => $rows, 'selected_door' => $selected, 'recent_claims' => $recent,
			'opened_count' => $opened, 'next_day' => $nextDay, 'current_day' => $current['day'], 'is_active' => $calendarIsOpen,
			'calendar_finished' => $current['day'] > 24, 'allow_catchup' => $allowCatchup, 'timezone' => self::getTimezone()->getName(),
			'now_label' => $clock->format('d.m.Y H:i'), 'enabled' => $enabled
		);
	}

	public static function claim(WebSoccer $websoccer, DbConnection $db, $userId, $day) {
		self::ensureSchema($db);
		$day = (int) $day; $userId = (int) $userId;
		if ((int) getConfig('advent_calendar_enabled', 1) !== 1) throw new Exception('Der Adventskalender ist derzeit deaktiviert.');
		$current = self::getCurrentDate();
		if ($day < 1 || $day > 24 || $current['day'] < 1) throw new Exception('Der Adventskalender ist aktuell nicht geöffnet.');
		if ($current['day'] > 24 || $day > $current['day']) throw new Exception('Diese Tür ist noch nicht verfügbar.');
		if (!(int) getConfig('advent_calendar_allow_catchup', 1) && $day !== $current['day']) throw new Exception('Vergangene Türen können derzeit nicht nachgeholt werden.');
		self::ensureCalendarForYear($db, $current['year']);
		$door = self::getDoor($db, $current['year'], $day);
		if (!$door) throw new Exception('Die Adventskalender-Tür wurde nicht gefunden.');
		$rewards = self::getRewards($db, (int) $door['id']);
		if (!$rewards) throw new Exception('Für diese Tür ist noch keine Belohnung hinterlegt.');
		if (!$db->connection->begin_transaction()) throw new RuntimeException('Die Belohnung konnte nicht sicher vorbereitet werden.');
		try {
			$insert = "INSERT INTO `" . self::CLAIM . "` (user_id,calendar_year,day,claimed_at,reward_snapshot) VALUES (" . $userId . ',' . (int) $current['year'] . ',' . $day . ',' . time() . ",'pending')";
			if (!$db->connection->query($insert)) {
				$db->connection->rollback();
				if ((int) $db->connection->errno === 1062) return array('already_claimed' => true, 'day' => $day, 'title' => $door['title']);
				throw new RuntimeException('Die Tür konnte nicht geöffnet werden: ' . $db->connection->error);
			}
			$claimId = (int) $db->connection->insert_id;
			$applied = array();
			foreach ($rewards as $reward) $applied[] = self::applyReward($websoccer, $db, $userId, $claimId, $reward);
			$snapshot = array('calendar_year' => (int) $current['year'], 'day' => $day, 'claimed_at' => time(), 'rewards' => $applied);
			$snapshotJson = $db->connection->real_escape_string(json_encode($snapshot, JSON_UNESCAPED_UNICODE));
			if (!$db->connection->query("UPDATE `" . self::CLAIM . "` SET reward_snapshot='" . $snapshotJson . "' WHERE id=" . $claimId)) throw new RuntimeException('Die Belohnungshistorie konnte nicht gespeichert werden.');
			$db->connection->commit();
			return array('claimed' => true, 'day' => $day, 'title' => $door['title'], 'snapshot' => $snapshot);
		} catch (Throwable $e) {
			$db->connection->rollback();
			throw $e;
		}
	}

	public static function getAdminDoors(DbConnection $db, $year) {
		self::ensureCalendarForYear($db, (int) $year);
		$rows = array();
		$res = $db->connection->query('SELECT * FROM `' . self::CALENDAR . '` WHERE calendar_year=' . (int) $year . ' ORDER BY day ASC');
		if ($res) { while ($row = $res->fetch_assoc()) { $row['rewards'] = self::getRewards($db, (int) $row['id']); $rows[] = $row; } $res->free(); }
		return $rows;
	}

	public static function getAdminYears(DbConnection $db) {
		self::ensureSchema($db); $years = array();
		$res = $db->connection->query('SELECT calendar_year,COUNT(*) AS door_count FROM `' . self::CALENDAR . '` GROUP BY calendar_year ORDER BY calendar_year DESC');
		if ($res) { while ($row = $res->fetch_assoc()) $years[] = $row; $res->free(); }
		return $years;
	}

	public static function saveDoor(DbConnection $db, $year, $day, array $data) {
		$door = self::getDoor($db, (int) $year, (int) $day);
		if (!$door) throw new Exception('Tür nicht gefunden.');
		$db->queryUpdate(array(
			'title' => substr(trim((string) ($data['title'] ?? '')), 0, 120),
			'subtitle' => substr(trim((string) ($data['subtitle'] ?? '')), 0, 255),
			'before_text' => trim((string) ($data['before_text'] ?? '')),
			'after_text' => trim((string) ($data['after_text'] ?? '')),
			'highlight' => !empty($data['highlight']) ? 1 : 0,
			'updated_at' => time()
		), self::CALENDAR, 'id = %d', (int) $door['id']);
		$reward = array(
			'effect_type' => preg_replace('/[^a-z0-9_]/i', '', (string) ($data['effect_type'] ?? 'money')),
			'reward_type' => in_array((string) ($data['reward_type'] ?? 'fixed'), array('fixed','add','set','free','voucher','discount','time'), true) ? (string) $data['reward_type'] : 'fixed',
			'value' => max(0, (float) ($data['value'] ?? 0)),
			'fallback_effect_type' => preg_replace('/[^a-z0-9_]/i', '', (string) ($data['fallback_effect_type'] ?? '')),
			'fallback_reward_type' => 'fixed', 'fallback_value' => max(0, (float) ($data['fallback_value'] ?? 0)),
			'label' => substr(trim((string) ($data['label'] ?? '')), 0, 255), 'reward_order' => 0, 'calendar_id' => (int) $door['id']
		);
		$db->connection->query('DELETE FROM `' . self::REWARD . '` WHERE calendar_id=' . (int) $door['id']);
		$db->queryInsert($reward, self::REWARD);
		$additional = json_decode((string) ($data['additional_rewards_json'] ?? ''), true);
		if (is_array($additional)) foreach (array_slice($additional, 0, 4) as $index => $extra) {
			if (empty($extra['effect_type'])) continue;
			$db->queryInsert(array(
				'calendar_id' => (int) $door['id'], 'reward_order' => (int) $index + 1,
				'effect_type' => preg_replace('/[^a-z0-9_]/i', '', (string) ($extra['effect_type'] ?? '')),
				'reward_type' => in_array((string) ($extra['reward_type'] ?? 'fixed'), array('fixed','add','set','free','voucher','discount','time'), true) ? (string) $extra['reward_type'] : 'fixed',
				'value' => max(0, (float) ($extra['value'] ?? 0)), 'fallback_effect_type' => preg_replace('/[^a-z0-9_]/i', '', (string) ($extra['fallback_effect_type'] ?? '')),
				'fallback_reward_type' => 'fixed', 'fallback_value' => max(0, (float) ($extra['fallback_value'] ?? 0)), 'label' => substr(trim((string) ($extra['label'] ?? '')), 0, 255)
			), self::REWARD);
		}
	}

	public static function resetYear(DbConnection $db, $year) {
		$year = (int) $year; self::ensureSchema($db);
		$db->connection->query('DELETE R FROM `' . self::REWARD . '` R INNER JOIN `' . self::CALENDAR . '` A ON A.id=R.calendar_id WHERE A.calendar_year=' . $year);
		$db->connection->query('DELETE FROM `' . self::CALENDAR . '` WHERE calendar_year=' . $year);
		self::ensureCalendarForYear($db, $year);
	}

	public static function getAdminStats(DbConnection $db, $year) {
		$stats = array('participants' => 0, 'claims' => 0, 'money' => 0);
		$res = @$db->connection->query('SELECT COUNT(DISTINCT user_id) participants,COUNT(*) claims FROM `' . self::CLAIM . '` WHERE calendar_year=' . (int) $year);
		if ($res && ($row = $res->fetch_assoc())) { $stats['participants'] = (int) $row['participants']; $stats['claims'] = (int) $row['claims']; } if ($res) $res->free();
		return $stats;
	}

	private static function applyReward(WebSoccer $websoccer, DbConnection $db, $userId, $claimId, array $reward) {
		$type = trim((string) ($reward['effect_type'] ?? '')); $value = (float) ($reward['value'] ?? 0);
		$label = trim((string) ($reward['label'] ?? ''));
		$result = self::applyEffect($websoccer, $db, $userId, $claimId, $type, $value, $label, (string) ($reward['reward_type'] ?? 'fixed'));
		if ($result['applied']) return $result;
		$fallback = trim((string) ($reward['fallback_effect_type'] ?? ''));
		if ($fallback !== '') return self::applyEffect($websoccer, $db, $userId, $claimId, $fallback, (float) ($reward['fallback_value'] ?? 0), 'Fallback: ' . $label, (string) ($reward['fallback_reward_type'] ?? 'fixed'));
		throw new RuntimeException('Belohnungstyp nicht verfügbar: ' . $type);
	}

	private static function applyEffect(WebSoccer $websoccer, DbConnection $db, $userId, $claimId, $type, $value, $label, $rewardType = 'fixed') {
		$amount = max(0, $value); $item = array('type' => $type, 'value' => $value, 'label' => $label, 'reward_type' => $rewardType, 'applied' => false);
		if ($type === 'money') {
			$teamId = self::getClubId($db, $userId);
			if ($teamId < 1 || $amount < 1) return $item;
			BankAccountDataService::creditAmount($websoccer, $db, $teamId, (int) round($amount), 'advent_calendar_reward_subject', 'Adventskalender');
			$item['applied'] = true; $item['amount'] = (int) round($amount); return $item;
		}
		if ($type === 'fan_popularity' || $type === 'board_trust') {
			$column = $type === 'fan_popularity' ? 'fanbeliebtheit' : 'w_selbstvertrauen';
			$mode = (string) $rewardType;
			$existing = self::getUserColumn($db, $userId, $column);
			if ($existing === null) return $item;
			$target = $value; $newValue = $mode === 'set' ? max($existing, $target) : min(100, $existing + $target);
			if (!$db->connection->query("UPDATE `user` SET `" . $column . "`=" . (float) $newValue . " WHERE id=" . (int) $userId)) throw new RuntimeException('Belohnung konnte nicht gespeichert werden: ' . $db->connection->error);
			$item['applied'] = true; $item['from'] = $existing; $item['to'] = $newValue; return $item;
		}
		$known = array('voucher_youth_scout','voucher_training_camp','voucher_individual_training','voucher_fanshop','voucher_youth_camp','training_bonus','youth_development','salary_discount','salary_free_week','campus_grant','regeneration_bonus');
		if (in_array($type, $known, true) && $amount > 0) {
			$key = preg_replace('/[^a-z0-9_]/i', '_', $type);
			$expires = strtotime(((int) self::getClock()->format('Y') + 1) . '-01-01 00:00:00');
			$sql = "INSERT INTO `" . self::BALANCE . "` (user_id,reward_key,amount,expires_at,source_claim_id,updated_at) VALUES (" . (int) $userId . ",'" . $db->connection->real_escape_string($key) . "'," . (float) $amount . "," . (int) $expires . "," . (int) $claimId . "," . time() . ") ON DUPLICATE KEY UPDATE amount=amount+VALUES(amount),expires_at=VALUES(expires_at),source_claim_id=VALUES(source_claim_id),updated_at=VALUES(updated_at)";
			if (!$db->connection->query($sql)) throw new RuntimeException('Gutschein konnte nicht gespeichert werden: ' . $db->connection->error);
			$item['applied'] = true; $item['balance_key'] = $key; return $item;
		}
		return $item;
	}

	private static function getClubId(DbConnection $db, $userId) {
		$res = @$db->connection->query('SELECT id FROM verein WHERE user_id=' . (int) $userId . " AND nationalteam='0' AND status='1' ORDER BY id ASC LIMIT 1");
		$row = $res ? $res->fetch_assoc() : null; if ($res) $res->free(); return $row ? (int) $row['id'] : 0;
	}

	private static function getUserColumn(DbConnection $db, $userId, $column) {
		$allowed = array('fanbeliebtheit','w_selbstvertrauen'); if (!in_array($column, $allowed, true)) return null;
		$res = @$db->connection->query('SELECT `' . $column . '` AS value FROM `user` WHERE id=' . (int) $userId . ' LIMIT 1');
		if (!$res) return null; $row = $res->fetch_assoc(); $res->free(); return $row ? (float) $row['value'] : null;
	}

	private static function loadDoors(DbConnection $db, $year, $userId) {
		$rows = array(); $sql = 'SELECT A.*,C.id AS claim_id,C.claimed_at FROM `' . self::CALENDAR . '` A LEFT JOIN `' . self::CLAIM . '` C ON C.calendar_year=A.calendar_year AND C.day=A.day AND C.user_id=' . (int) $userId . ' WHERE A.calendar_year=' . (int) $year . ' ORDER BY A.day ASC';
		$res = $db->connection->query($sql); if ($res) { while ($row = $res->fetch_assoc()) { $row['rewards'] = self::getRewards($db, (int) $row['id']); $rows[] = $row; } $res->free(); } return $rows;
	}

	private static function getDoor(DbConnection $db, $year, $day) {
		$res = $db->connection->query('SELECT * FROM `' . self::CALENDAR . '` WHERE calendar_year=' . (int) $year . ' AND day=' . (int) $day . ' LIMIT 1'); $row = $res ? $res->fetch_assoc() : null; if ($res) $res->free(); return $row ?: null;
	}

	private static function getRewards(DbConnection $db, $calendarId) {
		$rows = array(); $res = $db->connection->query('SELECT * FROM `' . self::REWARD . '` WHERE calendar_id=' . (int) $calendarId . ' ORDER BY reward_order,id'); if ($res) { while ($row = $res->fetch_assoc()) $rows[] = $row; $res->free(); } return $rows;
	}

	private static function positionForDay($year, $day) {
		$positions = array( array(7,10),array(28,70),array(45,7),array(58,25),array(76,11),array(35,34),array(16,48),array(51,49),array(71,43),array(27,86),array(61,35),array(44,65),array(47,91),array(67,67),array(34,18),array(82,63),array(24,22),array(43,76),array(70,22),array(58,83),array(12,78),array(63,13),array(19,93),array(5,37));
		$seed = crc32('ftg-advent-' . (int) $year); mt_srand($seed); shuffle($positions); return array('left' => $positions[$day - 1][0], 'top' => $positions[$day - 1][1]);
	}

	private static function reward($type, $value, $label, $rewardType = 'fixed', $fallback = '', $fallbackValue = 0) {
		return array('effect_type' => $type, 'reward_type' => $rewardType, 'value' => $value, 'fallback_effect_type' => $fallback, 'fallback_reward_type' => 'fixed', 'fallback_value' => $fallbackValue, 'label' => $label);
	}

	private static function defaultDoors($year) {
		$common = 'Hinter dieser Tür wartet eine positive Überraschung auf deinen Verein.';
		$rows = array();
		$add = function($day, $title, $subtitle, array $rewards, $highlight = 0) use (&$rows, $common) { $rows[] = array('day'=>$day,'title'=>$title,'subtitle'=>$subtitle,'before_text'=>$common,'after_text'=>'Deine Belohnung wurde deinem Verein gutgeschrieben oder als Gutschein hinterlegt.','highlight'=>$highlight,'rewards'=>$rewards); };
		$add(1,'Kleiner Weihnachtsbonus','Ein guter Start in den Dezember.',array(self::reward('money',250000,'+250.000 € Vereinsbudget')));
		$add(2,'Fans sagen Danke','Deine Anhänger feiern den Advent.',array(self::reward('fan_popularity',3,'+3 Prozentpunkte Fanbeliebtheit','add','money',150000)));
		$add(3,'Scouting-Gutschein','Ein Auftrag für deine Nachwuchsabteilung.',array(self::reward('voucher_youth_scout',1,'1 kostenloses Jugendscouting','fixed','money',200000)));
		$add(4,'Trainingsbonus','Mehr Wirkung für die nächste Trainingswoche.',array(self::reward('training_bonus',5,'+5 % Trainingseffekt')));
		$add(5,'Fanshop-Weihnachtsaktion','Eine Produktion ohne Produktionskosten.',array(self::reward('voucher_fanshop',1,'1 kostenlose Fanshop-Produktion')));
		$add(6,'Nikolaus-Paket','Ein erster großer Adventsbonus.',array(self::reward('money',500000,'+500.000 € Vereinsbudget'),self::reward('fan_popularity',5,'+5 Prozentpunkte Fanbeliebtheit','add','money',200000)));
		$add(7,'Mitarbeiterbonus','Die nächste Abrechnung wird entlastet.',array(self::reward('salary_discount',25,'-25 % Mitarbeiterkosten')));
		$add(8,'Nachwuchsförderung','Jugendspieler entwickeln sich besser.',array(self::reward('youth_development',5,'+5 % Jugendentwicklung für 7 Tage')));
		$add(9,'Vorstandsbonus','Mehr Vertrauen für deinen Kurs.',array(self::reward('board_trust',10,'+10 Prozentpunkte Vorstandsvertrauen','add')));
		$add(10,'Campus-Zuschuss','Ein Zuschuss für den nächsten Ausbau.',array(self::reward('campus_grant',250000,'250.000 € Baukostenzuschuss')));
		$add(11,'Scout-Netzwerk','Ein weiterer Auftrag wartet.',array(self::reward('voucher_youth_scout',1,'1 zusätzlicher Scoutauftrag')));
		$add(12,'Halbzeit-Paket','Der Dezember nimmt Fahrt auf.',array(self::reward('money',750000,'+750.000 € Vereinsbudget'),self::reward('voucher_training_camp',1,'1 kostenloses Trainingslager')),1);
		$add(13,'Regenerationstag','Frische für die kommenden Spiele.',array(self::reward('regeneration_bonus',1,'1 Regenerationsbonus')));
		$add(14,'Fanliebling','Deine Fanbasis bleibt mindestens bei 90 Prozent.',array(self::reward('fan_popularity',90,'Fanbeliebtheit mindestens 90 %','set','money',250000)));
		$add(15,'Weihnachts-Scouting','Ein Talent rückt in den Fokus.',array(self::reward('voucher_youth_scout',1,'1 kostenloses Jugendtalent-Scouting')));
		$add(16,'Finanzielle Entlastung','Die nächste Mitarbeiterabrechnung wird halbiert.',array(self::reward('salary_discount',50,'-50 % nächste Mitarbeiterabrechnung')));
		$add(17,'Einzeltraining','Ein Gutschein für gezielte Entwicklung.',array(self::reward('voucher_individual_training',1,'1 kostenloses Einzeltraining')));
		$add(18,'Großer Fan-Tag','Ein Highlight für deine Anhänger.',array(self::reward('fan_popularity',100,'Fanbeliebtheit auf 100 %','set','money',400000)),1);
		$add(19,'Merchandising-Gutschein','Eine Sonderproduktion ohne Startkosten.',array(self::reward('voucher_fanshop',1,'1 kostenlose Sonderkollektion')));
		$add(20,'Vorstandsgeschenk','Dein Vorstand steht hinter dir.',array(self::reward('board_trust',90,'Vorstandsvertrauen mindestens 90 %','set','money',300000)));
		$add(21,'Jugendcamp','Ein Camp für den Nachwuchs.',array(self::reward('voucher_youth_camp',1,'1 kostenloses Jugendcamp','fixed','money',500000)));
		$add(22,'Weihnachtsprämie','Ein kräftiger Zuschuss für den Verein.',array(self::reward('money',1000000,'+1.000.000 € Vereinsbudget')));
		$add(23,'Gehaltsfreie Woche','Eine Woche ohne Mitarbeitergehälter.',array(self::reward('salary_free_week',1,'1 Woche Mitarbeitergehälter kostenlos')));
		$add(24,'Das große Weihnachtspaket','Das Highlight an Heiligabend.',array(self::reward('money',1500000,'+1.500.000 € Vereinsbudget'),self::reward('voucher_youth_scout',1,'1 kostenloses Jugendscouting'),self::reward('voucher_training_camp',1,'1 kostenloses Trainingslager'),self::reward('board_trust',95,'Vorstandsvertrauen mindestens 95 %','set','money',250000),self::reward('fan_popularity',95,'Fanbeliebtheit mindestens 95 %','set','money',250000)),1);
		return $rows;
	}
}
?>
