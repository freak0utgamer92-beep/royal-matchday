<?php
class ManagerStockTradeController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n,WebSoccer $websoccer,DbConnection $db){$this->_websoccer=$websoccer;$this->_db=$db;}
	public function executeAction($parameters){$u=$this->_websoccer->getUser();if(!$u||!$u->id)throw new Exception(getMessage('error_access_denied'));ManagerEconomyService::trade($this->_db,(int)$u->id,(int)$parameters['team_id'],(string)$parameters['trade_type'],(int)$parameters['shares']);$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Börsenauftrag ausgeführt','Das Privatkonto und dein Depot wurden aktualisiert.'));return 'community-exchange&view=portfolio';}
}
?>
