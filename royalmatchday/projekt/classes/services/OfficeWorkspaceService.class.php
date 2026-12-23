<?php
require_once __DIR__.'/OfficeVisualService.class.php';

/** Manager workspace projection. Existing game/fmPad records remain authoritative. */
final class OfficeWorkspaceService {
    private $db,$ws,$i18n,$uid,$pro,$reserve,$now,$context;
    private array $columns=[],$warnings=[],$competitionLogos=[],$ticketDesigns=[];
    public function __construct($db,$ws,$i18n,int $pro,int $reserve) {
        $this->db=$db;$this->ws=$ws;$this->i18n=$i18n;$this->uid=(int)$ws->getUser()->id;
        if($this->uid<1||$pro<1)throw new InvalidArgumentException('Bitte einen eigenen Verein auswählen.');
        $this->pro=$pro;$this->reserve=$reserve;$this->now=(int)$ws->getNowAsTimestamp();$this->context=rtrim((string)$ws->getConfig('context_root'),'/');
    }
    private function q(string $sql,array $args=[]): array {
        $s=$this->db->connection->prepare($sql);if(!$s)throw new RuntimeException('Bürodaten nicht verfügbar.');
        try{if($args)$s->bind_param(str_repeat('s',count($args)),...$args);if(!$s->execute())throw new RuntimeException('Bürodaten nicht verfügbar.');$r=$s->get_result();return $r?$r->fetch_all(MYSQLI_ASSOC):[];}finally{$s->close();}
    }
    private function cols(string $table): array {
        if(!array_key_exists($table,$this->columns)){
            try{$r=$this->db->connection->query('SHOW COLUMNS FROM `'.$table.'`');$this->columns[$table]=$r?array_column($r->fetch_all(MYSQLI_ASSOC),'Field'):[];}
            catch(Throwable $error){$this->columns[$table]=[];}
        }
        return $this->columns[$table];
    }
    private function attempt(string $label,callable $work,$fallback) {
        try{return $work();}catch(Throwable $error){$this->warnings[]=$label.' konnten nicht vollständig geladen werden.';error_log('Office workspace '.$label.': '.$error->getMessage());return $fallback;}
    }
    private function url(string $page,string $query=''): string {return $this->ws->getInternalUrl($page,$query);}
    private function image(string $folder,$name): string {return OfficeTicketDesignService::imagePath($folder,(string)$name,$this->context);}
    public function build(): array {
        $club=$this->q('SELECT V.*,L.name league_name,L.land country,S.name stadium_name,S.picture stadium_picture FROM verein V LEFT JOIN liga L ON L.id=V.liga_id LEFT JOIN stadion S ON S.id=V.stadion_id WHERE V.id=? AND V.status=1',[$this->pro])[0]??null;
        if(!$club)throw new InvalidArgumentException('Verein nicht verfügbar.');
        if($this->cols('competition_logo'))$this->competitionLogos=$this->attempt('Wettbewerbslogos',
            fn()=>array_column($this->q('SELECT match_type,name,logo FROM competition_logo'),null,'match_type'),[]);
        $fan=null;if($this->cols('club_fan_profile'))$fan=$this->attempt('Fanzahlen',fn()=>($this->q('SELECT fans_total FROM club_fan_profile WHERE club_id=?',[$this->pro])[0]['fans_total']??null),null);
        $value=$this->attempt('Vereinswert',fn()=>class_exists('StockMarketService')?StockMarketService::getFundamentalValueForTeam($this->db,$this->pro):null,null);
        $clubIds=array_values(array_filter([$this->pro,$this->reserve],static fn($id)=>$id>0));
        $rosters=$this->attempt('Profikader',fn()=>$this->q("SELECT * FROM spieler WHERE verein_id IN (".implode(',',array_fill(0,count($clubIds),'?')).") AND status='1' ORDER BY nachname,vorname,id",$clubIds),null);
        $youthEnabled=(bool)$this->ws->getConfig('youth_enabled');
        $youth=$youthEnabled?$this->attempt('Jugendkader',fn()=>YouthPlayersDataService::getYouthPlayersOfTeam($this->ws,$this->db,$this->pro),null):null;
        $personal=$this->personal();$tiers=[];$contracts=[];
        $full = in_array($this->ws->getRequestParameter('office_view'), ['planning','reports','contracts'], true);
        $contractView = $this->ws->getRequestParameter('office_view')==='contracts';
        $performance = $contractView
            ? $this->attempt('Spielerleistungen', fn()=>PlayerProfileStatsService::getOfficePerformance($this->db,array_column($rosters??[],'id')), null) : null;
        $youthPerformance = $contractView && $youth
            ? $this->attempt('Jugendleistungen',fn()=>PlayerProfileStatsService::getOfficePerformance($this->db,array_column($youth,'id'),false,true),null) : null;
        foreach(['pro'=>['Profis',$this->pro,'myteam','formation','myschedule'],'reserve'=>['Reserve',$this->reserve,'reserve-squad','reserve-formation','reserve-schedule'],'youth'=>['Jugend',$youthEnabled?$this->pro:0,'youth-team','youth-formation','youth-schedule']] as $key=>[$label,$id,$squad,$formation,$schedule]){
            // The youth schedule page is named youth-matches in this project; links are resolved below.
            if($key==='youth')$schedule='youth-matches';
            if($key==='reserve')$schedule='myschedule';
            $players=$key==='youth'?$youth:($rosters===null?null:array_values(array_filter($rosters,static fn($p)=>(int)$p['verein_id']===$id)));
            $tier=['key'=>$key,'label'=>$label,'id'=>$id,'exists'=>$id>0,'next'=>[],'last'=>[],'squad_url'=>$this->url($squad),'schedule_url'=>$this->url($schedule,$key==='reserve'?'sf=reserve':''),'formation_url'=>$this->url($formation),'standings'=>[],'rank'=>null,'league'=>'','season'=>'','table_url'=>'','availability'=>null,'lineup'=>null,'error'=>false];
            if($id>0){
                $matches=$this->attempt($label.'-Spiele',fn()=>$this->loadMatches($id,$key==='youth',null,null,$full&&$this->ws->getRequestParameter('office_view')!=='contracts'?250:0),null);
                if($matches===null)$tier['error']=true;else{$tier['next']=$matches['next'];$tier['last']=$matches['last'];}
                $next=$tier['next'][0]??null;
                $tier['roster_size']=$players===null?null:count($players);
                $salaryKey='vertrag_gehalt';
                $salaries=array_column($players??[],$salaryKey);
                $tier['season_salary']=$players && count($salaries)===count($players) && !in_array(null,$salaries,true)
                    ? array_sum($salaries):null;
                $form=$matches['league']??[];
                $tier['form']=array_reverse(array_slice(array_values(array_map(static fn($m)=>$m['outcome'],array_filter($form,static fn($m)=>$m['type']==='league'))),0,5));
                $tier['availability']=$players===null?null:$this->attempt($label.'-Verfügbarkeit',fn()=>$this->availability($players,$next,$key),null);
                if($next){
                    $query=$key==='youth'?'matchid='.$next['id']:'id='.$next['id'];$tier['formation_url']=$this->url($formation,$query);
                    $tier['lineup']=$this->attempt($label.'-Aufstellung',fn()=>$this->lineup($id,$next,$players??[],$key),null);
                    $tier['next'][0]['formation_url']=$tier['formation_url'];
                }
                $table=$this->attempt($label.'-Tabelle',fn()=>$this->standings($id,$key==='youth'),null);
                if($table)$tier=array_replace($tier,$table);
                foreach($players??[] as $player){$contract=$this->contract($player,$key,$contractView);if(!$contract)continue;
                    $source = $key==='youth' ? $youthPerformance : $performance;
                    $contract['club']=$key==='reserve'?($reserveName??($reserveName=$this->q('SELECT name FROM verein WHERE id=?',[$id])[0]['name']??$club['name'])):$club['name'];
                    $contract['performance']=$source===null?null:($source[$contract['id']]??[]);
                    $contracts[]=$contract;}
            }
            $tiers[$key]=$tier;
        }
        usort($contracts,static fn($a,$b)=>[$a['end']??PHP_INT_MAX,$a['seasons']??PHP_INT_MAX,$a['name'],$a['id']]<=>[$b['end']??PHP_INT_MAX,$b['seasons']??PHP_INT_MAX,$b['name'],$b['id']]);
        $agenda=$this->agenda($tiers,$contracts,$personal['tasks']);
        $offset=$this->ws->getRequestParameter('office_week');$offset=is_scalar($offset)?max(-52,min(52,(int)$offset)):0;
        $week=$this->attempt('Wochenplanung',fn()=>$this->week($offset,$tiers,$personal),[]);
        $weekToday=$offset!==0?$this->attempt('Vorschau der nächsten sieben Tage',fn()=>$this->week(0,$tiers,$personal),[]):null;
        $header=$this->attempt('Vereinsmotiv',function()use($club){
            $this->loadDesigns([$this->pro]);
            return OfficeVisualService::header($this->ticketDesigns[$this->pro]??[],(string)($club['stadium_picture']??''),(string)($club['bild']??''),$this->context);
        },OfficeVisualService::header([], '', '', $this->context));
        $date=new DateTimeImmutable('@'.$this->now);$date=$date->setTimezone(new DateTimeZone(date_default_timezone_get()));
        $weekdays=['Sonntag','Montag','Dienstag','Mittwoch','Donnerstag','Freitag','Samstag'];$months=['','Januar','Februar','März','April','Mai','Juni','Juli','August','September','Oktober','November','Dezember'];
        return ['user_id'=>$this->uid,'now'=>$this->now,'currency'=>$this->ws->getConfig('game_currency')?:'€','context'=>$this->context,'club'=>['id'=>$this->pro,'name'=>$club['name'],'header'=>$header,'picture'=>$this->image('club',$club['bild']??''),'country'=>$club['country']??'','league'=>$club['league_name']??'','league_id'=>(int)$club['liga_id'],'rank'=>$tiers['pro']['rank'],'budget'=>(int)$club['finanz_budget'],'value'=>$value,'fans'=>$fan===null?null:(int)$fan,'season'=>$tiers['pro']['season'],'date'=>$weekdays[(int)$date->format('w')].', '.$date->format('j.').' '.$months[(int)$date->format('n')].' '.$date->format('Y')],
            'tiers'=>$tiers,'office_url'=>$this->url('office'),'expanded'=>$full,'mode'=>$this->ws->getRequestParameter('office_view'),'contracts'=>$contracts,'agenda'=>$agenda,'personal'=>$personal,'week'=>$week,'week_today'=>$weekToday,'week_offset'=>$offset,'week_prev_url'=>$this->url('office','office_week='.max(-52,$offset-1)),'week_next_url'=>$this->url('office','office_week='.min(52,$offset+1)),'today_url'=>$this->url('office'),'warnings'=>array_values(array_unique($this->warnings))];
    }
    private function cancellation(string $table): string {
        $cols=$this->cols($table);$clauses=[];
        foreach(['cancelled','is_cancelled','abgesagt'] as $column)if(in_array($column,$cols,true))$clauses[]='COALESCE(M.`'.$column.'`,0)=0';
        if(in_array('status',$cols,true))$clauses[]="LOWER(COALESCE(M.status,'')) NOT IN ('cancelled','canceled','abgesagt')";
        return $clauses?' AND '.implode(' AND ',$clauses):'';
    }
    private function loadMatches(int $id,bool $youth,?int $from=null,?int $to=null,int $limit=0): array {
        $table=$youth?'youthmatch':'spiel';$cols=$this->cols($table);
        if(!$cols)throw new RuntimeException('Spieltabelle fehlt.');
        $home=$youth?'home_team_id':'home_verein';$guest=$youth?'guest_team_id':'gast_verein';$date=$youth?'matchdate':'datum';$done=$youth?'simulated':'berechnet';
        $stadium='H.stadion_id';foreach(['stadium_id','stadion_id'] as $column)if(in_array($column,$cols,true)){$stadium='COALESCE(NULLIF(M.'.$column.',0),H.stadion_id)';break;}
        $fromSql=' FROM '.$table.' M JOIN verein H ON H.id=M.'.$home.' JOIN verein G ON G.id=M.'.$guest.' LEFT JOIN stadion S ON S.id='.$stadium;
        $select='SELECT M.*,H.name home_name,H.bild home_picture,G.name guest_name,G.bild guest_picture,S.name stadium_name,S.picture stadium_picture';
        if($youth){$fromSql.=' LEFT JOIN youth_league L ON L.id=M.youth_league_id LEFT JOIN saison SE ON SE.id=M.youth_saison_id';$select.=',L.name league_name,SE.name season_label';}
        else{$fromSql.=' LEFT JOIN saison SE ON SE.id=M.saison_id LEFT JOIN liga L ON L.id=SE.liga_id';$select.=',L.name league_name,SE.name season_label';if(in_array('logo',$this->cols('liga'),true))$select.=',L.logo league_logo';}
        $where=' WHERE (M.'.$home.'=? OR M.'.$guest.'=?)'.$this->cancellation($table);$params=[$id,$id];
        $live=!$youth&&in_array('live_presentation_started_at',$cols,true)&&in_array('live_presentation_finished',$cols,true)&&class_exists('LiveMatchPresentationService')&&LiveMatchPresentationService::isEnabled();
        $pending=$live?'((COALESCE(M.live_presentation_started_at,0)>0 OR M.'.$date.'>'.(int)$this->now.') AND COALESCE(M.live_presentation_finished,0)=0)':'0=1';
        $finished='(COALESCE(M.'.$done.',0)=1 AND NOT ('.$pending.'))';
        if($from!==null){$rows=$this->q($select.$fromSql.$where.' AND M.'.$date.'>=? AND M.'.$date.'<? ORDER BY M.'.$date.',M.id',array_merge($params,[$from,$to]));$this->loadDesigns(array_column($rows,$home));return ['next'=>array_map(fn($m)=>$this->match($m,$id,$youth),$rows),'last'=>[]];}
        $season=$youth?'':" AND (M.saison_id IS NULL OR M.saison_id=0 OR COALESCE(SE.beendet,0)=0)";
        $next=$this->q($select.$fromSql.$where.' AND NOT '.$finished.$season.' ORDER BY M.'.$date.',M.id LIMIT '.($limit?:8),$params);
        $last=$this->q($select.$fromSql.$where.' AND '.$finished.' ORDER BY M.'.$date.' DESC,M.id DESC LIMIT '.($limit?:5),$params);
        $leagueCondition=$youth?'M.youth_league_match=1':"M.spieltyp='Ligaspiel'";
        $league=$this->q($select.$fromSql.$where.' AND '.$finished.' AND '.$leagueCondition.' ORDER BY M.'.$date.' DESC,M.id DESC LIMIT 5',$params);
        $this->loadDesigns(array_column(array_merge($next,$last,$league),$home));return ['league'=>array_map(fn($m)=>$this->match($m,$id,$youth),$league),'next'=>array_map(fn($m)=>$this->match($m,$id,$youth),$next),'last'=>array_map(fn($m,$i)=>$this->match($m,$id,$youth,$i===0),$last,array_keys($last))];
    }
    private function loadDesigns(array $ids): void {
        $missing=array_values(array_filter(array_unique(array_map('intval',$ids)),fn($id)=>!array_key_exists($id,$this->ticketDesigns)));
        $rows=OfficeVisualService::rows($this->db,$missing);foreach($missing as $id)$this->ticketDesigns[$id]=$rows[$id]??[];
    }
    public function match(array $m,int $teamId,bool $youth,bool $scoreDetails=true): array {
        $id=(int)$m['id'];$date=(int)($youth?$m['matchdate']:$m['datum']);$home=(int)($youth?$m['home_team_id']:$m['home_verein']);$guest=(int)($youth?$m['guest_team_id']:$m['gast_verein']);
        $type=$youth?(!empty($m['youth_league_match'])?'league':'friendly'):self::matchType((string)($m['spieltyp']??''));
        $finished=(int)($youth?$m['simulated']:$m['berechnet'])===1;$minute=(int)($m['minutes']??0);$hg=(int)($youth?$m['home_goals']:$m['home_tore']);$gg=(int)($youth?$m['guest_goals']:$m['gast_tore']);
        $canonical=['match_id'=>$id,'match_home_id'=>$home,'match_guest_id'=>$guest,'match_minutes'=>$minute,'match_simulated'=>$finished?1:0,'match_goals_home'=>$hg,'match_goals_guest'=>$gg];
        foreach(['decision_type','first_half_stoppage_minutes','regular_time_end_minute','extra_first_half_stoppage_minutes','penalty_goals_home','penalty_goals_guest','home_penalty_goals','guest_penalty_goals'] as $field)if(array_key_exists($field,$m))$canonical['match_'.$field]=$m[$field];
        if(!$youth&&!empty($m['live_presentation_started_at'])&&empty($m['live_presentation_finished'])&&class_exists('LiveMatchPresentationService')&&LiveMatchPresentationService::isEnabled()){
            $canonical=LiveMatchPresentationService::applyToMatchRecord($this->db,$canonical);$finished=!empty($canonical['match_simulated']);$minute=(int)$canonical['match_minutes'];$hg=(int)$canonical['match_goals_home'];$gg=(int)$canonical['match_goals_guest'];
        }
        if(!$youth&&$date>$this->now&&empty($m['live_presentation_started_at'])&&empty($m['live_presentation_finished'])&&class_exists('LiveMatchPresentationService')&&LiveMatchPresentationService::isEnabled()){$finished=false;$minute=0;}
        $score=['home'=>$hg,'guest'=>$gg,'regular'=>null,'extra'=>null,'penalties'=>null];$decision=$finished?(string)($m['decision_type']??''):'';
        if($finished && !$youth && in_array($decision,['extra_time','penalties'],true)){
            if(isset($m['home_goals_after_90'],$m['guest_goals_after_90']))$score['regular']=['home'=>(int)$m['home_goals_after_90'],'guest'=>(int)$m['guest_goals_after_90']];
            if(isset($m['home_goals_after_120'],$m['guest_goals_after_120'])){
                $score['extra']=['home'=>(int)$m['home_goals_after_120'],'guest'=>(int)$m['guest_goals_after_120']];
                $score['home']=$score['extra']['home'];$score['guest']=$score['extra']['guest'];
            }
        }
        if($decision==='penalties'){$a=$m['penalty_goals_home']??$m['home_penalty_goals']??null;$b=$m['penalty_goals_guest']??$m['guest_penalty_goals']??null;if($a!==null&&$b!==null)$score['penalties']=['home'=>(int)$a,'guest'=>(int)$b];}
        if($scoreDetails&&!$youth&&$finished&&in_array($decision,['extra_time','penalties'],true)&&class_exists('MatchTacticalAnalysisV2Service')&&class_exists('StandardMatchEventLedgerService')){
            $analysis=MatchTacticalAnalysisV2Service::build($canonical,StandardMatchEventLedgerService::loadEvents($this->db,$id,10000,true));
            if(!empty($analysis['score']['available'])){$score['home']=$analysis['score']['play']['home'];$score['guest']=$analysis['score']['play']['guest'];$score['regular']=$analysis['score']['regular'];$score['extra']=$analysis['score']['play'];$score['penalties']=$analysis['score']['penalties'];}
        }
        // Never use future score columns in a scheduled/live office ticket.
        if(!$finished&&$minute<1){$score['home']=null;$score['guest']=null;}
        $competition=trim((string)($m['league_name']??''));$logo=$type==='league'?$this->image('league',$m['league_logo']??''):'';
        if($type!=='league'){
            $config=$this->competitionLogos[$m['spieltyp']??$type]??$this->competitionLogos[$type]??[];
            $competition=trim((string)($m['pokalname']??$m['cup_name']??$config['name']??''));
            if($competition==='')$competition=['friendly'=>'Freundschaftsspiel','cup'=>'Pokalspiel','league'=>'Ligaspiel'][$type]??$this->i18n->getMessage('matchtype_'.$type);
            $logo=$this->image('cup',$config['logo']??'');
        }
        if($competition==='')$competition=$youth?'Jugendliga':'Ligaspiel';
        $round=$type==='league'&&((int)($m['spieltag']??$m['matchday']??0))>0?((int)($m['spieltag']??$m['matchday'])).'. Spieltag':trim((string)($m['pokalrunde']??$m['cup_round']??''));
        $design=$this->ticketDesigns[$home]??['variant'=>'stadium'];
        $url=$this->url($youth?'youth-match':'match','id='.$id);$won=null;
        if($finished){$end=$score['penalties']??['home'=>$score['home'],'guest'=>$score['guest']];$diff=$end['home']-$end['guest'];$won=$diff===0?'draw':(($diff>0)===($home===$teamId)?'win':'loss');}
        return ['id'=>$id,'timestamp'=>$date,'weekday'=>['So','Mo','Di','Mi','Do','Fr','Sa'][(int)date('w',$date)],'season_id'=>(int)($m['saison_id']??$m['youth_saison_id']??0),'season_label'=>$m['season_label']??'','focus_x'=>(int)(OfficeVisualService::position($design['focus_x']??50)),'focus_y'=>(int)(OfficeVisualService::position($design['focus_y']??50)),'date'=>date('d.m.Y',$date),'time'=>date('H:i',$date),'home_id'=>$home,'guest_id'=>$guest,'home'=>$m['home_name'],'guest'=>$m['guest_name'],'home_picture'=>$this->image('club',$m['home_picture']??''),'guest_picture'=>$this->image('club',$m['guest_picture']??''),'competition'=>$competition,'competition_logo'=>$logo,'round'=>$round,'type'=>$type,'stadium'=>$m['stadium_name']??'','background'=>OfficeVisualService::ticket($design,(string)($m['stadium_picture']??''),$this->context),'venue'=>$home===$teamId?'Heimspiel':'Auswärtsspiel','status'=>$finished?'Beendet':($minute>0?'Live':'Angesetzt'),'finished'=>$finished,'minute'=>$minute,'score'=>$score,'decision'=>$decision,'outcome'=>$won,'url'=>$url,'analysis_url'=>$youth?'':$url.'#analysis','stats_url'=>$url.'#statistic','highlights_url'=>$youth?'':$url.'#highlights','opponent_url'=>$this->url('team','id='.($home===$teamId?$guest:$home)), 'ticketing_url'=>(!$youth && !$finished && !$minute && $home===$this->pro ? $this->url('tickets','tab=prices&fixture='.$id) : '')];
    }
    public static function matchType(string $raw): string {return ['Ligaspiel'=>'league','liga'=>'league','Freundschaft'=>'friendly','Pokalspiel'=>'cup'][$raw]??($raw?:'friendly');}
    public static function blocked(array $p,?array $match,bool $youth=false): ?int {
        if(!$match)return null;
        if($youth)return max(0,(int)($p['gesperrt']??$p['matches_blocked']??0));
        if($match['type']==='friendly')return 0;
        return max(0,(int)($match['type']==='cup'?($p['gesperrt_cups']??0):($p['gesperrt']??0)));
    }
    private function availability(array $players,?array $match,string $key): array {
        $out=['total'=>count($players),'available'=>$match?0:null,'injured'=>0,'blocked'=>$match?0:null,'rows'=>[],'for_match'=>$match!==null,'other'=>0];
        $ids=array_map(static fn($p)=>(int)$p['id'],$players);$injuries=[];
        if($ids&&in_array('player_scope',$this->cols('player_injury_history'),true)){
            $scope=$key==='youth'?'youthplayer':'spieler';$rows=$this->q('SELECT I.* FROM player_injury_history I JOIN (SELECT player_id,MAX(id) latest FROM player_injury_history WHERE player_scope=? AND player_id IN ('.implode(',',$ids).') GROUP BY player_id) X ON X.latest=I.id',[$scope]);$injuries=array_column($rows,null,'player_id');
        }
        foreach($players as $p){$inj=max(0,(int)($p['verletzt']??$p['matches_injured']??0));$blocked=self::blocked($p,$match,$key==='youth');$other=!empty($p['einzeltraining']);$out['injured']+=(int)($inj>0);if($match)$out['blocked']+=(int)($blocked>0);$out['other']+=(int)$other;
            if($match&&!$inj&&!$blocked&&!$other)$out['available']++;
            if($inj||$blocked||$other){$history=$injuries[$p['id']]??[];$reasons=[];if($inj)$reasons[]=['type'=>'injury','text'=>(string)($history['injury_name']??'Verletzung'),'duration'=>$inj.' Spiel(e) verbleibend'];if($blocked)$reasons[]=['type'=>'block','text'=>$key==='youth'?'Jugendsperre':($match['type']==='cup'?'Pokalsperre':'Wettbewerbssperre'),'duration'=>$blocked.' Spiel(e) · '.$match['competition']];if($other)$reasons[]=['type'=>'other','text'=>'Im Einzeltraining','duration'=>'Aktuell nicht einsetzbar'];$out['rows'][]=['id'=>(int)$p['id'],'name'=>self::playerName($p),'position'=>$p['position_main']??$p['position']??'','url'=>$this->url($key==='youth'?'youthplayer':'player','id='.(int)$p['id']),'reasons'=>$reasons];}
        }
        return $out;
    }
    public static function playerName(array $p): string {return trim((string)($p['kunstname']??$p['pseudonym']??''))?:trim(($p['vorname']??$p['firstname']??'').' '.($p['nachname']??$p['lastname']??''));}
    private function lineup(int $team,array $match,array $players,string $key): array {
        if($key==='youth'){
            $r=$this->q('SELECT * FROM youthmatch WHERE id=?',[$match['id']])[0]??[];$side=(int)($r['home_team_id']??0)===$team?'home':'guest';$auto=!empty($r[$side.'_trainer_control']);
            $rows=$this->q("SELECT player_id FROM youthmatch_player WHERE match_id=? AND team_id=? AND state<>'Ersatzbank'",[$match['id'],$team]);$ids=array_column($rows,'player_id');
        }else{
            $fm=FormationDataService::getFormationByTeamId($this->ws,$this->db,$team,$match['id']);$auto=!empty($fm['trainer_control']);$ids=[];for($slot=1;$slot<=11;$slot++)if(!empty($fm['player'.$slot]))$ids[]=(int)$fm['player'.$slot];
        }
        $eligible=[];foreach($players as $p)if(empty($p['verletzt'])&&empty($p['matches_injured'])&&!self::blocked($p,$match,$key==='youth')&&empty($p['einzeltraining']))$eligible[(int)$p['id']]=true;
        $valid=count($ids)===11&&count(array_unique($ids))===11;foreach($ids as $id)if(!isset($eligible[(int)$id]))$valid=false;
        return ['complete'=>$valid,'automatic'=>$auto,'starters'=>count(array_unique($ids)),'text'=>$auto?'KI-Trainer aktiv':($valid?'Startelf vollständig gespeichert':'Aufstellung prüfen')];
    }
    private function standings(int $team,bool $youth): array {
        $rows=[];$name='';$seasonName='';$url='';
        if($youth){$c=YouthMatchesDataService::getPrimaryYouthLeagueSeasonContext($this->db,$team);$lid=(int)$c['league_id'];$sid=(int)$c['season_id'];
            if(($lid<1||$sid<1)&&$this->cols('youth_league_membership')){
                $membership=$this->q('SELECT M.youth_league_id,M.saison_id FROM youth_league_membership M LEFT JOIN saison S ON S.id=M.saison_id WHERE M.verein_id=? ORDER BY COALESCE(S.beendet,0),M.saison_id DESC,M.youth_league_id LIMIT 1',[$team])[0]??[];
                $lid=(int)($membership['youth_league_id']??0);$sid=(int)($membership['saison_id']??0);
            }
            if($lid<1||$sid<1)return []; $league=YouthLeagueDataService::getLeagueById($this->db,$lid);$rows=YouthLeagueDataService::getStandingsRows($this->db,$lid,$sid);$name=$league['name']??'';$seasonName=$this->q('SELECT name FROM saison WHERE id=?',[$sid])[0]['name']??'';$url=$this->url('youth-league-table','id='.$lid.'&season='.$sid);}
        else{
            $club=$this->q('SELECT V.liga_id,L.name FROM verein V LEFT JOIN liga L ON L.id=V.liga_id WHERE V.id=?',[$team])[0]??[];$lid=(int)($club['liga_id']??0);if(!$lid)return [];$name=$club['name']??'';
            $season=LeagueTablePresentationService::getCurrentSeasonRow($this->db,$lid);$seasonName=$season['name']??'';
            $url=$this->url('leaguetable','id='.$lid);$cols=$this->cols('spiel');
            if(!empty($season['id'])&&in_array('live_presentation_started_at',$cols,true)&&in_array('live_presentation_finished',$cols,true)&&class_exists('LiveMatchPresentationService')&&LiveMatchPresentationService::isEnabled()){
                $pending=$this->q("SELECT id FROM spiel WHERE saison_id=? AND spieltyp='Ligaspiel' AND berechnet='1' AND COALESCE(live_presentation_finished,0)=0 AND (COALESCE(live_presentation_started_at,0)>0 OR datum>?) LIMIT 1",[$season['id'],$this->now]);
                if($pending)return ['standings'=>[],'rank'=>null,'league'=>$name,'season'=>$seasonName,'season_id'=>(int)($sid??$season['id']??0),'table_url'=>$url,'table_notice'=>'Die Tabelle wird nach Abschluss der laufenden Live-Begegnungen wieder angezeigt.'];
            }
            $rows=TeamsDataService::getTeamsOfLeagueOrderedByTableCriteria($this->ws,$this->db,$lid);
            // Same table projection as the existing league page; no new ranking rules.
            if(!empty($season['id'])&&class_exists('LeagueLiveTableService'))$rows=LeagueLiveTableService::applyLiveStandingsToTeams($this->db,(int)$season['id'],$rows,LeagueTablePresentationService::getCurrentMatchday($this->db,(int)$season['id']));
            $url=$this->url('leaguetable','id='.$lid);
        }
        $normalized=[];$own=null;foreach($rows as $i=>$row){$id=(int)($row['id']??$row['verein_id']??0);$rank=$i+1;if($id===$team)$own=$rank;$normalized[]=['rank'=>$rank,'id'=>$id,'name'=>$row['name']??$row['club_name']??'','picture'=>$this->image('club',$row['picture']??$row['club_picture']??''),'played'=>(int)($row['matches']??$row['played']??0),'difference'=>(int)($row['goals_diff']??$row['goal_diff']??0),'points'=>(int)($row['score']??$row['points']??0),'wins'=>$row['wins']??null,'draws'=>$row['draws']??null,'losses'=>$row['defeats']??$row['losses']??null,'goals'=>$row['goals']??$row['goals_for']??null,'against'=>$row['goals_received']??$row['goals_against']??null,'own'=>$id===$team];}
        $start=$own===null?0:max(0,min(count($normalized)-5,$own-3));return ['standings'=>array_slice($normalized,$start,5),'rank'=>$own,'league'=>$name,'season'=>$seasonName,'season_id'=>(int)($sid??$season['id']??0),'table_url'=>$url];
    }
    private function playerAge(array $player): ?int {
        $birthday=DateTimeImmutable::createFromFormat('!Y-m-d',(string)($player['geburtstag']??''));
        $today=new DateTimeImmutable(date('Y-m-d',$this->now));
        if($birthday && $birthday->format('Y-m-d')===$player['geburtstag'] && $birthday<=$today
            && $this->ws->getConfig('players_aging')==='birthday') return $birthday->diff($today)->y;
        $age=(int)($player['age']??$player['alter']??0);
        return $age>0?$age:null;
    }

