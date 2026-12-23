<?php

class CancelSponsorContractController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		SponsorCenterService::requirePost();
		$teamId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			return null;
		}
		SponsorsDataService::cancelContract($this->_websoccer, $this->_db, (int) $teamId, (int) ($parameters['contract_id'] ?? 0));
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('sponsor_contract_cancel_success'), ''));
		return null;
	}
}

?>
