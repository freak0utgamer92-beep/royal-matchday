<?php

final class ClubCenterService {
    public const TABS=[
        'general'=>['Übersicht',['general'=>'Vereinsdashboard','development'=>'Kaderentwicklung','compare'=>'Vereinsvergleich']],
        'squads'=>['Mannschaften',['players'=>'Profis','reserveplayers'=>'Reserve','youthplayers'=>'Jugend']],
        'sport'=>['Spielbetrieb',['fixtures'=>'Spielplan','results'=>'Ergebnisse','statistic'=>'Statistik']],
        'identity'=>['Vereinsidentität',['identity'=>'ClubDNA','fans'=>'Fans','philosophy'=>'Philosophie']],
        'infrastructure'=>['Infrastruktur',['stadium'=>'Stadion','campus'=>'Vereinsgelände']],
        'history'=>['Historie',['victories'=>'Titel & Erfolge','chronicle'=>'Chronik','museum'=>'Museum','records'=>'Rekorde','managers'=>'Manager']],
        'media'=>['Medien',['clubnews'=>'Vereinsnews']],
    ];

    public static function rows(DbConnection $db,string $sql,array $params=[]): array {
        return RmdSpotlightService::query($db,$sql,$params);
    }

    public static function asset(string $folder,?string $filename): ?string {
        if (!$filename || !preg_match('/^[\pL\pN_. -]+\.(?:png|jpe?g|webp|gif|svg)$/iuD',$filename)) return null;
        return is_file(BASE_FOLDER.'/'.$folder.'/'.$filename)?$folder.'/'.rawurlencode($filename):null;
    }

    public static function countryFlag(?string $name): ?string {
        $path=PlayerNationalityService::flags([(string)$name])[0]['path']??null;
        return $path?'img/'.$path:null;
    }

    public static function competitionLogo(DbConnection $db,?string $name): ?string {
        if (!$name) return null;
        static $catalogs;
        $catalogs??=new WeakMap();
        if (!isset($catalogs[$db])) {
            $catalog=[];
            foreach (['cup','liga','competition_logo'] as $table) {
                if (!ImportGovernanceService::tableExists($db,$table)) continue;
                foreach (self::rows($db,"SELECT name,logo".($table==='competition_logo'?',match_type':'')." FROM $table WHERE logo IS NOT NULL AND logo<>'' ORDER BY id") as $row) {
                    $nameKey=mb_strtolower(trim((string)$row['name']));
                    $folder=match($table) {'cup'=>'uploads/cup','liga'=>'uploads/league',default=>'uploads/competitionlogo'};
                    $asset=self::asset($folder,$row['logo']);
                    if ($asset) {
                        $catalog[$nameKey]??=$asset;
                        if ($table==='competition_logo') $catalog['type:'.strtolower(trim($row['match_type']))]=$asset;
                        if ($studio=FmtvMedia::studioId((string)$row['name'])) $catalog['studio:'.$studio]??=$asset;
                    }
                }
            }
            $catalog['uefa youth league']='img/rmd-youth-league.png';
            $catalogs[$db]=$catalog;
        }
        $catalog=$catalogs[$db];
        $type=FmtvMedia::international()[$name]??null;
        if (!$type) {
            $type=match(FmtvMedia::studioId($name)) {
                'champions-league'=>'cl','europa-league'=>'el','conference-league'=>'ecl','super-cup'=>'sc',default=>null,
            };
        }
        if ($type && isset($catalog['type:'.$type])) return $catalog['type:'.$type];
        if (isset($catalog[mb_strtolower(trim($name))])) return $catalog[mb_strtolower(trim($name))];
        $studio=FmtvMedia::studioId($name);
        if ($studio && isset($catalog['studio:'.$studio])) return $catalog['studio:'.$studio];
        if ($type) {
            $path=InternationalCompetitionModel::getCompetitionLogoPath($type);
            $filename=basename((string)parse_url($path,PHP_URL_PATH));
            if ($asset=self::asset('uploads/competitionlogo',$filename)) return $asset;
        }
        $key=TeamTitlesService::leagueAssetKey($name);
        foreach (['png','webp'] as $ext) {
            $path='img/league-awards-logos/'.$key.'.'.$ext;
            if ($key!=='' && is_file(BASE_FOLDER.'/'.$path)) return $path;
        }
        return null;
    }

