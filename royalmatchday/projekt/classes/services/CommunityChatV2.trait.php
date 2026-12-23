<?php
trait CommunityChatV2 {
    private $catalog=null,$rolesCache=array(),$settingsCache=null;
    public static function defaults(){return array('enabled'=>true,'max_length'=>2000,'history'=>50,'slowmode'=>3,'uploads'=>true,'max_mb'=>10,'max_files'=>10,'mentions'=>true,'reactions'=>true,'polls'=>true,'edit'=>true,'edit_minutes'=>15,'delete_own'=>true,'max_pins'=>10,'enabled_reactions'=>array('like','heart','laugh','fire','hundred','clap','wow','sad','football','trophy','eyes'),'allowed_types'=>array('png','jpg','jpeg','gif','webp','pdf','txt'));}
    private function config(){if($this->settingsCache===null){$r=$this->query("SELECT setting_value FROM community_chat_setting WHERE setting_key='global'");$this->settingsCache=array_replace(self::defaults(),json_decode($r[0]['setting_value']??'{}',true)?:array());}return $this->settingsCache;}
    private function preferences($uid=null){$r=$this->query('SELECT payload FROM community_chat_preference WHERE user_id=?',array($uid??$this->uid));return array_replace(array('sound'=>false,'highlight'=>true,'compact'=>false,'avatars'=>true,'links'=>true,'autoscroll'=>true,'mention_notify'=>true,'reply_notify'=>true,'collapsed'=>array()),json_decode($r[0]['payload']??'{}',true)?:array());}
    private function loadRoles($ids){$ids=array_values(array_unique(array_filter(array_map('intval',$ids))));if(!$ids)return;foreach($ids as $id)$this->rolesCache[$id]=array();$sqlids=implode(',',$ids);
        foreach($this->query('SELECT UR.user_id,R.* FROM community_chat_user_role UR JOIN community_chat_role R ON R.id=UR.role_id WHERE UR.user_id IN ('.$sqlids.') ORDER BY R.sort_order,R.id') as $r)$this->rolesCache[$r['user_id']][]=$r;
        foreach($this->query("SELECT U.id FROM user U WHERE ".RmdIngameAdmin::condition($this->db,'U')." AND U.id IN ($sqlids)") as $r)array_unshift($this->rolesCache[$r['id']],array('id'=>0,'name'=>'Administrator','color'=>'#C8102E','sort_order'=>0,'permissions'=>'{}'));
    }
    private function roles($id){if(!isset($this->rolesCache[$id]))$this->loadRoles(array($id));return $this->rolesCache[$id]?:array(array('id'=>3,'name'=>'Manager','color'=>'#A8BED8','sort_order'=>50,'permissions'=>'{}'));}
    private function channels(){if($this->catalog===null){$role=$this->query("SHOW COLUMNS FROM community_chat_category LIKE 'rmd_role'")?',K.rmd_role category_role':'';$this->catalog=$this->query('SELECT C.*,K.name category_name,K.icon category_icon,K.color category_color,K.sort_order category_sort,K.permissions category_permissions,K.active category_active'.$role.' FROM community_chat_channel C JOIN community_chat_category K ON K.id=C.category_id ORDER BY K.sort_order,K.id,C.sort_order,C.slug');}return $this->catalog;}
    private function permission($c,$key,$uid=null){$uid=$uid??$this->uid;$roles=$this->roles($uid);
        $role=$c['rmd_role']??'';$categoryRole=$c['category_role']??'';
        if ($role!=='' || $categoryRole!=='') {
            if (RmdIngameAdmin::hasRank($this->db,(int)$uid)) return true;
            $assignments=RmdForumStructure::assignments($this->db,(int)$uid);
            if (!RmdForumStructure::roleAllowed($role,0,'',$assignments,false) || !RmdForumStructure::roleAllowed($categoryRole,0,'',$assignments,false)) return false;
            if ($key==='write' && in_array($c['channel_type'],['announcement','system'],true)) return false;
            return in_array($key,['read','write','react','upload','mention','edit','delete_own'],true);
        }
        if(($uid===$this->uid&&$this->admin)||$roles[0]['name']==='Administrator')return true;
        $allow=in_array($key,array('read','write','react','upload','mention','edit','delete_own'),true);if($key==='write'&&in_array($c['channel_type'],array('announcement','system'),true))$allow=false;
        foreach($roles as $role){$p=json_decode($role['permissions']??'{}',true)?:array();if(($p[$key]??'')==='allow')$allow=true;if(($p[$key]??'')==='deny')return false;}
        foreach(array($c['category_permissions'],$c['permissions']) as $raw){$p=json_decode($raw??'{}',true)?:array();$v=$p['*'][$key]??'inherit';if($v!=='inherit')$allow=$v==='allow';$deny=false;$granted=false;
            foreach($roles as $role){$v=$p['role:'.$role['id']][$key]??'inherit';if($v==='deny')$deny=true;if($v==='allow')$granted=true;}
            if($deny)$allow=false;elseif($granted)$allow=true;$v=$p['user:'.$uid][$key]??'inherit';if($v!=='inherit')$allow=$v==='allow';
        }return $allow;
    }
    private function channel($slug,$uid=null){foreach($this->channels() as $c)if($c['slug']===$slug){if(!$c['active']||!$c['category_active']||!$this->permission($c,'read',$uid))break;return $c;}throw new InvalidArgumentException('Dieser Kanal ist nicht verfügbar.');}
    private function channelConfig($c){return array_replace($this->config(),json_decode($c['settings']??'{}',true)?:array());}
    private function message($id){$r=$this->query('SELECT * FROM home_shoutbox_message WHERE id=? AND deleted_at=0',array($id));if(!$r)throw new InvalidArgumentException('Nachricht nicht vorhanden.');$this->channel($r[0]['channel']);return $r[0];}
    private function visibleSlugs(){return array_values(array_column(array_filter($this->channels(),function($c){return $c['active']&&$c['category_active']&&$this->permission($c,'read');}),'slug'));}
    private function hydrate($rows){if(!$rows)return array();$ids=implode(',',array_map('intval',array_column($rows,'id')));$users=array_column($rows,'user_id');$this->loadRoles(array_merge($users,array($this->uid)));
        $reactions=array();foreach($this->query("SELECT message_id,reaction,COUNT(*) count,MAX(user_id=?) selected FROM community_chat_reaction WHERE message_id IN ($ids) GROUP BY message_id,reaction",array($this->uid)) as $r)$reactions[$r['message_id']][]=$r;
        $book=array_column($this->query("SELECT message_id FROM community_chat_bookmark WHERE user_id=? AND message_id IN ($ids)",array($this->uid)),'message_id');
        $pins=array_column($this->query("SELECT message_id FROM community_chat_pin WHERE message_id IN ($ids)"),'message_id');
        $files=array();foreach($this->query("SELECT id,message_id,original_name,mime_type,file_size FROM community_chat_attachment WHERE message_id IN ($ids)") as $r)$files[$r['message_id']][]=$r;
        $mentions=array();foreach($this->query("SELECT X.message_id,X.original_name,U.id,U.nick FROM community_chat_mention X JOIN user U ON U.id=X.user_id WHERE X.message_id IN ($ids)") as $r)$mentions[$r['message_id']][]=$r;
        $polls=array();foreach($this->query("SELECT * FROM community_chat_poll WHERE message_id IN ($ids)") as $r){$r['options']=array();$polls[$r['message_id']]=$r;}
        foreach($this->query("SELECT O.*,COUNT(V.user_id) count,MAX(CASE WHEN V.user_id=? THEN 1 ELSE 0 END) selected FROM community_chat_poll_option O LEFT JOIN community_chat_poll_vote V ON V.option_id=O.id WHERE O.message_id IN ($ids) GROUP BY O.id,O.message_id,O.label ORDER BY O.id",array($this->uid)) as $r)if(isset($polls[$r['message_id']]))$polls[$r['message_id']]['options'][]=$r;
        foreach($rows as &$r){$c=$this->channel($r['channel']);$cfg=$this->channelConfig($c);$role=$this->roles((int)$r['user_id'])[0];$mod=$this->permission($c,'moderate');$own=(int)$r['user_id']===$this->uid;
            $r['role']=$role['name'];$r['role_color']=$role['color'];$r['reactions']=$reactions[$r['id']]??array();$r['attachments']=$files[$r['id']]??array();$r['mentions']=$mentions[$r['id']]??array();$r['bookmarked']=in_array($r['id'],$book);$r['pinned']=in_array($r['id'],$pins);$r['poll']=$polls[$r['id']]??null;
            $r['can_edit']=$mod||($own&&$cfg['edit']&&$this->permission($c,'edit')&&time()-(int)$r['created_at']<=(int)$cfg['edit_minutes']*60);$r['can_delete']=$mod||($own&&$cfg['delete_own']&&$this->permission($c,'delete_own'));$r['can_moderate']=$mod;$r['can_react']=$cfg['reactions']&&$this->permission($c,'react');
            if (($c['rmd_role']??'')==='league_editor') {
                $r['report_task']=RmdMatchdayTask::card($this->db,(int)$r['id'],$this->uid);
                if ($r['report_task']) {$r['can_edit']=false;$r['can_delete']=false;}
            }
        }unset($r);return $rows;
    }
    private function compactState(array $channel,string $slug,array $config,array $rows,string $known): array {
        $channelList = [];
        $visible = $this->visibleSlugs();
        foreach ($this->channels() as $entry) if (in_array($entry['slug'],$visible,true)) {
            $channelList[] = ['slug'=>$entry['slug'],'name'=>$entry['name']];
        }
        $allowed = array_fill_keys(['id','user_id','user_name','user_picture','club_picture','message','created_at'],true);
        $messages = array_map(static function ($row) use ($allowed) {return array_intersect_key($row,$allowed);},$rows);
        $ids = array_values(array_filter(array_unique(array_map('intval',array_slice(explode(',',$known),0,100)))));
        $confirmed = [];
        if ($ids) {
            $params = implode(',',array_fill(0,count($ids),'?'));
            $confirmed = $this->query("SELECT M.id,M.message FROM home_shoutbox_message M WHERE M.channel=? AND M.deleted_at=0
                AND NOT EXISTS(SELECT 1 FROM community_chat_ignore I WHERE I.user_id=? AND I.ignored_id=M.user_id) AND M.id IN ($params)",
                array_merge([$slug,$this->uid],$ids));
        }
        $live = $slug==='live' ? $this->live() : [];
        return [
            'messages'=>$messages,'confirmed'=>$confirmed,'channels'=>$channelList,'channel'=>$slug,'live'=>$live,
            'online_count'=>(int)UsersDataService::countOnlineUsers($this->ws,$this->db),
            'config'=>['max_length'=>$config['max_length']],
            'can_write'=>!HomeShoutboxService::getMuteUntil($this->db,$this->uid,time())
                && !$channel['archived'] && $channel['channel_type']!=='system' && $this->permission($channel,'write')
        ];
    }
    public function state($input){$cfg=$this->config();if(!$cfg['enabled']&&!$this->admin)throw new InvalidArgumentException('Der Chat ist deaktiviert.');$visible=$this->visibleSlugs();if(!$visible)throw new InvalidArgumentException('Kein Chat-Kanal freigegeben.');
        $slug=(string)($input['channel']??$visible[0]);if($slug==='')$slug=$visible[0];$c=$this->channel($slug);$ccfg=$this->channelConfig($c);$view=(string)($input['view']??'channel');$limit=max(10,min(100,(int)$cfg['history']));$before=max(0,(int)($input['before']??0));$values=array($this->uid);$where='M.deleted_at=0 AND (NOT EXISTS(SELECT 1 FROM community_chat_ignore I WHERE I.user_id=? AND I.ignored_id=M.user_id)';
        if (RmdMatchdayTask::ready($this->db)) $where.=' OR EXISTS(SELECT 1 FROM competition_auto_news_log T WHERE T.chat_message_id=M.id)';
        $where.=')';
        $placeholders=implode(',',array_fill(0,count($visible),'?'));$where.=" AND M.channel IN ($placeholders)";$values=array_merge($values,$visible);
        if(in_array($view,array('search','unread','mentions','bookmarks','overview'),true)){
            if($view==='search'){$search=mb_substr(trim((string)($input['q']??'')),0,200);
                $search=preg_replace_callback('/\b(von|kanal|mit|nach|vor):([^\s]+)/u',function($m)use(&$where,&$values){
                    if($m[1]==='von'){$where.=' AND U.nick=?';$values[]=$m[2];}
                    elseif($m[1]==='kanal'){$where.=' AND (M.channel=? OR M.channel IN(SELECT slug FROM community_chat_channel WHERE name=?))';$values[]=$m[2];$values[]=$m[2];}
                    elseif($m[1]==='mit'&&in_array($m[2],array('bild','datei'),true))$where.=" AND EXISTS(SELECT 1 FROM community_chat_attachment A WHERE A.message_id=M.id".($m[2]==='bild'?" AND A.mime_type LIKE 'image/%'":'').')';
                    elseif(in_array($m[1],array('nach','vor'),true)&&preg_match('/^\d{4}-\d{2}-\d{2}$/',$m[2])){$where.=' AND M.created_at'.($m[1]==='nach'?'>=':'<=') .'?';$values[]=strtotime($m[2].($m[1]==='vor'?' 23:59:59':' 00:00:00'));}
                    return '';
                },$search);$where.=' AND M.message LIKE ?';$values[]='%'.trim($search).'%';}
            elseif($view==='unread'){$where.=' AND M.user_id<>? AND M.id>COALESCE((SELECT last_id FROM community_chat_read WHERE user_id=? AND channel=M.channel),0)';$values[]=$this->uid;$values[]=$this->uid;}
            elseif($view==='mentions'){$where.=' AND EXISTS(SELECT 1 FROM community_chat_mention X WHERE X.message_id=M.id AND X.user_id=?)';$values[]=$this->uid;}
            elseif($view==='bookmarks'){$where.=' AND EXISTS(SELECT 1 FROM community_chat_bookmark B WHERE B.message_id=M.id AND B.user_id=?)';$values[]=$this->uid;}
        }else{$where.=' AND M.channel=?';$values[]=$slug;if($view==='pins')$where.=' AND EXISTS(SELECT 1 FROM community_chat_pin P WHERE P.message_id=M.id)';}
        if($before){$where.=' AND M.id<?';$values[]=$before;}
        $after=max(0,(int)($input['after']??0));
        if($after && $view==='channel' && !$before){$where.=' AND M.id>?';$values[]=$after;}
        $target=max(0,(int)($input['message_id']??0));if($target){$m=$this->message($target);$where='M.channel=? AND M.deleted_at=0 AND M.id>=?';$values=array($m['channel'],max(0,$target-10));$order='ASC';}else $order=$after && !$before && $view==='channel'?'ASC':'DESC';
        $rows=$slug==='live'&&$view==='channel'?array():$this->query("SELECT M.*,U.nick user_name,U.picture user_picture,V.name club_name,V.bild club_picture FROM home_shoutbox_message M JOIN user U ON U.id=M.user_id LEFT JOIN verein V ON V.id=M.club_id WHERE $where ORDER BY M.id $order LIMIT $limit",$values);
        $rows=$order==='DESC'?array_reverse($rows):$rows;
        if (($input['compact']??'') === '1' && $view==='channel' && !$target) {
            return $this->compactState($c,$slug,$ccfg,$rows,(string)($input['known']??''));
        }
        $rows=$this->hydrate($rows);
        $counts=$this->query("SELECT M.channel,COUNT(*) count FROM home_shoutbox_message M LEFT JOIN community_chat_read R ON R.user_id=? AND R.channel=M.channel WHERE M.deleted_at=0 AND M.id>COALESCE(R.last_id,0) AND M.user_id<>? AND M.channel IN ($placeholders) GROUP BY M.channel",array_merge(array($this->uid,$this->uid),$visible));
        $online=array();$seen=array();try{foreach(UsersDataService::getOnlineClubs($this->ws,$this->db,120) as $p){$id=(int)$p['user_id'];if(isset($seen[$id]))continue;$seen[$id]=true;$online[]=array('id'=>$id,'name'=>$p['nick'],'club_id'=>$p['team_id'],'club'=>$p['team_name'],'picture'=>$p['team_picture'],'away'=>time()-(int)$p['lastaction']>300);}}catch(Throwable $e){error_log('Chat online: '.$e->getMessage());}
        $this->loadRoles(array_column($online,'id'));foreach($online as &$p){$r=$this->roles($p['id'])[0];$p['role']=$r['name'];$p['role_color']=$r['color'];$p['role_order']=(int)$r['sort_order'];}unset($p);usort($online,function($a,$b){return ($a['role_order']<=>$b['role_order'])?:strcasecmp($a['name'],$b['name']);});
        $channels=array();foreach($this->channels() as $ch)if(in_array($ch['slug'],$visible,true)){$ch['can_write']=!$ch['archived']&&$ch['channel_type']!=='system'&&$this->permission($ch,'write');$ch['can_moderate']=$this->permission($ch,'moderate');unset($ch['permissions'],$ch['category_permissions']);$channels[]=$ch;}
        $live=array();if($slug==='live')try{$live=$this->live();}catch(Throwable $e){error_log('Chat live: '.$e->getMessage());}
        $firstUnread=$this->query('SELECT MIN(M.id) id FROM home_shoutbox_message M LEFT JOIN community_chat_read R ON R.user_id=? AND R.channel=M.channel WHERE M.channel=? AND M.deleted_at=0 AND M.user_id<>? AND M.id>COALESCE(R.last_id,0)',array($this->uid,$slug,$this->uid));
        $mutedUntil=(int)HomeShoutboxService::getMuteUntil($this->db,$this->uid,time());
        return array('first_unread_id'=>(int)($firstUnread[0]['id']??0),'muted_until'=>$mutedUntil,'messages'=>$rows,'counts'=>$counts,'online'=>$online,'uid'=>$this->uid,'name'=>$this->ws->getUser()->username,'admin'=>$this->admin,'channels'=>$channels,'channel'=>$slug,'view'=>$view,'preferences'=>$this->preferences(),'config'=>$ccfg,'can_write'=>!$mutedUntil&&!$c['archived']&&$c['channel_type']!=='system'&&$this->permission($c,'write'),'can_upload'=>$ccfg['uploads']&&$this->permission($c,'upload'),'can_mention'=>$ccfg['mentions']&&$this->permission($c,'mention'),'watched'=>(bool)$this->query('SELECT user_id FROM community_chat_watch WHERE user_id=? AND channel=?',array($this->uid,$slug)),'locks'=>$this->query("SELECT * FROM community_chat_lock WHERE channel IN ($placeholders)",$visible),'live'=>$live,'ignored'=>array());
    }
    public function mutate($action,$p){$id=max(0,(int)($p['id']??0));$now=time();
        if($action==='preferences'){$pref=$this->preferences();$raw=json_decode((string)($p['payload']??'{}'),true)?:array();foreach(array('sound','highlight','compact','avatars','links','autoscroll','mention_notify','reply_notify') as $key)if(isset($raw[$key]))$pref[$key]=(bool)$raw[$key];if(isset($raw['collapsed']))$pref['collapsed']=array_slice(array_map('intval',(array)$raw['collapsed']),0,100);$this->query('INSERT INTO community_chat_preference(user_id,payload) VALUES(?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)',array($this->uid,json_encode($pref)));return array('ok'=>true);}
        $c=$this->channel((string)($p['channel']??'chat'));$cfg=$this->channelConfig($c);if(!$cfg['enabled']&&!$this->admin)throw new InvalidArgumentException('Der Chat ist deaktiviert.');
        if($action==='report-task') {
            $message=$this->message($id);
            if ($message['channel']!==$c['slug'] || ($c['rmd_role']??'')!=='league_editor') throw new DomainException('Ungültiger Berichtsauftrag.');
            $result=RmdMatchdayTask::action($this->ws,$this->db,$id,$this->uid,(string)($p['decision']??''));
            return $result;
        }
        if ($id && in_array($action,['edit','delete','move'],true) && RmdMatchdayTask::ready($this->db) && $this->query('SELECT id FROM competition_auto_news_log WHERE chat_message_id=?',[$id])) throw new DomainException('Die System-Aufgabenkarte wird über die Berichtsfunktion verwaltet.');
        if($action==='mentions'||$action==='members'){if($action==='mentions'&&(!$cfg['mentions']||!$this->permission($c,'mention')))throw new InvalidArgumentException('Erwähnungen sind deaktiviert.');$q=mb_substr(trim((string)($p['q']??'')),0,50);if($q===''&&$action==='mentions')return array('users'=>array());$users=$this->query("SELECT id,nick name FROM user WHERE status='1' AND nick LIKE ? ORDER BY nick LIMIT 20",array($q.'%'));$this->loadRoles(array_column($users,'id'));return array('users'=>array_values(array_filter($users,function($u)use($c){return $this->permission($c,'read',(int)$u['id']);})));}
        if($action==='read'){$max=$this->query('SELECT MAX(id) id FROM home_shoutbox_message WHERE channel=? AND deleted_at=0',array($c['slug']));$this->query('INSERT INTO community_chat_read(user_id,channel,last_id) VALUES(?,?,?) ON DUPLICATE KEY UPDATE last_id=GREATEST(last_id,VALUES(last_id))',array($this->uid,$c['slug'],min($id,(int)$max[0]['id'])));return array('ok'=>true);}
        if($action==='watch'){if(!empty($p['enabled']))$this->query('INSERT IGNORE INTO community_chat_watch VALUES(?,?)',array($this->uid,$c['slug']));else $this->query('DELETE FROM community_chat_watch WHERE user_id=? AND channel=?',array($this->uid,$c['slug']));return array('ok'=>true);}
        if($action==='upload')return $this->upload($c);
        if($action==='remove-attachment'){$r=$this->query('SELECT stored_name FROM community_chat_attachment WHERE id=? AND user_id=? AND message_id=0 AND channel=?',array($id,$this->uid,$c['slug']));if(!$r)throw new InvalidArgumentException('Anhang nicht verfügbar.');$this->query('DELETE FROM community_chat_attachment WHERE id=? AND user_id=? AND message_id=0',array($id,$this->uid));$path=dirname(BASE_FOLDER).'/konzept-chat-storage/'.basename($r[0]['stored_name']);if(is_file($path))unlink($path);return array('ok'=>true);}
        $poll=null;if($action==='poll-create'){if(!$cfg['polls'])throw new InvalidArgumentException('Umfragen deaktiviert.');$question=mb_substr(trim((string)($p['question']??'')),0,255);$options=array_values(array_unique(array_filter(array_map(function($s){return mb_substr(trim($s),0,190);},preg_split('/\r?\n/',(string)($p['options']??''))))));if(!$question||count($options)<2||count($options)>10)throw new InvalidArgumentException('Eine Frage und 2 bis 10 unterschiedliche Antworten erforderlich.');$poll=array('question'=>$question,'options'=>$options);$p['text']='📊 '.$question;$action='post';}
        if($action==='poll-vote'){$m=$this->message($id);$pc=$this->channel($m['channel']);if(!$this->permission($pc,'write')||$pc['archived']||HomeShoutboxService::getMuteUntil($this->db,$this->uid,$now))throw new InvalidArgumentException('Abstimmen nicht erlaubt.');$option=(int)($p['option_id']??0);if(!$this->query('SELECT id FROM community_chat_poll_option WHERE id=? AND message_id=?',array($option,$id)))throw new InvalidArgumentException('Antwort nicht verfügbar.');$this->query('INSERT INTO community_chat_poll_vote VALUES(?,?,?) ON DUPLICATE KEY UPDATE option_id=VALUES(option_id)',array($id,$this->uid,$option));return array('ok'=>true);}
        if($action==='post'||$action==='edit'){
            $text=trim((string)($p['text']??''));if(!mb_check_encoding($text,'UTF-8'))throw new InvalidArgumentException('Ungültige Zeichenkodierung.');$ids=array_values(array_unique(array_map('intval',json_decode((string)($p['mentions']??'[]'),true)?:array())));if(count($ids)>10)throw new InvalidArgumentException('Maximal zehn Erwähnungen pro Nachricht.');
            if(mb_strlen($text)>(int)$cfg['max_length']||($text===''&&empty($p['attachments'])))throw new InvalidArgumentException('Nachricht leer oder zu lang.');
            if(!$this->permission($c,'write')||$c['archived']||$c['channel_type']==='system')throw new InvalidArgumentException('Hier darfst du keine Nachrichten schreiben.');
            if(HomeShoutboxService::getMuteUntil($this->db,$this->uid,$now))throw new InvalidArgumentException('Dein Chat-Zugang ist stummgeschaltet.');
            $locks=$this->query('SELECT locked FROM community_chat_lock WHERE channel=?',array($c['slug']));if(!empty($locks[0]['locked']))throw new InvalidArgumentException('Dieser Kanal ist gesperrt.');
            $this->db->connection->begin_transaction();try{
                $this->query('SELECT id FROM user WHERE id=? FOR UPDATE',array($this->uid));
                if($action==='edit'){$m=$this->message($id);$c=$this->channel($m['channel']);$cfg=$this->channelConfig($c);if(!$this->permission($c,'moderate')&&((int)$m['user_id']!==$this->uid||!$cfg['edit']||!$this->permission($c,'edit')||$now-(int)$m['created_at']>(int)$cfg['edit_minutes']*60))throw new InvalidArgumentException('Bearbeiten nicht erlaubt.');if(mb_strlen($text)>(int)$cfg['max_length'])throw new InvalidArgumentException('Nachricht zu lang.');$this->query('UPDATE home_shoutbox_message SET message=?,updated_at=? WHERE id=?',array($text,$now,$id));$this->log('edit',$id,'Beitragsänderung: '.$m['message']);}
                else{$last=$this->query('SELECT message,created_at,channel FROM home_shoutbox_message WHERE user_id=? ORDER BY id DESC LIMIT 10',array($this->uid));if($last&&$now-(int)$last[0]['created_at']<max(1,(int)$cfg['slowmode']))throw new InvalidArgumentException('Slowmode: Bitte vor der nächsten Nachricht kurz warten.');$flood=0;foreach($last as $m){if($now-(int)$m['created_at']<60)$flood++;if($m['message']===$text&&$now-(int)$m['created_at']<300)throw new InvalidArgumentException('Diese Nachricht wurde gerade bereits gesendet.');}if($flood>=10)throw new InvalidArgumentException('Bitte eine Minute warten.');
                    $reply=max(0,(int)($p['reply_to']??0));if($reply){$r=$this->message($reply);if($r['channel']!==$c['slug'])throw new InvalidArgumentException('Antwort gehört zu einem anderen Kanal.');}
                    $club=(int)$this->ws->getUser()->getClubId($this->ws,$this->db);$this->query('INSERT INTO home_shoutbox_message(channel,user_id,club_id,message,created_at,reply_to) VALUES(?,?,?,?,?,?)',array($c['slug'],$this->uid,$club,$text,$now,$reply));$id=(int)$this->db->connection->insert_id;
                }
                $files=array_values(array_unique(array_filter(array_map('intval',json_decode((string)($p['attachments']??'[]'),true)?:array()))));if(count($files)>(int)$cfg['max_files'])throw new InvalidArgumentException('Zu viele Anhänge.');if($files&&(!$cfg['uploads']||!$this->permission($c,'upload')))throw new InvalidArgumentException('Anhänge nicht erlaubt.');
                foreach($files as $file){$f=$this->query('SELECT id FROM community_chat_attachment WHERE id=? AND user_id=? AND channel=? AND message_id=0 FOR UPDATE',array($file,$this->uid,$c['slug']));if(!$f)throw new InvalidArgumentException('Anhang nicht verfügbar.');$this->query('UPDATE community_chat_attachment SET message_id=? WHERE id=?',array($id,$file));}
                if($ids&&(!$cfg['mentions']||!$this->permission($c,'mention')))throw new InvalidArgumentException('Erwähnungen deaktiviert.');$this->loadRoles($ids);$added=array();foreach($ids as $uid){if($uid===$this->uid||!$this->permission($c,'read',$uid))continue;$exists=$this->query('SELECT nick FROM user WHERE id=?',array($uid));if(!$exists||!preg_match('~(?<![\p{L}\p{N}_-])@'.preg_quote($exists[0]['nick'],'~').'(?![\p{L}\p{N}_-])~iu',$text))continue;$this->query('INSERT IGNORE INTO community_chat_mention(message_id,user_id,original_name,created_at) VALUES(?,?,?,?)',array($id,$uid,$exists[0]['nick'],$now));if($this->lastAffected===1)$added[]=$uid;}
                if($poll){$this->query('INSERT INTO community_chat_poll VALUES(?,?)',array($id,$poll['question']));foreach($poll['options'] as $label)$this->query('INSERT INTO community_chat_poll_option(message_id,label) VALUES(?,?)',array($id,$label));}
                $this->db->connection->commit();
            }catch(Throwable $e){$this->db->connection->rollback();throw $e;}
            foreach($added as $uid)try{if($this->preferences($uid)['mention_notify'])NotificationsDataService::createNotification($this->ws,$this->db,$uid,'Du wurdest im Community Chat erwähnt',array(),'chat-mention','home','#chat-channel='.rawurlencode($c['slug']).'&chat-message='.$id);}catch(Throwable $e){error_log('Chat notification: '.$e->getMessage());}
            if($action==='post'){
                $watchers=array_map('intval',array_column($this->query('SELECT user_id FROM community_chat_watch WHERE channel=? AND user_id<>?',array($c['slug'],$this->uid)),'user_id'));
                if(!empty($reply)&&!empty($r['user_id'])&&(int)$r['user_id']!==$this->uid&&$this->preferences((int)$r['user_id'])['reply_notify'])$watchers[]=(int)$r['user_id'];
                $watchers=array_values(array_unique($watchers));$this->loadRoles($watchers);
                foreach($watchers as $uid)try{if(!in_array($uid,$added,true)&&$this->permission($c,'read',$uid))NotificationsDataService::createNotification($this->ws,$this->db,$uid,'Neue Nachricht in einem beobachteten Chat-Kanal',array(),'chat-watch','home','#chat-channel='.rawurlencode($c['slug']).'&chat-message='.$id);}catch(Throwable $e){error_log('Chat watch notification: '.$e->getMessage());}
            }
            return array('ok'=>true,'id'=>$id);
        }
        if(in_array($action,array('react','report','delete','bookmark','pin','move'),true)){$m=$this->message($id);$c=$this->channel($m['channel']);$cfg=$this->channelConfig($c);$mod=$this->permission($c,'moderate');
            if($action==='react'){if(!$cfg['reactions']||!$this->permission($c,'react'))throw new InvalidArgumentException('Reaktionen deaktiviert.');$reaction=(string)($p['reaction']??'');if(!in_array($reaction,$cfg['enabled_reactions'],true))throw new InvalidArgumentException('Unbekannte Reaktion.');if(!empty($p['remove']))$this->query('DELETE FROM community_chat_reaction WHERE message_id=? AND user_id=? AND reaction=?',array($id,$this->uid,$reaction));else $this->query('INSERT IGNORE INTO community_chat_reaction(message_id,user_id,reaction) VALUES(?,?,?)',array($id,$this->uid,$reaction));}
            elseif($action==='bookmark'){if(!empty($p['remove']))$this->query('DELETE FROM community_chat_bookmark WHERE user_id=? AND message_id=?',array($this->uid,$id));else $this->query('INSERT IGNORE INTO community_chat_bookmark VALUES(?,?)',array($this->uid,$id));}
            elseif($action==='report'){$reason=mb_substr(trim((string)($p['reason']??'')),0,500);if(!$reason)throw new InvalidArgumentException('Bitte Meldegrund angeben.');$this->query('INSERT INTO home_shoutbox_report(message_id,channel,reporter_user_id,created_at) SELECT ?,?,?,? WHERE NOT EXISTS(SELECT 1 FROM home_shoutbox_report WHERE message_id=? AND reporter_user_id=?)',array($id,$c['slug'],$this->uid,$now,$id,$this->uid));$this->log('report',$id,$reason);}
            elseif($action==='delete'){if(!$mod&&((int)$m['user_id']!==$this->uid||!$cfg['delete_own']||!$this->permission($c,'delete_own')))throw new InvalidArgumentException('Löschen nicht erlaubt.');$this->query('UPDATE home_shoutbox_message SET deleted_at=? WHERE id=?',array($now,$id));$this->log('delete',$id,'Ausgeblendet; Inhalt bleibt für Moderation erhalten.');}
            elseif($action==='pin'){if(!$mod)throw new InvalidArgumentException('Keine Moderationsberechtigung.');if(!empty($p['remove']))$this->query('DELETE FROM community_chat_pin WHERE message_id=?',array($id));else{$n=$this->query('SELECT COUNT(*) n FROM community_chat_pin WHERE channel=?',array($c['slug']));if((int)$n[0]['n']>=(int)$cfg['max_pins'])throw new InvalidArgumentException('Maximale Zahl angehefteter Nachrichten erreicht.');$this->query('INSERT IGNORE INTO community_chat_pin VALUES(?,?,?,?)',array($id,$c['slug'],$this->uid,$now));}$this->log('pin',$id,$c['slug']);}
            else {if(!$mod)throw new InvalidArgumentException('Keine Moderationsberechtigung.');$to=$this->channel((string)($p['destination']??''));if(!$this->permission($to,'moderate'))throw new InvalidArgumentException('Keine Rechte im Zielkanal.');$this->db->connection->begin_transaction();try{$this->query('UPDATE home_shoutbox_message SET channel=? WHERE id=?',array($to['slug'],$id));$this->query('UPDATE community_chat_attachment SET channel=? WHERE message_id=?',array($to['slug'],$id));$this->query('UPDATE community_chat_pin SET channel=? WHERE message_id=?',array($to['slug'],$id));$this->query('DELETE FROM community_chat_mention WHERE message_id=?',array($id));$this->log('move',$id,$m['channel'].' → '.$to['slug']);$this->db->connection->commit();}catch(Throwable $e){$this->db->connection->rollback();throw $e;}}return array('ok'=>true);
        }
        if($action==='ignore'){if($id===$this->uid)throw new InvalidArgumentException('Du kannst dich nicht selbst blockieren.');if(!empty($p['undo']))$this->query('DELETE FROM community_chat_ignore WHERE user_id=? AND ignored_id=?',array($this->uid,$id));else $this->query('INSERT IGNORE INTO community_chat_ignore VALUES(?,?)',array($this->uid,$id));return array('ok'=>true);}
        if(!$this->permission($c,'moderate'))throw new InvalidArgumentException('Keine Moderationsberechtigung.');
        if($action==='lock')$this->query('INSERT INTO community_chat_lock VALUES(?,?) ON DUPLICATE KEY UPDATE locked=VALUES(locked)',array($c['slug'],!empty($p['locked'])?1:0));
        elseif($action==='warn'||$action==='mute'){$reason=mb_substr(trim((string)($p['reason']??'')),0,255);if(!$id||!$reason||!$this->query('SELECT id FROM user WHERE id=?',array($id)))throw new InvalidArgumentException('Manager und Begründung erforderlich.');$targetRoles=$this->roles($id);if(!$this->admin&&$targetRoles[0]['name']==='Administrator')throw new InvalidArgumentException('Administrator geschützt.');if($action==='mute'){$duration=(int)($p['duration']??3600);if(!in_array($duration,array(0,3600,86400,604800,2147483647),true))throw new InvalidArgumentException('Ungültige Dauer.');HomeShoutboxService::muteUser($this->db,$id,$duration===0?0:($duration===2147483647?$duration:$now+$duration),$reason,$this->uid,$now);}}
        else throw new InvalidArgumentException('Unbekannte Aktion.');$this->log($action,$id,($p['reason']??'').' '.$c['slug']);
        if(in_array($action,array('warn','mute'),true))try{NotificationsDataService::createNotification($this->ws,$this->db,$id,'Moderationshinweis für deinen Community Chat',array(),'chat-moderation','home','#chat-channel='.rawurlencode($this->permission($c,'read',$id)?$c['slug']:'chat'));}catch(Throwable $e){error_log('Chat moderation notification: '.$e->getMessage());}
        return array('ok'=>true);
    }
    private function upload($c){$cfg=$this->channelConfig($c);if(!$cfg['uploads']||!$this->permission($c,'upload')||!$this->permission($c,'write')||$c['archived'])throw new InvalidArgumentException('Uploads sind hier nicht erlaubt.');if(HomeShoutboxService::getMuteUntil($this->db,$this->uid,time()))throw new InvalidArgumentException('Chat-Zugang stummgeschaltet.');
        $f=$_FILES['file']??null;if(!$f||$f['error']!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name']))throw new InvalidArgumentException('Datei konnte nicht hochgeladen werden.');$size=filesize($f['tmp_name']);if(!$size||$size>min(20,max(1,(int)$cfg['max_mb']))*1048576)throw new InvalidArgumentException('Datei ist zu groß.');
        $count=$this->query('SELECT COUNT(*) n FROM community_chat_attachment WHERE user_id=? AND message_id=0 AND created_at>?',array($this->uid,time()-86400));if((int)$count[0]['n']>=max(1,(int)$cfg['max_files'])*3)throw new InvalidArgumentException('Zu viele unveröffentlichte Anhänge.');$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));$allowed=array('image/png'=>array('png'),'image/jpeg'=>array('jpg','jpeg'),'image/webp'=>array('webp'),'image/gif'=>array('gif'),'application/pdf'=>array('pdf'),'text/plain'=>array('txt'));if(!isset($allowed[$mime])||!in_array($ext,$allowed[$mime],true)||!in_array($ext,$cfg['allowed_types'],true))throw new InvalidArgumentException('Nur PNG, JPG, WebP, GIF, PDF und TXT erlaubt.');
        if(strpos($mime,'image/')===0){$dim=@getimagesize($f['tmp_name']);if(!$dim||$dim[0]*$dim[1]>40000000)throw new InvalidArgumentException('Ungültiges oder zu großes Bild.');}
        if($mime==='application/pdf'&&file_get_contents($f['tmp_name'],false,null,0,5)!=='%PDF-')throw new InvalidArgumentException('Ungültiges PDF.');if($mime==='text/plain'&&!mb_check_encoding(file_get_contents($f['tmp_name']),'UTF-8'))throw new InvalidArgumentException('Textdatei muss UTF-8 enthalten.');
        $dir=dirname(BASE_FOLDER).'/konzept-chat-storage';if(!is_dir($dir)&&!mkdir($dir,0700,true))throw new RuntimeException('Anhangspeicher nicht verfügbar.');$name=bin2hex(random_bytes(24)).'.bin';if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name))throw new RuntimeException('Speichern fehlgeschlagen.');
        try{$this->query('INSERT INTO community_chat_attachment(user_id,channel,original_name,stored_name,mime_type,file_size,created_at) VALUES(?,?,?,?,?,?,?)',array($this->uid,$c['slug'],mb_substr(basename($f['name']),0,190),$name,$mime,$size,time()));}catch(Throwable $e){unlink($dir.'/'.$name);throw $e;}return array('ok'=>true,'attachment'=>array('id'=>(int)$this->db->connection->insert_id,'original_name'=>basename($f['name']),'mime_type'=>$mime,'file_size'=>$size));
    }
    public function attachment($id){$r=$this->query('SELECT * FROM community_chat_attachment WHERE id=?',array((int)$id));if(!$r)throw new InvalidArgumentException('Anhang nicht verfügbar.');$f=$r[0];$this->channel($f['channel']);if($f['message_id'])$this->message($f['message_id']);elseif((int)$f['user_id']!==$this->uid)throw new InvalidArgumentException('Anhang nicht verfügbar.');return $f;}
}