    public function playerDetail(): ?array {
        $id = filter_var($this->ws->getRequestParameter('office_player'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $scope = $this->ws->getRequestParameter('office_player_team');
        if (!$id || !in_array($scope,['pro','reserve','youth'],true)) throw new InvalidArgumentException('Spielerauswahl ungültig.');
        $youth = $scope==='youth';
        $clubId = $scope==='reserve' ? $this->reserve : $this->pro;
        if (!$clubId || ($youth && !$this->ws->getConfig('youth_enabled'))) return null;
        $club = $this->q('SELECT name,bild FROM verein WHERE id=? AND status=1',[$clubId])[0]??null;
        if (!$club) return null;
        $table = $youth ? 'youthplayer' : 'spieler';
        $clubColumn = $youth ? 'team_id' : 'verein_id';
        $player = $this->q("SELECT * FROM $table WHERE id=? AND $clubColumn=?".($youth?'':" AND status='1'"),[$id,$clubId])[0]??null;
        if (!$player) return null;

        $selection = ['reserve_club'=>$this->reserve,'current_scope'=>$scope,'team'=>$this->detailParameter('stats_team')?:$scope,
            'competition'=>$this->detailParameter('stats_competition')];
        $selection['period'] = $this->detailParameter('stats_period')?:'all';
        if (!in_array($selection['period'],['all','last5','last10','custom'],true)) throw new InvalidArgumentException('Unbekannter Zeitraum.');
        $season = $this->detailParameter('stats_season');
        if ($season!=='' && $season!=='all' && !ctype_digit($season)) throw new InvalidArgumentException('Unbekannte Saison.');
        if ($season!=='') $selection['season']=$season;
        foreach (['from','to'] as $key) {
            $value = $selection['period']==='custom' ? $this->detailParameter('stats_'.$key) : '';
            if ($value!=='') {
                $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
                if (!$date || $date->format('Y-m-d')!==$value) throw new InvalidArgumentException('Ungültiges Datum.');
            }
            $selection[$key]=$value;
        }
        if ($selection['from']!=='' && $selection['to']!=='' && $selection['from']>$selection['to']) throw new InvalidArgumentException('Ungültiger Datumsbereich.');
        $result = PlayerProfileStatsService::getOfficePerformance($this->db,[$id],false,$youth,$selection);

        $identity = $this->contract($player,$scope,true);
        $identity['club'] = $club['name'];
        $identity['club_logo'] = $this->image('club',$club['bild']);
        $identity['nation'] = trim((string)($player['nation']??$player['nationalitaet']??''));
        $flag = $identity['nation']!=='' && class_exists('PlayersDataService') ? PlayersDataService::getFlagFilename($identity['nation']) : '';
        $identity['flag'] = $flag && basename($flag)===$flag && is_file(BASE_FOLDER.'/img/flags/players/'.$flag.'.png')
            ? $this->context.'/img/flags/players/'.rawurlencode($flag).'.png' : '';
        $identity['number'] = null;
        if ($this->cols('squad_number_assignment')) {
            $identity['number'] = $this->q('SELECT shirt_number FROM squad_number_assignment WHERE team_id=? AND squad_scope=? AND player_scope=? AND player_id=?',
                [$clubId,$scope,$youth?'youth':'pro',$id])[0]['shirt_number']??null;
        }
        $identity['bonus'] = [];
        foreach (['Torprämie'=>'vertrag_torpraemie','Einsatzprämie'=>'vertrag_einsatzpraemie','Vorlagenprämie'=>'vertrag_vorlagenpraemie',
                  'Titelprämie'=>'vertrag_titelpraemie','Zu-null-Prämie'=>'vertrag_zu_null_praemie'] as $label=>$field) {
            if ($identity['has_contract'] && isset($player[$field])) $identity['bonus'][$label]=(int)$player[$field];
        }
        $identity['contract_start'] = null;
        foreach (['vertrag_beginn','contract_start_date','contract_start'] as $field) {
            if (($start=self::contractDate($player[$field]??null))!==null) { $identity['contract_start']=date('d.m.Y',$start); break; }
        }
        $identity['loan'] = isset($player['lending_owner_id']) ? (int)$player['lending_owner_id']>0 : null;
        $identity['loan_seasons'] = $identity['loan'] && isset($player['lending_matches']) ? (int)$player['lending_matches'] : null;

        $logos=[];
        $genericLogos=$this->cols('competition_logo')?array_column($this->q('SELECT match_type,logo FROM competition_logo'),'logo','match_type'):[];
        foreach ($result['competitions'] as &$competition) {
            $competition['logo']=$this->image($competition['folder'],$competition['file']);
            if (!$competition['logo']) {
                $prefix=strtok($competition['key'],'-');
                $generic=['F'=>['friendly','Freundschaft'],'P'=>['cup','Pokalspiel'],'L'=>['league','Ligaspiel'],'YL'=>['league','Ligaspiel']];
                foreach ($generic[$prefix]??[] as $type) {
                    if (empty($genericLogos[$type])) continue;
                    $competition['logo']=$this->image('cup',$genericLogos[$type]);
                    break;
                }
            }
            $logos[$competition['key']]=$competition['logo'];
            unset($competition['file'],$competition['folder']);
        }
        unset($competition);
        foreach ($result['recent'] as &$appearance) {
            $appearance['date']=(int)$appearance['match_ts']>0?date('d.m.Y',(int)$appearance['match_ts']):null;
            $appearance['home_picture']=$this->image('club',$appearance['home_logo']);
            $appearance['guest_picture']=$this->image('club',$appearance['guest_logo']);
            $appearance['competition_logo']=$logos[$appearance['comp_key']]??'';
            $appearance['url']=$this->url($youth?'youth-match':'match','id='.(int)$appearance['match_id'].($youth?'':'&analysis_player='.$id.'#players'));
        }
        unset($appearance);
        return $result+['player'=>$identity];
    }

    private function detailParameter(string $name): string {
        $value=$this->ws->getRequestParameter($name);
        if ($value===null) return '';
        if (!is_scalar($value) || strlen((string)$value)>256) throw new InvalidArgumentException('Ungültiger Filter.');
        return (string)$value;
    }

    private static function contractDate($value): ?int {
        if (is_numeric($value) && (int)$value>0) return (int)$value;
        if (!is_string($value)) return null;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
        return $date && $date->format('Y-m-d')===$value ? $date->getTimestamp() : null;
    }

    private function contract(array $p,string $key,bool $includeMissing=false): ?array {
        $date=null;
        foreach (['rmd_contract_until','contract_end','vertrag_ende','contract_end_date'] as $column) {
            if (($date=self::contractDate($p[$column]??null))!==null) break;
        }
        $raw=$p['vertrag_spiele']??$p['contract_matches']??null;$seasons=filter_var($raw,FILTER_VALIDATE_INT);$seasons=$seasons!==false&&$seasons>0?$seasons:null;
        $hasContract=$date!==null||$seasons!==null;
        if(!$hasContract&&!$includeMissing)return null;
        $days=null;
        // Calendar days are displayed only when the schema actually stores an end date.
        if($date!==null){$today=new DateTimeImmutable(date('Y-m-d',$this->now));$days=(int)$today->diff(new DateTimeImmutable(date('Y-m-d',$date)))->format('%r%a');}
        $warn=$days!==null?($days<=(int)$this->ws->getConfig('office_contract_critical_days',30)?'critical':($days<=(int)$this->ws->getConfig('office_contract_urgent_days',90)?'high':($days<=(int)$this->ws->getConfig('office_contract_observe_days',180)?'normal':'info'))):($seasons!==null&&$seasons<=(int)$this->ws->getConfig('office_contract_warning_seasons',1)?'high':'info');
        return ['id'=>(int)$p['id'],'team'=>$key,'name'=>self::playerName($p),'position'=>$p['position_main']??$p['position']??'','picture'=>$this->image('player',$p['picture']??''),'age'=>$this->playerAge($p),'salary'=>$hasContract&&isset($p['vertrag_gehalt'])?(int)$p['vertrag_gehalt']:null,'market'=>isset($p['marktwert'])?(int)$p['marktwert']:null,'clause'=>!empty($p['vertrag_ausstiegsklausel'])?(int)$p['vertrag_ausstiegsklausel']:null,'end'=>$date,'end_label'=>$date?date('d.m.Y',$date):($seasons?'Saisonvertrag':'Nicht hinterlegt'),'seasons'=>$seasons,'days'=>$days,'remaining'=>$days!==null?($days<0?'Abgelaufen':($days===0?'Endet heute':$days.($days===1?' Tag':' Tage'))):($seasons?$seasons.($seasons===1?' Saison':' Saisons'):'–'),'priority'=>$warn,'has_contract'=>$hasContract,'url'=>$this->url($key==='youth'?'youthplayer':'player','id='.(int)$p['id']),'negotiate_url'=>$key==='youth'||!$hasContract?'':$this->url('extend-contract','id='.(int)$p['id'])];
    }
    public function calendarDeadlines(int $start,int $end): array {
        $dates = array_values(array_intersect(['rmd_contract_until','contract_end','vertrag_ende','contract_end_date'],$this->cols('spieler')));
        if (!$dates) return [];
        $clubs = array_values(array_filter([$this->pro,$this->reserve]));
        $rows = $this->q("SELECT id,verein_id,vorname,nachname,kunstname,".implode(',',$dates).
            " FROM spieler WHERE status=1 AND verein_id IN (".implode(',',array_fill(0,count($clubs),'?')).")",$clubs);
        $out = [];
        foreach ($rows as $row) {
            $contract = $this->contract($row,(int)$row['verein_id']===$this->reserve?'reserve':'pro');
            if ($contract && $contract['end'] && $contract['end'] >= $start && $contract['end'] < $end) $out[] = $contract;
        }
        return $out;
    }

    private function personal(): array {
        $out=['notes'=>[],'tasks'=>[],'notes_available'=>false,'tasks_available'=>false,'calendar_available'=>false,'api'=>$this->context.'/fmpad.php'];
        try{$service=new FmPadService($this->db,$this->ws,$this->i18n);}catch(Throwable $error){return $out;}
        try{$out['notes']=$service->read('notes',[])['notes'];$out['notes_available']=true;}catch(Throwable $error){}
        try{$out['tasks']=$service->read('tasks',['view'=>'all'])['tasks'];$out['tasks_available']=true;}catch(Throwable $error){}
        try{$service->assertApp('calendar');$out['calendar_available']=true;}catch(Throwable $error){}
        return $out;
    }
    private function agenda(array $tiers,array $contracts,array $tasks): array {
        $out=[];foreach($tiers as $key=>$tier){$next=$tier['next'][0]??null;if(!$next)continue;
            if($tier['lineup']!==null&&!$tier['lineup']['complete']&&!$tier['lineup']['automatic'])$out[]=['id'=>'formation-'.$key,'priority'=>'critical','title'=>$tier['label'].': Aufstellung festlegen','description'=>$next['competition'].' · '.$next['date'],'url'=>$tier['formation_url'],'due'=>$next['timestamp'],'automatic'=>true];
            $a=$tier['availability'];if($a&&($a['injured']||$a['blocked']))$out[]=['id'=>'absence-'.$key,'priority'=>'high','title'=>$tier['label'].': Ausfälle beachten','description'=>$a['injured'].' verletzt · '.($a['blocked']??0).' für dieses Spiel gesperrt','target'=>'availability','team'=>$key,'automatic'=>true];
        }
        foreach($contracts as $c)if(in_array($c['priority'],['critical','high','normal'],true))$out[]=['id'=>'contract-'.$c['team'].'-'.$c['id'],'priority'=>$c['priority'],'title'=>'Vertrag prüfen: '.$c['name'],'description'=>$c['remaining'],'due'=>$c['end'],'url'=>$c['negotiate_url']?:$c['url'],'automatic'=>true];
        foreach($tasks as $t)if($t['status']==='open')$out[]=['id'=>'task-'.$t['id'],'task_id'=>$t['id'],'priority'=>['urgent'=>'critical','high'=>'high','normal'=>'normal','low'=>'info'][$t['priority']]??'normal','title'=>$t['title'],'description'=>$t['description'],'due'=>$t['due_at'],'target'=>'reminders','automatic'=>false];
        $order=['critical'=>0,'high'=>1,'normal'=>2,'info'=>3];usort($out,static fn($a,$b)=>[$order[$a['priority']],$a['due']??PHP_INT_MAX,$a['id']]<=>[$order[$b['priority']],$b['due']??PHP_INT_MAX,$b['id']]);return $out;
    }
    private function week(int $offset,array $tiers,array $personal): array {
        $start=(new DateTimeImmutable(date('Y-m-d',$this->now)))->modify(($offset*7).' days');$end=$start->modify('+7 days');$days=[];$short=['SO','MO','DI','MI','DO','FR','SA'];
        for($i=0;$i<7;$i++){$d=$start->modify('+'.$i.' days');$days[$d->format('Y-m-d')]=['date'=>$d->format('d.m.'),'weekday'=>$short[(int)$d->format('w')],'today'=>$d->format('Y-m-d')===date('Y-m-d',$this->now),'events'=>[]];}
        foreach($tiers as $key=>$tier)if($tier['exists'])foreach($this->loadMatches($tier['id'],$key==='youth',$start->getTimestamp(),$end->getTimestamp())['next'] as $m){$day=date('Y-m-d',$m['timestamp']);$days[$day]['events'][]=['type'=>'match','team'=>$key,'title'=>($m['venue']==='Heimspiel'?$m['guest']:$m['home']),'time'=>$m['time'],'url'=>$m['url'],'picture'=>$m['venue']==='Heimspiel'?$m['guest_picture']:$m['home_picture'],'meta'=>$tier['label'].' · '.$m['venue'].' · '.$m['competition'],'result'=>$m['finished']?$m['score']['home'].' : '.$m['score']['guest']:'','sort'=>$m['timestamp']];}
        if($personal['calendar_available']&&$this->cols('fmpad_event'))foreach($this->q('SELECT id,title,start_at FROM fmpad_event WHERE user_id=? AND start_at>=? AND start_at<? ORDER BY start_at,id',[$this->uid,$start->getTimestamp(),$end->getTimestamp()]) as $event){$day=date('Y-m-d',$event['start_at']);$days[$day]['events'][]=['type'=>'personal','team'=>'all','title'=>$event['title'],'time'=>date('H:i',$event['start_at']),'url'=>'','picture'=>'','meta'=>'Persönlicher Termin','result'=>'','sort'=>(int)$event['start_at']];}
        if (TrainingCenterService::installed($this->db)) {
            $first=$start->format('Y-m-d');
            $until=$end->format('Y-m-d');
            foreach ($tiers as $key=>$tier) {
                if (!$tier['exists']) continue;
                foreach (TrainingCenterService::units($this->db,$tier['id'],$key,$first,$until) as $unit) {
                    if (!in_array($unit['state'],['planned','done'],true) || !isset(TrainingCenterService::TYPES[$unit['kind']])) continue;
                    $timestamp=(int)$unit['due_at'];
                    $trainingWeek=(int)(TrainingCenterService::monday($this->now)->diff(
                        TrainingCenterService::monday($timestamp))->format('%r%a')/7);
                    $days[$unit['training_date']]['events'][]=[
                        'type'=>$unit['kind']==='free'?'rest':'training','team'=>$key,
                        'title'=>TrainingCenterService::TYPES[$unit['kind']][0],
                        'time'=>date('H:i',$timestamp),'url'=>$this->url('training','training_tab=plan&squad='.$key.'&training_week='.$trainingWeek),
                        'picture'=>'','meta'=>$tier['label'].' · Trainingsplan','result'=>'','sort'=>$timestamp,
                    ];
                }
            }
        }
        if($this->cols('trainingcamp_history_day')&&$this->cols('trainingcamp_history')){
            $clubIds=array_values(array_filter([$this->pro,$this->reserve],static fn($id)=>$id>0));
            $rows=$this->q('SELECT H.verein_id,H.datum_start,D.day_no,D.title,D.load_level FROM trainingcamp_history H JOIN trainingcamp_history_day D ON D.history_id=H.id WHERE H.verein_id IN ('.implode(',',array_fill(0,count($clubIds),'?')).') AND H.datum_start<? AND H.datum_ende>=?',array_merge($clubIds,[$end->getTimestamp(),$start->getTimestamp()]));
            foreach($rows as $row){$day=(new DateTimeImmutable(date('Y-m-d',(int)$row['datum_start'])))->modify('+'.max(0,(int)$row['day_no']-1).' days')->format('Y-m-d');if(!isset($days[$day]))continue;$key=(int)$row['verein_id']===$this->reserve?'reserve':'pro';$days[$day]['events'][]=['type'=>mb_stripos($row['title'],'ruhe')!==false?'rest':'training','team'=>$key,'title'=>$row['title'],'time'=>'','url'=>$this->url('trainingcamp'),'picture'=>'','meta'=>'Trainingslager · '.$tiers[$key]['label'],'result'=>'','sort'=>strtotime($day)];}
        }
        foreach($days as &$day)usort($day['events'],static fn($a,$b)=>$a['sort']<=>$b['sort']);unset($day);return array_values($days);
    }
}
