<?php

require_once __DIR__.'/RmdAwardRatings.class.php';

final class RmdRatedLeagueVoting {
    public const CATEGORIES=[
        'liga_spieler_der_saison'=>'Spieler der Saison','liga_bester_torwart'=>'Torwart der Saison',
        'liga_bester_vertreidiger'=>'Verteidiger der Saison','liga_bester_mittelfeldspieler'=>'Mittelfeldspieler der Saison',
        'liga_bester_stuermer_v2'=>'Angreifer der Saison','liga_nachwuchs_v2'=>'Nachwuchsspieler der Saison',
        'liga_durchbruch_v3'=>'Überraschungsspieler der Saison','liga_tor_v3'=>'Tor der Saison',
    ];
    private const POINTS=[5,3,1];

    public static function owns(DbConnection $db,array $ballot): bool {
        if (isset(self::CATEGORIES[$ballot['category']])) return true;
        return $ballot['category']==='coach_season' && RmdAwardRatings::ready($db)
            && (bool)RmdCommunityAwards::query($db,'SELECT ballot_id FROM rmd_award_ranked_setup WHERE ballot_id=?',[(int)$ballot['id']]);
    }

    public static function create(DbConnection $db,int $cycle,int $league,array $award,array $config,int $now): void {
        $query=static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        if ($query('SELECT league_id FROM rmd_award_schedule WHERE cycle_id=? AND league_id=? AND period_end=0 AND category=? FOR UPDATE',
            [$cycle,$league,$award['code']])) return;
        $country=$query('SELECT land FROM liga WHERE id=?',[$league])[0]['land'];
        $rules=RmdHybridAwards::settings($db);
        $reviewDeadline=$now+3600*$rules['review_hours'];
        $end=$reviewDeadline+3600*$rules['vote_hours'];
        $query("INSERT INTO rmd_award_ballot (title,description,category,season_id,league_id,country,audience,
            starts_at,ends_at,publish_at,created_by,created_at) VALUES (?,?,?,?,?,?,'league',?,?,?,0,?)",
            [$award['label'],'Top 3 aus den gespeicherten Saisonleistungen der Liga.',$award['code'],$cycle,$league,$country,
                $reviewDeadline,$end,$end,$now]);
        $id=(int)$db->connection->insert_id;
        $candidates=[];
        $loanColumn=$query("SHOW COLUMNS FROM spieler LIKE 'lending_owner_id'") ? 'P.lending_owner_id' : '0';
        foreach ($award['candidates'] as $candidate) {
            $club=(int)$candidate['team_id'];
            $player=(int)$candidate['player_id'];
            $manager=(int)($candidate['user_id']?:($query('SELECT user_id FROM verein WHERE id=?',[$club])[0]['user_id']??0));
            $candidate['conflict_users']=$manager ? [$manager] : [];
            if ($player>0) {
                $affiliated=$query("SELECT V.user_id FROM spieler P JOIN verein V ON V.id IN (P.verein_id,$loanColumn)
                    WHERE P.id=? AND V.user_id>0",[$player]);
                $candidate['conflict_users']=array_values(array_unique(array_merge($candidate['conflict_users'],
                    array_map('intval',array_column($affiliated,'user_id')))));
            }
            $query('INSERT INTO rmd_award_candidate (ballot_id,subject_id,name_snapshot,details_snapshot,club_logo,owner_id,other_owner_id,reason)
                VALUES (?,?,?,?,?,?,0,?)',[$id,count($candidates)+1,$candidate['name'],
                    mb_substr(($candidate['club']??'').(!empty($candidate['stat'])?' · '.$candidate['stat']:''),0,255),
                    $candidate['crest']??'',$manager,'']);
            $candidateId=(int)$db->connection->insert_id;
            $query('INSERT INTO rmd_award_nominee_club VALUES (?,?,?)',[$candidateId,$club,$league]);
            $candidates[]=array_replace($candidate,['id'=>$candidateId,'player_id'=>$player]);
        }
        $query('INSERT INTO rmd_award_ranked_setup (ballot_id,candidates,jury_minimum) VALUES (?,?,?)',
            [$id,RmdAwardCeremony::encode($candidates),$config['rating_policy']['jury_minimum']??10]);
        $query("INSERT INTO rmd_award_schedule (cycle_id,league_id,period_end,category,period_start,stats_until,deadline,status,ballot_id)
            VALUES (?,?,0,?,?,?,?, 'review',?)",[$cycle,$league,$award['code'],$now,$now,$reviewDeadline,$id]);
    }

