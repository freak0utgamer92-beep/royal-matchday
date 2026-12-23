<?php
class StadiumAcceptPitchsideAdController implements IActionController {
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
		$slotIndex = isset($parameters['slot_index']) ? (int) $parameters['slot_index'] : 0;
		if ($teamId < 1 || $offerId < 1 || $slotIndex < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		if (!class_exists('StadiumSponsoringDataService')) {
			require_once dirname(__FILE__) . '/../services/StadiumSponsoringDataService.class.php';
		}
		StadiumSponsoringDataService::acceptAdOffer($this->_websoccer, $this->_db, $teamId, $offerId, $slotIndex);
		SocialFeedDataService::setFlash('success', $this->_i18n->getMessage('stadium_sponsor_ads_accepted'), '');
		return 'stadium';
	}
}

