<?php
require_once __DIR__.'/CommunityForumEditorConfig.class.php';
require_once __DIR__.'/CommunityForumBBCode.class.php';
trait CommunityForumEditorMethods {
    private function editorConfig($boardId) {
        if(isset($this->editorConfigCache[$boardId]))return $this->editorConfigCache[$boardId];
        $cfg=CommunityForumEditorConfig::resolve();$rows=array();
        foreach($this->query('SELECT setting_key,setting_value FROM forum_setting WHERE setting_key IN (?,?)',array('editor_content','editor_content_'.(int)$boardId)) as $r)$rows[$r['setting_key']]=json_decode($r['setting_value'],true);
        foreach(array('editor_content','editor_content_'.(int)$boardId) as $key)$cfg=CommunityForumEditorConfig::resolve($rows[$key]??array(),$cfg);
        $legacy=$this->threadConfig($boardId);$cfg['max_length']=min($cfg['max_length'],$legacy['max_length']);
        foreach(array('quotes'=>'quote','mentions'=>'mentions','drafts'=>'drafts','images'=>'uploads','attachments'=>'uploads') as $key=>$old)$cfg[$key]=$cfg[$key]&&$legacy[$old];
        if(!$legacy['links'])$cfg['allowed_tags']=array_values(array_diff($cfg['allowed_tags'],array('url')));
        if(!in_array((int)$boardId,$this->allowedBoardIds('upload'),true)){$cfg['images']=false;$cfg['attachments']=false;}
        $board=$this->one('SELECT upload_enabled FROM forum_board WHERE id=?',array($boardId));
        if($board&&empty($board['upload_enabled'])){$cfg['images']=false;$cfg['attachments']=false;}
        return $this->editorConfigCache[$boardId]=$cfg;
    }
    private function editorReady() {
        if(!$this->tableExists('forum_editor_draft'))throw new InvalidArgumentException('Bitte zuerst Migration 202611050003 im AdminCenter ausführen.');
    }
    private function editorPreferences($userId=null) {
        $default=array('watch'=>false,'signature'=>true,'smileys'=>true,'notifications'=>true,'signature_text'=>'');
        if(!$this->tableExists('forum_editor_preference'))return $default;
        $r=$this->one('SELECT preferences FROM forum_editor_preference WHERE user_id=?',array($userId??$this->uid));$p=json_decode($r['preferences']??'',true);
        if(!is_array($p))return $default;
        foreach(array('watch','signature','smileys','notifications') as $key)if(isset($p[$key]))$default[$key]=!empty($p[$key]);
        $default['signature_text']=mb_substr(strip_tags((string)($p['signature_text']??'')),0,500);return $default;
    }
    private function editorContext($input) {
        $boardId=(int)($input['board_id']??0);$threadId=(int)($input['thread_id']??0);$postId=(int)($input['post_id']??0);
        $kind=(string)($input['kind']??'reply');if(!in_array($kind,array('new','reply','edit'),true))throw new InvalidArgumentException('Ungültiger Editor-Kontext.');
        $contextId=$boardId;$post=null;$thread=null;
        if($kind==='edit'){
            $post=$this->one('SELECT P.*,T.board_id FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE P.id=?',array($postId));
            if(!$post||$post['deleted_at'])throw new InvalidArgumentException('Beitrag nicht gefunden.');$boardId=(int)$post['board_id'];$threadId=(int)$post['thread_id'];$contextId=$postId;
            if(!$this->canEditPost($post,$this->threadConfig($boardId),$this->canModerate($boardId)))throw new InvalidArgumentException('Keine Bearbeitungsberechtigung.');
        }elseif($kind==='reply'){
            $thread=$this->one('SELECT T.*,B.read_only FROM forum_thread T JOIN forum_board B ON B.id=T.board_id WHERE T.id=?',array($threadId));
            if(!$thread)throw new InvalidArgumentException('Thema nicht gefunden.');$boardId=(int)$thread['board_id'];$contextId=$threadId;
            if(($thread['status']!=='open'||$thread['read_only'])&&!$this->admin)throw new InvalidArgumentException('Das Thema ist geschlossen.');
            $this->requireBoardAccess($boardId,'reply');
        }else{
            $board=$this->one('SELECT read_only FROM forum_board WHERE id=?',array($boardId));
            if(!$board||($board['read_only']&&!$this->admin))throw new InvalidArgumentException('Hier sind keine neuen Themen möglich.');$this->requireBoardAccess($boardId,'create_thread');
        }
        $this->requireBoardAccess($boardId,'view');$this->requireBoardAccess($boardId,'read');
        return array('kind'=>$kind,'context_id'=>$contextId,'board_id'=>$boardId,'thread_id'=>$threadId,'post_id'=>$postId,'post'=>$post,'thread'=>$thread);
    }
    private function editorState($input) {
        $this->requireWritable();$ctx=$this->editorContext($input);$cfg=$this->editorConfig($ctx['board_id']);$draft=null;
        if($this->tableExists('forum_editor_draft')&&$cfg['drafts'])$draft=$this->one('SELECT payload,updated_at FROM forum_editor_draft WHERE user_id=? AND context_kind=? AND context_id=? AND updated_at>?',array($this->uid,$ctx['kind'],$ctx['context_id'],time()-$cfg['draft_days']*86400));
        $smileys=$this->editorSmileys($cfg);
        $attachments=array();$mentions=array();
        if($ctx['post']){foreach($this->query('SELECT * FROM forum_attachment WHERE post_id=?',array($ctx['post_id'])) as $f)$attachments[]=$this->attachmentDescriptor($f);
            $ids=CommunityForumBBCode::ids($ctx['post']['body'],'mention');if($ids)foreach($this->query('SELECT id,nick FROM user WHERE id IN ('.implode(',',$ids).')') as $u)$mentions[$u['id']]=$u['nick'];}
        return array('ok'=>true,'uid'=>$this->uid,'context'=>$ctx,'config'=>$cfg,'preferences'=>$this->editorPreferences(),
            'draft'=>$draft?json_decode($draft['payload'],true):null,'draft_updated_at'=>$draft['updated_at']??0,'smileys'=>$smileys,'attachments'=>$attachments,'mentions'=>$mentions);
    }
    private function editorSmileys($cfg){return $cfg['custom_smileys']?$this->query("SELECT id,name,text_code,image_path,category,sort_order FROM forum_smiley WHERE active=1".($cfg['animated']?'':' AND is_animated=0').' ORDER BY sort_order,id'):array();}
    private function saveEditorDraft($input) {
        $this->requireWritable();$this->editorReady();$ctx=$this->editorContext($input);$cfg=$this->editorConfig($ctx['board_id']);
        if(!$cfg['drafts'])throw new InvalidArgumentException('Entwürfe sind deaktiviert.');
        $payload=json_decode((string)($input['payload']??''),true);if(!is_array($payload)||strlen((string)$input['payload'])>100000)throw new InvalidArgumentException('Ungültiger Entwurf.');
        $body=(string)($payload['body']??'');if(mb_strlen($body)>$cfg['max_length'])throw new InvalidArgumentException('Entwurf zu lang.');
        $payload['title']=mb_substr((string)($payload['title']??''),0,180);$now=time();
        if(trim($body)===''&&$payload['title']===''&&empty($payload['attachment_ids'])){$this->deleteEditorDraft($ctx['kind'],$ctx['context_id']);return array('ok'=>true,'saved_at'=>$now);}
        $this->query('INSERT INTO forum_editor_draft(user_id,context_kind,context_id,board_id,payload,updated_at) VALUES(?,?,?,?,?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload),updated_at=VALUES(updated_at)',array($this->uid,$ctx['kind'],$ctx['context_id'],$ctx['board_id'],json_encode($payload,JSON_UNESCAPED_UNICODE),$now));
        return array('ok'=>true,'saved_at'=>$now);
    }
    private function deleteEditorDraft($kind,$id){if($this->tableExists('forum_editor_draft'))$this->query('DELETE FROM forum_editor_draft WHERE user_id=? AND context_kind=? AND context_id=?',array($this->uid,$kind,$id));}
    private function saveEditorPreferences($input) {
        $this->requireWritable();$this->editorReady();$raw=json_decode((string)($input['preferences']??''),true);if(!is_array($raw))throw new InvalidArgumentException('Ungültige Einstellungen.');
        $p=$this->editorPreferences();foreach(array('watch','signature','smileys','notifications') as $key)if(array_key_exists($key,$raw))$p[$key]=!empty($raw[$key]);
        if(isset($raw['signature_text']))$p['signature_text']=mb_substr(strip_tags((string)$raw['signature_text']),0,500);
        $this->query('INSERT INTO forum_editor_preference(user_id,preferences,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE preferences=VALUES(preferences),updated_at=VALUES(updated_at)',array($this->uid,json_encode($p,JSON_UNESCAPED_UNICODE),time()));return array('ok'=>true,'preferences'=>$p);
    }
    private function recipientCanRead($uid,$boardId) {
        return in_array((int)$boardId,RmdForumStructure::allowedBoards($this->db,(int)$uid,RmdIngameAdmin::hasRank($this->db,(int)$uid),'read'),true);
    }
    private function mentionSearch($input) {
        $ctx=$this->editorContext($input);if(!$this->editorConfig($ctx['board_id'])['mentions'])throw new InvalidArgumentException('Erwähnungen sind deaktiviert.');
        $q=trim(mb_substr((string)($input['q']??''),0,40));if(mb_strlen($q)<1)return array('users'=>array());
        $matches=$this->query("SELECT U.id,U.nick,V.name club_name,V.bild club_picture FROM user U LEFT JOIN verein V ON V.id=(SELECT MIN(VV.id) FROM verein VV WHERE VV.user_id=U.id) WHERE U.status='1' AND U.nick LIKE ? ESCAPE '!' ORDER BY U.nick LIMIT 30",array(str_replace(array('!','%','_'),array('!!','!%','!_'),$q).'%'));
        $users=array();foreach($matches as $user)if($this->recipientCanRead((int)$user['id'],$ctx['board_id'])){$users[]=$user;if(count($users)>=8)break;}
        return array('users'=>$users);
    }
    private function validateEditorBody($boardId,$body) {
        $cfg=$this->editorConfig($boardId);CommunityForumBBCode::validate($body,$cfg);
        foreach(CommunityForumBBCode::ids($body,'mention') as $uid)if(!$this->recipientCanRead($uid,$boardId))throw new InvalidArgumentException('Ein erwähnter Manager hat keinen Zugriff auf dieses Forum.');
    }
    private function normalizeEditorInput($boardId,$body){$cfg=$this->editorConfig($boardId);return CommunityForumBBCode::normalizeAliases($body,$cfg['aliases']);}
    private function publishEditorMetadata($postId,$threadId,$boardId,$input) {
        if(!$this->tableExists('forum_post_mention'))return;
        $cfg=$this->editorConfig($boardId);$p=$this->editorPreferences();$options=json_decode((string)($input['editor_options']??''),true);if(is_array($options))foreach(array('signature','smileys','notifications') as $key)if(isset($options[$key]))$p[$key]=!empty($options[$key]);
        $this->query('UPDATE forum_post SET editor_options=? WHERE id=?',array(json_encode(array('signature'=>$cfg['signature']&&$p['signature'],'smileys'=>$p['smileys'],'notifications'=>$p['notifications'])),$postId));
        $post=$this->one('SELECT body FROM forum_post WHERE id=?',array($postId));
        $this->one('SELECT id FROM user WHERE id=? FOR UPDATE',array($this->uid));
        $mentioned=CommunityForumBBCode::ids($post['body']??'','mention');$old=$this->query('SELECT mentioned_user_id FROM forum_post_mention WHERE post_id=?',array($postId));
        $oldIds=array_map('intval',array_column($old,'mentioned_user_id'));$added=array_diff($mentioned,$oldIds);
        if(count(array_unique(array_merge($mentioned,$oldIds)))>$cfg['mention_limit'])throw new InvalidArgumentException('Das Erwähnungslimit gilt auch über Bearbeitungen hinweg.');
        if($added){$recent=$this->one('SELECT COUNT(*) amount FROM forum_post_mention M JOIN forum_post P ON P.id=M.post_id WHERE P.user_id=? AND M.created_at>?',array($this->uid,time()-3600));if((int)$recent['amount']+count($added)>$cfg['mention_limit']*5)throw new InvalidArgumentException('Zu viele Erwähnungen in kurzer Zeit. Bitte später erneut versuchen.');}
        foreach($mentioned as $uid){
            // Keep the relation even after an edit removes a mention: it may only notify once.
            $this->query('INSERT IGNORE INTO forum_post_mention(post_id,mentioned_user_id,created_at,notified) VALUES(?,?,?,0)',array($postId,$uid,time()));
        }
    }
    private function sendMentionNotifications($postId) {
        if(!$this->tableExists('forum_post_mention'))return;
        try{
            $p=$this->one('SELECT P.*,T.title,T.board_id FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE P.id=? AND P.deleted_at=0',array($postId));if(!$p)return;$cfg=$this->editorConfig((int)$p['board_id']);
            if(!$cfg['mentions']||!$cfg['mention_notify'])return;$active=CommunityForumBBCode::ids($p['body'],'mention');
            foreach($this->query('SELECT mentioned_user_id FROM forum_post_mention WHERE post_id=? AND notified=0',array($postId)) as $r){$uid=(int)$r['mentioned_user_id'];
                if(!in_array($uid,$active,true))continue;
                $this->db->connection->begin_transaction();
                $pending=$this->one('SELECT notified FROM forum_post_mention WHERE post_id=? AND mentioned_user_id=? FOR UPDATE',array($postId,$uid));
                if(!$pending||$pending['notified']){$this->db->connection->commit();continue;}
                if($uid!==$this->uid&&$this->recipientCanRead($uid,(int)$p['board_id'])&&$this->editorPreferences($uid)['notifications'])
                    NotificationsDataService::createNotification($this->ws,$this->db,$uid,'Du wurdest von {manager} im Thema „{topic}“ erwähnt.',array('manager'=>$this->ws->getUser()->username,'topic'=>$p['title']),'forum-mention','home','#forum-topic='.(int)$p['thread_id'].'&forum-post='.$postId);
                $this->query('UPDATE forum_post_mention SET notified=1 WHERE post_id=? AND mentioned_user_id=?',array($postId,$uid));
                $this->db->connection->commit();
            }
        }catch(Throwable $e){$this->db->connection->rollback();error_log('Forum mention notification: '.$e->getMessage());}
    }
    private function editorThreadExtras(&$posts,$boardId) {
        if(!$this->tableExists('forum_post_mention'))return array();$ids=array();$users=array();
        foreach($posts as $p)foreach(CommunityForumBBCode::ids($p['body'],'mention') as $id)$ids[$id]=$id;
        if($ids)foreach($this->query('SELECT id,nick FROM user WHERE id IN ('.implode(',',$ids).')') as $u)$users[(int)$u['id']]=$u['nick'];
        $authorIds=array_unique(array_map('intval',array_column($posts,'user_id')));$signatures=array();
        if($authorIds)foreach($this->query('SELECT user_id,preferences FROM forum_editor_preference WHERE user_id IN ('.implode(',',$authorIds).')') as $r){$pref=json_decode($r['preferences'],true);$signatures[$r['user_id']]=mb_substr(strip_tags((string)($pref['signature_text']??'')),0,500);}
        foreach($posts as &$post){$post['mention_users']=$users;$options=json_decode($post['editor_options']??'',true);$post['signature']=!empty($options['signature'])&&$this->editorConfig($boardId)['signature']?($signatures[$post['user_id']]??''):'';$post['convert_smileys']=!isset($options['smileys'])||!empty($options['smileys']);}unset($post);return $users;
    }
    private function notifyEditorReaction($postId) {
        try{$post=$this->one('SELECT P.user_id,P.thread_id,P.editor_options,T.board_id FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE P.id=? AND P.deleted_at=0',array($postId));
            if(!$post||(int)$post['user_id']===$this->uid)return;$uid=(int)$post['user_id'];$options=json_decode($post['editor_options']??'',true);
            if(isset($options['notifications'])&&!$options['notifications'])return;
            if($this->editorPreferences($uid)['notifications']&&$this->recipientCanRead($uid,(int)$post['board_id']))NotificationsDataService::createNotification($this->ws,$this->db,$uid,'Neue Reaktion auf deinen Forenbeitrag',array(),'forum-reaction','home','#forum-topic='.(int)$post['thread_id'].'&forum-post='.(int)$postId);
        }catch(Throwable $e){error_log('Forum reaction notification: '.$e->getMessage());}
    }
    private function attachmentDescriptor($file) {return array('id'=>(int)$file['id'],'name'=>$file['original_name'],'url'=>'/community-forum-file.php?id='.(int)$file['id'],
        'thumbnail'=>'/community-forum-file.php?id='.(int)$file['id'].'&thumb=1','mime'=>$file['mime_type'],'size'=>(int)$file['file_size'],'width'=>(int)$file['width'],'height'=>(int)$file['height']);}
    private function attachmentPath($file) {
        $name=basename($file['stored_name']);return !empty($file['private_storage'])?dirname(BASE_FOLDER).'/konzept-forum-storage/'.$name:BASE_FOLDER.'/uploads/forum/'.$name;
    }
    public function downloadAttachment($id,$thumb=false) {
        $f=$this->one('SELECT * FROM forum_attachment WHERE id=?',array((int)$id));if(!$f)throw new InvalidArgumentException('Anhang nicht gefunden.');
        if($f['post_id']){$p=$this->one('SELECT P.deleted_at,T.board_id FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE P.id=?',array((int)$f['post_id']));if(!$p)throw new InvalidArgumentException('Beitrag nicht gefunden.');$this->requireBoardAccess((int)$p['board_id'],'view');$this->requireBoardAccess((int)$p['board_id'],'read');if($p['deleted_at']&&!$this->canModerate((int)$p['board_id']))throw new InvalidArgumentException('Anhang nicht verfügbar.');}
        elseif((int)$f['user_id']!==$this->uid)throw new InvalidArgumentException('Dieser Anhang gehört zu einem fremden Entwurf.');
        $path=$this->attachmentPath($f);if($thumb&&is_file($path.'.thumb')){$path.='.thumb';$f['mime_type']='image/jpeg';}
        if(!is_file($path))throw new InvalidArgumentException('Datei nicht gefunden.');return array('path'=>$path,'name'=>$f['original_name'],'mime'=>$f['mime_type']);
    }
    private function removeAttachment($input) {
        $this->requireWritable();$f=$this->one('SELECT * FROM forum_attachment WHERE id=? AND user_id=? AND post_id=0',array((int)($input['id']??0),$this->uid));
        if(!$f)throw new InvalidArgumentException('Nur eigene unveröffentlichte Anhänge können hier entfernt werden.');$path=$this->attachmentPath($f);
        $this->query('DELETE FROM forum_attachment WHERE id=? AND user_id=? AND post_id=0',array((int)$f['id'],$this->uid));@unlink($path);@unlink($path.'.thumb');return array('ok'=>true);
    }
    private function cleanupEditor($cfg) {
        if(!$this->tableExists('forum_editor_draft'))return;
        $cut=time()-$cfg['orphan_hours']*3600;
        $files=$this->query('SELECT * FROM forum_attachment WHERE post_id=0 AND created_at<? LIMIT 30',array($cut));$owners=array_unique(array_map('intval',array_column($files,'user_id')));$active=array();
        if($owners)foreach($this->query('SELECT user_id,payload FROM forum_editor_draft WHERE user_id IN ('.implode(',',$owners).') AND updated_at>?',array(time()-$cfg['draft_days']*86400)) as $draft){$payload=json_decode($draft['payload'],true);foreach((array)($payload['attachment_ids']??array()) as $id)$active[$draft['user_id']][(int)$id]=true;}
        foreach($files as $f){if(isset($active[$f['user_id']][$f['id']]))continue;$path=$this->attachmentPath($f);$this->query('DELETE FROM forum_attachment WHERE id=? AND post_id=0',array((int)$f['id']));@unlink($path);@unlink($path.'.thumb');}
        $this->query('DELETE FROM forum_editor_draft WHERE updated_at<?',array(time()-$cfg['draft_days']*86400));
    }
    private function uploadEditor($input,$files) {
        $this->requireWritable();$this->editorReady();$board=(int)($input['board_id']??0);
        foreach(array('view','read','upload') as $right)$this->requireBoardAccess($board,$right);
        $cfg=$this->editorConfig($board);$enabled=$this->one("SELECT setting_value FROM forum_setting WHERE setting_key='uploads_enabled'");
        if($enabled&&$enabled['setting_value']!=='1')throw new InvalidArgumentException('Uploads sind global deaktiviert.');
        $file=$files['image']??$files['file']??null;
        if(!$file||$file['error']!==UPLOAD_ERR_OK||!is_uploaded_file($file['tmp_name']))throw new InvalidArgumentException('Datei konnte nicht hochgeladen werden.');
        $size=(int)filesize($file['tmp_name']);if($size<1||$size>$cfg['max_bytes'])throw new InvalidArgumentException('Dateigröße überschreitet das Limit von '.round($cfg['max_bytes']/1048576,1).' MB.');
        $original=mb_substr(basename(str_replace('\\','/',(string)$file['name'])),0,190);$ext=strtolower(pathinfo($original,PATHINFO_EXTENSION));
        if(!in_array($ext,explode(',',$cfg['file_types']),true))throw new InvalidArgumentException('Dateityp ist nicht freigegeben.');
        $mime=(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$info=@getimagesize($file['tmp_name']);$image=false;$width=0;$height=0;
        if(in_array($ext,array('jpg','jpeg','png','gif','webp'),true)){
            $types=array(IMAGETYPE_JPEG=>array('jpg','jpeg'),IMAGETYPE_PNG=>array('png'),IMAGETYPE_GIF=>array('gif'),IMAGETYPE_WEBP=>array('webp'));
            if(!$cfg['images']||!$info||!isset($types[$info[2]])||!in_array($ext,$types[$info[2]],true))throw new InvalidArgumentException('Datei ist kein freigegebenes Bild.');
            $width=(int)$info[0];$height=(int)$info[1];if($width*$height>24000000||$width>12000||$height>12000)throw new InvalidArgumentException('Bildabmessungen sind zu groß.');$mime=$info['mime'];$image=true;
        }else{
            if(!$cfg['attachments'])throw new InvalidArgumentException('Dateianhänge sind deaktiviert.');
            if($ext==='pdf'&&($mime!=='application/pdf'||file_get_contents($file['tmp_name'],false,null,0,5)!=='%PDF-'))throw new InvalidArgumentException('Ungültiges PDF.');
            if($ext==='txt'){$text=file_get_contents($file['tmp_name']);if(!in_array($mime,array('text/plain','application/octet-stream'),true)||strpos($text,"\0")!==false||!mb_check_encoding($text,'UTF-8'))throw new InvalidArgumentException('Bitte eine gültige UTF-8-Textdatei hochladen.');}
            if(!in_array($ext,array('pdf','txt'),true))throw new InvalidArgumentException('Dieser Dateityp ist nicht unterstützt.');
            $mime=$ext==='txt'?'text/plain':'application/pdf';
        }
        $this->cleanupEditor($cfg);$folder=dirname(BASE_FOLDER).'/konzept-forum-storage';
        if(!is_dir($folder)&&!@mkdir($folder,0700,true))throw new RuntimeException('Geschützter Dateispeicher konnte nicht angelegt werden.');
        if(!is_file($folder.'/.htaccess'))file_put_contents($folder.'/.htaccess',"Require all denied\nDeny from all\n");
        $name=bin2hex(random_bytes(24)).'.bin';$path=$folder.'/'.$name;
        $this->db->connection->begin_transaction();
        try{
            $this->one('SELECT id FROM user WHERE id=? FOR UPDATE',array($this->uid));
            $pending=$this->one('SELECT COUNT(*) amount FROM forum_attachment WHERE user_id=? AND post_id=0',array($this->uid));
            if((int)$pending['amount']>=50)throw new InvalidArgumentException('Zu viele ungenutzte Anhänge. Bitte alte Entwürfe abschließen oder Dateien entfernen.');
            if(!move_uploaded_file($file['tmp_name'],$path))throw new RuntimeException('Datei konnte nicht gespeichert werden.');@chmod($path,0600);
            $this->query('INSERT INTO forum_attachment(user_id,board_id,private_storage,original_name,stored_name,mime_type,file_size,width,height,created_at) VALUES(?,?,1,?,?,?,?,?,?,?)',array($this->uid,$board,$original,$name,$mime,$size,$width,$height,time()));$id=(int)$this->db->connection->insert_id;
            if($image&&function_exists('imagecreatefromstring')){try{$src=@imagecreatefromstring(file_get_contents($path));if($src){$tw=min(480,$width);$th=max(1,(int)round($height*$tw/$width));$dst=imagecreatetruecolor($tw,$th);$white=imagecolorallocate($dst,255,255,255);imagefill($dst,0,0,$white);imagecopyresampled($dst,$src,0,0,0,0,$tw,$th,$width,$height);imagejpeg($dst,$path.'.thumb',82);@chmod($path.'.thumb',0600);imagedestroy($dst);imagedestroy($src);}}catch(Throwable $e){error_log('Forum thumbnail: '.$e->getMessage());}}
            $this->db->connection->commit();
            return array('ok'=>true,'attachment'=>$this->attachmentDescriptor(array('id'=>$id,'original_name'=>$original,'mime_type'=>$mime,'file_size'=>$size,'width'=>$width,'height'=>$height)));
        }catch(Throwable $e){$this->db->connection->rollback();@unlink($path);@unlink($path.'.thumb');throw $e;}
    }
    private function claimEditorAttachments($value,$postId,$boardId) {
        if(!$this->tableExists('forum_attachment'))return;
        $body=$this->one('SELECT body FROM forum_post WHERE id=?',array((int)$postId));
        $ids=array_values(array_unique(array_filter(array_merge(array_map('intval',explode(',',(string)$value)),CommunityForumBBCode::ids($body['body']??'','attach')))));
        if(!$ids)return;$cfg=$this->editorConfig($boardId);
        if(count($ids)>$cfg['max_attachments'])throw new InvalidArgumentException('Zu viele Anhänge.');
        $rows=$this->query('SELECT * FROM forum_attachment WHERE id IN ('.implode(',',$ids).') FOR UPDATE');
        if(count($rows)!==count($ids))throw new InvalidArgumentException('Anhang nicht gefunden.');
        foreach($rows as $file){
            if((int)$file['post_id']===(int)$postId)continue;
            if((int)$file['post_id']>0){$original=$this->one('SELECT T.board_id,P.deleted_at FROM forum_post P JOIN forum_thread T ON T.id=P.thread_id WHERE P.id=?',array((int)$file['post_id']));if(!$original||$original['deleted_at'])throw new InvalidArgumentException('Referenzierter Anhang nicht verfügbar.');$this->requireBoardAccess((int)$original['board_id'],'view');$this->requireBoardAccess((int)$original['board_id'],'read');continue;}
            $this->requireBoardAccess($boardId,'upload');
            if((int)$file['user_id']!==$this->uid||(int)$file['post_id']!==0||(!empty($file['board_id'])&&(int)$file['board_id']!==(int)$boardId))throw new InvalidArgumentException('Anhang gehört nicht zu diesem Beitrag.');
            $image=strpos($file['mime_type'],'image/')===0;if($image?!$cfg['images']:!$cfg['attachments'])throw new InvalidArgumentException('Dieser Anhangtyp ist deaktiviert.');
        }
        $this->query('UPDATE forum_attachment SET post_id=? WHERE user_id=? AND post_id=0 AND id IN ('.implode(',',$ids).')',array((int)$postId,$this->uid));
    }
    private function saveEditorPoll($value,$threadId,$postId,$now) {
        if(!$value)return;$thread=$this->one('SELECT board_id FROM forum_thread WHERE id=?',array($threadId));$cfg=$this->editorConfig((int)$thread['board_id']);
        $first=$this->one('SELECT MIN(id) first_id FROM forum_post WHERE thread_id=?',array($threadId));
        if(!$cfg['polls']||((int)$first['first_id']!==$postId&&!$cfg['reply_polls']))throw new InvalidArgumentException('Umfragen sind hier nicht erlaubt.');
        $poll=json_decode((string)$value,true);if(!is_array($poll))throw new InvalidArgumentException('Ungültige Umfrage.');
        $question=$this->cleanText($poll['question']??'',3,500,'Die Umfragefrage');$options=array();
        foreach((array)($poll['options']??array()) as $option){$option=trim(mb_substr((string)$option,0,255));if($option!=='')$options[]=$option;}
        if(count($options)<2||count($options)>20||count(array_unique($options))!==count($options))throw new InvalidArgumentException('Bitte 2 bis 20 unterschiedliche Antworten angeben.');
        $max=!empty($poll['allow_multiple'])?max(1,min(count($options),(int)($poll['max_choices']??count($options)))):1;
        $ends=max(0,(int)($poll['ends_at']??0));if($ends&&$ends<=$now)throw new InvalidArgumentException('Das Enddatum muss in der Zukunft liegen.');
        $this->query('INSERT INTO forum_poll(thread_id,post_id,question,allow_multiple,public_results,allow_change,show_after_vote,ends_at,created_at,max_choices) VALUES(?,?,?,?,?,?,?,?,?,?)',
            array($threadId,$postId,$question,!empty($poll['allow_multiple'])?1:0,!empty($poll['public_results'])?1:0,!empty($poll['allow_change'])?1:0,!empty($poll['show_after_vote'])?1:0,$ends,$now,$max));
        $pollId=(int)$this->db->connection->insert_id;foreach($options as $i=>$label)$this->query('INSERT INTO forum_poll_option(poll_id,label,sort_order) VALUES(?,?,?)',array($pollId,$label,$i));
    }
    private function closeEditorPoll($input) {
        $this->requireWritable();$p=$this->one('SELECT Q.*,T.board_id,P.user_id FROM forum_poll Q JOIN forum_thread T ON T.id=Q.thread_id JOIN forum_post P ON P.id=Q.post_id WHERE Q.id=?',array((int)($input['poll_id']??0)));
        if(!$p)throw new InvalidArgumentException('Umfrage nicht gefunden.');$this->requireBoardAccess((int)$p['board_id'],'read');
        if((int)$p['user_id']!==$this->uid&&!$this->canModerate((int)$p['board_id']))throw new InvalidArgumentException('Keine Berechtigung.');
        $this->query('UPDATE forum_poll SET closed_at=? WHERE id=?',array(time(),(int)$p['id']));return array('ok'=>true);
    }
    private function pollResults($poll,$board) {
        $poll['can_close']=$this->canModerate($board)||(bool)$this->one('SELECT 1 yes FROM forum_post WHERE id=? AND user_id=?',array((int)$poll['post_id'],$this->uid));
        $own=$this->query('SELECT option_id FROM forum_poll_vote WHERE poll_id=? AND user_id=?',array((int)$poll['id'],$this->uid));$poll['own_votes']=array_map('intval',array_column($own,'option_id'));
        $poll['closed']=!empty($poll['closed_at'])||(!empty($poll['ends_at'])&&time()>=(int)$poll['ends_at']);
        $poll['show_results']=empty($poll['show_after_vote'])||count($own)>0||$poll['closed'];
        $poll['options']=$this->query('SELECT id,label,sort_order FROM forum_poll_option WHERE poll_id=? ORDER BY sort_order,id',array((int)$poll['id']));
        if($poll['show_results']){
            $counts=array();foreach($this->query('SELECT option_id,COUNT(*) amount FROM forum_poll_vote WHERE poll_id=? GROUP BY option_id',array((int)$poll['id'])) as $r)$counts[$r['option_id']]=(int)$r['amount'];
            foreach($poll['options'] as &$option)$option['votes']=$counts[$option['id']]??0;unset($option);
            $poll['total_voters']=(int)($this->one('SELECT COUNT(DISTINCT user_id) amount FROM forum_poll_vote WHERE poll_id=?',array((int)$poll['id']))['amount']??0);
            if($poll['public_results'])$poll['voters']=$this->query('SELECT V.option_id,U.id,U.nick FROM forum_poll_vote V JOIN user U ON U.id=V.user_id WHERE V.poll_id=? ORDER BY V.created_at LIMIT 100',array((int)$poll['id']));
        }return $poll;
    }
}
