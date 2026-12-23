<?php

final class MatchdayPreviewService {
    public static function asset(WebSoccer $website, string $kind, ?string $value): string {
        $file = basename(str_replace('\\','/',trim((string)$value)));
        if (!preg_match('/\.(png|jpe?g|gif|webp|svg|avif)$/iD',$file)) return '';
        $folders = ['club'=>['club'],'player'=>['player','player_pictures'],'youth'=>['youthplayer','player'],
            'stadium'=>['stadium'],'league'=>['league'],'cup'=>['cup','league'],'referee'=>['referee']];
        foreach ($folders[$kind] ?? [] as $folder) {
            $path = '/uploads/'.$folder.'/'.$file;
            if (is_file(BASE_FOLDER.$path)) return rtrim((string)$website->getConfig('context_root'),'/').'/uploads/'.$folder.'/'.rawurlencode($file);
        }
        return '';
    }

    public static function build(WebSoccer $website, DbConnection $db, array $match, bool $youth=false): array {
        $id = (int)$match['match_id'];
        $home = (int)$match['match_home_id'];
        $away = (int)$match['match_guest_id'];
        $now = (int)getNowAsTimestamp();
        $cutoff = min($now,(int)($match['match_date'] ?? 0) ?: $now);
        $viewer = (int)$website->getUser()->getClubId($website,$db);
        $clubs = array_column(RmdSpotlightService::query($db,"SELECT V.id,V.name,V.bild,V.is_reserve,V.parent_club_id,
            COALESCE(NULLIF(V.user_id_actual,0),V.user_id) AS manager,U.nick,P.bild AS parent_logo,S.name AS stadium,
            S.picture AS stadium_picture,COALESCE(S.p_sitz,0)+COALESCE(S.p_steh,0) AS capacity
            FROM verein V LEFT JOIN verein P ON P.id=V.parent_club_id
            LEFT JOIN user U ON U.id=COALESCE(NULLIF(V.user_id_actual,0),V.user_id)
            LEFT JOIN stadion S ON S.id=V.stadion_id WHERE V.id IN (?,?)",[$home,$away]),null,'id');
        $raw = $match['match_spieltyp_raw'] ?? ($youth?'Jugend':'');
        $cup = $raw==='Pokalspiel';
        $league = $raw==='Ligaspiel' || ($youth && !empty($match['youth_league_match']));
        $leagueId = (int)(($match['match_league_id'] ?? 0) ?: ($match['match_liga_id'] ?? 0));
        $season = (int)($match['match_season_id'] ?? 0);
        $competition = $youth ? ($match['youth_league_name'] ?? '') :
            ($league ? ($match['match_league_name'] ?? '') : ($cup ? ($match['match_cup_name'] ?? '') : ''));
        $competition = $competition ?: ($league ? ($youth?'Jugendliga':'Ligaspiel') : ($cup?'Pokalspiel':'Freundschaftsspiel'));
        $competitionLogo = '';
        if (!$youth && $league && $leagueId && in_array('logo',self::columns($db,'liga'),true)) {
            $image = RmdSpotlightService::query($db,'SELECT logo FROM liga WHERE id=?',[$leagueId])[0]['logo'] ?? '';
            $competitionLogo = self::asset($website,'league',$image);
        } elseif ($cup && RmdSpotlightService::query($db,"SHOW TABLES LIKE 'cup'")) {
            $image = RmdSpotlightService::query($db,'SELECT logo FROM cup WHERE name=?',[$competition])[0]['logo'] ?? '';
            $competitionLogo = self::asset($website,'cup',$image);
        }
        $data = ['competition'=>$competition,'competitionLogo'=>$competitionLogo,'league'=>$league,'season'=>$season,
            'round'=>$league && !empty($match['match_matchday']) ? $match['match_matchday'].'. Spieltag' : ($match['match_cup_round'] ?? ''),
            'fixtureRoute'=>$youth?'youth-match':'match','type'=>$youth?'Jugend':((!empty($clubs[$home]['is_reserve']) || !empty($clubs[$away]['is_reserve']))?'Reserve':'Profis')];
        $competitionKey = $youth ? ($league?'Jugendliga':'Jugendfreundschaftsspiel') : ($league?'Ligaspiel':($cup?$competition:'Freundschaft'));
        $sides = [];
        $profilePolicy = PlayerProfilePolicyService::load($db);
        $user = $website->getUser();
        $viewerContext = ['logged'=>(int)$user->id>0,'admin'=>(int)$user->id>0 && $user->isAdmin()];
        foreach (['home'=>$home,'guest'=>$away] as $side=>$team) {
            $club = $clubs[$team] ?? [];
            $reserve = !empty($club['is_reserve']);
            $owned = $viewer>0 && ($viewer===$team || ($reserve && $viewer===(int)$club['parent_club_id']));
            $history = self::history($db,$team,0,$cutoff,$id,$youth,0,180);
            $seasonGames = $season ? self::history($db,$team,0,$cutoff,$id,$youth,$season,250) : [];
            $history = self::matchAssets($website,$history);
            $seasonGames = self::matchAssets($website,$seasonGames);
            $same = $competitionKey;
            $filter = static fn($game)=>$game['competition_key']===$same && (!$league || !$leagueId || (int)$game['league_id']===$leagueId);
            $currentCompetition = array_values(array_filter($history,$filter));
            $roster = self::roster($website,$db,$team,$youth,$reserve,$cup,$profilePolicy,$viewerContext+['own'=>$owned]);
            $images = array_unique([$match['match_'.$side.'_picture'] ?? '',$club['bild'] ?? '',$club['parent_logo'] ?? '']);
            $logo = '';
            foreach ($images as $picture) {
                $logo = self::asset($website,'club',$picture);
                if ($logo) break;
            }
            $name = $match['match_'.$side.'_name'];
            $sides[$side] = ['id'=>$team,'name'=>$name,'logo'=>$logo,'manager'=>$club['nick'] ?? '',
                'owned'=>$owned,'players'=>$roster,'highlights'=>self::highlights($roster),'overview'=>self::summary(array_slice($history,0,5)),
                'season'=>self::summary($seasonGames),'venue'=>self::summary(array_values(array_filter($seasonGames,static fn($g)=>$g['venue']===$side))),
                'form'=>[
                    'all'=>['5'=>self::summary(array_slice($history,0,5)),'10'=>self::summary(array_slice($history,0,10)),'season'=>self::summary($seasonGames)],
                    'current'=>['5'=>self::summary(array_slice($currentCompetition,0,5)),'10'=>self::summary(array_slice($currentCompetition,0,10)),
                        'season'=>self::summary(array_values(array_filter($seasonGames,$filter)))],
                ],
                'observations'=>self::observations($history),
                'formationUrl'=>$owned ? $website->getInternalUrl($youth?'youth-formation':($reserve?'reserve-formation':'formation'),'matchid='.$id) : '',
            ];
        }
        $h2h = self::history($db,$home,$away,$cutoff,$id,$youth,0,0);
        $h2h = self::matchAssets($website,$h2h);
        $data['h2h'] = self::summary($h2h);
        $data['h2hRows'] = $h2h;
        $data['h2hScorers'] = self::historicalScorers($db,$h2h,$youth);
        $data['h2hBiggest'] = null;
        $margin = 0;
        $streaks = ['home'=>0,'guest'=>0];
        $longest = ['home'=>0,'guest'=>0];
        foreach ($h2h as $game) {
            $streaks['home'] = $game['points'] === 0 ? 0 : $streaks['home']+1;
            $streaks['guest'] = $game['points'] === 3 ? 0 : $streaks['guest']+1;
            $longest['home'] = max($longest['home'],$streaks['home']);
            $longest['guest'] = max($longest['guest'],$streaks['guest']);
            $diff = abs($game['gf']-$game['ga']);
            if ($diff>$margin) {
                $margin=$diff;
                $data['h2hBiggest']=$game;
            }
        }
        $data['h2hStreaks'] = $longest;
        $data['competitionKey'] = $competitionKey;
        $data['leagueId']=$leagueId;
        $data['sides']=$sides;
        $data['comparison']=self::comparison($sides);
        $data['duels']=self::duels($sides);
        $data['stadium']=($match['match_stadium_name'] ?? '') ?: ($clubs[$home]['stadium'] ?? '');
        $data['stadiumImage']=self::asset($website,'stadium',$match['match_stadium_picture'] ?? ($clubs[$home]['stadium_picture'] ?? ''));
        $data['capacity']=$clubs[$home]['capacity'] ?? null;
        $data['kickoff']=['iso'=>!empty($match['match_date'])?date('c',(int)$match['match_date']):'',
            'date'=>!empty($match['match_date'])?date('d.m.Y · H:i',(int)$match['match_date']).' Uhr':'Termin offen'];
        $data['forecast']=self::forecast($sides);
        foreach (['home','guest'] as $side) {
            if (!$sides[$side]['owned']) continue;
            $teamId = $sides[$side]['id'];
            if ($youth) {
                if (!RmdSpotlightService::query($db,"SHOW TABLES LIKE 'youthmatch_player'")) continue;
                $formation = YouthMatchesDataService::getYouthMatchPitchFormationForTeam($db,$id,$teamId);
                $starters = count(array_unique(array_filter($formation,'is_int')));
            } else {
                $formation = FormationDataService::getFormationByTeamId($website,$db,$teamId,$id) ?: [];
                $starters = FormationDataService::countFormationStarters($formation);
            }
            $data['sides'][$side]['starters'] = $starters;
            $data['sides'][$side]['tacticsSaved'] = !$youth && $starters>0 && !empty($formation['formation_preset']);
        }
        return $data;
    }

    private static function history(DbConnection $db,int $team,int $other,int $cutoff,int $id,bool $youth,int $season,int $limit): array {
        $table=$youth?'youthmatch':'spiel';
        $home=$youth?'home_team_id':'home_verein';
        $guest=$youth?'guest_team_id':'gast_verein';
        $at=$youth?'matchdate':'datum';
        $youthColumns = $youth ? self::columns($db,$table) : [];
        $seasonField=$youth ? (in_array('youth_saison_id',$youthColumns,true)?'M.youth_saison_id':'0') : 'M.saison_id';
        $goalsHome=$youth?'home_goals':'home_tore';
        $goalsGuest=$youth?'guest_goals':'gast_tore';
        $done=$youth?'simulated':'berechnet';
        $guestPrefix=$youth?'guest':'gast';
        $youthType = in_array('youth_league_match',$youthColumns,true) ? "IF(M.youth_league_match=1,'Jugendliga','Jugendfreundschaftsspiel')" : "'Jugendfreundschaftsspiel'";
        $youthLeague = in_array('youth_league_id',$youthColumns,true)?'M.youth_league_id':'0';
        $cupHasLogo = !$youth && RmdSpotlightService::query($db,"SHOW TABLES LIKE 'cup'")
            && in_array('logo',self::columns($db,'cup'),true);
        $cupLogo = $cupHasLogo ? "(SELECT C.logo FROM cup C WHERE C.name=M.pokalname ORDER BY C.id DESC LIMIT 1)" : "''";
        $columns = $youth
            ? "$youthType AS competition_key,$youthLeague AS league_id,'' AS league_name,'' AS league_logo,'' AS cup_logo"
            : "CASE WHEN M.spieltyp='Pokalspiel' THEN COALESCE(NULLIF(M.pokalname,''),'Pokalspiel')
                    WHEN M.spieltyp='Ligaspiel' THEN 'Ligaspiel' ELSE 'Freundschaft' END AS competition_key,
                M.liga_id AS league_id,COALESCE(L.name,'') AS league_name,"
                .(in_array('logo',self::columns($db,'liga'),true) ? "COALESCE(L.logo,'')" : "''")." AS league_logo,$cupLogo AS cup_logo";
        $join=$youth?'':'LEFT JOIN liga L ON L.id=M.liga_id';
        $args=[$id,$cutoff,$team,$team];
        $where="M.id<>? AND M.$done='1' AND M.$at BETWEEN 1 AND ? AND (M.$home=? OR M.$guest=?)
            AND M.$goalsHome>=0 AND M.$goalsGuest>=0
            AND (LH.id IS NULL OR ".LeagueVisibilityService::publicLeagueWhere('LH').")
            AND (LG.id IS NULL OR ".LeagueVisibilityService::publicLeagueWhere('LG').")";
        if (!$youth) $where .= ' AND (L.id IS NULL OR '.LeagueVisibilityService::publicLeagueWhere('L').')';
        if ($other) {
            $where.=" AND (M.$home=? OR M.$guest=?)";
            array_push($args,$other,$other);
        }
        if ($season) {
            $where.=" AND $seasonField=?";
            $args[]=$season;
        }
        $rows=RmdSpotlightService::query($db,"SELECT M.id,M.$at AS date,M.$home AS home_id,M.$guest AS guest_id,
            H.name AS home_name,G.name AS guest_name,H.bild AS home_logo,G.bild AS guest_logo,
            M.$goalsHome AS home_goals,M.$goalsGuest AS guest_goals,$seasonField AS season_id,$columns,
            M.home_setup,M.{$guestPrefix}_setup AS guest_setup,
            M.home_formation_preset,M.{$guestPrefix}_formation_preset AS guest_formation_preset,
            M.home_tactic_mid,M.{$guestPrefix}_tactic_mid AS guest_tactic_mid,
            M.home_tactic_att,M.{$guestPrefix}_tactic_att AS guest_tactic_att,
            M.home_tactic_def,M.{$guestPrefix}_tactic_def AS guest_tactic_def,
            M.home_press_mid,M.{$guestPrefix}_press_mid AS guest_press_mid
            FROM $table M JOIN verein H ON H.id=M.$home JOIN verein G ON G.id=M.$guest
            LEFT JOIN liga LH ON LH.id=H.liga_id LEFT JOIN liga LG ON LG.id=G.liga_id $join
            WHERE $where ORDER BY M.$at DESC,M.id DESC".($limit?' LIMIT '.$limit:''),$args);
        $ratings=[];
        if (!$youth && !$other && $rows) {
            $ids=implode(',',array_map('intval',array_column($rows,'id')));
            $ratings=array_column(RmdSpotlightService::query($db,"SELECT A.spiel_id,AVG(A.note) AS grade
                FROM spiel_berechnung A JOIN (
                    SELECT MAX(id) AS id FROM spiel_berechnung WHERE spiel_id IN ($ids) AND team_id=?
                    GROUP BY spiel_id,spieler_id
                ) X ON X.id=A.id WHERE A.minuten_gespielt>0 AND A.note BETWEEN 1 AND 6
                GROUP BY A.spiel_id",[$team]),'grade','spiel_id');
        }
        foreach ($rows as &$row) {
            $isHome=(int)$row['home_id']===$team;
            $side=$isHome?'home':'guest';
            $gf=(int)$row[$side.'_goals'];
            $ga=(int)$row[($isHome?'guest':'home').'_goals'];
            $row+=['venue'=>$side,'gf'=>$gf,'ga'=>$ga,'points'=>$gf>$ga?3:($gf===$ga?1:0),
                'grade'=>isset($ratings[$row['id']])?(float)$ratings[$row['id']]:null,
                'competition'=>$row['competition_key']==='Ligaspiel'?($row['league_name'] ?: 'Ligaspiel'):
                    ($row['competition_key']==='Freundschaft'?'Freundschaftsspiel':$row['competition_key'])];
            foreach (['setup','formation_preset','tactic_mid','tactic_att','tactic_def','press_mid'] as $key) $row[$key]=$row[$side.'_'.$key];
        }
        unset($row);
        return $rows;
    }

    private static function historicalScorers(DbConnection $db,array $matches,bool $youth): array {
        if (!$matches || ($youth && !RmdSpotlightService::query($db,"SHOW TABLES LIKE 'youthmatch_player'"))) return [];

        [$table,$fixture,$player,$goals,$minutes] = $youth
            ? ['youthmatch_player','match_id','player_id','goals','minutes_played']
            : ['spiel_berechnung','spiel_id','spieler_id','tore','minuten_gespielt'];
        $totals = [];
        foreach (array_chunk(array_map('intval',array_column($matches,'id')),200) as $ids) {
            $in = implode(',',$ids);
            $join = $youth ? '' : "JOIN (SELECT MAX(id) AS id FROM $table WHERE $fixture IN ($in)
                GROUP BY $fixture,$player,team_id) X ON X.id=A.id";
            $rows = RmdSpotlightService::query($db,"SELECT A.$player AS id, MAX(A.name) AS name,SUM(A.$goals) AS goals
                FROM $table A $join WHERE A.$fixture IN ($in) AND A.$minutes>0 AND A.$goals>0
                GROUP BY A.$player");
            foreach ($rows as $row) {
                if (trim((string)$row['name'])==='') continue;
                $id = (int)$row['id'];
                $totals[$id] ??= ['id'=>$id,'name'=>$row['name'],'goals'=>0];
                $totals[$id]['goals'] += (int)$row['goals'];
            }
        }
        usort($totals,static fn($a,$b)=>($b['goals']<=>$a['goals']) ?: strcmp($a['name'],$b['name']));
        return array_slice($totals,0,3);
    }

    private static function columns(DbConnection $db,string $table): array {
        static $cache=[];
        return $cache[spl_object_id($db->connection)][$table] ??=
            array_column(RmdSpotlightService::query($db,'SHOW COLUMNS FROM '. $table),'Field');
    }

    private static function matchAssets(WebSoccer $website,array $rows): array {
        foreach ($rows as &$row) {
            $row['home_logo'] = self::asset($website,'club',$row['home_logo']);
            $row['guest_logo'] = self::asset($website,'club',$row['guest_logo']);
            $row['league_logo'] = $row['competition_key']==='Ligaspiel'
                ? self::asset($website,'league',$row['league_logo'])
                : self::asset($website,'cup',$row['cup_logo']);
        }
        unset($row);
        return $rows;
    }

    public static function summary(array $matches): array {
        $n=count($matches);
        $goals=array_sum(array_column($matches,'gf'));
        $against=array_sum(array_column($matches,'ga'));
        $points=array_sum(array_column($matches,'points'));
        $grades=array_filter(array_column($matches,'grade'),static fn($grade)=>$grade!==null);
        $counts=array_count_values(array_column($matches,'points'));
        $streak=0;
        foreach ($matches as $game) {
            if ($game['points']===0) break;
            $streak++;
        }
        $chart=[];
        foreach (array_reverse($matches) as $game) $chart[]=$game['points'];
        return ['matches'=>$n,'goals'=>$goals,'against'=>$against,'points'=>$points,'wins'=>$counts[3] ?? 0,'draws'=>$counts[1] ?? 0,
            'losses'=>$counts[0] ?? 0,'clean'=>count(array_filter($matches,static fn($game)=>$game['ga']===0)),
            'ppg'=>$n?$points/$n:null,'grade'=>$grades?array_sum($grades)/count($grades):null,'unbeaten'=>$streak,
            'rows'=>$matches,'chart'=>$chart];
    }

    private static function roster(WebSoccer $website,DbConnection $db,int $team,bool $youth,bool $reserve,bool $cup,array $policy,array $context): array {
        if ($youth) {
            $columns = self::columns($db,'youthplayer');
            $picture = in_array('picture',$columns,true) ? 'picture' : "''";
            $sql="SELECT id,TRIM(CONCAT_WS(' ',firstname,lastname)) AS name,$picture AS picture,nation,age,
                position_main AS position,strength,marktwert AS value,st_matches AS games,st_goals AS goals,st_assists AS assists,
                NULL AS grade,NULL AS reason FROM youthplayer WHERE team_id=? ORDER BY id";
        } else {
            $scope=$reserve?"(team_type IS NULL OR team_type IN ('first','reserve','u23'))":"(team_type IS NULL OR team_type='first')";
            $suspension=$cup?'gesperrt_cups>0':'gesperrt>0';
            $reason=$context['own']?"CASE WHEN verletzt>0 THEN 'Verletzt' WHEN $suspension THEN 'Gesperrt' END":'NULL';
            $sql="SELECT id,COALESCE(NULLIF(kunstname,''),TRIM(CONCAT_WS(' ',vorname,nachname))) AS name,
                picture,nation,age,position_main AS position,w_staerke AS strength,marktwert AS value,
                sa_spiele AS games,sa_tore AS goals,sa_assists AS assists,
                CASE WHEN note_schnitt BETWEEN 1 AND 6 THEN note_schnitt END AS grade,$reason AS reason
                FROM spieler WHERE verein_id=? AND status=1 AND $scope ORDER BY id";
        }
        $rows=RmdSpotlightService::query($db,$sql,[$team]);
        $visible = static fn($key)=>PlayerProfilePolicyService::allowed($key,$policy,$context);
        $fields = ['strength'=>$visible('overall')];
        foreach (['age'=>'age','nation'=>'nationality','grade'=>'form','value'=>'market_value',
            'games'=>'statistics','goals'=>'statistics','assists'=>'statistics'] as $field=>$permission) {
            $fields[$field] = !$policy['ready'] || $visible($permission);
        }
        $showImage = !$policy['ready'] || $visible('image');
        foreach ($rows as &$player) {
            $player['portrait']=$showImage?self::asset($website,$youth?'youth':'player',$player['picture']):'';
            foreach ($fields as $field=>$show) {
                if (!$show) $player[$field]=null;
            }
        }
        unset($player);
        return $rows;
    }

    private static function observations(array $history): array {
        $formations=[];
        $latest=[];
        foreach (array_slice($history,0,10) as $game) {
            $preset=TacticalSystemService::canonicalPresetId((string)$game['formation_preset']);
            $setup=trim((string)$game['setup']);
            if (!TacticalSystemService::isValidPreset($preset) && !preg_match('/^[0-5](?:-[0-5]){2,5}$/D',$setup)) continue;
            $label=MatchTacticsAnalyticsService::formationLabel($preset,$setup);
            $formations[$label]=($formations[$label] ?? 0)+1;
            if ($latest) continue;
            $layers=TacticalSystemService::isValidPreset($preset)?TacticalSystemService::setupForPreset($preset):$setup;
            $lines=array_values(array_filter(array_map('intval',explode('-',$layers))));
            if (array_sum($lines)!==10) continue;
            $points=[['x'=>7,'y'=>50,'label'=>'TW']];
            $positions = TacticalSystemService::isValidPreset($preset)
                ? TacticalSystemService::getSlotPositionCodesForPreset($preset) : [];
            foreach ($lines as $depth=>$count) {
                for ($i=0;$i<$count;$i++) {
                    $points[]=['x'=>17+26*$depth/max(1,count($lines)-1),'y'=>100*($i+1)/($count+1),'label'=>$positions[count($points)] ?? (string)(count($points)+1)];
                }
            }
            $latest=['label'=>$label,'match'=>$game,'points'=>$points,'styles'=>array_map([TacticalSystemService::class,'getTacticLabel'],
                array_values(array_filter([$game['tactic_def'],$game['tactic_mid'],$game['tactic_att']]))),
                'zones'=>in_array($game['tactic_att'],['wings','wing_play','wide_play'],true)?'wide':
                    (in_array($game['tactic_att'],['center','center_play','counter'],true)?'central':'')];
        }
        arsort($formations);
        return $latest ? $latest+['count'=>array_sum($formations),'common'=>array_key_first($formations)] : [];
    }

    private static function comparison(array $sides): array {
        $out=[];
        foreach ($sides as $key=>$side) {
            $players=$side['players'];
            $average=static function (array $rows,string $field): ?float {
                $values=array_filter(array_column($rows,$field),static fn($v)=>$v>0);
                return $values?array_sum($values)/count($values):null;
            };
            $stats=['Kaderstärke'=>$average($players,'strength'),'Durchschnittsalter'=>$average($players,'age'),
                'Kadergröße'=>$players?count($players):null,
                'Kaderwert'=>$players && count(array_filter(array_column($players,'value'),static fn($value)=>$value!==null))===count($players)
                    ? array_sum(array_column($players,'value')) : null];
            foreach (['Torhüter'=>['T'],'Defensive'=>['LV','IV','RV'],'Mittelfeld'=>['DM','ZM','OM','LM','RM'],'Offensive'=>['LS','MS','RS']] as $group=>$positions) {
                $stats[$group]=$average(array_filter($players,static fn($p)=>in_array($p['position'],$positions,true)),'strength');
            }
            $stats['Saisonpunkte']=$side['season']['matches']?$side['season']['points']:null;
            $stats['Saisontore']=$side['season']['matches']?$side['season']['goals']:null;
            $stats['Gegentore in der Saison']=$side['season']['matches']?$side['season']['against']:null;
            $stats['Ø Einsätze je Spieler']=$average($players,'games');
            $stats['Saisonsiege']=$side['season']['matches']?$side['season']['wins']:null;
            $stats['Ø Note']=$side['season']['grade'];
            $stats['Punkte pro Spiel']=$side['overview']['ppg'];
            $out[$key]=$stats;
        }
        return $out;
    }

    private static function highlights(array $players): array {
        $highlights=[];
        $played=array_filter($players,static fn($p)=>(int)$p['games']>0);
        foreach (['Torschützen'=>'goals','Vorlagengeber'=>'assists','Form nach Durchschnittsnote'=>'grade',
            'Defensive im Fokus'=>'defense','Torhüter im Fokus'=>'keeper','Nachwuchs im Fokus'=>'youth'] as $name=>$metric) {
            $candidates=array_values(array_filter($played,static fn($p)=>match ($metric) {
                'defense'=>in_array($p['position'],['LV','IV','RV','DM'],true),
                'keeper'=>$p['position']==='T',
                'youth'=>(int)$p['age']>0 && (int)$p['age']<21,
                default=>($p[$metric] ?? 0)>0,
            }));
            usort($candidates,static fn($a,$b)=> ($metric==='grade'
                ? $a['grade']<=>$b['grade']
                : (($b[$metric] ?? 0)<=>($a[$metric] ?? 0))) ?: $b['games']<=>$a['games'] ?: $a['id']<=>$b['id']);
            if ($candidates) $highlights[$name]=array_slice($candidates,0,1);
        }
        return $highlights;
    }

    private static function duels(array $sides): array {
        $profiles=[
            ['Zentrale Kreativität gegen Absicherung',['OM','ZM'],['DM','IV'],'Zentrales Mittelfeld','Offensive Anspielstationen zwischen den Linien treffen auf die zentrale Absicherung.'],
            ['Linke Offensive gegen rechte Defensive',['LS','LM'],['RV'],'Linke Außenbahn des Heimteams','Die Außenbahn kann relevant werden, wenn beide Positionsprofile zum Einsatz kommen.'],
            ['Rechte Offensive gegen linke Defensive',['RS','RM'],['LV'],'Rechte Außenbahn des Heimteams','Tempo und Anspielwege über außen treffen auf die Absicherung der Gegenseite.'],
        ];
        $used=[];
        $duels=[];
        foreach ($profiles as [$label,$home,$away,$zone,$description]) {
            $pair=[];
            foreach (['home'=>$home,'guest'=>$away] as $side=>$positions) {
                $players=array_filter($sides[$side]['players'],static fn($p)=>!isset($used[$side][$p['id']]) && !$p['reason']
                    && (int)$p['games']>0 && in_array($p['position'],$positions,true));
                usort($players,static fn($a,$b)=>($b['games']<=>$a['games']) ?: ($b['goals']+$b['assists']<=>$a['goals']+$a['assists'])
                    ?: (($a['grade'] ?? 7)<=>($b['grade'] ?? 7)) ?: $a['id']<=>$b['id']);
                if ($players) $pair[$side]=$players[0];
            }
            if (count($pair)!==2) continue;
            foreach ($pair as $side=>$p) $used[$side][$p['id']]=true;
            $duels[]=$pair+['label'=>$label,'zone'=>$zone,'description'=>$description];
        }
        return $duels;
    }

    private static function forecast(array $teams): ?array {
        $home=$teams['home']['overview'];
        $away=$teams['guest']['overview'];
        if (!$home['matches'] || !$away['matches']) return null;
        $edge=max(-30,min(30,5+($home['ppg']-$away['ppg'])*9));
        $draw=(int)round(29-abs($edge)/2);
        $win=(int)round((100-$draw)*(50+$edge)/100);
        return ['home'=>$win,'draw'=>$draw,'guest'=>100-$draw-$win,
            'sample'=>min($home['matches'],$away['matches']),
            'headline'=>abs($edge)<8?'Ausgeglichene Ausgangslage':'Leichter Vorteil für '.($edge>0?$teams['home']['name']:$teams['guest']['name']),
            'basis'=>'Punkte pro Spiel aus bis zu fünf abgeschlossenen Begegnungen und Heimvorteil'];
    }
}

