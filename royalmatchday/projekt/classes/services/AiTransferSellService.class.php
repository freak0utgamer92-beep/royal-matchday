<?php
/**
 * KI-Verkaufslogik: Listen setzen, Verkaufsprioritäten nach Philosophie/Persönlichkeit.
 */
class AiTransferSellService {

	/**
	 * @return array{listed:int,skipped:int}
	 */
	public static function processSellDecisions(WebSoccer $websoccer, DbConnection $db, $clubId, array $profile) {
		$out = array('listed' => 0, 'skipped' => 0);
		if (!getConfig('transfermarket_enabled')) {
			return $out;
		}
		$clubId = (int) $clubId;
		$analysis = AiTransferSquadAnalysisService::analyzeClub($db, $clubId);
		$minKeep = AiTransferConfigService::minSquadSize();
		$squadCount = (int) ($analysis['squad_count'] ?? 0);
		if ($squadCount <= $minKeep) {
			return $out;
		}
		$maxList = self::_maxListingsPerRun($profile);
		$listed = 0;
		$candidates = self::_loadSellCandidates($db, $clubId);
		usort($candidates, function ($a, $b) use ($profile) {
			return self::_sellPriorityScore($b, $profile) - self::_sellPriorityScore($a, $profile);
		});
		foreach ($candidates as $row) {
			if ($listed >= $maxList) {
				break;
			}
			if ($squadCount - $listed <= $minKeep) {
				break;
			}
			if (!self::_shouldListPlayer($db, $clubId, $row, $profile, $analysis)) {
				$out['skipped']++;
				continue;
			}
			if (self::_listPlayerOnMarket($websoccer, $db, $clubId, $row, $profile)) {
				$listed++;
				$squadCount--;
			}
		}
		$out['listed'] = $listed;
		return $out;
	}

	private static function _maxListingsPerRun(array $profile) {
		$p = (string) ($profile['personality'] ?? 'default');
		if ($p === 'frugal') {
			return 2;
		}
		if ($p === 'panic_buyer') {
			return 0;
		}
		return 1;
	}

	/**
	 * @return array<int,array<string,mixed>>
	 */
	private static function _loadSellCandidates(DbConnection $db, $clubId) {
		$rows = array();
		if (class_exists('LeagueVisibilityService') && LeagueVisibilityService::isHiddenClub($db, (int) $clubId)) {
			return $rows;
		}
		$q = @$db->connection->query(
			'SELECT id, marktwert, w_staerke, age, position_main, position_second, position_third, vertrag_gehalt, vertrag_spiele, unsellable, transfermarkt'
			. " FROM spieler WHERE status = '1' AND verein_id = " . (int) $clubId
			. " AND transfermarkt != '1' AND COALESCE(lending_owner_id,0)=0"
		);
		if (!$q) {
			return $rows;
		}
		while ($row = $q->fetch_array()) {
			$rows[] = $row;
		}
		$q->free();
		return $rows;
	}

	/**
	 * Höher = eher verkaufen.
	 */
	private static function _sellPriorityScore(array $row, array $profile) {
		$st = (int) ($row['w_staerke'] ?? 0);
		$age = (int) ($row['age'] ?? 0);
		$mv = (int) ($row['marktwert'] ?? 0);
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		$personality = (string) ($profile['personality'] ?? 'default');
		$score = max(0, 80 - $st) + max(0, $age - 27) * 3;
		if ($philosophy === 'budget' && $mv > 2000000) {
			$score += 25;
		}
		if ($philosophy === 'talent' && $age <= 22 && $st >= 62) {
			$score -= 40;
		}
		if ($philosophy === 'stars' && $st >= 78) {
			$score -= 30;
		}
		if ($personality === 'frugal' && $mv > 1000000) {
			$score += 15;
		}
		if ($personality === 'star_hunter' && $age >= 30) {
			$score += 20;
		}
		if ($personality === 'club_romantic') {
			$score -= 15;
		}
		return $score;
	}

	/**
	 * @param array{needs:array,squad_count:int} $analysis
	 */
	private static function _shouldListPlayer(DbConnection $db, $clubId, array $row, array $profile, array $analysis) {
		if ((string) ($row['unsellable'] ?? '0') === '1') {
			return false;
		}
		$pid = (int) ($row['id'] ?? 0);
		if ($pid < 1) {
			return false;
		}
		if (class_exists('PlayerTransferLockService')
			&& PlayerTransferLockService::isLocked($db, $pid)) {
			return false;
		}
		if ((string) ($profile['personality'] ?? '') === 'panic_buyer') {
			return false;
		}
		// Ein unbelegter Verein darf seine sportliche Identität nicht durch
		// automatische Listings verlieren. Direkte Extremangebote werden in
		// der Verhandlung separat geprüft.
		if (!class_exists('AiTransferCoreSquadService')) {
			$corePath = dirname(__FILE__) . '/AiTransferCoreSquadService.class.php';
			if (is_file($corePath)) require_once $corePath;
		}
		if (class_exists('AiTransferCoreSquadService')
			&& !AiTransferCoreSquadService::mayAutoList($db, $clubId, $row)) {
			return false;
		}
		$grp = AiTransferSquadAnalysisService::positionGroupForMain((string) ($row['position_main'] ?? ''));
		$counts = self::_positionCounts($db, $clubId);
		$targets = self::_positionTargets();
		if ($grp !== '' && ($counts[$grp] ?? 0) <= ($targets[$grp] ?? 2)) {
			return false;
		}
		$captainId = self::_captainId($db, $clubId);
		if ($captainId === $pid) {
			return false;
		}
		if (self::_saleStatus($db, $clubId, $row, $profile, $counts) === 'unantastbar') {
			return false;
		}
		$priority = self::_sellPriorityScore($row, $profile);
		$threshold = 25;
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		if ($philosophy === 'budget') {
			$threshold = 15;
		}
		if ($philosophy === 'stars') {
			$threshold = 40;
		}
		if ((string) ($profile['risk_level'] ?? '') === 'cautious') {
			$threshold += 10;
		}
		foreach ($analysis['needs'] as $need) {
			if ((string) ($need['reason'] ?? '') === 'squad_too_small') {
				return false;
			}
			if ((string) ($need['group'] ?? $need['position_group'] ?? '') === $grp
				&& (int) ($need['priority_score'] ?? 0) >= 50) {
				return false;
			}
		}
		return $priority >= $threshold;
	}

