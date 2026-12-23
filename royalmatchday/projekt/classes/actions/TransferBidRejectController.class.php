<?php
class TransferBidRejectController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		$playerId = (int) ($parameters['id'] ?? 0);
		$bidId = (int) ($parameters['bid'] ?? 0);
		if ($playerId < 1 || $bidId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		TransfermarketDataService::rejectBid($this->_websoccer, $this->_db, $playerId, $bidId, (int) $user->id);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('transfer_bid_reject_success'), ''));
		return 'transfer-bid&id=' . $playerId;
	}
}

