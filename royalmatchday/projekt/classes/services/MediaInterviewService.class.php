<?php
require_once __DIR__.'/RmdTeamCenter.class.php';
require_once __DIR__.'/RmdOfficialNotice.class.php';

/** Workflow for official manager interviews commissioned by league leaders. */
class MediaInterviewService {
	const REQUEST_TABLE = 'media_interview_request';
	const QUESTION_TABLE = 'media_interview_question';

	public static function ensureSchema(DbConnection $db, $force = false) {
		if (!$force && class_exists('DatabaseMigrationService') && DatabaseMigrationService::shouldBlockRuntimeDdl($db)) return true;
		$queries = array(
			"CREATE TABLE IF NOT EXISTS `media_interview_request` (`id` int unsigned NOT NULL AUTO_INCREMENT,`league_id` int unsigned NOT NULL,`club_id` int unsigned NOT NULL,`requester_user_id` int unsigned NOT NULL,`recipient_user_id` int unsigned NOT NULL,`topic` varchar(220) NOT NULL,`occasion` varchar(40) NOT NULL DEFAULT 'general',`personal_message` text NULL,`status` varchar(20) NOT NULL DEFAULT 'draft',`reject_reason` varchar(500) NOT NULL DEFAULT '',`publication_title` varchar(220) NOT NULL DEFAULT '',`publication_subtitle` varchar(200) NOT NULL DEFAULT '',`publication_intro` text NULL,`title_image` varchar(255) NOT NULL DEFAULT '',`image_source` varchar(20) NOT NULL DEFAULT 'club',`internal_notes` text NULL,`article_id` int unsigned NOT NULL DEFAULT 0,`created_at` int unsigned NOT NULL,`updated_at` int unsigned NOT NULL,`sent_at` int unsigned NOT NULL DEFAULT 0,`opened_at` int unsigned NOT NULL DEFAULT 0,`due_at` int unsigned NOT NULL DEFAULT 0,`reminded_at` int unsigned NOT NULL DEFAULT 0,`responded_at` int unsigned NOT NULL DEFAULT 0,`scheduled_at` int unsigned NOT NULL DEFAULT 0,`published_at` int unsigned NOT NULL DEFAULT 0,PRIMARY KEY (`id`),KEY `idx_mi_recipient_status` (`recipient_user_id`,`status`,`due_at`),KEY `idx_mi_requester_status` (`requester_user_id`,`status`,`updated_at`),KEY `idx_mi_league` (`league_id`,`status`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
			"CREATE TABLE IF NOT EXISTS `media_interview_question` (`id` int unsigned NOT NULL AUTO_INCREMENT,`request_id` int unsigned NOT NULL,`position` tinyint unsigned NOT NULL DEFAULT 1,`question` varchar(1000) NOT NULL,`answer` text NULL,`answered_at` int unsigned NOT NULL DEFAULT 0,`include_publicly` tinyint NOT NULL DEFAULT 1,PRIMARY KEY (`id`),KEY `idx_miq_request` (`request_id`,`position`,`id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
		);
		foreach ($queries as $sql) if (!@$db->connection->query($sql)) throw new RuntimeException('Interview-Schema konnte nicht angelegt werden: '.$db->connection->error);
		$extra=array('publication_subtitle'=>"varchar(200) NOT NULL DEFAULT ''",'image_source'=>"varchar(20) NOT NULL DEFAULT 'club'",'internal_notes'=>'text NULL','opened_at'=>'int unsigned NOT NULL DEFAULT 0','scheduled_at'=>'int unsigned NOT NULL DEFAULT 0');
		foreach($extra as $column=>$definition){$check=@$db->connection->query("SHOW COLUMNS FROM `".self::REQUEST_TABLE."` LIKE '".$column."'");$exists=$check&&$check->num_rows>0;if($check)$check->free();if(!$exists&&!@$db->connection->query("ALTER TABLE `".self::REQUEST_TABLE."` ADD COLUMN `".$column."` ".$definition))throw new RuntimeException('Interview-Spalte konnte nicht angelegt werden: '.$column);}
		return true;
	}

