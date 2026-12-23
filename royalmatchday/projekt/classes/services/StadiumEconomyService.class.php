<?php

final class StadiumEconomyService
{
    public const MIGRATION = '202612120004';
    public const RATES = ['stands'=>'p_steh','seats'=>'p_sitz','stands_grand'=>'p_haupt_steh','seats_grand'=>'p_haupt_sitz','vip'=>'p_vip'];
    public const PRICES = ['stands'=>'preis_steh','seats'=>'preis_sitz','stands_grand'=>'preis_haupt_steh','seats_grand'=>'preis_haupt_sitz','vip'=>'preis_vip'];
    public const RULES = [
        'appeal'=>[65,1,100,'Ligaattraktivität'], 'sensitivity'=>[1,0.2,2.5,'Preissensibilität'],
        'guest'=>[1,0.2,2,'Auswärtsnachfrage'], 'derby'=>[0.15,0,0.5,'Derbybonus'],
        'international'=>[1.25,0.2,2,'Internationale Nachfrage'], 'cup'=>[1.1,0.2,2,'Pokalnachfrage'],
        'friendly'=>[0.65,0,2,'Freundschaftsspiele'], 'youth'=>[0.015,0,0.5,'Jugendspiele'],
        'reserve'=>[0.07,0,0.6,'Reservespiele'], 'interval'=>[3,1,20,'Bewertungsintervall'],
        'appeal_cap'=>[3,0,10,'Maximale Änderung der Attraktivität'],
        'rate_cap'=>[3,0,10,'Maximale Auslastungsänderung in Prozentpunkten'],
        'price_cap'=>[5,0,12,'Maximale Preisänderung in Prozent'],
    ];
    private const SHARES=['stands'=>0.28,'seats'=>0.40,'stands_grand'=>0.08,'seats_grand'=>0.19,'vip'=>0.02,'guest'=>0.12];

    private static function query(DbConnection $db,string $sql,array $parameters=[]): array
    {
        return RmdSpotlightService::query($db,$sql,$parameters);
    }

    public static function ready(DbConnection $db): bool
    {
        static $cache;
        $cache??=new WeakMap();
        return $cache[$db->connection]??=DatabaseMigrationService::isMigrationApplied($db,self::MIGRATION);
    }

    public static function catalog(): array
    {
        static $catalog;
        return $catalog??=require BASE_FOLDER.'/content/rmd-stadium-economy-seeds.php';
    }

    public static function defaults(array $league): array
    {
        $country=LeagueReputationService::countryCode($league['land']??'')
            ?? LeagueReputationService::countryCode($league['country_code']??'');
        $tier=max(1,(int)($league['league_level']??1));
        $candidate=self::catalog()[$country.':'.$tier]??null;
        $aliases=CompetitionCoreConfiguration::NATIONS[$country==='GB-ENG'?'EN':$country][5][$tier-1]??[];
        if ($country==='GB-SCT') $aliases[]=$tier===1?'Scottish Premiership':'Scottish Championship';
        if ($country==='GB-ENG' && $tier>=3) $aliases[]='EFL '.($tier===3?'League One':'League Two');
        $names=array_map(static fn($v)=>mb_strtolower(trim((string)$v)),array_merge($aliases,[$candidate[0]??'']));
        $matched=false;
        foreach (['name','kurz'] as $key) {
            $name=mb_strtolower(trim((string)($league[$key]??'')));
            if ($name!=='' && (in_array($name,$names,true)
                || ($country==='DE' && $tier===4 && str_starts_with($name,'regionalliga')))) $matched=true;
        }
        $rates=$matched && $candidate ? array_combine(array_keys(self::RATES),$candidate[1]) : self::legacyRates($league);
        $prices=$matched && $candidate ? array_combine(array_keys(self::PRICES),$candidate[2]) : self::legacyPrices($league);
        $rules=array_map(static fn($rule)=>$rule[0],self::RULES);
        $rules['appeal']=round(array_sum($rates)/count($rates),1);
        $rules['auto']=1;
        return compact('rates','prices','rules');
    }

    private static function legacyRates(array $league): array
    {
        return array_map(static fn($field)=>max(0,min(100,(float)($league[$field]??65))),self::RATES);
    }

