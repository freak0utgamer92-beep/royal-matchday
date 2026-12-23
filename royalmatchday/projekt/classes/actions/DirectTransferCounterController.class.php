<?php
class DirectTransferCounterController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db){$this->_websoccer=$websoccer;$this->_db=$db;}
	public function executeAction($parameters){
		TransferNegotiationService::assertRoomPost();
		$terms=array('amount'=>StringUtil::digitsOnlyInt($this->_websoccer->getRequestParameter('amount')),'installments'=>(int)$this->_websoccer->getRequestParameter('installment_seasons'),'resale_pct'=>(int)$this->_websoccer->getRequestParameter('resale_bonus_pct'),'bonus_amount'=>StringUtil::digitsOnlyInt($this->_websoccer->getRequestParameter('performance_bonus_amount')));
		TransferNegotiationService::submitClubCounter($this->_websoccer,$this->_db,(int)$parameters['id'],(int)$this->_websoccer->getUser()->id,$terms,(string)$this->_websoccer->getRequestParameter('club_revision'));
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Gegenangebot gesendet','Der Käufer kann die geänderten Konditionen nun annehmen.')); return null;
	}
}

