<?php

class ApplyStadiumFinalBidController implements IActionController {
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
		if ($teamId < 1) {
			throw new Exception(getMessage('feature_requires_team'));
		}
		$competitionCode = isset($parameters['competition']) ? (string) $parameters['competition'] : '';
		$result = StadiumFinalHostingService::applyBid($this->_websoccer, $this->_db, $teamId, $competitionCode);
		$this->_websoccer->addFrontMessage(new FrontMessage(
			MESSAGE_TYPE_SUCCESS,
			getMessage('stadium_final_bid_success_title'),
			getMessage('stadium_final_bid_success_body', array((string) ($result['competition_label'] ?? '')))
		));
		return 'stadium';
	}
}

?>
