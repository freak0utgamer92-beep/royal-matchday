<?php

class PlayerAuctionDetailModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return PlayerAuctionDataService::isEnabled() && getConfig('transfermarket_enabled');
	}

	public function getTemplateParameters() {
		$id = (int) $this->_websoccer->getRequestParameter('id');
		return PlayerAuctionDetailPageService::buildDetailData($this->_websoccer, $this->_db, $this->_i18n, $id);
	}
}

?>
