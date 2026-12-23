<?php
class StadiumAcceptNamingRightsController implements IActionController {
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
			require_once dirname(__FILE__) . '/../services/StadiumSponsoringDataService.class.php';
		}
		StadiumSponsoringDataService::acceptNamingOffer($this->_websoccer, $this->_db, $teamId, $offerId);
		SocialFeedDataService::setFlash('success', $this->_i18n->getMessage('stadium_sponsor_naming_accepted'), '');
		return 'stadium';
	}
}

