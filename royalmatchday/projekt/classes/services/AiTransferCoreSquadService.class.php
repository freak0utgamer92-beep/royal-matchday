<?php
/**
 * Protects the sporting identity of unassigned AI clubs.
 *
 * A static strength limit alone is not enough: a club can otherwise sell its
 * whole starting eleven just below that threshold.  This service establishes
 * a small, position-aware core from the actual current squad.
 */
class AiTransferCoreSquadService {

	public static function getPlayerStatus(DbConnection $db, $clubId, array $player) {
		$clubId = (int) $clubId;
		$playerId = (int) ($player['id'] ?? 0);
		if ($clubId < 1 || $playerId < 1) {
			return array('rank' => 999, 'tier' => 'normal', 'protected' => false, 'auto_list_allowed' => true, 'minimum_offer_pct' => 0);
		}
		$players = self::_loadSquad($db, $clubId);
		if (!$players) {
			return array('rank' => 999, 'tier' => 'normal', 'protected' => false, 'auto_list_allowed' => true, 'minimum_offer_pct' => 0);
		}
		$captainId = self::_captainId($db, $clubId);
		$groupCounts = self::_groupCounts($players);
		foreach ($players as &$row) {
			$row['_core_score'] = self::_importanceScore($row, $captainId, $groupCounts);
		}
		unset($row);
		usort($players, function ($left, $right) {
			$cmp = (int) ($right['_core_score'] ?? 0) <=> (int) ($left['_core_score'] ?? 0);
			if ($cmp !== 0) return $cmp;
			return (int) ($left['id'] ?? 0) <=> (int) ($right['id'] ?? 0);
		});

		$rank = 999;
		foreach ($players as $index => $row) {
			if ((int) ($row['id'] ?? 0) === $playerId) {
				$rank = $index + 1;
				break;
			}
		}
		$coreSize = self::_cfg('ai_transfer_core_squad_size', 15, 11, 22);
		$untouchable = min($coreSize, self::_cfg('ai_transfer_core_untouchable_count', 3, 0, 5));
		if ($rank <= $untouchable) {
			return array('rank' => $rank, 'tier' => 'core_top', 'protected' => true, 'auto_list_allowed' => false, 'minimum_offer_pct' => 0);
		}
		if ($rank <= min(11, $coreSize)) {
			return array('rank' => $rank, 'tier' => 'core_starting', 'protected' => true, 'auto_list_allowed' => false, 'minimum_offer_pct' => self::_cfg('ai_transfer_core_starting_min_offer_pct', 185, 150, 250));
		}
		if ($rank <= $coreSize) {
			return array('rank' => $rank, 'tier' => 'core_extended', 'protected' => true, 'auto_list_allowed' => false, 'minimum_offer_pct' => self::_cfg('ai_transfer_core_extended_min_offer_pct', 155, 125, 220));
		}
		return array('rank' => $rank, 'tier' => 'normal', 'protected' => false, 'auto_list_allowed' => true, 'minimum_offer_pct' => 0);
	}

	public static function mayAutoList(DbConnection $db, $clubId, array $player) {
		return !empty(self::getPlayerStatus($db, $clubId, $player)['auto_list_allowed']);
	}

	/** Prevent a vacant AI club from selling its whole core in one season. */
	public static function mayAcceptCoreSale(DbConnection $db, $clubId, array $status) {
		if (empty($status['protected']) || (string) ($status['tier'] ?? '') === 'core_top') {
			return empty($status['protected']);
		}
		$limit = self::_cfg('ai_transfer_core_sales_max_per_season', 2, 0, 5);
		if ($limit < 1) return false;
		$from = self::_seasonStart($db);
		$q = @$db->connection->query(
			"SELECT COUNT(*) AS c FROM `ai_transfer_activity` WHERE club_id = " . (int) $clubId
			. " AND action = 'core_sale_reserved' AND created_at >= " . (int) $from
		);
		$row = $q ? $q->fetch_array() : null;
		if ($q) $q->free();
		return (int) ($row['c'] ?? 0) < $limit;
	}

