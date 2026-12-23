<?php

/**
 * After manual edits of rows in Admin » Spielertransfers, keep Spieler / Leihvertrag konsistent.
 * Primär: Leih-Kennzeichen im Transfer-Log auf „nein“ → aktiven Advanced-Leihvertrag schließen
 * und lending_owner_id am Spieler zurücksetzen, wenn Käufer=aktueller Verein und Verleiher=Seller.
 */
class TransferAdminReconcileService {

	/**
	 * @param DbConnection $db
	 * @param int $transferId
	 * @param array<string,string> $submittedColumns nur Felder aus dem Admin-Formular
	 * @param array<string,mixed>|null $oldRow vor Update geladen (kann null sein)
	 */
	public static function reconcileAfterSave(DbConnection $db, $transferId, array $submittedColumns, $oldRow) {
		$transferId = (int) $transferId;
		if ($transferId < 1) {
			return;
		}
		$res = $db->querySelect('*', 'transfer', 'id = %d', $transferId, 1);
		$row = $res ? $res->fetch_array(MYSQLI_ASSOC) : null;
		if ($res) {
			$res->free();
		}
		if (!$row || !is_array($row)) {
			return;
		}

		$playerId = (int) ($row['spieler_id'] ?? 0);
		$seller = (int) ($row['seller_club_id'] ?? 0);
		$buyer = (int) ($row['buyer_club_id'] ?? 0);
		if ($playerId < 1 || $seller < 1 || $buyer < 1) {
			return;
		}

		$isLoan = ((string) ($row['directtransfer_is_loan'] ?? '0') === '1');

		if ($isLoan) {
			return;
		}

		$cRes = $db->querySelect(
			'id',
			'player_loan_contract',
			'player_id = %d AND lender_team_id = %d AND borrower_team_id = %d AND status = \'active\'',
			array($playerId, $seller, $buyer)
		);
		if ($cRes) {
			while ($c = $cRes->fetch_array()) {
				$cid = (int) $c['id'];
				if ($cid > 0) {
					$db->queryUpdate(
						array(
							'status' => 'cancelled_admin',
							'resolved_ts' => (string) getNowAsTimestamp(),
						),
						'player_loan_contract',
						'id = %d',
						$cid
					);
				}
			}
			$cRes->free();
		}

		$pRes = $db->querySelect('verein_id, lending_owner_id', 'spieler', 'id = %d', $playerId, 1);
		$p = $pRes ? $pRes->fetch_array(MYSQLI_ASSOC) : null;
		if ($pRes) {
			$pRes->free();
		}
		if (!$p || !is_array($p)) {
			return;
		}
		if ((int) $p['verein_id'] === $buyer && (int) $p['lending_owner_id'] === $seller) {
			$db->queryUpdate(
				array(
					'lending_owner_id' => '0',
					'lending_matches' => '0',
				),
				'spieler',
				'id = %d',
				$playerId
			);
		}
	}
}