	private static function esc(DbConnection $db, $value) { return $db->connection->real_escape_string((string)$value); }
	private static function rows($result) { $rows=array(); if($result){while($row=$result->fetch_assoc())$rows[]=$row;$result->free();} return $rows; }
	private static function clean($value, $max) { return mb_substr(trim((string)$value),0,$max,'UTF-8'); }
	private static function hasColumn(DbConnection $db,$column){$column=$db->connection->real_escape_string((string)$column);$result=@$db->connection->query("SHOW COLUMNS FROM `".self::REQUEST_TABLE."` LIKE '".$column."'");$exists=$result&&$result->num_rows>0;if($result)$result->free();return $exists;}

	public static function getLeaderLeagues(DbConnection $db, $userId) {
		if ((int)$userId<1) return [];
		$assigned=[];
		if (RmdTeamCenter::ready($db)) {
			foreach (RmdTeamCenter::active($db,(int)$userId,time()) as $role) {
				if ($role['team_role']==='league_editor' && (int)$role['league_id']>0) $assigned[]=(int)$role['league_id'];
			}
		}
		$legacy=RmdSpotlightService::query($db,"SELECT id FROM liga WHERE league_leader_user_id=? AND COALESCE(is_reserve,0)=0 LIMIT 1",[(int)$userId]);
		$scope=$legacy ? '' : ' AND id IN ('.implode(',',array_merge([0],$assigned)).')';
		return RmdSpotlightService::query($db,"SELECT id,name,land,logo FROM liga WHERE COALESCE(is_reserve,0)=0$scope ORDER BY land,name");
	}

	public static function canCreate(DbConnection $db, $userId) {
		return (bool)self::getLeaderLeagues($db,$userId);
	}

	public static function getCandidates(DbConnection $db, $userId) {
		$ids=implode(',',array_merge([0],array_map('intval',array_column(self::getLeaderLeagues($db,$userId),'id'))));
		$sql="SELECT V.id club_id,V.name club_name,V.bild club_logo,V.liga_id,U.id user_id,U.nick manager_name,L.name league_name,L.land league_country FROM verein V INNER JOIN liga L ON L.id=V.liga_id INNER JOIN user U ON U.id=COALESCE(NULLIF(V.user_id_actual,0),V.user_id) WHERE L.id IN ($ids) AND U.status='1' AND V.status='1' AND V.nationalteam!='1' AND COALESCE(V.is_reserve,0)=0 ORDER BY L.name,V.name";
		return self::rows(@$db->connection->query($sql));
	}

	public static function getRequest(DbConnection $db, $id) {
		$sql="SELECT R.*,L.name league_name,L.land league_country,V.name club_name,V.bild club_logo,U.nick manager_name,RL.nick requester_name FROM `".self::REQUEST_TABLE."` R INNER JOIN liga L ON L.id=R.league_id INNER JOIN verein V ON V.id=R.club_id INNER JOIN user U ON U.id=R.recipient_user_id INNER JOIN user RL ON RL.id=R.requester_user_id WHERE R.id=".(int)$id." LIMIT 1";
		$res=@$db->connection->query($sql);$row=$res?$res->fetch_assoc():null;if($res)$res->free();if(!$row)return null;
		$row['questions']=self::rows(@$db->connection->query("SELECT * FROM `".self::QUESTION_TABLE."` WHERE request_id=".(int)$id." ORDER BY position,id"));
		$row['answered_count']=0;foreach($row['questions'] as $q)if(trim((string)$q['answer'])!=='')$row['answered_count']++;
		return $row;
	}

	public static function getDashboard(DbConnection $db, $userId) {
		$sql="SELECT R.*,L.name league_name,V.name club_name,U.nick manager_name,(SELECT COUNT(*) FROM `".self::QUESTION_TABLE."` Q WHERE Q.request_id=R.id) question_count,(SELECT COUNT(*) FROM `".self::QUESTION_TABLE."` Q WHERE Q.request_id=R.id AND TRIM(COALESCE(Q.answer,''))!='') answered_count FROM `".self::REQUEST_TABLE."` R INNER JOIN liga L ON L.id=R.league_id INNER JOIN verein V ON V.id=R.club_id INNER JOIN user U ON U.id=R.recipient_user_id WHERE R.requester_user_id=".(int)$userId." ORDER BY R.updated_at DESC LIMIT 100";
		return self::rows(@$db->connection->query($sql));
	}

