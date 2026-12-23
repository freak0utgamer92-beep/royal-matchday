<?php

/**
 * Handles one-time youth development compensation on the first paid pro transfer.
 */
class YouthSolidarityDataService {
	const SOLIDARITY_PERCENT = 10;
	private static $_schemaEnsured = false;

	public static function ensureTransferSchema(DbConnection $db) {
		if (class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) { return true; }
		if (self::$_schemaEnsured) {
			return;
		}
		$res = @$db->connection->query("SHOW COLUMNS FROM `transfer` LIKE 'transfer_youth_solidarity_amount'");
		$exists = ($res && $res->num_rows > 0);
		if ($res) {
			$res->free();
		}
		if (!$exists) {
			@$db->connection->query("ALTER TABLE `transfer` ADD COLUMN `transfer_youth_solidarity_amount` INT(10) NOT NULL DEFAULT 0 AFTER `transfer_youth_promotion`");
		}
		self::$_schemaEnsured = true;
	}

	/**
	 * Pays 10% compensation to the original youth club on first paid permanent transfer.
	 *
	 * @return int paid amount, 0 if not applicable.
	 */
	public static function applyFirstTransferCompensation(WebSoccer $websoccer, DbConnection $db, $playerId, $sellerClubId, $transferAmount) {
		self::ensureTransferSchema($db);

		$playerId = (int) $playerId;
		$sellerClubId = (int) $sellerClubId;
		$transferAmount = (int) $transferAmount;
		if ($playerId < 1 || $sellerClubId < 1 || $transferAmount < 1) {
			return 0;
		}

		$youthClubId = self::getYouthPromotionSourceClubId($db, $playerId);
		if ($youthClubId < 1 || $youthClubId === $sellerClubId) {
			return 0;
		}
		if (self::hasAnyPaidPermanentTransfer($db, $playerId)) {
			return 0;
		}

		$amount = (int) floor($transferAmount * (self::SOLIDARITY_PERCENT / 100));
		if ($amount < 1) {
			return 0;
		}

		$sellerTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $sellerClubId);
		$youthTeam = TeamsDataService::getTeamSummaryById($websoccer, $db, $youthClubId);
		if (!$sellerTeam || !$youthTeam) {
			return 0;
		}

		$sellerName = isset($sellerTeam['team_name']) && strlen((string) $sellerTeam['team_name'])
			? (string) $sellerTeam['team_name'] : getConfig('projectname');
		$youthName = isset($youthTeam['team_name']) && strlen((string) $youthTeam['team_name'])
			? (string) $youthTeam['team_name'] : getConfig('projectname');

		BankAccountDataService::debitAmount(
			$websoccer,
			$db,
			$sellerClubId,
			$amount,
			'transfer_youth_solidarity_subject',
			$youthName,
			$playerId
		);
		BankAccountDataService::creditAmount(
			$websoccer,
			$db,
			$youthClubId,
			$amount,
			'transfer_youth_solidarity_subject',
			$sellerName,
			$playerId
		);

		return $amount;
	}

	private static function hasAnyPaidPermanentTransfer(DbConnection $db, $playerId) {
		$result = $db->querySelect(
			'id',
			'transfer',
			'spieler_id = %d AND directtransfer_amount > 0 AND (directtransfer_is_loan IS NULL OR directtransfer_is_loan = 0 OR directtransfer_is_loan = \'0\')',
			(int) $playerId,
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return ($row && isset($row['id']));
	}

	private static function getYouthPromotionSourceClubId(DbConnection $db, $playerId) {
		if (!class_exists('AdvancedTransferDataService')) {
			return 0;
		}
		AdvancedTransferDataService::ensureTransferYouthPromotionColumn($db);
		$result = $db->querySelect(
			array('seller_club_id' => 'seller_club_id'),
			'transfer',
			'spieler_id = %d AND transfer_youth_promotion IS NOT NULL AND transfer_youth_promotion != \'\' ORDER BY datum ASC, id ASC',
			(int) $playerId,
			1
		);
		$row = $result->fetch_array();
		$result->free();
		return (int) ($row['seller_club_id'] ?? 0);
	}
}

?>
