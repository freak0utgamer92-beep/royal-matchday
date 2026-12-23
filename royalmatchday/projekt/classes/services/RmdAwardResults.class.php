<?php

require_once __DIR__.'/RmdCommunityAwards.class.php';

final class RmdAwardResults {
    public static function ready(DbConnection $db): bool {
        return count(RmdCommunityAwards::query($db,"SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN
            ('rmd_award_prize','rmd_award_nominee_club','rmd_award_closed','rmd_award_result')"))===4;
    }

    public static function run(WebSoccer $website, DbConnection $db): void {
        if (!self::ready($db)) return;
        $hybrid = RmdHybridAwards::ready($db);
        $join = $hybrid ? 'LEFT JOIN rmd_award_hybrid H ON H.ballot_id=A.id' : '';
        $automatic = $hybrid ? "AND (H.ballot_id IS NULL OR JSON_EXTRACT(H.rules_json,'$.auto_results')=1)" : '';
        $now = time();
        $rows = RmdCommunityAwards::query($db,"SELECT A.id FROM rmd_award_ballot A
            LEFT JOIN rmd_award_closed X ON X.ballot_id=A.id $join
            WHERE X.ballot_id IS NULL AND A.released=1 AND A.publish_at<=? AND A.ends_at<=? $automatic
            ORDER BY A.publish_at,A.id LIMIT 30",[$now,$now]);
        $failures = [];
        foreach ($rows as $item) {
            try {
                self::settle($website,$db,(int)$item['id']);
            } catch (Throwable $error) {
                error_log('Community award '.$item['id'].' finalization: '.$error->getMessage());
                $failures[] = $item['id'];
            }
        }
        if ($failures) throw new RuntimeException('Award-Abschluss zu prüfen: '.implode(', ',$failures));
    }

    public static function settle(WebSoccer $website, DbConnection $db, int $id,bool $manual=false): void {
        RmdCommunityAwards::transaction($db,static function() use ($website,$db,$id,$manual) {
            $query = static fn($sql,$params=[]) => RmdCommunityAwards::query($db,$sql,$params);
            $award = RmdCommunityAwards::ballot($db,$id,true);
            $now = time();
            if (!$award || !$award['released'] || $now < max($award['ends_at'],$award['publish_at']) ||
                $query('SELECT ballot_id FROM rmd_award_closed WHERE ballot_id=?',[$id])) return;
            $hybrid = RmdHybridAwards::snapshot($db,$id);
            if ($hybrid && !$hybrid['rules']['auto_results'] && !$manual) return;
            $final = $hybrid ? RmdHybridAwards::tally($db,$award,$hybrid) : null;
            $scores = $final ? array_column($final['scores'],null,'id') : [];
            if ($final) RmdHybridAwards::archive($db,$id,$final);
            $candidates = RmdCommunityAwards::candidateTotals($db,$id);
            $best = (int)($candidates[0]['votes'] ?? 0);
            $total = $final ? $final['manager_votes'] : array_sum(array_column($candidates,'votes'));
            $amount = (int)($query('SELECT club_amount FROM rmd_award_prize WHERE ballot_id=?',[$id])[0]['club_amount'] ?? 0);
            $query('INSERT INTO rmd_award_closed (ballot_id,settled_at,total_votes) VALUES (?,?,?)',[$id,$now,$total]);
            $paidClubs = [];
            foreach ($candidates as $candidate) {
                $candidateId = (int)$candidate['id'];
                $votes = $final ? $scores[$candidateId]['manager_votes'] : (int)$candidate['votes'];
                $winner = $final ? $final['winner'] === $candidateId : ($best > 0 && $votes === $best);
                $booked = 0;
                if ($winner && $amount) {
                    $team = $query("SELECT V.id,N.league_id FROM rmd_award_nominee_club N JOIN verein V ON V.id=N.club_id
                        WHERE N.candidate_id=? AND V.status='1' AND V.is_reserve=0 AND V.nationalteam='0' FOR UPDATE",[$candidateId])[0] ?? null;
                    if (!$team) throw new DomainException('Der gespeicherte Empfängerverein der Nominierung '.$candidateId.' ist nicht aktiv.');
                    $teamId = (int)$team['id'];
                    if (!isset($paidClubs[$teamId])) {
                        $league = (int)$team['league_id'];
                        $season = $query('SELECT id FROM saison WHERE season_cycle_id=? AND liga_id=? ORDER BY id DESC LIMIT 1',[(int)$award['season_id'],$league])[0] ?? null;
                        if (!$season) throw new DomainException('Dem Preisgeld fehlt eine passende Liga-Saison.');
                        $ok = BankAccountDataService::bookCredit($website,$db,$teamId,$amount,'Community-Award: Preisgeld','Royal Matchday',[
                            'source_system'=>'award','reference_type'=>'rmd_award_ballot','reference_id'=>$id,
                            'idempotency_key'=>'rmd-award-'.$id.'-club-'.$teamId,'season_id'=>(int)$season['id'],'force'=>true,
                        ],true);
                        if (!$ok) throw new RuntimeException('Preisgeld für Verein '.$teamId.' konnte nicht gebucht werden.');
                        $paidClubs[$teamId] = true;
                        $booked = $amount;
                    }
                }
                $query('INSERT INTO rmd_award_result (ballot_id,candidate_id,votes,winner,prize_booked) VALUES (?,?,?,?,?)',
                    [$id,$candidateId,$votes,(int)$winner,$booked]);
            }
        });
    }

    public static function winners(DbConnection $db, int $now): array {
        if (!self::ready($db)) return [];
        $winners = RmdCommunityAwards::query($db,'SELECT A.id,A.title,A.category,A.league_id,C.name_snapshot,C.details_snapshot,S.name AS season
            FROM rmd_award_result R JOIN rmd_award_ballot A ON A.id=R.ballot_id
            JOIN rmd_award_candidate C ON C.id=R.candidate_id LEFT JOIN season_cycle S ON S.id=A.season_id
            WHERE R.winner=1 AND A.released=1 AND A.publish_at<=?
            ORDER BY A.publish_at DESC,A.id DESC,C.id LIMIT 60',[$now]);
        $winners = array_slice(array_filter($winners,static fn($row) => RmdAwardGala::revealed($db,$row,$now)),0,12);
        foreach ($winners as &$row) {
            $row['name_snapshot'] = RmdCommunityAwards::displayName($row,$row);
            if (str_starts_with($row['category'],'coach_')) $row['details_snapshot'] = '';
        }
        return $winners;
    }
}
