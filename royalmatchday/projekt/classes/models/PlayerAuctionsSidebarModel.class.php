<?php

class PlayerAuctionsSidebarModel implements IModel {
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
		$data = PlayerAuctionsPageService::buildPageData($this->_websoccer, $this->_db, $this->_i18n);
		return array(
			'pa_my_bids' => isset($data['pa_my_bids']) ? $data['pa_my_bids'] : array(),
			'pa_live_feed' => isset($data['pa_live_feed']) ? $data['pa_live_feed'] : array(),
		);
	}
}
