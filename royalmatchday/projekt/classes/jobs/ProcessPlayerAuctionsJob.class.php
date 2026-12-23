<?php
/******************************************************
 * Aktiviert geplante Auktionen, verarbeitet Enden, erstattet stornierte Escrows.
 ******************************************************/

class ProcessPlayerAuctionsJob extends AbstractJob {

	function execute() {
		if (!PlayerAuctionDataService::isEnabled()) {
			return;
		}
		PlayerAuctionDataService::activateScheduledAuctions($this->_websoccer, $this->_db);
		PlayerAuctionDataService::purgeTransferMarketListingsForOpenAuctions($this->_websoccer, $this->_db);
		PlayerAuctionDataService::refundCancelledAuctionEscrows($this->_websoccer, $this->_db);
		PlayerAuctionDataService::processEndedAuctions($this->_websoccer, $this->_db);

		// Player auction proceeds may change budgets; try to release insolvency administrations accordingly.
		if (class_exists('FederationFinanceOrderService')) {
			FederationFinanceOrderService::releaseInsolvencyAdministrationsIfPossible($this->_db);
		}
	}
}

?>
