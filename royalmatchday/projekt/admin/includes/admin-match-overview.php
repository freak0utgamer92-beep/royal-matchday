<?php

final class AdminMatchOverview {
    public const AREAS=['all'=>'Alle','first'=>'Profis','reserve'=>'Reserve','youth'=>'Jugend'];
    public const PERIODS=['today'=>'Heute','tomorrow'=>'Morgen','yesterday'=>'Gestern','week'=>'Diese Woche',
        'nextweek'=>'Nächste Woche','next7'=>'Nächste 7 Tage','previous7'=>'Vergangene 7 Tage',
        'past'=>'Vergangene Spiele','month'=>'Dieser Monat','all'=>'Alle Spiele',
        'custom'=>'Benutzerdefinierter Zeitraum','upcoming'=>'Bevorstehend'];
    public const TYPES=['league'=>'Ligaspiele','cup'=>'Nationale Pokalspiele','international'=>'Internationale Vereinswettbewerbe',
        'supercup'=>'Supercups','national'=>'Nationalmannschaftsspiele','friendly'=>'Freundschaftsspiele',
        'community'=>'Community-Wettbewerbe','other'=>'Weitere Wettbewerbe'];
    public const STATES=['planned'=>'Geplant','soon'=>'Anstoß bevorstehend','live'=>'Live','finished'=>'Abgeschlossen',
        'pending'=>'Noch nicht simuliert','postponed'=>'Verschoben','abandoned'=>'Abgebrochen','cancelled'=>'Abgesagt','error'=>'Simulationsfehler'];
    public const SORT=['kickoff'=>'Anstoß','nation'=>'Nation','competition'=>'Wettbewerb','matchday'=>'Spieltag',
        'home'=>'Heimverein','away'=>'Gastverein','state'=>'Spielstatus'];

    public array $filters=[];
    public array $options=[];
    public array $clubs=[];
    public string $area;
    public string $view;
    public string $sort;
    public string $direction;
    public int $limit;
    public int $page;
    public string $dateError='';
    private string $source;
    private array $sourceArgs=[];
    private int $now;
    private DateTimeImmutable $day;

    public function __construct(private DbConnection $db,public readonly bool $youth,array $input,string $defaultView='table') {
        $this->now=getNowAsTimestamp();
        $this->day=(new DateTimeImmutable('@'.$this->now))->setTimezone(new DateTimeZone(getConfig('time_zone','Europe/Berlin')))->setTime(0,0);
        $area=self::value($input,'area');
        $this->area=$youth?'youth':(in_array($area,['first','reserve'],true)?$area:'all');
        $view=self::value($input,'view')?:$defaultView;
        $this->view=$view==='grouped'?'grouped':'table';
        $sort=self::value($input,'sort');
        $this->sort=isset(self::SORT[$sort])?$sort:'kickoff';
        $direction=self::value($input,'dir');
        $this->direction=$direction==='desc' || ($direction==='' && self::value($input,'period')==='past')?'DESC':'ASC';
        $limit=(int)self::value($input,'limit');
        $this->limit=in_array($limit,[20,50,100],true)?$limit:20;
        $this->page=max(1,min(10000000,(int)self::value($input,'page')));
        $this->source=$this->projection();
        $this->buildFilters($input);
    }

    public static function value(array $input,string $key): string {
        return is_scalar($input[$key]??null)?mb_substr(trim((string)$input[$key]),0,180):'';
    }

    private function query(string $sql,array $args=[]): array {
        return RmdSpotlightService::query($this->db,$sql,$args);
    }

