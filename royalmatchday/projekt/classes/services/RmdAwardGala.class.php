<?php

require_once __DIR__.'/RmdHybridAwards.class.php';
require_once __DIR__.'/FmtvService.class.php';

final class RmdAwardGala {
    public static function prepare(DbConnection $db): void {
        if (!RmdHybridAwards::ready($db) || !FmtvService::ready($db)) return;
        $query = static fn($sql,$args=[]) => RmdCommunityAwards::query($db,$sql,$args);
        $groups = $query("SELECT S.cycle_id,S.league_id,L.name,C.name AS season FROM rmd_award_schedule S
            JOIN liga L ON L.id=S.league_id JOIN season_cycle C ON C.id=S.cycle_id
            LEFT JOIN rmd_award_gala G ON G.ballot_id=S.ballot_id
            WHERE S.category IN ('coach_season','transfer_season')
            GROUP BY S.cycle_id,S.league_id,L.name,C.name
            HAVING SUM(S.status<>'released')=0 AND SUM(G.ballot_id IS NOT NULL)=0");
        foreach ($groups as $group) {
            require_once __DIR__.'/RmdAwardCeremony.class.php';
            if (RmdAwardCeremony::enabled($db,(int)$group['cycle_id'])) continue;
            RmdCommunityAwards::transaction($db,static function() use ($db,$group,$query) {
                $rows = $query("SELECT A.* FROM rmd_award_schedule S JOIN rmd_award_ballot A ON A.id=S.ballot_id
                    WHERE S.cycle_id=? AND S.league_id=? AND S.category IN ('coach_season','transfer_season')
                    ORDER BY S.category FOR UPDATE",[(int)$group['cycle_id'],(int)$group['league_id']]);
                $rows = array_values(array_filter($rows,static function ($ballot) use ($db) {
                    $hybrid = RmdHybridAwards::snapshot($db,(int)$ballot['id']);
                    return $hybrid && $hybrid['rules']['auto_fmtv'] && !$hybrid['final'];
                }));
                if (!$rows) return;
                $key = hash('sha256','rmd-golden-night/'.$group['cycle_id'].'/'.$group['league_id']);
                $label = mb_substr($group['name'].' · '.$group['season'],0,100);
                $starts = max(array_column($rows,'publish_at'))+(int)getConfig('time_offset',0);
                $query("INSERT INTO fmtv_show (round_key,competition,round_name,format,mode,scheduled_at,expected,spacing)
                    VALUES (?,'RMD Golden Night',?,'awards','public',?,?,18)
                    ON DUPLICATE KEY UPDATE round_key=round_key",[$key,$label,$starts,count($rows)]);
                $show = $query('SELECT id FROM fmtv_show WHERE round_key=?',[$key])[0];
                foreach ($rows as $index=>$ballot) {
                    $query('INSERT IGNORE INTO rmd_award_gala VALUES (?,?,?)',
                        [(int)$ballot['id'],(int)$show['id'],8+18*$index]);
                }
            });
        }
    }

    public static function canAir(DbConnection $db,int $showId,int $expected): bool {
        $count = RmdCommunityAwards::query($db,'SELECT COUNT(*) AS n FROM rmd_award_gala G
            JOIN rmd_award_closed C ON C.ballot_id=G.ballot_id WHERE G.show_id=?',[$showId])[0]['n'];
        return (int)$count === $expected;
    }

    public static function timeline(DbConnection $db,int $showId): array {
        $rows = RmdCommunityAwards::query($db,'SELECT G.reveal_offset,A.*,H.final_json,H.electorate,H.rules_json,C.name_snapshot,C.details_snapshot,C.club_logo,C.subject_id,U.picture AS coach_picture
            FROM rmd_award_gala G JOIN rmd_award_ballot A ON A.id=G.ballot_id JOIN rmd_award_hybrid H ON H.ballot_id=A.id
            LEFT JOIN rmd_award_result R ON R.ballot_id=A.id AND R.winner=1
            LEFT JOIN rmd_award_candidate C ON C.id=R.candidate_id
            LEFT JOIN user U ON A.category=\'coach_season\' AND U.id=C.subject_id
            WHERE G.show_id=? AND H.final_json IS NOT NULL ORDER BY G.reveal_offset',[$showId]);
        $events = [[0,'intro',[]]];
        $offset = 0;
        foreach ($rows as $row) {
            $offset = (int)$row['reveal_offset'];
            $final = json_decode($row['final_json'],true,512,JSON_THROW_ON_ERROR);
            $winningScore = $final['winner'] ? (array_column($final['scores'],null,'id')[$final['winner']] ?? null) : null;
            $rules=json_decode($row['rules_json'],true,512,JSON_THROW_ON_ERROR);
            $extra=[];
            if (!empty($rules['ranked'])) {
                $nominees=[];
                foreach ($rules['ranked_candidates'] as $candidate) {
                    $nominees[]=array_intersect_key($candidate,array_flip(['player_id','name','club','picture','crest','stat','nation','minutes','goals','assists','grade']));
                    if ($candidate['id']===$final['winner']) {
                        $extra['profile']=end($nominees);
                        $extra['goal']=$candidate['goal_evidence']??null;
                    }
                }
                usort($nominees,static fn($a,$b)=>strcmp($a['name'],$b['name']));
                $events[]=[$offset-18,'nominees',['title'=>$row['title'],'code'=>$row['category'],'nominees'=>$nominees]];
                $extra['points']=$winningScore['points']??null;
            }
            if ($row['category']==='coach_season' && $row['name_snapshot']) {
                $extra['winner']=$row['name_snapshot'];
                $extra['profile']=array_replace($extra['profile']??[],['club'=>$row['details_snapshot'],
                    'crest'=>$row['club_logo'],'picture'=>$row['coach_picture']]);
            }
            $events[] = [$offset,'award',$extra+['title'=>$row['title'],'code'=>$row['category'],'winner'=>$row['name_snapshot'] ? RmdCommunityAwards::displayName($row,$row) : '',
                'ballot_id'=>(int)$row['id'],'method'=>$final['method'],'electorate'=>(int)$row['electorate'],
                'jury'=>$final['jury_votes'],'manager_weight'=>$final['manager_weight'],'jury_weight'=>$final['jury_weight'],
                'manager_share'=>$winningScore['manager_share'] ?? 0,'jury_share'=>$winningScore['jury_share'] ?? 0,
                'total'=>$winningScore['total'] ?? 0]];
        }
        $events[] = [$offset+18,'finish',[]];
        return $events;
    }

    public static function revealed(DbConnection $db,array $ballot,int $now): bool {
        if (!RmdHybridAwards::ready($db)) return true;
        $show = RmdCommunityAwards::query($db,'SELECT show_id,reveal_offset FROM rmd_award_gala WHERE ballot_id=?',[(int)$ballot['id']])[0] ?? null;
        $rated=RmdRatedLeagueVoting::owns($db,$ballot);
        if (!$show) return !$rated;
        $airing = FmtvService::rows($db,'SELECT airing_at,status FROM fmtv_show WHERE id=?',[(int)$show['show_id']])[0] ?? null;
        if (!$airing || $airing['status']==='cancelled') return !$rated;
        return (int)$airing['airing_at'] > 0 && $now+(int)getConfig('time_offset',0) >= (int)$airing['airing_at']+(int)$show['reveal_offset'];
    }
}
