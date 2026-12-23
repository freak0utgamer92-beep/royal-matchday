<?php

require_once __DIR__.'/RmdCommunityAwards.class.php';
require_once __DIR__.'/RmdOfficialNotice.class.php';
require_once __DIR__.'/RmdAwardGala.class.php';

final class RmdAwardDelivery {
    public static function ready(DbConnection $db): bool {
        return count(RmdCommunityAwards::query($db, "SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('rmd_award_delivery_rule','rmd_award_delivery')")) === 2;
    }

    public static function run(DbConnection $db): void {
        if (!self::ready($db)) return;
        $now = time();
        $ballots = RmdCommunityAwards::query($db, "SELECT A.*,R.notice_mode,R.reminder_hours FROM rmd_award_ballot A
            JOIN rmd_award_delivery_rule R ON R.ballot_id=A.id
            WHERE A.released=1 AND A.starts_at<=? AND R.notice_mode<>'none'
            AND R.results_done=0 ORDER BY A.id", [$now]);
        $remaining = 160;
        foreach ($ballots as $ballot) {
            $id = (int)$ballot['id'];
            if ($now >= $ballot['publish_at']) {
                self::results($db,$ballot,$now,$remaining);
            } elseif ($now < $ballot['ends_at']) {
                $hybrid = RmdHybridAwards::snapshot($db,$id);
                $remind = $ballot['reminder_hours'] && $now >= $ballot['ends_at']-3600*$ballot['reminder_hours'];
                if ($hybrid) self::notifyNominees($db,$ballot,$remaining);
                if ($hybrid || !$remind) self::notifyVoters($db,$ballot,'opened',$remaining);
                if ($remind) self::notifyVoters($db,$ballot,'reminder',$remaining);
            }
            if ($remaining <= 0) break;
        }
    }

    public static function acknowledgeVote(DbConnection $db,int $ballotId,int $userId,string $title): void {
        if (!self::ready($db)) return;
        $mode=RmdCommunityAwards::query($db,'SELECT notice_mode FROM rmd_award_delivery_rule WHERE ballot_id=?',[$ballotId])[0]['notice_mode']??'none';
        if ($mode==='none') return;
        $affected=0;
        RmdSpotlightService::query($db,"INSERT IGNORE INTO rmd_award_delivery (ballot_id,user_id,event,sent_at)
            VALUES (?,?,'voted',?)",[$ballotId,$userId,time()],$affected);
        if ($affected) RmdOfficialNotice::send($db,$userId,$mode,'Stimmzettel gespeichert',$title,'awards-center','id='.$ballotId);
    }

    private static function notifyNominees(DbConnection $db,array $ballot,int &$remaining): void {
        if ($remaining < 1) return;
        $id = (int)$ballot['id'];
        $nominees = RmdCommunityAwards::query($db,"SELECT DISTINCT U.id FROM rmd_award_candidate C
            JOIN user U ON U.id IN (C.owner_id,C.other_owner_id) AND U.status='1'
            WHERE C.ballot_id=? AND NOT EXISTS (SELECT 1 FROM rmd_award_delivery D
                WHERE D.ballot_id=? AND D.user_id=U.id AND D.event='nomination') ORDER BY U.id LIMIT ?",[$id,$id,$remaining]);
        foreach ($nominees as $user) {
            if (self::deliver($db,$ballot,(int)$user['id'],'nomination','Deine Award-Nominierung',$ballot['title'])) $remaining--;
        }
    }

    private static function notifyVoters(DbConnection $db, array $ballot, string $event, int &$remaining): void {
        if ($remaining < 1) return;
        [$where,$scope] = RmdCommunityAwards::voterScope($ballot);
        $id = (int)$ballot['id'];
        $ban = RmdCommunityAwards::managerBanClause($db);
        $banParams = $ban === '' ? [] : [time()];
        $hybrid = RmdHybridAwards::snapshot($db,$id);
        if ($hybrid) {
            if (!(int)$hybrid['manager_weight']) return;
            $where .= ' AND EXISTS (SELECT 1 FROM rmd_award_elector E WHERE E.ballot_id=? AND E.user_id=U.id)';
            $scope[] = $id;
        }
        $rows = RmdCommunityAwards::query($db, "SELECT DISTINCT U.id FROM verein V JOIN user U ON U.id=V.user_id
            JOIN liga L ON L.id=V.liga_id WHERE $where $ban
            AND NOT EXISTS (SELECT 1 FROM rmd_award_delivery D WHERE D.ballot_id=? AND D.event=? AND D.user_id=U.id)
            AND NOT EXISTS (SELECT 1 FROM rmd_award_vote S WHERE S.ballot_id=? AND S.user_id=U.id)
            ORDER BY U.id LIMIT ?", array_merge($scope,$banParams,[$id,$event,$id,$remaining]));
        $reminder = $event === 'reminder';
        foreach ($rows as $row) {
            if (self::deliver($db,$ballot,(int)$row['id'],$event,
                $reminder ? 'Deine Award-Abstimmung endet bald' : 'Neue Award-Abstimmung',
                $ballot['title'].' · Stimme bis '.date('d.m.Y H:i',$ballot['ends_at']).' ab.')) $remaining--;
        }
    }

    private static function results(DbConnection $db, array $ballot, int $now, int &$remaining): void {
        if ($remaining < 1) return;
        $id = (int)$ballot['id'];
        if (RmdAwardResults::ready($db)) {
            if (!RmdCommunityAwards::query($db,'SELECT ballot_id FROM rmd_award_closed WHERE ballot_id=?',[$id])
                || !RmdAwardGala::revealed($db,$ballot,$now)) return;
            $candidates = RmdCommunityAwards::query($db,'SELECT C.* FROM rmd_award_result R
                JOIN rmd_award_candidate C ON C.id=R.candidate_id WHERE R.ballot_id=? AND R.winner=1 ORDER BY C.id',[$id]);
        } else {
            $candidates = RmdCommunityAwards::candidates($db,$ballot,$now);
            $best = (int)($candidates[0]['votes'] ?? 0);
            $candidates = array_filter($candidates,static fn($candidate) => $best > 0 && (int)($candidate['votes'] ?? 0) === $best);
        }
        $winners = [];
        $winnerNames = [];
        foreach ($candidates as $candidate) {
            $winnerNames[] = RmdCommunityAwards::displayName($ballot,$candidate);
            $winners[(int)$candidate['owner_id']] = true;
            if ($candidate['other_owner_id']) $winners[(int)$candidate['other_owner_id']] = true;
        }
        $receivers = RmdCommunityAwards::query($db, "SELECT U.id FROM user U INNER JOIN (
            SELECT user_id FROM rmd_award_vote WHERE ballot_id=? UNION
            SELECT owner_id FROM rmd_award_candidate WHERE ballot_id=? UNION
            SELECT other_owner_id FROM rmd_award_candidate WHERE ballot_id=? AND other_owner_id>0
        ) R ON U.id=R.user_id WHERE U.status='1' AND NOT EXISTS (
            SELECT 1 FROM rmd_award_delivery D WHERE D.ballot_id=? AND D.user_id=U.id AND D.event='result'
        ) ORDER BY U.id LIMIT ?", [$id,$id,$id,$id,$remaining]);
        if (!$receivers) {
            RmdCommunityAwards::query($db,'UPDATE rmd_award_delivery_rule SET results_done=1 WHERE ballot_id=?',[$id]);
            return;
        }
        $text = $ballot['title'].($winnerNames ? ' · Gewinner: '.implode(', ',$winnerNames) : ' · Es konnte kein Gewinner ermittelt werden.');
        foreach ($receivers as $row) {
            $user = (int)$row['id'];
            if (self::deliver($db,$ballot,$user,'result',isset($winners[$user]) ? 'Deine RMD-Auszeichnung' : 'Ergebnis der Award-Abstimmung',$text)) $remaining--;
        }
    }

    private static function deliver(DbConnection $db, array $ballot, int $userId, string $event, string $title, string $text): bool {
        $id = (int)$ballot['id'];
        $sent = false;
        RmdCommunityAwards::transaction($db, static function() use ($db,$ballot,$userId,$event,$title,$text,$id,&$sent) {
            if (in_array($event,['opened','reminder'],true)) {
                // Use the same ballot lock as voting so a concurrent vote is never followed by a reminder.
                $current = RmdCommunityAwards::ballot($db,$id,true);
                $now = time();
                $hybrid = RmdHybridAwards::snapshot($db,$id);
                if (($hybrid && !RmdHybridAwards::listsUser($db,$hybrid,$userId)) || !$current || !$current['released'] || $now < $current['starts_at'] || $now >= $current['ends_at']
                    || !RmdCommunityAwards::eligible($db,$current,$userId,true)
                    || RmdCommunityAwards::query($db,'SELECT user_id FROM rmd_award_vote WHERE ballot_id=? AND user_id=?',[$id,$userId])) return;
            }
            $affected = 0;
            RmdSpotlightService::query($db,'INSERT IGNORE INTO rmd_award_delivery (ballot_id,user_id,event,sent_at) VALUES (?,?,?,?)',
                [$id,$userId,$event,time()],$affected);
            if ($affected !== 1) return;
            RmdOfficialNotice::send($db,$userId,$ballot['notice_mode'],$title,$text,'awards-center',
                'id='.$id.($event === 'result' ? '&tab=winners' : ''));
            $sent = true;
        });
        return $sent;
    }
}
