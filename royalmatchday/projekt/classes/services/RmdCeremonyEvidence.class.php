<?php

final class RmdCeremonyEvidence {
    public static function clubCandidates(DbConnection $db,int $cycle,int $league=0,bool $promoted=false): array {
        $query=static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $promotionFilter='';
        $args=[$cycle,$league,$league];
        if ($promoted) {
            if (!$query("SHOW TABLES LIKE 'rmd_season_execution_move'")) return [];
            $previous=$query("SELECT MAX(id) AS cycle FROM season_cycle WHERE id<? AND status='completed'",[$cycle])[0]['cycle']??0;
            if (!$previous) return [];
            $promotionFilter=" AND EXISTS (SELECT 1 FROM rmd_season_execution_move X JOIN liga F ON F.id=X.source_league_id
                JOIN liga T ON T.id=X.target_league_id WHERE X.cycle_id=? AND X.club_id=E.club AND X.target_league_id=E.league
                AND X.completed_at>0 AND T.league_level<F.league_level AND T.land=F.land)";
            $args[]=(int)$previous;
        }
        $cups=array_map([RmdAwardCeremony::class,'cupName'],['cl','el','ecl']);
        $rows=$query("WITH fixtures AS (
            SELECT M.* FROM spiel M JOIN saison S ON S.id=M.saison_id
            WHERE S.season_cycle_id=? AND (?=0 OR (M.liga_id=? AND M.spieltyp='Ligaspiel'))
            AND M.spieltyp IN ('Ligaspiel','Pokalspiel') AND M.berechnet='1' AND M.home_tore IS NOT NULL AND M.gast_tore IS NOT NULL
        ), sides AS (
            SELECT M.home_verein AS club,M.liga_id AS league,M.spieltyp AS kind,M.pokalname AS cup,M.pokalrunde AS round_name,
                M.home_tore AS gf,M.gast_tore AS ga FROM fixtures M
            UNION ALL
            SELECT M.gast_verein,M.liga_id,M.spieltyp,M.pokalname,M.pokalrunde,M.gast_tore,M.home_tore FROM fixtures M
        ), table_points AS (
            SELECT club,league,COUNT(*) AS league_games,SUM(IF(gf>ga,3,IF(gf=ga,1,0))) AS league_points,SUM(gf-ga) AS gd
            FROM sides WHERE kind='Ligaspiel' GROUP BY club,league
        ), table_ranks AS (
            SELECT T.*,RANK() OVER(PARTITION BY league ORDER BY league_points DESC,gd DESC) AS place,
                COUNT(*) OVER(PARTITION BY league) AS clubs FROM table_points T
        ), discipline AS (
            SELECT B.team_id,SUM(B.karte_gelb+3*B.karte_rot) AS infractions,COUNT(DISTINCT B.spiel_id) AS games
            FROM spiel_berechnung B JOIN fixtures M ON M.id=B.spiel_id AND B.minuten_gespielt>0
            GROUP BY B.team_id
        ), records AS (
            SELECT club,COUNT(*) AS games,SUM(IF(gf>ga,3,IF(gf=ga,1,0))) AS points,
                SUM(kind='Pokalspiel' AND COALESCE(cup,'') IN (?,?,?) AND gf>ga) AS international_wins,
                SUM(kind='Pokalspiel' AND COALESCE(cup,'') NOT IN (?,?,?) AND gf>ga) AS cup_wins,
                SUM(kind='Pokalspiel' AND COALESCE(cup,'') IN (?,?,?) AND COALESCE(round_name,'')='Finale' AND gf>ga) AS international_titles,
                SUM(kind='Pokalspiel' AND COALESCE(cup,'') NOT IN (?,?,?) AND COALESCE(round_name,'')='Finale' AND gf>ga) AS cup_titles
            FROM sides GROUP BY club
        )
        SELECT E.*,D.games,D.points,D.international_wins,D.cup_wins,D.international_titles,D.cup_titles,
            V.name,V.bild AS crest,P.target_rank,F.infractions,F.games AS discipline_games
        FROM table_ranks E JOIN records D USING(club)
        JOIN verein V ON V.id=E.club AND V.nationalteam='0' AND V.is_reserve=0
        LEFT JOIN discipline F ON F.team_id=E.club
        LEFT JOIN rmd_ceremony_expectation P ON P.cycle_id=? AND P.league_id=E.league AND P.club_id=E.club
        WHERE E.league_games>0 $promotionFilter",[...array_slice($args,0,3),...$cups,...$cups,...$cups,...$cups,$cycle,...array_slice($args,3)]);
        $items=[];
        foreach ($rows as $row) {
            $expectation=$row['target_rank']===null?null:max(0,min(100,50+50*($row['target_rank']-$row['place'])/max(1,$row['clubs']-1)));
            $criteria=['international'=>min(100,10*$row['international_wins']+50*$row['international_titles']),
                'league_rank'=>100*($row['clubs']-$row['place'])/max(1,$row['clubs']-1),
                'cup'=>min(100,12.5*$row['cup_wins']+50*$row['cup_titles']),
                'points_rate'=>100*$row['points']/(3*$row['games']),'expectation'=>$expectation,
                'fair'=>(int)$row['discipline_games']===(int)$row['games']?max(0,100-10*$row['infractions']/$row['games']):null];
            $score=$promoted?100*$row['league_points']/(3*$row['league_games']):RmdAwardCatalogue::weighted($criteria,
                ['international'=>30,'league_rank'=>25,'cup'=>15,'points_rate'=>15,'expectation'=>10,'fair'=>5]);
            $club=(int)$row['club'];
            $items[]=['id'=>$club,'name'=>$row['name'],'club'=>$row['name'],'team_id'=>$club,'player_id'=>0,'user_id'=>0,
                'crest'=>$row['crest'],'score'=>$score,'criteria'=>$criteria,'clubs'=>[$club],
                'position'=>null,'games'=>(int)$row['games'],'stat'=>'Platz '.$row['place'].' · '.$row['league_points'].' Ligapunkte'];
        }
        usort($items,static fn($a,$b)=>($b['score']<=>$a['score']) ?: ($a['id']<=>$b['id']));
        return $items;
    }

    public static function goalCandidates(DbConnection $db,int $cycle,int $season,int $league,array $players,bool $leagueOnly,array $weights): array {
        require_once __DIR__.'/MatchEventContextCodec.class.php';
        $query=static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        if (!$players || !$query("SHOW TABLES LIKE 'standard_match_event'")) return [];
        $scope=$league?"M.saison_id=? AND M.liga_id=? AND M.spieltyp='Ligaspiel'":
            "S.season_cycle_id=? AND M.spieltyp IN ('Ligaspiel','Pokalspiel')";
        if ($leagueOnly) $scope.=" AND M.spieltyp='Ligaspiel'";
        $args=$league?[$season,$league]:[$cycle];
        $matches="FROM spiel M JOIN saison S ON S.id=M.saison_id
            JOIN verein H ON H.id=M.home_verein AND H.is_reserve=0 JOIN verein V ON V.id=M.gast_verein AND V.is_reserve=0
            WHERE M.berechnet='1' AND $scope";
        $rows=$query("SELECT E.match_id,E.event_id,E.actor_player_id,E.minute,E.team_id,E.context_json,E.chance_quality,
            E.importance,E.attack_type,D.* FROM standard_match_event E JOIN (
                SELECT M.id,M.home_verein,H.name AS home_name,V.name AS guest_name,H.bild AS home_crest,V.bild AS guest_crest,M.pokalname,M.liga_id $matches
            ) D ON D.id=E.match_id WHERE E.event_type='goal' AND E.actor_player_id>0",$args);
        if (class_exists('NativeMatchArchiveService') && $query("SHOW TABLES LIKE 'native_match_archive'")) {
            foreach ($query("SELECT M.id,M.home_verein,H.name AS home_name,V.name AS guest_name,H.bild AS home_crest,V.bild AS guest_crest,M.pokalname,M.liga_id $matches
                AND EXISTS (SELECT 1 FROM native_match_archive A WHERE A.match_id=M.id)",$args) as $match) {
                foreach (NativeMatchArchiveService::rows($db,(int)$match['id']) as $row) {
                    if ($row['event_type']==='goal' && $row['actor_player_id']>0) $rows[]=$row+$match;
                }
            }
        }
        $goals=[];
        foreach ($rows as $row) {
            $player=$players[$row['actor_player_id']]??null;
            if (!$player) continue;
            try {
                $context=MatchEventContextCodec::decode($row['context_json']);
            } catch (UnexpectedValueException | JsonException $ignored) {
                continue;
            }
            $flags=$context['flags']??[];
            if (!empty($flags['penalty_shootout']) || !empty($flags['own_goal']) || !empty($flags['penalty'])
                || isset($flags['penalty_conversion_percent'])) continue;
            $distance=is_numeric($flags['shot_distance_m']??null) && $flags['shot_distance_m']>0 ? (float)$flags['shot_distance_m'] : null;
            $technique=(string)($flags['finish_technique']??$flags['finish_decision']['selection']??'');
            $direct=!empty($flags['direct_free_kick']);
            $technical=['volley'=>80,'half_volley'=>75,'bicycle_kick'=>100,'overhead_kick'=>100,'backheel'=>95,'lob'=>85,'chip'=>85];
            if (($distance??0)<23 && !$direct && !isset($technical[$technique])) continue;
            $angle=is_numeric($flags['shot_angle_degrees']??null)?(float)$flags['shot_angle_degrees']:null;
            $origin=$flags['shot_resolution']['source_cell']??null;
            $target=$flags['shot_resolution']['goal_plane_cell']??null;
            if ($angle===null && is_array($origin) && is_array($target) && isset($origin[0],$origin[1],$target[0],$target[1])) {
                $angle=rad2deg(atan2(abs($origin[1]-$target[1]),max(0.1,abs($origin[0]-$target[0]))));
            }
            $shape=['counter_attack'=>80,'counter'=>80,'solo'=>100,'set_piece'=>65];
            $criteria=[
                'difficulty'=>$row['chance_quality']>0?100-(int)$row['chance_quality']:null,
                'technique'=>$direct?85:($technical[$technique]??null),
                'distance'=>$distance===null?null:min(100,$distance*2.7+($angle===null?0:min(15,abs($angle)/6))),
                'build_up'=>$shape[$row['attack_type']]??null,
                'importance'=>$row['importance']>0?(int)$row['importance']:null,
            ];
            $score=RmdAwardCatalogue::weighted($criteria,$weights);
            if ($score===null) continue;
            $id=(int)$row['match_id'].':'.(int)$row['event_id'];
            $name=$player['name'];
            $player=RmdCeremonySelection::player(array_replace($player,['score'=>$score]));
            $home=(int)$row['team_id']===(int)$row['home_verein'];
            $opponent=$home?$row['guest_name']:$row['home_name'];
            $evidence=['match_id'=>(int)$row['match_id'],'event_id'=>(int)$row['event_id'],'minute'=>(int)$row['minute'],
                'opponent'=>$opponent,'competition'=>$row['pokalname']?:'Liga','league_id'=>(int)$row['liga_id'],
                'distance'=>$distance,'technique'=>$direct?'Direkter Freistoß':$technique,
                'build_up'=>$row['attack_type']];
            $goals[$id]=array_replace($player,['id'=>$id,'team_id'=>(int)$row['team_id'],'name'=>$name,
                'club'=>$home?$row['home_name']:$row['guest_name'],'crest'=>$home?$row['home_crest']:$row['guest_crest'],
                'clubs'=>[(int)$row['team_id']],'criteria'=>$criteria,'criteria_weights'=>$weights,'goal_evidence'=>$evidence,
                'stat'=>$row['minute'].'. Minute gegen '.$opponent]);
        }
        $frequency=array_count_values(array_column(array_column($goals,'goal_evidence'),'technique'));
        foreach ($goals as &$goal) {
            $kind=$goal['goal_evidence']['technique'];
            if ($kind!=='') {
                $goal['criteria']['rarity']=100*(1-($frequency[$kind]-1)/max(1,count($goals)));
                $goal['score']=RmdAwardCatalogue::weighted($goal['criteria'],$weights);
            }
        }
        unset($goal);
        usort($goals,static fn($a,$b)=>($b['score']<=>$a['score']) ?: ($a['goal_evidence']['match_id']<=>$b['goal_evidence']['match_id'])
            ?: ($a['goal_evidence']['event_id']<=>$b['goal_evidence']['event_id']));
        return $goals;
    }

    public static function goldenScorers(DbConnection $db,int $cycle,bool $leagueOnly,array $ranking): array {
        if (!$ranking) return [];
        $first=$ranking[0];
        $tied=array_values(array_filter($ranking,static fn($r)=>$r['goals']===$first['goals'] && $r['minutes']===$first['minutes']));
        if (count($tied)<2) return $tied;
        if (!RmdCommunityAwards::query($db,"SHOW TABLES LIKE 'standard_match_event'")) return $tied;
        require_once __DIR__.'/MatchEventContextCodec.class.php';
        $ids=array_map('intval',array_column($tied,'player_id'));
        $scope=$leagueOnly?"M.spieltyp='Ligaspiel'":"M.spieltyp IN ('Ligaspiel','Pokalspiel')";
        $rows=RmdCommunityAwards::query($db,"SELECT E.actor_player_id,E.context_json,E.attack_type,E.event_id
            FROM standard_match_event E JOIN spiel M ON M.id=E.match_id AND M.berechnet='1'
            JOIN saison S ON S.id=M.saison_id WHERE S.season_cycle_id=? AND $scope
            AND E.event_type='goal' AND E.actor_player_id IN (".implode(',',$ids).')',[$cycle]);
        $total=$openPlay=[];
        foreach ($rows as $row) {
            try {
                $flags=MatchEventContextCodec::decode($row['context_json'])['flags']??[];
            } catch (UnexpectedValueException | JsonException $ignored) {
                return $tied;
            }
            if (!empty($flags['own_goal']) || !empty($flags['penalty_shootout'])) continue;
            $id=(int)$row['actor_player_id'];
            $total[$id]=($total[$id]??0)+1;
            if (!empty($flags['direct_free_kick']) || !empty($flags['penalty']) || isset($flags['penalty_conversion_percent'])
                || $row['attack_type']==='set_piece') continue;
            if (!$row['attack_type']) return $tied;
            $openPlay[$id]=($openPlay[$id]??0)+1;
        }
        foreach ($tied as $candidate) if (($total[$candidate['player_id']]??0)!==$candidate['goals']) return $tied;
        $max=max([0,...array_values($openPlay)]);
        $tied=array_values(array_filter($tied,static fn($row)=>($openPlay[$row['player_id']]??0)===$max));
        if (count(array_column($tied,'assists'))!==count($tied)) return $tied;
        $best=max(array_column($tied,'assists'));
        return array_values(array_filter($tied,static fn($r)=>$r['assists']===$best));
    }

    public static function legacySnapshot(array $row): array {
        return ['player_id'=>(int)($row['player_id'] ?? 0),'team_id'=>(int)($row['team_id'] ?? 0),
            'user_id'=>(int)($row['user_id'] ?? 0),'name'=>$row['player_name'] ?: ($row['user_nick'] ?: $row['team_name']),
            'club'=>$row['team_name'],'picture'=>$row['player_picture'],'crest'=>$row['team_logo'],'stat'=>$row['stat_line'] ?? ''];
    }

    public static function specialGoals(DbConnection $db,int $cycle): array {
        require_once __DIR__.'/MatchEventContextCodec.class.php';
        if (!RmdCommunityAwards::query($db,"SHOW TABLES LIKE 'standard_match_event'")) return [];
        $rows=RmdCommunityAwards::query($db,"SELECT E.match_id,E.event_id,E.actor_player_id,E.context_json
            FROM standard_match_event E JOIN spiel M ON M.id=E.match_id AND M.berechnet='1'
            JOIN saison S ON S.id=M.saison_id WHERE S.season_cycle_id=?
            AND M.spieltyp IN ('Ligaspiel','Pokalspiel') AND E.event_type='goal' AND E.actor_player_id>0
            ORDER BY E.match_id,E.event_id",[$cycle]);
        $best=[];
        foreach ($rows as $row) {
            try {
                $context=MatchEventContextCodec::decode($row['context_json']);
            } catch (UnexpectedValueException | JsonException $ignored) {
                continue;
            }
            $flags=$context['flags']??[];
            if (!empty($flags['penalty_shootout']) || !empty($flags['own_goal'])) continue;
            $metres=(float)($flags['shot_distance_m']??0);
            $technique=(string)($flags['finish_technique']??'');
            $direct=!empty($flags['direct_free_kick']);
            $acrobatic=in_array($technique,['volley','half_volley','bicycle_kick','overhead_kick'],true)
                || in_array($flags['finish_decision']['selection']??'',['volley','half_volley'],true);
            if ($metres<23 && !$direct && !$acrobatic) continue;
            $score=min(100,45+min(35,$metres*.8)+($direct?8:0)+($acrobatic?14:0));
            $player=(int)$row['actor_player_id'];
            if (isset($best[$player]) && $best[$player]['score'] >= $score) continue;
            $best[$player]=['score'=>$score,'match_id'=>(int)$row['match_id'],'event_id'=>(int)$row['event_id'],
                'distance'=>$metres,'type'=>$direct?'Direkter Freistoß':($acrobatic?'Volleyabschluss':'Distanztreffer')];
        }
        return $best;
    }

    public static function playerCandidates(array $rows,string $code,array $goalEvidence=[]): array {
        $items = [];
        foreach ($rows as $row) {
            if ($code === 'kopa' && ($row['age'] === null || (int)$row['age'] >= 21)) continue;
            if ($code === 'yashin' && !in_array($row['position'],['T','TW','GK'],true)) continue;
            $recordedGoal=$goalEvidence[(int)$row['player_id']]??null;
            if ($code === 'puskas' && !$recordedGoal) continue;
            $player = RmdCeremonySelection::player($row);
            if ($code === 'puskas') {
                $player['score']=$recordedGoal['score'];
                $player['goal_evidence']=$recordedGoal;
            }
            $items[] = $player+['id'=>$player['player_id'],'clubs'=>[$player['team_id']],
                'special_goals'=>(int)$row['special_goals'], 'criteria'=>[
                    'grade'=>(float)$row['grade_score'],'production'=>(float)$row['production_score'],'team'=>(float)$row['team_score'],
                    'cup'=>min(100,100*$row['cup_minutes']/900),'consistency'=>max(0,100-35*$row['grade_spread']),
                    'final'=>min(100,100*$row['final_minutes']/180),
                    'fair'=>max(0,100-900*($row['yellow']+3*$row['red'])/$row['minutes']),
                ]];
        }
        usort($items,static fn($a,$b)=>($b['score'] <=> $a['score']) ?: ($a['id'] <=> $b['id']));
        return $items;
    }

    public static function ratedCoaches(DbConnection $db,int $cycle,bool $leagueOnly,int $league=0,int $minimumPercent=0): array {
        $clubs=array_column(self::clubCandidates($db,$cycle,$league),null,'team_id');
        $items=self::coaches($db,$cycle,$leagueOnly,$league);
        $items=array_values(array_filter($items,static fn($row)=>100*$row['games'] >= $minimumPercent*($clubs[$row['team_id']]['games']??PHP_INT_MAX)));
        foreach ($items as &$row) {
            $club=$clubs[$row['team_id']]['criteria']??[];
            $row['criteria']=[
                'trophies'=>RmdAwardCatalogue::weighted(['league'=>$club['league_rank']??null,'finals'=>$row['criteria']['final']],
                    ['league'=>55,'finals'=>45]),
                'expectation'=>$club['expectation']??null,'points_rate'=>$row['criteria']['grade'],
                'final'=>$row['final_rate'],'consistency'=>$row['game_consistency'],'youth'=>$row['youth_usage'],
            ];
        }
        return $items;
    }

    public static function coaches(DbConnection $db,int $cycle,bool $leagueOnly=false,int $league=0): array {
        $matches=$leagueOnly?"M.spieltyp='Ligaspiel'":"M.spieltyp IN ('Pokalspiel','Ligaspiel')";
        if ($league) $matches.=' AND M.liga_id='.(int)$league;
        $rows = RmdCommunityAwards::query($db,"WITH teams AS (
            SELECT M.id match_id,M.home_user_id manager,M.home_verein team_id,M.home_tore>M.gast_tore win,
                M.home_tore=M.gast_tore draw_game,M.spieltyp='Pokalspiel' cup_game,M.pokalrunde='Finale' AS final_game
            FROM spiel M JOIN saison S ON S.id=M.saison_id WHERE S.season_cycle_id=? AND M.berechnet='1'
                AND $matches AND M.home_tore IS NOT NULL AND M.gast_tore IS NOT NULL
            UNION ALL
            SELECT M.id,M.gast_user_id,M.gast_verein,M.gast_tore>M.home_tore,M.home_tore=M.gast_tore,
                M.spieltyp='Pokalspiel',M.pokalrunde='Finale'
            FROM spiel M JOIN saison S ON S.id=M.saison_id WHERE S.season_cycle_id=? AND M.berechnet='1'
                AND $matches AND M.home_tore IS NOT NULL AND M.gast_tore IS NOT NULL
        ), youth AS (
            SELECT E.manager,E.team_id,IF(COUNT(*)=COUNT(B.age),SUM(IF(B.age<21,B.minuten_gespielt,0))/SUM(B.minuten_gespielt),NULL) AS youth_share
            FROM teams E JOIN spiel_berechnung B ON B.spiel_id=E.match_id AND B.team_id=E.team_id AND B.minuten_gespielt>0
            WHERE E.manager>0 GROUP BY E.manager,E.team_id
        ), ranked AS (
            SELECT E.manager,E.team_id,COUNT(*) games,SUM(3*E.win+E.draw_game) points,
                SUM(E.win) wins,SUM(E.win*E.cup_game) cup_wins,SUM(E.win*COALESCE(E.final_game,0)) final_wins,
                SUM(COALESCE(E.final_game,0)) final_games,STDDEV_POP(3*E.win+E.draw_game) AS spread,
                ROW_NUMBER() OVER (PARTITION BY E.manager ORDER BY COUNT(*) DESC,SUM(3*E.win+E.draw_game) DESC,E.team_id) rn
            FROM teams E JOIN verein V ON V.id=E.team_id AND V.is_reserve=0 AND V.nationalteam='0'
            WHERE E.manager>0 GROUP BY E.manager,E.team_id HAVING COUNT(*)>=".($league?1:5)."
        )
        SELECT R.*,U.nick,U.picture,V.name AS club,V.bild AS crest,Y.youth_share
        FROM ranked R JOIN user U ON U.id=R.manager JOIN verein V ON V.id=R.team_id
        LEFT JOIN youth Y ON Y.manager=R.manager AND Y.team_id=R.team_id WHERE R.rn=1",
        [$cycle,$cycle]);
        $items = [];
        foreach ($rows as $row) {
            $id = (int)$row['manager'];
            $team = (int)$row['team_id'];
            $ppg = 100*$row['points']/($row['games']*3);
            $cups = min(100,20*$row['cup_wins']);
            $finals = min(100,50*$row['final_wins']);
            $items[] = ['id'=>$id,'user_id'=>$id,'team_id'=>$team,'player_id'=>0,'clubs'=>[$team],
                'name'=>$row['nick'].' ('.$row['club'].')','club'=>$row['club'],'crest'=>$row['crest'],'picture'=>$row['picture'],'score'=>0.80*$ppg+0.12*$cups+0.08*$finals,
                'games'=>(int)$row['games'],'points'=>(int)$row['points'],'wins'=>(int)$row['wins'],'final_rate'=>$row['final_games']?100*$row['final_wins']/$row['final_games']:null,
                'game_consistency'=>max(0,100-40*$row['spread']),
                'youth_usage'=>$row['youth_share']===null?null:min(100,400*$row['youth_share']),
                'stat'=>$row['points'].' Punkte in '.$row['games'].' Pflichtspielen',
                'criteria'=>['grade'=>$ppg,'production'=>$ppg,'team'=>$ppg,'cup'=>$cups,'consistency'=>$ppg,'final'=>$finals,'fair'=>$ppg]];
        }
        usort($items,static fn($a,$b)=>($b['score'] <=> $a['score']) ?: ($a['id'] <=> $b['id']));
        return $items;
    }

    public static function leagueExtra(DbConnection $db,int $season,int $cycle,int $league,string $code,array $rows): ?array {
        if ($code === 'liga_bester_stuermer_v2' || $code === 'liga_nachwuchs_v2') {
            foreach ($rows as $row) {
                if ($code === 'liga_bester_stuermer_v2' && !in_array($row['position'],['MS','ST','LS','RS','LA','RA'],true)) continue;
                if ($code === 'liga_nachwuchs_v2' && ($row['age'] === null || $row['age'] >= 21)) continue;
                return RmdCeremonySelection::player($row);
            }
            return null;
        }
        $query = static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $row = null;
        if ($code === 'liga_fairplay') {
            $row = $query("SELECT B.team_id,V.name AS club,V.bild AS crest,
                SUM(B.karte_gelb+3*B.karte_rot) AS discipline,COUNT(DISTINCT B.spiel_id) AS games
                FROM spiel_berechnung B JOIN spiel M ON M.id=B.spiel_id JOIN verein V ON V.id=B.team_id
                WHERE M.saison_id=? AND M.liga_id=? AND M.spieltyp='Ligaspiel' AND M.berechnet='1'
                GROUP BY B.team_id,V.name,V.bild ORDER BY discipline/games,games DESC,B.team_id LIMIT 1",[$season,$league])[0] ?? null;
            if ($row) $row['stat'] = $row['discipline'].' Disziplinarpunkte in '.$row['games'].' Spielen';
        } elseif ($code === 'liga_neuzugang') {
            $reversed = $query("SHOW COLUMNS FROM transfer LIKE 'reversed_at'") ? 'AND COALESCE(T.reversed_at,0)=0' : '';
            $signed = $query("SELECT T.spieler_id AS player_id,T.buyer_club_id AS team_id,SUM(B.minuten_gespielt) AS minutes,
                SUM(B.tore) AS goals, SUM(COALESCE(B.assists,0)) AS assists,AVG(B.note) AS grade,V.name AS club,V.bild AS crest,
                COALESCE(NULLIF(P.kunstname,''),CONCAT_WS(' ',P.vorname,P.nachname)) AS name,P.picture
                FROM transfer T JOIN spieler P ON P.id=T.spieler_id JOIN verein V ON V.id=T.buyer_club_id
                JOIN season_cycle C ON C.id=? AND T.datum>=C.start_date
                JOIN spiel_berechnung B ON B.spieler_id=T.spieler_id AND B.team_id=T.buyer_club_id
                JOIN spiel M ON M.id=B.spiel_id AND M.datum>=T.datum
                WHERE M.saison_id=? AND M.liga_id=? AND M.spieltyp='Ligaspiel' AND M.berechnet='1' AND B.note>0
                AND B.minuten_gespielt>0 AND T.buyer_club_id<>T.seller_club_id $reversed
                GROUP BY T.id,T.spieler_id,T.buyer_club_id,V.name,V.bild,P.kunstname,P.vorname,P.nachname,P.picture
                HAVING minutes>=450 ORDER BY grade,goals DESC,assists DESC,minutes DESC,T.id LIMIT 1",[$cycle,$season,$league])[0] ?? null;
            return $signed ? $signed+['user_id'=>0] : null;
        } else {
            $row = $query("WITH teams AS (
                SELECT home_verein AS team_id,home_tore gf,gast_tore ga FROM spiel
                WHERE saison_id=? AND liga_id=? AND berechnet='1' AND spieltyp='Ligaspiel'
                UNION ALL SELECT gast_verein,gast_tore,home_tore FROM spiel
                WHERE saison_id=? AND liga_id=? AND berechnet='1' AND spieltyp='Ligaspiel'
            ), standings AS (
                SELECT team_id,ROW_NUMBER() OVER (ORDER BY SUM(IF(gf>ga,3,IF(gf=ga,1,0))) DESC,
                    SUM(gf-ga) DESC,SUM(gf>ga) DESC,SUM(gf=ga) DESC,SUM(gf) DESC,team_id) AS real_rank
                FROM teams WHERE gf IS NOT NULL AND ga IS NOT NULL GROUP BY team_id
            ) SELECT S.team_id,V.name AS club,V.bild AS crest,E.target_rank,S.real_rank
            FROM standings S JOIN rmd_ceremony_expectation E ON E.club_id=S.team_id AND E.cycle_id=? AND E.league_id=?
            JOIN verein V ON V.id=S.team_id WHERE E.target_rank>S.real_rank
            ORDER BY E.target_rank-S.real_rank DESC,S.real_rank,S.team_id LIMIT 1",[$season,$league,$season,$league,$cycle,$league])[0] ?? null;
            if ($row) $row['stat'] = 'Ziel Platz '.$row['target_rank'].' · erreicht Platz '.$row['real_rank'];
        }
        return $row ? $row+['name'=>$row['club'],'user_id'=>0,'player_id'=>0] : null;
    }
}
