<?php
/******************************************************
 * Protokolliert schiedsrichterrelevante Ticker-Szenen (VAR, Abseits, Karten, Elfmeter …).
 ******************************************************/

class RefereeDecisionLogService {

	public static function ensureSchema(DbConnection $db) {

		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (!$db || !$db->connection) {
			return;
		}
		@$db->connection->query("CREATE TABLE IF NOT EXISTS `referee_decision_log` (
			`id` int(10) NOT NULL AUTO_INCREMENT,
			`spiel_id` int(10) NOT NULL,
			`referee_id` int(10) NOT NULL,
			`minute` smallint(5) NOT NULL DEFAULT 0,
			`ticker_key` varchar(191) NOT NULL DEFAULT '',
			`category` varchar(24) NOT NULL DEFAULT 'other',
			`outcome` varchar(16) NOT NULL DEFAULT 'correct',
			`created_at` int(10) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_rdl_match` (`spiel_id`),
			KEY `idx_rdl_ref` (`referee_id`),
			KEY `idx_rdl_cat` (`category`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8");
		@$db->connection->query("ALTER TABLE `referee_decision_log` MODIFY COLUMN `ticker_key` VARCHAR(191) NOT NULL DEFAULT ''");
	}

	/**
	 * @return string|null Kategorie oder null = nicht loggen
	 */
	public static function classifyTickerKey($messageType) {
		$t = (string) $messageType;
		if (!strlen($t)) {
			return null;
		}
		$u = $t;
		if (stripos($u, 'VAR') !== FALSE || stripos($u, 'Torlinientechnik') !== FALSE) {
			return 'var';
		}
		if (stripos($u, 'Abseits') !== FALSE) {
			return 'offside';
		}
		if (stripos($u, 'Elfmeter') !== FALSE || stripos($u, 'Strafsto') !== FALSE) {
			return 'penalty';
		}
		if (stripos($u, 'Karte') !== FALSE) {
			return 'card';
		}
		return null;
	}

	/**
	 * @param array<string,mixed>|null $refereeRow Zeile aus referee oder null
	 * @return string correct|wrong|contentious
	 */
	public static function rollOutcome($category, $refereeRow) {
		$eq = 50;
		$var = 50;
		if (is_array($refereeRow)) {
			$eq = max(0, min(100, (int) (isset($refereeRow['attr_entscheidungsqualitaet']) ? $refereeRow['attr_entscheidungsqualitaet'] : 50)));
			$var = max(0, min(100, (int) (isset($refereeRow['attr_var_kompetenz']) ? $refereeRow['attr_var_kompetenz'] : 50)));
		}
		$pWrong = 0.05 + (100 - $eq) / 450.0;
		if ($category === 'var') {
			$pWrong += (100 - $var) / 350.0;
		} elseif ($category === 'offside') {
			$pWrong += (100 - $eq) / 500.0;
		} elseif ($category === 'penalty') {
			$pWrong += (100 - $eq) / 400.0;
		} elseif ($category === 'card') {
			$pWrong += (100 - $eq) / 550.0;
		}
		$pWrong = max(0.02, min(0.42, $pWrong));
		$r = lcg_value();
		if ($r < $pWrong) {
			return 'wrong';
		}
		if ($r < $pWrong + 0.1) {
			return 'contentious';
		}
		return 'correct';
	}

	public static function logTickerEvent(DbConnection $db, SimulationMatch $match, $messageType) {
		if (!class_exists('RefereeDataService') || !RefereeDataService::isEnabled()) {
			return;
		}
		self::ensureSchema($db);
		$cat = self::classifyTickerKey($messageType);
		if ($cat === null) {
			return;
		}
		$result = $db->querySelect('referee_id', 'spiel', 'id = %d', $match->id);
		$sp = $result->fetch_array();
		$result->free();
		$rid = isset($sp['referee_id']) ? (int) $sp['referee_id'] : 0;
		if ($rid < 1) {
			return;
		}
		$ref = RefereeDataService::getRowById($db, $rid);
		if (!$ref || empty($ref['active'])) {
			return;
		}
		$until = isset($ref['suspended_until']) ? (int) $ref['suspended_until'] : 0;
		if ($until > getNowAsTimestamp()) {
			return;
		}
		$outcome = self::rollOutcome($cat, $ref);
		$db->queryInsert(array(
			'spiel_id' => $match->id,
			'referee_id' => $rid,
			'minute' => max(0, (int) $match->minute),
			'ticker_key' => substr((string) $messageType, 0, 191),
			'category' => $cat,
			'outcome' => $outcome,
			'created_at' => getNowAsTimestamp(),
		), 'referee_decision_log');
	}

	public static function countWrongForMatch(DbConnection $db, $matchId) {
		if (!$db->connection) {
			return 0;
		}
		self::ensureSchema($db);
		$q = 'SELECT COUNT(*) AS c FROM referee_decision_log WHERE spiel_id = ' . (int) $matchId . " AND outcome = 'wrong'";
		$r = @$db->connection->query($q);
		if (!$r || !($row = $r->fetch_array())) {
			if ($r) {
				$r->free();
			}
			return 0;
		}
		$c = (int) $row['c'];
		$r->free();
		return $c;
	}

	/**
	 * Aggregierte Fehlentscheidungen für einen Schiri in einer Saison (Liga-Kontext).
	 *
	 * @return array{wrong:int,var_wrong:int,var_total:int,offside_wrong:int}
	 */
	public static function aggregateForRefereeSeason(DbConnection $db, $refereeId, $saisonId, $ligaId) {
		self::ensureSchema($db);
		$out = array('wrong' => 0, 'var_wrong' => 0, 'var_total' => 0, 'offside_wrong' => 0);
		$rid = (int) $refereeId;
		$sid = (int) $saisonId;
		$lid = (int) $ligaId;
		if ($rid < 1 || $sid < 1) {
			return $out;
		}
		$sql = 'SELECT L.category, L.outcome, COUNT(*) AS c FROM referee_decision_log L
			INNER JOIN spiel M ON M.id = L.spiel_id
			WHERE L.referee_id = ' . $rid . ' AND M.saison_id = ' . $sid;
		if ($lid > 0) {
			$sql .= ' AND M.liga_id = ' . $lid;
		}
		$sql .= ' GROUP BY L.category, L.outcome';
		$r = @$db->connection->query($sql);
		if (!$r) {
			return $out;
		}
		while ($row = $r->fetch_array()) {
			$c = (int) $row['c'];
			if ($row['outcome'] === 'wrong') {
				$out['wrong'] += $c;
			}
			if ($row['category'] === 'var') {
				$out['var_total'] += $c;
				if ($row['outcome'] === 'wrong') {
					$out['var_wrong'] += $c;
				}
			}
			if ($row['category'] === 'offside' && $row['outcome'] === 'wrong') {
				$out['offside_wrong'] += $c;
			}
		}
		$r->free();
		return $out;
	}
}
