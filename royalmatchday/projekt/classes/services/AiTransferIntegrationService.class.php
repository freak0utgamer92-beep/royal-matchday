<?php
/**
 * Hooks: User-Übernahme, Auktions-Sperre.
 */
class AiTransferIntegrationService {

	public static function onUserTookClub(DbConnection $db, $clubId) {
		if (!class_exists('AiTransferClubGuard')) {
			require_once __DIR__ . '/AiTransferClubGuard.class.php';
		}
		AiTransferClubGuard::disableAiControlForClub($db, (int) $clubId);
	}

	public static function assertClubMayBidOnAuction(DbConnection $db, $clubId) {
		if (!class_exists('AiTransferClubGuard')) {
			require_once __DIR__ . '/AiTransferClubGuard.class.php';
		}
		if (AiTransferClubGuard::blocksAuctionParticipation($db, (int) $clubId)) {
			throw new Exception(getMessage('ai_transfer_err_no_auction'));
		}
	}

	/**
	 * Transferliste abgelaufen: Spieler wechselt zum Höchstbietenden (Verkäufer = KI-Verein).
	 *
	 * @param array<string,mixed>|null $playerRow Snapshot vor Vereinswechsel (w_staerke, marktwert, …)
	 */
	public static function onTransfermarketSaleCompleted(WebSoccer $websoccer, DbConnection $db, $sellerClubId, $buyerClubId, $playerId, $playerRow = null) {
		if (!class_exists('AiTransferChainService') || !class_exists('AiTransferClubGuard')) {
			return;
		}
		if (!AiTransferChainService::isEnabled()) {
			return;
		}
		$sellerClubId = (int) $sellerClubId;
		$buyerClubId = (int) $buyerClubId;
		$playerId = (int) $playerId;
		if ($sellerClubId < 1 || $playerId < 1 || $buyerClubId === $sellerClubId) {
			return;
		}
		if (!AiTransferClubGuard::isAiControlledClub($db, $sellerClubId, $websoccer)) {
			return;
		}
		if (!class_exists('AiTransferClubProfileService')) {
			require_once __DIR__ . '/AiTransferClubProfileService.class.php';
		}
		$profile = AiTransferClubProfileService::ensureProfile($db, $sellerClubId);
		AiTransferChainService::startChain($websoccer, $db, $sellerClubId, $playerId, $profile, 'list_sale_completed', $playerRow);
	}
}
