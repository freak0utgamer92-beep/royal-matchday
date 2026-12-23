<?php
class CommunityRedeemBonusController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n,WebSoccer $websoccer,DbConnection $db){$this->_websoccer=$websoccer;$this->_db=$db;}
	public function executeAction($parameters){$u=$this->_websoccer->getUser();if(!$u||!$u->id)throw new Exception(getMessage('error_access_denied'));ManagerEconomyService::redeemBonus($this->_db,(int)$u->id,(string)$parameters['bonus']);$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Bonus freigeschaltet','Der Gutschein wurde für diese Saison in deinem Managerkonto verbucht.'));return 'community-wealth';}
}
?>
