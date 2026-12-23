<?php

/** Sichere Notverkaeufe von Kaderspielern an die Systembank. */
class PlayerBankSaleService {
	const TABLE = 'player_bank_sale';
	const REBUY_DAYS = 30;

	public static function payoutRate($age) {
		$age = (int) $age;
		if ($age <= 21) return 5000;
		if ($age <= 24) return 4500;
		if ($age <= 27) return 4000;
		if ($age <= 29) return 3500;
		if ($age === 30) return 3000;
		if ($age === 31) return 2750;
		if ($age === 32) return 2500;
		if ($age === 33) return 2250;
		if ($age === 34) return 2000;
		return 1500;
	}

	public static function payout($marketValue, $age) {
		return (int) floor(max(0, (int) $marketValue) * self::payoutRate($age) / 10000);
	}

	public static function schemaAvailable(DbConnection $db) {
		$r = @$db->connection->query("SHOW TABLES LIKE '" . self::TABLE . "'");
		$ok = $r && (int) $r->num_rows > 0;
		if ($r) $r->free();
		return $ok;
	}

	public static function getEligiblePlayers(WebSoccer $websoccer, DbConnection $db, $userClubId) {
		$ids = class_exists('ReserveTeamsDataService')
			? ReserveTeamsDataService::getAllowedClubIdsForUser($db, (int) $userClubId)
			: array((int) $userClubId);
		$ids = array_values(array_filter(array_map('intval', $ids)));
		if (!count($ids)) return array();
		$age = getConfig('players_aging') == 'birthday' ? 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())' : 'P.age';
		$sql = "SELECT P.id,P.verein_id,P.vorname,P.nachname,P.kunstname,P.picture,P.position,P.position_main,P.position_second,P.position_third,P.w_staerke AS strength,P.marktwert AS marketvalue,P.transfermarkt,P.vertrag_spiele," . $age . " AS age,V.name AS squad_name,IFNULL(V.is_reserve,0) AS is_reserve FROM spieler P INNER JOIN verein V ON V.id=P.verein_id WHERE P.status='1' AND P.verein_id IN (" . implode(',', $ids) . ") ORDER BY V.is_reserve ASC,P.position ASC,P.nachname ASC";
		$r = $db->executeQuery($sql);
		$out = array();
		while ($p = $r->fetch_array()) {
			$p['name'] = strlen(trim((string) $p['kunstname'])) ? $p['kunstname'] : trim($p['vorname'] . ' ' . $p['nachname']);
			$p['rate_bp'] = self::payoutRate($p['age']);
			$p['rate_percent'] = $p['rate_bp'] / 100;
			$p['payout'] = self::payout($p['marketvalue'], $p['age']);
			$p['blocked_reason'] = self::blockedReason($db, $p);
			$p['eligible'] = $p['blocked_reason'] === '';
			$out[] = $p;
		}
		$r->free();
		return $out;
	}

	public static function getHistory(DbConnection $db, $clubId, $limit = 50) {
		if (!self::schemaAvailable($db)) return array();
		$r = $db->querySelect('*', self::TABLE, 'club_id = %d ORDER BY sold_at DESC,id DESC', (int) $clubId, (int) $limit);
		$out = array();
		while ($row = $r->fetch_array()) $out[] = $row;
		$r->free();
		return $out;
	}

	public static function sell(WebSoccer $websoccer, DbConnection $db, $userClubId, $playerId) {
		if (!self::schemaAvailable($db)) throw new Exception('Die Bank-Migration wurde noch nicht ausgeführt.');
		$financeClubId = class_exists('ReserveTeamsDataService') ? ReserveTeamsDataService::getFinanceClubIdForUser($db, $userClubId) : (int) $userClubId;
		$conn = $db->connection;
		$conn->begin_transaction();
		try {
			$ageExpr = getConfig('players_aging') == 'birthday' ? 'TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE())' : 'P.age';
			$sql = "SELECT P.*," . $ageExpr . " AS calculated_age FROM spieler P WHERE P.id=" . (int) $playerId . " FOR UPDATE";
			$r = $db->executeQuery($sql); $p = $r->fetch_array(); $r->free();
			if (!$p || (string) $p['status'] !== '1') throw new Exception('Spieler wurde nicht gefunden oder ist nicht mehr aktiv.');
			if (class_exists('ReserveTeamsDataService') && !ReserveTeamsDataService::isClubInUserStructure($db, $userClubId, (int) $p['verein_id'])) throw new Exception('Dieser Spieler gehört nicht zu deinem Verein.');
			if (!class_exists('ReserveTeamsDataService') && (int) $p['verein_id'] !== (int) $userClubId) throw new Exception('Dieser Spieler gehört nicht zu deinem Verein.');
			if (class_exists('PlayerLoanTransferGuardService')) PlayerLoanTransferGuardService::assertTransferable($db, (int)$p['id']);
			$p['age'] = (int) $p['calculated_age'];
			$reason = self::blockedReason($db, $p);
			if ($reason !== '') throw new Exception($reason);
			$name = strlen(trim((string) $p['kunstname'])) ? $p['kunstname'] : trim($p['vorname'] . ' ' . $p['nachname']);
			$rate = self::payoutRate($p['age']);
			$amount = self::payout($p['marktwert'], $p['age']);
			if ($amount < 1) throw new Exception('Für diesen Spieler kann keine Bankauszahlung berechnet werden.');
			$db->queryInsert(array('player_id'=>(int)$p['id'],'club_id'=>$financeClubId,'source_squad_id'=>(int)$p['verein_id'],'player_name'=>$name,'player_age'=>(int)$p['age'],'player_position'=>(string)($p['position_main'] ?: $p['position']),'market_value'=>(int)$p['marktwert'],'rate_basis_points'=>$rate,'payout_amount'=>$amount,'sold_at'=>getNowAsTimestamp(),'rebuy_blocked_until'=>getNowAsTimestamp()+self::REBUY_DAYS*86400), self::TABLE);
			$db->executeQuery("UPDATE spieler SET verein_id=NULL,vertrag_spiele=0,transfermarkt=0,transfer_start=0,transfer_ende=0 WHERE id=".(int)$p['id'].' AND verein_id='.(int)$p['verein_id']);
			if ((int)$db->connection->affected_rows !== 1) throw new Exception('Der Spieler konnte nicht aus dem Kader gelöst werden.');
			BankAccountDataService::creditAmount($websoccer, $db, $financeClubId, $amount, 'player_bank_sale_subject', 'Transferbank', (int)$p['id']);
			self::upsertScoutingPool($db, $p, $name);
			$conn->commit();
			return array('name'=>$name,'amount'=>$amount);
		} catch (Throwable $e) {
			$conn->rollback();
			throw $e;
		}
	}

	public static function assertRebuyAllowed(DbConnection $db, $clubId, $playerId) {
		if (!self::schemaAvailable($db)) return;
		$r = $db->querySelect('rebuy_blocked_until', self::TABLE, 'club_id = %d AND player_id = %d ORDER BY id DESC', array((int)$clubId,(int)$playerId), 1);
		$row = $r->fetch_array(); $r->free();
		if ($row && (int)$row['rebuy_blocked_until'] > getNowAsTimestamp()) throw new Exception('Dieser Spieler wurde von deinem Verein an die Bank verkauft und kann 30 Tage lang nicht zurückverpflichtet werden.');
	}

	private static function blockedReason(DbConnection $db, array $p) {
		if ((int)($p['transfermarkt'] ?? 0) === 1) return 'Spieler steht bereits auf der Transferliste.';
		if ((int)($p['vertrag_spiele'] ?? 0) < 1) return 'Spieler besitzt keinen laufenden Vertrag.';
		$minSize = max(0, (int)getConfig('transfermarket_min_teamsize'));
		if ($minSize > 0 && (int)($p['verein_id'] ?? 0) > 0) {
			$countResult = $db->querySelect('COUNT(*) AS c', 'spieler', "verein_id = %d AND status = '1'", (int)$p['verein_id'], 1);
			$countRow = $countResult->fetch_array(); $countResult->free();
			if ((int)($countRow['c'] ?? 0) <= $minSize) return 'Die Mindestkadergröße darf nicht unterschritten werden.';
		}
		$r = @$db->connection->query('SELECT id FROM transfer_offer WHERE player_id='.(int)$p['id']." AND rejected_date=0 AND (expires_at=0 OR expires_at>".getNowAsTimestamp().') LIMIT 1');
		if ($r) { $blocked = $r->num_rows > 0; $r->free(); if ($blocked) return 'Für den Spieler läuft bereits ein Transferangebot.'; }
		$r = @$db->connection->query('SELECT id FROM transfer_angebot WHERE spieler_id='.(int)$p['id'].' LIMIT 1');
		if ($r) { $blocked = $r->num_rows > 0; $r->free(); if ($blocked) return 'Für den Spieler liegt bereits ein Gebot vor.'; }
		return '';
	}

	private static function upsertScoutingPool(DbConnection $db, array $p, $name) {
		if (!class_exists('ScoutingPoolDataService')) return;
		$r = @$db->connection->query("SHOW COLUMNS FROM scouting_pool_players LIKE 'websoccer_player_id'");
		if (!$r || !$r->num_rows) { if ($r) $r->free(); return; } $r->free();
		$existing = $db->querySelect('id', 'scouting_pool_players', 'websoccer_player_id = %d', (int)$p['id'], 1);
		$row = $existing->fetch_array(); $existing->free();
		$data = array('source_id'=>0,'name'=>$name,'age'=>(int)$p['age'],'position'=>(string)($p['position_main'] ?: $p['position']),'position_main'=>(string)($p['position_main'] ?: $p['position']),'nationality'=>(string)($p['nation'] ?? ''),'external_club_name'=>'Vertragslos','market_value'=>(int)$p['marktwert'],'strength'=>(int)$p['w_staerke'],'potential'=>(int)($p['potenzial'] ?? $p['w_staerke']),'pool_type'=>'free_agent','status'=>'pool_player','description'=>'Vertragslos nach Verkauf an die Transferbank');
		$id = ScoutingPoolDataService::savePlayer($db, $data, $row ? (int)$row['id'] : 0);
		$db->queryUpdate(array('websoccer_player_id'=>(int)$p['id']), 'scouting_pool_players', 'id = %d', $id);
	}
}