	public static function reserveCoreSale(DbConnection $db, $clubId, $playerId, array $status, $amount) {
		if (empty($status['protected'])) return;
		$db->queryInsert(array(
			'club_id' => (string) (int) $clubId,
			'player_id' => (string) (int) $playerId,
			'action' => 'core_sale_reserved',
			'detail' => substr((string) ($status['tier'] ?? 'core') . ';rank=' . (int) ($status['rank'] ?? 0), 0, 255),
			'amount' => (string) (int) $amount,
			'created_at' => (string) getNowAsTimestamp(),
		), 'ai_transfer_activity');
	}

	private static function _loadSquad(DbConnection $db, $clubId) {
		$rows = array();
		$q = @$db->connection->query(
			"SELECT id,w_staerke,marktwert,age,position_main,position_second,position_third,vertrag_spiele"
			. " FROM spieler WHERE status = '1' AND verein_id = " . (int) $clubId
		);
		if (!$q) return $rows;
		while ($row = $q->fetch_array()) $rows[] = $row;
		$q->free();
		return $rows;
	}

	private static function _importanceScore(array $player, $captainId, array $groupCounts) {
		$strength = max(0, (int) ($player['w_staerke'] ?? 0));
		$marketValue = max(0, (int) ($player['marktwert'] ?? 0));
		$age = (int) ($player['age'] ?? 25);
		$score = $strength * 2;
		if ($marketValue > 0) $score += min(28, (int) round(log10($marketValue + 1) * 4));
		if ($age >= 20 && $age <= 29) $score += 8;
		elseif ($age <= 21) $score += 11;
		elseif ($age >= 33) $score -= min(12, ($age - 32) * 3);
		if ((int) ($player['id'] ?? 0) === (int) $captainId) $score += 30;
		$group = class_exists('AiTransferSquadAnalysisService')
			? AiTransferSquadAnalysisService::positionGroupForMain((string) ($player['position_main'] ?? '')) : '';
		$target = array('T' => 2, 'IV' => 4, 'AV' => 4, 'DM' => 2, 'ZM' => 3, 'OM' => 2, 'FL' => 4, 'STU' => 3);
		if ($group !== '' && isset($target[$group]) && ($groupCounts[$group] ?? 0) <= $target[$group]) $score += 12;
		if ((int) ($player['vertrag_spiele'] ?? 3) <= 1) $score -= 5;
		return $score;
	}

	private static function _groupCounts(array $players) {
		$counts = array();
		foreach ($players as $player) {
			$group = class_exists('AiTransferSquadAnalysisService')
				? AiTransferSquadAnalysisService::positionGroupForMain((string) ($player['position_main'] ?? '')) : '';
			if ($group !== '') $counts[$group] = (int) ($counts[$group] ?? 0) + 1;
		}
		return $counts;
	}

	private static function _captainId(DbConnection $db, $clubId) {
		$check = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'captain_id'");
		if (!$check || $check->num_rows < 1) { if ($check) $check->free(); return 0; }
		$check->free();
		$r = $db->querySelect('captain_id', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) $r->free();
		return (int) ($row['captain_id'] ?? 0);
	}

	private static function _seasonStart(DbConnection $db) {
		$q = @$db->connection->query(
			"SELECT start_date FROM `season_cycle` WHERE start_date > 0"
			. " AND (status <> 'completed' OR completed_at = 0) ORDER BY start_date DESC,id DESC LIMIT 1"
		);
		$row = $q ? $q->fetch_array() : null;
		if ($q) $q->free();
		return max(0, (int) ($row['start_date'] ?? 0));
	}

	private static function _cfg($key, $default, $min, $max) {
		return max((int) $min, min((int) $max, (int) getConfig($key, $default)));
	}
}
?>
