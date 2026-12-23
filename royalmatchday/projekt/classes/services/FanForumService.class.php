<?php
class FanForumService {
        const T_CAT = 'fanforum_category';
        const T_THREAD = 'fanforum_thread';
        const T_POST = 'fanforum_post';
        const T_LOG = 'fanforum_generation_log';
        const T_DEBUG = 'fanforum_debug_log';

        private static $_schemaEnsured = false;
        private static $_schemaEnsuring = false;
        private static $_columnCache = array();
        /** @var array<string,true>|null lowercase Spaltennamen von fanforum_thread (nach SHOW COLUMNS) */
        private static $_threadColLower = null;

        private static function debugEnabled() {
                return ((int) getConfig('fanforum_debug', 0) === 1);
        }

        private static function debugLog($msg) {
                if (!self::debugEnabled()) return;
                $line = '[fanforum] ' . (string) $msg;
                @error_log($line);
        }

        private static function debugLogDb(DbConnection $db, $msg) {
                if (!self::debugEnabled()) return;
                $line = '[fanforum] ' . (string) $msg;
                @error_log($line);
                try {
                        self::ensureSchema($db);
                        $db->queryInsert(array(
                                'created_at' => (string) (int) getNowAsTimestamp(),
                                'message' => (string) $line
                        ), self::T_DEBUG);
                } catch (Throwable $e) {
                        // ignore
                }
        }

        public static function ensureSchema(DbConnection $db) {

        	if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
                if (class_exists('DatabaseMigrationService')
                                && DatabaseMigrationService::shouldSkipLegacyRuntimeSchema($db)) {
                        return;
                }
                if (self::$_schemaEnsured) {
                        return;
                }
                if (self::$_schemaEnsuring) {
                        return;
                }
                self::$_schemaEnsuring = true;
                try {

                // Create base tables (v1). Later: apply upgrades via ensureUpgrades().
                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_CAT . "` (
                                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                                `team_id` INT(10) UNSIGNED NULL,
                                `cat_key` VARCHAR(32) NOT NULL,
                                `title` VARCHAR(64) NOT NULL,
                                `sort_order` INT(10) NOT NULL DEFAULT 0,
                                `is_special` TINYINT(1) NOT NULL DEFAULT 0,
                                `enabled` TINYINT(1) NOT NULL DEFAULT 1,
                                PRIMARY KEY (`id`),
                                UNIQUE KEY `uniq_key` (`team_id`,`cat_key`),
                                KEY `idx_team` (`team_id`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );

                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_THREAD . "` (
                                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                                `team_id` INT(10) UNSIGNED NOT NULL,
                                `league_id` INT(10) UNSIGNED NULL,
                                `country_code` VARCHAR(8) NULL,
                                `category_id` INT(10) UNSIGNED NOT NULL,
                                `title` VARCHAR(140) NOT NULL,
                                `mood` ENUM('positive','neutral','negative') NOT NULL DEFAULT 'neutral',
                                `mood_score` INT(11) NOT NULL DEFAULT 0,
                                `trend_key` VARCHAR(32) NULL,
                                `trigger_type` VARCHAR(32) NOT NULL DEFAULT 'manual',
                                `match_id` INT(10) UNSIGNED NULL,
                                `created_at` INT(10) UNSIGNED NOT NULL,
                                `last_activity_at` INT(10) UNSIGNED NOT NULL,
                                PRIMARY KEY (`id`),
                                KEY `idx_team` (`team_id`),
                                KEY `idx_league` (`league_id`),
                                KEY `idx_cat` (`category_id`),
                                KEY `idx_last` (`last_activity_at`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );

                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_POST . "` (
                                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                                `thread_id` INT(10) UNSIGNED NOT NULL,
                                `author_name` VARCHAR(64) NOT NULL,
                                `archetype` VARCHAR(24) NOT NULL DEFAULT 'mixed',
                                `tone` VARCHAR(24) NOT NULL DEFAULT 'realistic',
                                `mood` ENUM('positive','neutral','negative') NOT NULL DEFAULT 'neutral',
                                `content` TEXT NOT NULL,
                                `votes_up` INT(10) NOT NULL DEFAULT 0,
                                `votes_down` INT(10) NOT NULL DEFAULT 0,
                                `is_gpt` TINYINT(1) NOT NULL DEFAULT 0,
                                `meta_json` TEXT NULL,
                                `created_at` INT(10) UNSIGNED NOT NULL,
                                PRIMARY KEY (`id`),
                                KEY `idx_thread` (`thread_id`),
                                KEY `idx_created` (`created_at`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );

                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_LOG . "` (
                                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                                `team_id` INT(10) UNSIGNED NOT NULL,
                                `event_key` VARCHAR(64) NOT NULL,
                                `created_at` INT(10) UNSIGNED NOT NULL,
                                PRIMARY KEY (`id`),
                                UNIQUE KEY `uniq_team_event` (`team_id`,`event_key`),
                                KEY `idx_team_time` (`team_id`,`created_at`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );

                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `" . self::T_DEBUG . "` (
                                `id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT,
                                `created_at` INT(10) UNSIGNED NOT NULL,
                                `message` TEXT NOT NULL,
                                PRIMARY KEY (`id`),
                                KEY `idx_created` (`created_at`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );

                self::ensureUpgrades($db);
                self::seedDefaultCategories($db);
                self::normalizeFanforumGlobalTeamIds($db);
                self::repairDefaultGlobalFanforumCategories($db);
                self::forceInsertMissingGlobalFanforumCategories($db);
                self::migrateLegacyCategories($db);
                self::repairFanforumThreadCategoryIds($db);

                self::$_threadColLower = null;
                self::$_columnCache = array();
                self::$_schemaEnsured = true;

                } finally {
                        self::$_schemaEnsuring = false;
                }
        }

        /**
         * Nach Neuinstallation: fehlende globale Standard-Zeilen anlegen (nur wenn keine globale Zeile existiert).
         */
        public static function forceInsertMissingGlobalFanforumCategories(DbConnection $db) {
                $defaults = array(
                        array('cat_key' => 'general', 'title' => 'Allgemeines', 'sort_order' => 10),
                        array('cat_key' => 'matchday', 'title' => 'Spieltag & Matches', 'sort_order' => 20),
                        array('cat_key' => 'transfers', 'title' => 'Transfers & Gerüchte', 'sort_order' => 30),
                        array('cat_key' => 'tactics', 'title' => 'Trainer & Taktik', 'sort_order' => 40),
                        array('cat_key' => 'mood', 'title' => 'Stimmung & Kritik', 'sort_order' => 50),
                        array('cat_key' => 'history', 'title' => 'Historie & Legenden', 'sort_order' => 60),
                        array('cat_key' => 'youth', 'title' => 'Jugend & Talente', 'sort_order' => 70),
                        array('cat_key' => 'offtopic', 'title' => 'Off-Topic', 'sort_order' => 80),
                );
                foreach ($defaults as $d) {
                        // Robust insert (works even if unique+NULL allows duplicates; we guard via NOT EXISTS).
                        $ck = $db->connection->real_escape_string((string) $d['cat_key']);
                        $tt = $db->connection->real_escape_string((string) $d['title']);
                        $so = (int) ($d['sort_order'] ?? 0);
                        @ $db->connection->query(
                                "INSERT INTO `" . self::T_CAT . "` (`team_id`,`cat_key`,`title`,`sort_order`,`is_special`,`enabled`)\n"
                                . "SELECT NULL, '" . $ck . "', '" . $tt . "', " . $so . ", 0, 1\n"
                                . "WHERE NOT EXISTS (SELECT 1 FROM `" . self::T_CAT . "` WHERE `cat_key` = '" . $ck . "' AND (`team_id` IS NULL OR `team_id` = 0))"
                        );
                }
        }

        /**
         * Standard-Kategorien immer global und aktiv (repariert z. B. falsches team_id oder enabled=0).
         */
        public static function repairDefaultGlobalFanforumCategories(DbConnection $db) {
                $keys = "'general','matchday','transfers','tactics','mood','history','youth','offtopic'";
                @$db->connection->query(
                        "UPDATE `" . self::T_CAT . "` SET `team_id` = NULL, `enabled` = 1, `is_special` = 0 "
                        . "WHERE `cat_key` IN (" . $keys . ")"
                );
        }

        /** SQL fragment: globale Standard-Kategorien (team_id NULL oder fälschlich 0). */
        private static function sqlGlobalCategoryTeamPredicate($tableAlias = '') {
                $p = ($tableAlias !== '') ? $tableAlias . '.' : '';
                return '(' . $p . 'team_id IS NULL OR ' . $p . 'team_id = 0)';
        }

        /**
         * Einige Installationen speichern globale Kategorien mit team_id=0; getCategories filterte nur IS NULL → leere Navigation.
         */
        private static function normalizeFanforumGlobalTeamIds(DbConnection $db) {
                $keys = "'general','matchday','transfers','tactics','mood','history','youth','offtopic'";
                // Standard-Kategorien dürfen nur global (team_id NULL) existieren — 0 oder fälschlich eine Vereins-ID
                // blendet die linke Kategorienliste aus, obwohl Threads noch posten.
                @$db->connection->query(
                        "UPDATE `" . self::T_CAT . "` SET `team_id` = NULL "
                        . "WHERE `is_special` = 0 AND `cat_key` IN (" . $keys . ") AND `team_id` IS NOT NULL"
                );
        }

        /**
         * Threads auf ungültige/deaktivierte/fremde Kategorien → Allgemeines (sonst Live-Panel voller Posts, Themenliste leer).
         */
        private static function repairFanforumThreadCategoryIds(DbConnection $db) {
                $genId = self::categoryIdByKey($db, 'general');
                if ($genId < 1) {
                        return;
                }
                @$db->connection->query(
                        "UPDATE `" . self::T_THREAD . "` AS T "
                        . "LEFT JOIN `" . self::T_CAT . "` AS C ON C.id = T.category_id "
                        . "SET T.category_id = " . (int) $genId . " "
                        . "WHERE C.id IS NULL"
                );
                @$db->connection->query(
                        "UPDATE `" . self::T_THREAD . "` AS T "
                        . "INNER JOIN `" . self::T_CAT . "` AS C ON C.id = T.category_id "
                        . "SET T.category_id = " . (int) $genId . " "
                        . "WHERE C.enabled = 0 "
                        . "OR (C.team_id IS NOT NULL AND C.team_id <> 0 AND C.team_id <> T.team_id)"
                );
        }

        private static function ensureUpgrades(DbConnection $db) {
                // Apply additive upgrades for existing installations.
                // Each column is guarded with hasColumn() to prevent "Duplicate column name"
                // errors on fresh installs where the base CREATE TABLE already includes
                // these columns. Without the guard, PHP 8 + MySQLi strict mode raises an
                // uncatchable exception even when the query is prefixed with @.

                // fanforum_category
                if (!self::hasColumn($db, self::T_CAT, 'team_id')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_CAT . "` ADD COLUMN `team_id` INT(10) UNSIGNED NULL");
                }
                if (!self::hasColumn($db, self::T_CAT, 'is_special')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_CAT . "` ADD COLUMN `is_special` TINYINT(1) NOT NULL DEFAULT 0");
                }
                if (!self::hasIndex($db, self::T_CAT, 'idx_team')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_CAT . "` ADD KEY `idx_team` (`team_id`)");
                }

