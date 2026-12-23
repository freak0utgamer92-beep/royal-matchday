<?php
require_once __DIR__.'/RmdTeamReviews.class.php';

final class RmdEditorial {
    public static function ready(DbConnection $db): bool {
        return (bool)RmdSpotlightService::query($db,"SHOW TABLES LIKE 'rmd_editorial_submission'");
    }

    public static function createDueTasks(DbConnection $db,int $now): void {
        $query = static fn($sql,$args=[]) => RmdSpotlightService::query($db,$sql,$args);
        if (!$query("SHOW TABLES LIKE 'rmd_editorial_task_run'")) return;
        $winterReady=(bool)$query("SHOW TABLES LIKE 'rmd_season_execution_options'");
        $winterDays=$winterReady?'COALESCE(O.winter_break_days,0)':'0';
        $winterJoin=$winterReady?'LEFT JOIN rmd_season_execution E ON E.successor_cycle=S.season_cycle_id AND E.finished_at>0
            LEFT JOIN rmd_season_execution_options O ON O.cycle_id=E.cycle_id':'';
        $rows = $query("SELECT A.id AS assignment_id,A.user_id, S.id AS season_id,S.name AS season_name,
            M.spieltag, MIN(M.datum) AS kickoff,MAX(M.datum) AS last_match, SUM(M.berechnet='0') AS pending,
            M.spieltag=(SELECT MIN(F.spieltag) FROM spiel F WHERE F.saison_id=S.id AND F.spieltyp='Ligaspiel' AND F.spieltag>0) AS first_day,
            (SELECT MAX(F.spieltag) FROM spiel F WHERE F.saison_id=S.id AND F.spieltyp='Ligaspiel' AND F.spieltag>0) AS final_round,
            MAX($winterDays) AS winter_days
            FROM rmd_team_assignment A JOIN user U ON U.id=A.user_id AND U.status='1'
            JOIN saison S ON S.liga_id=A.league_id AND S.beendet='0'
            JOIN spiel M ON M.saison_id=S.id AND M.spieltyp='Ligaspiel' AND M.spieltag>0
            $winterJoin
            WHERE A.team_role='league_editor' AND A.revoked_at=0 AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?)
            GROUP BY A.id,A.user_id,S.id,S.name,M.spieltag
            HAVING kickoff BETWEEN ? AND ? OR last_match BETWEEN ? AND ?
            ORDER BY kickoff,A.id",[$now,$now,$now,$now+7*86400,$now-3*86400,$now]);
        foreach ($rows as $item) {
            $round = (int)$item['spieltag'];
            $kickoff = (int)$item['kickoff'];
            if ($kickoff>$now) {
                self::createTaskBatch($db,$item,$round,'preview',max($now,$kickoff-86400),[
                    'Spieltagsthread eröffnen'=>'Begegnungen und Anstoßzeiten ankündigen.',
                    'Topspiel-Interview vorbereiten'=>'Ein Topspiel auswählen und die beteiligten Manager anfragen.',
                ],$now);
                if ($item['first_day']) self::createTaskBatch($db,$item,0,'season_start',$kickoff,[
                    'Ligavorschau erstellen'=>'Favoriten, Auf- und Abstiegskandidaten sowie relevante Transfers einordnen.',
                ],$now);
            }
            if (!$item['pending'] && (int)$item['last_match']<=$now) {
                $deadline = (int)$item['last_match']+3*86400;
                self::createTaskBatch($db,$item,$round,'report',$deadline,[
                    'Spieltagsnachbericht erstellen'=>'Ergebnisse, Topspiel und Spieler des Spieltags auswerten.',
                ],$now);
                if ($round===(int)$item['final_round']) self::createTaskBatch($db,$item,0,'season_end',$deadline,[
                    'Saisonrückblick erstellen'=>'Gewinner, Verlierer und Entwicklungen einordnen und die Auszeichnungen begleiten.',
                ],$now);
                if ($item['winter_days'] && 2*$round===(int)$item['final_round']) self::createTaskBatch($db,$item,0,'winter',$deadline,[
                    'Zwischenfazit zur Winterpause erstellen'=>'Die Hinrunde auswerten und die Ausgangslage für die Rückrunde einordnen.',
                ],$now);
            }
        }
    }

