<?php

class PlayerAuctionBidHistoryController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		header('Content-Type: application/json; charset=utf-8');

		if (!PlayerAuctionDataService::isEnabled()) {
			echo json_encode(array('ok' => false, 'error' => 'disabled'));
			exit;
		}

		$auctionId = isset($parameters['auction_id']) ? (int) $parameters['auction_id'] : 0;
		$payload = PlayerAuctionsPageService::buildBidHistoryPayload($this->_websoccer, $this->_db, $this->_i18n, $auctionId);
		echo json_encode($payload);
		exit;
	}
}

?>