	public static function getIncoming(DbConnection $db, $userId) {
		$sql="SELECT R.*,L.name league_name,V.name club_name,RL.nick requester_name,(SELECT COUNT(*) FROM `".self::QUESTION_TABLE."` Q WHERE Q.request_id=R.id) question_count FROM `".self::REQUEST_TABLE."` R INNER JOIN liga L ON L.id=R.league_id INNER JOIN verein V ON V.id=R.club_id INNER JOIN user RL ON RL.id=R.requester_user_id WHERE R.recipient_user_id=".(int)$userId." AND R.status IN ('sent','in_progress') ORDER BY R.due_at ASC,R.id DESC";
		return self::rows(@$db->connection->query($sql));
	}

	private static function decodeQuestions($json) {
		$items=json_decode((string)$json,true);$questions=array();if(!is_array($items))return $questions;
		foreach($items as $item){$text=self::clean(is_array($item)?($item['question']??''):$item,1000);if($text!=='')$questions[]=$text;if(count($questions)>=15)break;}
		return $questions;
	}

	private static function assertLeaderOwnsLeague(DbConnection $db,$userId,$leagueId) {
		if (!in_array((int)$leagueId,array_map('intval',array_column(self::getLeaderLeagues($db,$userId),'id')),true)) {
			throw new AccessDeniedException('Du bist für Interviews in dieser Liga nicht zuständig.');
		}
	}

	public static function create(WebSoccer $websoccer,DbConnection $db,$userId,array $data,$send) {
		self::ensureSchema($db);$leagueId=(int)($data['league_id']??0);$clubId=(int)($data['club_id']??0);self::assertLeaderOwnsLeague($db,$userId,$leagueId);
		$r=@$db->connection->query("SELECT V.id,V.name,COALESCE(NULLIF(V.user_id_actual,0),V.user_id) recipient_user_id,U.nick manager_name FROM verein V INNER JOIN user U ON U.id=COALESCE(NULLIF(V.user_id_actual,0),V.user_id) WHERE V.id=".$clubId." AND V.liga_id=".$leagueId." AND V.status='1' AND U.status='1' AND V.nationalteam!='1' AND COALESCE(V.is_reserve,0)=0 LIMIT 1");$club=$r?$r->fetch_assoc():null;if($r)$r->free();if(!$club)throw new Exception('Bitte einen Verein mit aktivem Manager aus der gewählten Liga auswählen.');
		$questions=self::decodeQuestions($data['questions_json']??'');if(count($questions)<1)throw new Exception('Bitte mindestens eine Interviewfrage eingeben.');
		$topic=self::clean($data['topic']??'',220);if($topic==='')throw new Exception('Bitte einen Arbeitstitel eingeben.');$recipient=(int)$club['recipient_user_id'];$now=getNowAsTimestamp();
		$existingId=(int)($data['interview_id']??0);$existing=null;if($existingId>0){$existing=self::getRequest($db,$existingId);if(!$existing||(int)$existing['requester_user_id']!==(int)$userId||$existing['status']!=='draft')throw new AccessDeniedException('Dieser Interviewentwurf kann nicht bearbeitet werden.');}
		if($send){$exclude=$existingId>0?' AND id!='.$existingId:'';$open=@$db->connection->query("SELECT COUNT(*) c FROM `".self::REQUEST_TABLE."` WHERE requester_user_id=".(int)$userId." AND status IN ('sent','in_progress')".$exclude);$n=$open?$open->fetch_assoc():array('c'=>0);if($open)$open->free();if((int)$n['c']>=5)throw new Exception('Du kannst höchstens fünf offene Interviewanfragen gleichzeitig haben.');$dup=@$db->connection->query("SELECT id FROM `".self::REQUEST_TABLE."` WHERE requester_user_id=".(int)$userId." AND recipient_user_id=".$recipient." AND status IN ('sent','in_progress')".$exclude." LIMIT 1");if($dup&&$dup->num_rows){$dup->free();throw new Exception('Für diesen Manager besteht bereits eine offene Interviewanfrage.');}if($dup)$dup->free();}
		$status=$send?'sent':'draft';$due=$send?($now+7*86400):0;
		$values=array('league_id'=>$leagueId,'club_id'=>$clubId,'recipient_user_id'=>$recipient,'topic'=>$topic,'occasion'=>self::clean($data['occasion']??'general',40),'personal_message'=>self::clean($data['personal_message']??'',3000),'status'=>$status,'updated_at'=>$now,'sent_at'=>$send?$now:0,'due_at'=>$due);
		if($existing){$id=$existingId;$db->queryUpdate($values,self::REQUEST_TABLE,'id=%d AND requester_user_id=%d',array($id,(int)$userId));$db->queryDelete(self::QUESTION_TABLE,'request_id=%d',$id);}else{$values['requester_user_id']=(int)$userId;$values['created_at']=$now;$db->queryInsert($values,self::REQUEST_TABLE);$id=(int)$db->getLastInsertedId();}
		foreach($questions as $pos=>$question)$db->queryInsert(array('request_id'=>$id,'position'=>$pos+1,'question'=>$question,'include_publicly'=>1),self::QUESTION_TABLE);
		if($send)RmdOfficialNotice::send($db,$recipient,'both','Neue Interviewanfrage','„'.$topic.'“. Bitte antworte bis '.date('d.m.Y',$due).'.','media-center','interview_id='.$id.'&section=interviews&interview_mode=respond',true);
		return $id;
	}

