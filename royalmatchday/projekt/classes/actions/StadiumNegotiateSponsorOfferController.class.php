<?php
class StadiumNegotiateSponsorOfferController implements IActionController {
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
		$offerId = (int) ($parameters['offer_id'] ?? 0);
		if ($teamId < 1 || $offerId < 1) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		if (!class_exists('StadiumSponsoringDataService')) {
			require_once dirname(__FILE__) . '/../services/StadiumSponsoringDataService.class.php';
		}
		$result = StadiumSponsoringDataService::negotiateOffer($this->_websoccer, $this->_db, $teamId, $offerId, $parameters);
		if (!empty($result['withdrawn'])) {
			$messageKey = 'stadium_sponsor_negotiation_withdrawn';
		} elseif (!empty($result['accepted'])) {
			$messageKey = 'stadium_sponsor_negotiation_accepted';
		} elseif (!empty($result['final'])) {
			$messageKey = 'stadium_sponsor_negotiation_final';
		} else {
			$messageKey = 'stadium_sponsor_negotiation_countered';
		}
		$this->_websoccer->addFrontMessage(new FrontMessage(
			!empty($result['accepted']) ? MESSAGE_TYPE_SUCCESS : (!empty($result['withdrawn']) ? MESSAGE_TYPE_WARNING : MESSAGE_TYPE_INFO),
			$this->_i18n->getMessage($messageKey, (int) ($result['round'] ?? 1)),
			''
		));
		return 'stadium';
	}
}
