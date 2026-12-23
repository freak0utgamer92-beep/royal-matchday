<?php

class FanshopOrderProductionController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		MerchandisingService::validate($this->_db);
		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}

		FanshopDataService::orderProduction($this->_websoccer, $this->_db, $teamId,
				(int) $parameters['product_id'], (int) $parameters['quantity'], 0, (int)($_POST['player_id']??0));

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage('fanshop_order_ok'), ''));

		return null;
	}
}
