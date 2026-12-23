<?php
/**
 * Read-only economy report for balancing and finance diagnostics.
 */
class EconomyReportModel {
	public function getReport() {
		$db = DbConnection::getInstance();
		$overview = $this->one($db, "SELECT
			COUNT(*) AS clubs,
			COALESCE(SUM(finanz_budget),0) AS money_supply,
			COALESCE(AVG(finanz_budget),0) AS average_budget,
			SUM(CASE WHEN finanz_budget < 0 THEN 1 ELSE 0 END) AS clubs_negative
			FROM verein WHERE status = 1");
		$since = getNowAsTimestamp() - (30 * 86400);
		$cashflow = $this->one($db, "SELECT
			COALESCE(SUM(CASE WHEN betrag > 0 THEN betrag ELSE 0 END),0) AS income,
			COALESCE(ABS(SUM(CASE WHEN betrag < 0 THEN betrag ELSE 0 END)),0) AS expense,
			COALESCE(SUM(betrag),0) AS net
			FROM konto WHERE datum >= " . (int) $since);

		$systems = array();
		if ($this->hasColumn($db, 'konto', 'finance_source_system')) {
			$res = $db->connection->query("SELECT
				COALESCE(NULLIF(finance_source_system,''),'Bestand/Legacy') AS source_system,
				COUNT(*) AS bookings,
				COALESCE(SUM(CASE WHEN betrag > 0 THEN betrag ELSE 0 END),0) AS income,
				COALESCE(ABS(SUM(CASE WHEN betrag < 0 THEN betrag ELSE 0 END)),0) AS expense,
				COALESCE(SUM(betrag),0) AS net
				FROM konto
				WHERE datum >= " . (int) $since . "
				GROUP BY COALESCE(NULLIF(finance_source_system,''),'Bestand/Legacy')
				ORDER BY ABS(net) DESC");
			if ($res) {
				while ($row = $res->fetch_assoc()) $systems[] = $row;
				$res->free();
			}
		}

		$seasons = array();
		if ($this->hasColumn($db, 'konto', 'finance_season_id')) {
			$res = $db->connection->query("SELECT K.finance_season_id, COALESCE(S.name, CONCAT('#',K.finance_season_id)) AS season_name,
				COUNT(*) AS bookings,
				COALESCE(SUM(CASE WHEN K.betrag > 0 THEN K.betrag ELSE 0 END),0) AS income,
				COALESCE(ABS(SUM(CASE WHEN K.betrag < 0 THEN K.betrag ELSE 0 END)),0) AS expense,
				COALESCE(SUM(K.betrag),0) AS net
				FROM konto K LEFT JOIN saison S ON S.id=K.finance_season_id
				WHERE IFNULL(K.finance_season_id,0)>0
				GROUP BY K.finance_season_id,S.name ORDER BY K.finance_season_id DESC LIMIT 30");
			if ($res) {
				while ($row = $res->fetch_assoc()) $seasons[] = $row;
				$res->free();
			}
		}

		$transfer = $this->transferInflation($db);
		return array('overview' => $overview, 'cashflow' => $cashflow, 'systems' => $systems, 'seasons' => $seasons, 'transfer' => $transfer);
	}

	private function transferInflation(DbConnection $db) {
		$now = getNowAsTimestamp();
		$current = $this->one($db, "SELECT COALESCE(AVG(ABS(directtransfer_amount)),0) AS average_fee, COUNT(*) AS transfers
			FROM transfer WHERE datum >= " . (int) ($now - 90 * 86400) . " AND directtransfer_amount > 0");
		$previous = $this->one($db, "SELECT COALESCE(AVG(ABS(directtransfer_amount)),0) AS average_fee, COUNT(*) AS transfers
			FROM transfer WHERE datum >= " . (int) ($now - 180 * 86400) . " AND datum < " . (int) ($now - 90 * 86400) . " AND directtransfer_amount > 0");
		$before = (float) ($previous['average_fee'] ?? 0);
		$change = $before > 0 ? ((((float) ($current['average_fee'] ?? 0) - $before) / $before) * 100) : 0;
		return array('current' => $current, 'previous' => $previous, 'change_percent' => $change);
	}

	private function one(DbConnection $db, $sql) {
		$res = $db->connection->query($sql);
		$row = $res ? $res->fetch_assoc() : array();
		if ($res) $res->free();
		return $row ?: array();
	}

	private function hasColumn(DbConnection $db, $table, $column) {
		$res = @$db->connection->query("SHOW COLUMNS FROM `" . $table . "` LIKE '" . $column . "'");
		$exists = $res && (int) $res->num_rows > 0;
		if ($res) $res->free();
		return $exists;
	}
}
?>
