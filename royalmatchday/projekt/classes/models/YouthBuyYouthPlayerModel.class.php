<?php

class YouthBuyYouthPlayerModel implements IModel {
	private $_db;
	private $_i18n;
	private $_websoccer;

	public function __construct($db, $i18n, $websoccer) {
		$this->_db = $db;
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
	}

	public function renderView() {
		return getConfig('youth_enabled');
	}

	public function getTemplateParameters() {
		$id = (int) $this->_websoccer->getRequestParameter('id');
		if ($id < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$player = YouthPlayersDataService::getYouthPlayerById($this->_websoccer, $this->_db, $this->_i18n, $id);
		$minAge = YouthTransfersDataService::getYouthContractOfferMinAge($this->_websoccer);
		return array(
			'player' => $player,
			'youth_offer_min_age' => $minAge,
			'use_contract_offer' => ((int) $player['age'] >= $minAge && getConfig('transferoffers_enabled')),
		);
	}
}
