<?php
/**
 * Phase 3: Minimaler Assistent für inaktive User-Vereine (kein voller KI-Übernahme).
 */
class AiTransferAssistantService {

	/**
	 * @return array{teams:int,contracts:int,bids:int}
	 */
	public static function processInactiveUserTeams(WebSoccer $websoccer, DbConnection $db) {
		$out = array('teams' => 0, 'contracts' => 0, 'bids' => 0);
		if (!AiTransferConfigService::assistantEnabled()) {
			return $out;
		}
		$days = AiTransferConfigService::assistantInactiveDays();
		$cutoff = getNowAsTimestamp() - ($days * 86400);
		$limit = AiTransferConfigService::assistantTeamsPerRun();
		$sql = 'SELECT V.id AS club_id, V.user_id, U.lastonline, U.lastaction'
			. ' FROM verein AS V INNER JOIN user AS U ON U.id = V.user_id'
			. " WHERE V.status = '1' AND V.nationalteam != '1' AND V.user_id > 0"
			. ' AND U.lastonline < ' . (int) $cutoff
			. ' ORDER BY U.lastonline ASC LIMIT ' . $limit;
		$q = @$db->connection->query($sql);
		if (!$q) {
			return $out;
		}
		while ($row = $q->fetch_array()) {
			$clubId = (int) ($row['club_id'] ?? 0);
			if ($clubId < 1) {
				continue;
			}
			if (AiTransferClubGuard::isAiControlledClub($db, $clubId, $websoccer)) {
				continue;
			}
			$out['teams']++;
			$out['contracts'] += self::_extendExpiringContracts($db, $clubId);
			$out['bids'] += self::_maybeBidFreeAgent($websoccer, $db, $clubId);
		}
		$q->free();
		return $out;
	}

	private static function _extendExpiringContracts(DbConnection $db, $clubId) {
		$n = 0;
		$now = getNowAsTimestamp();
		$q = @$db->connection->query(
			'SELECT id, vertrag_spiele FROM spieler'
			. " WHERE status = '1' AND verein_id = " . (int) $clubId
			. ' AND vertrag_spiele <= 3 AND vertrag_spiele > 0 LIMIT 3'
		);
		if (!$q) {
			return 0;
		}
		while ($row = $q->fetch_array()) {
			$pid = (int) ($row['id'] ?? 0);
			if ($pid < 1) {
				continue;
			}
			$db->queryUpdate(array(
				'vertrag_spiele' => (string) max(4, (int) ($row['vertrag_spiele'] ?? 0) + 2),
			), 'spieler', 'id = %d AND verein_id = %d', array($pid, (int) $clubId));
			$n++;
		}
		$q->free();
		if ($n > 0) {
			$db->queryInsert(array(
				'club_id' => (string) (int) $clubId,
				'player_id' => '0',
				'action' => 'assistant_contracts',
				'detail' => 'extended=' . $n,
				'amount' => '0',
				'created_at' => (string) $now,
			), 'ai_transfer_activity');
		}
		return $n;
	}

	private static function _maybeBidFreeAgent(WebSoccer $websoccer, DbConnection $db, $clubId) {
		if (!getConfig('transfermarket_enabled')) {
			return 0;
		}
		$analysis = AiTransferSquadAnalysisService::analyzeClub($db, $clubId);
		if ((int) ($analysis['squad_count'] ?? 0) >= AiTransferConfigService::minSquadSize()) {
			return 0;
		}
		$now = getNowAsTimestamp();
		$q = @$db->connection->query(
			"SELECT id, marktwert, w_staerke, vertrag_gehalt, vertrag_spiele, vertrag_torpraemie, transfer_start, transfer_ende, transfer_mindestgebot"
			. " FROM spieler WHERE status = '1' AND transfermarkt = '1' AND (verein_id = 0 OR verein_id IS NULL)"
			. ' AND transfer_ende > ' . (int) $now
			. ' ORDER BY w_staerke DESC LIMIT 5'
		);
		if (!$q) {
			return 0;
		}
		$row = $q->fetch_array();
		$q->free();
		if (!$row) {
			return 0;
		}
		$team = TeamsDataService::getTeamSummaryById($websoccer, $db, $clubId);
		if (!$team || (int) ($team['team_budget'] ?? 0) < 50000) {
			return 0;
		}
		$profile = array('philosophy' => 'balanced', 'risk_level' => 'cautious', 'personality' => 'default');
		if (class_exists('AiTransferMarketService')) {
			// reuse internal bid via reflection-free duplicate minimal insert
			$playerId = (int) ($row['id'] ?? 0);
			$mv = (int) ($row['marktwert'] ?? 0);
			$amount = max((int) ($row['transfer_mindestgebot'] ?? 0) + 1, (int) round($mv * 0.5));
			if ($amount >= (int) $team['team_budget']) {
				return 0;
			}
			$db->queryInsert(array(
				'spieler_id' => (string) $playerId,
				'user_id' => (string) (int) ($team['user_id'] ?? 0),
				'datum' => (string) $now,
				'abloese' => (string) $amount,
				'handgeld' => '0',
				'vertrag_spiele' => (string) max(2, (int) ($row['vertrag_spiele'] ?? 2)),
				'vertrag_gehalt' => (string) max(1000, (int) ($row['vertrag_gehalt'] ?? 1000)),
				'vertrag_torpraemie' => (string) max(0, (int) ($row['vertrag_torpraemie'] ?? 0)),
				'verein_id' => (string) (int) $clubId,
				'ishighest' => '1',
				'installment_seasons' => '1',
				'loan_enabled' => '0',
			), 'transfer_angebot');
			$db->queryInsert(array(
				'club_id' => (string) (int) $clubId,
				'player_id' => (string) $playerId,
				'action' => 'assistant_bid',
				'detail' => 'inactive_user',
				'amount' => (string) $amount,
				'created_at' => (string) $now,
			), 'ai_transfer_activity');
			return 1;
		}
		return 0;
	}
}