	public static function storeTitleImage(WebSoccer $websoccer,array $file) {
		$error=(int)($file['error']??UPLOAD_ERR_NO_FILE);if($error===UPLOAD_ERR_NO_FILE)return '';if($error!==UPLOAD_ERR_OK)throw new Exception('Das Titelbild konnte nicht hochgeladen werden.');$tmp=(string)($file['tmp_name']??'');if($tmp===''||!is_uploaded_file($tmp))throw new Exception('Das hochgeladene Titelbild ist ungültig.');
		if((int)($file['size']??0)>5242880)throw new Exception('Das Titelbild darf maximal 5 MB groß sein.');
		$info=@getimagesize($tmp);$mime=(string)($info['mime']??'');$types=array('image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp');if(!isset($types[$mime]))throw new Exception('Erlaubt sind Titelbilder als JPG, PNG oder WEBP.');
		$dir=BASE_FOLDER.'/uploads/media-interviews';if(!is_dir($dir)&&!@mkdir($dir,0755,true))throw new Exception('Das Upload-Verzeichnis für Interviewbilder konnte nicht erstellt werden.');
		$name='interview_'.getNowAsTimestamp().'_'.bin2hex(random_bytes(4)).'.'.$types[$mime];if(!@move_uploaded_file($tmp,$dir.'/'.$name))throw new Exception('Das Titelbild konnte nicht gespeichert werden.');return 'uploads/media-interviews/'.$name;
	}

	public static function saveAnswers(WebSoccer $websoccer,DbConnection $db,$userId,$id,$answersJson,$submit) {
		$request=self::getRequest($db,$id);if(!$request||(int)$request['recipient_user_id']!==(int)$userId||!in_array($request['status'],array('sent','in_progress'),true))throw new AccessDeniedException('Diese Interviewanfrage kann nicht bearbeitet werden.');
		$answers=json_decode((string)$answersJson,true);if(!is_array($answers))$answers=array();$answered=0;$now=getNowAsTimestamp();
		if ((int)$request['due_at']<=$now) throw new DomainException('Die Antwortfrist ist abgelaufen.');
		foreach($request['questions'] as $q){$answer=self::clean($answers[(string)$q['id']]??$answers[(int)$q['id']]??'',10000);if($answer!=='')$answered++;$db->queryUpdate(array('answer'=>$answer,'answered_at'=>$answer!==''?$now:0),self::QUESTION_TABLE,'id=%d AND request_id=%d',array((int)$q['id'],(int)$id));}
		if($submit&&$answered!==count($request['questions']))throw new Exception('Bitte beantworte alle Fragen, bevor du das Interview absendest.');
		$db->queryUpdate(array('status'=>$submit?'answered':'in_progress','updated_at'=>$now,'responded_at'=>$submit?$now:0),self::REQUEST_TABLE,'id=%d',(int)$id);
		if($submit)RmdOfficialNotice::send($db,(int)$request['requester_user_id'],'both','Interview beantwortet',$request['manager_name'].' hat „'.$request['topic'].'“ beantwortet.','media-center','interview_id='.$id.'&section=interviews&interview_mode=review');
	}

	public static function markOpened(DbConnection $db,$userId,$id){$request=self::getRequest($db,$id);if($request&&(int)$request['recipient_user_id']===(int)$userId&&(int)($request['opened_at']??0)<1)$db->queryUpdate(array('opened_at'=>getNowAsTimestamp(),'status'=>'in_progress','updated_at'=>getNowAsTimestamp()),self::REQUEST_TABLE,'id=%d',(int)$id);}