    public static function freeze(DbConnection $db,array $ballot,array $rules): void {
        $id=(int)$ballot['id'];
        $query=static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $setup=$query('SELECT candidates,jury_minimum FROM rmd_award_ranked_setup WHERE ballot_id=?',[$id])[0];
        $candidates=RmdAwardCeremony::decode($setup['candidates']);
        $rules['conflict_users']=array_column($candidates,'conflict_users','id');
        $nominees=$query('SELECT id,owner_id,other_owner_id FROM rmd_award_candidate WHERE ballot_id=?',[$id]);
        $snapshot=['rules'=>$rules];
        [$where,$args]=RmdCommunityAwards::voterScope($ballot);
        $ban=RmdCommunityAwards::managerBanClause($db);
        if ($ban!=='') $args[]=time();
        $users=$query("SELECT DISTINCT U.id FROM verein V JOIN user U ON U.id=V.user_id JOIN liga L ON L.id=V.liga_id
            WHERE $where $ban ORDER BY U.id",$args);
        $eligible=array_values(array_filter($users,static function($user)use($nominees,$ballot,$snapshot) {
            foreach ($nominees as $candidate) {
                if (!RmdHybridAwards::conflict($ballot,$candidate,(int)$user['id'],$snapshot)) return true;
            }
            return false;
        }));
        $country=(string)$ballot['country'];
        $jurors=count($eligible)<3 && $country!=='' ? RmdAwardCeremony::jurors($db,max(1,(int)$setup['jury_minimum']-count($eligible)),true,$country) : [];
        $jury=RmdCeremonySelection::jury($candidates,$jurors,$ballot['category'],self::POINTS);
        $rules['ranked']=true;
        $rules['auto_results']=1;
        $rules['jury_count']=count($jury['ballots']);
        $rules['jury_shortfall']=count($eligible)<3 ? max(0,(int)$setup['jury_minimum']-count($eligible)-$rules['jury_count']) : 0;
        $rules['unfilled_jury']=!$eligible && !$rules['jury_count'];
        $rules['ranked_candidates']=$candidates;
        $rules['ranked_jury']=$jury['ballots'];
        $weight=$eligible?($rules['jury_count']?50:100):0;
        $query('INSERT INTO rmd_award_hybrid (ballot_id,electorate,manager_weight,rules_json) VALUES (?,?,?,?)',
            [$id,count($eligible),$weight,RmdAwardCeremony::encode($rules)]);
        foreach ($eligible as $user) $query('INSERT INTO rmd_award_elector VALUES (?,?)',[$id,(int)$user['id']]);
        if (RmdAwardDelivery::ready($db)) {
            $query("INSERT INTO rmd_award_delivery_rule (ballot_id,notice_mode,reminder_hours) VALUES (?,'both',?)",
                [$id,$rules['reminder_hours']]);
        }
    }

    public static function tally(DbConnection $db,int $id,array $rules): array {
        $ranks=RmdCommunityAwards::query($db,'SELECT R.ranks FROM rmd_award_ranked_vote R JOIN rmd_award_elector E
            ON E.ballot_id=R.ballot_id AND E.user_id=R.user_id WHERE R.ballot_id=?',[$id]);
        $manager=array_map(static fn($row)=>RmdAwardCeremony::decode($row['ranks']),$ranks);
        $jury=!empty($rules['unfilled_jury'])?[]:array_map(static fn($row)=>array_column($row['choices'],'id'),$rules['ranked_jury']);
        return self::score($rules['ranked_candidates'],$manager,$jury);
    }

    public static function score(array $candidates,array $manager,array $jury): array {
        $scores=[];
        foreach ($candidates as $index=>$candidate) {
            $scores[$candidate['id']]=['id'=>$candidate['id'],'manager_votes'=>0,'jury_votes'=>0,'points'=>0,
                'places'=>[0,0,0],'sport_order'=>$index];
        }
        foreach (['manager_votes'=>$manager,'jury_votes'=>$jury] as $source=>$ballots) {
            foreach ($ballots as $choices) {
                foreach ($choices as $rank=>$choice) {
                    if (!isset($scores[$choice],self::POINTS[$rank])) continue;
                    $scores[$choice][$source]++;
                    $scores[$choice]['points']+=self::POINTS[$rank];
                    $scores[$choice]['places'][$rank]++;
                }
            }
        }
        usort($scores,static fn($a,$b)=>($b['points']<=>$a['points']) ?: ($b['places']<=>$a['places'])
            ?: ($a['sport_order']<=>$b['sport_order']));
        $method=$manager||$jury?'ranked':'sport';
        return ['method'=>$method,'points_total'=>array_sum(array_column($scores,'points')),
            'max_points'=>(count($manager)+count($jury))*self::POINTS[0],'winner'=>$scores[0]['id']??null,'manager_votes'=>count($manager),'jury_votes'=>count($jury),
            'manager_weight'=>0,'jury_weight'=>0,'scores'=>$scores];
    }

    public static function publishedBallots(DbConnection $db,array $ballot,?array $hybrid,int $now): array {
        if (empty($hybrid['final']) || empty($ballot['released'])
            || $now < max($ballot['ends_at'],$ballot['publish_at']) || !RmdAwardGala::revealed($db,$ballot,$now)) return [];
        $rules=$hybrid['rules'];
        $public=[];
        $ranked=!empty($rules['ranked']);
        if (!$ranked) {
            $candidates=array_column(RmdCommunityAwards::query($db,'SELECT id,name_snapshot FROM rmd_award_candidate WHERE ballot_id=?',
                [(int)$ballot['id']]),'name_snapshot','id');
            if (!empty($hybrid['final']['jury_votes'])) {
                foreach (RmdCommunityAwards::query($db,'SELECT candidate_id,profile_json FROM rmd_award_jury WHERE ballot_id=? ORDER BY journalist_id',
                    [(int)$ballot['id']]) as $row) {
                    $candidate=(int)$row['candidate_id'];
                    if (!isset($candidates[$candidate])) continue;
                    $profile=array_intersect_key(RmdAwardCeremony::decode($row['profile_json']),array_flip(['id','name','newsroom','country','specialization','picture']));
                    $profile['flag_symbol']=RmdAwardPortal::flag((string)($profile['country']??''));
                    $public[]=['profile'=>$profile,'choices'=>[['id'=>$candidate,'name'=>$candidates[$candidate],'points'=>1]],'type'=>'journalist'];
                }
            }
            if (!empty($rules['publish_manager_ballots'])) {
                foreach (RmdCommunityAwards::query($db,'SELECT V.candidate_id,U.nick,U.picture FROM rmd_award_vote V
                    JOIN rmd_award_elector E ON E.ballot_id=V.ballot_id AND E.user_id=V.user_id
                    LEFT JOIN user U ON U.id=V.user_id WHERE V.ballot_id=? ORDER BY U.nick,V.user_id',[(int)$ballot['id']]) as $row) {
                    $candidate=(int)$row['candidate_id'];
                    if (!isset($candidates[$candidate])) continue;
                    $public[]=['profile'=>['name'=>$row['nick']??'Historisches Managerprofil','picture'=>$row['picture']??'','newsroom'=>'Managerstimme'],
                        'choices'=>[['id'=>$candidate,'name'=>$candidates[$candidate],'points'=>1]],'type'=>'manager'];
                }
            }
            return $public;
        }
        foreach (empty($rules['unfilled_jury']) ? ($rules['ranked_jury']??[]) : [] as $paper) {
            $profile=array_intersect_key($paper['profile'],array_flip(['id','name','newsroom','country','specialization','picture']));
            $profile['flag_symbol']=RmdAwardPortal::flag((string)($profile['country']??''));
            $public[]=['profile'=>$profile,'choices'=>$paper['choices'],'type'=>'journalist'];
        }
        if (!empty($rules['publish_manager_ballots'])) {
            $names=array_column($rules['ranked_candidates'],'name','id');
            $rows=RmdCommunityAwards::query($db,'SELECT R.ranks,U.nick,U.picture FROM rmd_award_ranked_vote R
                JOIN rmd_award_elector E ON E.ballot_id=R.ballot_id AND E.user_id=R.user_id
                LEFT JOIN user U ON U.id=R.user_id WHERE R.ballot_id=? ORDER BY U.nick,R.user_id',[(int)$ballot['id']]);
            foreach ($rows as $row) {
                $choices=[];
                foreach (RmdAwardCeremony::decode($row['ranks']) as $rank=>$choice) {
                    if (isset($names[$choice],self::POINTS[$rank])) $choices[]=['id'=>(int)$choice,'name'=>$names[$choice],'points'=>self::POINTS[$rank]];
                }
                $public[]=['profile'=>['name'=>$row['nick']??'Historisches Managerprofil','newsroom'=>'Managerstimme','picture'=>$row['picture']??''],'choices'=>$choices,'type'=>'manager'];
            }
        }
        return $public;
    }

    public static function publish(DbConnection $db): void {
        if (!RmdAwardRatings::ready($db)) return;
        $query=static fn($sql,$args=[])=>RmdCommunityAwards::query($db,$sql,$args);
        $now=time();
        $due=$query("SELECT A.*,C.id AS ceremony_id,C.config,C.season_id AS league_season FROM rmd_award_ranked_setup R
            JOIN rmd_award_ballot A ON A.id=R.ballot_id JOIN rmd_award_closed X ON X.ballot_id=A.id
            JOIN rmd_ceremony C ON C.cycle_id=A.season_id AND C.league_id=A.league_id AND C.scope='league'
            JOIN rmd_award_gala G ON G.ballot_id=A.id
            WHERE R.published_at=0 AND A.publish_at<=? ORDER BY A.id",[$now]);
        foreach ($due as $award) {
            if (!RmdAwardGala::revealed($db,$award,$now)) continue;
            RmdCommunityAwards::transaction($db,static function()use($db,$query,$award,$now){
                $id=(int)$award['id'];
                $setup=$query('SELECT candidates,published_at FROM rmd_award_ranked_setup WHERE ballot_id=? FOR UPDATE',[$id])[0];
                if ($setup['published_at']) return;
                $hybrid=RmdHybridAwards::snapshot($db,$id);
                $winner=array_column(RmdAwardCeremony::decode($setup['candidates']),null,'id')[$hybrid['final']['winner']]??null;
                if ($winner && $winner['player_id'] && !$query('SELECT id FROM hall_of_fame_award_entry WHERE award_code=? AND season_id=? AND league_id=? LIMIT 1',
                    [$award['category'],(int)$award['league_season'],(int)$award['league_id']])) {
                    $query('INSERT INTO hall_of_fame_award_entry (award_code,season_id,season_cycle_id,league_id,player_id,team_id,user_id,
                        stat_line,is_manual,created_at) VALUES (?,?,?,?,?,?,0,?,0,?)',[$award['category'],(int)$award['league_season'],
                        (int)$award['season_id'],(int)$award['league_id'],$winner['player_id'],$winner['team_id'],$winner['stat']??'',$now]);
                }
                if ($winner) RmdAwardPrestige::record($db,(int)$award['ceremony_id'],$award['category'],$winner,
                    RmdAwardCeremony::decode($award['config']),$now);
                $query('UPDATE rmd_award_ranked_setup SET published_at=? WHERE ballot_id=?',[$now,$id]);
            });
        }
    }
}
