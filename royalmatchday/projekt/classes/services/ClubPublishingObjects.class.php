<?php

final class ClubPublishingObjects
{
    public const TYPES = ['player','club','match','competition','manager','transfer'];

    public static function find(DbConnection $db, WebSoccer $ws, int $club, string $type, string $search = '', int $id = 0, array $filters = []): array
    {
        $scope = $filters['scope'] ?? ($id ? 'world' : 'club');
        $admin = $scope==='admin' && LeagueVisibilityService::isAdminUser($ws);
        $local = $scope==='club' || ($scope==='admin' && !$admin);
        $active = LeagueVisibilityService::searchLeagueWhere($ws,'L',$admin);
        $visibleParticipants=LeagueVisibilityService::searchLeagueWhere($ws,'HL',$admin)
            .' AND '.LeagueVisibilityService::searchLeagueWhere($ws,'GL',$admin);
        $source = $filters['source'] ?? '';
        if ($type==='competition' && $source==='archive' && (!$admin || !$db->queryRows("SHOW TABLES LIKE 'international_competition_archive'"))) {
            return [];
        }
        if ($type==='competition' && !$id && $source==='') {
            $leagues=self::find($db,$ws,$club,$type,$search,0,array_replace($filters,['source'=>'league']));
            $cups=self::find($db,$ws,$club,$type,$search,0,array_replace($filters,['source'=>'cup']));
            $youth=self::find($db,$ws,$club,$type,$search,0,array_replace($filters,['source'=>'youth_league']));
            $cups=array_merge($youth,$cups);
            $leagueCount=min(30-min(15,count($cups)),count($leagues));
            return array_merge(array_slice($leagues,0,$leagueCount),array_slice($cups,0,30-$leagueCount));
        }
        $team = $filters['team'] ?? '';
        $status = $filters['status'] ?? '';
        $position = $filters['position'] ?? '';
        $now = time();
        if ($type==='player' && $status==='renewed') {
            $source='';
            $team='';
            if (!$db->queryRows("SHOW TABLES LIKE 'core_domain_event'")) return [];
        }
        $own = "SELECT id FROM verein WHERE id=$club OR (parent_club_id=$club AND is_reserve=1)";
        $squad = "C.id IN ($own)";
        $involvement = "M.home_verein IN ($own) OR M.gast_verein IN ($own)";
        $related = "($squad OR EXISTS (SELECT 1 FROM spiel M WHERE ($involvement) AND C.id IN (M.home_verein,M.gast_verein)))";
        $name = "COALESCE(NULLIF(P.kunstname,''),TRIM(CONCAT_WS(' ',P.vorname,P.nachname)))";
        $renewal=$type==='player' && $status==='renewed' ? ",
            (SELECT MAX(E.created_at) FROM core_domain_event E
                WHERE E.aggregate_type='player' AND E.aggregate_id=P.id AND E.event_type='player.contract_extended.v1'
                AND E.created_at BETWEEN 1 AND $now AND CASE WHEN JSON_VALID(E.payload_json)
                    THEN JSON_UNQUOTE(JSON_EXTRACT(E.payload_json,'$.club_id')) END=CAST($club AS CHAR)) renewed_on" : '';
        $query = match ($type) {
            'player' => ["SELECT P.id,$name name,P.position detail,P.picture image,C.name context,
                L.visibility_mode,P.status player_status,IF(C.is_reserve=1 OR P.team_type='reserve','reserve','first') squad$renewal
                FROM spieler P LEFT JOIN verein C ON C.id=P.verein_id LEFT JOIN liga L ON L.id=C.liga_id
                WHERE $active AND ".($admin?'1=1':"P.status='1'"), 'P.id', "CONCAT_WS(' ',$name,P.vorname,P.nachname,C.name)"],
            'club' => ["SELECT C.id,C.name,L.name detail,C.bild image,L.land context,L.visibility_mode FROM verein C
                LEFT JOIN liga L ON L.id=C.liga_id WHERE $active AND ".($admin?'1=1':"C.status='1'"), 'C.id','C.name'],
            'competition' => ["SELECT L.id,L.name,L.land detail,L.logo image,'' context,L.visibility_mode FROM liga L
                WHERE $active", 'L.id','L.name'],
            'manager' => ["SELECT U.id,U.nick name,COALESCE(MAX(IF(C.id=$club,C.name,NULL)),MIN(C.name),'') detail,MAX(C.id=$club) owns_club,U.picture image,'' context FROM user U
                LEFT JOIN verein C ON C.user_id=U.id".($local?" AND $related":'')."
                LEFT JOIN liga L ON L.id=C.liga_id WHERE U.status='1' AND $active", 'U.id','U.nick'],
            'match' => ["SELECT M.id,CONCAT_WS(' – ',H.name,G.name) name,COALESCE(NULLIF(M.pokalname,''),L.name,M.spieltyp) detail,H.bild image,S.name context,
                M.datum,M.berechnet,M.home_tore,M.gast_tore,H.name home,G.name away,M.spieltag,L.visibility_mode,
                IF(H.is_reserve=1 OR G.is_reserve=1,'reserve','first') squad
                FROM spiel M JOIN verein H ON H.id=M.home_verein JOIN verein G ON G.id=M.gast_verein
                LEFT JOIN liga L ON L.id=COALESCE(M.liga_id,H.liga_id) LEFT JOIN saison S ON S.id=M.saison_id
                LEFT JOIN liga HL ON HL.id=H.liga_id LEFT JOIN liga GL ON GL.id=G.liga_id
                WHERE $active AND $visibleParticipants",
                'M.id','CONCAT_WS(" ",H.name,G.name)'],
            'transfer' => ["SELECT T.id,$name name,CONCAT_WS(' → ',S.name,B.name) detail,P.picture image,'' context,T.datum,L.visibility_mode
                FROM transfer T JOIN spieler P ON P.id=T.spieler_id
                LEFT JOIN verein S ON S.id=T.seller_club_id LEFT JOIN verein B ON B.id=T.buyer_club_id
                LEFT JOIN liga L ON L.id=B.liga_id LEFT JOIN liga LS ON LS.id=S.liga_id WHERE ".LeagueVisibilityService::publicLeagueWhere('L')." AND ".LeagueVisibilityService::publicLeagueWhere('LS')."
                AND T.datum>0 AND T.datum<=$now", 'T.id', "CONCAT_WS(' ',$name,S.name,B.name)"],
            default => throw new DomainException('Unbekannter Spielweltobjekttyp.'),
        };
        [$sql,$column,$label]=$query;
        $args=[];
        $source = match (true) {
            $type==='player' && ($source==='youth' || $team==='youth') => 'youth',
            $type==='match' && ($source==='youth' || $team==='youth') => 'youth',
            $type==='transfer' && ($source==='loan_end' || $status==='loan_end') => 'loan_end',
            $type==='transfer' && ($source==='loan' || in_array($status,['loan_in','loan_out'],true)) => 'loan',
            $type==='competition' && in_array($source,['cup','youth_league','archive'],true) => $source,
            default => '',
        };
        if ($type==='competition' && $source==='cup') {
            $column='C.id';
            $label='C.name';
            $sql="SELECT C.id,C.name,'Pokalwettbewerb' detail,C.logo image,'' context,C.archived
                FROM cup C WHERE ".($admin?'1=1':"COALESCE(C.archived,'0')='0'");
            if ($local) $sql.=" AND EXISTS (SELECT 1 FROM spiel M WHERE M.pokalname=C.name AND ($involvement))";
        }
        if ($type==='competition' && $source==='youth_league') {
            $column='Y.id';
            $label='Y.name';
            $sql="SELECT Y.id,Y.name,Y.land detail,'' image,'Jugendliga' context FROM youth_league Y WHERE 1=1";
            if ($local || !$admin) {
                $sql.=" AND EXISTS (SELECT 1 FROM youth_league_membership YM JOIN verein YC ON YC.id=YM.verein_id
                    LEFT JOIN liga YL ON YL.id=YC.liga_id WHERE YM.youth_league_id=Y.id AND ".
                    LeagueVisibilityService::searchLeagueWhere($ws,'YL',$admin).
                    ($local?" AND YM.verein_id IN ($own)":'').")";
            }
        }
        if ($type==='competition' && $source==='archive') {
            $column='A.id';
            $label="CONCAT_WS(' ',A.competition_name,A.season_name)";
            $sql="SELECT A.id,A.competition_name name,A.season_name detail,'' image,'Internationaler Wettbewerb' context,
                1 archived,A.competition_code,A.season_id FROM international_competition_archive A WHERE 1=1";
        }
        if ($type==='player' && $source==='youth') {
            $label="CONCAT_WS(' ',Y.firstname,Y.lastname,C.name)";
            $column='Y.id';
            $sql="SELECT Y.id,TRIM(CONCAT_WS(' ',Y.firstname,Y.lastname)) name,Y.position detail,'' image,C.name context,
                L.visibility_mode,'youth' squad FROM youthplayer Y JOIN verein C ON C.id=Y.team_id
                LEFT JOIN liga L ON L.id=C.liga_id WHERE $active";
        }
        if ($type==='match' && $source==='youth') {
            $column='M.id';
            $sql="SELECT M.id,CONCAT_WS(' – ',H.name,G.name) name,COALESCE(YL.name,'Jugendspiel') detail,H.bild image,S.name context,
                M.matchdate datum,M.simulated berechnet,M.home_goals home_tore,M.guest_goals gast_tore,
                H.name home,G.name away,NULL spieltag,L.visibility_mode,'youth' squad
                FROM youthmatch M JOIN verein H ON H.id=M.home_team_id JOIN verein G ON G.id=M.guest_team_id
                LEFT JOIN youth_league YL ON YL.id=M.youth_league_id LEFT JOIN saison S ON S.id=M.youth_saison_id
                LEFT JOIN liga L ON L.id=H.liga_id LEFT JOIN liga HL ON HL.id=H.liga_id LEFT JOIN liga GL ON GL.id=G.liga_id WHERE $active AND $visibleParticipants";
            $involvement="M.home_team_id IN ($own) OR M.guest_team_id IN ($own)";
        }
        if ($type==='transfer' && in_array($source,['loan','loan_end'],true)) {
            $column='T.id';
            $sql="SELECT T.id,$name name,CONCAT_WS(' → ',S.name,B.name) detail,P.picture image,'Leihe' context,
                ".($source==='loan_end'?'T.resolved_ts':'T.start_ts')." datum,L.visibility_mode
                FROM player_loan_contract T JOIN spieler P ON P.id=T.player_id
                JOIN verein S ON S.id=T.lender_team_id JOIN verein B ON B.id=T.borrower_team_id
                LEFT JOIN liga L ON L.id=B.liga_id LEFT JOIN liga LS ON LS.id=S.liga_id WHERE ".LeagueVisibilityService::publicLeagueWhere('L')." AND ".LeagueVisibilityService::publicLeagueWhere('LS')."
                AND T.start_ts>0 AND T.start_ts<=$now";
            if ($source==='loan_end') $sql.=" AND T.resolved_ts>0 AND T.resolved_ts<=$now";
        }
        if ($type==='player') {
            $in = "EXISTS (SELECT 1 FROM transfer X WHERE X.spieler_id=P.id AND X.buyer_club_id IN ($own) AND X.datum BETWEEN 1 AND $now)";
            $out = "EXISTS (SELECT 1 FROM transfer X WHERE X.spieler_id=P.id AND X.seller_club_id IN ($own) AND X.datum BETWEEN 1 AND $now)";
            $loan = static fn($direction) => "EXISTS (SELECT 1 FROM player_loan_contract X WHERE X.player_id=P.id AND X.{$direction}_team_id IN ($own) AND X.status='active' AND X.start_ts<=$now AND X.end_ts>=$now)";
            if ($source==='youth') {
                if ($local) $sql.=" AND $squad";
            } else {
                $relation=match($status) {'new'=>$in,'departed'=>$out,'loan_in'=>$loan('borrower'),'loan_out'=>$loan('lender'),default=>$local?"($squad OR $in OR $out OR ".$loan('lender').')':'1=1'};
                $sql.=" AND $relation";
                if ($team==='first') $sql.=" AND COALESCE(C.is_reserve,0)=0 AND COALESCE(P.team_type,'first')<>'reserve'";
                if ($team==='reserve') $sql.=" AND (C.is_reserve=1 OR P.team_type='reserve')";
            }
            if ($position!=='') {
                $prefix=$source==='youth'?'Y':'P';
                $sql.=" AND ($prefix.position=? OR $prefix.position_main=?)";
                array_push($args,$position,$position);
            }
        }
        if ($type==='club' && $local) $sql.=" AND $related";
        if ($type==='manager' && $local) $sql.=" AND C.id IS NOT NULL";
        if ($type==='competition' && $source==='' && $local) $sql.=" AND (L.id IN (SELECT liga_id FROM verein WHERE id IN ($own))
            OR EXISTS (SELECT 1 FROM spiel M WHERE M.liga_id=L.id AND ($involvement)))";
        if ($type==='match') {
            if ($local) $sql.=" AND ($involvement)";
            if ($team==='first' && $source!=='youth') $sql.=" AND H.is_reserve=0 AND G.is_reserve=0";
            if ($team==='reserve' && $source!=='youth') $sql.=" AND (H.is_reserve=1 OR G.is_reserve=1)";
            $date=$source==='youth'?'M.matchdate':'M.datum';
            if (in_array($status,['past','finished'],true)) $sql.=" AND $date<=$now";
            if ($status==='finished') $sql.=$source==='youth'?" AND M.simulated=1":" AND M.berechnet=1";
            if ($status==='upcoming') $sql.=" AND $date>$now";
            if (($filters['venue']??'')==='home') $sql.=' AND '.($source==='youth'?'M.home_team_id':'M.home_verein')." IN ($own)";
            if (($filters['venue']??'')==='away') $sql.=' AND '.($source==='youth'?'M.guest_team_id':'M.gast_verein')." IN ($own)";
            if (!empty($filters['competition'])) {
                $competition=(string)$filters['competition'];
                if ($source==='youth') {
                    $sql.=" AND COALESCE(YL.name,'Jugendspiel')=?";
                    $args[]=$competition;
                } else {
                    $sql.=" AND (L.name=? OR M.pokalname=?)";
                    array_push($args,$competition,$competition);
                }
            }
            if (!empty($filters['season'])) {
                $sql.=' AND S.name=?';
                $args[]=(string)$filters['season'];
            }
        }
        if ($type==='transfer') {
            $seller=in_array($source,['loan','loan_end'],true)?'T.lender_team_id':'T.seller_club_id';
            $buyer=in_array($source,['loan','loan_end'],true)?'T.borrower_team_id':'T.buyer_club_id';
            // Transfers and loans are limited to the publishing club even in discovery mode.
            $sql.=match($status) {'incoming','loan_in'=>" AND $buyer IN ($own)",'outgoing','loan_out'=>" AND $seller IN ($own)",default=>" AND ($seller IN ($own) OR $buyer IN ($own))"};
            if (preg_match('/^\d{4}$/D',(string)($filters['season']??''))) {
                $start=strtotime($filters['season'].'-07-01 UTC');
                $date=in_array($source,['loan','loan_end'],true)?($source==='loan_end'?'T.resolved_ts':'T.start_ts'):'T.datum';
                $sql.=" AND $date>=? AND $date<?";
                array_push($args,$start,strtotime('+1 year',$start));
            }
        }
        if ($id>0) {
            $sql.=" AND $column=?";
            $args[]=$id;
        } elseif ($search!=='') {
            $sql.=" AND LOCATE(?, $label)>0";
            $args[]=mb_substr(trim($search),0,100);
        }
        if ($type==='player' && $status==='renewed') $sql.=' HAVING renewed_on>0';
        if ($type==='manager') $sql.=' GROUP BY U.id,U.nick,U.picture';
        $order=match($type) {'player'=>"(".($source==='youth'?'C.id':"COALESCE(C.parent_club_id,C.id)")."=$club) DESC, name",'club'=>"(C.id=$club) DESC, name",'manager'=>'owns_club DESC, name','match'=>"datum ".($status==='upcoming'?'ASC':'DESC').", $column DESC",'transfer'=>"datum DESC, $column DESC",default=>"$column DESC"};
        $rows=RmdSpotlightService::query($db,$sql." ORDER BY $order LIMIT 30",$args);
        foreach ($rows as &$row) {
            $row['position']=trim(($row['detail']??'').' '.($row['context']??''));
            $row['source']=$source;
            $row['world_status']=LeagueVisibilityService::searchStatus($row['visibility_mode']??null,$type);
            if (!empty($row['archived'])) $row['world_status']='Archiviert';
            if (isset($row['player_status']) && (int)$row['player_status']!==1) $row['world_status']='Inaktiv';
            $row['squad_label']=['first'=>'Profis','reserve'=>'Reserve','youth'=>'Jugend'][$row['squad']??'']??'';
            $profile = match ($type) {
                'player' => $source==='youth'?'youth-playerdetails':'player',
                'club' => 'team',
                'match' => $source==='youth'?'youth-match':'match',
                'competition' => match ($source) {
                    'cup'=>'nationalcup', 'youth_league'=>'youth-league-table',
                    'archive'=>LeagueVisibilityService::INTERNATIONAL_SEARCH_ROUTES[$row['competition_code']][0]??'',
                    default=>'leagues',
                },
                'manager' => 'user',
                default => '',
            };
            $profileArgs=match ($source) {
                'cup'=>'cup='.rawurlencode($row['name']),
                'archive'=>'tab=archive&archive_season='.(int)$row['season_id'],
                default=>'id='.(int)$row['id'],
            };
            if ($profile) $row['profile_url']=$ws->getInternalUrl($profile,$profileArgs);
            if (isset($row['renewed_on'])) $row['date_label']=date('d.m.Y',(int)$row['renewed_on']);
            if (isset($row['datum'])) $row['date_label']=date('d.m.Y',(int)$row['datum']);
            if ($type==='match') $row['logo']=LeagueNewsDataService::getClubPictureUrl($ws,$row['image']);
            if (in_array($type,['player','transfer'],true)) $row['picture']=ClubNewsDataService::getPlayerPictureUrl($ws,$row['image']);
            if ($type==='club') $row['logo']=LeagueNewsDataService::getClubPictureUrl($ws,$row['image']);
            if ($type==='competition' && !empty($row['image'])) $row['logo']=getConfig('context_root').'/uploads/'.($source==='cup'?'cup':'league').'/'.rawurlencode(basename($row['image']));
            if ($type==='manager' && !empty($row['image'])) $row['picture']=UsersDataService::getUserProfilePicture($ws,$row['image'],null);
            if ($type==='match') {
                $finished=(int)$row['berechnet']===1 && ($source==='youth'?(int)$row['datum']<=$now:MediaCenterDataService::isPublicMatchFinished($db,(int)$row['id']));
                $row['finished']=$finished;
                $row['score']=$finished?$row['home_tore'].':'.$row['gast_tore']:'–';
                $row['date']=(int)$row['datum'];
                $row['matchday']=$row['spieltag'];
                unset($row['home_tore'],$row['gast_tore'],$row['berechnet']);
            }
            unset($row['image']);
        }
        unset($row);
        if ($type==='match' && $status==='finished') $rows=array_values(array_filter($rows,static fn($row)=>$row['finished']));
        return $rows;
    }
}