    private static function createTaskBatch(DbConnection $db,array $item,int $round,string $phase,int $due,array $tasks,int $now): void {
        RmdCommunityAwards::transaction($db,static function() use ($db,$item,$round,$phase,$due,$tasks,$now) {
            $assignment=(int)$item['assignment_id'];
            $created=0;
            RmdSpotlightService::query($db,'INSERT IGNORE INTO rmd_editorial_task_run
                (assignment_id,season_id,matchday,phase) VALUES (?,?,?,?)',[$assignment,(int)$item['season_id'],$round,$phase],$created);
            if ($created!==1) return;
            $context=$item['season_name'].($round?' · Spieltag '.$round:'');
            foreach ($tasks as $title=>$description) {
                RmdSpotlightService::query($db,'INSERT INTO rmd_team_task (assignment_id,title,description,due_at,created_by,created_at)
                    VALUES (?,?,?,?,0,?)',[$assignment,$title,$context.'. '.$description,$due,$now]);
            }
            RmdOfficialNotice::send($db,(int)$item['user_id'],'bell','Neue Redaktionsaufgaben',$context,'team-center');
        });
    }

    public static function assignments(DbConnection $db,int $user): array {
        if (!self::ready($db)) return [];
        return RmdSpotlightService::query($db,"SELECT R.id,R.title,R.record_id,R.brief,R.closes_at,R.state AS review_state,L.name AS league,
            D.title AS article_title,D.article,D.state AS article_state,D.feedback,D.news_id
            FROM rmd_team_review R JOIN liga L ON L.id=R.league_id
            LEFT JOIN rmd_editorial_submission D ON D.review_id=R.id
            WHERE R.review_kind='editorial' AND EXISTS (
              SELECT 1 FROM rmd_team_assignment A JOIN user U ON U.id=A.user_id AND U.status='1'
              WHERE A.user_id=? AND A.team_role='league_editor' AND A.league_id=R.league_id
                AND A.revoked_at=0 AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?)
            ) AND ((D.review_id IS NULL AND R.state='open') OR D.submitted_by=?) ORDER BY R.closes_at DESC LIMIT 50",[$user,time(),time(),$user]);
    }

    public static function submit(DbConnection $db,int $reviewId,int $user,string $title,string $body): void {
        $title = trim($title);
        $body = trim($body);
        if (!self::ready($db) || mb_strlen($title)<3 || mb_strlen($title)>180 || mb_strlen($body)<40 || mb_strlen($body)>10000) {
            throw new DomainException('Bitte einen Titel und einen Bericht mit 40 bis 10.000 Zeichen eingeben.');
        }
        RmdCommunityAwards::transaction($db,static function() use ($db,$reviewId,$user,$title,$body) {
            $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
            $review = $query("SELECT * FROM rmd_team_review WHERE id=? AND review_kind='editorial' FOR UPDATE",[$reviewId])[0]??null;
            $now = time();
            if (!$review || $review['state']!=='open' || $review['closes_at']<=$now
                || !$query("SELECT A.id FROM rmd_team_assignment A JOIN user U ON U.id=A.user_id AND U.status='1'
                    WHERE A.user_id=? AND A.team_role='league_editor' AND A.league_id=? AND A.revoked_at=0
                    AND A.starts_at<=? AND (A.ends_at=0 OR A.ends_at>?) LIMIT 1 FOR SHARE",
                    [$user,(int)$review['league_id'],$now,$now])) throw new DomainException('Dieser Redaktionsauftrag ist nicht für dich geöffnet.');
            $draft = $query('SELECT submitted_by,state FROM rmd_editorial_submission WHERE review_id=?',[$reviewId])[0]??null;
            if ($draft) {
                if ($draft['state']!=='returned' || (int)$draft['submitted_by']!==$user) throw new DomainException('Für diesen Auftrag ist bereits ein Beitrag eingereicht.');
                $query("UPDATE rmd_editorial_submission SET title=?,article=?,submitted_at=?,state='submitted' WHERE review_id=?",
                    [$title,$body,$now,$reviewId]);
            } else {
                $query('INSERT INTO rmd_editorial_submission (review_id,submitted_by,submitted_at,title,article) VALUES (?,?,?,?,?)',
                    [$reviewId,$user,$now,$title,$body]);
            }
        });
    }

    public static function publish(DbConnection $db,int $reviewId): int {
        if (!self::ready($db)) throw new DomainException('Die Redaktionsmigration fehlt.');
        require_once __DIR__.'/LeagueNewsDataService.class.php';
        LeagueNewsDataService::ensureSchema($db);
        $news = 0;
        RmdCommunityAwards::transaction($db,static function() use ($db,$reviewId,&$news) {
            $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
            $row = $query("SELECT R.league_id,R.record_id,D.*,M.berechnet FROM rmd_team_review R JOIN rmd_editorial_submission D ON D.review_id=R.id
                JOIN spiel M ON M.id=R.record_id AND M.liga_id=R.league_id WHERE R.id=? AND R.review_kind='editorial'
                AND R.state='closed' AND R.decision='approve' FOR UPDATE",[$reviewId])[0]??null;
            if (!$row) throw new DomainException('Für die Veröffentlichung fehlt die redaktionelle Freigabe.');
            $news = (int)$row['news_id'];
            if ($news) return;
            if ($row['state']!=='submitted') throw new DomainException('Der Beitrag liegt nicht zur Veröffentlichung vor.');
            $category = $row['berechnet']==='1' ? LeagueNewsDataService::CAT_SPIELTAG_BERICHT : LeagueNewsDataService::CAT_SPIELTAG_VORSCHAU;
            $news = LeagueNewsDataService::insertAutomatedNewsArticle($db,(int)$row['league_id'],$row['title'],$category,[
                ['type'=>LeagueNewsDataService::BLK_TEXT,'content'=>['body'=>$row['article']]],
                ['type'=>LeagueNewsDataService::BLK_MATCH,'content'=>['spiel_id'=>(int)$row['record_id']]],
            ],(int)$row['submitted_by'],'',true,true);
            if (!$news) throw new RuntimeException('Der Beitrag konnte nicht veröffentlicht werden.');
            $query("UPDATE rmd_editorial_submission SET state='published',news_id=? WHERE review_id=?",[$news,$reviewId]);
        });
        return $news;
    }

    public static function returnForRevision(DbConnection $db,int $reviewId,int $actor,int $deadline,string $feedback): void {
        $feedback=trim($feedback);
        if (!self::ready($db) || $deadline<=time() || $feedback==='' || mb_strlen($feedback)>2000)
            throw new DomainException('Bitte eine neue Frist und eine Begründung angeben.');
        RmdCommunityAwards::transaction($db,static function() use ($db,$reviewId,$actor,$deadline,$feedback) {
            $query = static fn($sql,$args) => RmdSpotlightService::query($db,$sql,$args);
            $review = $query("SELECT * FROM rmd_team_review WHERE id=? AND review_kind='editorial' AND state='closed'
                AND decision='revise' FOR UPDATE",[$reviewId])[0]??null;
            $article = $query("SELECT * FROM rmd_editorial_submission WHERE review_id=? AND state='submitted' FOR UPDATE",[$reviewId])[0]??null;
            if (!$review || !$article) throw new DomainException('Für diesen Beitrag wurde keine Überarbeitung beschlossen.');
            $votes = $query('SELECT * FROM rmd_team_review_vote WHERE review_id=?',[$reviewId]);
            $query('INSERT INTO rmd_editorial_revision (review_id,snapshot,returned_at,returned_by) VALUES (?,?,?,?)',
                [$reviewId,json_encode(['review'=>$review,'article'=>$article,'votes'=>$votes],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),time(),$actor]);
            $query('DELETE FROM rmd_team_review_vote WHERE review_id=?',[$reviewId]);
            $query("UPDATE rmd_editorial_submission SET state='returned',feedback=? WHERE review_id=?",[$feedback,$reviewId]);
            $query("UPDATE rmd_team_review SET state='open',decision='',rationale=NULL,decided_by=0,decided_at=0,closes_at=? WHERE id=?",
                [$deadline,$reviewId]);
            RmdOfficialNotice::send($db,(int)$article['submitted_by'],'both','Ligabeitrag zurückgegeben',$feedback,'team-center');
        });
    }
}
