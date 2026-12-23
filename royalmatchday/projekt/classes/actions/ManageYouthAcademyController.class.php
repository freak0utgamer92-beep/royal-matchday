<?php
class ManageYouthAcademyController implements IActionController {
	private $_i18n; private $_websoccer; private $_db;
	public function __construct(I18n $i18n,WebSoccer $websoccer,DbConnection $db){$this->_i18n=$i18n;$this->_websoccer=$websoccer;$this->_db=$db;}
	public function executeAction($parameters){$teamId=$this->_websoccer->getUser()->getClubId($this->_websoccer,$this->_db);if($teamId<1)throw new Exception(getMessage('feature_requires_team'));YouthAcademyDataService::ensureSchema($this->_db);$op=(string)($parameters['operation']??'');$msg='Akademie aktualisiert.';
		switch($op){
			case 'observe': YouthAcademyDataService::observeOffer($this->_db,$teamId,(int)($parameters['offerid']??0),14);$msg='Talent wird jetzt 14 Tage beobachtet.';break;
			case 'academy_accept': YouthAcademyDataService::acceptOffer($this->_db,$teamId,(int)($parameters['offerid']??0));$msg='Talent wurde in die Akademie aufgenommen.';break;
			case 'plan': $focus=(string)($parameters['focus']??'balanced');YouthAcademyDataService::updatePlayerPlan($this->_db,$teamId,(int)($parameters['playerid']??0),$focus,(string)($parameters['target_position']??''));$msg=$focus==='new_position'?'Positionsausbildung wurde gestartet.':'Entwicklungsplan gespeichert.';break;
			case 'promote_u19': YouthAcademyDataService::promoteToU19($this->_websoccer,$this->_db,$teamId,(int)($parameters['playerid']??0));$msg='Spieler wurde in die U19 übernommen.';break;
			case 'release': YouthAcademyDataService::releasePlayer($this->_db,$teamId,(int)($parameters['playerid']??0));$msg='Spieler wurde aus der Akademie entlassen.';break;
			case 'upgrade':$academy=YouthAcademyDataService::getAcademy($this->_db,$teamId);$level=(int)($parameters['level']??1);$maxLevel=max(1,(int)getConfig('youth_academy_max_level',3));if($level!==(int)$academy['level']+1||$level>$maxLevel)throw new Exception('Es kann nur die nächste freigegebene Akademiestufe ausgebaut werden.');$cost=$level===2?YouthCampDataService::getConfigOrDefaultInt('youth_academy_level2_cost',3000000):YouthCampDataService::getConfigOrDefaultInt('youth_academy_level3_cost',8000000);BankAccountDataService::debitAmount($this->_websoccer,$this->_db,$teamId,$cost,'youthacademy_upgrade_cost_subject','Jugendakademie');YouthAcademyDataService::upgradeAcademy($this->_db,$teamId,$level);$msg='Akademiestufe wurde sofort freigeschaltet.';break;
			case 'scouting_focus':$tc=YouthCampDataService::getTeamCampById($this->_db,(int)($parameters['teamcampid']??0));if(!$tc||(int)$tc['team_id']!==$teamId)throw new Exception(getMessage('youthcamp_err_not_owner'));$focus=(string)($parameters['scouting_focus']??'random');$settingMap=array('random'=>'youth_academy_scout_random','goalkeeper'=>'youth_academy_scout_goalkeeper','defense'=>'youth_academy_scout_defense','midfield'=>'youth_academy_scout_midfield','attack'=>'youth_academy_scout_attack');if(!isset($settingMap[$focus])||(int)getConfig($settingMap[$focus],1)!==1)throw new Exception('Diese Scoutingrichtung ist im Adminbereich deaktiviert.');$this->_db->queryUpdate(array('scouting_focus'=>$focus),'youthcamp_team','id = %d',(int)$tc['id']);$msg='Scoutingrichtung gespeichert.';break;
			default: throw new Exception('Ungültige Akademieaktion.');
		}
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,$msg,''));
		return (($parameters['returnpage'] ?? '') === 'youth-camp') ? 'youth-camp' : 'youth-academy';
	}
}
?>