    private function projection(): string {
        $table=$this->youth?'youthmatch':'spiel';
        $cols=array_column($this->query("SHOW COLUMNS FROM $table"),'Field');
        $has=static fn(string $column)=>in_array($column,$cols,true);
        $j=$this->youth;
        $kickoff=$j?'M.matchdate':'M.datum';
        $home=$j?'M.home_team_id':'M.home_verein';
        $away=$j?'M.guest_team_id':'M.gast_verein';
        $season=$j?'M.youth_saison_id':'M.saison_id';
        $report=$j?"EXISTS(SELECT 1 FROM youthmatch_reportitem R WHERE R.match_id=M.id)":"COALESCE(M.bericht,'')<>''";
        $ticker=$j?"EXISTS(SELECT 1 FROM youth_matchreport R WHERE R.match_id=M.id)":"EXISTS(SELECT 1 FROM matchreport R WHERE R.match_id=M.id)";
        if ($j && !ImportGovernanceService::tableExists($this->db,'youth_matchreport')) $ticker='0';
        $leagueJoin=$j?'NULL':'COALESCE(NULLIF(M.liga_id,0),S.liga_id)';
        $leagueId=$j ? ($has('youth_league_id')?'M.youth_league_id':'NULL') : 'L.id';
        $isLeague=$j ? ($has('youth_league_match')?'M.youth_league_match=1':'0') : "M.spieltyp='Ligaspiel'";
        $internationalYouth=$j && $has('international_phase')?'M.international_phase IS NOT NULL':'0';
        $youthJoin=$j?" LEFT JOIN youth_league YL ON YL.id=$leagueId":'';
        $runLeague=$j?'COALESCE(L.visibility_mode,HL.visibility_mode,GL.visibility_mode)':'L.visibility_mode';
        $seasonLeague=$j?'S.liga_id':$leagueJoin;
        $isYouthTeam="(H.team_type='u19' OR G.team_type='u19')";
        $isReserve="(L.is_reserve=1 OR H.is_reserve=1 OR G.is_reserve=1 OR H.team_type IN ('reserve','u23') OR G.team_type IN ('reserve','u23'))";
        $national="(COALESCE(H.nationalteam,'0')='1' OR COALESCE(G.nationalteam,'0')='1')";
        $clubNation="COALESCE(NULLIF(HL.land,''),NULLIF(GL.land,''),'')";
        $area=$j?"'youth'":"CASE WHEN $isYouthTeam THEN 'youth' WHEN $isReserve THEN 'reserve' ELSE 'first' END";
        $played=$j?"COALESCE(M.simulated,'0')='1'":"M.berechnet='1'";
        $presentation=!$j && $has('live_presentation_started_at') && $has('live_presentation_finished')
            && $has('live_presented_home_goals') && $has('live_presented_guest_goals')
            ? '(COALESCE(M.live_presentation_started_at,0)>0 AND COALESCE(M.live_presentation_finished,0)=0)' : null;
        $live=!$j?'M.minutes IS NOT NULL AND M.minutes>0':'0';
        $stateField=$has('status')?"LOWER(COALESCE(M.status,''))":"''";
        $decision=$has('decision_type')?"M.decision_type='abandoned'":'0';
        $errorParts=[];
        if ($has('rmd_simulation_error')) $errorParts[]="NULLIF(M.rmd_simulation_error,'')";
        if ($j && $has('international_last_error')) $errorParts[]="NULLIF(M.international_last_error,'')";
        $error=$errorParts?'COALESCE('.implode(',',$errorParts).",'')":"''";
        $state="CASE WHEN $stateField IN ('cancelled','canceled','abgesagt') THEN 'cancelled'
            WHEN $stateField IN ('abandoned','abgebrochen') OR $decision THEN 'abandoned'
            WHEN $stateField IN ('postponed','verschoben') THEN 'postponed'
            WHEN $kickoff>UNIX_TIMESTAMP() AND ($played OR $live) THEN 'error'
            ".($presentation?"WHEN $presentation THEN 'live'":'')."
            WHEN $played THEN 'finished' WHEN $error<>'' THEN 'error'
            WHEN $live OR $stateField='live' THEN 'live'
            WHEN $kickoff BETWEEN ? AND ? THEN 'soon' ELSE 'planned' END";
        $this->sourceArgs=[$this->now,$this->now+3600];
        $round=$j?"CASE M.international_phase WHEN 0 THEN 'Ligaphase' WHEN 1 THEN 'Play-offs' WHEN 2 THEN 'Achtelfinale' WHEN 3 THEN 'Viertelfinale' WHEN 4 THEN 'Halbfinale' WHEN 5 THEN 'Finale' END":"NULLIF(M.pokalrunde,'')";
        if ($j && !$has('international_phase')) $round='NULL';
        $day=$j?($has('youth_spieltag')?'M.youth_spieltag':'NULL'):'M.spieltag';
        $clubCompetitionNames=FmtvMedia::international();
        $internationalNames=array_keys(array_filter($clubCompetitionNames,static fn($kind)=>$kind!=='sc'));
        $super=array_search('sc',$clubCompetitionNames,true)?:'Super Cup';
        $nameExpr="COALESCE(NULLIF(M.pokalname,''),'')";
        $edition="REGEXP_REPLACE($nameExpr,'[[:space:]]+(Saison[[:space:]]+)?[0-9]{1,4}([/–-][0-9]{2,4})?$','')";
        $knownCups=[];
        foreach (CompetitionCoreConfiguration::NATIONS as $country) $knownCups[]=$country[3];
        if (!$j && ImportGovernanceService::tableExists($this->db,'competition_config')) {
            foreach ($this->query("SELECT display_name FROM competition_config WHERE competition_type='national_cup'") as $row) {
                if ($row['display_name']!=='') $knownCups[]=$row['display_name'];
            }
        }
        $literal=fn(array $names)=>implode(',',array_map(fn($name)=>"'".$this->db->connection->real_escape_string($name)."'",$names));
        $international="($nameExpr IN (".$literal($internationalNames).") OR $edition IN (".$literal($internationalNames)."))";
        $cup="($nameExpr IN (".$literal($knownCups).") OR $edition IN (".$literal($knownCups).") OR C.cup_name IS NOT NULL)";
        $cupJoin=!$j && ImportGovernanceService::tableExists($this->db,'competition_season')
            ? ' LEFT JOIN (SELECT season_id,cup_name FROM competition_season GROUP BY season_id,cup_name) C ON C.season_id=M.saison_id AND C.cup_name=M.pokalname' :'';
        if (!$cupJoin) $cup=str_replace('OR C.cup_name IS NOT NULL','',$cup);
        $type=$j?"CASE WHEN $internationalYouth THEN 'international' WHEN $isLeague THEN 'league' ELSE 'friendly' END":
            "CASE WHEN $national THEN 'national' WHEN $isLeague THEN 'league'
            WHEN $nameExpr=".$literal([$super])." OR $edition=".$literal([$super])." THEN 'supercup'
            WHEN $international THEN 'international' WHEN M.spieltyp='Freundschaft' THEN 'friendly'
            WHEN $cup THEN 'cup' WHEN M.spieltyp='Community' THEN 'community' ELSE 'other' END";
        $competition=$j?"CASE WHEN $internationalYouth THEN 'UEFA Youth League' WHEN $isLeague THEN COALESCE(YL.name,'Jugendliga') ELSE 'Jugendfreundschaftsspiel' END":
            "CASE WHEN $isLeague THEN COALESCE(L.name,'Liga ohne Zuordnung') WHEN $nameExpr<>'' THEN M.pokalname WHEN $national THEN 'Nationalmannschaften' ELSE M.spieltyp END";
        $nation=$j?"CASE WHEN $internationalYouth THEN 'International' ELSE COALESCE(NULLIF(YL.land,''),$clubNation) END":
            "CASE WHEN NOT ($isLeague) AND ($international OR $nameExpr=".$literal([$super]).") THEN 'International' WHEN $national THEN $clubNation
              ELSE COALESCE(NULLIF(L.land,''),$clubNation) END";
        $competitionKey=$j?"CASE WHEN $isLeague AND NOT ($internationalYouth) AND $leagueId>0 THEN CONCAT('l',$leagueId) ELSE CONCAT('n',$competition) END":
            "CASE WHEN $isLeague AND L.id>0 THEN CONCAT('l',L.id) ELSE CONCAT('n',$competition) END";
        $ref=$j?'NULL':'R.name';
        $refId=$j?'NULL':'R.id';
        $venue=$j?'NULL':'V.stadionname';
        $venueId=$j?'NULL':'V.id';
        $refJoin=$j?'':' LEFT JOIN referee R ON R.id=M.referee_id LEFT JOIN stadion V ON V.id=M.stadion_id';
        if (!$j && !in_array('stadionname',array_column($this->query('SHOW COLUMNS FROM stadion'),'Field'),true)) $venue='V.name';
        $leagueLogo=$j?'NULL':'L.logo';
        $goalsHome=$j?'M.home_goals':($presentation?"IF($presentation,M.live_presented_home_goals,M.home_tore)":'M.home_tore');
        $goalsAway=$j?'M.guest_goals':($presentation?"IF($presentation,M.live_presented_guest_goals,M.gast_tore)":'M.gast_tore');
        $error="CASE WHEN $kickoff>UNIX_TIMESTAMP() AND ($played OR $live)
            THEN 'Berechnung vor dem gespeicherten Anstoß festgestellt' ELSE $error END";
        return "(SELECT M.id,$kickoff kickoff,$home home_id,$away away_id,H.name home,G.name away,
            H.bild home_logo,G.bild away_logo,$goalsHome home_goals,$goalsAway away_goals,
            $area area,$type kind,$nation nation,HL.land home_nation,GL.land away_nation,
            $competition competition,$competitionKey competition_id,$leagueLogo competition_logo,
            $day matchday,$round round_name,$state state,$played played,$error simulation_error,
            $report report_present,$ticker ticker_present,$ref referee,$refId referee_id,$venue venue,$venueId venue_id,
            $runLeague operation,CASE WHEN CY.id IS NOT NULL THEN CONCAT('c',CY.id) WHEN S.id IS NOT NULL THEN CONCAT('s',S.id) END season_id,
            COALESCE(CY.name,S.name) season_name,COALESCE(CY.start_date,0) season_start,
            COALESCE(CY.status='active',S.beendet='0',0) season_current
            FROM $table M LEFT JOIN verein H ON H.id=$home LEFT JOIN verein G ON G.id=$away
            LEFT JOIN saison S ON S.id=$season LEFT JOIN season_cycle CY ON CY.id=S.season_cycle_id
            LEFT JOIN liga L ON L.id=$seasonLeague LEFT JOIN liga HL ON HL.id=H.liga_id LEFT JOIN liga GL ON GL.id=G.liga_id
            $youthJoin $refJoin $cupJoin) X";
    }

    private function buildFilters(array $input): void {
        $period=self::value($input,'period');
        $this->filters['period']=isset(self::PERIODS[$period])?$period:(($input['filterreset']??'')==='1'?'all':'upcoming');
        if ($this->filters['period']==='custom') {
            foreach (['from','to'] as $name) {
                $value=self::value($input,$name);
                if ($value!=='' && !$this->calendarDate($value)) $this->dateError='Bitte einen gültigen Datumsbereich eingeben.';
                elseif ($value!=='') $this->filters[$name]=$value;
            }
            if (($this->filters['from']??'')>($this->filters['to']??'9999') && isset($this->filters['to'])) {
                $this->dateError='Das Enddatum muss am oder nach dem Startdatum liegen.';
            }
        }
        $season=$this->facet('season_id','season_name','season_start DESC, season_name',false);
        foreach ($this->query("SELECT id,name FROM season_cycle WHERE status IN ('planned','setup','active','running') ORDER BY start_date DESC,id DESC") as $cycle) {
            $season['c'.$cycle['id']]??=$cycle['name'];
        }
        if ($season) $season=['current'=>'Aktuelle Saison']+$season;
        $this->select($input,'season',$season);
        $nations=$this->facet('nation','nation','nation',true);
        $table=$this->youth?'youth_league':'liga';
        $area=$this->youth || $this->area==='all'?'1':($this->area==='reserve'?'is_reserve=1':'is_reserve=0');
        $nations+=array_column($this->query("SELECT DISTINCT land FROM $table WHERE $area AND COALESCE(land,'')<>''"),'land','land');
        ksort($nations,SORT_NATURAL|SORT_FLAG_CASE);
        $this->select($input,'nation',$nations);
        $present=$this->facet('kind','kind','kind',true);
        $leagues=$this->leagueCatalog();
        $catalog=$this->competitionCatalog($leagues);
        $present+=array_fill_keys(array_keys($catalog),true);
        $this->select($input,'kind',array_intersect_key(self::TYPES,$present));
        $oper=$this->facet('operation','operation','operation',true);
        if (($this->filters['kind']??'league')==='league') {
            foreach (array_filter(array_column($leagues,'visibility_mode')) as $mode) $oper[$mode]=true;
        }
        $this->select($input,'operation',array_intersect_key(['active'=>'Aktive Managerligen','background'=>'Hintergrundligen'],$oper));
        if (isset($this->filters['operation'])) {
            $leagues=array_filter($leagues,fn($league)=>$league['visibility_mode']===$this->filters['operation']);
            $catalog['league']=array_column($leagues,'name','id');
        }
        $competitions=$this->facet('competition_id','competition','competition',true);
        foreach ($catalog as $type=>$choices) {
            if (!isset($this->filters['kind']) || $this->filters['kind']===$type) $competitions+=$choices;
        }
        asort($competitions,SORT_NATURAL|SORT_FLAG_CASE);
        $this->select($input,'competition',$competitions);
        $this->select($input,'matchday',array_map(static fn($v)=>$v.'. Spieltag',$this->facet('matchday','matchday','matchday',true,'matchday>0')));
        $this->select($input,'round',$this->facet('round_name','round_name','round_name',true));
        $this->select($input,'state',self::STATES);
        [$where,$args]=$this->where(array_diff_key($this->filters,['state'=>true]),false);
        $clubs=$this->query("SELECT V.id,V.name,V.bild FROM (
            SELECT home_id id FROM {$this->source} WHERE $where
            UNION SELECT away_id id FROM {$this->source} WHERE $where
        ) C JOIN verein V ON V.id=C.id",[...$args,...$args]);
        $this->clubs=array_column($clubs,null,'id')+array_column($this->rosterClubs(),null,'id');
        uasort($this->clubs,static fn($a,$b)=>strnatcasecmp($a['name'],$b['name']) ?: ((int)$a['id']<=>(int)$b['id']));
        $clubOptions=array_column($this->clubs,'name','id');
        foreach (['club','home','away'] as $key) $this->select($input,$key,$clubOptions);
        $this->select($input,'referee',$this->facet('referee_id','referee','referee',false));
        $this->select($input,'venue',$this->facet('venue_id','venue','venue',false));
        foreach (['report','ticker'] as $key) $this->select($input,$key,['yes'=>'Vorhanden','no'=>'Fehlt']);
        $legacy=$this->youth?'entity_youthmatch_':'entity_match_';
        foreach (['home'=>$this->youth?'home_team_id':'home_verein','away'=>$this->youth?'guest_team_id':'gast_verein'] as $key=>$old) {
            if ($name=self::value($input,$legacy.$old)) $this->filters[$key.'_legacy']=$name;
        }
        if (!isset($this->filters['state']) && self::value($input,$legacy.($this->youth?'simulated':'berechnet'))==='1') $this->filters['state']='finished';
    }

    private function leagueCatalog(): array {
        $table=$this->youth?'youth_league':'liga';
        $mode=$this->youth?'NULL':'visibility_mode';
        $scope=$this->youth || $this->area==='all'?'1':($this->area==='reserve'?'is_reserve=1':'is_reserve=0');
        $nation=$this->filters['nation']??'';
        return $this->query("SELECT CONCAT('l',id) id,name,$mode visibility_mode FROM $table
            WHERE $scope AND COALESCE(name,'')<>''".($nation!==''?' AND land=?':''),$nation!==''?[$nation]:[]);
    }

    private function competitionCatalog(array $leagues): array {
        $nation=$this->filters['nation']??'';
        $catalog=['league'=>array_column($leagues,'name','id')];
        if (!$leagues) unset($catalog['league']);
        if ($this->youth) {
            $catalog['friendly']=['nJugendfreundschaftsspiel'=>'Jugendfreundschaftsspiel'];
            if (($nation==='' || $nation==='International') && YouthInternationalCompetition::installed($this->db)) {
                $catalog['international']=['nUEFA Youth League'=>'UEFA Youth League'];
            }
            return $catalog;
        }
        $catalog['friendly']=['nFreundschaft'=>'Freundschaftsspiel'];
        if ($this->area==='reserve') return $catalog;
        if (ImportGovernanceService::tableExists($this->db,'competition_config')) {
            foreach ($this->query("SELECT country_name,country_code,display_name FROM competition_config
                WHERE competition_type='national_cup' AND active=1 AND display_name<>'' ORDER BY id") as $cup) {
                if ($nation==='' || $cup['country_name']===$nation
                    || RmdCompetitionTimes::country($cup['country_code']?:$cup['country_name'])===RmdCompetitionTimes::country($nation)) {
                    $catalog['cup']['n'.$cup['display_name']]=$cup['display_name'];
                }
            }
        }
        if ($nation==='' || $nation==='International') {
            foreach (FmtvMedia::international() as $name=>$type) {
                $catalog[$type==='sc'?'supercup':'international']['n'.$name]=$name;
            }
        }
        return $catalog;
    }

    private function rosterClubs(): array {
        $conditions=["V.status='1'"];
        $args=[];
        $joins='LEFT JOIN verein P ON P.id=V.parent_club_id LEFT JOIN liga L ON L.id=COALESCE(NULLIF(V.liga_id,0),P.liga_id)';
        $reserve="(COALESCE(V.is_reserve,0)=1 OR COALESCE(V.team_type,'first') IN ('reserve','u23') OR COALESCE(L.is_reserve,0)=1)";
        $competition=$this->filters['competition']??'';
        if ($this->youth) {
            $conditions[]="COALESCE(V.team_type,'first')='first' AND NOT $reserve AND COALESCE(V.nationalteam,'0')='0'";
            $conditions[]='(EXISTS(SELECT 1 FROM youthplayer Y WHERE Y.team_id=V.id)
                OR EXISTS(SELECT 1 FROM verein J WHERE J.parent_club_id=V.id AND J.team_type=\'u19\'))';
            if (preg_match('/^l([0-9]+)$/D',$competition,$match)) {
                $membership='EXISTS(SELECT 1 FROM youth_league_membership Y WHERE Y.verein_id=V.id AND Y.youth_league_id=?)';
                $args[]=(int)$match[1];
                if (ImportGovernanceService::tableExists($this->db,'rmd_youth_assignment_pending')) {
                    $membership.=' OR EXISTS(SELECT 1 FROM rmd_youth_assignment_pending Y WHERE Y.verein_id=V.id AND Y.youth_league_id=?)';
                    $args[]=(int)$match[1];
                }
                $conditions[]="($membership)";
            }
        } else {
            $conditions[]="COALESCE(V.team_type,'first')<>'u19'";
            if ($this->area==='first') $conditions[]="NOT $reserve";
            if ($this->area==='reserve') $conditions[]=$reserve;
            if (preg_match('/^l([0-9]+)$/D',$competition,$match)) {
                $conditions[]='L.id=?';
                $args[]=(int)$match[1];
            }
        }
        if (isset($this->filters['nation']) && $this->filters['nation']!=='International') {
            $conditions[]='L.land=?';
            $args[]=$this->filters['nation'];
        }
        if (isset($this->filters['operation'])) {
            $conditions[]='L.visibility_mode=?';
            $args[]=$this->filters['operation'];
        }
        if (!$this->youth && isset($this->filters['kind'])) {
            $conditions[]=$this->filters['kind']==='national'?"V.nationalteam='1'":"COALESCE(V.nationalteam,'0')='0'";
        }
        return $this->query('SELECT V.id,V.name,V.bild FROM verein V '.$joins.' WHERE '.implode(' AND ',$conditions),$args);
    }

    private function select(array $input,string $key,array $choices): void {
        $this->options[$key]=$choices;
        $value=self::value($input,$key);
        if (isset($choices[$value])) $this->filters[$key]=$value;
    }

    private function facet(string $field,string $label,string $order,bool $dependent,string $extra='1'): array {
        [$where,$args]=$this->where($dependent?$this->filters:[],false);
        $order=$order==='season_start DESC, season_name'?'MAX(season_start) DESC, season_name':$order;
        return array_column($this->query("SELECT $field k,$label v FROM {$this->source} WHERE $where
            AND $field IS NOT NULL AND $field<>'' AND $extra GROUP BY $field,$label ORDER BY $order",$args),'v','k');
    }

    private function calendarDate(string $value): ?DateTimeImmutable {
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value,$this->day->getTimezone());
        return $date && $date->format('Y-m-d')===$value?$date:null;
    }

    private function range(array $filters): array {
        $today=$this->day;
        $week=$today->modify('monday this week');
        $month=$today->modify('first day of this month');
        return match($filters['period']??'all') {
            'today'=>[$today,$today->modify('+1 day')],
            'tomorrow'=>[$today->modify('+1 day'),$today->modify('+2 days')],
            'yesterday'=>[$today->modify('-1 day'),$today],
            'week'=>[$week,$week->modify('+1 week')],
            'nextweek'=>[$week->modify('+1 week'),$week->modify('+2 weeks')],
            'next7'=>[$today,$today->modify('+7 days')],
            'previous7'=>[$today->modify('-7 days'),$today],
            'month'=>[$month,$month->modify('+1 month')],
            'custom'=>[$this->calendarDate($filters['from']??''),$this->calendarDate($filters['to']??'')?->modify('+1 day')],
            'upcoming'=>[$today,null],
            default=>[null,null]
        };
    }

    private function where(array $filters,bool $date=true): array {
        $sql=[$this->youth?"area='youth'":"area IN ('first','reserve')"];
        $args=$this->sourceArgs;
        if (in_array($this->area,['first','reserve'],true)) {
            $sql[]='area=?';
            $args[]=$this->area;
        }
        if (($filters['season']??'')==='current') {
            $sql[]='season_current=1';
            unset($filters['season']);
        }
        if (($filters['state']??'')==='pending') {
            $sql[]="played=0 AND state NOT IN ('cancelled','abandoned')";
            unset($filters['state']);
        }
        if (isset($filters['nation'])) {
            $sql[]="(nation=? OR (kind IN ('friendly','national') AND (home_nation=? OR away_nation=?)))";
            array_push($args,$filters['nation'],$filters['nation'],$filters['nation']);
        }
        foreach (['season'=>'season_id','kind'=>'kind','competition'=>'competition_id',
            'operation'=>'operation','matchday'=>'matchday','round'=>'round_name','state'=>'state',
            'home'=>'home_id','away'=>'away_id','referee'=>'referee_id','venue'=>'venue_id',
            'home_legacy'=>'home','away_legacy'=>'away','report'=>'report_present','ticker'=>'ticker_present'] as $key=>$field) {
            if (!isset($filters[$key])) continue;
            $sql[]="$field=?";
            $args[]=in_array($key,['report','ticker'],true)?(int)($filters[$key]==='yes'):$filters[$key];
        }
        if (isset($filters['club'])) {
            $sql[]='(home_id=? OR away_id=?)';
            $args[]=(int)$filters['club'];
            $args[]=(int)$filters['club'];
        }
        if ($date) {
            if ($this->dateError!=='') $sql[]='0=1';
            if (($filters['period']??'')==='past') { $sql[]='kickoff>0 AND kickoff<?'; $args[]=$this->now; }
            [$from,$to]=$this->range($filters);
            if ($from) { $sql[]='kickoff>=?'; $args[]=$from->getTimestamp(); }
            if ($to) { $sql[]='kickoff<?'; $args[]=$to->getTimestamp(); }
        }
        return [implode(' AND ',$sql),$args];
    }

    public function counts(): array {
        [$where,$args]=$this->where([],false);
        return $this->query("SELECT COUNT(*) total,SUM(kickoff>=? AND kickoff<?) today,SUM(state='live') live,
            SUM(state='finished') finished,SUM(played=0 AND state NOT IN ('cancelled','abandoned')) pending,
            SUM(state='error') error FROM {$this->source} WHERE $where",
            [$this->day->getTimestamp(),$this->day->modify('+1 day')->getTimestamp(),...$args])[0];
    }

    public function total(): int {
        [$where,$args]=$this->where($this->filters);
        return (int)$this->query("SELECT COUNT(*) n FROM {$this->source} WHERE $where",$args)[0]['n'];
    }

    public function rows(int $page,?int $limit=null): array {
        $size=$limit??$this->limit;
        [$where,$args]=$this->where($this->filters);
        $order=$this->view==='grouped'?('kickoff '.($this->sort==='kickoff'?$this->direction:'ASC').',competition ASC'):
            ($this->sort==='state'?'state':$this->sort).' '.$this->direction;
        return $this->query("SELECT X.* FROM {$this->source} WHERE $where ORDER BY $order,X.id ASC LIMIT ? OFFSET ?",
            [...$args,$size,(max(1,$page)-1)*$size]);
    }

    public function url(array $override=[]): string {
        $params=$override+['site'=>'manage','entity'=>$this->youth?'youthmatch':'match','area'=>$this->area,
            'view'=>$this->view,'sort'=>$this->sort,'dir'=>strtolower($this->direction),'limit'=>$this->limit]+$this->filters;
        return '?'.http_build_query(array_filter($params,static fn($value)=>$value!==null&&$value!==''));
    }

    public function kickoff(?int $timestamp,string $format='d.m.Y H:i'): string {
        return $timestamp?(new DateTimeImmutable('@'.$timestamp))->setTimezone($this->day->getTimezone())->format($format):'—';
    }

    public static function round(array $row): string {
        $day=(int)$row['matchday'];
        $round=$row['round_name']??'';
        if ($round!=='') return $day>0 && $round==='Ligaphase'?$round.' · '.$day.'. Spieltag':$round;
        return $day>0?$day.'. Spieltag':'—';
    }

    public static function score(array $row): string {
        if (!in_array($row['state'],['finished','live','abandoned'],true) || $row['home_goals']===null || $row['away_goals']===null) return 'VS';
        return (int)$row['home_goals'].' : '.(int)$row['away_goals'];
    }

    public function export(bool $full): void {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="rmd-'.($this->youth?'jugendspiele':'spiele').'.csv"');
        $out=fopen('php://output','wb');
        fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,['ID','Anstoß','Mannschaftsbereich','Nation','Wettbewerb','Spieltag / Runde','Heimverein','Ergebnis','Gastverein','Spielstatus','Schiedsrichter','Spielbericht','Liveticker'],';','"','');
        $page=$full?1:max(1,min($this->page,(int)ceil($this->total()/$this->limit)));
        $size=$full?500:$this->limit;
        do {
            $rows=$this->rows($page++,$size);
            foreach ($rows as $row) {
                $values=[(int)$row['id'],$this->kickoff($row['kickoff']),self::AREAS[$row['area']],$row['nation'],
                    $row['competition'],self::round($row),$row['home'],self::score($row),$row['away'],
                    self::STATES[$row['state']],$row['referee'],$row['report_present']?'Ja':'Nein',$row['ticker_present']?'Ja':'Nein'];
                fputcsv($out,array_map(static fn($value)=>is_string($value)&&preg_match('/^[\x00-\x20]*[=+@-]|^[\t\r\n]/',$value)?"'".$value:$value,$values),';','"','');
            }
        } while ($full && count($rows)===$size && !connection_aborted());
        fclose($out);
    }
}
