<?php
/**
 * Transferketten: Nach Verkauf/Listung startet gezielte Ersatz-Suche (Ziel + höhere Gebote + Gerücht).
 */
class AiTransferChainService {

	const REASON = 'chain_replacement';

	/**
	 * @param array<string,mixed>|null $playerRow spieler row (vor Abgang)
	 * @return bool
	 */
	public static function startChain(WebSoccer $websoccer, DbConnection $db, $clubId, $playerId, array $profile, $trigger = 'sale', $playerRow = null) {
		if (!self::isEnabled()) {
			return false;
		}
		AiTransferSchemaService::ensureSchema($db);
		$clubId = (int) $clubId;
		$playerId = (int) $playerId;
		if ($clubId < 1 || $playerId < 1) {
			return false;
		}
		if ($playerRow === null) {
			$r = $db->querySelect(
				'id,verein_id,marktwert,w_staerke,age,position_main,transfermarkt',
				'spieler',
				'id = %d',
				$playerId,
				1
			);
			$playerRow = $r ? $r->fetch_array() : null;
			if ($r) {
				$r->free();
			}
		}
		if (!$playerRow) {
			return false;
		}
		$vereinId = (int) ($playerRow['verein_id'] ?? 0);
		if ($vereinId > 0 && $vereinId !== $clubId && (string) $trigger !== 'incoming_sale') {
			return false;
		}
		$grp = AiTransferSquadAnalysisService::positionGroupForMain((string) ($playerRow['position_main'] ?? ''));
		if ($grp === '') {
			return false;
		}
		$now = getNowAsTimestamp();
		$maxClub = max(1, (int) getConfig('ai_transfer_chain_max_active_club', 2));
		$maxPosition = max(1, (int) getConfig('ai_transfer_chain_max_active_position', 1));
		$countSql = "SELECT COUNT(*) AS total,SUM(position_need='" . $db->connection->real_escape_string($grp) . "') AS same_position"
			. " FROM ai_transfer_targets WHERE club_id=" . $clubId . " AND status='open' AND reason='" . self::REASON . "'"
			. " AND player_id!=" . $playerId
			. " AND (expires_at=0 OR expires_at>" . (int) $now . ")";
		$countResult = @$db->connection->query($countSql);
		$countRow = $countResult ? $countResult->fetch_array() : null;
		if ($countResult) $countResult->free();
		if ((int) ($countRow['total'] ?? 0) >= $maxClub || (int) ($countRow['same_position'] ?? 0) >= $maxPosition) {
			$db->queryInsert(array('club_id' => (string) $clubId, 'player_id' => (string) $playerId,
				'action' => 'chain_limited', 'detail' => 'position=' . $grp . '|club=' . (int) ($countRow['total'] ?? 0)
					. '/' . $maxClub . '|position_count=' . (int) ($countRow['same_position'] ?? 0) . '/' . $maxPosition,
				'amount' => '0', 'created_at' => (string) $now), 'ai_transfer_activity');
			return false;
		}
		$strength = (int) ($playerRow['w_staerke'] ?? 0);
		$mv = (int) ($playerRow['marktwert'] ?? 0);
		$isStar = ($strength >= 75 || $mv >= 8000000);
		$minStrength = max(50, $strength - ($isStar ? 3 : 8));
		$priority = $isStar ? 1 : 2;
		if ((string) ($profile['personality'] ?? '') === 'panic_buyer') {
			$priority = 1;
			$minStrength = max($minStrength, $strength - 2);
		}
		$ttl = self::chainTtlSeconds();
		$priorityScore = self::_priorityScoreForChain($trigger, $strength, $mv, $profile);
		$existing = $db->querySelect('id', 'ai_transfer_targets',
			"club_id = %d AND status = 'open' AND reason = '%s' AND player_id = %d",
			array($clubId, self::REASON, $playerId),
			1);
		$exRow = $existing ? $existing->fetch_array() : null;
		if ($existing) {
			$existing->free();
		}
		$payload = array(
			'position_need' => $grp,
			'priority' => (string) $priority,
			'transfer_score' => (string) $minStrength,
			'status' => 'open',
			'expires_at' => (string) ($now + $ttl),
			'updated_at' => (string) $now,
		);
		$isNew = !$exRow;
		if ($exRow) {
			$db->queryUpdate($payload, 'ai_transfer_targets', 'id = %d', (int) ($exRow['id'] ?? 0));
		} else {
			$db->queryInsert(array_merge(array(
				'club_id' => (string) $clubId,
				'player_id' => (string) $playerId,
				'reason' => self::REASON,
				'created_at' => (string) $now,
			), $payload), 'ai_transfer_targets');
		}
		$logAction = $isNew ? 'chain_started' : 'chain_renewed';
		if ((string) $trigger === 'list_sale_completed') {
			$logAction = 'chain_sale_completed';
		}
		$db->queryInsert(array(
			'club_id' => (string) $clubId,
			'player_id' => (string) $playerId,
			'action' => $logAction,
			'detail' => substr((string) $trigger . '|' . $grp . '|min_st=' . $minStrength . '|priority=' . $priorityScore . '|ttl=' . $ttl, 0, 255),
			'amount' => (string) $mv,
			'created_at' => (string) $now,
		), 'ai_transfer_activity');
		if ($isNew && class_exists('AiTransferRumorService')) {
			AiTransferRumorService::maybePublishForAction($websoccer, $db, $clubId, $playerId, 'chain_replacement', $mv);
		} elseif ((string) $trigger === 'list_sale_completed' && class_exists('AiTransferRumorService')) {
			AiTransferRumorService::maybePublishForAction($websoccer, $db, $clubId, $playerId, 'chain_sale_completed', $mv);
		}
		return true;
	}

