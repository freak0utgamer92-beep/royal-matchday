<?php
/** One editorial assignment per existing competition publication log entry. */
final class RmdMatchdayTask {
    private static ?WeakMap $installed=null;
    private static function q(DbConnection $db,string $sql,array $args=[]): array {return RmdSpotlightService::query($db,$sql,$args);}
    public static function ready(DbConnection $db): bool {
        self::$installed??=new WeakMap();
        if (isset(self::$installed[$db->connection])) return true;
        if (!self::q($db,"SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='competition_auto_news_log' AND COLUMN_NAME='deadline'")) return false;
        return self::$installed[$db->connection]=true;
    }
    public static function lockName(DbConnection $db): string {return substr('rmd-matchday:'.RmdTestSeasonCenter::databaseName($db),0,64);}
    public static function locked(DbConnection $db,callable $work) {
        $lock=self::lockName($db);
        if (!(int)(self::q($db,'SELECT GET_LOCK(?,5) acquired',[$lock])[0]['acquired']??0)) throw new DomainException('Die Berichtserstellung läuft bereits. Bitte erneut öffnen.');
        try {return $work();} finally {self::q($db,'SELECT RELEASE_LOCK(?)',[$lock]);}
    }
    public static function editors(DbConnection $db,int $league,int $now): array {
        if (!RmdTeamCenter::ready($db)) return [];
        return self::q($db,"SELECT A.*,U.nick FROM rmd_team_assignment A JOIN user U ON U.id=A.user_id AND U.status='1' JOIN liga L ON L.id=?
            WHERE A.team_role='league_editor' AND A.league_id=L.id AND (A.country='' OR A.country=L.land)
            AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?) AND A.revoked_at=0
            AND COALESCE(NULLIF(L.visibility_mode,''),'active')='active' ORDER BY A.is_substitute,A.id",[$league,$now,$now]);
    }
    public static function completion(DbConnection $db,array $fixtures,int $now): int {
        if (!$fixtures) return 0;
        $ids=array_map('intval',array_column($fixtures,'id'));
        $rows=self::q($db,'SELECT id,berechnet,blocked,decision_type,home_tore,gast_tore,rmd_report_completed_at FROM spiel WHERE id IN ('.implode(',',$ids).')');
        if (count($rows)!==count($ids)) return 0;
        $latest=0;
        foreach($rows as $row) {
            if ((string)$row['berechnet']!=='1' || (string)$row['blocked']==='1' || $row['decision_type']==='abandoned' || $row['home_tore']===null || $row['gast_tore']===null) return 0;
            if (!(int)$row['rmd_report_completed_at']) {
                self::q($db,'UPDATE spiel SET rmd_report_completed_at=? WHERE id=? AND rmd_report_completed_at=0 AND berechnet=1',[$now,(int)$row['id']]);
                $row['rmd_report_completed_at']=$now;
            }
            $latest=max($latest,(int)$row['rmd_report_completed_at']);
        }
        return $latest;
    }
    public static function prepare(WebSoccer $ws,DbConnection $db,array $cfg,string $scope,int $league,string $cup,int $season,string $round,string $kind,array $fixtures,int $event,int $now,string $label,bool $announce=true): array {
        $isReview=$kind==='review';
        $editors=$scope==='league'?self::editors($db,$league,$now):[];
        $scopeId=$scope==='league'?$league:0;
        $task=self::q($db,'SELECT * FROM competition_auto_news_log WHERE scope=? AND scope_id=? AND scope_key=? AND season_id=? AND round_key=? AND kind=?',[$scope,$scopeId,$cup,$season,$round,$kind])[0]??null;
        if ($task && $task['news_ref']!=='') return $task;
        $editor=$editors[0]??null;
        foreach($editors as $candidate) if ((int)($task['editor_user_id']??0)===(int)$candidate['user_id']) {$editor=$candidate;break;}
        $deadline=$isReview?$event+($editor?(int)($cfg['review_editor_hours']??12)*3600:300):$event-86400;
        if ($task && (int)$task['event_at']===$event) $deadline=(int)$task['deadline']?:$deadline;
        if (!$task) {
            self::q($db,'INSERT INTO competition_auto_news_log(scope,scope_id,scope_key,season_id,round_key,kind,created_at,fixture_id,event_at,deadline) VALUES(?,?,?,?,?,?,?,?,?,?)',[$scope,$scopeId,$cup,$season,$round,$kind,$now,(int)$fixtures[0]['id'],$event,$deadline]);
            $task=self::q($db,'SELECT * FROM competition_auto_news_log WHERE id=?',[(int)$db->getLastInsertedId()])[0];
        }
        $changed=(int)$task['editor_user_id']!==(int)($editor['user_id']??0);
        $decision=$changed&&$task['decision']!=='auto'?'pending':$task['decision'];
        if (!$editor && $isReview) $deadline=min($deadline,$event+300);
        self::q($db,'UPDATE competition_auto_news_log SET assignment_id=?,editor_user_id=?,event_at=?,deadline=?,decision=?,fixture_id=? WHERE id=?',[(int)($editor['id']??0),(int)($editor['user_id']??0),$event,$deadline,$decision,(int)$fixtures[0]['id'],(int)$task['id']]);
        if ($changed) RmdTeamCenter::audit($db,(int)($editor['user_id']??$task['editor_user_id']),0,'matchday-task-assignment',['report_task'=>(int)$task['id'],'previous_user'=>(int)$task['editor_user_id'],'user'=>(int)($editor['user_id']??0)]);
        $task=self::q($db,'SELECT * FROM competition_auto_news_log WHERE id=?',[(int)$task['id']])[0];
        if ((int)$task['task_id'] && $editor) self::q($db,'UPDATE rmd_team_task SET assignment_id=?,due_at=? WHERE id=?',[(int)$editor['id'],$deadline,(int)$task['task_id']]);
        if (!$editor && $changed && (int)$task['chat_message_id']) self::q($db,'DELETE FROM community_chat_mention WHERE message_id=?',[(int)$task['chat_message_id']]);
        if ($announce && $editor && $now<$deadline && $decision!=='auto') self::notice($ws,$db,$task,$editor,$cfg,$label,$changed,$now);
        return self::q($db,'SELECT * FROM competition_auto_news_log WHERE id=?',[(int)$task['id']])[0];
    }
    private static function notice(WebSoccer $ws,DbConnection $db,array $task,array $editor,array $cfg,string $label,bool $changed,int $now): void {
        $review=$task['kind']==='review';$event=(int)$task['event_at'];$deadline=(int)$task['deadline'];
        $steps=$review?[$event,$event+(int)($cfg['review_second_hours']??6)*3600,$event+(int)($cfg['review_last_hours']??10)*3600]:[$event-(int)($cfg['preview_reminder_hours']??48)*3600,$event-(int)($cfg['preview_second_hours']??30)*3600,$event-(int)($cfg['preview_last_hours']??26)*3600];
        $step=count(array_filter($steps,static fn($time)=>$time<=$now));
        if (!$step) return;
        $title=($review?'Nachbericht':'Vorbericht').' – '.$label;
        $slug='rmd-'.substr(hash('sha256','league_editor:'.($review?'nachberichte':'vorberichte')),0,16);
        if (!self::q($db,"SELECT slug FROM community_chat_channel WHERE slug=? AND rmd_role='league_editor' AND active=1",[$slug])) return;
        $sender=(int)(self::q($db,"SELECT id FROM user WHERE status='1' ORDER BY id LIMIT 1")[0]['id']??0);
        if (!$sender) return;
        $id=(int)$task['id'];$user=(int)$editor['user_id'];$message=(int)$task['chat_message_id'];
        $text='@'.$editor['nick'].' – '.$title;
        $teamTask=(int)$task['task_id'];
        TrainingCenterService::atomic($db,static function()use($db,$task,$editor,$id,$user,$message,$text,$slug,$sender,$now,$deadline,$title,$teamTask,$step,$changed){
            if (!$teamTask) {
                self::q($db,'INSERT INTO rmd_team_task(assignment_id,title,description,due_at,created_by,created_at) VALUES(?,?,?,?,?,?)',[(int)$editor['id'],mb_substr($title,0,120),'Spieltagsbericht · Chat und Berichtseditor sind verknüpft.',$deadline,$sender,$now]);
                $teamTask=(int)$db->getLastInsertedId();
            } else self::q($db,'UPDATE rmd_team_task SET assignment_id=?,due_at=? WHERE id=?',[(int)$editor['id'],$deadline,$teamTask]);
            if (!$message) {
                self::q($db,'INSERT INTO home_shoutbox_message(channel,user_id,club_id,message,created_at) VALUES(?,?,0,?,?)',[$slug,$sender,$text,$now]);$message=(int)$db->getLastInsertedId();
            } elseif ($changed) self::q($db,'UPDATE home_shoutbox_message SET message=?,updated_at=? WHERE id=?',[$text,$now,$message]);
            if ($changed) self::q($db,'DELETE FROM community_chat_mention WHERE message_id=?',[$message]);
            self::q($db,'INSERT IGNORE INTO community_chat_mention(message_id,user_id,original_name,created_at) VALUES(?,?,?,?)',[$message,$user,$editor['nick'],$now]);
            self::q($db,'UPDATE competition_auto_news_log SET task_id=?,chat_message_id=? WHERE id=?',[$teamTask,$message,$id]);
        });
        if ($changed || (int)$task['reminder_step']<$step) {
            $message=(int)self::q($db,'SELECT chat_message_id FROM competition_auto_news_log WHERE id=?',[$id])[0]['chat_message_id'];
            RmdOfficialNotice::send($db,$user,'bell',$title,$title.' – Veröffentlichungsfrist '.date('d.m. H:i',$deadline),'home','#chat-channel='.rawurlencode($slug).'&chat-message='.$message,true);
            self::q($db,'UPDATE competition_auto_news_log SET reminder_step=? WHERE id=?',[$step,$id]);
        }
    }
    public static function due(array $task,int $now): bool {
        if ($task['news_ref']!=='') return false;
        if ($task['kind']==='review' && $now<(int)$task['event_at']+300) return false;
        return $task['decision']==='auto' || $now>=(int)$task['deadline'];
    }
    public static function existing(DbConnection $db,array $fixtures,string $kind): int {
        $ids=array_map('intval',array_column($fixtures,'id'));if (!$ids)return 0;
        $category=$kind==='review'?LeagueNewsDataService::CAT_SPIELTAG_BERICHT:LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU;
        $row=self::q($db,"SELECT N.id FROM league_news N JOIN league_news_block B ON B.news_id=N.id WHERE N.published=1 AND N.category=? AND B.block_type='match_highlight' AND CAST(JSON_UNQUOTE(JSON_EXTRACT(B.content_json,'$.spiel_id')) AS UNSIGNED) IN (".implode(',',$ids).") GROUP BY N.id HAVING COUNT(DISTINCT CAST(JSON_UNQUOTE(JSON_EXTRACT(B.content_json,'$.spiel_id')) AS UNSIGNED))>=? ORDER BY N.id LIMIT 1",[$category,count($ids)])[0]??null;
        return (int)($row['id']??0);
    }
    public static function recordManual(WebSoccer $ws,DbConnection $db,?array $linked,array $fixtures,int $league,string $kind,int $news,int $thread): void {
        if (!$linked) {
            $first=$fixtures[0];$cup=(string)($first['pokalname']??'');$scope=$cup===''?'league':'cup';
            $round=$scope==='league'?'md:'.$first['spieltag']:CompetitionAutoNewsService::cupRoundKey((string)$first['pokalrunde'],(string)($first['pokalgruppe']??''),(int)$first['spieltag']);
            $cfg=self::q($db,'SELECT * FROM competition_auto_news_cfg WHERE scope=? AND scope_id=? AND scope_key=?',[$scope,$scope==='league'?$league:0,$cup])[0]??[];
            $event=$kind==='review'?self::completion($db,$fixtures,time()):min(array_map('intval',array_column($fixtures,'datum')));
            $linked=self::prepare($ws,$db,$cfg,$scope,$league,$cup,(int)$first['saison_id'],$round,$kind,$fixtures,$event,time(),'',false);
        }
        self::complete($db,(int)$linked['id'],$news,$thread);
    }
    public static function complete(DbConnection $db,int $id,int $news,int $thread): void {
        self::q($db,'UPDATE competition_auto_news_log SET news_ref=?,forum_thread_id=?,last_error=? WHERE id=?',['league:'.$news,$thread,$thread?'':'Forumveröffentlichung ausstehend',$id]);
        if ($thread) self::q($db,'UPDATE rmd_team_task T JOIN competition_auto_news_log L ON L.task_id=T.id SET T.completed_at=? WHERE L.id=?',[time(),$id]);
    }
    public static function fail(DbConnection $db,int $id,Throwable $error): void {self::q($db,'UPDATE competition_auto_news_log SET last_error=? WHERE id=?',[mb_substr($error instanceof DomainException?$error->getMessage():'Veröffentlichung fehlgeschlagen. Der Job versucht es erneut.',0,255),$id]);}
    public static function card(DbConnection $db,int $message,int $uid): ?array {
        if (!self::ready($db)) return null;
        $t=self::q($db,'SELECT T.*,L.name competition,L.logo,U.nick,N.editorial_origin,P.nick publisher FROM competition_auto_news_log T LEFT JOIN liga L ON L.id=T.scope_id LEFT JOIN user U ON U.id=T.editor_user_id LEFT JOIN league_news N ON N.id=CAST(SUBSTRING(T.news_ref,8) AS UNSIGNED) LEFT JOIN user P ON P.id=N.author_user_id WHERE T.chat_message_id=?',[$message])[0]??null;
        if (!$t) return null;
        $allowed=(int)$t['editor_user_id']===$uid && in_array($uid,array_map('intval',array_column(self::editors($db,(int)$t['scope_id'],time()),'user_id')),true);
        $news=(int)substr($t['news_ref'],7);$complete=$news>0&&(int)$t['forum_thread_id']>0;
        return ['id'=>(int)$t['id'],'kind'=>$t['kind'],'competition'=>$t['competition'],'round'=>$t['round_key'],'logo'=>ClubCenterService::asset('uploads/league',$t['logo']??null),'editor'=>$t['nick'],'event_at'=>(int)$t['event_at'],'deadline'=>(int)$t['deadline'],'decision'=>$t['decision'],'draft'=>(int)$t['draft_news_id'],'news'=>$news,'thread'=>(int)$t['forum_thread_id'],'complete'=>$complete,'origin'=>$t['editorial_origin'],'publisher'=>$t['publisher'],'can_act'=>$allowed&&!$news,'error'=>$t['last_error']];
    }
    public static function action(WebSoccer $ws,DbConnection $db,int $message,int $uid,string $decision): array {
        if (!in_array($decision,['manual','auto','open'],true)) throw new DomainException('Unbekannte Berichtsaktion.');
        return self::locked($db,static function()use($ws,$db,$message,$uid,$decision){
            $card=self::card($db,$message,$uid);
            if (!$card || !$card['can_act']) throw new DomainException('Dieser Bericht ist nicht mehr zur Bearbeitung freigegeben.');
            $task=self::q($db,'SELECT * FROM competition_auto_news_log WHERE id=?',[$card['id']])[0];
            if ($decision==='auto') {
                self::q($db,"UPDATE competition_auto_news_log SET decision='auto' WHERE id=?",[$card['id']]);
                if ($task['decision']!=='auto') RmdTeamCenter::audit($db,$uid,$uid,'matchday-task-auto',['report_task'=>$card['id']]);
                return ['ok'=>true];
            }
            if ($task['decision']==='auto') throw new DomainException('Die automatische Erstellung wurde bereits beauftragt.');
            $draft=(int)$task['draft_news_id'];
            if (!$draft) {
                $fixtures=MatchdayReport::fixtures($db,(int)$task['fixture_id']);
                if (!$fixtures) throw new DomainException('Die Begegnungen sind nicht verfügbar.');
                $article=MatchdayReport::draft($fixtures,$card['competition'],$task['kind']==='review');
                $draft=TrainingCenterService::atomic($db,static function()use($db,$task,$article,$uid){
                    $draft=LeagueNewsDataService::insertAutomatedNewsArticle($db,(int)$task['scope_id'],$article['title'],$task['kind']==='review'?LeagueNewsDataService::CAT_SPIELTAG_BERICHT:LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU,$article['blocks'],$uid,'',true,true);
                    if (!$draft) throw new DomainException('Entwurf konnte nicht erstellt werden.');
                    self::q($db,'UPDATE league_news SET published=0 WHERE id=?',[$draft]);
                    self::q($db,"UPDATE competition_auto_news_log SET draft_news_id=?,decision='manual' WHERE id=?",[$draft,(int)$task['id']]);
                    RmdTeamCenter::audit($db,$uid,$uid,'matchday-task-manual',['report_task'=>(int)$task['id'],'draft'=>$draft]);
                    return $draft;
                });
            }
            return ['ok'=>true,'url'=>$ws->getInternalUrl('league-news-edit','newsid='.$draft)];
        });
    }
}

