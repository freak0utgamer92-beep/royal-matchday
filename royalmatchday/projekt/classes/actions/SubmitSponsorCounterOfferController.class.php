<?php

class SubmitSponsorCounterOfferController implements IActionController {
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
		$negotiation = SponsorsDataService::submitNegotiationCounter($this->_db, $clubId, (int) ($parameters['negotiation_id'] ?? 0), $parameters);
		$message = (string) ($negotiation['status'] ?? '') === 'final' ? 'sponsor_negotiation_final_offer_received' : 'sponsor_negotiation_counter_received';
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage($message), ''));
		return null;
	}
}

?>