	public static function saveReview(DbConnection $db,$userId,$id,array $data){$request=self::getRequest($db,$id);if(!$request||(int)$request['requester_user_id']!==(int)$userId||!in_array($request['status'],array('answered','scheduled'),true))throw new AccessDeniedException('Diese Interviewaufbereitung kann nicht gespeichert werden.');$title=self::clean($data['publication_title']??'',120);$subtitle=self::clean($data['publication_subtitle']??'',200);$intro=self::clean($data['publication_intro']??'',1000);$notes=self::clean($data['internal_notes']??'',3000);$image=self::clean($data['title_image']??($request['title_image']??''),255);$source=self::clean($data['image_source']??'club',20);self::applyQuestionSelection($db,$request,(string)($data['included_question_ids']??''));$db->queryUpdate(array('publication_title'=>$title,'publication_subtitle'=>$subtitle,'publication_intro'=>$intro,'internal_notes'=>$notes,'title_image'=>$image,'image_source'=>$source,'updated_at'=>getNowAsTimestamp()),self::REQUEST_TABLE,'id=%d',(int)$id);}

	private static function applyQuestionSelection(DbConnection $db,array &$request,$csv){$ids=array_values(array_unique(array_filter(array_map('intval',explode(',',(string)$csv)),function($id){return $id>0;})));$map=array();foreach($request['questions'] as $q)$map[(int)$q['id']]=$q;$ordered=array();$position=1;foreach($ids as $qid)if(isset($map[$qid])){$q=$map[$qid];$q['include_publicly']=1;$q['position']=$position;$db->queryUpdate(array('include_publicly'=>1,'position'=>$position++),self::QUESTION_TABLE,'id=%d',(int)$qid);$ordered[]=$q;unset($map[$qid]);}foreach($map as $qid=>$q){$q['include_publicly']=0;$q['position']=$position;$db->queryUpdate(array('include_publicly'=>0,'position'=>$position++),self::QUESTION_TABLE,'id=%d',(int)$qid);$ordered[]=$q;}$request['questions']=$ordered;return $ids;}

	public static function reject(WebSoccer $websoccer,DbConnection $db,$userId,$id,$reason) {
		$request=self::getRequest($db,$id);if(!$request||(int)$request['recipient_user_id']!==(int)$userId||!in_array($request['status'],array('sent','in_progress'),true))throw new AccessDeniedException('Diese Interviewanfrage kann nicht abgelehnt werden.');$reason=self::clean($reason,500);$now=getNowAsTimestamp();
		$db->queryUpdate(array('status'=>'rejected','reject_reason'=>$reason,'updated_at'=>$now,'responded_at'=>$now),self::REQUEST_TABLE,'id=%d',(int)$id);
		self::notify($websoccer,$db,(int)$request['requester_user_id'],0,'❌ '.$request['manager_name'].' hat die Interviewanfrage „'.$request['topic'].'“ abgelehnt.'.($reason!==''?' Grund: '.$reason:''),'interview_id='.$id.'&section=interviews&interview_mode=review');
	}

