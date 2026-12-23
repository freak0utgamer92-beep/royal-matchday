<?php
class DirectTransferAcceptCounterController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db){$this->_websoccer=$websoccer;$this->_db=$db;}
	public function executeAction($parameters){
		TransferNegotiationService::assertRoomPost();
		$user = $this->_websoccer->getUser();
		$clubId = (int) $user->getClubId($this->_websoccer, $this->_db);
		$room = TransferNegotiationService::roomAccess($this->_db, (int) $parameters['id'], $clubId, (int) $user->id);
		if (!$room || $clubId !== (int) $room['sender_club_id']) {
			throw new BusinessRuleException('Dieses Angebot gehört nicht zu deinem aktuell verwalteten Verein.');
		}
		$offer = $room;
		if(!$offer || (int)$offer['sender_user_id']!==(int)$this->_websoccer->getUser()->id || (string)$offer['club_status']!=='countered'){throw new Exception('Das Gegenangebot ist nicht verfügbar.');}
		if(!TransferNegotiationService::acceptClub($this->_websoccer,$this->_db,(int)$parameters['id'],(int)$this->_websoccer->getUser()->id, (string) $this->_websoccer->getRequestParameter('club_revision'))){throw new Exception('Das Gegenangebot konnte nicht angenommen werden.');}
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Gegenangebot angenommen','Die Vertragsverhandlung mit dem Spieler ist jetzt geöffnet.')); return null;
	}
}
