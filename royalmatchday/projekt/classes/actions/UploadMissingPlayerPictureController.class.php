<?php

/** Allows a manager to fill a missing portrait of a player owned by his club. */
class UploadMissingPlayerPictureController implements IActionController {
	private $_websoccer;
	private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) { $this->_websoccer=$websoccer; $this->_db=$db; }
	public function executeAction($parameters) {
		$playerId=(int)$this->_websoccer->getRequestParameter('id'); $clubId=(int)$this->_websoccer->getUser()->getClubId($this->_websoccer,$this->_db);
		if($playerId<1||$clubId<1) throw new Exception('Spieler oder eigener Verein fehlt.');
		$res=$this->_db->querySelect('id,verein_id,picture','spieler','id = %d AND status = \'1\'',$playerId,1); $p=$res->fetch_array(); $res->free();
		if(!$p||(int)$p['verein_id']!==$clubId) throw new Exception('Das Spielerbild darf nur der Manager des aktuellen Vereins ergänzen.');
		PlayerProfilePolicyService::assertAction($this->_websoccer,$this->_db,array('player_id'=>$playerId,'team_id'=>(int)$p['verein_id']),'upload_picture');
		if(trim((string)($p['picture']??''))!=='') throw new Exception('Für diesen Spieler ist bereits ein Bild vorhanden und darf hier nicht ersetzt werden.');
		if(!isset($_FILES['picture'])||($_FILES['picture']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new Exception('Bitte ein Bild auswählen.');
		if((int)$_FILES['picture']['size']>2097152) throw new Exception('Das Bild darf maximal 2 MB groß sein.');
		$info=@getimagesize($_FILES['picture']['tmp_name']); $mime=(string)($info['mime']??''); $allowed=array('image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp');
		if(!$info||!isset($allowed[$mime])) throw new Exception('Erlaubt sind JPG, PNG und WEBP.');
		$dir=BASE_FOLDER.'/uploads/player'; if(!is_dir($dir)||!is_writable($dir)) throw new Exception('Der Spielerbild-Ordner ist nicht beschreibbar.');
		$name='manager_p_'.$playerId.'_'.substr(sha1($clubId.'|'.$playerId.'|'.microtime(true)),0,12).'.'.$allowed[$mime];
		if(!@move_uploaded_file($_FILES['picture']['tmp_name'],$dir.'/'.$name)) throw new Exception('Das Bild konnte nicht gespeichert werden.');
		// Atomic empty-picture guard also protects against two simultaneous uploads.
		$safe=$this->_db->connection->real_escape_string($name); $this->_db->connection->query("UPDATE `spieler` SET `picture`='".$safe."' WHERE `id`=".$playerId." AND `verein_id`=".$clubId." AND (`picture` IS NULL OR `picture`='')");
		if($this->_db->connection->affected_rows<1){@unlink($dir.'/'.$name);throw new Exception('Inzwischen wurde bereits ein Spielerbild gespeichert.');}
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Spielerbild gespeichert','Das fehlende Spielerbild wurde ergänzt.'));
		return null;
	}
}
