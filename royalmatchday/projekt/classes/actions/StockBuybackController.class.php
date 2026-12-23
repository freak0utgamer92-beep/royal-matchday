<?php

class StockBuybackController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
        require_once __DIR__.'/../services/StockMarketCapitalAction.class.php';
        return StockMarketCapitalAction::submit($this->_websoccer,$this->_db,'buyback','buyback_percent');
    }
}
