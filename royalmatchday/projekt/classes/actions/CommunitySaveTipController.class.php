<?php
class CommunitySaveTipController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n,WebSoccer $websoccer,DbConnection $db){$this->_websoccer=$websoccer;$this->_db=$db;}
	public function executeAction($parameters){$u=$this->_websoccer->getUser();if(!$u||!$u->id)throw new Exception(getMessage('error_access_denied'));ManagerEconomyService::savePrediction($this->_db,(int)$u->id,(int)$parameters['match_id'],(int)$parameters['home_goals'],(int)$parameters['away_goals']);$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Tipp gespeichert','Dein Tipp kann bis zum Anpfiff geändert werden.'));return 'community-predictions&view=current';}
}
?>
