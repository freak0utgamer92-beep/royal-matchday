<?php
/******************************************************

  This file is part of OpenWebSoccer-Sim.

  OpenWebSoccer-Sim is free software: you can redistribute it
  and/or modify it under the terms of the
  GNU Lesser General Public License
  as published by the Free Software Foundation, either version 3 of
  the License, or any later version.

  OpenWebSoccer-Sim is distributed in the hope that it will be
  useful, but WITHOUT ANY WARRANTY; without even the implied
  warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.
  See the GNU Lesser General Public License for more details.

  You should have received a copy of the GNU Lesser General Public
  License along with OpenWebSoccer-Sim.
  If not, see <http://www.gnu.org/licenses/>.

******************************************************/

/**
 * Data service for youth players data management.
 */
class YouthPlayersDataService {

        private static $_schemaChecked = false;

        private static $FINE_POSITION_ENUM_DDL = "enum('T','LV','IV','RV','LM','DM','ZM','OM','RM','LS','MS','RS') DEFAULT NULL";

        private static function _roundMarketValue($value) {
                $value = max(0, (int) $value);
                if ($value < 1) {
                        return 0;
                }
                $step = 100;
                if ($value >= 1000000) {
                        $step = 100000;
                }
                return (int) (round($value / $step) * $step);
        }

        public static function roundMarketValueForDisplay($value) {
                return self::_roundMarketValue($value);
        }

        private static function _youthBaselineMarketValue($strength, $age, $potential = 0, $sourceMarketValue = 0, $seed = '', $maxValueOverride = 0) {
                $strength = max(1, min(99, (int) $strength));
                $age = max(14, min(21, (int) $age));
                $potential = max(0, min(100, (int) $potential));
                $maxValue = (int) $maxValueOverride;
                if ($maxValue < 1) {
                        $maxValue = self::_configIntOrDefault('youth_marketvalue_max_eur', 3000000);
                }
                if ($maxValueOverride > 0) {
                        $maxValue = max(10000, min(5000000, $maxValue));
                } else {
                        $maxValue = max(10000, min(3000000, $maxValue));
                }
                $base = 5000;
                $strengthPart = $strength * 3200;
                $agePart = max(0, ($age - 14) * 9000);
                $potentialPart = max(0, $potential - 40) * 1800;
                $modelValue = (int) ($base + $strengthPart + $agePart + $potentialPart);

                $sourceMarketValue = (int) $sourceMarketValue;
                if ($sourceMarketValue >= 100) {
                        $value = (int) round(($sourceMarketValue * 0.65) + ($modelValue * 0.35));
                        return max(0, min($maxValue, self::_roundMarketValue($value)));
                }

                $seedStr = (string) $seed . '|' . $strength . '|' . $age . '|' . $potential;
                $h = abs((int) crc32($seedStr)) % 1001; // 0..1000
                $jitter = ((float) $h / 1000.0) - 0.5; // -0.5..+0.5
                $value = (int) round($modelValue * (1.0 + ($jitter * 0.70))); // approx -35%..+35%
                return max(0, min($maxValue, self::_roundMarketValue($value)));
        }

        private static function _estimateYouthStrengthFromMarketValue($marketValue, $age, $seed = '') {
                $mv = max(0, (int) $marketValue);
                $age = max(14, min(18, (int) $age));
                // Deterministic and mostly monotonic mapping by MV (prevents odd inversions like lower MV with higher strength).
                $bands = array(
                        array(0, 250000, 1, 18),
                        array(250001, 1000000, 15, 28),
                        array(1000001, 2000000, 25, 38),
                        array(2000001, 5000000, 35, 48),
                        array(5000001, 10000000, 40, 52),
                        array(10000001, 25000000, 50, 60),
                        array(25000001, 50000000, 58, 68),
                        array(50000001, 100000000, 65, 78),
                        array(100000001, 150000000, 75, 85),
                        array(150000001, 200000000, 85, 90),
                        array(200000001, 999999999, 90, 95),
                );
                $minMv = 0; $maxMv = 250000; $minStr = 1; $maxStr = 18;
                foreach ($bands as $b) {
                        if ($mv >= $b[0] && $mv <= $b[1]) {
                                $minMv = (int) $b[0];
                                $maxMv = (int) $b[1];
                                $minStr = (int) $b[2];
                                $maxStr = (int) $b[3];
                                break;
                        }
                }
                $spanMv = max(1, $maxMv - $minMv);
                $ratio = max(0.0, min(1.0, (($mv - $minMv) / $spanMv)));
                $base = (int) round($minStr + ($maxStr - $minStr) * $ratio);
                // Older youth is slightly stronger on average inside same MV window.
                $ageOffset = (int) floor(($age - 14) / 2); // 0..2
                return max($minStr, min($maxStr, $base + $ageOffset));
        }

        /**
         * Jugend-Stärke (1–99) aus Marktwertband und Alter — z. B. Admin/TM-Anlage.
         *
         * @param int $marketValue EUR
         * @param int $age
         * @param string $seed
         * @return int
         */
        public static function estimateStrengthFromMarketValue($marketValue, $age, $seed = '') {
                return self::_estimateYouthStrengthFromMarketValue((int) $marketValue, (int) $age, (string) $seed);
        }

        private static function _deterministicRange($seed, $min, $max) {
                $min = (int) $min;
                $max = (int) $max;
                if ($max <= $min) {
                        return $min;
                }
                $span = $max - $min + 1;
                $h = abs((int) crc32((string) $seed));
                return $min + ($h % $span);
        }

        private static function _looksLikeLegacyYouthAutoMarketValue($mv, $strength) {
                $mv = (int) $mv;
                $strength = max(1, (int) $strength);
                $per = self::_configIntOrDefault('marketvalue_dynamic_youth_mv_per_strength', 0);
                if ($per < 1) {
                        $per = self::_configIntOrDefault('transfermarket_value_per_strength', 40000);
                }
                if ($per < 1) {
                        $per = 40000;
                }
                $expected = $strength * $per;
                return (abs($mv - $expected) <= 2000 && $mv >= 500000);
        }

        private static function _looksLikeTmFallbackYouthMarketValue($mv, $age) {
                $mv = (int) $mv;
                $age = max(14, min(21, (int) $age));
                // Matches TransfermarktImportService::getU19FallbackMarketValueEur():
                // 10000 + (age-14)*25000 + noise(0..20000)
                $base = 10000 + max(0, ($age - 14) * 25000);
                return ($mv >= $base && $mv <= ($base + 20000));
        }

        /**
         * Ensures columns needed for moving professional -> youth are present.
         */
        public static function ensureSchema(DbConnection $db) {
        	if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
                if (self::$_schemaChecked) {
                        return;
                }

                // Timestamp when a professional player got moved to youth.
                // Used to block "promotion" for a fixed waiting period.
                if (!self::_hasColumn($db, 'youthplayer', 'professional_to_youth_ts')) {
                        $db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `professional_to_youth_ts` int(11) NOT NULL DEFAULT 0");
                }

                if (!self::_hasColumn($db, 'youthplayer', 'position_main')) {
                        @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `position_main` " . self::$FINE_POSITION_ENUM_DDL . " AFTER `position`");
                }
                if (!self::_hasColumn($db, 'youthplayer', 'position_second')) {
                        @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `position_second` " . self::$FINE_POSITION_ENUM_DDL . " AFTER `position_main`");
                }
                if (!self::_hasColumn($db, 'youthplayer', 'loan_market_enabled')) {
                        @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `loan_market_enabled` enum('1','0') NOT NULL DEFAULT '0' AFTER `transfer_fee`");
                }
                if (!self::_hasColumn($db, 'youthplayer', 'loan_market_fee')) {
                        @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `loan_market_fee` int(10) NOT NULL DEFAULT 0 AFTER `loan_market_enabled`");
                }
                if (!self::_hasColumn($db, 'youthplayer', 'loan_market_seasons')) {
                        @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `loan_market_seasons` tinyint(3) unsigned NOT NULL DEFAULT 0 AFTER `loan_market_fee`");
                }
                if (!self::_hasColumn($db, 'youthplayer', 'position_third')) {
                        @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `position_third` " . self::$FINE_POSITION_ENUM_DDL . " AFTER `position_second`");
                }

                if (!self::_hasColumn($db, 'youthplayer', 'gesperrt')) {
                        @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `gesperrt` int(11) NOT NULL DEFAULT 0");
                }
                if (!self::_hasColumn($db, 'youthplayer', 'geburtstag')) {
                        @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `geburtstag` DATE NULL DEFAULT NULL AFTER `age`");
                }
                if (!self::_hasColumn($db, 'youthplayer', 'position_change_saison_id')) {
                        @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `position_change_saison_id` int(10) NOT NULL DEFAULT 0");
                }
                if (!self::_hasColumn($db, 'youthplayer', 'position_change_count')) {
                        @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `position_change_count` tinyint(3) unsigned NOT NULL DEFAULT 0");
                }

                self::ensureYouthPlayerSkillColumns($db);

                if (class_exists('PlayerGlobalAttributeService')) {
                        try {
                                PlayerGlobalAttributeService::ensureYouthplayerSchema($db);
                        } catch (Exception $e) {
                                // ignore
                        }
                }

                self::$_schemaChecked = true;
        }

        /**
         * Positionsattribute (pa_1..pa_8) und Spielerstile (ps_1..ps_3) wie bei Profis – für Simulation und Anzeige.
         */
        public static function ensureYouthPlayerSkillColumns(DbConnection $db) {
                for ($i = 1; $i <= 8; $i++) {
                        $col = 'pa_' . $i;
                        if (!self::_hasColumn($db, 'youthplayer', $col)) {
                                @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `" . $col . "` tinyint(3) NOT NULL DEFAULT 50");
                        }
                }
                foreach (array('ps_1', 'ps_2', 'ps_3') as $col) {
                        if (!self::_hasColumn($db, 'youthplayer', $col)) {
                                @$db->connection->query("ALTER TABLE `youthplayer` ADD COLUMN `" . $col . "` varchar(48) DEFAULT NULL");
                        }
                }
        }

        /**
         * Setzt pa_* und ps_* aus Stärke/Marktwert/Hauptposition (z. B. nach Scouting oder wenn Zeilen fehlen).
         * Optional globale Attribute (ga_*), wenn noch Default-Profil.
         *
         * @param DbConnection $db
         * @param int $playerId
         * @param array $options force_pa_ps: immer PA/PS neu (Scouting); skip_global: keine ga_*
         */
        public static function fillYouthPlayerPaAndPlaystyles(DbConnection $db, $playerId, array $options = array()) {
                self::ensureSchema($db);
                $playerId = (int) $playerId;
                if ($playerId < 1) {
                        return;
                }
                $forcePaPs = !empty($options['force_pa_ps']);
                $skipGlobal = !empty($options['skip_global']);

                $r = $db->querySelect('*', 'youthplayer', 'id = %d', $playerId, 1);
                $row = $r->fetch_array();
                $r->free();
                if (!$row) {
                        return;
                }

                $needPaPs = $forcePaPs || self::youthPlayerNeedsPaPlaystyleBackfill($row);
                $needGa = false;
                if (!$skipGlobal && class_exists('PlayerGlobalAttributeService')) {
                        PlayerGlobalAttributeService::ensureYouthplayerSchema($db);
                        $needGa = self::youthPlayerGlobalAttributesNeedFill($row);
                }

                $update = self::buildYouthDerivedSkillsUpdate($db, $row, $needPaPs, $needGa);
                if (count($update)) {
                        $db->queryUpdate($update, 'youthplayer', 'id = %d', $playerId);
                }
        }

        /**
         * Berechnet pa_*, ps_* und ga_* aus einer Jugend-Zeile (ohne DB-Schreiben).
         * Für Admin-Vorschau / TM-Formular.
         *
         * @param DbConnection $db
         * @param array $row Felder wie youthplayer (inkl. marktwert, strength, age, position*, potenzial; id optional)
         * @return array<string,string>
         */
        public static function computeYouthDerivedSkillsPreview(DbConnection $db, array $row) {
                self::ensureSchema($db);
                if (class_exists('PlayerGlobalAttributeService')) {
                        PlayerGlobalAttributeService::ensureYouthplayerSchema($db);
                }
                return self::buildYouthDerivedSkillsUpdate($db, $row, true, true);
        }

        /**
         * @param DbConnection $db
         * @param array $row
         * @param bool $needPaPs
         * @param bool $needGa
         * @return array<string,string>
         */
        public static function buildYouthDerivedSkillsUpdate(DbConnection $db, array $row, $needPaPs, $needGa) {
                $update = array();
                $main = self::mainPositionForYouthPromotion($row);
                $strength = (int) ($row['strength'] ?? 50);
                $age = (int) ($row['age'] ?? 16);
                $mv = isset($row['marktwert']) ? (int) $row['marktwert'] : 0;
                if ($mv < 1 || self::_looksLikeLegacyYouthAutoMarketValue($mv, $strength)) {
                        $mv = self::_youthBaselineMarketValue(
                                $strength,
                                $age,
                                isset($row['potenzial']) ? (int) $row['potenzial'] : 0,
                                $mv,
                                (string) ($row['id'] ?? '')
                        );
                }

                if ($needPaPs) {
                        $pa = array();
                        if (class_exists('PlayerAttributeDefinitionService')) {
                                $pa = PlayerAttributeDefinitionService::generateSlotsInCorridor($main, max(1, $strength - 6), min(99, $strength + 6));
                        } else {
                                for ($i = 1; $i <= 8; $i++) {
                                        $pa['pa_' . $i] = (string) max(1, min(99, $strength));
                                }
                        }
                        $update = array_merge($update, $pa);
                }
                if ($needGa && class_exists('PlayerGlobalAttributeService')) {
                        $input = array(
                                'position_main' => $main,
                                'position_second' => isset($row['position_second']) ? (string) $row['position_second'] : '',
                                'position_third' => isset($row['position_third']) ? (string) $row['position_third'] : '',
                                'is_youth' => 1,
                                'strength' => $strength,
                                'base_strength' => $strength,
                        );
                        $update = array_merge($update, PlayerGlobalAttributeService::buildColumnsFromInput($input, $main, 0, true));
                }
                if ($needPaPs && class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()
                    && !PlayerPlayingStyleService::fromDbRow(['position_main'=>$main]+$row)) {
                        $styles=PlayerPlayingStyleService::generateYouthInitialPlaystyles($main,$strength,$age,array_replace($row,$update));
                        $update+=PlayerPlayingStyleService::toDbColumns($styles);
                }
                return $update;
        }

