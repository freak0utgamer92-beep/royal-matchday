<?php

/**
 * Central protection against selling a player who is currently on loan.
 * The redundant checks are intentional: imported loans may exist either on
 * spieler.lending_owner_id or as an active player_loan_contract.
 */
class PlayerLoanTransferGuardService {
	public static function isActivelyLoaned(DbConnection $db, $playerId) {
		$playerId = (int) $playerId;
		if ($playerId < 1) return false;

		$q = @$db->connection->query("SELECT lending_owner_id FROM spieler WHERE id=" . $playerId . " LIMIT 1");
		$row = $q ? $q->fetch_array() : null;
		if ($q) $q->free();
		if ($row && (int) ($row['lending_owner_id'] ?? 0) > 0) return true;

		$exists = @$db->connection->query("SHOW TABLES LIKE 'player_loan_contract'");
		$hasTable = $exists && $exists->num_rows > 0;
		if ($exists) $exists->free();
		if (!$hasTable) return false;

		$q = @$db->connection->query("SELECT id FROM player_loan_contract WHERE player_id=" . $playerId
			. " AND status='active' LIMIT 1");
		$active = $q && $q->num_rows > 0;
		if ($q) $q->free();
		return $active;
	}

	public static function assertTransferable(DbConnection $db, $playerId) {
		if (self::isActivelyLoaned($db, $playerId)) {
			throw new Exception('Dieser Spieler ist aktuell ausgeliehen und kann während der laufenden Leihe nicht verkauft oder angeboten werden.');
		}
	}

	/** Repair inconsistent market flags/offers left by older code or imports. */
	public static function repairActiveLoans(DbConnection $db) {
		$loanCondition = "COALESCE(lending_owner_id,0)>0";
		@$db->connection->query("UPDATE spieler SET transfermarkt='0',transfer_start=0,transfer_ende=0 WHERE " . $loanCondition);
		@$db->connection->query("DELETE A FROM transfer_angebot A INNER JOIN spieler P ON P.id=A.spieler_id WHERE COALESCE(P.lending_owner_id,0)>0");
		@$db->connection->query("UPDATE transfer_offer O INNER JOIN spieler P ON P.id=O.player_id"
			. " SET O.rejected_date=IF(O.rejected_date=0," . (int) getNowAsTimestamp() . ",O.rejected_date)"
			. " WHERE O.rejected_date=0 AND COALESCE(P.lending_owner_id,0)>0");
	}
}

?>
