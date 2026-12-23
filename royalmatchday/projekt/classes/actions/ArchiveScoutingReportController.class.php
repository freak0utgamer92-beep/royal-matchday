<?php
class ArchiveScoutingReportController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) { $this->_websoccer=$websoccer; $this->_db=$db; }
	public function executeAction($parameters) {
		$clubId=(int)$this->_websoccer->getUser()->getClubId($this->_websoccer,$this->_db);
		$id=max(1,(int)($parameters['id']??0)); $source=(string)($parameters['source']??'');
		$restore=!empty($parameters['restore']);
		$status=$restore ? 'active' : 'archived';
		if($clubId<1) throw new Exception(getMessage('feature_requires_team'));
		if($source==='pool') {
			ScoutingPoolDataService::ensureSchema($this->_db);
			$this->_db->queryUpdate(array('status'=>$status,'updated_at'=>getNowAsTimestamp()),ScoutingPoolDataService::DISCOVERY_TABLE,'club_id = %d AND pool_player_id = %d',$clubId,$id);
		} elseif($source==='websoccer') {
			ScoutingPoolDataService::runWebsoccerDiscoveryTicks($this->_db,$clubId);
			$this->_db->queryUpdate(array('status'=>$status,'updated_at'=>getNowAsTimestamp()),'scouting_ws_discoveries','club_id = %d AND ws_player_id = %d',$clubId,$id);
		} else throw new Exception('Unbekannter Scoutbericht.');
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,$restore?'Scoutbericht wiederhergestellt':'Scoutbericht archiviert',$restore?'Der Bericht ist wieder bei den aktiven Berichten.':'Der Bericht wurde ins Archiv verschoben.'));
		return 'scouting-reports';
	}
}
?>