    public static function stadium(DbConnection $db,int $id): array {
        $row=self::rows($db,'SELECT S.* FROM stadion S JOIN verein V ON V.stadion_id=S.id WHERE V.id=?',[$id])[0]??[];
        if ($row) {
            $row['capacity']=array_sum(array_intersect_key($row,array_flip(['p_steh','p_sitz','p_haupt_steh','p_haupt_sitz','p_vip'])));
            $row['image']=self::asset('uploads/stadium',$row['picture']??null);
            if (!$row['image'] && mb_strtolower(trim($row['name']))==='allianz arena' && is_file(BASE_FOLDER.'/img/assets/stadium/match-munich-night.webp')) {
                $row['image']='img/assets/stadium/match-munich-night.webp';
            }
        }
        return $row;
    }

    public static function getTeam(DbConnection $db,int $id): array {
        return self::rows($db,"SELECT C.id team_id,C.name team_name,C.bild team_logo,C.nationalteam is_nationalteam,
            C.is_reserve,C.finanz_budget team_budget,C.history team_history,L.id team_league_id,L.name team_league_name,
            L.land league_country,L.logo league_logo,U.id team_user_id,U.nick team_user_name,U.picture manager_picture
            FROM verein C LEFT JOIN liga L ON L.id=C.liga_id
            LEFT JOIN verein P ON P.id=C.parent_club_id AND C.is_reserve=1
            LEFT JOIN user U ON U.id=CASE WHEN C.is_reserve=1 THEN P.user_id ELSE C.user_id END
            WHERE C.id=? AND C.status='1'",[$id])[0]??[];
    }

    public static function reserve(DbConnection $db,int $id): ?array {
        return self::rows($db,'SELECT V.id,V.name,V.liga_id,L.name league,L.logo league_picture FROM verein V LEFT JOIN liga L ON L.id=V.liga_id
            WHERE V.parent_club_id=? AND V.is_reserve=1 AND V.status=1 ORDER BY V.id LIMIT 1',[$id])[0]??null;
    }

    public static function totals(DbConnection $db,int $id,bool $youth=false): array {
        $table=$youth?'youthplayer':'spieler';
        $where=$youth?'team_id=?':'verein_id=? AND status=1';
        $strength=$youth?'strength':'w_staerke';
        $age=$youth || getConfig('players_aging','')!=='birthday'?'age':'COALESCE(TIMESTAMPDIFF(YEAR,geburtstag,CURDATE()),age)';
        $row=self::rows($db,"SELECT COUNT(*) n,AVG(NULLIF($strength,0)) strength,AVG(NULLIF($age,0)) age,
            SUM(GREATEST(0,COALESCE(marktwert,0))) value FROM $table WHERE $where",[$id])[0];
        return $row;
    }

    public static function standings(DbConnection $db,int $league): array {
        if (!$league) return [];
        $order=TeamsDataService::vereinLeagueStandingsOrderSql('C');
        $rows=self::rows($db,"SELECT id,name,bild,sa_punkte score,sa_tore goals,sa_gegentore against,
            sa_spiele played,sa_siege wins,sa_niederlagen losses,sa_unentschieden draws
            FROM verein C WHERE liga_id=? AND status=1 ORDER BY $order,C.id",[$league]);
        if (!array_sum(array_column($rows,'played'))) return [];
        foreach ($rows as $index=>&$row) {
            $row['rank']=$index+1;
            $row['logo']=self::asset('uploads/club',$row['bild']);
        }
        unset($row);
        return $rows;
    }

    public static function roster(DbConnection $db,int $teamId,bool $youth,string $scope): array {
        $table=$youth?'youthplayer':'spieler';
        $where=$youth?'P.team_id=?':'P.verein_id=? AND P.status=1';
        $names=$youth?'P.firstname,P.lastname,P.pseudonym':'P.vorname firstname,P.nachname lastname,P.kunstname pseudonym';
        // Some installations use kunstname for youth players too.
        $photo='P.picture';
        $injuries='P.verletzt';
        if ($youth) {
            $cols=array_column(self::rows($db,'SHOW COLUMNS FROM youthplayer'),'Field');
            $alias=in_array('pseudonym',$cols,true)?'P.pseudonym':(in_array('kunstname',$cols,true)?'P.kunstname pseudonym':"'' pseudonym");
            $names='P.firstname,P.lastname,'.$alias;
            $photo=in_array('picture',$cols,true)?'P.picture':'NULL';
            $injuries=in_array('verletzt',$cols,true)?'P.verletzt':'0';
        }
        $age=!$youth && getConfig('players_aging','')==='birthday'?'COALESCE(TIMESTAMPDIFF(YEAR,P.geburtstag,CURDATE()),P.age)':'P.age';
        $extra=$youth?"P.strength,$injuries injuries,NULL form,0 suspended,0 on_loan"
            :'P.w_staerke strength,P.verletzt injuries,NULLIF(P.note_schnitt,0) form,P.gesperrt suspended,P.lending_owner_id on_loan';
        $number=ImportGovernanceService::tableExists($db,'squad_number_assignment')
            ?'LEFT JOIN squad_number_assignment N ON N.team_id='.($youth?'P.team_id':'P.verein_id').' AND N.player_id=P.id AND N.player_scope='.($youth?"'youthplayer'":"'player'").' AND N.squad_scope=?':'';
        $role=$number?'N.shirt_number':'NULL';
        $players=self::rows($db,"SELECT P.id,$names,$age age,$photo picture,P.nation,P.position,P.position_main,
            P.position_second,P.position_third,P.marktwert value,$extra,$role number
            FROM $table P $number WHERE $where ORDER BY P.position,lastname,P.id",$number?[$scope,$teamId]:[$teamId]);
        $players=PlayerNationalityService::attach($db,$players,$youth?'youthplayer':'player');
        $knocks=[];
        if (array_filter(array_column($players,'injuries')) && ImportGovernanceService::tableExists($db,'player_injury_history')) {
            $ids=array_map('intval',array_column($players,'id'));
            $slots=implode(',',array_fill(0,count($ids),'?'));
            $recent=self::rows($db,"SELECT H.player_id,H.injury_name FROM player_injury_history H
                JOIN (SELECT MAX(id) id FROM player_injury_history WHERE player_scope=? AND player_id IN ($slots) GROUP BY player_id) R ON R.id=H.id",
                [$youth?'youthplayer':'spieler',...$ids]);
            $knocks=array_column($recent,'injury_name','player_id');
        }
        foreach ($players as &$row) {
            $row['name']=ExternalPlayerIdentityService::displayName($row['pseudonym'],$row['firstname'],$row['lastname']);
            $row['photo']=self::asset($youth?'uploads/youthplayer':'uploads/player',$row['picture']);
            $row['position_main']=$row['position_main']?:PlayerAttributeDefinitionService::defaultMainPositionFromGroup($row['position']);
            $row['positions']=array_values(array_diff(array_unique(array_filter([$row['position_second'],$row['position_third']])),[$row['position_main']]));
            $row['line']=match($row['position_main']) {
                'T'=>'Tor', 'LV','IV','RV'=>'Abwehr', 'MS','LS','RS'=>'Angriff',default=>'Mittelfeld',
            };
            $row['status']=match(true) {
                (bool)$row['suspended']=>'Gesperrt',
                !$row['injuries']=>'Einsatzbereit',
                ($knocks[$row['id']]??'')==='Angeschlagen'=>'Angeschlagen',
                default=>'Verletzt',
            };
        }
        unset($row);
        return $players;
    }

    public static function matchList(DbConnection $db,int $club,bool $youth,bool $finished,array $filters=[],int $limit=8): array {
        $season=(int)($filters['season']??0);
        $competition=(string)($filters['competition']??'');
        $venue=(string)($filters['venue']??'');
        $page=max(1,min(1000,(int)($filters['p']??1)));
        [$from,$competitionExpr,$youthLeague,$youthInternational,$home,$away,$date,$round,$hg,$ag,$done]=self::fixtureSource($db,$youth);
        $where=" WHERE (M.$home=? OR M.$away=?) AND COALESCE(M.$done,'0')=?";
        $args=[$club,$club,$finished?'1':'0'];
        if (!$youth && empty($filters['admin'])) $where.=' AND '.LeagueVisibilityService::publicFixtureWhere($db);
        if (!empty($filters['upcoming'])) {
            $where.=" AND M.$date>=?";
            $args[]=getNowAsTimestamp();
        }
        if (!empty($filters['opponent'])) {
            $where.=" AND (M.$home=? OR M.$away=?)";
            $opponent=(int)$filters['opponent'];
            array_push($args,$opponent,$opponent);
        }
        if (!empty($filters['official'])) {
            if ($youthLeague) $where.=$youthInternational?' AND (M.youth_league_match=1 OR M.international_phase IS NOT NULL)':' AND M.youth_league_match=1';
            elseif (!$youth) $where.=" AND M.spieltyp<>'Freundschaft'";
        }
        $seasonExpr=self::seasonSelector();
        $options=!empty($filters['browse'])?self::rows($db,"SELECT DISTINCT $seasonExpr season,COALESCE(C.name,S.name) season_name,$competitionExpr competition $from $where ORDER BY season DESC",$args):[];
        if ($season) { $where.=" AND $seasonExpr=?";$args[]=$season; }
        if ($venue==='home' || $venue==='away') { $where.=' AND M.'.($venue==='home'?$home:$away).'=?';$args[]=$club; }
        if ($competition!=='') { $where.=" AND ($competitionExpr)=?";$args[]=$competition; }
        $direction=$finished?'DESC':'ASC';
        $offset=($page-1)*$limit;
        $roundExpr=$youth?($youthLeague?"M.$round":'NULL'):"COALESCE(NULLIF(M.pokalrunde,''),M.$round)";
        $status=$youth?'0':'M.minutes';
        $logo=$youth?'NULL':"CASE WHEN M.spieltyp='Ligaspiel' THEN L.logo END";
        $rows=self::rows($db,"SELECT M.id,M.$date date,M.$home home_id,M.$away away_id,
            H.name home,G.name away,H.bild home_picture,G.bild away_picture,M.$hg home_goals,M.$ag away_goals,
            $roundExpr round,$competitionExpr competition,$logo competition_picture,$status minutes $from $where
            ORDER BY M.$date $direction,M.id $direction LIMIT ".($limit+1)." OFFSET ".$offset,$args);
        $more=count($rows)>$limit;
        $rows=array_slice($rows,0,$limit);
        foreach ($rows as &$row) {
            $homeSide=(int)$row['home_id']===$club;
            $row['result']=$finished && $row['home_goals']!==null && $row['away_goals']!==null
                ?(['N','U','S'][1+((int)$row[$homeSide?'home_goals':'away_goals']<=>(int)$row[$homeSide?'away_goals':'home_goals'])]):null;
            $row['home_logo']=self::asset('uploads/club',$row['home_picture']);
            $row['away_logo']=self::asset('uploads/club',$row['away_picture']);
            $row['route']=$youth?'youth-match':'match';
            $row['competition_logo']=self::asset('uploads/league',$row['competition_picture'])??self::competitionLogo($db,$row['competition']);
            $row['finished']=$finished;
        }
        unset($row);
        return ['items'=>$rows,'options'=>$options,'more'=>$more,'page'=>$page];
    }

    private static function fixtureSource(DbConnection $db,bool $youth): array {
        $table=$youth?'youthmatch':'spiel';
        [$home,$away,$date,$seasonColumn,$round,$hg,$ag,$done]=$youth?
            ['home_team_id','guest_team_id','matchdate','youth_saison_id','youth_spieltag','home_goals','guest_goals','simulated']:
            ['home_verein','gast_verein','datum','saison_id','spieltag','home_tore','gast_tore','berechnet'];
        $youthLeague=$youth && (bool)self::rows($db,"SHOW COLUMNS FROM youthmatch LIKE 'youth_saison_id'");
        $youthInternational=$youthLeague && YouthInternationalCompetition::installed($db);
        $competitionExpr=self::seniorCompetition();
        if ($youth) {
            $competitionExpr=$youthLeague?"COALESCE(Y.name,'Jugendspiel')":"'Jugendspiel'";
            if ($youthInternational) {
                $competitionExpr="CASE WHEN M.international_phase IS NOT NULL THEN 'UEFA Youth League' ELSE $competitionExpr END";
            }
        }
        $from="FROM $table M JOIN verein H ON H.id=M.$home JOIN verein G ON G.id=M.$away
            LEFT JOIN saison S ON S.id=".($youth && !$youthLeague?'NULL':"M.$seasonColumn").' LEFT JOIN season_cycle C ON C.id=S.season_cycle_id '.
            ($youthLeague?'LEFT JOIN youth_league Y ON Y.id=M.youth_league_id':($youth?'':'LEFT JOIN liga L ON L.id=COALESCE(NULLIF(M.liga_id,0),H.liga_id)'));
        return [$from,$competitionExpr,$youthLeague,$youthInternational,$home,$away,$date,$round,$hg,$ag,$done];
    }

    private static function seniorCompetition(): string {
        return "COALESCE(NULLIF(M.pokalname,''),CASE WHEN M.spieltyp='Ligaspiel' THEN L.name END,M.spieltyp)";
    }

    private static function seasonSelector(): string {
        return 'COALESCE((SELECT MIN(GROUPED.id) FROM saison GROUPED WHERE GROUPED.season_cycle_id=S.season_cycle_id
            AND S.season_cycle_id>0),S.id)';
    }

    public static function statistics(DbConnection $db,int $club,int $season,string $competition,bool $admin,bool $youth=false,string $venue=''): array {
        [$from,$competitionExpr,$youthLeague,,$home,$away,$date,,$hg,$ag,$done]=self::fixtureSource($db,$youth);
        $where="M.$done='1' AND (M.$home=? OR M.$away=?) AND M.$hg IS NOT NULL AND M.$ag IS NOT NULL";
        $params=[$club,$club];
        if (!$youth && !$admin) $where.=' AND '.LeagueVisibilityService::publicFixtureWhere($db);
        if ($season) { $where.=' AND '.self::seasonSelector().'=?'; $params[]=$season; }
        if ($competition!=='') { $where.=" AND $competitionExpr=?"; $params[]=$competition; }
        if ($venue==='home' || $venue==='away') { $where.=' AND M.'.($venue==='home'?$home:$away).'=?'; $params[]=$club; }
        $leagueMatch=$youth?($youthLeague?'M.youth_league_match=1':'0'):"M.spieltyp='Ligaspiel'";
        $matches=self::rows($db,"SELECT M.id,(M.$home=?) home,M.$hg home_tore,M.$ag gast_tore,($leagueMatch) league_match
            $from WHERE $where ORDER BY M.$date,M.id",[$club,...$params]);
        $empty=['played'=>0,'wins'=>0,'draws'=>0,'losses'=>0,'goals'=>0,'against'=>0,'clean'=>0,'points'=>0];
        $sides=['home'=>$empty,'away'=>$empty];
        $total=$empty;
        $form=[];$points=[];
        foreach ($matches as $row) {
            $isHome=(bool)$row['home'];
            $goals=(int)$row[$isHome?'home_tore':'gast_tore'];
            $against=(int)$row[$isHome?'gast_tore':'home_tore'];
            $result=$goals>$against?'wins':($goals===$against?'draws':'losses');
            $delta=array_replace($empty,['played'=>1,$result=>1,'goals'=>$goals,'against'=>$against,'clean'=>(int)($against===0),
                'points'=>$row['league_match']?($result==='wins'?3:($result==='draws'?1:0)):0]);
            $side=$isHome?'home':'away';
            foreach ($delta as $field=>$value) {
                $total[$field]+=$value;
                $sides[$side][$field]+=$value;
            }
            if ($row['league_match']) $points[]=$total['points'];
            $form[]=['wins'=>'S','draws'=>'U','losses'=>'N'][$result];
        }
        [$playerStats,$roster,$mid,$pid,$given,$family,$minutes,$goals,$grade,$yellow,$red]=$youth?
            ['youthmatch_player','youthplayer','match_id','player_id','firstname','lastname','minutes_played','goals','grade','card_yellow','card_red']:
            ['spiel_berechnung','spieler','spiel_id','spieler_id','vorname','nachname','minuten_gespielt','tore','note','karte_gelb','karte_rot'];
        $joined="$from JOIN $playerStats B ON B.$mid=M.id AND B.team_id=?";
        $players=$matches?self::rows($db,"SELECT B.$pid id,
            COALESCE(NULLIF(MAX(B.name),''),MAX(CONCAT_WS(' ',P.$given,P.$family))) name,
            COUNT(DISTINCT B.$mid) appearances,SUM(B.$minutes) minutes,SUM(B.$goals) goals,
            SUM(B.assists) assists,AVG(NULLIF(B.$grade,0)) grade,
            SUM(CASE WHEN B.position_main='T' AND B.$minutes=90 AND
                CASE WHEN M.$home=B.team_id THEN M.$ag ELSE M.$hg END=0 THEN 1 ELSE 0 END) keeper_clean
            $joined LEFT JOIN $roster P ON P.id=B.$pid WHERE $where AND B.$minutes>0
            GROUP BY B.$pid ORDER BY SUM(B.$goals)+COALESCE(SUM(B.assists),0) DESC,appearances DESC,id LIMIT 12",[$club,...$params]):[];
        $fouls=$youth?'SUM(B.fouls_committed)':'NULL';
        $metrics=$matches?self::rows($db,"SELECT SUM(B.shoots) shots,SUM(B.passes_successed) passed,SUM(B.passes_failed) missed,
            SUM(B.$yellow) yellow,SUM(B.$red) red,$fouls fouls
            $joined WHERE $where AND B.$minutes>0",[$club,...$params])[0]:[];
        return ['total'=>$total,'sides'=>$sides,'form'=>array_slice($form,-10),'points'=>$points,'players'=>$players,'metrics'=>$metrics];
    }

    public static function fans(DbConnection $db,int $id): array {
        if (!ImportGovernanceService::tableExists($db,FanEcosystemService::TABLE_PROFILE)) return [];
        return self::rows($db,'SELECT fans_total,fan_mood,hardcore_pct,core_pct,family_pct,fairweather_pct,
            casual_pct,corporate_pct FROM '.FanEcosystemService::TABLE_PROFILE.' WHERE club_id=?',[$id])[0]??[];
    }

    public static function fanHistory(DbConnection $db,int $id): array {
        if (!ImportGovernanceService::tableExists($db,FanEcosystemService::TABLE_HISTORY)) return [];
        return self::rows($db,'SELECT event_ts,fans_after FROM '.FanEcosystemService::TABLE_HISTORY.'
            WHERE club_id=? ORDER BY event_ts DESC,id DESC LIMIT 20',[$id]);
    }

    public static function snapshots(DbConnection $db,int $id,int $reserveId=0,int $range=0,int $page=1,int $limit=12): array {
        if (!ImportGovernanceService::tableExists($db,ClubCenterSnapshot::TABLE)) return ['items'=>[],'more'=>false];
        $table=ClubCenterSnapshot::TABLE;
        $where='WHERE X.team_id IN (?,?)';
        $params=[$id,$reserveId];
        if ($range>0) {
            $recent=self::rows($db,"SELECT DISTINCT cycle_id FROM $table WHERE team_id IN (?,?)
                ORDER BY cycle_id DESC LIMIT ".$range,$params);
            if ($recent) {
                $values=array_map('intval',array_column($recent,'cycle_id'));
                $where.=' AND X.cycle_id IN ('.implode(',',array_fill(0,count($values),'?')).')';
                array_push($params,...$values);
            }
        }
        $rows=self::rows($db,"SELECT X.*,C.name season FROM $table X JOIN season_cycle C ON C.id=X.cycle_id
            $where ORDER BY X.recorded_at DESC,X.cycle_id DESC,X.scope LIMIT ".($limit+1).' OFFSET '.(($page-1)*$limit),$params);
        return ['items'=>array_slice($rows,0,$limit),'more'=>count($rows)>$limit];
    }

    public static function youthStanding(DbConnection $db,int $id): ?array {
        if (!ImportGovernanceService::tableExists($db,'youth_league_membership')) return null;
        $entry=self::rows($db,'SELECT M.youth_league_id,M.saison_id,L.name FROM youth_league_membership M
            JOIN youth_league L ON L.id=M.youth_league_id WHERE M.verein_id=?
            ORDER BY M.saison_id DESC,M.id DESC LIMIT 1',[$id])[0]??null;
        if (!$entry) return null;
        $rows=YouthLeagueDataService::getStandingsRows($db,(int)$entry['youth_league_id'],(int)$entry['saison_id'],true);
        $standing=array_column($rows,null,'verein_id')[$id]??null;
        return $standing?array_merge($standing,['league'=>$entry['name'],'goals'=>$standing['goals_for'],
            'against'=>$standing['goals_against'],'score'=>$standing['points']]):null;
    }

    public static function youthPromotions(DbConnection $db,int $id): array {
        return self::rows($db,"SELECT COUNT(DISTINCT T.id) promotions,COUNT(DISTINCT CASE WHEN P.verein_id=? AND P.status='1'
                THEN P.id END) in_pro
            FROM transfer T LEFT JOIN spieler P ON P.id=T.spieler_id
            WHERE T.seller_club_id=? AND T.transfer_youth_promotion IN ('to_first','to_reserve')",[$id,$id])[0];
    }

    public static function youthDevelopment(DbConnection $db,array $players): array {
        if (!$players || !PlayerEvolutionCycleService::ready($db)) return [];
        $published=[];
        foreach (self::rows($db,"SELECT cycle_id,phase,completed_at FROM rmd_evolution_event WHERE status='done'") as $event) {
            $published['cycle_'.$event['cycle_id']][$event['phase'].'_update']=(int)$event['completed_at'];
        }
        $ids=array_map('intval',array_column($players,'id'));
        $slots=implode(',',array_fill(0,count($ids),'?'));
        $history=[];
        foreach (self::rows($db,"SELECT id,development_phase1 FROM youthplayer WHERE id IN ($slots)",$ids) as $player) {
            foreach (GamePlayerDevelopmentService::seasonHistory($player) as $cycle=>$season) {
                foreach ($season['updates']??[] as $phase=>$update) {
                    $at=$published[$cycle][$phase]??0;
                    if (!$at || $at<=($history[$player['id']]['at']??0)) continue;
                    $history[$player['id']]=[
                        'at'=>$at,'phase'=>$phase==='winter_update'?'Winterpause':'Saisonende',
                        'delta'=>PlayerRatingService::visibleChange((float)$update['strength_before'],(float)$update['strength']),
                        'season_delta'=>PlayerRatingService::visibleChange((float)$season['start'],(float)$update['strength']),
                    ];
                }
            }
        }
        return $history;
    }

    public static function chronicle(DbConnection $db,int $id,array $filters,int $limit): array {
        if (!ImportGovernanceService::tableExists($db,ClubHistoryService::TABLE)) return ['items'=>[],'more'=>false];
        $where='WHERE club_id=?';
        $args=[$id];
        $category=$filters['category']??'';
        $q=$filters['q']??'';
        if ($category!=='' && $category!=='all') { $where.=' AND event_type=?'; $args[]=$category; }
        if ($q!=='') { $where.=' AND (title LIKE ? OR description LIKE ?)'; array_push($args,'%'.$q.'%','%'.$q.'%'); }
        $offset=((int)($filters['p']??1)-1)*$limit;
        $rows=self::rows($db,"SELECT id,title,description,event_type,event_date,match_id,player_id,manager_id,competition_id,transfer_id,museum_exhibit_id,event_subtype,metadata_json
            FROM ".ClubHistoryService::TABLE." $where ORDER BY event_date DESC,id DESC LIMIT ".($limit+1)." OFFSET ".$offset,$args);
        $items=array_slice($rows,0,$limit);
        self::addHistoryImages($db,$id,$items);
        return ['items'=>$items,'more'=>count($rows)>$limit];
    }

    public static function addHistoryImages(DbConnection $db,int $club,array &$items): void {
        if (!$items) return;
        $matches=self::historyPictures($db,$items,'match_id',"SELECT M.id,V.bild
            FROM spiel M JOIN verein V ON V.id=IF(M.home_verein=$club,M.gast_verein,M.home_verein)
            WHERE (M.home_verein=$club OR M.gast_verein=$club) AND M.id");
        foreach ($items as &$item) {
            $data=$item['data']??json_decode($item['metadata_json']??'{}',true);
            $item['transfer_id']=(int)(($item['transfer_id']??0)?:($data['transfer_id']??0));
            unset($item['metadata_json']);
        }
        unset($item);
        $transfers=self::historyPictures($db,$items,'transfer_id',"SELECT T.id,V.bild
            FROM transfer T JOIN verein V ON V.id=IF(T.buyer_club_id=$club,T.seller_club_id,T.buyer_club_id)
            WHERE (T.buyer_club_id=$club OR T.seller_club_id=$club) AND V.id<>$club AND T.id");
        $players=self::historyPictures($db,$items,'player_id','SELECT id,picture FROM spieler WHERE id');
        $managers=self::historyPictures($db,$items,'manager_id','SELECT id,picture FROM user WHERE id');
        $competitions=array_values(array_unique(array_filter(array_column($items,'competition_id'))));
        $trophies=[];
        if ($competitions && ImportGovernanceService::tableExists($db,'club_museum_assets')) {
            $slots=implode(',',array_fill(0,count($competitions),'?'));
            $trophies=array_column(self::rows($db,"SELECT competition_id,asset_path FROM club_museum_assets
                WHERE competition_id IN ($slots)",$competitions),'asset_path','competition_id');
        }
        foreach ($items as &$item) {
            $type=$item['event_type']??$item['type'];
            $item['visual']=self::asset('uploads/player',$players[$item['player_id']??0]['picture']??null);
            $item['visual_kind']=$item['visual']?'portrait':'crest';
            if (!$item['visual'] && $type==='manager') {
                $item['visual']=self::asset('uploads/users',$managers[$item['manager_id']]['picture']??null);
                $item['visual_kind']=$item['visual']?'portrait':'crest';
            }
            $asset=ClubMuseumService::safeAsset(($item['asset_path']??'')?:($trophies[$item['competition_id']??'']??''));
            if ($asset && (!$item['visual'] || in_array($type,['success','trophy'],true))) {
                $item['visual']=$asset;
                $item['visual_kind']='artifact';
            }
            if (!$item['visual'] && in_array($type,['club','memory'],true) && $item['title']==='Bauprojekt abgeschlossen') {
                $name=mb_strtolower((string)$item['description']);
                $file=match (true) {
                    str_contains($name,'fanshop')=>'fanshop.webp',
                    str_contains($name,'museum')=>'museum.webp',
                    str_contains($name,'training')=>'sport.webp',
                    default=>'construction.webp',
                };
                $item['visual']=self::asset('img/campus-center',$file);
                $item['visual_kind']='facility';
            }
            $item['companion']=self::asset('uploads/club',$matches[$item['match_id']??0]['bild']??$transfers[$item['transfer_id']]['bild']??null);
        }
        unset($item);
    }

    private static function historyPictures(DbConnection $db,array $items,string $key,string $sql): array {
        $ids=array_values(array_unique(array_filter(array_map('intval',array_column($items,$key)))));
        if (!$ids) return [];
        $slots=implode(',',array_fill(0,count($ids),'?'));
        return array_column(self::rows($db,"$sql IN ($slots)",$ids),null,'id');
    }

    public static function managerEras(DbConnection $db,int $id,int $current): array {
        if (!ClubHistoryService::ready($db)) return [];
        $eras=ClubHistoryService::view($db,$id,['type'=>'manager'])['eras'];
        $images=self::historyPictures($db,$eras,'manager_id','SELECT id,picture FROM user WHERE id');
        $active=false;
        foreach ($eras as &$era) {
            $era['current']=!$active && !$era['ended_at'] && (int)$era['manager_id']===$current;
            $active=$active || $era['current'];
            $era['picture']=self::asset('uploads/users',$images[$era['manager_id']]['picture']??null);
        }
        unset($era);
        return $eras;
    }

    public static function campus(DbConnection $db,int $id): array {
        if (!CampusCenterService::ready($db)) return [];
        $catalog=CampusCenterService::catalog($db,$id,getNowAsTimestamp());
        $cards=[];
        foreach ($catalog['cards'] as $data) {
            if (!$data['public'] || !$data['current'] || ($data['category']==='stadium' && !$data['managed'])) continue;
            $cards[]=['name'=>$data['label'],'level'=>$data['current'],'picture'=>CampusCenterService::asset($data,$data['current'])];
        }
        return $cards;
    }

    public static function comparisonOptions(WebSoccer $env,DbConnection $db,int $id,string $query): array {
        $rows=self::rows($db,"SELECT id,name FROM verein WHERE status=1 AND nationalteam='0' AND is_reserve=0 AND id<>?
            AND name LIKE ? ORDER BY name,id LIMIT 40",[$id,'%'.$query.'%']);
        return array_values(array_filter($rows,static fn($row)=>LeagueVisibilityService::canUserSeeClub($db,(int)$row['id'],$env)));
    }

    public static function news(DbConnection $db,int $club,string $search,string $category,int $page,int $limit=8): array {
        $table=ClubNewsDataService::T_NEWS;
        if (!ImportGovernanceService::tableExists($db,$table)) return ['items'=>[],'categories'=>[],'more'=>false];
        $where='WHERE verein_id=? AND published=1';$args=[$club];
        $categories=array_column(self::rows($db,"SELECT DISTINCT category FROM $table $where ORDER BY category",$args),'category');
        if (in_array($category,$categories,true)) { $where.=' AND category=?';$args[]=$category; }
        if ($search!=='') {
            $term='%'.mb_substr($search,0,80).'%';
            $blockTable=ClubNewsDataService::T_BLOCK;
            if (ImportGovernanceService::tableExists($db,$blockTable)) {
                $where.=" AND (title LIKE ? OR EXISTS (SELECT 1 FROM $blockTable B WHERE B.news_id=$table.id
                    AND B.block_type='text' AND B.content_json LIKE ?))";
                array_push($args,$term,$term);
            } else {
                $where.=' AND title LIKE ?';
                $args[]=$term;
            }
        }
        $rows=self::rows($db,"SELECT id,title,category,created_at FROM $table $where ORDER BY created_at DESC,id DESC
            LIMIT ".($limit+1)." OFFSET ".((max(1,min(1000,$page))-1)*$limit),$args);
        $more=count($rows)>$limit;
        $rows=array_slice($rows,0,$limit);
        $blocks=[];
        if ($rows && ImportGovernanceService::tableExists($db,ClubNewsDataService::T_BLOCK)) {
            $ids=array_map('intval',array_column($rows,'id'));
            $blockTable=ClubNewsDataService::T_BLOCK;
            $placeholders=implode(',',array_fill(0,count($ids),'?'));
            foreach (self::rows($db,"SELECT news_id,block_type,content_json FROM $blockTable
                WHERE news_id IN ($placeholders) AND block_type IN ('text','hero_image','image')
                ORDER BY (block_type='hero_image') DESC,sort_order,id",$ids) as $block) {
                $content=json_decode($block['content_json'],true);
                $id=(int)$block['news_id'];
                if ($block['block_type']==='text') {
                    $body=trim(strip_tags((string)($content['body']??'')));
                    if ($body!=='' && !isset($blocks[$id]['excerpt'])) $blocks[$id]['excerpt']=mb_strimwidth($body,0,180,'…');
                } elseif (!isset($blocks[$id]['image'])) {
                    $blocks[$id]['image']=self::asset('uploads/'.ClubNewsDataService::UPLOAD_SUBDIR,$content['file']??null);
                }
            }
        }
        foreach ($rows as &$row) {
            $row['image']=$blocks[(int)$row['id']]['image']??null;
            $row['excerpt']=$blocks[(int)$row['id']]['excerpt']??null;
        }
        unset($row);
        $labels=['transfer'=>'Transfers','sport'=>'Sport','spielbericht'=>'Sport',
            'spiel_vorschau'=>'Spielvorschau','statement'=>'Statements','pressemitteilung'=>'Pressemitteilungen','sonder'=>'Verein','stadion'=>'Infrastruktur','infrastruktur'=>'Infrastruktur','jugend'=>'Jugend'];
        return ['items'=>$rows,'categories'=>$categories,'more'=>$more,'labels'=>$labels];
    }
}

