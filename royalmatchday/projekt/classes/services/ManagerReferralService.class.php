<?php

/**
 * Manager referral program (Phase 4a).
 */
class ManagerReferralService {
	const T_CODE = 'manager_referral_code';
	const T_REFERRAL = 'manager_referral';
	const COOKIE_NAME = 'mgr_ref';

	private static $_schemaEnsured = false;

	public static function isEnabled() {
		return (int) getConfig('manager_referral_enabled', 1) === 1;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured || !$db || !isset($db->connection)) {
			return;
		}
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_CODE . "` (
				`user_id` INT(10) UNSIGNED NOT NULL,
				`code` VARCHAR(16) NOT NULL,
				`created_at` INT(10) UNSIGNED NOT NULL,
				PRIMARY KEY (`user_id`),
				UNIQUE KEY `uniq_code` (`code`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		@$db->connection->query(
			"CREATE TABLE IF NOT EXISTS `" . self::T_REFERRAL . "` (
				`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
				`referrer_user_id` INT(10) UNSIGNED NOT NULL,
				`referred_user_id` INT(10) UNSIGNED NOT NULL,
				`code_used` VARCHAR(16) NOT NULL DEFAULT '',
				`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
				`created_at` INT(10) UNSIGNED NOT NULL,
				`qualified_at` INT(10) UNSIGNED DEFAULT NULL,
				`rewarded_at` INT(10) UNSIGNED DEFAULT NULL,
				PRIMARY KEY (`id`),
				UNIQUE KEY `uniq_referred` (`referred_user_id`),
				KEY `idx_referrer` (`referrer_user_id`,`status`)
			) ENGINE=InnoDB DEFAULT CHARSET=utf8"
		);
		self::$_schemaEnsured = true;
	}

	public static function captureReferralCookie(WebSoccer $websoccer) {
		if (!self::isEnabled()) {
			return;
		}
		$ref = trim((string) $websoccer->getRequestParameter('ref'));
		if ($ref === '') {
			return;
		}
		$ref = substr(preg_replace('/[^a-zA-Z0-9]/', '', $ref), 0, 16);
		if ($ref === '') {
			return;
		}
		$expire = time() + 30 * 86400;
		$path = '/';
		if (!headers_sent()) {
			setcookie(self::COOKIE_NAME, $ref, $expire, $path, '', !empty($_SERVER['HTTPS']), true);
		}
		$_COOKIE[self::COOKIE_NAME] = $ref;
	}

	public static function getStoredReferralCode() {
		if (isset($_COOKIE[self::COOKIE_NAME])) {
			return trim((string) $_COOKIE[self::COOKIE_NAME]);
		}
		return '';
	}

	public static function getOrCreateCode(DbConnection $db, $userId) {
		self::ensureSchema($db);
		$userId = (int) $userId;
		if ($userId < 1) {
			return '';
		}
		$res = $db->querySelect('code', self::T_CODE, 'user_id = %d', $userId, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if ($row && !empty($row['code'])) {
			return (string) $row['code'];
		}
		$code = self::generateUniqueCode($db, $userId);
		$db->queryInsert(array(
			'user_id' => (string) $userId,
			'code' => $code,
			'created_at' => (string) getNowAsTimestamp(),
		), self::T_CODE);
		return $code;
	}

	/**
	 * @return array{code:string,link:string,stats:array,referrals:array}
	 */
	public static function getDashboardForUser(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $userId) {
		self::ensureSchema($db);
		$userId = (int) $userId;
		$code = self::getOrCreateCode($db, $userId);
		$link = $websoccer->getInternalUrl('register', 'ref=' . urlencode($code));

		$stats = array('pending' => 0, 'qualified' => 0, 'rewarded' => 0, 'total' => 0);
		$uid = (int) $userId;
		$statSql = 'SELECT status, COUNT(*) AS c FROM `' . self::T_REFERRAL . '` WHERE referrer_user_id = ' . $uid . ' GROUP BY status';
		$sr = @$db->connection->query($statSql);
		if ($sr) {
			while ($r = $sr->fetch_assoc()) {
				$st = (string) ($r['status'] ?? '');
				$c = (int) ($r['c'] ?? 0);
				if (isset($stats[$st])) {
					$stats[$st] = $c;
				}
				$stats['total'] += $c;
			}
			$sr->free();
		}

		$referrals = array();
		$sql = 'SELECT R.*, U.nick AS referred_nick FROM `' . self::T_REFERRAL . '` AS R'
			. ' INNER JOIN `user` AS U ON U.id = R.referred_user_id'
			. ' WHERE R.referrer_user_id = ' . $userId
			. ' ORDER BY R.created_at DESC LIMIT 25';
		$qr = @$db->connection->query($sql);
		if ($qr) {
			while ($row = $qr->fetch_assoc()) {
				$row['status_label'] = $i18n->getMessage('manager_referral_status_' . ($row['status'] ?? 'pending'));
				$referrals[] = $row;
			}
			$qr->free();
		}

		return array(
			'code' => $code,
			'link' => $link,
			'stats' => $stats,
			'referrals' => $referrals,
		);
	}

	public static function attachReferralOnRegistration(DbConnection $db, $newUserId, $refCode) {
		if (!self::isEnabled()) {
			return false;
		}
		self::ensureSchema($db);
		$newUserId = (int) $newUserId;
		if ($newUserId < 1) {
			return false;
		}

		$refCode = trim((string) $refCode);
		if ($refCode === '') {
			$refCode = self::getStoredReferralCode();
		}
		$refCode = substr(preg_replace('/[^a-zA-Z0-9]/', '', $refCode), 0, 16);
		if ($refCode === '') {
			return false;
		}

		$referrerId = self::resolveReferrerUserId($db, $refCode);
		if ($referrerId < 1 || $referrerId === $newUserId) {
			return false;
		}

		$exists = $db->querySelect('id', self::T_REFERRAL, 'referred_user_id = %d', $newUserId, 1);
		$row = $exists ? $exists->fetch_array() : null;
		if ($exists) {
			$exists->free();
		}
		if ($row) {
			return false;
		}

		$db->queryInsert(array(
			'referrer_user_id' => (string) $referrerId,
			'referred_user_id' => (string) $newUserId,
			'code_used' => $refCode,
			'status' => 'pending',
			'created_at' => (string) getNowAsTimestamp(),
		), self::T_REFERRAL);

		if (!headers_sent()) {
			setcookie(self::COOKIE_NAME, '', time() - 3600, '/');
		}

		return true;
	}

	public static function tryQualifyReferral(WebSoccer $websoccer, DbConnection $db, $referredUserId) {
		if (!self::isEnabled()) {
			return;
		}
		self::ensureSchema($db);
		$referredUserId = (int) $referredUserId;
		if ($referredUserId < 1 || !self::userMeetsQualificationCriteria($db, $referredUserId)) {
			return;
		}

		$res = $db->querySelect('*', self::T_REFERRAL, 'referred_user_id = %d AND status = \'pending\'', $referredUserId, 1);
		$ref = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if (!$ref) {
			return;
		}

		$now = (int) getNowAsTimestamp();
		$db->queryUpdate(array(
			'status' => 'qualified',
			'qualified_at' => (string) $now,
		), self::T_REFERRAL, 'id = %d', (int) ($ref['id'] ?? 0));

		self::grantRewards($websoccer, $db, (int) ($ref['referrer_user_id'] ?? 0), $referredUserId, (int) ($ref['id'] ?? 0));

		$db->queryUpdate(array(
			'status' => 'rewarded',
			'rewarded_at' => (string) getNowAsTimestamp(),
		), self::T_REFERRAL, 'id = %d', (int) ($ref['id'] ?? 0));
	}

	private static function userMeetsQualificationCriteria(DbConnection $db, $userId) {
		$userId = (int) $userId;
		$minActivity = max(1, (int) getConfig('manager_referral_qualify_min_activity', 3));
		$requiresClub = (int) getConfig('manager_referral_qualify_requires_club', 1) === 1;

		if ($requiresClub) {
			$clubRes = $db->querySelect('id', 'verein', 'user_id = %d AND status = 1 AND nationalteam = \'0\'', $userId, 1);
			$club = $clubRes ? $clubRes->fetch_array() : null;
			if ($clubRes) {
				$clubRes->free();
			}
			if (!$club) {
				return false;
			}
		}

		if (!class_exists('ManagerActivityService')) {
			return $requiresClub;
		}
		ManagerActivityService::ensureSchema($db);
		$actRes = $db->querySelect('COALESCE(SUM(points_awarded),0) AS s', ManagerActivityService::T_EVENT, 'user_id = %d', $userId);
		$act = $actRes ? $actRes->fetch_array() : null;
		if ($actRes) {
			$actRes->free();
		}
		return (int) ($act['s'] ?? 0) >= $minActivity;
	}

	private static function grantRewards(WebSoccer $websoccer, DbConnection $db, $referrerId, $referredId, $referralId) {
		$referrerPremium = (int) getConfig('manager_referral_reward_referrer_premium', 5);
		$referredPremium = (int) getConfig('manager_referral_reward_referred_premium', 3);
		$referrerActivity = (int) getConfig('manager_referral_reward_referrer_activity', 5);

		if ($referrerPremium > 0 && class_exists('PremiumDataService') && (int) getConfig('premium_enabled', 0) === 1) {
			PremiumDataService::creditAmount($websoccer, $db, $referrerId, $referrerPremium, 'manager_referral_reward_referrer', $referralId);
			PremiumDataService::creditAmount($websoccer, $db, $referredId, $referredPremium, 'manager_referral_reward_referred', $referralId);
		}

		if ($referrerActivity > 0 && class_exists('ManagerActivityService') && ManagerActivityService::isEnabled()) {
			ManagerActivityService::awardReferralBonus($websoccer, $db, $referrerId, $referrerActivity, $referralId);
		}

		if (class_exists('NotificationsDataService')) {
			NotificationsDataService::createNotification(
				$websoccer,
				$db,
				$referrerId,
				'manager_referral_notify_referrer',
				null,
				null,
				'managerworld',
				'mw_tab=referral'
			);
		}
	}

	private static function resolveReferrerUserId(DbConnection $db, $refCode) {
		self::ensureSchema($db);
		$refCode = strtoupper($refCode);
		if (ctype_digit($refCode)) {
			$uid = (int) $refCode;
			$res = $db->querySelect('id', 'user', 'id = %d AND status = 1', $uid, 1);
			$row = $res ? $res->fetch_array() : null;
			if ($res) {
				$res->free();
			}
			return $row ? (int) ($row['id'] ?? 0) : 0;
		}
		$res = $db->querySelect('user_id', self::T_CODE, 'code = \'%s\'', $refCode, 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		if ($row) {
			return (int) ($row['user_id'] ?? 0);
		}
		$res = $db->querySelect('user_id', self::T_CODE, 'code = \'%s\'', strtolower($refCode), 1);
		$row = $res ? $res->fetch_array() : null;
		if ($res) {
			$res->free();
		}
		return $row ? (int) ($row['user_id'] ?? 0) : 0;
	}

	private static function generateUniqueCode(DbConnection $db, $userId) {
		$base = strtoupper(substr(md5($userId . '|' . getConfig('projectname', 'ows')), 0, 6));
		$code = $base;
		$try = 0;
		while ($try < 20) {
			$res = $db->querySelect('user_id', self::T_CODE, 'code = \'%s\'', $code, 1);
			$row = $res ? $res->fetch_array() : null;
			if ($res) {
				$res->free();
			}
			if (!$row) {
				return $code;
			}
			$code = $base . substr((string) mt_rand(100, 999), 0, 3);
			$try++;
		}
		return $base . (string) mt_rand(1000, 9999);
	}
}
