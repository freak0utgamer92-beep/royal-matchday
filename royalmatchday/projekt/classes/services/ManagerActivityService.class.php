<?php

/**
 * Manager activity tracking, weekly tiers and payouts (Phase 1).
 */
class ManagerActivityService {
        const T_EVENT = 'manager_activity_event';
        const T_DAY = 'manager_activity_day';
        const T_PAYOUT = 'manager_activity_payout';

        const CATEGORY_ENGAGEMENT = 'engagement';
        const CATEGORY_GAMEPLAY = 'gameplay';
        const CATEGORY_TRANSFER = 'transfer';
        const CATEGORY_COMMUNITY = 'community';

        private static $_schemaEnsured = false;

        public static function isEnabled() {
                return (int) getConfig('manager_activity_enabled', 1) === 1;
        }

        public static function ensureSchema(DbConnection $db) {

        	if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
                if (self::$_schemaEnsured || !$db || !isset($db->connection)) {
                        return;
                }
                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_EVENT . "` (
                                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                                `user_id` INT(10) UNSIGNED NOT NULL,
                                `event_type` VARCHAR(32) NOT NULL,
                                `event_key` VARCHAR(120) NOT NULL,
                                `category` VARCHAR(24) NOT NULL DEFAULT '',
                                `base_points` SMALLINT(6) NOT NULL DEFAULT 0,
                                `quality_factor` DECIMAL(4,2) NOT NULL DEFAULT 1.00,
                                `points_awarded` SMALLINT(6) NOT NULL DEFAULT 0,
                                `context_json` VARCHAR(500) DEFAULT NULL,
                                `created_at` INT(10) UNSIGNED NOT NULL,
                                PRIMARY KEY (`id`),
                                UNIQUE KEY `uniq_event` (`user_id`,`event_type`,`event_key`),
                                KEY `idx_user_created` (`user_id`,`created_at`),
                                KEY `idx_type_created` (`event_type`,`created_at`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );
                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_DAY . "` (
                                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                                `user_id` INT(10) UNSIGNED NOT NULL,
                                `day_ymd` CHAR(8) NOT NULL,
                                `points_total` SMALLINT(6) NOT NULL DEFAULT 0,
                                `events_count` SMALLINT(6) NOT NULL DEFAULT 0,
                                `categories_json` VARCHAR(200) DEFAULT NULL,
                                `updated_at` INT(10) UNSIGNED NOT NULL,
                                PRIMARY KEY (`id`),
                                UNIQUE KEY `uniq_user_day` (`user_id`,`day_ymd`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );
                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_PAYOUT . "` (
                                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                                `user_id` INT(10) UNSIGNED NOT NULL,
                                `week_key` VARCHAR(12) NOT NULL,
                                `tier` VARCHAR(12) NOT NULL,
                                `points_total` SMALLINT(6) NOT NULL DEFAULT 0,
                                `amount_paid` INT(11) NOT NULL DEFAULT 0,
                                `team_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                                `created_at` INT(10) UNSIGNED NOT NULL,
                                PRIMARY KEY (`id`),
                                UNIQUE KEY `uniq_user_week` (`user_id`,`week_key`),
                                KEY `idx_week` (`week_key`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );
                self::$_schemaEnsured = true;
        }

        /**
         * @return bool true if points were awarded
         */
        public static function record(WebSoccer $websoccer, DbConnection $db, $userId, $eventType, array $context = array()) {
                if (!self::isEnabled()) {
                        return false;
                }
                $userId = (int) $userId;
                if ($userId < 1) {
                        return false;
                }
                self::ensureSchema($db);

                $eventType = self::normalizeEventType($eventType);
                if ($eventType === '') {
                        return false;
                }
                if (!self::isEventTypeEnabled($eventType)) {
                        return false;
                }

                $now = (int) getNowAsTimestamp();
                $dayYmd = date('Ymd', $now);
                $eventKey = self::buildEventKey($eventType, $dayYmd, $context);
                if ($eventKey === '') {
                        return false;
                }

                if (self::hasEvent($db, $userId, $eventType, $eventKey)) {
                        return false;
                }

                $dailyCount = self::countEventsForUserDayType($db, $userId, $dayYmd, $eventType);
                $maxDaily = self::getMaxDailyForType($eventType);
                if ($maxDaily > 0 && $dailyCount >= $maxDaily) {
                        return false;
                }

                $quality = self::evaluateQuality($eventType, $context);
                if ($quality <= 0) {
                        return false;
                }

                $basePoints = self::getBasePointsForType($eventType);
                $points = (int) max(0, round($basePoints * $quality));
                if ($points < 1) {
                        return false;
                }

                $category = self::getCategoryForType($eventType);
                $contextJson = self::encodeContext($context);

                try {
                        $db->queryInsert(array(
                                'user_id' => (string) $userId,
                                'event_type' => $eventType,
                                'event_key' => $eventKey,
                                'category' => $category,
                                'base_points' => (string) $basePoints,
                                'quality_factor' => (string) number_format($quality, 2, '.', ''),
                                'points_awarded' => (string) $points,
                                'context_json' => $contextJson,
                                'created_at' => (string) $now,
                        ), self::T_EVENT);
                } catch (Exception $e) {
                        return false;
                }

                self::addDayPoints($db, $userId, $dayYmd, $points, $category, $now);
                if (class_exists('ManagerReferralService')) {
                        ManagerReferralService::tryQualifyReferral($websoccer, $db, $userId);
                }
                if (class_exists('ManagerMissionService')) {
                        ManagerMissionService::onActivityRecorded($websoccer, $db, $userId, $eventType);
                }
                // Geld gibt es nicht mehr für das bloße Öffnen einer Seite. Der
                // Tages-/Serienbonus wird erst durch eine echte Aktivität ausgelöst.
                if ($eventType !== 'login' && class_exists('ManagerDailyBonusService')) {
                        $bonus = ManagerDailyBonusService::processOnMeaningfulActivity($websoccer, $db, $userId);
                        if (!empty($bonus['messages'])) {
                                foreach ($bonus['messages'] as $msgKey) {
                                        $websoccer->addFrontMessage(new FrontMessage(
                                                MESSAGE_TYPE_SUCCESS,
                                                getMessage('manager_daily_bonus_title'),
                                                getMessage($msgKey)
                                        ));
                                }
                        }
                }
                return true;
        }

        public static function recordByUsername(WebSoccer $websoccer, DbConnection $db, $username, $eventType, array $context = array()) {
                $username = trim((string) $username);
                if ($username === '') {
                        return false;
                }
                $userId = UsersDataService::getUserIdByNick($websoccer, $db, $username);
                if ($userId < 1) {
                        return false;
                }
                return self::record($websoccer, $db, $userId, $eventType, $context);
        }

        public static function recordDailyLogin(WebSoccer $websoccer, DbConnection $db, $userId) {
				$result = self::record($websoccer, $db, $userId, 'login', array());
				if (class_exists('ManagerEconomyService') && ManagerEconomyService::isEnabled()) {
					ManagerEconomyService::rewardDailyLogin($db, (int) $userId);
				}
				return $result;
        }

        /**
         * One-time referral bonus (bypasses daily limits).
         */
        public static function awardReferralBonus(WebSoccer $websoccer, DbConnection $db, $userId, $points, $referralId) {
                if (!self::isEnabled()) {
                        return false;
                }
                $userId = (int) $userId;
                $points = (int) $points;
                if ($userId < 1 || $points < 1) {
                        return false;
                }
                self::ensureSchema($db);
                $now = (int) getNowAsTimestamp();
                $dayYmd = date('Ymd', $now);
                $eventKey = 'refbonus_' . (int) $referralId;
                if (self::hasEvent($db, $userId, 'referral_bonus', $eventKey)) {
                        return false;
                }
                try {
                        $db->queryInsert(array(
                                'user_id' => (string) $userId,
                                'event_type' => 'referral_bonus',
                                'event_key' => $eventKey,
                                'category' => self::CATEGORY_COMMUNITY,
                                'base_points' => (string) $points,
                                'quality_factor' => '1.00',
                                'points_awarded' => (string) $points,
                                'context_json' => json_encode(array('referral_id' => (int) $referralId)),
                                'created_at' => (string) $now,
                        ), self::T_EVENT);
                } catch (Exception $e) {
                        return false;
                }
                self::addDayPoints($db, $userId, $dayYmd, $points, self::CATEGORY_COMMUNITY, $now);
                return true;
        }

        public static function getWeekKey($timestamp = null) {
                $ts = ($timestamp === null) ? (int) getNowAsTimestamp() : (int) $timestamp;
                return date('o-\WW', $ts);
        }

        public static function getWeekRangeForKey($weekKey) {
                $weekKey = trim((string) $weekKey);
                if (!preg_match('/^(\d{4})-W(\d{2})$/', $weekKey, $m)) {
                        $weekKey = self::getWeekKey();
                        preg_match('/^(\d{4})-W(\d{2})$/', $weekKey, $m);
                }
                $year = (int) $m[1];
                $week = (int) $m[2];
                $dt = new DateTime();
                $dt->setISODate($year, $week, 1);
                $dt->setTime(0, 0, 0);
                $start = (int) $dt->getTimestamp();
                $dt->modify('+6 days');
                $dt->setTime(23, 59, 59);
                $end = (int) $dt->getTimestamp();
                return array('start' => $start, 'end' => $end, 'key' => sprintf('%04d-W%02d', $year, $week));
        }

        public static function getWeeklySummary(DbConnection $db, $userId, $weekKey = null) {
                $userId = (int) $userId;
                if ($userId < 1) {
                        return self::emptyWeeklySummary();
                }
                self::ensureSchema($db);
                if ($weekKey === null || $weekKey === '') {
                        $weekKey = self::getWeekKey();
                }
                $range = self::getWeekRangeForKey($weekKey);
                $points = 0;
                $categories = array();
                $eventsByType = array();

                $from = (int) $range['start'];
                $to = (int) $range['end'];
                $res = $db->querySelect(
                        'event_type, category, points_awarded',
                        self::T_EVENT,
                        'user_id = %d AND created_at >= %d AND created_at <= %d',
                        array($userId, $from, $to)
                );
                while ($row = $res->fetch_array()) {
                        $p = (int) ($row['points_awarded'] ?? 0);
                        $points += $p;
                        $cat = (string) ($row['category'] ?? '');
                        if ($cat !== '') {
                                $categories[$cat] = true;
                        }
                        $type = (string) ($row['event_type'] ?? '');
                        if ($type !== '') {
                                if (!isset($eventsByType[$type])) {
                                        $eventsByType[$type] = 0;
                                }
                                $eventsByType[$type]++;
                        }
                }
                $res->free();

                $tier = self::resolveTier($points, count($categories));
                return array(
                        'week_key' => $range['key'],
                        'points' => $points,
                        'category_count' => count($categories),
                        'categories' => array_keys($categories),
                        'events_by_type' => $eventsByType,
                        'tier' => $tier,
                        'tier_reward' => self::getRewardForTier($tier),
                        'bronze_threshold' => (int) getConfig('manager_activity_bronze_points', 5),
                        'silver_threshold' => (int) getConfig('manager_activity_silver_points', 15),
                        'gold_threshold' => (int) getConfig('manager_activity_gold_points', 25),
                        'min_categories' => (int) getConfig('manager_activity_weekly_min_categories', 3),
                );
        }

        public static function processWeeklyPayouts(WebSoccer $websoccer, DbConnection $db, $weekKey = null) {
                if (!self::isEnabled()) {
                        return array('paid' => 0, 'skipped' => 0, 'week_key' => '');
                }
                self::ensureSchema($db);

                if ($weekKey === null || $weekKey === '') {
                        $weekKey = self::getWeekKey((int) getNowAsTimestamp() - 7 * 86400);
                }
                $range = self::getWeekRangeForKey($weekKey);
                $paid = 0;
                $skipped = 0;

                $res = $db->querySelect(
                        'DISTINCT user_id',
                        self::T_EVENT,
                        'created_at >= %d AND created_at <= %d',
                        array((int) $range['start'], (int) $range['end'])
                );
                $userIds = array();
                while ($row = $res->fetch_array()) {
                        $userIds[] = (int) ($row['user_id'] ?? 0);
                }
                $res->free();

                foreach ($userIds as $userId) {
                        if ($userId < 1) {
                                continue;
                        }
                        if (self::hasPayoutForWeek($db, $userId, $range['key'])) {
                                $skipped++;
                                continue;
                        }
                        $summary = self::getWeeklySummary($db, $userId, $range['key']);
                        $tier = (string) ($summary['tier'] ?? '');
                        $amount = (int) ($summary['tier_reward'] ?? 0);
                        if ($tier === '' || $amount < 1) {
                                $skipped++;
                                continue;
                        }
                        $clubId = self::resolvePrimaryClubId($websoccer, $db, $userId);
                        if ($clubId < 1) {
                                $skipped++;
                                continue;
                        }
                        $subject = 'manager_activity_payout_' . $tier;
                        $sender = 'Managerbonus';
                        try {
                                BankAccountDataService::creditAmount($websoccer, $db, $clubId, $amount, $subject, $sender);
                        } catch (Exception $e) {
                                $skipped++;
                                continue;
                        }
                        $db->queryInsert(array(
                                'user_id' => (string) $userId,
                                'week_key' => $range['key'],
                                'tier' => $tier,
                                'points_total' => (string) (int) ($summary['points'] ?? 0),
                                'amount_paid' => (string) $amount,
                                'team_id' => (string) $clubId,
                                'created_at' => (string) (int) getNowAsTimestamp(),
                        ), self::T_PAYOUT);
                        $paid++;
                }

                return array('paid' => $paid, 'skipped' => $skipped, 'week_key' => $range['key']);
        }

        private static function emptyWeeklySummary() {
                return array(
                        'week_key' => self::getWeekKey(),
                        'points' => 0,
                        'category_count' => 0,
                        'categories' => array(),
                        'events_by_type' => array(),
                        'tier' => '',
                        'tier_reward' => 0,
                        'bronze_threshold' => (int) getConfig('manager_activity_bronze_points', 5),
                        'silver_threshold' => (int) getConfig('manager_activity_silver_points', 15),
                        'gold_threshold' => (int) getConfig('manager_activity_gold_points', 25),
                        'min_categories' => (int) getConfig('manager_activity_weekly_min_categories', 3),
                );
        }

        private static function resolveTier($points, $categoryCount) {
                $points = (int) $points;
                $bronze = (int) getConfig('manager_activity_bronze_points', 5);
                $silver = (int) getConfig('manager_activity_silver_points', 15);
                $gold = (int) getConfig('manager_activity_gold_points', 25);
                $minCats = max(1, (int) getConfig('manager_activity_weekly_min_categories', 3));

                if ($points < $bronze) {
                        return '';
                }
                if ($points >= $gold && $categoryCount >= $minCats) {
                        return 'gold';
                }
                if ($points >= $silver && $categoryCount >= $minCats) {
                        return 'silver';
                }
                return 'bronze';
        }

        private static function getRewardForTier($tier) {
                switch ((string) $tier) {
                        case 'gold':
                                return (int) getConfig('manager_activity_gold_reward', 500000);
                        case 'silver':
                                return (int) getConfig('manager_activity_silver_reward', 250000);
                        case 'bronze':
                                return (int) getConfig('manager_activity_bronze_reward', 100000);
                        default:
                                return 0;
                }
        }

        public static function resolvePrimaryClubId(WebSoccer $websoccer, DbConnection $db, $userId) {
                $userId = (int) $userId;
                if (class_exists('ManagerMainClubService')) {
                        $legacyClub = ManagerMainClubService::getLegacyClubId($db, $userId);
                        if ($legacyClub > 0) {
                                return $legacyClub;
                        }
                        if (ManagerMainClubService::isEnabled()) {
                                return 0;
                        }
                }
                $res = $db->querySelect('id', 'verein', 'user_id = %d AND status = 1 AND nationalteam = \'0\' ORDER BY id ASC', $userId, 1);
                $row = $res ? $res->fetch_array() : null;
                if ($res && method_exists($res, 'free')) {
                        $res->free();
                }
                return $row ? (int) ($row['id'] ?? 0) : 0;
        }

        private static function hasPayoutForWeek(DbConnection $db, $userId, $weekKey) {
                $res = $db->querySelect('id', self::T_PAYOUT, 'user_id = %d AND week_key = \'%s\'', array((int) $userId, $weekKey), 1);
                $row = $res ? $res->fetch_array() : null;
                if ($res && method_exists($res, 'free')) {
                        $res->free();
                }
                return (bool) $row;
        }

        private static function hasEvent(DbConnection $db, $userId, $eventType, $eventKey) {
                $res = $db->querySelect('id', self::T_EVENT, 'user_id = %d AND event_type = \'%s\' AND event_key = \'%s\'',
                        array((int) $userId, $eventType, $eventKey), 1);
                $row = $res ? $res->fetch_array() : null;
                if ($res && method_exists($res, 'free')) {
                        $res->free();
                }
                return (bool) $row;
        }

        private static function countEventsForUserDayType(DbConnection $db, $userId, $dayYmd, $eventType) {
                $start = (int) strtotime($dayYmd . ' 00:00:00');
                $end = (int) strtotime($dayYmd . ' 23:59:59');
                $res = $db->querySelect('COUNT(*) AS c', self::T_EVENT,
                        'user_id = %d AND event_type = \'%s\' AND created_at >= %d AND created_at <= %d',
                        array((int) $userId, $eventType, $start, $end));
                $row = $res ? $res->fetch_array() : null;
                if ($res && method_exists($res, 'free')) {
                        $res->free();
                }
                return (int) ($row['c'] ?? 0);
        }

        private static function addDayPoints(DbConnection $db, $userId, $dayYmd, $points, $category, $now) {
                $res = $db->querySelect('id, points_total, events_count, categories_json', self::T_DAY,
                        'user_id = %d AND day_ymd = \'%s\'', array((int) $userId, $dayYmd), 1);
                $row = $res ? $res->fetch_array() : null;
                if ($res && method_exists($res, 'free')) {
                        $res->free();
                }
                $cats = array();
                if ($row && !empty($row['categories_json'])) {
                        $decoded = json_decode((string) $row['categories_json'], true);
                        if (is_array($decoded)) {
                                $cats = $decoded;
                        }
                }
                if ($category !== '') {
                        $cats[$category] = true;
                }
                $catList = array_keys($cats);
                if ($row) {
                        $db->queryUpdate(array(
                                'points_total' => (string) ((int) ($row['points_total'] ?? 0) + (int) $points),
                                'events_count' => (string) ((int) ($row['events_count'] ?? 0) + 1),
                                'categories_json' => json_encode($catList),
                                'updated_at' => (string) $now,
                        ), self::T_DAY, 'id = %d', (int) ($row['id'] ?? 0));
                } else {
                        $db->queryInsert(array(
                                'user_id' => (string) (int) $userId,
                                'day_ymd' => (string) $dayYmd,
                                'points_total' => (string) (int) $points,
                                'events_count' => '1',
                                'categories_json' => json_encode($catList),
                                'updated_at' => (string) $now,
                        ), self::T_DAY);
                }
        }

        private static function normalizeEventType($type) {
                $type = strtolower(trim((string) $type));
                $allowed = array(
                        'login', 'formation', 'transfer_offer', 'transfer_accept', 'transfer_decline',
                        'training', 'live_change', 'shoutbox_post', 'message_send',
                        'forum_thread', 'forum_reply', 'forum_reaction', 'referral_bonus',
                );
                return in_array($type, $allowed, true) ? $type : '';
        }

        private static function isEventTypeEnabled($eventType) {
                return (int) getConfig('manager_activity_enable_' . $eventType, 1) === 1;
        }

        private static function getCategoryForType($eventType) {
                switch ($eventType) {
                        case 'login':
                                return self::CATEGORY_ENGAGEMENT;
                        case 'formation':
                        case 'training':
                        case 'live_change':
                                return self::CATEGORY_GAMEPLAY;
                        case 'transfer_offer':
                        case 'transfer_accept':
                        case 'transfer_decline':
                                return self::CATEGORY_TRANSFER;
                        case 'shoutbox_post':
                        case 'message_send':
                        case 'forum_thread':
                        case 'forum_reply':
                        case 'forum_reaction':
                                return self::CATEGORY_COMMUNITY;
                        default:
                                return self::CATEGORY_ENGAGEMENT;
                }
        }

        private static function getBasePointsForType($eventType) {
                if ($eventType === 'login') {
                        return 0;
                }
                $key = 'manager_activity_points_' . $eventType;
                $defaults = array(
                        'login' => 0,
                        'formation' => 3,
                        'transfer_offer' => 2,
                        'transfer_accept' => 4,
                        'transfer_decline' => 2,
                        'training' => 2,
                        'live_change' => 5,
                        'shoutbox_post' => 1,
                        'message_send' => 2,
                        'forum_thread' => 2,
                        'forum_reply' => 3,
                        'forum_reaction' => 1,
                );
                $default = isset($defaults[$eventType]) ? (int) $defaults[$eventType] : 1;
                return (int) getConfig($key, $default);
        }

        private static function getMaxDailyForType($eventType) {
                $key = 'manager_activity_max_daily_' . $eventType;
                $defaults = array(
                        'login' => 1,
                        'formation' => 2,
                        'transfer_offer' => 3,
                        'transfer_accept' => 5,
                        'transfer_decline' => 5,
                        'training' => 2,
                        'live_change' => 3,
                        'shoutbox_post' => 3,
                        'message_send' => 5,
                        'forum_thread' => 2,
                        'forum_reply' => 3,
                        'forum_reaction' => 2,
                );
                $default = isset($defaults[$eventType]) ? (int) $defaults[$eventType] : 5;
                return (int) getConfig($key, $default);
        }

        private static function evaluateQuality($eventType, array $context) {
                switch ($eventType) {
                        case 'message_send':
                                $len = (int) ($context['text_length'] ?? 0);
                                if ($len < 10) {
                                        return 0;
                                }
                                return ($len >= 30) ? 1.0 : 0.5;
                        case 'shoutbox_post':
                                $len = (int) ($context['text_length'] ?? 0);
                                return ($len >= 2) ? 1.0 : 0;
                        case 'transfer_offer':
                                $amount = (int) ($context['amount'] ?? 0);
                                return ($amount > 0 || !empty($context['has_exchange'])) ? 1.0 : 0.4;
                        case 'forum_reply':
                        case 'forum_thread':
                                $len = (int) ($context['text_length'] ?? 0);
                                if ($len < 15) {
                                        return 0;
                                }
                                return ($len >= 40) ? 1.0 : 0.6;
                        case 'forum_reaction':
                                return 1.0;
                        case 'formation':
                                if (!empty($context['has_eleven'])) {
                                        return 1.0;
                                }
                                return 0.3;
                        case 'live_change':
                                $minute = (int) ($context['minute'] ?? 0);
                                if ($minute > 0 && $minute < 5 && empty($context['substitution'])) {
                                        return 0.25;
                                }
                                return 1.0;
                        default:
                                return 1.0;
                }
        }

        private static function buildEventKey($eventType, $dayYmd, array $context) {
                switch ($eventType) {
                        case 'login':
                                return $dayYmd;
                        case 'formation':
                                $matchId = (int) ($context['match_id'] ?? 0);
                                $teamId = (int) ($context['team_id'] ?? 0);
                                return $dayYmd . ':' . $teamId . ':' . $matchId;
                        case 'transfer_offer':
                        case 'transfer_accept':
                        case 'transfer_decline':
                                $offerId = (int) ($context['offer_id'] ?? 0);
                                if ($offerId > 0) {
                                        return (string) $offerId;
                                }
                                return $dayYmd . ':' . substr(md5(json_encode($context)), 0, 12);
                        case 'training':
                                $unitId = (int) ($context['unit_id'] ?? 0);
                                return $unitId > 0 ? (string) $unitId : ($dayYmd . ':t' . (int) ($context['team_id'] ?? 0));
                        case 'live_change':
                                $matchId = (int) ($context['match_id'] ?? 0);
                                $minute = (int) ($context['minute'] ?? 0);
                                return $matchId . ':' . $minute . ':' . substr(md5(json_encode($context)), 0, 8);
                        case 'shoutbox_post':
                                $msgId = (int) ($context['message_id'] ?? 0);
                                if ($msgId > 0) {
                                        return (string) $msgId;
                                }
                                return $dayYmd . ':' . (int) ($context['slot'] ?? 0);
                        case 'message_send':
                                return $dayYmd . ':' . substr(md5((string) ($context['recipient_id'] ?? 0) . ':' . (int) ($context['text_length'] ?? 0)), 0, 10);
                        case 'forum_thread':
                        case 'forum_reply':
                        case 'forum_reaction':
                                $postId = (int) ($context['post_id'] ?? 0);
                                return $postId > 0 ? (string) $postId : ($dayYmd . ':' . substr(md5(json_encode($context)), 0, 12));
                        default:
                                return $dayYmd . ':' . substr(md5($eventType . json_encode($context)), 0, 12);
                }
        }

        private static function encodeContext(array $context) {
                if (!count($context)) {
                        return null;
                }
                $json = json_encode($context);
                if (strlen($json) > 480) {
                        $json = substr($json, 0, 480);
                }
                return $json;
        }

        public static function getRecentEvents(DbConnection $db, $userId, $limit = 20) {
                $userId = (int) $userId;
                self::ensureSchema($db);
                $limit = max(1, min(50, (int) $limit));
                $rows = array();
                $res = $db->querySelect(
                        'event_type, points_awarded, quality_factor, created_at',
                        self::T_EVENT,
                        'user_id = %d ORDER BY id DESC',
                        $userId,
                        $limit
                );
                while ($row = $res->fetch_array()) {
                        $rows[] = $row;
                }
                $res->free();
                return $rows;
        }
}