	/**
	 * Offene Ketten-Ziele als priorisierte Bedarfe (vor normaler Analyse).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public static function getActiveChainNeeds(DbConnection $db, $clubId) {
		if (!self::isEnabled()) {
			return array();
		}
		$clubId = (int) $clubId;
		$now = getNowAsTimestamp();
		self::_expireChains($db, $clubId, $now);
		$needs = array();
		$q = @$db->connection->query(
			'SELECT * FROM `ai_transfer_targets`'
			. ' WHERE club_id = ' . $clubId
			. " AND status = 'open' AND reason = '" . self::REASON . "'"
			. ' AND (expires_at = 0 OR expires_at > ' . (int) $now . ')'
			. ' ORDER BY priority ASC, id ASC LIMIT 5'
		);
		if (!$q) {
			return $needs;
		}
		while ($row = $q->fetch_array()) {
			if (self::_shouldCancelChain($db, $clubId, $row)) {
				self::_closeChainTarget($db, (int) ($row['id'] ?? 0), 'cancelled');
				continue;
			}
			if (self::_isChainSatisfied($db, $clubId, $row, (int) ($row['player_id'] ?? 0))) {
				self::_closeChainTarget($db, (int) ($row['id'] ?? 0), 'filled');
				continue;
			}
			$grp = (string) ($row['position_need'] ?? '');
			$needs[] = array(
				'group' => $grp,
				'priority' => (int) ($row['priority'] ?? 1),
				'priority_score' => self::_priorityScoreFromTarget($row),
				'reason' => self::REASON,
				'chain' => true,
				'chain_target_id' => (int) ($row['id'] ?? 0),
				'chain_player_id' => (int) ($row['player_id'] ?? 0),
				'min_strength' => (int) ($row['transfer_score'] ?? 55),
			);
		}
		$q->free();
		return $needs;
	}

	/**
	 * Ketten-Bedarfe zuerst, dann normale Analyse (ohne doppelte Position).
	 *
	 * @param array<int,array<string,mixed>> $analysisNeeds
	 * @param array<int,array<string,mixed>> $chainNeeds
	 * @return array<int,array<string,mixed>>
	 */
	public static function mergePrioritizedNeeds(array $analysisNeeds, array $chainNeeds) {
		$out = $chainNeeds;
		$groups = array();
		foreach ($chainNeeds as $n) {
			$groups[(string) ($n['group'] ?? '')] = true;
		}
		foreach ($analysisNeeds as $n) {
			$g = (string) ($n['group'] ?? '');
			if ($g !== '' && isset($groups[$g])) {
				continue;
			}
			$out[] = $n;
		}
		usort($out, function ($a, $b) {
			$pa = (int) ($a['priority'] ?? 9);
			$pb = (int) ($b['priority'] ?? 9);
			if ($pa !== $pb) {
				return $pa - $pb;
			}
			$ca = !empty($a['chain']) ? 0 : 1;
			$cb = !empty($b['chain']) ? 0 : 1;
			return $ca - $cb;
		});
		return $out;
	}

