<?php

class PlayerAuctionsModel implements IModel {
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
		if (!class_exists('PlayerAuctionsPageService', false)) {
			require_once dirname(__FILE__) . '/../services/PlayerAuctionsPageService.class.php';
		}
		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		$data = PlayerAuctionsPageService::buildPageData($this->_websoccer, $this->_db, $this->_i18n);

		// Abwärtskompatibel: altes Tabellen-Template (auctions / myBidAuctions)
		$data['auctions'] = isset($data['pa_auctions']) ? $data['pa_auctions'] : array();
		$data['myBidAuctions'] = isset($data['pa_my_bids']) ? $data['pa_my_bids'] : array();
		if (!isset($data['filter'])) {
			$data['filter'] = isset($data['pa_filters']['legacy']) ? $data['pa_filters']['legacy'] : '';
		}

		return $data;
	}
}