                // fanforum_thread – columns already in base schema
                if (!self::hasColumn($db, self::T_THREAD, 'league_id')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_THREAD . "` ADD COLUMN `league_id` INT(10) UNSIGNED NULL");
                }
                if (!self::hasColumn($db, self::T_THREAD, 'country_code')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_THREAD . "` ADD COLUMN `country_code` VARCHAR(8) NULL");
                }
                if (!self::hasColumn($db, self::T_THREAD, 'trend_key')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_THREAD . "` ADD COLUMN `trend_key` VARCHAR(32) NULL");
                }
                if (!self::hasIndex($db, self::T_THREAD, 'idx_league')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_THREAD . "` ADD KEY `idx_league` (`league_id`)");
                }

                // fanforum_thread – lifecycle meta (not in base schema, true upgrades)
                if (!self::hasColumn($db, self::T_THREAD, 'created_season_id')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_THREAD . "` ADD COLUMN `created_season_id` INT(10) UNSIGNED NULL");
                }
                if (!self::hasColumn($db, self::T_THREAD, 'created_matchday')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_THREAD . "` ADD COLUMN `created_matchday` SMALLINT(5) UNSIGNED NULL");
                }
                if (!self::hasColumn($db, self::T_THREAD, 'activity_score')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_THREAD . "` ADD COLUMN `activity_score` INT(10) NOT NULL DEFAULT 0");
                }
                if (!self::hasColumn($db, self::T_THREAD, 'is_trending')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_THREAD . "` ADD COLUMN `is_trending` TINYINT(1) NOT NULL DEFAULT 0");
                }
                if (!self::hasColumn($db, self::T_THREAD, 'trending_until')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_THREAD . "` ADD COLUMN `trending_until` INT(10) UNSIGNED NULL");
                }
                if (!self::hasIndex($db, self::T_THREAD, 'idx_trend_key')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_THREAD . "` ADD KEY `idx_trend_key` (`trend_key`)");
                }
                if (!self::hasColumn($db, self::T_THREAD, 'meta_json')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_THREAD . "` ADD COLUMN `meta_json` TEXT NULL");
                }

                // fanforum_post
                if (!self::hasColumn($db, self::T_POST, 'votes_up')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_POST . "` ADD COLUMN `votes_up` INT(10) NOT NULL DEFAULT 0");
                }
                if (!self::hasColumn($db, self::T_POST, 'votes_down')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_POST . "` ADD COLUMN `votes_down` INT(10) NOT NULL DEFAULT 0");
                }
                if (!self::hasColumn($db, self::T_POST, 'meta_json')) {
                        @$db->connection->query("ALTER TABLE `" . self::T_POST . "` ADD COLUMN `meta_json` TEXT NULL");
                }

                // Ensure unique key for categories supports team_id.
                @ $db->connection->query("ALTER TABLE `" . self::T_CAT . "` DROP INDEX `uniq_key`");
                @ $db->connection->query("ALTER TABLE `" . self::T_CAT . "` ADD UNIQUE KEY `uniq_key` (`team_id`,`cat_key`)");
        }

        private static function ensureTeamStateSchema(DbConnection $db) {
                if (DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return;
                @$db->connection->query(
                        "CREATE TABLE IF NOT EXISTS `fanforum_team_state` (
                                `team_id` INT(10) UNSIGNED NOT NULL,
                                `season_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                                `matchday` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
                                `mood_level` TINYINT(3) NOT NULL DEFAULT 0,
                                `unrest_flag` TINYINT(1) NOT NULL DEFAULT 0,
                                `losing_streak` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
                                `unbeaten_streak` SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
                                `last_result` TINYINT(2) NOT NULL DEFAULT 0,
                                `last_match_id` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                                `updated_at` INT(10) UNSIGNED NOT NULL DEFAULT 0,
                                PRIMARY KEY (`team_id`,`season_id`)
                        ) ENGINE=InnoDB DEFAULT CHARSET=utf8"
                );
        }

        private static function hasIndex(DbConnection $db, $table, $keyName) {
                $table   = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
                $keyName = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $keyName);
                if ($table === '' || $keyName === '') return false;
                $res = @$db->connection->query(
                        "SHOW INDEX FROM `" . $table . "` WHERE Key_name = '" . $db->connection->real_escape_string($keyName) . "'"
                );
                $exists = false;
                if ($res) {
                        $exists = ($res->num_rows > 0);
                        $res->free();
                }
                return $exists;
        }

        private static function hasColumn(DbConnection $db, $table, $column) {
                $table = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
                $column = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
                if ($table === '' || $column === '') return false;
                $key = strtolower($table . '.' . $column);
                if (isset(self::$_columnCache[$key])) {
                        return self::$_columnCache[$key] ? true : false;
                }
                $res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
                $exists = false;
                if ($res) {
                        $exists = ($res->num_rows > 0);
                        $res->free();
                }
                self::$_columnCache[$key] = $exists ? 1 : 0;
                return $exists;
        }

        /**
         * Nur Spalten übernehmen, die in fanforum_thread existieren (ältere DBs ohne Upgrade-Spalten).
         *
         * @param array<string,mixed> $assoc
         * @return array<string,mixed>
         */
        private static function fanforumThreadColLowerMap(DbConnection $db) {
                if (self::$_threadColLower !== null) {
                        return self::$_threadColLower;
                }
                self::$_threadColLower = array();
                $r = @$db->connection->query('SHOW COLUMNS FROM `' . self::T_THREAD . '`');
                if ($r) {
                        while ($row = $r->fetch_assoc()) {
                                $f = strtolower((string) ($row['Field'] ?? $row['field'] ?? ''));
                                if ($f !== '') {
                                        self::$_threadColLower[$f] = true;
                                }
                        }
                        $r->free();
                }
                return self::$_threadColLower;
        }

        /**
         * @param array<string,mixed> $assoc
         * @return array<string,mixed>
         */
        private static function filterFanforumThreadAssoc(DbConnection $db, array $assoc) {
                $allow = self::fanforumThreadColLowerMap($db);
                if (!count($allow)) {
                        return $assoc;
                }
                $out = array();
                foreach ($assoc as $k => $v) {
                        $lk = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '', (string) $k));
                        if ($lk !== '' && isset($allow[$lk])) {
                                $out[$k] = $v;
                        }
                }
                return $out;
        }

        /**
         * @param array<string,mixed> $row
         */
        private static function insertFanforumThread(DbConnection $db, array $row) {
                self::ensureSchema($db);
                $db->queryInsert(self::filterFanforumThreadAssoc($db, $row), self::T_THREAD);
                return (int) $db->getLastInsertedId();
        }

        /**
         * UPDATE fanforum_thread nur mit existierenden Spalten (kein Crash bei fehlenden Upgrade-Spalten).
         *
         * @param array<string,mixed> $cols
         * @param mixed $parameters
         */
        private static function updateFanforumThreadColumns(DbConnection $db, array $cols, $whereCondition, $parameters = null) {
                self::ensureSchema($db);
                $cols = self::filterFanforumThreadAssoc($db, $cols);
                if (!count($cols)) {
                        return;
                }
                $db->queryUpdate($cols, self::T_THREAD, $whereCondition, $parameters);
        }

        private static function withOptionalMetaJson(DbConnection $db, $table, array $data, $metaJson) {
                if (self::hasColumn($db, $table, 'meta_json')) {
                        $data['meta_json'] = $metaJson;
                }
                return $data;
        }

        private static function matchMeta(DbConnection $db, $matchId) {
                $matchId = (int) $matchId;
                if ($matchId < 1) return array('season_id' => 0, 'matchday' => 0, 'type' => '');
                $r = $db->querySelect('saison_id, spieltag, spieltyp', 'spiel', 'id = %d', $matchId, 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                return array(
                        'season_id' => $row ? (int) ($row['saison_id'] ?? 0) : 0,
                        'matchday' => $row ? (int) ($row['spieltag'] ?? 0) : 0,
                        'type' => $row ? (string) ($row['spieltyp'] ?? '') : ''
                );
        }

        private static function getTeamState(DbConnection $db, $teamId, $seasonId) {
                self::ensureTeamStateSchema($db);
                $r = $db->querySelect('*', 'fanforum_team_state', 'team_id=%d AND season_id=%d', array((int) $teamId, (int) $seasonId), 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                return $row ? $row : null;
        }

        private static function upsertTeamState(DbConnection $db, array $state) {
                self::ensureTeamStateSchema($db);
                $teamId = (int) ($state['team_id'] ?? 0);
                $seasonId = (int) ($state['season_id'] ?? 0);
                if ($teamId < 1) return;
                // naive upsert (works on all mysql versions)
                $exists = $db->querySelect('team_id', 'fanforum_team_state', 'team_id=%d AND season_id=%d', array($teamId, $seasonId), 1);
                $has = $exists ? $exists->fetch_array() : null;
                if ($exists) { $exists->free(); }
                if ($has) {
                        $db->queryUpdate($state, 'fanforum_team_state', 'team_id=%d AND season_id=%d', array($teamId, $seasonId));
                } else {
                        $db->queryInsert($state, 'fanforum_team_state');
                }
        }

        private static function findLatestLifecycleThread(DbConnection $db, $teamId, $trendKey, $seasonId, $maxDaysBack = 999) {
                $teamId = (int) $teamId;
                $seasonId = (int) $seasonId;
                $trendKey = substr(trim((string) $trendKey), 0, 32);
                if ($teamId < 1 || $trendKey === '') return null;
                $where = 'team_id=%d AND trend_key=%s';
                $params = array($teamId, $trendKey);
                if ($seasonId > 0) {
                        $where .= ' AND (created_season_id IS NULL OR created_season_id=%d)';
                        $params[] = $seasonId;
                }
                $r = $db->querySelect('*', self::T_THREAD, $where . ' ORDER BY last_activity_at DESC', $params, 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                return $row ? $row : null;
        }

        private static function appendPostsToThread(DbConnection $db, $threadId, array $posts, $isGpt = 0) {
                $threadId = (int) $threadId;
                if ($threadId < 1 || !count($posts)) return;
                $now = (int) getNowAsTimestamp();
                $i = 0;
                $last = $now;
                foreach ($posts as $p) {
                        if (!is_array($p)) continue;
                        $content = trim((string) ($p['content'] ?? ''));
                        $content = self::mysqlUtf8Safe($content);
                        if ($content === '') continue;
                        $author = substr(trim((string) ($p['author'] ?? self::randomName())), 0, 64);
                        if ($author === '') $author = self::randomName();
                        $i++;
                        $ts = $now + ($i * 7);
                        $last = $ts;
                        $postData = array(
                                'thread_id' => (string) $threadId,
                                'author_name' => $author,
                                'archetype' => substr(trim((string) ($p['archetype'] ?? 'mixed')), 0, 24),
                                'tone' => substr(trim((string) ($p['tone'] ?? self::tone())), 0, 24),
                                'mood' => in_array((string) ($p['mood'] ?? 'neutral'), array('positive','neutral','negative'), true) ? (string) ($p['mood'] ?? 'neutral') : 'neutral',
                                'content' => $content,
                                'votes_up' => (string) max(0, (int) ($p['votes_up'] ?? mt_rand(0, 20))),
                                'votes_down' => (string) max(0, (int) ($p['votes_down'] ?? mt_rand(0, 12))),
                                'is_gpt' => (string) ((int) $isGpt),
                                'created_at' => (string) $ts,
                        );
                        $postData = self::withOptionalMetaJson($db, self::T_POST, $postData, null);
                        $db->queryInsert($postData, self::T_POST);
                }
                self::updateFanforumThreadColumns($db, array('last_activity_at' => (string) $last), 'id = %d', (int) $threadId);
        }

        public static function isEnabled() {
                return ((int) getConfig('fanforum_enabled', 1) === 1);
        }

        private static function eventEngineEnabled() {
                return ((int) getConfig('fanforum_event_engine_enabled', 1) === 1);
        }

        private static function maxThreadsPerMatchEvent() {
                return max(1, min(8, (int) getConfig('fanforum_max_threads_per_match', 8)));
        }

        private static function titleCooldownDays() {
                return max(1, min(730, (int) getConfig('fanforum_title_cooldown_days', 365)));
        }

        private static function ensureSimulationCatalogLoaded() {
                if (!class_exists('FanForumSimulationCatalog')) {
                        $path = dirname(__FILE__) . '/FanForumSimulationCatalog.class.php';
                        if (is_file($path)) {
                                require_once($path);
                        }
                }
                return class_exists('FanForumSimulationCatalog');
        }

        public static function simulationAdminSnapshot(DbConnection $db) {
                if (!self::ensureSimulationCatalogLoaded()) {
                        return array('enabled' => 0, 'personas' => 0, 'triggers' => 0, 'title_templates' => 0, 'reply_templates' => 0, 'sample_triggers' => array(), 'sample_personas' => array());
                }
                $triggers = FanForumSimulationCatalog::triggerConfigs();
                $personas = FanForumSimulationCatalog::personas();
                $titleCount = 0;
                foreach (array_keys($triggers) as $triggerKey) {
                        $titleCount += count(FanForumSimulationCatalog::titles($triggerKey));
                }
                $replyCount = 0;
                foreach (array('agree','disagree','question','emotional','optimistic','pessimistic','sarcastic','fact_check') as $type) {
                        $replyCount += count(FanForumSimulationCatalog::replyTemplates('balanced', $type, 'neutral'));
                }
                return array(
                        'enabled' => self::eventEngineEnabled() ? 1 : 0,
                        'personas' => count($personas),
                        'triggers' => count($triggers),
                        'title_templates' => $titleCount,
                        'reply_templates' => $replyCount,
                        'sample_triggers' => array_slice($triggers, 0, 12, true),
                        'sample_personas' => array_slice($personas, 0, 12),
                );
        }

        /**
         * Generation-Log leeren, damit Match-/Heartbeat-/Transfer-Trigger erneut laufen können
         * (z. B. nach Phantom-Log-Einträgen ohne Thread). Threads bleiben erhalten.
         *
         * @param int $teamId 0 = gesamtes Log, sonst nur Einträge dieses Vereins (team_id)
         */
        public static function clearGenerationLog(DbConnection $db, $teamId = 0) {
                self::ensureSchema($db);
                $teamId = (int) $teamId;
                if ($teamId > 0) {
                        $db->queryDelete(self::T_LOG, 'team_id = %d', $teamId);
                } else {
                        @$db->connection->query('TRUNCATE TABLE `' . self::T_LOG . '`');
                }
        }

        public static function postsPerThread() {
                return max(3, min(12, (int) getConfig('fanforum_posts_per_thread', 6)));
        }

        public static function maxThreadsPerWeek() {
                return max(0, min(20, (int) getConfig('fanforum_max_threads_per_week', 2)));
        }

        private static function weeklyLimitEnabled() {
                return ((int) getConfig('fanforum_weekly_enabled', 0) === 1);
        }

        private static function ambientEnabled() {
                return ((int) getConfig('fanforum_ambient_enabled', 1) === 1);
        }

        private static function ambientChancePct() {
                return max(0, min(100, (int) getConfig('fanforum_ambient_chance_pct', 15)));
        }

        private static function ambientMaxPerWeek() {
                return max(0, min(20, (int) getConfig('fanforum_ambient_max_per_week', 2)));
        }

        private static function countAmbientThreadsWithinWeek(DbConnection $db, $teamId) {
                $from = (int) getNowAsTimestamp() - self::weekSeconds();
                $r = $db->querySelect('COUNT(*) AS c', self::T_THREAD, 'team_id = %d AND created_at >= %d AND trigger_type = \'ambient\'', array((int) $teamId, $from), 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                return $row ? (int) $row['c'] : 0;
        }

        private static function createAmbientThreadIfAllowed(WebSoccer $websoccer, DbConnection $db, $teamId, $matchId) {
                if (!self::ambientEnabled()) return;
                $chance = self::ambientChancePct();
                if ($chance < 1) return;
                if (mt_rand(1, 100) > $chance) return;

                $meta = self::matchMeta($db, (int) $matchId);
                $seasonId = (int) ($meta['season_id'] ?? 0);
                $matchday = (int) ($meta['matchday'] ?? 0);

                // weekly cap for ambient
                $cap = self::ambientMaxPerWeek();
                if ($cap > 0 && self::countAmbientThreadsWithinWeek($db, (int) $teamId) >= $cap) return;

                $r = $db->querySelect('name', 'verein', 'id = %d', (int) $teamId, 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                $teamName = $row ? (string) ($row['name'] ?? '') : ('Team #' . (int) $teamId);

                $sp1 = self::pickPlayerNameForMatch($db, (int) $matchId, (int) $teamId);
                $ma1 = self::teamManagerName($db, (int) $teamId);
                $vars = array('sp1' => $sp1, 'ma1' => $ma1, 'team' => $teamName);

                // choose category + title template
                $pick = mt_rand(1, 100);
                $catKey = 'offtopic';
                $titleTpls = array(
                        'Wer bringt Bier fürs nächste Spiel?',
                        'Lieblingsspieler aller Zeiten?',
                        'Fanreisen organisieren',
                        'Wer hat den schlechtesten Haarschnitt?'
                );
                if ($pick <= 25) {
                        $catKey = 'youth';
                        $titleTpls = array(
                                'Warum spielt {sp1} nicht öfter?!',
                                'Mehr Mut zur Jugend!',
                                'Der nächste Superstar?'
                        );
                } else if ($pick <= 50) {
                        $catKey = 'history';
                        $titleTpls = array(
                                'Historie: Unser größter Moment?',
                                'Welche Legende fehlt im Verein?',
                                'Unvergessliche Spiele – erinnert ihr euch noch?'
                        );
                } else if ($pick <= 75) {
                        $catKey = 'general';
                        $titleTpls = array(
                                'Wie seht ihr die Saison bisher?',
                                'Was ist unser realistisches Ziel?',
                                'Was wünscht ihr euch vom Verein?'
                        );
                }

                $catId = (int) self::categoryIdByKey($db, $catKey);
                if ($catId < 1) $catId = (int) self::categoryIdByKey($db, 'general');
                if ($catId < 1) return;

                $title = self::renderTitleTemplate(self::pickTemplate($titleTpls), $vars);
                $title = self::mysqlUtf8SafeLen($title, 140);

                $eventKey = 'ambient:' . (int) $seasonId . ':' . (int) $matchday . ':team:' . (int) $teamId . ':cat:' . $catKey . ':title:' . md5($title);
                if (!self::logOnce($db, $teamId, $eventKey)) return;

                $now = (int) $websoccer->getNowAsTimestamp();
                $threadData = array(
                        'team_id' => (string) (int) $teamId,
                        'category_id' => (string) (int) $catId,
                        'title' => $title,
                        'mood' => 'neutral',
                        'mood_score' => '0',
                        'trend_key' => null,
                        'trigger_type' => 'ambient',
                        'match_id' => null,
                        'created_matchday' => ($matchday > 0 ? (string) $matchday : null),
                        'activity_score' => '20',
                        'is_trending' => '0',
                        'trending_until' => null,
                        'created_at' => (string) $now,
                        'last_activity_at' => (string) $now,
                );

                // Backwards compatibility:
                // Some installations may miss created_* columns in `fanforum_thread`.
                if (self::hasColumn($db, self::T_THREAD, 'created_season_id')) {
                        $threadData['created_season_id'] = ($seasonId > 0 ? (string) $seasonId : null);
                } else {
                        unset($threadData['created_season_id']);
                }
                if (!self::hasColumn($db, self::T_THREAD, 'created_matchday')) {
                        unset($threadData['created_matchday']);
                }
                $threadData = self::withOptionalMetaJson($db, self::T_THREAD, $threadData, self::buildThreadMetaJson(array(
                        'type' => 'ambient',
                        'cat' => (string) $catKey,
                        'title' => (string) $title,
                        'sp1' => (string) $sp1,
                        'ma1' => (string) $ma1,
                        'season_id' => (int) $seasonId,
                        'matchday' => (int) $matchday
                )));
                $threadId = self::insertFanforumThread($db, $threadData);

                // seed a few posts (simple, but feels alive)
                $base = array(
                        self::renderTitleTemplate('Was meint ihr dazu?', $vars),
                        self::renderTitleTemplate('Ich seh das komplett anders…', $vars),
                        self::renderTitleTemplate('Kommt drauf an, wie {ma1} das angeht.', $vars),
                        self::renderTitleTemplate('{sp1} wird in 1–2 Jahren richtig wichtig, glaubt mir.', $vars),
                        self::renderTitleTemplate('Bitte sachlich bleiben, aber diskutiert ruhig hart.', $vars),
                );
                $posts = array();
                $want = max(5, min(10, self::desiredPostCount()));
                for ($i = 0; $i < $want; $i++) {
                        $posts[] = array(
                                'author' => self::randomName(),
                                'archetype' => 'mixed',
                                'tone' => self::tone(),
                                'mood' => 'neutral',
                                'content' => self::mysqlUtf8Safe((string) $base[$i % count($base)]),
                                'votes_up' => mt_rand(0, 18),
                                'votes_down' => mt_rand(0, 10),
                        );
                }
                self::appendPostsToThread($db, (int) $threadId, $posts, 0);
        }

        private static function hasRecentThreadInCategory(DbConnection $db, $teamId, $catKey, $daysBack) {
                $teamId = (int) $teamId;
                $catId = (int) self::categoryIdByKey($db, (string) $catKey);
                if ($teamId < 1 || $catId < 1) return false;
                $fromTs = (int) getNowAsTimestamp() - (max(1, (int) $daysBack) * 86400);
                $r = $db->querySelect('COUNT(*) AS c', self::T_THREAD, 'team_id = %d AND category_id = %d AND created_at >= %d', array($teamId, $catId, $fromTs), 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                return ((int) ($row['c'] ?? 0) > 0);
        }

        private static function createOfftopicHeartbeatIfEmpty(WebSoccer $websoccer, DbConnection $db, $teamId, $matchId) {
                $teamId = (int) $teamId;
                $matchId = (int) $matchId;
                if ($teamId < 1 || $matchId < 1) return;
                if (self::hasRecentThreadInCategory($db, $teamId, 'offtopic', 12)) return;

                $meta = self::matchMeta($db, $matchId);
                $seasonId = (int) ($meta['season_id'] ?? 0);
                $matchday = (int) ($meta['matchday'] ?? 0);

                $catId = (int) self::categoryIdByKey($db, 'offtopic');
                if ($catId < 1) {
                        return;
                }

                $eventKey = 'offtopic_heartbeat:' . (int) $seasonId . ':' . (int) $matchday . ':team:' . (int) $teamId;
                if (!self::logOnce($db, $teamId, $eventKey)) {
                        return;
                }

                $r = $db->querySelect('name', 'verein', 'id = %d', $teamId, 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                $teamName = $row ? (string) ($row['name'] ?? '') : ('Team #' . $teamId);

                $sp1 = self::pickPlayerNameForMatch($db, $matchId, $teamId);
                $ma1 = self::teamManagerName($db, $teamId);
                $vars = array('sp1' => $sp1, 'ma1' => $ma1, 'team' => $teamName);
                $title = self::renderTitleTemplate(self::pickTemplate(array(
                        'Off-Topic: Stammtisch zur Woche',
                        'Off-Topic: Alles rund um den Verein',
                        'Fan-Talk abseits des Spieltags'
                )), $vars);
                $title = self::mysqlUtf8SafeLen($title, 140);
                $now = (int) $websoccer->getNowAsTimestamp();
                $threadData = array(
                        'team_id' => (string) $teamId,
                        'category_id' => (string) $catId,
                        'title' => $title,
                        'mood' => 'neutral',
                        'mood_score' => '0',
                        'trend_key' => null,
                        'trigger_type' => 'ambient',
                        'match_id' => null,
                        'created_season_id' => ($seasonId > 0 ? (string) $seasonId : null),
                        'created_matchday' => ($matchday > 0 ? (string) $matchday : null),
                        'activity_score' => '20',
                        'is_trending' => '0',
                        'trending_until' => null,
                        'created_at' => (string) $now,
                        'last_activity_at' => (string) $now,
                );
                $threadData = self::withOptionalMetaJson($db, self::T_THREAD, $threadData, self::buildThreadMetaJson(array(
                        'type' => 'ambient',
                        'cat' => 'offtopic',
                        'season_id' => (int) $seasonId,
                        'matchday' => (int) $matchday
                )));
                $threadId = self::insertFanforumThread($db, $threadData);
                $posts = array(
                        array('author' => self::randomName(), 'archetype' => 'mixed', 'tone' => self::tone(), 'mood' => 'neutral', 'content' => self::mysqlUtf8Safe('Hier kann alles rein, was nicht direkt zum Spiel gehört.'), 'votes_up' => mt_rand(1, 12), 'votes_down' => mt_rand(0, 4)),
                        array('author' => self::randomName(), 'archetype' => 'veteran', 'tone' => self::tone(), 'mood' => 'neutral', 'content' => self::mysqlUtf8Safe('Wie ist eure Stimmung diese Woche rund um ' . $teamName . '?'), 'votes_up' => mt_rand(1, 12), 'votes_down' => mt_rand(0, 4)),
                );
                self::appendPostsToThread($db, $threadId, $posts, 0);
        }

        /**
         * Fallback: ensure Off-Topic has at least one recent thread even without new match events.
         */
        public static function ensureOfftopicThread(WebSoccer $websoccer, DbConnection $db, $teamId) {
                self::ensureSchema($db);
                $teamId = (int) $teamId;
                if ($teamId < 1 || !self::isEnabled()) {
                        return;
                }
                if (self::hasRecentThreadInCategory($db, $teamId, 'offtopic', 12)) {
                        return;
                }
                $catId = (int) self::categoryIdByKey($db, 'offtopic');
                if ($catId < 1) {
                        return;
                }
                $eventKey = 'offtopic_manual_heartbeat:' . date('oW') . ':team:' . $teamId;
                if (!self::logOnce($db, $teamId, $eventKey)) {
                        return;
                }
                $r = $db->querySelect('name', 'verein', 'id = %d', $teamId, 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                $teamName = $row ? (string) ($row['name'] ?? '') : ('Team #' . $teamId);
                $title = self::mysqlUtf8SafeLen('Off-Topic: Wochenthread bei ' . $teamName, 140);
                $now = (int) $websoccer->getNowAsTimestamp();
                $threadId = self::insertFanforumThread($db, array(
                        'team_id' => (string) $teamId,
                        'category_id' => (string) $catId,
                        'title' => $title,
                        'mood' => 'neutral',
                        'mood_score' => '0',
                        'trigger_type' => 'ambient',
                        'activity_score' => '20',
                        'is_trending' => '0',
                        'created_at' => (string) $now,
                        'last_activity_at' => (string) $now,
                ));
                self::appendPostsToThread($db, $threadId, array(
                        array('author' => self::randomName(), 'archetype' => 'mixed', 'tone' => self::tone(), 'mood' => 'neutral', 'content' => self::mysqlUtf8Safe('Willkommen im Off-Topic-Thread der Woche.'), 'votes_up' => 2, 'votes_down' => 0),
                        array('author' => self::randomName(), 'archetype' => 'veteran', 'tone' => self::tone(), 'mood' => 'neutral', 'content' => self::mysqlUtf8Safe('Hier sammeln wir alles rund um den Verein abseits des Spieltags.'), 'votes_up' => 2, 'votes_down' => 0),
                ), 0);
        }

        private static function isYouthOrReserveRumor($text) {
                $text = mb_strtolower(trim((string) $text), 'UTF-8');
                if ($text === '') return false;
                $needles = array('mega-talent', 'talent entdeckt', 'nachwuchs', 'jugend', 'jugendspieler', 'reserve', 'u19', 'u23');
                foreach ($needles as $n) {
                        if (mb_strpos($text, $n, 0, 'UTF-8') !== false) {
                                return true;
                        }
                }
                return false;
        }

        public static function fanpopDeltaMax() {
                return max(0, min(10, (int) getConfig('fanforum_fanpop_delta_max', 2)));
        }

        public static function gptEnabled() {
                return ((int) getConfig('fanforum_gpt_enabled', 0) === 1);
        }

        public static function gptKey() {
                return trim((string) getConfig('fanforum_gpt_api_key', ''));
        }

        public static function gptModel() {
                $m = trim((string) getConfig('fanforum_gpt_model', 'gpt-4o-mini'));
                return $m !== '' ? $m : 'gpt-4o-mini';
        }

        public static function gptTemperature() {
                return max(0.0, min(1.6, (float) getConfig('fanforum_gpt_temperature', 0.9)));
        }

        public static function tone() {
                $t = trim((string) getConfig('fanforum_tone', 'realistisch'));
                return $t !== '' ? $t : 'realistisch';
        }

        public static function emotion() {
                $e = trim((string) getConfig('fanforum_emotion', 'gemischt'));
                return $e !== '' ? $e : 'gemischt';
        }

        public static function seedDefaultCategories(DbConnection $db) {
                $defaults = array(
                        array('cat_key' => 'general', 'title' => 'Allgemeines', 'sort_order' => 10, 'enabled' => 1),
                        array('cat_key' => 'matchday', 'title' => 'Spieltag & Matches', 'sort_order' => 20, 'enabled' => 1),
                        array('cat_key' => 'transfers', 'title' => 'Transfers & Gerüchte', 'sort_order' => 30, 'enabled' => 1),
                        array('cat_key' => 'tactics', 'title' => 'Trainer & Taktik', 'sort_order' => 40, 'enabled' => 1),
                        array('cat_key' => 'mood', 'title' => 'Stimmung & Kritik', 'sort_order' => 50, 'enabled' => 1),
                        array('cat_key' => 'history', 'title' => 'Historie & Legenden', 'sort_order' => 60, 'enabled' => 1),
                        array('cat_key' => 'youth', 'title' => 'Jugend & Talente', 'sort_order' => 70, 'enabled' => 1),
                        array('cat_key' => 'offtopic', 'title' => 'Off-Topic', 'sort_order' => 80, 'enabled' => 1),
                );
                foreach ($defaults as $d) {
                        $r = $db->querySelect('id', self::T_CAT, self::sqlGlobalCategoryTeamPredicate() . ' AND cat_key = \'%s\'', $d['cat_key'], 1);
                        $row = $r ? $r->fetch_array() : null;
                        if ($r) { $r->free(); }
                        if ($row && isset($row['id'])) continue;
                        $db->queryInsert(array(
                                'team_id' => null,
                                'cat_key' => $d['cat_key'],
                                'title' => $d['title'],
                                'sort_order' => (string) $d['sort_order'],
                                'is_special' => '0',
                                'enabled' => (string) $d['enabled']
                        ), self::T_CAT);
                }
        }

        private static function migrateLegacyCategories(DbConnection $db) {
                // Migrate earlier category keys into new structure.
                $matchdayId = self::categoryIdByKey($db, 'matchday');
                if ($matchdayId < 1) return;

                $legacyKeys = array('crisis', 'heroes', 'match', 'transfer', 'club', 'rumors');
                foreach ($legacyKeys as $k) {
                        $r = $db->querySelect('id', self::T_CAT, self::sqlGlobalCategoryTeamPredicate() . ' AND cat_key = \'%s\'', (string) $k, 1);
                        $row = $r ? $r->fetch_array() : null;
                        if ($r) { $r->free(); }
                        $legacyId = $row ? (int) ($row['id'] ?? 0) : 0;
                        if ($legacyId < 1) continue;

                        // Map legacy keys into new main categories.
                        $target = $matchdayId;
                        if ($k === 'transfer') $target = self::categoryIdByKey($db, 'transfers');
                        if ($k === 'tactics') $target = self::categoryIdByKey($db, 'tactics');
                        if ($k === 'club') $target = self::categoryIdByKey($db, 'general');
                        if ($k === 'rumors') $target = self::categoryIdByKey($db, 'transfers');
                        if ($target < 1) $target = $matchdayId;

                        @$db->connection->query('UPDATE `' . self::T_THREAD . '` SET category_id=' . (int) $target . ' WHERE category_id=' . (int) $legacyId);

                        // Disable legacy category (kept in DB for history).
                        $db->queryUpdate(array('enabled' => '0'), self::T_CAT, 'id = %d', (int) $legacyId);
                }
        }

        public static function getCategories(DbConnection $db) {
                self::ensureSchema($db);
                // If a fresh install ended up without categories, force-insert them before selecting.
                self::forceInsertMissingGlobalFanforumCategories($db);
                // Only global categories here; team-specific specials are loaded explicitly by model.
                $r = $db->querySelect('*', self::T_CAT, 'enabled = 1 AND ' . self::sqlGlobalCategoryTeamPredicate() . ' ORDER BY sort_order ASC, id ASC', array());
                $out = array();
                $seenKeys = array();
                while ($row = $r->fetch_array()) {
                        $ck = trim((string) ($row['cat_key'] ?? ''));
                        if ($ck !== '') {
                                if (isset($seenKeys[$ck])) {
                                        continue;
                                }
                                $seenKeys[$ck] = true;
                        }
                        $out[] = $row;
                }
                $r->free();
                // Last-chance: if still empty (e.g. permissions/failed DDL earlier), try again once.
                if (!count($out)) {
                        self::forceInsertMissingGlobalFanforumCategories($db);
                        $r2 = $db->querySelect('*', self::T_CAT, 'enabled = 1 AND ' . self::sqlGlobalCategoryTeamPredicate() . ' ORDER BY sort_order ASC, id ASC', array());
                        while ($row = $r2->fetch_array()) {
                                $out[] = $row;
                        }
                        $r2->free();
                }
                return $out;
        }

        /**
         * Fallback: Kategorien, die tatsächlich in Threads dieses Vereins vorkommen (wenn globale Zeilen z. B. falsches team_id hatten).
         *
         * @return array<int,array<string,mixed>>
         */
        public static function getCategoriesFromThreads(DbConnection $db, $teamId) {
                self::ensureSchema($db);
                $teamId = (int) $teamId;
                if ($teamId < 1) {
                        return array();
                }
                $sql = 'SELECT C.* FROM `' . self::T_CAT . '` AS C'
                        . ' WHERE C.enabled = 1 AND C.id IN ('
                        . 'SELECT DISTINCT category_id FROM `' . self::T_THREAD . '` WHERE team_id = ' . $teamId . ' AND category_id > 0'
                        . ') ORDER BY C.sort_order ASC, C.id ASC';
                $out = array();
                $q = @$db->connection->query($sql);
                if ($q) {
                        while ($row = $q->fetch_assoc()) {
                                $out[] = $row;
                        }
                        $q->free();
                }
                return $out;
        }

        /**
         * Browse helpers (Country -> League -> Club).
         */
        public static function getBrowseCountries(DbConnection $db) {
                // Distinct league countries (land).
                $r = $db->querySelect('DISTINCT land AS land', 'liga', "land IS NOT NULL AND land <> '' ORDER BY land ASC", array());
                $out = array();
                while ($row = $r->fetch_array()) {
                        $land = trim((string) ($row['land'] ?? ''));
                        if ($land !== '') $out[] = $land;
                }
                $r->free();
                return $out;
        }

        public static function getBrowseLeagues(DbConnection $db, $countryLand) {
                $countryLand = trim((string) $countryLand);
                if ($countryLand === '') return array();
                $r = $db->querySelect('id, name, land', 'liga', "land = '%s' ORDER BY name ASC", $countryLand);
                $out = array();
                while ($row = $r->fetch_array()) { $out[] = $row; }
                $r->free();
                return $out;
        }

        public static function getBrowseClubs(DbConnection $db, $leagueId) {
                $leagueId = (int) $leagueId;
                if ($leagueId < 1) return array();
                $r = $db->querySelect('id, name, liga_id', 'verein', 'liga_id = %d ORDER BY name ASC', $leagueId);
                $out = array();
                while ($row = $r->fetch_array()) { $out[] = $row; }
                $r->free();
                return $out;
        }

        public static function getThreadsByCategory(DbConnection $db, $teamId, $categoryId, $limit = 25) {
                self::ensureSchema($db);
                $limit = max(1, min(100, (int) $limit));
                $r = $db->querySelect('*', self::T_THREAD, 'team_id = %d AND category_id = %d ORDER BY last_activity_at DESC', array((int) $teamId, (int) $categoryId), $limit);
                $out = array();
                while ($row = $r->fetch_array()) {
                        $out[] = $row;
                }
                $r->free();
                return $out;
        }

        /**
         * Alle Threads eines Vereins (ohne Kategorie-Filter) — Fallback, wenn Kategorie-IDs nicht zu bestehenden Threads passen.
         */
        public static function getThreadsByTeam(DbConnection $db, $teamId, $limit = 40) {
                self::ensureSchema($db);
                $teamId = (int) $teamId;
                $limit = max(1, min(100, (int) $limit));
                if ($teamId < 1) {
                        return array();
                }
                $r = $db->querySelect('*', self::T_THREAD, 'team_id = %d ORDER BY last_activity_at DESC', array($teamId), $limit);
                $out = array();
                while ($row = $r->fetch_array()) {
                        $out[] = $row;
                }
                $r->free();
                return $out;
        }

        public static function getThread(DbConnection $db, $teamId, $threadId) {
                self::ensureSchema($db);
                $r = $db->querySelect('*', self::T_THREAD, 'id = %d AND team_id = %d', array((int) $threadId, (int) $teamId), 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                return $row ? $row : null;
        }

        public static function getPosts(DbConnection $db, $threadId, $limit = 50) {
                self::ensureSchema($db);
                $limit = max(1, min(200, (int) $limit));
                $r = $db->querySelect('*', self::T_POST, 'thread_id = %d ORDER BY created_at ASC', array((int) $threadId), $limit);
                $out = array();
                while ($row = $r->fetch_array()) {
                        $out[] = $row;
                }
                $r->free();
                return $out;
        }

        private static function weekSeconds() { return 7 * 24 * 3600; }

        private static function countThreadsWithinWeek(DbConnection $db, $teamId) {
                $from = (int) getNowAsTimestamp() - self::weekSeconds();
                $r = $db->querySelect('COUNT(*) AS c', self::T_THREAD, 'team_id = %d AND created_at >= %d', array((int) $teamId, $from), 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                return $row ? (int) $row['c'] : 0;
        }

        private static function countNegativeThreadsWithinWeek(DbConnection $db, $teamId) {
                $from = (int) getNowAsTimestamp() - self::weekSeconds();
                $r = $db->querySelect('COUNT(*) AS c', self::T_THREAD, 'team_id = %d AND created_at >= %d AND mood = \'negative\'', array((int) $teamId, $from), 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                return $row ? (int) $row['c'] : 0;
        }

        private static function logOnce(DbConnection $db, $teamId, $eventKey) {
                // Make sure schema upgrades (e.g. created_season_id) are applied before we insert.
                self::ensureSchema($db);
                $now = (int) getNowAsTimestamp();
                try {
                        $eventKey = (string) $eventKey;
                        // Safety: table column fanforum_generation_log.event_key is VARCHAR(64).
                        if (strlen($eventKey) > 64) $eventKey = substr($eventKey, 0, 64);
                        $db->queryInsert(array('team_id' => (string) (int) $teamId, 'event_key' => (string) $eventKey, 'created_at' => (string) $now), self::T_LOG);
                        return true;
                } catch (Throwable $e) {
                        self::debugLogDb($db, 'logOnce failed team=' . (int) $teamId . ' key=' . (string) $eventKey . ' err=' . $e->getMessage());
                        return false;
                }
        }

        private static function categoryIdByKey(DbConnection $db, $key) {
                $r = $db->querySelect('id', self::T_CAT, self::sqlGlobalCategoryTeamPredicate() . ' AND cat_key = \'%s\' AND enabled = 1', (string) $key, 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                return $row ? (int) $row['id'] : 0;
        }

        private static function categoryIdByKeyForTeam(DbConnection $db, $teamId, $key) {
                $teamId = (int) $teamId;
                $key = (string) $key;
                $r = $db->querySelect('id', self::T_CAT, 'team_id = %d AND cat_key = \'%s\' AND enabled = 1', array($teamId, $key), 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                if ($row && isset($row['id'])) return (int) $row['id'];
                return 0;
        }

        private static function ensureSpecialCategoryForTeam(DbConnection $db, $teamId, $catKey, $title, $sortOrder) {
                $teamId = (int) $teamId;
                $catKey = substr(trim((string) $catKey), 0, 32);
                $title = substr(trim((string) $title), 0, 64);
                $sortOrder = (int) $sortOrder;
                if ($teamId < 1 || $catKey === '' || $title === '') return 0;
                $existing = self::categoryIdByKeyForTeam($db, $teamId, $catKey);
                if ($existing > 0) return $existing;
                try {
                        $id = $db->queryInsert(array(
                                'team_id' => (string) $teamId,
                                'cat_key' => $catKey,
                                'title' => $title,
                                'sort_order' => (string) $sortOrder,
                                'is_special' => '1',
                                'enabled' => '1',
                        ), self::T_CAT);
                        return (int) $id;
                } catch (Throwable $e) {
                        return self::categoryIdByKeyForTeam($db, $teamId, $catKey);
                }
        }

        private static function resolveLeagueAndCountry(DbConnection $db, $teamId) {
                $teamId = (int) $teamId;
                $out = array('league_id' => 0, 'country_code' => 'GLOBAL', 'country_name' => '');
                if ($teamId < 1) return $out;
                $from = 'verein AS V LEFT JOIN liga AS L ON L.id = V.liga_id';
                $r = $db->querySelect('V.liga_id AS league_id, L.land AS land', $from, 'V.id = %d', $teamId, 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                $ligaId = $row ? (int) ($row['league_id'] ?? 0) : 0;
                $land = strtolower(trim((string) ($row ? ($row['land'] ?? '') : '')));
                $out['league_id'] = $ligaId;
                $out['country_name'] = $land;
                $map = array(
                        'deutschland' => 'DE', 'germany' => 'DE',
                        'england' => 'EN', 'united kingdom' => 'EN', 'uk' => 'EN',
                        'frankreich' => 'FR', 'france' => 'FR',
                        'italien' => 'IT', 'italy' => 'IT',
                        'niederlande' => 'NL', 'netherlands' => 'NL', 'holland' => 'NL',
                        'tuerkei' => 'TR', 'türkei' => 'TR', 'turkey' => 'TR',
                        'spanien' => 'ES', 'spain' => 'ES'
                );
                $out['country_code'] = isset($map[$land]) ? $map[$land] : 'GLOBAL';
                return $out;
        }

        private static function pickTemplate(array $items) {
                if (!count($items)) return '';
                return (string) $items[mt_rand(0, count($items) - 1)];
        }

        private static function teamManagerName(DbConnection $db, $teamId) {
                $r = $db->querySelect('user_id', 'verein', 'id = %d', (int) $teamId, 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                $uid = $row ? (int) ($row['user_id'] ?? 0) : 0;
                if ($uid < 1) return '';
                $ur = $db->querySelect('nick', 'user', 'id = %d', (int) $uid, 1);
                $u = $ur ? $ur->fetch_array() : null;
                if ($ur) { $ur->free(); }
                return $u && isset($u['nick']) ? trim((string) $u['nick']) : '';
        }

        private static function pickPlayerNameForMatch(DbConnection $db, $matchId, $teamId) {
                $matchId = (int) $matchId;
                $teamId = (int) $teamId;
                if ($matchId < 1 || $teamId < 1) return '';

                // Prefer formation data (start XI) if available.
                try {
                        $playersByField = MatchesDataService::getMatchPlayerRecordsByField(WebSoccer::getInstance(), $db, $matchId, $teamId);
                        if (is_array($playersByField) && isset($playersByField['field']) && is_array($playersByField['field']) && count($playersByField['field'])) {
                                $p = $playersByField['field'][mt_rand(0, count($playersByField['field']) - 1)];
                                $nm = '';
                                if (is_array($p)) {
                                        $nm = trim((string) ($p['pseudonym'] ?? ''));
                                        if ($nm === '') {
                                                $fn = trim((string) ($p['firstname'] ?? ''));
                                                $ln = trim((string) ($p['lastname'] ?? ''));
                                                $nm = trim($fn . ' ' . $ln);
                                        }
                                }
                                return $nm;
                        }
                } catch (Throwable $e) {
                        // ignore
                }

                // Fallback: try to parse name list from formationHint.
                $hint = (string) self::formationHintForMatch($db, $matchId, $teamId);
                $pos = mb_strpos($hint, 'Startelf:', 0, 'UTF-8');
                if ($pos !== false) {
                        $chunk = mb_substr($hint, $pos + mb_strlen('Startelf:', 'UTF-8'), 2000, 'UTF-8');
                        $stop = mb_strpos($chunk, '|', 0, 'UTF-8');
                        if ($stop !== false) $chunk = mb_substr($chunk, 0, $stop, 'UTF-8');
                        $names = array_values(array_filter(array_map('trim', explode(',', (string) $chunk))));
                        if (count($names)) return (string) $names[mt_rand(0, count($names) - 1)];
                }

                return '';
        }

        private static function renderTitleTemplate($tpl, array $vars) {
                $s = (string) $tpl;
                foreach ($vars as $k => $v) {
                        $s = str_replace('{' . $k . '}', (string) $v, $s);
                }
                $s = preg_replace('/\s+/', ' ', (string) $s);
                return trim((string) $s);
        }

        private static function buildThreadMetaJson(array $meta) {
                // Keep it small + safe for mysql utf8.
                foreach ($meta as $k => $v) {
                        if (is_string($v)) {
                                $meta[$k] = self::mysqlUtf8SafeLen($v, 240);
                        }
                }
                $j = @json_encode($meta);
                if (!is_string($j) || $j === '' || $j === 'null') return null;
                return $j;
        }

        private static function parseThreadMeta($metaJson) {
                if (!is_string($metaJson) || trim($metaJson) === '') return array();
                $obj = @json_decode($metaJson, true);
                return is_array($obj) ? $obj : array();
        }

        /**
         * MySQL installations using "utf8" (3-byte) reject emojis / 4-byte UTF-8.
         * Strip 4-byte codepoints to avoid "Incorrect string value" errors.
         */
        private static function mysqlUtf8Safe($s) {
                $s = (string) $s;
                if ($s === '') return '';
                $s = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', $s);
                $s = preg_replace('/\s+/', ' ', (string) $s);
                return trim((string) $s);
        }

        private static function mysqlUtf8SafeLen($s, $maxLen) {
                $s = self::mysqlUtf8Safe($s);
                $maxLen = (int) $maxLen;
                if ($maxLen > 0 && function_exists('mb_substr')) {
                        return (string) mb_substr($s, 0, $maxLen, 'UTF-8');
                }
                return ($maxLen > 0) ? (string) substr($s, 0, $maxLen) : (string) $s;
        }

        private static function evolveEnabled() {
                return ((int) getConfig('fanforum_evolve_enabled', 1) === 1);
        }

        private static function evolveMinDelaySeconds() {
                $min = (int) getConfig('fanforum_evolve_min_delay_minutes', 90);
                $min = max(10, min(7 * 24 * 60, $min));
                return $min * 60;
        }

        private static function evolveMaxPostsPerTick() {
                return max(1, min(10, (int) getConfig('fanforum_evolve_max_posts_per_tick', 3)));
        }

        private static function evolveMaxPerThreadPerWeek() {
                return max(0, min(50, (int) getConfig('fanforum_evolve_max_per_thread_per_week', 8)));
        }

        private static function evolveBucketSeconds() {
                $min = (int) getConfig('fanforum_evolve_bucket_minutes', 120);
                $min = max(15, min(24 * 60, $min));
                return $min * 60;
        }

        private static function evolveLookbackSeconds() {
                $days = (int) getConfig('fanforum_evolve_lookback_days', 14);
                $days = max(1, min(60, $days));
                return $days * 24 * 3600;
        }

        private static function nightBrakeEnabled() {
                return ((int) getConfig('fanforum_night_brake_enabled', 1) === 1);
        }

        private static function nightBrakeActivityPct() {
                return max(5, min(100, (int) getConfig('fanforum_night_activity_pct', 35)));
        }

        private static function nightStartHour() {
                return max(0, min(23, (int) getConfig('fanforum_night_start_hour', 2)));
        }

        private static function nightEndHour() {
                return max(0, min(23, (int) getConfig('fanforum_night_end_hour', 6)));
        }

        private static function isNightWindow($nowTs) {
                if (!self::nightBrakeEnabled()) return false;
                $h = (int) date('G', (int) $nowTs);
                $start = self::nightStartHour();
                $end = self::nightEndHour();
                if ($start === $end) return false;
                if ($start < $end) {
                        return ($h >= $start && $h < $end);
                }
                return ($h >= $start || $h < $end);
        }

        private static function countEvolveEventsWithinWeek(DbConnection $db, $teamId, $threadId) {
                $from = (int) getNowAsTimestamp() - self::weekSeconds();
                $r = $db->querySelect(
                        'COUNT(*) AS c',
                        self::T_LOG,
                        "team_id = %d AND created_at >= %d AND event_key LIKE '%s'",
                        array((int) $teamId, $from, 'evolve:thread:' . (int) $threadId . ':%'),
                        1
                );
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                return $row ? (int) ($row['c'] ?? 0) : 0;
        }

        private static function existingAuthors(DbConnection $db, $threadId) {
                $threadId = (int) $threadId;
                $out = array();
                $q = @$db->connection->query("SELECT DISTINCT author_name FROM `" . self::T_POST . "` WHERE thread_id=" . (int) $threadId . " LIMIT 25");
                if ($q) {
                        while ($row = $q->fetch_array()) {
                                $a = trim((string) ($row['author_name'] ?? ''));
                                if ($a !== '') $out[] = $a;
                        }
                        $q->free();
                }
                return $out;
        }

        private static function pickExistingAuthorOrNew(array $authors) {
                if (count($authors) && mt_rand(1, 100) <= 70) {
                        return (string) $authors[mt_rand(0, count($authors) - 1)];
                }
                return self::randomName();
        }

        private static function evolvePostTemplates($triggerType, $mood, array $meta = array()) {
                $triggerType = (string) $triggerType;
                $mood = (string) $mood;
                // opinion change / follow-up style
                $neutral = array(
                        'Update: nach ein paar Stunden drüber nachgedacht – vielleicht war ich zu hart.',
                        'Man merkt, dass die Diskussion hier ruhiger wird. Mal sehen, was die nächsten Spiele bringen.',
                        'Ich bleibe dabei: Konstanz ist jetzt das Wichtigste.',
                );
                $positive = array(
                        'Ok, ich geb’s zu: sah heute deutlich besser aus als gedacht.',
                        'Wenn wir das bestätigen, kann das echt eine Wende sein.',
                        'Genau so weitermachen – aber bitte nicht wieder einbrechen.',
                );
                $negative = array(
                        'Ich will niemanden bashen, aber das fühlt sich weiterhin nach einem Trend an…',
                        'Update: Euphorie ist weg. Die Probleme sind immer noch da.',
                        'Ich sehe keine Entwicklung. Und das macht mir Sorgen.',
                );
                $base = ($mood === 'positive') ? $positive : (($mood === 'negative') ? $negative : $neutral);

                if ($triggerType === 'transfer') {
                        $p = isset($meta['player']) ? (string) $meta['player'] : '{sp1}';
                        $fee = isset($meta['fee']) ? (string) $meta['fee'] : '';
                        $other = isset($meta['other']) ? (string) $meta['other'] : '';
                        $line = trim($p . ($fee !== '' ? (' (' . $fee . ')') : '') . ($other !== '' ? (' vs. ' . $other) : ''));
                        $base[] = ($line !== '' ? ('Update zu ' . $line . ': habt ihr schon ein Gefühl, ob das passt?') : 'Und, wie seht ihr den Transfer jetzt mit etwas Abstand?');
                        $base[] = 'Wenn der Neue schnell einschlägt, verstummen viele hier ganz schnell.';
                        $base[] = 'Oder wird das am Ende ein klassischer Fehlkauf?';
                } else if ($triggerType === 'match') {
                        $opp = isset($meta['opp']) ? (string) $meta['opp'] : '';
                        $score = isset($meta['score']) ? (string) $meta['score'] : '';
                        $base[] = (($opp !== '' || $score !== '') ? ('Mit etwas Abstand: war ' . trim($score . ' gegen ' . $opp) . ' wirklich so schlimm/gut?') : 'Mit etwas Abstand: war die Aufregung gerechtfertigt?');
                        $base[] = 'Ich bin gespannt, ob {ma1} daraus lernt.';
                        $base[] = 'Nächstes Spiel wird zeigen, ob das ein Ausrutscher war.';
                } else if ($triggerType === 'rumor') {
                        $base[] = 'Gibt’s neue Infos zum Gerücht oder war das wieder nur Clickbait?';
                        $base[] = 'Ich sehe noch keine seriöse Quelle – klingt weiter nach Nebelkerze.';
                } else if ($triggerType === 'ambient') {
                        $base[] = 'Kurzer Check-in: was denkt ihr heute darüber?';
                } else if ($triggerType === 'lifecycle') {
                        $trend = isset($meta['trend']) ? (string) $meta['trend'] : '';
                        if ($trend === 'coach_out') {
                                $base[] = 'Update: Hat sich eure Meinung zum Trainer geändert – oder bleibt ihr bei „raus“?';
                                $base[] = 'Wenn die nächsten Spiele wieder kippen, geht das hier sofort wieder los…';
                        } else if ($trend === 'locker_rumor') {
                                $base[] = 'Gibt’s neue Infos zur Kabinen-Unruhe oder war das aufgebauscht?';
                                $base[] = 'Wenn die Führungsspieler wirklich unzufrieden sind, wird das sportlich richtig gefährlich.';
                        } else if ($trend === 'bench_sp1') {
                                $base[] = 'Update: Verdient Bank oder braucht {sp1} einfach mehr Vertrauen?';
                                $base[] = 'Wenn {sp1} wieder nur 10 Minuten bekommt, wundert euch nicht über Frust.';
                        } else {
                                $base[] = 'Update: Die Story entwickelt sich – was ist euer Stand jetzt?';
                        }
                }
                return $base;
        }

        public static function tickEvolveThreads(WebSoccer $websoccer, DbConnection $db, $teamId) {
                self::ensureSchema($db);
                if (!self::isEnabled() || !self::evolveEnabled()) return;
                $teamId = (int) $teamId;
                if ($teamId < 1) return;

                $now = (int) $websoccer->getNowAsTimestamp();
                $minDelay = self::evolveMinDelaySeconds();
                $maxAdd = self::evolveMaxPostsPerTick();
                $capPerThreadWeek = self::evolveMaxPerThreadPerWeek();
                if (self::isNightWindow($now)) {
                        $maxAdd = max(1, (int) ceil($maxAdd * (self::nightBrakeActivityPct() / 100.0)));
                }

                // Pick a few older-but-recent threads to "wake up" (not too old).
                $cutOld = $now - self::evolveLookbackSeconds();
                $cutDelay = $now - $minDelay;
                $threadFields = 'id, title, mood, trigger_type, last_activity_at, created_at';
                if (self::hasColumn($db, self::T_THREAD, 'meta_json')) {
                        $threadFields .= ', meta_json';
                }
                $r = $db->querySelect($threadFields, self::T_THREAD,
                        'team_id=%d AND last_activity_at <= %d AND last_activity_at >= %d ORDER BY last_activity_at ASC',
                        array($teamId, $cutDelay, $cutOld),
                        6
                );
                $threads = array();
                while ($row = $r->fetch_array()) { $threads[] = $row; }
                $r->free();
                if (!count($threads)) return;

                $added = 0;
                foreach ($threads as $t) {
                        if ($added >= $maxAdd) break;
                        $threadId = (int) ($t['id'] ?? 0);
                        if ($threadId < 1) continue;

                        // Per-thread weekly cap
                        if ($capPerThreadWeek > 0) {
                                $cnt = self::countEvolveEventsWithinWeek($db, $teamId, $threadId);
                                if ($cnt >= $capPerThreadWeek) continue;
                        }

                        // Avoid duplicates per time bucket (configurable cadence)
                        $bucket = (int) floor($now / self::evolveBucketSeconds());
                        $eventKey = 'evolve:thread:' . (int) $threadId . ':b:' . (int) $bucket;
                        if (!self::logOnce($db, $teamId, $eventKey)) continue;
                        if (self::isNightWindow($now) && mt_rand(1, 100) > self::nightBrakeActivityPct()) {
                                continue;
                        }

                        $authors = self::existingAuthors($db, $threadId);
                        $teamName = '';
                        $tr = $db->querySelect('name', 'verein', 'id=%d', $teamId, 1);
                        $trr = $tr ? $tr->fetch_array() : null;
                        if ($tr) { $tr->free(); }
                        $teamName = $trr ? (string) ($trr['name'] ?? '') : '';

                        $vars = array(
                                'team' => ($teamName !== '' ? $teamName : ('Team #' . $teamId)),
                                'ma1' => self::teamManagerName($db, $teamId),
                                'sp1' => '',
                        );
                        $mood = (string) ($t['mood'] ?? 'neutral');
                        $trigger = (string) ($t['trigger_type'] ?? 'manual');
                        $meta = self::parseThreadMeta(isset($t['meta_json']) ? $t['meta_json'] : null);
                        $tpls = self::evolvePostTemplates($trigger, $mood, $meta);

                        // 1-2 posts, sometimes same author changes opinion
                        $postCount = mt_rand(1, 2);
                        $posts = array();
                        for ($i = 0; $i < $postCount; $i++) {
                                $author = self::pickExistingAuthorOrNew($authors);
                                $text = self::renderTitleTemplate(self::pickTemplate($tpls), $vars);
                                $text = self::mysqlUtf8Safe($text);
                                $posts[] = array(
                                        'author' => $author,
                                        'archetype' => (mt_rand(1, 100) <= 40 ? 'veteran' : 'mixed'),
                                        'tone' => self::tone(),
                                        'mood' => $mood,
                                        'content' => $text,
                                        'votes_up' => mt_rand(0, 12),
                                        'votes_down' => mt_rand(0, 6),
                                );
                        }

                        self::appendPostsToThread($db, $threadId, $posts, 0);
                        $added++;
                }
        }

        private static function matchTitleFromExamples(DbConnection $db, $matchId, $teamId, $mood, $teamName) {
                $tplNeg = array(
                        'Warum startet {sp1} schon wieder?!',
                        'Diese Aufstellung verstehe ich NULL',
                        'Verdient verloren oder Pech gehabt?',
                        'Was war das bitte für eine 2. Halbzeit?',
                        '{ma1} komplett ideenlos heute',
                        'Spiel komplett aus der Hand gegeben',
                        'Warum kein Pressing mehr?',
                        'Torwart schuld oder Abwehr?',
                        'Das war ein Klassenunterschied',
                        'Unentschieden fühlt sich wie Niederlage an',
                        'Schiri komplett gegen uns',
                        'VAR hätte eingreifen müssen',
                        'Beste Leistung der Saison?',
                        'Warum wurde {sp1} ausgewechselt?!',
                        'Bankspieler besser als Startelf',
                        'So steigen wir ab…',
                        'Das Spiel macht mir Sorgen…'
                );
                $tplPos = array(
                        'Das war taktisch stark',
                        'So spielen wir um den Titel!',
                        'Glücklicher Sieg oder verdient?',
                        'Beste Leistung der Saison?'
                );
                $tplNeu = array(
                        'Verdient verloren oder Pech gehabt?',
                        'Beste Leistung der Saison?',
                        'Das Spiel macht mir Sorgen…'
                );
                $tpl = ($mood === 'negative') ? self::pickTemplate($tplNeg) : (($mood === 'positive') ? self::pickTemplate($tplPos) : self::pickTemplate($tplNeu));
                if ($tpl === '') return '';
                $sp1 = self::pickPlayerNameForMatch($db, $matchId, $teamId);
                $ma1 = self::teamManagerName($db, $teamId);
                return self::renderTitleTemplate($tpl, array(
                        'sp1' => ($sp1 !== '' ? $sp1 : $teamName),
                        'ma1' => ($ma1 !== '' ? $ma1 : $teamName),
                        'team' => $teamName
                ));
        }

        private static function transferTitleFromExamples(DbConnection $db, $teamId, $dirKey, $teamName, $playerName) {
                $tpl = array(
                        'Brauchen wir wirklich {sp1}?',
                        'Viel zu teuer für seine Leistung',
                        'Mega Transfer wenn das stimmt',
                        'Warum verkauft man so einen Spieler?!',
                        'Das ergibt sportlich keinen Sinn',
                        'Endlich ein Top-Transfer',
                        'Wir brauchen dringend Verstärkung',
                        'Jugend statt teure Stars!',
                        'Gerücht: {sp1} vor Wechsel',
                        'Bitte nicht zu diesem Verein…',
                        'Warum holen wir keinen Stürmer?',
                        'Kader viel zu dünn',
                        'Das ist Paniktransfer pur',
                        'Smartes Geschäft vom Verein',
                        'Wer soll das bezahlen?',
                        'Verkauf war längst überfällig',
                        'Spieler passt nicht ins System',
                        'Top Deal oder Flop?',
                        'Scout-Abteilung komplett blind?',
                        'Das riecht nach Fehlentscheidung'
                );
                $raw = self::pickTemplate($tpl);
                $ma1 = self::teamManagerName($db, $teamId);
                $t = self::renderTitleTemplate($raw, array(
                        'sp1' => ($playerName !== '' ? $playerName : $teamName),
                        'ma1' => ($ma1 !== '' ? $ma1 : $teamName),
                        'team' => $teamName
                ));
                $prefix = ($dirKey === 'IN') ? '🔁 ' : (($dirKey === 'OUT') ? '📤 ' : '💰 ');
                return $prefix . $t;
        }

        private static function formationHintForMatch(DbConnection $db, $matchId, $teamId) {
                $matchId = (int) $matchId;
                $teamId = (int) $teamId;
                if ($matchId < 1 || $teamId < 1) return '';

                $cols = array(
                        'setup','formation_preset',
                        'spieler1','spieler2','spieler3','spieler4','spieler5','spieler6','spieler7','spieler8','spieler9','spieler10','spieler11',
                        'ersatz1','ersatz2','ersatz3','ersatz4','ersatz5','ersatz6','ersatz7','ersatz8','ersatz9'
                );
                $sel = implode(',', $cols);
                $r = $db->querySelect($sel, 'aufstellung', 'match_id = %d AND verein_id = %d', array($matchId, $teamId), 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                if (!$row) return '';

                $preset = trim((string) ($row['formation_preset'] ?? ''));
                $setup = trim((string) ($row['setup'] ?? ''));

                $ids = array();
                for ($i = 1; $i <= 11; $i++) {
                        $pid = (int) ($row['spieler' . $i] ?? 0);
                        if ($pid > 0) $ids[] = $pid;
                }
                for ($i = 1; $i <= 9; $i++) {
                        $pid = (int) ($row['ersatz' . $i] ?? 0);
                        if ($pid > 0) $ids[] = $pid;
                }
                $ids = array_values(array_unique($ids));
                if (!count($ids)) return '';

                // Fetch names + strength (star detection).
                $idList = implode(',', array_map('intval', $ids));
                $q = @$db->connection->query("SELECT id, name, staerke FROM spieler WHERE id IN (" . $idList . ")");
                $players = array();
                if ($q) {
                        while ($p = $q->fetch_array()) {
                                $players[(int) $p['id']] = array('name' => (string) ($p['name'] ?? ''), 'staerke' => (int) ($p['staerke'] ?? 0));
                        }
                        $q->free();
                }

                $xi = array();
                for ($i = 1; $i <= 11; $i++) {
                        $pid = (int) ($row['spieler' . $i] ?? 0);
                        if ($pid < 1) continue;
                        $n = $players[$pid]['name'] ?? '';
                        if ($n !== '') $xi[] = $n;
                }

                $benchStars = array();
                for ($i = 1; $i <= 9; $i++) {
                        $pid = (int) ($row['ersatz' . $i] ?? 0);
                        if ($pid < 1) continue;
                        $st = (int) ($players[$pid]['staerke'] ?? 0);
                        $n = (string) ($players[$pid]['name'] ?? '');
                        if ($n === '') continue;
                        if ($st >= 78) { // simple "star" threshold
                                $benchStars[] = $n . ' (' . $st . ')';
                        }
                }

                $parts = array();
                if ($preset !== '') $parts[] = 'Preset: ' . $preset;
                if ($setup !== '') $parts[] = 'Setup: ' . $setup;
                if (count($xi)) $parts[] = 'Startelf: ' . implode(', ', array_slice($xi, 0, 11));
                if (count($benchStars)) $parts[] = 'Star auf Bank: ' . implode(', ', array_slice($benchStars, 0, 4));

                return implode(' | ', $parts);
        }

        private static function transferHintForTeam(DbConnection $db, $teamId) {
                $teamId = (int) $teamId;
                if ($teamId < 1) return '';

                // Latest completed transfers for this team (as buyer or seller).
                $from = 'transfer AS T INNER JOIN spieler AS P ON P.id = T.spieler_id'
                        . ' LEFT JOIN verein AS S ON S.id = T.seller_club_id'
                        . ' LEFT JOIN verein AS B ON B.id = T.buyer_club_id';
                $where = '(T.seller_club_id = %d OR T.buyer_club_id = %d) AND T.datum IS NOT NULL AND T.datum > 0 ORDER BY T.datum DESC';
                $r = $db->querySelect('T.datum, T.directtransfer_amount, T.installment_seasons, T.installment_amount_per_season, T.installment_residual_amount, T.seller_club_id, T.buyer_club_id, P.name AS player_name, P.staerke AS strength, S.name AS seller_name, B.name AS buyer_name', $from, $where, array($teamId, $teamId), 6);
                $items = array();
                while ($row = $r->fetch_array()) {
                        $player = (string) ($row['player_name'] ?? '');
                        if ($player === '') continue;
                        $sellerId = (int) ($row['seller_club_id'] ?? 0);
                        $buyerId = (int) ($row['buyer_club_id'] ?? 0);
                        $sellerName = (string) ($row['seller_name'] ?? '');
                        $buyerName = (string) ($row['buyer_name'] ?? '');
                        $fee = (int) ($row['directtransfer_amount'] ?? 0);
                        if ($fee < 1) {
                                // fallback for installments if used
                                $fee = (int) ($row['installment_amount_per_season'] ?? 0) * (int) ($row['installment_seasons'] ?? 1) + (int) ($row['installment_residual_amount'] ?? 0);
                        }
                        $feeStr = $fee > 0 ? (number_format($fee, 0, ',', ' ') . ' ' . (string) getConfig('game_currency')) : 'ablösefrei';
                        $dir = ($buyerId === $teamId) ? 'IN' : (($sellerId === $teamId) ? 'OUT' : '');
                        $tag = ($dir === 'IN') ? 'Zugang' : (($dir === 'OUT') ? 'Abgang' : 'Transfer');
                        $other = ($dir === 'IN') ? $sellerName : $buyerName;
                        $str = (int) ($row['strength'] ?? 0);
                        $items[] = $tag . ': ' . $player . ($str > 0 ? (' (' . $str . ')') : '') . ' ' . ($other !== '' ? ('von/zu ' . $other . ', ') : '') . $feeStr;
                }
                $r->free();
                if (!count($items)) return '';
                return 'Letzte Transfers: ' . implode(' | ', $items);
        }

        private static function countryStyleHint($countryCode) {
                $cc = strtoupper(trim((string) $countryCode));
                if ($cc === 'DE') return 'Deutsches Vereinsforum: Mischung aus Transfermarkt-Forum & Stammtisch, viel Detail-Diskussion, aber meist sachlich.';
                if ($cc === 'EN') return 'Englischer Stil: eher Reddit/Twitter-artig, kürzer, viele One-Liner, trocken/ironisch, auch englische Sätze ok.';
                if ($cc === 'IT') return 'Italienischer Stil: emotional, dramatisch, starke Meinungen, aber ohne Beleidigungen.';
                if ($cc === 'TR') return 'Türkischer Stil: extrem leidenschaftlich, viel Pathos, viele Ausrufezeichen, aber toxikfrei.';
                return 'Globaler Stil: realistisch gemischt, sportlich, keine Beleidigungen.';
        }

        private static function desiredPostCount() {
                $min = max(5, min(15, (int) getConfig('fanforum_posts_min', 5)));
                $max = max($min, min(15, (int) getConfig('fanforum_posts_max', 12)));
                return mt_rand($min, $max);
        }

        private static function clampMoodScore($v) {
                return max(-100, min(100, (int) $v));
        }

        private static function moodFromScore($score) {
                $score = (int) $score;
                if ($score >= 18) return 'positive';
                if ($score <= -18) return 'negative';
                return 'neutral';
        }

        private static function randomName() {
                $names = array(
                        'FCFan99','TaktikNerd','UltraSued','BVBkiller1900','Optimist07','RealTalker',
                        'ScoutMaster','Kritiker84','TransferKing','YoungTalent','InsiderTom','OldSchoolFan',
                        'TrainerRaus','AnalysePro','Supporter','NeutralViewer','FanblockNord','IronieModus',
                        'GoalMachine','StadionKind','HeroFan','Realist','UltraPower',
                        'InsiderX','KabinenFluesterer','DramaAlert','TeamSpirit','LockerRoomGuy','Hopeful',
                        'YouthFan','CoachView','FutureStar','Geduld','Hoffnung',
                        'MemeLord','LOLMaster','IroniePur','Spassvogel',
                        'Sandra1905','UltraMax','KurvenKing','BallbesitzBob','KonterKalle','StadionOpa','Jungspund','NoLookPass','Gegengerade','Nervensaege','TransferTom','CoachCritic','RasenReporter'
                );
                return $names[mt_rand(0, count($names) - 1)];
        }

        private static function fallbackPostsForMatch($teamName, $oppName, $scoreStr, $mood, $countryCode, array $vars = array()) {
                $teamName = (string) $teamName;
                $oppName = (string) $oppName;
                $scoreStr = (string) $scoreStr;
                $mood = (string) $mood;

                $sp1 = isset($vars['sp1']) ? trim((string) $vars['sp1']) : '';
                $ma1 = isset($vars['ma1']) ? trim((string) $vars['ma1']) : '';
                $team = isset($vars['team']) ? trim((string) $vars['team']) : $teamName;
                if ($sp1 === '') $sp1 = $teamName;
                if ($ma1 === '') $ma1 = $teamName;

                $poolNegative = array(
                        "{team} vs {opp} ({score}) – ganz ehrlich, das war eine Frechheit. Kein Einsatz, kein Wille. So steigst du ab.",
                        "Ganz ehrlich, das war eine Frechheit. Kein Einsatz, kein Wille. So steigst du ab.",
                        "Das Problem ist nicht nur die Einstellung, sondern die Struktur. {ma1} bekommt das Pressing nicht organisiert.",
                        "Die Spieler laufen wie Fremde über den Platz. Keine Abstimmung.",
                        "Warum spielt {sp1} IMMER? Der bringt seit Wochen nix!",
                        "Bleibt mal ruhig… war ein schlechter Tag. Kommt vor.",
                        "Nein, das ist kein „schlechter Tag“ – das ist ein Trend!",
                        "Aufstellung heute per Zufallsgenerator erstellt? So wirkt's zumindest.",
                        "Torwart schuld oder Abwehr? Irgendwer muss Verantwortung übernehmen."
                );
                $poolPositive = array(
                        "{team} vs {opp} ({score}) – was für ein Auftritt! Genau SO müssen wir auftreten!",
                        "Endlich wieder Leidenschaft! Mega Spiel!",
                        "Die Stimmung war brutal 🔥",
                        "Heute hat einfach alles gepasst. Pressing, Umschalten, Tempo.",
                        "{sp1} absolute Weltklasse!",
                        "Gutes Spiel, aber bitte jetzt konstant bleiben.",
                        "SO holen wir den Titel!!"
                );
                $poolNeutral = array(
                        "{team} vs {opp} ({score}) – solider Start oder schon erste Probleme?",
                        "{score} gegen {opp} – durchwachsen. Da war mehr drin.",
                        "Ein paar gute Ansätze, aber es fehlt noch die Konstanz.",
                        "Ich sehe Fortschritt, aber wir müssen im Zentrum stabiler werden.",
                        "Abhaken und weiter. Nächstes Spiel wird wichtiger."
                );
                $base = ($mood === 'negative') ? $poolNegative : (($mood === 'positive') ? $poolPositive : $poolNeutral);

                $want = self::desiredPostCount();
                $out = array();
                $prevAuthor = '';
                for ($i = 0; $i < $want; $i++) {
                        $up = mt_rand(0, 24);
                        $down = mt_rand(0, 14);
                        $tpl = $base[$i % count($base)];
                        $tpl = self::renderTitleTemplate($tpl, array(
                                'sp1' => $sp1,
                                'ma1' => $ma1,
                                'team' => $team,
                                'opp' => $oppName,
                                'score' => $scoreStr
                        ));
                        $author = self::randomName();
                        if ($author === $prevAuthor && $want > 1) $author = self::randomName();
                        $prevAuthor = $author;
                        $out[] = array(
                                'author' => $author,
                                'archetype' => ($mood === 'negative' ? 'emotional' : ($mood === 'positive' ? 'mixed' : 'stats')),
                                'tone' => self::tone(),
                                'mood' => $mood,
                                'content' => $tpl,
                                'votes_up' => $up,
                                'votes_down' => $down
                        );
                }
                return $out;
        }

        private static function generatePostsWithGpt($apiKey, $model, $temperature, $prompt) {
                $payload = array(
                        'model' => $model,
                        'messages' => array(
                                array('role' => 'system', 'content' => 'Du simulierst ein realistisches Fußball-Fanforum in einem Managerspiel. Antworte ausschließlich als JSON.'),
                                array('role' => 'user', 'content' => $prompt)
                        ),
                        'temperature' => (float) $temperature
                );
                $ch = function_exists('curl_init') ? curl_init('https://api.openai.com/v1/chat/completions') : null;
                if (!$ch) { return null; }
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json', 'Authorization: Bearer ' . $apiKey));
                curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
                curl_setopt($ch, CURLOPT_TIMEOUT, 25);
                $raw = curl_exec($ch);
                $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                if ($code < 200 || $code >= 300 || !is_string($raw) || $raw === '') { return null; }
                $data = json_decode($raw, true);
                if (!is_array($data) || !isset($data['choices'][0]['message']['content'])) { return null; }
                $content = trim((string) $data['choices'][0]['message']['content']);
                if ($content === '') { return null; }
                $obj = json_decode($content, true);
                if (!is_array($obj)) { return null; }
                return $obj;
        }

        private static function buildGptPromptForMatch($teamName, $oppName, $scoreStr, $mood, $countryCode, $formationHint) {
                $n = self::desiredPostCount();
                $tone = self::tone();
                $emotion = self::emotion();
                $style = self::countryStyleHint($countryCode);
                $formationHint = trim((string) $formationHint);
                $formLine = ($formationHint !== '') ? ("Aufstellung/Formation Kontext: " . $formationHint . "\n") : '';
                return "Simuliere ein realistisches Fanforum mit {$n} Beiträgen zum Spiel {$teamName} vs {$oppName} (Ergebnis: {$scoreStr}).\n"
                        . $formLine
                        . "Gesamtstimmung: {$mood}. Ton: {$tone}. Emotionsgrad: {$emotion}.\n"
                        . "Länder-Kultur: {$style}\n"
                        . "Nutze verschiedene User-Typen (TaktikNerd, emotional, Troll(leicht), Veteran, Statistik-Fan, Nachwuchs-Fan).\n"
                        . "Gib ausschließlich ein JSON-Array zurück. Jedes Element: {\"author\":\"...\",\"archetype\":\"tactics|emotional|troll|veteran|stats|youth|mixed\",\"tone\":\"...\",\"mood\":\"positive|neutral|negative\",\"content\":\"...\",\"votes_up\":12,\"votes_down\":3}.\n"
                        . "Realistisch, nicht zu lang, keine Beleidigungen, keine echten Personen, keine HTML.";
        }

        private static function buildGptPromptForTransfer($teamName, $playerName, $otherTeamName, $feeStr, $dirKey, $countryCode) {
                $n = self::desiredPostCount();
                $tone = self::tone();
                $emotion = self::emotion();
                $style = self::countryStyleHint($countryCode);
                $dirText = ($dirKey === 'IN') ? 'Zugang' : (($dirKey === 'OUT') ? 'Abgang' : 'Transfer');
                return "Simuliere ein realistisches Fanforum mit {$n} Beiträgen zum Thema Transfer.\n"
                        . "Verein: {$teamName}\n"
                        . "Ereignis: {$dirText} – {$playerName} (" . $feeStr . ") " . ($otherTeamName !== '' ? ("von/zu {$otherTeamName}") : "") . "\n"
                        . "Ton: {$tone}. Emotionsgrad: {$emotion}.\n"
                        . "Länder-Kultur: {$style}\n"
                        . "Nutze verschiedene User-Typen (TaktikNerd, emotional, Troll(leicht), Veteran, Statistik-Fan, Nachwuchs-Fan).\n"
                        . "Gib ausschließlich ein JSON-Array zurück. Jedes Element: {\"author\":\"...\",\"archetype\":\"tactics|emotional|troll|veteran|stats|youth|mixed\",\"tone\":\"...\",\"mood\":\"positive|neutral|negative\",\"content\":\"...\",\"votes_up\":12,\"votes_down\":3}.\n"
                        . "Realistisch, nicht zu lang, keine Beleidigungen, keine echten Personen, keine HTML.";
        }

        private static function fallbackPostsForTransfer($teamName, $playerName, $otherTeamName, $feeStr, $dirKey, $countryCode, array $vars = array()) {
                $want = self::desiredPostCount();
                $dirText = ($dirKey === 'IN') ? 'Zugang' : (($dirKey === 'OUT') ? 'Abgang' : 'Transfer');
                $line = $dirText . ': ' . $playerName . ' (' . $feeStr . ')' . ($otherTeamName !== '' ? (' – von/zu ' . $otherTeamName) : '');
                $mood = ($dirKey === 'IN') ? 'positive' : (($dirKey === 'OUT') ? 'negative' : 'neutral');
                $sp1 = isset($vars['sp1']) ? trim((string) $vars['sp1']) : trim((string) $playerName);
                $ma1 = isset($vars['ma1']) ? trim((string) $vars['ma1']) : '';
                $team = isset($vars['team']) ? trim((string) $vars['team']) : trim((string) $teamName);
                if ($sp1 === '') $sp1 = $team;
                if ($ma1 === '') $ma1 = $team;

                $base = array(
                        $line . ' – was haltet ihr davon?',
                        "Gerade eben offiziell: {sp1} für {$feeStr}. Passt das zu {team}?",
                        "Wer soll das bezahlen? {$feeStr} ist schon eine Ansage…",
                        "Sportlich: passt {sp1} überhaupt ins System? Ich bin skeptisch.",
                        "Wenn {sp1} liefert, kann das ein richtig guter Deal werden.",
                        'Preis/Timing passt das für euch?',
                        'Bin gespannt, wie er ins System passt.',
                        'Wir brauchen eher andere Baustellen…',
                        'Bitte ohne Drama: abwarten und sehen.',
                        'Wenn das stimmt, mega Transfer. Passt perfekt ins System.',
                        'Viel zu teuer. Für das Geld kriegst du zwei bessere Spieler.',
                        'Kommt drauf an, ob wir ihn richtig einsetzen. Sonst Flop.',
                        'Warum holen wir keinen jungen Spieler statt so einem?',
                        'Hab gehört, Deal ist fast durch 👀',
                        'Früher hätten wir solche Transfers nie gemacht…'
                );
                $out = array();
                $prevAuthor = '';

                // Ensure first post always contains the concrete transfer line.
                $first = self::renderTitleTemplate($base[0], array('sp1' => $sp1, 'ma1' => $ma1, 'team' => $team));
                $first = self::mysqlUtf8Safe($first);
                $out[] = array(
                        'author' => self::randomName(),
                        'archetype' => 'mixed',
                        'tone' => self::tone(),
                        'mood' => $mood,
                        'content' => $first,
                        'votes_up' => mt_rand(2, 18),
                        'votes_down' => mt_rand(0, 10),
                );

                for ($i = 1; $i < $want; $i++) {
                        $author = self::randomName();
                        if ($author === $prevAuthor && $want > 1) $author = self::randomName();
                        $prevAuthor = $author;
                        $content = self::renderTitleTemplate($base[$i % count($base)], array('sp1' => $sp1, 'ma1' => $ma1, 'team' => $team));
                        $content = self::mysqlUtf8Safe($content);
                        $out[] = array(
                                'author' => $author,
                                'archetype' => ($i % 3 === 0 ? 'stats' : ($i % 3 === 1 ? 'emotional' : 'mixed')),
                                'tone' => self::tone(),
                                'mood' => $mood,
                                'content' => $content,
                                'votes_up' => mt_rand(0, 28),
                                'votes_down' => mt_rand(0, 18),
                        );
                }
                return $out;
        }

        public static function onTransferCompleted(WebSoccer $websoccer, DbConnection $db, $transferId, $buyerClubId, $sellerClubId, $playerName, $amount, $isLoan) {
                self::ensureSchema($db);
                if (!self::isEnabled()) return;
                $transferId = (int) $transferId;
                $buyerClubId = (int) $buyerClubId;
                $sellerClubId = (int) $sellerClubId;
                $playerName = trim((string) $playerName);
                $amount = (int) $amount;
                $isLoan = $isLoan ? true : false;
                if ($playerName === '' || ($buyerClubId < 1 && $sellerClubId < 1)) return;

                $currency = (string) getConfig('game_currency');
                $feeStr = $isLoan ? ('Leihe' . ($amount > 0 ? (' (' . number_format($amount, 0, ',', ' ') . ' ' . $currency . ')') : '')) : ($amount > 0 ? (number_format($amount, 0, ',', ' ') . ' ' . $currency) : 'ablösefrei');

                try {
                        // buyer perspective
                        if ($buyerClubId > 0) {
                                self::createTransferThreadIfManaged($websoccer, $db, $transferId, $buyerClubId, $sellerClubId, $playerName, $feeStr, 'IN');
                        }
                        // seller perspective
                        if ($sellerClubId > 0) {
                                self::createTransferThreadIfManaged($websoccer, $db, $transferId, $sellerClubId, $buyerClubId, $playerName, $feeStr, 'OUT');
                        }
                } catch (Throwable $e) {
                        self::debugLogDb($db, 'onTransferCompleted failed transfer=' . (int) $transferId . ' buyer=' . (int) $buyerClubId . ' seller=' . (int) $sellerClubId . ' err=' . $e->getMessage());
                }
        }

        /**
         * Journalist rumor in Social Feed -> forum discussion thread.
         * Uses fallback (no GPT) to avoid external dependency in core feed flow.
         */
        public static function onJournalistRumor(DbConnection $db, $targetClubId, $originClubId, $rumorText, $createdAt = null) {
                self::ensureSchema($db);
                if (!self::isEnabled()) return;
                $teamId = (int) ($targetClubId > 0 ? $targetClubId : $originClubId);
                if ($teamId < 1) return;
                $rumorText = trim((string) $rumorText);
                if ($rumorText === '') return;
                $createdAt = ($createdAt === null) ? (int) getNowAsTimestamp() : (int) $createdAt;

                // Rumors should show up for the club forum even if not managed.
                $r = $db->querySelect('user_id, name', 'verein', 'id = %d', (int) $teamId, 1);
                $team = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                if (!$team) return;

                if (self::weeklyLimitEnabled()) {
                        $weeklyMax = self::maxThreadsPerWeek();
                        if ($weeklyMax > 0 && self::countThreadsWithinWeek($db, $teamId) >= $weeklyMax) {
                                return;
                        }
                }

                $targetCatKey = self::isYouthOrReserveRumor($rumorText) ? 'youth' : 'transfers';
                $catId = self::categoryIdByKey($db, $targetCatKey);
                if ($catId < 1) {
                        $catId = self::categoryIdByKey($db, 'general');
                }
                if ($catId < 1) {
                        return;
                }

                $eventKey = 'rumor:' . md5((string) $teamId . '|' . (string) $createdAt . '|' . mb_substr($rumorText, 0, 120, 'UTF-8'));
                if (!self::logOnce($db, $teamId, $eventKey)) {
                        return;
                }

                $title = 'Gerücht: ' . mb_substr($rumorText, 0, 110, 'UTF-8');
                $title = self::mysqlUtf8SafeLen($title, 140);

                $lc = self::resolveLeagueAndCountry($db, $teamId);
                $leagueId = (int) ($lc['league_id'] ?? 0);
                $countryCode = (string) ($lc['country_code'] ?? 'GLOBAL');

                $threadData = array(
                        'team_id' => (string) (int) $teamId,
                        'league_id' => ($leagueId > 0 ? (string) $leagueId : null),
                        'country_code' => ($countryCode !== '' ? $countryCode : null),
                        'category_id' => (string) (int) $catId,
                        'title' => $title,
                        'mood' => 'neutral',
                        'mood_score' => '0',
                        'trigger_type' => 'rumor',
                        'match_id' => null,
                        'created_at' => (string) $createdAt,
                        'last_activity_at' => (string) $createdAt,
                );
                $threadData = self::withOptionalMetaJson($db, self::T_THREAD, $threadData, self::buildThreadMetaJson(array(
                        'type' => 'rumor',
                        'text' => mb_substr($rumorText, 0, 180, 'UTF-8')
                )));
                $threadId = self::insertFanforumThread($db, $threadData);

                // Seed posts
                $want = self::desiredPostCount();
                $base = array(
                        $rumorText,
                        'Wenn das stimmt, wäre das ein Statement.',
                        'Quelle? Klingt nach klassischem Journalisten-Gerücht.',
                        'Bitte nicht wieder so ein Ablenkungsmanöver…',
                        'Passt das überhaupt zu unserem Kader?',
                );
                $last = $createdAt;
                for ($i = 0; $i < $want; $i++) {
                        $ts = $createdAt + (($i + 1) * 5);
                        $last = $ts;
                        $postData = array(
                                'thread_id' => (string) (int) $threadId,
                                'author_name' => self::randomName(),
                                'archetype' => 'mixed',
                                'tone' => self::tone(),
                                'mood' => 'neutral',
                                'content' => self::mysqlUtf8Safe((string) $base[$i % count($base)]),
                                'votes_up' => (string) mt_rand(0, 22),
                                'votes_down' => (string) mt_rand(0, 14),
                                'is_gpt' => '0',
                                'created_at' => (string) $ts,
                        );
                        $postData = self::withOptionalMetaJson($db, self::T_POST, $postData, null);
                        $db->queryInsert($postData, self::T_POST);
                }
                self::updateFanforumThreadColumns($db, array('last_activity_at' => (string) $last), 'id = %d', (int) $threadId);
        }

        private static function createTransferThreadIfManaged(WebSoccer $websoccer, DbConnection $db, $transferId, $teamId, $otherId, $playerName, $feeStr, $dirKey) {
                $r = $db->querySelect('user_id, name', 'verein', 'id = %d', (int) $teamId, 1);
                $team = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                if (!$team) return;

                if (self::weeklyLimitEnabled()) {
                        $weeklyMax = self::maxThreadsPerWeek();
                        if ($weeklyMax > 0 && self::countThreadsWithinWeek($db, $teamId) >= $weeklyMax) {
                                return;
                        }
                }

                $catId = self::categoryIdByKey($db, 'transfers');
                if ($catId < 1) {
                        return;
                }

                $eventKey = 'transfer:' . (int) $transferId . ':team:' . (int) $teamId;
                if (!self::logOnce($db, $teamId, $eventKey)) {
                        return;
                }

                $lc = self::resolveLeagueAndCountry($db, $teamId);
                $leagueId = (int) ($lc['league_id'] ?? 0);
                $countryCode = (string) ($lc['country_code'] ?? 'GLOBAL');

                $otherName = '';
                if ((int) $otherId > 0) {
                        $rr = $db->querySelect('name', 'verein', 'id = %d', (int) $otherId, 1);
                        $opp = $rr ? $rr->fetch_array() : null;
                        if ($rr) { $rr->free(); }
                        $otherName = $opp && isset($opp['name']) ? (string) $opp['name'] : '';
                }

                $mood = ($dirKey === 'IN') ? 'positive' : (($dirKey === 'OUT') ? 'negative' : 'neutral');
                $moodScore = ($dirKey === 'IN') ? 25 : (($dirKey === 'OUT') ? -25 : 0);
                $transferTriggerKey = ($dirKey === 'OUT') ? 'TRANSFER_STAR_SOLD' : 'TRANSFER_SIGNING';

                $teamName = (string) ($team['name'] ?? '');
                $title = '';
                if (self::eventEngineEnabled() && self::ensureSimulationCatalogLoaded()) {
                        $title = self::pickNonRepeatingTitle($db, $teamId, $transferTriggerKey, array(
                                'sp1' => (string) $playerName,
                                'ma1' => self::teamManagerName($db, $teamId),
                                'team' => $teamName,
                                'opp' => $otherName,
                                'score' => $feeStr,
                                'minute' => ''
                        ));
                }
                if ($title === '') {
                        $title = self::transferTitleFromExamples($db, $teamId, $dirKey, $teamName, (string) $playerName);
                }
                if ($title === '') {
                        $title = ($dirKey === 'IN' ? '🔁 ' : '📤 ') . $playerName . ' – ' . ($dirKey === 'IN' ? 'neuer Spieler' : 'weg') . ' (' . $feeStr . ')';
                }
                $title = self::mysqlUtf8SafeLen($title, 140);
                $now = (int) $websoccer->getNowAsTimestamp();

                $threadData = array(
                        'team_id' => (string) (int) $teamId,
                        'league_id' => ($leagueId > 0 ? (string) $leagueId : null),
                        'country_code' => ($countryCode !== '' ? $countryCode : null),
                        'category_id' => (string) (int) $catId,
                        'title' => $title,
                        'mood' => $mood,
                        'mood_score' => (string) (int) $moodScore,
                        'trigger_type' => 'transfer',
                        'match_id' => null,
                        'created_at' => (string) $now,
                        'last_activity_at' => (string) $now,
                );
                $threadData = self::withOptionalMetaJson($db, self::T_THREAD, $threadData, self::buildThreadMetaJson(array(
                        'type' => 'transfer',
                        'dir' => (string) $dirKey,
                        'player' => (string) $playerName,
                        'fee' => (string) $feeStr,
                        'other' => (string) $otherName
                )));
                $threadId = self::insertFanforumThread($db, $threadData);

                $posts = null;
                $isGpt = 0;
                if (self::gptEnabled() && strlen(self::gptKey()) > 10) {
                        $obj = self::generatePostsWithGpt(self::gptKey(), self::gptModel(), self::gptTemperature(), self::buildGptPromptForTransfer($teamName, $playerName, $otherName, $feeStr, $dirKey, $countryCode));
                        if (is_array($obj)) {
                                $posts = $obj;
                                $isGpt = 1;
                        }
                }
                if (!is_array($posts)) {
                        if (self::eventEngineEnabled() && self::ensureSimulationCatalogLoaded()) {
                                $configs = FanForumSimulationCatalog::triggerConfigs();
                                $trigger = isset($configs[$transferTriggerKey]) ? $configs[$transferTriggerKey] : array('cat' => 'transfers', 'chance' => 70, 'relevance' => 65, 'mood' => $moodScore);
                                $trigger['key'] = $transferTriggerKey;
                                $posts = self::personaPostsForTrigger($trigger, array(
                                        'sp1' => (string) $playerName,
                                        'ma1' => self::teamManagerName($db, $teamId),
                                        'team' => $teamName,
                                        'opp' => $otherName,
                                        'score' => $feeStr,
                                        'minute' => ''
                                ), self::fanStructureForTeam($db, $teamId), $mood, (int) ($trigger['relevance'] ?? 65));
                                $isGpt = 0;
                        }
                        if (!is_array($posts) || !count($posts)) {
                                $posts = self::fallbackPostsForTransfer($teamName, $playerName, $otherName, $feeStr, $dirKey, $countryCode, array(
                                        'sp1' => (string) $playerName,
                                        'ma1' => self::teamManagerName($db, $teamId),
                                        'team' => $teamName
                                ));
                                $isGpt = 0;
                        }
                }

                $last = $now;
                $i = 0;
                foreach ($posts as $p) {
                        if (!is_array($p)) continue;
                        $author = substr(trim((string) ($p['author'] ?? self::randomName())), 0, 64);
                        if ($author === '') $author = self::randomName();
                        $content = trim((string) ($p['content'] ?? ''));
                        $content = self::mysqlUtf8Safe($content);
                        if ($content === '') continue;
                        $i++;
                        $ts = $now + ($i * 6);
                        $last = $ts;
                        $postData = array(
                                'thread_id' => (string) (int) $threadId,
                                'author_name' => $author,
                                'archetype' => substr(trim((string) ($p['archetype'] ?? 'mixed')), 0, 24),
                                'tone' => substr(trim((string) ($p['tone'] ?? self::tone())), 0, 24),
                                'mood' => in_array((string) ($p['mood'] ?? $mood), array('positive','neutral','negative'), true) ? (string) ($p['mood'] ?? $mood) : $mood,
                                'content' => $content,
                                'votes_up' => (string) max(0, (int) ($p['votes_up'] ?? mt_rand(0, 24))),
                                'votes_down' => (string) max(0, (int) ($p['votes_down'] ?? mt_rand(0, 14))),
                                'is_gpt' => (string) $isGpt,
                                'created_at' => (string) $ts,
                        );
                        $postData = self::withOptionalMetaJson($db, self::T_POST, $postData, null);
                        $db->queryInsert($postData, self::T_POST);
                }

                self::updateFanforumThreadColumns($db, array('last_activity_at' => (string) $last), 'id = %d', (int) $threadId);
                self::adjustFanPopularityByMood($db, $teamId, $moodScore);
        }

        private static function adjustFanPopularityByMood(DbConnection $db, $teamId, $moodScore) {
                $max = self::fanpopDeltaMax();
                if ($max < 1) return 0;
                $delta = 0;
                if ($moodScore >= 18) $delta = min($max, 1 + (int) floor($moodScore / 35));
                if ($moodScore <= -18) $delta = -min($max, 1 + (int) floor(abs($moodScore) / 35));
                if ($delta === 0) return 0;

                // Prefer user.fanbeliebtheit of manager.
                $r = $db->querySelect('user_id', 'verein', 'id = %d', (int) $teamId, 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                $uid = $row ? (int) ($row['user_id'] ?? 0) : 0;
                if ($uid > 0) {
                        $fr = $db->querySelect('fanbeliebtheit', 'user', 'id = %d', $uid, 1);
                        $f = $fr ? $fr->fetch_array() : null;
                        if ($fr) { $fr->free(); }
                        $cur = $f ? (int) ($f['fanbeliebtheit'] ?? 50) : 50;
                        $new = max(1, min(99, $cur + $delta));
                        $db->queryUpdate(array('fanbeliebtheit' => (string) $new), 'user', 'id = %d', $uid);
                        return $delta;
                }

                // Fallback to verein.fanbeliebtheit if present.
                @$db->connection->query('UPDATE verein SET fanbeliebtheit = GREATEST(1, LEAST(99, fanbeliebtheit + (' . (int) $delta . '))) WHERE id = ' . (int) $teamId);
                return $delta;
        }

        /**
         * Create match discussion thread after simulation.
         */
        public static function onMatchCompleted(WebSoccer $websoccer, DbConnection $db, $matchId, $homeTeamId, $guestTeamId, $homeGoals, $guestGoals) {
                self::ensureSchema($db);
                if (!self::isEnabled() || ((int) getConfig('fanforum_after_match_enabled', 1) !== 1)) return;
                // Optional: include friendlies. Default: enabled.
                $includeFriendlies = ((int) getConfig('fanforum_include_friendlies', 1) === 1);

                $matchId = (int) $matchId;
                $homeTeamId = (int) $homeTeamId;
                $guestTeamId = (int) $guestTeamId;
                if ($homeTeamId < 1 || $guestTeamId < 1) return;

                if (!$includeFriendlies) {
                        $r = $db->querySelect('spieltyp', 'spiel', 'id = %d', $matchId, 1);
                        $row = $r ? $r->fetch_array() : null;
                        if ($r) { $r->free(); }
                        $typ = $row ? (string) ($row['spieltyp'] ?? '') : '';
                        if ($typ === 'Freundschaft') {
                                return;
                        }
                }

                try {
                        self::createMatchThreadIfManaged($websoccer, $db, $matchId, $homeTeamId, $guestTeamId, (int) $homeGoals, (int) $guestGoals, true);
                        self::createMatchThreadIfManaged($websoccer, $db, $matchId, $guestTeamId, $homeTeamId, (int) $guestGoals, (int) $homeGoals, false);

                        // Lifecycle simulation: story threads that evolve across matchdays.
                        self::handleLifecycleAfterMatch($websoccer, $db, $matchId, $homeTeamId, (int) $homeGoals, (int) $guestGoals);
                        self::handleLifecycleAfterMatch($websoccer, $db, $matchId, $guestTeamId, (int) $guestGoals, (int) $homeGoals);

                        // Ambient threads: small chance for "forum life" even without events.
                        self::createAmbientThreadIfAllowed($websoccer, $db, $homeTeamId, $matchId);
                        self::createAmbientThreadIfAllowed($websoccer, $db, $guestTeamId, $matchId);
                        // Keep Off-Topic alive if it stayed empty for too long.
                        self::createOfftopicHeartbeatIfEmpty($websoccer, $db, $homeTeamId, $matchId);
                        self::createOfftopicHeartbeatIfEmpty($websoccer, $db, $guestTeamId, $matchId);
                } catch (Throwable $e) {
                        self::debugLogDb($db, 'onMatchCompleted failed match=' . (int) $matchId . ' err=' . $e->getMessage());
                }
        }

        private static function handleLifecycleAfterMatch(WebSoccer $websoccer, DbConnection $db, $matchId, $teamId, $goalsFor, $goalsAgainst) {
                $teamId = (int) $teamId;
                $matchId = (int) $matchId;
                if ($teamId < 1 || $matchId < 1) return;

                $meta = self::matchMeta($db, $matchId);
                $seasonId = (int) ($meta['season_id'] ?? 0);
                $matchday = (int) ($meta['matchday'] ?? 0);

                // Determine result: -1 loss, 0 draw, +1 win
                $res = 0;
                if ((int) $goalsFor > (int) $goalsAgainst) $res = 1;
                else if ((int) $goalsFor < (int) $goalsAgainst) $res = -1;

                $teamRow = $db->querySelect('name', 'verein', 'id=%d', $teamId, 1);
                $team = $teamRow ? $teamRow->fetch_array() : null;
                if ($teamRow) { $teamRow->free(); }
                $teamName = $team ? (string) ($team['name'] ?? '') : '';
                if ($teamName === '') $teamName = 'Team #' . $teamId;

                $state = self::getTeamState($db, $teamId, $seasonId);
                $moodLevel = $state ? (int) ($state['mood_level'] ?? 0) : 0;
                $losing = $state ? (int) ($state['losing_streak'] ?? 0) : 0;
                $unbeaten = $state ? (int) ($state['unbeaten_streak'] ?? 0) : 0;
                $unrest = $state ? (int) ($state['unrest_flag'] ?? 0) : 0;

                if ($res < 0) { $losing++; $unbeaten = 0; }
                else if ($res > 0) { $unbeaten++; $losing = 0; }
                else { /* draw */ $unbeaten = max(0, $unbeaten); $losing = max(0, $losing); }

                // Mood level evolves like your story: losing streak deepens, wins recover.
                if ($res < 0) $moodLevel = max(-2, $moodLevel - 1);
                else if ($res > 0) $moodLevel = min(2, $moodLevel + 1);
                else $moodLevel = max(-1, min(1, $moodLevel + ($moodLevel < 0 ? 0 : 0))); // keep

                // Unrest flag becomes active after first defeat / criticism phase.
                if ($res < 0 && $matchday >= 1) $unrest = 1;
                if ($res > 0 && $unbeaten >= 2) $unrest = 0;

                self::upsertTeamState($db, array(
                        'team_id' => (string) $teamId,
                        'season_id' => (string) $seasonId,
                        'matchday' => (string) $matchday,
                        'mood_level' => (string) $moodLevel,
                        'unrest_flag' => (string) $unrest,
                        'losing_streak' => (string) max(0, $losing),
                        'unbeaten_streak' => (string) max(0, $unbeaten),
                        'last_result' => (string) $res,
                        'last_match_id' => (string) $matchId,
                        'updated_at' => (string) $websoccer->getNowAsTimestamp()
                ));

                $sp1 = self::pickPlayerNameForMatch($db, $matchId, $teamId);
                $ma1 = self::teamManagerName($db, $teamId);
                $vars = array('sp1' => $sp1, 'ma1' => $ma1, 'team' => $teamName);

                // Create/update special evolving threads.
                $catMood = (int) self::categoryIdByKey($db, 'mood');
                $catTactics = (int) self::categoryIdByKey($db, 'tactics');
                $catYouth = (int) self::categoryIdByKey($db, 'youth');
                $catOff = (int) self::categoryIdByKey($db, 'offtopic');

                // After first loss: bench/star discussion
                if ($res < 0 && $losing === 1 && $catTactics > 0) {
                        $trendKey = 'bench_sp1';
                        $existing = self::findLatestLifecycleThread($db, $teamId, $trendKey, $seasonId);
                        if (!$existing) {
                                $title = self::renderTitleTemplate('Warum sitzt {sp1} auf der Bank?', $vars);
                                $now = (int) $websoccer->getNowAsTimestamp();
                                $threadData = array(
                                        'team_id' => (string) $teamId,
                                        'category_id' => (string) $catTactics,
                                        'title' => self::mysqlUtf8SafeLen($title, 140),
                                        'mood' => 'negative',
                                        'mood_score' => '-25',
                                        'trend_key' => $trendKey,
                                        'trigger_type' => 'lifecycle',
                                        'match_id' => (string) $matchId,
                                        'created_season_id' => ($seasonId > 0 ? (string) $seasonId : null),
                                        'created_matchday' => ($matchday > 0 ? (string) $matchday : null),
                                        'activity_score' => '60',
                                        'is_trending' => '1',
                                        'trending_until' => (string) ($now + 3600),
                                        'created_at' => (string) $now,
                                        'last_activity_at' => (string) $now,
                                );
                                $threadData = self::withOptionalMetaJson($db, self::T_THREAD, $threadData, self::buildThreadMetaJson(array(
                                                'type' => 'lifecycle',
                                                'trend' => (string) $trendKey,
                                                'reason' => 'bench_discussion',
                                                'match_id' => (int) $matchId,
                                                'season_id' => (int) $seasonId,
                                                'matchday' => (int) $matchday,
                                                'sp1' => (string) $sp1,
                                                'ma1' => (string) $ma1
                                )));
                                $tid = self::insertFanforumThread($db, $threadData);
                                $posts = self::fallbackPostsForMatch($teamName, '', '', 'negative', 'GLOBAL', $vars);
                                self::appendPostsToThread($db, (int) $tid, array_slice($posts, 0, 6), 0);
                        }
                }
                // Heavy defeat should trigger immediate tactical debate (even on matchday 1).
                if ($res < 0 && ((int) $goalsAgainst - (int) $goalsFor) >= 4 && $catTactics > 0) {
                        $trendKey = 'tactics_heavy_loss';
                        $existingHeavy = self::findLatestLifecycleThread($db, $teamId, $trendKey, $seasonId);
                        if (!$existingHeavy) {
                                $titleHeavy = self::renderTitleTemplate('Taktik-Desaster nach ' . (int) $goalsFor . ':' . (int) $goalsAgainst . ' – was hat {ma1} geplant?', $vars);
                                $nowHeavy = (int) $websoccer->getNowAsTimestamp();
                                $threadDataHeavy = array(
                                        'team_id' => (string) $teamId,
                                        'category_id' => (string) $catTactics,
                                        'title' => self::mysqlUtf8SafeLen($titleHeavy, 140),
                                        'mood' => 'negative',
                                        'mood_score' => '-55',
                                        'trend_key' => $trendKey,
                                        'trigger_type' => 'lifecycle',
                                        'match_id' => (string) $matchId,
                                        'created_season_id' => ($seasonId > 0 ? (string) $seasonId : null),
                                        'created_matchday' => ($matchday > 0 ? (string) $matchday : null),
                                        'activity_score' => '82',
                                        'is_trending' => '1',
                                        'trending_until' => (string) ($nowHeavy + 7200),
                                        'created_at' => (string) $nowHeavy,
                                        'last_activity_at' => (string) $nowHeavy,
                                );
                                $threadDataHeavy = self::withOptionalMetaJson($db, self::T_THREAD, $threadDataHeavy, self::buildThreadMetaJson(array(
                                        'type' => 'lifecycle',
                                        'trend' => (string) $trendKey,
                                        'reason' => 'heavy_loss',
                                        'score' => (string) ((int) $goalsFor . ':' . (int) $goalsAgainst),
                                        'match_id' => (int) $matchId,
                                        'season_id' => (int) $seasonId,
                                        'matchday' => (int) $matchday
                                )));
                                $tidHeavy = self::insertFanforumThread($db, $threadDataHeavy);
                                $postsHeavy = array(
                                        array('author' => 'TaktikNerd', 'archetype' => 'stats', 'tone' => self::tone(), 'mood' => 'negative', 'content' => self::renderTitleTemplate('So ein Ergebnis darf nie passieren. Pressinghöhe und Restverteidigung waren völlig offen.', $vars), 'votes_up' => 18, 'votes_down' => 4),
                                        array('author' => 'AnalysePro', 'archetype' => 'mixed', 'tone' => self::tone(), 'mood' => 'negative', 'content' => self::renderTitleTemplate('Das ist keine Tagesform, das ist ein klarer Planungsfehler vom Staff.', $vars), 'votes_up' => 15, 'votes_down' => 6),
                                        array('author' => 'Supporter', 'archetype' => 'mixed', 'tone' => self::tone(), 'mood' => 'neutral', 'content' => self::renderTitleTemplate('Bitte jetzt sofort reagieren: Formation prüfen, Rollen anpassen, dann neu aufbauen.', $vars), 'votes_up' => 11, 'votes_down' => 3),
                                );
                                self::appendPostsToThread($db, $tidHeavy, $postsHeavy, 0);
                        }
                }

                // After 2 losses: coach out + locker room unrest.
                if ($res < 0 && $losing >= 2) {
                        if ($catMood > 0) {
                                $trendKey = 'coach_out';
                                $thr = self::findLatestLifecycleThread($db, $teamId, $trendKey, $seasonId);
                                $title = self::renderTitleTemplate('{ma1} raus?!', $vars);
                                $now = (int) $websoccer->getNowAsTimestamp();
                                if (!$thr) {
                                        $threadData = array(
                                                'team_id' => (string) $teamId,
                                                'category_id' => (string) $catMood,
                                                'title' => self::mysqlUtf8SafeLen($title, 140),
                                                'mood' => 'negative',
                                                'mood_score' => '-60',
                                                'trend_key' => $trendKey,
                                                'trigger_type' => 'lifecycle',
                                                'match_id' => (string) $matchId,
                                                'created_season_id' => ($seasonId > 0 ? (string) $seasonId : null),
                                                'created_matchday' => ($matchday > 0 ? (string) $matchday : null),
                                                'activity_score' => '85',
                                                'is_trending' => '1',
                                                'trending_until' => (string) ($now + 7200),
                                                'created_at' => (string) $now,
                                                'last_activity_at' => (string) $now,
                                        );
                                        $threadData = self::withOptionalMetaJson($db, self::T_THREAD, $threadData, self::buildThreadMetaJson(array(
                                                        'type' => 'lifecycle',
                                                        'trend' => (string) $trendKey,
                                                        'reason' => 'losing_streak',
                                                        'losing_streak' => (int) $losing,
                                                        'match_id' => (int) $matchId,
                                                        'season_id' => (int) $seasonId,
                                                        'matchday' => (int) $matchday,
                                                        'sp1' => (string) $sp1,
                                                        'ma1' => (string) $ma1
                                        )));
                                        $tid = self::insertFanforumThread($db, $threadData);
                                        $posts = self::fallbackPostsForMatch($teamName, '', '', 'negative', 'GLOBAL', $vars);
                                        self::appendPostsToThread($db, (int) $tid, array_slice($posts, 0, 8), 0);
                                } else {
                                        // Escalate: add a few more posts
                                        $posts = self::fallbackPostsForMatch($teamName, '', '', 'negative', 'GLOBAL', $vars);
                                        self::appendPostsToThread($db, (int) ($thr['id'] ?? 0), array_slice($posts, 0, 4), 0);
                                        self::updateFanforumThreadColumns($db, array('activity_score' => (string) min(100, 70 + ($losing * 10)), 'is_trending' => '1', 'trending_until' => (string) ($now + 5400)), 'id = %d', (int) ($thr['id'] ?? 0));
                                }
                        }
                        if ($catMood > 0) {
                                $trendKey = 'locker_rumor';
                                $thr = self::findLatestLifecycleThread($db, $teamId, $trendKey, $seasonId);
                                $title = self::renderTitleTemplate('Kabine gegen den Trainer?', $vars);
                                $now = (int) $websoccer->getNowAsTimestamp();
                                if (!$thr) {
                                        $threadData = array(
                                                'team_id' => (string) $teamId,
                                                'category_id' => (string) $catMood,
                                                'title' => self::mysqlUtf8SafeLen($title, 140),
                                                'mood' => 'negative',
                                                'mood_score' => '-40',
                                                'trend_key' => $trendKey,
                                                'trigger_type' => 'lifecycle',
                                                'match_id' => (string) $matchId,
                                                'created_season_id' => ($seasonId > 0 ? (string) $seasonId : null),
                                                'created_matchday' => ($matchday > 0 ? (string) $matchday : null),
                                                'activity_score' => '75',
                                                'is_trending' => '1',
                                                'trending_until' => (string) ($now + 5400),
                                                'created_at' => (string) $now,
                                                'last_activity_at' => (string) $now,
                                        );
                                        $threadData = self::withOptionalMetaJson($db, self::T_THREAD, $threadData, self::buildThreadMetaJson(array(
                                                        'type' => 'lifecycle',
                                                        'trend' => (string) $trendKey,
                                                        'reason' => 'locker_room_unrest',
                                                        'unrest_flag' => (int) $unrest,
                                                        'losing_streak' => (int) $losing,
                                                        'match_id' => (int) $matchId,
                                                        'season_id' => (int) $seasonId,
                                                        'matchday' => (int) $matchday,
                                                        'sp1' => (string) $sp1,
                                                        'ma1' => (string) $ma1
                                        )));
                                        $tid = self::insertFanforumThread($db, $threadData);
                                        $rumorPosts = array(
                                                array('author' => 'InsiderX', 'archetype' => 'mixed', 'tone' => self::tone(), 'mood' => 'negative', 'content' => self::renderTitleTemplate('Hab gehört, einige Spieler sind unzufrieden mit ihrer Rolle.', $vars), 'votes_up' => 14, 'votes_down' => 6),
                                                array('author' => 'KabinenFluesterer', 'archetype' => 'veteran', 'tone' => self::tone(), 'mood' => 'negative', 'content' => self::renderTitleTemplate('Führungsspieler sollen sich intern beschwert haben…', $vars), 'votes_up' => 9, 'votes_down' => 4),
                                                array('author' => 'DramaAlert', 'archetype' => 'emotional', 'tone' => self::tone(), 'mood' => 'negative', 'content' => self::renderTitleTemplate('Das erklärt die Leistung auf dem Platz.', $vars), 'votes_up' => 10, 'votes_down' => 3),
                                                array('author' => 'Hopeful', 'archetype' => 'mixed', 'tone' => self::tone(), 'mood' => 'neutral', 'content' => self::renderTitleTemplate('Vielleicht wird das auch übertrieben…', $vars), 'votes_up' => 6, 'votes_down' => 5),
                                        );
                                        self::appendPostsToThread($db, (int) $tid, $rumorPosts, 0);
                                }
                        }
                }

                // After comeback wins: calm down coach-out thread with updated title + softer posts.
                if ($res > 0 && $unbeaten >= 2) {
                        $thr = self::findLatestLifecycleThread($db, $teamId, 'coach_out', $seasonId);
                        if ($thr) {
                                $now = (int) $websoccer->getNowAsTimestamp();
                                $newTitle = self::renderTitleTemplate('Trainer doch noch die Lösung?', $vars);
                                self::updateFanforumThreadColumns($db, array('title' => self::mysqlUtf8SafeLen($newTitle, 140), 'mood' => 'neutral', 'mood_score' => '0', 'is_trending' => '0', 'activity_score' => '30'), 'id = %d', (int) ($thr['id'] ?? 0));
                                $calm = array(
                                        array('author' => 'Realist', 'archetype' => 'stats', 'tone' => self::tone(), 'mood' => 'neutral', 'content' => 'Zwei Siege sind gut – aber jetzt zählt Konstanz.', 'votes_up' => 9, 'votes_down' => 2),
                                        array('author' => 'Optimist07', 'archetype' => 'mixed', 'tone' => self::tone(), 'mood' => 'positive', 'content' => 'Ich hab’s gesagt: Geduld. Vielleicht kommt jetzt die Wende.', 'votes_up' => 12, 'votes_down' => 3),
                                );
                                self::appendPostsToThread($db, (int) ($thr['id'] ?? 0), $calm, 0);
                                self::updateFanforumThreadColumns($db, array('last_activity_at' => (string) $now), 'id = %d', (int) ($thr['id'] ?? 0));
                        }

                        // Calm locker room rumor thread too (often resolves after results improve).
                        $lr = self::findLatestLifecycleThread($db, $teamId, 'locker_rumor', $seasonId);
                        if ($lr) {
                                $now = (int) $websoccer->getNowAsTimestamp();
                                self::updateFanforumThreadColumns($db, array('mood' => 'neutral', 'mood_score' => '0', 'is_trending' => '0', 'activity_score' => '25'), 'id = %d', (int) ($lr['id'] ?? 0));
                                $calm2 = array(
                                        array('author' => 'Hopeful', 'archetype' => 'mixed', 'tone' => self::tone(), 'mood' => 'neutral', 'content' => 'Update: Seit die Ergebnisse stimmen, hört man deutlich weniger von „Kabinenkrach“. Vielleicht war’s doch übertrieben.', 'votes_up' => 10, 'votes_down' => 2),
                                        array('author' => 'TeamSpirit', 'archetype' => 'veteran', 'tone' => self::tone(), 'mood' => 'neutral', 'content' => 'So ein Team rückt bei Siegen zusammen. Entscheidend ist, dass es jetzt ruhig bleibt.', 'votes_up' => 8, 'votes_down' => 1),
                                );
                                self::appendPostsToThread($db, (int) ($lr['id'] ?? 0), $calm2, 0);
                                self::updateFanforumThreadColumns($db, array('last_activity_at' => (string) $now), 'id = %d', (int) ($lr['id'] ?? 0));
                        }
                }
        }

        private static function fanStructureForTeam(DbConnection $db, $teamId) {
                $defaults = array(
                        'hardcore' => 15.0,
                        'core' => 35.0,
                        'regular' => 35.0,
                        'family' => 20.0,
                        'fairweather' => 15.0,
                        'success' => 15.0,
                        'casual' => 10.0,
                        'corporate' => 5.0,
                        'mood' => 70
                );
                $teamId = (int) $teamId;
                if ($teamId < 1) return $defaults;
                try {
                        if (class_exists('FanEcosystemService')) {
                                FanEcosystemService::ensureSchema($db);
                        }
                        $q = @$db->connection->query('SELECT fan_mood, hardcore_pct, core_pct, family_pct, fairweather_pct, casual_pct, corporate_pct FROM `club_fan_profile` WHERE club_id=' . (int) $teamId . ' LIMIT 1');
                        if ($q) {
                                $row = $q->fetch_assoc();
                                $q->free();
                                if ($row) {
                                        $defaults['hardcore'] = (float) ($row['hardcore_pct'] ?? $defaults['hardcore']);
                                        $defaults['core'] = (float) ($row['core_pct'] ?? $defaults['core']);
                                        $defaults['regular'] = $defaults['core'];
                                        $defaults['family'] = (float) ($row['family_pct'] ?? $defaults['family']);
                                        $defaults['fairweather'] = (float) ($row['fairweather_pct'] ?? $defaults['fairweather']);
                                        $defaults['success'] = $defaults['fairweather'];
                                        $defaults['casual'] = (float) ($row['casual_pct'] ?? $defaults['casual']);
                                        $defaults['corporate'] = (float) ($row['corporate_pct'] ?? $defaults['corporate']);
                                        $defaults['mood'] = (int) ($row['fan_mood'] ?? $defaults['mood']);
                                }
                        }
                } catch (Throwable $e) {
                        // Optional fan structure must never block the forum.
                }
                return $defaults;
        }

        private static function isDerbyMatch(DbConnection $db, $teamId, $oppId) {
                $teamId = (int) $teamId;
                $oppId = (int) $oppId;
                if ($teamId < 1 || $oppId < 1 || $teamId === $oppId) return false;
                try {
                        if (class_exists('ClubRelationsService')) {
                                ClubRelationsService::ensureSchema($db);
                        }
                        $q = @$db->connection->query(
                                "SELECT id FROM `club_relation` WHERE relation_type='derby' AND status='accepted' "
                                . "AND ((club_a_id=" . $teamId . " AND club_b_id=" . $oppId . ") OR (club_a_id=" . $oppId . " AND club_b_id=" . $teamId . ")) LIMIT 1"
                        );
                        if ($q) {
                                $has = ($q->num_rows > 0);
                                $q->free();
                                if ($has) return true;
                        }
                } catch (Throwable $e) {
                        // fall through to league/name heuristic
                }
                $r = $db->querySelect('liga_id', 'verein', 'id IN (%d,%d)', array($teamId, $oppId), 2);
                $leagues = array();
                while ($row = $r->fetch_array()) { $leagues[] = (int) ($row['liga_id'] ?? 0); }
                $r->free();
                return count($leagues) === 2 && $leagues[0] > 0 && $leagues[0] === $leagues[1] && mt_rand(1, 100) <= 7;
        }

        private static function isTopMatch(DbConnection $db, $teamId, $oppId) {
                $teamId = (int) $teamId;
                $oppId = (int) $oppId;
                if ($teamId < 1 || $oppId < 1) return false;
                $r = $db->querySelect('id, strength', 'verein', 'id IN (%d,%d)', array($teamId, $oppId), 2);
                $vals = array();
                while ($row = $r->fetch_array()) { $vals[(int) ($row['id'] ?? 0)] = (int) ($row['strength'] ?? 0); }
                $r->free();
                $a = isset($vals[$teamId]) ? (int) $vals[$teamId] : 0;
                $b = isset($vals[$oppId]) ? (int) $vals[$oppId] : 0;
                return ($a >= 68 && $b >= 68) || (($a + $b) >= 140);
        }

        private static function collectMatchFanforumTriggers(DbConnection $db, $matchId, $teamId, $oppId, $goalsFor, $goalsAgainst, $isHomePerspective) {
                if (!self::ensureSimulationCatalogLoaded()) return array();
                $configs = FanForumSimulationCatalog::triggerConfigs();
                $out = array();
                $add = function($key, $bonus = 0) use (&$out, $configs) {
                        if (!isset($configs[$key])) return;
                        $cfg = $configs[$key];
                        $cfg['key'] = $key;
                        $cfg['relevance'] = max(1, min(100, (int) ($cfg['relevance'] ?? 40) + (int) $bonus));
                        $out[$key] = $cfg;
                };

                $gf = (int) $goalsFor;
                $ga = (int) $goalsAgainst;
                $diff = $gf - $ga;
                $total = $gf + $ga;

                if ($diff > 0) $add('MATCH_WIN', min(18, $diff * 5));
                else if ($diff < 0) $add('MATCH_LOSS', min(18, abs($diff) * 5));
                else $add('MATCH_DRAW', $total >= 4 ? 12 : 0);

                if ($diff >= 3) $add('MATCH_BIG_WIN', min(12, $diff * 3));
                if ($diff <= -3) $add('MATCH_HEAVY_LOSS', min(12, abs($diff) * 3));
                if ($diff === -1) $add('MATCH_CLOSE_DEFEAT', 4);
                if (!$isHomePerspective && $diff > 0) $add('MATCH_AWAY_WIN', 5);
                if ($isHomePerspective && $diff < 0) $add('MATCH_HOME_LOSS', 8);
                if ($total >= 5) $add('MATCH_HIGH_SCORING', min(18, ($total - 4) * 5));
                if ($ga === 0 && $gf > 0) $add('MATCH_CLEAN_SHEET', min(15, $gf * 4));
                if ($diff >= 2 && $ga === 0) $add('MATCH_DOMINANT', 8);

                $r = $db->querySelect('id, strength', 'verein', 'id IN (%d,%d)', array((int) $teamId, (int) $oppId), 2);
                $strengths = array();
                while ($row = $r->fetch_array()) { $strengths[(int) ($row['id'] ?? 0)] = (int) ($row['strength'] ?? 0); }
                $r->free();
                $ownStrength = isset($strengths[(int) $teamId]) ? (int) $strengths[(int) $teamId] : 0;
                $oppStrength = isset($strengths[(int) $oppId]) ? (int) $strengths[(int) $oppId] : 0;
                if ($diff > 0 && $oppStrength >= $ownStrength + 8) $add('MATCH_UPSET_WIN', min(12, $oppStrength - $ownStrength));
                if ($diff < 0 && $ownStrength >= $oppStrength + 8) $add('MATCH_UPSET_LOSS', min(12, $ownStrength - $oppStrength));

                $isDerby = self::isDerbyMatch($db, $teamId, $oppId);
                if ($isDerby && $diff > 0) $add('DERBY_WIN', 4);
                else if ($isDerby && $diff < 0) $add('DERBY_LOSS', 4);
                else if ($isDerby) $add('DERBY_DRAW', 4);

                if (!$isDerby && self::isTopMatch($db, $teamId, $oppId)) {
                        if ($diff > 0) $add('TOP_MATCH_WIN', 3);
                        if ($diff < 0) $add('TOP_MATCH_LOSS', 3);
                }

                if ($diff < 0) {
                        $add('TACTIC_CRITICISM', abs($diff) >= 2 ? 10 : 0);
                        $add('FORMATION_CRITICISM', 0);
                        if (mt_rand(1, 100) <= 45) $add('SUBSTITUTION_CRITICISM', 0);
                        if ($ga >= 2 && mt_rand(1, 100) <= 35) $add('PLAYER_KEEPER_ERROR', 0);
                        if (mt_rand(1, 100) <= 55) $add('PLAYER_BAD_MATCH', 0);
                } else if ($diff > 0) {
                        $add('TACTIC_PRAISE', $diff >= 2 ? 8 : 0);
                        $add('PLAYER_GREAT_MATCH', $gf >= 2 ? 6 : 0);
                        if ($gf >= 3 && mt_rand(1, 100) <= 22) $add('PLAYER_HATTRICK', 0);
                }

                if ($diff < 0 && abs($diff) === 1 && mt_rand(1, 100) <= 35) $add('LATE_GOAL_CONCEDED', 0);
                if ($diff > 0 && abs($diff) === 1 && mt_rand(1, 100) <= 30) $add('LATE_WINNER', 0);
                if ($diff > 0 && $ga >= 2 && mt_rand(1, 100) <= 25) $add('MATCH_COMEBACK_WIN', 0);
                if ($diff <= 0 && $gf >= 2 && mt_rand(1, 100) <= 25) $add('MATCH_LEAD_BLOWN', 0);
                if (mt_rand(1, 100) <= 12) $add('VAR_CONTROVERSY', 0);
                if (mt_rand(1, 100) <= 10) $add('RED_CARD', 0);

                return array_values($out);
        }

        private static function triggerChanceWithFanStructure(array $trigger, array $fanStructure) {
                $key = (string) ($trigger['key'] ?? '');
                $chance = (int) ($trigger['chance'] ?? 35);
                $hardcore = (float) ($fanStructure['hardcore'] ?? 15.0);
                $family = (float) ($fanStructure['family'] ?? 20.0);
                $success = (float) ($fanStructure['success'] ?? ($fanStructure['fairweather'] ?? 15.0));
                $corporate = (float) ($fanStructure['corporate'] ?? 5.0);
                $mood = (int) ($fanStructure['mood'] ?? 70);
                if (strpos($key, 'DERBY_') === 0) $chance += (int) round(($hardcore - 15.0) * 0.9);
                if (strpos($key, 'LOSS') !== false || strpos($key, 'CRITICISM') !== false || $key === 'BOARD_PRESSURE') $chance += (int) round(($success - 15.0) * 0.8);
                if ($key === 'TICKET_PRICE_UP' || strpos($key, 'STADIUM_') === 0) $chance += (int) round(($family - 20.0) * 0.7);
                if (strpos($key, 'TOP_MATCH') === 0 || strpos($key, 'TRANSFER_BIG') === 0) $chance += (int) round(($corporate - 5.0) * 0.9);
                if ($mood < 45 && ((int) ($trigger['mood'] ?? 0) < 0)) $chance += 10;
                if ($mood > 78 && ((int) ($trigger['mood'] ?? 0) > 0)) $chance += 7;
                return max(0, min(100, $chance));
        }

        private static function maxThreadsForMatchRelevance($relevance) {
                $relevance = (int) $relevance;
                if ($relevance >= 90) return 8;
                if ($relevance >= 80) return 6;
                if ($relevance >= 65) return 5;
                if ($relevance >= 45) return 3;
                if ($relevance >= 25) return 1;
                return 0;
        }

        private static function replyCountForRelevance($relevance) {
                $relevance = (int) $relevance;
                if ($relevance >= 90) return mt_rand(30, 60);
                if ($relevance >= 81) return mt_rand(24, 44);
                if ($relevance >= 61) return mt_rand(15, 32);
                if ($relevance >= 31) return mt_rand(7, 18);
                return mt_rand(2, 8);
        }

        private static function hasRecentSameTitle(DbConnection $db, $teamId, $title, $daysBack) {
                $teamId = (int) $teamId;
                $title = trim((string) $title);
                if ($teamId < 1 || $title === '') return false;
                $fromTs = (int) getNowAsTimestamp() - (max(1, (int) $daysBack) * 86400);
                $r = $db->querySelect('id', self::T_THREAD, "team_id = %d AND title = '%s' AND created_at >= %d", array($teamId, $title, $fromTs), 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                return $row ? true : false;
        }

        private static function pickNonRepeatingTitle(DbConnection $db, $teamId, $triggerKey, array $vars) {
                if (!self::ensureSimulationCatalogLoaded()) return '';
                $titles = FanForumSimulationCatalog::titles($triggerKey);
                $tries = max(1, min(12, count($titles)));
                for ($i = 0; $i < $tries; $i++) {
                        $tpl = self::pickTemplate($titles);
                        $title = self::mysqlUtf8SafeLen(self::renderTitleTemplate($tpl, $vars), 140);
                        if ($title !== '' && !self::hasRecentSameTitle($db, $teamId, $title, self::titleCooldownDays())) {
                                return $title;
                        }
                }
                return self::mysqlUtf8SafeLen(self::renderTitleTemplate($titles[0], $vars), 140);
        }

        private static function pickFanforumPersona(array $trigger, array $fanStructure, array $usedNames = array()) {
                if (!self::ensureSimulationCatalogLoaded()) return array('name' => self::randomName(), 'type' => 'balanced', 'fan_group' => 'regular');
                $personas = FanForumSimulationCatalog::personas();
                $key = (string) ($trigger['key'] ?? '');
                $weights = array();
                $sum = 0;
                foreach ($personas as $idx => $p) {
                        $group = (string) ($p['fan_group'] ?? 'regular');
                        $w = max(5, (float) ($p['activity'] ?? 50));
                        $w *= max(0.25, ((float) ($fanStructure[$group] ?? ($fanStructure['regular'] ?? 20.0))) / 20.0);
                        if (strpos($key, 'TACTIC') !== false || strpos($key, 'FORMATION') !== false || strpos($key, 'SUBSTITUTION') !== false) $w *= (0.4 + ((float) ($p['tactic'] ?? 50) / 70.0));
                        if (strpos($key, 'TRANSFER') !== false) $w *= (0.4 + ((float) ($p['transfer'] ?? 50) / 70.0));
                        if (strpos($key, 'DERBY') !== false || strpos($key, 'TICKET') !== false || strpos($key, 'STADIUM') !== false) $w *= (0.4 + ((float) ($p['tradition'] ?? 50) / 70.0));
                        if (strpos($key, 'LOSS') !== false || strpos($key, 'TOP_MATCH') !== false) $w *= (0.4 + ((float) ($p['success'] ?? 50) / 70.0));
                        if (in_array((string) ($p['name'] ?? ''), $usedNames, true)) $w *= 0.35;
                        $weights[$idx] = max(1, (int) round($w));
                        $sum += $weights[$idx];
                }
                if ($sum < 1) return $personas[mt_rand(0, count($personas) - 1)];
                $pick = mt_rand(1, $sum);
                $run = 0;
                foreach ($weights as $idx => $w) {
                        $run += $w;
                        if ($pick <= $run) return $personas[$idx];
                }
                return $personas[0];
        }

        private static function responseTypeForPersona(array $persona, $mood, $position) {
                $position = (int) $position;
                $aggr = (int) ($persona['aggression'] ?? 40);
                $optim = (int) ($persona['optimism'] ?? 50);
                if ($position === 0) return 'agree';
                $roll = mt_rand(1, 100);
                if ($mood === 'negative') {
                        if ($roll <= 22 + (int) ($aggr / 5)) return 'emotional';
                        if ($roll <= 45) return 'agree';
                        if ($roll <= 62 + (int) ($optim / 8)) return 'disagree';
                        if ($roll <= 78) return 'pessimistic';
                        if ($roll <= 90) return 'question';
                        return 'sarcastic';
                }
                if ($mood === 'positive') {
                        if ($roll <= 35 + (int) ($optim / 5)) return 'optimistic';
                        if ($roll <= 62) return 'agree';
                        if ($roll <= 78) return 'fact_check';
                        if ($roll <= 90) return 'question';
                        return 'disagree';
                }
                if ($roll <= 28) return 'agree';
                if ($roll <= 48) return 'disagree';
                if ($roll <= 66) return 'question';
                if ($roll <= 82) return 'fact_check';
                return 'optimistic';
        }

        private static function personaPostsForTrigger(array $trigger, array $vars, array $fanStructure, $mood, $relevance) {
                if (!self::ensureSimulationCatalogLoaded()) return array();
                $want = self::replyCountForRelevance((int) $relevance);
                $want = max(2, min(80, $want));
                $posts = array();
                $used = array();
                for ($i = 0; $i < $want; $i++) {
                        $persona = self::pickFanforumPersona($trigger, $fanStructure, $used);
                        $used[] = (string) ($persona['name'] ?? '');
                        if (count($used) > 10) $used = array_slice($used, -10);
                        $type = self::responseTypeForPersona($persona, $mood, $i);
                        $pool = FanForumSimulationCatalog::replyTemplates((string) ($persona['type'] ?? 'balanced'), $type, $mood);
                        $text = self::renderTitleTemplate(self::pickTemplate($pool), $vars);
                        $posts[] = array(
                                'author' => (string) ($persona['name'] ?? self::randomName()),
                                'archetype' => substr((string) ($persona['type'] ?? 'mixed'), 0, 24),
                                'tone' => $type,
                                'mood' => $mood,
                                'content' => self::mysqlUtf8Safe($text),
                                'votes_up' => mt_rand(0, max(4, (int) round($relevance / 3))),
                                'votes_down' => mt_rand(0, max(2, (int) round((100 - (int) ($persona['optimism'] ?? 50)) / 8))),
                        );
                }
                return $posts;
        }

        private static function createEventDrivenMatchThreads(WebSoccer $websoccer, DbConnection $db, $matchId, $teamId, $oppId, $goalsFor, $goalsAgainst, $isHomePerspective, $teamName, $oppName) {
                if (!self::eventEngineEnabled() || !self::ensureSimulationCatalogLoaded()) {
                        return false;
                }
                $triggers = self::collectMatchFanforumTriggers($db, $matchId, $teamId, $oppId, $goalsFor, $goalsAgainst, $isHomePerspective);
                if (!count($triggers)) return false;

                $fanStructure = self::fanStructureForTeam($db, $teamId);
                $maxRel = 0;
                foreach ($triggers as $t) $maxRel = max($maxRel, (int) ($t['relevance'] ?? 0));
                $threadCap = min(self::maxThreadsPerMatchEvent(), self::maxThreadsForMatchRelevance($maxRel));
                if ($threadCap < 1) return true;

                foreach ($triggers as &$t) {
                        $t['effective_chance'] = self::triggerChanceWithFanStructure($t, $fanStructure);
                        $t['rank'] = ((int) ($t['relevance'] ?? 0) * 100) + mt_rand(0, 99);
                }
                unset($t);
                usort($triggers, function($a, $b) {
                        return (int) ($b['rank'] ?? 0) - (int) ($a['rank'] ?? 0);
                });

                $meta = self::matchMeta($db, (int) $matchId);
                $seasonId = (int) ($meta['season_id'] ?? 0);
                $matchday = (int) ($meta['matchday'] ?? 0);
                $lc = self::resolveLeagueAndCountry($db, $teamId);
                $leagueId = (int) ($lc['league_id'] ?? 0);
                $countryCode = (string) ($lc['country_code'] ?? 'GLOBAL');
                $sp1 = self::pickPlayerNameForMatch($db, $matchId, $teamId);
                if ($sp1 === '') $sp1 = $teamName;
                $ma1 = self::teamManagerName($db, $teamId);
                if ($ma1 === '') $ma1 = $teamName;
                $vars = array(
                        'sp1' => $sp1,
                        'ma1' => $ma1,
                        'team' => $teamName,
                        'opp' => $oppName,
                        'score' => ((int) $goalsFor) . ':' . ((int) $goalsAgainst),
                        'minute' => '72'
                );

                $created = 0;
                $createdKeys = array();
                foreach ($triggers as $trigger) {
                        if ($created >= $threadCap) break;
                        $key = (string) ($trigger['key'] ?? '');
                        if ($key === '' || isset($createdKeys[$key])) continue;
                        $chance = (int) ($trigger['effective_chance'] ?? 0);
                        if (mt_rand(1, 100) > $chance) continue;
                        $eventKey = 'evt:' . substr(md5('m:' . (int) $matchId . ':t:' . (int) $teamId . ':k:' . $key), 0, 24);
                        if (!self::logOnce($db, $teamId, $eventKey)) continue;
                        $catId = self::categoryIdByKey($db, (string) ($trigger['cat'] ?? 'matchday'));
                        if ($catId < 1) $catId = self::categoryIdByKey($db, 'general');
                        if ($catId < 1) continue;
                        $moodScore = self::clampMoodScore((int) ($trigger['mood'] ?? 0));
                        $mood = self::moodFromScore($moodScore);
                        $relevance = max(1, min(100, (int) ($trigger['relevance'] ?? 40)));
                        $title = self::pickNonRepeatingTitle($db, $teamId, $key, $vars);
                        if ($title === '') continue;
                        $now = (int) $websoccer->getNowAsTimestamp();
                        $threadData = array(
                                'team_id' => (string) $teamId,
                                'league_id' => ($leagueId > 0 ? (string) $leagueId : null),
                                'country_code' => ($countryCode !== '' ? $countryCode : null),
                                'category_id' => (string) $catId,
                                'title' => $title,
                                'mood' => $mood,
                                'mood_score' => (string) $moodScore,
                                'trend_key' => substr(strtolower($key), 0, 32),
                                'trigger_type' => 'match_event',
                                'match_id' => (string) $matchId,
                                'created_season_id' => ($seasonId > 0 ? (string) $seasonId : null),
                                'created_matchday' => ($matchday > 0 ? (string) $matchday : null),
                                'activity_score' => (string) $relevance,
                                'is_trending' => ($relevance >= 75 ? '1' : '0'),
                                'trending_until' => ($relevance >= 75 ? (string) ($now + 3600 + ($relevance * 60)) : null),
                                'created_at' => (string) $now,
                                'last_activity_at' => (string) $now,
                        );
                        $threadData = self::withOptionalMetaJson($db, self::T_THREAD, $threadData, self::buildThreadMetaJson(array(
                                'type' => 'match_event',
                                'trigger' => $key,
                                'relevance' => $relevance,
                                'chance' => $chance,
                                'opp' => (string) $oppName,
                                'score' => (string) $vars['score'],
                                'sp1' => (string) $sp1,
                                'ma1' => (string) $ma1,
                                'fan_structure' => array(
                                        'hardcore' => (float) ($fanStructure['hardcore'] ?? 0),
                                        'regular' => (float) ($fanStructure['regular'] ?? 0),
                                        'family' => (float) ($fanStructure['family'] ?? 0),
                                        'success' => (float) ($fanStructure['success'] ?? 0),
                                        'corporate' => (float) ($fanStructure['corporate'] ?? 0),
                                )
                        )));
                        $threadId = self::insertFanforumThread($db, $threadData);
                        $posts = self::personaPostsForTrigger($trigger, $vars, $fanStructure, $mood, $relevance);
                        self::appendPostsToThread($db, (int) $threadId, $posts, 0);
                        self::adjustFanPopularityByMood($db, $teamId, $moodScore);
                        $created++;
                        $createdKeys[$key] = true;
                }

                if ($created < 1 && $maxRel >= 35) {
                        $top = $triggers[0];
                        $top['effective_chance'] = 100;
                        $forceKey = 'evt:' . substr(md5('m:' . (int) $matchId . ':t:' . (int) $teamId . ':force:' . (string) ($top['key'] ?? 'MATCH')), 0, 20);
                        if (self::logOnce($db, $teamId, $forceKey)) {
                                $catId = self::categoryIdByKey($db, (string) ($top['cat'] ?? 'matchday'));
                                if ($catId < 1) $catId = self::categoryIdByKey($db, 'general');
                                $moodScore = self::clampMoodScore((int) ($top['mood'] ?? 0));
                                $mood = self::moodFromScore($moodScore);
                                $relevance = max(1, min(100, (int) ($top['relevance'] ?? 40)));
                                $title = self::pickNonRepeatingTitle($db, $teamId, (string) ($top['key'] ?? 'MATCH_WIN'), $vars);
                                if ($catId > 0 && $title !== '') {
                                        $now = (int) $websoccer->getNowAsTimestamp();
                                        $threadId = self::insertFanforumThread($db, self::withOptionalMetaJson($db, self::T_THREAD, array(
                                                'team_id' => (string) $teamId,
                                                'league_id' => ($leagueId > 0 ? (string) $leagueId : null),
                                                'country_code' => ($countryCode !== '' ? $countryCode : null),
                                                'category_id' => (string) $catId,
                                                'title' => $title,
                                                'mood' => $mood,
                                                'mood_score' => (string) $moodScore,
                                                'trend_key' => substr(strtolower((string) ($top['key'] ?? 'match')), 0, 32),
                                                'trigger_type' => 'match_event',
                                                'match_id' => (string) $matchId,
                                                'created_season_id' => ($seasonId > 0 ? (string) $seasonId : null),
                                                'created_matchday' => ($matchday > 0 ? (string) $matchday : null),
                                                'activity_score' => (string) $relevance,
                                                'is_trending' => ($relevance >= 75 ? '1' : '0'),
                                                'trending_until' => ($relevance >= 75 ? (string) ($now + 3600 + ($relevance * 60)) : null),
                                                'created_at' => (string) $now,
                                                'last_activity_at' => (string) $now,
                                        ), self::buildThreadMetaJson(array('type' => 'match_event', 'trigger' => (string) ($top['key'] ?? ''), 'forced' => 1, 'relevance' => $relevance, 'opp' => (string) $oppName, 'score' => (string) $vars['score']))));
                                        self::appendPostsToThread($db, (int) $threadId, self::personaPostsForTrigger($top, $vars, $fanStructure, $mood, $relevance), 0);
                                        self::adjustFanPopularityByMood($db, $teamId, $moodScore);
                                }
                        }
                }

                return true;
        }

        private static function createMatchThreadIfManaged(WebSoccer $websoccer, DbConnection $db, $matchId, $teamId, $oppId, $goalsFor, $goalsAgainst, $isHomePerspective) {
                // Match threads should show up for the club forum even if not managed.
                $r = $db->querySelect('user_id, name', 'verein', 'id = %d', (int) $teamId, 1);
                $team = $r ? $r->fetch_array() : null;
                if ($r) { $r->free(); }
                if (!$team) return;

                if (self::weeklyLimitEnabled()) {
                        $weeklyMax = self::maxThreadsPerWeek();
                        if ($weeklyMax > 0 && self::countThreadsWithinWeek($db, $teamId) >= $weeklyMax) {
                                return;
                        }
                }

                $oppName = '';
                $rr = $db->querySelect('name', 'verein', 'id = %d', (int) $oppId, 1);
                $opp = $rr ? $rr->fetch_array() : null;
                if ($rr) { $rr->free(); }
                if ($opp && isset($opp['name'])) $oppName = (string) $opp['name'];

                $teamName = (string) ($team['name'] ?? '');
                if ($teamName === '' || $oppName === '') return;

                if (self::createEventDrivenMatchThreads($websoccer, $db, $matchId, $teamId, $oppId, $goalsFor, $goalsAgainst, $isHomePerspective, $teamName, $oppName)) {
                        return;
                }

                // Put match threads into main category.
                $catId = self::categoryIdByKey($db, 'matchday');
                if ($catId < 1) return;

                $eventKey = 'match:' . (int) $matchId . ':team:' . (int) $teamId;
                if (!self::logOnce($db, $teamId, $eventKey)) {
                        return;
                }

                $lc = self::resolveLeagueAndCountry($db, $teamId);
                $leagueId = (int) ($lc['league_id'] ?? 0);
                $countryCode = (string) ($lc['country_code'] ?? 'GLOBAL');

                $scoreStr = $goalsFor . ':' . $goalsAgainst;
                $moodScore = 0;
                if ($goalsFor > $goalsAgainst) $moodScore = 35;
                else if ($goalsFor < $goalsAgainst) $moodScore = -35;
                else $moodScore = 0;
                if (abs($goalsFor - $goalsAgainst) >= 3) $moodScore += ($moodScore >= 0 ? 18 : -18);
                $moodScore = self::clampMoodScore($moodScore);
                $mood = self::moodFromScore($moodScore);

                $title = self::matchTitleFromExamples($db, $matchId, $teamId, $mood, $teamName);
                if ($title === '') {
                        $title = ($mood === 'positive' ? '🔥' : ($mood === 'negative' ? '😡' : '🗣'))
                                . ' ' . $teamName . ' vs ' . $oppName . ' (' . $scoreStr . ')';
                }
                $title = self::mysqlUtf8SafeLen($title, 140);

                $now = (int) $websoccer->getNowAsTimestamp();
                $threadData = array(
                        'team_id' => (string) $teamId,
                        'league_id' => ($leagueId > 0 ? (string) $leagueId : null),
                        'country_code' => ($countryCode !== '' ? $countryCode : null),
                        'category_id' => (string) $catId,
                        'title' => $title,
                        'mood' => $mood,
                        'mood_score' => (string) $moodScore,
                        'trigger_type' => 'match',
                        'match_id' => (string) $matchId,
                        'created_at' => (string) $now,
                        'last_activity_at' => (string) $now,
                );
                $threadData = self::withOptionalMetaJson($db, self::T_THREAD, $threadData, self::buildThreadMetaJson(array(
                        'type' => 'match',
                        'opp' => (string) $oppName,
                        'score' => (string) $scoreStr,
                        'goals_for' => (int) $goalsFor,
                        'goals_against' => (int) $goalsAgainst,
                        'mood' => (string) $mood
                )));
                $threadId = self::insertFanforumThread($db, $threadData);

                $posts = null;
                $isGpt = 0;
                if (self::gptEnabled() && strlen(self::gptKey()) > 10) {
                        $formationHint = self::formationHintForMatch($db, $matchId, $teamId);
                        $transferHint = self::transferHintForTeam($db, $teamId);
                        $hint = trim($formationHint . ($transferHint !== '' ? (' || ' . $transferHint) : ''));
                        $obj = self::generatePostsWithGpt(
                                self::gptKey(),
                                self::gptModel(),
                                self::gptTemperature(),
                                self::buildGptPromptForMatch($teamName, $oppName, $scoreStr, $mood, $countryCode, $hint)
                        );
                        if (is_array($obj)) {
                                $posts = $obj;
                                $isGpt = 1;
                        }
                }
                if (!is_array($posts)) {
                        $posts = self::fallbackPostsForMatch($teamName, $oppName, $scoreStr, $mood, $countryCode, array(
                                'sp1' => self::pickPlayerNameForMatch($db, $matchId, $teamId),
                                'ma1' => self::teamManagerName($db, $teamId),
                                'team' => $teamName
                        ));
                        $isGpt = 0;
                }

                $last = $now;
                $i = 0;
                foreach ($posts as $p) {
                        if (!is_array($p)) continue;
                        $author = substr(trim((string) ($p['author'] ?? self::randomName())), 0, 64);
                        if ($author === '') $author = self::randomName();
                        $content = trim((string) ($p['content'] ?? ''));
                        $content = self::mysqlUtf8Safe($content);
                        if ($content === '') continue;
                        $i++;
                        $ts = $now + ($i * 7);
                        $last = $ts;
                        $postData = array(
                                'thread_id' => (string) (int) $threadId,
                                'author_name' => $author,
                                'archetype' => substr(trim((string) ($p['archetype'] ?? 'mixed')), 0, 24),
                                'tone' => substr(trim((string) ($p['tone'] ?? self::tone())), 0, 24),
                                'mood' => in_array((string) ($p['mood'] ?? $mood), array('positive','neutral','negative'), true) ? (string) ($p['mood'] ?? $mood) : $mood,
                                'content' => $content,
                                'votes_up' => (string) max(0, (int) ($p['votes_up'] ?? mt_rand(0, 22))),
                                'votes_down' => (string) max(0, (int) ($p['votes_down'] ?? mt_rand(0, 14))),
                                'is_gpt' => (string) $isGpt,
                                'created_at' => (string) $ts,
                        );
                        $postData = self::withOptionalMetaJson($db, self::T_POST, $postData, null);
                        $db->queryInsert($postData, self::T_POST);
                }

                self::updateFanforumThreadColumns($db, array('last_activity_at' => (string) $last), 'id = %d', (int) $threadId);
                self::adjustFanPopularityByMood($db, $teamId, $moodScore);

                // Trend/Spezialkategorie: bei anhaltend negativer Stimmung.
                $negCnt = self::countNegativeThreadsWithinWeek($db, $teamId);
                $threshold = max(2, min(10, (int) getConfig('fanforum_trend_negative_threshold', 4)));
                if ($negCnt >= $threshold) {
                        self::ensureSpecialCategoryForTeam($db, $teamId, 'special_trainer_out', 'Trainer raus?!', 5);
                }
        }
}
