<?php
class RejectYouthCampPlayerController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		$teamId = $user->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}
		YouthCampDataService::ensureSchema($this->_db);
		$offerId = (int) ($parameters['offerid'] ?? 0);
		$offer = YouthCampDataService::getOfferById($this->_db, $offerId);
		if (!$offer || (int) $offer['team_id'] !== (int) $teamId) {
			throw new Exception(getMessage("youthcamp_err_not_owner"));
		}
		$this->_db->queryDelete('youthcamp_offer', 'id = %d', $offerId);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage("youthcamp_reject_success"), ""));
		return (($parameters['returnpage'] ?? '') === 'youth-academy') ? 'youth-academy' : 'youth-camp';
	}
}

?>
