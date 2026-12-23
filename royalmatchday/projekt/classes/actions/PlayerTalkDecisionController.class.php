<?php
class PlayerTalkDecisionController implements IActionController {
	private $_i18n;
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_i18n = $i18n;
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$teamId = (int) $this->_websoccer->getUser()->getClubId($this->_websoccer, $this->_db);
		if ($teamId < 1) {
			throw new Exception(getMessage("feature_requires_team"));
		}
		$talkId = (int) ($parameters['talk_id'] ?? 0);
		$decision = (string) ($parameters['decision'] ?? '');
		if ($talkId < 1 || !strlen($decision)) {
			throw new Exception(getMessage(MSG_KEY_ERROR_PAGENOTFOUND));
		}
		if (!class_exists('PlayerTalksDataService')) {
			require_once dirname(__FILE__) . '/../services/PlayerTalksDataService.class.php';
		}
		PlayerTalksDataService::applyDecision($this->_websoccer, $this->_db, $talkId, $teamId, $decision);
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, getMessage('player_talk_decision_saved'), ""));
		return 'messages';
	}
}