	private static function _saleStatus(DbConnection $db, $clubId, array $row, array $profile, array $counts) {
		$grp = AiTransferSquadAnalysisService::positionGroupForMain((string) ($row['position_main'] ?? ''));
		$targets = self::_positionTargets();
		if ($grp !== '' && ($counts[$grp] ?? 0) <= ($targets[$grp] ?? 2)) {
			return 'unantastbar';
		}
		$strength = (int) ($row['w_staerke'] ?? 0);
		$age = (int) ($row['age'] ?? 25);
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		if ($philosophy === 'talent' && $age <= AiTransferConfigService::protectedTalentAge() && $strength >= 62) {
			return 'unantastbar';
		}
		if ($philosophy === 'stars' && $strength >= AiTransferConfigService::protectedStarStrength()) {
			return 'unantastbar';
		}
		if ((int) ($row['vertrag_spiele'] ?? 3) <= 1) {
			return 'auslaufender_vertrag';
		}
		if ($strength >= AiTransferConfigService::protectedStarStrength()) {
			return 'stammspieler';
		}
		if ($age <= 21) {
			return 'leihbar';
		}
		return self::_sellPriorityScore($row, $profile) >= 45 ? 'transferbereit' : 'rotationsspieler';
	}

	/**
	 * @return array<string,int>
	 */
	private static function _positionCounts(DbConnection $db, $clubId) {
		$counts = array('T' => 0.0, 'IV' => 0.0, 'AV' => 0.0, 'DM' => 0.0, 'ZM' => 0.0, 'OM' => 0.0, 'FL' => 0.0, 'STU' => 0.0);
		$q = @$db->connection->query(
			"SELECT position_main, position_second, position_third FROM spieler WHERE status = '1' AND verein_id = " . (int) $clubId
		);
		if ($q) {
			while ($row = $q->fetch_array()) {
				$positions = array(
					array((string) ($row['position_main'] ?? ''), 1.0),
					array((string) ($row['position_second'] ?? ''), 0.55),
					array((string) ($row['position_third'] ?? ''), 0.35),
				);
				foreach ($positions as $position) {
					$g = AiTransferSquadAnalysisService::positionGroupForMain($position[0]);
					if ($g !== '' && isset($counts[$g])) {
						$counts[$g] += $position[1];
					}
				}
			}
			$q->free();
		}
		return $counts;
	}

	private static function _positionTargets() {
		return array('T' => 2, 'IV' => 4, 'AV' => 4, 'DM' => 2, 'ZM' => 3, 'OM' => 2, 'FL' => 4, 'STU' => 3);
	}

	private static function _captainId(DbConnection $db, $clubId) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `verein` LIKE 'captain_id'");
		if (!$res || $res->num_rows < 1) {
			if ($res) {
				$res->free();
			}
			return 0;
		}
		$res->free();
		$r = $db->querySelect('captain_id', 'verein', 'id = %d', (int) $clubId, 1);
		$row = $r ? $r->fetch_array() : null;
		if ($r) {
			$r->free();
		}
		return (int) ($row['captain_id'] ?? 0);
	}

	private static function _listPlayerOnMarket(WebSoccer $websoccer, DbConnection $db, $clubId, array $row, array $profile) {
		$now = getNowAsTimestamp();
		$mv = max(0, (int) ($row['marktwert'] ?? 0));
		$minPct = (int) getConfig('ai_transfer_list_min_bid_pct', 50);
		$philosophy = (string) ($profile['philosophy'] ?? 'balanced');
		if ($philosophy === 'stars' && $mv > 0) {
			$minPct = max($minPct, 70);
		}
		$minBid = max(1000, (int) round($mv * ($minPct / 100)));
		$db->queryUpdate(array(
			'transfermarkt' => '1',
			'transfer_start' => (string) $now,
			'transfer_ende' => (string) ($now + 86400 * (int) getConfig('transfermarket_duration_days', 7)),
			'transfer_mindestgebot' => (string) $minBid,
		), 'spieler', 'id = %d AND verein_id = %d', array((int) $row['id'], (int) $clubId));
		$db->queryInsert(array(
			'club_id' => (string) (int) $clubId,
			'player_id' => (string) (int) $row['id'],
			'action' => 'list_for_sale',
			'detail' => (string) (self::_saleStatus($db, $clubId, $row, $profile, self::_positionCounts($db, $clubId))
				. ';' . (($profile['philosophy'] ?? '') . '/' . ($profile['personality'] ?? ''))),
			'amount' => (string) $mv,
			'created_at' => (string) $now,
		), 'ai_transfer_activity');
		if (class_exists('AiTransferRumorService')) {
			AiTransferRumorService::maybePublishForAction($websoccer, $db, (int) $clubId, (int) $row['id'], 'list_for_sale', $mv);
		}
		if (class_exists('AiTransferChainService')) {
			AiTransferChainService::startChain($websoccer, $db, (int) $clubId, (int) $row['id'], $profile, 'listed_for_sale', $row);
		}
		return true;
	}
}
