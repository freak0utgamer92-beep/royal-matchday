<?php
class SaveSquadNumberController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) { $this->_websoccer=$websoccer; $this->_db=$db; }
	public function executeAction($parameters) {
		$clubId=(int)$this->_websoccer->getUser()->getClubId($this->_websoccer,$this->_db);
		SquadNumberService::assignNumber($this->_db,$clubId,(string)$parameters['scope'],(int)$parameters['player_id'],(int)$parameters['number'],'manual');
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Rückennummer gespeichert','Die neue Nummer wurde sofort konfliktfrei dem gewählten Kader zugeordnet.'));
		// Aktuelle Kaderansicht samt Tab und Kaderfilter beibehalten.
		return null;
	}
}
?>