	public static function publish(WebSoccer $websoccer,DbConnection $db,$userId,$id,array $data) {
		$request=self::getRequest($db,$id);if(!$request||(int)$request['requester_user_id']!==(int)$userId||!in_array($request['status'],array('answered','scheduled'),true))throw new AccessDeniedException('Dieses Interview kann nicht veröffentlicht werden.');
		$title=self::clean($data['publication_title']??'',120);if($title==='')$title=$request['topic'];$subtitle=self::clean($data['publication_subtitle']??'',200);$intro=self::clean($data['publication_intro']??'',1000);$titleImage=self::clean($data['title_image']??'',255);$included=self::applyQuestionSelection($db,$request,(string)($data['included_question_ids']??''));$blocks=array();$publicQuestions=array();$selected=0;
		foreach($request['questions'] as $q){$include=in_array((int)$q['id'],$included,true);if($include&&trim((string)$q['answer'])!==''){$question=trim((string)$q['question']);$answer=trim((string)$q['answer']);$blocks[]='FTG Presse:' . "\n" . $question . "\n\n" . $request['manager_name'].':' . "\n" . $answer;$publicQuestions[]=array('question'=>$question,'answer'=>$answer);$selected++;}}
		if($selected<1)throw new Exception('Bitte mindestens einen beantworteten Frageblock für die Veröffentlichung auswählen.');$body=($intro!==''?$intro."\n\n":'').implode("\n\n",$blocks)."\n\nInterview geführt von: ".$request['requester_name']."\nLiga: ".$request['league_name']."\nVerein: ".$request['club_name'];
		$now=getNowAsTimestamp();$publishAt=$now;if(($data['publish_mode']??'now')==='scheduled'){$raw=trim((string)($data['publish_date']??'')).' '.trim((string)($data['publish_time']??''));$candidate=strtotime($raw);if(!$candidate||$candidate<=$now)throw new Exception('Bitte einen zukünftigen Veröffentlichungstermin wählen.');$publishAt=$candidate;}
		$articleId=MediaCenterDataService::publishEditorialEvent($db,array('category'=>'interview','type'=>'interview','club_id'=>(int)$request['club_id'],'probability'=>100,'title'=>$title,'subtitle'=>$subtitle!==''?$subtitle:($intro!==''?$intro:($request['manager_name'].' im Gespräch mit der FTG-Presse.')),'body'=>$body,'exclusive'=>1,'story_key'=>'manager-interview-'.$id,'source_status'=>'official','story_depth'=>'feature','data'=>array('interview_id'=>$id,'manager'=>$request['manager_name'],'manager_user_id'=>(int)$request['recipient_user_id'],'club'=>$request['club_name'],'club_id'=>(int)$request['club_id'],'league'=>$request['league_name'],'requester'=>$request['requester_name'],'intro'=>$intro,'questions'=>$publicQuestions)),$publishAt);if($articleId<1)throw new Exception('Das Interview konnte nicht als Medienartikel veröffentlicht werden.');if($titleImage!=='')$db->queryUpdate(array('image'=>$titleImage),'media_article','id=%d',$articleId);
		$scheduled=$publishAt>$now;$db->queryUpdate(array('status'=>$scheduled?'scheduled':'published','publication_title'=>$title,'publication_subtitle'=>$subtitle,'publication_intro'=>$intro,'internal_notes'=>self::clean($data['internal_notes']??'',3000),'title_image'=>$titleImage,'image_source'=>self::clean($data['image_source']??'club',20),'article_id'=>$articleId,'updated_at'=>$now,'scheduled_at'=>$scheduled?$publishAt:0,'published_at'=>$scheduled?0:$now),self::REQUEST_TABLE,'id=%d',(int)$id);
		// Die Forumsspiegelung läuft direkt nach diesem Update. Die in diesem
		// Request geladenen Daten enthalten die gerade gewählten Redaktionsfelder
		// noch nicht, deshalb für den Renderer synchron halten.
		$request['publication_title']=$title;
		$request['publication_subtitle']=$subtitle;
		$request['publication_intro']=$intro;
		$request['title_image']=$titleImage;
		if(!$scheduled){
			self::notify($websoccer,$db,(int)$request['recipient_user_id'],(int)$request['club_id'],'📰 Dein Interview „'.$title.'“ wurde im FTG Medienzentrum veröffentlicht.','article='.$articleId.'&section=interviews');
			self::publishForumThread($request,(int)$articleId,$title,$intro,$blocks);
		}
		return $articleId;
	}

	/** Re-sends an already published interview to the WoltLab bridge without creating a second media article. */
	public static function republishToForum(DbConnection $db,$userId,$id) {
		$request=self::getRequest($db,$id);if(!$request||(int)$request['requester_user_id']!==(int)$userId||(string)$request['status']!=='published')throw new AccessDeniedException('Dieses veröffentlichte Interview kann nicht ins Forum nachgereicht werden.');
		$articleId=(int)($request['article_id']??0);if($articleId<1)throw new Exception('Dem Interview ist kein Medienartikel zugeordnet.');
		$title=self::clean($request['publication_title']??'',120);if($title==='')$title=(string)$request['topic'];
		if(!self::publishForumThread($request,$articleId,$title,(string)($request['publication_intro']??''),self::forumQuestionBlocks($request)))throw new Exception('Die WoltLab-Squad-Bridge konnte das Interview nicht veröffentlichen. Details stehen im PHP-Fehlerprotokoll.');
		return true;
	}

