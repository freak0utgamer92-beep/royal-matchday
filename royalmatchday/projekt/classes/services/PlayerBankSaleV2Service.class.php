<?php
require_once(__DIR__ . '/PlayerBankSaleService.class.php');

/** Compatibility facade around the single canonical bank-sale implementation. */
class PlayerBankSaleV2Service {
	const TABLE = PlayerBankSaleService::TABLE;
	const REBUY_DAYS = PlayerBankSaleService::REBUY_DAYS;

	public static function schemaAvailable(DbConnection $db) {
		return PlayerBankSaleService::schemaAvailable($db);
	}

	public static function getEligiblePlayers(WebSoccer $websoccer, DbConnection $db, $clubId) {
		return PlayerBankSaleService::getEligiblePlayers($websoccer, $db, $clubId);
	}

	public static function getHistory(DbConnection $db, $clubId, $limit = 50) {
		return PlayerBankSaleService::getHistory($db, $clubId, $limit);
	}

	public static function sell(WebSoccer $websoccer, DbConnection $db, $userClubId, $playerId) {
		return PlayerBankSaleService::sell($websoccer, $db, $userClubId, $playerId);
	}

	public static function assertRebuyAllowed(DbConnection $db, $clubId, $playerId) {
		return PlayerBankSaleService::assertRebuyAllowed($db, $clubId, $playerId);
	}
}

?>
