<?php

/**
	 * Täglicher Aktivitätsbonus & Wochen-Streak (Kalendertage).
 */
class ManagerDailyBonusService {
	const T_LOGIN = 'manager_daily_login';

	private static $_schemaEnsured = false;

	public static function isEnabled() {
		return (int) getConfig('manager_daily_bonus_enabled', 1) === 1
			&& class_exists('ManagerActivityService') && ManagerActivityService::isEnabled();
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured || !$db || !isset($db->connection)) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_LOGIN . "` (
				`user_id` INT(10) UNSIGNED NOT NULL,
				`login_ymd` CHAR(8) NOT NULL,
				`streak` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 1,
				`daily_amount` INT(11) NOT NULL DEFAULT 0,
				`weekly_bonus_amount` INT(11) NOT NULL DEFAULT 0,
				`monthly_bonus_amount` INT(11) NOT NULL DEFAULT 0,
				`club_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`created_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`user_id`,`login_ymd`),
				KEY `idx_user_created` (`user_id`,`created_at`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `manager_daily_monthly` (
				`user_id` INT(10) UNSIGNED NOT NULL,
				`period_ym` CHAR(6) NOT NULL,
				`login_days` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
				`bonus_paid` TINYINT(1) NOT NULL DEFAULT 0,
				`amount` INT(11) NOT NULL DEFAULT 0,
				`legacy_bonus` INT(10) UNSIGNED NOT NULL DEFAULT 0,
				`created_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`user_id`,`period_ym`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . self::T_LOGIN . "` LIKE 'monthly_bonus_amount'");
		if ($res && $res->num_rows === 0) {
			@$db->connection->query(
				"ALTER TABLE `" . self::T_LOGIN . "` ADD COLUMN `monthly_bonus_amount` INT(11) NOT NULL DEFAULT 0 AFTER `weekly_bonus_amount`"
			);
		}
		if ($res) {
			$res->free();
		}
		self::$_schemaEnsured = true;
	}

	/**
	 * @return array{daily:bool,weekly:bool,daily_amount:int,weekly_amount:int,streak:int,messages:array}
	 */
	public static function processOnMeaningfulActivity(WebSoccer $websoccer, DbConnection $db, $userId) {
		$result = array(
			'daily' => false,
			'weekly' => false,
			'daily_amount' => 0,
			'weekly_amount' => 0,
			'streak' => 0,
			'messages' => array(),
		);
		if (!self::isEnabled()) {
			return $result;
		}
		$userId = (int) $userId;
		if ($userId < 1) {
			return $result;
		}
		self::ensureSchema($db);

		$clubId = class_exists('ManagerMainClubService')
			? ManagerMainClubService::getLegacyClubId($db, $userId) : 0;
		if ($clubId < 1) {
			return $result;
		}

		$today = date('Ymd');
		$res = $db->querySelect('login_ymd', self::T_LOGIN, 'user_id = %d AND login_ymd = \'%s\'', array($userId, $today), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if ($row) {
			$result['streak'] = self::getCurrentStreak($db, $userId);
			return $result;
		}

		$yesterday = date('Ymd', strtotime('-1 day'));
		$prevStreak = 0;
		$pr = $db->querySelect('streak', self::T_LOGIN, 'user_id = %d AND login_ymd = \'%s\'', array($userId, $yesterday), 1);
		$prow = $pr ? $pr->fetch_array() : null;
		if ($pr) {
			$pr->free();
		}
		if ($prow) {
			$prevStreak = (int) ($prow['streak'] ?? 0);
		}
		$streak = $prevStreak > 0 ? $prevStreak + 1 : 1;

		$dailyAmount = (int) getConfig('manager_daily_bonus_amount', 25000);
		$weeklyAmount = 0;
		$streakTarget = max(2, (int) getConfig('manager_daily_bonus_week_streak', 7));
		if ($streak >= $streakTarget && ($streak % $streakTarget) === 0) {
			$weeklyAmount = (int) getConfig('manager_daily_bonus_week_amount', 100000);
		}

		$totalPay = $dailyAmount + $weeklyAmount;
		if ($totalPay > 0) {
			try {
				BankAccountDataService::creditAmount(
					$websoccer,
					$db,
					$clubId,
					$totalPay,
					$weeklyAmount > 0 ? 'manager_daily_bonus_week' : 'manager_daily_bonus_day',
					'Tagesbonus'
				);
			} catch (Exception $e) {
				return $result;
			}
		}

		$db->queryInsert(array(
			'user_id' => (string) $userId,
			'login_ymd' => $today,
			'streak' => (string) $streak,
			'daily_amount' => (string) $dailyAmount,
			'weekly_bonus_amount' => (string) $weeklyAmount,
			'club_id' => (string) $clubId,
			'created_at' => (string) (int) getNowAsTimestamp(),
		), self::T_LOGIN);

		$result['daily'] = $dailyAmount > 0;
		$result['weekly'] = $weeklyAmount > 0;
		$result['daily_amount'] = $dailyAmount;
		$result['weekly_amount'] = $weeklyAmount;
		$result['streak'] = $streak;

		if ($dailyAmount > 0) {
			$result['messages'][] = 'manager_daily_bonus_received';
		}
		if ($weeklyAmount > 0) {
			$result['messages'][] = 'manager_daily_bonus_week_received';
		}

		if (class_exists('ManagerMissionService')) {
			ManagerMissionService::onDailyLogin($websoccer, $db, $userId, $streak);
		}

		self::trackMonthlyLogin($websoccer, $db, $userId, $clubId);

		return $result;
	}

	/**
	 * Kompatibilität für alte Aufrufer: Ein Login allein zahlt nichts mehr aus.
	 */
	public static function processOnLogin(WebSoccer $websoccer, DbConnection $db, $userId) {
		$result = array(
			'daily' => false,
			'weekly' => false,
			'daily_amount' => 0,
			'weekly_amount' => 0,
			'streak' => 0,
			'messages' => array(),
		);
		if ((int) $userId > 0 && self::isEnabled()) {
			self::ensureSchema($db);
			$result['streak'] = self::getCurrentStreak($db, (int) $userId);
		}
		return $result;
	}

	private static function trackMonthlyLogin(WebSoccer $websoccer, DbConnection $db, $userId, $clubId) {
		if ((int) getConfig('manager_daily_bonus_month_enabled', 1) !== 1) {
			return;
		}
		$userId = (int) $userId;
		$periodYm = date('Ym');
		$res = $db->querySelect('*', 'manager_daily_monthly', 'user_id = %d AND period_ym = \'%s\'', array($userId, $periodYm), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		$days = $row ? (int) ($row['login_days'] ?? 0) + 1 : 1;
		$target = max(1, (int) getConfig('manager_daily_bonus_month_days', 30));
		if ($row) {
			$db->queryUpdate(array('login_days' => (string) $days), 'manager_daily_monthly', 'user_id = %d AND period_ym = \'%s\'', array($userId, $periodYm));
		} else {
			$db->queryInsert(array(
				'user_id' => (string) $userId,
				'period_ym' => $periodYm,
				'login_days' => '1',
				'bonus_paid' => '0',
				'amount' => '0',
				'legacy_bonus' => '0',
				'created_at' => (string) (int) getNowAsTimestamp(),
			), 'manager_daily_monthly');
		}
		if ($days >= $target && (!$row || (int) ($row['bonus_paid'] ?? 0) !== 1)) {
			$amount = (int) getConfig('manager_daily_bonus_month_amount', 500000);
			$legacy = (int) getConfig('manager_daily_bonus_month_legacy', 25);
			if ($amount > 0) {
				try {
					BankAccountDataService::creditAmount($websoccer, $db, $clubId, $amount, 'manager_daily_bonus_month', 'Monatsbonus');
				} catch (Exception $e) {
					return;
				}
			}
			$db->queryUpdate(array(
				'bonus_paid' => '1',
				'amount' => (string) $amount,
				'legacy_bonus' => (string) $legacy,
			), 'manager_daily_monthly', 'user_id = %d AND period_ym = \'%s\'', array($userId, $periodYm));
			if (class_exists('ManagerMissionService')) {
				ManagerMissionService::completeByKey($websoccer, $db, $userId, 'monthly_login_30');
			} elseif ($legacy > 0 && class_exists('ManagerLegacyService')) {
				ManagerLegacyService::recomputeUser($websoccer, $db, $userId);
			}
			$websoccer->addFrontMessage(new FrontMessage(
				MESSAGE_TYPE_SUCCESS,
				getMessage('manager_daily_bonus_title'),
				getMessage('manager_daily_bonus_month_received')
			));
		}
	}

	public static function getSummary(DbConnection $db, $userId) {
		self::ensureSchema($db);
		$userId = (int) $userId;
		$streak = self::getCurrentStreak($db, $userId);
		$todayPaid = false;
		$res = $db->querySelect('daily_amount', self::T_LOGIN, 'user_id = %d AND login_ymd = \'%s\'', array($userId, date('Ymd')), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if ($row) {
			$todayPaid = true;
		}
		$month = self::getMonthlySummary($db, $userId);
		return array(
			'streak' => $streak,
			'today_claimed' => $todayPaid,
			'daily_amount' => (int) getConfig('manager_daily_bonus_amount', 25000),
			'week_target' => (int) getConfig('manager_daily_bonus_week_streak', 7),
			'week_amount' => (int) getConfig('manager_daily_bonus_week_amount', 100000),
			'login_days_total' => self::countLoginDays($db, $userId),
			'month_days' => (int) ($month['login_days'] ?? 0),
			'month_target' => (int) getConfig('manager_daily_bonus_month_days', 30),
			'month_amount' => (int) getConfig('manager_daily_bonus_month_amount', 500000),
			'month_paid' => !empty($month['bonus_paid']),
		);
	}

	private static function getMonthlySummary(DbConnection $db, $userId) {
		$res = $db->querySelect('*', 'manager_daily_monthly', 'user_id = %d AND period_ym = \'%s\'', array((int) $userId, date('Ym')), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? $row : array('login_days' => 0, 'bonus_paid' => 0);
	}

	private static function getCurrentStreak(DbConnection $db, $userId) {
		$userId = (int) $userId;
		$today = date('Ymd');
		$res = $db->querySelect('streak', self::T_LOGIN, 'user_id = %d AND login_ymd = \'%s\'', array($userId, $today), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if ($row) {
			return (int) ($row['streak'] ?? 0);
		}
		$yesterday = date('Ymd', strtotime('-1 day'));
		$res = $db->querySelect('streak', self::T_LOGIN, 'user_id = %d AND login_ymd = \'%s\'', array($userId, $yesterday), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? (int) ($row['streak'] ?? 0) : 0;
	}

	private static function countLoginDays(DbConnection $db, $userId) {
		$res = $db->querySelect('COUNT(*) AS c', self::T_LOGIN, 'user_id = %d', (int) $userId);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? (int) ($row['c'] ?? 0) : 0;
	}
}
