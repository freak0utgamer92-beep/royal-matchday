<?php

class PlayerAuctionBidController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		if (!PlayerAuctionDataService::isEnabled() || !getConfig('transfermarket_enabled')) {
			return null;
		}
		$user = $this->_websoccer->getUser();
		$clubId = $user->getClubId($this->_websoccer, $this->_db);
		$auctionId = isset($parameters['auction_id']) ? (int) $parameters['auction_id'] : 0;
		$amount = isset($parameters['amount']) ? StringUtil::digitsOnlyInt($parameters['amount']) : 0;
		if ($auctionId < 1 || $amount < 1) {
			throw new Exception(getMessage('player_auction_err_invalid_request'));
		}
		PlayerAuctionDataService::placeBid($this->_websoccer, $this->_db, $user->id, $clubId, $auctionId, $amount);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('player_auction_bid_success'), ''));
		return null;
	}
}

?>