	public static function bidBoostPctForNeed(array $need) {
		if (empty($need['chain'])) {
			return 0;
		}
		return self::chainBidBoostPct();
	}

	/**
	 * Nach erfolgreichem Kauf/Gebot: Kette schließen wenn Position bedient.
	 */
	public static function onReplacementAcquired(DbConnection $db, $clubId, array $need, $acquiredPlayerId = 0) {
		if (empty($need['chain']) || (int) ($need['chain_target_id'] ?? 0) < 1) {
			return;
		}
		$clubId = (int) $clubId;
		$targetId = (int) $need['chain_target_id'];
		$grp = (string) ($need['group'] ?? '');
		$minSt = (int) ($need['min_strength'] ?? 55);
		$ok = false;
		if ((int) $acquiredPlayerId > 0) {
			$r = $db->querySelect('w_staerke,position_main', 'spieler', 'id = %d AND verein_id = %d', array((int) $acquiredPlayerId, $clubId), 1);
			$p = $r ? $r->fetch_array() : null;
			if ($r) {
				$r->free();
			}
			if ($p && AiTransferSquadAnalysisService::positionGroupForMain((string) ($p['position_main'] ?? '')) === $grp) {
				$ok = ((int) ($p['w_staerke'] ?? 0)) >= $minSt - 5;
			}
		}
		if (!$ok) {
			$ok = self::_positionHasMinStrength($db, $clubId, $grp, $minSt, (int) ($need['chain_player_id'] ?? 0));
		}
		if ($ok) {
			self::_closeChainTarget($db, $targetId, 'filled');
			$db->queryInsert(array(
				'club_id' => (string) $clubId,
				'player_id' => (string) (int) ($need['chain_player_id'] ?? 0),
				'action' => 'chain_filled',
				'detail' => 'target=' . $targetId . '|new=' . (int) $acquiredPlayerId,
				'amount' => '0',
				'created_at' => (string) getNowAsTimestamp(),
			), 'ai_transfer_activity');
		}
	}

	public static function isEnabled() {
		return AiTransferConfigService::isEnabled()
			&& (int) getConfig('ai_transfer_chain_enabled', 1) === 1;
	}

	public static function chainTtlSeconds() {
		return max(86400, min(86400 * 21, (int) getConfig('ai_transfer_chain_ttl_hours', 120) * 3600));
	}

	public static function chainBidBoostPct() {
		return max(0, min(25, (int) getConfig('ai_transfer_chain_bid_boost_pct', 12)));
	}

	private static function _expireChains(DbConnection $db, $clubId, $now) {
		@$db->connection->query(
			"UPDATE `ai_transfer_targets` SET status = 'expired', updated_at = " . (int) $now
			. " WHERE club_id = " . (int) $clubId . " AND status = 'open'"
			. " AND reason = '" . self::REASON . "' AND expires_at > 0 AND expires_at <= " . (int) $now
		);
	}

