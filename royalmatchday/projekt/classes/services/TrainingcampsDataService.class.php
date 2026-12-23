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
 * Data service for training camps data
 */
class TrainingcampsDataService {
	private static $SENIOR_TIERS = array(
		array(0, 250000, 1, 18),
		array(250000, 1000000, 15, 28),
		array(1000000, 2000000, 25, 38),
		array(2000000, 5000000, 35, 48),
		array(5000000, 10000000, 40, 52),
		array(10000000, 25000000, 50, 60),
		array(25000000, 50000000, 58, 68),
		array(50000000, 100000000, 65, 78),
		array(100000000, 150000000, 75, 85),
		array(150000000, 200000000, 85, 90),
		array(200000000, 250000001, 90, 95),
	);

	/**
	 * Detect whether match grades are "school style" (1.0 best, 6.0 worst) or "rating style" (10 best).
	 *
	 * @param float $note
	 * @return string 'school'|'rating'
	 */
	private static function detectGradeMode($note) {
		$n = (float) $note;
		// If we ever see a note > 6, it's almost certainly a 1..10 scale.
		if ($n > 6.0) return 'rating';
		return 'school';
	}

	/**
	 * Convert a grade into a 0..1 performance score where 1 is best.
	 *
	 * @param float $note
	 * @param string $mode
	 * @return float
	 */
	private static function gradeToPerfScore($note, $mode) {
		$n = (float) $note;
		if ($n <= 0) return 0.0;
		if ($mode === 'rating') {
			// 6.0 is baseline, 10 is excellent.
			return max(0.0, min(1.0, ($n - 6.0) / 4.0));
		}
		// school: 1 is best, 6 is worst
		return max(0.0, min(1.0, (6.0 - $n) / 5.0));
	}