    private static function legacyPrices(array $league): array
    {
        $fallback=['preis_steh'=>15,'preis_sitz'=>25,'preis_haupt_steh'=>1.2*($league['preis_steh']??15),
            'preis_haupt_sitz'=>1.2*($league['preis_sitz']??25),'preis_vip'=>100];
        return array_map(static fn($field)=>max(1,(float)($league[$field]??$fallback[$field])),self::PRICES);
    }

    public static function initialize(DbConnection $db,int $id): void
    {
        TrainingCenterService::atomic($db,static function()use($db,$id): void {
            $league=self::query($db,'SELECT * FROM liga WHERE id=? AND COALESCE(is_reserve,0)=0 FOR UPDATE',[$id])[0]??null;
            if (!$league || self::query($db,'SELECT league_id FROM rmd_stadium_league WHERE league_id=?',[$id])) return;
            $profile=self::defaults($league);
            self::query($db,'INSERT INTO rmd_stadium_league (league_id,baseline,rules) VALUES (?,?,?)',
                [$id,self::encode($profile),self::encode($profile['rules'])]);
            self::writeLeague($db,$id,$profile);
        });
    }

    public static function profile(DbConnection $db,int $id): ?array
    {
        if ($id<1) return null;
        $league=self::query($db,'SELECT * FROM liga WHERE id=?',[$id])[0]??null;
        if (!$league) return null;
        $row=self::query($db,'SELECT baseline,rules FROM rmd_stadium_league WHERE league_id=?',[$id])[0]??null;
        $baseline=$row?self::decode($row['baseline']):self::defaults($league);
        $current=$row?['rates'=>self::legacyRates($league),'prices'=>self::legacyPrices($league),'rules'=>self::decode($row['rules'])]:$baseline;
        return ['league'=>$league,'baseline'=>$baseline,'current'=>$current];
    }

    private static function writeLeague(DbConnection $db,int $id,array $profile): void
    {
        $columns=[];
        foreach (self::RATES as $key=>$column) $columns[$column]=(int)round($profile['rates'][$key]);
        foreach (self::PRICES as $key=>$column) $columns[$column]=round($profile['prices'][$key],2);
        self::query($db,'UPDATE liga SET '.implode('=?,',array_keys($columns)).'=? WHERE id=?',[...array_values($columns),$id]);
    }

    public static function save(DbConnection $db,int $id,array $input,bool $reset=false): void
    {
        self::initialize($db,$id);
        TrainingCenterService::atomic($db,static function()use($db,$id,$input,$reset): void {
            self::query($db,'SELECT id FROM liga WHERE id=? FOR UPDATE',[$id]);
            $profile=self::profile($db,$id);
            if (!$profile || !empty($profile['league']['is_reserve'])) throw new DomainException('Profiliga fehlt.');
            $current=$profile['baseline'];
            if (!$reset) {
                foreach (self::RATES as $key=>$field) {
                    $current['rates'][$key]=self::number($input['rate'][$key]??null,0,100);
                    $current['prices'][$key]=self::number($input['price'][$key]??null,1,100000);
                }
                foreach (self::RULES as $key=>[$default,$min,$max]) {
                    $current['rules'][$key]=self::number($input['rule'][$key]??null,$min,$max,3);
                }
                $current['rules']['interval']=(int)round($current['rules']['interval']);
                $current['rules']['auto']=(int)(($input['auto']??'')==='1');
            }
            self::writeLeague($db,$id,$current);
            self::query($db,'UPDATE rmd_stadium_league SET rules=? WHERE league_id=?',[self::encode($current['rules']),$id]);
        });
    }

    private static function number(mixed $value,float $min,float $max,int $decimals=2): float
    {
        if (!is_scalar($value) || !is_numeric($value) || !is_finite((float)$value) || $value<$min || $value>$max) {
            throw new DomainException('Erlaubter Wertebereich: '.$min.' bis '.$max.'.');
        }
        return round((float)$value,$decimals);
    }

