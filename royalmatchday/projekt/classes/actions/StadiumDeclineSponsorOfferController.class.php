<?php
class StadiumDeclineSponsorOfferController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
        SaveStadiumCenterController::requirePost();
		$teamId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		$offerId = isset($parameters['offer_id']) ? (int) $parameters['offer_id'] : 0;
		if ($teamId < 1 || $offerId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		if (!class_exists('StadiumSponsoringDataService')) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		$hours = max(1, (int) getConfig('stadium_sponsoring_offer_reject_hours', 24));
		StadiumSponsoringDataService::declineOffer($this->_websoccer, $this->_db, $teamId, $offerId);
		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_INFO,
			getMessage('stadium_sponsor_declined', $hours),
			''
		));
		return 'stadium';
	}
}
