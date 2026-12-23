<?php
class MediaInterviewController implements IActionController {
	private $_websoccer; private $_db;
	public function __construct(I18n $i18n, WebSoccer $websoccer, DbConnection $db) {$this->_websoccer=$websoccer;$this->_db=$db;}
	public function executeAction($parameters) {
		$user=$this->_websoccer->getUser();$userId=(int)$user->id;if($userId<1)throw new AccessDeniedException(getMessage(MSG_KEY_ERROR_NOT_LOGGED_IN));
		$operation=strtolower(trim((string)($parameters['operation']??'')));$id=(int)($parameters['interview_id']??0);
		switch($operation){
			case 'save_draft': $id=MediaInterviewService::create($this->_websoccer,$this->_db,$userId,$parameters,false);$message='Interviewentwurf gespeichert.';break;
			case 'send': $id=MediaInterviewService::create($this->_websoccer,$this->_db,$userId,$parameters,true);$message='Interviewanfrage wurde versendet.';break;
			case 'save_answers': MediaInterviewService::saveAnswers($this->_websoccer,$this->_db,$userId,$id,$parameters['answers_json']??'',false);$message='Deine Antworten wurden als Entwurf gespeichert.';break;
			case 'submit_answers': MediaInterviewService::saveAnswers($this->_websoccer,$this->_db,$userId,$id,$parameters['answers_json']??'',true);$message='Deine Antworten wurden an den Ligaleiter gesendet.';break;
			case 'reject': MediaInterviewService::reject($this->_websoccer,$this->_db,$userId,$id,$parameters['reject_reason']??'');$message='Die Interviewanfrage wurde abgelehnt.';break;
			case 'save_review': if(isset($_FILES['title_image_file'])&&($_FILES['title_image_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$parameters['title_image']=MediaInterviewService::storeTitleImage($this->_websoccer,$_FILES['title_image_file']);MediaInterviewService::saveReview($this->_db,$userId,$id,$parameters);$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Redaktioneller Entwurf gespeichert.','Du kannst die Aufbereitung jederzeit fortsetzen.'));return $this->redirectMedia($id,'review',0);
			case 'publish': if(isset($_FILES['title_image_file'])&&($_FILES['title_image_file']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$parameters['title_image']=MediaInterviewService::storeTitleImage($this->_websoccer,$_FILES['title_image_file']);$articleId=MediaInterviewService::publish($this->_websoccer,$this->_db,$userId,$id,$parameters);$scheduled=($parameters['publish_mode']??'now')==='scheduled';$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,$scheduled?'Veröffentlichung geplant.':'Interview veröffentlicht.',$scheduled?'Der Beitrag erscheint automatisch zum gewählten Termin.':'Der Beitrag ist jetzt im Medienzentrum sichtbar.'));return $scheduled?$this->redirectMedia($id,'review',0):$this->redirectMedia(0,'', $articleId);
			case 'republish_forum': MediaInterviewService::republishToForum($this->_db,$userId,$id);$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,'Interview ins Forum nachgereicht.','Der bestehende Medienartikel wurde nicht erneut erstellt.'));return $this->redirectMedia($id,'review',0);
			default: throw new Exception('Unbekannte Interviewaktion.');
		}
		$this->_websoccer->addFrontMessage(new FrontMessage(MESSAGE_TYPE_SUCCESS,$message,''));
		return $this->redirectMedia($id,'',0);
	}
	private function redirectMedia($interviewId=0,$mode='',$articleId=0) {
		$_REQUEST['section']='interviews'; $_POST['section']='interviews';
		if((int)$interviewId>0){$_REQUEST['interview_id']=(int)$interviewId;$_POST['interview_id']=(int)$interviewId;}
		if($mode!==''){$_REQUEST['interview_mode']=$mode;$_POST['interview_mode']=$mode;}
		if((int)$articleId>0){$_REQUEST['article']=(int)$articleId;$_POST['article']=(int)$articleId;}
		return 'media-center';
	}
}
?>