	private static function hasColumn(DbConnection $db, $table, $column) {
		$t = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $table);
		$c = preg_replace('/[^a-zA-Z0-9_]/', '', (string) $column);
		if ($t === '' || $c === '') {
			return false;
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $t . "` LIKE '" . $c . "'");
		if (!$res) {
			return false;
		}
		$ok = ($res->num_rows > 0);
		$res->free();
		return $ok;
	}

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!self::hasColumn($db, 'trainingslager', 'logo')) {
			@$db->connection->query("ALTER TABLE `trainingslager` ADD COLUMN `logo` VARCHAR(255) NOT NULL DEFAULT ''");
		}
		// Booking table (some installs missed the migration).
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingslager_belegung` (`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT, `verein_id` INT(10) UNSIGNED NOT NULL, `lager_id` INT(10) UNSIGNED NOT NULL, `datum_start` INT(10) UNSIGNED NOT NULL, `datum_ende` INT(10) UNSIGNED NOT NULL, PRIMARY KEY (`id`), KEY `idx_team` (`verein_id`), KEY `idx_dates` (`datum_start`,`datum_ende`), KEY `idx_camp` (`lager_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		// History tables: allow "last training camp" details after completion.
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingcamp_history` (`id` INT(10) UNSIGNED NOT NULL AUTO_INCREMENT, `verein_id` INT(10) UNSIGNED NOT NULL, `booking_id` INT(10) UNSIGNED DEFAULT NULL, `lager_id` INT(10) UNSIGNED DEFAULT NULL, `camp_name` VARCHAR(120) NOT NULL DEFAULT '', `camp_country` VARCHAR(64) NOT NULL DEFAULT '', `camp_logo` VARCHAR(255) NOT NULL DEFAULT '', `datum_start` INT(10) UNSIGNED NOT NULL, `datum_ende` INT(10) UNSIGNED NOT NULL, `completed_at` INT(10) UNSIGNED DEFAULT NULL, PRIMARY KEY (`id`), KEY `idx_team_completed` (`verein_id`,`completed_at`), KEY `idx_team_active` (`verein_id`,`datum_start`), KEY `idx_booking` (`booking_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingcamp_history_player` (`history_id` INT(10) UNSIGNED NOT NULL, `player_id` INT(10) UNSIGNED NOT NULL, `name` VARCHAR(64) NOT NULL DEFAULT '', `strength_before` SMALLINT(5) NOT NULL DEFAULT 0, `strength_after` SMALLINT(5) NOT NULL DEFAULT 0, `marketvalue_before` INT(10) NOT NULL DEFAULT 0, `marketvalue_after` INT(10) NOT NULL DEFAULT 0, PRIMARY KEY (`history_id`,`player_id`), KEY `idx_player` (`player_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingcamp_preset_meta` (`camp_id` INT(10) UNSIGNED NOT NULL, `risk_pct` SMALLINT(5) NOT NULL DEFAULT 0, `bonus_type` VARCHAR(24) NOT NULL DEFAULT '', `bonus_pct` SMALLINT(5) NOT NULL DEFAULT 0, `ref_style` VARCHAR(16) NOT NULL DEFAULT '', PRIMARY KEY (`camp_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		// Training Camp 2.0: accumulated progress is deliberately separate from player attributes.
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingcamp_player_progress` (`player_id` INT(10) UNSIGNED NOT NULL, `attribute_key` VARCHAR(48) NOT NULL, `progress_pct` DECIMAL(8,2) NOT NULL DEFAULT 0, `camp_progress_pct` DECIMAL(8,2) NOT NULL DEFAULT 0, `updated_at` INT(10) UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (`player_id`,`attribute_key`), KEY `idx_progress` (`progress_pct`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingcamp_history_progress` (`history_id` INT(10) UNSIGNED NOT NULL, `player_id` INT(10) UNSIGNED NOT NULL, `attribute_key` VARCHAR(48) NOT NULL, `attribute_label` VARCHAR(64) NOT NULL DEFAULT '', `progress_pct` DECIMAL(6,2) NOT NULL DEFAULT 0, PRIMARY KEY (`history_id`,`player_id`,`attribute_key`), KEY `idx_history_progress` (`history_id`,`progress_pct`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingcamp_preparation` (`team_id` INT(10) UNSIGNED NOT NULL, `history_id` INT(10) UNSIGNED DEFAULT NULL, `focus_key` VARCHAR(32) NOT NULL DEFAULT '', `chemistry` TINYINT(3) NOT NULL DEFAULT 0, `confidence` TINYINT(3) NOT NULL DEFAULT 0, `freshness` TINYINT(3) NOT NULL DEFAULT 0, `cohesion` TINYINT(3) NOT NULL DEFAULT 0, `initial_matches` TINYINT(3) NOT NULL DEFAULT 6, `matches_remaining` TINYINT(3) NOT NULL DEFAULT 6, `starts_at` INT(10) UNSIGNED NOT NULL DEFAULT 0, `expires_at` INT(10) UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (`team_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		if (!self::hasColumn($db, 'trainingcamp_preparation', 'decay_json')) @$db->connection->query("ALTER TABLE `trainingcamp_preparation` ADD COLUMN `decay_json` VARCHAR(255) NOT NULL DEFAULT ''");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingcamp_preparation_match` (`team_id` INT(10) UNSIGNED NOT NULL, `match_id` INT(10) UNSIGNED NOT NULL, `applied_at` INT(10) UNSIGNED NOT NULL DEFAULT 0, PRIMARY KEY (`team_id`,`match_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingcamp_history_day` (`history_id` INT(10) UNSIGNED NOT NULL, `day_no` TINYINT(3) UNSIGNED NOT NULL, `title` VARCHAR(96) NOT NULL DEFAULT '', `focus_primary` VARCHAR(64) NOT NULL DEFAULT '', `focus_secondary` VARCHAR(64) NOT NULL DEFAULT '', `load_level` TINYINT(3) NOT NULL DEFAULT 1, `chemistry_delta` TINYINT(3) NOT NULL DEFAULT 0, `freshness_delta` TINYINT(3) NOT NULL DEFAULT 0, `progress_json` TEXT NULL, PRIMARY KEY (`history_id`,`day_no`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingcamp_v2_config` (`camp_id` INT(10) UNSIGNED NOT NULL,`city` VARCHAR(80) NOT NULL DEFAULT '',`continent` VARCHAR(40) NOT NULL DEFAULT '',`short_description` VARCHAR(255) NOT NULL DEFAULT '',`long_description` TEXT NULL,`active` TINYINT(1) NOT NULL DEFAULT 1,`sort_order` INT NOT NULL DEFAULT 100,`recommended` TINYINT(1) NOT NULL DEFAULT 0,`season_phase` VARCHAR(40) NOT NULL DEFAULT 'preseason',`min_days` TINYINT NOT NULL DEFAULT 3,`max_days` TINYINT NOT NULL DEFAULT 7,`recommended_days` TINYINT NOT NULL DEFAULT 5,`book_from` INT UNSIGNED DEFAULT NULL,`book_until` INT UNSIGNED DEFAULT NULL,`base_cost` INT NOT NULL DEFAULT 0,`staff_cost` INT NOT NULL DEFAULT 0,`cost_per_player` INT NOT NULL DEFAULT 0,`include_youth` TINYINT(1) NOT NULL DEFAULT 0,`include_reserve` TINYINT(1) NOT NULL DEFAULT 0,`max_discount` DECIMAL(5,2) NOT NULL DEFAULT 0,`min_squad` SMALLINT NOT NULL DEFAULT 1,`max_squad` SMALLINT NOT NULL DEFAULT 99,`primary_focus` VARCHAR(40) NOT NULL DEFAULT '',`secondary_focus` VARCHAR(40) NOT NULL DEFAULT '',`primary_weight` TINYINT NOT NULL DEFAULT 70,`secondary_weight` TINYINT NOT NULL DEFAULT 30,`infrastructure_json` TEXT NULL,`team_effects_json` TEXT NULL,`development_json` TEXT NULL,`start_effects_json` TEXT NULL,`overall_override` DECIMAL(3,1) DEFAULT NULL,`migration_checked` TINYINT(1) NOT NULL DEFAULT 0,`updated_at` INT UNSIGNED NOT NULL DEFAULT 0,PRIMARY KEY (`camp_id`),KEY `idx_active_sort` (`active`,`sort_order`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingcamp_v2_attribute` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,`camp_id` INT UNSIGNED NOT NULL,`attribute_key` VARCHAR(48) NOT NULL,`attribute_label` VARCHAR(64) NOT NULL DEFAULT '',`weight_pct` DECIMAL(5,2) NOT NULL DEFAULT 20,`min_progress_day` DECIMAL(5,2) NOT NULL DEFAULT 1,`max_progress_day` DECIMAL(5,2) NOT NULL DEFAULT 3,`youth_bonus_pct` DECIMAL(5,2) NOT NULL DEFAULT 20,`age_factor` TINYINT(1) NOT NULL DEFAULT 1,`potential_factor` TINYINT(1) NOT NULL DEFAULT 1,`talent_factor` TINYINT(1) NOT NULL DEFAULT 1,`position_relevance` VARCHAR(120) NOT NULL DEFAULT 'all',`progress_cap` DECIMAL(6,2) NOT NULL DEFAULT 30,PRIMARY KEY (`id`),UNIQUE KEY `uq_camp_attr` (`camp_id`,`attribute_key`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `trainingcamp_v2_dayplan` (`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,`camp_id` INT UNSIGNED NOT NULL,`plan_days` TINYINT NOT NULL DEFAULT 7,`day_no` TINYINT NOT NULL,`title` VARCHAR(96) NOT NULL DEFAULT '',`focus` VARCHAR(64) NOT NULL DEFAULT '',`load_level` TINYINT NOT NULL DEFAULT 3,`attributes_json` TEXT NULL,`team_effects_json` TEXT NULL,`progress_multiplier` DECIMAL(4,2) NOT NULL DEFAULT 1,`regeneration_factor` DECIMAL(4,2) NOT NULL DEFAULT 1,PRIMARY KEY (`id`),UNIQUE KEY `uq_camp_plan_day` (`camp_id`,`plan_days`,`day_no`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

		foreach (array(
			'focus_key' => "VARCHAR(32) NOT NULL DEFAULT ''",
			'focus_label' => "VARCHAR(64) NOT NULL DEFAULT ''",
			'team_chemistry' => 'TINYINT(3) NOT NULL DEFAULT 0',
			'team_confidence' => 'TINYINT(3) NOT NULL DEFAULT 0',
			'team_freshness' => 'TINYINT(3) NOT NULL DEFAULT 0',
			'team_cohesion' => 'TINYINT(3) NOT NULL DEFAULT 0',
			'summary_text' => 'TEXT NULL'
		) as $column => $definition) {
			if (!self::hasColumn($db, 'trainingcamp_history', $column)) {
				@$db->connection->query("ALTER TABLE `trainingcamp_history` ADD COLUMN `" . $column . "` " . $definition);
			}
		}

		// Optional columns added later: store camp effect values inside history for normalization tools.
		if (!self::hasColumn($db, 'trainingcamp_history', 'effect_strength')) {
			@$db->connection->query("ALTER TABLE `trainingcamp_history` ADD COLUMN `effect_strength` float NOT NULL DEFAULT 0");
		}
		if (!self::hasColumn($db, 'trainingcamp_history', 'effect_strength_technique')) {
			@$db->connection->query("ALTER TABLE `trainingcamp_history` ADD COLUMN `effect_strength_technique` float NOT NULL DEFAULT 0");
		}
		if (!self::hasColumn($db, 'trainingcamp_history', 'effect_strength_stamina')) {
			@$db->connection->query("ALTER TABLE `trainingcamp_history` ADD COLUMN `effect_strength_stamina` float NOT NULL DEFAULT 0");
		}
		if (!self::hasColumn($db, 'trainingcamp_history', 'effect_strength_freshness')) {
			@$db->connection->query("ALTER TABLE `trainingcamp_history` ADD COLUMN `effect_strength_freshness` float NOT NULL DEFAULT 0");
		}
		if (!self::hasColumn($db, 'trainingcamp_history', 'effect_strength_satisfaction')) {
			@$db->connection->query("ALTER TABLE `trainingcamp_history` ADD COLUMN `effect_strength_satisfaction` float NOT NULL DEFAULT 0");
		}
	}

	private static function campIdentity(array $camp) {
		if (!empty($camp['focus_key']) && !empty($camp['focus_attributes']) && is_array($camp['focus_attributes'])) {
			return array('key' => (string) $camp['focus_key'], 'label' => (string) ($camp['focus_label'] ?? $camp['focus_key']), 'attributes' => $camp['focus_attributes']);
		}
		$country = strtolower((string) ($camp['country'] ?? $camp['land'] ?? ''));
		$bonus = strtolower((string) ($camp['bonus_type'] ?? ''));
		$key = 'athletics';
		$label = 'Athletik & Pressing';
		$attributes = array('ausdauer', 'antritt', 'antizipation', 'konzentration', 'zweikampf');
		if (strpos($country, 'span') !== false || strpos($country, 'portu') !== false || $bonus === 'technique') {
			$key = 'possession'; $label = 'Ballbesitz';
			$attributes = array('passspiel_kurz', 'ballkontrolle', 'uebersicht', 'entscheidungsverhalten', 'technik');
		} elseif (strpos($country, 'england') !== false || strpos($country, 'usa') !== false) {
			$key = 'intensity'; $label = 'Intensität & Tempo';
			$attributes = array('antritt', 'schnelligkeit', 'ausdauer', 'robustheit', 'flankenpraezision');
		} elseif (strpos($country, 'ital') !== false || $bonus === 'defense' || $bonus === 'tactics') {
			$key = 'defense'; $label = 'Defensive Organisation';
			$attributes = array('tackling', 'stellungsspiel', 'kopfballspiel', 'antizipation', 'konzentration');
		} elseif (strpos($country, 'nieder') !== false || strpos($country, 'nether') !== false || $bonus === 'youth') {
			$key = 'youth'; $label = 'Jugendförderung';
			$attributes = array('spielintelligenz', 'technik', 'ballkontrolle', 'uebersicht', 'entscheidungsverhalten');
		} elseif (strpos($country, 'brasil') !== false || strpos($country, 'argentin') !== false || $bonus === 'offense') {
			$key = 'offense'; $label = 'Kreativität & Offensive';
			$attributes = array('abschluss', 'dribbling', 'technik', 'kreativitaet', 'ballkontrolle');
		} elseif ($bonus === 'regeneration') {
			$key = 'regeneration'; $label = 'Fitness & Regeneration';
			$attributes = array('ausdauer', 'belastbarkeit', 'beweglichkeit', 'reaktionsgeschwindigkeit', 'koerperbalance');
		}
		return array('key' => $key, 'label' => $label, 'attributes' => $attributes);
	}

	private static function addIdentityToCamp(array $camp) {
		$identity = self::campIdentity($camp);
		$camp['focus_key'] = $identity['key'];
		$camp['focus_label'] = $identity['label'];
		$camp['focus_attributes'] = $identity['attributes'];
		$camp['focus_attribute_labels'] = array();
		foreach ($identity['attributes'] as $key) {
			$camp['focus_attribute_labels'][] = class_exists('PlayerGlobalAttributeService') ? PlayerGlobalAttributeService::getAttributeLabelDe($key) : ucfirst($key);
		}
		return $camp;
	}

	private static function applyAdminConfig(DbConnection $db, array $camp) {
		self::ensureSchema($db); $campId = (int) ($camp['camp_id'] ?? $camp['lager_id'] ?? $camp['id'] ?? 0);
		if ($campId < 1) return self::addIdentityToCamp($camp);
		$r = $db->querySelect('*', 'trainingcamp_v2_config', 'camp_id = %d', $campId, 1); $cfg = $r->fetch_array(); $r->free();
		if ($cfg) {
			foreach ($cfg as $key => $value) if (!is_numeric($key)) $camp[$key] = $value;
			foreach (array('infrastructure_json' => 'infrastructure','team_effects_json' => 'team_effects','development_json' => 'development','start_effects_json' => 'start_effects') as $source => $target) {
				$v = json_decode((string) ($cfg[$source] ?? '{}'), true); $camp[$target] = is_array($v) ? $v : array();
			}
		}
		$rules = array(); $attrs = array(); $labels = array();
		$ar = $db->querySelect('*', 'trainingcamp_v2_attribute', 'camp_id = %d ORDER BY weight_pct DESC,id ASC', $campId, 0);
		while ($a = $ar->fetch_array()) { $key=(string) $a['attribute_key']; $attrs[]=$key; $labels[]=(string) $a['attribute_label']; $rules[$key]=$a; }
		$ar->free();
		if (count($attrs)) { $camp['focus_key']=(string) ($camp['primary_focus'] ?? 'custom'); $camp['focus_label']=(string) ($camp['primary_focus'] ?? 'Individuell'); $camp['focus_attributes']=$attrs; $camp['focus_attribute_labels']=$labels; $camp['attribute_rules']=$rules; }
		else $camp = self::addIdentityToCamp($camp);
		$camp['min_days']=(int) ($camp['min_days'] ?? 3); $camp['max_days']=(int) ($camp['max_days'] ?? 7); $camp['recommended_days']=(int) ($camp['recommended_days'] ?? 5);
		return $camp;
	}

	private static function clamp01($x) {
		$f = (float) $x;
		if ($f < 0.0) return 0.0;
		if ($f > 1.0) return 1.0;
		return $f;
	}

	private static function clampAttrPct($v) {
		return max(1, min(99, (int) round($v)));
	}



	private static function resolveSeasonIdForTeam(DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) return 0;
		$r = $db->querySelect(
			'MAX(saison_id) AS sid',
			'spiel',
			"(spieltyp = 'Ligaspiel') AND saison_id IS NOT NULL AND saison_id > 0 AND (home_verein = %d OR gast_verein = %d)",
			array($teamId, $teamId),
			1
		);
		$row = $r->fetch_array();
		$r->free();
		$sid = (int) ($row['sid'] ?? 0);
		if ($sid > 0) {
			return $sid;
		}
		$tr = $db->querySelect('liga_id', 'verein', 'id = %d', $teamId, 1);
		$trow = $tr->fetch_array();
		$tr->free();
		$leagueId = (int) ($trow['liga_id'] ?? 0);
		if ($leagueId < 1) return 0;
		$sr = $db->querySelect('id', 'saison', 'liga_id = %d AND beendet = 0 ORDER BY id DESC', $leagueId, 1);
		$srow = $sr->fetch_array();
		$sr->free();
		return (int) ($srow['id'] ?? 0);
	}

	private static function isStrengthIncreaseSeason(DbConnection $db, $teamId) {
		$seasonId = self::resolveSeasonIdForTeam($db, $teamId);
		if ($seasonId < 1) {
			// fail-open for legacy installs without season context
			return true;
		}
		return ($seasonId % 5) === 0;
	}

	/**
	 * Update ga_* global attributes so player profile reflects camp changes.
	 * These attributes drive player-details.twig (Tempo/Dribbling/Offensive/Defensive/Passen/Physis).
	 */


	public static function createHistorySnapshotForBooking(DbConnection $db, $teamId, $bookingId, array $camp, $startTs, $endTs, array $players) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$bookingId = (int) $bookingId;
		if ($teamId < 1 || $bookingId < 1) {
			return;
		}
		// avoid duplicates if user retries booking action
		$existing = $db->querySelect('id', 'trainingcamp_history', 'verein_id = %d AND booking_id = %d', array($teamId, $bookingId), 1);
		$row = $existing->fetch_array();
		$existing->free();
		$hid = (int) ($row['id'] ?? 0);
		if ($hid < 1) {
			$db->queryInsert(array(
				'verein_id' => $teamId,
				'booking_id' => $bookingId,
				'lager_id' => (int) ($camp['id'] ?? 0),
				'camp_name' => (string) ($camp['name'] ?? ''),
				'camp_country' => (string) ($camp['country'] ?? ''),
				'camp_logo' => (string) ($camp['logo'] ?? ''),
				'effect_strength' => (float) ($camp['effect_strength'] ?? 0),
				'effect_strength_technique' => (float) ($camp['effect_strength_technique'] ?? 0),
				'effect_strength_stamina' => (float) ($camp['effect_strength_stamina'] ?? 0),
				'effect_strength_freshness' => (float) ($camp['effect_strength_freshness'] ?? 0),
				'effect_strength_satisfaction' => (float) ($camp['effect_strength_satisfaction'] ?? 0),
				'datum_start' => (int) $startTs,
				'datum_ende' => (int) $endTs,
				'completed_at' => null,
			), 'trainingcamp_history');
			$hid = (int) $db->getLastInsertedId();
		}
		if ($hid < 1) {
			return;
		}
		// snapshot players (before)
		foreach ($players as $p) {
			$pid = (int) ($p['id'] ?? 0);
			if ($pid < 1) continue;
			$name = trim((string) ($p['firstname'] ?? '') . ' ' . (string) ($p['lastname'] ?? ''));
			if (!strlen($name)) $name = (string) ($p['pseudonym'] ?? '');
			$db->queryInsert(array(
				'history_id' => $hid,
				'player_id' => $pid,
				'name' => $name,
				'strength_before' => (int) ($p['strength'] ?? 0),
				'strength_after' => 0,
				'marketvalue_before' => (int) ($p['marketvalue'] ?? 0),
				'marketvalue_after' => 0,
			), 'trainingcamp_history_player');
		}
		self::ensureDailyPlan($db, $hid, $camp, $startTs, $endTs);
	}

	private static function ensureDailyPlan(DbConnection $db, $historyId, array $camp, $startTs, $endTs) {
		$historyId = (int) $historyId;
		if ($historyId < 1) return;
		$check = $db->querySelect('history_id', 'trainingcamp_history_day', 'history_id = %d', $historyId, 1);
		$exists = $check->fetch_array(); $check->free();
		if ($exists) return;
		$days = max(3, min(7, (int) floor(((int) $endTs - (int) $startTs) / 86400) + 1));
		$campId = (int) ($camp['camp_id'] ?? $camp['lager_id'] ?? $camp['id'] ?? 0);
		if ($campId > 0) {
			$configured = array();
			$cp = $db->querySelect('*', 'trainingcamp_v2_dayplan', 'camp_id = %d AND plan_days IN (%d,7) ORDER BY (plan_days = %d) DESC,day_no ASC', array($campId, $days, $days), 0);
			while ($row = $cp->fetch_array()) if ((int) $row['day_no'] <= $days && !isset($configured[(int) $row['day_no']])) $configured[(int) $row['day_no']] = $row;
			$cp->free();
			if (count($configured)) {
				foreach ($configured as $day => $row) {
					$team = json_decode((string) ($row['team_effects_json'] ?? '{}'), true); if (!is_array($team)) $team=array();
					$db->queryInsert(array('history_id'=>$historyId,'day_no'=>$day,'title'=>(string)$row['title'],'focus_primary'=>(string)$row['focus'],'focus_secondary'=>'','load_level'=>max(1,min(5,(int)$row['load_level'])),'chemistry_delta'=>(int)($team['chemistry']??0),'freshness_delta'=>(int)($team['freshness']??0),'progress_json'=>'{}'),'trainingcamp_history_day');
				}
				return;
			}
		}
		$id = self::campIdentity($camp);
		$focus = (string) $id['label'];
		$secondary = array('Laufwege', 'Technische Grundlagen', 'Zweikampf', 'Taktische Spielformen', 'Standards', 'Regeneration', 'Abschlussspiel');
		$loads = array(2, 4, 5, 3, 4, 2, 1);
		for ($day = 1; $day <= $days; $day++) {
			$title = ($day === 1) ? 'Anreise & Teambuilding' : (($day === $days) ? 'Testspiel & Abschluss' : $focus . ' – Einheit ' . ($day - 1));
			$primary = ($day === 1) ? 'Athletik' : (($day === $days) ? 'Abschluss' : $focus);
			$db->queryInsert(array(
				'history_id' => (string) $historyId, 'day_no' => (string) $day, 'title' => $title,
				'focus_primary' => $primary, 'focus_secondary' => $secondary[min($day - 1, count($secondary) - 1)],
				'load_level' => (string) $loads[min($day - 1, count($loads) - 1)],
				'chemistry_delta' => (string) (($day === 1 || $day === 4) ? 1 : 0),
				'freshness_delta' => (string) (($loads[min($day - 1, count($loads) - 1)] >= 4) ? -1 : (($day === $days) ? 1 : 0)),
				'progress_json' => '{}'
			), 'trainingcamp_history_day');
		}
	}

	public static function getHistoryTimeline(DbConnection $db, $historyId) {
		self::ensureSchema($db);
		$historyId = (int) $historyId;
		if ($historyId < 1) return array();
		$days = array();
		$r = $db->querySelect('*', 'trainingcamp_history_day', 'history_id = %d ORDER BY day_no ASC', $historyId, 0);
		while ($row = $r->fetch_array()) {
			$decoded = json_decode((string) ($row['progress_json'] ?? '{}'), true);
			$row['progress'] = is_array($decoded) ? $decoded : array();
			$row['load_level'] = max(1, min(5, (int) ($row['load_level'] ?? 1)));
			$row['load_percent'] = $row['load_level'] * 20;
			$days[] = $row;
		}
		$r->free();
		return $days;
	}

	public static function getHistoryForBooking(DbConnection $db, $teamId, $bookingId) {
		self::ensureSchema($db);
		$r = $db->querySelect('*', 'trainingcamp_history', 'verein_id = %d AND booking_id = %d', array((int) $teamId, (int) $bookingId), 1);
		$row = $r->fetch_array(); $r->free();
		if (!$row) return null;
		$row['days'] = self::getHistoryTimeline($db, (int) $row['id']);
		if (!count($row['days'])) {
			self::ensureDailyPlan($db, (int) $row['id'], $row, (int) $row['datum_start'], (int) $row['datum_ende']);
			$row['days'] = self::getHistoryTimeline($db, (int) $row['id']);
		}
		return $row;
	}

	private static function enrichCompletedHistory(DbConnection $db, array $h, $teamId) {
		$hid = (int) ($h['id'] ?? 0);
		$players = array(); $attributeTotals = array(); $progressTotal = 0.0;
		$pr = $db->querySelect('P.player_id,P.attribute_key,P.attribute_label,P.progress_pct,H.name', 'trainingcamp_history_progress P LEFT JOIN trainingcamp_history_player H ON H.history_id = P.history_id AND H.player_id = P.player_id', 'P.history_id = %d ORDER BY P.progress_pct DESC', $hid, 0);
		while ($row = $pr->fetch_array()) {
			$pid = (int) $row['player_id']; $gain = (float) $row['progress_pct']; $progressTotal += $gain;
			if (!isset($players[$pid])) $players[$pid] = array('player_id' => $pid, 'name' => (string) $row['name'], 'progress_total' => 0.0, 'progress' => array());
			$players[$pid]['progress_total'] += $gain; $players[$pid]['progress'][] = $row;
			$key = (string) $row['attribute_key'];
			if (!isset($attributeTotals[$key])) $attributeTotals[$key] = array('key' => $key, 'label' => (string) $row['attribute_label'], 'total' => 0.0, 'count' => 0);
			$attributeTotals[$key]['total'] += $gain; $attributeTotals[$key]['count']++;
		}
		$pr->free();
		$players = array_values($players);
		usort($players, function($a, $b) { return $a['progress_total'] < $b['progress_total'] ? 1 : -1; });
		$attrs = array_values($attributeTotals);
		foreach ($attrs as &$a) $a['average'] = $a['count'] ? round($a['total'] / $a['count'], 1) : 0;
		unset($a); usort($attrs, function($a, $b) { return $a['total'] < $b['total'] ? 1 : -1; });
		$matches = array(); $wins = 0; $draws = 0; $losses = 0;
		$mr = $db->querySelect('id,datum,home_verein,gast_verein,home_tore,gast_tore', 'spiel', "berechnet = 1 AND spieltyp <> 'Freundschaft' AND datum > %d AND (home_verein = %d OR gast_verein = %d) ORDER BY datum ASC", array((int) ($h['datum_ende'] ?? 0), (int) $teamId, (int) $teamId), 5);
		while ($m = $mr->fetch_array()) {
			$own = ((int) $m['home_verein'] === (int) $teamId) ? (int) $m['home_tore'] : (int) $m['gast_tore'];
			$opp = ((int) $m['home_verein'] === (int) $teamId) ? (int) $m['gast_tore'] : (int) $m['home_tore'];
			if ($own > $opp) $wins++; elseif ($own === $opp) $draws++; else $losses++;
			$matches[] = $m;
		}
		$mr->free();
		$avgGrade = 0.0;
		if (count($matches)) {
			$matchIds = array_map(function($m) { return (int) $m['id']; }, $matches);
			$gradeSql = "SELECT AVG(note) AS avg_grade FROM spiel_berechnung WHERE team_id = " . (int) $teamId . " AND note > 0 AND spiel_id IN (" . implode(',', $matchIds) . ")";
			$gr = @$db->connection->query($gradeSql); if ($gr) { $grow = $gr->fetch_assoc(); $avgGrade = round((float) ($grow['avg_grade'] ?? 0), 2); $gr->free(); }
		}
		$marketBefore = 0; $marketNow = 0;
		$mv = @$db->connection->query("SELECT SUM(H.marketvalue_before) AS before_value,SUM(COALESCE(P.marktwert,0)) AS current_value FROM trainingcamp_history_player H LEFT JOIN spieler P ON P.id=H.player_id WHERE H.history_id=" . $hid);
		if ($mv) { $mvRow = $mv->fetch_assoc(); $marketBefore = (int) ($mvRow['before_value'] ?? 0); $marketNow = (int) ($mvRow['current_value'] ?? 0); $mv->free(); }
		$rating = max(3, min(5, (int) round(3 + min(2, ($progressTotal / max(1, count($players))) / 35) + (((int) ($h['team_chemistry'] ?? 0)) / 8))));
		$h['players'] = $players; $h['top_players'] = array_slice($players, 0, 5); $h['attribute_summary'] = $attrs;
		$h['progress_total'] = round($progressTotal, 0); $h['rating'] = $rating; $h['days'] = self::getHistoryTimeline($db, $hid);
		$h['season_label'] = 'S' . date('y', (int) ($h['datum_start'] ?? getNowAsTimestamp()));
		$h['start_results'] = array('played' => count($matches), 'wins' => $wins, 'draws' => $draws, 'losses' => $losses, 'average_grade' => $avgGrade, 'market_development' => $marketNow - $marketBefore);
		return $h;
	}

	public static function getCompletedHistories(DbConnection $db, $teamId, $limit = 12) {
		self::ensureSchema($db); $out = array();
		$r = $db->querySelect('*', 'trainingcamp_history', 'verein_id = %d AND completed_at IS NOT NULL ORDER BY completed_at DESC,id DESC', (int) $teamId, max(1, (int) $limit));
		while ($h = $r->fetch_array()) $out[] = self::enrichCompletedHistory($db, $h, $teamId);
		$r->free(); return $out;
	}

	public static function buildHistoryAggregate(array $histories) {
		$out = array('ratings' => array(5 => 0, 4 => 0, 3 => 0), 'attributes' => array(), 'chemistry' => array(), 'confidence' => array());
		foreach ($histories as $h) {
			$rating = max(3, min(5, (int) ($h['rating'] ?? 3))); $out['ratings'][$rating]++;
			$out['chemistry'][] = array('season' => $h['season_label'], 'value' => (int) ($h['team_chemistry'] ?? 0));
			$out['confidence'][] = array('season' => $h['season_label'], 'value' => (int) ($h['team_confidence'] ?? 0));
			foreach ((array) ($h['attribute_summary'] ?? array()) as $a) {
				$key = (string) $a['key']; if (!isset($out['attributes'][$key])) $out['attributes'][$key] = array('label' => $a['label'], 'total' => 0.0);
				$out['attributes'][$key]['total'] += (float) $a['total'];
			}
		}
		$out['attributes'] = array_values($out['attributes']);
		usort($out['attributes'], function($a, $b) { return $a['total'] < $b['total'] ? 1 : -1; });
		$out['attributes'] = array_slice($out['attributes'], 0, 8); return $out;
	}

	public static function finalizeHistoryForBooking(DbConnection $db, $teamId, $bookingId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$bookingId = (int) $bookingId;
		if ($teamId < 1 || $bookingId < 1) {
			return;
		}
		$res = $db->querySelect('id', 'trainingcamp_history', 'verein_id = %d AND booking_id = %d', array($teamId, $bookingId), 1);
		$row = $res->fetch_array();
		$res->free();
		$hid = (int) ($row['id'] ?? 0);
		if ($hid < 1) {
			return;
		}

		// After executeCamp, values are already written to DB - read from spieler directly.
		$playersNow = array();
		$r = @$db->connection->query("SELECT id, w_staerke AS strength, marktwert AS marketvalue FROM spieler WHERE verein_id = " . (int) $teamId);
		if ($r) {
			while ($p = $r->fetch_assoc()) { $playersNow[] = $p; }
			$r->free();
		}
		foreach ($playersNow as $p) {
			$pid = (int) ($p['id'] ?? 0);
			if ($pid < 1) continue;
			$db->queryUpdate(array(
				'strength_after' => (int) ($p['strength'] ?? 0),
				'marketvalue_after' => (int) ($p['marketvalue'] ?? 0),
			), 'trainingcamp_history_player', 'history_id = %d AND player_id = %d', array($hid, $pid));
		}
		$db->queryUpdate(array('completed_at' => (int) getNowAsTimestamp()), 'trainingcamp_history', 'id = %d', $hid);
	}

	public static function getLastCompletedHistory(DbConnection $db, $teamId) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		if ($teamId < 1) return null;
		$r = $db->querySelect('*', 'trainingcamp_history', 'verein_id = %d AND completed_at IS NOT NULL ORDER BY completed_at DESC, id DESC', $teamId, 1);
		$h = $r->fetch_array();
		$r->free();
		if (!$h) return null;
		$players = array();
		$pRes = $db->querySelect('*', 'trainingcamp_history_player', 'history_id = %d ORDER BY name ASC', (int) $h['id'], 0);
		while ($p = $pRes->fetch_array()) {
			$p['progress'] = array();
			$p['progress_total'] = 0.0;
			$players[(int) $p['player_id']] = $p;
		}
		$pRes->free();
		$attrTotals = array();
		$pr = $db->querySelect('*', 'trainingcamp_history_progress', 'history_id = %d ORDER BY progress_pct DESC', (int) $h['id'], 0);
		while ($row = $pr->fetch_array()) {
			$pid = (int) ($row['player_id'] ?? 0);
			$key = (string) ($row['attribute_key'] ?? '');
			$gain = (float) ($row['progress_pct'] ?? 0);
			if (isset($players[$pid])) {
				$players[$pid]['progress'][] = $row;
				$players[$pid]['progress_total'] += $gain;
			}
			if (!isset($attrTotals[$key])) $attrTotals[$key] = array('key' => $key, 'label' => (string) ($row['attribute_label'] ?? $key), 'total' => 0.0, 'count' => 0);
			$attrTotals[$key]['total'] += $gain; $attrTotals[$key]['count']++;
		}
		$pr->free();
		$players = array_values($players);
		usort($players, function($a, $b) { return ((float) ($a['progress_total'] ?? 0) < (float) ($b['progress_total'] ?? 0)) ? 1 : -1; });
		$attributeSummary = array();
		foreach ($attrTotals as $item) {
			$item['average'] = $item['count'] > 0 ? round($item['total'] / $item['count'], 1) : 0;
			$attributeSummary[] = $item;
		}
		usort($attributeSummary, function($a, $b) { return ((float) $a['average'] < (float) $b['average']) ? 1 : -1; });
		$h['players'] = $players;
		$h['top_players'] = array_slice($players, 0, 3);
		$h['attribute_summary'] = $attributeSummary;
		return $h;
	}

	private static function clampInt($value, $min, $max) {
		$v = (int) $value;
		if ($v < $min) return $min;
		if ($v > $max) return $max;
		return $v;
	}

	private static function durationDaysFromBooking($bookingInfo) {
		$start = (int) ($bookingInfo['date_start'] ?? 0);
		$end = (int) ($bookingInfo['date_end'] ?? 0);
		if ($start < 1 || $end <= $start) return 1;
		return max(1, (int) round(($end - $start) / 86400));
	}

	private static function ratioByDuration($durationDays) {
		$duration = max(1, (int) $durationDays);
		$minDays = 3;
		$maxDays = 7;
		if ($maxDays <= $minDays) return 1.0;
		$ratio = ((float) $duration - (float) $minDays) / ((float) $maxDays - (float) $minDays);
		return max(0.0, min(1.0, $ratio));
	}

	private static function interpolatePctByDuration($durationDays, $minCfgKey, $maxCfgKey, $defaultMin, $defaultMax) {
		$minPct = self::clampInt(getConfig($minCfgKey, $defaultMin), -100, 300);
		$maxPct = self::clampInt(getConfig($maxCfgKey, $defaultMax), -100, 300);
		$ratio = self::ratioByDuration($durationDays);
		return (float) $minPct + ((float) ($maxPct - $minPct) * $ratio);
	}

	private static function durationScaleFactor($durationDays) {
		$scalePct = self::interpolatePctByDuration(
			$durationDays,
			'trainingcamp_duration_scale_min_pct',
			'trainingcamp_duration_scale_max_pct',
			90,
			120
		);
		return max(0.1, min(3.0, $scalePct / 100.0));
	}

	private static function getCampPresets() {
		return array(
			array('name' => 'Deutschland - Bayern', 'country' => 'Deutschland', 'cost' => 120000, 'form' => 2.0, 'fresh' => 1.5, 'risk' => -5, 'bonus_type' => 'training', 'bonus_pct' => 3, 'ref_style' => 'strict'),
			array('name' => 'Spanien - Mallorca', 'country' => 'Spanien', 'cost' => 140000, 'form' => 2.5, 'fresh' => 1.0, 'risk' => 0, 'bonus_type' => 'offense', 'bonus_pct' => 5, 'ref_style' => 'flow'),
			array('name' => 'Italien - Südtirol', 'country' => 'Italien', 'cost' => 130000, 'form' => 2.2, 'fresh' => 1.3, 'risk' => -3, 'bonus_type' => 'defense', 'bonus_pct' => 4, 'ref_style' => 'balanced'),
			array('name' => 'England - London', 'country' => 'England', 'cost' => 160000, 'form' => 2.0, 'fresh' => 1.0, 'risk' => 0, 'bonus_type' => 'tactics', 'bonus_pct' => 5, 'ref_style' => 'strict'),
			array('name' => 'Portugal - Algarve', 'country' => 'Portugal', 'cost' => 135000, 'form' => 2.6, 'fresh' => 1.2, 'risk' => -2, 'bonus_type' => 'technique', 'bonus_pct' => 4, 'ref_style' => 'flow'),
			array('name' => 'USA - Florida', 'country' => 'USA', 'cost' => 180000, 'form' => 3.0, 'fresh' => 0.8, 'risk' => 5, 'bonus_type' => 'fitness', 'bonus_pct' => 6, 'ref_style' => 'balanced'),
			array('name' => 'Brasilien - São Paulo', 'country' => 'Brasilien', 'cost' => 170000, 'form' => 3.2, 'fresh' => 0.7, 'risk' => 6, 'bonus_type' => 'offense', 'bonus_pct' => 8, 'ref_style' => 'flow'),
			array('name' => 'Argentinien - Buenos Aires', 'country' => 'Argentinien', 'cost' => 160000, 'form' => 3.1, 'fresh' => 0.8, 'risk' => 5, 'bonus_type' => 'mental', 'bonus_pct' => 6, 'ref_style' => 'flow'),
			array('name' => 'Mexiko - Mexiko-Stadt', 'country' => 'Mexiko', 'cost' => 150000, 'form' => 3.3, 'fresh' => 0.6, 'risk' => 7, 'bonus_type' => 'fitness', 'bonus_pct' => 7, 'ref_style' => 'balanced'),
			array('name' => 'Marokko - Marrakesch', 'country' => 'Marokko', 'cost' => 130000, 'form' => 3.5, 'fresh' => 0.5, 'risk' => 8, 'bonus_type' => 'fitness', 'bonus_pct' => 8, 'ref_style' => 'balanced'),
			array('name' => 'Südafrika - Kapstadt', 'country' => 'Südafrika', 'cost' => 140000, 'form' => 3.2, 'fresh' => 0.7, 'risk' => 6, 'bonus_type' => 'teamchem', 'bonus_pct' => 6, 'ref_style' => 'balanced'),
			array('name' => 'Japan - Tokio', 'country' => 'Japan', 'cost' => 190000, 'form' => 2.8, 'fresh' => 1.0, 'risk' => -2, 'bonus_type' => 'technique', 'bonus_pct' => 7, 'ref_style' => 'strict'),
			array('name' => 'Südkorea - Seoul', 'country' => 'Südkorea', 'cost' => 180000, 'form' => 2.9, 'fresh' => 0.9, 'risk' => -1, 'bonus_type' => 'tactics', 'bonus_pct' => 6, 'ref_style' => 'strict'),
			array('name' => 'Katar - Doha', 'country' => 'Katar', 'cost' => 200000, 'form' => 3.4, 'fresh' => 0.5, 'risk' => 7, 'bonus_type' => 'fitness', 'bonus_pct' => 8, 'ref_style' => 'balanced'),
			array('name' => 'Australien - Sydney', 'country' => 'Australien', 'cost' => 170000, 'form' => 2.7, 'fresh' => 1.4, 'risk' => -3, 'bonus_type' => 'regeneration', 'bonus_pct' => 5, 'ref_style' => 'balanced'),
			array('name' => 'Schweiz - Alpen', 'country' => 'Schweiz', 'cost' => 210000, 'form' => 3.6, 'fresh' => 0.6, 'risk' => 6, 'bonus_type' => 'fitness', 'bonus_pct' => 10, 'ref_style' => 'strict'),
			array('name' => 'Island - Reykjavik', 'country' => 'Island', 'cost' => 190000, 'form' => 3.8, 'fresh' => 0.4, 'risk' => 10, 'bonus_type' => 'mental', 'bonus_pct' => 12, 'ref_style' => 'strict'),
			array('name' => 'Dubai - Luxuscamp', 'country' => 'Dubai', 'cost' => 300000, 'form' => 3.0, 'fresh' => 2.0, 'risk' => -5, 'bonus_type' => 'fan', 'bonus_pct' => 5, 'ref_style' => 'flow'),
		);
	}

	public static function ensureDefaultCamps(DbConnection $db) {
		self::ensureSchema($db);
		// IMPORTANT: Never auto-overwrite an existing installation's camps.
		// Only seed presets on fresh installs (when table is empty).
		try {
			$cntRes = $db->querySelect('COUNT(*) AS cnt', 'trainingslager', '1=1', null, 1);
			$row = $cntRes->fetch_array();
			$cntRes->free();
			if ((int) ($row['cnt'] ?? 0) > 0) {
				return;
			}
		} catch (\Throwable $e) {
			// fail open: if count fails, don't seed
			return;
		}

		foreach (self::getCampPresets() as $p) {
			$name = (string) $p['name'];
			$db->queryInsert(array(
				'name' => $name,
				'land' => (string) $p['country'],
				'logo' => '',
				'preis_spieler_tag' => (string) (int) $p['cost'],
				'p_staerke' => (string) (float) $p['form'],
				'p_technik' => (string) 0,
				'p_kondition' => (string) 0,
				'p_frische' => (string) (float) $p['fresh'],
				'p_zufriedenheit' => (string) 0,
			), 'trainingslager');
			$campId = (int) $db->getLastInsertedId();
			if ($campId > 0) {
				$db->queryInsert(array(
					'camp_id' => (string) $campId,
					'risk_pct' => (string) (int) $p['risk'],
					'bonus_type' => (string) $p['bonus_type'],
					'bonus_pct' => (string) (int) $p['bonus_pct'],
					'ref_style' => (string) $p['ref_style'],
				), 'trainingcamp_preset_meta');
			}
		}
	}

	private static function countryToLocationBucket($countryName) {
		$c = strtolower(trim((string) $countryName));
		if ($c === '') return '';
		if (strpos($c, 'span') !== false || strpos($c, 'portu') !== false) return 'south_europe';
		if (strpos($c, 'deutsch') !== false || strpos($c, 'german') !== false || strpos($c, 'öster') !== false || strpos($c, 'oster') !== false || strpos($c, 'austria') !== false) return 'central_europe';
		if (strpos($c, 'brasil') !== false || strpos($c, 'argentin') !== false || strpos($c, 'uruguay') !== false || strpos($c, 'chile') !== false || strpos($c, 'kolumb') !== false || strpos($c, 'colomb') !== false) return 'south_america';
		if (strpos($c, 'afrika') !== false || strpos($c, 'south africa') !== false || strpos($c, 'suedafrika') !== false) return 'africa';
		if (strpos($c, 'japan') !== false || strpos($c, 'china') !== false || strpos($c, 'korea') !== false || strpos($c, 'asien') !== false || strpos($c, 'asia') !== false) return 'asia';
		if (strpos($c, 'usa') !== false || strpos($c, 'vereinigte staaten') !== false || strpos($c, 'united states') !== false || strpos($c, 'canada') !== false || strpos($c, 'mexiko') !== false || strpos($c, 'mexico') !== false) return 'north_america';
		return '';
	}

	private static function locationBonuses($bucket) {
		$empty = array('offense_pct' => 0, 'defense_pct' => 0, 'tactics_pct' => 0, 'fitness_pct' => 0, 'regeneration_pct' => 0, 'youth_pct' => 0, 'form_pct' => 0, 'injury_resist_pct' => 0, 'teamchem_pct' => 0, 'fan_pct' => 0, 'income_pct' => 0);
		switch ($bucket) {
			case 'south_europe':
				return array_merge($empty, array('offense_pct' => 10, 'form_pct' => 5));
			case 'central_europe':
				return array_merge($empty, array('tactics_pct' => 10, 'defense_pct' => 5));
			case 'south_america':
				return array_merge($empty, array('youth_pct' => 15, 'offense_pct' => 10));
			case 'africa':
				return array_merge($empty, array('fitness_pct' => 10, 'injury_resist_pct' => 5));
			case 'asia':
				return array_merge($empty, array('teamchem_pct' => 10, 'regeneration_pct' => 5));
			case 'north_america':
				return array_merge($empty, array('fan_pct' => 10, 'income_pct' => 5));
			default:
				return $empty;
		}
	}

	public static function getCamps(WebSoccer $websoccer, DbConnection $db) {
		self::ensureDefaultCamps($db);
		$fromTable = "trainingslager";

		// where
		$whereCondition = "1=1 ORDER BY name ASC";

		$camps = array();
		$result = $db->querySelect(self::_getColumns(), $fromTable, $whereCondition);
		while ($camp = $result->fetch_array()) {
			$camp = self::applyAdminConfig($db, $camp);
			if (!isset($camp['active']) || (int) $camp['active'] === 1) $camps[] = $camp;
		}
		$result->free();

		return $camps;
	}

	public static function getCampBookingsByTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		self::ensureDefaultCamps($db);
		$fromTable = "trainingslager_belegung AS B";
		$fromTable .= " INNER JOIN trainingslager AS C ON C.id = B.lager_id";
		$fromTable .= " LEFT JOIN trainingcamp_preset_meta AS PM ON PM.camp_id = C.id";

		$columns["B.id"] = "id";
		$columns["C.id"] = "camp_id";
		$columns["B.datum_start"] = "date_start";
		$columns["B.datum_ende"] = "date_end";
		$columns["C.name"] = "name";
		$columns["C.land"] = "country";
		$columns["C.logo"] = "logo";
		$columns["C.preis_spieler_tag"] = "costs";
		$columns["C.p_staerke"] = "effect_strength";
		$columns["C.p_technik"] = "effect_strength_technique";
		$columns["C.p_kondition"] = "effect_strength_stamina";
		$columns["C.p_frische"] = "effect_strength_freshness";
		$columns["C.p_zufriedenheit"] = "effect_strength_satisfaction";
		$columns["PM.risk_pct"] = "risk_pct";
		$columns["PM.bonus_type"] = "bonus_type";
		$columns["PM.bonus_pct"] = "bonus_pct";
		$columns["PM.ref_style"] = "ref_style";

		// where
		$whereCondition = "B.verein_id = %d ORDER BY B.datum_start DESC";

		$camps = array();
		$result = $db->querySelect($columns, $fromTable, $whereCondition, $teamId);
		while ($camp = $result->fetch_array()) {
			$camps[] = self::applyAdminConfig($db, $camp);
		}
		$result->free();

		return $camps;
	}

	public static function getCampById(WebSoccer $websoccer, DbConnection $db, $campId) {
		self::ensureDefaultCamps($db);
		$fromTable = "trainingslager";

		// where
		$whereCondition = "id = %d";

		$result = $db->querySelect(self::_getColumns(), $fromTable, $whereCondition, $campId);
		$camp = $result->fetch_array();
		$result->free();

		return $camp ? self::applyAdminConfig($db, $camp) : $camp;
	}

	private static function getHistoryIdForBooking(DbConnection $db, $teamId, $bookingId) {
		$r = $db->querySelect('id', 'trainingcamp_history', 'verein_id = %d AND booking_id = %d', array((int) $teamId, (int) $bookingId), 1);
		$row = $r->fetch_array();
		$r->free();
		return (int) ($row['id'] ?? 0);
	}



	private static function executeCampV2(WebSoccer $websoccer, DbConnection $db, $teamId, array $bookingInfo) {
		self::ensureSchema($db);
		$teamId = (int) $teamId;
		$bookingId = (int) ($bookingInfo['id'] ?? 0);
		$historyId = self::getHistoryIdForBooking($db, $teamId, $bookingId);
		$identity = self::campIdentity($bookingInfo);
		$duration = max(3, min(7, self::durationDaysFromBooking($bookingInfo)));
        $gain=$identity['key']==='regeneration'?2:1;
        $now=(int)getNowAsTimestamp();
        $blocked=TrainingPhysicalService::active($db,$teamId,'pro',$now)+TrainingPhysicalService::active($db,$teamId,'reserve',$now);
        foreach (TrainingCenterService::rows($db,"SELECT id FROM spieler WHERE verein_id=$teamId AND status=1 AND verletzt=0 FOR UPDATE") as $player) {
            $id=(int)$player['id'];
            if (!isset($blocked[$id])) TrainingCenterService::query($db,"UPDATE spieler SET w_frische=LEAST(100,w_frische+$gain) WHERE id=$id");
        }

		$te=(array)($bookingInfo['team_effects']??array());$pick=function($min,$max){$min=(int)$min;$max=max($min,(int)$max);return mt_rand($min,$max);};
		$teamChem = $te ? $pick($te['chem_min']??1,$te['chem_max']??4) : min(4, 2 + (int) floor(($duration - 3) / 2));
		$teamConfidence = $te ? $pick($te['confidence_min']??0,$te['confidence_max']??3) : min(3, 1 + (int) floor(($duration - 3) / 2));
		$teamFresh = $te ? $pick($te['fresh_min']??0,$te['fresh_max']??2) : (($identity['key'] === 'regeneration') ? 2 : 1);
		$teamCohesion = $te ? $pick($te['cohesion_min']??1,$te['cohesion_max']??3) : min(3, 1 + (int) floor(($duration - 3) / 2));
		$summary = 'Schwerpunkt: ' . $identity['label'] . '. Die Mannschaft nimmt befristete Vorbereitungseffekte in die nächsten Pflichtspiele mit.';
		if ($historyId > 0) {
			$db->queryUpdate(array(
				'focus_key' => $identity['key'], 'focus_label' => $identity['label'],
				'team_chemistry' => (string) $teamChem, 'team_confidence' => (string) $teamConfidence,
				'team_freshness' => (string) $teamFresh, 'team_cohesion' => (string) $teamCohesion,
				'summary_text' => $summary,
			), 'trainingcamp_history', 'id = %d', $historyId);
		}

		$db->queryDelete('trainingcamp_preparation', 'team_id = %d', $teamId);
		$start=(array)($bookingInfo['start_effects']??array());$affected=max(1,min(10,(int)($start['matches']??6)));$decay=(array)($start['decay']??array(100,85,70,55,40,20));
		$db->queryInsert(array(
			'team_id' => (string) $teamId, 'history_id' => (string) $historyId, 'focus_key' => $identity['key'],
			'chemistry' => (string) $teamChem, 'confidence' => (string) $teamConfidence,
			'freshness' => (string) $teamFresh, 'cohesion' => (string) $teamCohesion,
			'initial_matches' => (string)$affected, 'matches_remaining' => (string)$affected, 'decay_json'=>json_encode($decay),
			'starts_at' => (string) getNowAsTimestamp(), 'expires_at' => (string) (getNowAsTimestamp() + 70 * 86400),
		), 'trainingcamp_preparation');
		self::finalizeHistoryForBooking($db, $teamId, $bookingId);
		$db->queryDelete('trainingslager_belegung', 'id = %d', $bookingId);

    }

    public static function executeCamp(WebSoccer $websoccer,DbConnection $db,$teamId,$bookingInfo) {
        self::ensureSchema($db);
        $team=(int)$teamId;
        $booking=(int)($bookingInfo['id']??0);
        if ($booking<1) return;
        $applied=TrainingCenterService::atomic($db,static function() use($websoccer,$db,$team,$booking,$bookingInfo) {
            if (!TrainingCenterService::rows($db,"SELECT id FROM trainingslager_belegung WHERE id=$booking AND verein_id=$team FOR UPDATE")) return false;
            self::executeCampV2($websoccer,$db,$team,(array)$bookingInfo);
            return true;
        });
        if (!$applied) return;
        $row=TrainingCenterService::rows($db,"SELECT user_id FROM verein WHERE id=$team")[0]??[];
        if ((int)($row['user_id']??0)>0) NotificationsDataService::createNotification($websoccer,$db,(int)$row['user_id'],
            'trainingcamp_notification_completed',['camp'=>(string)($bookingInfo['name']??'')],'trainingcamp','trainingcamp',null,$team);
    }

	public static function getActiveCampModifiersForTeam(WebSoccer $websoccer, DbConnection $db, $teamId) {
		$teamId = (int) $teamId;
		if ($teamId < 1) {
			return null;
		}
		$now = (int) $websoccer->getNowAsTimestamp();
		$columns = array(
			'B.id' => 'id',
			'B.datum_start' => 'date_start',
			'B.datum_ende' => 'date_end',
			'C.name' => 'name',
			'C.land' => 'country',
			'PM.risk_pct' => 'risk_pct',
			'PM.bonus_type' => 'bonus_type',
			'PM.bonus_pct' => 'bonus_pct',
			'PM.ref_style' => 'ref_style',
		);
		$res = $db->querySelect(
			$columns,
			'trainingslager_belegung AS B INNER JOIN trainingslager AS C ON C.id = B.lager_id LEFT JOIN trainingcamp_preset_meta AS PM ON PM.camp_id = C.id',
			'B.verein_id = %d AND B.datum_start <= %d AND B.datum_ende >= %d',
			array($teamId, $now, $now),
			1
		);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) {
			return null;
		}
		$durationDays = self::durationDaysFromBooking($row);
		$boostPct = self::interpolatePctByDuration($durationDays, 'trainingcamp_training_effect_min_pct', 'trainingcamp_training_effect_max_pct', 30, 50);
		$formPct = self::interpolatePctByDuration($durationDays, 'trainingcamp_form_bonus_min_pct', 'trainingcamp_form_bonus_max_pct', 10, 20);
		$freshLoadPct = self::interpolatePctByDuration($durationDays, 'trainingcamp_freshness_load_min_pct', 'trainingcamp_freshness_load_max_pct', 15, 25);
		$injuryRiskPct = self::interpolatePctByDuration($durationDays, 'trainingcamp_injury_risk_min_pct', 'trainingcamp_injury_risk_max_pct', 10, 15);

		$locationBucket = '';
		$locationBonus = self::locationBonuses('');
		$refStyle = (string) ($row['ref_style'] ?? '');
		if ((int) getConfig('trainingcamp_location_bonus_enabled', 1) === 1) {
			$locationBucket = self::countryToLocationBucket((string) ($row['country'] ?? ''));
			$locationBonus = self::locationBonuses($locationBucket);
			if (isset($row['bonus_type']) && strlen((string) $row['bonus_type'])) {
				$customType = (string) $row['bonus_type'];
				$customPct = (float) ($row['bonus_pct'] ?? 0);
				foreach (array('offense_pct','defense_pct','tactics_pct','fitness_pct','regeneration_pct','youth_pct','form_pct','injury_resist_pct','teamchem_pct','fan_pct','income_pct','technique_pct','mental_pct') as $k) {
					if (!isset($locationBonus[$k])) {
						$locationBonus[$k] = 0;
					}
				}
				if ($customType === 'offense') $locationBonus['offense_pct'] = $customPct;
				if ($customType === 'defense') $locationBonus['defense_pct'] = $customPct;
				if ($customType === 'tactics') $locationBonus['tactics_pct'] = $customPct;
				if ($customType === 'fitness') $locationBonus['fitness_pct'] = $customPct;
				if ($customType === 'regeneration') $locationBonus['regeneration_pct'] = $customPct;
				if ($customType === 'teamchem') $locationBonus['teamchem_pct'] = $customPct;
				if ($customType === 'fan') $locationBonus['fan_pct'] = $customPct;
				if ($customType === 'technique') $locationBonus['technique_pct'] = $customPct;
				if ($customType === 'mental') $locationBonus['mental_pct'] = $customPct;
				if (isset($row['risk_pct'])) {
					$injuryRiskPct += (float) $row['risk_pct'];
				}
			}
		}
		return array(
			'active' => true,
			'camp_name' => (string) ($row['name'] ?? ''),
			'country' => (string) ($row['country'] ?? ''),
			'location_bucket' => $locationBucket,
			'ref_style' => $refStyle,
			'duration_days' => $durationDays,
			'training_boost_pct' => $boostPct,
			'form_bonus_pct' => $formPct,
			'freshness_load_pct' => $freshLoadPct,
			'injury_risk_pct' => $injuryRiskPct,
			'training_multiplier' => 1.0 + ($boostPct / 100.0),
			'freshness_load_multiplier' => 1.0 + ($freshLoadPct / 100.0),
			'injury_risk_add_pct' => $injuryRiskPct,
			'location_bonus' => $locationBonus,
		);
	}



	/** Apply and consume one step of the six-match, linearly decaying season-start preparation. */
	public static function applyPreparationToOfficialMatch(DbConnection $db, $teamId, $matchId, $team) {
		self::ensureSchema($db);
		$teamId = (int) $teamId; $matchId = (int) $matchId;
		if ($teamId < 1 || $matchId < 1 || !is_object($team)) return false;
		$now = (int) getNowAsTimestamp();
		$r = $db->querySelect('*', 'trainingcamp_preparation', 'team_id = %d AND matches_remaining > 0 AND expires_at >= %d', array($teamId, $now), 1);
		$prep = $r->fetch_array(); $r->free();
		if (!$prep) return false;
		$seen = $db->querySelect('match_id', 'trainingcamp_preparation_match', 'team_id = %d AND match_id = %d', array($teamId, $matchId), 1);
		$already = $seen->fetch_array(); $seen->free();
		if ($already) return false;
		$initial = max(1, (int) ($prep['initial_matches'] ?? 6));
		$remaining = max(1, (int) ($prep['matches_remaining'] ?? 1));
		$decay = $remaining / $initial;
		$curve = json_decode((string) ($prep['decay_json'] ?? ''), true);
		$playedIndex = max(0, $initial - $remaining);
		if (is_array($curve) && isset($curve[$playedIndex])) $decay = max(0.0, min(1.0, (float) $curve[$playedIndex] / 100.0));
		$base = ((int) ($prep['chemistry'] ?? 0) + (int) ($prep['confidence'] ?? 0) + (int) ($prep['cohesion'] ?? 0)) * 0.10 * $decay;
		$focus = (string) ($prep['focus_key'] ?? '');
		$off = $base * (in_array($focus, array('offense', 'possession', 'intensity'), true) ? 0.55 : 0.30);
		$def = $base * ($focus === 'defense' ? 0.60 : 0.30);
		$mid = $base * (in_array($focus, array('possession', 'youth', 'athletics'), true) ? 0.55 : 0.40);
		$team->trainingAttackStrengthBonus += $off;
		$team->trainingDefenseStrengthBonus += $def;
		$team->trainingMidStrengthBonus += $mid;
		$team->trainingFreshnessDelta += ((int) ($prep['freshness'] ?? 0)) * 0.35 * $decay;
		$db->queryInsert(array('team_id' => (string) $teamId, 'match_id' => (string) $matchId, 'applied_at' => (string) $now), 'trainingcamp_preparation_match');
		$db->queryUpdate(array('matches_remaining' => (string) max(0, $remaining - 1)), 'trainingcamp_preparation', 'team_id = %d', $teamId);
		return true;
	}

	private static function _getColumns() {
		$columns["id"] = "id";
		$columns["name"] = "name";
		$columns["land"] = "country";
		$columns["logo"] = "logo";
		$columns["preis_spieler_tag"] = "costs";
		$columns["p_staerke"] = "effect_strength";
		$columns["p_technik"] = "effect_strength_technique";
		$columns["p_kondition"] = "effect_strength_stamina";
		$columns["p_frische"] = "effect_strength_freshness";
		$columns["p_zufriedenheit"] = "effect_strength_satisfaction";

		return $columns;
	}

	private static function computeTeamFormAverage($players) {
		$sum = 0.0;
		$count = 0;
		foreach ($players as $p) {
			if (!isset($p['note_last'])) continue;
			$v = (float) $p['note_last'];
			if ($v <= 0.0) continue;
			$sum += $v * 10.0;
			$count++;
		}
		if ($count < 1) return 70.0;
		return max(40.0, min(95.0, $sum / $count));
	}

	private static function computeFriendlyPerformanceByPlayer(DbConnection $db, $teamId, $startTs, $endTs) {
		if ($teamId < 1 || $startTs < 1 || $endTs < $startTs) return array();
		// Include whole end day to avoid "0 rows" due to endTs being midnight.
		$endTs = (int) $endTs + 86399;
		$sql = "SELECT M.id AS match_id, M.datum AS match_date, S.spieler_id, S.note
			FROM spiel_berechnung AS S
			INNER JOIN spiel AS M ON M.id = S.spiel_id
			WHERE S.team_id = " . (int) $teamId . "
				AND M.spieltyp = 'Freundschaft'
				AND M.berechnet = '1'
				AND M.datum BETWEEN " . (int) $startTs . " AND " . (int) $endTs . "
				AND COALESCE(S.minuten_gespielt,0) >= 30
				AND COALESCE(S.note,0) > 0
			ORDER BY M.datum ASC, M.id ASC";
		$res = @$db->connection->query($sql);
		if (!$res) return array();
		$rows = array();
		while ($r = $res->fetch_array()) {
			$rows[] = $r;
		}
		$res->free();
		$out = array();
		$mode = null;
		foreach ($rows as $r) {
			$pid = (int) ($r['spieler_id'] ?? 0);
			if ($pid < 1) continue;
			if (!isset($out[$pid])) {
				$out[$pid] = array('games' => 0, 'total_perf' => 0.0, 'avg_note_acc' => 0.0);
			}
			if ($out[$pid]['games'] >= 5) continue;
			$out[$pid]['games']++;
			$note = (float) ($r['note'] ?? 0.0);
			if ($mode === null) {
				$mode = self::detectGradeMode($note);
			}
			$out[$pid]['total_perf'] += self::gradeToPerfScore($note, (string) $mode);
			$out[$pid]['avg_note_acc'] += $note;
		}
		foreach ($out as $pid => $d) {
			$games = max(1, (int) ($d['games'] ?? 1));
			$out[$pid]['avg_note'] = ((float) ($d['avg_note_acc'] ?? 0.0)) / $games;
			$out[$pid]['grade_mode'] = $mode ? (string) $mode : 'school';
		}
		return $out;
	}

	public static function getFriendlyContextForMatch(WebSoccer $websoccer, DbConnection $db, $homeTeamId, $guestTeamId) {
		$home = self::getActiveCampModifiersForTeam($websoccer, $db, (int) $homeTeamId);
		$guest = self::getActiveCampModifiersForTeam($websoccer, $db, (int) $guestTeamId);
		$mods = is_array($home) ? $home : (is_array($guest) ? $guest : null);
		if (!is_array($mods)) return null;
		return array(
			'country' => (string) ($mods['country'] ?? ''),
			'ref_style' => (string) (($mods['location_bonus']['ref_style'] ?? '') ?: ($mods['ref_style'] ?? '')),
		);
	}

	public static function getCampFriendlyMatchesOverview(DbConnection $db, $teamId, $startTs, $endTs, $limit = 5) {
		$teamId = (int) $teamId;
		$startTs = (int) $startTs;
		$endTs = (int) $endTs + 86399;
		$limit = max(1, min(10, (int) $limit));
		if ($teamId < 1 || $startTs < 1 || $endTs < $startTs) return array();

		$sql = "SELECT M.id, M.datum, M.home_verein, M.gast_verein, M.home_tore, M.gast_tore, H.name AS home_name, G.name AS guest_name
			FROM spiel AS M
			INNER JOIN verein AS H ON H.id = M.home_verein
			INNER JOIN verein AS G ON G.id = M.gast_verein
			WHERE M.spieltyp = 'Freundschaft'
				AND M.berechnet = '1'
				AND M.datum BETWEEN " . $startTs . " AND " . $endTs . "
				AND (M.home_verein = " . $teamId . " OR M.gast_verein = " . $teamId . ")
			ORDER BY M.datum ASC, M.id ASC
			LIMIT " . $limit;
		$res = @$db->connection->query($sql);
		if (!$res) return array();
		$out = array();
		while ($row = $res->fetch_array()) {
			$mid = (int) ($row['id'] ?? 0);
			$avg = 0.0;
			$mode = 'school';
			if ($mid > 0) {
				$ar = $db->querySelect('AVG(note) AS av, MAX(note) AS mx', 'spiel_berechnung', 'spiel_id = %d AND team_id = %d AND minuten_gespielt >= 30 AND note > 0', array($mid, $teamId), 1);
				$av = $ar->fetch_array();
				$ar->free();
				$avg = (float) ($av['av'] ?? 0.0);
				$mx = (float) ($av['mx'] ?? 0.0);
				$mode = self::detectGradeMode($mx);
			}
			$homeId = (int) ($row['home_verein'] ?? 0);
			$guestId = (int) ($row['gast_verein'] ?? 0);
			$isHome = ($homeId === $teamId);
			$opponent = $isHome ? (string) ($row['guest_name'] ?? '') : (string) ($row['home_name'] ?? '');
			$homeGoals = (int) ($row['home_tore'] ?? 0);
			$guestGoals = (int) ($row['gast_tore'] ?? 0);
			$gf = $isHome ? $homeGoals : $guestGoals;
			$ga = $isHome ? $guestGoals : $homeGoals;
			$resLabel = ($gf > $ga) ? 'S' : (($gf < $ga) ? 'N' : 'U');
			$out[] = array(
				'date' => (int) ($row['datum'] ?? 0),
				'opponent' => $opponent,
				'result' => $gf . ':' . $ga . ' (' . $resLabel . ')',
				'avg_rating' => $avg,
				// show a small "strength potential" hint per friendly based on the grade scale
				'potential_delta' => max(0.0, round(self::gradeToPerfScore($avg, $mode) * 0.8, 2)),
			);
		}
		$res->free();
		return $out;
	}

	public static function getCampPlayerForecast(WebSoccer $websoccer, DbConnection $db, $teamId, $startTs, $endTs, $limit = 6) {
		$teamId = (int) $teamId;
		$limit = max(3, min(12, (int) $limit));
		$perf = self::computeFriendlyPerformanceByPlayer($db, $teamId, (int) $startTs, (int) $endTs);
		$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, $teamId);
		if (!count($players)) return array();
		$rows = array();
		foreach ($players as $p) {
			$pid = (int) ($p['id'] ?? 0);
			$d = isset($perf[$pid]) ? $perf[$pid] : array('games' => 0, 'total_perf' => 0.0, 'avg_note' => 0.0);
			$totalPerf = (float) ($d['total_perf'] ?? 0.0);
			$games=(int)($d['games']??0);
			$name = trim((string) (($p['firstname'] ?? '') . ' ' . ($p['lastname'] ?? '')));
			if ($name === '') {
				$name = trim((string) (($p['pseudonym'] ?? '') . ' ' . ($p['name'] ?? '')));
			}
			if ($name === '') {
				$name = 'Spieler #' . $pid;
			}
			$rows[] = array(
				'name' => $name,
				'age' => (int) ($p['age'] ?? 0),
				'potential' => $totalPerf,
				'strength_boost' => 0,
				'prognosis' => $games>0 ? $games.' Testspiel(e) ausgewertet' : 'Noch keine Testspiele',
			);
		}
		usort($rows, function($a, $b) {
			$ap = (float) ($a['potential'] ?? 0);
			$bp = (float) ($b['potential'] ?? 0);
			if ($ap === $bp) return 0;
			return ($ap > $bp) ? -1 : 1;
		});
		return array_slice($rows, 0, $limit);
	}

	/**
	 * Full live development report for the training camp.
	 *
	 * @return array{top6:array<int,array<string,mixed>>,all:array<int,array<string,mixed>>,summary:array<string,mixed>}
	 */
	public static function getCampPlayerDevelopmentReport(WebSoccer $websoccer, DbConnection $db, $teamId, $startTs, $endTs, $mods) {
		$teamId = (int) $teamId;
		$perf = self::computeFriendlyPerformanceByPlayer($db, $teamId, (int) $startTs, (int) $endTs);
		$players = PlayersDataService::getPlayersOfTeamById($websoccer, $db, $teamId);
		if (!count($players)) {
			return array('top6' => array(), 'all' => array(), 'summary' => array());
		}

		$injAdd = is_array($mods) ? (float) ($mods['injury_risk_add_pct'] ?? ($mods['injury_risk_pct'] ?? 0)) : 0.0;
		$trainMult = is_array($mods) ? (float) ($mods['training_multiplier'] ?? 1.0) : 1.0;
		$formPct = is_array($mods) ? (float) ($mods['form_bonus_pct'] ?? 0.0) : 0.0;

		$rows = array();
		foreach ($players as $p) {
			$pid = (int) ($p['id'] ?? 0);
			$d = isset($perf[$pid]) ? $perf[$pid] : array('games' => 0, 'total_perf' => 0.0, 'avg_note' => 0.0, 'grade_mode' => 'school');
			$games = (int) ($d['games'] ?? 0);
			$avg = (float) ($d['avg_note'] ?? 0.0);
			$totalPerf = (float) ($d['total_perf'] ?? 0.0);
			$gradeMode = (string) ($d['grade_mode'] ?? 'school');

			$age = (int) ($p['age'] ?? 0);
			$fresh = (float) ($p['strength_freshness'] ?? 50);
			$mw = (int) ($p['marketvalue'] ?? 0);
			$str = (float) ($p['strength'] ?? 50);

			// Training rating: based on camp multiplier and player's age (youth benefit).
			$youthF = ($age > 0 && $age <= 21) ? 1.25 : (($age <= 24) ? 1.15 : (($age >= 31) ? 0.85 : 1.0));
			$trainingScore = (0.6 * $trainMult + 0.4 * (1.0 + $formPct / 100.0)) * $youthF;
			$trainingScore = max(0.6, min(1.6, $trainingScore));
			$trainLabel = ($trainingScore >= 1.45) ? 'Elite' : (($trainingScore >= 1.30) ? 'Sehr gut' : (($trainingScore >= 1.15) ? 'Gut' : (($trainingScore >= 1.0) ? 'Solide' : 'Schwach')));

			// Match score: use avg rating where available.
			if ($games > 0) {
				if ($gradeMode === 'rating') {
					$matchLabel = ($avg >= 7.8) ? 'Sehr gut' : (($avg >= 7.0) ? 'Gut' : (($avg >= 6.5) ? 'Solide' : 'Schwach'));
				} else {
					// school: lower is better
					$matchLabel = ($avg <= 1.8) ? 'Sehr gut' : (($avg <= 2.5) ? 'Gut' : (($avg <= 3.5) ? 'Solide' : 'Schwach'));
				}
			} else {
				$matchLabel = '—';
			}

            $progressGain=0;
            $prog=(int)($p['matches_injured']??0)>0?'Verletzt':'Spielvorbereitung';
            $progressAttrs=[];

			// Risk from freshness + camp risk add.
			$freshPct = max(0.0, min(100.0, $fresh));
			$riskScore = (100.0 - $freshPct) * 0.6 + max(0.0, $injAdd) * 0.4;
			$risk = ($riskScore >= 55) ? 'Kritisch' : (($riskScore >= 40) ? 'Hoch' : (($riskScore >= 25) ? 'Mittel' : 'Niedrig'));

			$name = trim((string) (($p['pseudonym'] ?? '') !== '' ? ($p['pseudonym'] ?? '') : (($p['firstname'] ?? '') . ' ' . ($p['lastname'] ?? ''))));
			if ($name === '') $name = 'Spieler #' . $pid;

			$rows[] = array(
				'player_id' => $pid,
				'name' => $name,
				'age' => $age,
				'form' => $p['note_last'] ?? null,
				'training_label' => $trainLabel,
				'match_avg' => ($games > 0 ? $avg : 0.0),
				'match_label' => $matchLabel,
				'progress_gain' => $progressGain,
				'progress_attributes' => $progressAttrs,
				'prognosis' => $prog,
				'mw' => $mw,
				'mw_expected' => $mw,
				'freshness_pct' => $freshPct,
				'risk' => $risk,
			);
		}

        usort($rows,static fn($a,$b)=>$a['freshness_pct']<=>$b['freshness_pct']);

		$top6 = array_slice($rows, 0, 6);
		$summary = array(
			'positive' => count(array_filter($rows, function($r) { return (float) ($r['progress_gain'] ?? 0) >= 8.0; })),
			'neutral' => count(array_filter($rows, function($r) { $d = (float) ($r['progress_gain'] ?? 0); return $d >= 3.0 && $d < 8.0; })),
			'none' => count(array_filter($rows, function($r) { return (float) ($r['progress_gain'] ?? 0) < 3.0; })),
		);
		return array('top6' => $top6, 'all' => $rows, 'summary' => $summary);
	}

	/**
	 * Verlauf tab data (daily log, mini curves, incidents, coach summary).
	 *
	 * @return array<string,mixed>
	 */
	public static function getCampTimelineReport(WebSoccer $websoccer, DbConnection $db, $teamId, $bookingInfo, $mods, $devReport) {
		$startTs = (int) ($bookingInfo['date_start'] ?? 0);
		$endTs = (int) ($bookingInfo['date_end'] ?? 0);
		$duration = max(1, (int) floor(($endTs - $startTs) / 86400) + 1);
		$now = (int) getNowAsTimestamp();
		$currentDay = max(1, min($duration, (int) floor(($now - $startTs) / 86400) + 1));

		$friendlyRows = self::getCampFriendlyMatchesOverview($db, (int) $teamId, $startTs, $endTs, 10);
		$dayMap = array();
		for ($d = 1; $d <= $currentDay; $d++) {
			$dayMap[$d] = array(
				'day' => $d,
				'items' => array('Intensive Trainingseinheit absolviert'),
				'form' => max(45, min(100, 70 + (int) round($d * 1.8))),
				'fresh' => max(20, min(100, 95 - (int) round($d * (1.8 + ((float) ($mods['freshness_load_pct'] ?? 15) / 25.0))))),
				'load' => max(10, min(100, 30 + (int) round($d * 5.0))),
				'chem' => max(30, min(100, 60 + (int) round($d * 2.2))),
			);
		}
		foreach ($friendlyRows as $f) {
			$ts = (int) ($f['date'] ?? 0);
			if ($ts < 1) continue;
			$day = max(1, min($currentDay, (int) floor(($ts - $startTs) / 86400) + 1));
			$dayMap[$day]['items'][] = 'Freundschaftsspiel: ' . (string) ($f['result'] ?? '-');
		}

		$topPlayers = array_slice((array) ($devReport['top6'] ?? array()), 0, 3);
		$incidents = array();
		foreach ((array) ($devReport['all'] ?? array()) as $p) {
			$risk = (string) ($p['risk'] ?? '');
			if ($risk === 'Hoch' || $risk === 'Kritisch') {
				$incidents[] = '⚠ ' . (string) ($p['name'] ?? 'Spieler') . ' zeigt erhöhte Belastung (' . $risk . ')';
				if (count($incidents) >= 3) break;
			}
		}
		if (!count($incidents)) {
			$incidents[] = '✔ Keine kritischen Vorfälle bisher.';
		}

        $coach = 'Im Trainingslager stehen Frische, Belastung und die Vorbereitung der nächsten Pflichtspiele im Mittelpunkt.';

		return array(
			'days' => array_values($dayMap),
			'friendlies' => $friendlyRows,
			'top_players' => $topPlayers,
			'incidents' => $incidents,
			'coach_summary' => $coach
		);
	}

}
?>
