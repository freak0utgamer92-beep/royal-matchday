<?php
class TeamTrainingBoostDataService {

        const T_STATE = 'team_training_boost_state';
        const T_DAYLOG = 'team_training_boost_daylog';
        const T_FEEDBACK = 'team_training_boost_feedback';
        const T_AUTO = 'team_training_auto_plan';

        /** Freshness bonus applied immediately when a Pause slot is set */
        const PAUSE_FRESHNESS_BONUS = 1;

        const MAX_WEEK_FITNESS_DELTA = 8;
        const MIN_WEEK_FITNESS_DELTA = -8;
        const MAX_WEEK_FRESHNESS_DELTA = 10;
        const MIN_WEEK_FRESHNESS_DELTA = -10;
        const MAX_WEEK_INJURY_RISK = 18;

        /** @var bool */
        private static $_schemaEnsured = false;

        public static function ensureSchema(DbConnection $db) {

        	if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
                if (class_exists('DatabaseMigrationService')
                                && DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) return;
                if (self::$_schemaEnsured) return;

                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_STATE . "` (
                                `team_id` INT(10) UNSIGNED NOT NULL,
                                `apply_match_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                                `off_points` SMALLINT(5) NOT NULL DEFAULT 0,
                                `def_points` SMALLINT(5) NOT NULL DEFAULT 0,
                                `mid_points` SMALLINT(5) NOT NULL DEFAULT 0,
                                `standards_points` SMALLINT(5) NOT NULL DEFAULT 0,
                                `fitness_delta` SMALLINT(5) NOT NULL DEFAULT 0,
                                `freshness_delta` SMALLINT(5) NOT NULL DEFAULT 0,
                                `injury_risk_pct` SMALLINT(5) NOT NULL DEFAULT 0,
                                `updated_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                                PRIMARY KEY (`team_id`),
                                KEY `idx_apply_match` (`apply_match_id`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );
                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_DAYLOG . "` (
                                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                                `team_id` INT(10) UNSIGNED NOT NULL,
                                `apply_match_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                                `day_stamp` INT(8) UNSIGNED NOT NULL,
                                `unit_type` VARCHAR(16) NOT NULL DEFAULT '',
                                `slot_no` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
                                `created_at` INT(10) UNSIGNED NOT NULL,
                                PRIMARY KEY (`id`),
                                KEY `idx_team_day` (`team_id`,`day_stamp`),
                                KEY `idx_team_match` (`team_id`,`apply_match_id`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );
                if (!self::columnExists($db, self::T_DAYLOG, 'slot_no')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_DAYLOG . "` ADD COLUMN `slot_no` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0");
                }
                @$db->connection->query("ALTER TABLE `" . self::T_DAYLOG . "` MODIFY `unit_type` VARCHAR(32) NOT NULL DEFAULT ''");
                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_FEEDBACK . "` (
                                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                                `team_id` INT(10) UNSIGNED NOT NULL,
                                `match_id` INT(10) UNSIGNED NOT NULL,
                                `created_at` INT(10) UNSIGNED NOT NULL,
                                `attack_bonus` DECIMAL(6,2) NOT NULL DEFAULT 0,
                                `defense_bonus` DECIMAL(6,2) NOT NULL DEFAULT 0,
                                `tactics_bonus` DECIMAL(6,2) NOT NULL DEFAULT 0,
                                `total_bonus` DECIMAL(6,2) NOT NULL DEFAULT 0,
                                `fitness_delta` SMALLINT(5) NOT NULL DEFAULT 0,
                                `freshness_delta` SMALLINT(5) NOT NULL DEFAULT 0,
                                `injury_risk_pct` SMALLINT(5) NOT NULL DEFAULT 0,
                                PRIMARY KEY (`id`),
                                KEY `idx_team_created` (`team_id`,`created_at`),
                                KEY `idx_match` (`match_id`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );
                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_AUTO . "` (
                                `team_id` INT(10) UNSIGNED NOT NULL,
                                `enabled` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
                                `updated_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                                PRIMARY KEY (`team_id`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );
                @$db->connection->query(
                        "UPDATE `" . self::T_STATE . "`
                         SET `fitness_delta` = LEAST(" . self::MAX_WEEK_FITNESS_DELTA . ", GREATEST(" . self::MIN_WEEK_FITNESS_DELTA . ", `fitness_delta`)),
                             `freshness_delta` = LEAST(" . self::MAX_WEEK_FRESHNESS_DELTA . ", GREATEST(" . self::MIN_WEEK_FRESHNESS_DELTA . ", `freshness_delta`)),
                             `injury_risk_pct` = LEAST(" . self::MAX_WEEK_INJURY_RISK . ", GREATEST(0, `injury_risk_pct`)),
                             `standards_points` = LEAST(12, GREATEST(0, `standards_points`))"
                );
                self::$_schemaEnsured = true;
        }

        private static function columnExists(DbConnection $db, $table, $column) {
                $table = (string) $table;
                $column = (string) $column;
                $safeTable = $db->connection->real_escape_string($table);
                $safeColumn = $db->connection->real_escape_string($column);
                $res = @$db->connection->query("SHOW COLUMNS FROM `" . $safeTable . "` LIKE '" . $safeColumn . "'");
                if (!$res) {
                        return false;
                }
                $exists = ($res->num_rows > 0);
                $res->free();
                return $exists;
        }

        private static function tableExists(DbConnection $db, $table) {
                $safeTable = $db->connection->real_escape_string((string) $table);
                $res = @$db->connection->query("SHOW TABLES LIKE '" . $safeTable . "'");
                if (!$res) {
                        return false;
                }
                $exists = ($res->num_rows > 0);
                $res->free();
                return $exists;
        }

        public static function isEnabled() {
                return ((int) getConfig('team_training_enabled', 1) === 1);
        }

        public static function isAutoPlannerEnabled(DbConnection $db, $teamId) {
                self::ensureSchema($db);
                if (!self::tableExists($db, self::T_AUTO)) {
                        return false;
                }
                $res = $db->querySelect('enabled', self::T_AUTO, 'team_id = %d', (int) $teamId, 1);
                $row = $res->fetch_array();
                $res->free();
                return $row ? ((int) ($row['enabled'] ?? 0) === 1) : false;
        }

        public static function setAutoPlannerEnabled(DbConnection $db, $teamId, $enabled) {
                self::ensureSchema($db);
                if (!self::tableExists($db, self::T_AUTO)) {
                        return;
                }
                $teamId = (int) $teamId;
                $enabled = $enabled ? 1 : 0;
                $res = $db->querySelect('team_id', self::T_AUTO, 'team_id = %d', $teamId, 1);
                $row = $res->fetch_array();
                $res->free();
                $values = array(
                        'enabled' => (string) $enabled,
                        'updated_at' => (string) getNowAsTimestamp(),
                );
                if ($row) {
                        $db->queryUpdate($values, self::T_AUTO, 'team_id = %d', $teamId);
                } else {
                        $values['team_id'] = (string) $teamId;
                        $db->queryInsert($values, self::T_AUTO);
                }
        }

        public static function maxBonusPct() {
                return (int) self::maxStrengthCap();
        }

        public static function intensityInjuryRiskPct() {
                $base = max(0, min(40, (int) getConfig('team_training_overtraining_injury_risk_pct', 10)));
                return max(0, min(40, (int) round($base * self::getPresetMultiplier('overtraining_risk'))));
        }

        public static function maxStrengthCap() {
                $base = max(5, min(12, (int) getConfig('team_training_match_strength_cap', 8)));
                return max(5, min(14, (int) round($base * self::getPresetMultiplier('strength_cap'))));
        }

        public static function maxUnitsPerDay() {
                $base = max(1, min(5, (int) getConfig('team_training_max_units_per_day', 3)));
                $preset = self::getBalancePreset();
                if ($preset === 'conservative') {
                        return min($base, 2);
                }
                if ($preset === 'aggressive') {
                        return max($base, 4);
                }
                return $base;
        }

        private static function getBalancePreset() {
                $preset = strtolower(trim((string) getConfig('team_training_balance_preset', 'normal')));
                if ($preset !== 'conservative' && $preset !== 'aggressive') {
                        return 'normal';
                }
                return $preset;
        }

        private static function getPresetMultiplier($key) {
                $preset = self::getBalancePreset();
                if ($preset === 'conservative') {
                        if ($key === 'strength_cap') return 0.85;
                        if ($key === 'facility_bonus') return 0.8;
                        if ($key === 'standards_boost') return 0.8;
                        if ($key === 'overtraining_risk') return 0.8;
                        if ($key === 'overtraining_freshness') return 1.2;
                        return 1.0;
                }
                if ($preset === 'aggressive') {
                        if ($key === 'strength_cap') return 1.15;
                        if ($key === 'facility_bonus') return 1.2;
                        if ($key === 'standards_boost') return 1.25;
                        if ($key === 'overtraining_risk') return 1.25;
                        if ($key === 'overtraining_freshness') return 0.8;
                        return 1.0;
                }
                return 1.0;
        }

        private static function overtrainingFreshnessPenalty() {
                $base = max(0, (int) getConfig('team_training_overtraining_freshness_penalty', 5));
                return max(0, min(4, (int) round($base * self::getPresetMultiplier('overtraining_freshness'))));
        }

        private static function clampInt($value, $min, $max) {
                return max((int) $min, min((int) $max, (int) round((float) $value)));
        }

        private static function clampWeekFitness($value) {
                return self::clampInt($value, self::MIN_WEEK_FITNESS_DELTA, self::MAX_WEEK_FITNESS_DELTA);
        }

        private static function clampWeekFreshness($value) {
                return self::clampInt($value, self::MIN_WEEK_FRESHNESS_DELTA, self::MAX_WEEK_FRESHNESS_DELTA);
        }

        private static function clampWeekInjuryRisk($value) {
                return self::clampInt($value, 0, self::MAX_WEEK_INJURY_RISK);
        }

        public static function isTypeEnabled($type) {
                $type = strtolower(trim((string) $type));
                if ($type !== '' && strpos($type, 'prep_') === 0 && (int) getConfig('team_training_prep_variants_enabled', 1) !== 1) {
                        return false;
                }
                return ((int) getConfig('team_training_type_' . $type . '_enabled', 1) === 1);
        }

        public static function getTrainingTypeDefinitions() {
                return array(
                        'offense' => array('labelKey' => 'team_training_type_offense', 'off' => 3, 'def' => 0, 'mid' => 0, 'fit' => -1, 'fresh' => -1, 'inj' => 1, 'std' => 0, 'intensive' => true, 'matchday_allowed' => false),
                        'defense' => array('labelKey' => 'team_training_type_defense', 'off' => 0, 'def' => 3, 'mid' => 0, 'fit' => -1, 'fresh' => -1, 'inj' => 1, 'std' => 0, 'intensive' => true, 'matchday_allowed' => false),
                        'tactics' => array('labelKey' => 'team_training_type_tactics', 'off' => 0, 'def' => 0, 'mid' => 2, 'fit' => 0, 'fresh' => 0, 'inj' => 0, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'pressing' => array('labelKey' => 'team_training_type_pressing', 'off' => 1, 'def' => 1, 'mid' => 2, 'fit' => -2, 'fresh' => -1, 'inj' => 1, 'std' => 0, 'intensive' => true, 'matchday_allowed' => false),
                        'possession' => array('labelKey' => 'team_training_type_possession', 'off' => 1, 'def' => 0, 'mid' => 3, 'fit' => 0, 'fresh' => 0, 'inj' => 0, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'transition' => array('labelKey' => 'team_training_type_transition', 'off' => 2, 'def' => 1, 'mid' => 2, 'fit' => -1, 'fresh' => -1, 'inj' => 1, 'std' => 0, 'intensive' => true, 'matchday_allowed' => false),
                        'fitness' => array('labelKey' => 'team_training_type_fitness', 'off' => 0, 'def' => 0, 'mid' => 0, 'fit' => 3, 'fresh' => -2, 'inj' => 1, 'std' => 0, 'intensive' => true, 'matchday_allowed' => false),
                        'regeneration' => array('labelKey' => 'team_training_type_regeneration', 'off' => 0, 'def' => 0, 'mid' => 0, 'fit' => 1, 'fresh' => 2, 'inj' => -2, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'standards' => array('labelKey' => 'team_training_type_standards', 'off' => 0, 'def' => 0, 'mid' => 0, 'fit' => 0, 'fresh' => 0, 'inj' => 0, 'std' => 3, 'intensive' => false, 'matchday_allowed' => true),
                        'teamchemistry' => array('labelKey' => 'team_training_type_teamchemistry', 'off' => 0, 'def' => 0, 'mid' => 1, 'fit' => 0, 'fresh' => 1, 'inj' => -1, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'free' => array('labelKey' => 'team_training_type_free', 'off' => 1, 'def' => 1, 'mid' => 1, 'fit' => 0, 'fresh' => 0, 'inj' => 0, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'goalkeeper' => array('labelKey' => 'team_training_type_goalkeeper', 'off' => 0, 'def' => 2, 'mid' => 0, 'fit' => -1, 'fresh' => -1, 'inj' => 1, 'std' => 1, 'intensive' => true, 'matchday_allowed' => false),

                        'prep_warm' => array('labelKey' => 'team_training_type_prep_warm', 'off' => 0, 'def' => 0, 'mid' => 0, 'fit' => 1, 'fresh' => 1, 'inj' => 0, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'prep_scout' => array('labelKey' => 'team_training_type_prep_scout', 'off' => 0, 'def' => 2, 'mid' => 2, 'fit' => 0, 'fresh' => -1, 'inj' => 0, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'prep_tbreef' => array('labelKey' => 'team_training_type_prep_tbreef', 'off' => 0, 'def' => 0, 'mid' => 3, 'fit' => 0, 'fresh' => -1, 'inj' => 0, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'prep_plan' => array('labelKey' => 'team_training_type_prep_plan', 'off' => 0, 'def' => 0, 'mid' => 2, 'fit' => 0, 'fresh' => 0, 'inj' => 0, 'std' => 2, 'intensive' => false, 'matchday_allowed' => true),
                        'prep_talk' => array('labelKey' => 'team_training_type_prep_talk', 'off' => 0, 'def' => 0, 'mid' => 1, 'fit' => 0, 'fresh' => 1, 'inj' => 0, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'prep_moti' => array('labelKey' => 'team_training_type_prep_moti', 'off' => 0, 'def' => 0, 'mid' => 2, 'fit' => 0, 'fresh' => 1, 'inj' => 0, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'prep_focus' => array('labelKey' => 'team_training_type_prep_focus', 'off' => 0, 'def' => 1, 'mid' => 1, 'fit' => 0, 'fresh' => 1, 'inj' => 0, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'prep_offhi' => array('labelKey' => 'team_training_type_prep_offhi', 'off' => 5, 'def' => 0, 'mid' => 0, 'fit' => 0, 'fresh' => -4, 'inj' => 1, 'std' => 0, 'intensive' => true, 'matchday_allowed' => true),
                        'prep_offlo' => array('labelKey' => 'team_training_type_prep_offlo', 'off' => 2, 'def' => 0, 'mid' => 0, 'fit' => 0, 'fresh' => -1, 'inj' => 0, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                        'prep_match' => array('labelKey' => 'team_training_type_prep_match', 'off' => 0, 'def' => 0, 'mid' => 2, 'fit' => 0, 'fresh' => 1, 'inj' => 0, 'std' => 0, 'intensive' => false, 'matchday_allowed' => true),
                );
        }

        private static function isOfficialMatchType($type) {
                $type = strtolower(trim((string) $type));
                return ($type === 'league' || $type === 'cup' || $type === 'cl' || $type === 'el');
        }

        private static function isFriendlyMatchType($type) {
                $type = strtolower(trim((string) $type));
                return ($type === 'freundschaft' || $type === 'friendly');
        }

        private static function getNextEligibleMatch(DbConnection $db, $teamId, $nowTs) {
                $from = 'spiel AS M';
                $from .= ' INNER JOIN verein AS H ON H.id = M.home_verein';
                $from .= ' INNER JOIN verein AS G ON G.id = M.gast_verein';
                $where = "M.berechnet != '1' AND (M.datum > %d OR (M.datum <= %d AND (M.minutes IS NULL OR M.minutes = 0)))";
                $where .= " AND (H.id = %d OR G.id = %d) AND IFNULL(H.nationalteam,0) = 0 AND IFNULL(G.nationalteam,0) = 0";
                $where .= " AND M.spieltyp != 'Freundschaft' ORDER BY M.datum ASC";
                $cols = array();
                $cols['M.id'] = 'match_id';
                $cols['M.datum'] = 'match_date';
                $cols['M.spieltyp'] = 'db_type';
                $r = $db->querySelect($cols, $from, $where, array((int) $nowTs, (int) $nowTs, (int) $teamId, (int) $teamId), 1);
                $row = $r->fetch_array();
                $r->free();
                return $row ? $row : null;
        }

        public static function getNextEligibleMatchInfo(WebSoccer $websoccer, DbConnection $db, $teamId) {
                self::ensureSchema($db);
                $row = self::getNextEligibleMatch($db, (int) $teamId, (int) $websoccer->getNowAsTimestamp());
                if (!$row) {
                        return null;
                }
                $matchId = (int) ($row['match_id'] ?? 0);
                if ($matchId < 1) {
                        return null;
                }
                return MatchesDataService::getMatchById($websoccer, $db, $matchId, false, false);
        }

        public static function getTeamUiState(WebSoccer $websoccer, DbConnection $db, $teamId, $planWeekOffset = 0) {
                self::ensureSchema($db);
                $now = (int) $websoccer->getNowAsTimestamp();
                $planWeekOffset = max(0, min(3, (int) $planWeekOffset));
                $next = self::getNextEligibleMatchInfo($websoccer, $db, (int) $teamId);
                $selection = null;
                if ($next && isset($next['match_id'])) {
                        $selection = self::getSelection($db, (int) $teamId, (int) $next['match_id']);
                }
                if (!$selection) {
                        $selection = self::getCurrentSelection($db, (int) $teamId);
                }
                $campModifiers = null;
                if (class_exists('TrainingcampsDataService')) {
                        $campModifiers = TrainingcampsDataService::getActiveCampModifiersForTeam($websoccer, $db, (int) $teamId);
                }
                $stateRow = self::getOrCreateState($db, (int) $teamId);
                $bucketMatchId = (int) ($stateRow['apply_match_id'] ?? 0);
                return array(
                        'is_matchday' => self::isMatchDay($db, (int) $teamId, $now),
                        'next_match' => $next,
                        'selection' => $selection,
                        'max_units_per_day' => self::maxUnitsPerDay(),
                        'max_strength_cap' => self::maxStrengthCap(),
                        'type_defs' => self::getTrainingTypeDefinitions(),
                        'facility_training_bonus' => self::getBuildingBonusSum($db, (int) $teamId, 'effect_training'),
                        'facility_injury_bonus' => self::getBuildingBonusSum($db, (int) $teamId, 'effect_injury'),
                        'latest_feedback' => self::getLatestFeedback($db, (int) $teamId),
                        'week_plan' => self::getWeekPlan($db, (int) $teamId, (int) $now, $planWeekOffset, $bucketMatchId),
                        'camp_modifiers' => $campModifiers,
                        'plan_week_offset' => $planWeekOffset,
                        'slot_time_windows' => self::getSlotTimeWindows(),
                        'pause_freshness_bonus' => self::PAUSE_FRESHNESS_BONUS,
                        'veteran_training_bonus_pct' => (class_exists('TeamEffectsDataService') && TeamEffectsDataService::isEnabled())
                                ? TeamEffectsDataService::getActiveTrainingBonusPct($db, (int) $teamId)
                                : 0.0,
                );
        }

        /**
         * Scheduled units for one calendar week (Mon–Sun), optionally shifted by full weeks into the future.
         *
         * @param int $weekOffset 0 = current ISO week, 1..3 = later weeks (max. 4 weeks ahead including current)
         * @param int $applyMatchId bucket from team_training_boost_state (only rows for this preparation cycle)
         */
        private static function getWeekPlan(DbConnection $db, $teamId, $nowTs, $weekOffset = 0, $applyMatchId = 0) {
                $d = new DateTime();
                $d->setTimestamp((int) $nowTs);
                $weekday = (int) $d->format('N');
                $d->setTime(0, 0, 0);
                $d->modify('-' . ($weekday - 1) . ' days');
                $startTs = (int) $d->getTimestamp();
                $weekOffset = max(0, min(3, (int) $weekOffset));
                if ($weekOffset > 0) {
                        $startTs += $weekOffset * 7 * 86400;
                }
                return self::getPlanForDays($db, $teamId, $startTs, $applyMatchId);
        }

        public static function getDashboardPlan(DbConnection $db, $teamId, $startTs) {
                if (!self::isEnabled()) return array();
                $result = $db->querySelect('apply_match_id', self::T_STATE, 'team_id = %d', (int) $teamId, 1);
                $row = $result->fetch_array();
                $result->free();
                return self::getPlanForDays($db, $teamId, $startTs, (int) ($row['apply_match_id'] ?? 0));
        }

        private static function getPlanForDays(DbConnection $db, $teamId, $startTs, $applyMatchId) {
                $dayStamps = array();
                for ($i = 0; $i < 7; $i++) {
                        $dayStamps[] = (int) date('Ymd', strtotime('+' . $i . ' days', $startTs));
                }
                $cond = 'team_id = %d AND apply_match_id = %d AND day_stamp IN (%d,%d,%d,%d,%d,%d,%d)';
                $params = array((int) $teamId, (int) $applyMatchId, $dayStamps[0], $dayStamps[1], $dayStamps[2], $dayStamps[3], $dayStamps[4], $dayStamps[5], $dayStamps[6]);
                $res = $db->querySelect('*', self::T_DAYLOG, $cond, $params, 200);
                $plan = array();
                while ($row = $res->fetch_array()) {
                        $key = (int) ($row['day_stamp'] ?? 0) . '_' . (int) ($row['slot_no'] ?? 0);
                        $plan[$key] = (string) ($row['unit_type'] ?? '');
                }
                $res->free();
                return $plan;
        }

        public static function applyAssistantWeekPlan(WebSoccer $websoccer, DbConnection $db, $teamId, $weekOffset = 0, $overwrite = false) {
                self::ensureSchema($db);
                $teamId = (int) $teamId;
                $weekOffset = max(0, min(3, (int) $weekOffset));
                $state = self::getOrCreateState($db, $teamId);
                $bucketMatchId = (int) ($state['apply_match_id'] ?? 0);
                $now = (int) $websoccer->getNowAsTimestamp();
                $existing = self::getWeekPlan($db, $teamId, $now, $weekOffset, $bucketMatchId);
                if (!$overwrite && count($existing) > 0) {
                        return 0;
                }

                $dayStamps = self::getWeekDayStamps($now, $weekOffset);
                $plan = array(
                        'offense', 'defense', 'possession',
                        'pressing', 'standards', 'regeneration',
                        'teamchemistry', 'fitness', 'free',
                        'tactics', 'transition', 'regeneration',
                        'standards', 'teamchemistry', 'pause',
                        'regeneration', 'free', 'pause',
                        'teamchemistry', 'regeneration', 'pause',
                );
                $applied = 0;
                $idx = 0;
                for ($d = 0; $d < count($dayStamps); $d++) {
                        for ($slot = 1; $slot <= 3; $slot++) {
                                if ($idx >= count($plan)) {
                                        break 2;
                                }
                                $type = $plan[$idx++];
                                if ($type !== 'pause' && !self::isTypeEnabled($type)) {
                                        continue;
                                }
                                try {
                                        self::setSelection($websoccer, $db, $teamId, 0, $type, $dayStamps[$d], $slot);
                                        $applied++;
                                } catch (Exception $e) {
                                        // Spieltage/gesperrte Slots werden einfach übersprungen.
                                }
                        }
                }
                return $applied;
        }

        private static function getWeekDayStamps($nowTs, $weekOffset = 0) {
                $d = new DateTime();
                $d->setTimestamp((int) $nowTs);
                $weekday = (int) $d->format('N');
                $d->setTime(0, 0, 0);
                $d->modify('-' . ($weekday - 1) . ' days');
                $weekOffset = max(0, min(3, (int) $weekOffset));
                if ($weekOffset > 0) {
                        $d->modify('+' . ($weekOffset * 7) . ' days');
                }
                $stamps = array();
                for ($i = 0; $i < 7; $i++) {
                        $stamps[] = (int) $d->format('Ymd');
                        $d->modify('+1 day');
                }
                return $stamps;
        }

        private static function getLatestFeedback(DbConnection $db, $teamId) {
                $tableCheck = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string(self::T_FEEDBACK) . "'");
                if (!$tableCheck || $tableCheck->num_rows < 1) {
                        if ($tableCheck) {
                                $tableCheck->free();
                        }
                        return null;
                }
                $tableCheck->free();
                $res = $db->querySelect(
                        '*',
                        self::T_FEEDBACK,
                        'team_id = %d AND id = (SELECT MAX(id) FROM ' . self::T_FEEDBACK . ' WHERE team_id = %d)',
                        array((int) $teamId, (int) $teamId),
                        1
                );
                $row = $res->fetch_array();
                $res->free();
                return $row ? $row : null;
        }

        private static function isMatchDay(DbConnection $db, $teamId, $nowTs) {
                $d = new DateTime();
                $d->setTimestamp((int) $nowTs);
                $d->setTime(0, 0, 0);
                $start = $d->getTimestamp();
                $d->setTime(23, 59, 59);
                $end = $d->getTimestamp();
                $r = $db->querySelect(
                        'COUNT(*) AS hits',
                        'spiel AS M INNER JOIN verein AS H ON H.id = M.home_verein INNER JOIN verein AS G ON G.id = M.gast_verein',
                        "(H.id = %d OR G.id = %d) AND M.datum BETWEEN %d AND %d AND M.spieltyp != 'Freundschaft' AND IFNULL(H.nationalteam,0) = 0 AND IFNULL(G.nationalteam,0) = 0",
                        array((int) $teamId, (int) $teamId, (int) $start, (int) $end),
                        1
                );
                $row = $r->fetch_array();
                $r->free();
                return ((int) ($row['hits'] ?? 0) > 0);
        }

        /**
         * Pflichtspiel an einem Kalendertag (Ymd), z. B. für Spieltags-Vorbereitung.
         */
        private static function hasOfficialMatchOnCalendarDay(DbConnection $db, $teamId, $dayStampYmd) {
                $teamId = (int) $teamId;
                $dayStampYmd = (int) $dayStampYmd;
                if ($teamId < 1 || $dayStampYmd < 20000101) {
                        return false;
                }
                $ds = sprintf('%08d', $dayStampYmd);
                $y = (int) substr($ds, 0, 4);
                $m = (int) substr($ds, 4, 2);
                $d = (int) substr($ds, 6, 2);
                if ($m < 1 || $m > 12 || $d < 1 || $d > 31) {
                        return false;
                }
                $dt = new DateTime();
                $dt->setDate($y, $m, $d);
                $dt->setTime(0, 0, 0);
                $start = (int) $dt->getTimestamp();
                $dt->setTime(23, 59, 59);
                $end = (int) $dt->getTimestamp();
                $r = $db->querySelect(
                        'COUNT(*) AS hits',
                        'spiel AS M INNER JOIN verein AS H ON H.id = M.home_verein INNER JOIN verein AS G ON G.id = M.gast_verein',
                        "(H.id = %d OR G.id = %d) AND M.datum BETWEEN %d AND %d AND M.spieltyp != 'Freundschaft' AND IFNULL(H.nationalteam,0) = 0 AND IFNULL(G.nationalteam,0) = 0",
                        array($teamId, $teamId, $start, $end),
                        1
                );
                $row = $r->fetch_array();
                $r->free();
                return ((int) ($row['hits'] ?? 0) > 0);
        }

        public static function isMatchDayPrepFeatureEnabled() {
                return self::isEnabled() && (int) getConfig('team_training_matchday_prep_enabled', 1) === 1;
        }

        /** @return array<int,string> */
        public static function getMatchDayPrepTypes() {
                $out = array();
                foreach (self::getTrainingTypeDefinitions() as $key => $def) {
                        if (!empty($def['matchday_allowed'])) {
                                $out[] = $key;
                        }
                }
                return $out;
        }

        public static function isMatchDayPrepType($type) {
                $t = strtolower(trim((string) $type));
                $defs = self::getTrainingTypeDefinitions();
                if (!isset($defs[$t])) {
                        return false;
                }
                return !empty($defs[$t]['matchday_allowed']) && self::isTypeEnabled($t);
        }

        /**
         * Returns time windows per slot number (1-3).
         * Configurable via 'team_training_slot_times' (comma-separated "HH:MM-HH:MM" values).
         * Defaults: Einheit 1 = 08:00-10:00, Einheit 2 = 11:00-13:00, Einheit 3 = 14:00-16:00.
         *
         * @return array<int,array{start:string,end:string}> key = slot_no (1-3)
         */
        public static function getSlotTimeWindows() {
                $raw = (string) getConfig('team_training_slot_times', '08:00-10:00,11:00-13:00,14:00-16:00');
                $parts = array_values(array_filter(array_map('trim', explode(',', $raw))));
                $defaults = array('08:00-10:00', '11:00-13:00', '14:00-16:00');
                $result = array();
                for ($i = 0; $i < 3; $i++) {
                        $raw_window = isset($parts[$i]) ? $parts[$i] : $defaults[$i];
                        $times = explode('-', $raw_window);
                        $result[$i + 1] = array(
                                'start' => isset($times[0]) ? trim($times[0]) : $defaults[$i],
                                'end'   => isset($times[1]) ? trim($times[1]) : '',
                                'label' => ($i + 1) . '. Einheit (' . trim($raw_window) . ' Uhr)',
                        );
                }
                return $result;
        }

        /**
         * Applies fitness and freshness deltas directly to all players of a team.
         * Uses SQL MIN/MAX clamping (1-100). Applies to all non-transferred squad members.
         *
         * @param DbConnection $db
         * @param int          $teamId
         * @param int          $fitDelta   delta for w_kondition (can be negative)
         * @param int          $freshDelta delta for w_frische (can be negative)
         */
        private static function applyPlayerStatDeltas(DbConnection $db, $teamId, $fitDelta, $freshDelta) {
                $fitDelta   = (int) $fitDelta;
                $freshDelta = (int) $freshDelta;
                if ($fitDelta === 0 && $freshDelta === 0) return;
                @$db->connection->query(sprintf(
                        "UPDATE spieler
                         SET w_kondition = LEAST(100, GREATEST(1, w_kondition + %d)),
                             w_frische   = LEAST(100, GREATEST(1, w_frische   + %d))
                         WHERE verein_id = %d AND transfermarkt = '0'",
                        $fitDelta, $freshDelta, (int) $teamId
                ));
        }

        private static function getOrCreateState(DbConnection $db, $teamId) {
                $r = $db->querySelect('*', self::T_STATE, 'team_id = %d', (int) $teamId, 1);
                $row = $r->fetch_array();
                $r->free();
                if ($row) {
                        return $row;
                }
                $now = getNowAsTimestamp();
                $db->queryInsert(array(
                        'team_id' => (string) (int) $teamId,
                        'apply_match_id' => '0',
                        'off_points' => '0',
                        'def_points' => '0',
                        'mid_points' => '0',
                        'standards_points' => '0',
                        'fitness_delta' => '0',
                        'freshness_delta' => '0',
                        'injury_risk_pct' => '0',
                        'updated_at' => (string) $now,
                ), self::T_STATE);
                return array(
                        'team_id' => (int) $teamId,
                        'apply_match_id' => 0,
                        'off_points' => 0,
                        'def_points' => 0,
                        'mid_points' => 0,
                        'standards_points' => 0,
                        'fitness_delta' => 0,
                        'freshness_delta' => 0,
                        'injury_risk_pct' => 0,
                        'updated_at' => $now,
                );
        }

        private static function resetStateForMatch(DbConnection $db, $teamId, $matchId) {
                $db->queryUpdate(array(
                        'apply_match_id' => (string) (int) $matchId,
                        'off_points' => '0',
                        'def_points' => '0',
                        'mid_points' => '0',
                        'standards_points' => '0',
                        'fitness_delta' => '0',
                        'freshness_delta' => '0',
                        'injury_risk_pct' => '0',
                        'updated_at' => (string) getNowAsTimestamp(),
                ), self::T_STATE, 'team_id = %d', (int) $teamId);
                $db->queryDelete(self::T_DAYLOG, 'team_id = %d', (int) $teamId);
        }

        private static function countDayUnits(DbConnection $db, $teamId, $matchId, $dayStamp) {
                $r = $db->querySelect(
                        'COUNT(DISTINCT slot_no) AS hits',
                        self::T_DAYLOG,
                        'team_id = %d AND apply_match_id = %d AND day_stamp = %d AND slot_no > 0',
                        array((int) $teamId, (int) $matchId, (int) $dayStamp),
                        1
                );
                $row = $r->fetch_array();
                $r->free();
                return (int) ($row['hits'] ?? 0);
        }

        private static function countDayIntensiveUnits(DbConnection $db, $teamId, $matchId, $dayStamp) {
                $r = $db->querySelect(
                        'COUNT(DISTINCT slot_no) AS hits',
                        self::T_DAYLOG,
                        "team_id = %d AND apply_match_id = %d AND day_stamp = %d AND slot_no > 0 AND unit_type IN ('offense','defense','fitness','goalkeeper','prep_offhi')",
                        array((int) $teamId, (int) $matchId, (int) $dayStamp),
                        1
                );
                $row = $r->fetch_array();
                $r->free();
                return (int) ($row['hits'] ?? 0);
        }

        private static function getBuildingBonusSum(DbConnection $db, $teamId, $attributeName) {
                $allowed = array('effect_training', 'effect_injury');
                if (!in_array((string) $attributeName, $allowed, true)) {
                        return 0;
                }
                $result = $db->querySelect(
                        'SUM(B.' . $attributeName . ') AS attr_sum',
                        'buildings_of_team AS BT INNER JOIN stadiumbuilding AS B ON B.id = BT.building_id',
                        'BT.team_id = %d AND BT.construction_deadline < %d',
                        array((int) $teamId, (int) getNowAsTimestamp()),
                        1
                );
                $row = $result->fetch_array();
                $result->free();
                return (int) ($row['attr_sum'] ?? 0);
        }

        /** @return array<string,mixed>|null */
        public static function getSelection(DbConnection $db, $teamId, $matchId) {
                self::ensureSchema($db);
                $teamId = (int) $teamId;
                $matchId = (int) $matchId;
                if ($teamId < 1 || $matchId < 1) return null;
                $state = self::getOrCreateState($db, $teamId);
                if ((int) ($state['apply_match_id'] ?? 0) !== $matchId) {
                        return null;
                }
                return self::selectionFromState($db, $teamId, $state, $matchId);
        }

        /** @return array<string,mixed>|null */
        public static function getCurrentSelection(DbConnection $db, $teamId) {
                self::ensureSchema($db);
                $teamId = (int) $teamId;
                if ($teamId < 1) return null;
                $state = self::getOrCreateState($db, $teamId);
                $applyMatchId = (int) ($state['apply_match_id'] ?? 0);
                return self::selectionFromState($db, $teamId, $state, $applyMatchId);
        }

        private static function selectionFromState(DbConnection $db, $teamId, array $state, $applyMatchId) {
                $today = (int) date('Ymd');
                $usedToday = self::countDayUnits($db, $teamId, (int) $applyMatchId, $today);
                $intensiveToday = self::countDayIntensiveUnits($db, $teamId, (int) $applyMatchId, $today);
                $off = (int) ($state['off_points'] ?? 0);
                $def = (int) ($state['def_points'] ?? 0);
                $mid = (int) ($state['mid_points'] ?? 0);
                $totalStrength = ($off + $def + $mid) * 0.5;
                $cap = (float) self::maxStrengthCap();
                if ($totalStrength > $cap && $totalStrength > 0.0) {
                        $f = $cap / $totalStrength;
                        $off = (int) round($off * $f);
                        $def = (int) round($def * $f);
                        $mid = (int) round($mid * $f);
                        $totalStrength = ($off + $def + $mid) * 0.5;
                }
                return array(
                        'team_id' => $teamId,
                        'match_id' => (int) $applyMatchId,
                        'off_points' => $off,
                        'def_points' => $def,
                        'mid_points' => $mid,
                        'standards_points' => self::clampInt(($state['standards_points'] ?? 0), 0, 12),
                        'fitness_delta' => self::clampWeekFitness($state['fitness_delta'] ?? 0),
                        'freshness_delta' => self::clampWeekFreshness($state['freshness_delta'] ?? 0),
                        'injury_risk_pct' => self::clampWeekInjuryRisk($state['injury_risk_pct'] ?? 0),
                        'total_strength_bonus' => $totalStrength,
                        'used_units_today' => $usedToday,
                        'units_left_today' => max(0, self::maxUnitsPerDay() - $usedToday),
                        'intensive_units_today' => $intensiveToday,
                );
        }

        public static function setSelection(WebSoccer $websoccer, DbConnection $db, $teamId, $matchId, $type, $dayStamp = null, $slotNo = null) {
                self::ensureSchema($db);
                if (!self::isEnabled()) {
                        throw new Exception(getMessage('team_training_err_disabled'));
                }
                $teamId = (int) $teamId;
                $type = strtolower(trim((string) $type));
                $defs = self::getTrainingTypeDefinitions();
                $isPause = ($type === 'pause');
                if (!$isPause && !isset($defs[$type])) {
                        throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
                }
                if (!$isPause && !self::isTypeEnabled($type)) {
                        throw new Exception(getMessage('team_training_err_disabled'));
                }
                $now = $websoccer->getNowAsTimestamp();
                $dayStampUse = is_numeric($dayStamp) ? (int) $dayStamp : (int) date('Ymd', (int) $now);
                $slotNoUse = is_numeric($slotNo) ? (int) $slotNo : 0;
                if ($slotNoUse < 0 || $slotNoUse > 3) {
                        $slotNoUse = 0;
                }

                if (self::hasOfficialMatchOnCalendarDay($db, $teamId, $dayStampUse)) {
                        if (!self::isMatchDayPrepFeatureEnabled()) {
                                throw new Exception(getMessage('team_training_err_matchday'));
                        }
                        if ($slotNoUse !== 1) {
								throw new BusinessRuleException(getMessage('team_training_err_matchday_slot'));
                        }
                        if (!$isPause && !self::isMatchDayPrepType($type)) {
                                throw new Exception(getMessage('team_training_err_matchday_prep_only'));
                        }
                }

                $next = self::getNextEligibleMatch($db, $teamId, $now);
                $nextMatchId = ($next && (int) ($next['match_id'] ?? 0) > 0) ? (int) $next['match_id'] : 0;

                $state = self::getOrCreateState($db, $teamId);
                $stateApplyMatchId = (int) ($state['apply_match_id'] ?? 0);
                if ($stateApplyMatchId > 0 && $nextMatchId > 0 && $stateApplyMatchId !== $nextMatchId) {
                        self::resetStateForMatch($db, $teamId, $nextMatchId);
                        $state = self::getOrCreateState($db, $teamId);
                        $stateApplyMatchId = (int) ($state['apply_match_id'] ?? 0);
                }
                $bucketMatchId = ($stateApplyMatchId > 0 ? $stateApplyMatchId : 0);

                $dayStamp = $dayStampUse;
                $slotNo = $slotNoUse;
                $usedToday = self::countDayUnits($db, $teamId, $bucketMatchId, $dayStamp);
                $maxUnits = self::maxUnitsPerDay();
                $existingType = '';
                if ($slotNo > 0) {
                        $prevRes = $db->querySelect('unit_type', self::T_DAYLOG, 'team_id = %d AND apply_match_id = %d AND day_stamp = %d AND slot_no = %d', array((int) $teamId, (int) $bucketMatchId, (int) $dayStamp, (int) $slotNo), 1);
                        $prev = $prevRes->fetch_array();
                        $prevRes->free();
                        $existingType = strtolower(trim((string) ($prev['unit_type'] ?? '')));
                }
                if ($usedToday >= $maxUnits && $existingType === '') {
                        throw new Exception(getMessage('team_training_err_daily_limit', $maxUnits));
                }

                $newOff = (int) ($state['off_points'] ?? 0);
                $newDef = (int) ($state['def_points'] ?? 0);
                $newMid = (int) ($state['mid_points'] ?? 0);
                $newStd = (int) ($state['standards_points'] ?? 0);
                $newFit = (int) ($state['fitness_delta'] ?? 0);
                $newFresh = (int) ($state['freshness_delta'] ?? 0);
                $newInj = (int) ($state['injury_risk_pct'] ?? 0);

                // Reverse the effect of the previously set slot (both state and player stats)
                if ($existingType !== '') {
                        if (isset($defs[$existingType])) {
                                $prevDef = $defs[$existingType];
                                $newOff   -= (int) $prevDef['off'];
                                $newDef   -= (int) $prevDef['def'];
                                $newMid   -= (int) $prevDef['mid'];
                                $newStd   -= (int) $prevDef['std'];
                                $newFit   -= (int) $prevDef['fit'];
                                $newFresh -= (int) $prevDef['fresh'];
                                $newInj   -= (int) $prevDef['inj'];
                                // Reverse player stat delta for the removed training type
                                self::applyPlayerStatDeltas($db, $teamId,
                                        -(int) $prevDef['fit'],
                                        -(int) $prevDef['fresh']
                                );
                        } elseif ($existingType === 'pause') {
                                // Reverse the freshness bonus that was applied for the old Pause slot
                                self::applyPlayerStatDeltas($db, $teamId, 0, -self::PAUSE_FRESHNESS_BONUS);
                        }
                        if ($slotNo > 0) {
                                $db->queryDelete(self::T_DAYLOG, 'team_id = %d AND apply_match_id = %d AND day_stamp = %d AND slot_no = %d', array((int) $teamId, (int) $bucketMatchId, (int) $dayStamp, (int) $slotNo));
                        }
                }

                // Insert daylog entry — also for Pause so it shows in the week plan
                $db->queryInsert(array(
                        'team_id' => (string) $teamId,
                        'apply_match_id' => (string) $bucketMatchId,
                        'day_stamp' => (string) $dayStamp,
                        'slot_no' => (string) (int) $slotNo,
                        'unit_type' => $type,
                        'created_at' => (string) $now,
                ), self::T_DAYLOG);

                $campModifiers = null;
                if (class_exists('TrainingcampsDataService')) {
                        $campModifiers = TrainingcampsDataService::getActiveCampModifiersForTeam($websoccer, $db, $teamId);
                }
                // Initialize deltas (used later for immediate player stat update)
                $deltaFit   = 0;
                $deltaFresh = 0;
                if (!$isPause) {
                        $d = $defs[$type];
                        $deltaOff = (int) $d['off'];
                        $deltaDef = (int) $d['def'];
                        $deltaMid = (int) $d['mid'];
                        $deltaStd = (int) $d['std'];
                        $deltaFit = (int) $d['fit'];
                        $deltaFresh = (int) $d['fresh'];
                        $deltaInj = (int) $d['inj'];
                        if (is_array($campModifiers)) {
                                $trainMult = (float) ($campModifiers['training_multiplier'] ?? 1.0);
                                $freshLoadMult = (float) ($campModifiers['freshness_load_multiplier'] ?? 1.0);
                                $injAdd = (float) ($campModifiers['injury_risk_add_pct'] ?? 0.0);
                                $loc = (array) ($campModifiers['location_bonus'] ?? array());
                                $typeLocBonus = 0.0;
                                if ($type === 'offense') {
                                        $typeLocBonus = (float) ($loc['offense_pct'] ?? 0) + (float) ($loc['technique_pct'] ?? 0);
                                } elseif ($type === 'prep_offhi' || $type === 'prep_offlo') {
                                        $typeLocBonus = (float) ($loc['offense_pct'] ?? 0) + (float) ($loc['technique_pct'] ?? 0);
                                } elseif ($type === 'defense') {
                                        $typeLocBonus = (float) ($loc['defense_pct'] ?? 0);
                                } elseif ($type === 'goalkeeper') {
                                        $typeLocBonus = (float) ($loc['defense_pct'] ?? 0) * 0.65 + (float) ($loc['technique_pct'] ?? 0) * 0.25;
                                } elseif ($type === 'tactics') {
                                        $typeLocBonus = (float) ($loc['tactics_pct'] ?? 0) + (float) ($loc['mental_pct'] ?? 0);
                                } elseif (in_array($type, array('prep_tbreef', 'prep_plan', 'prep_talk', 'prep_moti', 'prep_match'), true)) {
                                        $typeLocBonus = (float) ($loc['tactics_pct'] ?? 0) + (float) ($loc['mental_pct'] ?? 0);
                                } elseif ($type === 'prep_scout') {
                                        $typeLocBonus = (float) ($loc['defense_pct'] ?? 0) * 0.55 + (float) ($loc['tactics_pct'] ?? 0) * 0.45;
                                } elseif ($type === 'prep_focus') {
                                        $typeLocBonus = (float) ($loc['defense_pct'] ?? 0) * 0.4 + (float) ($loc['tactics_pct'] ?? 0) * 0.45 + (float) ($loc['mental_pct'] ?? 0) * 0.35;
                                } elseif ($type === 'fitness') {
                                        $typeLocBonus = (float) ($loc['fitness_pct'] ?? 0);
                                } elseif ($type === 'prep_warm') {
                                        $typeLocBonus = (float) ($loc['fitness_pct'] ?? 0);
                                } elseif ($type === 'regeneration') {
                                        $typeLocBonus = (float) ($loc['regeneration_pct'] ?? 0);
                                } elseif ($type === 'standards') {
                                        $typeLocBonus = (float) ($loc['teamchem_pct'] ?? 0) * 0.3;
                                }
                                $trainMult *= (1.0 + ($typeLocBonus / 100.0));
                                $trainMult = max(0.75, min(1.25, $trainMult));
                                $freshLoadMult = max(0.70, min(1.50, $freshLoadMult));
                                $deltaOff = (int) round($deltaOff * $trainMult);
                                $deltaDef = (int) round($deltaDef * $trainMult);
                                $deltaMid = (int) round($deltaMid * $trainMult);
                                $deltaStd = (int) round($deltaStd * $trainMult);
                                $deltaFit = (int) round($deltaFit * $trainMult);
                                if ($deltaFresh < 0) {
                                        $deltaFresh = (int) round($deltaFresh * $freshLoadMult);
                                }
                                if ($deltaInj > 0 && isset($loc['injury_resist_pct'])) {
                                        $deltaInj = (int) round($deltaInj * (1.0 - (((float) $loc['injury_resist_pct']) / 100.0)));
                                }
                                $deltaInj += max(-3, min(3, (int) round($injAdd)));
                        }
                        $newOff += $deltaOff;
                        $newDef += $deltaDef;
                        $newMid += $deltaMid;
                        $newStd += $deltaStd;
                        $newFit += $deltaFit;
                        $newFresh += $deltaFresh;
                        $newInj += $deltaInj;
                }

                $facilityTrainingBonus = self::getBuildingBonusSum($db, $teamId, 'effect_training');
                if ($facilityTrainingBonus > 0 && !$isPause) {
                        $facilityTrainingBonus = (int) round($facilityTrainingBonus * self::getPresetMultiplier('facility_bonus'));
                        if ($type === 'tactics' || in_array($type, array('prep_tbreef', 'prep_plan', 'prep_talk', 'prep_moti', 'prep_match', 'prep_scout', 'prep_focus'), true)) {
                                $newMid += max(0, min(2, (int) round($facilityTrainingBonus / 2)));
                        } elseif ($type === 'fitness' || $type === 'prep_warm') {
                                $newFit += max(0, min(2, (int) round($facilityTrainingBonus / 2)));
                        } elseif ($type === 'goalkeeper') {
                                $newDef += max(0, min(2, (int) round($facilityTrainingBonus / 3)));
                                $newStd += max(0, min(1, (int) round($facilityTrainingBonus / 5)));
                        }
                }
                $facilityInjuryBonus = self::getBuildingBonusSum($db, $teamId, 'effect_injury');
                if ($facilityInjuryBonus > 0 && !$isPause) {
                        $facilityInjuryBonus = (int) round($facilityInjuryBonus * self::getPresetMultiplier('facility_bonus'));
                        $newInj -= min(20, $facilityInjuryBonus * 20);
                }

                $usedAfter = self::countDayUnits($db, $teamId, $bucketMatchId, $dayStamp);
                $intensiveAfter = self::countDayIntensiveUnits($db, $teamId, $bucketMatchId, $dayStamp);
                if (!$isPause && $usedAfter >= 3 && $intensiveAfter >= 3) {
                        $newFresh -= self::overtrainingFreshnessPenalty();
                        $newInj += self::intensityInjuryRiskPct();
                }

                $newOff = self::clampInt($newOff, 0, 30);
                $newDef = self::clampInt($newDef, 0, 30);
                $newMid = self::clampInt($newMid, 0, 30);
                $newStd = self::clampInt($newStd, 0, 12);
                $newFit = self::clampWeekFitness($newFit);
                $newFresh = self::clampWeekFreshness($newFresh);
                $newInj = self::clampWeekInjuryRisk($newInj);

                $db->queryUpdate(array(
                        'apply_match_id' => (string) $bucketMatchId,
                        'off_points' => (string) $newOff,
                        'def_points' => (string) $newDef,
                        'mid_points' => (string) $newMid,
                        'standards_points' => (string) $newStd,
                        'fitness_delta' => (string) $newFit,
                        'freshness_delta' => (string) $newFresh,
                        'injury_risk_pct' => (string) $newInj,
                        'updated_at' => (string) $now,
                ), self::T_STATE, 'team_id = %d', $teamId);

                // Apply fitness and freshness deltas immediately to player stats so managers
                // see improvement right away — not only on match day.
                if (!$isPause) {
                        // Use the final calculated deltas (after camp multipliers etc.) stored in state
                        self::applyPlayerStatDeltas($db, $teamId, $deltaFit, $deltaFresh);
                } else {
                        // Pause gives a direct freshness recovery to all players
                        self::applyPlayerStatDeltas($db, $teamId, 0, self::PAUSE_FRESHNESS_BONUS);
                }

                if (class_exists('TeamTrainingMentalEffectsService')) {
                        TeamTrainingMentalEffectsService::applyAfterSlotChange($db, $teamId, $type, $existingType, $isPause);
                }
        }

        private static function applyVeteranEuphoriaBonus(DbConnection $db, $teamId, SimulationTeam $team, $matchEffectFactor = 1.0) {
                if (!class_exists('TeamEffectsDataService') || !TeamEffectsDataService::isEnabled()) {
                        return;
                }
                $factor = max(0.0, min(1.5, (float) $matchEffectFactor));
                $pct = TeamEffectsDataService::getActiveTrainingBonusPct($db, (int) $teamId);
                if (class_exists('DressingRoomService') && DressingRoomService::isEnabled()) {
                        $pct += DressingRoomService::getTrainingBonusPct($db, (int) $teamId);
                }
                if ($pct == 0.0) {
                        return;
                }
                $bonus = $pct * $factor;
                $team->trainingAttackStrengthBonus += $bonus * 0.34;
                $team->trainingDefenseStrengthBonus += $bonus * 0.33;
                $team->trainingMidStrengthBonus += $bonus * 0.33;
        }

        private static function applyStateToTeam(array $state, SimulationTeam $team, $matchEffectFactor = 1.0) {
                $factor = max(0.0, min(1.5, (float) $matchEffectFactor));
                $off = (int) ($state['off_points'] ?? 0);
                $def = (int) ($state['def_points'] ?? 0);
                $mid = (int) ($state['mid_points'] ?? 0);
                $totalStrength = ($off + $def + $mid) * 0.5;
                $cap = (float) self::maxStrengthCap();
                if ($totalStrength > $cap && $totalStrength > 0.0) {
                        $f = $cap / $totalStrength;
                        $off = (int) round($off * $f);
                        $def = (int) round($def * $f);
                        $mid = (int) round($mid * $f);
                }

                $team->trainingAttackStrengthBonus = ($off * 0.5) * $factor;
                $team->trainingDefenseStrengthBonus = ($def * 0.5) * $factor;
                $stdPts = (int) ($state['standards_points'] ?? 0);
                $team->trainingMidStrengthBonus = (($mid * 0.5) + ($stdPts * 0.2)) * $factor;
                $team->trainingFitnessDelta = (float) ((int) ($state['fitness_delta'] ?? 0) * $factor);
                $team->trainingFreshnessDelta = (float) ((int) ($state['freshness_delta'] ?? 0) * $factor);
                $stdBoost = (float) ($stdPts * 5);
                $stdBoost *= self::getPresetMultiplier('standards_boost');
                $team->trainingStandardsBoostPct = min(30.0, ($stdBoost * $factor));
                $team->trainingInjuryRiskPct = max(0.0, (float) ((int) ($state['injury_risk_pct'] ?? 0) * $factor));
        }

        private static function consumeState(DbConnection $db, $teamId) {
                $db->queryUpdate(array(
                        'apply_match_id' => '0',
                        'off_points' => '0',
                        'def_points' => '0',
                        'mid_points' => '0',
                        'standards_points' => '0',
                        'fitness_delta' => '0',
                        'freshness_delta' => '0',
                        'injury_risk_pct' => '0',
                        'updated_at' => (string) getNowAsTimestamp(),
                ), self::T_STATE, 'team_id = %d', (int) $teamId);
                $db->queryDelete(self::T_DAYLOG, 'team_id = %d', (int) $teamId);
        }

        private static function saveFeedback(DbConnection $db, $teamId, $matchId, SimulationTeam $team) {
                self::ensureSchema($db);
                $tableCheck = @$db->connection->query("SHOW TABLES LIKE '" . $db->connection->real_escape_string(self::T_FEEDBACK) . "'");
                if (!$tableCheck || $tableCheck->num_rows < 1) {
                        if ($tableCheck) {
                                $tableCheck->free();
                        }
                        return;
                }
                $tableCheck->free();
                $total = (float) $team->trainingAttackStrengthBonus + (float) $team->trainingDefenseStrengthBonus + (float) $team->trainingMidStrengthBonus;
                $db->queryInsert(array(
                        'team_id' => (string) (int) $teamId,
                        'match_id' => (string) (int) $matchId,
                        'created_at' => (string) (int) getNowAsTimestamp(),
                        'attack_bonus' => (string) round((float) $team->trainingAttackStrengthBonus, 2),
                        'defense_bonus' => (string) round((float) $team->trainingDefenseStrengthBonus, 2),
                        'tactics_bonus' => (string) round((float) $team->trainingMidStrengthBonus, 2),
                        'total_bonus' => (string) round($total, 2),
                        'fitness_delta' => (string) (int) $team->trainingFitnessDelta,
                        'freshness_delta' => (string) (int) $team->trainingFreshnessDelta,
                        'injury_risk_pct' => (string) (int) $team->trainingInjuryRiskPct,
                ), self::T_FEEDBACK);
        }

        /**
         * Applies boost to SimulationTeam before match simulation starts.
         *
         * @return array{home:string,guest:string}
         */
        public static function applyToMatch(WebSoccer $websoccer, DbConnection $db, $matchId, $matchType, SimulationTeam $home, SimulationTeam $guest) {
                self::ensureSchema($db);
                $matchId = (int) $matchId;
                $out = array('home' => '', 'guest' => '');
				if ($matchId < 1) return $out;
				$isOfficial = self::isOfficialMatchType($matchType);
				$isFriendly = self::isFriendlyMatchType($matchType);
				if (!$isOfficial && !$isFriendly) return $out;
				if (!self::isEnabled()) {
					if ($isOfficial && class_exists('TrainingcampsDataService')) {
						foreach (array($home, $guest) as $team) {
							TrainingcampsDataService::applyPreparationToOfficialMatch($db, (int) $team->id, $matchId, $team);
						}
					}
					return $out;
				}

                foreach (array('home' => $home, 'guest' => $guest) as $key => $team) {
                        $stateRes = $db->querySelect('*', self::T_STATE, 'team_id = %d AND apply_match_id = %d', array((int) $team->id, $matchId), 1);
                        $state = $stateRes->fetch_array();
                        $stateRes->free();
                        if (!$state) {
                                $stateRes = $db->querySelect('*', self::T_STATE, 'team_id = %d AND apply_match_id = 0', (int) $team->id, 1);
                                $state = $stateRes->fetch_array();
                                $stateRes->free();
                        }
                        if (!$state) {
						if ($isOfficial && class_exists('TrainingcampsDataService')) {
							TrainingcampsDataService::applyPreparationToOfficialMatch($db, (int) $team->id, $matchId, $team);
						}
						continue;
					}

                        $effectFactor = 1.0;
                        if ($isFriendly) {
                                $campMods = null;
                                if (class_exists('TrainingcampsDataService')) {
                                        $campMods = TrainingcampsDataService::getActiveCampModifiersForTeam($websoccer, $db, (int) $team->id);
                                }
                                if (!is_array($campMods)) {
                                        continue; // friendlies get no training effect outside active camp
                                }
                                $effectFactor = max(0.0, min(1.0, ((float) getConfig('trainingcamp_friendly_training_effect_pct', 50) / 100.0)));
                        }
                        self::applyStateToTeam($state, $team, $effectFactor);
                        self::applyVeteranEuphoriaBonus($db, (int) $team->id, $team, $effectFactor);
						if ($isOfficial && class_exists('TrainingcampsDataService')) {
							TrainingcampsDataService::applyPreparationToOfficialMatch($db, (int) $team->id, $matchId, $team);
						}
                        self::saveFeedback($db, (int) $team->id, $matchId, $team);
                        $out[$key] = 'active';
                        self::consumeState($db, (int) $team->id);
                }
                return $out;
        }
}
