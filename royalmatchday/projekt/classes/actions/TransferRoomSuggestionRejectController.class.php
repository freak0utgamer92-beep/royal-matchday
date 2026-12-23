<?php

class TransferRoomSuggestionRejectController implements IActionController {
	private $_websoccer;
	private $_db;

	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {
		$this->_websoccer = $websoccer;
		$this->_db = $db;
	}

	public function executeAction($parameters) {
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		if ($clubId < 1) throw new Exception(getMessage('feature_requires_team'));
		if (!AiTransferRoomService::rejectSuggestion($this->_db, (int) $parameters['id'], $clubId)) {
			throw new Exception('Der Vorschlag ist nicht mehr offen.');
		}
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS, 'TransferRoom', 'Der Vorschlag wurde abgelehnt.'));
		return 'transferroom';
	}
}

?>
