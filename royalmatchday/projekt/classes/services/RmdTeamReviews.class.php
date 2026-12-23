<?php

require_once __DIR__.'/RmdTeamCenter.class.php';

final class RmdTeamReviews {
    public const KINDS = [
        'transfer'=>['Transferkomitee','transfer_committee',['approve'=>'Freigabe empfehlen','investigate'=>'Weitere Prüfung','reverse'=>'Rückabwicklung empfehlen']],
        'court'=>['Sportgericht','sport_court',['proceed'=>'Verfahren fortführen','investigate'=>'Beweise oder Stellungnahme nachfordern','dismiss'=>'Einstellung empfehlen']],
        'editorial'=>['Ligaredaktion','league_director',['approve'=>'Redaktionell freigeben','revise'=>'Überarbeitung anfordern']],
    ];

    public static function ready(DbConnection $db): bool {
        return count(RmdSpotlightService::query($db,"SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME IN ('rmd_team_review','rmd_team_review_vote')"))===2;
    }

    public static function target(DbConnection $db,string $kind,int $id): ?array {
        $sql = match($kind) {
            'transfer'=>"SELECT S.liga_id AS league_id,T.seller_user_id AS first_user,T.buyer_user_id AS second_user,
                T.seller_club_id AS first_club,T.buyer_club_id AS second_club, CONCAT_WS(' ',P.vorname,P.nachname) AS label
                FROM transfer T JOIN spieler P ON P.id=T.spieler_id JOIN verein S ON S.id=T.seller_club_id
                JOIN verein B ON B.id=T.buyer_club_id WHERE T.id=?",
            'court'=>"SELECT C.league_id,C.complainant_user_id AS first_user,C.accused_user_id AS second_user,
                C.complainant_team_id AS first_club,C.accused_team_id AS second_club,C.subject AS label
                FROM sport_court_case C WHERE C.id=? AND C.is_valid=1",
            'editorial'=>"SELECT M.liga_id AS league_id,0 AS first_user,0 AS second_user,0 AS first_club,0 AS second_club,
                CONCAT_WS(' – ',H.name,G.name) AS label FROM spiel M JOIN verein H ON H.id=M.home_verein
                JOIN verein G ON G.id=M.gast_verein WHERE M.id=? AND M.spieltyp='Ligaspiel'",
            default=>null,
        };
        if (!$sql || $id<1 || ($kind==='court' && !RmdSpotlightService::query($db,"SHOW TABLES LIKE 'sport_court_case'"))) return null;
        $target = RmdSpotlightService::query($db,$sql,[$id])[0] ?? null;
        return $target && $target['league_id']>0 ? $target : null;
    }

