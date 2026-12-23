<?php

class StartSponsorNegotiationController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		SponsorCenterService::requirePost();
		$clubId = $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) return null;
		SponsorsDataService::startNegotiation($this->_db, $clubId, (int) ($parameters['offer_id'] ?? 0));
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('sponsor_negotiation_started'), ''));
		return null;
	}
}

?>
