<?php

/**
 * Model for license fees overview in admin panel.
 */
class LicenseFeesOverviewModel {

	/**
	 * Get duplicate fees within the same season. Fees from different seasons
	 * are regular recurring costs and must never be treated as duplicates.
	 */
	public function getTeamsWithMultipleLicenseFees() {
		$db = DbConnection::getInstance();
		if (!$this->isLedgerReady($db)) {
			return array();
		}

		// Find all teams with multiple tax_annual_subject transactions
		$query = "
			SELECT 
				k.verein_id,
				v.name AS team_name,
				l.name AS league_name,
				k.finance_season_id,
				IFNULL(s.name, '') AS season_name,
				COUNT(k.id) AS fee_count,
				SUM(ABS(k.betrag)) AS total_amount,
				MIN(k.datum) AS first_payment_date,
				MAX(k.datum) AS last_payment_date
			FROM konto k
			INNER JOIN verein v ON v.id = k.verein_id
			INNER JOIN liga l ON l.id = v.liga_id
			LEFT JOIN saison s ON s.id = k.finance_season_id
			WHERE k.verwendung = 'tax_annual_subject'
			  AND IFNULL(k.finance_season_id, 0) > 0
			  AND NOT EXISTS (
			  	SELECT 1 FROM konto r
			  	WHERE r.finance_idempotency_key = CONCAT('license-fee-refund:', k.id)
			  )
			GROUP BY k.verein_id, k.finance_season_id
			HAVING COUNT(k.id) > 1
			ORDER BY v.name ASC
		";

		$result = $db->executeQuery($query);
		$teams = array();
		while ($row = $result->fetch_array()) {
			$teams[] = $row;
		}
		$result->free();

		return $teams;
	}

	/**
	 * Refund all duplicate license fees for a specific team.
	 * Keeps the oldest (first) payment and refunds all extras.
	 */
	public function refundLicenseFee($teamId, $seasonId, $amount = 0) {
		$db = DbConnection::getInstance();
		$websoccer = WebSoccer::getInstance();

		// Get all tax_annual_subject transactions for this team, ordered by date
		$transactionsRes = $db->querySelect(
			'id, betrag, datum', 
			'konto', 
			"verein_id = %d AND finance_season_id = %d AND verwendung = 'tax_annual_subject' ORDER BY datum ASC, id ASC",
			array((int) $teamId, (int) $seasonId),
			100
		);
		$transactions = array();
		while ($row = $transactionsRes->fetch_array()) {
			$transactions[] = $row;
		}
		$transactionsRes->free();

		if (count($transactions) <= 1) {
			throw new Exception('No extra fees to refund.');
		}

		// Sort chronologically (oldest first)
		usort($transactions, function($a, $b) {
			return ((int) $a['datum']) <=> ((int) $b['datum']);
		});

		// Keep the first (oldest), refund all others
		$created = 0;
		foreach (array_slice($transactions, 1) as $trans) {
			$feeAmount = abs((int) $trans['betrag']);
			if ($feeAmount < 1) continue;
			if (BankAccountDataService::bookCredit($websoccer, $db, (int) $teamId, $feeAmount, 'license_fee_refund_subject', 'Admin', array(
				'source_system' => 'federation_license',
				'reference_type' => 'duplicate_license_fee',
				'reference_id' => (int) $trans['id'],
				'season_id' => (int) $seasonId,
				'idempotency_key' => 'license-fee-refund:' . (int) $trans['id'],
				'force' => true,
			))) {
				$created++;
			}
		}
		if ($created < 1) {
			throw new Exception('Keine offene doppelte Gebühr gefunden.');
		}
		return $created;
	}