    public static function matchMarket(DbConnection $db,int $club,int $opponent,int $leagueId,bool $neutral): ?array
    {
        if (!self::ready($db)) return null;
        $profile=self::profile($db,$leagueId);
        if (!$profile) return null;
        [$rep,$ranking]=self::ranking($db);
        $teams=array_column(self::query($db,"SELECT V.id,$rep AS reputation,A.capacity FROM verein V
            LEFT JOIN rmd_stadium_demand_anchor A ON A.club_id=V.id $ranking WHERE V.id IN (?,?)",[$club,$opponent]),null,'id');
        $fans=[];
        if (class_exists('FanEcosystemService') && self::query($db,'SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', [FanEcosystemService::TABLE_PROFILE])) {
            $fans=array_column(self::query($db,'SELECT club_id,fans_total,fan_mood FROM '.FanEcosystemService::TABLE_PROFILE.' WHERE club_id IN (?,?)',[$club,$opponent]),null,'club_id');
        }
        $tier=(int)$profile['league']['league_level'];
        $basis=static function(int $id)use($teams,$fans,$tier): array {
            $team=$teams[$id]??[];
            $fixed=isset($team['capacity'])?self::decode($team['capacity']):[];
            $rep=max(10,min(95,(int)($team['reputation']??50)));
            $typical=[40000,23000,12000,6000][$tier-1]??4000;
            $size=$typical*(0.62+$rep/115);
            $interest=isset($fans[$id])?max(0.65,min(1.35,1+log10(max(1,$fans[$id]['fans_total'])/$size)*0.20)):1;
            $mood=isset($fans[$id])?1+((int)$fans[$id]['fan_mood']-70)/400:1;
            $interest*=$mood;
            foreach (self::SHARES as $key=>$share) {
                $fixed[$key]=max($size*$share*0.20,min($size*$share*2.7,(float)($fixed[$key]??$size*$share)))*$interest;
            }
            return $fixed;
        };
        $home=$basis($club);
        $away=$basis($opponent?:$club);
        if ($neutral) {
            foreach ($home as $key=>$value) $home[$key]=($value+$away[$key])*0.55;
        }
        $home['guest']=$away['guest']*($neutral?2:1);
        return $profile['current']+['capacity_anchor'=>$home];
    }

    private static function ranking(DbConnection $db): array
    {
        static $cache;
        $cache??=new WeakMap();
        $available=$cache[$db->connection]??=(bool)self::query($db,"SHOW TABLES LIKE 'pro_club_world_ranking'");
        return $available
            ? ['CASE WHEN R.played>0 THEN LEAST(100,100*R.points/(3*R.played)) END','LEFT JOIN pro_club_world_ranking R ON R.club_id=V.id']
            : ['NULL',''];
    }

    public static function attendance(DbConnection $db,int $cycle=0,int $league=0,int $club=0,string $context=''): array
    {
        if (str_starts_with($context,'youth-')) {
            $rows=self::query($db,"SELECT A.match_id AS id,CAST(JSON_UNQUOTE(JSON_EXTRACT(A.payload,'$.audience')) AS UNSIGNED) AS zuschauer,
                A.payload FROM rmd_stadium_youth_sale A JOIN youthmatch M ON M.id=A.match_id
                LEFT JOIN season_cycle C ON C.id=?
                WHERE M.simulated='1' AND A.context=? AND (?=0 OR A.cycle_id=C.id
                    OR (A.cycle_id=0 AND M.matchdate>=C.start_date AND M.matchdate<C.planned_end_date))
                AND (?=0 OR A.league_id=?) AND (?=0 OR A.club_id=?)
                ORDER BY A.match_id",[$cycle,$context,$cycle,$league,$league,$club,$club]);
            return self::summarize($rows);
        }
        $rows=self::query($db,"SELECT M.id,M.home_verein,M.gast_verein,M.zuschauer,M.spieltyp,M.pokalname,A.payload,
            COALESCE(L.is_reserve,0) AS reserve FROM spiel M LEFT JOIN saison S ON S.id=M.saison_id
            JOIN verein H ON H.id=M.home_verein
            LEFT JOIN ticketing_match_sale A ON A.match_id=M.id
            LEFT JOIN liga L ON L.id=COALESCE(
                IF(M.spieltyp='Ligaspiel',NULLIF(S.liga_id,0),NULL),
                CAST(JSON_UNQUOTE(JSON_EXTRACT(A.payload,'$.home_league_id')) AS UNSIGNED),H.liga_id)
            LEFT JOIN season_cycle C ON C.id=?
            WHERE M.berechnet='1' AND M.zuschauer IS NOT NULL AND (?=0 OR S.season_cycle_id=C.id
                OR (COALESCE(M.saison_id,0)=0 AND M.datum>=C.start_date AND M.datum<C.planned_end_date))
            AND (?=0 OR L.id=?) AND (?=0 OR M.home_verein=?)
            ORDER BY M.id",[$cycle,$cycle,$league,$league,$club,$club]);
        return self::summarize($rows,$context);
    }

    /** Computes best marks from completed fixtures and their original sale snapshots. */
    public static function records(DbConnection $db,array $leagues,int $cycle,int $club=0): array
    {
        if (!$leagues || !self::ready($db)) return [];
        $ids=implode(',',array_map('intval',$leagues));
        $rows=self::query($db,"SELECT M.id,M.home_verein AS club,H.name AS club_name,M.gast_verein,
                M.spieltyp,M.pokalname,M.zuschauer,M.datum,S.season_cycle_id AS cycle,S.id AS season_id,COALESCE(C.name,S.name) AS season,A.payload,
                L.id AS league,L.name AS league_name
            FROM spiel M JOIN saison S ON S.id=M.saison_id LEFT JOIN season_cycle C ON C.id=S.season_cycle_id
            JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
            LEFT JOIN ticketing_match_sale A ON A.match_id=M.id
            JOIN liga L ON L.id=COALESCE(IF(M.spieltyp='Ligaspiel',NULLIF(S.liga_id,0),NULL),
                NULLIF(CAST(JSON_UNQUOTE(JSON_EXTRACT(A.payload,'$.home_league_id')) AS UNSIGNED),0),H.liga_id)
            WHERE M.berechnet='1' AND M.zuschauer IS NOT NULL AND M.spieltyp IN ('Ligaspiel','Pokalspiel')
            AND H.nationalteam<>'1' AND G.nationalteam<>'1' AND H.is_reserve=0 AND G.is_reserve=0 AND L.is_reserve=0
            AND L.id IN ($ids) AND (?=0 OR C.id=?) AND (?=0 OR H.id=?)
            ORDER BY M.datum,M.id",[$cycle,$cycle,$club,$club]);
        $best=$seasons=[];
        $add=function(string $competition,string $key,string $label,?float $value,array $source,string $unit='')use(&$best):void {
            if ($value===null || $value<=($best[$competition][$key]['value']??-1)) return;
            $best[$competition][$key]=$source+['label'=>$label,'value'=>$value,'unit'=>$unit,'competition'=>$competition];
        };
        foreach ($rows as $row) {
            $count=(int)$row['zuschauer'];
            $competition=$row['spieltyp']==='Ligaspiel'?$row['league_name']:(string)$row['pokalname'];
            if ($competition==='') continue;
            $sale=$row['payload']?self::decode($row['payload']):[];
            $source=['club'=>(int)$row['club'],'club_name'=>$row['club_name'],'cycle'=>(int)$row['cycle'],'season_id'=>(int)$row['season_id'],'season'=>$row['season'],'match'=>(int)$row['id']];
            foreach (array_unique(['Alle Pflichtspiele',$competition]) as $label) {
                $add($label,'match_audience','Zuschauerstärkstes Heimspiel',$count,$source);
                if (isset($sale['booked'])) $add($label,'match_income','Höchste Ticketeinnahmen eines Spiels',(float)$sale['booked'],$source,'€');
                $seasonKey=$row['cycle']?'cycle:'.$row['cycle']:'season:'.$row['season_id'];
                $key=$seasonKey.':'.(int)$row['club'];
                foreach ([$key,$seasonKey.':0'] as $entry) {
                    $season=&$seasons[$label][$entry];
                    if (!$season) {
                        $teamRecord=$entry===$key;
                        $season=['source'=>array_replace($source,['match'=>0,'club'=>$teamRecord?$source['club']:0,
                            'club_name'=>$teamRecord?$source['club_name']:'']),'matches'=>0,'audience'=>0,'capacity'=>0,
                            'paired'=>0,'sold_out'=>0,'income'=>null];
                    }
                    $season['matches']++;
                    $season['audience']+=$count;
                    $capacity=(int)($sale['capacity']??0);
                    if ($capacity>0) {
                        $season['capacity']+=$capacity;
                        $season['paired']+=$count;
                        $season['sold_out']+=(int)($count===$capacity);
                    }
                    if (isset($sale['booked'])) $season['income']=(float)$season['income']+(float)$sale['booked'];
                    unset($season);
                }
            }
        }
        foreach ($seasons as $competition=>$groups) {
            foreach ($groups as $stats) {
                $source=$stats['source'];
                $isTeam=$source['club']>0;
                if (!$isTeam && $club) continue;
                $add($competition,$isTeam?'team_total':'competition_total',
                    $isTeam?'Zuschauerstärkster Verein einer Saison':'Zuschauerstärkste Saison',$stats['audience'],$source);
                if (!$isTeam) continue;
                $add($competition,'average','Höchster Zuschauerschnitt einer Vereinssaison',
                    $stats['audience']/$stats['matches'],$source);
                $add($competition,'occupancy','Höchste mittlere Stadionauslastung',
                    $stats['capacity']?100*$stats['paired']/$stats['capacity']:null,$source,'%');
                $add($competition,'sold_out','Meiste ausverkaufte Heimspiele einer Saison',
                    $stats['capacity']?(float)$stats['sold_out']:null,$source);
                $add($competition,'season_income','Höchste Ticketeinnahmen einer Vereinssaison',$stats['income'],$source,'€');
            }
        }
        return $best;
    }

    public static function seasonPasses(DbConnection $db,int $cycle,int $league,int $club): ?int
    {
        if (!self::query($db,"SHOW TABLES LIKE 'ticketing_season_pass'")) return null;
        $row=self::query($db,"SELECT SUM(P.sold) AS sold FROM ticketing_season_pass T
            JOIN saison S ON S.id=T.season_id
            JOIN JSON_TABLE(T.sales,'$.current.*' COLUMNS(sold INT PATH '$.sold')) P
            WHERE T.booked_at>0 AND (?=0 OR S.season_cycle_id=?) AND (?=0 OR S.liga_id=?) AND (?=0 OR T.club_id=?)",
            [$cycle,$cycle,$league,$league,$club,$club])[0];
        return isset($row['sold'])?(int)$row['sold']:null;
    }

    public static function archive(DbConnection $db,int $cycle): array
    {
        return self::query($db,'SELECT A.league_id,L.name,L.land,A.metrics,R.factors FROM rmd_stadium_season A
            JOIN liga L ON L.id=A.league_id LEFT JOIN rmd_stadium_review R ON R.cycle_id=A.cycle_id AND R.league_id=A.league_id
            WHERE A.cycle_id=? ORDER BY L.land,L.league_level,L.name',[$cycle]);
    }

    public static function recordYouth(WebSoccer $env,DbConnection $db,int $id): void
    {
        if (!self::ready($db) || self::query($db,'SELECT match_id FROM rmd_stadium_youth_sale WHERE match_id=?',[$id])) return;
        $schema=new CompetitionCenterData($db);
        $cycleJoin=$schema->has('youthmatch','youth_saison_id')?'LEFT JOIN saison S ON S.id=M.youth_saison_id':'';
        $cycle=$cycleJoin?'S.season_cycle_id':'0';
        $row=self::query($db,"SELECT M.*,V.liga_id,$cycle AS season_cycle_id FROM youthmatch M JOIN verein V ON V.id=M.home_team_id
            $cycleJoin WHERE M.id=? AND COALESCE(M.simulated,'0')<>'1'",[$id])[0]??null;
        if (!$row) return;
        $international=isset($row['international_phase']);
        $context=$international?'youth-international':((int)($row['youth_league_match']??0)===1?'youth-league':'youth-friendly');
        $type=$international?'Pokalspiel':($context==='youth-league'?'Ligaspiel':'Freundschaft');
        $input=SimulationAudienceCalculator::ticketInput($env,$db,(int)$row['home_team_id'],(int)$row['guest_team_id'],$type,
            $international?'UEFA Youth League':'',(int)($row['stadion_id']??0),
            ($row['international_phase']??null)==5?'Finale':'',(int)$row['matchdate'],!empty($row['neutral_venue']),'youth');
        $sale=SimulationAudienceCalculator::ticketEstimate($input,$input['prices']);
        self::query($db,'INSERT IGNORE INTO rmd_stadium_youth_sale (match_id,club_id,league_id,cycle_id,context,payload) VALUES (?,?,?,?,?,?)',
            [$id,(int)$row['home_team_id'],(int)$row['liga_id'],(int)($row['season_cycle_id']??0),$context,self::encode($sale)]);
    }

    public static function history(DbConnection $db,int $league): array
    {
        return self::query($db,'SELECT R.cycle_id,C.name,R.previous_values,R.current_values,R.factors FROM rmd_stadium_review R
            JOIN season_cycle C ON C.id=R.cycle_id WHERE R.league_id=? ORDER BY R.cycle_id DESC LIMIT 20',[$league]);
    }

    public static function countdown(DbConnection $db,int $league,int $interval): int
    {
        $top=(int)(self::query($db,'SELECT MAX(cycle_id) AS cycle FROM rmd_stadium_review WHERE league_id=?',[$league])[0]['cycle']??0);
        $n=(int)self::query($db,"SELECT COUNT(*) AS n FROM rmd_stadium_season A JOIN season_cycle C ON C.id=A.cycle_id
            WHERE A.league_id=? AND A.cycle_id>? AND C.status='completed'",[$league,$top])[0]['n'];
        return max(0,$interval-$n);
    }

    public static function summarize(array $rows,string $context=''): array
    {
        $summary=['matches'=>0,'audience'=>0,'capacity'=>0,'with_capacity'=>0,'audience_with_capacity'=>0,
            'sold_out'=>0,'min'=>null,'max'=>null,'booked'=>0,'guest'=>0,'vip_booked'=>0,'day_tickets'=>0,'day_revenue'=>0,
            'sectors'=>array_fill_keys(array_keys(TicketingService::SECTORS),0)];
        $clubs=[];
        foreach ($rows as $row) {
            if ($context==='reserve' && empty($row['reserve'])) continue;
            if ($context!=='' && $context!=='reserve' && (!empty($row['reserve'])
                || TicketingService::context($row['spieltyp'],(string)$row['pokalname'])!==$context)) continue;
            $count=(int)$row['zuschauer'];
            $summary['matches']++;
            $summary['audience']+=$count;
            $club=(int)($row['home_verein']??0);
            if ($club) {
                $clubs[$club]['audience']=($clubs[$club]['audience']??0)+$count;
                $clubs[$club]['matches']=($clubs[$club]['matches']??0)+1;
            }
            $record=['id'=>(int)$row['id'],'audience'=>$count];
            if ($summary['min']===null || $count<$summary['min']['audience']) $summary['min']=$record;
            if ($summary['max']===null || $count>$summary['max']['audience']) $summary['max']=$record;
            if (empty($row['payload'])) continue;
            $sale=self::decode($row['payload']);
            $capacity=(int)($sale['capacity']??0);
            if ($capacity>0) {
                $summary['capacity']+=$capacity;
                $summary['with_capacity']++;
                $summary['audience_with_capacity']+=$count;
                $summary['sold_out']+=(int)($count===$capacity);
                if ($club) {
                    $clubs[$club]['capacity']=($clubs[$club]['capacity']??0)+$capacity;
                    $clubs[$club]['audience_with_capacity']=($clubs[$club]['audience_with_capacity']??0)+$count;
                }
            }
            foreach ($summary['sectors'] as $sector=>$value) $summary['sectors'][$sector]+=(int)($sale['by_sector'][$sector]??0);
            $summary['guest']+=(int)($sale['by_sector']['guest']??0);
            if (!isset($sale['booked'])) continue;
            $summary['booked']+=(int)$sale['booked'];
            $summary['vip_booked']+=(int)($sale['sectors']['vip']['revenue']??0);
            $summary['day_revenue']+=(int)$sale['booked'];
            $summary['day_tickets']+=(int)($sale['passes']['day_sold']??$sale['audience']??0);
        }
        $summary['average']=$summary['matches']?$summary['audience']/$summary['matches']:null;
        $summary['occupancy']=$summary['capacity']?100*$summary['audience_with_capacity']/$summary['capacity']:null;
        $summary['average_price']=$summary['day_tickets']?$summary['day_revenue']/$summary['day_tickets']:null;
        $summary['leaders']=['average'=>null,'occupancy'=>null];
        foreach ($clubs as $club=>$totals) {
            $average=$totals['audience']/$totals['matches'];
            $occupancy=!empty($totals['capacity'])?100*$totals['audience_with_capacity']/$totals['capacity']:null;
            foreach (['average'=>$average,'occupancy'=>$occupancy] as $measure=>$value) {
                if ($value!==null && $value>($summary['leaders'][$measure]['value']??-1)) {
                    $summary['leaders'][$measure]=['club'=>$club,'value'=>$value];
                }
            }
        }
        return $summary;
    }

    /** Capture before league movement changes club assignment and resets the table. */
    public static function capture(DbConnection $db,int $cycle,int $league): void
    {
        if (!$cycle || !$league || !self::ready($db)) return;
        if (self::query($db,'SELECT league_id FROM rmd_stadium_season WHERE cycle_id=? AND league_id=?',[$cycle,$league])) return;
        $summary=self::attendance($db,$cycle,$league,0,'league');
        if (!$summary['matches']) return;
        [$rep,$ranking]=self::ranking($db);
        $clubs=self::query($db,"SELECT AVG($rep) AS reputation,AVG(V.finanz_budget) AS budget,
            AVG(V.sa_punkte) AS points,STDDEV_POP(V.sa_punkte) AS spread
            FROM verein V $ranking WHERE V.liga_id=? AND COALESCE(V.is_reserve,0)=0 AND V.sa_spiele>0",[$league])[0];
        $strength=self::query($db,"SELECT AVG(P.w_staerke) AS strength FROM spieler P JOIN verein V ON V.id=P.verein_id
            WHERE V.liga_id=? AND P.status=1 AND COALESCE(P.team_type,'first')='first'",[$league])[0]['strength'];
        $international=self::query($db,"SELECT M.spieltyp,M.pokalname,M.home_tore,M.gast_tore,H.liga_id AS home,G.liga_id AS away
            FROM spiel M JOIN saison S ON S.id=M.saison_id JOIN verein H ON H.id=M.home_verein
            JOIN verein G ON G.id=M.gast_verein WHERE S.season_cycle_id=? AND M.berechnet='1' AND M.spieltyp='Pokalspiel'
            AND (H.liga_id=? OR G.liga_id=?)",[$cycle,$league,$league]);
        $games=$points=0;
        foreach ($international as $match) {
            if (TicketingService::context($match['spieltyp'],(string)$match['pokalname'])!=='international') continue;
            $direction=(int)$match['home']===$league?1:-1;
            $delta=((int)$match['home_tore']-(int)$match['gast_tore'])*$direction;
            $points+=$delta>0?3:($delta===0?1:0);
            $games++;
        }
        $summary['ratings']=['international'=>$games?$points/(3*$games):null,'reputation'=>$clubs['reputation'],
            'attendance'=>$summary['occupancy'],'competition'=>$clubs['points']?1-$clubs['spread']/max(1,$clubs['points']):null,
            'strength'=>$strength,'economy'=>$clubs['budget']];
        self::query($db,'INSERT IGNORE INTO rmd_stadium_season (cycle_id,league_id,metrics) VALUES (?,?,?)',
            [$cycle,$league,self::encode($summary)]);
    }

    public static function finalize(DbConnection $db,int $cycle): void
    {
        if (!$cycle || !self::ready($db)) return;
        if (self::query($db,"SELECT id FROM saison WHERE season_cycle_id=? AND COALESCE(beendet,'0')<>'1' LIMIT 1",[$cycle])) return;
        $leagues=self::query($db,'SELECT league_id FROM rmd_stadium_season WHERE cycle_id=? ORDER BY league_id',[$cycle]);
        foreach ($leagues as $row) {
            $league=(int)$row['league_id'];
            self::initialize($db,$league);
            TrainingCenterService::atomic($db,static function()use($db,$cycle,$league): void {
                self::query($db,'SELECT id FROM liga WHERE id=? FOR UPDATE',[$league]);
                $profile=self::profile($db,$league);
                $rules=$profile['current']['rules'];
                if (!$rules['auto']) return;
                $latest=(int)(self::query($db,'SELECT MAX(cycle_id) AS cycle FROM rmd_stadium_review WHERE league_id=?',[$league])[0]['cycle']??0);
                if ($latest>=$cycle) return;
                $samples=self::query($db,"SELECT T.metrics FROM rmd_stadium_season T JOIN season_cycle C ON C.id=T.cycle_id
                    WHERE T.league_id=? AND T.cycle_id>? AND T.cycle_id<=? AND (C.status='completed' OR T.cycle_id=?)
                    ORDER BY T.cycle_id",[$league,$latest,$cycle,$cycle]);
                if (count($samples)<max(1,(int)$rules['interval'])) return;
                $last=self::decode(end($samples)['metrics'])['ratings'];
                $existing=self::query($db,'SELECT metrics FROM rmd_stadium_season WHERE cycle_id=? AND league_id=?',[$latest,$league])[0]??null;
                $first=self::decode(($existing??$samples[0])['metrics'])['ratings'];
                [$current,$factors]=self::review($profile['current'],$profile['baseline'],$first,$last);
                self::writeLeague($db,$league,$current);
                self::query($db,'UPDATE rmd_stadium_league SET rules=? WHERE league_id=?',[self::encode($current['rules']),$league]);
                self::query($db,'INSERT INTO rmd_stadium_review (cycle_id,league_id,previous_values,current_values,factors) VALUES (?,?,?,?,?)',
                    [$cycle,$league,self::encode($profile['current']),self::encode($current),self::encode($factors)]);
            });
        }
    }

    public static function publishCycleReview(DbConnection $db,int $cycle): void
    {
        if (!$cycle || !self::ready($db) || !self::query($db,"SHOW TABLES LIKE 'media_article'")) return;
        $changes=[];
        foreach (self::archive($db,$cycle) as $row) {
            if (!$row['factors']) continue;
            $trend=self::decode($row['factors'])['trend'];
            if (abs($trend)>=0.35) {
                $m=self::decode($row['metrics']);
                $changes[]=sprintf('%s (%s) · %s · Ø %s Zuschauer', $row['name'], $row['land'],
                    $trend>0?'steigende Attraktivität':'sinkende Attraktivität',number_format($m['average'],0,',','.'));
            }
        }
        if (!$changes) return;
        MediaCenterDataService::publishEditorialEvent($db,[
            'type'=>'analysis','category'=>'league','title'=>'Zuschauer und Stadionwirtschaft im Saisonvergleich',
            'subtitle'=>'Die auffälligsten Ergebnisse der automatischen Ligabewertung.',
            'body'=>implode("\n\n",$changes),'story_key'=>'rmd-stadium-review-'.$cycle,'data'=>['cycle_id'=>$cycle],
        ],0,false);
    }

    public static function review(array $current,array $baseline,array $first,array $last): array
    {
        $weights=['international'=>25,'reputation'=>20,'attendance'=>20,'competition'=>15,'strength'=>10,'economy'=>10];
        $scales=['international'=>0.18,'reputation'=>10,'attendance'=>10,'competition'=>0.15,'strength'=>8,'economy'=>null];
        $factors=[];
        $evidence=$weight=0;
        foreach ($weights as $factor=>$importance) {
            if (!isset($first[$factor],$last[$factor])) continue;
            $scale=$scales[$factor]??max(100000,abs((float)$first[$factor])*0.15);
            $signal=max(-1,min(1,($last[$factor]-$first[$factor])/$scale));
            $factors[$factor]=['weight'=>$importance,'signal'=>round($signal,4)];
            $evidence+=$signal*$importance;
            $weight+=$importance;
        }
        $trend=$weight?$evidence/$weight:0;
        $bounded=static function(float $old,float $seed,float $cap,float $low,float $high)use($trend): float {
            $correction=max(-0.2,min(0.2,($seed-$old)/max(1,$cap)*0.03));
            return max($low,min($high,$old+$cap*max(-1,min(1,$trend+$correction))));
        };
        $rules=$current['rules'];
        $current['rules']['appeal']=round($bounded($rules['appeal'],$baseline['rules']['appeal'],$rules['appeal_cap'],1,100),1);
        $current['rules']['sensitivity']=round($bounded($rules['sensitivity'],$baseline['rules']['sensitivity'],0.035,0.2,2.5),2);
        $current['rules']['guest']=round($bounded($rules['guest'],$baseline['rules']['guest'],0.05,0.2,2),2);
        foreach ($current['rates'] as $key=>$rate) {
            $current['rates'][$key]=round($bounded($rate,$baseline['rates'][$key],$rules['rate_cap'],0,100));
            $old=$current['prices'][$key];
            $target=$bounded($old,$baseline['prices'][$key],$old*$rules['price_cap']/100,1,100000);
            $low=min($old,$baseline['prices'][$key]*0.55);
            $high=max($old,$baseline['prices'][$key]*1.8);
            $current['prices'][$key]=round(min($high,max($low,$target)),2);
        }
        return [$current,$factors+['trend'=>round($trend,4)]];
    }

    private static function encode(array $value): string
    {
        return json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }

    private static function decode(string $value): array
    {
        return json_decode($value,true,64,JSON_THROW_ON_ERROR);
    }
}