	public static function expireAndRemind(WebSoccer $websoccer,DbConnection $db) {
		$now=getNowAsTimestamp();$reminderLimit=$now+2*86400;$rows=self::rows(@$db->connection->query("SELECT * FROM `".self::REQUEST_TABLE."` WHERE status IN ('sent','in_progress') AND due_at>0 AND due_at<=".$reminderLimit));foreach($rows as $row){if((int)$row['due_at']<=$now){$db->queryUpdate(array('status'=>'expired','updated_at'=>$now),self::REQUEST_TABLE,'id=%d',(int)$row['id']);self::notify($websoccer,$db,(int)$row['requester_user_id'],0,'⌛ Die Interviewanfrage „'.$row['topic'].'“ ist unbeantwortet abgelaufen.','interview_id='.(int)$row['id'].'&section=interviews&interview_mode=review');}elseif((int)$row['reminded_at']<1){self::notify($websoccer,$db,(int)$row['recipient_user_id'],(int)$row['club_id'],'🎙️ Erinnerung: Deine Interviewanfrage läuft am '.date('d.m.Y',(int)$row['due_at']).' ab.','interview_id='.(int)$row['id'].'&section=interviews&interview_mode=respond');$db->queryUpdate(array('reminded_at'=>$now),self::REQUEST_TABLE,'id=%d',(int)$row['id']);}}if(self::hasColumn($db,'scheduled_at')){$scheduled=self::rows(@$db->connection->query("SELECT * FROM `".self::REQUEST_TABLE."` WHERE status='scheduled' AND scheduled_at>0 AND scheduled_at<=".$now));foreach($scheduled as $row){$db->queryUpdate(array('status'=>'published','published_at'=>$now,'updated_at'=>$now),self::REQUEST_TABLE,'id=%d',(int)$row['id']);self::notify($websoccer,$db,(int)$row['recipient_user_id'],(int)$row['club_id'],'📰 Dein Interview „'.$row['publication_title'].'“ wurde im FTG Medienzentrum veröffentlicht.','article='.(int)$row['article_id'].'&section=interviews');$request=self::getRequest($db,(int)$row['id']);if($request)self::publishForumThread($request,(int)$row['article_id'],(string)$row['publication_title'],(string)$row['publication_intro'],self::forumQuestionBlocks($request));}}
	}

	private static function forumQuestionBlocks(array $request) {
		$blocks=array();foreach((array)($request['questions']??array()) as $q){if((int)($q['include_publicly']??0)!==1||trim((string)($q['answer']??''))==='')continue;$blocks[]='FTG Presse:' . "\n" . trim((string)$q['question']) . "\n\n" . (string)$request['manager_name'] . ':' . "\n" . trim((string)$q['answer']);}return $blocks;
	}

	private static function forumEscape($value) { return htmlspecialchars((string)$value,ENT_QUOTES,'UTF-8'); }

	private static function forumClubLogo($file) {
		$file=basename(trim((string)$file));$url=WoltLabForumBridgeService::getForumMediaUrl('club',$file);
		return $url===''?'<span style="display:inline-block;width:72px;height:72px;line-height:72px;text-align:center;border:1px solid #d3af3f;border-radius:50%;font-size:28px">⚽</span>':'<img src="'.self::forumEscape($url).'" alt="" width="72" height="72" style="width:72px;height:72px;object-fit:contain">';
	}

	private static function forumTitleImage($file,$title,$clubLogo='') {
		$file=basename(trim((string)$file));$url=$file!==''?WoltLabForumBridgeService::getForumMediaUrl('media_interviews',$file):'';
		// Die WebSoccer-Ansicht verwendet bei Interviews ohne eigenes Titelbild
		// das Vereinslogo. Dieselbe Fallback-Regel gilt auch im Forum.
		if($url===''){$clubLogo=basename(trim((string)$clubLogo));if($clubLogo!=='')$url=WoltLabForumBridgeService::getForumMediaUrl('club',$clubLogo);}
		return $url===''?'':'<div style="margin:16px 0;padding:18px;background:#edf1f5;text-align:center"><img src="'.self::forumEscape($url).'" alt="'.self::forumEscape($title).'" style="display:block;max-width:100%;max-height:360px;height:auto;margin:0 auto;border-radius:5px"></div>';
	}