	/**
	 * Refund all currently detected duplicate license fees.
	 *
	 * This deliberately ignores legacy fees without season assignment. Those
	 * entries are not necessarily duplicates and must stay a manual admin
	 * decision until a season was assigned or the single entry is refunded.
	 */
	public function refundAllDuplicateLicenseFees() {
		$teams = $this->getTeamsWithMultipleLicenseFees();
		$refunded = 0;
		$groups = 0;
		$errors = array();
		foreach ($teams as $team) {
			try {
				$count = $this->refundLicenseFee((int) $team['verein_id'], (int) $team['finance_season_id']);
				$refunded += (int) $count;
				$groups++;
			} catch (Throwable $e) {
				$label = (string) ($team['team_name'] ?? ('Verein #' . (int) $team['verein_id']));
				$errors[] = $label . ': ' . $e->getMessage();
			}
		}
		return array(
			'groups' => $groups,
			'refunded' => $refunded,
			'errors' => $errors,
		);
	}

	public function isLedgerReady(?DbConnection $db = null) {
		$db = $db ?: DbConnection::getInstance();
		$result = @$db->connection->query("SHOW COLUMNS FROM `konto` LIKE 'finance_season_id'");
		$ready = $result && (int) $result->num_rows > 0;
		if ($result) $result->free();
		return $ready;
	}

	public function getLegacyFees() {
		$db = DbConnection::getInstance();
		if (!$this->isLedgerReady($db)) return array();
		$sql = "SELECT K.id,K.verein_id,K.betrag,K.datum,V.name AS team_name,V.liga_id,L.name AS league_name
			FROM konto K
			INNER JOIN verein V ON V.id=K.verein_id
			LEFT JOIN liga L ON L.id=V.liga_id
			WHERE K.verwendung='tax_annual_subject' AND IFNULL(K.finance_season_id,0)=0
			AND NOT EXISTS (SELECT 1 FROM konto R WHERE R.finance_idempotency_key=CONCAT('legacy-license-refund:',K.id))
			ORDER BY K.datum DESC,K.id DESC LIMIT 250";
		$res = $db->executeQuery($sql);
		$rows = array();
		while ($row = $res->fetch_array()) $rows[] = $row;
		$res->free();
		return $rows;
	}

	public function getSeasonsForLeague($leagueId) {
		$db = DbConnection::getInstance();
		return $db->queryCachedSelect('id,name,beendet', 'saison', 'liga_id=%d ORDER BY id DESC', (int) $leagueId);
	}

	public function assignLegacyFee($transactionId, $seasonId) {
		$db = DbConnection::getInstance();
		$res = $db->querySelect('K.id,K.verein_id,S.id AS season_id', 'konto K INNER JOIN verein V ON V.id=K.verein_id INNER JOIN saison S ON S.id=%d AND S.liga_id=V.liga_id', "K.id=%d AND K.verwendung='tax_annual_subject' AND IFNULL(K.finance_season_id,0)=0", array((int) $seasonId, (int) $transactionId), 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) throw new RuntimeException('Legacy-Buchung oder passende Saison nicht gefunden.');
		$db->queryUpdate(array(
			'finance_source_system' => 'federation_license',
			'finance_reference_type' => 'league',
			'finance_season_id' => (int) $seasonId,
		), 'konto', 'id=%d', (int) $transactionId);
	}

	public function refundLegacyFee($transactionId) {
		$db = DbConnection::getInstance();
		$res = $db->querySelect('id,verein_id,betrag', 'konto', "id=%d AND verwendung='tax_annual_subject' AND IFNULL(finance_season_id,0)=0", (int) $transactionId, 1);
		$row = $res->fetch_array();
		$res->free();
		if (!$row) throw new RuntimeException('Legacy-Buchung nicht gefunden.');
		$created = BankAccountDataService::bookCredit(WebSoccer::getInstance(), $db, (int) $row['verein_id'], abs((int) $row['betrag']), 'license_fee_refund_subject', 'Admin', array(
			'source_system' => 'federation_license',
			'reference_type' => 'legacy_license_fee',
			'reference_id' => (int) $row['id'],
			'idempotency_key' => 'legacy-license-refund:' . (int) $row['id'],
			'force' => true,
		));
		if (!$created) throw new RuntimeException('Diese Buchung wurde bereits erstattet.');
	}
}