	private static function _priorityScoreForChain($trigger, $strength, $marketValue, array $profile) {
		$score = 68;
		if ((int) $strength >= AiTransferConfigService::protectedStarStrength() || (int) $marketValue >= 8000000) {
			$score += 14;
		}
		$trigger = (string) $trigger;
		if ($trigger === 'incoming_sale' || $trigger === 'list_sale_completed') {
			$score += 10;
		} elseif ($trigger === 'long_injury' || $trigger === 'retirement') {
			$score += 8;
		} elseif ($trigger === 'loan_out') {
			$score += 4;
		}
		if ((string) ($profile['personality'] ?? '') === 'panic_buyer') {
			$score += 8;
		}
		if ((string) ($profile['risk_level'] ?? '') === 'cautious') {
			$score -= 5;
		}
		return max(0, min(100, $score));
	}

	private static function _priorityScoreFromTarget(array $targetRow) {
		$priority = (int) ($targetRow['priority'] ?? 2);
		$minSt = (int) ($targetRow['transfer_score'] ?? 55);
		$score = $priority <= 1 ? 82 : 68;
		if ($minSt >= 70) {
			$score += 8;
		}
		return max(0, min(100, $score));
	}

	/**
	 * @param array<string,mixed> $targetRow ai_transfer_targets
	 */
	private static function _shouldCancelChain(DbConnection $db, $clubId, array $targetRow) {
		$soldId = (int) ($targetRow['player_id'] ?? 0);
		if ($soldId < 1) {
			return false;
		}
		$r = $db->querySelect('verein_id,transfermarkt,status', 'spieler', 'id = %d', $soldId, 1);
		$p = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		if (!$p || (string) ($p['status'] ?? '0') !== '1') {
			return false;
		}
		if ((int) ($p['verein_id'] ?? 0) === (int) $clubId && (string) ($p['transfermarkt'] ?? '0') !== '1') {
			return true;
		}
		return false;
	}

	/**
	 * @param array<string,mixed> $targetRow
	 */
	private static function _isChainSatisfied(DbConnection $db, $clubId, array $targetRow, $excludePlayerId = 0) {
		$grp = (string) ($targetRow['position_need'] ?? '');
		$minSt = (int) ($targetRow['transfer_score'] ?? 55);
		return self::_positionHasMinStrength($db, (int) $clubId, $grp, $minSt, (int) $excludePlayerId);
	}

	private static function _positionHasMinStrength(DbConnection $db, $clubId, $grp, $minSt, $excludePlayerId = 0) {
		$positions = AiTransferSquadAnalysisService::mainPositionsForGroup($grp);
		if (!count($positions)) {
			return false;
		}
		$posIn = array();
		foreach ($positions as $p) {
			$p = strtoupper(preg_replace('/[^A-Z]/', '', (string) $p));
			if ($p !== '') {
				$posIn[] = "'" . $p . "'";
			}
		}
		if (!count($posIn)) {
			return false;
		}
		$sql = 'SELECT MAX(w_staerke) AS mx FROM spieler'
			. " WHERE status = '1' AND verein_id = " . (int) $clubId
			. ' AND position_main IN (' . implode(',', $posIn) . ')';
		if ((int) $excludePlayerId > 0) {
			$sql .= ' AND id != ' . (int) $excludePlayerId;
		}
		$q = @$db->connection->query($sql);
		if (!$q) {
			return false;
		}
		$row = $q->fetch_array();
		$q->free();
		return (int) ($row['mx'] ?? 0) >= (int) $minSt;
	}

	private static function _closeChainTarget(DbConnection $db, $targetId, $status) {
		$targetId = (int) $targetId;
		if ($targetId < 1) {
			return;
		}
		$db->queryUpdate(array(
			'status' => substr((string) $status, 0, 16),
			'updated_at' => (string) getNowAsTimestamp(),
		), 'ai_transfer_targets', 'id = %d', $targetId);
	}
}
