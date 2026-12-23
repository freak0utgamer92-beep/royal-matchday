<?php

class SaveFanshopPricesController implements IActionController {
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

		if (isset($_POST['listed'])) {
			MerchandisingService::market($this->_websoccer,$this->_db,(int)$teamId,'assortment',$_POST);
			return null;
		}
		if (isset($_POST['discount'])) {
			MerchandisingService::market($this->_websoccer,$this->_db,(int)$teamId,'clearance',$_POST);
			return null;
		}

		if (!isset($_POST['price']) || !is_array($_POST['price'])) {
			throw new Exception(getMessage('fanshop_err_prices'));
		}

		FanshopDataService::saveClubPrices($this->_db, $teamId, $_POST['price']);

		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,
				getMessage('fanshop_save_prices_ok'), ''));

		return null;
	}
}
