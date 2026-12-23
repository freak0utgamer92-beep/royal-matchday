<?php
require_once __DIR__.'/FmPadSchema.class.php';
/** fmPad adapters: existing game records remain the single source of truth. */
class FmPadService {
    private $db,$ws,$i18n,$uid,$club,$config,$columns=array(),$competitions=null;
    public function __construct($db,$ws,$i18n=null) {
        $this->db=$db;$this->ws=$ws;$this->i18n=$i18n;$this->uid=(int)$ws->getUser()->id;
        if(!$this->uid)throw new InvalidArgumentException('Bitte zuerst einloggen.');
        $this->club=(int)$ws->getUser()->getClubId($ws,$db);$db->connection->set_charset('utf8mb4');
        $r=$this->q("SELECT payload FROM fmpad_setting WHERE setting_key='global'");
        $this->config=array_replace(FmPadSchema::defaults(),json_decode($r[0]['payload']??'{}',true)?:array());
        if(!$this->config['enabled']&&!$ws->getUser()->isAdmin())throw new InvalidArgumentException('Das fmPad ist derzeit deaktiviert.');
    }
    private function canUseAwardStudio(): bool {
        require_once __DIR__.'/FmtvAwardTestStudio.class.php';
        return FmtvAwardTestStudio::canUseFrontend($this->db,$this->ws->getUser());
    }
    private function q($sql,$args=array()) {
        $s=$this->db->connection->prepare($sql);if(!$s)throw new RuntimeException('fmPad-Datenbank nicht verfügbar. Bitte Migration 202611060001 prüfen.');
        if($args)$s->bind_param(str_repeat('s',count($args)),...$args);
        $s->execute();$r=$s->get_result();$out=$r?$r->fetch_all(MYSQLI_ASSOC):array();$s->close();return $out;
    }
    private function cols($table) {
        if(!isset($this->columns[$table])){$this->columns[$table]=array();$r=$this->db->connection->query("SHOW COLUMNS FROM `$table`");if($r){while($c=$r->fetch_assoc())$this->columns[$table][]=$c['Field'];$r->free();}}
        return $this->columns[$table];
    }
    private function text($s){return html_entity_decode(strip_tags((string)$s),ENT_QUOTES,'UTF-8');}
    public function apps() {
        $apps = $this->q('SELECT * FROM fmpad_app WHERE enabled=1'.($this->ws->getUser()->isAdmin()?'':' AND admin_only=0')
            .(FmtvService::ready($this->db)?'':" AND app_id<>'fmtv'").' ORDER BY page,sort_order,app_id');
        foreach ($apps as &$app) {
            if ($app['app_id']==='mail' && $app['name']==='E-Mail') $app['name'] = 'fmMail';
        }
        return $apps;
    }
    public function assertApp($id) {
        foreach($this->apps() as $app)if($app['app_id']===$id){if($app['maintenance'])throw new InvalidArgumentException('Diese App wird gerade gewartet.');return;}
        throw new InvalidArgumentException('Diese App ist nicht freigegeben.');
    }
    private function available($id){try{$this->assertApp($id);return true;}catch(InvalidArgumentException $e){return false;}}
    public function preferences(){ $r=$this->q('SELECT payload FROM fmpad_preference WHERE user_id=?',array($this->uid));return array_replace(array('wallpaper'=>'stadium','order'=>array(),'hidden_widgets'=>array()),json_decode($r[0]['payload']??'{}',true)?:array()); }
    public function favorites(){return $this->config['favorites']?$this->q('SELECT kind,target,notify FROM fmpad_favorite WHERE user_id=?',array($this->uid)):array();}
    private function negotiations() {
        $model = new TransferOffersModel($this->db, $this->i18n, $this->ws);
        return $model->activeRoomSummaries($this->club, $this->uid);
    }
    private function transferArchive(): array {
        $archive = array_column(TransferNegotiationService::archiveForClub($this->db,$this->club),null,'offer_id');
        $closed = $this->q("SELECT O.id offer_id,COALESCE(NULLIF(P.kunstname,''),CONCAT_WS(' ',P.vorname,P.nachname)) player,
            S.name seller,B.name buyer,IF(O.loan_enabled='1',O.loan_fee,O.offer_amount) amount,
            IF(O.rejected_date>0,O.rejected_date,O.expires_at) archived_at,
            CASE WHEN O.rejection_code='cancelled' THEN 'cancelled' WHEN O.rejected_date>0 AND O.rejection_code<>'expired' THEN 'rejected' ELSE 'expired' END status
            FROM transfer_offer O JOIN spieler P ON P.id=O.player_id JOIN verein S ON S.id=O.receiver_club_id
            JOIN verein B ON B.id=O.sender_club_id WHERE (O.receiver_club_id=? OR O.sender_club_id=?)
            AND (O.rejected_date>0 OR (O.expires_at>0 AND O.expires_at<=? AND COALESCE(O.admin_status,'')<>'pending'))
            ORDER BY archived_at DESC,O.id DESC LIMIT 100",[$this->club,$this->club,getNowAsTimestamp()]);
        foreach ($closed as $row) $archive[(int)$row['offer_id']] ??= $row;
        $cycles = $archive ? $this->q("SELECT name,start_date,COALESCE(NULLIF(completed_at,0),planned_end_date) end_date,status
            FROM season_cycle WHERE start_date>0 AND status IN ('active','completed') ORDER BY start_date DESC,id DESC") : [];
        foreach ($archive as &$row) {
            if (($row['reason'] ?? '')==='cancelled') $row['status']='cancelled';
            foreach ($cycles as $cycle) {
                $at = (int) $row['archived_at'];
                if ($at >= (int)$cycle['start_date'] && ($cycle['status']==='active' || $at <= (int)$cycle['end_date'])) {
                    $row['season'] = $cycle['name'];
                    break;
                }
            }
        }
        unset($row);
        usort($archive,static fn($a,$b)=>[(int)$b['archived_at'],(int)$b['offer_id']] <=> [(int)$a['archived_at'],(int)$a['offer_id']]);
        return $archive;
    }
    private function assertNegotiationClub(): void {
        if (!getConfig('transferoffers_enabled') || !TransferNegotiationService::managesClub($this->db,$this->club,$this->uid)) {
            throw new InvalidArgumentException('Für Verhandlungen brauchst du einen eigenen Verein.');
        }
    }
    private function transferPreferences(): array {
        $data = ['templates'=>[],'watch'=>[]];
        foreach ($this->q("SELECT kind,target FROM fmpad_favorite WHERE user_id=? AND kind='transfer_watch' ORDER BY target",[$this->uid]) as $row) {
            $data['watch'][] = (int) $row['target'];
        }
        $data['templates'] = $this->preferences()['transfer_templates'] ?? [];
        $data['watched_players'] = $data['watch'] ? $this->q("SELECT P.id,COALESCE(NULLIF(P.kunstname,''),CONCAT_WS(' ',P.vorname,P.nachname)) name,V.name club
            FROM spieler P LEFT JOIN verein V ON V.id=P.verein_id WHERE P.id IN (".implode(',',array_fill(0,count($data['watch']),'?')).") AND P.status=1 ORDER BY name", $data['watch']) : [];
        return $data;
    }
    public function read($action,$p) {
        switch($action){
        case 'bootstrap':
            $rooms = $this->available('transfers') ? $this->negotiations() : [];
            $transferMail = $this->available('mail') && $this->available('transfers')
                ? MessagesDataService::countInboxMessagesWithFilter($this->ws,$this->db,'transfers','',['state'=>'unread']) : 0;
            $tasks=ManagerPhoneService::listTasks($this->db,$this->uid,'all');
            $today=$this->available('score')?$this->matches(date('Y-m-d')):array();
            $next=$this->club&&$this->available('score')?$this->matchRows('M.datum>=? AND (M.berechnet IS NULL OR M.berechnet<>1) AND (M.home_verein=? OR M.gast_verein=?)',array(time(),$this->club,$this->club),1):array();
            return array('user_id'=>$this->uid,'apps'=>$this->apps(),'config'=>$this->config,'preferences'=>$this->preferences(),'favorites'=>$this->favorites(),
                'context'=>ManagerPhoneService::getManagerContext($this->db,$this->club,$this->ws->getUser()->username),
                'tasks'=>$tasks,'staff_activity'=>StaffCenterService::installed($this->db) ? (new StaffCenterService($this->db,$this->ws))->recent($this->club,$this->uid,3) : [],'next'=>$next[0]??null,'matches'=>array_slice($today,0,5),
                'news'=>$this->available('news')?$this->news(3):array(),'transfers'=>$this->available('transfers')?$this->transfers(3):array(),
                'negotiations'=>array_slice($rooms,0,3),
                'transfer_attention'=>max($transferMail,count(array_filter($rooms,static fn($room)=>$room['action_required'] || $room['unread'] > 0))),
                'transfer_mail_unread'=>$transferMail,
                'notifications'=>$this->available('notifications')?$this->notifications():array(),'time'=>time(),
                'mail_unread'=>$this->available('mail')?MessagesDataService::countUnseenInboxMessages($this->ws,$this->db):0,
                'fmtv_live'=>$this->available('fmtv') && FmtvService::isLive($this->db));
        case 'football-world':
            return (new FootballWorldService($this->db,$this->ws,false))->compact();
        case 'watch':if(!$this->available('score')||!$this->config['notifications'])return array('matches'=>array());$fav=array_filter($this->favorites(),function($f){return !empty($f['notify'])&&$f['kind']==='match';});$ids=array_slice(array_map(function($f){return (string)$f['target'];},$fav),0,100);$senior=array();$youth=array();foreach($ids as $id){if(str_starts_with($id,'y'))$youth[]=(int)substr($id,1);else $senior[]=(int)$id;}$rows=$senior?$this->matchRows('M.id IN ('.implode(',',array_fill(0,count($senior),'?')).')',$senior,100):array();if($youth)$rows=array_merge($rows,$this->youthRows('M.id IN ('.implode(',',array_fill(0,count($youth),'?')).')',$youth));return array('matches'=>$rows);
        case 'fmtv-program':
            $this->assertApp('fmtv');
            $program=FmtvService::program($this->db,$this->uid,$this->ws->getUser()->isAdmin());
            $program['award_studio']=!empty($program['award_studio'])&&$this->canUseAwardStudio();
            return $program;
        case 'fmtv-state':$this->assertApp('fmtv');return FmtvService::state($this->db,(int)($p['id']??0),$this->uid,$this->ws->getUser()->isAdmin(),$this->club,max(-1,(int)($p['after']??-1)));
        case 'fmtv-award-studio':
            $this->assertApp('fmtv');
            require_once __DIR__.'/FmtvAwardTestStudio.class.php';
            $allowed=$this->canUseAwardStudio();
            if (isset($p['roster_search'])) return FmtvAwardTestStudio::players($this->db,$allowed,$p);
            return isset($p['scope']) ? FmtvAwardTestStudio::preview($this->db,$allowed,$p)
                : FmtvAwardTestStudio::options($this->db,$allowed);
        case 'fmtv-test-options':$this->assertApp('fmtv');return FmtvTestStudio::options($this->db,$this->ws->getUser()->isAdmin(),is_string($p['q']??null)?$p['q']:'',is_string($p['competition']??null)?$p['competition']:'',is_string($p['round']??null)?$p['round']:'');
        case 'score':$this->assertApp('score');return array('competitions'=>$this->competitions(),'matches'=>$this->matches($p['date']??date('Y-m-d'),$p),'favorites'=>$this->favorites(),'config'=>$this->config);
        case 'dashboard-score':
            $this->assertApp('score');
            if (in_array($p['tab']??'',['overview','periods','day-tabs'],true)) {
                return $this->dashboardOverview($p['version']??'',$p['tab']);
            }
            $today = date('Y-m-d',getNowAsTimestamp());
            $tab = in_array($p['tab']??'', ['live','today','tomorrow'],true) ? $p['tab'] : 'auto';
            $current = $this->matches($today);
            $live = array_values(array_filter($current,static function ($match) {return $match['status']==='live';}));
            if ($tab==='auto') $tab=$live?'live':'today';
            $day = $tab==='tomorrow' ? date('Y-m-d',strtotime($today.' +1 day')) : $today;
            $display = $tab==='tomorrow' ? $this->matches($day) : ($tab==='live'?$live:$current);
            $display = array_slice($display,0,5);
            $draws = $this->available('fmtv') ? array_slice(FmtvService::dashboardShows($this->db,getNowAsTimestamp()),0,3) : [];
            $version = hash('sha256',serialize([$day,$tab,count($live),$display,$draws]));
            $unchanged = ($p['version']??'')===$version;
            return ['tab'=>$tab,'day'=>$day,'live_count'=>count($live),'version'=>$version,'matches'=>$unchanged?null:$display,'draws'=>$unchanged?null:$draws];
        case 'competitions':$this->assertApp(in_array($p['app']??'',array('tables','statistics','score'),true)?$p['app']:'competitions');return array('competitions'=>$this->competitions());
        case 'match':$this->assertApp('score');return $this->matchDetail($p['id']??0);
        case 'table':$this->assertApp('tables');return $this->table((string)($p['competition']??''),$p);
        case 'notes':$this->assertApp('notes');return array('notes'=>ManagerPhoneService::listNotes($this->db,$this->uid));
        case 'tasks':$this->assertApp('tasks');return ManagerPhoneService::listTasks($this->db,$this->uid,$p['view']??'all');
        case 'calendar':$this->assertApp('calendar');$date=$this->date($p['date']??date('Y-m-d'));$end=strtotime('+1 month',$date);return array('draws'=>$this->available('fmtv')?FmtvService::calendar($this->db,$date,$end):[],'events'=>$this->q('SELECT * FROM fmpad_event WHERE user_id=? AND start_at>=? AND start_at<? ORDER BY start_at LIMIT 200',array($this->uid,$date,$end)),'matches'=>$this->club?$this->matchRows('M.datum>=? AND M.datum<? AND (M.home_verein=? OR M.gast_verein=?)',array($date,$end,$this->club,$this->club),200):array());
        case 'news':$this->assertApp('news');return array('articles'=>$this->news(50));
        case 'article':$this->assertApp(($p['app']??'')==='media'?'media':'news');$r=MediaCenterDataService::getArticle($this->db,(int)($p['id']??0));if(!$r||($r['status']??'')!=='published'||(int)$r['published_at']>time())throw new InvalidArgumentException('Artikel nicht verfügbar.');return array('article'=>$this->article($r));
        case 'transfers':
            $this->assertApp('transfers');
            $hasClub = getConfig('transferoffers_enabled') && TransferNegotiationService::managesClub($this->db,$this->club,$this->uid);
            return ['transfers'=>$this->transfers(100,$p),'negotiations'=>$this->negotiations(),'can_negotiate'=>$hasClub,
                'archive'=>$hasClub ? $this->transferArchive() : [],
                'preferences'=>$hasClub ? $this->transferPreferences() : ['templates'=>[],'watch'=>[]]];
        case 'transfer-preferences':
            $this->assertApp('transfers');
            $this->assertNegotiationClub();
            return $this->transferPreferences();
        case 'transfer-players':
            $this->assertApp('transfers');
            $this->assertNegotiationClub();
            require_once __DIR__.'/RmdHeaderSearch.class.php';
            return ['players'=>array_values(array_filter(RmdHeaderSearch::search($this->ws,$this->db,(string)($p['q'] ?? ''),(int)($p['search_page'] ?? 1))['items'],
                static fn($result)=>$result['type']==='player'))];
        case 'social':$this->assertApp('social');return array('posts'=>$this->publicPosts(SocialFeedDataService::getPosts($this->ws,$this->db,30,max(0,(int)($p['offset']??0)))));
        case 'comments':$this->assertApp('social');$id=(int)($p['id']??0);if(!SocialFeedDataService::getPostForView($this->ws,$this->db,$id))throw new InvalidArgumentException('Beitrag nicht verfügbar.');return array('comments'=>SocialFeedDataService::getCommentsWithReplies($this->ws,$this->db,$id));
        case 'mail':
            $this->assertApp('mail');
            $filter = in_array($p['filter'] ?? '',['all','unread','archive','starred','trash','action','transfers'],true) ? $p['filter'] : 'all';
            $offset = max(0,min(100000,(int)($p['offset'] ?? 0)));
            $messages = MessagesDataService::getInboxMessagesWithFilter($this->ws,$this->db,$offset,30,$filter);
            foreach ($messages as &$message) {
                MessagesDataService::enrichInboxMessageForUi($message);
                $message = array_intersect_key($message,array_flip(['message_id','subject','sender_name','date','seen','inbox_avatar_file','inbox_avatar_folder','inbox_preview','inbox_action_required']));
            }
            unset($message);
            return ['messages'=>$messages,'unread'=>MessagesDataService::countUnseenInboxMessages($this->ws,$this->db)];
        case 'letter':$this->assertApp('mail');$m=MessagesDataService::getMessageById($this->ws,$this->db,(int)($p['id']??0));if(!$m)throw new InvalidArgumentException('Nachricht nicht verfügbar.');MessagesDataService::enrichMailboxDetail($this->ws,$this->db,$m);$m['content']=$this->text($m['inbox_content_visible']);return array('message'=>$m);
        case 'notifications':$this->assertApp('notifications');return array('notifications'=>$this->notifications());
        case 'favorites':$this->assertApp('favorites');return array('favorites'=>$this->favoriteDetails());
        case 'history':$this->assertApp('history');if(!$this->config['history'])throw new InvalidArgumentException('Historie deaktiviert.');return array('seasons'=>$this->q('SELECT S.id,S.name,S.liga_id,L.name league FROM saison S JOIN liga L ON L.id=S.liga_id WHERE S.beendet=1 ORDER BY S.id DESC LIMIT 100'),'competitions'=>$this->competitions());
        case 'statistics':$this->assertApp('statistics');return $this->statistics($p);
        case 'awards':$this->assertApp('awards');return array('awards'=>$this->awards());
        case 'media':$this->assertApp('media');return array('articles'=>array_values(array_filter($this->news(50),function($r){return !empty($r['image']);})));
        default:throw new InvalidArgumentException('Unbekannte fmPad-Ansicht.');
        }
    }
    private function dashboardOverview($previousVersion, string $mode): array {
        $periods = $mode !== 'overview';
        $splitToday = $mode === 'day-tabs';
        $now = getNowAsTimestamp();
        $live = array_filter($this->matchRows('M.datum>? AND M.datum<=? AND M.minutes>0',[$now-10800,$now],500),
            static fn($match) => $match['status']==='live');
        $tomorrow = strtotime('tomorrow',$now);
        $before = $periods ? ' AND M.datum<?' : '';
        $youthBefore = $periods ? ' AND M.matchdate<?' : '';
        $range = $periods ? [$now,$tomorrow] : [$now];
        $upcoming = array_merge(
            $this->matchRows("M.datum>=? AND (M.berechnet IS NULL OR M.berechnet<>'1')".$before,$range,500),
            $this->youthRows('M.matchdate>=? AND COALESCE(M.simulated,0)<>1'.$youthBefore,$range)
        );
        $upcoming = array_filter($upcoming,static fn($match) => $match['status']==='scheduled');
        usort($upcoming,static fn($a,$b) => $a['timestamp'] <=> $b['timestamp'] ?: strcmp((string)$a['id'],(string)$b['id']));

        $since = $splitToday ? ' AND M.datum>=?' : '';
        $youthSince = $splitToday ? ' AND M.matchdate>=?' : '';
        $resultRange = $splitToday ? [$now,strtotime('today',$now)] : [$now];
        $recent = array_merge(
            $this->matchRows("M.datum<=? AND M.berechnet='1'".$since,$resultRange,500,true),
            $this->youthRows('M.matchdate<=? AND M.simulated=1'.$youthSince,$resultRange,'all',true)
        );
        $recent = array_filter($recent,static fn($match) => $match['status']==='finished');
        usort($recent,static fn($a,$b) => $b['timestamp'] <=> $a['timestamp'] ?: strcmp((string)$b['id'],(string)$a['id']));

        if ($periods) {
            $tomorrowMatches = array_filter($this->matches(date('Y-m-d',$tomorrow)),
                static fn($match) => $match['status']==='scheduled');
            usort($tomorrowMatches,static fn($a,$b) => $a['timestamp'] <=> $b['timestamp'] ?: strcmp((string)$a['id'],(string)$b['id']));
            $lists = ['live'=>array_slice($live,0,5),'tomorrow'=>array_slice($tomorrowMatches,0,5)];
            if ($splitToday) {
                $lists['today-upcoming'] = array_slice($upcoming,0,5);
                $lists['today-results'] = array_slice($recent,0,5);
            } else {
                $today = array_slice($upcoming,0,$recent ? 3 : 5);
                $lists['today'] = array_slice(array_merge($today,$recent),0,5);
            }
        } else {
            $lists = ['upcoming'=>array_slice(array_merge($live,$upcoming),0,5),'recent'=>array_slice($recent,0,5)];
        }
        $draws = $this->available('fmtv') ? array_slice(FmtvService::dashboardShows($this->db,$now),0,3) : [];
        $version = hash('sha256',serialize([$lists,$draws,count($live)]));
        $unchanged = $previousVersion === $version;
        return ['lists'=>$unchanged?null:$lists,'draws'=>$unchanged?null:$draws,'live_count'=>count($live),'version'=>$version];
    }

    public function homeLiveMatch(): ?array {
        if (!$this->club) return null;
        $this->assertApp('score');
        $now = getNowAsTimestamp();
        $rows = $this->matchRows('M.datum>? AND M.datum<=? AND M.minutes>0 AND (M.home_verein=? OR M.gast_verein=?)',
            [$now-10800,$now,$this->club,$this->club],6);
        foreach ($rows as $match) if ($match['status']==='live') return $match;
        return null;
    }

    private function date($s){$d=DateTime::createFromFormat('!Y-m-d',(string)$s);if(!$d||$d->format('Y-m-d')!==$s)throw new InvalidArgumentException('Ungültiges Datum.');return $d->getTimestamp();}
    public function competitions() {
        if($this->competitions!==null)return $this->competitions;$out=array();
        foreach($this->q('SELECT * FROM liga ORDER BY land,name') as $l){if(!$this->visibleLeague($l))continue;$key='league:'.$l['id'];if(in_array($key,$this->config['hidden_competitions'],true))continue;$out[$key]=array('key'=>$key,'id'=>(int)$l['id'],'name'=>$l['name'],'country'=>$l['land']??'','logo'=>$l['logo']??'','kind'=>'league');}
        $logos=array();foreach($this->q('SELECT match_type,name,logo FROM competition_logo') as $r)$logos[$r['match_type']]=$r;
        foreach($this->q("SELECT DISTINCT M.spieltyp,COALESCE(M.pokalname,'') pokalname FROM spiel M LEFT JOIN liga L ON L.id=M.liga_id WHERE M.spieltyp NOT IN('liga','Ligaspiel') AND COALESCE(L.visibility_mode,'active')='active' ORDER BY M.spieltyp,pokalname LIMIT 200") as $r){$key='cup:'.$r['spieltyp'].':'.$r['pokalname'];if(in_array($key,$this->config['hidden_competitions'],true))continue;$a=$logos[$r['spieltyp']]??array();$out[$key]=array('key'=>$key,'id'=>0,'name'=>$r['pokalname']?:($a['name']??(in_array($r['spieltyp'],array('friendly','Freundschaft'),true)?'Freundschaftsspiele':strtoupper($r['spieltyp']))),'country'=>'International','logo'=>$a['logo']??'','kind'=>'cup','type'=>$r['spieltyp'],'cup'=>$r['pokalname']);}
        if($this->config['youth'])foreach($this->q('SELECT id,name,land FROM youth_league ORDER BY land,name') as $l){$key='youth:'.$l['id'];if(!in_array($key,$this->config['hidden_competitions'],true))$out[$key]=array('key'=>$key,'id'=>(int)$l['id'],'name'=>$l['name'],'country'=>$l['land'],'logo'=>'','kind'=>'league','youth'=>true);}
        return $this->competitions=array_values($out);
    }
    private function visibleLeague($l){if(($l['visibility_mode']??'active')!=='active')return false;if(!$this->config['youth']&&(!empty($l['is_youth'])||!empty($l['youth_league'])))return false;if(!$this->config['reserve']&&(!empty($l['is_reserve'])||!empty($l['reserve_league'])))return false;return true;}
    private function competition($key){foreach($this->competitions() as $c)if($c['key']===$key)return $c;throw new InvalidArgumentException('Wettbewerb nicht verfügbar.');}
    private function matchRows($where,$args,$limit=200,bool $latestFirst=false) {
        $order = $latestFirst ? 'DESC' : 'ASC';
        $rows=$this->q("SELECT M.*,H.name home_name,H.bild home_picture,G.name away_name,G.bild away_picture,L.name league_name,L.land country,L.logo league_logo,L.visibility_mode FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein LEFT JOIN liga L ON L.id=M.liga_id WHERE $where ORDER BY M.datum $order,M.id $order LIMIT ".max(1,min(500,(int)$limit)),$args);
        $out=array();$allowed=array_column($this->competitions(),'key');
        foreach($rows as $m){if(!empty($m['liga_id'])&&($m['visibility_mode']??'active')!=='active')continue;
            $league=in_array($m['spieltyp'],array('liga','Ligaspiel'),true)&&!empty($m['liga_id']);
            $key=$league?'league:'.$m['liga_id']:'cup:'.$m['spieltyp'].':'.$m['pokalname'];if(!in_array($key,$allowed,true))continue;
            $c=$this->competition($key);$finished=(int)$m['berechnet']===1;$minute=(int)($m['minutes']??0);$hg=(int)$m['home_tore'];$ag=(int)$m['gast_tore'];
            if(!empty($m['live_presentation_started_at'])&&empty($m['live_presentation_finished'])&&class_exists('LiveMatchPresentationService')&&LiveMatchPresentationService::isEnabled()&&LiveMatchPresentationService::schemaAvailable($this->db)){
                $live=LiveMatchPresentationService::displayState($this->db,(int)$m['id']);$finished=(bool)$live['finished'];$minute=(int)$live['minute'];$hg=(int)$live['home_goals'];$ag=(int)$live['guest_goals'];
            }
            $playing=!$finished&&$minute>0&&(int)$m['datum']<=time();
            $out[]=array('id'=>(int)$m['id'],'timestamp'=>(int)$m['datum'],'competition'=>$c,'matchday'=>(int)($m['spieltag']??0),'home_id'=>(int)$m['home_verein'],'away_id'=>(int)$m['gast_verein'],'home_name'=>$m['home_name'],'away_name'=>$m['away_name'],'home_picture'=>basename($m['home_picture']??''),'away_picture'=>basename($m['away_picture']??''),'home_goals'=>$finished||$playing?$hg:null,'away_goals'=>$finished||$playing?$ag:null,'minute'=>$playing?$minute:0,'status'=>$finished?'finished':($playing?'live':'scheduled'),'season_id'=>(int)($m['saison_id']??0));
        }return $out;
    }
    private function matches($date,$p=array()) {
        $start=$this->date($date);$where='M.datum>=? AND M.datum<?';$args=array($start,strtotime('+1 day',$start));
        if(!empty($p['competition'])){$c=$this->competition($p['competition']);if(!empty($c['youth']))return $this->youthRows('M.matchdate>=? AND M.matchdate<? AND M.youth_league_id=?',array($start,strtotime('+1 day',$start),$c['id']),$p['tab']??'all');if($c['kind']==='league'){$where.=" AND M.spieltyp IN('liga','Ligaspiel') AND M.liga_id=?";$args[]=$c['id'];}else{$where.=' AND M.spieltyp=? AND M.pokalname=?';$args[]=$c['type'];$args[]=$c['cup'];}}
        $rows=$this->matchRows($where,$args,500);$tab=$p['tab']??'all';$favorites=$this->favorites();
        if($tab==='live')$rows=array_values(array_filter($rows,function($m){return $m['status']==='live';}));
        if($tab==='favorites')$rows=array_values(array_filter($rows,function($m)use($favorites){foreach($favorites as $f)if(($f['kind']==='match'&&$f['target']==$m['id'])||($f['kind']==='club'&&in_array($f['target'],array($m['home_id'],$m['away_id'])))||($f['kind']==='competition'&&$f['target']===$m['competition']['key']))return true;return false;}));
        if($this->config['youth']&&empty($p['competition']))$rows=array_merge($rows,$this->youthRows('M.matchdate>=? AND M.matchdate<?',array($start,strtotime('+1 day',$start)),$tab));return $rows;
    }
    private function matchDetail($id) {
        if(preg_match('/^y([0-9]+)$/',(string)$id,$ym))return $this->youthDetail((int)$ym[1]);$id=(int)$id;
        $rows=$this->matchRows('M.id=?',array($id),1);if(!$rows)throw new InvalidArgumentException('Spiel nicht verfügbar.');$m=$rows[0];$events=array();$players=array();$stats=array();$stadium='';
        $public=$m['status']!=='scheduled';
        if($public&&$this->config['ticker'])foreach(MatchesDataService::getMatchReportMessages($this->ws,$this->db,$this->i18n,$id) as $r)$events[]=array('minute'=>(int)($r['minute']??0),'text'=>$this->text($r['message']??$r['text']??''),'type'=>$r['type']??'');
        $native=MatchesDataService::getMatchById($this->ws,$this->db,$id,true);
        $stadium=$native['stadium_name']??$native['match_stadium_name']??'';
        // No pre-match formations or final player grades are exposed during delayed live presentation.
        if($public){
            foreach(array('home'=>$m['home_id'],'away'=>$m['away_id']) as $side=>$team){
                $records=MatchesDataService::getMatchReportPlayerRecords($this->ws,$this->db,$id,$team);
                $bench=MatchesDataService::getMatchReportBenchPlayerRecords($this->ws,$this->db,$id,$team);
                $formation=MatchesDataService::getMatchFormationRow($this->db,$id,$team);
                $slots=array();for($i=1;$i<=11;$i++)if(!empty($formation['spieler'.$i]))$slots[(int)$formation['spieler'.$i]]=$i;
                $all=array();foreach(array_merge($records,$bench) as $r){$pid=(int)$r['id'];if(isset($all[$pid]))continue;$all[$pid]=array('id'=>$pid,'name'=>$r['pseudonym']?:trim($r['firstName'].' '.$r['lastName']),'number'=>isset($r['playernumber'])?(int)$r['playernumber']:null,'position'=>$r['position_main']??$r['match_position']??$r['position'],'slot'=>$slots[$pid]??0,'goals'=>$m['status']==='finished'?(int)$r['goals']:null,'assists'=>$m['status']==='finished'?(int)($r['assists']??0):null,'yellow'=>$m['status']==='finished'?(int)$r['yellowCards']:null,'red'=>$m['status']==='finished'?(int)$r['redCard']:null,'grade'=>$m['status']==='finished'&&$this->config['ratings']?$r['grade']:null);}$nodes=MatchPitchReportService::buildSlotNodesForMatchReport($records,$side,$formation['formation_preset']??'', $formation);foreach($nodes as $node){$pid=(int)($node['player']['id']??0);if(isset($all[$pid])){$all[$pid]['x']=(float)$node['x'];$all[$pid]['y']=(float)$node['y'];$all[$pid]['slot']=(int)($node['slot']??$all[$pid]['slot']);}}$players[$side]=array('players'=>array_values($all),'formation'=>$formation['formation_preset']??'');
            }
            if($this->config['statistics']){
                $model=new MatchStatisticsModel($this->db,$this->i18n,$this->ws);
                // The model uses the same request ID as the endpoint, assigned by the caller.
                $previousId=$_REQUEST['id']??null;$_REQUEST['id']=$id;try{$d=$model->getTemplateParameters();}finally{if($previousId===null)unset($_REQUEST['id']);else $_REQUEST['id']=$previousId;}foreach($d['statisticsRows']??array() as $r)if(!str_contains(strtolower($r['label']??''),'xg')&&!str_contains(strtolower($r['label']??''),'expected'))$stats[]=$r;
            }
        }
        return array('match'=>$m,'stadium'=>$stadium,'events'=>$events,'statistics'=>$stats,'lineups'=>$players);
    }
    private function table($key,$p) {
        $c=$this->competition($key);if(!empty($c['youth']))return $this->youthTable($c,$p);if($c['kind']!=='league')return array('competition'=>$c,'teams'=>array(),'notice'=>'Für diesen Pokal gibt es keine klassische Ligatabelle.');
        $season=(int)($p['season']??0);$type=$p['type']??'';if(!in_array($type,array('','home','guest'),true))$type='';
        if($season){if(!$this->config['history'])throw new InvalidArgumentException('Historie deaktiviert.');if(!$this->q('SELECT id FROM saison WHERE id=? AND liga_id=?',array($season,$c['id'])))throw new InvalidArgumentException('Saison gehört nicht zum Wettbewerb.');$rows=TeamsDataService::getTeamsOfSeasonOrderedByTableCriteria($this->ws,$this->db,$season,$type?:null);}
        elseif($type){$s=$this->q('SELECT id FROM saison WHERE liga_id=? AND beendet=0 ORDER BY id DESC LIMIT 1',array($c['id']));$rows=$s?TeamsDataService::getTeamsOfSeasonOrderedByTableCriteria($this->ws,$this->db,(int)$s[0]['id'],$type):array();}
        else $rows=TeamsDataService::getTeamsOfLeagueOrderedByTableCriteria($this->ws,$this->db,$c['id']);
        $teams=array();foreach($rows as $r)$teams[]=array_intersect_key($r,array_flip(array('id','name','picture','score','goals','goals_received','goals_diff','wins','defeats','draws','matches')));
        $markers=$this->q('SELECT bezeichnung name,farbe color,platz_von place_from,platz_bis place_to FROM tabelle_markierung WHERE liga_id=? ORDER BY platz_von',array($c['id']));$forms=array();$currentSeason=$season;if(!$currentSeason){$sr=$this->q('SELECT id FROM saison WHERE liga_id=? AND beendet=0 ORDER BY id DESC LIMIT 1',array($c['id']));$currentSeason=(int)($sr[0]['id']??0);}if($currentSeason)foreach(array_reverse($this->matchRows("M.liga_id=? AND M.saison_id=? AND M.spieltyp IN('liga','Ligaspiel') AND M.berechnet=1",array($c['id'],$currentSeason),500)) as $m){if($m['status']!=='finished')continue;foreach(array('home','away') as $side){$tid=$m[$side.'_id'];if(count($forms[$tid]??array())>=5)continue;$gf=$m[$side.'_goals'];$ga=$m[($side==='home'?'away':'home').'_goals'];$forms[$tid][]=$gf>$ga?'S':($gf===$ga?'U':'N');}}foreach($teams as $i=>&$r){$r['form']=$forms[$r['id']]??array();foreach($markers as $marker)if($i+1>=(int)$marker['place_from']&&$i+1<=(int)$marker['place_to']){$r['zone']=$marker['name'];$r['zone_color']=preg_match('/^#[0-9a-f]{6}$/i',$marker['color'])?$marker['color']:'#71829c';break;}}unset($r);
        return array('competition'=>$c,'teams'=>$teams,'seasons'=>$this->config['history']?$this->q('SELECT id,name FROM saison WHERE liga_id=? ORDER BY id DESC',array($c['id'])):array());
    }
    private function youthRows($where,$args,$tab='all',bool $latestFirst=false) {
        if(!$this->config['youth'])return array();$out=array();
        $order = $latestFirst ? 'DESC' : 'ASC';
        $rows=$this->q("SELECT M.id,M.matchdate,M.simulated,M.home_goals,M.guest_goals,M.home_team_id,M.guest_team_id,M.youth_league_id,M.youth_spieltag,M.youth_saison_id,H.name hn,H.bild hp,G.name gn,G.bild gp FROM youthmatch M JOIN verein H ON H.id=M.home_team_id JOIN verein G ON G.id=M.guest_team_id JOIN liga HL ON HL.id=H.liga_id JOIN liga GL ON GL.id=G.liga_id WHERE COALESCE(HL.visibility_mode,'active')='active' AND COALESCE(GL.visibility_mode,'active')='active' AND ($where) ORDER BY M.matchdate $order,M.id $order LIMIT 300",$args);
        $favorites=$this->favorites();foreach($rows as $r){try{$c=$this->competition('youth:'.$r['youth_league_id']);}catch(InvalidArgumentException $e){continue;}$done=(int)$r['simulated']===1;$m=array('id'=>'y'.$r['id'],'timestamp'=>(int)$r['matchdate'],'competition'=>$c,'matchday'=>(int)$r['youth_spieltag'],'home_id'=>(int)$r['home_team_id'],'away_id'=>(int)$r['guest_team_id'],'home_name'=>$r['hn'].' U19','away_name'=>$r['gn'].' U19','home_picture'=>$r['hp'],'away_picture'=>$r['gp'],'home_goals'=>$done?(int)$r['home_goals']:null,'away_goals'=>$done?(int)$r['guest_goals']:null,'minute'=>0,'status'=>$done?'finished':'scheduled','season_id'=>(int)$r['youth_saison_id']);if($tab==='live')continue;if($tab==='favorites'){$yes=false;foreach($favorites as $f)if(($f['kind']==='match'&&$f['target']===$m['id'])||($f['kind']==='competition'&&$f['target']===$c['key'])||($f['kind']==='club'&&in_array((int)$f['target'],array($m['home_id'],$m['away_id']),true)))$yes=true;if(!$yes)continue;}$out[]=$m;}return $out;
    }
    private function youthTable($c,$p){$season=(int)($p['season']??0);if(!$season){$r=$this->q('SELECT MAX(saison_id) id FROM youth_league_standings WHERE youth_league_id=?',array($c['id']));$season=(int)($r[0]['id']??0);}$rows=$this->q("SELECT V.id,V.name,V.bild picture,S.played matches,S.wins,S.draws,S.losses defeats,S.goals_for goals,S.goals_against goals_received,(S.goals_for-S.goals_against) goals_diff,S.points score FROM youth_league_standings S JOIN verein V ON V.id=S.verein_id WHERE S.youth_league_id=? AND S.saison_id=? ORDER BY S.points DESC,goals_diff DESC,S.goals_for DESC,V.name",array($c['id'],$season));return array('competition'=>$c,'teams'=>$rows,'seasons'=>array());}
    private function youthDetail($id){$rows=$this->youthRows('M.id=?',array($id));if(!$rows)throw new InvalidArgumentException('Jugendspiel nicht verfügbar.');$m=$rows[0];$events=array();$stats=array();$lineups=array();if($m['status']==='finished'){if($this->config['ticker'])foreach(YouthMatchesDataService::getMatchReportItems($this->ws,$this->db,$this->i18n,$id) as $r)$events[]=array('minute'=>(int)$r['minute'],'text'=>$this->text($r['message']??''),'type'=>$r['type']??'');foreach(array('home'=>$m['home_id'],'away'=>$m['away_id']) as $side=>$team){$records=YouthMatchesDataService::getYouthMatchReportPlayerRecords($this->ws,$this->db,$id,$team);$formation=YouthMatchesDataService::getYouthMatchPitchFormationForTeam($this->db,$id,$team);$nodes=MatchPitchReportService::buildSlotNodesForMatchReport($records,$side,'',$formation);$positions=array();foreach($nodes as $node)$positions[(int)$node['player']['id']]=$node;$all=array();foreach(array_merge($records,YouthMatchesDataService::getYouthMatchReportBenchPlayerRecords($this->ws,$this->db,$id,$team)) as $r){$pid=(int)$r['id'];$pos=$positions[$pid]??array();$all[$pid]=array('id'=>$pid,'name'=>$r['pseudonym']?:trim($r['firstName'].' '.$r['lastName']),'position'=>$r['position_main']??$r['position']??'','slot'=>$pos['slot']??0,'x'=>$pos['x']??50,'y'=>$pos['y']??50,'goals'=>(int)($r['goals']??0),'assists'=>(int)($r['assists']??0),'grade'=>$this->config['ratings']?($r['grade']??null):null);}$lineups[$side]=array('players'=>array_values($all),'formation'=>'U19');}if($this->config['statistics']){$prev=$_REQUEST['id']??null;$_REQUEST['id']=$id;try{$d=(new YouthMatchStatisticsModel($this->db,$this->i18n,$this->ws))->getTemplateParameters();$stats=$d['statisticsRows']??array();}finally{if($prev===null)unset($_REQUEST['id']);else $_REQUEST['id']=$prev;}}}return array('match'=>$m,'stadium'=>'','events'=>$events,'statistics'=>$stats,'lineups'=>$lineups);}
    private function article($r){return array('id'=>(int)$r['id'],'title'=>$this->text($r['title']??''),'summary'=>$this->text($r['subtitle']??$r['teaser']??$r['summary']??''),'body'=>$this->text($r['body']??$r['content']??$r['text']??''),'category'=>$r['category']??'','timestamp'=>(int)($r['published_at']??0),'image'=>$r['visual_background_url']??$r['image_url']??$r['image']??'');}
    private function news($limit){$out=array();foreach(MediaCenterDataService::getArticles($this->db,$limit) as $r){$r=MediaCenterDataService::enrichArticleVisuals($this->ws,$this->db,$r);$out[]=$this->article($r);}return $out;}
    private function transfers($limit,$p=array()) {
        $where='T.datum<=?';$args=array(time());if(!empty($p['club'])){$where.=' AND (T.buyer_club_id=? OR T.seller_club_id=?)';$args[]=(int)$p['club'];$args[]=(int)$p['club'];}
        return $this->q("SELECT T.id,T.datum timestamp,T.directtransfer_amount amount,T.directtransfer_is_loan loan,P.id player_id,P.vorname,P.nachname,P.kunstname,H.name buyer,H.bild buyer_picture,G.name seller,G.bild seller_picture FROM transfer T JOIN spieler P ON P.id=T.spieler_id JOIN verein H ON H.id=T.buyer_club_id LEFT JOIN verein G ON G.id=T.seller_club_id WHERE $where ORDER BY T.datum DESC,T.id DESC LIMIT ".max(1,min(100,(int)$limit)),$args);
    }
    private function notifications(){if(!$this->config['notifications'])return array();$out=NotificationsDataService::getLatestNotifications($this->ws,$this->db,$this->i18n,$this->uid,$this->club,30);if($out){$targets=$this->q('SELECT id,target_pageid,target_querystr FROM notification WHERE user_id=? AND (team_id=? OR team_id IS NULL) ORDER BY eventdate DESC LIMIT 30',array($this->uid,$this->club));$byId=array_column($targets,null,'id');foreach($out as &$r){$r['message']=$this->text($r['message']??'');$t=$byId[$r['id']]??array();$r['target']=($t['target_pageid']??'').'?'.($t['target_querystr']??'');}unset($r);}foreach($this->q('SELECT id,title,start_at FROM fmpad_event WHERE user_id=? AND remind_at>0 AND remind_at<=? AND start_at>=? ORDER BY start_at LIMIT 10',array($this->uid,time(),time()-3600)) as $r)$out[]=array('id'=>'event-'.$r['id'],'message'=>'Termin: '.$r['title'],'eventdate'=>$r['start_at'],'seen'=>0,'target'=>'calendar');return $out;}
    private function favoriteDetails() {
        $out=array();foreach($this->favorites() as $f){try{if($f['kind']==='competition')$f['item']=$this->competition($f['target']);elseif($f['kind']==='match')$f['item']=(str_starts_with($f['target'],'y')?$this->youthRows('M.id=?',array((int)substr($f['target'],1))):$this->matchRows('M.id=?',array((int)$f['target']),1))[0]??null;elseif($f['kind']==='club')$f['item']=$this->q("SELECT V.id,V.name,V.bild picture FROM verein V JOIN liga L ON L.id=V.liga_id WHERE V.id=? AND COALESCE(L.visibility_mode,'active')='active'",array((int)$f['target']))[0]??null;elseif($f['kind']==='article'){$a=MediaCenterDataService::getArticle($this->db,(int)$f['target']);if($a&&$a['status']==='published'&&(int)$a['published_at']<=time())$f['item']=$this->article($a);}if(!empty($f['item']))$out[]=$f;}catch(InvalidArgumentException $e){}}return $out;
    }
    private function statistics($p){$c=$this->competition($p['competition']??($this->competitions()[0]['key']??''));if($c['kind']!=='league'||!empty($c['youth']))return array('players'=>array());$rows=$this->q("SELECT P.id,P.vorname,P.nachname,P.kunstname,P.sa_tore goals,P.sa_assists assists,V.name club,V.bild picture FROM spieler P JOIN verein V ON V.id=P.verein_id WHERE V.liga_id=? ORDER BY P.sa_tore DESC,P.sa_assists DESC,P.id LIMIT 50",array($c['id']));return array('players'=>$rows,'competition'=>$c);}
    private function publicPosts($rows){$out=array();foreach($rows as $r)$out[]=array_intersect_key($r,array_flip(array('id','text','content','message','verein_name','club_name','author_name','bild','picture','image','created_at','likes','like_count','likes_count','comment_count')));return $out;}
    private function awards(){return $this->q("SELECT title,description,event_date,type FROM club_museum_exhibits WHERE club_id=? AND type IN('trophy','award','record','milestone') ORDER BY event_date DESC LIMIT 100",array($this->club));}
    public function mutate($action,$p) {
        $id=(int)($p['id']??0);
        switch($action){
        case 'fmtv-test-create':$this->assertApp('fmtv');return ['show'=>FmtvTestStudio::create($this->db,$this->uid,$this->ws->getUser()->isAdmin(),$p)];
        case 'fmtv-test-cancel':$this->assertApp('fmtv');FmtvTestStudio::cancel($this->db,$id,$this->uid,$this->ws->getUser()->isAdmin());break;
        case 'fmtv-reminder':$this->assertApp('fmtv');FmtvService::remember($this->db,$id,$this->uid,(int)($p['minutes']??0));break;
        case 'transfer-watch':
            $this->assertApp('transfers');
            $this->assertNegotiationClub();
            $player = (int) ($p['player'] ?? 0);
            if ($player < 1 || !PlayersDataService::getPlayerById($this->ws,$this->db,$player)) throw new InvalidArgumentException('Spieler nicht verfügbar.');
            if (!empty($p['remove'])) {
                $this->q("DELETE FROM fmpad_favorite WHERE user_id=? AND kind='transfer_watch' AND target=?",[$this->uid,$player]);
            } else {
                if (count($this->transferPreferences()['watch']) >= 50) throw new InvalidArgumentException('Die Beobachtungsliste ist voll.');
                $this->q("INSERT IGNORE INTO fmpad_favorite (user_id,kind,target) VALUES (?,'transfer_watch',?)",[$this->uid,$player]);
            }
            return $this->transferPreferences();
        case 'transfer-templates':
            $this->assertApp('transfers');
            $this->assertNegotiationClub();
            $templates = json_decode((string) ($p['templates'] ?? ''),true);
            if (!is_array($templates) || !array_is_list($templates) || count($templates)>20) throw new InvalidArgumentException('Maximal 20 Vorlagen sind möglich.');
            foreach ($templates as $template) {
                if (!is_array($template) || !is_string($template['name'] ?? null) || trim($template['name'])==='' || mb_strlen($template['name'])>60
                        || !in_array($template['type'] ?? '',['buy','loan','contract'],true) || !is_array($template['fields'] ?? null)
                        || count($template['fields'])>25) throw new InvalidArgumentException('Ungültige Vorlage.');
                foreach ($template['fields'] as $name=>$value) {
                    if (!preg_match('/^(amount|installment_seasons|resale_bonus_pct|performance_(metric|target|bonus_amount)|loan_(fee|seasons|min_play_pct|salary_share_pct|buy_option_price|buy_option_installment_seasons|buy_obligation|buy_obligation_price|buy_obligation_installment_seasons)|contract_(matches|salary|goal_bonus|appearance_bonus|assist_bonus|title_bonus|clean_sheet_bonus|release_clause))$/D',(string)$name)
                            || !is_string($value) || !preg_match('/^(?:[0-9. ]{0,30}|goals|assists|matches)$/D',$value)) {
                        throw new InvalidArgumentException('Ungültige Konditionen in der Vorlage.');
                    }
                }
            }
            $json=json_encode($templates,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            $this->q("INSERT INTO fmpad_preference (user_id,payload) VALUES (?,JSON_OBJECT('transfer_templates',JSON_EXTRACT(?,'$'))) ON DUPLICATE KEY UPDATE payload=JSON_SET(payload,'$.transfer_templates',JSON_EXTRACT(?,'$'))",[$this->uid,$json,$json]);
            return $this->transferPreferences();
        case 'preferences':$this->assertApp('settings');$raw=json_decode($p['payload']??'{}',true)?:array();$pref=$this->preferences();if(in_array($raw['wallpaper']??'',array('stadium','night','plain'),true))$pref['wallpaper']=$raw['wallpaper'];if($this->config['personalize']){if(isset($raw['order']))$pref['order']=array_slice(array_values(array_intersect((array)$raw['order'],array_keys(FmPadSchema::apps()))),0,20);if(isset($raw['hidden_widgets']))$pref['hidden_widgets']=array_values(array_intersect((array)$raw['hidden_widgets'],$this->config['widgets']));}$this->q('INSERT INTO fmpad_preference VALUES(?,?) ON DUPLICATE KEY UPDATE payload=VALUES(payload)',array($this->uid,json_encode($pref)));break;
        case 'favorite':$this->assertApp('favorites');if(!$this->config['favorites'])throw new InvalidArgumentException('Favoriten deaktiviert.');$kind=$p['kind']??'';$target=(string)($p['target']??'');if(mb_strlen($target)>120)throw new InvalidArgumentException('Ungültiger Favorit.');if($kind==='competition')$this->competition($target);elseif($kind==='match'){if(!(str_starts_with($target,'y')?$this->youthRows('M.id=?',array((int)substr($target,1))):$this->matchRows('M.id=?',array((int)$target),1)))throw new InvalidArgumentException('Spiel nicht verfügbar.');}elseif($kind==='article'){if(!($a=MediaCenterDataService::getArticle($this->db,(int)$target))||$a['status']!=='published'||(int)$a['published_at']>time())throw new InvalidArgumentException('Artikel nicht verfügbar.');}elseif($kind==='club'){if(!$this->q("SELECT V.id FROM verein V JOIN liga L ON L.id=V.liga_id WHERE V.id=? AND COALESCE(L.visibility_mode,'active')='active'",array((int)$target)))throw new InvalidArgumentException('Verein nicht verfügbar.');}else throw new InvalidArgumentException('Ungültiger Favorit.');if(!empty($p['remove']))$this->q('DELETE FROM fmpad_favorite WHERE user_id=? AND kind=? AND target=?',array($this->uid,$kind,$target));else $this->q('INSERT INTO fmpad_favorite VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE notify=VALUES(notify)',array($this->uid,$kind,$target,!empty($p['notify'])?1:0));break;
        case 'notification-read':$this->assertApp('notifications');$this->q('UPDATE notification SET seen=1 WHERE id=? AND user_id=? AND (team_id=? OR team_id IS NULL)',array($id,$this->uid,$this->club));break;
        case 'save-note':$this->assertApp('notes');return array('id'=>ManagerPhoneService::saveNote($this->db,$this->uid,$p));
        case 'pin-note':$this->assertApp('notes');ManagerPhoneService::pinNote($this->db,$this->uid,$id,!empty($p['pinned']));break;
        case 'save-task':$this->assertApp('tasks');return array('id'=>ManagerPhoneService::saveTask($this->db,$this->uid,$p,$this->club));
        case 'toggle-task':$this->assertApp('tasks');ManagerPhoneService::toggleTask($this->db,$this->uid,$id,!empty($p['done']));break;
        case 'delete-item':$type=($p['type']??'')==='note'?'note':'task';$this->assertApp($type==='note'?'notes':'tasks');ManagerPhoneService::deleteItem($this->db,$this->uid,$type,$id);break;
        case 'save-event':$this->assertApp('calendar');$title=mb_substr(trim($p['title']??''),0,160);$start=strtotime($p['start']??'');if(!$title||!$start)throw new InvalidArgumentException('Titel und gültiger Termin erforderlich.');$desc=mb_substr(trim($p['description']??''),0,1000);$remind=!empty($p['remind'])?$start-900:0;if($id){if(!$this->q('SELECT id FROM fmpad_event WHERE id=? AND user_id=?',array($id,$this->uid)))throw new InvalidArgumentException('Termin nicht verfügbar.');$this->q('UPDATE fmpad_event SET title=?,description=?,start_at=?,remind_at=? WHERE id=? AND user_id=?',array($title,$desc,$start,$remind,$id,$this->uid));}else $this->q('INSERT INTO fmpad_event(user_id,title,description,start_at,remind_at) VALUES(?,?,?,?,?)',array($this->uid,$title,$desc,$start,$remind));break;
        case 'delete-event':$this->assertApp('calendar');$this->q('DELETE FROM fmpad_event WHERE id=? AND user_id=?',array($id,$this->uid));break;
        case 'social-post':$this->assertApp('social');SocialFeedDataService::createPost($this->db,$this->ws,$this->club,(string)($p['text']??''));break;
        case 'social-like':$this->assertApp('social');SocialFeedDataService::toggleLike($this->db,$this->ws,$id);break;
        case 'social-comment':$this->assertApp('social');SocialFeedDataService::createComment($this->db,$this->ws,$id,(string)($p['text']??''));break;
        case 'mail-read':
            $this->assertApp('mail');
            if (!MessagesDataService::getMessageById($this->ws,$this->db,$id)) {
                throw new InvalidArgumentException('Nachricht nicht verfügbar.');
            }
            MessagesDataService::updateMailbox($this->ws,$this->db,[$id],'read');
            return ['unread'=>MessagesDataService::countUnseenInboxMessages($this->ws,$this->db)];
        case 'mail-reply':
            $this->assertApp('mail');
            $letter = MessagesDataService::getMessageById($this->ws,$this->db,$id);
            $peer = (int)(($letter['brief_typ'] ?? '') === 'ausgang' ? ($letter['recipient_id'] ?? 0) : ($letter['sender_id'] ?? 0));
            $text = trim((string)($p['text'] ?? ''));
            if ($peer < 1 || mb_strlen($text) < 3 || mb_strlen($text) > 1024) throw new InvalidArgumentException('Antwort nicht möglich.');
            $receiver = $this->q("SELECT nick FROM user WHERE id=? AND status='1'",[$peer])[0] ?? null;
            if (!$receiver) throw new InvalidArgumentException('Antwort nicht möglich.');
            try {
                (new SendMessageController($this->i18n,$this->ws,$this->db))->executeAction([
                    'nick'=>$receiver['nick'],'subject'=>mb_substr('Re: '.$letter['subject'],0,50),'msgcontent'=>$text,'reply_to'=>$id,
                ]);
            } catch (Exception $error) {
                throw new InvalidArgumentException($this->text($error->getMessage()));
            }
            break;
        case 'mail-delete':$this->assertApp('mail');MessagesDataService::deleteMessagesForUser($this->ws,$this->db,array($id));break;
        default:throw new InvalidArgumentException('Unbekannte Aktion.');
        }return array('ok'=>true);
    }
}
