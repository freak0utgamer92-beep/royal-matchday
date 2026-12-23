<?php
require_once(__DIR__ . '/../services/PlayerBankSaleV2Service.class.php');

class PlayerBankV4Model implements IModel {
	private $_db;
	private $_websoccer;
	public function __construct($db, $i18n, $websoccer) { $this->_db=$db; $this->_websoccer=$websoccer; }
	public function renderView() { return (int)$this->_websoccer->getUser()->getClubId($this->_websoccer,$this->_db)>0; }
	public function getTemplateParameters() {
		$clubId=(int)$this->_websoccer->getUser()->getClubId($this->_websoccer,$this->_db);
		if (empty($_SESSION['player_bank_csrf'])) {
			$_SESSION['player_bank_csrf'] = function_exists('random_bytes') ? bin2hex(random_bytes(24)) : hash('sha256', uniqid((string)mt_rand(), true));
		}
		$operation=array('attempted'=>false,'success'=>false,'message'=>'');
		$financeId=class_exists('ReserveTeamsDataService')?ReserveTeamsDataService::getFinanceClubIdForUser($this->_db,$clubId):$clubId;
		$ready=PlayerBankSaleV2Service::schemaAvailable($this->_db);
		$players=$ready?PlayerBankSaleV2Service::getEligiblePlayers($this->_websoccer,$this->_db,$clubId):array();
		$groups=array('professionals'=>array(),'reserve'=>array(),'youth'=>array());
		foreach($players as $player)$groups[!empty($player['is_reserve'])?'reserve':'professionals'][]=$player;
		return array('bank_schema_ready'=>$ready,'bank_players'=>$players,'bank_player_groups'=>$groups,'bank_history'=>$ready?PlayerBankSaleV2Service::getHistory($this->_db,$financeId):array(),'bank_rebuy_days'=>PlayerBankSaleV2Service::REBUY_DAYS,'bank_backend_version'=>'4.0','bank_operation'=>$operation,'bank_csrf_token'=>(string)$_SESSION['player_bank_csrf']);
	}
}