    public static function create(DbConnection $db,string $kind,int $record,string $title,string $brief,int $end,int $quorum,int $actor): void {
        $target = self::target($db,$kind,$record);
        if (!$target || $end<=time() || $quorum<1 || $quorum>50 || trim($title)==='' || mb_strlen($title)>180
            || trim($brief)==='' || mb_strlen($brief)>15000) throw new DomainException('Bitte Datensatz, Titel, Auftrag, Frist und Mindeststimmen prüfen.');
        try {
            RmdSpotlightService::query($db,'INSERT INTO rmd_team_review
                (review_kind,record_id,league_id,title,brief,closes_at,quorum,created_by,created_at)
                VALUES (?,?,?,?,?,?,?,?,?)',[$kind,$record,(int)$target['league_id'],trim($title),trim($brief),$end,$quorum,$actor,time()]);
        } catch (mysqli_sql_exception $error) {
            if ($error->getCode()===1062) throw new DomainException('Für diesen Datensatz ist bereits ein Verfahren angelegt.');
            throw $error;
        }
    }

    private static function conflict(DbConnection $db,array $target,int $user): bool {
        if (in_array($user,[(int)$target['first_user'],(int)$target['second_user']],true)) return true;
        return (bool)RmdSpotlightService::query($db,'SELECT id FROM verein
            WHERE id IN (?,?) AND (user_id=? OR user_id_actual=?) LIMIT 1',
            [(int)$target['first_club'],(int)$target['second_club'],$user,$user]);
    }

    public static function hasMemberAssignment(DbConnection $db): bool {
        return (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_team_review_member'");
    }

    public static function members(DbConnection $db,array $review): array {
        if (!self::hasMemberAssignment($db)) return [];
        $target=self::target($db,$review['review_kind'],(int)$review['record_id']);
        if (!$target || (int)$target['league_id']!==(int)$review['league_id']) return [];
        $now=time();
        $rows=RmdSpotlightService::query($db,"SELECT DISTINCT U.id,U.nick,(M.user_id IS NOT NULL) AS assigned
            FROM rmd_team_assignment A JOIN user U ON U.id=A.user_id AND U.status='1'
            JOIN liga L ON L.id=? LEFT JOIN rmd_team_review_member M ON M.review_id=? AND M.user_id=U.id
            WHERE A.team_role=? AND A.revoked_at=0 AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?)
                AND (A.league_id=0 OR A.league_id=L.id) AND (A.country='' OR A.country=L.land)
            ORDER BY U.nick,U.id",[(int)$review['league_id'],(int)$review['id'],self::KINDS[$review['review_kind']][1],$now,$now]);
        return array_values(array_filter($rows,static fn($row)=>!self::conflict($db,$target,(int)$row['id'])));
    }

    public static function setMembers(DbConnection $db,int $reviewId,string $kind,array $userIds,int $actor): void {
        if (!self::hasMemberAssignment($db)) throw new DomainException('Bitte zuerst die Fallzuweisung migrieren.');
        $ids=array_values(array_unique(array_filter(array_map('intval',$userIds))));
        RmdCommunityAwards::transaction($db,static function() use ($db,$reviewId,$kind,$ids,$actor) {
            $query=static fn($sql,$args)=>RmdSpotlightService::query($db,$sql,$args);
            $review=$query("SELECT * FROM rmd_team_review WHERE id=? AND review_kind=? AND state='open' FOR UPDATE",[$reviewId,$kind])[0]??null;
            if (!$review || $query('SELECT user_id FROM rmd_team_review_vote WHERE review_id=? LIMIT 1',[$reviewId])) {
                throw new DomainException('Zuständige Mitglieder können bis zur ersten Stimmabgabe geändert werden.');
            }
            $eligible=array_map('intval',array_column(self::members($db,$review),'id'));
            if (array_diff($ids,$eligible) || ($ids && count($ids)<(int)$review['quorum'])) {
                throw new DomainException('Bitte genügend zuständige, unbeteiligte Mitglieder für die Mindeststimmen auswählen.');
            }
            $previous=array_map('intval',array_column($query('SELECT user_id FROM rmd_team_review_member WHERE review_id=?',[$reviewId]),'user_id'));
            foreach (array_diff($previous,$ids) as $user) {
                $query('DELETE FROM rmd_team_review_member WHERE review_id=? AND user_id=?',[$reviewId,$user]);
                RmdTeamCenter::audit($db,$user,$actor,'review_unassigned',['review'=>$reviewId,'category'=>$kind]);
            }
            foreach (array_diff($ids,$previous) as $user) {
                $query('INSERT INTO rmd_team_review_member (review_id,user_id,assigned_by,assigned_at) VALUES (?,?,?,?)',
                    [$reviewId,$user,$actor,time()]);
                RmdTeamCenter::audit($db,$user,$actor,'review_assignment',['review'=>$reviewId,'category'=>$kind]);
                RmdOfficialNotice::send($db,$user,'bell','Neues Prüfverfahren',$review['title'],'team-center');
            }
        });
    }

    public static function forUser(DbConnection $db,int $userId): array {
        if (!self::ready($db)) return [];
        $now = time();
        $editorialReady = (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_editorial_submission'");
        $articleFields = $editorialReady ? ',D.title AS article_title,D.article,D.state AS article_state,D.submitted_by' : '';
        $articleJoin = $editorialReady ? 'LEFT JOIN rmd_editorial_submission D ON D.review_id=R.id' : '';
        $memberFilter = self::hasMemberAssignment($db) ? ' AND (NOT EXISTS (SELECT 1 FROM rmd_team_review_member X WHERE X.review_id=R.id)
            OR EXISTS (SELECT 1 FROM rmd_team_review_member X WHERE X.review_id=R.id AND X.user_id=A.user_id))' : '';
        $rows = RmdSpotlightService::query($db,"SELECT R.*, L.name AS league, V.choice AS own_choice $articleFields
            FROM rmd_team_review R JOIN liga L ON L.id=R.league_id
            LEFT JOIN rmd_team_review_vote V ON V.review_id=R.id AND V.user_id=?
            $articleJoin
            WHERE EXISTS (SELECT 1 FROM rmd_team_assignment A JOIN user U ON U.id=A.user_id AND U.status='1'
                WHERE A.user_id=? AND A.team_role=CASE R.review_kind
                    WHEN 'transfer' THEN 'transfer_committee' WHEN 'court' THEN 'sport_court' ELSE 'league_director' END
                AND A.revoked_at=0 AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?)
                AND (A.league_id=0 OR A.league_id=R.league_id) AND (A.country='' OR A.country=L.land)$memberFilter)
            ORDER BY (R.state='open') DESC,R.closes_at DESC,R.id DESC LIMIT 50",[$userId,$userId,$now,$now]);
        $result = [];
        foreach ($rows as $row) {
            $target = self::target($db,$row['review_kind'],(int)$row['record_id']);
            if (!$target || (int)$target['league_id'] !== (int)$row['league_id'] || self::conflict($db,$target,$userId)) continue;
            $row['choices'] = self::KINDS[$row['review_kind']][2];
            $row['category'] = self::KINDS[$row['review_kind']][0];
            $row['record_label'] = $target['label'];
            $row['can_vote'] = $row['review_kind']!=='editorial' || !$editorialReady ||
                (($row['article_state']??'')==='submitted' && (int)$row['submitted_by']!==$userId);
            $result[] = $row;
        }
        return $result;
    }

    public static function vote(DbConnection $db,int $id,int $user,string $choice,string $reason): void {
        if ($user<1 || !self::ready($db) || trim($reason)==='' || mb_strlen($reason)>2000) throw new DomainException('Bitte eine Begründung angeben.');
        RmdCommunityAwards::transaction($db,static function() use ($db,$id,$user,$choice,$reason) {
            $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
            $review = $query('SELECT * FROM rmd_team_review WHERE id=? FOR UPDATE',[$id])[0] ?? null;
            $now = time();
            if (!$review || $review['state']!=='open' || $review['closes_at']<=$now
                || !isset(self::KINDS[$review['review_kind']][2][$choice])) throw new DomainException('Dieses Verfahren ist nicht zur Abstimmung geöffnet.');
            $assignment = $query("SELECT A.id FROM rmd_team_assignment A JOIN user U ON U.id=A.user_id AND U.status='1'
                JOIN liga L ON L.id=? WHERE A.user_id=? AND A.team_role=? AND A.revoked_at=0 AND A.starts_at<=?
                AND (A.ends_at=0 OR A.ends_at>?) AND (A.league_id=0 OR A.league_id=L.id)
                AND (A.country='' OR A.country=L.land) ORDER BY A.id LIMIT 1 FOR SHARE",
                [(int)$review['league_id'],$user,self::KINDS[$review['review_kind']][1],$now,$now])[0] ?? null;
            $target = self::target($db,$review['review_kind'],(int)$review['record_id']);
            if (!$assignment || !$target || (int)$target['league_id'] !== (int)$review['league_id'] || self::conflict($db,$target,$user))
                throw new DomainException('Dieses Verfahren liegt außerhalb deiner Zuständigkeit oder du bist beteiligt.');
            if (self::hasMemberAssignment($db) && $query('SELECT user_id FROM rmd_team_review_member WHERE review_id=? LIMIT 1',[$id])
                && !$query('SELECT user_id FROM rmd_team_review_member WHERE review_id=? AND user_id=?',[$id,$user])) {
                throw new DomainException('Dieses Verfahren ist anderen Mitgliedern zugewiesen.');
            }
            if ($review['review_kind']==='editorial' && $query("SHOW TABLES LIKE 'rmd_editorial_submission'",[])) {
                $article=$query("SELECT submitted_by FROM rmd_editorial_submission WHERE review_id=? AND state='submitted'",[$id])[0]??null;
                if (!$article || (int)$article['submitted_by']===$user) throw new DomainException('Ein fremder Beitrag muss zur redaktionellen Prüfung eingereicht sein.');
            }
            if ($query('SELECT user_id FROM rmd_team_review_vote WHERE review_id=? AND user_id=?',[$id,$user]))
                throw new DomainException('Du hast für dieses Verfahren bereits abgestimmt.');
            $query('INSERT INTO rmd_team_review_vote (review_id,user_id,assignment_id,choice,reason,submitted_at) VALUES (?,?,?,?,?,?)',
                [$id,$user,(int)$assignment['id'],$choice,trim($reason),$now]);
        });
    }

    public static function finalize(DbConnection $db,int $id,int $actor,string $reason,bool $escalate): string {
        if (trim($reason)==='' || mb_strlen($reason)>4000) throw new DomainException('Bitte die Entscheidung begründen.');
        $decision = '';
        RmdCommunityAwards::transaction($db,static function() use ($db,$id,$actor,$reason,$escalate,&$decision) {
            $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
            $review = $query('SELECT * FROM rmd_team_review WHERE id=? FOR UPDATE',[$id])[0] ?? null;
            if (!$review || $review['state']!=='open') throw new DomainException('Dieses Verfahren wurde bereits abgeschlossen.');
            if (!$escalate && time()<$review['closes_at']) throw new DomainException('Das Verfahren kann nach Ablauf der Abstimmungsfrist ausgewertet werden.');
            $target = self::target($db,$review['review_kind'],(int)$review['record_id']);
            $counts = [];
            $total = 0;
            if ($target && (int)$target['league_id']===(int)$review['league_id']) {
                foreach ($query('SELECT user_id,choice FROM rmd_team_review_vote WHERE review_id=?',[$id]) as $vote) {
                    if (self::conflict($db,$target,(int)$vote['user_id'])) continue;
                    $counts[$vote['choice']] = ($counts[$vote['choice']]??0)+1;
                    $total++;
                }
            }
            arsort($counts);
            $best = array_key_first($counts);
            if (!$escalate && ($total<$review['quorum'] || !$best || $counts[$best]*2<=$total))
                throw new DomainException('Die Mindeststimmen oder die absolute Mehrheit fehlen. Der Fall kann zur Projektleitung eskaliert werden.');
            $decision = $escalate ? 'escalate' : $best;
            $query("UPDATE rmd_team_review SET state='closed',decision=?,rationale=?,decided_by=?,decided_at=? WHERE id=?",
                [$decision,trim($reason),$actor,time(),$id]);
        });
        return $decision;
    }
}
