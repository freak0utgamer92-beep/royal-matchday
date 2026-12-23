<?php

require_once __DIR__.'/RmdAwardCeremony.class.php';
require_once __DIR__.'/SeasonSchedulerService.class.php';
require_once __DIR__.'/RmdAwardPortal.class.php';

final class RmdCeremonyViews {
    public static function profile(DbConnection $db,string $type,int $id): array {
        if (!self::profileReady($db,$id)) return [];
        $column = $type === 'manager' ? 'user_id' : 'team_id';
        $query = static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $rows = $query("SELECT A.code AS award_code,A.label,A.results,C.id AS ceremony,S.name AS season
            FROM rmd_ceremony C JOIN rmd_ceremony_award A ON A.ceremony_id=C.id AND A.released_at>0
            JOIN season_cycle S ON S.id=C.cycle_id WHERE EXISTS (SELECT 1 FROM hall_of_fame_award_entry E
                WHERE E.season_id=C.season_id AND E.league_id=C.league_id AND CONVERT(E.award_code USING utf8mb4) COLLATE utf8mb4_unicode_ci=A.code COLLATE utf8mb4_unicode_ci AND E.$column=?)
            ORDER BY A.released_at DESC LIMIT 20",[$id]);
        $awards = [];
        foreach ($rows as $item) {
            $winner = RmdAwardCeremony::decode($item['results'])['winner'] ?? null;
            $awards[] = ['title'=>$item['label'],'season'=>$item['season'],'club'=>$winner['club'] ?? '',
                'name'=>$winner['name'] ?? '','args'=>'section=detail&ceremony='.$item['ceremony'].'&award='.$item['award_code'],'page'=>'halloffame','code'=>$item['award_code']];
        }
        if ($type === 'manager' && RmdAwardResults::ready($db)) {
            foreach ($query("SELECT A.id,A.title,A.category,S.name AS season,C.name_snapshot,C.details_snapshot
                FROM rmd_award_result R JOIN rmd_award_candidate C ON C.id=R.candidate_id JOIN rmd_award_ballot A ON A.id=R.ballot_id
                JOIN season_cycle S ON S.id=A.season_id WHERE R.winner=1 AND C.owner_id=? AND A.released=1
                AND A.category IN ('coach_season','coach_month') AND A.publish_at<=?
                ORDER BY A.publish_at DESC LIMIT 20",[$id,time()]) as $item) {
                if (!RmdAwardGala::revealed($db,$item,time())) continue;
                $awards[] = ['title'=>$item['title'],'season'=>$item['season'],'club'=>$item['details_snapshot'],
                    'name'=>'','args'=>'id='.$item['id'],'page'=>'awards-center'];
            }
        }
        if ($type==='club' && RmdAwardRatings::ready($db)) {
            foreach ($query("SELECT A.id,A.title,S.name AS season,X.candidates,H.final_json
                FROM rmd_award_ranked_setup X JOIN rmd_award_ballot A ON A.id=X.ballot_id
                JOIN rmd_award_hybrid H ON H.ballot_id=X.ballot_id JOIN season_cycle S ON S.id=A.season_id
                WHERE X.published_at>0 AND JSON_CONTAINS(X.candidates,JSON_OBJECT('team_id',CAST(? AS UNSIGNED)))
                ORDER BY X.published_at DESC LIMIT 20",[$id]) as $item) {
                $final=RmdAwardCeremony::decode($item['final_json']);
                $winner=array_column(RmdAwardCeremony::decode($item['candidates']),null,'id')[$final['winner']]??null;
                if (!$winner || (int)$winner['team_id']!==$id) continue;
                $awards[]=['title'=>$item['title'],'season'=>$item['season'],'club'=>$winner['club'],
                    'name'=>$winner['name'],'args'=>'id='.$item['id'].'&tab=winners','page'=>'awards-center'];
            }
        }
        return $awards;
    }

    public static function playerPlacements(DbConnection $db,int $player): array {
        if (!self::profileReady($db,$player)) return [];
        $rows = RmdCommunityAwards::query($db,"SELECT C.id,C.title,A.code,A.label,A.results,S.name AS season
            FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id
            JOIN season_cycle S ON S.id=C.cycle_id WHERE A.released_at BETWEEN 1 AND ?
            AND (JSON_CONTAINS(A.results,JSON_OBJECT('player_id',CAST(? AS UNSIGNED)),'$.ranking')
                OR JSON_CONTAINS(A.results,JSON_OBJECT('player_id',CAST(? AS UNSIGNED)),'$.nominees')
                OR A.code IN ('liga_elf_v2','weltelf_v2') AND EXISTS (
                    SELECT 1 FROM JSON_TABLE(A.results,'$.lineup[*][*]' COLUMNS(player_id INT PATH '$.player.player_id')) P
                    WHERE P.player_id=?))
            ORDER BY A.released_at DESC LIMIT 25",[time(),$player,$player,$player]);
        $awards=[];
        foreach ($rows as $item) {
            $result=RmdAwardCeremony::decode($item['results']);
            $placement=array_search($player,array_map('intval',array_column($result['ranking']??[],'player_id')),true);
            $won=(int)($result['winner']['player_id']??0)===$player
                || in_array($player,array_map('intval',array_column($result['shared_winners']??[],'player_id')),true);
            $person=$placement!==false?$result['ranking'][$placement]:null;
            $state=$won?'Gewonnen':($placement!==false && !empty($result['winner'])?'Platz '.($placement+1):'Nominiert');
            if (!$person) {
                foreach ($result['lineup']??[] as $line) {
                    foreach ($line as $slot) {
                        if ((int)($slot['player']['player_id']??0)!==$player) continue;
                        $person=$slot['player'];
                        $state='Startelf · '.$slot['position'];
                        break 2;
                    }
                }
            }
            if (!$person) {
                $person=array_column($result['nominees']??[],null,'player_id')[$player]??null;
            }
            if (!$person) continue;
            $awards[]=['title'=>$item['label'],'season'=>$item['season'],'club'=>$person['club']??'',
                'name'=>$state,'code'=>$item['code'],
                'page'=>'halloffame','args'=>'section=detail&ceremony='.$item['id'].'&award='.$item['code'].'#award-ergebnis'];
        }
        if (RmdAwardRatings::ready($db)) {
            $ranked=RmdCommunityAwards::query($db,"SELECT A.id,A.title,X.candidates,H.final_json,S.name AS season
                FROM rmd_award_ranked_setup X JOIN rmd_award_ballot A ON A.id=X.ballot_id
                JOIN rmd_award_hybrid H ON H.ballot_id=X.ballot_id JOIN season_cycle S ON S.id=A.season_id
                WHERE X.published_at>0 AND JSON_CONTAINS(X.candidates,JSON_OBJECT('player_id',CAST(? AS UNSIGNED)))
                ORDER BY X.published_at DESC LIMIT 25",[$player]);
            foreach ($ranked as $item) {
                $candidates=array_column(RmdAwardCeremony::decode($item['candidates']),null,'id');
                $final=RmdAwardCeremony::decode($item['final_json']);
                foreach ($final['scores'] as $index=>$score) {
                    $candidate=$candidates[$score['id']];
                    if ((int)$candidate['player_id']!==$player) continue;
                    $awards[]=['title'=>$item['title'],'season'=>$item['season'],'club'=>$candidate['club'],
                        'name'=>$final['winner']===$score['id']?'Gewonnen':'Platz '.($index+1),
                        'page'=>'awards-center','args'=>'id='.$item['id'].'&tab=winners'];
                    break;
                }
            }
        }
        return $awards;
    }

    private static function profileReady(DbConnection $db,int $id): bool {
        return $id > 0 && RmdAwardCeremony::ready($db)
            && (bool)RmdCommunityAwards::query($db,"SHOW TABLES LIKE 'hall_of_fame_award_entry'");
    }

    private static function leagueProgramme(DbConnection $db,array $events,int $now,bool $jury): array {
        if (!$events || !RmdAwardResults::ready($db)) return [];
        $entries=[];
        foreach ($events as $event) {
            if ($event['scope']!=='league') continue;
            $entries[$event['season_id'].':'.$event['league_id']]=(int)$event['id'];
        }
        if (!$entries) return [];
        $rows=RmdCommunityAwards::query($db,"SELECT A.*,X.settled_at,
            (SELECT COUNT(*) FROM rmd_award_candidate N WHERE N.ballot_id=A.id) AS nominees
            FROM rmd_award_ballot A JOIN rmd_award_closed X ON X.ballot_id=A.id
            WHERE A.released=1 AND A.ends_at<=? AND A.publish_at<=?
            ORDER BY X.settled_at DESC,A.id DESC",[$now,$now]);
        $awards=[];
        foreach ($rows as $ballot) {
            $event=$entries[$ballot['season_id'].':'.$ballot['league_id']]??0;
            if (!$event || isset($awards[$event][$ballot['category']]) || !RmdAwardGala::revealed($db,$ballot,$now)) continue;
            $hybrid=RmdHybridAwards::snapshot($db,(int)$ballot['id']);
            if ($hybrid && !$hybrid['final']) continue;
            $papers=RmdRatedLeagueVoting::publishedBallots($db,$ballot,$hybrid,$now);
            if ($jury && !$papers) continue;
            $awards[$event][$ballot['category']]=['code'=>$ballot['category'],'label'=>$ballot['title'],'mode'=>'league_vote',
                'released_at'=>max((int)$ballot['settled_at'],(int)$ballot['publish_at']),
                'ballot_id'=>(int)$ballot['id'],'nominee_count'=>(int)$ballot['nominees'],'paper_count'=>count($papers),
                'ballot'=>$ballot,'hybrid'=>$hybrid,'papers'=>$papers];
        }
        return $awards;
    }

    private static function leagueDetail(DbConnection $db,array $award,string $icon): array {
        $ballot=$award['ballot'];
        $hybrid=$award['hybrid'];
        $papers=$award['papers'];
        $rows=RmdCommunityAwards::query($db,'SELECT C.*,R.votes,R.winner FROM rmd_award_candidate C
            JOIN rmd_award_result R ON R.ballot_id=C.ballot_id AND R.candidate_id=C.id
            WHERE C.ballot_id=? ORDER BY R.votes DESC,C.id',[(int)$ballot['id']]);
        $people=array_column($hybrid['rules']['ranked_candidates']??[],null,'id');
        $people=array_column(RmdAwardPortal::portraits($db,['ranking'=>array_values($people)])['ranking'],null,'id');
        $scores=array_column($hybrid['final']['scores']??[],null,'id');
        $order=array_flip(array_keys($scores));
        if ($order) usort($rows,static fn($a,$b)=>($order[$a['id']]??PHP_INT_MAX)<=>($order[$b['id']]??PHP_INT_MAX));
        foreach ($rows as &$row) {
            $row['name_snapshot']=RmdCommunityAwards::displayName($ballot,$row);
            $row['score']=$scores[$row['id']]??null;
            $row['logo_url']=RmdAwardBallotPresentation::image('club',(string)$row['club_logo']);
            $row=RmdAwardBallotPresentation::candidate($row,$people[$row['id']]??[],$ballot['category']);
        }
        unset($row);
        $ranked=($hybrid['final']['method']??'')==='ranked';
        $ranking=RmdAwardBallotPresentation::ranking($rows,$ranked);
        foreach ($ranking as $index=>&$person) {
            $person['id']=(int)$rows[$index]['id'];
            if (!$ranked) {
                $score=$scores[$person['id']]??[];
                $person['vote_count']=isset($score['manager_votes'],$score['jury_votes'])
                    ? (int)$score['manager_votes']+(int)$score['jury_votes'] : (int)$rows[$index]['votes'];
                if (isset($score['total']) && ($hybrid['final']['method']??'')!=='sport') {
                    $person['value']=number_format((float)$score['total'],2,',','.').' %';
                }
            }
        }
        unset($person);
        $winner=null;
        foreach ($rows as $index=>$row) if ($row['winner']) { $winner=$ranking[$index]; break; }
        $summary=RmdAwardPortal::result([], $papers,true);
        $summary['ranking']=$ranking;
        $summary['points']=$ranked ? (int)$hybrid['final']['points_total'] : 0;
        $summary['max_points']=$ranked ? (int)$hybrid['final']['max_points'] : 0;
        $summary['single_vote']=!empty($hybrid) && empty($hybrid['rules']['ranked']);
        $summary['published_points']=array_sum(array_column($summary['points_by_rank'],'points'));
        return ['code'=>$award['code'],'label'=>$award['label'],'mode'=>'league_vote','icon'=>$icon,
            'result'=>['winner'=>$winner],'summary'=>$summary,'leagueBallotId'=>$award['ballot_id']];
    }

    public static function payload(DbConnection $db,int $id,string $code,array $context=[],string $view=""): array {
        if (!RmdAwardCeremony::ready($db)) return [];
        $q = static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $events = $q("SELECT C.id,C.title,C.scope,C.league_id,C.show_id,C.scheduled_at,C.cycle_id AS season_id,S.name AS season,L.name AS league,L.land AS country,
            (SELECT COUNT(*) FROM rmd_ceremony_award A WHERE A.ceremony_id=C.id) AS award_count,
            (SELECT COUNT(*) FROM rmd_ceremony_award A WHERE A.ceremony_id=C.id AND A.released_at BETWEEN 1 AND ?) AS revealed_count FROM rmd_ceremony C
            JOIN season_cycle S ON S.id=C.cycle_id LEFT JOIN liga L ON L.id=C.league_id
            WHERE (?=1 OR C.scope<>'ecl' OR EXISTS (
                SELECT 1 FROM rmd_ceremony_award A WHERE A.ceremony_id=C.id AND A.released_at>0))
            ORDER BY C.cycle_id DESC,C.scheduled_at DESC,C.id DESC",[time(),(int)SeasonSchedulerService::conferenceLeagueEnabled($db)]);
        if ($events && FmtvService::ready($db)) {
            $statuses = $q("SELECT C.id,F.status,F.replay,GREATEST(0,F.ends_at-F.airing_at) AS duration FROM rmd_ceremony C JOIN fmtv_show F ON F.id=C.show_id");
            $statuses = array_column($statuses,null,'id');
            foreach ($events as &$event) {
                $event['broadcast_status']=$statuses[$event['id']]['status']??'';
                $event['duration']=(int)($statuses[$event['id']]['duration']??0);
                $event['replay']=(bool)($statuses[$event['id']]['replay']??false);
            }
            unset($event);
        }
        if (in_array($view,['results','jury','detail'],true) && RmdAwardResults::ready($db)) {
            $archived=$q("SELECT -CAST(MIN(A.id) AS SIGNED) AS id,CONCAT(L.name,' Awards') AS title,'league' AS scope,
                A.league_id,0 AS show_id,MAX(A.publish_at) AS scheduled_at,A.season_id,S.name AS season,L.name AS league,L.land AS country,
                COUNT(*) AS award_count,COUNT(*) AS revealed_count,'finished' AS broadcast_status
                FROM rmd_award_ballot A JOIN rmd_award_closed X ON X.ballot_id=A.id
                JOIN season_cycle S ON S.id=A.season_id JOIN liga L ON L.id=A.league_id
                WHERE A.released=1 AND A.league_id>0 AND A.publish_at<=? AND A.ends_at<=?
                AND NOT EXISTS (SELECT 1 FROM rmd_ceremony C WHERE C.cycle_id=A.season_id AND C.league_id=A.league_id AND C.scope='league')
                GROUP BY A.league_id,A.season_id,S.name,L.name,L.land ORDER BY MAX(A.publish_at) DESC",[time(),time()]);
            $events=array_merge($events,$archived);
        }
        $events = array_map([RmdAwardPortal::class,'event'],$events);
        $upcoming = array_values(array_filter($events,static fn($event)=>($event['broadcast_status'] ?? '')==='live'
            || ((int)$event['scheduled_at']>time() && ($event['broadcast_status'] ?? '')!=='cancelled')));
        usort($upcoming,static fn($a,$b)=>[($b['broadcast_status'] ?? '')==='live',-(int)$b['scheduled_at']]
            <=> [($a['broadcast_status'] ?? '')==='live',-(int)$a['scheduled_at']]);
        $now=time();
        $jury=$view==='jury';
        $eligible=array_values(array_filter($events,static function($event)use($context) {
            foreach ($context as $field=>$value) if ((string)($event[$field]??'')!==(string)$value) return false;
            return true;
        }));
        $targetEvents=$id ? array_values(array_filter($eligible,static fn($event)=>(int)$event['id']===$id)) : $eligible;
        $leagueAwards=in_array($view,['results','jury','detail'],true) ? self::leagueProgramme($db,$targetEvents,$now,$jury) : [];
        $eligibleIds=array_fill_keys(array_column($eligible,'id'),true);
        $publicAwards=[];
        if (in_array($view,['results','jury'],true) && (!$id || $code==='')) {
            $juryCondition=$jury ? 'AND EXISTS (SELECT 1 FROM rmd_ceremony_ballot B WHERE B.ceremony_id=A.ceremony_id AND B.code=A.code)' : '';
            $publicAwards=$q("SELECT A.ceremony_id,A.code,A.released_at,A.sort_order
                FROM rmd_ceremony_award A WHERE A.released_at BETWEEN 1 AND ? $juryCondition
                AND (JSON_TYPE(JSON_EXTRACT(A.results,'$.winner'))='OBJECT' OR JSON_LENGTH(JSON_EXTRACT(A.results,'$.ranking'))>0
                    OR JSON_LENGTH(JSON_EXTRACT(A.results,'$.lineup'))>0)
                ORDER BY A.released_at DESC,A.ceremony_id DESC,A.sort_order",[$now]);
            foreach ($leagueAwards as $eventId=>$awardsByCode) foreach ($awardsByCode as $award) {
                $publicAwards[]=['ceremony_id'=>$eventId,'code'=>$award['code'],'released_at'=>$award['released_at'],'sort_order'=>0];
            }
            usort($publicAwards,static fn($a,$b)=>[$b['released_at'],$b['ceremony_id'],$a['sort_order']]
                <=>[$a['released_at'],$a['ceremony_id'],$b['sort_order']]);
            foreach ($publicAwards as $edition) {
                if (!isset($eligibleIds[$edition['ceremony_id']]) || ($id && $id!=(int)$edition['ceremony_id'])
                    || ($code!=='' && $code!==$edition['code'])) continue;
                $id=(int)$edition['ceremony_id'];
                $code=$edition['code'];
                break;
            }
        }
        $selected=$id ? (array_column($eligible,null,'id')[$id]??null)
            : (array_values(array_filter($upcoming,static fn($event)=>isset($eligibleIds[$event['id']])))[0]??$eligible[0]??null);
        $next = $upcoming[0] ?? null;
        if ($next) $next['hours_left'] = (int)ceil(max(0,(int)$next['scheduled_at']-time())/3600);
        $awards = [];
        $ballots = [];
        $details = null;
        if ($selected) {
            $id = (int)$selected['id'];
            $art=FmtvAwardArtwork::forScope($db,$selected['scope'],(int)$selected['league_id'],true);
            $awards = $q("SELECT A.code,A.label,A.mode,A.released_at,
                JSON_LENGTH(JSON_EXTRACT(A.results,'$.nominees')) AS nominee_count,
                IF(A.released_at BETWEEN 1 AND ? AND JSON_TYPE(JSON_EXTRACT(A.results,'$.winner'))='OBJECT',JSON_EXTRACT(A.results,'$.winner'),NULL) AS winner,
                (SELECT COUNT(*) FROM rmd_ceremony_ballot B WHERE B.ceremony_id=A.ceremony_id AND B.code=A.code) AS paper_count
                FROM rmd_ceremony_award A WHERE A.ceremony_id=? ORDER BY A.sort_order",[$now,$id]);
            $league=$leagueAwards[$id]??[];
            foreach ($awards as &$item) {
                $item['winner']=$item['winner'] ? RmdAwardPortal::person(RmdAwardPortal::portraits($db,['winner'=>RmdAwardCeremony::decode($item['winner'])])['winner']) : null;
                if ((int)$item['released_at']<=0 || (int)$item['released_at']>$now) $item['paper_count']=0;
            }
            unset($item);
            $leagueDetails=[];
            foreach ($league as $leagueCode=>$row) {
                $leagueDetails[$leagueCode]=self::leagueDetail($db,$row,isset($art[$leagueCode]) ? rtrim(getConfig('context_root'),'/').'/'.$art[$leagueCode] : '');
                $league[$leagueCode]=array_diff_key($row,array_flip(['ballot','hybrid','papers']))
                    +['winner'=>$leagueDetails[$leagueCode]['result']['winner']];
            }
            $awards=array_values(array_replace(array_column($awards,null,'code'),$league));
            foreach ($awards as &$item) $item['trophy']=$art[$item['code']]??'';
            unset($item);
            if ($jury) $awards=array_values(array_filter($awards,static fn($item)=>(int)$item['paper_count']>0));
            if (isset($leagueDetails[$code])) {
                $details=$leagueDetails[$code];
                $ballots=$leagueAwards[$id][$code]['papers'];
            }
            if (!$details && $code !== '' && (!$jury || isset(array_column($awards,null,'code')[$code]))) {
                $detail = $q('SELECT label,mode,results FROM rmd_ceremony_award WHERE ceremony_id=? AND code=? AND released_at BETWEEN 1 AND ?',[$id,$code,time()])[0] ?? null;
                if ($detail) {
                    $details = ['code'=>$code,'label'=>$detail['label'],'mode'=>$detail['mode'],'result'=>RmdAwardCeremony::decode($detail['results']),
                        'icon'=>isset($art[$code]) ? rtrim(getConfig('context_root'),'/').'/'.$art[$code] : HallOfFameService::resolveAwardIconWebPathWithContext($db,$code,
                            $selected['scope']==='league' ? 'league' : ($selected['scope']==='global' ? 'global' : 'international'),
                            $selected['scope']==='league' ? (string)$selected['league_id']
                                : ($selected['scope']==='global' ? '' : $selected['scope']))];
                    foreach ($q('SELECT profile,choices FROM rmd_ceremony_ballot WHERE ceremony_id=? AND code=? ORDER BY journalist_id',[$id,$code]) as $ballot) {
                        $profile=array_intersect_key(RmdAwardCeremony::decode($ballot['profile']),array_flip(['id','name','newsroom','country','specialization','picture']));
                        $profile['flag_symbol']=RmdAwardPortal::flag((string)($profile['country']??''));
                        $ballots[] = ['profile'=>$profile,'choices'=>RmdAwardCeremony::decode($ballot['choices'])];
                    }
                }
            }
        }
        $history=[];
        if ($details) {
            $details['result']=RmdAwardPortal::lineupPeople(RmdAwardPortal::portraits($db,$details['result']),$db);
            $details['summary']??=RmdAwardPortal::result($details['result'],$ballots,$details['mode']==='jury');
            $details['lineupStats']=RmdAwardPortal::lineupStats($details['result']);
            $history=$q("SELECT C.id AS ceremony,S.name AS season,JSON_UNQUOTE(JSON_EXTRACT(A.results,'$.winner.name')) AS name,
                JSON_UNQUOTE(JSON_EXTRACT(A.results,'$.winner.club')) AS club
                FROM rmd_ceremony_award A JOIN rmd_ceremony C ON C.id=A.ceremony_id JOIN season_cycle S ON S.id=C.cycle_id
                WHERE A.code=? AND C.scope=? AND C.league_id=? AND C.id<>? AND A.released_at BETWEEN 1 AND ?
                AND JSON_TYPE(JSON_EXTRACT(A.results,'$.winner'))='OBJECT' ORDER BY C.cycle_id DESC LIMIT 20",
                [$code,$selected['scope'],(int)$selected['league_id'],$id,time()]);
        }
        $eventFilters=RmdAwardPortal::eventFilters($events);
        $forecast = self::forecast($db);
        return compact('events','selected','awards','details','ballots','forecast','next','history','eventFilters');
    }

    public static function forecast(DbConnection $db,bool $activeOnly=false): ?array {
        if (!RmdAwardCeremony::ready($db)) return null;
        $cycle = $activeOnly
            ? "SELECT MAX(S.id) FROM season_cycle S WHERE S.status='active'
                AND NOT EXISTS (SELECT 1 FROM rmd_ceremony A WHERE A.cycle_id=S.id AND A.scope='global')"
            : 'SELECT MAX(cycle_id) FROM rmd_award_forecast';
        $forecasts = RmdCommunityAwards::query($db,"SELECT F.ranking,F.week_key,C.name AS season FROM rmd_award_forecast F
            JOIN season_cycle C ON C.id=F.cycle_id WHERE F.cycle_id=($cycle)
            ORDER BY F.week_key DESC LIMIT 2");
        $forecast = $forecasts[0] ?? null;
        if ($forecast) {
            $forecast['ranking'] = RmdAwardCeremony::decode($forecast['ranking']);
            $prior = isset($forecasts[1]) ? array_flip(array_column(RmdAwardCeremony::decode($forecasts[1]['ranking']),'player_id')) : [];
            foreach ($forecast['ranking'] as $index=>&$row) $row['movement'] = isset($prior[$row['player_id']]) ? $prior[$row['player_id']]-$index : null;
            unset($row);
        }
        return $forecast;
    }
}