        /**
         * @param array $row youthplayer-Zeile
         * @return bool
         */
        public static function youthPlayerNeedsPaPlaystyleBackfill(array $row) {
                if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
                        $ps1 = isset($row['ps_1']) ? trim((string) $row['ps_1']) : '';
                        if ($ps1 === '') {
                                return true;
                        }
                }
                $strength = (int) ($row['strength'] ?? 50);
                $first = null;
                $identical = true;
                for ($i = 1; $i <= 8; $i++) {
                        $v = isset($row['pa_' . $i]) ? (int) $row['pa_' . $i] : 50;
                        if ($first === null) {
                                $first = $v;
                        } elseif ($v !== $first) {
                                $identical = false;
                                break;
                        }
                }
                if ($identical && ($first === 50 || $first === $strength)) {
                        return true;
                }
                return false;
        }

        /**
         * True wenn ga_* fehlen oder komplett Default (50) — typisch vor erstem Profil-Generator-Lauf.
         *
         * @param array $row
         * @return bool
         */
        public static function youthPlayerGlobalAttributesNeedFill(array $row) {
                if (!class_exists('PlayerGlobalAttributeService')) {
                        return false;
                }
                $keys = PlayerGlobalAttributeService::getAllAttributeKeys();
                $all50 = true;
                foreach ($keys as $key) {
                        $c = PlayerGlobalAttributeService::getDbColumnForKey($key);
                        if (!array_key_exists($c, $row)) {
                                return true;
                        }
                        if ((int) $row[$c] !== 50) {
                                $all50 = false;
                        }
                }
                return $all50;
        }

        /**
         * Sichert PA/PS/ga_* für Jugendspieler mit Defaults (ein „Fenster“ nach ID).
         *
         * @param DbConnection $db
         * @param int $maxRows max. IDs pro Aufruf (1–5000)
         * @param int $afterId nur IDs > afterId (Cursor für Folgeaufrufe)
         * @return array{updated:int,next_after_id:int,no_more_ids:bool,scanned:int}
         */
        public static function backfillYouthDerivedSkillsBatch(DbConnection $db, $maxRows = 500, $afterId = 0) {
                self::ensureSchema($db);
                $maxRows = max(1, min(5000, (int) $maxRows));
                $afterId = max(0, (int) $afterId);
                $sql = 'SELECT `id` FROM `youthplayer` WHERE `id` > ' . $afterId . ' ORDER BY `id` ASC LIMIT ' . $maxRows;
                $res = @$db->connection->query($sql);
                if (!$res) {
                        return array('updated' => 0, 'next_after_id' => $afterId, 'no_more_ids' => true, 'scanned' => 0);
                }
                $ids = array();
                while ($row = $res->fetch_array()) {
                        $ids[] = (int) ($row['id'] ?? 0);
                }
                $res->free();
                $scanned = count($ids);
                if ($scanned < 1) {
                        return array('updated' => 0, 'next_after_id' => $afterId, 'no_more_ids' => true, 'scanned' => 0);
                }
                $lastId = max($ids);
                $n = 0;
                foreach ($ids as $id) {
                        if ($id < 1) {
                                continue;
                        }
                        $qr = $db->querySelect('*', 'youthplayer', 'id = %d', $id, 1);
                        $p = $qr->fetch_array();
                        $qr->free();
                        if (!$p) {
                                continue;
                        }
                        if (self::youthPlayerNeedsPaPlaystyleBackfill($p) || self::youthPlayerGlobalAttributesNeedFill($p)) {
                                self::fillYouthPlayerPaAndPlaystyles($db, $id);
                                $n++;
                        }
                }
                return array(
                        'updated' => $n,
                        'next_after_id' => $lastId,
                        'no_more_ids' => ($scanned < $maxRows),
                        'scanned' => $scanned
                );
        }

        /**
         * Saisonende: Alter wurde bereits erhöht – bei Übergang 17→18 zusätzliche Spielerstile.
         *
         * @param DbConnection $db
         * @param array $rowBefore youthplayer-Zeile mit altem Alter
         * @param int $newAge neues Alter (nach Update)
         */
        public static function onYouthPlayerAgeIncrementPlaystyles(DbConnection $db, array $rowBefore, $newAge) {
                if (!class_exists('PlayerPlayingStyleService') || !PlayerPlayingStyleService::isEnabled()) {
                        return;
                }
                self::ensureSchema($db);
                $oldAge = (int) ($rowBefore['age'] ?? 0);
                $newAge = (int) $newAge;
                if ($oldAge >= 18 || $newAge < 18) {
                        return;
                }
                $id = (int) ($rowBefore['id'] ?? 0);
                if ($id < 1) {
                        return;
                }
                $main = self::mainPositionForYouthPromotion($rowBefore);
                $cols = PlayerPlayingStyleService::unlockYouthPlaystylesAtEighteenthBirthday($rowBefore, $main);
                $db->queryUpdate($cols, 'youthplayer', 'id = %d', $id);
        }

        /**
         * Anzeige: Vereinsname in Jugend-Kontext mit „ U19“ (ohne Doppelung).
         */
        public static function appendYouthTeamLabel($clubName) {
                $n = trim((string) $clubName);
                if ($n === '') {
                        return '';
                }
                if (preg_match('/\bU\s*19\b/i', $n)) {
                        return $n;
                }
                return $n . ' U19';
        }

        /**
         * WHERE-Kern (ohne ORDER BY) für Admin-Dropdowns: Vereine, denen Jugendspieler zugeordnet werden dürfen.
         * Umfasst Profimannschaften (`team_type = first`) und eigene U19-Mannschaften (`u19`): Der TM-Subimport
         * legt Jugendkader mit team_id = Profiverein-ID an (keine separate U19-Vereinszeile). Nationalteams bleiben ausgeschlossen.
         *
         * @param DbConnection $db
         * @return string
         */
        public static function vereinWhereSqlForYouthTeamAdmin(DbConnection $db) {
                $parts = array("status = '1'");
                if (self::_hasColumn($db, 'verein', 'nationalteam')) {
                        $parts[] = "(COALESCE(nationalteam,'0') <> '1')";
                }
                if (self::_hasColumn($db, 'verein', 'team_type')) {
                        $parts[] = "(LOWER(TRIM(COALESCE(team_type,''))) IN ('u19','first') OR TRIM(COALESCE(team_type,'')) = '')";
                } else {
                        $parts[] = "(LOWER(COALESCE(name,'')) LIKE '%u19%' OR LOWER(COALESCE(name,'')) LIKE '%u-19%')";
                }
                return implode(' AND ', $parts);
        }

        /**
         * Prüft, ob der Verein für youthplayer.team_id zulässig ist (Profimannschaft oder U19, kein Nationalteam).
         *
         * @param DbConnection $db
         * @param int $vereinId
         * @return bool
         */
        public static function vereinIsU19TeamForYouthPlayer(DbConnection $db, $vereinId) {
                $vereinId = (int) $vereinId;
                if ($vereinId < 1) {
                        return true;
                }
                $sel = 'team_type, name';
                if (self::_hasColumn($db, 'verein', 'nationalteam')) {
                        $sel .= ', nationalteam';
                }
                $r = $db->querySelect($sel, 'verein', 'id = %d AND status = \'1\'', $vereinId, 1);
                $row = $r ? $r->fetch_array() : null;
                if ($r) {
                        $r->free();
                }
                if (!$row) {
                        return false;
                }
                if (self::_hasColumn($db, 'verein', 'nationalteam')) {
                        $nt = isset($row['nationalteam']) ? trim((string) $row['nationalteam']) : '0';
                        if ($nt === '1') {
                                return false;
                        }
                }
                if (self::_hasColumn($db, 'verein', 'team_type')) {
                        $tt = strtolower(trim((string) ($row['team_type'] ?? '')));
                        if ($tt === '' || $tt === 'first' || $tt === 'u19') {
                                return true;
                        }
                        return false;
                }
                $n = trim((string) ($row['name'] ?? ''));
                return (bool) preg_match('/\bU\s*19\b/i', $n);
        }

        /**
         * Mappt Jugendspieler-Daten auf die player_*-Struktur von Profis (Direktangebot / Mindestforderungen).
         *
         * @param array $y Zeile youthplayer
         * @return array
         */
        public static function mapYouthToDirectOfferPlayerArray(array $y) {
                $salaryPer = max(1, (int) getConfig('youth_salary_per_strength'));
                $strength = isset($y['strength']) ? (int) $y['strength'] : 50;
                $baseSal = $strength * $salaryPer;
                $pos = isset($y['position']) ? $y['position'] : '';
                if ($pos === 'Sturm' || $pos === 'Mittelfeld') {
                        $playerPosition = 'striker';
                } elseif ($pos === 'Torwart') {
                        $playerPosition = 'goaly';
                } elseif ($pos === 'Abwehr') {
                        $playerPosition = 'defense';
                } else {
                        $playerPosition = 'midfield';
                }
                $mw = isset($y['marktwert']) ? (int) $y['marktwert'] : 0;
                $defMatches = (int) getConfig('transferoffers_contract_matches');
                return array(
                        'player_id' => (int) $y['id'],
                        'team_id' => isset($y['team_id']) ? (int) $y['team_id'] : 0,
                        'player_strength_satisfaction' => 50,
                        'player_strength' => $strength,
                        'player_contract_salary' => $baseSal,
                        'player_contract_goalbonus' => (int) round($baseSal * 0.05),
                        'player_contract_appearance_bonus' => (int) round($baseSal * 0.008),
                        'player_contract_assist_bonus' => (int) round($baseSal * 0.006),
                        'player_contract_title_bonus' => (int) round($baseSal * 0.02),
                        'player_contract_clean_sheet_bonus' => (int) round($baseSal * 0.007),
                        'player_contract_release_clause' => $mw,
                        'player_contract_matches' => $defMatches,
                        'player_position' => $playerPosition,
                        'player_marketvalue' => $mw,
                );
        }

        /**
         * Transfer-Historie: Beförderung Jugend → Profi/Reserve (Ablöse 0).
         *
         * @param string $teamType 'first' oder 'reserve'
         */
        public static function logYouthPromotionTransfer(DbConnection $db, $spielerId, $proClubId, $targetClubId, $teamType) {
                $spielerId = (int) $spielerId;
                $proClubId = (int) $proClubId;
                $targetClubId = (int) $targetClubId;
                if ($spielerId < 1 || $proClubId < 1 || $targetClubId < 1) {
                        return;
                }
                if (!class_exists('AdvancedTransferDataService')) {
                        return;
                }
                AdvancedTransferDataService::ensureTransferYouthPromotionColumn($db);
                $promo = ((string) $teamType === 'reserve') ? 'to_reserve' : 'to_first';
                $sellerUser = 0;
                $r = $db->querySelect('user_id', 'verein', 'id = %d', $proClubId, 1);
                if ($row = $r->fetch_array()) {
                        $sellerUser = (int) ($row['user_id'] ?? 0);
                }
                $r->free();
                $buyerUser = 0;
                $r = $db->querySelect('user_id', 'verein', 'id = %d', $targetClubId, 1);
                if ($row = $r->fetch_array()) {
                        $buyerUser = (int) ($row['user_id'] ?? 0);
                }
                $r->free();
                $cols = array(
                        'spieler_id' => $spielerId,
                        'seller_user_id' => $sellerUser,
                        'seller_club_id' => $proClubId,
                        'buyer_user_id' => $buyerUser,
                        'buyer_club_id' => $targetClubId,
                        'datum' => getNowAsTimestamp(),
                        'bid_id' => 0,
                        'directtransfer_amount' => 0,
                        'transfer_youth_promotion' => $promo,
                );
                try {
                        $db->queryInsert($cols, 'transfer');
                } catch (Throwable $e) {
                        // ignore — Profi existiert trotzdem
                }
                if (class_exists('ManagerMissionService') && $sellerUser > 0 && class_exists('WebSoccer')) {
                        $ws = WebSoccer::getInstance();
                        if ($ws) {
                                ManagerMissionService::onYouthPromoted($ws, $db, $sellerUser, $proClubId);
                        }
                }
        }

        private static function _hasColumn(DbConnection $db, $table, $column) {
                $res = $db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
                if (!$res) {
                        return false;
                }
                $exists = ($res->num_rows > 0);
                $res->free();
                return $exists;
        }

        /**
         * @param string $groupKey goaly|defense|midfield|striker (after _convertPosition)
         * @return array triplet: main, second, third (empty strings if none)
         */
        private static function tripletForYouthGroup($groupKey, $playerId) {
                $id = (int) $playerId;
                if ($groupKey === 'goaly') {
                        return array('T', '', '');
                }
                $variants = array(
                        'defense' => array(
                                array('IV', 'LV', 'RV'),
                                array('LV', 'IV', 'RV'),
                                array('RV', 'IV', 'LV'),
                                array('IV', 'RV', 'DM'),
                                array('LV', 'DM', 'IV'),
                                array('IV', 'DM', 'LV'),
                        ),
                        'midfield' => array(
                                array('ZM', 'DM', 'LM'),
                                array('LM', 'ZM', 'RM'),
                                array('DM', 'ZM', 'OM'),
                                array('OM', 'ZM', 'RM'),
                                array('ZM', 'LM', 'RM'),
                                array('RM', 'ZM', 'DM'),
                        ),
                        'striker' => array(
                                array('MS', 'LS', 'RS'),
                                array('LS', 'MS', 'RS'),
                                array('RS', 'MS', 'LS'),
                                array('MS', 'OM', 'LS'),
                                array('LS', 'MS', 'OM'),
                                array('RS', 'MS', 'OM'),
                        ),
                );
                $list = isset($variants[$groupKey]) ? $variants[$groupKey] : $variants['midfield'];
                return $list[$id % count($list)];
        }

        /**
         * Feinpositionen für neue / noch nicht initialisierte Jugendspieler.
         * Verteilung: nur Hauptposition (old school), Haupt + eine oder Haupt + zwei Nebenpositionen.
         * Torwart immer nur T.
         *
         * @param string $dbPosition grobe DB-Position: Torwart|Abwehr|Mittelfeld|Sturm
         * @param int $playerId
         * @param string $seedExtra zusätzlicher Seed (z. B. Nachname) für Variation bei gleicher ID-Reihenfolge
         * @return array position_main, position_second, position_third (leer = keine Nebenposition)
         */
        private static function youthFinePositionsWithVariableSecondaries($dbPosition, $playerId, $seedExtra = '') {
                $pid = (int) $playerId;
                $group = PlayersDataService::_convertPosition((string) $dbPosition);
                $triplet = self::tripletForYouthGroup($group, $pid);
                if ($group === 'goaly') {
                        return array(
                                'position_main' => 'T',
                                'position_second' => '',
                                'position_third' => ''
                        );
                }
                $h = crc32((string) $pid . '|' . (string) $seedExtra) % 100;
                if ($h < 40) {
                        return array(
                                'position_main' => $triplet[0],
                                'position_second' => '',
                                'position_third' => ''
                        );
                }
                if ($h < 75) {
                        return array(
                                'position_main' => $triplet[0],
                                'position_second' => $triplet[1],
                                'position_third' => ''
                        );
                }
                return array(
                        'position_main' => $triplet[0],
                        'position_second' => $triplet[1],
                        'position_third' => $triplet[2]
                );
        }

        /**
         * Nach INSERT in youthplayer: Feinpositionen setzen (Scouting, Camp, Generator, Import).
         */
        public static function applyYouthFinePositionsAfterInsert(DbConnection $db, $playerId, $dbPosition, $seedExtra = '') {
                self::ensureSchema($db);
                $playerId = (int) $playerId;
                if ($playerId < 1 || !self::_hasColumn($db, 'youthplayer', 'position_main')) {
                        return;
                }
                $row = self::youthFinePositionsWithVariableSecondaries($dbPosition, $playerId, $seedExtra);
                $cols = array('position_main' => $row['position_main']);
                if (strlen($row['position_second'])) {
                        $cols['position_second'] = $row['position_second'];
                }
                if (strlen($row['position_third'])) {
                        $cols['position_third'] = $row['position_third'];
                }
                try {
                        $db->queryUpdate($cols, 'youthplayer', 'id = %d', $playerId);
                } catch (Exception $e) {
                        // ignore
                }
        }

        /**
         * Persist Haupt-/Nebenpositionen for youth players that only have coarse position groups.
         *
         * @param string $dbPosition grobe Position vor _convertPosition (Torwart|Abwehr|…)
         */
        private static function hydrateYouthFinePositionsIfEmpty(DbConnection $db, array &$player, $dbPosition) {
                if (!self::_hasColumn($db, 'youthplayer', 'position_main')) {
                        return;
                }
                $main = isset($player['position_main']) ? trim((string) $player['position_main']) : '';
                if (strlen($main)) {
                        return;
                }
                $youthId = isset($player['id']) ? (int) $player['id'] : 0;
                if ($youthId < 1) {
                        return;
                }
                $seed = isset($player['lastname']) ? (string) $player['lastname'] : '';
                $row = self::youthFinePositionsWithVariableSecondaries($dbPosition, $youthId, $seed);
                $player['position_main'] = $row['position_main'];
                $player['position_second'] = $row['position_second'];
                $player['position_third'] = $row['position_third'];
                $cols = array('position_main' => $row['position_main']);
                if (strlen($row['position_second'])) {
                        $cols['position_second'] = $row['position_second'];
                }
                if (strlen($row['position_third'])) {
                        $cols['position_third'] = $row['position_third'];
                }
                try {
                        $db->queryUpdate($cols, 'youthplayer', 'id = %d', $youthId);
                } catch (Exception $e) {
                        // keep display-only values if update fails
                }
        }

        /**
         * Verbleibende Jugend-Saisons nach Alter (kein Profi-Vertrag).
         * 16 → 3, 17 → 2, 18 → 1, 19 → nur aktuelle Saison (1), ab 20 → 0.
         *
         * @param int $age
         * @return int
         */
        public static function eligibleYouthAge(?string $birthday,int $timestamp): ?int {
                $birth=GamePlayerDevelopmentService::birthday((string)$birthday);
                if (!$birth || $timestamp<1) return null;
                $day=RmdCompetitionTimes::day($timestamp)->setTime(0,0);
                if ($birth->format('Y-m-d')>$day->format('Y-m-d')) return null;
                $age=(new DateTimeImmutable($birth->format('Y-m-d'),$day->getTimezone()))->diff($day)->y;
                return self::youthRemainingSeasonsAtAge($age)>0?$age:null;
        }

        public static function youthRemainingSeasonsAtAge($age) {
                $age = (int) $age;
                if ($age >= 20) {
                        return 0;
                }
                if ($age === 19) {
                        return 1;
                }
                if ($age >= 16 && $age <= 18) {
                        return 19 - $age;
                }
                if ($age < 16) {
                        return 3;
                }
                return 0;
        }

        /**
         * Jugendzeile für die gemeinsame Kader-Karten-Ansicht (Feinpositionen, Flaggencode, Vertrags-/MV-Felder).
         *
         * @param array<string,mixed> $player
         */
        public static function normalizeYouthPlayerRowForSquadUi(DbConnection $db, array &$player) {
                self::ensureSchema($db);
                $dbPosHint = isset($player['position']) ? (string) $player['position'] : 'Mittelfeld';
                self::hydrateYouthFinePositionsIfEmpty($db, $player, $dbPosHint);
                self::syncYouthCoarsePositionFromFine($db, $player, false);
                $raw = isset($player['position']) ? (string) $player['position'] : 'Mittelfeld';
                if (in_array($raw, array('goaly', 'defense', 'midfield', 'striker'), true)) {
                        $rev = array('goaly' => 'Torwart', 'defense' => 'Abwehr', 'midfield' => 'Mittelfeld', 'striker' => 'Sturm');
                        $dbPosition = isset($rev[$raw]) ? $rev[$raw] : 'Mittelfeld';
                        $player['position'] = $raw;
                } else {
                        $dbPosition = $raw;
                        $player['position'] = PlayersDataService::_convertPosition($dbPosition);
                }
                $nation = isset($player['nation']) ? (string) $player['nation'] : '';
                $player['player_nationality'] = $nation;
                $player['player_nationality_filename'] = PlayersDataService::getFlagFilename($nation);
                $player['nation_flagfile'] = $player['player_nationality_filename'];
                // Geburtstag → player_birthday mappen (wie PlayersDataService für Profis),
                // damit das Template keinen Null-Fallback auf das heutige Datum rendert.
                $gbRaw = isset($player['geburtstag']) ? trim((string) $player['geburtstag']) : '';
                $player['player_birthday'] = ($gbRaw !== '' && $gbRaw !== '0000-00-00') ? $gbRaw : null;
                if (!isset($player['lending_matches'])) {
                        $player['lending_matches'] = 0;
                }
                if (!isset($player['lending_owner_id'])) {
                        $player['lending_owner_id'] = 0;
                }
                if (!isset($player['transfermarket'])) {
                        $player['transfermarket'] = 0;
                }
                if (!isset($player['unsellable'])) {
                        $player['unsellable'] = 0;
                }
                if (!isset($player['pseudonym'])) {
                        $player['pseudonym'] = '';
                }
                // Jugend: keine Profi-Verträge — Anzeige verbleibende Saisons (nicht st_matches / Spiele).
                $player['contract_matches'] = 0;
                $player['contract_salary'] = 0;
                $age = (int) (isset($player['age']) ? $player['age'] : 16);
                $player['youth_seasons_remaining'] = self::youthRemainingSeasonsAtAge($age);
                $str = (int) (isset($player['strength']) ? $player['strength'] : 0);
                if (!isset($player['marketvalue']) || (int) $player['marketvalue'] < 1) {
                        $mv = self::resolveYouthDisplayMarketValue($player);
                        if ($mv < 1 && isset($player['transfer_fee']) && (int) $player['transfer_fee'] > 0) {
                                $mv = (int) $player['transfer_fee'];
                        }
                        $player['marketvalue'] = max(0, $mv);
                }
                if (!isset($player['matches_injured'])) {
                        $player['matches_injured'] = 0;
                }
                if (!isset($player['einzeltraining'])) {
                        $player['einzeltraining'] = '0';
                }
        }

        /**
         * Marktwert für Anzeige: TM-Wert aus DB, sonst Systemwert (10.000–3 Mio., Wunderkinder bis 5 Mio.).
         *
         * @param array<string,mixed> $player
         */
        public static function resolveYouthDisplayMarketValue(array $player) {
                return self::_roundMarketValue(self::resolveYouthMarktwert($player, false));
        }

        /**
         * TM-Marktwert unverändert, sonst System-MV (10.000–3.000.000 €, Wunderkinder bis 5.000.000 €).
         *
         * @param array<string,mixed> $player
         * @param bool $persistInDb
         */
        public static function resolveYouthMarktwert(array &$player, $persistInDb = false, ?DbConnection $db = null) {
                $mv = isset($player['marktwert']) ? (int) $player['marktwert'] : 0;
                $strength = max(0, (int) ($player['strength'] ?? 0));
                if ($mv > 0 && !self::_looksLikeLegacyYouthAutoMarketValue($mv, $strength)) {
                        $roundedMv = self::_roundMarketValue($mv);
                        $player['marktwert'] = $roundedMv;
                        $player['marketvalue'] = $roundedMv;
                        if ($persistInDb && $db instanceof DbConnection && $roundedMv !== $mv) {
                                $youthId = isset($player['id']) ? (int) $player['id'] : 0;
                                if ($youthId > 0) {
                                        try {
                                                $db->queryUpdate(array('marktwert' => (string) $roundedMv), 'youthplayer', 'id = %d', $youthId);
                                        } catch (Exception $e) {
                                                // ignore
                                        }
                                }
                        }
                        return $roundedMv;
                }
                $mv = self::generateYouthSystemMarketValue($player);
                $player['marktwert'] = $mv;
                $player['marketvalue'] = $mv;
                if ($persistInDb && $db instanceof DbConnection) {
                        $youthId = isset($player['id']) ? (int) $player['id'] : 0;
                        if ($youthId > 0) {
                                try {
                                        $db->queryUpdate(array('marktwert' => (string) $mv), 'youthplayer', 'id = %d', $youthId);
                                } catch (Exception $e) {
                                        // ignore
                                }
                        }
                }
                return $mv;
        }

        /**
         * @param array<string,mixed> $player
         */
        public static function generateYouthSystemMarketValue(array $player) {
                $strength = max(1, (int) ($player['strength'] ?? 50));
                $age = max(14, min(21, (int) ($player['age'] ?? 16)));
                $pot = (int) ($player['potenzial'] ?? 0);
                $trait = trim((string) ($player['potenzial_trait'] ?? ''));
                $bandHi = (int) ($player['potenzial_band_max'] ?? 0);
                $maxMv = 3000000;
                if ($trait === 'wunderkind' || $pot >= 85 || $bandHi >= 85) {
                        $maxMv = 5000000;
                }
                $seed = (string) ($player['id'] ?? '') . '|' . (string) ($player['firstname'] ?? '') . '|mv';
                $val = (int) self::_youthBaselineMarketValue($strength, $age, $pot, 0, $seed, $maxMv);
                return max(10000, min($maxMv, self::_roundMarketValue($val)));
        }

        /**
         * Grobe Spielposition (DB: Torwart|Abwehr|Mittelfeld|Sturm) aus Feinposition.
         */
        public static function youthCoarsePositionGroupFromMain($main) {
                $main = strtoupper(trim((string) $main));
                if ($main === 'T') {
                        return 'Torwart';
                }
                if (in_array($main, array('LV', 'IV', 'RV'), true)) {
                        return 'Abwehr';
                }
                if (in_array($main, array('LM', 'RM', 'DM', 'OM', 'ZM'), true)) {
                        return 'Mittelfeld';
                }
                return 'Sturm';
        }

        /**
         * TM-/Scout-Positionslabel → Feinposition (T, LV, …).
         */
        public static function mapTmPositionLabelToFineCode($label) {
                $code = strtoupper(trim((string) $label));
                $valid = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
                if (in_array($code, $valid, true)) {
                        return $code;
                }
                $p = function_exists('mb_strtolower') ? mb_strtolower(trim((string) $label), 'UTF-8') : strtolower(trim((string) $label));
                if ($p === '') {
                        return '';
                }
                if (strpos($p, 'tor') !== false || strpos($p, 'goal') !== false || strpos($p, 'keeper') !== false) {
                        return 'T';
                }
                if (strpos($p, 'linksaußen') !== false || strpos($p, 'left wing') !== false || $p === 'la') {
                        return 'LS';
                }
                if (strpos($p, 'rechtsaußen') !== false || strpos($p, 'right wing') !== false || $p === 'ra') {
                        return 'RS';
                }
                if (strpos($p, 'mittelstürmer') !== false || strpos($p, 'centre-forward') !== false || strpos($p, 'center forward') !== false) {
                        return 'MS';
                }
                if ((strpos($p, 'links') !== false || strpos($p, 'left') !== false) && (strpos($p, 'vert') !== false || strpos($p, 'back') !== false || strpos($p, 'def') !== false)) {
                        return 'LV';
                }
                if ((strpos($p, 'rechts') !== false || strpos($p, 'right') !== false) && (strpos($p, 'vert') !== false || strpos($p, 'back') !== false || strpos($p, 'def') !== false)) {
                        return 'RV';
                }
                if (strpos($p, 'innenvert') !== false || strpos($p, 'centre-back') !== false || strpos($p, 'center back') !== false || $p === 'iv') {
                        return 'IV';
                }
                if (strpos($p, 'defensiv') !== false && strpos($p, 'mittel') !== false) {
                        return 'DM';
                }
                if (strpos($p, 'offensiv') !== false && strpos($p, 'mittel') !== false) {
                        return 'OM';
                }
                if (strpos($p, 'zentral') !== false && strpos($p, 'mittel') !== false) {
                        return 'ZM';
                }
                if ((strpos($p, 'links') !== false || strpos($p, 'left') !== false) && strpos($p, 'mittel') !== false) {
                        return 'LM';
                }
                if ((strpos($p, 'rechts') !== false || strpos($p, 'right') !== false) && strpos($p, 'mittel') !== false) {
                        return 'RM';
                }
                if (strpos($p, 'sturm') !== false || strpos($p, 'angriff') !== false || strpos($p, 'forward') !== false || strpos($p, 'striker') !== false) {
                        return 'MS';
                }
                if (strpos($p, 'abwehr') !== false || strpos($p, 'defender') !== false || strpos($p, 'defence') !== false) {
                        return 'IV';
                }
                if (strpos($p, 'mittelfeld') !== false || strpos($p, 'midfield') !== false) {
                        return 'ZM';
                }
                return '';
        }

        /**
         * Gleicht grobe DB-Position (Spielposition) an Feinpositionen an.
         *
         * @param array<string,mixed> $player
         */
        public static function syncYouthCoarsePositionFromFine(DbConnection $db, array &$player, $persist = false) {
                self::ensureSchema($db);
                $main = trim((string) ($player['position_main'] ?? ''));
                if ($main === '') {
                        return;
                }
                $group = self::youthCoarsePositionGroupFromMain($main);
                $player['position'] = $group;
                if ($persist) {
                        $youthId = isset($player['id']) ? (int) $player['id'] : 0;
                        if ($youthId > 0) {
                                try {
                                        $db->queryUpdate(array('position' => (string) $group), 'youthplayer', 'id = %d', $youthId);
                                } catch (Exception $e) {
                                        // ignore
                                }
                        }
                }
        }

        /**
         * Feinpositionen aus Scout-/TM-Kandidat (tm_position_* oder tm_positions-Text).
         *
         * @param array<string,mixed> $candidate
         * @return array{position_main:string,position_second:string,position_third:string}
         */
        public static function finePositionsFromScoutCandidate(array $candidate) {
                $main = trim((string) ($candidate['tm_position_main'] ?? ''));
                $second = trim((string) ($candidate['tm_position_second'] ?? ''));
                $third = trim((string) ($candidate['tm_position_third'] ?? ''));
                if ($main === '' && strlen(trim((string) ($candidate['tm_positions'] ?? '')))) {
                        $parts = preg_split('/[,;\/|]+/u', (string) $candidate['tm_positions']);
                        if (is_array($parts)) {
                                $codes = array();
                                foreach ($parts as $part) {
                                        $code = self::mapTmPositionLabelToFineCode($part);
                                        if ($code !== '' && !in_array($code, $codes, true)) {
                                                $codes[] = $code;
                                        }
                                }
                                if (count($codes)) {
                                        $main = $codes[0];
                                }
                                if (count($codes) > 1) {
                                        $second = $codes[1];
                                }
                                if (count($codes) > 2) {
                                        $third = $codes[2];
                                }
                        }
                }
                return array(
                        'position_main' => $main,
                        'position_second' => $second,
                        'position_third' => $third,
                );
        }

        /**
         * Einheitliche Profil-Anzeige (Name, Alter, Stärke, Marktwert wie im Jugendkader).
         *
         * @param array<string,mixed> $player
         */
        public static function hydrateYouthRowForProfileDisplay(WebSoccer $websoccer, DbConnection $db, array &$player) {
                self::ensureSchema($db);
                self::sanitizeYouthPlayerNameFields($player);
                self::syncYouthCoarsePositionFromFine($db, $player, true);
                self::resolveYouthMarktwert($player, true, $db);
                self::normalizeYouthPlayerRowForSquadUi($db, $player);

                $age = (int) (isset($player['age']) ? $player['age'] : 0);
                if ($age < 1) {
                        $fromBirth = self::ageFromBirthdayField(isset($player['geburtstag']) ? (string) $player['geburtstag'] : '');
                        if ($fromBirth > 0) {
                                $player['age'] = $fromBirth;
                        }
                }

                $strength = (int) (isset($player['strength']) ? $player['strength'] : 0);
                if ($strength < 1) {
                        $resolved = self::resolveYouthStrengthFromDerived($player);
                        if ($resolved > 0) {
                                $player['strength'] = $resolved;
                        }
                }
        }

        /**
         * Entfernt Saison-Suffixe aus TM-Namen (z. B. „Boris 25/26“) und teilt Vor-/Nachname.
         *
         * @param array<string,mixed> $player
         */
        public static function sanitizeYouthPlayerNameFields(array &$player) {
                $first = trim((string) ($player['firstname'] ?? ''));
                $last = trim((string) ($player['lastname'] ?? ''));

                // TM-/Scout-Titel wie „Boris 25/26“ oder „Max Mustermann 24/25“
                $first = preg_replace('/\s*\d{2}\s*\/\s*\d{2}\s*$/u', '', $first);
                $first = preg_replace('/\s+\d{2}\/\d{2}$/u', '', $first);
                $first = preg_replace('/\s+(?:19|20)\d{2}\s*$/u', '', $first);
                $first = trim((string) $first);
                if ($last !== '' && preg_match('/^\d{2}\s*\/\s*\d{2}$/u', $last)) {
                        $last = '';
                }
                if ($last !== '' && preg_match('/^(?:19|20)\d{2}$/u', $last)) {
                        $last = '';
                }

                if ($last === '' && strpos($first, ' ') !== false) {
                        $parts = preg_split('/\s+/u', $first, 2, PREG_SPLIT_NO_EMPTY);
                        if (is_array($parts) && count($parts) >= 2) {
                                $first = trim((string) $parts[0]);
                                $last = trim((string) $parts[1]);
                        }
                }

                if ($first !== '') {
                        $player['firstname'] = $first;
                }
                if ($last !== '') {
                        $player['lastname'] = $last;
                }
        }

        /**
         * @param array<string,mixed> $player
         */
        public static function resolveYouthStrengthFromDerived(array $player) {
                $s = (int) (isset($player['strength']) ? $player['strength'] : 0);
                if ($s > 0) {
                        return $s;
                }

                if (class_exists('TransfermarketPresentationService')) {
                        $probe = $player;
                        if (!isset($probe['position']) && isset($player['position'])) {
                                $dbPos = (string) $player['position'];
                                if (in_array($dbPos, array('goaly', 'defense', 'midfield', 'striker'), true)) {
                                        $probe['position'] = $dbPos;
                                } elseif (class_exists('PlayersDataService')) {
                                        $probe['position'] = PlayersDataService::_convertPosition($dbPos);
                                }
                        }
                        $stats = TransfermarketPresentationService::computeCardStats($probe);
                        $ges = (int) ($stats['ges'] ?? 0);
                        if ($ges > 1) {
                                return $ges;
                        }
                }

                $sum = 0;
                $n = 0;
                for ($i = 1; $i <= 8; $i++) {
                        $v = isset($player['pa_' . $i]) ? (int) $player['pa_' . $i] : 0;
                        if ($v > 0) {
                                $sum += $v;
                                $n++;
                        }
                }
                if ($n > 0) {
                        return (int) round($sum / $n);
                }

                return 0;
        }

        /**
         * @param string $birthday Y-m-d oder konfiguriertes Datumsformat
         */
        /** Reconcile the stored age used by legacy squad and market filters. */
        public static function synchronizeBirthdayAges(DbConnection $db): void {
                if (!self::_hasColumn($db,'youthplayer','geburtstag')) return;
                $today = new DateTimeImmutable('today');
                $day = $today->format('Y-m-d');
                $predicate = "geburtstag BETWEEN '1900-01-01' AND '$day'
                        AND NOT (age <=> TIMESTAMPDIFF(YEAR,geburtstag,'$day'))";
                $players = $db->querySelect('id','youthplayer',$predicate.' ORDER BY id',null,200);
                foreach ($players as $player) {
                        $id = (int)$player['id'];
                        TrainingCenterService::atomic($db,static function() use ($db,$id,$today) {
                                $row = TrainingCenterService::rows($db,"SELECT * FROM youthplayer WHERE id=$id FOR UPDATE")[0] ?? null;
                                if (!$row) return;
                                $birth = GamePlayerDevelopmentService::birthday((string)($row['geburtstag']??''));
                                if (!$birth || $birth > $today) return;
                                $age = $birth->diff($today)->y;
                                if ($age === (int)$row['age']) return;
                                self::onYouthPlayerAgeIncrementPlaystyles($db,$row,$age);
                                $db->queryUpdate(['age'=>$age],'youthplayer','id=%d',$id);
                        });
                }
                $players->free();
        }

        public static function ageFromBirthdayField($birthday) {
                $birth = GamePlayerDevelopmentService::birthday(trim((string)$birthday));
                $today = new DateTimeImmutable('today');
                return $birth && $birth <= $today ? $birth->diff($today)->y : 0;
        }


        /**
         * Provides a youth player with specified ID. Throws an exception if player could not be found.
         * Query is cached.
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         * @param I18n $i18n Messages context.
         * @param int $playerId ID of player.
         * @throws Exception if no player with specified ID could be found. Containing a Page-not-found message.
         * @return array assoc. array of player data.
         */
        public static function getYouthPlayerById(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $playerId) {
                $fromTable = "youthplayer";

                self::ensureSchema($db);

                if (class_exists('LanguagesDataService')) {
                        try {
                                LanguagesDataService::ensureSchema($db);
                        } catch (Exception $e) {
                                // ignore
                        }
                }
                if (class_exists('PlayerPotentialService')) {
                        try {
                                PlayerPotentialService::ensureSchema($db);
                        } catch (Exception $e) {
                                // ignore
                        }
                }

                $players = $db->queryCachedSelect("*", $fromTable, "id = %d", $playerId);

                if (!count($players)) {
                        throw new Exception(getMessage("error_page_not_found"));
                }

                $player = $players[0];

                if (!GamePlayerDevelopmentService::installed($db) && (self::youthPlayerNeedsPaPlaystyleBackfill($player) || self::youthPlayerGlobalAttributesNeedFill($player))) {
                        self::fillYouthPlayerPaAndPlaystyles($db, $playerId);
                        $players = $db->queryCachedSelect("*", $fromTable, "id = %d", $playerId);
                        if (count($players)) {
                                $player = $players[0];
                        }
                }

                if (class_exists('LanguagesDataService')) {
                        try {
                                LanguagesDataService::ensureYouthPlayerLanguagesInitialized($websoccer, $db, $player);
                                // Derived course display fields (same logic as professional players UI).
                                $courseSlot = isset($player['language_course_slot']) ? (int) $player['language_course_slot'] : 0;
                                $weeksRemaining = isset($player['language_course_weeks_remaining']) ? (int) $player['language_course_weeks_remaining'] : 0;
                                $weeksTotal = isset($player['language_course_weeks_total']) ? (int) $player['language_course_weeks_total'] : 0;
                                if ($courseSlot > 0 && $weeksTotal > 0 && $weeksRemaining >= 0) {
                                        $player['language_course_months_total'] = LanguagesDataService::weeksToMonthsCeil($weeksTotal);
                                        $player['language_course_months_remaining'] = LanguagesDataService::weeksToMonthsCeil($weeksRemaining);
                                        $player['language_course_months_done'] = max(0,
                                                ((int) $player['language_course_months_total']) - ((int) $player['language_course_months_remaining']));
                                } else {
                                        $player['language_course_months_total'] = 0;
                                        $player['language_course_months_remaining'] = 0;
                                        $player['language_course_months_done'] = 0;
                                }
                        } catch (Exception $e) {
                                // ignore to keep UI usable
                        }
                }

                $dbPosition = isset($player['position']) ? (string) $player['position'] : 'Mittelfeld';
                self::hydrateYouthFinePositionsIfEmpty($db, $player, $dbPosition);

                $player['player_playstyles'] = array();
                if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
                        $player['player_playstyles'] = PlayerPlayingStyleService::labelsForIds(
                                PlayerPlayingStyleService::fromDbRow(array_merge($player, array('position_main' => self::mainPositionForYouthPromotion($player))))
                        );
                }

                if (class_exists('PlayerPotentialService')) {
                        try {
                                $h = (int) ($player['potenzial'] ?? 0);
                                $b = (int) ($player['potenzial_band_min'] ?? 0);
                                $yid = (int) ($player['id'] ?? 0);
                                if (!GamePlayerDevelopmentService::installed($db) && $h > 0 && $b < 1 && $yid > 0) {
                                        $probe = $db->querySelect('*', 'youthplayer', 'id = %d', $yid, 1);
                                        $rawRow = $probe->fetch_array();
                                        $probe->free();
                                        if ($rawRow) {
                                                PlayerPotentialService::ensureYouthPotenzialInDb($db, $rawRow);
                                                $player['potenzial_band_min'] = (float) ($rawRow['potenzial_band_min'] ?? 0);
                                                $player['potenzial_band_max'] = (float) ($rawRow['potenzial_band_max'] ?? 0);
                                                $player['potenzial_trend'] = (int) ($rawRow['potenzial_trend'] ?? 0);
                                                $player['potenzial_trait'] = (string) ($rawRow['potenzial_trait'] ?? '');
                                                if (isset($rawRow['talent_factor'])) {
                                                        $player['talent_factor'] = (float) $rawRow['talent_factor'];
                                                }
                                                if (isset($rawRow['form_rating'])) {
                                                        $player['form_rating'] = (float) $rawRow['form_rating'];
                                                }
                                                if (isset($rawRow['development_rate'])) {
                                                        $player['development_rate'] = (int) $rawRow['development_rate'];
                                                }
                                        }
                                }
                        } catch (Throwable $e) {
                                // ignore
                        }
                }

                return $player;
        }

        /**
         * Find all youth players of a specified team, ordered by position, last name and first name.
         * Query is cached.
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         * @param int $teamId ID of team.
         * @return array array of youth players or empty array if team has no youth players.
         */
        public static function getYouthPlayersOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {

                $fromTable = "youthplayer";
                $whereCondition = "team_id = %d ORDER BY position ASC, lastname ASC, firstname ASC";

                $players = $db->queryCachedSelect("*", $fromTable, $whereCondition, $teamId);

                return $players;
        }

        /**
         * County outh players of a team.
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         * @param int $teamId ID of team
         * @return int number of youth players who belong to the specified team.
         */
        public static function countYouthPlayersOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
                $fromTable = "youthplayer";


                $result = $db->querySelect("COUNT(*) AS hits", $fromTable, "team_id = %d", $teamId);
                $players = $result->fetch_array();
                $result->free();

                if ($players) {
                        return $players["hits"];
                }

                return 0;
        }

        /**
         * Provides the salary to pay per match for all youth players of a specified team.
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         * @param int $teamId ID of team
         * @return int total sum of players salary
         */
        public static function computeSalarySumOfYouthPlayersOfTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
                $fromTable = "youthplayer";


                $result = $db->querySelect("SUM(strength) AS strengthsum", $fromTable, "team_id = %d", $teamId);
                $players = $result->fetch_array();
                $result->free();

                if ($players) {
                        return $players["strengthsum"] * getConfig("youth_salary_per_strength");
                }

                return 0;
        }

        /**
         * Provides youth players of team, grouped by position.
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         * @param int $clubId ID of team
         * @param string $positionSort ASC or DESC
         * @return array asoc. array of youth players, with key=converted position ID, value=list of players
         */
        public static function getYouthPlayersOfTeamByPosition(WebSoccer $websoccer, DbConnection $db, $clubId, $positionSort = "ASC") {
                self::ensureSchema($db);
                $columns = "*";
                $fromTable = "youthplayer";
                $suspClause = '';
                if (self::_hasColumn($db, 'youthplayer', 'gesperrt')) {
                        $suspClause = ' AND gesperrt < 1';
                }
                $whereCondition = "team_id = %d" . $suspClause . ' ORDER BY position ' . $positionSort . ', lastname ASC, firstname ASC';
                $result = $db->querySelect($columns, $fromTable, $whereCondition, $clubId);

                $players = array();
                while ($player = $result->fetch_array()) {
                        $dbPosition = isset($player['position']) ? (string) $player['position'] : 'Mittelfeld';
                        $player["position"] = PlayersDataService::_convertPosition($dbPosition);
                        $player["player_nationality"] = $player["nation"]; // make compliant with professional matches formation form
                        $player["player_nationality_filename"] = PlayersDataService::getFlagFilename($player["nation"]);
                        self::hydrateYouthFinePositionsIfEmpty($db, $player, $dbPosition);

                        // Provide formation UI compatible derived values.
                        // Youth has no per-match fitness/form in the legacy schema; show sensible defaults unless present.
                        if (!isset($player['strength_freshness'])) {
                                $player['strength_freshness'] = 100;
                        }
                        if (!isset($player['form_rating'])) {
                                $player['form_rating'] = 50;
                        }

                        // Compute compact tactical categories (OFF/DEF/PAS/TEM) analogous to professional players.
                        $player['attr_off'] = 0;
                        $player['attr_def'] = 0;
                        $player['attr_pas'] = 0;
                        $player['attr_tem'] = 0;
                        if (class_exists('PlayerGlobalAttributeService') && class_exists('PlayerAttributeDefinitionService')) {
                                try {
                                        $paRow = array('position_main' => isset($player['position_main']) ? (string) $player['position_main'] : '');
                                        for ($pai = 1; $pai <= 8; $pai++) {
                                                $k = 'pa_' . $pai;
                                                $paRow[$k] = isset($player[$k]) ? (int) $player[$k] : 50;
                                        }
                                        $positionAttrRows = PlayerAttributeDefinitionService::getAttributeSlotDisplayRows($paRow);
                                        $categoryRows = PlayerGlobalAttributeService::getCategoryRowsForPlayer($player, $positionAttrRows);
                                        foreach ($categoryRows as $cat) {
                                                if (!is_array($cat) || !isset($cat['id'])) {
                                                        continue;
                                                }
                                                $id = (string) $cat['id'];
                                                $avg = isset($cat['average']) ? (int) $cat['average'] : 0;
                                                if ($id === 'offensive') {
                                                        $player['attr_off'] = $avg;
                                                } elseif ($id === 'defensive') {
                                                        $player['attr_def'] = $avg;
                                                } elseif ($id === 'passen') {
                                                        $player['attr_pas'] = $avg;
                                                } elseif ($id === 'tempo') {
                                                        $player['attr_tem'] = $avg;
                                                }
                                        }
                                } catch (\Throwable $ignored) {
                                        // keep defaults (0)
                                }
                        }
                        $players[$player["position"]][] = $player;
                }
                $result->free();

                return $players;
        }

        /**
         * @return bool
         */
        public static function hasGesperrtColumn(DbConnection $db) {
                self::ensureSchema($db);
                return self::_hasColumn($db, 'youthplayer', 'gesperrt');
        }

        /**
         * Jugendspieler mit ausstehender Spielsperre (Rot/Gelb-Rot / Sperrzyklen aus Simulation).
         *
         * @return bool
         */
        public static function isYouthPlayerSuspended(DbConnection $db, $teamId, $playerId) {
                if (!self::hasGesperrtColumn($db)) {
                        return false;
                }
                $playerId = (int) $playerId;
                $teamId = (int) $teamId;
                if ($playerId < 1 || $teamId < 1) {
                        return false;
                }
                $r = $db->querySelect('gesperrt', 'youthplayer', 'id = %d AND team_id = %d', array($playerId, $teamId), 1);
                $row = $r->fetch_array();
                $r->free();
                return $row && (int) ($row['gesperrt'] ?? 0) > 0;
        }

        /**
         * @return bool TRUE wenn Jugendspieler laut youthplayer.verletzt noch ausfällt.
         */
        public static function isYouthPlayerInjured(DbConnection $db, $teamId, $playerId) {
                $playerId = (int) $playerId;
                $teamId = (int) $teamId;
                if ($playerId < 1 || $teamId < 1) {
                        return false;
                }
                if (!self::_hasColumn($db, 'youthplayer', 'verletzt')) {
                        return false;
                }
                $r = $db->querySelect('verletzt', 'youthplayer', 'id = %d AND team_id = %d', array($playerId, $teamId), 1);
                $row = $r->fetch_array();
                $r->free();
                return $row && (int) ($row['verletzt'] ?? 0) > 0;
        }

        /**
         * Wie bei Profis: Spieler ohne Einsatz bei diesem Jugendspiel → Sperrtage -1.
         *
         * @param array<int,int|string> $playedPlayerIds
         */
        public static function decrementYouthSuspensionForAbsentPlayers(DbConnection $db, $teamId, array $playedPlayerIds) {
                if (!self::hasGesperrtColumn($db)) {
                        return;
                }
                $teamId = (int) $teamId;
                if ($teamId < 1) {
                        return;
                }
                $played = array();
                foreach ($playedPlayerIds as $pid) {
                        $played[(int) $pid] = true;
                }
                $r = $db->querySelect('id, gesperrt', 'youthplayer', 'team_id = %d AND gesperrt > 0', $teamId);
                while ($row = $r->fetch_array()) {
                        $id = (int) ($row['id'] ?? 0);
                        if ($id < 1 || isset($played[$id])) {
                                continue;
                        }
                        $newG = max(0, (int) ($row['gesperrt'] ?? 0) - 1);
                        $db->queryUpdate(array('gesperrt' => $newG), 'youthplayer', 'id = %d', $id);
                }
                $r->free();
        }

        /**
         * Provides number of youth players who are marked as transferable (i.e. having a transfer fee higher than 0).
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         * @param string $positionFilter DB value of position to filter for.
         * @return int number of tranferabl youth players.
         */
        public static function countTransferableYouthPlayers(WebSoccer $websoccer, DbConnection $db, $positionFilter = NULL, $positionMainFilter = NULL) {
                $fromTable = "youthplayer";

                $parameters = "";
                $whereCondition = "transfer_fee > 0";

                if ($positionFilter != NULL) {
                        $whereCondition .= " AND position = '%s'";
                        $parameters = $positionFilter;
                }
                if ($positionMainFilter != NULL) {
                        $whereCondition .= " AND position_main = '%s'";
                        if ($parameters === "") $parameters = $positionMainFilter;
                        else $parameters = array($parameters, $positionMainFilter);
                }

                $result = $db->querySelect("COUNT(*) AS hits", $fromTable, $whereCondition, $parameters);
                $players = $result->fetch_array();
                $result->free();

                if ($players) {
                        return $players["hits"];
                }

                return 0;
        }

        /**
         * Provides youth players who are transferable.
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         * @param string|NULL $positionFilter DB value of position to filter for.
         * @param int $startIndex fetch start index.
         * @param int $entries_per_page Number of items to fetch.
         * @return array Array of players or empty array if no youth players found.
         */
        public static function getTransferableYouthPlayers(WebSoccer $websoccer, DbConnection $db,
                        $startIndex, $entries_per_page, $positionFilter = NULL, $positionMainFilter = NULL) {

                $columns = array(
                                "P.id" => "player_id",
                                "P.firstname" => "firstname",
                                "P.lastname" => "lastname",
                                "P.position" => "position",
                                "P.nation" => "nation",
                                "P.transfer_fee" => "transfer_fee",
                                "P.loan_market_enabled" => "loan_market_enabled",
                                "P.loan_market_fee" => "loan_market_fee",
                                "P.age" => "age",
                                "P.strength" => "strength",
                                "P.st_matches" => "st_matches",
                                "P.st_goals" => "st_goals",
                                "P.st_assists" => "st_assists",
                                "P.st_cards_yellow" => "st_cards_yellow",
                                "P.st_cards_yellow_red" => "st_cards_yellow_red",
                                "P.st_cards_red" => "st_cards_red",
                                "P.team_id" => "team_id",
                                "C.name" => "team_name",
                                "C.bild" => "team_picture",
                                "C.user_id" => "user_id",
                                "U.nick" => "user_nick",
                                "U.email" => "user_email",
                                "U.picture" => "user_picture"
                                );

                $fromTable = "youthplayer AS P";
                $fromTable .= " INNER JOIN verein AS C ON C.id = P.team_id";
                $fromTable .= " LEFT JOIN user AS U ON U.id = C.user_id";

                $parameters = "";
                $whereCondition = "P.transfer_fee > 0";

                if ($positionFilter != NULL) {
                        $whereCondition .= " AND P.position = '%s'";
                        $parameters = $positionFilter;
                }
                if ($positionMainFilter != NULL) {
                        $whereCondition .= " AND P.position_main = '%s'";
                        if ($parameters === "") $parameters = $positionMainFilter;
                        else $parameters = array($parameters, $positionMainFilter);
                }

                $whereCondition .= " ORDER BY P.strength DESC";

                $players = array();

                $limit = $startIndex .",". $entries_per_page;
                $result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);
                while ($player = $result->fetch_array()) {
                        $player["user_picture"] = UsersDataService::getUserProfilePicture($websoccer, $player["user_picture"], $player["user_email"], 20);
                        $player["nation_flagfile"] = PlayersDataService::getFlagFilename($player["nation"]);
                        if (isset($player['team_name'])) {
                                $player['team_name'] = self::appendYouthTeamLabel($player['team_name']);
                        }
                        $players[] = $player;
                }
                $result->free();

                return $players;
        }

        public static function countLoanMarketYouthPlayers(WebSoccer $websoccer, DbConnection $db, $positionFilter = NULL, $positionMainFilter = NULL) {
                $fromTable = "youthplayer";
                $parameters = "";
                $whereCondition = "loan_market_enabled = '1' AND loan_market_fee > 0";
                if ($positionFilter != NULL) {
                        $whereCondition .= " AND position = '%s'";
                        $parameters = $positionFilter;
                }
                if ($positionMainFilter != NULL) {
                        $whereCondition .= " AND position_main = '%s'";
                        if ($parameters === "") $parameters = $positionMainFilter;
                        else $parameters = array($parameters, $positionMainFilter);
                }
                $result = $db->querySelect("COUNT(*) AS hits", $fromTable, $whereCondition, $parameters);
                $players = $result->fetch_array();
                $result->free();
                return $players ? (int) $players["hits"] : 0;
        }

        public static function getLoanMarketYouthPlayers(WebSoccer $websoccer, DbConnection $db, $startIndex, $entries_per_page, $positionFilter = NULL, $positionMainFilter = NULL) {
                $columns = array(
                        "P.id" => "player_id",
                        "P.firstname" => "firstname",
                        "P.lastname" => "lastname",
                        "P.position" => "position",
                        "P.position_main" => "position_main",
                        "P.nation" => "nation",
                        "P.loan_market_fee" => "loan_market_fee",
                        "P.age" => "age",
                        "P.strength" => "strength",
                        "P.team_id" => "team_id",
                        "C.name" => "team_name",
                        "C.bild" => "team_picture",
                        "C.user_id" => "user_id",
                        "U.nick" => "user_nick",
                        "U.email" => "user_email",
                        "U.picture" => "user_picture"
                );
                $fromTable = "youthplayer AS P INNER JOIN verein AS C ON C.id = P.team_id LEFT JOIN user AS U ON U.id = C.user_id";
                $parameters = "";
                $whereCondition = "P.loan_market_enabled = '1' AND P.loan_market_fee > 0";
                if ($positionFilter != NULL) {
                        $whereCondition .= " AND P.position = '%s'";
                        $parameters = $positionFilter;
                }
                if ($positionMainFilter != NULL) {
                        $whereCondition .= " AND P.position_main = '%s'";
                        if ($parameters === "") $parameters = $positionMainFilter;
                        else $parameters = array($parameters, $positionMainFilter);
                }
                $whereCondition .= " ORDER BY P.strength DESC";
                $players = array();
                $limit = $startIndex . "," . $entries_per_page;
                $result = $db->querySelect($columns, $fromTable, $whereCondition, $parameters, $limit);
                while ($player = $result->fetch_array()) {
                        $player["user_picture"] = UsersDataService::getUserProfilePicture($websoccer, $player["user_picture"], $player["user_email"], 20);
                        $player["nation_flagfile"] = PlayersDataService::getFlagFilename($player["nation"]);
                        if (isset($player['team_name'])) $player['team_name'] = self::appendYouthTeamLabel($player['team_name']);
                        $players[] = $player;
                }
                $result->free();
                return $players;
        }

        /**
         * Provides a list of all available youth scouts.
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         * @param string $sortColumns ORDER BY part of query.
         * @return array array of scouts or empty array if no scouts available.
         */
        public static function getScouts(WebSoccer $websoccer, DbConnection $db, $sortColumns = "expertise DESC, name ASC") {
                self::ensureDefaultYouthScouts($db);
                $result = $db->querySelect("*","youthscout", "1=1 ORDER BY " . $sortColumns);

                $scouts = array();
                while ($scout = $result->fetch_array()) {
                        $scouts[] = $scout;
                }
                $result->free();

                return $scouts;
        }

        /**
         * Seeds the global youth scout market when a fresh installation has no scouts yet.
         *
         * @param DbConnection $db DB connection.
         */
        public static function ensureDefaultYouthScouts(DbConnection $db) {
                $result = @$db->querySelect("COUNT(*) AS cnt", "youthscout", "1=1", null, 1);
                if (!$result) {
                        return;
                }
                $row = $result->fetch_array();
                $result->free();
                if ((int) ($row["cnt"] ?? 0) >= 250) {
                        return;
                }

                $base = defined("BASE_FOLDER") ? rtrim(BASE_FOLDER, "/\\") : dirname(dirname(__DIR__));
                $migrationFile = $base . "/install/migrations/202608310002_youth_scout_catalog.sql";
                if (is_readable($migrationFile) || (int) ($row["cnt"] ?? 0) > 0) {
                        return;
                }

                $optionalColumns = array(
                        "network",
                        "experience",
                        "region",
                        "personality",
                        "level",
                        "xp",
                        "missions_completed",
                        "favorite_region",
                        "negotiation",
                        "internationality",
                        "people_knowledge",
                        "potential_assessment",
                        "position_knowledge",
                        "talents_found",
                        "professionals_found",
                        "national_players_found",
                        "transfer_revenue"
                );
                $hasColumn = array();
                foreach ($optionalColumns as $column) {
                        $hasColumn[$column] = self::_hasColumn($db, "youthscout", $column);
                }

                $rows = array(
                        array("Jonas Berger", 82, 45000, "Mittelfeld", 78, 70, "Deutschland", "balanced", 2, "Deutschland", 64, 72, 69, 80),
                        array("Mikael Sorensen", 76, 38000, "Abwehr", 74, 66, "Skandinavien", "patient", 1, "Dänemark", 58, 68, 72, 74),
                        array("Rui Carvalho", 88, 62000, "Sturm", 84, 78, "Südeuropa", "ambitious", 3, "Portugal", 70, 82, 77, 81),
                        array("Amadou Keita", 81, 52000, "Sturm", 86, 73, "Westafrika", "instinctive", 2, "Nigeria", 62, 88, 71, 76),
                        array("Luca Moretti", 73, 33000, "Torwart", 68, 64, "Italien", "precise", 1, "Italien", 56, 61, 75, 85),
                        array("Mateo Alvarez", 85, 58000, "Mittelfeld", 88, 75, "Südamerika", "creative", 2, "Argentinien", 67, 84, 78, 79),
                        array("Tom de Vries", 70, 30000, "Abwehr", 72, 61, "Benelux", "balanced", 1, "Niederlande", 55, 66, 65, 70),
                        array("Kenji Nakamura", 79, 47000, "Mittelfeld", 82, 69, "Asien", "methodical", 2, "Japan", 60, 80, 74, 78)
                );

                foreach ($rows as $row) {
                        $data = array(
                                "name" => $row[0],
                                "expertise" => (string) $row[1],
                                "fee" => (string) $row[2],
                                "speciality" => $row[3]
                        );
                        if ($hasColumn["network"]) $data["network"] = (string) $row[4];
                        if ($hasColumn["experience"]) $data["experience"] = (string) $row[5];
                        if ($hasColumn["region"]) $data["region"] = $row[6];
                        if ($hasColumn["personality"]) $data["personality"] = $row[7];
                        if ($hasColumn["level"]) $data["level"] = (string) $row[8];
                        if ($hasColumn["favorite_region"]) $data["favorite_region"] = $row[9];
                        if ($hasColumn["negotiation"]) $data["negotiation"] = (string) $row[10];
                        if ($hasColumn["internationality"]) $data["internationality"] = (string) $row[11];
                        if ($hasColumn["people_knowledge"]) $data["people_knowledge"] = (string) $row[12];
                        if ($hasColumn["potential_assessment"]) $data["potential_assessment"] = (string) max(50, min(99, (int) $row[1] - 2));
                        if ($hasColumn["position_knowledge"]) $data["position_knowledge"] = (string) $row[13];
                        if ($hasColumn["xp"]) $data["xp"] = "0";
                        if ($hasColumn["missions_completed"]) $data["missions_completed"] = "0";
                        if ($hasColumn["talents_found"]) $data["talents_found"] = "0";
                        if ($hasColumn["professionals_found"]) $data["professionals_found"] = "0";
                        if ($hasColumn["national_players_found"]) $data["national_players_found"] = "0";
                        if ($hasColumn["transfer_revenue"]) $data["transfer_revenue"] = "0";
                        $db->queryInsert($data, "youthscout");
                }
        }

        /**
         * Provides scout data set with specified ID. Throws exception if invalid ID.
         *
         * @param WebSoccer $websoccer application context.
         * @param DbConnection $db DB connection-
         * @param I18n $i18n messages context.
         * @param int $scoutId ID of scout
         * @throws Exception if no scout with specified ID could be found.
         * @return array assoc array of scout data.
         */
        public static function getScoutById(WebSoccer $websoccer, DbConnection $db, I18n $i18n, $scoutId) {
                self::ensureDefaultYouthScouts($db);
                $result = $db->querySelect("*", "youthscout", "id = %d", $scoutId);
                $scout = $result->fetch_array();
                $result->free();

                if (!$scout) {
                        throw new Exception(getMessage("youthteam_scouting_err_invalidscout"));
                }

                return $scout;
        }

        /**
         * Provide the timestamp of the last scouting execution by the specified team.
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         * @param int $teamId ID of team.
         * @return number UNIX timestamp of last scouting. 0 if never executed before.
         */
        public static function getLastScoutingExecutionTime(WebSoccer $websoccer, DbConnection $db, $teamId) {
                $result = $db->querySelect("scouting_last_execution","verein",
                                "id = %d", $teamId);
                $scouted = $result->fetch_array();
                $result->free();

                if (!$scouted) {
                        return 0;
                }

                return $scouted["scouting_last_execution"];
        }

        /**
         * Provides a list of country names which are feasable for player generation (i.e. scouting).
         * These are the names of the folders containing dummy names.
         *
         * @return array array of (untranslated) country names which can be used for generating new players.
         */
        public static function getPossibleScoutingCountries() {
                $countries = array();
                foreach (self::getNamesBaseDirectories() as $baseDir) {
                        if (!is_dir($baseDir)) {
                                continue;
                        }
                        $iterator = new DirectoryIterator($baseDir);
                        while($iterator->valid()) {
                                if ($iterator->isDir() && !$iterator->isDot()) {
                                        $countries[] = $iterator->getFilename();
                                }
                                $iterator->next();
                        }
                }

                $countries = array_values(array_unique($countries));
                sort($countries);
                return $countries;
        }

        /**
         * Scouting countries grouped by confederation (UI helper).
         * Country keys are used for nation/flags/i18n option_* keys.
         *
         * @return array<string, array{label:string,color:string,countries:array<int,string>}>
         */
        public static function getScoutingConfederations() {
                // Minimal, pragmatic mapping (can be extended anytime).
                // Keys are used in request parameter "conf".
                return array(
                        'UEFA' => array(
                                'label' => 'UEFA',
                                'color' => '#2b7cff',
                                'countries' => array(
                                        'Deutschland','England','Spanien','Italien','Frankreich','Portugal','Niederlande','Belgien','Schweiz','Oesterreich',
                                        'Daenemark','Schweden','Norwegen','Finnland','Island','Irland','Schottland','Wales','Polen','Tschechien',
                                        'Slowakei','Ungarn','Rumaenien','Bulgarien','Kroatien','Serbien','Bosnien','Slowenien','Griechenland','Tuerkei',
                                        'Ukraine','Russland','Weissrussland','Litauen','Lettland','Estland','Albanien','Nordmazedonien','Montenegro'
                                ),
                        ),
                        'CAF' => array(
                                'label' => 'CAF',
                                'color' => '#ffd24a',
                                'countries' => array(
                                        'Marokko','Algerien','Tunesien','Aegypten','Senegal','Mali','Elfenbeinkueste','Ghana','Nigeria','Kamerun',
                                        'Suedafrika','DRKongo','Angola','Sambia','Simbabwe','Uganda','Kenia','Tansania','Aethiopien'
                                ),
                        ),
                        'AFC' => array(
                                'label' => 'AFC',
                                'color' => '#ff5a5a',
                                'countries' => array(
                                        'Japan','Suedsuorea','China','Australien','SaudiArabien','Iran','Irak','Katar','VAE','Jordanien',
                                        'Usbekistan','Thailand','Vietnam','Indonesien','Malaysia','Indien',
                                        'Oman','Kuwait','Bahrain','Syrien'
                                ),
                        ),
                        'CONMEBOL' => array(
                                'label' => 'CONMEBOL',
                                'color' => '#4ddc7a',
                                'countries' => array(
                                        'Brasilien','Argentinien','Uruguay','Chile','Kolumbien','Peru','Ecuador','Paraguay','Bolivien','Venezuela'
                                ),
                        ),
                        'CONCACAF' => array(
                                'label' => 'CONCACAF',
                                'color' => '#a98bff',
                                'countries' => array(
                                        'USA','Kanada','Mexiko','CostaRica','Panama','Honduras','Jamaika','TrinidadTobago','Guatemala','Kuba'
                                ),
                        ),
                        'OFC' => array(
                                'label' => 'OFC',
                                'color' => '#7fe8ff',
                                'countries' => array(
                                        'PapuaNeuguinea','Salomonen','Fidschi','Tahiti','Neuseeland'
                                ),
                        ),
                );
        }

        /**
         * @param string $conf Confederation key.
         * @return array<int,string>
         */
        public static function getScoutingCountriesForConfederation($conf) {
                $conf = strtoupper(trim((string) $conf));
                $all = self::getScoutingConfederations();
                if (!isset($all[$conf])) {
                        $keys = array_keys($all);
                        $conf = count($keys) ? (string) $keys[0] : 'UEFA';
                }
                return isset($all[$conf]['countries']) ? (array) $all[$conf]['countries'] : array();
        }

        /**
         * Approximate map points for clickable scouting UI.
         * Values are percent coordinates in a 100x60 "world" canvas.
         *
         * @return array<string, array{0:float,1:float}>
         */
        public static function getScoutingCountryMapPoints() {
                // Keep this lightweight and editable. Add/adjust points as needed.
                return array(
                        // EUROPE (UEFA)
                        'Island' => array(40.0, 12.5),
                        'Irland' => array(39.0, 20.5),
                        'Schottland' => array(42.0, 17.8),
                        'England' => array(43.8, 20.0),
                        'Wales' => array(42.8, 22.5),
                        'Portugal' => array(43.0, 30.8),
                        'Spanien' => array(45.0, 32.8),
                        'Frankreich' => array(47.6, 26.3),
                        'Belgien' => array(48.8, 24.0),
                        'Niederlande' => array(49.4, 22.0),
                        'Deutschland' => array(51.2, 24.1),
                        'Italien' => array(53.2, 31.8),
                        'Daenemark' => array(51.8, 20.2),
                        'Norwegen' => array(50.0, 14.0),
                        'Schweden' => array(53.5, 15.5),
                        'Finnland' => array(56.2, 15.6),
                        'Polen' => array(54.8, 23.2),
                        'Tschechien' => array(53.2, 25.4),
                        'Slowakei' => array(55.0, 26.5),
                        'Oesterreich' => array(52.6, 27.8),
                        'Schweiz' => array(50.8, 28.5),
                        'Ungarn' => array(55.5, 28.2),
                        'Rumaenien' => array(57.8, 30.0),
                        'Bulgarien' => array(58.2, 32.4),
                        'Griechenland' => array(57.4, 34.8),
                        'Tuerkei' => array(61.5, 32.8),
                        'Ukraine' => array(58.8, 25.2),
                        'Russland' => array(66.0, 18.0),
                        'Weissrussland' => array(57.8, 23.0),
                        'Litauen' => array(56.2, 21.6),
                        'Lettland' => array(56.8, 19.8),
                        'Estland' => array(56.5, 18.0),
                        'Kroatien' => array(54.8, 30.3),
                        'Serbien' => array(56.2, 31.2),
                        'Bosnien' => array(55.0, 31.8),
                        'Slowenien' => array(54.0, 29.4),
                        'Albanien' => array(56.0, 34.0),
                        'Nordmazedonien' => array(56.8, 33.6),
                        'Montenegro' => array(55.8, 33.0),

                        // AFRICA (CAF)
                        'Marokko' => array(46.0, 40.2),
                        'Algerien' => array(49.0, 42.0),
                        'Tunesien' => array(52.0, 41.2),
                        'Aegypten' => array(56.0, 42.0),
                        'Senegal' => array(45.0, 47.5),
                        'Mali' => array(48.0, 48.8),
                        'Ghana' => array(49.5, 52.5),
                        'Elfenbeinkueste' => array(47.8, 52.8),
                        'Nigeria' => array(52.2, 52.4),
                        'Kamerun' => array(54.0, 55.0),
                        'DRKongo' => array(56.0, 58.2),
                        'Angola' => array(55.2, 62.0),
                        'Uganda' => array(60.0, 56.5),
                        'Kenia' => array(61.5, 58.2),
                        'Tansania' => array(61.8, 61.0),
                        'Aethiopien' => array(62.0, 53.6),
                        'Sambia' => array(58.0, 64.0),
                        'Simbabwe' => array(59.5, 66.5),
                        'Suedafrika' => array(58.0, 71.5),

                        // ASIA (AFC) + OCEANIA
                        'SaudiArabien' => array(64.5, 45.5),
                        'Iran' => array(68.0, 41.8),
                        'Irak' => array(65.8, 42.8),
                        'Katar' => array(66.0, 46.5),
                        'VAE' => array(67.3, 47.0),
                        'Jordanien' => array(64.0, 44.0),
                        'Usbekistan' => array(70.0, 37.5),
                        'Indien' => array(72.0, 52.0),
                        'Thailand' => array(79.0, 54.0),
                        'Vietnam' => array(81.0, 52.5),
                        'Malaysia' => array(80.0, 58.0),
                        'Indonesien' => array(82.0, 62.0),
                        'China' => array(81.0, 40.0),
                        'Japan' => array(86.0, 40.5),
                        'Suedsuorea' => array(85.0, 42.2),
                        'Oman' => array(67.7, 48.0),
                        'Kuwait' => array(65.4, 45.0),
                        'Bahrain' => array(66.4, 46.0),
                        'Syrien' => array(63.6, 44.0),
                        'Australien' => array(88.0, 75.0),
                        'Neuseeland' => array(95.0, 82.0),
                        'PapuaNeuguinea' => array(82.0, 58.0),
                        'Salomonen' => array(88.0, 58.5),
                        'Fidschi' => array(94.0, 62.0),
                        'Tahiti' => array(98.0, 60.0),

                        // SOUTH AMERICA (CONMEBOL)
                        'Kolumbien' => array(29.0, 58.0),
                        'Ecuador' => array(27.5, 61.5),
                        'Peru' => array(28.0, 67.0),
                        'Brasilien' => array(34.0, 71.0),
                        'Bolivien' => array(31.5, 70.0),
                        'Paraguay' => array(33.0, 76.0),
                        'Chile' => array(30.0, 82.0),
                        'Argentinien' => array(32.5, 83.0),
                        'Uruguay' => array(35.0, 85.0),
                        'Venezuela' => array(31.5, 62.0),

                        // NORTH AMERICA (CONCACAF)
                        'Kanada' => array(20.0, 18.0),
                        'USA' => array(18.0, 28.0),
                        'Mexiko' => array(16.0, 36.0),
                        'Guatemala' => array(14.0, 40.5),
                        'CostaRica' => array(15.0, 46.0),
                        'Panama' => array(16.5, 47.2),
                        'Honduras' => array(14.5, 43.5),
                        'Jamaika' => array(19.0, 45.0),
                        'TrinidadTobago' => array(21.8, 49.5),
                        'Kuba' => array(18.8, 43.6),
                );
        }

        /**
         * @param array<int,string> $countries
         * @return array<string, array{0:float,1:float}>
         */
        public static function filterMapPointsForCountries(array $countries) {
                $points = self::getScoutingCountryMapPoints();
                $out = array();
                foreach ($countries as $c) {
                        $c = (string) $c;
                        if (isset($points[$c])) {
                                $out[$c] = $points[$c];
                        }
                }
                return $out;
        }

        /**
         * Picks a valid names folder for a given country key.
         * This allows scouting many nations even if only a few name databases exist.
         *
         * @param string $country
         * @return string names country folder
         */
        private static function _resolveNamesCountry($country) {
                $country = (string) $country;
                foreach (self::countryNameFolderCandidates($country) as $candidate) {
                        foreach (self::getNamesBaseDirectories() as $baseDir) {
                                $namesDir = rtrim((string) $baseDir, "/\\") . "/" . $candidate;
                                if (file_exists($namesDir . "/firstnames.txt") && file_exists($namesDir . "/lastnames.txt")) {
                                        return $candidate;
                                }
                        }
                }
                // fallback: choose from available folders (deterministic-ish but varied)
                $countries = self::getPossibleScoutingCountries();
                if (count($countries)) {
                        return (string) $countries[array_rand($countries)];
                }
                return $country;
        }

        /**
         * Name source directories for youth/player generation.
         * Supports legacy admin/config and generated overrides.
         *
         * @return array<int,string>
         */
        public static function getNamesBaseDirectories() {
                return array(
                        BASE_FOLDER . "/generated/names",
                        BASE_FOLDER . "/admin/config/names",
                );
        }

        /**
         * @param string $country
         * @return bool
         */
        public static function hasCountryNameFiles($country) {
                $country = trim((string) $country);
                if ($country === '') {
                        return false;
                }
                $candidates = self::countryNameFolderCandidates($country);
                foreach ($candidates as $candidate) {
                        foreach (self::getNamesBaseDirectories() as $baseDir) {
                                $namesDir = rtrim((string) $baseDir, "/\\") . "/" . $candidate;
                                $firstNameFile = $namesDir . "/firstnames.txt";
                                $lastNameFile = $namesDir . "/lastnames.txt";
                                if (file_exists($firstNameFile) && file_exists($lastNameFile)) {
                                        return true;
                                }
                        }
                }
                return false;
        }

        /**
         * Länder-Schreibweisen aus UI/TM auf vorhandene Namensordner abbilden.
         *
         * @param string $country
         * @return array<int,string>
         */
        private static function countryNameFolderCandidates($country) {
                $country = trim((string) $country);
                if ($country === '') {
                        return array();
                }
                $out = array($country);
                $ascii = str_replace(
                        array('Ä', 'Ö', 'Ü', 'ä', 'ö', 'ü', 'ß'),
                        array('Ae', 'Oe', 'Ue', 'ae', 'oe', 'ue', 'ss'),
                        $country
                );
                if ($ascii !== $country) {
                        $out[] = $ascii;
                }
                $plain = preg_replace('/[^a-z0-9]+/i', '', $ascii);
                if (is_string($plain) && $plain !== '') {
                        $out[] = $plain;
                }
                $lower = function_exists('mb_strtolower') ? mb_strtolower($country, 'UTF-8') : strtolower($country);
                if ($lower === 'österreich' || $lower === 'oesterreich' || $lower === 'austria') {
                        $out[] = 'Oesterreich';
                }
                return array_values(array_unique(array_filter($out, function ($v) {
                        return trim((string) $v) !== '';
                })));
        }

        /**
         * Generates a random youth profile using the existing scouting data basis.
         * This can be reused by other features (e.g. youth camps).
         *
         * @param string $country country key used in /admin/config/names/<country>.
         * @param int $minAge minimum age.
         * @param int $maxAge maximum age.
         * @return array generated fields for a youth player.
         */
        public static function generateRandomYouthProfile($country, $minAge = 16, $maxAge = 18, ?array $competition=null) {
                $country = (string) $country;
                $nation = $country;
                $namesCountry = self::_resolveNamesCountry($country);
                $namesDir = BASE_FOLDER . "/admin/config/names/" . $namesCountry;
                $firstNameFile = $namesDir . "/firstnames.txt";
                $lastNameFile = $namesDir . "/lastnames.txt";

                // If still invalid (edge), keep files but nation stays as selected.
                if (!file_exists($firstNameFile) || !file_exists($lastNameFile)) {
                        $countries = self::getPossibleScoutingCountries();
                        if (count($countries)) {
                                $namesCountry = (string) $countries[array_rand($countries)];
                                $namesDir = BASE_FOLDER . "/admin/config/names/" . $namesCountry;
                                $firstNameFile = $namesDir . "/firstnames.txt";
                                $lastNameFile = $namesDir . "/lastnames.txt";
                        }
                }

                $firstName = self::_getRandomLineFromFile($firstNameFile, "Max");
                $lastName = self::_getRandomLineFromFile($lastNameFile, "Mustermann");

                $positions = array("Torwart", "Abwehr", "Mittelfeld", "Sturm");
                $position = $positions[array_rand($positions)];

                $minAge = (int) $minAge;
                $maxAge = (int) $maxAge;
                if ($minAge > $maxAge) {
                        $tmp = $maxAge;
                        $maxAge = $minAge;
                        $minAge = $tmp;
                }
                $age = $minAge + SimulationHelper::getMagicNumber(0, max(0, $maxAge - $minAge));
                $identity=bin2hex(random_bytes(12));
                $strength=CompetitionStrengthService::estimate(['id'=>$identity,
                        'generation_team'=>'youth','academy_generated'=>true],$age,$competition??CompetitionStrengthService::starter());

                return array(
                        "identity_key" => $identity,
                        "firstname" => $firstName,
                        "lastname" => $lastName,
                        "age" => $age,
                        "position" => $position,
                        "nation" => $nation,
                        "groesse" => SimulationHelper::getMagicNumber(165, 198),
                        "starker_fuss" => self::_getRandomStrongFoot(),
                        "strength" => $strength
                );
        }

        /**
         * Persists a generated youth player and returns new player id.
         *
         * @param WebSoccer $websoccer application context.
         * @param DbConnection $db DB connection.
         * @param int $teamId owner team id.
         * @param array $profile generated profile, see generateRandomYouthProfile().
         * @return int inserted player id.
         */
        public static function createGeneratedYouthPlayer(WebSoccer $websoccer, DbConnection $db, $teamId, array $profile) {
                $teamId = (int) $teamId;
                if ($teamId < 1) {
                        return 0;
                }
                self::ensureSchema($db);
                if (class_exists('PlayerPotentialService')) {
                        PlayerPotentialService::ensureSchema($db);
                }
                $ageCol = (int) ($profile["age"] ?? 16);
                $strengthCol = (float) ($profile["strength"] ?? 10);
		$birthdayTs = (int) ($profile['birthday_ts'] ?? 0);
		if ($birthdayTs > 0) {
			$geburtstag = date('Y-m-d', $birthdayTs);
		} else {
			$birthYear=(int)date('Y')-$ageCol;$birthMonth=mt_rand(1,12);$birthDay=mt_rand(1,28);
			$candidate=mktime(12,0,0,$birthMonth,$birthDay,$birthYear);if($candidate>getNowAsTimestamp())$birthYear--;
			$geburtstag=sprintf('%04d-%02d-%02d',$birthYear,$birthMonth,$birthDay);
		}
                $columns = array(
                        "team_id" => $teamId,
                        "firstname" => (string) ($profile["firstname"] ?? ""),
                        "lastname" => (string) ($profile["lastname"] ?? ""),
                        "age" => $ageCol,
                        "geburtstag" => $geburtstag,
                        "position" => (string) ($profile["position"] ?? "Mittelfeld"),
                        "nation" => (string) ($profile["nation"] ?? ""),
                        "groesse" => (int) ($profile["groesse"] ?? 180),
                        "starker_fuss" => (string) ($profile["starker_fuss"] ?? "rechts"),
                        "strength" => $strengthCol
                );
                if (class_exists('PlayerPotentialService')) {
                        $profile['identity_key']??=hash('sha256',$teamId.':'.$geburtstag.':'.($profile['firstname']??'').':'.($profile['lastname']??''));
                        $profile['birthday']=$geburtstag;
                        $potential=PlayerPotentialService::initialRating($strengthCol,$profile,['age'=>$ageCol]);
                        $basePot=PlayerRatingService::precise(max($strengthCol,min(100,(float)($profile['potenzial']??$potential['potential']))));
                        $talent = max(35, min(100, (int) round(($basePot * 0.78) + max(0, 19 - $ageCol) * 2.0 + max(0, $basePot - $strengthCol) * 0.45)));
                        $columns["potenzial"] = (string) $basePot;
                        $columns["talent"] = (string) $talent;
                        $columns["development_rate"] = (string) max(70, min(180, (int) round(70 + ($talent * 0.75))));
                        $columns["pro_readiness"] = (string) max(1, min(100, (int) round($strengthCol + max(0, $ageCol - 16) * 6)));
                }
                $newId = self::insertGeneratedProfile($db,$columns);
                if ($newId > 0) {
                        if (!empty($profile['position_main'])) {
                                $positions=['position_main'=>PlayerAttributeDefinitionService::normalizeMainPosition($profile['position_main'])];
                                foreach (['position_second','position_third'] as $secondary) {
                                        if (!empty($profile[$secondary])) $positions[$secondary]=PlayerAttributeDefinitionService::normalizeMainPosition($profile[$secondary]);
                                }
                                $db->queryUpdate($positions,'youthplayer','id = %d',$newId);
                        } else {
                                self::applyYouthFinePositionsAfterInsert(
                                        $db,
                                        $newId,
                                        (string) $columns['position'],
                                        (string) ($columns['firstname'] ?? '') . (string) ($columns['lastname'] ?? '')
                                );
                        }
                        $row=RmdSpotlightService::query($db,'SELECT * FROM youthplayer WHERE id=?',[$newId])[0]??[];
                        if (AttributeGenerationService::supports($row)) {
                                $result=AttributeGenerationService::generate($row,true,'full',[],$strengthCol,null,true);
                                $changes=$result['changes']+[GamePlayerDevelopmentService::STATE=>AttributeGenerationService::state($row,$result,time())];
                                if (PlayerRatingService::decimalStorageReady($db)) {
                                        $changes['strength']=$result['score'];
                                        $age=GamePlayerDevelopmentService::age($row,getNowAsTimestamp());
                                        $potential=PlayerPotentialService::initialRating((float)$result['score'],$profile+['position_main'=>$row['position_main']??'ZM'],['age'=>$age]);
                                        // A submitted academy/scouting estimate remains an explicit input.
                                        if (isset($profile['potenzial'])) {
                                                $existing=PlayerRatingService::precise(max($result['score'],min(100,(float)$profile['potenzial'])));
                                                $potential['potential']=$potential['minimum']=$potential['maximum']=$existing;
                                                $potential['room']=PlayerRatingService::precise($existing-$result['score']);
                                                $potential['quality']='Vorliegende Nachwuchseinschätzung';
                                        }
                                        $changes+=array_intersect_key(['potenzial'=>$potential['potential'],
                                                'potenzial_band_min'=>$potential['minimum'],'potenzial_band_max'=>$potential['maximum']],$row);
                                        $state=json_decode($changes[GamePlayerDevelopmentService::STATE],true,64,JSON_THROW_ON_ERROR);
                                        $changes[GamePlayerDevelopmentService::STATE]=json_encode($state+['initial_potential'=>$potential],JSON_THROW_ON_ERROR);
                                }
                                $db->queryUpdate($changes,'youthplayer','id = %d',$newId);
                                return $newId;
                        }
                        self::fillYouthPlayerPaAndPlaystyles($db, $newId, array('force_pa_ps' => true));
                }
                return $newId;
        }

        /** Stores a prepared profile, including when a generator already froze its attributes in a preview. */
        public static function insertGeneratedProfile(DbConnection $db,array $columns,bool $registerAssignment=true): int {
                $db->queryInsert($columns,'youthplayer');
                $id=(int)$db->getLastInsertedId();
                if ($registerAssignment && !empty($columns['team_id'])) {
                    RmdYouthCompetitionPlan::noticeSquad($db,(int)$columns['team_id'],RmdTestSeasonCenter::seasonTimestamp($db));
                }
                return $id;
        }

        public static function computeScoutInfluencedPotential($age, $strength, $scoutExpertise) {
                $age = (int) $age;
                $strength = (int) $strength;
                $exp = max(1, min(100, (int) $scoutExpertise));
                $base = class_exists('PlayerPotentialService')
                        ? (int) PlayerPotentialService::generateInitialYouthPotenzial($age, $strength)
                        : max(1, min(100, $strength + 10));
                $factor = (float) getConfig('youth_scouting_expertise_potential_factor', 0.20);
                $bonus = (int) round(($exp - 50) * $factor);
                $rand = SimulationHelper::getMagicNumber(-2, 2);
                return max(1, min(100, $base + $bonus + $rand));
        }

        private static function _getRandomLineFromFile($fileName, $fallback) {
                $fileName = (string) $fileName;
                if (!strlen($fileName) || !file_exists($fileName)) {
                        return (string) $fallback;
                }
                $items = @file($fileName, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
                if (!is_array($items) || !count($items)) {
                        return (string) $fallback;
                }
                return (string) $items[array_rand($items)];
        }

        private static function _getRandomStrongFoot() {
                $feet = array('links', 'rechts', 'beidfuessig');
                $weights = array(30, 65, 5);
                $r = mt_rand(1, 100);
                $sum = 0;
                foreach ($weights as $i => $w) {
                        $sum += $w;
                        if ($r <= $sum) {
                                return $feet[$i];
                        }
                }
                return 'rechts';
        }

        /**
         * Provides number of open youth match requests.
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         * @return int total number of open requests.
         */
        public static function countMatchRequests(WebSoccer $websoccer, DbConnection $db) {
                $fromTable = "youthmatch_request";


                $result = $db->querySelect("COUNT(*) AS hits", $fromTable, "1=1");
                $requests = $result->fetch_array();
                $result->free();

                if ($requests) {
                        return $requests["hits"];
                }

                return 0;
        }

        /**
         * Provides open match requests.
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         * @param int $startIndex Fetch start index.
         * @param int $entries_per_page Number of items to fetch.
         * @return array list of found requests incl. team and user summary.
         */
        public static function getMatchRequests(WebSoccer $websoccer, DbConnection $db, $startIndex, $entries_per_page) {

                $columns = array(
                                "R.id" => "request_id",
                                "R.matchdate" => "matchdate",
                                "R.reward" => "reward",
                                "C.name" => "team_name",
                                "C.id" => "team_id",
                                "U.id" => "user_id",
                                "U.nick" => "user_nick",
                                "U.email" => "user_email",
                                "U.picture" => "user_picture"
                );

                $fromTable = "youthmatch_request AS R";
                $fromTable .= " INNER JOIN verein AS C ON C.id = R.team_id";
                $fromTable .= " INNER JOIN user AS U ON U.id = C.user_id";

                $whereCondition = "1=1 ORDER BY R.matchdate ASC";

                $requests = array();

                $limit = $startIndex .",". $entries_per_page;
                $result = $db->querySelect($columns, $fromTable, $whereCondition, null, $limit);
                while ($request = $result->fetch_array()) {
                        $request["user_picture"] = UsersDataService::getUserProfilePicture($websoccer, $request["user_picture"], $request["user_email"]);
                        if (isset($request['team_name'])) {
                                $request['team_name'] = self::appendYouthTeamLabel($request['team_name']);
                        }
                        $requests[] = $request;
                }
                $result->free();

                return $requests;
        }

        private static function _configIntOrDefault($key, $default) {
                try {
                        return (int) getConfig($key);
                } catch (Throwable $e) {
                        return (int) $default;
                }
        }

        /**
         * Hauptposition für Übernahme aus dem Jugendkader (analog MoveYouthPlayerToProfessionalController).
         */
        /**
         * Feinpositionen für Dropdown „In die Profimannschaft aufnehmen“.
         *
         * @return array<int,string> position codes (T, LV, …)
         */
        public static function mainPositionOptionsForYouthPromotion(array $player) {
                $pm = isset($player['position_main']) ? strtoupper(trim((string) $player['position_main'])) : '';
                $allFine = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
                if ($pm !== '' && in_array($pm, $allFine, true)) {
                        $group = self::youthCoarsePositionGroupFromMain($pm);
                } else {
                        $group = isset($player['position']) ? (string) $player['position'] : 'Mittelfeld';
                        $slugToGerman = array(
                                'goaly' => 'Torwart',
                                'defense' => 'Abwehr',
                                'midfield' => 'Mittelfeld',
                                'striker' => 'Sturm',
                        );
                        if (isset($slugToGerman[$group])) {
                                $group = $slugToGerman[$group];
                        }
                }
                if ($group === 'Torwart') {
                        return array('T');
                }
                if ($group === 'Abwehr') {
                        return array('LV', 'IV', 'RV');
                }
                if ($group === 'Mittelfeld') {
                        return array('LM', 'ZM', 'RM', 'DM', 'OM');
                }
                return array('LS', 'MS', 'RS');
        }

        public static function mainPositionForYouthPromotion(array $player) {
                $allFine = array('T', 'LV', 'IV', 'RV', 'LM', 'DM', 'ZM', 'OM', 'RM', 'LS', 'MS', 'RS');
                $pm = isset($player['position_main']) ? trim((string) $player['position_main']) : '';
                if (strlen($pm) && in_array($pm, $allFine, true)) {
                        return $pm;
                }

                $group = isset($player['position']) ? (string) $player['position'] : 'Mittelfeld';
                $slugToGerman = array(
                        'goaly' => 'Torwart',
                        'defense' => 'Abwehr',
                        'midfield' => 'Mittelfeld',
                        'striker' => 'Sturm',
                );
                if (isset($slugToGerman[$group])) {
                        $group = $slugToGerman[$group];
                }
                if ($group === 'Torwart') {
                        $valid = array('T');
                } elseif ($group === 'Abwehr') {
                        $valid = array('LV', 'IV', 'RV');
                } elseif ($group === 'Mittelfeld') {
                        $valid = array('LM', 'RM', 'DM', 'OM', 'ZM');
                } else {
                        $valid = array('LS', 'RS', 'MS');
                }
                if (strlen($pm) && in_array($pm, $valid, true)) {
                        return $pm;
                }
                return $valid[0];
        }

        private static function seniorExistsOnClub(DbConnection $db, $vereinId, $first, $last, $birthday) {
                $vereinId = (int) $vereinId;
                if ($vereinId < 1 || !strlen((string) $first) || !strlen((string) $last)) {
                        return false;
                }
                $where = "verein_id = %d AND vorname = '%s' AND nachname = '%s' AND status = '1'";
                $params = array($vereinId, $first, $last);
                if (strlen((string) $birthday)) {
                        $where .= " AND geburtstag = '%s'";
                        $params[] = $birthday;
                }
                $res = $db->querySelect('id', 'spieler', $where, $params, 1);
                $row = $res->fetch_array();
                $res->free();
                return !!$row;
        }

        /**
         * Saisonende: Jugendspieler als Profi oder Reserve übernehmen (wenn konfiguriert), statt nur zu löschen.
         *
         * @param array $yp Zeile youthplayer vor dem Alter-Update
         * @param int $newAge Alter nach Saison (+1)
         * @return bool true wenn Jugendspieler entfernt (Übernahme oder Duplikat-Bereinigung)
         */
        public static function tryPromoteYouthAtSeasonEnd(WebSoccer $website, DbConnection $db, array $yp, $newAge) {
                unset($website);
                try {
                        if (!getConfig('youth_enabled')) {
                                return false;
                        }
                } catch (Throwable $e) {
                        return false;
                }
                if (self::_configIntOrDefault('youth_season_end_auto_promote', 1) === 0) {
                        return false;
                }

                self::ensureSchema($db);
                if (class_exists('ReserveTeamsDataService')) {
                        ReserveTeamsDataService::ensureSchema($db);
                }

                $youthId = isset($yp['id']) ? (int) $yp['id'] : 0;
                $proClubId = isset($yp['team_id']) ? (int) $yp['team_id'] : 0;
                $newAge = (int) $newAge;
                if ($youthId < 1 || $proClubId < 1 || $newAge < 1) {
                        return false;
                }

                $first = (string) ($yp['firstname'] ?? '');
                $last = (string) ($yp['lastname'] ?? '');
                if (!strlen($first) || !strlen($last)) {
                        return false;
                }

                $time = strtotime('-' . $newAge . ' years', getNowAsTimestamp());
                $birthday = (string)($yp['geburtstag']??'');
                if ($birthday==='' || $birthday==='0000-00-00') $birthday=date('Y-m-d',$time);

                $reserveClubId = 0;
                if (class_exists('ReserveTeamsDataService')) {
                        try {
                                $links = ReserveTeamsDataService::getLinkedClubsByClubId($db, $proClubId);
                                $reserveClubId = isset($links['reserve_club_id']) ? (int) $links['reserve_club_id'] : 0;
                        } catch (Throwable $e) {
                                $reserveClubId = 0;
                        }
                }

                $youthMv = isset($yp['marktwert']) ? (int) $yp['marktwert'] : 0;
                if ($youthMv < 1 || self::_looksLikeLegacyYouthAutoMarketValue($youthMv, (int) ($yp['strength'] ?? 0))) {
                        $youthMv = self::_youthBaselineMarketValue(
                                (int) ($yp['strength'] ?? 0),
                                (int) ($yp['age'] ?? 17),
                                (int) ($yp['potenzial'] ?? 0),
                                $youthMv,
                                (string) ($yp['id'] ?? '')
                        );
                }

                $strength = isset($yp['strength']) ? (int) $yp['strength'] : 1;
                $mvTh = self::_configIntOrDefault('youth_season_end_pro_min_marktwert_eur', 1500000);
                $strTh = self::_configIntOrDefault('youth_season_end_pro_min_strength', 72);

                $goPro = ($youthMv >= $mvTh) || ($strength >= $strTh);
                $targetClubId = $proClubId;
                $teamType = 'first';
                if ($reserveClubId > 0 && !$goPro) {
                        $targetClubId = $reserveClubId;
                        $teamType = 'reserve';
                }

                $phaseOne=GamePlayerDevelopmentService::installed($db);
                if (self::seniorExistsOnClub($db, $targetClubId, $first, $last, $birthday)) return false;

                $mainPosition = self::mainPositionForYouthPromotion($yp);
                $groesse = isset($yp['groesse']) && (int) $yp['groesse'] > 0 ? (int) $yp['groesse'] : mt_rand(165, 198);
                $starkerFuss = isset($yp['starker_fuss']) && strlen((string) $yp['starker_fuss'])
                        ? (string) $yp['starker_fuss']
                        : (mt_rand(1, 100) <= 5 ? 'beidfuessig' : (mt_rand(1, 100) <= 35 ? 'links' : 'rechts'));

                $columns = array(
                        'verein_id' => $targetClubId,
                        'vorname' => $first,
                        'nachname' => $last,
                        'geburtstag' => $birthday,
                        'age' => (string) $newAge,
                        'position' => (string) ($yp['position'] ?? 'Mittelfeld'),
                        'position_main' => $mainPosition,
                        'nation' => (string) ($yp['nation'] ?? ''),
                        'groesse' => $groesse,
                        'starker_fuss' => $starkerFuss,
                        'w_frische' => (string) getConfig('youth_professionalmove_freshness'),
                        'w_zufriedenheit' => (string) getConfig('youth_professionalmove_satisfaction'),
                        'vertrag_gehalt' => (int) getConfig('youth_salary_per_strength') * max(1, $strength),
                        'vertrag_spiele' => (string) getConfig('youth_professionalmove_matches'),
                        'vertrag_torpraemie' => '0',
                        'marktwert' => $youthMv,
                        'status' => '1',
                        'team_type' => $teamType,
                );

                if (class_exists('PlayerAttributeDefinitionService')) {
                        $pa = PlayerAttributeDefinitionService::generateSlotsInCorridor($mainPosition, max(1, $strength - 6), min(99, $strength + 6));
                        $columns = array_merge($columns, $pa);
                }
                $drow = array_merge($columns, array('position_main' => $mainPosition));
                $leg = PlayerAttributeDefinitionService::deriveLegacyStrengthsFromPaRow($drow);
                $columns['w_staerke'] = (string) max(1, min(99, $strength));
                $columns['w_technik'] = (string) $leg['w_technik'];
                $columns['w_kondition'] = (string) $leg['w_kondition'];

                if (class_exists('PlayerPlayingStyleService') && PlayerPlayingStyleService::isEnabled()) {
                        $columns = array_merge($columns, PlayerPlayingStyleService::toDbColumns(
						PlayerPlayingStyleService::generateRandomAssignments($mainPosition, (int) $columns['w_staerke'], $columns)
                        ));
                }

                $newSpielerId=TrainingCenterService::atomic($db,static function() use ($db,$youthId,$proClubId,$targetClubId,$teamType,$columns,$phaseOne) {
                    $current=TrainingCenterService::rows($db,"SELECT * FROM youthplayer WHERE id=$youthId FOR UPDATE")[0]??null;
                    if (!$current || (int)$current['team_id']!==$proClubId) return 0;
                    if ($phaseOne) {
                        $columns=array_replace($columns,GamePlayerDevelopmentService::transferColumns($db,$current,false));
                        $columns['w_staerke']=$current['strength'];
                    }
                    $db->queryInsert($columns,'spieler');
                    $newId=(int)$db->getLastInsertedId();
                    GamePlayerDevelopmentService::movePlans($db,$youthId,$newId,$targetClubId,false,$teamType==='reserve'?'reserve':'pro');
                    $db->queryDelete('youthplayer','id = %d',$youthId);
                    return $newId;
                });
                if ($newSpielerId<1) return false;
                if (!$phaseOne && class_exists('KopfballStaerkeService')) KopfballStaerkeService::applyToPlayerId($db,$newSpielerId);
                self::logYouthPromotionTransfer($db,$newSpielerId,$proClubId,$targetClubId,$teamType);
                return true;
        }

        /**
         * Backfill for existing U19 entries in senior player table (`spieler`):
         * - set fallback market value only when missing (<= 0)
         * - cap legacy + positional/global attributes to youth range
         *
         * @param DbConnection $db
         * @param int $maxRows
         * @param int $afterId
         * @return array{updated:int,updated_mv:int,capped_legacy:int,capped_attributes:int,next_after_id:int,no_more_ids:bool,scanned:int}
         */
        public static function backfillSeniorU19EconomyAndStrengthBatch(DbConnection $db, $maxRows = 500, $afterId = 0) {
                $maxRows = max(1, min(5000, (int) $maxRows));
                $afterId = max(0, (int) $afterId);
                $cap = 40;

                $hasPlayerTeamType = self::_hasColumn($db, 'spieler', 'team_type');
                $hasClubTeamType = self::_hasColumn($db, 'verein', 'team_type');
                if (!$hasPlayerTeamType && !$hasClubTeamType) {
                        return array(
                                'updated' => 0, 'updated_mv' => 0, 'capped_legacy' => 0, 'capped_attributes' => 0,
                                'next_after_id' => $afterId, 'no_more_ids' => true, 'scanned' => 0
                        );
                }

                $selectCols = array('id', 'age', 'marktwert', 'w_staerke', 'w_technik', 'w_kondition');
                for ($i = 1; $i <= 8; $i++) {
                        if (self::_hasColumn($db, 'spieler', 'pa_' . $i)) {
                                $selectCols[] = 'pa_' . $i;
                        }
                }
                $gaCols = array();
                if (class_exists('PlayerGlobalAttributeService')) {
                        try {
                                $keys = PlayerGlobalAttributeService::getAllAttributeKeys();
                                foreach ($keys as $key) {
                                        $c = PlayerGlobalAttributeService::getDbColumnForKey($key);
                                        if ($c && self::_hasColumn($db, 'spieler', $c)) {
                                                $gaCols[] = $c;
                                                $selectCols[] = $c;
                                        }
                                }
                        } catch (Throwable $e) {
                                $gaCols = array();
                        }
                }

                $sql = 'SELECT ' . implode(',', array_map(function ($c) {
                        return 'P.`' . $c . '`';
                }, $selectCols)) . ' FROM `spieler` P';
                if ($hasClubTeamType) {
                        $sql .= ' LEFT JOIN `verein` V ON V.id = P.verein_id';
                }
                $sql .= ' WHERE P.`id` > ' . $afterId;
                $filters = array();
                if ($hasPlayerTeamType) {
                        $filters[] = "LOWER(TRIM(COALESCE(P.`team_type`,''))) = 'u19'";
                }
                if ($hasClubTeamType) {
                        $filters[] = "LOWER(TRIM(COALESCE(V.`team_type`,''))) = 'u19'";
                }
                if (count($filters)) {
                        $sql .= ' AND (' . implode(' OR ', $filters) . ')';
                }
                $sql .= ' ORDER BY P.`id` ASC LIMIT ' . $maxRows;
                $res = @$db->connection->query($sql);
                if (!$res) {
                        return array(
                                'updated' => 0, 'updated_mv' => 0, 'updated_strength' => 0, 'capped_legacy' => 0, 'capped_attributes' => 0,
                                'next_after_id' => $afterId, 'no_more_ids' => true, 'scanned' => 0
                        );
                }

                $updated = 0;
                $updatedMv = 0;
                $cappedLegacy = 0;
                $cappedAttributes = 0;
                $scanned = 0;
                $lastId = $afterId;

                while ($row = $res->fetch_assoc()) {
                        $scanned++;
                        $id = (int) ($row['id'] ?? 0);
                        $lastId = $id;
                        if ($id < 1) {
                                continue;
                        }

                        $update = array();
                        $rowTouched = false;

                        $mv = (int) ($row['marktwert'] ?? 0);
                        $age = isset($row['age']) ? (int) $row['age'] : 17;
                        $strengthForMv = isset($row['w_staerke']) ? (int) $row['w_staerke'] : 40;
                        if ($mv <= 0 || self::_looksLikeLegacyYouthAutoMarketValue($mv, $strengthForMv)) {
                                $fallbackMv = self::_youthBaselineMarketValue($strengthForMv, $age, 0, $mv, (string) $id);
                                $update['marktwert'] = (string) $fallbackMv;
                                $updatedMv++;
                                $rowTouched = true;
                        }

                        foreach (array('w_staerke', 'w_technik', 'w_kondition') as $lc) {
                                if (!isset($row[$lc])) {
                                        continue;
                                }
                                $old = (int) $row[$lc];
                                $new = max(1, min($cap, $old));
                                if ($new !== $old) {
                                        $update[$lc] = (string) $new;
                                        $cappedLegacy++;
                                        $rowTouched = true;
                                }
                        }

                        for ($i = 1; $i <= 8; $i++) {
                                $pac = 'pa_' . $i;
                                if (!array_key_exists($pac, $row)) {
                                        continue;
                                }
                                $old = (int) $row[$pac];
                                $new = max(1, min($cap, $old));
                                if ($new !== $old) {
                                        $update[$pac] = (string) $new;
                                        $cappedAttributes++;
                                        $rowTouched = true;
                                }
                        }
                        foreach ($gaCols as $gc) {
                                if (!array_key_exists($gc, $row)) {
                                        continue;
                                }
                                $old = (int) $row[$gc];
                                $new = max(1, min($cap, $old));
                                if ($new !== $old) {
                                        $update[$gc] = (string) $new;
                                        $cappedAttributes++;
                                        $rowTouched = true;
                                }
                        }

                        if ($rowTouched && count($update)) {
                                $db->queryUpdate($update, 'spieler', 'id = %d', $id);
                                $updated++;
                        }
                }
                $res->free();

                $noMoreIds = ($scanned < $maxRows);
                return array(
                        'updated' => $updated,
                        'updated_mv' => $updatedMv,
                        'capped_legacy' => $cappedLegacy,
                        'capped_attributes' => $cappedAttributes,
                        'next_after_id' => $lastId,
                        'no_more_ids' => $noMoreIds,
                        'scanned' => $scanned
                );
        }

        /**
         * Backfill for youth squad table (`youthplayer`):
         * normalize old auto market values and cap strength/attributes.
         */
        public static function backfillYouthPlayerEconomyAndStrengthBatch(DbConnection $db, $maxRows = 500, $afterId = 0, $targetMaxMarketValue = 350000) {
                self::ensureSchema($db);
                $maxRows = max(1, min(5000, (int) $maxRows));
                $afterId = max(0, (int) $afterId);
                $cap = 99;
                $targetMaxMarketValue = max(100000, min(1000000, (int) $targetMaxMarketValue));

                $selectCols = array('id', 'age', 'strength', 'marktwert', 'potenzial');
                for ($i = 1; $i <= 8; $i++) {
                        if (self::_hasColumn($db, 'youthplayer', 'pa_' . $i)) {
                                $selectCols[] = 'pa_' . $i;
                        }
                }
                $gaCols = array();
                if (class_exists('PlayerGlobalAttributeService')) {
                        try {
                                $keys = PlayerGlobalAttributeService::getAllAttributeKeys();
                                foreach ($keys as $key) {
                                        $c = PlayerGlobalAttributeService::getDbColumnForKey($key);
                                        if ($c && self::_hasColumn($db, 'youthplayer', $c)) {
                                                $gaCols[] = $c;
                                                $selectCols[] = $c;
                                        }
                                }
                        } catch (Throwable $e) {
                                $gaCols = array();
                        }
                }

                $sql = 'SELECT ' . implode(',', array_map(function ($c) {
                        return '`' . $c . '`';
                }, $selectCols)) . ' FROM `youthplayer` WHERE `id` > ' . $afterId . ' ORDER BY `id` ASC LIMIT ' . $maxRows;
                $res = @$db->connection->query($sql);
                if (!$res) {
                        return array(
                                'updated' => 0, 'updated_mv' => 0, 'capped_legacy' => 0, 'capped_attributes' => 0,
                                'next_after_id' => $afterId, 'no_more_ids' => true, 'scanned' => 0
                        );
                }

                $updated = 0;
                $updatedMv = 0;
                $updatedStrength = 0;
                $cappedAttributes = 0;
                $scanned = 0;
                $lastId = $afterId;

                while ($row = $res->fetch_assoc()) {
                        $scanned++;
                        $id = (int) ($row['id'] ?? 0);
                        $lastId = $id;
                        if ($id < 1) continue;

                        $update = array();
                        $rowTouched = false;

                        $mv = (int) ($row['marktwert'] ?? 0);
                        $strength = (int) ($row['strength'] ?? 1);
                        $age = (int) ($row['age'] ?? 17);
                        $pot = (int) ($row['potenzial'] ?? 0);
                        if (
                                $mv <= 0
                                || self::_looksLikeTmFallbackYouthMarketValue($mv, $age)
                                || self::_looksLikeLegacyYouthAutoMarketValue($mv, $strength)
                        ) {
                                $update['marktwert'] = (string) self::_youthBaselineMarketValue($strength, $age, $pot, $mv, (string) $id, $targetMaxMarketValue);
                                $updatedMv++;
                                $rowTouched = true;
                        }

                        if (isset($row['strength'])) {
                                $sourceStrength = isset($update['strength']) ? (int) $update['strength'] : (int) $row['strength'];
                                $newStrength = max(1, min($cap, $sourceStrength));
                                if ($newStrength !== $sourceStrength || (!isset($update['strength']) && $newStrength !== (int) $row['strength'])) {
                                        $update['strength'] = (string) $newStrength;
                                        $updatedStrength++;
                                        $rowTouched = true;
                                }
                        }

                        for ($i = 1; $i <= 8; $i++) {
                                $pac = 'pa_' . $i;
                                if (!array_key_exists($pac, $row)) continue;
                                $old = (int) $row[$pac];
                                $new = max(1, min($cap, $old));
                                if ($new !== $old) {
                                        $update[$pac] = (string) $new;
                                        $cappedAttributes++;
                                        $rowTouched = true;
                                }
                        }
                        foreach ($gaCols as $gc) {
                                if (!array_key_exists($gc, $row)) continue;
                                $old = (int) $row[$gc];
                                $new = max(1, min($cap, $old));
                                if ($new !== $old) {
                                        $update[$gc] = (string) $new;
                                        $cappedAttributes++;
                                        $rowTouched = true;
                                }
                        }

                        if ($rowTouched && count($update)) {
                                $db->queryUpdate($update, 'youthplayer', 'id = %d', $id);
                                $updated++;
                        }
                }
                $res->free();

                return array(
                        'updated' => $updated,
                        'updated_mv' => $updatedMv,
                        'updated_strength' => $updatedStrength,
                        'capped_legacy' => $updatedStrength,
                        'capped_attributes' => $cappedAttributes,
                        'next_after_id' => $lastId,
                        'no_more_ids' => ($scanned < $maxRows),
                        'scanned' => $scanned
                );
        }

        /**
         * Removes open match requests which cannot be approved any more because match would start to later otherwise.
         *
         * @param WebSoccer $websoccer Application context.
         * @param DbConnection $db DB connection.
         */
        public static function deleteInvalidOpenMatchRequests(WebSoccer $websoccer, DbConnection $db) {
                $timeBoundary = getNowAsTimestamp() + getConfig("youth_matchrequest_accept_hours_in_advance");
                $db->queryDelete("youthmatch_request", "matchdate <= %d", $timeBoundary);
        }
}
?>
