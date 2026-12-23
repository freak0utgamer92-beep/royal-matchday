<?php

class YouthTransferOffersReceivedModel implements IModel {
	private $_db;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig('youth_enabled') && getConfig('transferoffers_enabled');
	}

	public function getTemplateParameters() {
		YouthTransfersDataService::ensureSchema($this->_db);
		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$offers = YouthTransfersDataService::getReceivedYouthOffers($this->_websoccer, $this->_db, $clubId);
		return array('youth_offers' => $offers);
	}
}