	/** Renders the same structured, visual forum card used for official club news. */
	private static function forumInterviewCard(array $request,$articleId,$title,$intro) {
		$club=self::forumEscape($request['club_name']??'Verein');$league=self::forumEscape($request['league_name']??'');$manager=self::forumEscape($request['manager_name']??'Manager');$requester=self::forumEscape($request['requester_name']??'FTG Presse');
		$subtitle=trim((string)($request['publication_subtitle']??''));$image=self::forumTitleImage($request['title_image']??'',$title,$request['club_logo']??'');$answers=array();
		foreach((array)($request['questions']??array()) as $question){if((int)($question['include_publicly']??0)!==1)continue;$q=trim((string)($question['question']??''));$a=trim((string)($question['answer']??''));if($q===''||$a==='')continue;$answers[]='<div style="padding:16px 0;border-top:1px solid #d8e0ea"><div style="font-size:16px;font-weight:800;line-height:1.5;color:#17243a">🎙️ FTG Presse: '.nl2br(self::forumEscape($q)).'</div><div style="margin-top:10px;padding:13px 16px;border-left:4px solid #d3af3f;background:#f5f7fa;line-height:1.6"><strong>'. $manager .':</strong><br>'.nl2br(self::forumEscape($a)).'</div></div>';}
		$detailUrl='https://websoccer.football-to-glory.de/?page=media-center&amp;article='.(int)$articleId;
		return '<div style="max-width:820px;margin:10px auto;font-family:Segoe UI,Roboto,Arial,sans-serif;background:#fff;border:2px solid #d3af3f;border-radius:8px;overflow:hidden;color:#17243a">'
			. '<div style="background:#d4af37;padding:15px 22px;font-size:20px;font-weight:800;letter-spacing:.7px">🎙️ INTERVIEW</div>'
			. '<div style="padding:20px 24px">'
			. '<div style="display:flex;align-items:center;gap:16px">'.self::forumClubLogo($request['club_logo']??'').'<div style="min-width:0;flex:1"><div style="font-size:21px;font-weight:800">'.$club.'</div>'.($league!==''?'<div style="margin-top:4px;color:#526579">'.$league.'</div>':'').'<div style="margin-top:7px;font-size:13px;color:#526579">Exklusivinterview · geführt von '.$requester.'</div></div></div>'
			. '<div style="border-top:2px solid #547fb2;margin:17px 0 15px"></div>'
			. '<div style="font-size:24px;line-height:1.25;font-weight:800;margin-bottom:10px">'.self::forumEscape($title).'</div>'
			. ($subtitle!==''?'<div style="margin-bottom:14px;color:#526579;font-size:16px;line-height:1.5">'.self::forumEscape($subtitle).'</div>':'')
			. $image
			. ($intro!==''?'<div style="margin:0 0 18px;line-height:1.65">'.nl2br(self::forumEscape($intro)).'</div>':'')
			. (count($answers)?implode('',$answers):'<div style="line-height:1.6">Das vollständige Interview ist im WebSoccer verfügbar.</div>')
			. '<div style="margin-top:20px;padding-top:14px;border-top:1px solid #d8e0ea"><a href="'.$detailUrl.'" style="font-weight:700;color:#245e9f;text-decoration:none">Interview im WebSoccer ansehen →</a></div>'
			. '</div></div>';
	}

	private static function publishForumThread(array $request,$articleId,$title,$intro,array $blocks) {
		// Unlike the old path, load the bridge explicitly just like ClubNewsForumPublisherService.
		if(!class_exists('WoltLabForumBridgeService',false)){$bridgePath=dirname(__FILE__).'/WoltLabForumBridgeService.class.php';if(is_file($bridgePath))require_once $bridgePath;}
		if(!class_exists('WoltLabForumBridgeService')||!WoltLabForumBridgeService::isConfigured()){error_log('Media interview forum publish skipped: WoltLab bridge is unavailable or not configured.');return false;}
		$forumBody=self::forumInterviewCard($request,$articleId,$title,$intro);
		try{$result=WoltLabForumBridgeService::publishInterviewThread(array('title'=>'[Interview] '.(string)$title,'message'=>$forumBody,'articleId'=>(int)$articleId,'interviewId'=>(int)$request['id']));if(empty($result['ok']))error_log('Media interview forum publish failed: '.(string)($result['error']??'Unbekannte Antwort der WoltLab-Bridge.'));return !empty($result['ok']);}catch(Throwable $forumError){error_log('Media interview forum publish failed: '.$forumError->getMessage());return false;}
	}

	private static function notify(WebSoccer $websoccer,DbConnection $db,$userId,$clubId,$text,$query) {
		if(class_exists('NotificationsDataService')){try{NotificationsDataService::createNotification($websoccer,$db,(int)$userId,$text,array(),'interview','media-center',$query,$clubId>0?(int)$clubId:null);}catch(Throwable $e){error_log('Media interview notification failed: '.$e->getMessage());}}
	}
}
?>
