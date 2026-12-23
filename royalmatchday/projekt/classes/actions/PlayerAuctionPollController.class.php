<?php

class PlayerAuctionPollController implements IActionController {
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

		$ids = array();
		if (isset($parameters['auction_ids']) && is_string($parameters['auction_ids'])) {
			foreach (explode(',', $parameters['auction_ids']) as $part) {
				$part = (int) trim($part);
				if ($part > 0) {
					$ids[] = $part;
				}
			}
		}

		$payload = PlayerAuctionsPageService::buildPollPayload($this->_websoccer, $this->_db, $this->_i18n, $ids);
		echo json_encode($payload);
		exit;
	}
}

?>
