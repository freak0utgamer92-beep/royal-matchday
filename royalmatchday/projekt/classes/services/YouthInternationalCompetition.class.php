<?php

require_once __DIR__.'/RmdSpotlightService.class.php';
require_once __DIR__.'/RmdOfficialNotice.class.php';
require_once __DIR__.'/FmtvLeagueDraw.class.php';
require_once __DIR__.'/FmtvKnockoutDraw.class.php';
require_once __DIR__.'/GamePlayerDevelopmentService.class.php';

final class YouthInternationalCompetition
{
    public const NAME = 'UEFA Youth League';
    public const MIN_PLAYERS = 9;
    public const ROUNDS = [0=>'Ligaphase', 1=>'Play-offs', 2=>'Achtelfinale',
        3=>'Viertelfinale', 4=>'Halbfinale', 5=>'Finale'];

    public static function installed(DbConnection $db): bool {
        return class_exists('DatabaseMigrationService') && DatabaseMigrationService::isMigrationApplied($db,'202612100006');
    }

    /** The youth team is represented by its parent club in the existing youth engine. */
    public static function assess(DbConnection $db, array $teamIds, int $seasonStart): array {
        if (!$teamIds) return [];
        $players = [];
        $marks = implode(',',array_fill(0,count($teamIds),'?'));
        foreach (RmdSpotlightService::query($db,"SELECT id,team_id,geburtstag,position,position_main
            FROM youthplayer WHERE team_id IN ($marks) ORDER BY id",array_values($teamIds)) as $row) {
            $players[(int)$row['team_id']][] = $row;
        }
        $cutoff = $seasonStart > 0 ? RmdCompetitionTimes::day($seasonStart)->setTime(0,0) : null;
        $results = [];
        foreach ($teamIds as $team) {
            $squad = $players[$team] ?? [];
            $registered = $unknown = $overAge = [];
            $positions = array_fill_keys(['Torwart','Abwehr','Mittelfeld','Sturm'],0);
            foreach ($squad as $player) {
                $birthday = GamePlayerDevelopmentService::birthday((string)$player['geburtstag']);
                if (!$cutoff || !$birthday || $birthday->format('Y-m-d')>$cutoff->format('Y-m-d')) {
                    $unknown[] = (int)$player['id'];
                    continue;
                }
                $age=YouthPlayersDataService::eligibleYouthAge($player['geburtstag'],$seasonStart);
                if ($age===null) {
                    $overAge[] = (int)$player['id'];
                    continue;
                }
                $registered[] = [(int)$player['id'],$birthday->format('Y-m-d'),$cutoff->format('Y-m-d'),$age];
                $position = self::position($player);
                if (isset($positions[$position])) $positions[$position]++;
            }
            $issues = [];
            if (!$cutoff) $issues[] = 'Saisonbeginn fehlt';
            if (!$squad) {
                $issues[] = 'Jugendkader fehlt';
            } else {
                if ($unknown) $issues[] = count($unknown).' ungeklärte Geburtsdaten';
                if (count($registered) < self::MIN_PLAYERS) $issues[] = count($registered).' von '.self::MIN_PLAYERS.' berechtigten Spielern';
                $missing = array_keys(array_filter($positions,static fn($count)=>$count===0));
                if ($missing) $issues[] = 'Positionen fehlen ('.implode(', ',$missing).')';
            }
            $results[$team] = ['players'=>count($squad),'eligible'=>$registered,'issues'=>$issues,
                'unknown'=>count($unknown),'over_age'=>count($overAge),'goalkeepers'=>$positions['Torwart']];
        }
        return $results;
    }

    public static function position(array $player): string {
        return match ((string)($player['position_main']??'')) {
            'T'=>'Torwart', 'LV','IV','RV'=>'Abwehr',
            'LM','DM','ZM','OM','RM'=>'Mittelfeld', 'LS','MS','RS'=>'Sturm',
            default=>(string)($player['position']??''),
        };
    }

    public static function register(DbConnection $db,int $season,int $start,array $teams): void {
        $checks = self::assess($db,array_column($teams,'team_id'),$start);
        if ($start<1) throw new DomainException('Youth League · Der Saisonbeginn fehlt.');
        RmdSpotlightService::query($db,'DELETE FROM youth_international_roster WHERE season_id=?',[$season]);
        foreach ($checks as $team=>$check) {
            foreach ($check['eligible'] as $player) {
                RmdSpotlightService::query($db,'INSERT INTO youth_international_roster
                    (season_id,team_id,player_id,birthday,checked_on,age_at_start) VALUES (?,?,?,?,?,?)',
                    [$season,$team,...$player]);
            }
        }
    }

    public static function ensureRoster(DbConnection $db,int $season): void {
        if (!self::installed($db)) return;
        $teams=RmdSpotlightService::query($db,"SELECT team_id FROM international_competition_qualification
            WHERE season_id=? AND competition='youth' ORDER BY team_id",[$season]);
        if (!$teams) return;
        if (self::fixtures($db,$season)) return;
        $checked=(int)RmdSpotlightService::query($db,'SELECT COUNT(DISTINCT team_id) n FROM youth_international_roster WHERE season_id=?',[$season])[0]['n'];
        if ($checked===36) return;
        $start=(int)(RmdSpotlightService::query($db,'SELECT C.start_date FROM saison S JOIN season_cycle C ON C.id=S.season_cycle_id WHERE S.id=?',[$season])[0]['start_date']??0);
        if (count($teams)!==36) throw new DomainException('Die gespeicherten Youth-League-Freigaben sind unvollständig.');
        $db->connection->begin_transaction();
        try {
            self::register($db,$season,$start,$teams);
            $db->connection->commit();
        } catch (Throwable $failure) {
            $db->connection->rollback();
            throw $failure;
        }
    }

    public static function start(DbConnection $db,int $season,int $kickoff,int $interval): void {
        if (!self::installed($db)) return;
        if (RmdYouthCompetitionPlan::ready($db)) {
            $seasonName=RmdSpotlightService::query($db,'SELECT name FROM saison WHERE id=?',[$season])[0]['name']??'';
            if (RmdCompetitionTimes::sequence($seasonName)<2) return;
        }
        $teams = RmdSpotlightService::query($db,"SELECT Q.team_id AS id,Q.rank_pos,L.country_code country
            FROM international_competition_qualification Q JOIN liga L ON L.id=Q.league_id
            WHERE Q.season_id=? AND Q.competition='youth' ORDER BY Q.rank_pos,L.country_code,Q.team_id",[$season]);
        if (!$teams) return;
        if (!getConfig('youth_enabled')) throw new DomainException('Der Jugendspielbetrieb muss für die UEFA Youth League aktiviert sein.');
        if (count($teams)!==36) throw new DomainException('Die UEFA Youth League benötigt 36 bestätigte Jugendmannschaften.');
        $pots = array_chunk($teams,6);
        $time=RmdCompetitionTimes::settings($db)['international']['yl'][0];
        $earliest=max($kickoff,getNowAsTimestamp()+3600);
        $kickoff=RmdCompetitionTimes::shift($earliest,0,$time);
        if ($kickoff<getNowAsTimestamp()+3600) $kickoff=RmdCompetitionTimes::shift($earliest,1,$time);
        $calendar=RmdSeasonCalendar::forSeason($db,$season);
        self::schedule($db,$season,0,108,static function() use ($db,$season,$teams,$pots,$kickoff,$interval,$time,$calendar) {
            $fixtures = [];
            $timestamp=$kickoff;
            foreach (FmtvLeagueDraw::plan($pots) as $day=>$pairs) {
                $timestamp=RmdSeasonCalendar::kickoff($calendar,self::NAME,'Ligaphase Spieltag '.($day+1),getNowAsTimestamp())
                    ?:RmdYouthCompetitionPlan::freeMatchDate($db,$season,$timestamp,$time,array_map('intval',array_column($teams,'id')),false);
                foreach ($pairs as [$home,$away]) $fixtures[]=self::fixture($home,$away,$day+1,$timestamp);
                $timestamp=RmdCompetitionTimes::shift($timestamp,max(3,$interval),$time);
            }
            return $fixtures;
        });
    }

    public static function playerIds(DbConnection $db,int $season,int $team): array {
        return array_fill_keys(array_column(RmdSpotlightService::query($db,
            'SELECT player_id FROM youth_international_roster WHERE season_id=? AND team_id=?',[$season,$team]),'player_id'),true);
    }

    public static function mustFinish(DbConnection $db,int $season): bool {
        return self::installed($db)
            && (bool)RmdSpotlightService::query($db,'SELECT player_id FROM youth_international_roster WHERE season_id=? LIMIT 1',[$season])
            && !RmdSpotlightService::query($db,"SELECT id FROM youthmatch WHERE youth_saison_id=? AND international_phase=5
                AND simulated='1' AND international_winner>0",[$season]);
    }

    public static function fixtures(DbConnection $db,int $season): array {
        if (!self::installed($db) || !$season) return [];
        return RmdSpotlightService::query($db,'SELECT M.*,H.name home_name,A.name away_name FROM youthmatch M
            JOIN verein H ON H.id=M.home_team_id JOIN verein A ON A.id=M.guest_team_id
            WHERE M.youth_saison_id=? AND M.international_phase IS NOT NULL
            ORDER BY M.international_phase,M.youth_spieltag,M.matchdate,M.id',[$season]);
    }

    /** Separate youth ranking. The scores are derived from up to five completed Youth League seasons. */
    public static function coefficients(DbConnection $db,int $throughSeason): array {
        $completed=array_column(RmdSpotlightService::query($db,"SELECT youth_saison_id season FROM youthmatch
            WHERE international_phase=5 AND simulated='1' AND international_winner>0 AND youth_saison_id<=?
            ORDER BY youth_saison_id DESC LIMIT 5",[$throughSeason]),'season');
        $scores=[];
        foreach ($completed as $season) {
            $matches=RmdSpotlightService::query($db,"SELECT *
                FROM youthmatch WHERE youth_saison_id=? AND international_phase IS NOT NULL AND simulated='1'",[(int)$season]);
            $rounds=[];
            foreach ($matches as $match) {
                $winner=(int)$match['international_winner'];
                $phase=(int)$match['international_phase'];
                foreach ([(int)$match['home_team_id'],(int)$match['guest_team_id']] as $club) {
                    $rounds[$club]=max($rounds[$club]??0,$phase);
                    $scores[$club]=($scores[$club]??0)+(($match['rmd_forfeit']??null)==='both'?0:($winner===0?1:($winner===$club?2:0)));
                }
                if ($phase===5) $scores[$winner]+=3;
            }
            foreach ($rounds as $club=>$round) $scores[$club]+=$round;
        }
        if (!$scores) return [];
        arsort($scores,SORT_NUMERIC);
        $ids=array_keys($scores);
        $names=array_column(RmdSpotlightService::query($db,'SELECT id,name FROM verein WHERE id IN ('
            .implode(',',array_fill(0,count($ids),'?')).')',$ids),'name','id');
        $rows=[];
        foreach ($scores as $club=>$points) $rows[]=[$names[$club]??('#'.$club),$points];
        return $rows;
    }

    public static function overview(DbConnection $db,int $season): array {
        $fixtures=self::fixtures($db,$season);
        $league=[];
        $names=[];
        $completed=0;
        foreach ($fixtures as &$match) {
            $phase=(int)$match['international_phase'];
            $names[(int)$match['home_team_id']]=$match['home_name'];
            $names[(int)$match['guest_team_id']]=$match['away_name'];
            if ($phase===0) $league[]=$match;
            $match['round']=$phase===0?'Spieltag '.$match['youth_spieltag']:self::ROUNDS[$phase];
            $played=(int)$match['simulated']===1;
            $completed+=(int)$played;
            $match['result']=$played?$match['home_goals'].':'.$match['guest_goals']:'Offen';
            if (($match['rmd_forfeit']??null)==='both') {
                $match['result'].=' · Beidseitige Nichtantretung';
            } elseif (!empty($match['rmd_forfeit'])) {
                $match['result'].=' · Administrativ gewertet';
            } elseif ($match['international_decision']==='penalties') {
                $match['result'].=' ('.$match['international_home_penalties'].':'.$match['international_away_penalties'].' i. E.)';
            }
        }
        unset($match);
        $table=array_map(static fn($row)=>$row+['name'=>$names[$row['team']]],self::table($league));
        $roster=RmdSpotlightService::query($db,'SELECT COUNT(DISTINCT team_id) AS teams,COUNT(*) AS players
            FROM youth_international_roster WHERE season_id=?',[$season])[0];
        $titles=RmdSpotlightService::query($db,"SELECT M.id match_id,S.name season_name,V.name winner_name FROM youthmatch M
            JOIN saison S ON S.id=M.youth_saison_id JOIN verein V ON V.id=M.international_winner
            WHERE M.international_phase=5 AND M.simulated='1' ORDER BY S.id DESC",[]);
        $stats=[];
        $schema=new CompetitionCenterData($db);
        if ($schema->has('youthmatch_player','minutes_played')) {
            $stats=RmdSpotlightService::query($db,"SELECT P.player_id,MAX(P.name) name,COUNT(DISTINCT M.id) games,
                SUM(P.minutes_played) minutes,SUM(P.goals) goals,SUM(P.assists) assists,ROUND(AVG(P.grade),2) grade,
                SUM(P.card_yellow) yellow,SUM(P.card_red) red,
                SUM(CASE WHEN P.position_main='T' AND P.minutes_played>=60 AND
                    (CASE WHEN P.team_id=M.home_team_id THEN M.guest_goals ELSE M.home_goals END)=0 THEN 1 ELSE 0 END) clean_sheets
                FROM youthmatch M JOIN youthmatch_player P ON P.match_id=M.id
                WHERE M.youth_saison_id=? AND M.international_phase IS NOT NULL AND M.simulated='1' AND P.minutes_played>0
                GROUP BY P.player_id ORDER BY goals DESC,assists DESC,minutes DESC,P.player_id",[$season]);
        }
        $budget=RmdSpotlightService::query($db,'SELECT available,spent FROM competition_youth_budget WHERE season_id=?',[$season])[0]??null;
        $coachGrants=RmdSpotlightService::query($db,'SELECT SUM(cash_amount) cash,SUM(restricted_amount) restricted,
            SUM(remaining_amount) available FROM competition_youth_grant WHERE season_id=?',[$season])[0];
        return ['fixtures'=>$fixtures,'table'=>$table,'completed'=>$completed,'titles'=>$titles,'stats'=>$stats,
            'coefficients'=>self::coefficients($db,$season),'budget'=>$budget,'grants'=>$coachGrants,
            'approved_teams'=>(int)$roster['teams'],'approved_players'=>(int)$roster['players']];
    }

    public static function advance(DbConnection $db): void {
        if (!self::installed($db)) return;
        $seasons=RmdSpotlightService::query($db,"SELECT DISTINCT S.id, C.status, C.start_date FROM youth_international_roster R
            JOIN saison S ON S.id=R.season_id JOIN season_cycle C ON C.id=S.season_cycle_id
            WHERE S.beendet='0' ORDER BY S.id");
        foreach ($seasons as $row) {
            $season=(int)$row['id'];
            $first=RmdSpotlightService::query($db,'SELECT id FROM youthmatch WHERE youth_saison_id=? AND international_phase=0 LIMIT 1',[$season]);
            if ($first) {
                self::advanceSeason($db,$season);
            } elseif ($row['status']==='active') {
                // Recover a season prepared before Youth League moved out of fmTV.
                $legacy=(new CompetitionCenterData($db))->has('fmtv_show') ? RmdSpotlightService::query($db,"SELECT kickoff FROM fmtv_show WHERE season_id=? AND competition=?
                    AND round_name='Ligaphase' ORDER BY id DESC LIMIT 1",[$season,self::NAME]) : [];
                $kickoff=(int)($legacy[0]['kickoff']??0) ?: (int)$row['start_date']+86400;
                self::start($db,$season,$kickoff,(int)getConfig('intcomp_matchday_interval_days',3));
            }
        }
    }

    public static function decideDoubleForfeit(DbConnection $db,int $match,int $winner): void {
        if ($match<1 || $winner<1) throw new DomainException('Bitte eine Mannschaft für das Weiterkommen auswählen.');
        RmdSpotlightService::query($db,"UPDATE youthmatch SET international_winner=?,international_last_error=NULL
            WHERE id=? AND international_phase>0 AND simulated='1' AND rmd_forfeit='both'
              AND COALESCE(international_winner,0)=0 AND ? IN (home_team_id,guest_team_id)",[$winner,$match,$winner],$affected);
        if ($affected!==1) throw new DomainException('Diese offene Entscheidung ist nicht verfügbar.');
    }

    private static function advanceSeason(DbConnection $db,int $season): void {
        $matches=RmdSpotlightService::query($db,'SELECT * FROM youthmatch WHERE youth_saison_id=?
            AND international_phase IS NOT NULL ORDER BY international_phase,youth_spieltag,id',[$season]);
        if (!$matches) return;
        $phases=[];
        foreach ($matches as $match) $phases[(int)$match['international_phase']][]=$match;
        $phase=max(array_keys($phases));
        $current=$phases[$phase];
        if (count($current)!==[108,8,8,4,2,1][$phase]) throw new DomainException('Die aktuelle Youth-League-Runde ist unvollständig.');
        foreach ($current as $match) if ((int)$match['simulated']!==1) return;
        if ($phase===5) return;
        $standings=array_column(self::table($phases[0]),'team');
        if (count($standings)!==36) throw new DomainException('Die Youth-League-Ligatabelle ist unvollständig.');
        $next=$phase+1;
        $winners=array_map('intval',array_column($current,'international_winner'));
        if ($phase > 0 && (count(array_filter($winners))!==count($current) || count(array_unique($winners))!==count($current))) {
            foreach ($current as $match) {
                if (($match['rmd_forfeit']??null)==='both' && !(int)$match['international_winner']) return;
            }
            throw new DomainException('Die Youth League benötigt eindeutige Gewinner für die nächste Runde.');
        }
        $expected=[1=>8,2=>8,3=>4,4=>2,5=>1][$next];
        $time=RmdCompetitionTimes::settings($db)['international']['yl'][0];
        $earliest=max(RmdCompetitionTimes::shift((int)max(array_column($current,'matchdate')),3,$time),getNowAsTimestamp()+3600);
        $kickoff=RmdCompetitionTimes::shift($earliest,0,$time);
        if ($kickoff<$earliest) $kickoff=RmdCompetitionTimes::shift($earliest,1,$time);
        $slot=RmdSeasonCalendar::kickoff(RmdSeasonCalendar::forSeason($db,$season),self::NAME,
            [1=>'Play-offs',2=>'Achtelfinale',3=>'Viertelfinale',4=>'Halbfinale',5=>'Finale'][$next],getNowAsTimestamp());
        self::schedule($db,$season,$next,$expected,static function() use ($db,$season,$standings,$winners,$kickoff,$next,$time,$slot) {
            $pairs=match ($next) {
                1=>FmtvKnockoutDraw::playoffs($standings),
                2=>FmtvKnockoutDraw::roundOfSixteen($standings,$winners),
                default=>FmtvKnockoutDraw::bracket($winners),
            };
            $kickoff=$slot?:RmdYouthCompetitionPlan::freeMatchDate($db,$season,$kickoff,$time,array_merge(...$pairs),false);
            return array_map(static fn($pair)=>self::fixture($pair[0],$pair[1],6+$next,$kickoff),$pairs);
        });
    }

    /** Points, goal difference and goals scored with a stable club-ID tiebreaker. */
    public static function table(array $fixtures): array {
        $rows=[];
        foreach ($fixtures as $match) {
            $home=(int)$match['home_team_id'];
            $away=(int)$match['guest_team_id'];
            foreach ([$home,$away] as $team) $rows[$team] ??= ['team'=>$team,'played'=>0,'w'=>0,'d'=>0,'l'=>0,'gf'=>0,'ga'=>0,'points'=>0,
                'home'=>['w'=>0,'d'=>0,'l'=>0],'away'=>['w'=>0,'d'=>0,'l'=>0]];
            if ((int)$match['simulated']!==1) continue;
            if (($match['rmd_forfeit']??null)==='both') {
                foreach ([$home,$away] as $team) {
                    $rows[$team]['played']++;
                    $rows[$team]['double_forfeits']=1+($rows[$team]['double_forfeits']??0);
                }
                continue;
            }
            $a=(int)$match['home_goals']; $b=(int)$match['guest_goals'];
            foreach ([[$home,$a,$b,'home'],[$away,$b,$a,'away']] as [$team,$gf,$ga,$venue]) {
                $rows[$team]['played']++;
                $rows[$team]['gf']+=$gf;
                $rows[$team]['ga']+=$ga;
                $result=$gf>$ga?'w':($gf===$ga?'d':'l');
                $rows[$team][$result]++;
                $rows[$team][$venue][$result]++;
                $rows[$team]['points']+=$gf>$ga?3:(int)($gf===$ga);
            }
        }
        usort($rows,static fn($a,$b)=>[$b['points'],$b['gf']-$b['ga'],$b['gf'],$a['team']]
            <=> [$a['points'],$a['gf']-$a['ga'],$a['gf'],$b['team']]);
        return $rows;
    }

    private static function fixture(int $home,int $away,int $day,int $time): array {
        return ['home_team_id'=>$home,'guest_team_id'=>$away,'youth_spieltag'=>$day,'matchdate'=>$time];
    }

    private static function schedule(DbConnection $db,int $season,int $phase,int $expected,callable $build): void {
        $query=static fn($sql,$args=[])=>RmdSpotlightService::query($db,$sql,$args);
        $db->connection->begin_transaction();
        try {
            // Scheduler and match job may both reach the same round. Serialize by season.
            if (!$query('SELECT id FROM saison WHERE id=? FOR UPDATE',[$season])) throw new DomainException('Youth-League-Saison fehlt.');
            $count=(int)$query('SELECT COUNT(*) n FROM youthmatch WHERE youth_saison_id=? AND international_phase=?',[$season,$phase])[0]['n'];
            if ($count===0) {
                $fixtures=$build();
                if (count($fixtures)!==$expected) throw new DomainException('Die Youth-League-Auslosung ist unvollständig.');
                foreach ($fixtures as $fixture) {
                    $db->queryInsert($fixture+['simulated'=>'0','youth_league_match'=>0,
                        'youth_saison_id'=>$season,'international_phase'=>$phase],'youthmatch');
                }
                $title=self::NAME.' · '.self::ROUNDS[$phase];
                foreach ($query('SELECT DISTINCT V.user_id FROM youthmatch M JOIN verein V ON V.id IN (M.home_team_id,M.guest_team_id)
                    WHERE M.youth_saison_id=? AND M.international_phase=? AND COALESCE(V.user_id,0)>0',[$season,$phase]) as $manager) {
                    RmdOfficialNotice::send($db,(int)$manager['user_id'],'bell',$title,
                        'Die Partien stehen im Spielplan der UEFA Youth League.','youth-international','season_id='.$season);
                }
            } elseif ($count!==$expected) {
                throw new DomainException('Die gespeicherte Youth-League-Runde ist unvollständig.');
            }
            $db->connection->commit();
        } catch (Throwable $failure) {
            $db->connection->rollback();
            throw $failure;
        }
    }

}

